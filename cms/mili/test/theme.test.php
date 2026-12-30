<?php
// 模板 (app/theme.php, admin/themes.php): the themes of template/, the trial build before a change of theme, and the
// starter a theme brings. Acceptance of plan §20: a second theme builds the same site, and changing back gives the same files.

/** An admin on an empty site (no language, no content), signed in, with the templates of the project. */
function empty_browser(string $name): Browser
{
    $root = scratch($name);
    $p = site_paths($root);
    mkdir(dirname($p['db']), 0777, true);
    copy_tree(ROOT . '/template', $p['template']);
    copy_tree(__DIR__ . '/fixture/template/basic', "{$p['template']}/basic"); // the theme of these tests: it has a starter and only generic pages
    db_open($p['db']);
    $b = new Browser($root);
    $b->buildsOnSave();
    $b->admin->run('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)', ['owner', password_hash('correct horse battery', PASSWORD_DEFAULT), 'x']);
    same(303, $b->login()->status, 'sign-in failed');
    return $b;
}

/** A theme folder $name in template/ of $p: a copy of basic with another theme.json (an array, or the text itself). */
function theme_copy(array $p, string $name, array|string $json, array $without = []): string
{
    $dir = "{$p['template']}/$name";
    copy_tree("{$p['template']}/basic", $dir);
    file_put_contents("$dir/theme.json", is_array($json) ? json_encode($json, JSON_UNESCAPED_UNICODE) : $json);
    foreach ($without as $f) unlink("$dir/$f");
    return $dir;
}

/** The tables a starter writes to, as arrays of rows. */
function starter_tables(PDO $db): array
{
    $out = [];
    foreach (['languages', 'settings', 'models', 'model_fields', 'field_i18n', 'columns', 'column_i18n', 'entries', 'entry_values', 'forms', 'form_fields', 'form_field_i18n'] as $t) {
        $out[$t] = $db->query("SELECT * FROM $t ORDER BY rowid")->fetchAll(PDO::FETCH_ASSOC);
    }
    return $out;
}

test('the themes are the folders of template/ with a theme.json; one that lacks a main page or has a bad theme.json says what is wrong', function () {
    $dir = scratch('theme-list');
    copy_tree(ROOT . '/template', $dir);
    copy_tree(__DIR__ . '/fixture/template', $dir);
    $list = theme_list($dir);
    same(['basic', 'maisom', 'mili'], array_keys($list));
    foreach ($list as $name => $theme) same([], $theme['problems'], $name);
    same('Basic', $list['basic']['name']);
    ok(is_array($list['basic']['starter']) && is_array($list['mili']['starter']) && $list['maisom']['starter'] === null, 'basic and mili bring a starter, maisom none');

    mkdir("$dir/plain");
    mkdir("$dir/Bad Name");
    file_put_contents("$dir/Bad Name/theme.json", '{"name": "x"}');
    unlink("$dir/basic/pages/list.twig");
    file_put_contents("$dir/maisom/theme.json", '[1, 2]');
    $list = theme_list($dir);
    same(['basic', 'maisom', 'mili'], array_keys($list), 'a folder without theme.json, or one whose name is not a folder name, is a theme');
    same(['缺少 pages/list.twig'], $list['basic']['problems']);
    ok(str_contains(implode('|', $list['maisom']['problems']), 'JSON 对象'), 'a theme.json that is a list was accepted');
    same('maisom', $list['maisom']['name'], 'a theme without a name is shown by its folder');

    file_put_contents("$dir/basic/theme.json", json_encode(['name' => str_repeat('x', 41), 'version' => 2, 'starter' => [1]]));
    $problems = implode('|', theme_info("$dir/basic")['problems']);
    foreach (['name 要填', 'version 要写成文字', 'starter 要写成一个 JSON 对象'] as $part) ok(str_contains($problems, $part), "no problem about $part: $problems");

    same('basic', theme_name(['theme' => 'basic'], $dir));
    same(DEFAULT_THEME, theme_name([], $dir));
    same(DEFAULT_THEME, theme_name(['theme' => 'plain'], $dir), 'a folder without theme.json is no theme');
    same(DEFAULT_THEME, theme_name(['theme' => 'gone'], $dir));
    same(DEFAULT_THEME, theme_name(['theme' => '../basic'], $dir));
    // No theme is part of the system: with the chosen one and the default deleted, the site builds with one still there.
    same('maisom', theme_name(['theme' => 'maisom'], $dir));
    remove_tree("$dir/maisom");
    same(DEFAULT_THEME, theme_name(['theme' => 'maisom'], $dir), 'a deleted theme is still the one in use');
    remove_tree("$dir/" . DEFAULT_THEME);
    same('basic', theme_name(['theme' => 'maisom'], $dir), 'without the default theme the site has none to build with');
});

test('changing the theme builds with the new one first: the site changes only when that works, and changing back gives the same files', function () {
    $b = admin_browser('theme-switch');
    $a = $b->admin;
    $p = $a->paths;
    same(303, $b->post('build')->status);
    $before = scratch('theme-before');
    copy_tree($p['out'], $before);
    same('maisom', $a->theme());

    $page = $b->get('themes');
    same(200, $page->status);
    ok(str_contains($page->body, 'template/basic/') && str_contains($page->body, 'template/maisom/'), 'the page does not list the themes');
    // 语言 and 模板 are the last two tabs of 站点: the menu has no item of their own for them and lights 站点.
    foreach (['themes', 'languages'] as $r) {
        $body = $b->get($r)->body;
        ok(preg_match('/href="\?r=settings" draggable="false" aria-current="page"><svg[^>]*>.*?<\/svg><span class="nav-text">站点</s', $body) && !preg_match('/href="\?r=(languages|themes)" draggable/', $body)
            && str_contains($body, '<h1>站点</h1>') && preg_match('/<nav class="page-tabs".*?>公司信息<.*?>语言<.*?>模板</s', $body)
            && str_contains($body, '<a href="?r=' . $r . '" aria-current="page">'), "$r is not under 站点");
    }

    // basic has none of the page templates of the products (products, product, category): it takes the generic ones, and says so.
    same(303, $b->post('theme.use', [], ['theme' => 'basic'])->status);
    $flash = $b->flashes();
    ok(str_contains($flash, '已换成「Basic」') && str_contains($flash, '在这套模板里没有，改用'), $flash);
    same('basic', $a->theme());
    $home = file_get_contents("{$p['out']}/index.html");
    ok(str_contains($home, 'class="site-header"') && !str_contains($home, 'data-header'), 'the site was not built with basic');
    same([], glob("{$p['staging']}-trial-*"), 'the scratch folder of the trial build is still there');
    $b->post('theme.use', [], ['theme' => 'basic']);
    ok(str_contains($b->flashes(), '已经在用'), 'the theme in use was changed to itself');

    same(303, $b->post('theme.use', [], ['theme' => 'maisom'])->status);
    same('maisom', $a->theme());
    $b->flashes();
    // basic split the lists into pages: the addresses of the second ones, off the site again, lead to the list.
    foreach (list_files($p['out']) as $f) if (basename($f) === 'moved.txt') {
        ok(str_ends_with(dirname($f), '/page/2'), $f);
        remove_tree("{$p['out']}/" . dirname($f, 2));
    }
    same_tree($before, $p['out']);

    // Refused, and nothing changes: a theme that does not build, one that is not complete, one that is not there.
    theme_copy($p, 'broken', ['name' => 'Broken'], []);
    file_put_contents("{$p['template']}/broken/pages/home.twig", "{include nowhere}\n");
    theme_copy($p, 'half', ['name' => 'Half'], ['pages/item.twig']);
    $db = db_dump($a->db);
    $out = tree($p['out']);
    foreach ([['broken', '不能换成「Broken」'], ['half', '缺少 pages/item.twig'], ['nothing', '没有这个模板'], ['../basic', '没有这个模板'], ['', '没有这个模板']] as [$theme, $says]) {
        same(303, $b->post('theme.use', [], ['theme' => $theme])->status);
        $flash = $b->flashes();
        ok(str_contains($flash, $says), "$theme: $flash");
    }
    same($db, db_dump($a->db));
    same($out, tree($p['out']));
    same('maisom', $a->theme());
    same([], glob("{$p['staging']}-trial-*"), 'a failed trial build left its scratch folder');
});

