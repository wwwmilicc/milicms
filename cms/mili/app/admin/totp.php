<?php
// 登录两步验证 (安全配置, each account for itself): after the password the login asks for the 6 digits an app on the phone shows
// (TOTP, RFC 6238: SHA-1, 30 seconds, as Google Authenticator and the others do). The app learns the key once, from a QR
// code drawn here (qr_svg()); users.totp keeps it sealed. Ten recovery codes stand in for a lost phone, each once. The way
// back without either: 忘记密码 with the reset key, or 重设密码 by another administrator; both switch it off.
declare(strict_types=1);

const TOTP_SECONDS = 30;
const TOTP_WAIT = 600;        // after the password, the code may come this many seconds later
const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function base32(string $bytes): string
{
    $bits = implode('', array_map(fn ($c) => sprintf('%08b', ord($c)), str_split($bytes)));
    return implode('', array_map(fn ($five) => BASE32[bindec(str_pad($five, 5, '0'))], str_split($bits, 5)));
}

/** The code of $key (20 bytes) in the $step-th 30 seconds since 1970. */
function totp_code(string $key, int $step): string
{
    $h = hash_hmac('sha1', pack('J', $step), $key, true);
    return sprintf('%06d', (unpack('N', substr($h, ord($h[19]) & 15, 4))[1] & 0x7fffffff) % 1000000);
}

/** The step $code belongs to, now or one before or after (a phone's clock is not exact) and later than $used; null when it is wrong. */
function totp_step(string $key, string $code, int $now, int $used = 0): ?int
{
    $found = null;
    foreach ([-1, 0, 1] as $d) {
        $step = intdiv($now, TOTP_SECONDS) + $d;
        if (hash_equals(totp_code($key, $step), $code) && $step > $used) $found = $step;
    }
    return $found;
}

/** A recovery code as it is kept; typed in any case, with or without the -, and 0, 1 and 8, which none has, for the letters like them. */
function recovery_hash(Admin $a, string $code): string
{
    return hash_hmac('sha256', 'recovery ' . strtr(strtoupper((string) preg_replace('/[^a-z0-9]/i', '', $code)), '018', 'OIB'), (string) ($a->config['install_key'] ?? ''));
}

/** Takes the code of the app, or a recovery code, for $user: true once. */
function totp_accept(Admin $a, array $user, string $code, string $recovery): bool
{
    if ($recovery !== '') {
        $codes = json_decode($user['totp_codes'], true) ?: [];
        $left = array_values(array_filter($codes, fn ($h) => !hash_equals($h, recovery_hash($a, $recovery))));
        if (count($left) === count($codes)) return false;
        $st = $a->db->prepare('UPDATE users SET totp_codes = ? WHERE id = ? AND totp_codes = ?');
        $st->execute([json_encode($left), $user['id'], $user['totp_codes']]);
        return $st->rowCount() === 1; // another request at the same moment took it: false
    }
    try {
        $key = open_secret($a, $user['totp'], 'totp');
    } catch (RuntimeException) {
        return false; // install_key is another one now: 忘记密码
    }
    $step = totp_step($key, (string) preg_replace('/\s/', '', $code), $a->now(), (int) $user['totp_step']);
    if ($step === null) return false;
    $st = $a->db->prepare('UPDATE users SET totp_step = ? WHERE id = ? AND totp_step < ?');
    $st->execute([$step, $user['id'], $step]);
    return $st->rowCount() === 1;
}

/** do_login() after the right password of an account with 两步验证: signed in only after do_login_code(). The row $attempt of the log stays a failure until then. */
function ask_code(Admin $a, Request $req, array $user, int $attempt, bool $tied): Response
{
    $a->run("UPDATE logs SET message = '密码正确，没有输入两步验证的验证码' WHERE id = ?", [$attempt]);
    $a->signOut();
    $a->session['code'] = ['uid' => (int) $user['id'], 'pw' => Admin::fingerprint($user), 'ip' => $tied ? $req->ip : null, 'named' => $req->named, 'time' => $a->now(), 'attempt' => $attempt];
    return Response::redirect('?r=login.code');
}

