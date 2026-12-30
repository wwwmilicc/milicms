<?php
// HTTPS (https.php): the certificate is found, the site goes over to it, and back when it stops working. Uses Browser and
// admin_browser() of admin.test.php.
declare(strict_types=1);

/** The admin at the address of the site, on a host; $web answers in place of the network: https works, and PHP is told of it. */
function https_browser(string $name, object $web): Browser
{
    $b = admin_browser($name);
    $a = $b->admin;
    $b->buildsOnSave(false);
    $a->local = false;
    $a->run("UPDATE settings SET value = 'http://www.example.org' WHERE key = 'siteUrl'");
    $a->setSetting('statsUrl', 'http://www.example.org/visit.php');
    $a->setSetting('formUrl', 'http://other.example/form.php');
    $a->fetch = function (string $url) use ($b, $web): ?array {
        $web->asked[] = strstr($url, '?', true);
        return $web->works ? [$web->status ?? 200, https_visit($b, (string) substr($url, -32), $web->seen)] : null;
    };
    same(303, https_post($b, 'build')->status);
    return $b;
}

/** What visit.php of the site answers to this nonce. */
function https_visit(Browser $b, string $nonce, bool $seen): string
{
    $other = new Admin($b->admin->paths, $b->admin->config);
    return visit_endpoint($other, new Request('GET', ['tls' => $nonce], https: $seen), '')->body;
}

function https_get(Browser $b, string $r, string $host = 'www.example.org'): Response
{
    if (isset($b->session['uid'])) $b->session['seen'] = $b->time; // hours pass in these tests
    return $b->admin->handle(new Request('GET', ['r' => $r], ip: $b->ip, host: $host), $b->session);
}

function https_post(Browser $b, string $r, array $post = []): Response
{
    $b->session['seen'] = $b->time;
    return $b->admin->handle(new Request('POST', ['r' => $r], $post + ['csrf' => $b->session['csrf']], [], $b->ip, 'www.example.org', false, 'http://www.example.org'), $b->session);
}

/** A visit of the site reports, an hour or more after the last. */
function https_wait(Browser $b, int $seconds = HTTPS_EVERY): void
{
    $b->time += $seconds;
    background_jobs($b->admin, new Request(host: 'www.example.org'));
}

test('HTTPS: once the certificate works the site goes over by itself, is built and sends http there; it stops when the certificate does, and comes back', function () {
    $web = (object) ['works' => false, 'seen' => true, 'asked' => []];
    $b = https_browser('https-auto', $web);
    $a = $b->admin;
    $set = fn (string $key) => $a->value('SELECT value FROM settings WHERE key = ?', [$key]);
    $mark = "{$a->paths['out']}/https.txt";
    $web->asked = [];
    https_wait($b);
    https_wait($b, 60);
    same(['https://www.example.org/visit.php'], $web->asked, 'asked more than once an hour');
    same(['http://www.example.org', false], [$set('siteUrl'), is_file($mark)]);
    ok(str_contains(https_get($b, 'settings')->body, '还没有证书'), 'the page without a certificate');

    $web->works = true;
    https_wait($b);
    same(['https://www.example.org', 'https://www.example.org/visit.php', 'http://other.example/form.php'], array_map($set, ['siteUrl', 'statsUrl', 'formUrl']));
    same("https://www.example.org\n", file_get_contents($mark));
    ok(!$a->unpublished() && str_contains(file_get_contents("{$a->paths['out']}/index.html"), '<link rel="canonical" href="https://www.example.org/">'), 'the pages are not built with https');
    ok(str_contains(https_get($b, 'settings')->body, '网站在用 HTTPS，用 http 打开的网址自动跳转到 https'), 'the page with it');
    same(0, build_site($a->db, $a->paths)['written'], 'another build changes something');
    ok(is_file($mark), 'another build takes the mark away');

    // Expired: http is left alone after the third look, one an hour; back by itself.
    $web->asked = [];
    $web->works = false;
    https_wait($b);
    same([], $web->asked, 'looked at every hour while all is well');
    https_wait($b, HTTPS_WATCH);
    https_wait($b);
    ok(is_file($mark), 'one failed look ends it');
    https_wait($b);
    same([3, false, 'https://www.example.org'], [count($web->asked), is_file($mark), $set('siteUrl')]);
    ok(str_contains(https_get($b, 'settings')->body, '证书失效') && str_contains(implode("\n", array_column($a->all('SELECT message FROM logs'), 'message')), '已经暂停从 http 跳转到 https'), 'nothing says so');

    build_site($a->db, $a->paths);
    ok(!is_file($mark), 'a build brings the redirect back');
    $web->works = true;
    https_wait($b);
    ok(is_file($mark), 'it does not come back');

    // Switched off by the owner: gone with the next build, and no more looks.
    same(303, https_post($b, 'settings', ['set' => ['https' => 'off']])->status);
    same(303, https_post($b, 'build')->status);
    ok(!is_file($mark), 'the redirect stays');
    $web->asked = [];
    https_wait($b, HTTPS_WATCH);
    same([], $web->asked);
});

