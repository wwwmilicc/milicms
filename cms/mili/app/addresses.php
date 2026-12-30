<?php
// 旧网址自动跳转. A page gets another address when its URL name, its section or the default language changes. Each build keeps
// the addresses it put online (table addresses) and leaves, at those a page had before, a way to where it is now:
//   html/OLD/moved.txt    the address now: the rules of the server lead to mili/public/moved.php, which answers 301 with it,
//                         so a search engine moves what it knows of the page;
//   html/OLD/index.html   a page that goes on by itself, for a host without those rules.
// A page that is off the site has none: its old address is a 404 until it is back.
//
// 跳转链接 of a column leads elsewhere on purpose (column_jumps()): its links go straight there, and its own addresses the
// same way, with 302, as the owner may take it back: moved.txt then says "302 ADDRESS".
declare(strict_types=1);

const HTTPS_MARK = 'https.txt'; // in html/ while the site runs on https: the start of its addresses, for the rules of the server (moved.php)
const PAGE_ADDRESS = '~^/(?:[a-z0-9-]+/)+\z~'; // a restored backup may bring rows of anyone's making

/** What a build keeps of a page it made ($page of pages_to_render()), beside its language: home, c3 (a section), e12 (an entry); page $n of a list is c3/2. */
function page_mark(array $page, int $n = 1): string
{
    $mark = isset($page['entry']) ? "e{$page['entry']['id']}" : (isset($page['column']) ? "c{$page['column']['id']}" : 'home');
    return $n > 1 ? "$mark/$n" : $mark;
}

/** The addresses that lead elsewhere now, old => new; $now: those of this build (address => [language, page_mark()]). */
function moved_addresses(PDO $db, array $now): array
{
    $at = [];
    foreach ($now as $path => [$lang, $page]) $at["$lang $page"] = (string) $path;
    $moved = [];
    foreach ($db->query('SELECT path, lang, page FROM addresses')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (isset($now[$r['path']]) || !preg_match(PAGE_ADDRESS, $r['path'])) continue;
        // The second page of a list that has only one now: the list.
        $to = $at["{$r['lang']} {$r['page']}"] ?? $at["{$r['lang']} " . explode('/', $r['page'])[0]] ?? null;
        if ($to !== null) $moved[$r['path']] = $to;
    }
    return $moved;
}

/** What a 跳转链接 is written as when it is typed short: company-news and /company-news for /company-news/. */
function jump_input(string $link): string
{
    $link = preg_match('~^[a-z0-9-]+(?:/[a-z0-9-]+)*/?\z~', $link) ? "/$link" : $link;
    return preg_match('~^(?:/[a-z0-9-]+)+\z~', $link) ? "$link/" : $link;
}

/** Why $link cannot be a 跳转链接, whatever pages the site has; '' when it can, or is empty. */
function jump_problem(string $link): string
{
    if ($link === '' || strlen($link) <= 1000 && preg_match(SAFE_URL, $link) && preg_match('~^(?:https?://|/)~i', $link)) return '';
    return '站外的填完整网址，例如 https://www.example.com；站内的填 / 开头的网址，例如 /news/。';
}

/**
 * Where the 跳转链接 of the columns leads: [column id => [language => address]]; $lost gets why one leads nowhere
 * ([id => text]): that column is as one without it, so a page deleted later stops no build. An address of this site is
 * that of a page, also one it had before, or only its last part, as no two pages have the same name (/company-news/
 * for /news/company-news/; $short gets these, [name => route]). Each language goes to its own page of it, unless the
 * address names one (/en/news/). To a column that leads elsewhere itself: straight to where that one does.
 */