test('the starter of a theme gives an empty site its languages, texts, sections and content; the site builds with it; a second import adds nothing and keeps the owner\'s changes', function () {
    $b = empty_browser('starter-empty');
    $a = $b->admin;
    $p = $a->paths;
    // Not while the site has another theme; both in one step, for a theme that needs sections a new site lacks.
    $dump = db_dump($a->db);
    same(303, $b->post('theme.starter', [], ['theme' => 'basic'])->status);
    ok(str_contains($b->flashes(), '网站没有使用模板「Basic」，不能导入它的初始内容'), 'the starter of a theme the site does not use was taken');
    same($dump, db_dump($a->db));
    same(303, $b->post('theme.use', [], ['theme' => 'basic', 'starter' => '1'])->status);
    $flash = $b->flashes();
    ok(str_contains($flash, '已换成「Basic」。已导入「Basic」的初始内容'), $flash);
    same('basic', $a->theme());
    same(['en', 'zh', 'fr', 'es'], array_column($a->all('SELECT code FROM languages ORDER BY sort'), 'code'));
    same('en', $a->value('SELECT code FROM languages WHERE is_default = 1'));
    same(['case', 'news', 'page', 'product'], array_column($a->all('SELECT key FROM models ORDER BY key'), 'key'));
    same(['cases', 'case'], array_values($a->one("SELECT list_template, item_template FROM models WHERE key = 'case'")));
    same(['list', 'item'], [$a->value("SELECT list_template FROM models WHERE key = 'product'"), $a->value("SELECT item_template FROM models WHERE key = 'product'")],
        'the product model of a new site, which has no entries, did not take the page templates of the starter');
    same([], array_values(array_filter(theme_trial($a->db, $p, 'basic'), fn ($w) => str_contains($w, '在这套模板里没有，改用'))), 'the new site builds with basic only by falling back to generic pages');
    same(2, (int) $a->value("SELECT count(*) FROM entries e JOIN columns c ON c.id = e.column_id WHERE c.slug = 'news'"));
    same(1, (int) $a->value("SELECT count(*) FROM entries e JOIN columns c ON c.id = e.column_id WHERE c.slug = 'about'"), 'the single page has no content');

    $home = file_get_contents("{$p['out']}/index.html");
    ok(str_contains($home, 'Simple pages, easy to keep up to date.') && str_contains($home, 'href="/news/"') && str_contains($home, 'id="about"'), 'the home page lacks the starter content');
    ok(str_contains(file_get_contents("{$p['out']}/news/index.html"), 'Hello, world'), 'the news list');
    foreach (['zh' => '你好，世界', 'fr' => 'Bonjour, le monde', 'es' => 'Hola, mundo'] as $lang => $title) {
        ok(str_contains(file_get_contents("{$p['out']}/$lang/news/hello/index.html"), $title), "the $lang page of the news");
        ok(str_contains(file_get_contents("{$p['out']}/$lang/index.html"), $a->value("SELECT value FROM settings WHERE key = 'tagline.$lang'")), "the $lang home page lacks its tagline");
    }
    ok(str_contains(file_get_contents("{$p['out']}/about/index.html"), 'This page is a single page'), 'the single page');
    ok(str_contains(file_get_contents("{$p['out']}/cases/index.html"), 'A first case'), 'the list of the cases');
    ok(str_contains(file_get_contents("{$p['out']}/zh/cases/first-case/index.html"), '第一个案例'), 'the page of a case');
    same([], array_values(array_filter(theme_trial($a->db, $p, 'basic'), fn ($w) => str_contains($w, 'lang/'))), 'basic lacks a lang file for one of its languages');
    same([], glob("{$p['out']}/*/*/*.php"));

    // Again: nothing is made; what the owner changed stays, what the owner emptied is filled in.
    $a->run("UPDATE settings SET value = 'My own title' WHERE key = 'title.en'");
    $a->run("UPDATE column_i18n SET intro = '' WHERE lang = 'en' AND column_id = (SELECT id FROM columns WHERE slug = 'news')");
    $a->run("UPDATE entries SET status = 'draft' WHERE slug = 'hello'");
    $tables = starter_tables($a->db);
    same(303, $b->post('theme.starter', [], ['theme' => 'basic'])->status);
    $after = starter_tables($a->db);
    ok(str_contains($b->flashes(), '补全栏目 news 的名称或简介'), 'the empty intro was not filled in');
    same('My own title', $a->value("SELECT value FROM settings WHERE key = 'title.en'"));
    same('What is new with us.', $a->value("SELECT intro FROM column_i18n WHERE lang = 'en' AND column_id = (SELECT id FROM columns WHERE slug = 'news')"));
    same('draft', $a->value("SELECT status FROM entries WHERE slug = 'hello'"));
    foreach (['languages', 'settings', 'models', 'model_fields', 'field_i18n', 'columns', 'entries', 'entry_values'] as $t) same($tables[$t], $after[$t], "$t changed");
    $a->run("UPDATE entries SET status = 'published' WHERE slug = 'hello'");
    $tables = starter_tables($a->db);
    $b->post('theme.starter', [], ['theme' => 'basic']);
    ok(str_contains($b->flashes(), '没有导入什么'), 'a second import made something');
    same($tables, starter_tables($a->db));
});

