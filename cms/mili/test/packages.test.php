<?php
// 打包网站 (packages.php), the packed copies of the database, and the names of the databases of the messages and the visits.
// Uses Browser and admin_browser() of admin.test.php.
declare(strict_types=1);

/** A whole installation as the owner has it on the computer: this program, a theme and the test content, built, open at /office/. */
function packed_browser(string $name): Browser
{
    $b = admin_browser($name);
    foreach (['.htaccess', 'web.config', 'LICENSE.txt', 'NOTICE.txt', 'template/.htaccess', 'template/web.config', 'template/index.html', 'upload/.htaccess', 'upload/web.config', 'upload/index.html'] as $f) copy_file(ROOT . "/$f", "$b->root/$f");
    foreach (list_files(ROOT . '/admin') as $f) copy_file(ROOT . "/admin/$f", "$b->root/office/$f");
    foreach (list_files(ROOT . '/mili') as $f) if (!str_starts_with($f, 'data/') && $f !== 'config.php') copy_file(ROOT . "/mili/$f", "$b->root/mili/$f");
    write_file("$b->root/mili/config.php", "<?php return ['install_key' => 'test-install-key', 'allowed_ips' => [], 'debug' => false];\n");
    foreach (['', 'backups/', 'inbox/', 'logs/', 'sessions/'] as $d) copy_file(ROOT . '/mili/public/index.html', "$b->root/mili/data/{$d}index.html");
    $b->script = '/office/index.php';
    same(303, $b->post('build')->status);
    return $b;
}

/** What a package holds: path => content. It is deleted, as after sending. */
function package_files(Response $res): array
{
    same(200, $res->status, strip_tags($res->body));
    ok($res->deleteFile, 'the package stays on the server');
    $zip = new ZipArchive();
    same(true, $zip->open($res->file, ZipArchive::CHECKCONS));
    $files = [];
    for ($i = 0; $i < $zip->numFiles; $i++) $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
    $zip->close();
    unlink($res->file);
    ksort($files, SORT_STRING);
    return $files;
}

/** Those of $names that match $pattern. */
$matching = fn (string $pattern, array $files) => array_values(preg_grep($pattern, array_keys($files)));

