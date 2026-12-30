<?php
// Writes dev/doc/开发手册.md: the 开发手册 as Markdown, in Chinese, without the lists of one site's own names (the admin's
// ?r=help&format=md adds those). Then the same manual in chapters into the 开发手册 section (manual) of the starter of
// the theme mili (template/mili/theme.json), in place of the entries it has there. Run it after changing
// mili/app/admin/help.php; config.test.php fails until both match. Usage: php mili/tools/manual.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);

require __DIR__ . '/../app/bootstrap.php';

$file = dirname(__DIR__, 3) . '/dev/doc/开发手册.md';
file_put_contents($file, help_markdown('zh'));
echo 'Written: ', $file, "\n";

$theme = dirname(__DIR__, 2) . '/template/mili/theme.json';
$json = file_get_contents($theme);
$langs = array_column(json_decode($json, true, flags: JSON_THROW_ON_ERROR)['starter']['languages'], 'code');
$j = fn (mixed $v): string => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$pairs = fn (array $v, string $sep): string => implode($sep, array_map(fn ($k) => "{$j($k)}: {$j($v[$k])}", array_keys($v)));
$entries = '';
foreach (help_starter_entries('manual', $langs) as $e) { // laid out like the other entries of theme.json
    $v = $e['values'];
    $entries .= "      {\"column\": {$j($e['column'])}, \"slug\": {$j($e['slug'])}, \"values\": {\n"
        . "        \"title\": {" . $pairs($v['title'], ', ') . "},\n"
        . "        \"summary\": {\n          " . $pairs($v['summary'], ",\n          ") . "\n        },\n"
        . "        \"body\": {\n          " . $pairs($v['body'], ",\n          ") . "\n        }\n      }},\n";
}
$start = strpos($json, "\n      {\"column\": \"manual\"");
if ($start === false || !preg_match('/\n      \{"column": "(?!manual")/', $json, $next, PREG_OFFSET_CAPTURE, $start + 1)) {
    exit("No entries of the section manual, followed by those of another, in $theme\n");
}
$json = substr($json, 0, $start + 1) . $entries . substr($json, $next[0][1] + 1);
json_decode($json, flags: JSON_THROW_ON_ERROR);
file_put_contents($theme, $json);
echo 'Written: ', $theme, ' (', count(help_chapters('zh')), " chapters)\n";
