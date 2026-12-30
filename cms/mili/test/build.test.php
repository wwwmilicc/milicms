<?php
// The one-click build: what it writes to the site folder, what it deletes, and when it refuses.

test('every folder of the admin and of the program\'s public folder has a page, so no server lists its files', function () {
    same([], bare_folders(ROOT . '/admin', ['index.html', 'index.php']));
    same([], bare_folders(ROOT . '/mili/public', ['index.html', 'index.php']));
    same(BLANK_PAGE, file_get_contents(ROOT . '/mili/public/index.html'));
});

test('html/ holds the pages, not what they show; a second build writes nothing; a product set to draft loses its pages; other files stay', function () {
    $root = project_copy('publish');
    $p = site_paths($root);
    $db = open_root($root);
    // The copy made before the update of the schema goes: it shares the build's copy only when both fall in one second.
    array_map('unlink', glob("{$p['backups']}/site-*.sqlite*"));
    $first = build_site($db, $p);
    same(count(list_files($p['out'])), $first['written']);
    same(0, $first['deleted']);
    same([], bare_folders($p['out'], ['index.html']), 'a folder of the site has no page');
    same([], preg_grep('/\.(html|xml|txt|js|ico|htaccess|config)$/', list_files($p['out']), PREG_GREP_INVERT), 'html/ holds more than the pages');
    ok(!is_dir($p['staging']), 'a second copy of the site stays in mili/data');
    $home = file_get_contents("{$p['out']}/index.html");
    ok(str_contains($home, 'href="/template/maisom/assets/css/site.css"') && str_contains($home, 'src="/upload/media/') && !preg_match('~["\'(=]/(assets|images)/~', $home), 'the home page does not name the files where they are');
    same(['网站设置：正式网址还是示例地址，上线前要改成真实的域名'], $first['warnings']);
    ok(count(glob("{$p['backups']}/site-*.sqlite.gz")) === 1, 'no database backup'); // the build's own
    write_file("{$p['out']}/.well-known/acme-challenge/token", 'x');
    write_file("{$p['out']}/google0123abc.html", 'google-site-verification: google0123abc.html');
    $again = build_site($db, $p);
    same(['written' => 0, 'deleted' => 0], ['written' => $again['written'], 'deleted' => $again['deleted']]);

    // A product with photos, none of them a category cover.
    $site = load_site($db);
    $covers = array_filter(array_column($site['columns'], 'cover'));
    $item = null;
    foreach ($site['entries'] as $i) {
        if (!$item && $i['fields']['photos'] && !array_intersect($i['fields']['photos'], $covers)) $item = $i;
    }
    ok($item !== null, 'no product to set to draft');
    $db->prepare("UPDATE entries SET status = 'draft' WHERE slug = ?")->execute([$item['slug']]);
    $r = build_site($db, $p);
    $gone = [];
    foreach ($site['languages'] as $l) $gone[] = substr(page_url($l['code'], $item['route'], $site['default_lang']), 1) . 'index.html';
    same(count($gone), $r['deleted']);
    foreach ($gone as $rel) ok(!file_exists("{$p['out']}/$rel"), "$rel is still there");
    ok(!is_dir("{$p['out']}/{$item['route']}"), 'the folder of the product page is still there');
    ok(is_file("{$p['media']}/{$item['fields']['photos'][0]}"), 'the photos of the draft are gone');
    ok(!str_contains(file_get_contents("{$p['out']}/sitemap.xml"), $item['route']), 'the sitemap still has the product');
    ok(is_file("{$p['out']}/.well-known/acme-challenge/token") && is_file("{$p['out']}/google0123abc.html"), 'a file the build never wrote was deleted');
    $manifest = json_decode(file_get_contents($p['manifest']), true);
    same(array_values(array_diff(list_files($p['out']), ['.well-known/acme-challenge/token', 'google0123abc.html'])), array_keys($manifest));
    same(hash_file('sha256', "{$p['out']}/sitemap.xml"), $manifest['sitemap.xml'], 'the list of the build has no fingerprint of a file');
});

