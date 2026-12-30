<?php
// Generates the whole site from mili/data/site.sqlite and the theme in template/ into html/. Run: php mili/build.php
// --all or --saved <stamp> <user>: behind the pages of the admin (生成全站, or a save that goes online by itself); only the
// admin on PHP's own server starts these (publish_process()).
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/app/bootstrap.php';

try {
    $p = site_paths(dirname(__DIR__));
    if (!is_file($p['db'])) throw new RuntimeException('No database: put the site\'s site.sqlite in mili/data/');
    if (in_array($argv[1] ?? '', ['--all', '--saved'], true)) {
        ini_set('error_log', "{$p['logs']}/php-errors.log");
        $a = new Admin($p, admin_config(__DIR__ . '/config.php'));
        $a->req = new Request();
        $a->user = $a->one('SELECT * FROM users WHERE id = ?', [(int) ($argv[3] ?? 0)]);
        publish_now($a, (string) ($argv[2] ?? ''), $argv[1] === '--all');
        exit;
    }
    $db = db_open($p['db']);
    $version = $db->query("SELECT value FROM state WHERE key = 'content_version'")->fetchColumn(); // as it was read: a change saved meanwhile waits
    $result = build_site($db, $p);
    // The admin no longer says that there are changes not built yet.
    if ($version !== false) db_put($db, 'state', ['key' => 'published_version'], ['value' => $version]);
    foreach ($result['warnings'] as $w) fwrite(STDERR, "Warning: $w\n");
    echo 'Built ' . count($result['pages']) . " pages → html/ ({$result['written']} files written, {$result['deleted']} deleted)\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
