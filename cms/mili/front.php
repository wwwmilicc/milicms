<?php
// The admin, run by <admin folder>/index.php once mili/compat.php found the host able to: every page is
// index.php?r=<page>, see Admin::ROUTES in mili/app/admin/core.php.
declare(strict_types=1);

if (!function_exists('milicms_stop')) exit; // only by the admin's index.php

// Nothing is sent before the headers: not the invisible mark some editors put at the start of mili/config.php, nor an error
// the host insists on showing. What gathers here is thrown away before the answer.
$level = ob_get_level();
ob_start();

// PHP's own server answers /admin without adding the /, and then the page's relative links miss the folder.
$folder = dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
if (preg_match('#^(/[\w.-]+)+\z#', $folder) && parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) === $folder) {
    header("Location: $folder/", true, 301);
    exit;
}

// What goes wrong outside Admin::handle() (which answers its own errors) is written to the log and said, not a blank page.
$failed = function (string $what) use (&$p): void {
    error_log(date('c') . " admin $what");
    while (ob_get_level()) ob_end_clean();
    if (preg_match('/Maximum execution time of (\d+)/', $what, $m)) milicms_stop("主机只让程序运行 {$m[1]} 秒，时间到了还没有做完。\n请在主机面板的 PHP 设置里把 max_execution_time 改成 120 或更大，再打开后台点一次「生成全站」。");
    if (str_contains($what, 'Allowed memory size')) milicms_stop("主机给 PHP 的内存不够，没有做完。\n请在主机面板的 PHP 设置里把 memory_limit 改成 256M 或更大，再试一次。");
    if (defined('SQLITE_TOO_OLD') && preg_match(SQLITE_TOO_OLD, $what)) milicms_stop("主机的 SQLite 太旧，读不了 3.15 或更早版本留下的数据库。\n请在自己的电脑上用 MILICMS 调试器打开一次后台，数据库会自动升级；再到「备份 › 打包网站」重新「打包整个网站」，上传并覆盖主机上的文件。");
    milicms_stop("程序出错，什么都没有改。详细原因写在 mili/data/logs/php-errors.log 里（用 FTP 或主机的文件管理打开）。\n常见原因：文件没有传完整，或者 mili/data 目录和里面的文件没有写权限。");
};
set_exception_handler(fn (Throwable $e) => $failed((string) $e));
register_shutdown_function(function () use ($failed): void {
    $e = error_get_last(); // a fatal error, such as the memory running out
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true) && !headers_sent()) $failed("{$e['message']} in {$e['file']}:{$e['line']}");
});

// the log first: a file missing from the upload stops the next line
if (!is_dir(__DIR__ . '/data/logs')) @mkdir(__DIR__ . '/data/logs', 0700, true);
ini_set('error_log', __DIR__ . '/data/logs/php-errors.log');
require __DIR__ . '/app/bootstrap.php';

$p = site_paths(dirname(__DIR__));
foreach ([$p['logs'], $p['sessions']] as $dir) if (!is_dir($dir)) @mkdir($dir, 0700, true);
// Where a host obeys none of the server rules and lists folders, an index.html keeps the random names in them unseen.
foreach ([__DIR__ . '/data', $p['backups'], $p['sessions'], $p['logs'], $p['inbox']] as $dir) if (is_dir($dir) && !is_file("$dir/index.html")) @file_put_contents("$dir/index.html", '');
try {
    $config = admin_config(__DIR__ . '/config.php');
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    exit("后台无法创建 mili/config.php，请检查 mili/ 目录的写权限。\n");
}
if ($config['debug']) ini_set('display_errors', '1');

