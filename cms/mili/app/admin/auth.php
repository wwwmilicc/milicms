<?php
// Signing in and out, the default account, changing the password, and a new one with the reset key.
declare(strict_types=1);

// 安全配置: login_limit failed sign-ins from one IP, or for one user name, within login_minutes lock signing in until
// the oldest one is that old. A browser the account has signed in with before counts only its own (session.php).
const CDN_SHARE = 20;           // behind a CDN many visitors come from one IP: it may fail this many times more often
const RESET_KEY_MIN = 16;       // characters; a shorter one, typed into mili/config.php by hand, is none
const LOGIN_LOG_DAYS = 90;      // failed and refused sign-ins older than this are deleted from the log
// The account of a new site, and the password it, an account added in 用户 and one reset there start with (the owner's choice,
// 2026-12-24). It is no secret: each sign-in with it opens 安全向导 (wizard.php), and the dashboard warns until it is changed.
const DEFAULT_ACCOUNT = 'admin';
const DEFAULT_PASSWORD = '123456';

/**
 * bcrypt, which the PHP of every host can check: the data of this computer, uploaded to a host, signs in there too.
 * Argon2id, used before v2.9 where PHP had it, fails there; do_login changes it to bcrypt at the next sign-in.
 */
function password_algo(): string
{
    return PASSWORD_BCRYPT;
}

/**
 * Checked when the user name does not exist, so the answer takes as long as for a real one: of the cost password_hash()
 * gives, 12 from PHP 8.4 on. Made from random bytes.
 */
function dummy_hash(): string
{
    return sprintf('$2y$%02d$NsXMqspYb6BtIq4TUYcdA.BGWL/T68t9/uvxEOpz9BNAosDgEba72', PASSWORD_BCRYPT_DEFAULT_COST);
}

/**
 * How many accounts have a password hash this PHP can check, and how many it cannot, such as Argon2id of before v2.9 on
 * a host whose PHP lacks it: no password is right for those. Counts only, so what is said with them tells no one which
 * accounts there are.
 *
 * @return array{int, int} [can check, cannot check]
 */
function hash_counts(Admin $a): array
{
    $n = [0, 0];
    foreach ($a->all('SELECT password_hash FROM users') as $u) $n[(int) (password_get_info($u['password_hash'])['algo'] === null)]++;
    return $n;
}

/**
 * Why a new password is refused, or null. $policy: 安全配置's 密码策略 (pw_min, never below 8; the boxes of
 * PASSWORD_RULES). Any characters are allowed; the password is checked exactly as typed. A letter is one of any
 * language, a Chinese character too; a symbol anything but a letter or a digit, a space too.
 */
function password_problem(string $password, string $repeat, array $policy): ?string
{
    $min = max(CONFIG_RANGES['pw_min'][0], (int) ($policy['pw_min'] ?? CONFIG_DEFAULTS['security']['pw_min']));
    if (mb_strlen($password) < $min) return "密码至少要 {$min} 个字符。";
    // bcrypt reads only the first 72 bytes: refuse a longer one instead of cutting it.
    if (strlen($password) > 72) return '密码最多 72 个字节（一个汉字算 3 个字节）。';
    if (!empty($policy['pw_letters_digits']) && !(preg_match('/\p{L}/u', $password) && preg_match('/\p{N}/u', $password))) return '密码要同时有字母和数字。';
    if (!empty($policy['pw_case']) && !(preg_match('/\p{Lu}/u', $password) && preg_match('/\p{Ll}/u', $password))) return '密码要同时有大写字母和小写字母。';
    if (!empty($policy['pw_symbol']) && !preg_match('/[^\p{L}\p{N}]/u', $password)) return '密码要有符号（字母和数字以外的字符，例如 ! @ # 或空格）。';
    if (common_password($password)) return '这个密码太常见，很容易被猜到，请换一个。';
    if ($password !== $repeat) return '两次输入的密码不一样。';
    return null;
}

