<?php
// 访客统计 (mili/app/admin/stats.php, mili/public/visit.php, {visit:code}): what the pages report, the totals, the page
// 配置 › 统计 and the totals on 仪表盘.
declare(strict_types=1);

const VISIT_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

/** A visit as {visit:code} reports it to visit.php: $body as JSON, or a string as it is. */
function visit_send(Admin $a, array|string $body, string $ip = '203.0.113.5', string $agent = VISIT_CHROME, string $method = 'POST'): Response
{
    return visit_endpoint($a, new Request($method, [], [], [], $ip, agent: $agent), is_string($body) ? $body : (string) json_encode($body));
}

test('访问量: how often each page of the site was opened, all languages together, for good; an address the site has no page at is not kept', function () {
    $b = admin_browser('page-views', false);
    $a = $b->admin;
    $b->time = (int) strtotime('2026-12-01 09:00');
    foreach (['', 'products/', 'zh/products/', 'products/fan/'] as $p) write_file("{$a->paths['out']}/{$p}index.html", 'x');
    // The visits a program of before kept count from the start.
    visit_send($a, ['p' => '/products/']);
    visits($a)->exec("INSERT INTO visits (day, ip, page, created) VALUES ('2026-11-30', '192.0.2.9', '/products/', 0), ('2026-11-30', '192.0.2.9', '/gone/', 0)");
    visits($a)->exec("DROP TABLE pages; DELETE FROM meta WHERE key = 'pages'");
    $a->visits = null;
    $views = fn () => page_views($a, ['list' => 'products/', 'fan' => 'products/fan/', 'gone' => 'gone/', 'home' => '']);
    same(['list' => 2, 'fan' => 0, 'gone' => 0, 'home' => 0], $views());

    foreach (['/zh/products/', '/Products/', '/products/fan/', '/', '/nowhere/', '/products', '/products/../products/', '/products//', '/products/%66an/'] as $i => $p) visit_send($a, ['p' => $p], "192.0.2.$i");
    same(['list' => 4, 'fan' => 1, 'gone' => 0, 'home' => 1], $views());
    same(['/', '/products/', '/products/fan/', '/zh/products/'], array_column(inbox_query(visits($a), 'SELECT page FROM pages ORDER BY page')->fetchAll(), 'page'));
    // The visits go after a month, their number stays; opening the database again counts nothing twice.
    $b->time = (int) strtotime('2027-02-01 09:00');
    visit_send($a, ['p' => '/']);
    $a->visits = null;
    same(['list' => 4, 'fan' => 1, 'gone' => 0, 'home' => 2], $views());
    same([], page_views($a, []));
});

