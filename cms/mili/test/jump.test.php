<?php
// 跳转链接 of a column (修改栏目; column_jumps(), jump_addresses() of mili/app/addresses.php). Uses the helpers of admin.test.php.
declare(strict_types=1);

/** 修改栏目 of the column $slug sent with $change over what it has. */
function send_column(Browser $b, string $slug, array $change): Response
{
    $a = $b->admin;
    $c = $a->one('SELECT * FROM columns WHERE slug = ?', [$slug]);
    $form = $change + column_form($a, $c);
    foreach (['is_page', 'in_nav', 'link_new'] as $k) $form[$k] = $form[$k] ? '1' : '';
    return $b->post('column', ['id' => $c['id']], $form);
}

/** A test site with a section Press (news of the model product) of two sections, built; [browser, its admin, the reader of a page]. */
function jump_site(string $name): array
{
    $b = admin_browser($name);
    $a = $b->admin;
    $names = array_fill_keys(array_column($a->languages(), 'code'), 'Press');
    $model = (int) $a->value("SELECT id FROM models WHERE key = 'product'");
    $add = fn (string $slug, int $parent, string $title) => same(303, $b->post('column', [], ['parent' => $parent, 'model' => $model, 'slug' => $slug, 'is_page' => '1', 'in_nav' => '1', 'list_template' => 'category', 'item_template' => '',
        'name' => array_map(fn () => $title, $names)])->status, $slug);
    $add('press', 0, 'Press');
    $add('company-news', (int) $a->value("SELECT id FROM columns WHERE slug = 'press'"), 'Company news');
    $b->flashes();
    return [$b, $a, fn (string $path) => (string) @file_get_contents($a->paths['out'] . "$path/index.html")];
}

/** The build after a save was all right; its warnings, without the one on the example address of the test site. */
function jump_warnings(Admin $a): string
{
    $report = json_decode($a->state('last_build'), true);
    ok($report['ok'], 'the build failed: ' . ($report['error'] ?? ''));
    return implode("\n", preg_grep('/正式网址还是示例地址/', $report['warnings'] ?? [], PREG_GREP_INVERT));
}

