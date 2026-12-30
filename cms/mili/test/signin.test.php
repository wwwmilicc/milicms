<?php
// What signing in goes by since 3.19 (session.php, auth.php): the reset key of each host, the browsers known, a CDN in front,
// and the sessions, kept on the host only for who is signed in. Uses Browser, admin_browser() and packed_browser().
declare(strict_types=1);

test('重设密钥: mili/config.php gets one, another after each use; the old one, the install key and a package open nothing', function () use ($matching) {
    $b = packed_browser('reset-key');
    $a = $b->admin;
    $file = "$b->root/mili/config.php";
    // As a site of 3.18 has it: no reset key, and the comment of then.
    unlink($file);
    admin_config($file);
    $was = str_replace('// Seals what the admin keeps secret, such as the password of the mailbox: another one makes those unreadable.', '// Asked for once, when the first account is created at index.php?r=setup.', (string) file_get_contents($file), $n);
    same(1, $n);
    write_file($file, $was);
    filecheck_accept($a, 'test');
    same(FILECHECK_CLEAN, filecheck_found($a), 'a change before any');
    $a->config = admin_config($file);
    ok(!isset($a->config['reset_key']), 'a key from nowhere');
    ok(str_contains($b->get('reset')->body, '还没有重设密钥'), 'the page does not say that there is no key');
    ok(str_contains($b->post('reset', [], ['username' => 'owner', 'reset_key' => '', 'password' => 'a brand new password', 'password2' => 'a brand new password'])->body, '用户名或重设密钥不对'), 'no key at all sets a password');

    ok(renew_reset_key($a), 'no key was added');
    $one = admin_config($file)['reset_key'];
    ok(preg_match('/^[0-9a-f]{32}\z/', $one) === 1 && $one === $a->config['reset_key'], $one);
    $now = (string) file_get_contents($file);
    ok(!str_contains($now, 'r=setup') && str_contains($now, '// Seals what the admin keeps secret') && str_contains($now, '// ' . RESET_KEY_NOTE . "\n    'reset_key' => '$one',"), $now);
    same(array_diff_key(admin_config($file), ['reset_key' => 1]), array_diff_key($a->config, ['reset_key' => 1]));
    same(FILECHECK_CLEAN, filecheck_found($a), 'the program\'s own change alarms the owner');
    ok(!str_contains($b->get('reset')->body, '还没有重设密钥'), 'the page says there is no key');

    // A package has no key, with the rest of the file as it is; also when it was written by hand in another way.
    $packed = package_files($b->get('backup.package', ['kind' => 'site']));
    same([], $matching('~config\.php\..+~', $packed));
    same([], array_keys(array_filter($packed, fn ($c) => str_contains((string) $c, $one))), 'the package holds the key');
    ok(str_contains($packed['mili/config.php'], "'install_key' => '{$a->config['install_key']}'") && str_contains($packed['mili/config.php'], "'debug' => false") && !str_contains($packed['mili/config.php'], 'reset_key'), $packed['mili/config.php']);
    $there = scratch('reset-key-host') . '/config.php';
    foreach (["<?php\nreturn ['install_key' => 'k', 'reset_key' => '$one', 'allowed_ips' => ['10.0.0.1']];\n", "<?php\n\$k = '$one';\nreturn [\n    'install_key' => 'k', 'reset_key' => \$k, 'allowed_ips' => ['10.0.0.1'],\n];\n"] as $text) {
        write_file($there, $text);
        $clean = package_config($there);
        ok(!str_contains($clean, $one), $clean);
        write_file($there, $clean);
        same(['install_key' => 'k', 'allowed_ips' => ['10.0.0.1'], 'debug' => false], admin_config($there), $clean);
        config_set($there, 'reset_key', 'another-key-of-the-host', RESET_KEY_NOTE); // the host makes its own
        same('another-key-of-the-host', admin_config($there)['reset_key']);
    }

    // Used once, it is another one, and the other browsers of the account are known no more.
    ok($a->value('SELECT count(*) FROM devices') > 0, 'no browser known');
    $lost = new Browser($b->root, admin_config($file));
    $lost->get('reset');
    $form = ['username' => 'owner', 'password' => 'a brand new password', 'password2' => 'a brand new password'];
    ok(str_contains($lost->post('reset', [], ['reset_key' => $a->config['install_key'], 'install_key' => $a->config['install_key']] + $form)->body, '用户名或重设密钥不对'), 'the install key sets a password');
    same('?r=home', $lost->post('reset', [], ['reset_key' => " $one "] + $form)->headers['Location'] ?? '');
    ok(!str_contains($said = $lost->flashes(), '还能再用'), $said);
    $two = admin_config($file)['reset_key'];
    ok($two !== $one && strlen($two) === 32, 'the key was not replaced');
    same([hash('sha256', $lost->device)], array_column($a->all('SELECT hash FROM devices'), 'hash'));
    $again = new Browser($b->root, admin_config($file));
    $again->get('reset');
    ok(str_contains($again->post('reset', [], ['reset_key' => $one] + $form)->body, '用户名或重设密钥不对'), 'the key was good twice');
    // PHP may still give the old file for a while (opcache): the key is the one the file has now.
    $stale = new Browser($b->root, ['reset_key' => $one] + admin_config($file));
    $stale->get('reset');
    ok(str_contains($stale->post('reset', [], ['reset_key' => $one] + $form)->body, '用户名或重设密钥不对'), 'the key was good twice while PHP had the old file');
    same($two, reset_key((new Browser($b->root, ['reset_key' => '']))->admin));

    // 更换重设密钥 in 安全配置; the page never shows the key.
    ok(!str_contains($page = $lost->get('config.security')->body, $two) && str_contains($page, 'config.key'), 'the key is on the page, or no button');
    same('?r=config.security#key', $lost->post('config.key')->headers['Location'] ?? '');
    ok(str_contains($lost->flashes(), '重设密钥已经更换') && !in_array(admin_config($file)['reset_key'], [$one, $two], true), 'not replaced');
    // Where the file cannot be changed the owner hears of it, and nothing is lost.
    write_file($file, $odd = "<?php\nreturn array('install_key' => 'k');\n");
    $lost->post('config.key');
    ok(str_contains($lost->flashes(), '重设密钥没有更换') && file_get_contents($file) === $odd, 'said to be replaced');
    same([], glob("$file.tmp-*"));
});

