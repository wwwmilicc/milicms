<?php
// Loaded first by every address of the program (admin/index.php, mili/public/form.php and visit.php), before anything a
// host could trip over. Functions the host has switched off (disable_functions) get a harmless stand-in, as a call to one
// stops PHP 8 with a fatal error that no @ hides. Warnings go to the log only. And milicms_problem() says in words what is
// missing, where the admin would otherwise be a blank error 500. Written for old PHP on purpose (no types, no ?? or fn): a
// host set to PHP 5 or 7 must be able to read this file to say so.

if (!function_exists('ini_set')) { function ini_set($name, $value) { return false; } }
if (!function_exists('set_time_limit')) { function set_time_limit($seconds) { return false; } }
if (!function_exists('ignore_user_abort')) { function ignore_user_abort($enable = null) { return 0; } }
if (!function_exists('error_log')) {
    function error_log($message, $type = 0, $file = null, $headers = null)
    {
        return $type === 3 && $file !== null && @file_put_contents($file, $message, FILE_APPEND) !== false;
    }
}
if (!function_exists('readlink')) { function readlink($path) { return ''; } }
if (!function_exists('gethostbyname')) { function gethostbyname($name) { return $name; } }
if (!function_exists('gethostname')) { function gethostname() { return 'localhost'; } }
if (!function_exists('ini_get')) { function ini_get($name) { return ''; } } // text, as the callers expect
if (!function_exists('usleep')) { function usleep($microseconds) { } }
if (!function_exists('chdir')) { function chdir($folder) { return false; } }
if (!function_exists('getcwd')) { function getcwd() { return dirname(dirname(__FILE__)); } }
if (!function_exists('readfile')) {
    function readfile($file)
    {
        $h = @fopen($file, 'rb');
        if (!$h) return false;
        for ($n = 0; !feof($h); $n += strlen($part)) {
            $part = (string) fread($h, 65536);
            echo $part;
        }
        fclose($h);
        return $n;
    }
}
if (!function_exists('scandir')) {
    function scandir($folder)
    {
        $names = array();
        try {
            foreach (new DirectoryIterator($folder) as $f) $names[] = $f->getFilename();
        } catch (Exception $e) {
            return false;
        }
        sort($names, SORT_STRING);
        return $names;
    }
}
// For the patterns the program uses: * in the last part only.
if (!function_exists('glob')) {
    function glob($pattern, $flags = 0)
    {
        $folder = dirname($pattern);
        $like = '~^' . str_replace('\*', '.*', preg_quote(basename($pattern), '~')) . '\z~s';
        $out = array();
        foreach (is_dir($folder) ? (array) scandir($folder) : array() as $name) {
            if ($name === false || $name[0] === '.' || !preg_match($like, $name)) continue;
            if (!($flags & GLOB_ONLYDIR) || is_dir("$folder/$name")) $out[] = "$folder/$name";
        }
        return $out;
    }
}
// No connection: the mail and the address check say so, as when nothing answers.
if (!function_exists('stream_socket_client')) {
    function stream_socket_client($address, &$errno = null, &$error = null, $timeout = null, $flags = 4, $context = null)
    {
        $errno = 0;
        $error = '主机禁用了 stream_socket_client 函数，不能连接别的服务器';
        return false;
    }
}

// Warnings go to the log, never to the page, with the server's paths in them: also where the host shows them and lets no
// program switch that off.
if (ini_set('display_errors', '0') === false) {
    set_error_handler('milicms_quiet');
}
function milicms_quiet($level, $message, $file = '', $line = 0)
{
    if (error_reporting() & $level) error_log("PHP: $message in $file:$line");
    return true;
}

/** Why the program cannot run on this host, in words for its owner; '' when it can. */
function milicms_problem()
{
    if (PHP_VERSION_ID < 80200) {
        return '主机的 PHP 版本是 ' . PHP_VERSION . '，后台需要 8.2 或更新的版本。请在主机控制面板里切换 PHP 版本。';
    }
    $missing = array();
    foreach (array('pdo_sqlite', 'mbstring', 'session', 'json', 'ctype', 'dom') as $ext) {
        if (!extension_loaded($ext)) $missing[] = $ext;
    }
    if ($missing) {
        return '主机的 PHP 没有打开这些扩展：' . implode('、', $missing) . '。请在主机控制面板的 PHP 设置里打开它们，或请主机商打开。';
    }
    try {
        $db = new PDO('sqlite::memory:');
        $version = (string) $db->query('SELECT sqlite_version()')->fetchColumn();
    } catch (Exception $e) {
        return '主机的 SQLite 不能使用：' . $e->getMessage();
    }
    if (version_compare($version, '3.7.17', '<')) { // SQLITE_MIN, app/db.php
        return '主机的 SQLite 版本是 ' . $version . '，后台需要 3.7.17 或更新的版本。它跟着主机的 PHP 走：请换一个 PHP 版本试试，还不行就请主机商升级，或换一台主机。';
    }
    return '';
}

/** A page of plain text for the owner, and the end of the request. */
function milicms_stop($text)
{
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
    }
    echo "MILICMS 后台不能运行\n\n", $text, "\n";
    exit;
}