test('跳转链接: a column leads to another site or to a page of this one, in each language its own; its own address leads there too, and it is as before once emptied', function () {
    [$b, $a, $page] = jump_site('jump');
    $moved = fn (string $path) => trim((string) @file_get_contents($a->paths['out'] . "$path/moved.txt"));
    $form = $b->get('column', ['id' => $a->value("SELECT id FROM columns WHERE slug = 'press'")])->body;
    ok(strpos($form, 'name="parent"') < strpos($form, 'name="link"') && strpos($form, 'name="link"') < strpos($form, 'name="model"'), 'the field is not between 上级栏目 and 模型');
    ok(str_contains($form, 'name="link" value=""') && str_contains($form, '<option value="/press/company-news/">Company news</option>'), 'not empty, or without the pages to choose from');
    $before = $page('/press');
    ok(str_contains($before, '<main') && $moved('/press') === '', 'no page of its own');

    // Another site: the same for each language; no page of its own in the sitemap, but the ones below it stay.
    same(303, send_column($b, 'press', ['link' => ' https://ai.example.org/a?x=1&y=2#z '])->status, $b->flashes());
    same('', jump_warnings($a));
    ok(!str_contains(file_get_contents($a->paths['out'] . '/sitemap.xml'), '/press/</loc>') && str_contains(file_get_contents($a->paths['out'] . '/sitemap.xml'), '/press/company-news/</loc>'), 'the sitemap');
    foreach (['', '/zh', '/fr'] as $l) {
        same('302 https://ai.example.org/a?x=1&y=2#z', $moved("$l/press"));
        ok(str_contains($page("$l/press"), '<script>location.replace("https://ai.example.org/a?x=1\u0026y=2#z")</script>') && str_contains($page("$l/press"), '0;url=https://ai.example.org/a?x=1&amp;y=2#z"'), 'the page for a host without rules');
        ok(str_contains($page("$l/press/company-news"), 'href="https://ai.example.org/a?x=1&amp;y=2#z"') && !str_contains($page("$l/press/company-news"), "href=\"$l/press/\""), 'the breadcrumb below it');
    }
    // What the tags say of it.
    $site = load_site($a->db);
    $press = array_column($site['columns'], null, 'slug')['press'];
    same(array_fill_keys(['en', 'zh', 'fr'], 'https://ai.example.org/a?x=1&y=2#z'), $press['jump']);
    $b2 = $b->get('columns')->body;
    ok(str_contains($b2, 'title="跳转到 https://ai.example.org/a?x=1&amp;y=2#z"'), '栏目 does not mark it');

    // A page of this site, typed short: each language goes to its own, and the short address works as well.
    foreach (['company-news', '/company-news', '/company-news/', 'https://www.example.com/press/company-news/', 'http://example.com/company-news'] as $typed) {
        same(303, send_column($b, 'press', ['link' => $typed])->status, "$typed: " . $b->flashes());
        same(['302 /press/company-news/', '302 /zh/press/company-news/', '302 /fr/press/company-news/'], [$moved('/press'), $moved('/zh/press'), $moved('/fr/press')], $typed);
    }
    same('/company-news/', (function () use ($b, $a) { send_column($b, 'press', ['link' => 'company-news']); return $a->value("SELECT link FROM columns WHERE slug = 'press'"); })());
    same(['302 /press/company-news/', '302 /fr/press/company-news/'], [$moved('/company-news'), $moved('/fr/company-news')], 'the short address');
    ok(str_contains($page('/zh/press'), 'location.replace("/zh/press/company-news/")'), 'the page for a host without rules');
    same('', jump_warnings($a));
    // One language for all, the home page, a part of a page.
    foreach (['/fr/press/company-news/' => ['/fr/press/company-news/', '/fr/press/company-news/'], '/' => ['/', '/zh/'], '/products/?a=1#b' => ['/products/?a=1#b', '/zh/products/?a=1#b'], '/zh/' => ['/zh/', '/zh/']] as $typed => $to) {
        same(303, send_column($b, 'press', ['link' => $typed])->status, "$typed: " . $b->flashes());
        same(array_map(fn ($t) => "302 $t", $to), [$moved('/press'), $moved('/zh/press')], $typed);
        jump_warnings($a);
    }
    same('', $moved('/company-news'));

    // Emptied: the page is back, letter for letter.
    same(303, send_column($b, 'press', ['link' => ''])->status);
    same([$before, ''], [$page('/press'), $moved('/press')]);
});

test('跳转链接: refused when no page is there, when it leads back to itself and when it is no web address; nothing is saved then', function () {
    [$b, $a] = jump_site('jump-wrong');
    $was = $a->all('SELECT * FROM columns');
    foreach (['/nowhere/' => '没有 /nowhere/ 这个页面', '/press/' => '回到了这个栏目自己', 'press' => '回到了这个栏目自己', 'https://www.example.com/zh/press/?a=1' => '回到了这个栏目自己', 'http://example.com/press' => '回到了这个栏目自己',
        'javascript:alert(1)' => '站外的填完整网址', '//evil.example/' => '站外的填完整网址', '/\\evil.example/' => '站外的填完整网址', 'mailto:a@example.com' => '站外的填完整网址', 'ai.example.org' => '站外的填完整网址', 'ftp://x/' => '站外的填完整网址',
        '/../../mili/config.php' => '没有 /../../mili/config.php 这个页面', '/admin/' => '没有 /admin/ 这个页面', 'https://' . str_repeat('a', 1000) => '站外的填完整网址'] as $link => $why) {
        $res = send_column($b, 'press', ['link' => $link, 'name' => array_fill_keys(['en', 'zh', 'fr'], 'Changed')]);
        same(422, $res->status, $link);
        ok(str_contains(html_entity_decode($res->body), $why) && str_contains(html_entity_decode($res->body), 'value="' . $link), "$link: " . trim(strip_tags(implode(' ', preg_grep('/error/', explode("\n", $res->body))))));
    }
    same($was, $a->all('SELECT * FROM columns'));
    ok(!$a->value("SELECT 1 FROM column_i18n WHERE name = 'Changed'"), 'a part was saved');
    // Through a second one, and a third; a chain that ends goes straight to its end.
    same(303, send_column($b, 'press', ['link' => '/company-news/'])->status);
    ok(str_contains(send_column($b, 'company-news', ['link' => '/press/'])->body, '回到了这个栏目自己'), 'a circle of two');
    same(303, send_column($b, 'company-news', ['link' => 'https://news.example.org/'])->status);
    same('302 https://news.example.org/', trim(file_get_contents($a->paths['out'] . '/zh/press/moved.txt')));
    jump_warnings($a);
    // An address with other letters goes into the header as such an address does.
    same(303, send_column($b, 'press', ['link' => 'https://例子.example/关于?名=1'])->status);
    same('302 https://%E4%BE%8B%E5%AD%90.example/%E5%85%B3%E4%BA%8E?%E5%90%8D=1', trim(file_get_contents($a->paths['out'] . '/press/moved.txt')));
});