test('打包整个网站: unpacked on another host it is the same site, with its accounts, messages and pages, and nothing that belongs to this computer', function () use ($matching) {
    $b = packed_browser('package-site');
    $a = $b->admin;
    inbox_form($a);
    same(200, inbox_send($a, ['_form' => 'feedback', 'email' => 'anne@example.com', 'message' => 'Hello'])->status);
    $a->run("INSERT INTO drafts (user_id, entry_id, column_id, data, saved_at) VALUES (1, 1, 1, '{}', 'x')");
    foreach (['MILICMS调试器.exe', 'cms.zip', 'mili/启动后台.bat', 'mili/data/logs/php-error.log', 'mili/data/sessions/sess_1', 'mili/data/debugger.ini', 'mili/data/tmp-1.sqlite', 'html/https.txt', 'html/x.php', 'upload/media/x.php', 'upload/other.txt', 'mili/data/backups/before-restore-1.zip'] as $f) write_file("$b->root/$f", 'only here');
    write_file("$b->root/html/baidu_verify_1.html", 'mine');
    write_file("$b->root/upload/media/说明书.pdf", '%PDF-1.4');
    ok($a->value('SELECT count(*) FROM logs') > 0, 'no log to leave out');
    ok($a->value('SELECT count(*) FROM devices') > 0, 'no browser to forget');
    $before = tree($b->root);

    $res = $b->get('backup.package', ['kind' => 'site']);
    ok(preg_match('/^attachment; filename="milicms-site-\d{8}-\d{6}-[0-9a-f]{8}\.zip"\z/', $res->headers['Content-Disposition']) === 1, $res->headers['Content-Disposition']);
    $files = package_files($res);
    same([], array_keys(array_filter($files, fn ($c) => $c === 'only here')));
    same([], $matching('~(^|/)(test|sessions|logs|backups)/(?!index\.html\z)|\.(exe|bat|log|gz)\z|debugger\.ini\z|tmp-|^admin/~', $files), 'files of this computer');
    foreach (['.htaccess', 'web.config', 'LICENSE.txt', 'NOTICE.txt', 'office/index.php', 'office/.htaccess', 'office/assets/admin.css', 'mili/config.php', 'mili/public/form.php', 'mili/compat.php', 'template/.htaccess', 'template/maisom/theme.json', 'upload/.htaccess',
        'upload/index.html', 'upload/media/说明书.pdf', 'html/index.html', 'html/404.html', 'html/baidu_verify_1.html', 'mili/data/index.html', 'mili/data/html-files.json'] as $f) {
        ok(isset($files[$f]), "the package has no $f");
        if (is_file("$b->root/$f")) same(file_get_contents("$b->root/$f"), $files[$f], $f);
    }
    same(count(array_filter(list_files($a->paths['out']), fn ($f) => !in_array($f, ['https.txt', 'x.php'], true))), count($matching('~^html/~', $files)));
    // Nothing here has changed but the note in the log, and no copy of the database stays behind.
    $changed = array_keys(array_diff_assoc(tree($b->root), $before) + array_diff_assoc($before, tree($b->root)));
    same([], array_values(array_diff($changed, ['mili/data/site.sqlite'])));
    same('打包了整个网站', $a->value('SELECT message FROM logs ORDER BY id DESC LIMIT 1'));

    // On the other host.
    $root = scratch('package-host');
    foreach ($files as $f => $content) write_file("$root/$f", $content);
    $host = new Browser($root);
    $host->script = '/office/index.php';
    $there = $host->admin;
    same(['0', '0', '0', '0'], array_map(fn ($t) => (string) $there->value("SELECT count(*) FROM $t"), ['logs', 'devices', 'drafts', "state WHERE key IN ('building', 'filecheck_base', 'exposure_check', 'old_folder', 'expired_at')"]));
    foreach (['entries', 'entry_values', 'columns', 'settings', 'users', 'media', 'addresses', 'history'] as $t) same($a->all("SELECT * FROM $t ORDER BY rowid"), $there->all("SELECT * FROM $t ORDER BY rowid"), $t);
    same(303, $host->login()->status);
    ok(str_contains($host->get('messages')->body, 'anne@example.com'), 'the message is not there');
    $built = build_site($there->db, $there->paths);
    same(0, $built['written'], 'the pages are not those of the database');
});

