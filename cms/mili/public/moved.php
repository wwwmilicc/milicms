<?php
// Sends a visitor on to where something is now, with 301, so a search engine moves what it knows of it. The rules of the
// server lead here (.htaccess, web.config, nginx.conf, router.php):
//   milicms_page=OLD   a page that has another address now (旧网址自动跳转): html/OLD/moved.txt, of the build, has it
//                      "302 ADDRESS" there: a section with a 跳转链接 of the owner, on this site or another
//   milicms_https=1    any address asked for with http, once the site runs on https (站点信息 › HTTPS): html/https.txt has its start
// It goes only where those two files say. Written for old PHP too.
// Some hosts have https without telling their rules, which then lead here for ever: PHP is told, so the page is sent from here.
header_remove('X-Powered-By');
$html = dirname(dirname(__DIR__)) . '/html';
$page = isset($_GET['milicms_page']) && is_string($_GET['milicms_page']) ? $_GET['milicms_page'] : '';
$to = '';
$code = 301;
if (isset($_GET['milicms_https'])) {
    $base = trim((string) @file_get_contents("$html/https.txt"));
    $path = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
    if ((!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && stripos($_SERVER['HTTP_X_FORWARDED_PROTO'], 'https') === 0)) {
        $base = '';
        $types = array('html' => 'text/html; charset=UTF-8', 'xml' => 'application/xml; charset=UTF-8', 'txt' => 'text/plain; charset=UTF-8', 'js' => 'text/javascript; charset=UTF-8', 'ico' => 'image/x-icon');
        if (preg_match('~^/((?:[a-z0-9-]+/)*)([a-zA-Z0-9_-]+\.(html|xml|txt|js|ico))?(?:\?|\z)~', $path, $m)) {
            $file = $html . '/' . $m[1] . (empty($m[2]) ? 'index.html' : $m[2]);
            if (empty($m[2]) && is_file("$html/{$m[1]}moved.txt")) {
                $page = rtrim($m[1], '/');
            } elseif (is_file($file)) {
                header('X-Content-Type-Options: nosniff');
                header('Content-Type: ' . $types[empty($m[3]) ? 'html' : $m[3]]);
                readfile($file);
                exit;
            }
        }
    }
    // not /mili/public/moved.php itself, by whatever server gives the address after its rules here
    if (preg_match('~^https://[a-z0-9.-]+(:\d+)?\z~i', $base)) $to = $base . (preg_match('~^/[\x21-\x7e]*\z~', $path) && strpos($path, 'moved.php') === false ? $path : '/');
}
if ($to === '' && preg_match('~^[a-z0-9-]+(/[a-z0-9-]+)*\z~', $page)) {
    $path = trim((string) @file_get_contents("$html/$page/moved.txt"));
    if (preg_match('~^/([a-z0-9-]+/)*\z~', $path)) {
        $query = $_GET;
        unset($query['milicms_page'], $query['milicms_https']);
        $to = $path . ($query ? '?' . http_build_query($query) : ''); // where the visitor came from, for the statistics
    } elseif (preg_match('~^302 ((?:https?://[^\s/\\\\]|/(?![/\\\\]))[\x21-\x7e]*)\z~i', $path, $m)) {
        $to = $m[1];
        $code = 302;
    }
}
header('X-Content-Type-Options: nosniff');
if ($to === '') {
    http_response_code(404);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    if (is_file("$html/404.html")) echo file_get_contents("$html/404.html");
    exit;
}
header('Cache-Control: ' . ($code === 302 ? 'no-cache' : 'max-age=3600')); // a browser keeps a 301 for good otherwise, and the address may be given to a new page
header("Location: $to", true, $code);