test('a starter that is wrong, or that leaves the site unable to build, saves nothing and says what to change', function () {
    $b = empty_browser('starter-bad');
    $a = $b->admin;
    $p = $a->paths;
    $lang = ['code' => 'en', 'name' => 'English', 'short' => 'EN', 'hreflang' => 'en', 'html_lang' => 'en', 'og_locale' => 'en_US'];
    $cases = [
        ['menus', ['menus' => []], '没有这些部分'],
        ['badkey', ['models' => [['key' => 'Bad Key', 'name' => 'x']]], 'key 以小写字母开头'],
        ['badlang', ['languages' => [['code' => 'EN'] + $lang]], 'code 要用小写字母'],
        ['nolang', ['columns' => [['slug' => 'news', 'model' => 'page', 'name' => ['en' => 'News']]]], 'language'],
        ['onlylang', ['languages' => [$lang]], '导入后网站还不能生成，什么都没有保存'],
        ['badtpl', ['models' => [['key' => 'news', 'name' => '新闻', 'list_template' => '../x']]], 'list_template'],
        ['image', ['languages' => [$lang], 'columns' => [['slug' => 'news', 'model' => 'product', 'name' => ['en' => 'News']]], 'entries' => [['column' => 'news', 'slug' => 'a', 'values' => ['photos' => 'a.jpg']]]], '要写成列表'],
        ['noimage', ['languages' => [$lang], 'columns' => [['slug' => 'news', 'model' => 'product', 'name' => ['en' => 'News']]], 'entries' => [['column' => 'news', 'slug' => 'a', 'values' => ['photos' => ['assets/img/none.jpg']]]]], '在模板文件夹里没有'],
        ['slidecode', ['languages' => [$lang], 'slides' => ['Home' => []]], 'slides 的代号 Home 只能用小写字母'],
        ['slidegif', ['languages' => [$lang], 'slides' => ['home' => [['image' => 'assets/img/a.gif']]]], 'JPG、PNG 或 WebP'],
        ['slidelink', ['languages' => [$lang], 'slides' => ['home' => [['image' => 'assets/img/a.jpg', 'link' => 'javascript:alert(1)']]]], 'slides.home[0].link 只能写'],
        ['formcode', ['languages' => [$lang], 'forms' => ['Ask Us' => ['name' => 'x', 'fields' => []]]], 'forms 的代号 Ask Us 只能用小写字母'],
        ['formempty', ['languages' => [$lang], 'forms' => ['ask' => ['name' => 'x']]], 'forms.ask要写成'],
        ['formkey', ['languages' => [$lang], 'forms' => ['ask' => ['name' => 'x', 'fields' => [['key' => '_form', 'label' => ['en' => 'x']]]]]], 'forms.ask.fields[0]的 key 以小写字母开头'],
        ['formtwice', ['languages' => [$lang], 'forms' => ['ask' => ['name' => 'x', 'fields' => [['key' => 'a', 'label' => ['en' => 'x']], ['key' => 'a', 'label' => ['en' => 'x']]]]]], 'forms.ask.fields[1]的 key'],
        ['formtype', ['languages' => [$lang], 'forms' => ['ask' => ['name' => 'x', 'fields' => [['key' => 'a', 'type' => 'file', 'label' => ['en' => 'x']]]]]], 'type 要写 text、textarea、email、tel 之一'],
        ['formlabel', ['languages' => [$lang], 'forms' => ['ask' => ['name' => 'x', 'fields' => [['key' => 'a']]]]], 'forms.ask.fields[0].label要按语言写'],
        ['formurl', ['languages' => [$lang], 'settings' => ['formUrl' => '//evil.example/form.php']], '表单的接收地址填 /form.php'],
    ];
    foreach ($cases as [$name, $starter]) theme_copy($p, $name, ['name' => $name, 'starter' => $starter]);
    $dump = db_dump($a->db);
    foreach ($cases as [$name, , $says]) {
        same(303, $b->post('theme.use', [], ['theme' => $name, 'starter' => '1'])->status);
        $flash = $b->flashes();
        ok(str_contains($flash, $says) || $name === 'nolang', "$name: $flash");
        same($dump, db_dump($a->db), "$name saved something");
    }
    theme_copy($p, 'plain', ['name' => 'Plain']);
    $a->run("INSERT INTO settings (key, value) VALUES ('theme', 'plain')");
    $dump = db_dump($a->db);
    same(303, $b->post('theme.starter', [], ['theme' => 'plain'])->status);
    ok(str_contains($b->flashes(), '没有自带初始内容'), 'a theme without a starter brought one');
    same($dump, db_dump($a->db));
});

/** A starter without the languages $drop: for a site that has fewer languages than the theme names. */
function starter_without(array $starter, array $drop): array
{
    $strip = function (array $v) use (&$strip, $drop): array {
        $out = [];
        foreach ($v as $k => $x) {
            if (is_string($k) && (in_array($k, $drop, true) || preg_match('/\.(' . implode('|', $drop) . ')$/', $k))) continue;
            $out[$k] = is_array($x) ? $strip($x) : $x;
        }
        return $out;
    };
    $starter['languages'] = array_values(array_filter($starter['languages'], fn ($l) => !in_array($l['code'], $drop, true)));
    return $strip($starter);
}