test('sitemap.xml: a page\'s lastmod is the day of its last save; a section\'s and the home page\'s, that of the newest below them', function () {
    $root = project_copy('lastmod');
    $p = site_paths($root);
    $db = open_root($root);
    $site = load_site($db);
    $entry = current(array_filter($site['entries'], fn ($e) => $site['columns'][$e['column']]['parent']));
    ok($entry !== false, 'no entry in a section below another');
    $db->prepare('UPDATE entries SET updated_at = ? WHERE id = ?')->execute(['2031-05-06 07:08:09', $entry['id']]);
    build_site($db, $p);
    preg_match_all('#<loc>([^<]+)</loc>(?:\n<lastmod>([^<]*)</lastmod>)?#', file_get_contents("{$p['out']}/sitemap.xml"), $m);
    $lastmod = array_combine($m[1], $m[2]);
    $newer = [$entry['route'], ''];
    for ($c = $site['columns'][$entry['column']]; $c; $c = $site['columns'][$c['parent']] ?? null) $newer[] = $c['route'];
    $base = rtrim($site['settings']['siteUrl'], '/');
    $expected = [];
    foreach ($site['languages'] as $l) foreach (array_filter($newer, 'is_string') as $route) $expected[$base . page_url($l['code'], $route, $site['default_lang'])] = '2031-05-06';
    $got = array_intersect_key($lastmod, $expected);
    ksort($expected);
    ksort($got);
    same($expected, $got);
    same(['2026-11-30'], array_values(array_unique(array_diff_key(array_filter($lastmod), $expected))), 'the fixture saved every page on one day');
});

test('a template writes /assets/ for its own files: the page names them where they are, in every kind of attribute, never in a text or another address; one that may not be published, or a photo that is gone, stops the build', function () {
    $root = project_copy('theme-assets');
    $p = site_paths($root);
    $db = open_root($root);
    $theme = "{$p['template']}/maisom";
    write_file("$theme/partials/zz.twig", '<p class="zz"><img src="/assets/img/hero.webp" srcset="/assets/a.png 1x, /assets/b.png 2x" style="background:url(/assets/c.png),url(&quot;/assets/d.png&quot;)" data-u=\'/assets/e.png\'>'
        . "{set css='/assets/f.css'}{page:css} {page:base_url}/assets/g.png {{ '/assets/' ~ 'h.png' }} https://example.com/assets/i.png <code>/assets/</code></p>");
    file_put_contents("$theme/partials/footer.twig", '{include zz}', FILE_APPEND);
    build_site($db, $p);
    preg_match('#<p class="zz">(.*?)</p>#s', file_get_contents("{$p['out']}/index.html"), $m);
    $at = '/template/maisom/assets/';
    same("<img src=\"{$at}img/hero.webp\" srcset=\"{$at}a.png 1x, {$at}b.png 2x\" style=\"background:url({$at}c.png),url(&quot;{$at}d.png&quot;)\" data-u='{$at}e.png'>"
        . "{$at}f.css https://www.example.com{$at}g.png {$at}h.png https://example.com/assets/i.png <code>/assets/</code>", $m[1] ?? '');
    $before = tree($p['out']);
    foreach (['.htaccess', 'img/x.svg', 'x.php', 'x.php.css'] as $f) {
        write_file("$theme/assets/$f", 'x');
        throws(fn () => build_site($db, $p), '#^模板的 assets/' . preg_quote($f, '#') . '：这种文件不能发布#u');
        unlink("$theme/assets/$f");
    }
    write_file("$theme/assets/css/x.css", 'a{background:url(/assets/img/hero.webp)}');
    throws(fn () => build_site($db, $p), '#assets/css/x\.css：断链 /assets/img/hero\.webp，样式文件里要写相对地址：\.\./img/hero\.webp#u');
    unlink("$theme/assets/css/x.css");
    $photo = used_media(load_site($db))[0];
    unlink("{$p['media']}/$photo");
    throws(fn () => build_site($db, $p), '#^找不到上传的文件 upload/media/' . preg_quote($photo, '#') . '#u');
    same([$before, false], [tree($p['out']), is_dir($p['staging'])]);
});

test('a theme may not link to a file outside it: the build refuses, and publishes nothing', function () {
    $root = project_copy('theme-link');
    $p = site_paths($root);
    $db = open_root($root);
    build_site($db, $p);
    $before = tree($p['out']);
    $theme = "{$p['template']}/maisom";
    $secret = "$root/mili/config-copy.php";
    write_file($secret, '<?php return [\'install_key\' => \'secret\'];');
    if (!@symlink($secret, "$theme/assets/x.css")) return; // Windows without the right to make links: nothing to test
    throws(fn () => build_site($db, $p), '#assets/x\.css：这是一个链接#u');
    unlink("$theme/assets/x.css");
    unlink("$theme/partials/footer.twig");
    symlink($secret, "$theme/partials/footer.twig");
    throws(fn () => build_site($db, $p), '#partials/footer\.twig：不在网站模板的文件夹里#u');
    same($before, tree($p['out']));
});