test('访客统计: visit.php counts an IP once a day with its pages and the site it came from; robots, bad reports and visits over a limit are not counted; old visits go, the totals of their days stay', function () {
    $b = admin_browser('visits', false);
    $a = $b->admin;
    $totals = fn () => array_map(fn ($t) => [$t['visitors'], $t['views']], visit_totals($a));

    // GET only says the address works and makes nothing; no other method.
    $res = visit_send($a, '', method: 'GET');
    same([200, "ok\n", '*', 'no-store'], [$res->status, $res->body, $res->headers['Access-Control-Allow-Origin'], $res->headers['Cache-Control']]);
    ok(!is_file("{$a->paths['inbox']}/visits.sqlite"), 'GET made the database');
    $res = visit_send($a, '', method: 'PUT');
    same([405, 'GET, POST'], [$res->status, $res->headers['Allow']]);
    // A page of another site cannot make its visitors report here.
    same(403, visit_endpoint($a, new Request('POST', [], [], [], '203.0.113.9', agent: VISIT_CHROME, origin: 'https://evil.example'), '{"p":"/"}')->status);
    ok(!is_file("{$a->paths['inbox']}/visits.sqlite"), 'a report of another site made the database');

    $b->time = (int) strtotime('2026-12-01 09:00');
    $res = visit_send($a, ['p' => '/zh/products/', 'r' => 'https://WWW.Baidu.com/s?wd=fan']);
    same([204, ''], [$res->status, $res->body]);
    $row = inbox_query(visits($a), 'SELECT * FROM visits')->fetch();
    same(['2026-12-01', '203.0.113.5', '/zh/products/', 'www.baidu.com', 'Chrome · Windows', $b->time], [$row['day'], $row['ip'], $row['page'], $row['source'], $row['device'], (int) $row['created']]);
    // The same IP again is the same visitor; another IP is another.
    visit_send($a, ['p' => '/zh/', 'r' => '']);
    visit_send($a, ['p' => '/'], '198.51.100.7');
    same(['today' => [2, 3], 'yesterday' => [0, 0], 'month' => [2, 3], 'total' => [2, 3]], $totals());

    // Not counted, and the answer is the same: a robot, no browser, no path, a path no page has, too much.
    $bad = [[['p' => '/'], 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'], [['p' => '/'], ''], ['not json', VISIT_CHROME],
        [['p' => ['/']], VISIT_CHROME], [['p' => 'https://evil.example/'], VISIT_CHROME], [['p' => '/a"><script>'], VISIT_CHROME],
        [['p' => '/' . str_repeat('a', 200)], VISIT_CHROME], [['p' => '/中文/'], VISIT_CHROME], [['p' => '/', 'r' => str_repeat('x', VISIT_MAX_BYTES)], VISIT_CHROME]];
    foreach ($bad as $i => [$body, $agent]) same(204, visit_send($a, $body, '192.0.2.1', $agent)->status, "bad report $i");
    same([2, 3], $totals()['today'], 'a bad report was counted');
    // What is no site is no source.
    visit_send($a, ['p' => '/', 'r' => 'javascript:alert(1)'], '192.0.2.2');
    visit_send($a, ['p' => '/', 'r' => 'http://a<b>.example/'], '192.0.2.3');
    same(['', ''], array_column(inbox_query(visits($a), "SELECT source FROM visits WHERE ip IN ('192.0.2.2', '192.0.2.3')")->fetchAll(), 'source'));

    // A new day, then a new month: yesterday and this month follow the clock.
    $b->time = (int) strtotime('2026-12-02 10:00');
    visit_send($a, ['p' => '/en/']);
    same(['today' => [1, 1], 'yesterday' => [4, 5], 'month' => [5, 6], 'total' => [5, 6]], $totals());
    // Once a day the visits older than VISIT_KEEP_DAYS go; the totals of their days stay.
    inbox_query(visits($a), "INSERT INTO visits (day, ip, page, created) VALUES ('2026-09-01', '192.0.2.9', '/', 0)");
    inbox_query(visits($a), "INSERT INTO days (day, visitors, views) VALUES ('2026-09-01', 1, 1)");
    $b->time = (int) strtotime('2027-01-01 08:00');
    visit_send($a, ['p' => '/']);
    same(['today' => [1, 1], 'yesterday' => [0, 0], 'month' => [1, 1], 'total' => [7, 8]], $totals());
    same(['2026-12-02', '2027-01-01'], array_column(inbox_query(visits($a), 'SELECT DISTINCT day FROM visits ORDER BY day')->fetchAll(), 'day'));

    // One IP counts up to VISIT_LIMITS['ip_day'] pages a day, all together up to VISIT_LIMITS['day'].
    $db = visits($a);
    $db->beginTransaction();
    $st = $db->prepare("INSERT INTO visits (day, ip, page, created) VALUES ('2027-01-01', '203.0.113.50', '/', 0)");
    for ($i = 1; $i < VISIT_LIMITS['ip_day']; $i++) $st->execute();
    $db->commit();
    ok(visit_receive($a, '{"p":"/"}', '203.0.113.50', VISIT_CHROME), 'the last page under the limit of an IP was not counted');
    ok(!visit_receive($a, '{"p":"/"}', '203.0.113.50', VISIT_CHROME), 'a page over the limit of an IP was counted');
    inbox_query($db, "UPDATE days SET views = ? WHERE day = '2027-01-01'", [VISIT_LIMITS['day']]);
    ok(!visit_receive($a, '{"p":"/"}', '203.0.113.51', VISIT_CHROME), 'a page over the limit of the day was counted');

    // IPv6 by its /64, which a line or a host has whole: other addresses of it are the same visitor, under one limit.
    $b->time = (int) strtotime('2027-01-02 08:00');
    visit_send($a, ['p' => '/'], '2001:db8:1:2::a');
    visit_send($a, ['p' => '/en/'], '2001:DB8:1:2:ffff::1');
    same([1, 2], $totals()['today']);
    same(['2001:db8:1:2::/64'], array_column(inbox_query($db, "SELECT DISTINCT ip FROM visits WHERE day = '2027-01-02'")->fetchAll(), 'ip'));
    same(['198.51.100.1', '203.0.113.5'], [visitor_ip('::ffff:198.51.100.1'), visitor_ip('203.0.113.5')]);
});

test('{visit:code}: the script that reports the page, to the site\'s own /visit.php or to 统计地址, the address in it as data; nothing while 访客统计 is turned off', function () {
    $t = tag_site();
    $own = '})("/visit.php")</script>';
    ok(str_ends_with(tag_render($t, '{visit:code}'), $own), 'without an address the site does not report to its own /visit.php');
    $t['site']['settings']['statsUrl'] = 'http://stats.example.com/visit.php?a=1&b=</script>';
    $html = tag_render($t, '{visit:code}');
    $u = chr(92) . 'u'; // the address is JSON in the script: & < > as escapes, so it cannot end the script
    ok(str_starts_with($html, '<script>(function(u){') && str_ends_with($html, "})(\"http://stats.example.com/visit.php?a=1{$u}0026b={$u}003C/script{$u}003E\")</script>"), $html);
    ok(substr_count($html, '</script>') === 1 && str_contains($html, 'navigator.sendBeacon(u,d)'), $html);
    $t['site']['settings']['statsUrl'] = 'javascript:alert(1)';
    ok(str_ends_with(tag_render($t, '{visit:code}'), $own), 'an address that is not a web address was used');
    $t['site']['settings']['statsOff'] = '1';
    same('', tag_render($t, '{visit:code}'));
    throws(fn () => tag_render($t, '{visit:url}'), '/没有 url 这一项，可以用 code/u');
});

test('配置 › 统计 lists the totals, the days, the sources, the pages and the visitors; 访客统计 and 统计地址 are checked, saved and built into the site; 仪表盘 shows the totals and today\'s visitors', function () {
    $b = admin_browser('stats-admin');
    $a = $b->admin;
    $page = fn () => (string) file_get_contents("{$a->paths['out']}/index.html");
    $log = fn () => $a->value("SELECT message FROM logs WHERE type = 'change' ORDER BY id DESC LIMIT 1");

    $home = $b->get('home')->body;
    ok(str_contains($home, '<span>今日访客</span><strong>0</strong>') && !str_contains($home, '访客统计已经关闭。')
        && str_contains($home, '今天还没有访客。'), 'the empty visitors of 仪表盘');
    $res = $b->get('stats');
    ok($res->status === 200 && str_contains($res->body, '还没有访客。') && str_contains($res->body, '<input type="checkbox" name="on" value="1" checked>')
        && str_contains($res->body, 'placeholder="/visit.php"') && str_contains($res->body, '空着时，网页向网站自己的 /visit.php 报告访问。域名绑定在 html 上时，填绑定到 mili/public 的子域名加 /visit.php。模板里要有 {visit:code}。'), 'the empty page of 统计');

    // Two pages from an IP that came from a search engine, one typed in from a phone.
    visit_receive($a, '{"p":"/zh/products/","r":"https://www.baidu.com/s?wd=x"}', '203.0.113.5', VISIT_CHROME);
    visit_receive($a, '{"p":"/zh/"}', '203.0.113.5', VISIT_CHROME);
    visit_receive($a, '{"p":"/"}', '198.51.100.7', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1');
    $body = $b->get('stats')->body;
    $today = date('Y-m-d', $b->time);
    foreach (['<span>今日访客</span><strong>2</strong><small>3 次浏览</small>', "<td class=\"nowrap\">$today</td><td class=\"num\">2</td><td class=\"num\">3</td><td class=\"bar-cell\"><span class=\"stat-bar\" style=\"width: 100%\">",
        '<td>www.baidu.com</td><td class="num">1</td>', '<td><code>/zh/products/</code></td><td class="num">1</td><td class="num">1</td>',
        '<td class="nowrap">203.0.113.5</td><td>www.baidu.com</td><td>Chrome · Windows</td><td class="num">2</td><td><code>/zh/</code></td>',
        '<td class="nowrap">198.51.100.7</td><td>直接访问</td><td>Safari · iOS</td><td class="num">1</td><td><code>/</code></td>'] as $want) {
        ok(str_contains($body, $want), "统计 does not show $want");
    }
    $home = $b->get('home')->body;
    ok(str_contains($home, '<span>今日访客</span><strong>2</strong>') && str_contains($home, '<td class="nowrap">203.0.113.5</td><td>www.baidu.com</td><td class="num nowrap">2 次浏览</td>')
        && str_contains($home, '<td>www.baidu.com</td><td class="num nowrap">1 位访客</td>'), 'the visitors of 仪表盘');

    // 统计地址: an address only; saved, the site is built again and reports there; emptied, to its own /visit.php.
    // 访客统计 turned off: the site reports nothing, and 仪表盘 says so.
    $res = $b->post('stats', [], ['on' => '1', 'url' => 'javascript:alert(1)']);
    ok($res->status === 422 && str_contains($res->body, '请填写 http:// 或 https:// 开头的网址，例如 http://form.example.com/visit.php'), 'a wrong address was taken');
    same(422, $b->post('stats', [], ['on' => '1', 'url' => '/visit.php'])->status); // a whole address, unlike that of the forms
    same('', (string) $a->value("SELECT value FROM settings WHERE key = 'statsUrl'"));
    same(303, $b->post('stats', [], ['on' => '1', 'url' => 'http://admin.example.com/visit.php'])->status);
    ok(str_contains($b->flashes(), '统计地址已经保存'), 'no word on the address');
    same('访客统计的地址改为 http://admin.example.com/visit.php', $log());
    ok(str_contains($page(), '})("http://admin.example.com/visit.php")</script>'), 'the site does not report its visits');
    same(303, $b->post('stats', [], ['on' => '1', 'url' => ''])->status);
    ok(str_contains($b->flashes(), '访客统计已经打开'), 'no word on the site\'s own address');
    same('清空了访客统计的地址', $log());
    ok(str_contains($page(), '})("/visit.php")</script>'), 'the site does not report to its own /visit.php');
    same(303, $b->post('stats', [], ['url' => ''])->status);
    ok(str_contains($b->flashes(), '访客统计已经关闭'), 'no word on turning it off');
    same('关闭了访客统计', $log());
    ok(!str_contains($page(), 'sendBeacon'), 'the site still reports its visits');
    $home = $b->get('home')->body;
    ok(str_contains($home, '访客统计已经关闭。') && str_contains($home, '>打开访客统计</a>'), '仪表盘 does not say the statistics are off');
    ok(!str_contains($b->get('stats')->body, '<input type="checkbox" name="on" value="1" checked>'), '统计访客 is still ticked');
    same(303, $b->post('stats', [], ['on' => '1', 'url' => ''])->status);
    same('打开了访客统计', $log());
    ok(str_contains($page(), '})("/visit.php")</script>'), 'turned on again, the site does not report its visits');
});