test('a starter is added to a site that has content: what the site has stays, the page templates its models chose included; a language the starter lacks is refused', function () {
    $b = admin_browser('starter-site');
    $a = $b->admin;
    $p = $a->paths;
    $langs = array_column($a->all('SELECT code FROM languages ORDER BY sort'), 'code');
    $names = fn (string $text) => array_fill_keys($langs, $text);
    $starter = [
        'settings' => ['siteUrl' => 'http://other.example', 'newsetting' => 'x'],
        'languages' => [['code' => 'en', 'name' => 'Changed', 'short' => 'XX', 'hreflang' => 'en', 'html_lang' => 'en', 'og_locale' => 'en_US']],
        'models' => [['key' => 'product', 'list_template' => 'list', 'item_template' => 'item', 'fields' => [['key' => 'warranty', 'name' => '保修', 'type' => 'text', 'label' => $names('Warranty')]]]],
        'columns' => [['slug' => 'faq', 'model' => 'page', 'name' => $names('FAQ')]],
        'forms' => ['ask' => ['name' => '提问', 'fields' => [['key' => 'email', 'type' => 'email', 'required' => true, 'label' => $names('Email') + ['xx' => 'no such language']], ['key' => 'text', 'type' => 'textarea', 'label' => $names('Question')]]],
            'feedback' => ['name' => 'Another', 'fields' => [['key' => 'x', 'label' => $names('X')]]]],
    ];
    $a->run("INSERT OR IGNORE INTO forms (code, name) VALUES ('feedback', 'The owner''s')");
    $own = $a->one("SELECT * FROM forms WHERE code = 'feedback'");
    $tables = starter_tables($a->db);
    $siteUrl = $a->value("SELECT value FROM settings WHERE key = 'siteUrl'");
    ok($a->value("SELECT list_template FROM models WHERE key = 'product'") !== 'list', 'the test needs a product model with its own page templates');

    // The starter names other page templates for the product model than the ones it chose (those of maisom): they stay.
    $made = $a->change('starter', fn () => starter_import($a->db, $starter, $a->time()));
    same($siteUrl, $a->value("SELECT value FROM settings WHERE key = 'siteUrl'"));
    same('English', $a->value("SELECT name FROM languages WHERE code = 'en'"));
    same($tables['models'], array_slice(starter_tables($a->db)['models'], 0, count($tables['models'])), 'the product model changed');
    same(['新增设置 newsetting', '新增字段 product.warranty', '新建栏目 faq', '新增表单 ask（2 个字段）'], $made);
    same([$own, 0], [$a->one("SELECT * FROM forms WHERE code = 'feedback'"), (int) $a->value("SELECT count(*) FROM form_fields WHERE key = 'x'")], 'the form of the owner changed');
    $label = $names('Email');
    ksort($label);
    same([['email', 'email', 1, $label], ['text', 'textarea', 0]], [
        [...array_values($a->one("SELECT key, type, required FROM form_fields WHERE form_id = (SELECT id FROM forms WHERE code = 'ask') ORDER BY sort LIMIT 1")), array_column($a->all("SELECT lang, label FROM form_field_i18n WHERE field_id = (SELECT id FROM form_fields WHERE key = 'email' AND form_id = (SELECT id FROM forms WHERE code = 'ask')) ORDER BY lang"), 'label', 'lang')],
        array_values($a->one("SELECT key, type, required FROM form_fields WHERE form_id = (SELECT id FROM forms WHERE code = 'ask') ORDER BY sort LIMIT 1 OFFSET 1")),
    ], 'the form of the starter');
    same(1, (int) $a->value("SELECT count(*) FROM entries e JOIN columns c ON c.id = e.column_id WHERE c.slug = 'faq'"));

    // Again: nothing is made.
    $tables = starter_tables($a->db);
    same([], $a->change('starter', fn () => starter_import($a->db, $starter, $a->time())));
    same($tables, starter_tables($a->db));

    // The starter of basic names four languages: a site with a fifth is refused, with the language the starter lacks.
    $a->run("INSERT INTO languages (code, name, short, hreflang, html_lang, og_locale, sort, enabled, is_default) VALUES ('de', 'Deutsch', 'DE', 'de', 'de', 'de_DE', 99, 1, 0)");
    $dump = db_dump($a->db);
    same(303, $b->post('theme.use', [], ['theme' => 'basic', 'starter' => '1'])->status);
    $flash = $b->flashes();
    ok(str_contains($flash, '什么都没有保存') && preg_match('/[；：]de：/u', $flash) === 1, $flash);
    same($dump, db_dump($a->db), 'a refused starter saved something');
});

test('the starter of another theme, added to a site that has content, leaves the site able to build with its own theme and to come back to it', function () {
    $b = admin_browser('starter-live');
    $a = $b->admin;
    $p = $a->paths;
    $maxModel = (int) $a->value('SELECT max(id) FROM models');
    $maxColumn = (int) $a->value('SELECT max(id) FROM columns');
    $kept = fn () => [$a->all("SELECT id, list_template, item_template FROM models WHERE id <= $maxModel ORDER BY id"), $a->all("SELECT id, list_template, item_template FROM columns WHERE id <= $maxColumn ORDER BY id")];
    $names = ['en', 'zh', 'fr', 'es'];
    $have = array_column($a->all('SELECT code FROM languages ORDER BY sort'), 'code');
    ok(!array_diff($have, $names), 'the test needs a site whose languages basic names: ' . implode(', ', $have));
    // basic as it is for the languages of this site: its pages, none of the page templates the product model chose (products, product, category).
    theme_copy($p, 'basic-like', ['name' => 'Basic like', 'starter' => starter_without(theme_list($p['template'])['basic']['starter'], array_values(array_diff($names, $have)))]);
    same(303, $b->post('build')->status);
    $b->flashes();
    $templates = $kept();

    $menu = fn () => array_column($a->all('SELECT slug FROM columns WHERE parent_id IS NULL ORDER BY sort, id'), 'slug');
    $order = $menu();
    same(303, $b->post('theme.use', [], ['theme' => 'basic-like', 'starter' => '1'])->status);
    $flash = $b->flashes();
    ok(str_contains($flash, '已换成「Basic like」。已导入「Basic like」'), $flash);
    ok(is_file("{$p['out']}/news/hello/index.html"), 'the news of the starter has no page');
    same($order, array_slice($menu(), 0, count($order)), 'the import changed the order of the menu');
    $a->run("UPDATE settings SET value = 'maisom' WHERE key = 'theme'");
    same($templates, $kept(), 'the page templates of the models or sections changed');
    same(1, (int) $a->value("SELECT count(*) FROM columns WHERE slug = 'news'"));
    same(303, $b->post('build')->status);
    ok(str_contains($b->flashes(), '生成完成'), 'the site no longer builds with its own theme after the import');

    same(303, $b->post('theme.use', [], ['theme' => 'basic-like'])->status);
    $flash = $b->flashes(); ok(str_contains($flash, '已换成「Basic like」'), "the site did not change over: $flash");
    ok(is_file("{$p['out']}/news/hello/index.html"), 'the news of the starter has no page');
    same(303, $b->post('theme.use', [], ['theme' => 'maisom'])->status);
    ok(str_contains($b->flashes(), '已换成「MAISOM」'), 'the site did not come back to its own theme');
    same('maisom', $a->theme());
    same($templates, $kept());
});

