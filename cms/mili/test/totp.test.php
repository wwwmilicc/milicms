<?php
// 登录两步验证 (totp.php). Uses Browser and admin_browser() of admin.test.php.
declare(strict_types=1);

const TOTP_PASSWORD = 'correct horse battery';

/** Switches it on for the account signed in, as with a phone: [the key, the recovery codes]. */
function totp_on(Browser $b): array
{
    $b->post('account.totp', [], ['do' => 'start']);
    $key = hex2bin($b->session['totp_new']);
    $res = $b->post('account.totp', [], ['do' => 'on', 'current' => TOTP_PASSWORD, 'code' => totp_code($key, intdiv($b->time, 30))]);
    same(200, $res->status, strip_tags($res->body));
    preg_match_all('~<li><code>([A-Z2-7]{4}-[A-Z2-7]{4})</code></li>~', $res->body, $codes);
    same(10, count(array_unique($codes[1])), 'the recovery codes');
    return [$key, $codes[1]];
}

test('两步验证: the codes are those of RFC 6238, taken one step early or late and never twice; the QR code holds what was put in', function () {
    $key = '12345678901234567890';
    foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $time => $code) same($code, totp_code($key, intdiv($time, 30)));
    same('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', base32($key));
    $at = 1111111111;
    $step = intdiv($at, 30);
    foreach ([-2 => null, -1 => $step - 1, 0 => $step, 1 => $step + 1, 2 => null] as $d => $found) same($found, totp_step($key, totp_code($key, $step + $d), $at), "$d steps away");
    same([null, null, $step + 1], [totp_step($key, totp_code($key, $step), $at, $step), totp_step($key, totp_code($key, $step - 1), $at, $step), totp_step($key, totp_code($key, $step + 1), $at, $step)]);
    foreach (['', '12345', '1234567', 'abcdef'] as $bad) same(null, totp_step($key, $bad, $at));

    // Read back: the format, the mask, the bytes in their columns, the blocks; the check bytes are right when made anew.
    foreach ([12, 60, 106, 134, 150, 190, 230] as $length) {
        $text = substr(str_repeat('otpauth://totp/www.example.com:admin?secret=JBSWY3DPEHPK3PXP&', 5), 0, $length);
        $m = array_map('str_split', qr_modules($text));
        $n = count($m);
        $v = intdiv($n - 17, 4);
        $info = '';
        foreach ([[8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8], [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8]] as [$y, $x]) $info .= $m[$y][$x];
        $format = bindec($info) ^ 0x5412;
        same([1, qr_remainder($format >> 10, 0x537, 10)], [$format >> 13, $format & 1023], 'the format');
        $mask = $format >> 10 & 7;
        $black = [fn ($y, $x) => ($y + $x) % 2, fn ($y, $x) => $y % 2, fn ($y, $x) => $x % 3, fn ($y, $x) => ($y + $x) % 3, fn ($y, $x) => (intdiv($y, 2) + intdiv($x, 3)) % 2,
            fn ($y, $x) => $y * $x % 2 + $y * $x % 3, fn ($y, $x) => ($y * $x % 2 + $y * $x % 3) % 2, fn ($y, $x) => (($y + $x) % 2 + $y * $x % 3) % 2][$mask];
        $fixed = function (int $y, int $x) use ($n, $v): bool {
            if ($y < 9 && $x < 9 || $y < 9 && $x > $n - 9 || $y > $n - 9 && $x < 9 || $y === 6 || $x === 6) return true;
            if ($v > 6 && ($y < 6 && $x > $n - 12 || $x < 6 && $y > $n - 12)) return true;
            foreach (QR_ALIGN[$v] as $cy) foreach (QR_ALIGN[$v] as $cx) {
                if (!in_array([$cy, $cx], [[6, 6], [6, $n - 7], [$n - 7, 6]], true) && max(abs($y - $cy), abs($x - $cx)) < 3) return true;
            }
            return false;
        };
        $bits = '';
        for ($col = $n - 1, $up = true; $col > 0; $col -= 2, $up = !$up) {
            if ($col === 6) $col--;
            for ($k = 0; $k < $n; $k++) foreach ([$col, $col - 1] as $x) {
                $y = $up ? $n - 1 - $k : $k;
                if (!$fixed($y, $x)) $bits .= (int) $m[$y][$x] ^ (int) ($black($y, $x) === 0);
            }
        }
        $bytes = array_map('bindec', array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8));
        $many = $v < 6 ? 1 : 2;
        [$data, $check] = [array_fill(0, $many, []), array_fill(0, $many, [])];
        foreach ($bytes as $i => $b) $i < QR_DATA[$v] ? $data[$i % $many][] = $b : $check[($i - QR_DATA[$v]) % $many][] = $b;
        foreach ($data as $i => $block) same(qr_check($block, QR_CHECK[$v]), $check[$i], "the check bytes of version $v");
        $all = implode('', array_map(fn ($b) => sprintf('%08b', $b), array_merge(...$data)));
        same(['0100', $length], [substr($all, 0, 4), bindec(substr($all, 4, 8))]);
        same($text, implode('', array_map(fn ($b) => chr((int) bindec($b)), str_split(substr($all, 12, $length * 8), 8))));
    }
    throws(fn () => qr_modules(str_repeat('x', 231)), '/Too long/');
});

