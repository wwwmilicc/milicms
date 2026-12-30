<?php
// What the admin would work out anew on every click, kept in mili/data/cache: its views, compiled by Twig to PHP, and
// what the theme finds by name (theme_refs()). Nothing in it is needed: a file that is missing, out of date or not made by
// this program is made again, and where the folder cannot be written the pages are only slower.
//
// A file is named after what it was made from (the text of the view, the dictionary, the versions), so a view uploaded
// anew is compiled anew whatever its date. The files of mili/data are not in 文件变动检查, so PHP kept there could hide a
// back door: every file begins with a signature made with the install key (mili/config.php), and one that does not fit its
// text is never run.
declare(strict_types=1);

use Twig\Cache\CacheInterface;

/** The folder of the cache, beside the database. */
function cache_dir(array $paths): string
{
    return dirname($paths['db']) . '/cache';
}

/** Writes a file of the cache whole or not at all; the ones of the same kind it replaces ($old, a glob pattern) go. */
function cache_write(string $file, string $text, string $old = ''): void
{
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
        @file_put_contents("$dir/index.html", ''); // a host that lists folders shows nothing
    }
    $tmp = "$file." . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $text) !== strlen($text) || !@rename($tmp, $file)) {
        @unlink($tmp);
        return;
    }
    foreach ($old === '' ? [] : (glob("$dir/$old") ?: []) as $f) {
        // one of another language, or one a request still under way is about to read, stays for a day
        if ($f !== $file && filemtime($f) < time() - 86400) @unlink($f);
    }
}

/** The compiled views. The text of a file: <?php // <signature>, a line that ends a call by URL, then Twig's PHP. */
final class ViewCache implements CacheInterface
{
    private const GUARD = "if (!class_exists('Twig\\Environment')) exit;";

    public function __construct(private string $dir, private string $secret) {}

    public function generateKey(string $name, string $className): string
    {
        return $this->dir . '/' . preg_replace('/[^\w-]+/', '-', basename($name, '.twig')) . '-' . substr($className, -32) . '.php';
    }

    public function write(string $key, string $content): void
    {
        $body = self::GUARD . "\n" . substr($content, strlen('<?php'));
        cache_write($key, '<?php // ' . $this->sign($key, $body) . "\n" . $body, substr(basename($key), 0, -36) . str_repeat('[0-9a-f]', 32) . '.php');
    }

    public function load(string $key): void
    {
        $text = is_file($key) ? (string) @file_get_contents($key) : '';
        $at = strpos($text, "\n");
        if (!$at || !hash_equals('<?php // ' . $this->sign($key, substr($text, $at + 1)), substr($text, 0, $at))) return;
        include_once $key;
    }

    public function getTimestamp(string $key): int
    {
        return (int) @filemtime($key);
    }

    private function sign(string $key, string $body): string
    {
        return hash_hmac('sha256', basename($key) . "\n" . $body, 'views ' . $this->secret);
    }
}

/** What $make gives for $key (all it depends on), as JSON keeps it: made once, then read from the cache until $key is another. */
function cache_remember(Admin $a, string $name, string $key, Closure $make): array
{
    $file = cache_dir($a->paths) . "/$name.json";
    $kept = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
    if (is_array($kept) && ($kept['key'] ?? null) === $key && is_array($kept['value'] ?? null)) return $kept['value'];
    $value = $make();
    cache_write($file, json_encode(['key' => $key, 'value' => $value], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $value;
}