test('跳转链接: circles and other rubbish of a restored backup stop no build and lead nowhere', function () {
    [$b, $a, $page] = jump_site('jump-rubbish');
    $set = fn (string $slug, string $link) => $a->run('UPDATE columns SET link = ? WHERE slug = ?', [$link, $slug]);
    $lost = fn () => array_intersect_key(array_column(load_site($a->db)['columns'], 'jump', 'slug'), ['press' => 1, 'company-news' => 1, 'home-decor' => 1, 'accessories' => 1]);
    $set('press', '/company-news/');
    $set('company-news', '/home-decor/');
    $set('home-decor', '/press/');
    $set('accessories', '/press/'); // leads into the circle: the page it names is there
    $jumps = $lost();
    same([null, null, null, '/zh/press/'], [$jumps['press'], $jumps['company-news'], $jumps['home-decor'], $jumps['accessories']['zh']]);
    $b->post('build');
    ok(substr_count(jump_warnings($a), '回到了这个栏目自己') === 3 && str_contains($page('/press'), '<main'), 'the pages of a circle');
    foreach (["https://a.example/\r\nSet-Cookie: x=1", 'javascript:alert(1)', "/a b", '"><script>', 'https://a.example/"><script>alert(1)</script>'] as $i => $link) {
        $set('press', $link);
        $b->post('build');
        $warned = jump_warnings($a);
        ok($i === 4 || str_contains($warned, '栏目 press 的跳转链接没有用上'), $link);
        ok(!str_contains($page('/press'), '<script>alert') && !str_contains($page('/press/company-news'), '<script>alert') && !str_contains($page('/press'), 'javascript:'), "$link reached the page");
    }
});

test('跳转链接: the page it leads to may get another address, go to 回收站 or change its section; the site is still built', function () {
    [$b, $a, $page] = jump_site('jump-later');
    $to = fn (string $path) => trim((string) @file_get_contents($a->paths['out'] . "$path/moved.txt"));
    $e = $a->one("SELECT e.id, e.slug FROM entries e JOIN columns c ON c.id = e.column_id WHERE c.slug = 'fans' AND e.status = 'published' LIMIT 1");
    same(303, send_column($b, 'press', ['link' => "/{$e['slug']}/"])->status, $b->flashes());
    same("302 /products/smart-appliances/{$e['slug']}/", $to('/press'));
    same(303, send_column($b, 'press', ['link' => "/products/smart-appliances/{$e['slug']}/"])->status, $b->flashes());
    same(303, $b->post('entry', ['id' => $e['id']], ['slug' => 'renamed-fan', 'status' => 'published'] + entry_form($a, (int) $e['id']))->status, $b->flashes());
    same(['302 /products/smart-appliances/renamed-fan/', ''], [$to('/press'), jump_warnings($a)]);
    same(303, $b->post('entry.delete', ['id' => $e['id']])->status);
    ok(str_contains(jump_warnings($a), '栏目 press 的跳转链接没有用上，先打开它自己的页面') && $to('/press') === '' && str_contains($page('/press'), '<main'), 'its own page');
    ok(str_contains($b->get('home')->body, '跳转链接没有用上'), 'the dashboard says nothing');
    same(422, send_column($b, 'press', [])->status, 'saved again with an address that leads nowhere');
});