test('两步验证: switched on in 安全配置 with a QR code, the password and a code; then the password alone signs no one in', function () {
    $b = admin_browser('totp-login');
    $a = $b->admin;
    $page = $b->get('config.security')->body;
    ok(str_contains($page, '已关闭') && str_contains($page, '开启两步验证') && !str_contains($page, '<svg class="qr"'), 'the card, off');
    same('?r=config.security#totp', $b->post('account.totp', [], ['do' => 'start'])->headers['Location']);
    $page = $b->get('config.security')->body;
    $secret = base32(hex2bin($b->session['totp_new']));
    ok(str_contains($page, '<svg class="qr"') && str_contains($page, implode(' ', str_split($secret, 4))) && !str_contains($page, 'otpauth:'), 'the QR code, and no link');
    $on = fn (string $password, string $code) => $b->post('account.totp', [], ['do' => 'on', 'current' => $password, 'code' => $code]);
    $code = fn (int $d = 0) => totp_code(hex2bin($b->session['totp_new'] ?? ''), intdiv($b->time, 30) + $d);
    foreach ([['wrong', $code(), '现在的密码不对'], [TOTP_PASSWORD, $code(5), '验证码不对'], [TOTP_PASSWORD, '', '验证码不对']] as [$password, $c, $why]) {
        $res = $on($password, $c);
        ok($res->status === 422 && str_contains($res->body, $why) && str_contains($res->body, '<svg class="qr"'), "not refused: $why");
    }
    same('', $a->value("SELECT totp FROM users WHERE username = 'owner'"));
    $other = new Browser($b->root);
    same(303, $other->login()->status);
    $a->run("DELETE FROM logs WHERE type = 'login_failed'");
    [$key, $recovery] = totp_on($b);
    $user = $a->one("SELECT * FROM users WHERE username = 'owner'");
    ok($user['totp'] !== '' && !str_contains(json_encode($user) . json_encode($a->all('SELECT * FROM logs')), base32($key)) && !str_contains($user['totp_codes'], $recovery[0]), 'the key or a recovery code can be read in the database');
    same(200, $b->get('home')->status, 'this session has ended');
    same('?r=login', $other->get('home')->headers['Location'], 'a session without the second step goes on');
    $page = $b->get('config.security')->body;
    ok(str_contains($page, '已开启') && str_contains($page, '10 个恢复码') && !str_contains($page, $recovery[0]) && !str_contains($page, '<svg class="qr"'), 'the card, on');
    ok(str_contains($b->get('users')->body, '两步验证</span>'), '用户 does not show it');

    // The code used to switch it on does not sign in as well.
    $c = $b;
    $c->post('logout');
    $now = fn (int $d = 0) => totp_code($key, intdiv($c->time, 30) + $d);
    same('?r=login', $c->get('login.code')->headers['Location'], 'the code before the password');
    same('?r=login', $c->post('login.code', [], ['code' => $now()])->headers['Location']);
    $c->flashes();
    same('?r=login.code', $c->login()->headers['Location']);
    same('?r=login', $c->get('home')->headers['Location'], 'signed in with the password alone');
    ok(str_contains($c->get('login.code')->body, 'autocomplete="one-time-code"'), 'the page that asks');
    same(['login_failed', '密码正确，没有输入两步验证的验证码'], array_values($a->one('SELECT type, message FROM logs ORDER BY id DESC LIMIT 1')));
    ok(str_contains($c->post('login.code', [], ['code' => $now()])->body, '已经用过了'), 'a code taken twice');
    $c->time += 30;
    $res = $c->post('login.code', [], ['code' => substr($now(), 0, 3) . ' ' . substr($now(), 3)]);
    same([303, 'owner'], [$res->status, $a->user['username']]);
    same(200, $c->get('home')->status);
    same('登录成功', $a->value('SELECT message FROM logs ORDER BY id DESC LIMIT 1'));

    // Someone else at the login gets the same page, wherever a session was taken along to.
    $c->post('logout');
    $c->time += 30;
    $c->login();
    $c->ip = '203.0.113.7';
    same('?r=login', $c->post('login.code', [], ['code' => $now()])->headers['Location'], 'the code from another address than the password');
    ok(str_contains($c->flashes(), '网络地址变了') && str_contains($c->get('login')->body, 'name="cdn"'), 'not said why');
    $c->ip = '127.0.0.1';
    $c->login();
    $c->time += TOTP_WAIT + 1;
    same('?r=login', $c->post('login.code', [], ['code' => $now()])->headers['Location'], 'the code long after the password');
    $c->flashes();
    $c->login();
    $a->run('UPDATE users SET disabled = 1');
    same('?r=login', $c->post('login.code', [], ['code' => $now()])->headers['Location'], 'an account switched off meanwhile');
    $a->run('UPDATE users SET disabled = 0');

    // Behind a CDN that comes from another IP each time: by the address it names, or as ticked with the password.
    foreach ([['203.0.113.9', [], 1], ['', ['cdn' => '1'], 0]] as [$named, $more, $tie]) {
        $c->named = $named;
        $c->time += 60;
        $c->ip = '198.51.100.1';
        $c->get('login');
        same('?r=login.code', $c->post('login', [], ['username' => 'owner', 'password' => TOTP_PASSWORD] + $more)->headers['Location']);
        same(1, $a->config('security')['tie_ip'], 'changed before the code');
        $c->ip = '198.51.100.2';
        same(200, $c->get('login.code')->status);
        $c->ip = '198.51.100.3';
        same(303, $c->post('login.code', [], ['code' => $now()])->status);
        $c->ip = '198.51.100.4';
        same([200, $tie], [$c->get('home')->status, $a->config('security')['tie_ip']]);
        $c->post('logout');
    }
});