test('behind a CDN: others\' failures through the same address do not lock the owner out, guesses stay few, and the state comes from who has signed in only', function () {
    $b = admin_browser('cdn-lock', false);
    $a = $b->admin;
    ok(!behind_cdn($a), 'a CDN before anyone has signed in');
    $limit = $a->config('security')['login_limit'];
    $node = '192.0.2.10';
    // A header alone, of someone not signed in, changes nothing.
    $x = new Browser($b->root);
    [$x->ip, $x->named] = [$node, '198.51.100.1'];
    $x->login('owner', 'a wrong guess!');
    $x->get('login');
    ok(!behind_cdn($a), 'a header made it a site behind a CDN');
    $a->run('DELETE FROM logs');
    [$b->ip, $b->named] = [$node, '203.0.113.5'];
    same(303, $b->login()->status);
    ok(behind_cdn($a), 'the CDN was not noticed');
    $b->post('logout');

    // Robots through the same node: with names of their own each, until the node itself is locked.
    for ($i = 0; $i < $limit * CDN_SHARE + 3; $i++) $last = $x->login("robot$i", 'x')->body;
    ok(str_contains($last, '登录失败的次数太多'), 'a node may guess for ever');
    same(303, $b->login()->status, 'the owner was locked out in a browser signed in with before');
    $b->post('logout');
    // Through many nodes at one account: as many tries as without a CDN.
    $a->run("DELETE FROM logs WHERE type <> 'login_ok'");
    $tries = 0;
    for ($i = 0; $i < 40; $i++) {
        $x->ip = "192.0.2.$i";
        $tries += (int) str_contains($x->login('owner', "guess $i")->body, '用户名或密码不对');
    }
    same($limit, $tries, 'each node gave more tries');
    same(303, $b->login()->status, 'the owner was locked out');
    // The way back stays open while the account is locked: the wrong passwords of others do not count for the reset key.
    $lost = new Browser($b->root);
    $lost->ip = $node;
    ok(str_contains($lost->login()->body, '登录失败的次数太多'), 'not locked in a new browser');
    same('?r=home', $lost->post('reset', [], ['username' => 'owner', 'reset_key' => TEST_RESET_KEY, 'password' => 'a brand new password', 'password2' => 'a brand new password'])->headers['Location'] ?? '');

    // Signed in without a CDN again (it was taken off): as strict as before.
    $a->run("DELETE FROM logs WHERE type = 'login_failed'"); // the wait is over
    [$b->ip, $b->named] = ['203.0.113.5', '203.0.113.5'];
    same(303, (function () use ($b) { $b->session = []; return $b->login('owner', 'a brand new password'); })()->status);
    ok(!behind_cdn($a), 'still taken for one behind a CDN');
    $a->setConfig('security', ['tie_ip' => 0]); // the owner said that a CDN changes the address
    ok(behind_cdn($a), 'what the owner said does not count');
});