/** 密码策略 for the pages that set a password: the shortest length, and the whole rule as one sentence. */
function password_policy(Admin $a): array
{
    $sec = $a->config('security');
    $min = max(CONFIG_RANGES['pw_min'][0], $sec['pw_min']);
    $rules = array_filter(PASSWORD_RULES, fn ($k) => $sec[$k], ARRAY_FILTER_USE_KEY);
    return ['min' => $min, 'hint' => "至少 {$min} 个字符" . implode('', array_map(fn ($r) => "，$r", $rules)) . '。'];
}

/**
 * In the most used passwords (ASVS 6.2.4), in any case: for each shortest length 密码策略 allows, 8 to 12, the 3,000
 * most used that long or longer. The list, in lower case, is mili/app/common-passwords.txt, taken from
 * Pwdb_top-1000000.txt of SecLists (MIT license).
 */
function common_password(string $password): bool
{
    static $list = null;
    $list ??= array_flip(file(dirname(__DIR__) . '/common-passwords.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
    return isset($list[mb_strtolower($password)]);
}

function page_login(Admin $a, Request $req, string $error = '', string $username = ''): Response
{
    // Data uploaded to a host whose PHP checks none of its password hashes: no one can sign in, so straight to 忘记密码.
    // Not while one account can sign in, and not for do_login, which shows its error here.
    if ($req->method === 'GET') {
        [$can, $cannot] = hash_counts($a);
        if ($can === 0 && $cannot > 0) {
            $a->flash('error', '这台服务器的 PHP 验证不了现有账号的密码（密码是在别的电脑上设置的）。请用重设密钥设置一次新密码，以后就能正常登录。');
            return Response::redirect('?r=reset');
        }
    }
    $first = first_account($a);
    return $a->view('login', ['error' => $error, 'username' => $username !== '' ? $username : $first, 'first' => $first, 'default_password' => DEFAULT_PASSWORD, 'moved' => !empty($a->session['moved']), 'cdn' => $req->input('cdn') === '1']);
}

/**
 * Whether PHP sees the address of a CDN or proxy instead of the visitor's: as the owner said (tie_ip off), or as the last
 * sign-in showed. That is told by the headers of someone who knew the password, never by those of just anyone.
 */
function behind_cdn(Admin $a): bool
{
    return !$a->config('security')['tie_ip'] || $a->state('cdn') === '1';
}

/** After a sign-in: what behind_cdn() goes by, and the browser is known from now on. */
function signed_in_here(Admin $a, Request $req): void
{
    $cdn = $req->named !== '' && visitor_ip($req->named) !== visitor_ip($req->ip) ? '1' : '';
    if ($a->state('cdn') !== $cdn) $a->setState('cdn', $cdn);
    remember_device($a, $req);
}

/**
 * A try to get in as $name from this IP: the login, or 忘记密码 ($key). Counted and written down as a failure in one locked
 * step, before the slow check of the password or the key, so guesses sent at the same moment each see the others.
 * The id of its row in the log, for the caller to turn into a success; null when there were too many tries.
 */
function login_attempt(Admin $a, Request $req, string $name, string $failure, bool $key = false): ?int
{
    $sec = $a->config('security');
    $since = $a->time(-$sec['login_minutes'] * 60);
    // By visitor_ip(): the addresses of one IPv6 /64 are one guesser, who could use a new one for each try.
    $a->db->sqliteCreateFunction('visitor_ip', fn ($ip) => visitor_ip((string) $ip), 1);
    $net = visitor_ip($req->ip);
    $a->db->exec('BEGIN IMMEDIATE');
    try {
        $a->run("DELETE FROM logs WHERE type IN ('login_failed', 'login_blocked') AND created_at < ?", [$a->time(-LOGIN_LOG_DAYS * 86400)]);
        // A browser $name has signed in with before counts only its own failures, so guesses from elsewhere do not lock
        // the owner out there. In a browser never used before they can (doc/ASVS第1级自查.md, 剩余风险). The reset key cannot
        // be guessed, so wrong passwords do not keep anyone from it, nor what others type for this name: only its own tries count.
        $device = known_device($a, $req, $name);
        $fails = fn (string $of, int|string $is) => (int) $a->value("SELECT count(*) FROM logs WHERE type = 'login_failed' AND created_at >= ? AND $of = ?" . ($key ? ' AND message = ?' : ''), $key ? [$since, $is, $failure] : [$since, $is]);
        $locked = $device ? $fails('device', $device) >= $sec['login_limit']
            : !$key && $fails('username', $name) >= $sec['login_limit'] || $fails('visitor_ip(ip)', $net) >= $sec['login_limit'] * (behind_cdn($a) ? CDN_SHARE : 1);
        [$attempt, $tell] = [null, false];
        if (!$locked) {
            $a->log('login_failed', $failure, $name, $device); // becomes login_ok when the password is right
            $attempt = (int) $a->db->lastInsertId();
        } elseif (!$a->value("SELECT 1 FROM logs WHERE type = 'login_blocked' AND created_at >= ? AND visitor_ip(ip) = ?", [$since, $net])) {
            // Mailed for the first IP locked in a window only: guesses from many IPs must not flood the mailbox.
            $tell = !$a->value("SELECT 1 FROM logs WHERE type = 'login_blocked' AND created_at >= ?", [$since]);
            $a->log('login_blocked', '登录失败次数太多，没有检查密码', $name); // once per IP and window, so the log stays small
        }
        $a->db->exec('COMMIT');
    } catch (Throwable $e) {
        $a->db->exec('ROLLBACK');
        throw $e;
    }
    // Sent after COMMIT, so a slow mail server holds no lock.
    if ($tell) notify($a, 'on_lock', '后台登录被锁定', "登录失败的次数太多，这个 IP 暂时不能登录后台。\n账号：$name\nIP 地址：$req->ip\n设备：" . ($req->agent ?: '不知道') . "\n时间：" . date('Y-m-d H:i:s', $a->now()));
    return $attempt;
}

function do_login(Admin $a, Request $req): Response
{
    $name = mb_substr(one_line($req->input('username')), 0, 100);
    $attempt = login_attempt($a, $req, $name, '用户名或密码不对');
    if ($attempt === null) return page_login($a, $req, "登录失败的次数太多，请 {$a->config('security')['login_minutes']} 分钟后再试。", $name);

    $user = $a->one('SELECT * FROM users WHERE username = ?', [$name]);
    $right = password_verify($req->input('password'), $user['password_hash'] ?? dummy_hash());
    if (!$right || $user === null) {
        return page_login($a, $req, hash_counts($a)[1] > 0
            ? '用户名或密码不对。如果确定密码没错：有的账号的密码是在别的电脑上设置的，这台服务器的 PHP 不支持 Argon2id，验证不了。请点「忘记密码？」，用 mili/config.php 里的重设密钥重新设置密码。'
            : '用户名或密码不对。', $name);
    }
    // Said only after the right password, so it tells a stranger nothing about which accounts exist.
    if ($user['disabled']) {
        $a->run("UPDATE logs SET message = '账号已停用' WHERE id = ?", [$attempt]);
        return page_login($a, $req, '这个账号已经停用，请其他管理员在「用户」里启用。', $name);
    }
    // Argon2id of before v2.9 too; not a password longer than bcrypt reads, set then: it would be cut short.
    if (strlen($req->input('password')) <= 72 && password_needs_rehash($user['password_hash'], password_algo())) {
        $user['password_hash'] = password_hash($req->input('password'), password_algo());
        $a->run('UPDATE users SET password_hash = ? WHERE id = ?', [$user['password_hash'], $user['id']]);
    }
    $tied = $req->input('cdn') !== '1'; // asked on the sign-in page once the address has changed
    return $user['totp'] !== '' ? ask_code($a, $req, $user, $attempt, $tied) : signed_in($a, $req, $user, $attempt, $tied);
}

/**
 * Signs $user in; the row $attempt of the log was a failure until now. $tied false: a CDN in front changes the address each
 * time, so no session is tied to it from now on when $user may change 配置, else only this one is not.
 */
function signed_in(Admin $a, Request $req, array $user, int $attempt, bool $tied = true): Response
{
    $a->run('UPDATE users SET last_login_at = ? WHERE id = ?', [$a->time(), $user['id']]);
    $a->run("UPDATE logs SET type = 'login_ok', message = '登录成功' WHERE id = ?", [$attempt]);
    $a->signIn($user);
    signed_in_here($a, $req);
    if (!$tied && !$a->may('config')) {
        $a->session['ip'] = null;
    } elseif (!$tied && $a->config('security')['tie_ip']) {
        $a->setConfig('security', ['tie_ip' => 0]);
        $a->log('config', '登录时选了「网站前面有 CDN」：以后网络地址变了不退出登录');
    }
    notify($a, 'on_login', '有人登录了后台', "账号：{$user['username']}\nIP 地址：$req->ip\n设备：" . ($req->agent ?: '不知道') . "\n时间：" . date('Y-m-d H:i:s', $a->now()));
    return Response::redirect(wizard_due($a) ? '?r=wizard' : '?r=home');
}

function do_logout(Admin $a, Request $req): Response
{
    $a->log('logout', '退出');
    $a->signOut();
    $res = Response::redirect('?r=login');
    $res->headers['Clear-Site-Data'] = '"cache", "storage"'; // nothing of the admin stays in the browser
    return $res;
}

/** A new site has no account: makes DEFAULT_ACCOUNT, an administrator. One statement, so of two requests at once one makes it. */
function default_account(Admin $a): void
{
    $st = $a->db->prepare('INSERT INTO users (username, password_hash, created_at, must_change_password) SELECT ?, ?, ?, 1 WHERE NOT EXISTS (SELECT 1 FROM users)');
    $st->execute([DEFAULT_ACCOUNT, password_hash(DEFAULT_PASSWORD, password_algo()), $a->time()]);
    if ($st->rowCount()) $a->log('setup', '新建了默认账号', DEFAULT_ACCOUNT);
}

/** Whether $user still signs in with DEFAULT_PASSWORD. */
function default_password(array $user): bool
{
    return $user['must_change_password'] && password_verify(DEFAULT_PASSWORD, $user['password_hash']);
}

/**
 * The name of the site's only account while it still has DEFAULT_PASSWORD, for the login page to tell both (the owner's
 * choice, 2026-12-24); '' once the password is changed. With more accounts the page tells nothing: a visitor would
 * learn which of them was just reset.
 */
function first_account(Admin $a): string
{
    $users = $a->all('SELECT * FROM users LIMIT 2');
    return count($users) === 1 && default_password($users[0]) ? $users[0]['username'] : '';
}

function page_reset(Admin $a, Request $req, string $error = '', string $username = ''): Response
{
    return $a->view('reset', ['error' => $error, 'username' => $username, 'pw' => password_policy($a), 'has_key' => reset_key($a) !== '']);
}

/**
 * The reset key as mili/config.php has it now, '' for none. Read in the text: where a host has switched opcache_invalidate()
 * off, PHP goes on giving the file as it was for a while, and a key just used would be good again.
 */
function reset_key(Admin $a): string
{
    $text = (string) @file_get_contents(dirname($a->paths['db'], 3) . '/mili/config.php');
    $key = preg_match("/^[ \t]*'reset_key'[ \t]*=>[ \t]*'([^'\\\\]*)'/m", $text, $m) ? $m[1] : (string) ($a->config['reset_key'] ?? '');
    return strlen($key) < RESET_KEY_MIN ? '' : $key;
}

/**
 * Gives mili/config.php another reset key, the one 忘记密码 asks for. Each host has its own: 打包网站 leaves it out
 * (package_config()), so whoever once took a package away cannot set a password with it. False when PHP may not write the file.
 */
function renew_reset_key(Admin $a): bool
{
    $root = dirname($a->paths['db'], 3);
    $file = "$root/mili/config.php";
    if (!is_file($file)) return false;
    $was = (string) @hash_file('sha256', $file);
    $key = bin2hex(random_bytes(16));
    try {
        config_set($file, 'reset_key', $key, RESET_KEY_NOTE);
    } catch (Throwable) {
        return false;
    }
    $a->config['reset_key'] = $key;
    filecheck_expect($a, 'mili/config.php', $was);
    return true;
}

/** 更换重设密钥 (安全配置): nobody is shown it, not even here: it is read in the file. */
function do_config_key(Admin $a, Request $req): Response
{
    if (renew_reset_key($a)) {
        $a->log('config', '更换了重设密钥');
        $a->flash('ok', '重设密钥已经更换，旧的不能再用。新的在 mili/config.php 里 reset_key 那一行。');
    } else {
        $a->flash('error', '不能写入 mili/config.php，重设密钥没有更换。请让主机允许 PHP 写这个文件，再试一次。');
    }
    return Response::redirect('?r=config.security#key');
}

/**
 * 忘记密码: a new password for an account, with the reset key from mili/config.php, so only someone who can open the
 * server's files can set one. The key is good once. Then signed in: every other session of the account ends, as the
 * password is new.
 */
function do_reset(Admin $a, Request $req): Response
{
    $name = mb_substr(one_line($req->input('username')), 0, 100);
    $attempt = login_attempt($a, $req, $name, '忘记密码：用户名或重设密钥不对', true);
    if ($attempt === null) return page_reset($a, $req, "失败的次数太多，请 {$a->config('security')['login_minutes']} 分钟后再试。", $name);
    $key = reset_key($a);
    $user = $a->one('SELECT * FROM users WHERE username = ?', [$name]);
    if ($key === '' || !hash_equals($key, js_trim($req->input('reset_key'))) || $user === null) {
        return page_reset($a, $req, '用户名或重设密钥不对。重设密钥在 mili/config.php 里 reset_key 那一行，用过一次就会换新的。', $name);
    }
    $a->run('DELETE FROM logs WHERE id = ?', [$attempt]); // the key was right: no failure
    $error = password_problem($req->input('password'), $req->input('password2'), $a->config('security'));
    if ($error !== null) return page_reset($a, $req, $error, $name);
    if ($user['disabled']) return page_reset($a, $req, '这个账号已经停用，请其他管理员在「用户」里启用。', $name);
    $user['password_hash'] = password_hash($req->input('password'), password_algo());
    $user['must_change_password'] = 0;
    $had = $user['totp'] !== ''; // the phone may be what is lost
    $user['totp'] = '';
    $a->run("UPDATE users SET password_hash = ?, must_change_password = 0, last_login_at = ?, totp = '', totp_codes = '[]' WHERE id = ?", [$user['password_hash'], $a->time(), $user['id']]);
    forget_devices($a, (int) $user['id']);
    $a->signIn($user);
    signed_in_here($a, $req);
    $a->log('password', '用重设密钥重设了密码' . ($had ? '，两步验证也关闭了' : ''));
    notify($a, 'on_login', '有人重设了后台密码', "账号：{$user['username']}\nIP 地址：$req->ip\n设备：" . ($req->agent ?: '不知道') . "\n时间：" . date('Y-m-d H:i:s', $a->now()));
    $a->flash('ok', '密码已经重设，已经登录。' . ($had ? '两步验证也关闭了，需要的话请重新开启。' : ''));
    if (!renew_reset_key($a)) $a->flash('error', '不能写入 mili/config.php，用过的重设密钥还能再用。请让主机允许 PHP 写这个文件，再到「配置 › 安全配置」点「更换重设密钥」。');
    return Response::redirect('?r=home');
}

function page_account(Admin $a, Request $req, string $error = '', array $totp = []): Response
{
    $from = "FROM logs WHERE username = ? AND type IN ('login_ok', 'login_failed', 'login_blocked', 'logout', 'setup', 'password')";
    $pager = pager($req, (int) $a->value("SELECT count(*) $from", [$a->user['username']]));
    $logs = $a->all("SELECT * $from ORDER BY id DESC LIMIT " . PAGE_SIZE . " OFFSET {$pager['offset']}", [$a->user['username']]);
    foreach ($logs as &$l) $l['device'] = agent_label($l['agent']);
    return $a->view('account', ['error' => $error, 'logs' => $logs, 'pager' => $pager, 'pw' => password_policy($a), 'ask_current' => !default_password($a->user), 'totp' => totp_view($a, $req, $totp)], empty($totp['error']) ? 200 : 422);
}

/** 修改我的密码, and the step 修改密码 of 安全向导, where an account that may manage 用户 can also take another user name. */
function do_password(Admin $a, Request $req): Response
{
    $wizard = $req->input('from') === 'wizard';
    $was = $a->user['username'];
    $name = $wizard && $a->may('users') && one_line($req->input('new_username')) !== '' ? one_line($req->input('new_username')) : $was;
    $again = fn (string $error) => $wizard ? page_wizard($a, $req, ['password' => $error], ['username' => $name]) : page_account($a, $req, $error);
    // DEFAULT_PASSWORD is not asked for: everyone knows it.
    if (!default_password($a->user)) {
        $wrong = check_current_password($a, $req, $again);
        if ($wrong !== null) return $wrong;
    }
    $error = match (true) {
        mb_strlen($name) > 50 => '请填写用户名，最多 50 个字。',
        $name !== $was && (bool) $a->value('SELECT 1 FROM users WHERE username = ?', [$name]) => '已经有这个用户名了。',
        password_verify($req->input('password'), $a->user['password_hash']) => '新密码不能和现在的密码一样。',
        default => password_problem($req->input('password'), $req->input('password2'), $a->config('security')),
    };
    if ($error !== null) return $again($error);
    $hash = password_hash($req->input('password'), password_algo());
    $a->run('UPDATE users SET username = ?, password_hash = ?, must_change_password = 0 WHERE id = ?', [$name, $hash, $a->user['id']]);
    forget_devices($a, (int) $a->user['id'], $req);
    // This session stays; every other session of this account ends.
    $a->signIn(['username' => $name, 'password_hash' => $hash, 'must_change_password' => 0] + $a->user);
    $a->log('password', '修改了密码');
    if ($name !== $was) $a->log('user', "用户名从 $was 改成了 $name");
    $a->flash('ok', $name === $was ? '密码已经修改。' : "密码和用户名已经修改，以后用 $name 登录。");
    return Response::redirect(wizard_back($req, '?r=account'));
}

/**
 * The page to show when the current password typed is wrong ($again makes it), or null when it is right. Each try is a
 * failed login until it proves right, counted before the slow check as at the login: someone with a stolen session
 * cannot guess the password at leisure. Counted in the session, which one request at a time has: by the IP a CDN would
 * give a few tries for each of its addresses. Too many and the session ends, and the login waits as after wrong logins.
 */
function check_current_password(Admin $a, Request $req, Closure $again): ?Response
{
    $sec = $a->config('security');
    $wrong = array_values(array_filter((array) ($a->session['wrong'] ?? []), fn ($t) => $t >= $a->now() - $sec['login_minutes'] * 60));
    if (count($wrong) >= $sec['login_limit']) {
        $a->log('logout', '修改密码时现在的密码错了太多次，已退出登录');
        $a->signOut();
        return page_login($a, $req, "现在的密码错了太多次，已经退出登录，请 {$sec['login_minutes']} 分钟后再登录。");
    }
    $a->log('login_failed', '修改密码时，现在的密码不对', null, known_device($a, $req, $a->user['username']));
    $attempt = (int) $a->db->lastInsertId();
    if (!password_verify($req->input('current'), $a->user['password_hash'])) {
        $a->session['wrong'] = [...$wrong, $a->now()];
        return $again('现在的密码不对。');
    }
    $a->run('DELETE FROM logs WHERE id = ?', [$attempt]);
    unset($a->session['wrong']);
    return null;
}

/** 用户管理. An account made here starts with DEFAULT_PASSWORD, and is asked at each sign-in to change it. */
function page_users(Admin $a, Request $req, string $username = '', string $error = '', int $role = 2): Response
{
    $users = $a->all("SELECT u.id, u.username, u.created_at, u.last_login_at, u.disabled, u.must_change_password, u.role_id, u.totp <> '' AS totp,
        (SELECT name FROM roles WHERE id = u.role_id) AS role_name,
        (SELECT count(*) FROM logs WHERE type = 'login_ok' AND username = u.username) AS logins,
        (SELECT ip FROM logs WHERE type = 'login_ok' AND username = u.username ORDER BY id DESC LIMIT 1) AS last_ip
        FROM users u ORDER BY u.id");
    [$users, $pager] = page_rows($req, $users);
    return $a->view('users', ['users' => $users, 'pager' => $pager, 'me' => (int) $a->user['id'], 'username' => $username, 'error' => $error,
        'roles' => $a->all('SELECT id, name FROM roles ORDER BY id'), 'role' => $role, // a new account is 普通用户 unless chosen otherwise
        'default_password' => DEFAULT_PASSWORD, 'open' => $error !== '' || $req->int('new') === 1], $error ? 422 : 200);
}

function do_user_add(Admin $a, Request $req): Response
{
    $name = one_line($req->input('username'));
    $role = (int) $req->input('role');
    $error = match (true) {
        $name === '' || mb_strlen($name) > 50 => '请填写用户名，最多 50 个字。',
        (bool) $a->value('SELECT 1 FROM users WHERE username = ?', [$name]) => '已经有这个用户名了。',
        !$a->value('SELECT 1 FROM roles WHERE id = ?', [$role]) => '请选择角色。',
        default => '',
    };
    if ($error !== '') return page_users($a, $req, $name, $error, $role);
    $a->run('INSERT INTO users (username, password_hash, created_at, must_change_password, role_id) VALUES (?, ?, ?, 1, ?)',
        [$name, password_hash(DEFAULT_PASSWORD, password_algo()), $a->time(), $role]);
    $a->log('user', "新增账号 $name");
    $a->flash('ok', "已新增账号 {$name}，初始密码 " . DEFAULT_PASSWORD . ' 。谁都猜得到这个密码，请让对方现在就登录，按提示改成自己的密码。');
    return Response::redirect('?r=users');
}

/** The account a user.* action is for. Never your own: that one changes on the page account (改我的密码, linked from 用户管理) only. */
function managed_user(Admin $a, Request $req): array|Response
{
    $u = $a->one('SELECT * FROM users WHERE id = ?', [$req->int('id')]);
    if (!$u) return $a->error(404, '没有这个账号。');
    if ((int) $u['id'] === (int) $a->user['id']) {
        $a->flash('error', '不能停用、删除自己的账号，不能改自己的角色，也不能在这里重设自己的密码；自己的密码点自己那一行的「改我的密码」。');
        return Response::redirect('?r=users');
    }
    return $u;
}

function do_user_reset(Admin $a, Request $req): Response
{
    $u = managed_user($a, $req);
    if ($u instanceof Response) return $u;
    forget_devices($a, (int) $u['id']);
    // A new password hash also ends every session of that account (Admin::checkSession).
    $a->run("UPDATE users SET password_hash = ?, must_change_password = 1, totp = '', totp_codes = '[]' WHERE id = ?", [password_hash(DEFAULT_PASSWORD, password_algo()), $u['id']]);
    $a->log('user', "重设账号 {$u['username']} 的密码" . ($u['totp'] !== '' ? '，两步验证也关闭了' : ''));
    $a->flash('ok', "账号 {$u['username']} 的密码已经重设成初始密码 " . DEFAULT_PASSWORD . ' 。它正在用的登录都已退出' . ($u['totp'] !== '' ? '，两步验证也关闭了' : '') . '。谁都猜得到这个密码，请让对方现在就登录，按提示改掉。');
    return Response::redirect('?r=users');
}

function do_user_toggle(Admin $a, Request $req): Response
{
    $u = managed_user($a, $req);
    if ($u instanceof Response) return $u;
    $a->run('UPDATE users SET disabled = 1 - disabled WHERE id = ?', [$u['id']]);
    $a->log('user', ($u['disabled'] ? '启用' : '停用') . "账号 {$u['username']}");
    $a->flash('ok', $u['disabled'] ? "已启用 {$u['username']}。" : "已停用 {$u['username']}：不能再登录，正在用的登录也已退出。");
    return Response::redirect('?r=users');
}

function do_user_delete(Admin $a, Request $req): Response
{
    $u = managed_user($a, $req);
    if ($u instanceof Response) return $u;
    $a->run('DELETE FROM users WHERE id = ?', [$u['id']]);
    $a->log('user', "删除账号 {$u['username']}");
    $a->flash('ok', "已删除 {$u['username']}。它的日志还保留着。");
    return Response::redirect('?r=users');
}
