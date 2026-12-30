<?php
// The site and the admin on one port of PHP's own server (MILICMS调试器.exe, mili/启动后台.bat), from the site folder:
//   php -S 127.0.0.1:8009 -t html mili/router.php
// The admin is the top-level folder that holds index.php (admin/, or whatever it was renamed to): /admin/ is its address.
// html/ is the site; the pictures, styles and scripts of its pages are those in template/<theme>/assets/ and upload/media/.
// What html/ does not have, mili/public answers: form.php and visit.php. The rest of mili/, template/ and upload/ is not
// served, as on a host (.htaccess).
// The admin opens at 127.0.0.1 and the site at localhost: two origins, so a script of the site (statistics, one a
// generated template brought along) cannot read the admin in the same browser and act as its user.
// With 局域网访问 on (lan=1 in mili/data/debugger.ini) the server listens on 0.0.0.0 instead: other computers then open the
// site at http://<this computer's IP>:8009/, and still not the admin, whatever name they ask for.
declare(strict_types=1);

// Not parse_url(): //x.php is a host without a path to it, and the server would run x.php. It would also read x.php#y as x.php.
$path = rawurldecode(explode('?', (string) ($_SERVER['REQUEST_URI'] ?? '/'), 2)[0]);
// a : would reach a file's other streams on Windows (index.php::$DATA is its source), which also drops a . or a space at the
// end of a name (x.php. is x.php)
if (str_contains($path, '..') || str_contains($path, "\0") || str_contains($path, '\\') || preg_match('~[:#]|[. ](/|\z)~', $path)) {
    http_response_code(400);
    return true;
}
$root = dirname(__DIR__);
$first = explode('/', ltrim($path, '/'))[0];
$admin = preg_match('/^[\w-]+\z/', $first) && !in_array(strtolower($first), ['mili', 'okmi', 'template', 'upload', 'html'], true) && is_file("$root/$first/index.php");
// By the address the request came from: a Host header says what its sender likes.
if ($admin && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "后台只能在运行它的那台电脑上打开（网址用 127.0.0.1）。\nThe admin opens only on the computer it runs on, at 127.0.0.1.\n";
    return true;
}
if (preg_match('/^(127\.0\.0\.1|localhost)(:\d+)?\z/i', (string) ($_SERVER['HTTP_HOST'] ?? ''), $host) && (strtolower($host[1]) === 'localhost') === $admin) {
    header('Location: http://' . ($admin ? '127.0.0.1' : 'localhost') . ($host[2] ?? '') . $_SERVER['REQUEST_URI'], true, 302);
    return true;
}
// The admin before the site: a column with the admin's name would otherwise hide it (columns.php refuses that name).
if ($admin) {
    $file = $root . $path;
} else {
    // As the rules of a host: no hidden file, no web.config, and no program runs or shows but those two of mili/public.
    if (preg_match('~/\.(?!well-known(/|\z))|/web\.config\z|\.(php\d*|pht|phtml|phar|phps)(/|\.|\z)~i', $path) && $path !== '/form.php' && $path !== '/visit.php') {
        http_response_code(403);
        return true;
    }
    $site = "$root/html";
    // 网站状态 closed (站点信息): every address of the site is the closed page.
    if (is_file("$site/closed.html") && $path !== '/form.php' && $path !== '/visit.php' && !str_starts_with($path, '/.well-known/')) {
        require __DIR__ . '/public/closed.php';
        return true;
    }
    // An address a page had before (旧网址自动跳转).
    if (preg_match('~^/([a-z0-9/-]+?)/?\z~', $path, $m) && is_file("$site/$m[1]/moved.txt")) {
        $_GET = ['milicms_page' => $m[1]] + $_GET;
        require __DIR__ . '/public/moved.php';
        return true;
    }
    if (is_file($site . $path) || is_file(rtrim($site . $path, '/') . '/index.html')) return false; // the server sends it
    // What a page shows from beside html/: the same types as the rules of a host let through.
    $shown = preg_match('~^/(template/[^/]+/assets/.+\.(css|js|html|xml|txt|png|jpe?g|webp|gif|ico|woff2?|ttf|otf|eot|pdf|docx?|xlsx?|pptx?|zip)$|upload/media/.+\.(webp|jpe?g|png|pdf|docx?|xlsx?|pptx?|zip)$)~i', $path) === 1;
    $file = $shown ? $root . $path : __DIR__ . '/public' . $path;
}
$url = $path;
if (is_dir($file)) { // /admin/ (or /admin, which the admin sends on to /admin/)
    $file = rtrim($file, '/') . '/index.php';
    $url = rtrim($path, '/') . '/index.php';
}
if (!is_file($file) || str_contains($path, '/.')) {
    if ($admin || !is_file("$root/html/404.html")) return false; // not found: the server's 404
    http_response_code(404);
    header('Content-Type: text/html; charset=UTF-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') readfile("$root/html/404.html");
    return true;
}

if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'php') {
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $url; // as on a host with the project folder as the web root
    $_SERVER['SCRIPT_FILENAME'] = $file;
    chdir(dirname($file));
    require $file;
    return true;
}
// The admin's styles, scripts, pictures and the editor's files, and those of the pages of the site.
$types = ['css' => 'text/css', 'js' => 'text/javascript', 'mjs' => 'text/javascript', 'json' => 'application/json', 'map' => 'application/json',
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml',
    'ico' => 'image/x-icon', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf', 'eot' => 'application/vnd.ms-fontobject',
    'txt' => 'text/plain', 'xml' => 'application/xml', 'html' => 'text/html', 'pdf' => 'application/pdf', 'zip' => 'application/zip'];
$type = $types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
header('Content-Type: ' . $type . (str_starts_with($type, 'text/') || $type === 'application/json' ? '; charset=UTF-8' : ''));
header('X-Content-Type-Options: nosniff');
if ($admin) {
    // The browser keeps them: those of admin.css?v=… for good, as the address changes with the file (Admin::assets()), the rest for a day.
    header('Cache-Control: ' . (isset($_GET['v']) ? 'max-age=31536000, immutable' : 'max-age=86400'));
} else {
    // A file of the site changes as soon as it is saved, while its template is being made: the browser asks each time, and gets it only when it did.
    $tag = '"' . dechex((int) filemtime($file)) . '-' . dechex((int) filesize($file)) . '"';
    header('Cache-Control: no-cache');
    header("ETag: $tag");
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $tag) {
        http_response_code(304);
        return true;
    }
}
header('Content-Length: ' . filesize($file));
if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') readfile($file);
return true;
