<?php
// What a browser keeps for the admin, in cookies no script can read (front.php sends them):
//   admin   the session of someone signed in, or waiting for the 验证码 after the right password: a file in
//           mili/data/sessions, so it can be ended here
//   login   what the sign-in page needs before that: its CSRF token and the message waiting. It is signed and lies with the
//           browser alone: whoever only opens the page, a million times over, leaves no file behind on the host
//   device  a random token of a browser that has signed in (table devices), known again for DEVICE_DAYS
// On HTTPS each has the prefix __Host-: the browser then keeps it to this host, Secure, for every path.
declare(strict_types=1);

const LOGIN_KEEPS = ['csrf' => 1, 'flash' => 1, 'moved' => 1]; // of a session nobody is signed in to
const DEVICE_DAYS = 390;  // browsers keep a cookie 400 days at most
const DEVICES_MAX = 30;   // browsers known for one account, the last ones used

function cookie_name(string $what, bool $https): string
{
    return ($https ? '__Host-' : '') . "maisom_$what";
}

/** $seconds 0: until the browser is closed. '' deletes the cookie. */
function send_cookie(string $what, string $value, int $seconds, bool $https): void
{
    setcookie(cookie_name($what, $https), $value, ['expires' => $value === '' ? 1 : ($seconds ? time() + $seconds : 0),
        'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => $https]);
}

/** Whether the session has to be kept here: someone is signed in, or gave the right password and is asked for the 验证码. */
function session_counts(array $session): bool
{
    return isset($session['uid']) || isset($session['code']);
}

/** The cookie login: LOGIN_KEEPS of $session, signed. */
function login_cookie(array $session, string $secret, int $now): string
{
    $pack = function (array $what) use ($secret, $now): string {
        $data = rtrim(strtr(base64_encode((string) json_encode($what + ['at' => $now], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)), '+/', '-_'), '=');
        return "$data." . hash_hmac('sha256', "login $data", $secret);
    };
    $keep = array_intersect_key($session, LOGIN_KEEPS);
    $out = $pack($keep);
    return strlen($out) <= 3500 ? $out : $pack(array_diff_key($keep, ['flash' => 1])); // a browser drops a cookie over 4 KB
}

/** What login_cookie() kept, and when ('at'); [] when the cookie is not from here or older than IDLE_MAX. */
function login_state(mixed $cookie, string $secret, int $now): array
{
    if (!is_string($cookie) || !preg_match('/^([\w-]{1,4000})\.([0-9a-f]{64})\z/', $cookie, $m) || !hash_equals(hash_hmac('sha256', "login $m[1]", $secret), $m[2])) return [];
    $was = json_decode((string) base64_decode(strtr($m[1], '-_', '+/')), true);
    if (!is_array($was) || !is_int($was['at'] ?? null) || $was['at'] > $now + 60 || $was['at'] < $now - IDLE_MAX) return [];
    return array_intersect_key($was, LOGIN_KEEPS + ['at' => 1]);
}

/**
 * Starts the session $id, or a new one for ''. By the options of session_start() where a host has switched ini_set()
 * off; files, whatever else the host keeps sessions in: front.php looks for the file.
 */
function start_session(string $id, string $folder, bool $https): bool
{
    session_save_path($folder);
    session_name(cookie_name('admin', $https));
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => $https]);
    session_id($id);
    return @session_start(['save_handler' => 'files', 'use_strict_mode' => '1', 'use_only_cookies' => '1',
        'gc_maxlifetime' => (string) IDLE_MAX, 'gc_probability' => '1', 'gc_divisor' => '100']);
}

// ---- Browsers known ----

/** The browser of $req among those $name has signed in with (id of devices); 0 when it is not. */
function known_device(Admin $a, Request $req, string $name): int
{
    return $req->device === '' ? 0 : (int) $a->value('SELECT d.id FROM devices d JOIN users u ON u.id = d.user_id WHERE d.hash = ? AND u.username = ?', [hash('sha256', $req->device), $name]);
}

/** Whoever has just signed in will be known in this browser: other accounts of the same browser stay known in it too. */
function remember_device(Admin $a, Request $req): void
{
    // Only a token given out here, never one the browser came with from somewhere.
    $token = $req->device !== '' && $a->value('SELECT 1 FROM devices WHERE hash = ?', [hash('sha256', $req->device)]) ? $req->device : bin2hex(random_bytes(32));
    $user = (int) $a->user['id'];
    db_put($a->db, 'devices', ['user_id' => $user, 'hash' => hash('sha256', $token)], ['used_at' => $a->time()]);
    $a->run('DELETE FROM devices WHERE used_at < ?', [$a->time(-DEVICE_DAYS * 86400)]);
    $a->run('DELETE FROM devices WHERE user_id = ? AND id NOT IN (SELECT id FROM devices WHERE user_id = ? ORDER BY used_at DESC, id DESC LIMIT ' . DEVICES_MAX . ')', [$user, $user]);
    $a->cookies['device'] = [$token, DEVICE_DAYS * 86400];
}

/** The password of the account $user is new: whoever knew the old one is known in no browser any more, but for the one of $req. */
function forget_devices(Admin $a, int $user, ?Request $req = null): void
{
    $a->run('DELETE FROM devices WHERE user_id = ? AND hash <> ?', [$user, $req && $req->device !== '' ? hash('sha256', $req->device) : '']);
}
