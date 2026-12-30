<?php
// 旧网址自动跳转 (mili/app/addresses.php, mili/public/moved.php). Uses the helpers of admin.test.php and history.test.php.

/** What html/ says of the address $path: 'page', the address it leads to, or '' for none. */
function address(Admin $a, string $path): string
{
    $dir = $a->paths['out'] . rtrim($path, '/');
    if (is_file("$dir/moved.txt")) {
        $to = trim(file_get_contents("$dir/moved.txt"));
        ok(str_contains((string) file_get_contents("$dir/index.html"), "0;url=$to\""), "$path: the page for a host without rules leads elsewhere");
        return $to;
    }
    return is_file("$dir/index.html") && file_get_contents("$dir/index.html") !== BLANK_PAGE ? 'page' : '';
}

test('旧网址自动跳转: a page whose URL name, section or language changes is found at its old address, until something else is there; a page off the site is not', function () {
    $b = admin_browser('addresses');
    $a = $b->admin;
    same(303, $b->post('build')->status);
    $e = $a->one("SELECT e.id, e.slug, e.column_id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' AND e.status = 'published' ORDER BY e.id LIMIT 1");
    $url = fn () => substr(product_pages($a->db, (string) $a->value('SELECT slug FROM entries WHERE id = ?', [$e['id']]))[0], 0, -strlen('index.html'));
    $old = '/' . $url();
    same('page', address($a, $old));
    $say = function (string $slug, string $status = 'published') use ($a, $b, $e): void {
        same(303, $b->post('entry', ['id' => $e['id']], ['slug' => $slug, 'status' => $status] + entry_form($a, (int) $e['id']))->status, $b->flashes());
        $b->flashes();
        $report = json_decode($a->state('last_build'), true);
        ok($report['ok'], 'the build failed: ' . ($report['error'] ?? ''));
    };
    $say('new-name');
    $new = '/' . $url();
    same([$new, 'page'], [address($a, $old), address($a, $new)]);
    ok(!str_contains(file_get_contents("{$a->paths['out']}/sitemap.xml"), $old), 'the sitemap has the old address');
    // A second change: both lead straight to where it is now. Back again: the first address is the page once more.
    $say('newer-name');
    $newer = '/' . $url();
    same([$newer, $newer], [address($a, $old), address($a, $new)]);
    $say($e['slug']);
    same(['page', $old, $old], [address($a, $old), address($a, $new), address($a, $newer)]);
    // Off the site, then in 回收站: no address of it leads anywhere; it comes back with them.
    $say($e['slug'], 'draft');
    same(['', '', ''], [address($a, $old), address($a, $new), address($a, $newer)]);
    $say($e['slug']);
    same($old, address($a, $new));
    same(303, $b->post('entry.delete', ['id' => $e['id']])->status);
    same(['', ''], [address($a, $old), address($a, $new)]);
    same(303, $b->post('trash', ['of' => 'entries', 'model' => 'product', 'id' => $a->value("SELECT id FROM history WHERE kind = 'entry'")], ['do' => 'restore'])->status);
    same(['page', $old], [address($a, $old), address($a, $new)]);
    // Another page takes one of them.
    $other = (int) $a->value("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' AND e.slug <> ? AND e.status = 'published' ORDER BY e.id LIMIT 1", [$e['slug']]);
    same(303, $b->post('entry', ['id' => $other], ['slug' => 'new-name', 'column' => $e['column_id']] + entry_form($a, $other))->status);
    same(['page', $old], [address($a, $new), address($a, $newer)]);

    // Rows a restored backup may bring: only an address of the site, never a file outside html/, over a page or to another site.
    $b->buildsOnSave(false);
    foreach (['/../../x/', '//evil.example/', '/a b/', '/x', 'x/', '/%2e%2e/x/', "/x\n/", '/.git/', $old, '/', '/ok-one/'] as $path) $a->run('INSERT OR IGNORE INTO addresses (path, lang, page, now) VALUES (?, ?, ?, 0)', [$path, $a->defaultLang(), 'home']);
    $before = file_get_contents($a->paths['out'] . "{$old}index.html");
    same(303, $b->post('build')->status);
    ok(json_decode($a->state('last_build'), true)['ok'], 'the build failed: ' . $a->state('last_build'));
    $moved = array_values(preg_grep('~moved\.txt$~', list_files($a->paths['out'])));
    ok(in_array('ok-one/moved.txt', $moved, true) && !array_filter($moved, fn ($f) => !preg_match('~^([a-z0-9-]+/)+moved\.txt\z~', $f)), implode(' ', $moved));
    same($before, file_get_contents($a->paths['out'] . "{$old}index.html"));
    ok(!is_dir(dirname($a->paths['out']) . '/x') && !is_dir($a->paths['out'] . '/.git'), 'a file outside html/');

    // The default language changes: the addresses of all languages move; a trial of a theme changes nothing.
    $rows = $a->all('SELECT * FROM addresses ORDER BY path');
    theme_trial($a->db, $a->paths, $a->theme());
    same($rows, $a->all('SELECT * FROM addresses ORDER BY path'));
    $langs = array_column($a->languages(), 'code');
    $to = array_values(array_diff($langs, [$a->defaultLang()]))[0];
    same('page', address($a, "/$to$old"));
    $was = $a->defaultLang();
    $a->change('test', function () use ($a, $to): void {
        $a->run('UPDATE languages SET is_default = 0');
        $a->run('UPDATE languages SET is_default = 1 WHERE code = ?', [$to]);
    });
    same(303, $b->post('build')->status);
    ok(json_decode($a->state('last_build'), true)['ok'], 'the build failed: ' . $a->state('last_build'));
    same([$old, 'page', 'page'], [address($a, "/$to$old"), address($a, $old), address($a, "/$was$old")]);
});