/** The account whose password was right in this session; null when none, or too long ago, or from another address. */
function code_user(Admin $a, Request $req): ?array
{
    $wait = $a->session['code'] ?? null;
    if (!is_array($wait) || $a->now() - $wait['time'] > TOTP_WAIT || !$a->sameLine($wait, $req)) return null;
    $user = $a->one('SELECT * FROM users WHERE id = ?', [$wait['uid']]);
    return $user && !$user['disabled'] && $user['totp'] !== '' && hash_equals($wait['pw'], Admin::fingerprint($user)) ? $user : null;
}

function page_login_code(Admin $a, Request $req, string $error = ''): Response
{
    if (!code_user($a, $req)) {
        if (is_array($a->session['code'] ?? null) && !$a->sameLine($a->session['code'], $req)) $a->movedAway();
        return Response::redirect('?r=login');
    }
    return $a->view('login-code', ['error' => $error]);
}

/** Each code is a try to sign in, counted as a wrong password is. */
function do_login_code(Admin $a, Request $req): Response
{
    $user = code_user($a, $req);
    if (!$user) {
        if (is_array($a->session['code'] ?? null) && !$a->sameLine($a->session['code'], $req)) {
            $a->movedAway();
        } else {
            if (!isset($a->session['code']['ip'])) $a->session['moved'] = true; // asked again, not after one more sign-out
            unset($a->session['code']);
            $a->flash('error', '等得太久了，请重新输入用户名和密码。');
        }
        return Response::redirect('?r=login');
    }
    $a->run("DELETE FROM logs WHERE id = ? AND type = 'login_failed'", [$a->session['code']['attempt']]); // this try stands for it
    $attempt = login_attempt($a, $req, $user['username'], '密码正确，两步验证的验证码不对');
    if ($attempt === null) {
        unset($a->session['code']);
        return page_login($a, $req, "登录失败的次数太多，请 {$a->config('security')['login_minutes']} 分钟后再试。", $user['username']);
    }
    $a->session['code']['attempt'] = 0; // its row stays
    $recovery = one_line($req->input('recovery'));
    if (!totp_accept($a, $user, $req->input('code'), $recovery)) {
        return page_login_code($a, $req, $recovery !== '' ? '恢复码不对，或者已经用过了。'
            : '验证码不对，或者已经用过了，请等手机上换成下一个再输入。一直不对的话，请看手机的时间准不准：服务器现在是 ' . date('Y-m-d H:i:s', $a->now()) . '。');
    }
    $res = signed_in($a, $req, $user, $attempt, $a->session['code']['ip'] !== null);
    $left = count(json_decode($user['totp_codes'], true) ?: []) - 1;
    if ($recovery !== '') $a->flash('error', "你用了一个恢复码登录，还剩 $left 个。手机丢了或换了的话，请到「配置 › 安全配置」关闭两步验证，再用新手机重新开启。");
    return $res;
}

/** What the block 登录两步验证 shows (totp.twig): on or off, how many recovery codes are left, and while it is being switched on the QR code. */
function totp_view(Admin $a, Request $req, array $more = []): array
{
    $new = $a->session['totp_new'] ?? '';
    $on = $a->user['totp'] !== '';
    $view = ['on' => $on, 'left' => count(json_decode($a->user['totp_codes'], true) ?: []), 'qr' => '', 'error' => '', 'codes' => [], 'default' => default_password($a->user)];
    if (!$on && is_string($new) && $new !== '') {
        // The app lists it by these two: the site, and the account.
        $site = (string) (parse_url((string) $a->value("SELECT value FROM settings WHERE key = 'siteUrl'"), PHP_URL_HOST) ?: preg_replace('/:\d+\z/', '', $req->host));
        $label = rawurlencode(mb_strimwidth($site, 0, 40)) . ':' . rawurlencode(mb_substr($a->user['username'], 0, 8));
        $view['qr'] = qr_svg("otpauth://totp/$label?secret=" . base32(hex2bin($new)) . '&issuer=' . rawurlencode(mb_strimwidth($site, 0, 40)));
        $view['key'] = implode(' ', str_split(base32(hex2bin($new)), 4));
    }
    return $more + $view;
}

