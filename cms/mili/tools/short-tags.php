<?php
// Writes the tags of a theme in their short forms: {list scode=news page=1} as {list news page}, [list:title] inside its
// list as [title], {if([list:i]==1)} as {if [i]=1}. The pages stay the same: each template is checked to become the
// same Twig as before, and a tag that would not is left as it is. The long forms go on working, so no theme has to be
// written anew. Usage: php mili/tools/short-tags.php [theme] [--write]
//   theme    the folder in template/; default: every theme.
//   --write  change the files; without it they are only named.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/maker/short.php';

$p = site_paths(dirname(__DIR__, 2));
$write = in_array('--write', $argv, true);
$args = array_values(array_filter(array_slice($argv, 1), fn ($a) => !str_starts_with($a, '--')));
$themes = theme_list($p['template']);
if ($args && !isset($themes[$args[0]])) exit('There is no theme ' . $args[0] . ' in template/: ' . implode(', ', array_keys($themes)) . "\n");
// The fields [price] may name: those of the site's models and of the theme's own.
$site = is_file($p['db']) ? db_open($p['db'])->query('SELECT DISTINCT key FROM model_fields')->fetchAll(PDO::FETCH_COLUMN) : [];
$code = 0;
foreach ($args ? [$args[0]] : array_keys($themes) as $theme) {
    $fields = $site;
    foreach ($themes[$theme]['starter']['models'] ?? [] as $m) foreach ($m['fields'] ?? [] as $f) $fields[] = (string) $f['key'];
    $n = 0;
    foreach (list_files($dir = "{$p['template']}/$theme") as $f) {
        if (!str_ends_with($f, '.twig')) continue;
        $src = (string) file_get_contents("$dir/$f");
        try {
            $new = short_tags($src, array_values(array_unique($fields)));
        } catch (Twig\Error\SyntaxError $e) {
            echo "$theme/$f line {$e->getTemplateLine()}: {$e->getRawMessage()}\n";
            $code = 1;
            continue;
        }
        if ($new === $src) continue;
        echo "$theme/$f: ", strlen($src) - strlen($new), " characters shorter\n";
        if ($write) file_put_contents("$dir/$f", $new);
        $n++;
    }
    echo "$theme: $n templates ", $write ? 'written' : 'can be shorter (--write changes them)', "\n";
}
exit($code);