test('打包 HTML 目录: all a host without PHP needs, of the content as it is saved now; html/, the setting and the site stay as they are', function () use ($matching) {
    $b = packed_browser('package-html');
    $a = $b->admin;
    $out = $a->paths['out'];
    same('', (string) $a->value("SELECT value FROM settings WHERE key = 'html'"));
    write_file("$out/baidu_verify_1.html", 'mine');
    foreach (['https.txt', 'x.php', 'index.html.tmp-0a1b2c3d'] as $f) write_file("$out/$f", 'only here');
    // Saved and not built: in the package, not on the site. Its page has another address now, and the old one leads there.
    $e = $a->one("SELECT e.* FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.kind = 'list' AND e.status = 'published' ORDER BY e.id LIMIT 1");
    $a->run("UPDATE entries SET slug = 'renamed-for-the-package' WHERE id = ?", [$e['id']]);
    $a->run("UPDATE state SET value = value + 1 WHERE key = 'content_version'");
    $state = fn () => $a->all("SELECT * FROM state WHERE key <> 'seen' ORDER BY key");
    [$before, $was, $addresses] = [tree($b->root), $state(), $a->all('SELECT * FROM addresses ORDER BY path')];

    $res = $b->get('backup.package', ['kind' => 'html']);
    ok(preg_match('/filename="milicms-html-\d{8}-\d{6}-[0-9a-f]{8}\.zip"/', $res->headers['Content-Disposition']) === 1, $res->headers['Content-Disposition']);
    $files = package_files($res);
    same([], array_keys(array_filter($files, fn ($c) => $c === 'only here')));
    same([], $matching('~\.(php|sqlite|twig|json)\z|^(mili|html|office|admin)/~', $files), 'files of the program');
    same('mine', $files['baidu_verify_1.html'] ?? null, 'what the owner put into html/');
    foreach (['.htaccess', 'web.config', 'index.html', '404.html', 'sitemap.xml', 'favicon.ico', 'template/maisom/assets/css/site.css'] as $f) ok(isset($files[$f]), "the package has no $f");
    $page = $matching('~(^|/)renamed-for-the-package/index\.html\z~', $files);
    ok($page !== [], 'the content is not that saved last');
    $old = str_replace('renamed-for-the-package', $e['slug'], $page[0]);
    ok(str_contains($files[$old] ?? '', '/renamed-for-the-package/'), "$old does not lead to the new address");
    // Every address of a page is in the package: nothing of it is missing on the other host.
    $gone = [];
    foreach ($files as $f => $html) {
        if (!str_ends_with((string) $f, '.html')) continue;
        preg_match_all('~(?:href|src)="(/[^"]*)~', $html, $m);
        foreach (array_unique($m[1]) as $url) {
            $rel = substr(rawurldecode(strtok(html_entity_decode($url, ENT_QUOTES | ENT_HTML5), '?#')), 1);
            if (str_starts_with($rel, '/') || isset($files[$rel]) || isset($files["{$rel}index.html"])) continue;
            $gone[] = "$f: $url";
        }
    }
    same([], $gone);
    ok($matching('~^upload/media/.+\.webp\z~', $files) !== [], 'no pictures');

    // The site here: not a file, not an address, not a setting has changed; only the log has a line more.
    $changed = array_keys(array_diff_assoc(tree($b->root), $before) + array_diff_assoc($before, tree($b->root)));
    same([], array_values(array_diff($changed, ['mili/data/site.sqlite'])));
    same($was, $state());
    same($addresses, $a->all('SELECT * FROM addresses ORDER BY path'));
    same('打包了 HTML 目录', $a->value('SELECT message FROM logs ORDER BY id DESC LIMIT 1'));

    // A site that cannot be built is not packed, and the page says why; nothing stays behind.
    $a->run("UPDATE entries SET slug = 'Not A Name' WHERE id = ?", [$e['id']]);
    same(303, $b->get('backup.package', ['kind' => 'html'])->status);
    ok(str_contains($b->flashes(), '没有打包，网站生成不了：内容检查没有通过。'), 'no word on the reason');
    same([], glob("$b->root/mili/data/tmp-*"));
});

test('打包 HTML 目录 of a closed site has the closed page, and the pages kept here for the opening stay', function () {
    $b = packed_browser('package-closed');
    $a = $b->admin;
    $a->setState('site_closed', '1');
    ok(site_is_closed($a->db), 'the site is open');
    build_site($a->db, $a->paths);
    $kept = tree($a->paths['offline']);
    ok($kept !== [], 'no pages kept');
    $files = package_files($b->get('backup.package', ['kind' => 'html']));
    same(file_get_contents("{$a->paths['out']}/index.html"), $files['index.html']);
    same($kept, tree($a->paths['offline']));
});

