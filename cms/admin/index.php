<?php
// The admin's only entry point; the program behind it is mili/front.php.
// The name of this folder is the admin's address: http://127.0.0.1:8009/admin/ locally. Rename the folder to change it;
// it must stay beside mili/ (the program), template/ and html/.
// Locally, the site and the admin on one port: php -S 127.0.0.1:8009 -t html mili/router.php (or mili/启动后台.bat).
// Written for old PHP too: whatever version the host is set to, it must say what is wrong, not show a blank error 500.
header_remove('X-Powered-By'); // the PHP version tells an attacker which known holes to try
// before anything is read: a broken mili/config.php must not show the server's paths
if (function_exists('ini_set')) { // some hosts switch it off
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}
$mili = dirname(dirname(__FILE__)) . '/mili';
if (!@is_file($mili . '/compat.php') || !@is_file($mili . '/front.php')) {
    header('Content-Type: text/plain; charset=UTF-8', true, 500);
    exit("MILICMS 后台不能运行\n\n读不到程序文件夹 mili/。它要和后台文件夹放在同一层，并且上传完整。\n如果文件都在：域名绑定到了后台这个子目录，而主机只允许 PHP 读取绑定的目录（open_basedir）。请把域名绑定到上一层目录，用 /后台文件夹名/ 打开。\n");
}
require $mili . '/compat.php';
$problem = milicms_problem();
if ($problem !== '') milicms_stop($problem);
require $mili . '/front.php';
