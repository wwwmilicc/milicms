<?php
// Loads the libraries and the site code. Every entry point (build.php, admin/index.php, the tests) starts here.
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/text.php';
require __DIR__ . '/files.php';
require __DIR__ . '/db.php';
require __DIR__ . '/content.php';
require __DIR__ . '/tags.php';
require __DIR__ . '/render.php';
require __DIR__ . '/links.php';
require __DIR__ . '/build.php';
require __DIR__ . '/addresses.php';
require __DIR__ . '/theme.php';
require __DIR__ . '/closed.php';
require __DIR__ . '/images.php';
require __DIR__ . '/captcha.php';
require __DIR__ . '/mail.php';
require __DIR__ . '/ftp.php';
foreach (['core', 'session', 'cache', 'i18n', 'config', 'auth', 'totp', 'roles', 'columns', 'entries', 'entry', 'history', 'editor', 'models', 'site', 'themes', 'system', 'wizard', 'manual', 'backup', 'packages', 'ftp', 'transfer', 'extend', 'inbox', 'stats', 'filecheck', 'https', 'jobs'] as $f) require __DIR__ . "/admin/$f.php";

date_default_timezone_set('Asia/Shanghai'); // the © year in the footer, and the names of the database backups

/** Where everything lives, from the project root (the folder holding mili/, admin/, template/ and html/). */
function site_paths(string $root): array
{
    return [
        'db' => "$root/mili/data/" . db_name($root),
        'media' => "$root/upload/media",              // photos and attachments, shown at /upload/media/<file> (media_url())
        'staging' => "$root/mili/data/build",         // pages are generated here, then copied to out; there only while a build runs
        'backups' => "$root/mili/data/backups",
        'sessions' => "$root/mili/data/sessions",     // the admin's sign-ins
        'logs' => "$root/mili/data/logs",             // the admin's error log
        'inbox' => "$root/mili/data/inbox",           // 表单留言: stays writable while the rest is read-only (inbox.php)
        'offline' => "$root/mili/data/offline",       // the pages of the site while it is closed (closed.php)
        'manifest' => "$root/mili/data/html-files.json", // the files the last build put in out, with their sha256 (filecheck.php)
        'lock' => "$root/mili/data/build.lock",
        'template' => "$root/template",
        'out' => "$root/html",
    ];
}

/** The file name of a database in mili/data: letters, digits, _ and -, then .sqlite. */
const DB_NAME = '/^[\w-]{1,64}\.sqlite\z/';

/**
 * The name of the site's database in mili/data: 'db' of mili/config.php, which the admin sets once to a random name
 * (改数据库名, do_config_db) so that no one can guess its URL; site.sqlite until then. When config.php has lost
 * that line (made anew after it was deleted), the one renamed database there, before a site.sqlite: that is an empty
 * one a request made, opening the database by its old name while it was being renamed.
 */
function db_name(string $root): string
{
    $file = "$root/mili/config.php";
    $config = is_file($file) ? require $file : [];
    $name = is_array($config) ? ($config['db'] ?? '') : '';
    if (is_string($name) && preg_match(DB_NAME, $name)) return $name;
    $renamed = glob("$root/mili/data/site-*.sqlite") ?: [];
    return count($renamed) === 1 ? basename($renamed[0]) : 'site.sqlite';
}