test('跳转链接: a column that only groups and a single page can have one; what a template links to on their page stops no build', function () {
    [$b, $a, $page] = jump_site('jump-kinds');
    // contact has no page: its place is #contact on the home page, where templates link to it as well.
    same(303, send_column($b, 'contact', ['link' => '/press/'])->status, $b->flashes());
    ok(str_contains($page(''), 'href="/press/"') && str_contains($page('/zh'), 'href="/zh/press/"'), 'the menu of the home page');
    same('', jump_warnings($a));
    same(303, send_column($b, 'fans', ['link' => 'https://fans.example.org/'])->status, $b->flashes());
    ok(str_contains(jump_links($a, '{sort:link fans}'), 'https://fans.example.org/'), 'a column without a page');
    // A part of the page of a column that leads elsewhere is where that one leads.
    same(303, send_column($b, 'home-decor', ['link' => 'https://home.example.org/'])->status, $b->flashes());
    same('https://home.example.org/', jump_links($a, '{sort:link tableware}'));
    same('https://home.example.org/#about', jump_links($a, '{sort:link home-decor}#about'));
    // Links in texts to a part of its old page: the page goes on, the part is gone, the site is built.
    same(303, send_column($b, 'home-decor', ['link' => '/press/'])->status, $b->flashes());
    same('', jump_warnings($a));

    // A new single page with one: nothing to write, back to its settings.
    $single = (int) $a->value("SELECT id FROM models WHERE kind = 'single' LIMIT 1");
    $res = $b->post('column', ['model' => $single], ['parent' => 0, 'model' => $single, 'slug' => 'app', 'is_page' => '1', 'in_nav' => '1', 'link' => 'https://ai.example.org', 'name' => array_fill_keys(['en', 'zh', 'fr'], 'App')]);
    $id = (int) $a->value("SELECT id FROM columns WHERE slug = 'app'");
    same([303, "?r=column&id=$id"], [$res->status, $res->headers['Location'] ?? '']);
    same('', jump_warnings($a));
    ok(!str_contains((string) @file_get_contents($a->paths['out'] . '/sitemap.xml'), '/app/</loc>'), 'the sitemap');
    $entry = (int) $a->value('SELECT id FROM entries WHERE column_id = ?', [$id]);
    ok(str_contains($b->get('entry', ['id' => $entry])->body, '这个单页设了跳转链接'), 'its content does not say that nobody sees it');
    ok(str_contains($b->get('pages')->body, 'title="跳转到 https://ai.example.org"'), '单页 does not mark it');
    $site = load_site($a->db);
    ok(!str_contains((new Pages("{$a->paths['template']}/" . $a->theme(), $site))->searchIndex('en'), 'ai.example.org'), 'the search finds a page that is not there');
});

/** What $tags become on a page of the site in English. */
function jump_links(Admin $a, string $tags): string
{
    $dir = scratch('jump-theme');
    copy_tree("{$a->paths['template']}/" . $a->theme(), $dir);
    write_file("$dir/pages/t.twig", $tags);
    $site = load_site($a->db);
    return trim((new Pages($dir, $site))->render('pages/t.twig', page_vars($site, array_column($site['languages'], null, 'code')['en']) + ['route' => '']));
}

