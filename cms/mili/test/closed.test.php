<?php
// 网站状态 (closed.php): the site closes and opens at once, on every host; its closed page and its 404 page.
declare(strict_types=1);

test('网站状态: closed, every page of html/ is covered and the closed page is there; opened, every file is as it was; without a build', function () {
    $b = admin_browser('site-closed');
    $a = $b->admin;
    $out = $a->paths['out'];
    same(303, $b->post('build')->status);
    $b->flashes();
    $files = function () use ($out): array {
        $list = list_files($out);
        return array_combine($list, array_map(fn ($f) => hash_file('sha256', "$out/$f"), $list));
    };
    $before = $files();
    ok(isset($before['404.html']) && !isset($before['closed.html']), 'no 404 page, or a closed page on an open site');
    $form = fn (array $more = []) => $more + ['set' => [], 'text' => [], 'lang' => []];
    $version = $a->state('content_version');
    $page = $b->get('settings')->body;
    ok(preg_match('/name="closed" value="0" checked/', $page) === 1 && str_contains($page, '关站提示'), 'no switch');
    ok(!str_contains($page, '网站已关闭'), 'the top bar says closed');

    same(303, $b->post('settings', [], $form(['closed' => '1', 'lang' => ['closed' => ['en' => "Back on <b>Monday</b>.\n\nSee you!"]]]))->status);
    ok(str_contains($b->flashes(), '网站已经关闭'), 'not said');
    ok(str_contains($b->get('settings')->body, '网站已关闭') && !preg_match('/name="closed" value="0" checked/', $b->get('settings')->body), 'the page still says open');
    same($version, $a->state('content_version'), 'closing asks for a build');
    $now = $files();
    $shown = (string) file_get_contents("$out/closed.html");
    ok(str_contains($shown, 'Back on &lt;b&gt;Monday&lt;/b&gt;.</p>') && str_contains($shown, '<p class="say">See you!</p>') && str_contains($shown, system_words('zh')['say']), 'the text of the closed page');
    foreach ($now as $rel => $hash) {
        if (closed_cover($rel) === '' || $before[$rel] === hash('sha256', BLANK_PAGE)) same($rel === 'closed.html' ? hash('sha256', $shown) : $before[$rel], $hash, "$rel changed");
        else same(closed_cover($rel), file_get_contents("$out/$rel"), "$rel is not covered");
    }
    ok(count(list_files($a->paths['offline'])) > 20, 'nothing waits');
    same([], array_filter(array_map('count', array_column(filecheck_run($a) ?? [], 'files'))), '文件变动检查 reports the closed site');

    // The text changes at once; closing again covers nothing twice.
    same(303, $b->post('settings', [], $form(['closed' => '1', 'lang' => ['closed' => ['en' => 'Moving house.']]]))->status);
    ok(str_contains((string) file_get_contents("$out/closed.html"), 'Moving house.'), 'the closed page has the old text');
    // A build meanwhile renews what waits; nothing of it shows.
    $id = (int) $a->value("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' AND e.status = 'published' ORDER BY e.id LIMIT 1");
    $edit = entry_form($a, $id);
    $edit['f']['title']['en'] = 'Made while closed';
    same(303, $b->post('entry', ['id' => $id], $edit)->status);
    ok(!preg_grep('/Made while closed/', array_map(fn ($f) => (string) file_get_contents("$out/$f"), preg_grep('/\.(html|js)$/', list_files($out)))), 'a build shows pages of a closed site');
    ok(is_file("$out/closed.html"), 'a build opened the site');

    // A mistake elsewhere on the page: nothing is saved, the site stays closed, the switch as it was sent.
    $res = $b->post('settings', [], $form(['closed' => '0', 'set' => ['siteUrl' => 'nowhere']]));
    ok($res->status === 422 && preg_match('/name="closed" value="0" checked/', $res->body) === 1 && is_file("$out/closed.html"), 'opened with a mistake on the page');

    same(303, $b->post('settings', [], $form(['closed' => '0']))->status);
    ok(str_contains($b->flashes(), '网站已经开启'), 'not said');
    ok(!is_file("$out/closed.html") && !is_dir($a->paths['offline']), 'something of the closed site is left');
    same(array_keys($before), array_keys($files()), 'files are missing or left over');
    ok((bool) preg_grep('/Made while closed/', array_map(fn ($f) => (string) file_get_contents("$out/$f"), preg_grep('/\.html$/', list_files($out)))), 'the build made while closed is lost');
    same(0, count(preg_grep('/milicms:closed/', array_map(fn ($f) => (string) file_get_contents("$out/$f"), preg_grep('/\.(html|js)$/', list_files($out))))), 'a page is still covered');
    same([], array_filter(array_map('count', array_column(filecheck_run($a) ?? [], 'files'))), '文件变动检查 reports the opened site');
    same(['关闭网站', '开启网站'], array_column($a->all("SELECT message FROM logs WHERE message IN ('关闭网站', '开启网站') ORDER BY id"), 'message'));

    // Half closed, as by a server that stopped: opening puts back what there is and asks for a build for the rest.
    set_site_closed($a, true);
    unlink("{$a->paths['offline']}/index.html");
    same(1, set_site_closed($a, false));
    same(303, $b->post('build')->status);
    ok(str_contains((string) file_get_contents("$out/index.html"), '</html>'), 'the build does not put it right');
});