/** 开启 (do=start, then do=on with the code of the app), 取消 and 关闭. The page is the one it was asked on: 安全配置 or 我的账号. */
function do_totp(Admin $a, Request $req): Response
{
    $page = fn (array $more) => $a->may('config') ? page_config_security($a, $req, null, [], $more) : page_account($a, $req, '', $more);
    $back = Response::redirect($a->may('config') ? '?r=config.security#totp' : '?r=account#totp');
    $do = $req->input('do');
    $on = $a->user['totp'] !== '';
    if ($do === 'start' && !$on && !default_password($a->user)) {
        $a->session['totp_new'] = bin2hex(random_bytes(20));
    } elseif ($do === 'cancel') {
        unset($a->session['totp_new']);
    } elseif ($do === 'on' && !$on && !empty($a->session['totp_new']) && !default_password($a->user)) {
        $wrong = check_current_password($a, $req, fn (string $error) => $page(['error' => $error]));
        if ($wrong !== null) return $wrong;
        $key = (string) hex2bin($a->session['totp_new']);
        $step = totp_step($key, (string) preg_replace('/\s/', '', $req->input('code')), $a->now());
        if ($step === null) return $page(['error' => '验证码不对。请输入手机上现在显示的 6 位数字；一直不对的话，请看手机的时间准不准：服务器现在是 ' . date('Y-m-d H:i:s', $a->now()) . '。']);
        $codes = [];
        for ($i = 0; $i < 10; $i++) $codes[] = implode('-', str_split(substr(base32(random_bytes(5)), 0, 8), 4)); // 40 bits
        totp_set($a, seal_secret($a, $key, 'totp'), $step, array_map(fn ($c) => recovery_hash($a, $c), $codes));
        $a->log('password', '开启了登录两步验证');
        return $page(['codes' => $codes]);
    } elseif ($do === 'off' && $on) {
        $wrong = check_current_password($a, $req, fn (string $error) => $page(['error' => $error]));
        if ($wrong !== null) return $wrong;
        totp_set($a, '', 0, []);
        $a->log('password', '关闭了登录两步验证');
        notify($a, 'on_login', '有人关闭了登录两步验证', "账号：{$a->user['username']}\nIP 地址：$req->ip\n设备：" . ($req->agent ?: '不知道') . "\n时间：" . date('Y-m-d H:i:s', $a->now()));
        $a->flash('ok', '登录两步验证已经关闭，以后登录只要密码。');
    }
    return $back;
}

/** Keeps the key of the account signed in, or '' to switch it off. This session stays, every other one of the account ends (Admin::fingerprint()). */
function totp_set(Admin $a, string $sealed, int $step, array $codes): void
{
    $new = ['totp' => $sealed, 'totp_step' => $step, 'totp_codes' => json_encode($codes)];
    $a->run('UPDATE users SET totp = ?, totp_step = ?, totp_codes = ? WHERE id = ?', [...array_values($new), $a->user['id']]);
    $a->signIn($new + $a->user);
}

// ---- The QR code ----

const QR_DATA = [1 => 19, 34, 55, 80, 108, 136, 156, 194, 232];  // bytes of data of versions 1 to 9, error correction L
const QR_CHECK = [1 => 7, 10, 15, 20, 26, 18, 20, 24, 30];       // bytes of error correction for each block: two blocks from version 6 on
const QR_ALIGN = [1 => [], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34], [6, 22, 38], [6, 24, 42], [6, 26, 46]];