test('the theme\'s own words (lang/<code>.json): a missing file or word is the default language\'s, with a warning; a wrong file, or one outside the theme, stops the build', function () {
    $root = project_copy('theme-words');
    $p = site_paths($root);
    $db = open_root($root);
    $lang = "{$p['template']}/maisom/lang";
    $skip = fn (string $page) => preg_match('#<a class="skip" href="\#main">([^<]*)</a>#', (string) file_get_contents("{$p['out']}/$page"), $m) ? $m[1] : '';
    unlink("$lang/fr.json");
    $zh = json_decode(file_get_contents("$lang/zh.json"), true);
    unset($zh['nav.skip'], $zh['form.submit']);
    write_file("$lang/zh.json", json_encode($zh, JSON_UNESCAPED_UNICODE));
    $warnings = array_values(array_filter(build_site($db, $p)['warnings'], fn ($w) => str_contains($w, 'lang/'))); // not the one of the example address
    sort($warnings);
    same(['模板没有 lang/fr.json，fr 的界面文字先用 en 的', '模板的 lang/zh.json 缺少 nav.skip、form.submit，先用 en 的'], $warnings);
    same(['Skip to content', 'Skip to content'], [$skip('zh/index.html'), $skip('fr/index.html')]);
    $before = tree($p['out']);

    write_file("$lang/zh.json", '{"nav.skip": ["a list"]}');
    throws(fn () => build_site($db, $p), '#^模板的 lang/zh\.json 不对#u');
    write_file("$lang/zh.json", '{"nav.skip": "跳到正文"}');
    $secret = "$root/mili/config-copy.php";
    write_file($secret, '{"nav.skip": "secret"}');
    if (@symlink($secret, "$lang/fr.json")) throws(fn () => build_site($db, $p), '#lang/fr\.json 不在模板的文件夹里#u'); // Windows may not let the test make a link
    same($before, tree($p['out']));
});

