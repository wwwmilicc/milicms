<?php
// Runs every mili/test/*.test.php: php mili/test/run.php [name filter] [part/parts]
// With 3/10 it runs the 3rd of 10 parts, for ten runs at the same time; each run has a scratch folder of its own.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);

require __DIR__ . '/../app/bootstrap.php';

// Twig names a compiled template after its path, and each test copies its templates to a new scratch folder: every
// test adds classes that PHP never frees, about 1 MB a test. One build of a site needs about 10 MB.
ini_set('memory_limit', '512M');

define('ROOT', str_replace(DIRECTORY_SEPARATOR, '/', dirname(__DIR__, 2))); // the project root, with / separators

$GLOBALS['tests'] = [];
$GLOBALS['scratch'] = sys_get_temp_dir() . '/maisom-php-test-' . bin2hex(random_bytes(4));

function test(string $name, callable $fn): void
{
    $GLOBALS['tests'][] = [$name, $fn];
}

function same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new AssertionError(($message === '' ? '' : "$message\n") . 'expected: ' . var_export($expected, true) . "\nactual:   " . var_export($actual, true));
    }
}

function ok(bool $condition, string $message): void
{
    if (!$condition) throw new AssertionError($message);
}

function throws(callable $fn, string $pattern): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if (!preg_match($pattern, $e->getMessage())) throw new AssertionError("expected an error matching $pattern, got: {$e->getMessage()}");
        return;
    }
    throw new AssertionError("expected an error matching $pattern, nothing was thrown");
}

/** A new empty folder, removed when the run ends. */
function scratch(string $name): string
{
    $dir = $GLOBALS['scratch'] . "/$name-" . bin2hex(random_bytes(3));
    mkdir($dir, 0777, true);
    return $dir;
}

/**
 * A project root with the test content of mili/test/fixture (a database at schema 2, its photos and maisom, the theme it
 * is built with: test data, no part of the system) and the templates, and nothing generated yet. open_root() then
 * migrates the database to the current schema.
 */
function project_copy(string $name): string
{
    $root = scratch($name);
    $p = site_paths($root);
    mkdir(dirname($p['db']), 0777, true);
    $fixture = new PDO('sqlite:' . $p['db']);
    $fixture->beginTransaction(); // one write to disk instead of one per row
    $fixture->exec(file_get_contents(__DIR__ . '/fixture/site.sql'));
    $fixture->exec("INSERT INTO settings (key, value) VALUES ('theme', 'maisom')");
    $fixture->commit();
    copy_tree(__DIR__ . '/fixture/media', $p['media']);
    copy_tree(ROOT . '/template', $p['template']);
    copy_tree(__DIR__ . '/fixture/template', $p['template']);
    return $root;
}

/** The database of a project root, migrated to the current schema. */
function open_root(string $root): PDO
{
    return db_open(site_paths($root)['db']);
}

/** Every file below $dir with a hash of its content. */
function tree(string $dir): array
{
    $out = [];
    foreach (list_files($dir) as $rel) $out[$rel] = md5_file("$dir/$rel");
    return $out;
}

/** The folders below $dir with none of $pages in them: a server may list their files. */
function bare_folders(string $dir, array $pages): array
{
    $out = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $f) {
        if ($f->isDir() && !array_filter($pages, fn ($page) => is_file("$f/$page"))) $out[] = substr(str_replace('\\', '/', (string) $f), strlen($dir) + 1);
    }
    sort($out);
    return $out;
}

/** Fails with the files that differ, and the first line that differs in the first of them. */
function same_tree(string $expected, string $actual): void
{
    $a = tree($expected);
    $b = tree($actual);
    $diff = [];
    foreach (array_keys($a + $b) as $rel) {
        if (!isset($a[$rel])) $diff[] = "$rel: only in $actual";
        elseif (!isset($b[$rel])) $diff[] = "$rel: only in $expected";
        elseif ($a[$rel] !== $b[$rel]) $diff[] = "$rel: differs";
    }
    if (!$diff) return;
    sort($diff);
    $first = '';
    foreach (array_keys($a) as $rel) {
        if (!isset($b[$rel]) || $a[$rel] === $b[$rel]) continue;
        $la = explode("\n", file_get_contents("$expected/$rel"));
        $lb = explode("\n", file_get_contents("$actual/$rel"));
        for ($i = 0; ($la[$i] ?? null) === ($lb[$i] ?? null); $i++);
        $first = "\nfirst difference, $rel line " . ($i + 1) . ":\n- " . ($la[$i] ?? '(end of file)') . "\n+ " . ($lb[$i] ?? '(end of file)');
        break;
    }
    throw new AssertionError(count($diff) . " files differ:\n" . implode("\n", array_slice($diff, 0, 20)) . $first);
}

$filter = $argv[1] ?? '';
foreach (glob(__DIR__ . '/*.test.php') as $file) require $file;
$failed = 0;
$run = 0;
[$part, $parts] = preg_match('#^([1-9]\d*)/([1-9]\d*)\z#', $argv[2] ?? '1/1', $m) && $m[1] <= $m[2] ? [(int) $m[1], (int) $m[2]] : exit("part/parts, such as 3/10\n");
$n = 0;
foreach ($GLOBALS['tests'] as [$name, $fn]) {
    if ($filter !== '' && stripos($name, $filter) === false) continue;
    if ($n++ % $parts !== $part - 1) continue;
    $run++;
    $t = microtime(true);
    try {
        $fn();
        printf("ok   %s (%d ms)\n", $name, (microtime(true) - $t) * 1000);
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL $name\n     " . str_replace("\n", "\n     ", $e->getMessage()) . "\n";
        if (!$e instanceof AssertionError) echo '     at ' . $e->getFile() . ':' . $e->getLine() . "\n";
        if (getenv('TRACE')) echo $e->getTraceAsString(), "\n";
    }
}
gc_collect_cycles(); // closes the databases the tests kept in reference cycles, so Windows can delete them
remove_tree($GLOBALS['scratch']);
echo ($run - $failed) . " passed, $failed failed\n";
exit($failed ? 1 : 0);
