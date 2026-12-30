<?php
// What virtual hosts do to a site, found on real Apache, Nginx and IIS servers on 2026-12-24: functions switched off, a
// sign-in behind a CDN, rules one server reads and another does not. Uses Browser and admin_browser() of admin.test.php,
// wizard_browser() of wizard.test.php.

/** Runs $code in a PHP of its own with these functions switched off; what it prints, errors on the page included. */
function without_functions(string $functions, string $code): string
{
    $file = scratch('host') . '/run.php';
    write_file($file, "<?php\n$code");
    $pipes = [];
    $p = proc_open([PHP_BINARY, '-d', "disable_functions=$functions", '-d', 'display_errors=1', '-d', 'log_errors=0', '-d', 'opcache.enable_cli=0', $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($p);
    return $out;
}

/** Whether a rule without conditions of an Apache .htaccess refuses $path (as mod_rewrite sees it: no / in front). */
function rules_refuse(string $rules, string $path): bool
{
    $conditions = false;
    foreach (explode("\n", $rules) as $line) {
        if (preg_match('/^\s*RewriteCond /', $line)) $conditions = true;
        if (!preg_match('/^\s*RewriteRule (\S+) (\S+) \[(\S+)\]/', $line, $m)) continue;
        [$skip, $conditions] = [$conditions, false];
        if ($skip || !preg_match('~' . $m[1] . '~' . (str_contains($m[3], 'NC') ? 'i' : ''), $path)) continue;
        return in_array('F', explode(',', $m[3]), true); // the first that matches; each ends there, F by itself
    }
    return false;
}

/**
 * What the web server Kangle does with a request for $url, as its source has it (3.5: KSubVirtualHost::bindFile, KHtAccess,
 * KHtRewriteModule, KRewriteMarkEx): it runs the rewrite rules of every .htaccess from the folder of the address up to the
 * root, once each, and nothing else that is in them. Gives [403], [301, address] or [200, the file or folder it opens].
 */
function kangle(string $root, string $url, array $given = []): array // $given: variables such as HTTPS, else those of a GET with http
{
    $path = $dir = $url;
    $file = null; // %{REQUEST_FILENAME}: looked up once, when a rule first asks for it
    while (($cut = strrpos($dir, '/')) !== false) {
        $dir = substr($dir, 0, $cut);
        if (!is_file("$root$dir/.htaccess")) continue;
        [$prefix, $conds] = ["$dir/", []];
        foreach (explode("\n", (string) file_get_contents("$root$dir/.htaccess")) as $line) {
            $word = preg_split('/\s+/', trim($line));
            if (!in_array($word[0], ['RewriteCond', 'RewriteRule'], true)) continue;
            ok(!strpbrk($line, '\'"<>'), "Kangle puts the rules into XML, which this breaks: $line");
            $flags = preg_match('/\[([^\]]*)/', $word[3] ?? '', $m) ? explode(',', strtoupper($m[1])) : [];
            if ($word[0] === 'RewriteCond') {
                $conds[] = [$word[1], $word[2], $flags];
                continue;
            }
            [$all, $conds] = [$conds, []];
            $nc = in_array('NC', $flags, true) ? 'i' : '';
            if (strlen($path) < strlen($prefix) || !preg_match("~$word[1]~$nc", substr($path, strlen($prefix)), $of)) continue;
            // the groups of a condition ($last) are known to the target of the rule alone
            $fill = function (string $s, array $last = []) use ($of, $root, $path, $given, &$file): string {
                return preg_replace_callback('~\\\\(.)|%\{([^}]*)\}|([%$])(\d)~', function ($m) use ($of, $last, $root, $path, $given, &$file) {
                    if (($m[1] ?? '') !== '') return $m[1];
                    if (($m[2] ?? '') !== '') return $given[$m[2]] ?? match ($m[2]) {
                        'HTTPS' => 'off',
                        'DOCUMENT_ROOT' => "$root/",
                        'REQUEST_FILENAME' => $file ??= $root . $path,
                        'REQUEST_URI' => $path,
                        'REQUEST_METHOD' => 'GET',
                        default => '', // no %{ENV:…}
                    };
                    return ($m[3] === '%' ? $last : $of)[(int) $m[4]] ?? '';
                }, $s);
            };
            [$true, $last, $or] = [true, [], false];
            foreach ($all as [$string, $test, $cond]) {
                [$is, $or] = [$or, in_array('OR', $cond, true)];
                if ($true && $is) continue;
                if (!$true && !$is) break;
                $not = $test[0] === '!';
                $test = $not ? substr($test, 1) : $test;
                $string = $fill($string);
                if ($test[0] === '-') {
                    // -f is also true of a path below a file
                    for ($up = $string; $test[1] !== 'd' && !file_exists($up) && strlen($up) > 1 && dirname($up) !== $up;) $up = dirname($up);
                    $true = $test[1] === 'd' ? is_dir($string) : is_file($up);
                } elseif ($test[0] === '=') {
                    $true = $string === substr($test, 1);
                } else {
                    $last = [];
                    $true = preg_match("~$test~" . (in_array('NC', $cond, true) ? 'i' : ''), $string, $last) === 1;
                }
                $true = $true !== $not;
            }
            if (!$true) continue;
            if ($word[2] !== '-') {
                $to = $fill($word[2], $last);
                if ($code = (int) substr((preg_grep('/^R=/', $flags) ?: [''])[array_key_first(preg_grep('/^R=/', $flags)) ?? 0], 2)) return [$code, $to];
                $path = $to[0] === '/' ? $to : $prefix . $to;
            }
            if (in_array('L', $flags, true)) break; // before F is looked at
            if (in_array('F', $flags, true)) return [403];
        }
    }
    return [200, $path];
}

/** The same for the web.config of IIS. */
function iis_refuses(string $xml, string $path): bool
{
    foreach (simplexml_load_string($xml)->xpath('//rule') as $rule) {
        if (isset($rule->conditions) || !preg_match('~' . $rule->match['url'] . '~i', $path)) continue;
        return (string) $rule->action['type'] === 'CustomResponse';
    }
    return false;
}

test('the server rules refuse program files, hidden files and PHP put there by others, and let the site and the admin through', function () {
    $apache = (string) file_get_contents(ROOT . '/.htaccess');
    $iis = (string) file_get_contents(ROOT . '/web.config');
    foreach (['mili/config.php', 'MILI/data/site.sqlite', 'mili/public/evil.php', 'mili/public/', 'template/mili/theme.json', 'okmi/x', '.env', '.git/config', 'admin/.env', 'html/.htaccess',
        // of template/ and upload/ only what a page shows
        'template/', 'template/mili/', 'template/mili/pages/home.twig', 'template/mili/lang/zh.json', 'template/mili/assets/', 'template/mili/assets/css/', 'template/mili/assets/x.php', 'template/mili/assets/x.php.css',
        'template/mili/assets/x.svg', 'template/mili/assets/.htaccess', 'template/mili/assets/web.config', 'template/mili/x.css', 'template/assets/x.css', 'template/x.png', 'TEMPLATE/mili/theme.json',
        'upload/', 'upload/x.webp', 'upload/media/', 'upload/media/x.php', 'upload/media/x.php.webp', 'upload/media/x.html', 'upload/media/x.js', 'upload/media/x.svg', 'upload/media/.htaccess', 'upload/index.php', 'Upload/media/x.php',
        'shell.php', 'index.php', 'html/index.php', 'html/x.PhP', 'html/assets/index.php', 'admin/shell.php', 'admin/assets/index.php', 'admin/x.php.jpg', 'admin/shell.phtml', 'admin/shell.php/x', 'admin/a.aspx'] as $path) {
        ok(rules_refuse($apache, $path), ".htaccess lets $path through");
        ok(iis_refuses($iis, $path), "web.config lets $path through");
    }
    foreach (['', 'products/', 'en/about/', 'assets/site.css', 'template/mili/assets/css/site.css', 'template/my_theme-2/assets/a b/x.WOFF2', 'template/mili/assets/x.photo.jpg', 'upload/media/fans/01.webp', 'upload/media/files/a-1.pdf', 'uploads/', 'templates/', 'html/index.html', 'admin/', 'admin/index.php', 'houtai/index.php', 'admin/assets/admin.css', 'visit.php', 'form.php', 'mili/public/form.php', '.well-known/acme-challenge/x', 'milii/', 'phpinfo/'] as $path) {
        ok(!rules_refuse($apache, $path), ".htaccess refuses $path");
        ok(!iis_refuses($iis, $path), "web.config refuses $path");
    }
    ok(str_contains($apache, 'RewriteRule ^(?!html/)([^/.]+)/$ $1/index.php [L]'), '/admin/ needs the .htaccess of the folder');
    ok(!preg_match('~^(?!html/|template/|upload/)(.*)$~', 'template/mili/assets/x.css') && str_contains($apache, 'RewriteRule ^(?!html/|template/|upload/)(.*)$ html/$1 [L]') && str_contains($iis, '<match url="^(?!html/|template/|upload/)(.*)$" />'), 'the files beside html/ are looked for in it');
    // the admin's own folder, where the rules of the root do not apply
    $admin = (string) file_get_contents(ROOT . '/admin/.htaccess');
    foreach (['.htaccess', '.env', 'shell.php', 'assets/index.php', 'assets/x.php', 'x.php.jpg', 'shell.PHP5', 'assets/', 'web.config'] as $path) ok(rules_refuse($admin, $path), "admin/.htaccess lets $path through");
    foreach (['', 'index.php', 'assets/admin.css', 'assets/tinymce/tinymce.min.js', '.well-known/acme-challenge/x'] as $path) ok(!rules_refuse($admin, $path), "admin/.htaccess refuses $path");
    // and on IIS, where a domain may be bound to it and the web.config of the root is not read
    $xml = simplexml_load_string((string) file_get_contents(ROOT . '/admin/web.config'));
    same(['false', 'index.php'], [(string) $xml->{'system.webServer'}->directoryBrowse['enabled'], (string) $xml->{'system.webServer'}->defaultDocument->files->add['value']]);
    same('false', (string) $xml->xpath('system.webServer//add[@fileExtension=".php"]')[0]['allowed']);
    same(['index.php', 'true'], [(string) $xml->location['path'], (string) $xml->location->xpath('.//add[@fileExtension=".php"]')[0]['allowed']]);
    // the same endings of program files in all of them, those of the site included
    foreach (['.htaccess', 'admin/.htaccess', 'web.config', 'mili/nginx.conf', 'mili/app/host/.htaccess'] as $f) {
        ok(str_contains((string) file_get_contents(ROOT . "/$f"), 'php\d*|pht|phtml|phar|phps|cgi|pl|py|sh|asp|aspx|jsp'), $f);
    }
    // some hosts answer these with error 500, and then nothing of the site opens
    foreach (['.htaccess', 'admin/.htaccess'] as $f) ok(!preg_match('/^\s*(Options|DirectoryIndex|php_value|php_flag|AddHandler|SetHandler)\b/m', (string) file_get_contents(ROOT . "/$f")), "$f: a directive a host may not allow");
});

test('Kangle, which reads .htaccess its own way: the admin opens, the private folders do not, the rest is the site', function () {
    $root = scratch('kangle');
    foreach (['.htaccess', 'admin/.htaccess', 'mili/.htaccess', 'mili/public/.htaccess', 'template/.htaccess', 'upload/.htaccess'] as $f) write_file("$root/$f", (string) file_get_contents(ROOT . "/$f"));
    write_file("$root/html/.htaccess", (string) file_get_contents(ROOT . '/mili/app/host/.htaccess'));
    foreach (['cms.zip', 'LICENSE.txt', 'admin/index.php', 'admin/assets/admin.css', 'mili/config.php', 'mili/data/inbox/inbox.sqlite', 'mili/public/form.php', 'template/t/theme.json', 'template/t/assets/x.css', 'upload/media/a.webp',
        'html/index.html', 'html/404.html', 'html/products/index.html', 'html/en/products/index.html'] as $f) write_file("$root/$f", 'x');
    $ways = function (string $admin) use ($root): void {
        foreach (["/$admin/" => "/$admin/index.php", "/$admin" => "/$admin", "/$admin/index.php" => "/$admin/index.php", "/$admin/assets/admin.css" => "/$admin/assets/admin.css",
            '/' => '/html/index.html', '/products/' => '/html/products/index.html', '/en/products/' => '/html/en/products/index.html', '/robots.txt' => '/html/robots.txt', '/html/index.html' => '/html/index.html',
            '/template/t/assets/x.css' => '/template/t/assets/x.css', '/upload/media/a.webp' => '/upload/media/a.webp', '/form.php' => '/mili/public/form.php', '/visit.php' => '/mili/public/visit.php',
            '/.well-known/acme-challenge/x' => '/.well-known/acme-challenge/x',
            // not there: looked for in html/, never beside it
            '/cms.zip' => '/html/cms.zip', '/LICENSE.txt' => '/html/LICENSE.txt', '/cms.zip/' => '/html/cms.zip/index.html', '/cms.zip/x' => '/html/cms.zip/x', '/none/' => '/html/none/index.html'] as $url => $file) same([200, $file], kangle($root, $url), $url);
        same([301, '/products/'], kangle($root, '/products'));
        same([301, '/en/products/'], kangle($root, '/en/products'));
        foreach (['/mili/', '//mili/nginx.conf', '/mili/config.php', '/MILI/config.php', '/mili/nginx.conf', '/mili/data/inbox/inbox.sqlite', '/mili/public/', '/template/', '/template/t/theme.json', '/template/t/assets/', '/upload/media/', '/upload/x.webp', '/upload/media/x.php',
            '/.htaccess', '/.env', "/$admin/.htaccess", "/$admin/.env", '/web.config', "/$admin/web.config", "/$admin/assets/", "/$admin/shell.php", "/$admin/assets/index.php", '/shell.php', '/html/shell.php', '/x.php.jpg'] as $url) same([403], kangle($root, $url), $url);
    };
    $ways('admin');
    unlink("$root/admin/.htaccess"); // left out by the FTP program
    $ways('admin');
    rename("$root/admin", "$root/houtai-7");
    $ways('houtai-7');
    // 旧网址自动跳转 and HTTPS
    foreach (['old', 'en/old/a'] as $d) foreach (['moved.txt', 'index.html'] as $f) write_file("$root/html/$d/$f", 'x');
    foreach (['robots.txt', 'favicon.ico', 'search/search.js'] as $f) write_file("$root/html/$f", 'x');
    foreach (['/old/' => 'old', '/old' => 'old', '/en/old/a/' => 'en/old/a'] as $url => $page) same([200, "/mili/public/moved.php?milicms_page=$page"], kangle($root, $url), $url);
    foreach (['/robots.txt', '/favicon.ico', '/search/search.js'] as $url) same([200, "/html$url"], kangle($root, $url), $url);
    same([200, '/html/en/old/index.html'], kangle($root, '/en/old/'));
    write_file("$root/html/https.txt", 'https://www.example.com');
    foreach (['/', '/products/', '/products', '/robots.txt', '/none', '/old/'] as $url) {
        same([200, '/mili/public/moved.php?milicms_https=1'], kangle($root, $url), $url);
        foreach ([['HTTPS' => 'on'], ['HTTP:X-Forwarded-Proto' => 'https'], ['REQUEST_METHOD' => 'POST']] as $given) ok(kangle($root, $url, $given) !== [200, '/mili/public/moved.php?milicms_https=1'], "$url goes round in circles: " . key($given));
    }
    foreach (['/form.php' => '/mili/public/form.php', '/.well-known/acme-challenge/x' => '/.well-known/acme-challenge/x', '/houtai-7/' => '/houtai-7/index.php', '/template/t/assets/x.css' => '/template/t/assets/x.css'] as $url => $file) same([200, $file], kangle($root, $url), $url);
    unlink("$root/html/https.txt");
    // 网站状态 closed: every page of the site is the closed page, the admin still opens
    write_file("$root/html/closed.html", 'x');
    foreach (['/' => '/mili/public/closed.php', '/products' => '/mili/public/closed.php', '/none' => '/mili/public/closed.php', '/houtai-7/' => '/houtai-7/index.php', '/template/t/assets/x.css' => '/mili/public/closed.php'] as $url => $file) same([200, $file], kangle($root, $url), $url);
    foreach (['.htaccess', 'admin/.htaccess'] as $f) {
        foreach (preg_grep('/^\s*Rewrite(Rule|Cond) /', explode("\n", (string) file_get_contents(ROOT . "/$f"))) as $line) {
            ok(!preg_match('/\[(?=[^\]]*\bF\b)(?=[^\]]*\bL\b)|\[[^\]]*\bE=|%\{ENV:|\bskip=|\bS=/', $line), "$f: Kangle does not do this as Apache does: $line");
        }
    }
});

test('what the pages show from template/ and upload/: the rules of the three servers and mili/router.php let the same types through, those a theme and an upload may have; the two folders say so themselves', function () {
    $theme = 'template/[^/]+/assets/.+\.(';
    $media = 'upload/media/.+\.(';
    $of = function (string $file, string $after): array {
        $text = (string) file_get_contents(ROOT . "/$file");
        ok(preg_match('~' . preg_quote($after, '~') . '([^)]*)\)~', $text, $m) === 1, "$file: no $after");
        return explode('|', $m[1]);
    };
    preg_match('~\|\\\.\((.+)\)\$/i~', PUBLISHABLE, $m); // the types a build takes
    $types = explode('|', $m[1]);
    sort($types);
    preg_match('~\(\?i:([^)]*)\)\\\\z~', MEDIA_FILE, $m);
    foreach (['.htaccess', 'web.config', 'mili/nginx.conf', 'mili/router.php'] as $f) {
        $got = $of($f, $theme);
        sort($got);
        same($types, $got, $f);
        same(explode('|', $m[1]), $of($f, $media), $f);
    }
    foreach (['template' => $of('.htaccess', $theme), 'upload' => $of('.htaccess', $media)] as $dir => $list) {
        // each type in full: jpe?g is jpg and jpeg
        $all = array_merge(...array_map(fn ($t) => preg_match('/(.)\?/', $t, $x) ? [str_replace($x[0], '', $t), str_replace('?', '', $t)] : [$t], $list));
        $xml = simplexml_load_string((string) file_get_contents(ROOT . "/$dir/web.config"));
        $filter = $xml->xpath('//fileExtensions')[0];
        same('false', (string) $filter['allowUnlisted'], $dir);
        $allowed = array_map(fn ($e) => substr((string) $e['fileExtension'], 1), $xml->xpath('//fileExtensions/add[@allowed="true"]'));
        same([[], []], [array_diff($all, $allowed), array_diff($allowed, $all)], $dir);
        same(count($allowed), count($xml->xpath('//fileExtensions/remove')), "$dir: a type the server has already would be an error 500");
        $htaccess = (string) file_get_contents(ROOT . "/$dir/.htaccess");
        ok(preg_match('~^<FilesMatch "\(\?i\)(.+)">$~m', $htaccess, $x) === 1 && strpos($htaccess, 'Require all denied') < strpos($htaccess, '<FilesMatch'), $dir);
        foreach ($all as $t) ok(preg_match("~$x[1]~i", "a.$t") === 1, "$dir/.htaccess refuses .$t");
        foreach (['.htaccess', 'web.config', 'x.php', 'x.php.webp', 'x.phtml', 'home.twig', 'theme.json', '.x.webp', 'x.svg', 'x'] as $name) ok(!preg_match("~$x[1]~i", $name), "$dir/.htaccess lets $name through");
        ok(is_file(ROOT . "/$dir/index.html"), "$dir can be listed");
    }
});

test('functions the host has switched off: compat.php stands in for them, and the admin still opens', function () {
    $dir = scratch('host-files');
    foreach (['b.txt' => 'two', 'a.sqlite' => 'one', '.hidden' => 'x', 'sub/c.txt' => 'three'] as $f => $s) write_file("$dir/$f", $s);
    $off = 'ini_set,ini_get,set_time_limit,ignore_user_abort,error_log,readlink,gethostbyname,gethostname,usleep,chdir,getcwd,readfile,scandir,glob,stream_socket_client';
    $root = var_export(ROOT, true);
    $out = without_functions($off, "require $root . '/mili/compat.php'; \$d = " . var_export($dir, true) . ";
        echo json_encode([scandir(\$d), @scandir(\"\$d/none\"), array_map('basename', glob(\"\$d/*\")), array_map('basename', glob(\"\$d/*\", GLOB_ONLYDIR)), array_map('basename', glob(\"\$d/a*.sqlite\")), glob(\"\$d/none/*\")]), '|';
        echo '|', readfile(\"\$d/b.txt\"), '|', json_encode([ini_get('x'), ini_set('a', 'b'), usleep(1), chdir('/'), gethostname()]); echo \$undefined; echo '|end';");
    [$lists, $file, $rest, $end] = [...array_values(array_filter(explode('|', $out), 'strlen')), '', '', '', ''];
    same([['.', '..', '.hidden', 'a.sqlite', 'b.txt', 'sub'], false, ['a.sqlite', 'b.txt', 'sub'], ['sub'], ['a.sqlite'], []], json_decode($lists, true), $out);
    same('two3', $file);
    same(['', false, null, false, 'localhost'], json_decode($rest, true));
    same('end', $end, 'a warning reached the page'); // $undefined: said to the log only

    $b = admin_browser('host-functions', false);
    $copy = var_export($b->root, true);
    $out = without_functions($off, "require $root . '/mili/compat.php'; require $root . '/mili/app/bootstrap.php'; \$s = [];
        \$a = new Admin(site_paths($copy), ['install_key' => 'k', 'allowed_ips' => [], 'debug' => false]);
        foreach (['login', 'reset'] as \$r) { \$res = \$a->handle(new Request('GET', ['r' => \$r]), \$s); echo \$res->status, str_contains(\$res->body, 'name=\"password\"') ? 'ok ' : 'no '; }");
    same('200ok 200ok ', $out);
});

test('mili/config.php saved by an editor that puts an invisible mark in front sends nothing ahead of the headers', function () {
    $file = scratch('host-config') . '/config.php';
    write_file($file, "\xEF\xBB\xBF<?php return ['install_key' => 'k'];\n");
    ob_start();
    $config = admin_config($file);
    same('', ob_get_clean());
    same('k', $config['install_key']);
});

test('a sign-in ends when the IP changes, but not within the same line of IPv6', function () {
    $b = admin_browser('host-ip', false);
    foreach ([['203.0.113.7', '203.0.113.8', false], ['2001:db8:1:2::7', '2001:db8:1:2:aaaa::9', true], ['2001:db8:1:2::7', '2001:db8:1:3::7', false]] as [$from, $to, $stays]) {
        $b->ip = $from;
        same(303, $b->login()->status);
        $b->ip = $to;
        same($stays ? 200 : 303, $b->get('entries')->status, "$from to $to");
        if (!$stays) ok(str_contains($b->flashes(), '登录时勾上「网站前面有 CDN」'), 'the message does not say what to do behind a CDN');
        $b->post('logout');
    }
});

test('behind a CDN that comes from another IP each time a sign-in stays, by the address it names; a stolen cookie is still of no use elsewhere', function () {
    $b = admin_browser('host-cdn', false);
    $from = function (string $ip, string $named) use ($b): int {
        [$b->ip, $b->named] = [$ip, $named];
        $was = $b->session;
        $status = $b->get('entries')->status;
        if ($status !== 200) $b->session = $was; // the thief's answer: the session itself is looked at again below
        return $status;
    };
    [$b->ip, $b->named] = ['198.51.100.1', '203.0.113.7'];
    same(303, $b->login()->status);
    same([200, 200, 200], [$from('198.51.100.2', '203.0.113.7'), $from('198.51.100.3', '203.0.113.7'), $from('198.51.100.1', '')]);
    same([303, 303], [$from('198.51.100.2', '192.0.2.66'), $from('192.0.2.66', '')], 'a cookie taken along to another address');
    ok(!isset($b->session['moved']) && (bool) $b->admin->config('security')['tie_ip'], 'the setting changed by itself');

    // No CDN named an address at the sign-in: a header made up later opens nothing.
    $b->post('logout');
    [$b->ip, $b->named] = ['203.0.113.7', ''];
    same(303, $b->login()->status);
    same([303, 303, 200], [$from('192.0.2.66', '203.0.113.7'), $from('192.0.2.66', ''), $from('203.0.113.7', '192.0.2.66')], 'a forged header');
});

test('behind a CDN that names no address, the sign-in page offers not to compare it: after the right password only, for the whole site only by who may change 配置', function () {
    $b = admin_browser('host-cdn-silent', false);
    $a = $b->admin;
    $asks = fn (string $page) => str_contains($page, 'name="cdn"');
    $tie = fn () => $a->config('security')['tie_ip'];
    $sign = function (string $name, string $password, array $more = []) use ($b): Response {
        $b->ip = '198.51.100.' . random_int(1, 250); // each request through another one
        return $b->post('login', [], ['username' => $name, 'password' => $password] + $more);
    };
    $b->ip = '203.0.113.1';
    ok(!$asks($b->get('login')->body), 'offered before anything went wrong');
    same(303, $b->login()->status);
    $b->ip = '203.0.113.2';
    same('?r=login', $b->get('home')->headers['Location']);
    ok($asks($b->get('login')->body), 'not offered');
    $page = $sign('owner', 'wrong', ['cdn' => '1'])->body;
    ok(str_contains($page, 'name="cdn" value="1" checked'), 'the tick is lost with a wrong password');
    same(1, $tie(), 'changed without the password');

    // An account without 配置: its own session only, which a new password of its own keeps.
    $a->run("INSERT INTO roles (name, menus, created_at) VALUES ('Writer', 'entries', 'x')");
    $a->run('INSERT INTO users (username, password_hash, created_at, role_id) VALUES (?, ?, ?, ?)', ['writer', password_hash('correct horse battery', PASSWORD_DEFAULT), 'x', (int) $a->db->lastInsertId()]);
    same(303, $sign('writer', 'correct horse battery', ['cdn' => '1'])->status);
    same(1, $tie(), 'an account without 配置 changed it');
    $b->ip = '203.0.113.3';
    same(200, $b->get('entries')->status);
    same(303, $b->post('account', [], ['current' => 'correct horse battery', 'password' => 'another horse battery 2', 'password2' => 'another horse battery 2'])->status);
    $b->ip = '203.0.113.4';
    same(200, $b->get('entries')->status, 'tied again by a new password');
    $b->post('logout');

    // Whoever may change 配置: kept for the site, and said in the log.
    same(303, $sign('owner', 'correct horse battery', ['cdn' => '1'])->status);
    same([0, '登录时选了「网站前面有 CDN」：以后网络地址变了不退出登录'], [$tie(), $a->value("SELECT message FROM logs WHERE type = 'config' ORDER BY id DESC LIMIT 1")]);
    foreach (['203.0.113.5', '2001:db8::7'] as $ip) {
        $b->ip = $ip;
        same(200, $b->get('entries')->status, $ip);
    }
    $b->post('logout');
    same(303, $sign('owner', 'correct horse battery')->status);
    $b->ip = '203.0.113.6';
    same(200, $b->get('config.security')->status, 'the site forgot it');

    // 安全配置 shows it, and ties each session again.
    $form = ['login_limit' => '5', 'login_minutes' => '15', 'idle_minutes' => '30', 'pw_min' => '12'];
    ok(!str_contains($b->get('config.security')->body, 'name="tie_ip" value="1" checked'), 'shown as on');
    same(303, $b->post('config.security', [], $form + ['tie_ip' => '1'])->status);
    same(1, $tie());
    ok(str_contains($b->login()->headers['Location'] ?? '', '?r='), 'signed in');
    ok(str_contains($b->get('config.security')->body, 'name="tie_ip" value="1" checked'), 'shown as off');
    $b->ip = '203.0.113.8';
    same(303, $b->get('entries')->status);
});

test('the address a CDN names: the browser of X-Forwarded-For, else the headers of Cloudflare and Nginx; never the IP that counts', function () {
    $was = $_SERVER;
    try {
        foreach ([
            [['HTTP_X_FORWARDED_FOR' => '203.0.113.7, 10.0.0.1, 198.51.100.4'], '203.0.113.7'],
            [['HTTP_X_FORWARDED_FOR' => '203.0.113.7:51000'], '203.0.113.7'],
            [['HTTP_X_FORWARDED_FOR' => ' 2001:db8::7 , 10.0.0.1', 'HTTP_X_REAL_IP' => '192.0.2.1'], '2001:db8::7'],
            [['HTTP_X_FORWARDED_FOR' => 'unknown, 10.0.0.1', 'HTTP_CF_CONNECTING_IP' => '203.0.113.8'], '203.0.113.8'],
            [['HTTP_X_REAL_IP' => '203.0.113.9'], '203.0.113.9'],
            [['HTTP_X_FORWARDED_FOR' => '<b>1.2.3.4</b>', 'HTTP_X_REAL_IP' => ''], ''],
            [[], ''],
        ] as [$server, $named]) {
            $_SERVER = $server + ['REMOTE_ADDR' => '198.51.100.9', 'REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'www.example.com'];
            $req = Request::fromGlobals();
            same(['198.51.100.9', $named], [$req->ip, $req->named], json_encode($server));
        }
    } finally {
        $_SERVER = $was;
    }
});

test('a form sent through a proxy that changes the Host is taken when the browser or the proxy names this site; another site never is', function () {
    $was = $_SERVER;
    $try = function (array $server) use ($was): bool {
        $_SERVER = $server + ['REQUEST_METHOD' => 'POST', 'HTTP_HOST' => '10.0.0.5:8080'] + $was;
        return Request::fromGlobals()->fromThisSite();
    };
    try {
        ok($try(['HTTP_ORIGIN' => 'https://10.0.0.5:8080']), 'HTTPS ended in front of PHP');
        ok(!$try(['HTTP_ORIGIN' => 'https://www.example.com']), 'another name');
        ok($try(['HTTP_ORIGIN' => 'https://www.example.com', 'HTTP_SEC_FETCH_SITE' => 'same-origin']), 'the browser says same-origin');
        ok($try(['HTTP_ORIGIN' => 'https://www.example.com', 'HTTP_X_FORWARDED_HOST' => 'www.example.com, 10.0.0.5']), 'the proxy names the site');
        ok(!$try(['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_X_FORWARDED_HOST' => 'www.example.com', 'HTTP_SEC_FETCH_SITE' => 'cross-site']), 'another site');
        ok(!$try(['HTTP_ORIGIN' => 'https://shop.example.com', 'HTTP_X_FORWARDED_HOST' => 'www.example.com', 'HTTP_SEC_FETCH_SITE' => 'same-site']), 'the site next door');
        ok(!$try(['HTTP_ORIGIN' => 'null', 'HTTP_X_FORWARDED_HOST' => 'null']), 'an unnamed page');
    } finally {
        $_SERVER = $was;
    }
});

test('安全向导: where the host cannot rename the folder PHP runs in (IIS), it is moved by copying, and the empty rest goes with the next page', function () {
    $b = wizard_browser('host-move');
    write_file("$b->root/admin/mine/notes.txt", 'mine');
    $before = array_map(fn ($f) => hash_file('sha256', "$b->root/admin/$f"), array_combine(list_files("$b->root/admin"), list_files("$b->root/admin")));
    ok(move_admin("$b->root/admin", "$b->root/houmen"), 'not moved');
    same($before, array_map(fn ($f) => hash_file('sha256', "$b->root/houmen/$f"), array_combine(list_files("$b->root/houmen"), list_files("$b->root/houmen"))));
    ok(!is_file("$b->root/admin/index.php"), 'the old address still opens');
    ok(!move_admin("$b->root/none", "$b->root/other") && !is_dir("$b->root/other"), 'a failure leaves a folder behind');

    $b->script = '/houmen/index.php';
    foreach (['empty' => [], 'kept' => ['x.txt']] as $dir => $files) {
        mkdir("$b->root/$dir");
        foreach ($files as $f) write_file("$b->root/$dir/$f", 'x');
        $b->admin->setState('old_folder', $dir);
        same(200, $b->get('wizard')->status);
        same((bool) $files, is_dir("$b->root/$dir"), $dir);
        same('', $b->admin->state('old_folder'));
    }
});
