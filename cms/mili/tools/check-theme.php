<?php
// Checks a theme the way the admin's 模板 page does before it switches: the site is built with it into a scratch folder,
// and what stops the build (the message names the template file and the line) or only warns is printed. Nothing of the
// site changes. Usage: php mili/tools/check-theme.php [theme] [--fresh]
//   theme    the folder in template/; default: the theme the site uses.
//   --fresh  leave the site's database alone: make an empty one, put the starter of the theme into it and build with
//            that, which is what a new site gets from the theme. Without a database this is the only way.
// Exit code 0: the build works (warnings may follow); 1: it does not.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';

$fresh = in_array('--fresh', $argv, true);
$args = array_values(array_filter(array_slice($argv, 1), fn ($a) => !str_starts_with($a, '--')));
$p = site_paths(dirname(__DIR__, 2));
$scratch = '';
try {
    $themes = theme_list($p['template']);
    $fresh = $fresh || !is_file($p['db']);
    $db = $fresh ? null : db_open($p['db']);
    $name = $args[0] ?? ($db ? theme_name(array_column($db->query("SELECT key, value FROM settings WHERE key = 'theme'")->fetchAll(PDO::FETCH_ASSOC), 'value', 'key'), $p['template']) : '');
    if (!isset($themes[$name])) throw new RuntimeException('Name a theme: ' . ($themes ? implode(', ', array_keys($themes)) : 'there is none in template/') . '. Usage: php mili/tools/check-theme.php [theme] [--fresh]');
    if ($themes[$name]['problems']) throw new RuntimeException("Theme $name is not complete:\n  " . implode("\n  ", $themes[$name]['problems']));

    if ($fresh) {
        if (!$themes[$name]['starter']) throw new RuntimeException("Theme $name has no starter in theme.json, so an empty site cannot be built with it. Check it against the site's database instead (without --fresh).");
        $scratch = sys_get_temp_dir() . '/check-theme-' . bin2hex(random_bytes(4));
        $p = ['template' => $p['template']] + site_paths($scratch);
        mkdir(dirname($p['db']), 0777, true);
        $db = db_open($p['db']);
        $db->beginTransaction();
        $made = starter_import($db, $themes[$name]['starter'], date('Y-m-d H:i:s'), "{$p['template']}/$name", $p['media']);
        $db->commit();
        echo 'Fresh site with the starter of ', $name, ': ', count($made), " items made.\n";
    }
    $warnings = theme_trial($db, $p, $name);
    foreach ($warnings as $w) echo "Warning: $w\n";
    echo "OK: the site builds with theme $name (", count($warnings), " warnings).\n";
    $code = 0;
} catch (Throwable $e) {
    echo "FAILED: {$e->getMessage()}\n";
    $code = 1;
} finally {
    $db = null; // Windows will not delete a database file that is still open
    if ($scratch !== '') remove_tree($scratch);
}
exit($code);