test('跳转链接 › 打开方式: in the current page unless 新页面打开 is chosen; then every link to the column opens a new one, whatever the theme writes', function () {
    [$b, $a, $page] = jump_site('jump-new');
    $new = ' target="_blank" rel="noopener"';
    $form = fn () => $b->get('column', ['id' => $a->value("SELECT id FROM columns WHERE slug = 'press'")])->body;
    $stored = fn () => (int) $a->value("SELECT link_new FROM columns WHERE slug = 'press'");
    $chosen = fn () => preg_match('/name="link_new" value="(\d)" checked>/', $form(), $m) ? $m[1] : '';
    ok(strpos($form(), 'name="link"') < strpos($form(), 'name="link_new"') && strpos($form(), 'name="link_new"') < strpos($form(), 'name="model"'), 'the choice is not below the link');
    $links = fn (string $path, string $to) => preg_match_all('~<a\b[^>]*\shref="' . preg_quote($to, '~') . '"[^>]*>~', $page($path), $m) ? $m[0] : [];
    $to = 'https://ai.example.org/';

    // As before until it is chosen, and without a link there is nothing to choose.
    same(303, send_column($b, 'press', ['link' => $to])->status, $b->flashes());
    same(['0', 0], [$chosen(), $stored()]);
    $was = $links('/press/company-news', $to);
    ok(count($was) >= 2 && !str_contains(implode($was), 'target'), implode("\n", $was)); // the menu and the breadcrumb
    ok(str_contains($b->get('columns')->body, "title=\"跳转到 $to\""), 'the mark in 栏目');
    same(303, send_column($b, 'press', ['link' => '', 'link_new' => true])->status, $b->flashes());
    same(['0', 0], [$chosen(), $stored()], 'chosen without a link');
    ok(!str_contains($b->get('columns')->body, 'jump-mark'), 'a mark without a link');

    same(303, send_column($b, 'press', ['link' => $to, 'link_new' => true])->status, $b->flashes());
    same(['1', 1], [$chosen(), $stored()]);
    same('', jump_warnings($a));
    foreach (['', '/zh', '/fr'] as $l) {
        $now = $links("$l/press/company-news", $to);
        same(count($was), count($now));
        foreach ($now as $tag) same(1, substr_count($tag, "href=\"$to\"$new"), $tag);
    }
    ok(!str_contains(implode($links('/press/company-news', '/press/company-news/')), 'target'), 'the column below it opens a new page as well');
    foreach (['columns', 'pages'] as $r) same($r === 'columns' ? 1 : 0, substr_count($b->get($r)->body, "title=\"跳转到 {$to}（新页面打开）\""), "the mark in $r");
    // Its own address leads on in the page it is opened in: that is not a link of this site.
    same("302 $to", trim(file_get_contents($a->paths['out'] . '/press/moved.txt')));

    // Whatever way a theme writes a link to it.
    $n = "<a href=\"$to\"$new";
    foreach ([
        '<a href="{sort:link press}">x</a>' => "$n>x</a>",
        "<a class='y' href='{sort:link press}' id=z>x</a>" => "<a class='y' href='$to'$new id=z>x</a>",
        '<a href={sort:link press}>x</a>' => "<a href=$to$new>x</a>",
        '<a href={sort:link press} id=z>x</a>' => "<a href=$to$new id=z>x</a>",
        "<a href=\"{sort:link press}\"\n id=z>x</a>" => "$n\n id=z>x</a>",
        '<A HREF="{sort:link press}#part">x</A>' => "<A HREF=\"$to#part\"$new>x</A>",
        '<a href="{sort:link press default=/none/}">x</a>' => "$n>x</a>",
        '<a href="{sort:link press}" rel="nofollow">x</a>' => "<a href=\"$to\" target=\"_blank\" rel=\"nofollow\">x</a>", // of two the browser takes the first
        '<a href="{sort:link press}" target="_self">x</a>' => "<a href=\"$to\" target=\"_self\">x</a>", // the theme's own word
        '<a href="{sort:link press}"{if 1 = 1} target="_top"{/if}>x</a>' => "<a href=\"$to\" target=\"_top\">x</a>",
        '<a href="{sort:link press}" data-target="x">x</a>' => "$n data-target=\"x\">x</a>",
        '<a title="{sort:link press}" href="/x/">x</a>' => "<a title=\"$to\" href=\"/x/\">x</a>",
        '<a data-href="{sort:link press}" href="/x/">x</a>' => "<a data-href=\"$to\" href=\"/x/\">x</a>",
        '<link rel="next" href="{sort:link press}">' => "<link rel=\"next\" href=\"$to\">",
        '<form action="{sort:link press}"></form>' => "<form action=\"$to\"></form>",
        '<p>{sort:link press}</p>' => "<p>$to</p>",
        '{nav press}<a href="[link]">[name]</a><a href="[parentlink]">[parentname]</a><a href="[toplink]">[topname]</a>{/nav}'
            => "<a href=\"/press/company-news/\">Company news</a>$n>Press</a>$n>Press</a>",
        '{sort press as=p}{nav}{if [p:scode] = [nav:scode]}<a href="[p:link]">[p:name]</a>{/if}{/nav}{/sort}' => "$n>Press</a>",
        '{sort press}<a href="[link lang=zh]">x</a>{/sort}' => "$n>x</a>",
        '<a href="{sort:link}">x</a>|<a href="{content:link}">y</a>|<a href="{content:sortlink}">z</a>' => '||', // a page without a column
    ] as $tags => $html) same($html, jump_links($a, $tags), $tags);
    // The breadcrumb, the program's and the theme's own; what search engines read has no such thing.
    $site = load_site($a->db);
    $c = array_column($site['columns'], null, 'slug');
    write_file("{$a->paths['template']}/" . $a->theme() . '/pages/zz.twig', "{page:position}|{position}{if [active]}[name]{else}<a href=\"[link]\">[name]</a>{/if}{/position}");
    $crumbs = explode('|', (new Pages("{$a->paths['template']}/" . $a->theme(), $site))->render('pages/zz.twig', ['column' => $c['company-news'], 'trail' => [$c['press'], $c['company-news']], 'route' => 'press/company-news/']
        + page_vars($site, array_column($site['languages'], null, 'code')['en'])));
    unlink("{$a->paths['template']}/" . $a->theme() . '/pages/zz.twig');
    ok(str_contains($crumbs[0], '<a href="/">Home</a>') && str_contains($crumbs[0], "$n>Press</a>"), $crumbs[0]);
    same("$n>Press</a>Company news", trim($crumbs[1]));

    // A column that is a part of its page goes where it goes, as it goes; a column below with a link of its own does not.
    $parent = (int) $a->value("SELECT id FROM columns WHERE slug = 'press'");
    $a->run("UPDATE columns SET is_page = 0 WHERE slug = 'company-news'");
    same("$n>x</a>", jump_links($a, '<a href="{sort:link company-news}">x</a>'));
    $a->run("UPDATE columns SET link = 'https://b.example.org/' WHERE slug = 'company-news'");
    same('<a href="https://b.example.org/">x</a>', jump_links($a, '<a href="{sort:link company-news}">x</a>'));
    // One whose link leads nowhere is as one without.
    $a->run("UPDATE columns SET link = '/nowhere/' WHERE id = ?", [$parent]);
    same('<a href="/press/">x</a>', jump_links($a, '<a href="{sort:link press}">x</a>'));

    // The link of a list of entries and of a single page: that of its column.
    $single = (int) $a->value("SELECT id FROM models WHERE kind = 'single' LIMIT 1");
    $b->post('column', ['model' => $single], ['parent' => 0, 'model' => $single, 'slug' => 'app', 'is_page' => '1', 'in_nav' => '1', 'link' => $to, 'link_new' => '1', 'name' => array_fill_keys(['en', 'zh', 'fr'], 'App')]);
    same(1, substr_count($b->get('pages')->body, "title=\"跳转到 {$to}（新页面打开）\""), 'the mark in 单页');
    same("$n>App</a>", jump_links($a, '{content app}<a href="[link]">[title]</a>{/content}'));
    $a->run("UPDATE columns SET link = ?, link_new = 1 WHERE slug = 'fans'", [$to]);
    $e = $a->one("SELECT e.slug FROM entries e JOIN columns c ON c.id = e.column_id WHERE c.slug = 'fans' AND e.status = 'published' ORDER BY e.sort, e.id LIMIT 1");
    same("<a href=\"/products/smart-appliances/{$e['slug']}/\">x</a>$n>y</a>", jump_links($a, '{list fans num=1}<a href="[link]">x</a><a href="[sortlink]">y</a>{/list}'));
    // A field of a model called as a value of a column is: the field, whose address is of no column.
    $model = (int) $a->value("SELECT model_id FROM columns WHERE slug = 'fans'");
    $field = $a->run("INSERT INTO model_fields (model_id, key, name, type, lang_mode, sort) VALUES (?, 'parentlink', 'Shop', 'url', 'shared', 99)", [$model]);
    $a->run("INSERT INTO entry_values (entry_id, field_id, lang, value) SELECT id, ?, '', 'https://shop.example.org/' FROM entries WHERE slug = ?", [$field, $e['slug']]);
    same('<a href="https://shop.example.org/">x</a>', jump_links($a, '{list fans num=1}<a href="[parentlink]">x</a>{/list}'));
});