test('旧网址自动跳转: the second page of a list goes to the list once it is short; a section renamed takes its entries along', function () {
    $db = new PDO('sqlite::memory:');
    $db->exec('CREATE TABLE addresses (path TEXT PRIMARY KEY, lang TEXT NOT NULL, page TEXT NOT NULL, now INTEGER NOT NULL DEFAULT 1)');
    keep_addresses($db, ['/' => ['en', 'home'], '/news/' => ['en', 'c1'], '/news/page/2/' => ['en', 'c1/2'], '/news/a/' => ['en', 'e1'], '/zh/news/' => ['zh', 'c1'], '/zh/news/a/' => ['zh', 'e1']]);
    same(['/news/page/2/' => '/news/'], moved_addresses($db, ['/' => ['en', 'home'], '/news/' => ['en', 'c1'], '/news/a/' => ['en', 'e1'], '/zh/news/' => ['zh', 'c1'], '/zh/news/a/' => ['zh', 'e1']]));
    $now = ['/' => ['en', 'home'], '/press/' => ['en', 'c1'], '/press/page/2/' => ['en', 'c1/2'], '/press/a/' => ['en', 'e1'], '/zh/press/' => ['zh', 'c1'], '/zh/press/a/' => ['zh', 'e1']];
    $moved = moved_addresses($db, $now);
    ksort($moved);
    same(['/news/' => '/press/', '/news/a/' => '/press/a/', '/news/page/2/' => '/press/page/2/', '/zh/news/' => '/zh/press/', '/zh/news/a/' => '/zh/press/a/'], $moved);
    keep_addresses($db, $now);
    same([6, 5], [(int) $db->query('SELECT count(*) FROM addresses WHERE now = 1')->fetchColumn(), (int) $db->query('SELECT count(*) FROM addresses WHERE now = 0')->fetchColumn()]);
    // A language that is off has no page to go to.
    same([], array_filter(array_keys(moved_addresses($db, ['/press/' => ['en', 'c1']])), fn ($p) => str_starts_with($p, '/zh/')));
});

