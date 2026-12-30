<?php
// File system helpers. Paths use / on every system.
declare(strict_types=1);

/** Every file below $dir as a sorted list of paths relative to it, dotfiles included. */
function list_files(string $dir): array
{
    $dir = rtrim(str_replace('\\', '/', $dir), '/');
    if (!is_dir($dir)) return [];
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->isFile()) $out[] = substr(str_replace('\\', '/', $file->getPathname()), strlen($dir) + 1);
    }
    sort($out, SORT_STRING);
    return $out;
}

function write_file(string $file, string $content): void
{
    if (!is_dir(dirname($file))) mkdir(dirname($file), 0777, true);
    // fewer bytes than given: a full disk
    if (file_put_contents($file, $content) !== strlen($content)) throw new RuntimeException("Cannot write $file");
}

/** As write_file(), through a temporary file and a rename: whoever reads it meanwhile gets the old one or the new one, never a part. */
function replace_file(string $file, string $content): void
{
    $tmp = "$file.tmp-" . bin2hex(random_bytes(4));
    try {
        write_file($tmp, $content);
        if (!rename($tmp, $file)) throw new RuntimeException("Cannot write $file");
    } finally {
        @unlink($tmp); // there only when something failed
    }
}

/** Packs $file as $file.gz in its place. It stays as it is where PHP has no zlib, or there is no room for both. */
function gzip_file(string $file): void
{
    if (!function_exists('gzopen')) return;
    $in = @fopen($file, 'rb');
    $out = $in ? @gzopen("$file.gz.tmp", 'wb6') : false;
    $ok = (bool) $out;
    while ($ok && !feof($in)) {
        $part = (string) fread($in, 1 << 18);
        $ok = gzwrite($out, $part) === strlen($part);
    }
    if ($in) fclose($in);
    if ($out) $ok = gzclose($out) && $ok;
    if ($ok && @rename("$file.gz.tmp", "$file.gz")) unlink($file);
    else @unlink("$file.gz.tmp");
}

/** Writes what the packed file $gz holds to $file. */
function gunzip_file(string $gz, string $file): void
{
    $in = function_exists('gzopen') ? @gzopen($gz, 'rb') : false;
    $out = @fopen($file, 'xb');
    if (!$in || !$out) throw new RuntimeException("Cannot unpack $gz");
    while (!gzeof($in)) if (fwrite($out, (string) gzread($in, 1 << 18)) === false) throw new RuntimeException("Cannot write $file");
    gzclose($in);
    fclose($out);
}

function copy_file(string $from, string $to): void
{
    if (!is_file($from)) throw new RuntimeException("$from: not found");
    // A link may lead anywhere, such as to the database: a theme from elsewhere must not publish what it points to.
    if (is_link($from)) throw new RuntimeException("{$from}：这是一个链接（快捷方式），不复制它指向的文件，请换成真正的文件");
    if (!is_dir(dirname($to))) mkdir(dirname($to), 0777, true);
    if (!copy($from, $to)) throw new RuntimeException("Cannot copy $from to $to");
}

function copy_tree(string $from, string $to): void
{
    foreach (list_files($from) as $rel) copy_file("$from/$rel", "$to/$rel");
}

/**
 * Moves or renames a folder. Windows refuses that while a file in it is open: one being sent to a visitor, one a virus
 * scanner reads. Such a file is closed again in a moment, so this tries for up to $seconds.
 */
function move_dir(string $from, string $to, float $seconds = 5): bool
{
    $end = microtime(true) + (PHP_OS_FAMILY === 'Windows' ? $seconds : 0);
    while (!@rename($from, $to)) {
        clearstatcache();
        if (!is_dir($from) || file_exists($to) || microtime(true) > $end) return false;
        usleep(50_000);
    }
    return true;
}

function remove_tree(string $dir): void
{
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    rmdir($dir);
}

/** An absolute path with / separators, . and .. resolved without touching the disk; lowercase on Windows. */
function norm_path(string $path): string
{
    $path = str_replace('\\', '/', $path);
    if (!preg_match('#^([a-zA-Z]:)?/#', $path)) $path = str_replace('\\', '/', getcwd()) . "/$path";
    $parts = [];
    foreach (explode('/', $path) as $i => $seg) {
        if (($seg === '' && $i > 0) || $seg === '.') continue;
        if ($seg === '..') {
            if (count($parts) > 1) array_pop($parts);
            continue;
        }
        $parts[] = $seg;
    }
    $path = implode('/', $parts);
    return PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path;
}

/** True when $inner is $outer or anywhere below it. */
function path_contains(string $outer, string $inner): bool
{
    $outer = norm_path($outer);
    $inner = norm_path($inner);
    return $inner === $outer || str_starts_with($inner, rtrim($outer, '/') . '/');
}