test('HTTPS: nothing goes online that waits for 生成全站; no redirect where PHP is not told of https; no other site is taken for this one', function () {
    $web = (object) ['works' => true, 'seen' => true, 'asked' => []];
    $b = https_browser('https-waits', $web);
    $a = $b->admin;
    $set = fn (string $key) => $a->value('SELECT value FROM settings WHERE key = ?', [$key]);
    $mark = "{$a->paths['out']}/https.txt";
    $a->change('something', fn () => $a->run("UPDATE settings SET value = 'Waiting' WHERE key = 'siteName'"));
    https_wait($b);
    same(['https://www.example.org', false, true], [$set('siteUrl'), is_file($mark), $a->unpublished()]);
    ok(str_contains(https_get($b, 'settings')->body, '还差一步'), 'the page does not say what to do');
    same(303, https_post($b, 'build')->status);
    ok(is_file($mark), 'not with the build of the owner');

    // Another address, typed by hand: what was found out is about the old one.
    $a->run("UPDATE settings SET value = 'https://www.example.net' WHERE key = 'siteUrl'");
    build_site($a->db, $a->paths);
    ok(!is_file($mark), 'http is sent to an address nobody has looked at');

    $web->seen = false;
    $a->run("UPDATE settings SET value = 'http://www.example.org' WHERE key = 'siteUrl'");
    same(303, https_post($b, 'settings.https', ['do' => 'check'])->status);
    ok(str_contains($b->flashes(), '网站已经切换过去'), 'the button');
    build_site($a->db, $a->paths);
    same(['https://www.example.org', false], [$set('siteUrl'), is_file($mark)]);
    ok(str_contains(https_get($b, 'settings')->body, '强制 HTTPS'), 'no word on who redirects');

    // Answers that prove nothing: of another installation, a page of the host, a redirect.
    $a->run("UPDATE settings SET value = 'http://www.example.org' WHERE key = 'siteUrl'");
    $a->run("DELETE FROM state WHERE key = 'https'");
    $other = new Admin($a->paths, ['install_key' => 'another'] + $a->config);
    $keep = $a->fetch;
    foreach ([fn ($url) => [200, visit_endpoint($other, new Request('GET', ['tls' => substr($url, -32)], https: true), '')->body], fn () => [200, "ok\n"], fn () => [200, '{"https":true,"proof":""}'],
        fn ($url) => [301, https_visit($b, substr($url, -32), true)], fn () => [200, https_visit($b, str_repeat('0', 32), true)]] as $i => $answer) {
        $a->fetch = $answer;
        https_post($b, 'settings.https', ['do' => 'check']);
        ok(str_contains($b->flashes(), '还不能用') && $set('siteUrl') === 'http://www.example.org', "answer $i is taken for the site");
    }
    $a->fetch = $keep;
    $web->asked = [];
    // Never asked: this computer, a copy at another address, an address that can have no certificate, or the example.
    $a->local = true;
    https_wait($b);
    ok(str_contains(https_get($b, 'settings')->body, '在自己电脑上不用管'), 'the page on this computer');
    $a->local = false;
    $b->time += HTTPS_EVERY;
    background_jobs($a, new Request(host: 'copy.example.net'));
    foreach (['http://www.example.com', 'http://203.0.113.5', 'http://localhost', 'http://www.example.org:8080', ''] as $url) {
        $a->run("UPDATE settings SET value = ? WHERE key = 'siteUrl'", [$url]);
        https_wait($b);
    }
    same([], $web->asked);
});