test('known browsers: one of an account is none of another; a new password forgets them, a backup restored keeps them, 30 at most', function () {
    $b = admin_browser('devices');
    $a = $b->admin;
    $known = fn (Browser $x, string $name) => known_device($a, new Request(device: $x->device), $name) > 0;
    ok($known($b, 'owner') && strlen($b->device) === 64 && !$a->value('SELECT 1 FROM devices WHERE hash = ?', [$b->device]), 'not known, or the token itself is in the database');
    $a->run("INSERT INTO users (username, password_hash, created_at) VALUES ('writer', ?, 'x')", [password_hash('writer password 1', PASSWORD_DEFAULT)]);
    ok(!$known($b, 'writer'), 'known for another account');
    $w = new Browser($b->root);
    $w->device = $b->device; // the same browser, another account
    $w->login('writer', 'writer password 1');
    ok($w->device === $b->device && $known($b, 'writer') && $known($b, 'owner'), 'one account of a browser drove out the other');

    $id = (int) $a->value("SELECT id FROM users WHERE username = 'writer'");
    same(303, $b->post('user.reset', ['id' => $id])->status);
    ok(!$known($b, 'writer') && $known($b, 'owner'), 'a password reset by an administrator');
    $other = new Browser($b->root);
    $other->login();
    ok($known($other, 'owner') && $other->device !== $b->device, 'the second browser');
    $b->flashes();
    same(303, $b->post('account', [], ['current' => 'correct horse battery', 'password' => 'a new password 123', 'password2' => 'a new password 123'])->status);
    same([true, false], [$known($b, 'owner'), $known($other, 'owner')], 'after a new password');

    $zip = "$b->root/backup.zip";
    $res = $b->get('backup.zip');
    rename($res->file, $zip);
    $z = new ZipArchive();
    $z->open($zip);
    file_put_contents("$zip.sqlite", $z->getFromName('site.sqlite'));
    $z->close();
    same(0, (int) (new PDO("sqlite:$zip.sqlite"))->query('SELECT count(*) FROM devices')->fetchColumn(), 'a backup holds them');
    same(303, $b->post('backup', [], [], ['backup' => [upload($zip)]])->status);
    ok(str_contains($said = $b->flashes(), '还原') && $known($b, 'owner'), $said);

    for ($i = 0; $i < DEVICES_MAX + 3; $i++) {
        $b->time++;
        (new Browser($b->root))->admin->run('INSERT INTO devices (user_id, hash, used_at) VALUES (1, ?, ?)', ["h$i", $a->time()]);
    }
    $b->time++;
    $b->post('logout');
    $b->login('owner', 'a new password 123');
    same(DEVICES_MAX, (int) $a->value('SELECT count(*) FROM devices WHERE user_id = 1'));
    ok($known($b, 'owner'), 'the one signed in with last was dropped');
});

test('the cookie of the sign-in page: signed, for its three values only, and good for a while', function () {
    $c = login_cookie(['csrf' => 'abc', 'flash' => [['error', '等得太久了']], 'uid' => 1, 'pw' => 'x'], 'secret', 1000);
    same(['csrf' => 'abc', 'flash' => [['error', '等得太久了']], 'at' => 1000], login_state($c, 'secret', 1000 + IDLE_MAX));
    same([[], [], [], [], []], [login_state($c, 'secret', 1001 + IDLE_MAX), login_state($c, 'other', 1000), login_state("x$c", 'secret', 1000), login_state(['x'], 'secret', 1000), login_state('', 'secret', 1000)]);
    $forged = rtrim(strtr(base64_encode((string) json_encode(['uid' => 1, 'csrf' => 'a', 'at' => 1000])), '+/', '-_'), '=');
    same(['csrf' => 'a', 'at' => 1000], login_state("$forged." . hash_hmac('sha256', "login $forged", 'secret'), 'secret', 1000), 'a session in the cookie');
    same([], login_state("$forged." . str_repeat('0', 64), 'secret', 1000));
    $long = login_cookie(['csrf' => 'abc', 'flash' => [['error', str_repeat('长', 3000)]]], 'secret', 1000);
    ok(strlen($long) < 4000 && login_state($long, 'secret', 1000)['csrf'] === 'abc', 'too long for a browser');
});

