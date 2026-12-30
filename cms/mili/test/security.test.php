<?php
// Holes found in the review of 2026-12-24: each test is the attack itself. And what a host may lack (compat.php).
declare(strict_types=1);

test('a restore filters the rich text of a forged backup whose types hide it: ids kept as text, a type kept as a BLOB', function () {
    $b = admin_browser('forged-restore');
    $a = $b->admin;
    $zip = "$b->root/good.zip";
    copy($b->get('backup.zip')->file, $zip);
    $evil = '<p>x</p><script>/*FORGED*/</script>';
    $restore = function (string $name, Closure $edit) use ($b, $zip): string {
        $file = "$b->root/$name.zip";
        copy($zip, $file);
        $z = new ZipArchive();
        $z->open($file);
        file_put_contents("$file.sqlite", $z->getFromName('site.sqlite'));
        $d = new PDO("sqlite:$file.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $edit($d);
        $d = null;
        gc_collect_cycles();
        $z->addFile("$file.sqlite", 'site.sqlite');
        $z->close();
        $b->post('backup', [], [], ['backup' => [upload($file)]]);
        return $b->flashes();
    };
    $live = fn () => array_values(array_filter(list_files(site_paths($b->root)['out']), fn ($f) => str_contains((string) file_get_contents(site_paths($b->root)['out'] . "/$f"), '<script>/*FORGED*/')));

    $said = $restore('ids', function (PDO $d) use ($evil) {
        $d->exec('PRAGMA foreign_keys = OFF');
        $d->prepare("UPDATE entry_values SET value = ? WHERE field_id IN (SELECT id FROM model_fields WHERE type = 'richtext')")->execute([$evil]);
        foreach ($d->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' AND sql LIKE '%REFERENCES model_fields%'")->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $d->exec("CREATE TABLE zz AS SELECT * FROM $t; DROP TABLE $t; ALTER TABLE zz RENAME TO $t");
        }
        $d->exec("CREATE TABLE zz (entry_id, field_id TEXT, lang TEXT, value TEXT); INSERT INTO zz SELECT entry_id, '0' || field_id, lang, value FROM entry_values; DROP TABLE entry_values; ALTER TABLE zz RENAME TO entry_values");
    });
    same(0, (int) $a->value("SELECT count(*) FROM entry_values WHERE value LIKE '%<script%'"), $said);
    same([], $live());

    $said = $restore('blob', function (PDO $d) use ($evil) {
        $d->exec("UPDATE labels SET type = X'7269636874657874' WHERE key = 'hero.lead'");
        $d->prepare("UPDATE ui_strings SET value = ? WHERE key = 'hero.lead'")->execute([$evil]);
    });
    ok(str_contains($said, '没有还原'), $said);
    same(0, (int) $a->value("SELECT count(*) FROM ui_strings WHERE value LIKE '%<script%'"));
    same([], $live());
});

test('the limits of the login and of 表单留言 count one IPv6 /64 as one visitor: a new address for each try does not get around them', function () {
    $b = admin_browser('ipv6-limits', false);
    $a = $b->admin;
    for ($i = 1; $i <= 12; $i++) {
        $c = new Browser($b->root);
        $c->ip = sprintf('2001:db8:1:2::%x', $i);
        $c->login("nobody$i", 'wrong');
    }
    same($a->config('security')['login_limit'], (int) $a->value("SELECT count(*) FROM logs WHERE type = 'login_failed'"));
    same(1, (int) $a->value("SELECT count(*) FROM logs WHERE type = 'login_blocked'"));

    $a->run("INSERT INTO forms (code, name) VALUES ('zz', 'zz')");
    $a->run("INSERT INTO form_fields (form_id, key, type, required, sort) SELECT id, 'message', 'textarea', 1, 0 FROM forms WHERE code = 'zz'");
    // each with the right 验证码: the limits hold for who can read the pictures too
    $send = function (string $ip) use ($a): string {
        $token = captcha_new($a)['token'];
        return inbox_receive($a, ['_form' => 'zz', 'message' => 'x', '_token' => $token, '_code' => captcha_digits($a, strstr($token, '.', true))], $ip);
    };
    $kept = 0;
    for ($i = 1; $i <= 12; $i++) $kept += (int) ($send(sprintf('2001:db8:1:2::%x', $i)) === '');
    same(INBOX_LIMITS['ip_10min'], $kept);
    same('', $send('2001:db8:1:3::1')); // another line
    $a->inbox = null;
});

test('the programs that are only for the command line say so to a web server, which may not read .htaccess', function () {
    foreach (['build.php', 'debugger.php', 'test/run.php', ...array_map(fn ($f) => 'tools/' . basename($f), glob(ROOT . '/mili/tools/*.php'))] as $f) {
        $php = (string) file_get_contents(ROOT . "/mili/$f");
        $guard = strpos($php, "if (PHP_SAPI !== 'cli') exit(1);");
        $load = strpos($php, 'require '); // tools/millie.php loads nothing
        ok($guard !== false && ($load === false || $guard < $load), $f);
    }
});

test('the server rules: every private folder is refused in each, and no PHP of the program is encrypted', function () {
    foreach (['.htaccess', 'web.config', 'mili/nginx.conf'] as $f) ok(str_contains((string) file_get_contents(ROOT . "/$f"), '(mili|okmi|template|upload)(/|$)'), $f);
    foreach (list_files(ROOT . '/mili/app') as $f) if (str_ends_with($f, '.php')) ok(!str_contains((string) file_get_contents(ROOT . "/mili/app/$f"), 'return ' . 'eval('), $f);
});