test('两步验证: codes cannot be guessed at leisure; a recovery code works once; the reset key and another administrator switch it off', function () {
    $b = admin_browser('totp-guess');
    $a = $b->admin;
    [$key, $recovery] = totp_on($b);
    $b->post('logout');
    $limit = $a->config('security')['login_limit'];
    $b->time += 60;
    $b->login();
    for ($i = 0; $i < $limit; $i++) {
        $res = $b->post('login.code', [], ['code' => '000000']);
        ok($res->status === 200 && str_contains($res->body, '验证码不对'), "try $i: $res->status");
        if ($i % 2) $b->login(); // the password again starts no new count
    }
    $res = $b->post('login.code', [], ['code' => totp_code($key, intdiv($b->time, 30))]);
    ok(str_contains($res->body, '登录失败的次数太多') && !$a->user, 'the right code after too many wrong ones');
    ok(str_contains($b->login()->body, '登录失败的次数太多'), 'the password after too many wrong codes');

    $b->time += 3600;
    $b->login();
    same(303, $b->post('login.code', [], ['recovery' => strtolower(str_replace('-', '', $recovery[3]))])->status);
    ok(str_contains($b->flashes(), '还剩 9 个') && $a->user['username'] === 'owner', 'a recovery code');
    $b->post('logout');
    $b->login();
    ok(str_contains($b->post('login.code', [], ['recovery' => $recovery[3]])->body, '恢复码不对，或者已经用过了'), 'a recovery code taken twice');
    same(303, $b->post('login.code', [], ['recovery' => strtr($recovery[4], 'OIB', '018')])->status);

    // Off again with the password, and only with it.
    $a->run("DELETE FROM logs WHERE type = 'login_failed'");
    same(422, $b->post('account.totp', [], ['do' => 'off', 'current' => 'x'])->status);
    ok($a->value('SELECT totp FROM users') !== '', 'off without the password');
    same(303, $b->post('account.totp', [], ['do' => 'off', 'current' => TOTP_PASSWORD])->status);
    same(['', '[]'], array_values($a->one("SELECT totp, totp_codes FROM users WHERE username = 'owner'")));
    $b->post('logout');
    same(303, $b->login()->status);
    same(200, $b->get('home')->status);

    // A lost phone: 忘记密码 with the reset key.
    $b->time += 60;
    totp_on($b);
    $b->post('logout');
    $b->flashes();
    same(303, $b->post('reset', [], ['username' => 'owner', 'reset_key' => TEST_RESET_KEY, 'password' => 'another good one 7', 'password2' => 'another good one 7'])->status);
    ok(str_contains($b->flashes(), '两步验证也关闭了') && $a->value("SELECT totp FROM users WHERE username = 'owner'") === '', '忘记密码 leaves it on');

    // An account without 配置 has the card on 修改我的密码; 重设密码 of an administrator switches it off.
    $a->run("INSERT INTO roles (name, menus, created_at) VALUES ('编辑', 'content', 'x')");
    $a->run("INSERT INTO users (username, password_hash, created_at, role_id) VALUES ('writer', ?, 'x', ?)", [password_hash(TOTP_PASSWORD, PASSWORD_DEFAULT), (int) $a->value('SELECT max(id) FROM roles')]);
    $w = new Browser($b->root);
    $w->time = $b->time;
    same(303, $w->login('writer')->status);
    same('?r=account#totp', $w->post('account.totp', [], ['do' => 'start'])->headers['Location']);
    ok(str_contains($w->get('account')->body, '<svg class="qr"'), 'no card on 修改我的密码');
    totp_on($w);
    $id = (int) $a->value("SELECT id FROM users WHERE username = 'writer'");
    same(303, $b->post('user.reset', ['id' => $id])->status);
    ok(str_contains($b->flashes(), '两步验证也关闭了') && $a->value('SELECT totp FROM users WHERE id = ?', [$id]) === '', '重设密码 leaves it on');

    // The initial password is known to everyone: no second step before it is changed.
    $b->session = [];
    same(303, $w->login('writer', '123456')->status);
    ok(str_contains($w->get('account')->body, '先<a href="?r=account">修改密码</a>') || str_contains($w->get('account')->body, '你还在用初始密码。先'), 'the card with the initial password');
    $w->post('account.totp', [], ['do' => 'start']);
    ok(empty($w->session['totp_new']), 'started with the initial password');
});