test('the real admin: 90 visitors who sign in nowhere leave no file in mili/data/sessions; signing in, two steps and signing out work by the cookies', function () {
    $b = packed_browser('front');
    $a = $b->admin;
    $dir = "$b->root/mili/data/sessions";
    unlink("$b->root/mili/config.php"); // the first request makes it, with a reset key
    $port = random_int(20000, 40000);
    $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', 'html', 'mili/router.php'], [['pipe', 'r'], ['file', "$b->root/out.log", 'w'], ['file', "$b->root/err.log", 'w']], $pipes, $b->root, ['PHP_CLI_SERVER_WORKERS' => '1'] + getenv());
    $jar = [];
    $ask = function (string $query, ?array $post = null, array $more = []) use ($port, &$jar): array {
        $s = stream_socket_client("tcp://127.0.0.1:$port", $errno, $error, 20);
        $body = $post === null ? '' : http_build_query($post);
        $cookies = implode('; ', array_map(fn ($k, $v) => "$k=$v", array_keys($jar), $jar));
        fwrite($s, ($post === null ? 'GET' : 'POST') . " /office/$query HTTP/1.0\r\nHost: 127.0.0.1:$port\r\n" . ($cookies ? "Cookie: $cookies\r\n" : '') . implode('', array_map(fn ($h) => "$h\r\n", $more))
            . ($post === null ? '' : "Origin: http://127.0.0.1:$port\r\nContent-Type: application/x-www-form-urlencoded\r\nContent-Length: " . strlen($body) . "\r\n") . "\r\n$body");
        [$head, $page] = explode("\r\n\r\n", (string) stream_get_contents($s), 2) + ['', ''];
        fclose($s);
        preg_match_all('/^Set-Cookie: ([^=]+)=([^;\r]*)(.*?)\r?$/mi', $head, $m, PREG_SET_ORDER);
        foreach ($m as [, $name, $value, $rest]) {
            ok(stripos($rest, 'httponly') !== false && stripos($rest, 'samesite=strict') !== false && stripos($rest, 'path=/') !== false, "Set-Cookie: $name$rest");
            if ($value === '' || $value === 'deleted') unset($jar[$name]); else $jar[$name] = $value;
        }
        return [(int) substr($head, 9, 3), $page, preg_match('/^Location: (.*?)\r?$/mi', $head, $l) ? $l[1] : '', $m];
    };
    $sessions = fn () => count(glob("$dir/sess_*"));
    $csrf = fn (string $page) => preg_match('/name="csrf" value="([^"]+)"/', $page, $m) ? $m[1] : '';
    $login = function (string $name, string $password) use ($ask, $csrf): array {
        return $ask('?r=login', ['csrf' => $csrf($ask('?r=login')[1]), 'username' => $name, 'password' => $password]);
    };
    try {
        for ($i = 0; $i < 50 && !($s = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1)); $i++) usleep(100000);
        ok((bool) $s, 'the test server did not start');
        fclose($s);
        // The first request makes the settings, with a reset key; the next one leaves them.
        same(200, $ask('?r=login')[0]);
        $config = admin_config("$b->root/mili/config.php");
        ok(strlen($config['reset_key'] ?? '') === 32, 'no reset key');
        for ($i = 0; $i < 90; $i++) {
            $jar = $i % 3 === 1 ? ['maisom_admin' => bin2hex(random_bytes(16))] : ($i % 3 === 2 ? ['maisom_login' => 'x.' . str_repeat('0', 64)] : []);
            $res = $ask(['?r=login', '?r=home', '?r=reset'][$i % 3]);
            ok(in_array($res[0], [200, 302, 303], true) && !isset($jar['maisom_admin']), "$i: $res[0]");
        }
        same([0, $config], [$sessions(), admin_config("$b->root/mili/config.php")]);

        // The page keeps its token in the cookie, not sent again each time; a wrong password; without the token nothing.
        $jar = [];
        $page = $ask('?r=login');
        same([['maisom_login']], [array_column($page[3], 1)]);
        $again = $ask('?r=login');
        same([$csrf($page[1]), []], [$csrf($again[1]), $again[3]]);
        same(200, $ask('?r=login', ['csrf' => $csrf($page[1]), 'username' => 'owner', 'password' => 'wrong'])[0]);
        $kept = $jar;
        $jar = [];
        $res = $ask('?r=login', ['csrf' => $csrf($page[1]), 'username' => 'owner', 'password' => 'correct horse battery']);
        ok(!isset($jar['maisom_admin']) && $sessions() === 0, "signed in without the cookie of the token: $res[0]");
        $jar = [];
        same('?r=login', $ask('?r=home')[2]);
        $jar = $kept;

        // Signed in: a file, the cookie of the session, no more of the other; the browser is known.
        $res = $login('owner', 'correct horse battery');
        same([303, 1, ['maisom_admin', 'maisom_device']], [$res[0], $sessions(), (function () use ($jar) { ksort($jar); return array_keys($jar); })()]);
        $id = $jar['maisom_admin'];
        same([200, 1], [($home = $ask('?r=home'))[0], $sessions()]);
        ok(str_contains($home[1], '退出'), 'not the dashboard');
        // A page asked for ahead with a session that is gone gets none, and leaves the cookies.
        [$now, $jar['maisom_admin']] = [$jar, bin2hex(random_bytes(16))];
        same([503, [], 1], [($res = $ask('?r=home', null, ['X-Ahead: 1']))[0], $res[3], $sessions()]);
        $jar = $now;
        same(200, $ask('?r=home', null, ['X-Ahead: 1'])[0]);

        // Signed out: the file is gone, and the old cookie opens nothing.
        $res = $ask('?r=logout', ['csrf' => $csrf($home[1])]);
        same([303, 0], [$res[0], $sessions()]);
        ok(isset($jar['maisom_login'], $jar['maisom_device']) && !isset($jar['maisom_admin']), 'the cookies after signing out');
        $jar['maisom_admin'] = $id;
        ok($ask('?r=home')[0] !== 200 && $sessions() === 0, 'the session lives on');

        // Ended by 自动退出: the reason is on the sign-in page.
        same(303, $login('owner', 'correct horse battery')[0]);
        $files = glob("$dir/sess_*");
        file_put_contents($files[0], preg_replace('/seen\|i:\d+/', 'seen|i:1000', (string) file_get_contents($files[0]), -1, $n));
        same(1, $n);
        $ask('?r=home');
        ok(str_contains($ask('?r=login')[1], '没有操作超过') && $sessions() === 0, 'no reason given, or the file stays');
        ok(!str_contains($ask('?r=login')[1], '没有操作超过'), 'the message is shown twice');

        // 两步验证: after the right password a session waits for the code; signed in after it.
        $phone = new Browser($b->root, $config);
        $phone->login();
        $secret = totp_on($phone)[1][0];
        $res = $login('owner', 'correct horse battery');
        same(['?r=login.code', 1], [$res[2], $sessions()]);
        ok(!str_contains(implode(',', array_keys($jar)), 'login'), 'two cookies at once');
        $page = $ask('?r=login.code');
        same(200, $page[0]);
        $res = $ask('?r=login.code', ['csrf' => $csrf($page[1]), 'recovery' => $secret]);
        same([303, 1], [$res[0], $sessions()]);
        same(200, $ask('?r=home')[0]);

        // 忘记密码 with the key of the file, which is another one afterwards.
        $jar = [];
        $page = $ask('?r=reset');
        $res = $ask('?r=reset', ['csrf' => $csrf($page[1]), 'username' => 'owner', 'reset_key' => $config['reset_key'], 'password' => 'a brand new password', 'password2' => 'a brand new password']);
        same([303, '?r=home', 200], [$res[0], $res[2], $ask('?r=home')[0]]);
        ok(admin_config("$b->root/mili/config.php")['reset_key'] !== $config['reset_key'], 'the key is good again');
        same('', trim((string) @file_get_contents("$b->root/mili/data/logs/php-errors.log")));
    } finally {
        proc_terminate($server);
        proc_close($server);
    }
});