/** $text (up to 230 bytes) as a QR code: the picture of qr_modules(), black on white with the empty border readers need. */
function qr_svg(string $text): string
{
    $rows = qr_modules($text);
    $d = '';
    foreach ($rows as $y => $row) {
        preg_match_all('/1+/', $row, $runs, PREG_OFFSET_CAPTURE);
        foreach ($runs[0] as [$run, $x]) $d .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h' . strlen($run) . 'v1h-' . strlen($run) . 'z';
    }
    $n = count($rows) + 8;
    return "<svg class=\"qr\" xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 $n $n\" shape-rendering=\"crispEdges\" role=\"img\"><path fill=\"#fff\" d=\"M0 0h{$n}v{$n}H0z\"/><path d=\"$d\"/></svg>";
}

/** The modules of the QR code (ISO/IEC 18004, bytes, level L), a string of 0 and 1 for each row. */
function qr_modules(string $text): array
{
    $v = 1;
    while (strlen($text) + 2 > QR_DATA[$v]) if (++$v > 9) throw new RuntimeException('Too long for a QR code');
    // The data: mode 0100, the length, the bytes, 0000, then filled up.
    $bits = '0100' . sprintf('%08b', strlen($text)) . implode('', array_map(fn ($c) => sprintf('%08b', ord($c)), str_split($text))) . '0000';
    $data = array_map('bindec', str_split($bits, 8));
    for ($i = 0; count($data) < QR_DATA[$v]; $i++) $data[] = $i % 2 ? 0x11 : 0xEC;
    $blocks = array_chunk($data, intdiv(QR_DATA[$v], $v < 6 ? 1 : 2));
    $checks = array_map(fn ($b) => qr_check($b, QR_CHECK[$v]), $blocks);
    $stream = '';
    foreach ([$blocks, $checks] as $set) for ($i = 0; $i < count($set[0]); $i++) foreach ($set as $b) $stream .= sprintf('%08b', $b[$i]);

    // The fixed patterns; null is free for data.
    $n = 17 + 4 * $v;
    $m = array_fill(0, $n, array_fill(0, $n, null));
    foreach ([[3, 3], [3, $n - 4], [$n - 4, 3]] as [$cy, $cx]) {
        for ($y = max(0, $cy - 4); $y <= min($n - 1, $cy + 4); $y++) for ($x = max(0, $cx - 4); $x <= min($n - 1, $cx + 4); $x++) {
            $m[$y][$x] = (int) !in_array(max(abs($y - $cy), abs($x - $cx)), [2, 4], true);
        }
    }
    foreach (QR_ALIGN[$v] as $cy) foreach (QR_ALIGN[$v] as $cx) {
        if ($m[$cy][$cx] !== null) continue; // in a corner
        for ($y = -2; $y <= 2; $y++) for ($x = -2; $x <= 2; $x++) $m[$cy + $y][$cx + $x] = (int) (max(abs($y), abs($x)) !== 1);
    }
    for ($i = 8; $i < $n - 8; $i++) $m[6][$i] = $m[$i][6] = 1 - $i % 2;
    if ($v > 6) {
        $info = ($v << 12) | qr_remainder($v, 0x1F25, 12);
        for ($i = 0; $i < 18; $i++) $m[intdiv($i, 3)][$n - 11 + $i % 3] = $m[$n - 11 + $i % 3][intdiv($i, 3)] = $info >> $i & 1;
    }
    $format = function (array $m, int $mask) use ($n): array {
        $info = (((1 << 3 | $mask) << 10) | qr_remainder(1 << 3 | $mask, 0x537, 10)) ^ 0x5412;
        for ($i = 0; $i < 15; $i++) {
            $bit = $info >> $i & 1;
            $m[$i < 6 ? $i : ($i < 8 ? $i + 1 : $n - 15 + $i)][8] = $bit;
            $m[8][$i < 8 ? $n - 1 - $i : ($i < 9 ? 7 : 14 - $i)] = $bit;
        }
        $m[$n - 8][8] = 1;
        return $m;
    };
    $fixed = $format($m, 0);

    // The data runs up and down in columns of two, from the right; the best of eight masks keeps big areas and false patterns out.
    $best = null;
    foreach (range(0, 7) as $mask) {
        $t = $format($m, $mask);
        $i = 0;
        for ($col = $n - 1, $up = true; $col > 0; $col -= 2, $up = !$up) {
            if ($col === 6) $col--;
            for ($k = 0; $k < $n; $k++) for ($x = $col; $x > $col - 2; $x--) {
                $y = $up ? $n - 1 - $k : $k;
                if ($fixed[$y][$x] !== null) continue;
                $on = match ($mask) {
                    0 => ($y + $x) % 2, 1 => $y % 2, 2 => $x % 3, 3 => ($y + $x) % 3, 4 => (intdiv($y, 2) + intdiv($x, 3)) % 2,
                    5 => $y * $x % 2 + $y * $x % 3, 6 => ($y * $x % 2 + $y * $x % 3) % 2, 7 => (($y + $x) % 2 + $y * $x % 3) % 2,
                } === 0;
                $t[$y][$x] = (int) ($stream[$i++] ?? '0') ^ (int) $on;
            }
        }
        $rows = array_map(fn ($r) => implode('', $r), $t);
        $score = qr_penalty($rows) + qr_penalty(array_map(fn ($x) => implode('', array_column($t, $x)), range(0, $n - 1))) + qr_areas($rows);
        if ($best === null || $score < $best[0]) $best = [$score, $rows];
    }
    return $best[1];
}