test('a subcategory with no products yet shows its cover beside 即将推出, when it has one', function () {
    $root = project_copy('soon-cover');
    $p = site_paths($root);
    $db = open_root($root);
    $photo = $db->query('SELECT id, file FROM media ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $db->prepare("UPDATE columns SET cover_media_id = ? WHERE slug = 'keychains'")->execute([$photo['id']]);
    build_site($db, $p);
    $html = (string) file_get_contents("{$p['out']}/products/accessories/index.html");
    $section = fn (string $slug) => preg_match('#<section class="sub-block" id="' . $slug . '">(.*?)</section>#s', $html, $m) ? $m[1] : '';
    ok(str_contains($section('keychains'), '<div class="product-grid soon-row"><div class="product-media"><img src="/upload/media/' . url_path($photo['file']) . '" alt=""')
        && str_contains($section('keychains'), '<div class="soon">Products coming soon</div>'), 'the cover of an empty subcategory is not shown');
    ok(!str_contains($section('tin-boxes'), '<img') && str_contains($section('tin-boxes'), '<div class="soon">Products coming soon</div>'), 'a subcategory without a cover changed');
});

test('HTML 目录: html/ holds pages only, and copies left there go; 生成全量网站 makes it a whole site by itself, with the same pages', function () {
    $b = admin_browser('html-kind');
    $a = $b->admin;
    $p = $a->paths;
    $pages = fn () => array_filter(tree($p['out']), fn ($f) => preg_match('~^(?!template/|upload/).*\.html\z~', $f), ARRAY_FILTER_USE_KEY);
    $page = $b->get('settings')->body;
    ok(preg_match('~<input type="radio" name="set\[html\]" value="" checked>.*<input type="radio" name="set\[html\]" value="full">~s', $page) === 1, 'pages only is not the choice of a new site');
    // What a build of an older version copied, one file of it in no list; a file of the owner; a program is left for the file check to report.
    foreach (['assets/css/old.css', 'assets/js/index.html', 'images/products/old.webp', 'template/maisom/assets/css/old.css', 'upload/media/old.webp', 'images/x.php'] as $f) write_file("{$p['out']}/$f", 'x');
    mkdir("{$p['out']}/assets/empty/more", 0777, true);
    write_file("{$p['out']}/google123.html", 'mine');
    write_file("{$p['out']}/.well-known/a.txt", 'mine');
    same(303, $b->post('build')->status);
    same([], preg_grep('~^(?!search/)[^.][^/]*/.*(?<!\.html|/x\.php)\z~', list_files($p['out'])), 'more than pages in the folders of html/');
    ok(is_file("{$p['out']}/google123.html") && is_file("{$p['out']}/.well-known/a.txt") && is_file("{$p['out']}/images/x.php"), 'a file no build made is gone');
    ok(!file_exists("{$p['out']}/assets") && !file_exists("{$p['out']}/template") && !file_exists("{$p['out']}/upload") && list_files("{$p['out']}/images") === ['x.php'], 'copies are left');
    unlink("{$p['out']}/images/x.php");
    $lean = $pages();

    same(303, $b->post('settings', [], ['set' => ['html' => 'full']])->status);
    same('full', $a->value("SELECT value FROM settings WHERE key = 'html'"));
    same(303, $b->post('build')->status);
    $theme = $a->theme();
    same(tree("{$p['template']}/$theme/assets"), array_diff_key(tree("{$p['out']}/template/$theme/assets"), array_flip(preg_grep('~(^|/)index\.html\z~', list_files("{$p['out']}/template/$theme/assets")))), 'the files of the theme');
    $shown = used_media(load_site($a->db));
    ok($shown !== [] && !array_filter($shown, fn ($f) => !is_file("{$p['out']}/upload/media/$f")), 'a picture of the site is not copied');
    same([], check_links($p['out']), 'html/ is no whole site: an address leads out of it');
    same($lean, $pages(), 'the pages differ');
    theme_trial($a->db, $p, $theme); // breaks nothing
    ok(is_file("{$p['out']}/template/$theme/assets/css/site.css"), 'a trial took the copies away');

    // Anything else than the two is the default; back to it, the copies go.
    same(303, $b->post('settings', [], ['set' => ['html' => '<x>']])->status);
    same('', $a->value("SELECT value FROM settings WHERE key = 'html'"));
    same(303, $b->post('build')->status);
    ok(!file_exists("{$p['out']}/template") && !file_exists("{$p['out']}/upload"), 'the copies stay');
    same($lean, $pages());
});

test('a build that fails leaves the site folder as it was', function () {
    $root = project_copy('fail');
    $p = site_paths($root);
    $db = open_root($root);
    build_site($db, $p);
    $before = tree($p['out']);

    unlink("{$p['template']}/maisom/assets/css/site.css");
    throws(fn () => build_site($db, $p), '#^有断链：\n.*断链 /template/maisom/assets/css/site\.css#su');
    same($before, tree($p['out']));
    copy_file(__DIR__ . '/fixture/template/maisom/assets/css/site.css', "{$p['template']}/maisom/assets/css/site.css");

    $db->exec("UPDATE settings SET value = '' WHERE key = 'email'");
    throws(fn () => build_site($db, $p), '/^内容检查没有通过：\n.*网站设置：联系邮箱 没有填写/su');
    same($before, tree($p['out']));
});

test('a label that is missing or empty does not stop the build: the page shows its key, or nothing, and the build says so', function () {
    $root = project_copy('labels-gone');
    $p = site_paths($root);
    $db = open_root($root);
    $db->exec("UPDATE ui_strings SET value = '' WHERE key = 'cats.title' AND lang = 'fr'");
    $db->exec("DELETE FROM ui_strings WHERE key = 'hero.lead' AND lang = 'zh'");
    $db->exec("DELETE FROM ui_strings WHERE key = 'oem.title'");
    $res = build_site($db, $p);
    same([
        '找不到标签 hero.lead 在这些语言里的文字：zh，这些语言的网页上显示它的代号 hero.lead',
        '找不到标签 oem.title（可能已经删除），网页上显示它的代号 oem.title',
    ], array_values(array_filter($res['warnings'], fn ($w) => str_starts_with($w, '找不到标签 '))));
    $page = fn ($rel) => (string) file_get_contents("{$p['out']}/$rel");
    ok(str_contains($page('zh/index.html'), '<p class="lead">hero.lead</p>') && !str_contains($page('index.html'), 'hero.lead'), 'only the zh home page shows the key of its missing label');
    ok(str_contains($page('products/index.html'), '>oem.title</h2>') && str_contains($page('zh/products/index.html'), '>oem.title</h2>'), 'a deleted label does not show its key');
    ok(str_contains($page('fr/index.html'), '<span></span>') && !str_contains($page('fr/index.html'), 'cats.title'), 'an empty label is not shown empty');
    foreach ($res['pages'] as $rel) ok(is_file("{$p['out']}/$rel"), "$rel was not built");
});

test('a template may only use what the sandbox allows; the error names the template and the line', function () {
    // No PHP constants, no PHP functions by name, no files outside the theme.
    foreach ([
        "{{ constant('PHP_VERSION') }}" => '不允许使用函数 constant\(\)$',
        "{{ ['id']|map('system')|join }}" => '.*must be a Closure in sandbox mode',
        "{{ source('../../mili/data/site.sqlite') }}" => '不允许使用函数 source\(\)$',
        "{{ 32767 is constant('E_ALL') ? 1 }}" => '不允许使用测试 constant$',
        "{{ attribute({a: 1}, 'a') }}" => '不允许使用函数 attribute\(\)$',
        "{% include '../../mili/data/site.sqlite' %}" => '.*outside configured directories',
    ] as $bad => $why) {
        // A new project each time: Twig keeps the template it compiled from a path for the rest of the PHP process.
        $root = project_copy('sandbox');
        $p = site_paths($root);
        $home = "{$p['template']}/maisom/pages/home.twig";
        $source = file_get_contents($home);
        $at = strpos($source, '{include header}');
        ok($at !== false, 'home.twig has no {include header}');
        $line = substr_count(substr($source, 0, $at), "\n") + 1;
        write_file($home, preg_replace('/\{include header\}/', '$0' . $bad, $source, 1));
        throws(fn () => build_site(open_root($root), $p), "/^模板 pages\\/home\\.twig 第 $line 行：$why/u");
        ok(!is_dir($p['out']), 'files were published');
    }
});

test('only pages, styles, scripts, images, fonts and server settings go online', function () {
    $root = project_copy('types');
    $p = site_paths($root);
    $db = open_root($root);
    write_file("{$p['template']}/maisom/assets/js/x.php", '<?php phpinfo();');
    throws(fn () => build_site($db, $p), '#^模板的 assets/js/x\.php：这种文件不能发布#u');
    unlink("{$p['template']}/maisom/assets/js/x.php");
    // Server settings come from the CMS, at the root only: a theme cannot switch PHP on in a folder of its own.
    write_file("{$p['template']}/maisom/assets/.htaccess", 'AddHandler application/x-httpd-php .css');
    throws(fn () => build_site($db, $p), '#^模板的 assets/\.htaccess：这种文件不能发布#u');
    ok(!is_dir($p['out']), 'files were published');
});

test('the build refuses a site or staging folder that holds the sources, sits inside them or overlaps the other', function () {
    $root = scratch('guard');
    $p = site_paths($root);
    $db = new PDO('sqlite::memory:'); // the guard comes before anything is read
    $bad = [
        ['out', $root], ['out', "$root/template/.."], ['out', "$root/template"], ['out', "$root/mili"],
        ['out', "$root/html/../template/pages"], ['staging', "$root/mili/data"], ['staging', "$root/upload/media/build"],
        ['staging', "$root/html/build"], ['out', "$root/mili/data/build/html"],
    ];
    foreach ($bad as [$key, $dir]) throws(fn () => build_site($db, [$key => $dir] + $p), '/^拒绝生成/u');
});

test('one build at a time', function () {
    $root = project_copy('lock');
    $p = site_paths($root);
    $db = open_root($root);
    $lock = fopen($p['lock'], 'c');
    flock($lock, LOCK_EX);
    try {
        throws(fn () => build_site($db, $p), '/^另一次生成正在进行/u');
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    ok(!is_dir($p['out']), 'a blocked build published files');
});

test('backups: one before each build, the newest 30 kept, and the newest of each of the last 30 days', function () {
    $d = scratch('backups');
    $db = db_open("$d/site.sqlite");
    for ($i = 1; $i <= 32; $i++) touch(sprintf('%s/site-20250101-0000%02d.sqlite', $d, $i));
    backup_db($db, $d);
    $all = array_map(fn ($f) => basename($f, '.gz'), db_copies($d));
    same(30, count($all));
    ok(!in_array('site-20250101-000001.sqlite', $all, true) && !in_array('site-20250101-000003.sqlite', $all, true), 'the oldest backups are still there');
    ok(in_array('site-' . date('Ymd') . '-', array_map(fn ($f) => substr($f, 0, 14), $all), true), 'no backup of today');
    ok(filesize(db_copies($d)[0]) > 100, 'the new backup is empty');
    // The next build, past the second: a backup of its own, though the last one is not an hour old.
    $next = time() + 1;
    while (time() < $next) usleep(50000);
    backup_db($db, $d);
    $now = array_map(fn ($f) => basename($f, '.gz'), db_copies($d));
    same(30, count($now));
    same(2, count(array_filter($now, fn ($f) => str_starts_with($f, 'site-' . date('Ymd')))), 'two builds, two backups');

    // Saved again and again today: the copy before, the newest of yesterday and of 3 days ago, stays; older ones go.
    $d = scratch('backups-days');
    $db = db_open("$d/site.sqlite");
    $copy = fn (int $ago, string $time) => sprintf('site-%s-%s-00000000.sqlite', date('Ymd', strtotime("-$ago days")), $time);
    foreach ([[1, '090000'], [1, '100000'], [3, '080000'], [40, '080000']] as [$ago, $time]) touch("$d/" . $copy($ago, $time));
    for ($i = 0; $i < 30; $i++) touch(sprintf('%s/site-%s-0000%02d-00000000.sqlite', $d, date('Ymd'), $i));
    backup_db($db, $d);
    $all = array_map(fn ($f) => basename($f, '.gz'), db_copies($d));
    same(32, count($all));
    same([true, true, false, false], array_map(fn ($f) => in_array($f, $all, true), [$copy(1, '100000'), $copy(3, '080000'), $copy(1, '090000'), $copy(40, '080000')]));
});

test('migration 015: the labels go to the settings, the products column, single pages on the home page and the theme\'s own words', function () {
    $old = new PDO('sqlite::memory:');
    $old->exec(file_get_contents(__DIR__ . '/fixture/site.sql'));
    $label = fn (string $key, string $lang) => $old->query("SELECT value FROM ui_strings WHERE key = '$key' AND lang = '$lang'")->fetchColumn();
    $db = open_root(project_copy('labels'));
    $value = fn (string $sql) => $db->query($sql)->fetchColumn();
    $langs = ['en', 'zh', 'fr'];

    // 站点信息 and 公司信息: a setting per language.
    foreach (['meta.home.title' => 'title', 'meta.home.description' => 'description', 'footer.tagline' => 'tagline', 'footer.rights' => 'copyright',
        'footer.company' => 'company.name', 'footer.address' => 'company.address'] as $from => $to) {
        foreach ($langs as $l) same($label($from, $l), $value("SELECT value FROM settings WHERE key = '$to.$l'"), "$from in $l");
    }
    $products = (int) $value("SELECT id FROM columns WHERE slug = 'products'");
    foreach ($langs as $l) same($label('products.intro', $l), $value("SELECT intro FROM column_i18n WHERE column_id = $products AND lang = '$l'"));

    // Single pages after the columns there were, in the menu, shown on the home page: named as the menu was.
    same([['products', 1, 1], ['about', 0, 1], ['service', 0, 1], ['work-with-us', 0, 1], ['contact', 0, 1]],
        $db->query('SELECT slug, is_page, in_nav FROM columns WHERE parent_id IS NULL ORDER BY sort, id')->fetchAll(PDO::FETCH_NUM));
    $page = fn (string $slug, string $field, string $lang) => $value("SELECT v.value FROM entries e JOIN entry_values v ON v.entry_id = e.id
        JOIN model_fields f ON f.id = v.field_id WHERE e.slug = '$slug' AND e.status = 'published' AND f.key = '$field' AND v.lang = '$lang'");
    foreach (['about' => 'nav.about', 'service' => 'nav.service', 'work-with-us' => 'nav.work', 'contact' => 'nav.contact'] as $slug => $nav) {
        same($label($nav, 'fr'), $value("SELECT name FROM column_i18n i JOIN columns c ON c.id = i.column_id WHERE c.slug = '$slug' AND i.lang = 'fr'"));
    }
    same([$label('about.title', 'zh'), $label('service.title', 'en'), $label('work.title', 'fr'), $label('about.sub', 'en')],
        [$page('about', 'title', 'zh'), $page('service', 'title', 'en'), $page('work-with-us', 'title', 'fr'),
            $value("SELECT intro FROM column_i18n i JOIN columns c ON c.id = i.column_id WHERE c.slug = 'about' AND i.lang = 'en'")]);
    // The content: about's paragraphs and facts, the service's points, as the editor would keep them.
    $about = $page('about', 'content', 'en');
    $service = $page('service', 'content', 'fr');
    ok(str_starts_with($about, '<p>' . htmlspecialchars($label('about.p1', 'en'), ENT_NOQUOTES) . '</p>')
        && str_contains($about, '<li><strong>' . htmlspecialchars($label('about.fact1Label', 'en'), ENT_NOQUOTES) . '</strong> ' . htmlspecialchars($label('about.fact1', 'en'), ENT_NOQUOTES) . '</li>'), $about);
    ok(str_contains($service, '<li><strong>' . htmlspecialchars($label('service.payments.title', 'fr'), ENT_NOQUOTES) . '</strong> ' . htmlspecialchars($label('service.payments.desc', 'fr'), ENT_NOQUOTES) . '</li>'), $service);
    same([$about, $service], [purify_details($about), purify_details($service)]);
    // The photo of about us, until now in 站点信息, is its column's cover.
    same($old->query("SELECT value FROM settings WHERE key = 'image.about'")->fetchColumn(),
        $value("SELECT m.file FROM columns c JOIN media m ON m.id = c.cover_media_id WHERE c.slug = 'about'"));
    same(false, $value("SELECT value FROM settings WHERE key = 'image.about'"));

    // Only the labels of the site's own stay, each saying where it shows; the theme has every word that went, as it was.
    $kept = ['cats.sub', 'cats.title', 'hero.eyebrow', 'hero.lead', 'hero.titleAfter', 'hero.titleBefore', 'hero.titleEm', 'oem.eyebrow', 'oem.title'];
    same($kept, $db->query('SELECT DISTINCT key FROM ui_strings ORDER BY key')->fetchAll(PDO::FETCH_COLUMN));
    same($kept, $db->query("SELECT key FROM labels WHERE description <> '' ORDER BY key")->fetchAll(PDO::FETCH_COLUMN));
    $words = theme_words(__DIR__ . '/fixture/template/maisom', $langs, 'en');
    foreach ($langs as $l) foreach ($words[$l] as $key => $word) {
        if (($was = $label($key, $l)) !== false) same($was, $word, "the word $key in $l");
    }
});

test('opening an older database backs it up and moves its products to the content models', function () {
    $root = project_copy('migrate');
    $p = site_paths($root);
    // The index every database had until 3.15, which the SQLite of some hosts cannot read (SQLITE_MIN): it goes.
    $old = new PDO("sqlite:{$p['db']}", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    if (version_compare($old->query('SELECT sqlite_version()')->fetchColumn(), '3.8', '>=')) $old->exec('CREATE UNIQUE INDEX languages_one_default ON languages (is_default) WHERE is_default = 1');
    $old = null;
    $db = open_root($root);
    same([], $db->query("SELECT name FROM sqlite_master WHERE type = 'index' AND sql LIKE '%WHERE%'")->fetchAll(PDO::FETCH_COLUMN));
    same(max(array_map(fn ($f) => (int) basename($f), glob(dirname(__DIR__) . "/app/migrations/*.sql"))), (int) $db->query('PRAGMA user_version')->fetchColumn()); // the newest migration ran
    $tables = $db->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
    same([], array_values(array_intersect(['products', 'product_i18n', 'product_specs', 'product_media', 'categories', 'category_i18n', 'spec_fields', 'spec_field_i18n'], $tables)));
    same('交货期', $db->query("SELECT name FROM model_fields WHERE key = 'lead_time'")->fetchColumn()); // was lead-time
    $backups = glob("{$p['backups']}/site-*.sqlite.gz");
    same(1, count($backups));
    gunzip_file($backups[0], "$root/before.sqlite");
    same(2, (int) (new PDO("sqlite:$root/before.sqlite"))->query('PRAGMA user_version')->fetchColumn());
    open_root($root);
    same(1, count(glob("{$p['backups']}/site-*.sqlite*")), 'a second opening backed up again');

    // A new database starts with the four models and an empty catalogue, and needs no backup.
    $d = scratch('fresh');
    $fresh = db_open("$d/site.sqlite");
    same([['product', '产品', 'list'], ['page', '单页', 'single'], ['news', '新闻', 'list'], ['case', '案例', 'list']], $fresh->query('SELECT key, name, kind FROM models ORDER BY sort, id')->fetchAll(PDO::FETCH_NUM));
    same(['cases', 'case'], $fresh->query("SELECT list_template, item_template FROM models WHERE key = 'case'")->fetch(PDO::FETCH_NUM));
    same(['title', 'summary', 'body', 'photos'], $fresh->query("SELECT f.key FROM model_fields f JOIN models m ON m.id = f.model_id WHERE m.key = 'case' ORDER BY f.sort")->fetchAll(PDO::FETCH_COLUMN));
    same(['title', 'summary', 'body'], $fresh->query("SELECT f.key FROM model_fields f JOIN models m ON m.id = f.model_id WHERE m.key = 'news' ORDER BY f.sort")->fetchAll(PDO::FETCH_COLUMN));
    same(['products'], $fresh->query('SELECT slug FROM columns')->fetchAll(PDO::FETCH_COLUMN));
    ok(!is_dir("$d/backups"), 'a new database was backed up');
});

test('案例 is added to a site of before: its own models stay, and every role still opens what it opened, no more and no less', function () {
    // A database as version 17 left it, with $sql done to it, then opened.
    $upgrade = function (string $sql): PDO {
        $dir = scratch('upgrade');
        $db = new PDO("sqlite:$dir/site.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach (glob(dirname(__DIR__) . '/app/migrations/*.sql') as $f) {
            if ((int) basename($f) > 17) break;
            $db->exec(file_get_contents($f));
        }
        $db->exec("PRAGMA user_version = 17;$sql");
        unset($db);
        return db_open("$dir/site.sqlite");
    };
    $models = fn (PDO $db) => $db->query('SELECT key FROM models ORDER BY sort, id')->fetchAll(PDO::FETCH_COLUMN);
    $model = fn (string $key, string $name) => "INSERT INTO models (key, name, kind, sort) VALUES ('$key', '$name', 'list', 5);";
    same(['product', 'page', 'news', 'case'], $models($upgrade('')));
    same(['product', 'page', 'article', 'case'], $models($upgrade($model('article', '文章'))), '文章 does the work of 新闻');
    same(['product', 'page', 'my_cases', 'news'], $models($upgrade($model('my_cases', '案例'))), 'a model of that name is there already');
    $db = $upgrade($model('case', '成功案例'));
    same(['product', 'page', 'case', 'news'], $models($db));
    same(['成功案例', ''], $db->query("SELECT name, list_template FROM models WHERE key = 'case'")->fetch(PDO::FETCH_NUM), 'the site\'s own model was changed');

    // role => [what it had, the pages that allowed until 3.3's menu]
    $site = ['settings', 'columns', 'models', 'themes'];
    $roles = [
        'both' => ['content,site', ['entries', 'pages', 'texts', 'slides', ...$site]],
        'writer' => ['content', ['entries', 'pages', 'texts', 'slides']],
        'builder' => ['site', $site],
        'builder2' => ['pages,site,logs', ['pages', ...$site, 'logs']],
        'labels' => ['texts', ['texts']],
        'office' => ['content,system', ['entries', 'pages', 'texts', 'slides', 'config', 'users', 'backup', 'logs']],
        'none' => ['', []],
    ];
    $sql = '';
    foreach ($roles as $name => [$menus]) $sql .= "INSERT INTO roles (name, menus, created_at) VALUES ('$name', '$menus', '');";
    $db = $upgrade($sql);
    $now = $db->query('SELECT name, menus FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($roles as $name => [$menus, $pages]) {
        $has = role_pages($now[$name]);
        sort($has);
        sort($pages);
        same($pages, $has, "the role $name ($menus is now {$now[$name]})");
    }
    same(['*', 'content,site'], [$now['管理员'], $now['普通用户']]);
});