test('a model that has entries keeps the page templates it chose; one without entries takes those of a starter', function () {
    $b = empty_browser('starter-templates');
    $a = $b->admin;
    $p = $a->paths;
    $starter = theme_list($p['template'])['basic']['starter'];
    $a->change('starter', fn () => starter_import($a->db, $starter, $a->time()));
    $templates = fn (string $key) => [$a->value("SELECT list_template FROM models WHERE key = '$key'"), $a->value("SELECT item_template FROM models WHERE key = '$key'")];
    same(['newslist', 'news'], $templates('news'));
    same(['list', 'item'], $templates('product'));

    // news has two entries, product none: the starter now names other templates for both.
    foreach ($starter['models'] as $i => $m) $starter['models'][$i] = ['list_template' => 'page', 'item_template' => 'page'] + $m;
    $made = $a->change('starter', fn () => starter_import($a->db, $starter, $a->time()));
    same(['内容模型「product」列表页模板换成 page', '内容模型「product」内容页模板换成 page'], $made);
    same(['page', 'page'], $templates('product'));
    same(['newslist', 'news'], $templates('news'));
});

test('a theme that lacks the pages newslist and news shows the news with list and item and says so; one without page.twig is not complete', function () {
    $b = empty_browser('no-news-pages');
    $a = $b->admin;
    $p = $a->paths;
    $basic = "{$p['template']}/basic";
    $a->change('starter', fn () => starter_import($a->db, theme_list($p['template'])['basic']['starter'], $a->time()));
    $a->run("INSERT OR REPLACE INTO settings (key, value) VALUES ('theme', 'basic')");
    ok(!preg_grep('/页面模板/u', theme_trial($a->db, $p, 'basic')), 'a complete theme gives a warning');
    unlink("$basic/pages/newslist.twig");
    unlink("$basic/pages/news.twig");
    $said = implode("\n", theme_trial($a->db, $p, 'basic'));
    ok(str_contains($said, '页面模板 newslist 在这套模板里没有，改用 list') && str_contains($said, '页面模板 news 在这套模板里没有，改用 item'), $said);
    unlink("$basic/pages/page.twig");
    same(['缺少 pages/page.twig'], theme_info($basic)['problems']);
});

test('Mili of the page heads of mili is the rig of doc/millie, with less motion respected', function () {
    if (!is_dir(dirname(ROOT) . '/dev/doc/millie')) return; // the public repository has no dev/
    require_once ROOT . '/mili/tools/millie.php';
    ok(millie_js(ROOT) === file_get_contents(ROOT . '/template/mili/assets/js/millie.js'), 'template/mili/assets/js/millie.js is not the rig of doc/millie: run php mili/tools/millie.php');
});