test('HTTPS: where the server cannot reach itself, a browser in the admin finds it, and the owner switches with a click', function () {
    $web = (object) ['works' => false, 'seen' => true, 'asked' => []];
    $b = https_browser('https-browser', $web);
    $a = $b->admin;
    $page = https_get($b, 'home');
    ok(preg_match('~ data-https="https://www\.example\.org/visit\.php\?tls=([0-9a-f]{32})"~', $page->body, $m) === 1, 'the page asks no browser');
    ok(str_ends_with($page->headers['Content-Security-Policy'], "; connect-src 'self' https://www.example.org"), $page->headers['Content-Security-Policy']);
    ok(!str_contains(https_get($b, 'home')->body, 'data-https'), 'every page asks');
    same('{"found":false}', https_post($b, 'prefs.https', ['answer' => https_visit($b, str_repeat('a', 32), true)])->body);
    $b->time += 600;
    https_get($b, 'home');
    same('{"found":true}', https_post($b, 'prefs.https', ['answer' => https_visit($b, $b->session['tls'], true)])->body);
    ok(str_contains($b->flashes(), '可以用 HTTPS 打开了'), 'no word on it');
    same('http://www.example.org', $a->value("SELECT value FROM settings WHERE key = 'siteUrl'"), 'a browser alone is enough');
    $page = https_get($b, 'settings');
    ok(str_contains($page->body, '切换到 HTTPS</button>') && !str_contains($page->body, 'data-https'), 'no button');
    same(303, https_post($b, 'settings.https', ['do' => 'on'])->status);
    same(['https://www.example.org', true], [$a->value("SELECT value FROM settings WHERE key = 'siteUrl'"), is_file("{$a->paths['out']}/https.txt")]);
    // The server has never reached it: that it still does not says nothing about the certificate.
    for ($i = 0; $i < 5; $i++) https_wait($b, HTTPS_WATCH);
    ok(is_file("{$a->paths['out']}/https.txt"), 'the redirect ends though nothing is known');

    $b->session = [];
    ok(!str_contains(https_get($b, 'login')->body, 'data-https'), 'the login asks');
});

test('visit.php says to ?tls= whether it was opened with https, for this site only', function () {
    $b = admin_browser('https-endpoint', false);
    $a = $b->admin;
    $get = fn (array $query, bool $https = false) => visit_endpoint($a, new Request('GET', $query, https: $https), '')->body;
    $nonce = bin2hex(random_bytes(16));
    same([true, false, null], [https_proven($a, $nonce, $get(['tls' => $nonce], true)), https_proven($a, $nonce, $get(['tls' => $nonce])), https_proven($a, $nonce, str_replace('false', 'true', $get(['tls' => $nonce])))]);
    foreach (['', 'x', str_repeat('g', 32), strtoupper($nonce) . 'A'] as $bad) same("ok\n", $get(['tls' => $bad]));
    $server = $_SERVER;
    try {
        foreach ([[[], false], [['HTTPS' => 'on'], true], [['HTTPS' => 'off'], false], [['HTTP_X_FORWARDED_PROTO' => 'https'], true], [['HTTP_X_FORWARDED_PROTO' => 'https, http'], true], [['HTTP_X_FORWARDED_PROTO' => 'http'], false]] as [$is, $https]) {
            $_SERVER = $is + ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'www.example.org'];
            same($https, Request::fromGlobals()->https, json_encode($is));
        }
    } finally {
        $_SERVER = $server;
    }
});
