<?php
// One-click build: database + the theme in template/ → every page in every language, sitemap.xml, robots.txt, server settings.
declare(strict_types=1);

const DEFAULT_THEME = 'mili'; // the theme of a site that has not chosen one (the setting "theme"), while template/ has it: theme_name()

const PLACEHOLDER_SITE = '#^https?://(www\.)?example\.com/?$#';

// The only files that go online: pages, sitemap, robots.txt, styles, scripts, images, fonts, and the server settings
// of mili/app/host at the top of the site folder. A theme's own .htaccess would fail the build: a theme cannot change
// what the server does, such as running a file as PHP.
// html/ holds the pages; the files they show are not copied there: the server sends a theme's own from its assets/
// (assets_url()) and the uploads from the media folder (media_url()). The rules of the servers (.htaccess, web.config,
// mili/nginx.conf) and mili/router.php let the same types through, and nothing else of template/ and upload/.
// HTML 目录 › 生成全量网站 (the setting "html" is "full") copies them as well, to the same addresses below html/: the pages
// are the same, and html/ is a whole site by itself, for a host that gets only this folder.
const PUBLISHABLE = '/^(\.htaccess|web\.config)$|\.(html|xml|txt|css|js|png|jpe?g|webp|gif|ico|woff2?|ttf|otf|eot|pdf|docx?|xlsx?|pptx?|zip)$/i';
// The extensions a web server may run as a program. Apache's AddHandler runs x.php.jpg as PHP too, so no part of a
// published name may be one (mili/app/host/.htaccess refuses them as well).
const SCRIPT_EXT = 'php\d*|pht|phtml|phar|phps|cgi|pl|py|sh|asp|aspx|jsp';
// 站内搜索: a theme with pages/search.twig gets this page in each language, the pages to search as /search/LANG.js and
// the script that searches them as /search/search.js (app/site/search.js); not in the sitemap.
const SEARCH_ROUTE = 'search/';

// The folders of html/ that builds copy styles, scripts and pictures into: template/ and upload/ when html/ is a whole site,
// assets/ and images/ before version 3.8. What a build did not put there goes (sweep_copies()).
const COPY_DIRS = ['assets', 'images', 'template', 'upload'];

// The page of a folder that has none of its own (images/, assets/css/ …): a server that lists a folder's files finds
// this instead. The same as mili/public/index.html.
const BLANK_PAGE = "<!doctype html>\n<meta charset=\"utf-8\">\n<title></title>\n";

/**
 * Checks the content, renders the site into the staging folder, checks every link, then publishes to the site folder.
 * Nothing in the site folder changes unless every step before publishing succeeded.
 * Returns the pages (paths in the site folder), warnings, and how many files were written and deleted.
 * $wait: wait for a build that is already running (the build after a save), instead of refusing.
 * $p is site_paths(), for a build beside the site with folders of its own: with theme, a trial of that theme
 * (theme_trial()); with apart, the whole site with its copies, to take away (pack_html()).
 */