test('mili builds with its starter: the home page presents MILICMS, with the slides of 扩展 › 轮播图片, the download and nothing about the other software; GitHub, CNB, 开源地址 and the download show only with an address in their link label; a piece of software has a short page with one picture; 米莉APP in the menu leads to its own site; 关于我们 opens with the tip jar', function () {
    $b = empty_browser('mili-home');
    $a = $b->admin;
    $p = $a->paths;
    same(303, $b->post('theme.starter', [], ['theme' => 'mili'])->status);
    $b->flashes();
    $label = fn (string $key, string $value) => $a->run("INSERT INTO labels (key, type, description, value) VALUES (?, 'url', '', ?)", [$key, $value]);
    $build = function () use ($b) {
        same(303, $b->post('build')->status);
        $flash = $b->flashes();
        ok(str_contains($flash, '生成完成'), $flash);
    };
    $page = fn (string $at) => file_get_contents("{$p['out']}/{$at}index.html");
    $buttons = fn (string $html) => preg_match_all('~<a class="btn[^"]*" href="([^"]*)">(免费下载|下载 MILICMS|下载|GitHub|CNB|开源地址)</a>~', $html, $m) ? array_map(fn ($url, $name) => "$name $url", $m[1], $m[2]) : [];
    $label('cnb.milicms', '');
    same('mili', $a->theme(), 'mili is the theme of a new site');
    $build();

    // The banner: a slide for each picture of the group home, a dot for each; a slide's link opens the page of this language
    $home = $page('');
    $setting = fn (string $key) => htmlspecialchars($a->value("SELECT value FROM settings WHERE key = '$key'"));
    same(1, preg_match_all('~<h1[^>]*>([^<]+)</h1>~', $home, $h1));
    ok(str_contains($h1[1][0], 'MILICMS'), "the h1 of the home page: {$h1[1][0]}");
    foreach (['' => '/', 'en/' => '/en/'] as $at => $root) {
        preg_match_all('~<article class="slide">.*?<h2>([^<]+)</h2>.*?<a class="more" href="([^"]+)">.*?<img class="slide-pic" src="(/upload/media/[^"]+)"~s', $page($at), $slides);
        same(["{$root}#ai", "{$root}#admin", "{$root}#download"], $slides[2], "the links of the slides of $root");
        preg_match_all('~aria-label="\d\. ([^"]+)"~', $page($at), $dots);
        same($slides[1], $dots[1], 'a dot for each slide');
        foreach ($slides[3] as $src) ok(is_file($p['media'] . '/' . basename($src)), "$src is not in upload/media");
    }
    // The sections, each with the address the contents and the slides lead to; the other software is not on this page
    preg_match_all('~<section class="[^"]*" id="([a-z]+)"~', $home, $ids);
    same(['why', 'ai', 'tags', 'admin', 'build', 'seo', 'debugger', 'security', 'download', 'faq'], $ids[1], 'the sections of the home page');
    preg_match_all('~<a href="#([a-z]+)">~', $home, $toc);
    same($ids[1], $toc[1], 'the contents of the home page');
    foreach ($a->all("SELECT e.slug FROM entries e JOIN columns c ON c.id = e.column_id WHERE c.slug IN ('open-source', 'enterprise')") as $e) ok(!str_contains($home, "/{$e['slug']}/"), "the home page leads to {$e['slug']}");
    // What a tag writes is written by the tag itself, shown as text
    ok(str_contains($home, "&lt;a href=&quot;https://ai.mili.cc&quot;&gt;米莉APP&lt;/a&gt;") || str_contains($home, '&lt;a href="https://ai.mili.cc"&gt;米莉APP&lt;/a&gt;'), 'the demonstration of {nav} is not the menu of this site');
    ok(!preg_match('~\{label:|\bhome\.[a-z]+\d?\.[a-z]+~', preg_replace('~<(pre|code|table|dl)\b.*?</\1>~s', '', $home)), 'a tag or the code of a label is left on the home page');
    // Without any address the download buttons: the one of the banner leads to the section, the section has none
    same(['免费下载 #download'], $buttons($home), 'the buttons without an address');

    $label('github.milicms', 'https://github.com/example/milicms');
    $label('cnb.annual-lottery', 'https://cnb.cool/example/lottery');
    $build();
    same(['免费下载 #download', 'GitHub https://github.com/example/milicms', '下载 MILICMS https://github.com/example/milicms', 'GitHub https://github.com/example/milicms'], $buttons($page('')), 'the source is where to download without another address');
    same(['GitHub https://github.com/example/milicms'], $buttons($page('products/open-source/milicms/')));
    same(['CNB https://cnb.cool/example/lottery'], $buttons($page('products/open-source/annual-lottery/')));
    same([], $buttons($page('products/open-source/ad-self-service/')));
    $label('download.milicms', 'https://example.com/milicms.zip');
    $label('source.milicms', 'https://example.com/milicms-src');
    $label('source.annual-lottery', '');
    $build();
    $said = $buttons($page(''));
    same(['免费下载 https://example.com/milicms.zip', '下载 MILICMS https://example.com/milicms.zip'], array_values(preg_grep('/下载/u', $said)), 'both download buttons lead to the file');
    same(2, count(preg_grep('/^开源地址 https:..example.com.milicms-src$/u', $said)), 'the source button beside both');
    same(['下载 https://example.com/milicms.zip', '开源地址 https://example.com/milicms-src'], $buttons($page('products/open-source/')), 'the list of the open-source software: no button without an address');

    // The menu: MILICMS first, then the other software; 软件产品 opens its two sections; 米莉APP leads to its own site
    $menu = substr($home, strpos($home, '<ul class="menu">'), strpos($home, '</ul></nav>') - strpos($home, '<ul class="menu">'));
    preg_match_all('~<li(?: class="has-sub")?><a href="([^"]+)"(?: aria-current="page")?>(?!<strong)~', $menu, $m);
    same(['/manual/', '/cases/', '/changelog/', '/products/', 'https://ai.mili.cc', '/contact/'], $m[1], 'the order of the menu: no 首页, the logo goes home');
    ok(str_contains($home, '<a class="brand" href="/" title="首页">'), 'the logo does not go home');
    preg_match_all('~<li><a href="([^"]+)"><strong>~', $menu, $m);
    same(['/products/open-source/', '/products/enterprise/'], $m[1], 'the sections under 软件产品');
    ok(str_contains($page('app/'), 'location.replace("https://ai.mili.cc")'), 'the old address of 米莉APP does not lead to its site');

    // Each piece of software: one short page of the same template, what it is good at and one picture at most
    foreach ($a->all("SELECT e.slug, c.slug AS section FROM entries e JOIN columns c ON c.id = e.column_id WHERE c.slug IN ('open-source', 'enterprise')") as $e) {
        foreach (['', 'en/', 'fr/', 'es/'] as $at) {
            $html = $page("{$at}products/{$e['section']}/{$e['slug']}/");
            $where = "/{$at}{$e['slug']}";
            same(1, substr_count($html, '<h1'), "one h1 on $where");
            $body = substr($html, strpos($html, '<main'), strpos($html, '</main>') - strpos($html, '<main'));
            ok(preg_match_all('~<img [^>]*src="([^"]+)"~', $body, $img) <= 1, "$where has more than one picture");
            ok(preg_match('~<div class="prose points">\s*<p>.+?</p>\s*<ul>\s*(<li>.+?</li>\s*){3,4}</ul>~s', $body), "$where lacks its three or four points");
            $size = strlen($html) + array_sum(array_map(fn ($src) => filesize($p['media'] . '/' . basename($src)), $img[1]));
            ok($size < 60 * 1024, "$where weighs $size bytes with its picture");
        }
    }
    ok(str_contains($page('products/enterprise/oa/'), '<li><a href="/products/">软件产品</a></li>') && str_contains($page('products/enterprise/oa/'), '<li><a href="/">首页</a></li>'), 'the breadcrumb of OA');

    // 联系我们 is one page: 关于我们 first (the tip jar, then the page's text), the form below it
    $about = $page('contact/');
    $parts = array_map(fn ($at) => (int) strpos($about, $at), ['<h1>联系我们</h1>', '<h2>关于我们</h2>', '<figure class="thanks', 'class="prose"', '<h3>MILICMS 的由来</h3>', '<h2>联系我们</h2>', '<form class="message-form"', 'class="contact-ways"']);
    $order = $parts;
    sort($order);
    ok($parts[0] > 0 && $parts === $order, 'the parts of 联系我们: ' . implode(' ', $parts));
    ok(!is_dir("{$p['out']}/about") && str_contains($home, '<a class="more" href="/contact/">'), '关于我们 still has a page of its own, or the home page does not lead to it');
    ok(str_contains($about, '<img src="/template/mili/assets/img/mili-wx.jpg" alt="微信支付收款码" width="200" height="211"'), 'the tip jar lacks the WeChat Pay code');
    same([621, 655], array_slice(getimagesize("{$p['template']}/mili/assets/img/mili-wx.jpg"), 0, 2));

    // 联系我们: the form 网站留言 goes to /form.php of the same host, which keeps the message; what the company has not
    // filled in is not there.
    foreach (['' => ['留言已经收到，谢谢。', '（选填）'], 'en/' => ['We have received your message. Thank you.', '(optional)']] as $at => [$thanks, $optional]) {
        $contact = $page("{$at}contact/");
        ok(str_contains($contact, '<form class="message-form" id="form-message" method="POST" action="/form.php" data-endpoint="/form.php" data-success="' . $thanks . '"'), "the form of /{$at}contact/");
        preg_match_all('~<(?:input|textarea) id="form-message-[a-z]+" name="([a-z]+)"[^>]*?( required)?>~', $contact, $fields);
        same([['name', 'contact', 'company', 'message'], [' required', ' required', '', ' required']], [$fields[1], $fields[2]]);
        same(1, substr_count($contact, "<span>$optional</span>"));
        ok(preg_match('~<div class="form-code" hidden>\s*<input type="hidden" name="_token">.*? name="_code" [^>]*maxlength="' . CAPTCHA_DIGITS . '"~s', $contact), 'the form has no 验证码');
        ok(!preg_match('~<dt>[^<]*</dt><dd>(<a[^>]*></a>)?</dd>|<figure>|tel:~', substr($contact, (int) strpos($contact, 'class="contact-ways"'))), 'an empty way to reach the company');
    }
    $token = captcha_new($a)['token'];
    same(200, inbox_send($a, ['_form' => 'message', '_lang' => 'zh', 'name' => '张三', 'contact' => '13800000000', 'message' => '你好', '_token' => $token, '_code' => captcha_digits($a, strstr($token, '.', true))])->status);
    same(400, inbox_send($a, ['_form' => 'message', '_lang' => 'zh', 'name' => '张三', 'message' => '没有写怎么联系'])->status);
    $a->setSetting('company.phone', '+86 10 8888 8888');
    // The banner without a picture: the site's name and description, no buttons to turn slides
    $a->run('DELETE FROM slides');
    $build();
    ok(str_contains($page('contact/'), '<dt>电话</dt><dd><a href="tel:+861088888888">+86 10 8888 8888</a></dd>'), 'the phone of the company');
    $home = $page('');
    ok(str_contains($home, '<h2>' . $setting('siteName') . '</h2>') && !preg_match('~aria-label="\d\. ~', $home), 'the banner without slides');
});