/** Runs of five and more, and what looks like a corner. */
function qr_penalty(array $rows): int
{
    $score = 0;
    foreach ($rows as $r) {
        preg_match_all('/0{5,}|1{5,}/', $r, $runs);
        foreach ($runs[0] as $run) $score += strlen($run) - 2;
        $score += 40 * (preg_match_all('/(?=10111010000)/', $r) + preg_match_all('/(?=00001011101)/', $r));
    }
    return $score;
}

/** Squares of 2 by 2 in one colour, and how far black is from the half. */
function qr_areas(array $rows): int
{
    $n = count($rows);
    $score = 0;
    for ($y = 1; $y < $n; $y++) for ($x = 1; $x < $n; $x++) {
        $c = $rows[$y][$x];
        if ($c === $rows[$y][$x - 1] && $c === $rows[$y - 1][$x] && $c === $rows[$y - 1][$x - 1]) $score += 3;
    }
    return $score + 10 * (int) floor(abs(substr_count(implode('', $rows), '1') * 100 / ($n * $n) - 50) / 5);
}

/** The error correction of a block: what is left of it after the division by the generator of $n bytes in GF(256). */
function qr_check(array $data, int $n): array
{
    static $exp = [], $log = [];
    if (!$exp) for ($i = 0, $x = 1; $i < 255; $i++) {
        [$exp[$i], $log[$x]] = [$x, $i];
        $x = $x << 1 ^ ($x > 127 ? 0x11D : 0);
    }
    $mul = fn (int $a, int $b) => $a && $b ? $exp[($log[$a] + $log[$b]) % 255] : 0;
    $gen = [1];
    for ($i = 0; $i < $n; $i++) {
        $next = [...$gen, 0];
        foreach ($gen as $k => $g) $next[$k + 1] ^= $mul($g, $exp[$i]);
        $gen = $next;
    }
    $rest = [...$data, ...array_fill(0, $n, 0)];
    foreach (array_keys($data) as $i) if ($lead = $rest[$i]) foreach ($gen as $k => $g) $rest[$i + $k] ^= $mul($g, $lead);
    return array_slice($rest, count($data));
}

/** The remainder of $value, with $n zero bits behind it, by the polynomial $by. */
function qr_remainder(int $value, int $by, int $n): int
{
    $value <<= $n;
    for ($bit = 31; $bit >= $n; $bit--) if ($value >> $bit & 1) $value ^= $by << ($bit - $n);
    return $value;
}