test('mili/public/moved.php: 301 to the address of the build, or to https; nowhere else, whatever is asked', function () {
    $d = scratch('moved');
    foreach (['router.php', 'public/moved.php', 'public/closed.php'] as $f) write_file("$d/mili/$f", (string) file_get_contents(ROOT . "/mili/$f"));
    write_file("$d/html/index.html", 'home');
    write_file("$d/html/404.html", 'lost page');
    write_file("$d/html/old/fan/moved.txt", "/new/fan/\n");
    write_file("$d/html/old/fan/index.html", 'goes on by itself');
    write_file("$d/html/to-home/moved.txt", '/');
    foreach (['evil' => 'https://evil.example/', 'evil2' => '//evil.example/', 'evil3' => "/a/\r\nSet-Cookie: x=1", 'evil4' => ''] as $n => $to) write_file("$d/html/$n/moved.txt", $to);
    write_file("$d/moved.txt", '/outside/');
    $serve = function (array $args, string $header = '') use ($d): array {
        $port = random_int(20000, 40000);
        $p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", ...$args], [['pipe', 'r'], ['file', "$d/out.log", 'w'], ['file', "$d/err.log", 'w']], $pipes, $d);
        for ($i = 0; $i < 50 && !($s = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1)); $i++) usleep(100000);
        ok((bool) $s, 'the test server did not start');
        fclose($s);
        return [$p, function (string $path, string $method = 'GET') use ($port, $header): array {
            $s = stream_socket_client("tcp://127.0.0.1:$port", $errno, $error, 2);
            fwrite($s, "$method $path HTTP/1.0\r\nHost: localhost:$port\r\n$header\r\n");
            [$head, $body] = explode("\r\n\r\n", (string) stream_get_contents($s), 2) + ['', ''];
            fclose($s);
            return [(int) substr($head, 9, 3), preg_match('/^Location: (.*?)\r?$/mi', $head, $m) ? $m[1] : '', $body, $head];
        }];
    };
    [$p, $get] = $serve(['-t', 'html', 'mili/router.php']);
    try {
        foreach (['/old/fan/' => '/new/fan/', '/old/fan' => '/new/fan/', '/old/fan/?a=1&b[]=x%0D%0AX:1' => '/new/fan/?a=1&b%5B0%5D=x%0D%0AX%3A1', '/to-home/' => '/'] as $from => $to) same([301, $to], array_slice($get($from), 0, 2), $from);
        ok(str_contains($get('/old/fan/')[3], 'max-age=3600'), 'a browser keeps it for good');
        foreach (['/evil/', '/evil2/', '/evil3/', '/evil4/'] as $path) same([404, ''], array_slice($get($path), 0, 2), $path);
        same([200, '', 'home'], array_slice($get('/'), 0, 3));
    } finally {
        proc_terminate($p);
        proc_close($p);
    }
    [$p, $get] = $serve(['-t', 'mili/public']);
    try {
        foreach (['', '?milicms_page=', '?milicms_page=../old/fan', '?milicms_page=..', '?milicms_page[]=old', '?milicms_page=old', '?milicms_page=/old/fan', '?milicms_page=OLD/FAN', '?milicms_https=1'] as $q) same([404, '', 'lost page'], array_slice($get("/moved.php$q"), 0, 3), $q);
        same([301, '/new/fan/?x=1'], array_slice($get('/moved.php?milicms_page=old/fan&x=1'), 0, 2));
        foreach (["https://www.example.com\n" => 'https://www.example.com/', 'https://www.example.com:8443' => 'https://www.example.com:8443/', 'http://www.example.com' => '', 'https://a.example/x' => '', "https://a\r\nb" => '', '' => ''] as $file => $to) {
            write_file("$d/html/https.txt", $file);
            same([$to === '' ? 404 : 301, $to], array_slice($get('/moved.php?milicms_https=1'), 0, 2), $file);
        }
    } finally {
        proc_terminate($p);
        proc_close($p);
    }
    // Rules that lead here though PHP is told of https (a host that does not tell them): the page itself, never its own address again.
    write_file("$d/all.php", '<?php $_GET = ["milicms_https" => "1"] + $_GET; require __DIR__ . "/mili/public/moved.php";');
    write_file("$d/html/https.txt", "https://www.example.com\n");
    write_file("$d/html/a/b/index.html", 'the page');
    write_file("$d/html/search/zh.js", 'words');
    [$p, $get] = $serve(['-t', 'html', 'all.php']);
    try {
        same([301, 'https://www.example.com/a/b/?x=1'], array_slice($get('/a/b/?x=1'), 0, 2), 'http');
    } finally {
        proc_terminate($p);
        proc_close($p);
    }
    [$p, $get] = $serve(['-t', 'html', 'all.php'], "X-Forwarded-Proto: https\r\n");
    try {
        foreach (['/a/b/?x=1' => [200, '', 'the page'], '/' => [200, '', 'home'], '/search/zh.js' => [200, '', 'words'], '/old/fan/' => [301, '/new/fan/'], '/none/' => [404, ''], '/../all.php' => [404, ''],
            '/moved.php' => [404, ''], '/.htaccess' => [404, ''], '/a%2Fb/' => [404, ''], '//evil.example/' => [404, '']] as $path => $is) same($is, array_slice($get($path), 0, count($is)), $path);
        ok(str_contains($get('/search/zh.js')[3], 'text/javascript'), 'the type of a script');
    } finally {
        proc_terminate($p);
        proc_close($p);
    }
});