test('mili shows every tag there is, and stays small: it is the theme to learn from, and it goes with every site', function () {
    $dir = ROOT . '/template/mili';
    $files = $all = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) $all[str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1))] = $f->getSize();
    foreach (array_keys($all) as $f) if (str_ends_with($f, '.twig')) $files[$f] = preg_replace('/\{#.*?#\}/s', '', file_get_contents("$dir/$f"));
    $text = implode("\n", $files);
    foreach ([...array_keys(CMS_LISTS), ...CMS_WORDS] as $word) ok(preg_match('/\{' . $word . '[\s}(]/', $text), "no template of mili uses {{$word}}");
    foreach (CMS_PAGE_TAGS as $kind) ok(str_contains($text, "{{$kind}:"), "no template of mili uses {{$kind}:…}");
    foreach ($files as $f => $code) if (str_starts_with($f, 'pages/')) ok(str_contains($code, '{include header}') && str_contains($code, '{include footer}'), "$f does not start with the header or end with the footer");
    foreach (array_keys($files) as $f) ok(str_starts_with(ltrim(file_get_contents("$dir/$f")), '{#') || $f === 'partials/header.twig', "$f does not say what it is for");
    $assets = array_filter($all, fn ($f) => str_starts_with($f, 'assets/'), ARRAY_FILTER_USE_KEY);
    ok(array_sum($assets) < 800 * 1024, 'the assets of mili weigh ' . array_sum($assets) . ' bytes');
    foreach ($assets as $f => $size) ok($size < 130 * 1024, "$f weighs $size bytes");
});

test('the address of a slide or a friend link that is a page of this site opens it in the language of the page: /manual/ is /en/manual/ on an English page; any other address stays as typed', function () {
    $b = empty_browser('own-link');
    $a = $b->admin;
    $p = $a->paths;
    // before the first build: a template is compiled once in this process
    file_put_contents("{$p['template']}/mili/pages/home.twig", "{include header}<b id=\"ai\"></b>{slide home}<a class=\"t\" href=\"[link]\">[i]</a>{/slide}{link friends}<a class=\"t\" href=\"[link]\">[name]</a>{/link}{include footer}");
    same(303, $b->post('theme.starter', [], ['theme' => 'mili'])->status);
    $b->flashes();
    $typed = ['/manual/', '/manual', '/', '/#ai', '/search/?q=x', '/products/enterprise/oa/#main', '/en/manual/', '/favicon.ico', 'https://example.com/manual/', 'mailto:a@example.com', ''];
    $image = $a->value('SELECT media_id FROM slides LIMIT 1');
    $a->run('DELETE FROM slides');
    foreach ($typed as $n => $link) {
        $a->run("INSERT INTO slides (grp, media_id, link, sort) VALUES ('home', ?, ?, ?)", [$image, $link, $n]);
        if ($link !== '') $a->run("INSERT INTO links (grp, name, url, sort) VALUES ('friends', ?, ?, ?)", ["n$n", $link, $n]);
    }
    same(303, $b->post('build')->status);
    ok(str_contains($flash = $b->flashes(), '生成完成'), $flash);
    $links = fn (string $at) => preg_match_all('~<a class="t" href="([^"]*)">~', file_get_contents("{$p['out']}/{$at}index.html"), $m) ? $m[1] : [];
    $en = ['/en/manual/', '/en/manual/', '/en/', '/en/#ai', '/en/search/?q=x', '/en/products/enterprise/oa/#main', '/en/manual/', '/favicon.ico', 'https://example.com/manual/', 'mailto:a@example.com'];
    same([...$en, ...$en], array_values(array_filter($links('en/'))));
    $zh = ['/manual/', '/manual/', '/', '/#ai', '/search/?q=x', '/products/enterprise/oa/#main', '/en/manual/', '/favicon.ico', 'https://example.com/manual/', 'mailto:a@example.com'];
    same([...$zh, ...$zh], array_values(array_filter($links(''))));
});

/** A zip in the scratch folder with these files (name => content). */
function make_zip(string $name, array $files): string
{
    $file = scratch('zips') . "/$name";
    $z = new ZipArchive();
    $z->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $as => $content) $z->addFromString((string) $as, $content);
    $z->close();
    return $file;
}

