<?php
// Build-time link check, as mili/lib/check.js: every internal href/src must reach a file, every #fragment an id.
declare(strict_types=1);

/**
 * The broken links of the pages in $dir. $beside: the files the site shows from other folders, by path (shown_files()). $any: pages
 * where a #fragment may lead nowhere, by path: a template writes {sort:link contact}#about, and a 跳转链接 leads elsewhere.
 */
function check_links(string $dir, array $beside = [], array $any = []): array
{
    $unescape = fn (string $s) => strtr($s, ['&amp;' => '&', '&lt;' => '<', '&gt;' => '>', '&quot;' => '"', '&#39;' => "'"]);
    // On-disk spelling of every file: most static hosts match case exactly, Windows and macOS do not.
    $files = array_flip(list_files($dir));
    $ids = [];
    $idsOf = function (string $rel) use (&$ids, $dir, $unescape): array {
        if (!isset($ids[$rel])) {
            preg_match_all('/\sid="([^"]*)"/', file_get_contents("$dir/$rel"), $m);
            $ids[$rel] = array_flip(array_map($unescape, $m[1]));
        }
        return $ids[$rel];
    };
    $problems = [];
    foreach (array_keys($files) as $rel) {
        $rel = (string) $rel;
        if (!str_ends_with($rel, '.html')) continue;
        foreach (links_in((string) file_get_contents("$dir/$rel")) as $raw) {
            $link = $unescape($raw);
            $internal = str_starts_with($link, '/') && !str_starts_with($link, '//');
            if (!$internal && !str_starts_with($link, '#')) continue; // external, mailto:, tel:
            $hashAt = strpos($link, '#');
            $frag = $hashAt === false ? null : substr($link, $hashAt + 1);
            $target = $internal ? url_to_file(explode('?', $hashAt === false ? $link : substr($link, 0, $hashAt))[0]) : $rel;
            $ok = $target !== null && (isset($files[$target]) || isset($beside[$target]))
                && ($frag === null || isset($any[$target]) || ($frag !== '' && str_ends_with($target, '.html') && isset($idsOf($target)[$frag])));
            if (!$ok) $problems[] = "/{$rel}：断链 $raw";
        }
    }
    return $problems;
}

/** The values of href and src in the tags of a page as they are written there; not those of a tag shown as text (&lt;img src="…"&gt;). */
function links_in(string $html): array
{
    if (preg_match_all('~<[a-z][\w:-]*+(?=\s)(?:[^<>"\']++|"[^"]*+"|\'[^\']*+\')*+>~i', $html, $tags) === false) throw new RuntimeException('Cannot read the links: ' . preg_last_error_msg());
    preg_match_all('/\s(?:href|src)="([^"]*)"/', implode("\n", $tags[0]), $m);
    return $m[1];
}

/**
 * The styles in the folder assets/ $dir of a theme that name a file of it as /assets/…: only a template can, where the
 * build knows the folder of the theme (THEME_ASSETS). A style is sent as it is, and names the file from where it is itself.
 */
function check_styles(string $dir): array
{
    $problems = [];
    foreach (preg_grep('/\.css\z/i', list_files($dir)) as $rel) {
        $css = (string) file_get_contents("$dir/$rel");
        if (!str_contains($css, '/assets/')) continue;
        preg_match_all('~(?:url\(\s*["\']?|@import\s+["\'])\K/assets/([^"\')?#\s]*)~i', $css, $m);
        foreach (array_unique($m[1]) as $to) $problems[] = "模板的 assets/{$rel}：断链 /assets/{$to}，样式文件里要写相对地址：" . relative_url($rel, $to);
    }
    return $problems;
}

/** The address of the file $to for a file $from of the same folder, both as paths in it: css/site.css, img/x.png => ../img/x.png. */
function relative_url(string $from, string $to): string
{
    $a = explode('/', $from);
    $b = explode('/', $to);
    array_pop($a);
    while ($a && count($b) > 1 && $a[0] === $b[0]) {
        array_shift($a);
        array_shift($b);
    }
    return str_repeat('../', count($a)) . implode('/', $b);
}

/** "/zh/products/" is the file "zh/products/index.html"; null for a malformed %-escape or a path above the site. */
function url_to_file(string $urlPath): ?string
{
    if (preg_match('/%(?![0-9A-Fa-f]{2})/', $urlPath)) return null;
    $decoded = rawurldecode($urlPath);
    if (!mb_check_encoding($decoded, 'UTF-8')) return null; // as decodeURIComponent, which throws on these
    $parts = [];
    foreach (explode('/', $decoded) as $seg) {
        if ($seg === '' || $seg === '.') continue;
        if ($seg === '..') {
            if (array_pop($parts) === null) return null;
            continue;
        }
        $parts[] = $seg;
    }
    if (str_ends_with($urlPath, '/')) $parts[] = 'index.html';
    return implode('/', $parts);
}