test('跳转链接: 导出, 导入, 回收站 and 保存全部 keep it and how it opens', function () {
    [$b, $a] = jump_site('jump-io');
    $id = fn () => (int) $a->value("SELECT id FROM columns WHERE slug = 'company-news'");
    $link = fn () => $a->value("SELECT link || CASE link_new WHEN 1 THEN ' new' ELSE '' END FROM columns WHERE slug = 'company-news'");
    same(303, send_column($b, 'company-news', ['link' => 'https://news.example.org/', 'link_new' => true])->status);
    $csv = $b->get('columns.export')->body;
    ok(str_contains($csv, '跳转链接(link),新页面打开(link_new)') && str_contains($csv, 'https://news.example.org/,是'), '导出');
    same(1, preg_match_all('/,(?:是|否)\r\n/', $csv), 'columns without a link say how they open');
    same(303, $b->post('columns', [], ['names' => 'en', 'col' => [$id() => ['name' => 'Other name']]])->status);
    same(['https://news.example.org/ new', 'Other name'], [$link(), $a->value("SELECT name FROM column_i18n WHERE lang = 'en' AND column_id = ?", [$id()])]);
    same(303, $b->post('column.delete', ['id' => $id()])->status);
    same(303, $b->post('trash', ['of' => 'columns', 'id' => $a->value("SELECT id FROM history WHERE kind = 'column'")], ['do' => 'restore'])->status);
    same('https://news.example.org/ new', $link(), $b->flashes());
    same(303, $b->post('column.delete', ['id' => $id()])->status);
    $import = function (string $text) use ($b): string {
        $b->flashes();
        write_file($path = scratch('jump-file') . '/栏目.csv', $text);
        same(303, $b->post('columns.import', [], [], ['file' => [upload($path)]])->status);
        return $b->flashes();
    };
    $lines = explode("\r\n", $csv);
    foreach (['是' => ' new', '否' => '', '' => ''] as $said => $new) { // and a file of before, without that part
        $import(str_replace('https://news.example.org/,是', "https://news.example.org/,$said", $csv));
        same("https://news.example.org/$new", $link(), "新页面打开 = $said");
        same(303, $b->post('column.delete', ['id' => $id()])->status);
    }
    $import(implode("\r\n", array_map(fn ($l) => preg_replace('/,[^,]*\z/', '', $l), $lines)));
    same('https://news.example.org/', $link(), 'a file without 新页面打开');
    same(303, $b->post('column.delete', ['id' => $id()])->status);
    ok(str_contains($said = $import(str_replace('https://news.example.org/,是', 'https://news.example.org/,新', $csv)), '新页面打开(link_new) 要写 是 或 否'), $said);
    same(0, $id(), 'imported all the same');
    $import(str_replace('https://news.example.org/,是', ',是', $csv));
    same('', $link(), 'opens a new page without a link');
    same(303, $b->post('column.delete', ['id' => $id()])->status);
    foreach (['javascript:alert(1)' => 'link 不对', '/nowhere/' => '没有 /nowhere/ 这个页面'] as $bad => $why) ok(str_contains($said = $import(str_replace('https://news.example.org/', $bad, $csv)), $why), $said);
    same(0, $id(), 'imported all the same');
});

