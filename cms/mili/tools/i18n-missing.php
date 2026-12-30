<?php
// Lists the admin's Chinese texts that have no English yet in mili/app/admin/lang/en/*.php, by the file they are in.
// Usage: php mili/tools/i18n-missing.php [views|php] [--json]
//   views: only the templates (mili/views); php: only the PHP code (mili/app); --json: {text: [files]} for scripts.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);

require __DIR__ . '/../app/bootstrap.php';

$only = in_array($argv[1] ?? '', ['views', 'php'], true) ? $argv[1] : '';
// A template text may be found in any file; a piece of a PHP message only in the files not named views*.php.
$en = Translator::for('en');
$texts = $missing = [];
if ($only !== 'php') {
    $texts = i18n_template_texts(admin_twig(new Translator(), fn () => ''), dirname(__DIR__) . '/views');
    $missing = array_diff_key($texts, $en->dict);
}
if ($only !== 'views') {
    $php = i18n_php_texts([dirname(__DIR__) . '/app']);
    foreach ($php as $k => $files) $texts[$k] = array_merge($texts[$k] ?? [], $files);
    foreach (array_diff_key($php, $en->messages) as $k => $files) $missing[$k] = array_merge($missing[$k] ?? [], $files);
}

if (in_array('--json', $argv, true)) {
    echo json_encode($missing, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
    exit($missing ? 1 : 0);
}
$byFile = [];
foreach ($missing as $text => $files) foreach ($files as $f) $byFile[$f][] = $text;
ksort($byFile);
foreach ($byFile as $f => $list) {
    echo "== $f (", count($list), ")\n";
    foreach ($list as $text) echo "  $text\n";
}
echo count($missing), ' of ', count($texts), " texts have no English.\n";
exit($missing ? 1 : 0);