test('打包网站: only 管理员 packs, and there are two kinds; the page warns of the first password and of changes not built', function () {
    $b = packed_browser('package-page');
    $a = $b->admin;
    $page = $b->get('backup')->body;
    ok(str_contains($page, '打包整个网站') && str_contains($page, '打包 HTML 目录') && !str_contains($page, '<code>123456</code>') && !str_contains($page, '有修改还没有生成'), 'the card 打包网站');
    foreach (['', 'program', 'x'] as $kind) same(404, $b->get('backup.package', ['kind' => $kind])->status, $kind);

    // The first password would open the admin of the host to everyone; changes waiting are not on the pages packed.
    $a->run("INSERT INTO users (username, password_hash, created_at, must_change_password) VALUES ('new', ?, 'x', 1)", [password_hash('123456', PASSWORD_DEFAULT)]);
    $a->setState('content_version', '999');
    $page = $b->get('backup')->body;
    ok(str_contains($page, '<code>123456</code>') && str_contains($page, '有修改还没有生成'), 'no warning');

    $a->run("INSERT INTO roles (name, menus, created_at) VALUES ('备份', 'backup', 'x')");
    $a->run("INSERT INTO users (username, password_hash, created_at, role_id) VALUES ('keeper', ?, 'x', ?)", [password_hash('correct horse battery', PASSWORD_DEFAULT), (int) $a->value('SELECT max(id) FROM roles')]);
    $b->session = [];
    same(303, $b->login('keeper')->status);
    ok(!str_contains($b->get('backup')->body, '打包网站'), 'the card of 管理员');
    foreach (['site', 'html'] as $kind) same(403, $b->get('backup.package', ['kind' => $kind])->status);
});

test('the copies of the database are packed; a download gives the database itself; those a cut-off download left go, folders too', function () {
    $b = admin_browser('packed-copies');
    $a = $b->admin;
    $dir = $a->paths['backups'];
    foreach (glob("$dir/site-*") as $f) unlink($f);
    $old = "$dir/site-20260101-000000-0123abcd.sqlite";
    copy($a->paths['db'], $old);
    $raw = file_get_contents($old);
    backup_db($a->db, $dir);
    $all = db_copies($dir);
    same(2, count($all));
    same("$old.gz", $all[1], 'the copy of an older version is not packed');
    ok(filesize($all[1]) < strlen($raw) / 2, 'packed, it is as big');
    same($raw, gzdecode(file_get_contents($all[1])));
    $res = $b->get('backup.file', ['name' => basename($all[1])]);
    same([200, true, 'attachment; filename="site-20260101-000000-0123abcd.sqlite"', $raw], [$res->status, $res->deleteFile, $res->headers['Content-Disposition'], file_get_contents($res->file)]);
    unlink($res->file);
    foreach (['site-20260101-000000-0123abcd.sqlite', 'site-20260101-000000-0123abcd.sqlite.gz.gz', '../site.sqlite', 'x.sqlite.gz'] as $name) same(404, $b->get('backup.file', ['name' => $name])->status, $name);
    write_file("$b->root/mili/data/tmp-old.zip-parts/site.sqlite", 'x');
    touch("$b->root/mili/data/tmp-old.zip-parts", time() - 7200);
    package_files($b->get('backup.zip'));
    same([], glob("$b->root/mili/data/tmp-*"));
});

test('no one can guess where the messages and the visits are; those of an older version move there, and stay readable while one is in use', function () {
    $b = admin_browser('own-names', false);
    $a = $b->admin;
    $dir = $a->paths['inbox'];
    inbox_form($a);
    same(200, inbox_send($a, ['_form' => 'feedback', 'email' => 'anne@example.com', 'message' => 'One'])->status);
    $name = basename(own_db($a, 'inbox'));
    ok(preg_match('/^inbox-[0-9a-f]{16}\.sqlite\z/', $name) === 1 && is_file("$dir/$name"), $name);
    ok($name !== basename(own_db((new Browser($b->root, ['install_key' => 'another']))->admin, 'visits')), 'the same name');
    $count = fn (Admin $a) => (int) inbox_query(inbox($a), 'SELECT count(*) FROM messages')->fetchColumn();
    // The key of config.php made anew: the file there is still the one.
    same(1, $count((new Browser($b->root, ['install_key' => 'another']))->admin));

    $a->inbox = null;
    gc_collect_cycles();
    rename("$dir/$name", "$dir/inbox.sqlite");
    write_file("$dir/inbox.sqlite-journal", ''); // a request is writing
    same("$dir/inbox.sqlite", own_db($a, 'inbox'));
    unlink("$dir/inbox.sqlite-journal");
    same(1, $count((new Browser($b->root))->admin));
    ok(is_file("$dir/$name") && !is_file("$dir/inbox.sqlite"), 'the database of 3.8 keeps its name');
});