test('mili/public/moved.php: 302 to the address of a 跳转链接, on this site or another, and to nothing else', function () {
    $d = scratch('jump-moved');
    foreach (['router.php', 'public/moved.php', 'public/closed.php'] as $f) write_file("$d/mili/$f", (string) file_get_contents(ROOT . "/mili/$f"));
    write_file("$d/html/404.html", 'lost page');
    $to = ['out' => '302 https://ai.example.org/a?x=1#z', 'in' => '302 /zh/news/?a=1#b', 'home' => '302 /', 'evil1' => '302 //evil.example/', 'evil2' => '302 javascript:alert(1)', 'evil3' => "302 https://a.example/\r\nSet-Cookie: x=1", 'evil4' => '302 /\\evil.example/', 'evil5' => 'https://evil.example/', 'evil6' => '302 https:///x', 'evil7' => '302 '];
    foreach ($to as $n => $s) write_file("$d/html/$n/moved.txt", "$s\n");
    $port = random_int(20000, 40000);
    $p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', 'html', 'mili/router.php'], [['pipe', 'r'], ['file', "$d/out.log", 'w'], ['file', "$d/err.log", 'w']], $pipes, $d);
    try {
        for ($i = 0; $i < 50 && !($s = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1)); $i++) usleep(100000);
        foreach ($to as $n => $s) {
            $s = stream_socket_client("tcp://127.0.0.1:$port", $errno, $error, 2);
            fwrite($s, "GET /$n/?utm=1 HTTP/1.0\r\nHost: localhost:$port\r\n\r\n");
            $head = explode("\r\n\r\n", (string) stream_get_contents($s))[0];
            $good = ['out' => 'https://ai.example.org/a?x=1#z', 'in' => '/zh/news/?a=1#b', 'home' => '/'][$n] ?? null;
            same($good === null ? [404, ''] : [302, $good], [(int) substr($head, 9, 3), preg_match('/^Location: (.*?)\r?$/mi', $head, $m) ? $m[1] : ''], $n);
            if ($good !== null) ok(str_contains($head, 'Cache-Control: no-cache'), 'a browser would keep it after the owner has taken it back');
        }
    } finally {
        proc_terminate($p);
        proc_close($p);
    }
});