function build_site(PDO $db, array $p, bool $wait = false): array
{
    // The staging folder is emptied and the site folder is written to: neither may hold the sources or sit inside
    // the templates or photos, and they must not overlap.
    foreach ([$p['staging'], $p['out']] as $target) {
        foreach ([$p['template'], $p['media'], dirname($p['db'])] as $src) {
            if (path_contains($target, $src)) throw new RuntimeException("拒绝生成到 {$target}：它包含了 $src");
        }
        foreach ([$p['template'], $p['media']] as $src) {
            if (path_contains($src, $target)) throw new RuntimeException("拒绝生成到 {$target}：它在 $src 里面");
        }
    }
    if (path_contains($p['staging'], $p['out']) || path_contains($p['out'], $p['staging'])) {
        throw new RuntimeException("拒绝生成：暂存目录 {$p['staging']} 和网站目录 {$p['out']} 互相包含");
    }
    if (!is_dir(dirname($p['lock']))) mkdir(dirname($p['lock']), 0777, true);
    $lock = fopen($p['lock'], 'c');
    if (!$lock || !flock($lock, LOCK_EX | ($wait ? 0 : LOCK_NB))) throw new RuntimeException('另一次生成正在进行，请等它结束后再试');
    try {
        if (!empty($p['backups'])) backup_db($db, $p['backups']);
        $site = load_site($db);
        $problems = check_site($site);
        if ($problems) throw new RuntimeException("内容检查没有通过：\n" . implode("\n", $problems));
        $warnings = [];
        if (preg_match(PLACEHOLDER_SITE, $site['settings']['siteUrl'])) {
            $warnings[] = '网站设置：正式网址还是示例地址，上线前要改成真实的域名';
        }

        $stage = $p['staging'];
        remove_tree($stage);
        $theme = "{$p['template']}/" . ($p['theme'] ?? theme_name($site['settings'], $p['template'])); // $p['theme']: a trial of another theme (theme_trial)
        theme_words($theme, array_column($site['languages'], 'code'), $site['default_lang'], $missing);
        array_push($warnings, ...$missing);
        [$pages, $routes, $gone, $addresses] = render_pages($site, $theme, $stage, $notes);
        array_push($warnings, ...array_values($notes));
        foreach ($site['lost'] as $id => $why) $warnings[] = "栏目 {$site['columns'][$id]['slug']} 的跳转链接没有用上，先打开它自己的页面：$why";
        foreach ($gone as $key => $langs) {
            $warnings[] = count($langs) === count($site['languages'])
                ? "找不到标签 {$key}（可能已经删除），网页上显示它的代号 $key"
                : "找不到标签 $key 在这些语言里的文字：" . implode('、', $langs) . "，这些语言的网页上显示它的代号 $key";
        }
        $beside = shown_files($site, $theme, $p['media']);
        $whole = (isset($p['apart']) || ($site['settings']['html'] ?? '') === 'full') && !isset($p['theme']); // a trial of a theme needs no copies
        if ($whole) foreach ($beside as $rel => $file) copy_file($file, "$stage/$rel");
        copy_file("$theme/assets/img/favicon.ico", "$stage/favicon.ico");
        copy_tree(__DIR__ . '/host', $stage); // .htaccess (Apache) and web.config (IIS) for virtual hosts
        $base = rtrim($site['settings']['siteUrl'], '/');
        write_file("$stage/sitemap.xml", sitemap($base, $routes, $site));
        write_file("$stage/robots.txt", "User-agent: *\nAllow: /\nSitemap: $base/sitemap.xml\n");
        write_file("$stage/" . LOST_PAGE, system_page('404', $site));
        $jumps = jump_addresses($db, $site);
        write_moved($stage, $jumps, $base, true);
        if (!isset($p['theme'])) write_moved($stage, moved_addresses($db, $addresses), $base);
        $have = array_flip(list_files($stage)); // the disk is not asked for each: slow on a host with open_basedir
        foreach (array_keys($have) as $rel) {
            for ($dir = dirname((string) $rel); $dir !== '.' && !isset($have["$dir/index.html"]); $dir = dirname($dir)) {
                $have["$dir/index.html"] = true;
                write_file("$stage/$dir/index.html", BLANK_PAGE);
            }
        }

        $any = []; // a page left for another one, and the one it leads to, need not have the part a link names
        foreach ([...array_keys($jumps), ...array_values($jumps)] as $url) if ($url[0] === '/') $any[url_to_file(substr($url, 0, strcspn($url, '?#')))] = true;
        $broken = [...check_links($stage, $beside, $any), ...check_styles("$theme/assets")];
        if ($broken) throw new RuntimeException("有断链：\n" . implode("\n", $broken));
        $closed = !isset($p['theme']) && site_is_closed($db); // closed.php; a trial of a theme goes nowhere near the site
        if ($closed) cover_stage($stage, $p['offline'], $site);
        if (isset($p['apart'])) { // a folder of its own, which nobody looks at yet: it goes there whole
            if (!move_dir($stage, $p['out'])) throw new RuntimeException("Cannot write {$p['out']}");
            $done = ['written' => count($have), 'deleted' => 0, 'added' => []];
        } else {
            $done = publish($stage, $p['out'], $p['manifest']);
            $done['deleted'] += sweep_copies($stage, $p['out']);
            foreach ($jumps as $from => $_) $done['added'] = array_values(array_diff($done['added'], [substr($from, 1) . 'index.html'])); // no page
        }
        if (!isset($p['theme']) && !isset($p['apart'])) {
            keep_addresses($db, $addresses);
            https_mark($db, $p['out']);
        }
        if (!$closed && !isset($p['theme'])) remove_tree($p['offline']);
        return ['pages' => $pages, 'warnings' => $warnings, 'closed' => $closed] + $done;
    } finally {
        if (isset($stage)) @remove_tree($stage); // as big as the site: no second copy of it stays on the host
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/**
 * The files the pages show which are no pages themselves, as path on the site => the file: those of the theme's assets/,
 * and the photos and attachments in the media folder $media. Refuses what must not go online (PUBLISHABLE), a link, which
 * may lead anywhere, such as to the database, and a photo or an attachment that is gone.
 */
function shown_files(array $site, string $theme, string $media): array
{
    $out = [];
    $add = function (string $file, string $url) use (&$out): void {
        if (is_link($file)) throw new RuntimeException("{$file}：这是一个链接（快捷方式），不发布它指向的文件，请换成真正的文件");
        $out[substr($url, 1)] = $file;
    };
    foreach (list_files("$theme/assets") as $rel) {
        if (!publishable("assets/$rel")) throw new RuntimeException("模板的 assets/{$rel}：这种文件不能发布，只发布网页、样式、脚本、图片和字体");
        $add("$theme/assets/$rel", assets_url($theme) . $rel);
    }
    $files = used_media($site);
    foreach ($site['labels'] as $l) if ($l['type'] === 'file' && $l['value'] !== '') $files[] = $l['value'];
    $have = array_flip(list_files($media)); // the disk is not asked for each: slow on a host with open_basedir
    foreach ($files as $file) {
        if (!isset($have[$file])) throw new RuntimeException("找不到上传的文件 upload/media/$file");
        $add("$media/$file", MEDIA_URL . $file);
    }
    return $out;
}

/**
 * The template of an entry's page, a file in the theme's pages/ without .twig: $chosen, its own 页面模板, when the theme
 * has it; else the page made for it alone, named after $item, the item template of its column, and its URL name $slug
 * (product-network-access); else $item.
 */
function entry_template(string $themeDir, string $chosen, string $item, string $slug): string
{
    foreach ([$chosen, "$item-$slug"] as $name) if (theme_has($themeDir, $name)) return $name;
    return $item;
}

/**
 * Home, every column that is a page, every entry, in each language; in tree order, which is also the order of the
 * sitemap. A column's page uses its list template, an entry's page its own (entry_template()), else the item template of
 * its column (the column's own, else its model's): a file in the theme's pages/; one the theme does not have (a section made for another
 * theme) shows with the generic template instead, and $notes says so. Returns [pages, routes, the labels not found
 * (Pages::missing()), the address of each page (moved_addresses())].
 */
function render_pages(array $site, string $themeDir, string $dir, ?array &$notes = null): array
{
    $todo = pages_to_render($site, $themeDir, $notes);
    $renderer = new Pages($themeDir, $site);
    $default = $site['default_lang'];
    $pages = $addresses = [];
    $routes = array_flip(array_column($todo, 1));
    $search = is_file("$themeDir/pages/search.twig");
    if ($search && isset($routes[SEARCH_ROUTE])) throw new RuntimeException('栏目的网址 /' . SEARCH_ROUTE . ' 和模板的搜索页重复，请给栏目改一个网址名');
    foreach ($site['languages'] as $language) {
        $vars = page_vars($site, $language);
        foreach ($todo as [$name, $route, $page]) {
            $html = $renderer->render("pages/$name.twig", $vars + $page + ['route' => $route]);
            // 分页: a list split into pages ({list page}) gives route/page/2/ and so on; each is rendered again, now
            // that the number of pages is known, so a page bar above the list shows it too.
            $paged = $renderer->paged();
            $count = $paged ? max(1, (int) ceil($paged['rows'] / $paged['num'])) : 1;
            for ($n = 1; $n <= $count; $n++) {
                $at = $n === 1 ? $route : "{$route}page/$n/";
                if ($n > 1 && isset($routes[$at])) throw new RuntimeException("栏目页 /$route 分页后的 /$at 和另一个页面的网址重复，请改一个网址名");
                if ($paged) $html = $renderer->render("pages/$name.twig", $vars + $page + ['route' => $at], ['current' => $n] + $paged);
                $url = page_url($language['code'], $at, $default);
                $rel = substr($url, 1) . 'index.html';
                write_file("$dir/$rel", $html);
                $pages[] = $rel;
                $addresses[$url] = [$language['code'], page_mark($page, $n)];
            }
        }
        if ($search) {
            $rel = substr(page_url($language['code'], SEARCH_ROUTE, $default), 1) . 'index.html';
            write_file("$dir/$rel", $renderer->render('pages/search.twig', $vars + ['route' => SEARCH_ROUTE]));
            $pages[] = $rel;
            write_file("$dir/search/{$language['code']}.js", $renderer->searchIndex($language['code']));
        }
    }
    if ($search) copy_file(__DIR__ . '/site/search.js', "$dir/search/search.js");
    return [$pages, array_column($todo, 1), $renderer->missing(), $addresses];
}

/** What every page of a language is given. */
function page_vars(array $site, array $language): array
{
    return ['languages' => $site['languages'], 'default_lang' => $site['default_lang'], 'base_url' => rtrim($site['settings']['siteUrl'], '/'), 'year' => (int) date('Y'),
        'lang' => $language['code'], 'language' => $language];
}

/** The page of the entry $id alone, in the language $lang, as render_pages() makes it (预览); the home page for a single page that has none of its own. */
function render_entry(array $site, string $themeDir, int $id, string $lang): string
{
    foreach ($site['columns'] as &$c) if (($c['page']['id'] ?? null) === $id) $c['jump'] = null; // its page as it is without the 跳转链接
    unset($c);
    $todo = pages_to_render($site, $themeDir);
    $mine = array_values(array_filter($todo, fn ($t) => isset($t[2]['entry']) ? (int) $t[2]['entry']['id'] === $id : (int) ($t[2]['column']['page']['id'] ?? 0) === $id));
    [$name, $route, $page] = $mine[0] ?? $todo[0];
    $vars = page_vars($site, array_column($site['languages'], null, 'code')[$lang]) + $page + ['route' => $route];
    $renderer = new Pages($themeDir, $site);
    $html = $renderer->render("pages/$name.twig", $vars);
    return ($paged = $renderer->paged()) ? $renderer->render("pages/$name.twig", $vars, ['current' => 1] + $paged) : $html;
}

/** The pages of the site in tree order, without the languages: [[its template, its route, what it is given (column, entry, trail)]]; $notes: see render_pages(). */
function pages_to_render(array $site, string $themeDir, ?array &$notes = null): array
{
    $notes = [];
    $template = function (string $name, string $default, string $owner) use ($themeDir, &$notes): string {
        $name = $name === '' ? $default : $name;
        if (theme_has($themeDir, $name)) return $name;
        if ($name === $default || !theme_has($themeDir, $default)) throw new RuntimeException("{$owner}的页面模板 pages/$name.twig 不存在");
        $notes[$owner] = "{$owner}选的页面模板 $name 在这套模板里没有，改用 $default";
        return $default;
    };
    // The columns from the top down to $id.
    $trail = function (int $id) use ($site): array {
        $out = [];
        for ($c = $site['columns'][$id]; $c !== null; $c = $site['columns'][$c['parent'] ?? 0] ?? null) array_unshift($out, $c);
        return $out;
    };
    $todo = [['home', '', []]];
    foreach ($site['columns'] as $c) {
        if ($c['route'] === null || $c['jump'] !== null) continue;
        $default = $site['models'][$c['model']]['kind'] === 'single' ? 'page' : 'list';
        $todo[] = [$template($c['list_template'], $default, "栏目 {$c['slug']} "), $c['route'], ['column' => $c, 'trail' => $trail($c['id'])]];
    }
    foreach ($site['entries'] as $e) {
        $c = $site['columns'][$e['column']];
        $item = $template($c['item_template'], 'item', "栏目 {$c['slug']} 里的内容 ");
        $name = entry_template($themeDir, $e['template'], $item, $e['slug']);
        if ($e['template'] !== '' && $name !== $e['template']) $notes["entry {$e['slug']}"] = "这条内容 {$e['slug']} 选的页面模板 {$e['template']} 在这套模板里没有，改用 $name";
        $todo[] = [$name, $e['route'], ['entry' => $e, 'column' => $c, 'trail' => $trail($c['id'])]];
    }
    return $todo;
}

/**
 * The files the pages show: the images set in the admin (home page, WeChat QR code), column covers, and the photos of
 * published entries and of single pages, with the pictures and attachments in the texts.
 */
function used_media(array $site): array
{
    $files = [];
    foreach ($site['settings'] as $key => $file) if (str_starts_with((string) $key, 'image.') && $file !== '') $files[$file] = true;
    foreach ($site['columns'] as $c) if ($c['cover'] !== null) $files[$c['cover']] = true;
    foreach ($site['slides'] as $group) foreach ($group as $s) $files[$s['image']] = true;
    foreach ($site['links'] as $group) foreach ($group as $l) if ($l['logo'] !== null) $files[$l['logo']] = true;
    foreach ($site['labels'] as $key => $l) {
        if ($l['type'] === 'image' && $l['value'] !== '') $files[$l['value']] = true;
        if ($l['type'] === 'richtext') foreach ($site['ui'] as $texts) $files += array_fill_keys(text_media($texts[$key] ?? ''), true);
    }
    foreach ([...$site['entries'], ...array_filter(array_column($site['columns'], 'page'))] as $e) {
        foreach ($site['models'][$site['columns'][$e['column']]['model']]['fields'] as $key => $f) {
            if ($f['type'] === 'images') foreach ($e['fields'][$key] as $file) $files[$file] = true;
            elseif ($f['type'] === 'image' && $e['fields'][$key] !== null) $files[$e['fields'][$key]] = true;
            elseif ($f['type'] === 'richtext') foreach ((array) $e['fields'][$key] as $text) $files += array_fill_keys(text_media((string) $text), true);
        }
    }
    return array_map('strval', array_keys($files));
}

function sitemap(string $base, array $routes, array $site): string
{
    $default = $site['default_lang'];
    $days = page_days($site);
    $urls = [];
    foreach ($routes as $route) {
        $links = [];
        foreach ($site['languages'] as $l) $links[] = [$l['hreflang'], page_url($l['code'], $route, $default)];
        $links[] = ['x-default', page_url($default, $route, $default)];
        $alternates = implode("\n", array_map(fn ($x) => '<xhtml:link rel="alternate" hreflang="' . esc($x[0]) . '" href="' . esc($base . $x[1]) . '"/>', $links));
        $lastmod = isset($days[$route]) ? "\n<lastmod>{$days[$route]}</lastmod>" : '';
        foreach ($site['languages'] as $l) {
            $urls[] = "<url>\n<loc>" . esc($base . page_url($l['code'], $route, $default)) . "</loc>$lastmod\n$alternates\n</url>";
        }
    }
    return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
        . "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\" xmlns:xhtml=\"http://www.w3.org/1999/xhtml\">\n"
        . implode("\n", $urls) . "\n</urlset>\n";
}

/**
 * The day each page last changed, by route (Y-m-d): an entry's or a single page's last save; a section's, its newest
 * entry, those of the sections below it too; the home page's, the newest of all. Google takes it as the sitemap's
 * lastmod when it keeps being right, so a change of the theme or of the settings, which changes every page, is no day.
 */
function page_days(array $site): array
{
    $days = [];
    foreach ([...$site['entries'], ...array_filter(array_column($site['columns'], 'page'))] as $e) {
        if (($e['updated'] ?? '') === '') continue;
        $routes = [$e['route'], ''];
        for ($c = $site['columns'][$e['column']] ?? null; $c !== null; $c = $site['columns'][$c['parent'] ?? 0] ?? null) $routes[] = $c['route'];
        foreach (array_filter($routes, 'is_string') as $r) if ($e['updated'] > ($days[$r] ?? '')) $days[$r] = $e['updated'];
    }
    return $days;
}

/** Whether a build is at work now (build_site() holds the lock). */
function build_running(array $p): bool
{
    $lock = @fopen($p['lock'], 'c');
    if (!$lock) return false;
    $free = flock($lock, LOCK_EX | LOCK_NB);
    if ($free) flock($lock, LOCK_UN);
    fclose($lock);
    return !$free;
}

/**
 * Copies the staging folder into the site folder: only the files that changed, each through a temporary file and a
 * rename so no visitor gets half a page. Then deletes what the previous build wrote and this one did not (the pages
 * of a deleted product). Files the generator never wrote, such as .well-known/ or a search engine's
 * verification file, are left alone. $manifest keeps what it wrote, each file with its sha256: what the next build
 * may delete, and what 文件变动检查 compares the site folder with (filecheck.php). added: the files the previous build
 * did not write, whose pages 百度主动推送 sends (baidu_push()).
 */
function publish(string $from, string $to, string $manifest): array
{
    $files = list_files($from);
    foreach ($files as $rel) {
        if (!publishable($rel)) throw new RuntimeException("{$rel}：这种文件不能发布，只发布网页、样式、脚本、图片、字体和服务器设置");
    }
    $written = 0;
    $hashes = [];
    foreach ($files as $rel) {
        $src = "$from/$rel";
        $dst = "$to/$rel";
        $hashes[$rel] = hash_file('sha256', $src);
        if (is_file($dst) && filesize($dst) === filesize($src) && file_get_contents($dst) === file_get_contents($src)) continue;
        $tmp = "$dst.tmp-" . bin2hex(random_bytes(4));
        copy_file($src, $tmp);
        if (!rename($tmp, $dst)) {
            @unlink($tmp);
            throw new RuntimeException("Cannot write $dst");
        }
        $written++;
    }
    $old = is_file($manifest) ? json_decode(file_get_contents($manifest), true) : [];
    $old = is_array($old) ? (array_is_list($old) ? $old : array_keys($old)) : []; // a plain list before the file check
    $deleted = 0;
    foreach (array_diff($old, $files) as $rel) {
        if (!is_string($rel) || !publishable($rel) || !is_file("$to/$rel")) continue;
        unlink("$to/$rel");
        $deleted++;
        // Remove the folders this leaves empty, such as the folder of a deleted product.
        for ($dir = dirname($rel); $dir !== '.' && is_dir("$to/$dir") && !(new FilesystemIterator("$to/$dir"))->valid(); $dir = dirname($dir)) {
            rmdir("$to/$dir");
        }
    }
    write_manifest($manifest, $hashes);
    return ['written' => $written, 'deleted' => $deleted, 'added' => array_values(array_diff($files, $old))];
}

/**
 * Deletes what is left in the folders for copies (COPY_DIRS) of the site folder $to and is not in this build, $from: the
 * styles, scripts and pictures of builds that copied them, also those no list names any more. Returns how many.
 */
function sweep_copies(string $from, string $to): int
{
    $gone = 0;
    foreach (COPY_DIRS as $top) {
        if (realpath("$to/$top") !== realpath($to) . DIRECTORY_SEPARATOR . $top) continue; // not there, or a link to a folder elsewhere
        $keep = array_flip(list_files("$from/$top")); // a section may be called images
        foreach (list_files("$to/$top") as $rel) {
            if (isset($keep[$rel]) || !publishable("$top/$rel")) continue;
            if (@unlink("$to/$top/$rel")) $gone++;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$to/$top", FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            if ($f->isDir() && !$f->isLink()) @rmdir($f->getPathname()); // only an empty one goes
        }
        @rmdir("$to/$top");
    }
    return $gone;
}

/** Keeps the list of the files in html/ (path => sha256): whole or not at all, as one cut short, on a full disk, would forget the pages to delete and push them all again. */
function write_manifest(string $file, array $hashes): void
{
    replace_file($file, json_encode($hashes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
}

/**
 * A file type that may go online, at a path that stays inside the site folder and out of .well-known/, and with no
 * part of a name that a server may run (SCRIPT_EXT).
 */
function publishable(string $rel): bool
{
    return preg_match(PUBLISHABLE, $rel) === 1 && !preg_match('#(^|/)\.\.?(/|$)|^\.well-known/|^/|\\\\|:|\.(' . SCRIPT_EXT . ')\.#i', $rel);
}

/** Keeps a copy of the database in $dir, packed: site-Ymd-His-<8 random hex digits>.sqlite.gz, whose URL no one can guess. */
function copy_db(PDO $db, string $dir): void
{
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    $file = "$dir/site-" . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sqlite';
    db_copy($db, $file);
    gzip_file($file);
}

/** The copies of the database in $dir, the newest first: the names start with the time, so they sort as text. */
function db_copies(string $dir): array
{
    $all = array_merge(glob("$dir/site-*.sqlite") ?: [], glob("$dir/site-*.sqlite.gz") ?: []);
    rsort($all);
    return $all;
}

/**
 * A copy of the database in $dir before each build of the site. The newest $keep copies stay, and the newest of each
 * of the last $keep days: saving again and again cannot push out what was there the day before.
 */
function backup_db(PDO $db, string $dir, int $keep = 30): void
{
    if (!glob("$dir/site-" . date('Ymd-His') . '*')) copy_db($db, $dir); // a second build within the same second keeps the first copy
    $all = db_copies($dir);
    $since = date('Ymd', strtotime('-' . ($keep - 1) . ' days'));
    $days = [];
    foreach ($all as $i => $f) {
        $day = substr(basename($f), 5, 8);
        $newest = !isset($days[$day]);
        $days[$day] = true;
        if ($i >= $keep && !($newest && $day >= $since)) unlink($f);
        elseif (str_ends_with($f, '.sqlite')) gzip_file($f); // one of a version that did not pack them
    }
}