test('the closed page and the 404 page: one file each in every language of the site, texts escaped, nothing from elsewhere', function () {
    $b = admin_browser('system-pages');
    $a = $b->admin;
    $a->run("INSERT OR REPLACE INTO settings (key, value) VALUES ('closed.en', '</p><script>alert(1)</script>'), ('siteName', 'A & B <i>')");
    $a->run("DELETE FROM settings WHERE key LIKE 'company.name.%'");
    $site = load_site($a->db);
    foreach (['closed', '404'] as $kind) {
        $html = system_page($kind, $site);
        ok(!str_contains($html, '<script>alert') && !str_contains($html, '<i>'), "$kind: a text is not escaped");
        ok(!preg_match('~(?:src|href)="(?:https?:)?//|url\(\s*["\']?(?:https?:)?//|@import|\{\{~i', $html), "$kind: something from another address, or a place not filled in");
        foreach ($site['languages'] as $l) ok(str_contains($html, '<section data-l="' . $l['code'] . '" lang="'), "$kind: no {$l['code']}");
        foreach ($site['languages'] as $l) ok(str_contains($html, esc(system_words($l['code'])[$kind === 'closed' ? 'closed' : 'lost'])), "$kind: the words of {$l['code']}");
        same($kind === '404', str_contains($html, '<meta name="robots" content="noindex">'), $kind);
        ok(strlen($html) < 80000, "$kind is " . strlen($html) . ' bytes');
        $res = $b->get('site.page', ['kind' => $kind]);
        ok($res->status === 200 && $res->body === $html && str_starts_with($res->headers['Content-Security-Policy'], 'sandbox allow-scripts allow-popups;'), "$kind: the look at it in the admin");
    }
    foreach (SYSTEM_WORDS as $lang => $words) same(array_keys(SYSTEM_WORDS['zh']), array_keys($words), $lang);
    // Only an account that may open 站点信息 closes the site or looks at its pages.
    same(303, $b->post('role', [], ['name' => '编辑', 'menus' => ['entries']])->status);
    same(303, $b->post('users', [], ['username' => 'writer', 'role' => (string) $a->value("SELECT id FROM roles WHERE name = '编辑'")])->status);
    preg_match('/初始密码 (\S+) /u', $b->flashes(), $m);
    $e = new Browser($b->root);
    same(303, $e->login('writer', $m[1])->status);
    same(303, $e->post('account', [], ['current' => $m[1], 'password' => 'writer password 1', 'password2' => 'writer password 1'])->status);
    same([403, 403], [$e->post('settings', [], ['closed' => '1'])->status, $e->get('site.page')->status]);
    ok(!site_is_closed($a->db), 'closed by an account without the right to');
});

test('a restored backup neither closes nor opens the site; a trial of another theme leaves a closed site alone', function () {
    $b = empty_browser('closed-restore');
    $a = $b->admin;
    $a->change('starter', fn () => starter_import($a->db, theme_list($a->paths['template'])['basic']['starter'], $a->time()));
    $a->run("INSERT OR REPLACE INTO settings (key, value) VALUES ('theme', 'basic')");
    same(303, $b->post('build')->status);
    ok(in_array('state', RESTORE_KEEP, true), 'the state of the site comes from a backup');
    set_site_closed($a, true);
    $n = count(list_files($a->paths['offline']));
    theme_trial($a->db, $a->paths, 'basic');
    ok(is_file("{$a->paths['out']}/closed.html") && count(list_files($a->paths['offline'])) === $n, 'a trial changed the closed site');
});