test('模板 导出, 导入 and 删除: a theme goes out as a zip and comes back as another, the site unchanged; one the site does not use can be deleted, the one in use cannot', function () {
    $b = admin_browser('theme-files');
    $a = $b->admin;
    $p = $a->paths;
    same(303, $b->post('build')->status);
    filecheck_accept($a, 'owner');
    $send = fn (string $file, string $as = '') => $b->post('theme.import', [], [], ['file' => [['name' => $as ?: basename($file), 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => filesize($file)]]]);
    $clean = fn () => array_sum(array_column(array_intersect_key(filecheck_run($a), FILECHECK_KINDS), 'count'));

    // 导出: the files a theme has, in its folder; not the notes and the hidden files beside them.
    file_put_contents("{$p['template']}/basic/notes.txt", 'mine');
    file_put_contents("{$p['template']}/basic/.htaccess", 'x');
    filecheck_accept($a, 'owner');
    $res = $b->get('theme.export', ['theme' => 'basic']);
    same([200, 'application/zip', 'attachment; filename="template-basic-' . theme_info("{$p['template']}/basic")['version'] . '.zip"'], [$res->status, $res->headers['Content-Type'], $res->headers['Content-Disposition']]);
    $zip = scratch('theme-zip') . '/a.zip';
    copy($res->file, $zip);
    $z = new ZipArchive();
    $z->open($zip);
    $names = array_map(fn ($i) => $z->getNameIndex($i), range(0, $z->numFiles - 1));
    $z->close();
    $files = array_values(array_filter(list_files("{$p['template']}/basic"), theme_file_ok(...)));
    same(array_map(fn ($f) => "basic/$f", $files), $names);
    same(404, $b->get('theme.export', ['theme' => '../basic'])->status);

    // 导入: a folder of its own beside the one there; the site and its theme as they were, no change of files to report.
    $out = tree($p['out']);
    same(303, $send($zip)->status);
    $flash = $b->flashes();
    ok(str_contains($flash, '已导入模板「Basic」，在 template/basic-2/。template/basic/ 已经有了，没有动它。') && !str_contains($flash, '没有放进去'), $flash);
    same($files, list_files("{$p['template']}/basic-2"));
    foreach ($files as $f) same(hash_file('sha256', "{$p['template']}/basic/$f"), hash_file('sha256', "{$p['template']}/basic-2/$f"), $f);
    same(['maisom', $out, 0], [$a->theme(), tree($p['out']), $clean()]);
    same([], glob(dirname($p['db']) . '/transfer-*'), 'a scratch folder is left');

    // In pieces, as admin.js sends a big one; without a folder in it, it is called after the zip.
    $flat = [];
    foreach ($files as $f) $flat[$f] = file_get_contents("{$p['template']}/basic/$f");
    $file = make_zip('x.zip', $flat);
    $bytes = file_get_contents($file);
    for ($at = 0; $at < strlen($bytes); $at += 20000) {
        $piece = scratch('piece') . '/part';
        file_put_contents($piece, substr($bytes, $at, 20000));
        $said = json_decode($b->post('theme.part', [], ['at' => (string) $at], ['part' => [['name' => 'part', 'tmp_name' => $piece, 'error' => UPLOAD_ERR_OK, 'size' => filesize($piece)]]])->body, true);
        same(['size' => min(strlen($bytes), $at + 20000)], $said);
    }
    same(303, $b->post('theme.import', [], ['uploaded' => '1', 'file_name' => '我的 New Theme (1).zip'])->status);
    ok(str_contains($b->flashes(), '在 template/new-theme-1/'), 'the name of the zip');
    same([], glob(dirname($p['db']) . '/upload-*'), 'the pieces are left');

    // Deeper in the zip, with what is no part of a theme beside it: that stays out, a program above all.
    $more = ['我的模板/说明.txt' => 'x', '__MACOSX/._x' => 'x'];
    foreach ($flat as $f => $content) $more["我的模板/Shop/$f"] = $content;
    foreach (['shell.php', 'assets/a.php', 'assets/a.php.jpg', 'assets/.htaccess', 'web.config', 'pages/x.php', 'assets/../../../../evil.css', '../evil.txt', 'README.md', 'assets/a.phtml', 'assets/a.svg'] as $f) $more["我的模板/Shop/$f"] = '<?php echo 1;';
    same(303, $send(make_zip('my.zip', $more))->status);
    $flash = $b->flashes();
    ok(str_contains($flash, '在 template/shop/。') && str_contains($flash, '压缩包里另有 12 个文件不是模板用的，没有放进去'), $flash);
    same($files, list_files("{$p['template']}/shop"));
    same([], array_values(array_filter(list_files(dirname($p['template'])), fn ($f) => str_contains($f, 'evil'))));

    // Refused, and nothing is there afterwards.
    $folders = scandir($p['template']);
    $bad = $flat;
    unset($bad['pages/item.twig']);
    $not = tempnam(sys_get_temp_dir(), 'z');
    file_put_contents($not, 'no zip');
    foreach ([[make_zip('a.zip', ['x.txt' => 'x']), '压缩包里没有 theme.json'], [make_zip('b.zip', ['a/theme.json' => '{}', 'b/theme.json' => '{}']), '不止一套模板'], [make_zip('c.zip', $bad), '这套模板不完整：缺少 pages/item.twig'],
        [make_zip('d.zip', $flat + ['Assets/css/x.css' => 'a', 'assets/css/A.css' => 'a', 'assets/css/a.css' => 'b']), '重复的文件'], [$not, '这不是压缩包']] as [$file, $says]) {
        same(303, $send($file)->status);
        $flash = $b->flashes();
        ok(str_contains($flash, '什么都没有导入。') && str_contains($flash, $says), "$says: $flash");
    }
    same($folders, scandir($p['template']));
    same([], glob(dirname($p['db']) . '/transfer-*'), 'a refused theme left its files');

    // 删除: everything in the folder; not the theme in use, none that is not there, nothing out of template/.
    foreach ([['maisom', '正在使用，不能删除'], ['nothing', '没有这个模板'], ['..', '没有这个模板'], ['../template/basic', '没有这个模板'], ['', '没有这个模板']] as [$theme, $says]) {
        same(303, $b->post('theme.delete', [], ['theme' => $theme])->status);
        ok(str_contains($b->flashes(), $says), $theme);
    }
    same($folders, scandir($p['template']));
    foreach (['basic', 'basic-2', 'new-theme-1'] as $theme) {
        same(303, $b->post('theme.delete', [], ['theme' => $theme])->status);
        ok(str_contains($b->flashes(), "（template/$theme/）") && !file_exists("{$p['template']}/$theme"), $theme);
    }
    unlink("{$p['template']}/shop/pages/item.twig"); // not complete any more: it can still go
    same(303, $b->post('theme.delete', [], ['theme' => 'shop'])->status);
    ok(!file_exists("{$p['template']}/shop"), 'a theme that is not complete stays');
    same([0, 'maisom', $out], [$clean(), $a->theme(), tree($p['out'])]);
    same(303, $b->post('build')->status);
    ok(str_contains($b->flashes(), '生成完成'), 'the site no longer builds');

    // The page: the starter only of the theme in use, no way to delete that one. Another role takes a theme away as a file, and neither brings one in nor deletes one.
    $body = $b->get('themes')->body;
    same([1, 1, 2, true], [substr_count($body, '<button disabled title="先使用这个模板'), substr_count($body, 'class="danger" disabled title="正在使用的模板不能删除"'), substr_count($body, 'class="danger"'), str_contains($body, 'data-dialog="theme-import"')]);
    $a->run('INSERT INTO users (username, password_hash, role_id, created_at) VALUES (?, ?, 2, ?)', ['editor', password_hash('correct horse battery', PASSWORD_DEFAULT), 'x']);
    $e = new Browser($b->root);
    same(303, $e->login('editor')->status);
    $body = $e->get('themes')->body;
    same([false, false, true], [str_contains($body, 'class="danger"'), str_contains($body, 'theme-import'), str_contains($body, 'theme.export')]);
    $folders = scandir($p['template']);
    same([403, 403, 200], [$e->post('theme.delete', [], ['theme' => 'mili'])->status, $e->post('theme.import', [], [], ['file' => [['name' => 'a.zip', 'tmp_name' => $zip, 'error' => UPLOAD_ERR_OK, 'size' => filesize($zip)]]])->status, $e->get('theme.export', ['theme' => 'mili'])->status]);
    same($folders, scandir($p['template']));
});
