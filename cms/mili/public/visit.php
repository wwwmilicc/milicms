<?php
// The address 配置 › 统计 › 统计地址 names, such as http://<admin host>/visit.php: each page of the site reports its visit
// here ({visit:code}), kept in mili/data/inbox for the admin (mili/app/admin/stats.php). Unlike the
// admin, every visitor may reach it; it works while the rest of the site is read-only.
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
try {
    // It only reads the site's database, and PHP may not write it here: the admin upgrades it when it is next opened.
    $admin = new Admin($p, admin_config(dirname(__DIR__) . '/config.php'), migrate: false);
    $body = $req->method === 'POST' ? (string) file_get_contents('php://input', false, null, 0, VISIT_MAX_BYTES + 1) : '';
    $res = visit_endpoint($admin, $req, $body);
} catch (Throwable $e) {
    error_log(date('c') . " visit.php $e");
    $res = new Response(500, '', ['Access-Control-Allow-Origin' => '*', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
}

http_response_code($res->status);
foreach ($res->headers as $name => $value) header("$name: $value");
header('Content-Length: ' . strlen($res->body));
if ($req->method !== 'HEAD') echo $res->body;

if (isset($admin) && $req->method === 'POST') { // 定时发布 (mili/app/admin/jobs.php): the visitor waits for nothing
    answer_sent();
    try {
        background_jobs($admin, $req);
    } catch (Throwable $e) {
        error_log(date('c') . " visit.php $e");
    }
}
