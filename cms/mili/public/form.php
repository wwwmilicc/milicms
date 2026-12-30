<?php
// The address the site's 自定义表单 send to once 扩展 › 表单留言 › 接收地址 names it, such as http://<admin host>/form.php:
// each message is kept in mili/data/inbox for the admin and the daily mail (mili/app/admin/inbox.php). Unlike the admin,
// every visitor may reach it. Once it has answered, it publishes what is due (定时发布), sends the daily mail if that is due, and checks the files of the
// site (文件变动检查, mili/app/admin/filecheck.php) if that is due, so a scheduled task of the host that opens this
// address every hour gets the mail out on time, also on a day without messages.
declare(strict_types=1);
header_remove('X-Powered-By'); // the PHP version tells an attacker which known holes to try
// before anything is read: a broken mili/config.php must not show the server's paths
if (function_exists('ini_set')) { // some hosts switch it off
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

require __DIR__ . '/../compat.php';
require __DIR__ . '/../app/bootstrap.php';

$p = site_paths(dirname(__DIR__, 2));
ini_set('error_log', "{$p['inbox']}/php-errors.log"); // the one folder PHP may write while the site is read-only
$req = Request::fromGlobals();
$json = str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')
    ? (string) file_get_contents('php://input', false, null, 0, INBOX_MAX_BYTES + 1) : null;
$admin = null;
try {
    // It only reads the database, and PHP may not write it here: the admin upgrades it when it is next opened.
    $admin = new Admin($p, admin_config(dirname(__DIR__) . '/config.php'), migrate: false);
    $res = form_endpoint($admin, $req, $json, str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json'));
} catch (Throwable $e) {
    error_log(date('c') . " form.php $e");
    $res = new Response(500, "{\"success\":false}\n", ['Content-Type' => 'application/json', 'Access-Control-Allow-Origin' => '*', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
}

http_response_code($res->status);
foreach ($res->headers as $name => $value) header("$name: $value");
header('Content-Length: ' . strlen($res->body));
if ($req->method !== 'HEAD') echo $res->body;

// The visitor has the answer; the daily mail may take a few seconds more. A picture of the 验证码 (?code=1) is only that:
// where the host sends the answer when all is done, the visitor would wait for it.
if ($admin && $req->method !== 'OPTIONS' && $req->get('code') === '') {
    answer_sent();
    try {
        background_jobs($admin, $req); // 定时发布 and the like
    } catch (Throwable $e) {
        error_log(date('c') . " form.php $e");
    }
    try {
        inbox_digest($admin);
    } catch (Throwable) {
        // inbox_digest() keeps the reason for the admin's page, and tries again later
    }
    try {
        filecheck_auto($admin); // 文件变动检查, at most every FILECHECK_EVERY seconds
    } catch (Throwable $e) {
        error_log(date('c') . " form.php $e");
    }
}