function column_jumps(PDO $db, array $site, ?array &$lost = null, ?array &$short = null): array
{
    [$lost, $short] = [[], []];
    $columns = array_filter($site['columns'], fn ($c) => $c['link'] !== '');
    if (!$columns) return [];
    $codes = array_column($site['languages'], 'code');
    $default = $site['default_lang'];
    $pages = ['' => 0, SEARCH_ROUTE => 0]; // route => the column whose page it is, 0 for another
    $names = $marks = [];
    foreach ($site['columns'] as $c) if ($c['route'] !== null) [$pages[$c['route']], $names[$c['slug']], $marks["c{$c['id']}"]] = [$c['id'], $c['route'], $c['route']];
    foreach ($site['entries'] as $e) [$pages[$e['route']], $names[$e['slug']], $marks["e{$e['id']}"]] = [0, $e['route'], $e['route']];
    $had = $db->prepare('SELECT page FROM addresses WHERE path = ?');
    $host = fn (string $url) => preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST))) . ':' . parse_url($url, PHP_URL_PORT);

    // [route, language or null, ?query#part] of an address of this site; null when no page is there.
    $find = function (string $path) use ($pages, $names, $marks, $codes, $default, $had, &$short): ?array {
        [$path, $more] = [substr($path, 0, $n = strcspn($path, '?#')), substr($path, $n)];
        $route = ltrim((string) preg_replace('~(?:^|/)index\.html\z~', '/', $path), '/');
        if ($route !== '' && !str_ends_with($route, '/')) $route .= '/';
        $lang = in_array($first = strstr($route, '/', true), $codes, true) ? $first : null;
        if ($lang !== null) $route = substr($route, strlen($first) + 1);
        if (isset($pages[$route])) return [$route, $lang, $more];
        $had->execute([page_url($lang ?? $default, $route, $default)]);
        $mark = explode('/', (string) $had->fetchColumn())[0];
        $had->closeCursor();
        if (isset($marks[$mark])) return [$marks[$mark], $lang, $more];
        $name = basename($route);
        if (!isset($names[$name])) return null;
        if ($route === "$name/") $short[$name] = $names[$name];
        return [$names[$name], $lang, $more];
    };
    $to = [];
    foreach ($columns as $id => $c) {
        $link = $c['link'];
        if (($lost[$id] = jump_problem($link)) !== '') continue;
        unset($lost[$id]);
        if ($link[0] !== '/') {
            // The whole address of a page of this site is that page: in each language, and never round and round.
            $page = $host($link) === $host((string) $site['settings']['siteUrl']) ? $find('/' . ltrim((string) preg_replace('~^https?://[^/?#]*~i', '', $link), '/')) : null;
            $to[$id] = $page ?? $link;
        } elseif ($page = $find($link)) {
            $to[$id] = $page;
        } else {
            $lost[$id] = "网站上没有 $link 这个页面，可能还没有发布。不是这个网站的页面，请填 https:// 开头的完整网址。";
        }
    }
    $next = fn (int $id): int => is_array($to[$id] ?? null) ? $pages[$to[$id][0]] : 0;
    $circle = [];
    foreach (array_keys($to) as $id) {
        $seen = [];
        for ($n = $next($id); isset($to[$n]) && $n !== $id && !isset($seen[$n]); $n = $next($n)) $seen[$n] = true;
        if ($n === $id) $circle[$id] = '跳来跳去又回到了这个栏目自己，请换一个地址。';
    }
    $to = array_diff_key($to, $circle);
    $lost += $circle;
    $out = [];
    foreach ($to as $id => $t) {
        for ($lang = null; is_array($t); $t = $to[$n]) {
            $lang ??= $t[1];
            if (!isset($to[$n = $pages[$t[0]]])) break;
        }
        foreach ($codes as $l) $out[$id][$l] = is_array($t) ? page_url($lang ?? $l, $t[0], $default) . $t[2] : $t;
    }
    return $out;
}

/**
 * The addresses that lead on because of a 跳转链接, address => where to: those of the page the column would have and had, in each
 * language, and the short ones typed for a page (/company-news/ of column_jumps()), as long as nothing else is there.
 */
