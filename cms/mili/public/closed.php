<?php
// What every address of the site answers while it is closed (站点 › 站点信息 › 网站状态): the rules of the server lead here
// while html/closed.html is there (.htaccess, web.config, nginx.conf, router.php). 503 with Retry-After tells a search
// engine to come back later instead of dropping the pages. Nothing of the visitor's request is used.
header_remove('X-Powered-By');
$page = dirname(dirname(__DIR__)) . '/html/closed.html';
if (!is_file($page)) {
    // open again: a server that still led here for this address (IIS remembers some) gets one it does not know
    http_response_code(302);
    header('Cache-Control: no-store');
    header('Location: /?' . time());
    exit;
}
http_response_code(503);
header('Retry-After: 3600');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'");
header('Referrer-Policy: strict-origin-when-cross-origin');
if ((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET') !== 'HEAD') echo file_get_contents($page); // readfile() is off on some hosts