$req = Request::fromGlobals();
// The site runs on https (站点信息): so does the admin. No https here, or no more: delete html/https.txt by FTP.
$there = trim((string) @file_get_contents($p['out'] . '/' . HTTPS_MARK));
if (!$req->https && $req->method === 'GET' && PHP_SAPI !== 'cli-server' && strcasecmp($there, "https://$req->host") === 0 && preg_match('~^/[\x21-\x7e]*\z~', (string) ($_SERVER['REQUEST_URI'] ?? ''))) {
    header('Cache-Control: no-store');
    header("Location: $there{$_SERVER['REQUEST_URI']}", true, 302);
    exit;
}
if (!admin_writable($p)) {
    // Static mode: the host keeps the site read-only. The lists of 安全配置 are in the database, so only mili/config.php counts.
    $res = Admin::ipAllowed($config, $req->ip) ? Admin::closed() : Admin::forbidden($req->ip);
} elseif (!Admin::ipAllowed($config, $req->ip, ($admin = new Admin($p, $config))->config('security'))) {
    $res = Admin::forbidden($req->ip); // before any session starts
} else {
    if (strlen((string) ($config['reset_key'] ?? '')) < RESET_KEY_MIN && reset_key($admin) === '') renew_reset_key($admin); // a new site, or one that came to this host in a package
    if (session_status() === PHP_SESSION_ACTIVE) { // a host with session.auto_start: ours, below, instead
        session_abort();
        header_remove('Set-Cookie');
    }
    // Sessions in mili/data/sessions: the host's shared session folder may be readable by other sites on the server. Only
    // someone signed in has a file there; what the sign-in page needs is in a cookie (admin/session.php).
    $begin = function (string $id) use ($p, $req): void {
        // Without this file every sign-in would be forgotten by the next page: say so instead.
        if (!start_session($id, $p['sessions'], $req->https)) milicms_stop("登录要用的文件夹 mili/data/sessions 不能写入，所以登录不了。\n请用 FTP 或主机的文件管理，给 mili/data 和它里面的所有文件夹加上写权限；或者删掉 mili/data/sessions 文件夹，再刷新这个页面，程序会重新建立它。");
    };
    $id = $_COOKIE[cookie_name('admin', $req->https)] ?? '';
    if (!is_string($id) || !preg_match('/^[A-Za-z0-9,-]{22,256}\z/', $id)) $id = ''; // not that of a session the host began
    if ($held = $id !== '' && is_file("{$p['sessions']}/sess_$id")) $begin($id);

    // A page fetched ahead (admin.js) may come with a session that signing in has just replaced: it gets no new one, which
    // would take the place of the right one in the browser. The browser drops this answer and asks again.
    if ($req->ahead && $id !== '' && (!$held || session_id() !== $id)) {
        if ($held) session_destroy(); // it ended a moment ago, and this is the new one PHP began instead
        header_remove('Set-Cookie');
        http_response_code(503);
        exit;
    }
    if ($held) {
        $state = &$_SESSION;
    } else {
        $kept = $_COOKIE[cookie_name('login', $req->https)] ?? '';
        $state = $was = login_state($kept, (string) $config['install_key'], time());
        unset($state['at']);
    }
    $res = $admin->handle($req, $state);
    if (session_counts($state)) {
        if (!$held) { // signed in just now
            $begin('');
            $_SESSION = $state;
        } elseif ($res->newSessionId) {
            session_regenerate_id(true);
        }
        session_write_close();
        if (isset($_COOKIE[cookie_name('login', $req->https)])) send_cookie('login', '', 0, $req->https);
    } else {
        if ($held) { // signed out: the file goes
            session_destroy();
            header_remove('Set-Cookie');
        }
        if ($id !== '') send_cookie('admin', '', 0, $req->https);
        // Sent again when it says something else, and every ten minutes, as it is good for IDLE_MAX seconds.
        if ($held || $state !== array_diff_key($was, ['at' => 1]) || ($was['at'] ?? 0) < time() - 600) send_cookie('login', login_cookie($state, (string) $config['install_key'], time()), 0, $req->https);
    }
    foreach ($res->cookies as $what => [$value, $seconds]) send_cookie($what, $value, $seconds, $req->https);
    if ($res->work) { // it takes a while, and the next page need not wait for it: the session is free now
        ignore_user_abort(true); // also when that page is there first
        $res->body = ($res->work)();
    }
}

if ($req->https) $res->headers += ['Strict-Transport-Security' => 'max-age=31536000']; // only once the admin runs on HTTPS
http_response_code($res->status);
foreach ($res->headers as $name => $value) header("$name: $value");
while (ob_get_level() > $level) $config['debug'] ? ob_end_flush() : ob_end_clean();
if ($res->file !== null) {
    if ($res->deleteFile) ignore_user_abort(true); // a download stopped halfway still deletes its file (a whole backup)
    header('Content-Length: ' . filesize($res->file));
    if ($req->method !== 'HEAD') readfile($res->file);
    if ($res->deleteFile) @unlink($res->file);
} elseif ($req->method !== 'HEAD') {
    echo $res->body;
}
if (isset($admin) && $admin->user !== null) { // 定时发布 and the like, once the page is there
    answer_sent();
    try {
        background_jobs($admin, $req);
    } catch (Throwable $e) {
        error_log(date('c') . " jobs $e");
    }
}