function jump_addresses(PDO $db, array $site): array
{
    $jumps = array_filter(array_column($site['columns'], 'jump', 'id'));
    if (!$jumps) return [];
    $out = [];
    foreach ($db->query('SELECT path, lang, page FROM addresses')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $to = preg_match('~^c(\d+)(?:/\d+)?\z~', $r['page'], $m) && preg_match(PAGE_ADDRESS, $r['path']) ? $jumps[(int) $m[1]][$r['lang']] ?? null : null;
        if ($to !== null) $out[$r['path']] = $to;
    }
    foreach ($site['languages'] as ['code' => $l]) {
        foreach ($jumps as $id => $to) if ($site['columns'][$id]['route'] !== null) $out[page_url($l, $site['columns'][$id]['route'], $site['default_lang'])] = $to[$l];
        foreach ($site['short'] as $name => $route) {
            if (in_array($name, [...RESERVED_SLUGS, ...array_column($site['languages'], 'code')], true)) continue;
            $at = array_search($route, array_column($site['columns'], 'route', 'id'), true);
            $out += [page_url($l, "$name/", $site['default_lang']) => $jumps[$at][$l] ?? page_url($l, $route, $site['default_lang'])];
        }
    }
    return array_filter($out, fn ($to, $from) => $from !== substr($to, 0, strcspn($to, '?#')), ARRAY_FILTER_USE_BOTH);
}

/** Writes the two files of each into the staging folder, where no page of the site is; $jump: for a 跳转链接, which the owner may take back. */
function write_moved(string $stage, array $moved, string $base, bool $jump = false): void
{
    foreach ($moved as $from => $to) {
        $dir = $stage . rtrim($from, '/');
        if (is_file("$dir/index.html")) continue;
        if ($jump) {
            $to = (string) preg_replace_callback('/[^\x21-\x7e]/', fn ($m) => rawurlencode($m[0]), $to); // a header takes only these
            write_file("$dir/moved.txt", "302 $to\n");
            $url = esc($to);
            write_file("$dir/index.html", "<!doctype html>\n<meta charset=\"utf-8\">\n<title>$url</title>\n<meta name=\"robots\" content=\"noindex\">\n"
                . '<script>location.replace(' . json_encode($to, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) . ")</script>\n<noscript><meta http-equiv=\"refresh\" content=\"0;url=$url\"></noscript>\n<a href=\"$url\">$url</a>\n");
            continue;
        }
        write_file("$dir/moved.txt", "$to\n");
        $url = esc($to);
        write_file("$dir/index.html", "<!doctype html>\n<meta charset=\"utf-8\">\n<title>" . esc($base . $to) . "</title>\n<link rel=\"canonical\" href=\"" . esc($base . $to) . "\">\n"
            . "<script>location.replace('$url'+location.search+location.hash)</script>\n<noscript><meta http-equiv=\"refresh\" content=\"0;url=$url\"></noscript>\n<a href=\"$url\">$url</a>\n");
    }
}

/** Where http goes once the site runs on https (admin/https.php), such as https://www.example.com; '' while it does not. */
function https_base(PDO $db): string
{
    $is = json_decode((string) $db->query("SELECT value FROM state WHERE key = 'https'")->fetchColumn(), true);
    $set = $db->query("SELECT key, value FROM settings WHERE key IN ('https', 'siteUrl')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $url = rtrim($set['siteUrl'] ?? '', '/');
    return !empty($is['on']) && !empty($is['seen']) && ($set['https'] ?? '') !== 'off' && preg_match('~^https://[a-z0-9.-]+\z~i', $url) && strtolower($url) === ($is['at'] ?? '') ? $url : '';
}

/** Has the rules of the server send http to https, or no longer: with each build, and when the certificate stops working. */
function https_mark(PDO $db, string $out): void
{
    $file = "$out/" . HTTPS_MARK;
    $base = https_base($db);
    if ($base === '') {
        if (is_file($file)) unlink($file);
    } elseif (!is_file($file) || trim((string) file_get_contents($file)) !== $base) {
        replace_file($file, "$base\n");
    }
}

/** Keeps the addresses of the build that has just gone online; those before stay, as no longer in use. */
function keep_addresses(PDO $db, array $now): void
{
    $have = [];
    foreach ($db->query('SELECT path, lang, page FROM addresses WHERE now = 1')->fetchAll(PDO::FETCH_NUM) as [$path, $lang, $page]) $have[$path] = [$lang, $page];
    if ($have == $now) return; // most builds
    $db->beginTransaction();
    try {
        $db->exec('UPDATE addresses SET now = 0 WHERE now = 1');
        foreach ($now as $path => [$lang, $page]) db_put($db, 'addresses', ['path' => $path], ['lang' => $lang, 'page' => $page, 'now' => 1]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