test('跳转链接: 预览 of a single page shows its own content; the breadcrumb for search engines has the address it leads to; a closed site leads nowhere else', function () {
    [$b, $a, $page] = jump_site('jump-shown');
    $single = (int) $a->value("SELECT id FROM models WHERE kind = 'single' LIMIT 1");
    $b->post('column', ['model' => $single], ['parent' => 0, 'model' => $single, 'slug' => 'app', 'is_page' => '1', 'in_nav' => '1', 'link' => 'https://ai.example.org/', 'name' => array_fill_keys(['en', 'zh', 'fr'], 'App')]);
    $entry = (int) $a->value("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id WHERE c.slug = 'app'");
    $form = entry_form($a, $entry);
    $form['f']['title']['en'] = 'Title of the app';
    $res = $b->post('entry.preview', ['id' => $entry], $form + ['lang' => 'en']);
    ok($res->status === 200 && str_contains($res->body, 'Title of the app') && !str_contains($res->body, 'location.replace'), "$res->status " . mb_substr(strip_tags($res->body), 0, 300));

    // The breadcrumb of a page below two that lead elsewhere, on this site and on another.
    same(303, send_column($b, 'press', ['link' => 'https://news.example.org/a'])->status);
    $site = load_site($a->db);
    $c = array_column($site['columns'], null, 'slug');
    $pages = new Pages("{$a->paths['template']}/" . $a->theme(), $site);
    write_file("{$a->paths['template']}/" . $a->theme() . '/pages/zz.twig', "{page:schema}\n{position}[position:link] {/position}");
    $html = $pages->render('pages/zz.twig', ['column' => $c['company-news'], 'trail' => [$c['press'], $c['company-news']], 'route' => 'press/company-news/'] + page_vars($site, array_column($site['languages'], null, 'code')['fr']));
    ok(preg_match('#<script type="application/ld\+json">([^<]*)</script>(.*)$#s', $html, $m) === 1, $html);
    $items = array_column(array_values(array_filter(json_decode($m[1], true)['@graph'], fn ($n) => $n['@type'] === 'BreadcrumbList'))[0]['itemListElement'], 'item');
    same(['https://news.example.org/a', 'https://www.example.com/fr/press/company-news/'], array_slice($items, -2));
    ok(str_ends_with(trim($m[2]), 'https://news.example.org/a /fr/press/company-news/'), $m[2]);
    unlink("{$a->paths['template']}/" . $a->theme() . '/pages/zz.twig');

    // Closed: its page is covered like any other, for a host without rules. Open again: as before.
    $was = $page('/press');
    ok(str_contains($was, 'news.example.org'), 'not built');
    set_site_closed($a, true);
    ok(str_contains($page('/press'), COVER_MARK) && !str_contains($page('/press'), 'news.example.org'), 'a closed site leads on');
    set_site_closed($a, false);
    same($was, $page('/press'));
});
