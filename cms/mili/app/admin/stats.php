<?php
// 访客统计: each page of the site reports its visit to mili/public/visit.php ({visit:code} in the theme, which sends
// to the site's own /visit.php unless 配置 › 统计 has another address, 统计地址, or turns it off). Visits are kept in a database of
// their own (own_db()) in mili/data/inbox, the folder that stays writable while the rest of the site is read-only (static mode), as 表单留言 does.
// A visitor is an IP on a day, of IPv6 the /64 (visitor_ip()): 今日访客 counts the IPs of today, 本月访客 and 全部访客
// add up the days. Each visit is kept VISIT_KEEP_DAYS days for the lists of visitors, sources and pages; the totals of
// each day stay for good.
declare(strict_types=1);

const VISIT_KEEP_DAYS = 30;
// Pages one IP, and all IPs together, may report in a day: a robot calling visit.php cannot fill the host's disk.
// With VISIT_KEEP_DAYS and paths of at most 200 bytes, the visits never take more than about 200 MB.
const VISIT_LIMITS = ['ip_day' => 500, 'day' => 20000];
const VISIT_MAX_BYTES = 2048; // what a page sends: its path, and the site the visitor came from
// Programs that read pages for search engines, previews and checks are no visitors; few run the script, some do.
const VISIT_BOTS = '/bot|spider|crawl|slurp|scan|curl|wget|python|headless|lighthouse|preview|monitor/i';
const VISIT_PAGE = 50; // visitors on a page of 配置 › 统计

/** The database of 访客统计, made the first time it is needed. */
function visits(Admin $a): PDO
{
    if ($a->visits) return $a->visits;
    $dir = $a->paths['inbox'];
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $db = new PDO('sqlite:' . own_db($a, 'visits'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA busy_timeout = 5000');
    $db->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS visits (
          id INTEGER PRIMARY KEY,
          day TEXT NOT NULL,                -- Y-m-d, Beijing time
          ip TEXT NOT NULL,
          page TEXT NOT NULL,               -- the path of the page, such as /zh/products/
          source TEXT NOT NULL DEFAULT '',  -- the host of the site the visitor came from; '' typed in, a bookmark, or this site
          device TEXT NOT NULL DEFAULT '',  -- such as Chrome · Windows (agent_label())
          created INTEGER NOT NULL          -- Unix time
        );
        CREATE INDEX IF NOT EXISTS visits_day_ip ON visits (day, ip);
        CREATE TABLE IF NOT EXISTS days (day TEXT PRIMARY KEY, visitors INTEGER NOT NULL, views INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS pages (page TEXT PRIMARY KEY, views INTEGER NOT NULL); -- 访问量 of each page of the site, for good
        CREATE TABLE IF NOT EXISTS meta (key TEXT PRIMARY KEY, value TEXT NOT NULL);
        SQL);
    // The first time: what the visits still kept say.
    if (inbox_meta($db, 'pages') === '') {
        $db->exec('BEGIN IMMEDIATE');
        if (inbox_meta($db, 'pages') === '') {
            foreach (inbox_query($db, 'SELECT page, count(*) AS n FROM visits GROUP BY page')->fetchAll() as $r) count_page($a, $db, $r['page'], (int) $r['n']);
            inbox_set($db, ['pages' => 1]);
        }
        $db->exec('COMMIT');
    }
    return $a->visits = $db;
}

/**
 * Adds $n to 访问量 of a page: only of one the site has, so a robot that makes up paths cannot fill the table. The
 * addresses of the site are lower case (SLUG, LANG_CODE); a host may answer others as well.
 */
function count_page(Admin $a, PDO $db, string $page, int $n = 1): void
{
    $page = strtolower($page);
    if (!preg_match('#^/(?:[a-z0-9-]+/)*\z#', $page) || !is_file("{$a->paths['out']}{$page}index.html")) return;
    inbox_query($db, 'INSERT OR IGNORE INTO pages (page, views) VALUES (?, 0)', [$page]);
    inbox_query($db, 'UPDATE pages SET views = views + ? WHERE page = ?', [$n, $page]);
}

/** 访问量 of the pages at $routes ([key => route]), all languages together: [key => views]. */
function page_views(Admin $a, array $routes): array
{
    $langs = array_column($a->languages(), 'code');
    $default = $a->defaultLang();
    $of = []; // address => key
    foreach ($routes as $key => $route) foreach ($langs as $l) $of[page_url($l, $route, $default)] = $key;
    $out = array_fill_keys(array_keys($routes), 0);
    foreach (array_chunk(array_keys($of), 500) as $pages) {
        $in = implode(', ', array_fill(0, count($pages), '?'));
        foreach (inbox_query(visits($a), "SELECT page, views FROM pages WHERE page IN ($in)", $pages)->fetchAll() as $r) $out[$of[$r['page']]] += (int) $r['views'];
    }
    return $out;
}

/**
 * Who counts as one visitor, and toward one limit: an IPv4 address, or the /64 of an IPv6 one, which a line or a host
 * has whole. Else each address of it would be a visitor of its own, and a robot could change them without end.
 */
function visitor_ip(string $ip): string
{
    $b = Admin::ipBinary($ip);
    if ($b === null) return $ip;
    return strlen($b) === 16 ? inet_ntop(substr($b, 0, 8) . str_repeat("\0", 8)) . '/64' : (string) inet_ntop($b);
}

/**
 * Keeps a visit a page of the site reported: $body as {visit:code} sends it, {"p": the path of the page, "r": the
 * address the visitor came from, only when it is another site}. Returns whether it counted: not from a robot, a path,
 * and under VISIT_LIMITS.
 */
function visit_receive(Admin $a, string $body, string $ip, string $agent): bool
{
    if ($agent === '' || preg_match(VISIT_BOTS, $agent) || strlen($body) > VISIT_MAX_BYTES) return false;
    $v = json_decode($body, true, 2);
    $page = is_array($v) && is_string($v['p'] ?? null) ? $v['p'] : '';
    // A browser sends location.pathname with all but plain ASCII %-encoded: printable ASCII but " ' < > \ only.
    if (!preg_match('/^\/[\x21\x23-\x26\x28-\x3b\x3d\x3f-\x5b\x5d-\x7e]{0,199}\z/', $page)) return false;
    $source = is_string($v['r'] ?? null) ? strtolower((string) parse_url($v['r'], PHP_URL_HOST)) : '';
    if (!preg_match('/^[a-z0-9.-]{1,100}$/', $source)) $source = '';
    $db = visits($a);
    $day = date('Y-m-d', $a->now());
    $db->exec('BEGIN IMMEDIATE');
    try {
        $seen = (int) inbox_query($db, 'SELECT count(*) FROM visits WHERE day = ? AND ip = ?', [$day, $ip])->fetchColumn();
        $views = (int) inbox_query($db, 'SELECT views FROM days WHERE day = ?', [$day])->fetchColumn();
        $counted = $seen < VISIT_LIMITS['ip_day'] && $views < VISIT_LIMITS['day'];
        if ($counted) {
            inbox_query($db, 'INSERT INTO visits (day, ip, page, source, device, created) VALUES (?, ?, ?, ?, ?, ?)', [$day, $ip, $page, $source, agent_label($agent), $a->now()]);
            count_page($a, $db, $page);
            inbox_query($db, 'INSERT OR IGNORE INTO days (day, visitors, views) VALUES (?, 0, 0)', [$day]);
            inbox_query($db, 'UPDATE days SET visitors = visitors + ?, views = views + 1 WHERE day = ?', [$seen ? 0 : 1, $day]);
        }
        // Once a day the visits older than VISIT_KEEP_DAYS go; the totals of their days stay.
        if (inbox_meta($db, 'pruned') !== $day) {
            inbox_query($db, 'DELETE FROM visits WHERE day < ?', [date('Y-m-d', strtotime("$day -" . VISIT_KEEP_DAYS . ' days'))]);
            inbox_set($db, ['pruned' => $day]);
        }
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
    return $counted;
}

/**
 * mili/public/visit.php: a page of the site reports a visit (POST, sent by {visit:code}); GET only says the address
 * works. A page of the site may be on another host (from_site_page()), no cookie goes with it, and nothing comes back
 * but the status.
 */
function visit_endpoint(Admin $a, Request $req, string $body): Response
{
    $headers = ['Access-Control-Allow-Origin' => '*', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer'];
    if (in_array($req->method, ['GET', 'HEAD'], true)) {
        return new Response(200, preg_match('/^[0-9a-f]{32}\z/', $req->get('tls')) ? https_answer($a, $req, $req->get('tls')) : "ok\n", ['Content-Type' => 'text/plain; charset=UTF-8'] + $headers);
    }
    if ($req->method !== 'POST') return new Response(405, '', ['Allow' => 'GET, POST'] + $headers);
    if (!from_site_page($a, $req)) return new Response(403, '', $headers);
    visit_receive($a, $body, visitor_ip($req->ip), $req->agent);
    return new Response(204, '', $headers);
}

/** 今日、昨日、本月、全部: the visitors (an IP on a day) and the pages they opened. */
function visit_totals(Admin $a): array
{
    $db = visits($a);
    $today = date('Y-m-d', $a->now());
    $sum = fn (string $where, array $args) => array_map('intval', inbox_query($db, "SELECT coalesce(sum(visitors), 0) AS visitors, coalesce(sum(views), 0) AS views FROM days WHERE $where", $args)->fetch());
    return [
        'today' => $sum('day = ?', [$today]),
        'yesterday' => $sum('day = ?', [date('Y-m-d', strtotime("$today -1 day"))]),
        'month' => $sum('day >= ?', [substr($today, 0, 8) . '01']),
        'total' => $sum('1 = 1', []),
    ];
}

/**
 * The visitors, newest first: each IP of a day with the pages it opened, the last one and when, the site it came from
 * (null: none) and its device.
 */
function visit_people(PDO $db, string $where, array $args, int $limit, int $offset = 0): array
{
    return inbox_query($db, "SELECT day, ip, count(*) AS views, max(created) AS last,
        (SELECT page FROM visits w WHERE w.day = v.day AND w.ip = v.ip ORDER BY w.id DESC LIMIT 1) AS page,
        (SELECT source FROM visits w WHERE w.day = v.day AND w.ip = v.ip AND w.source != '' ORDER BY w.id LIMIT 1) AS source,
        (SELECT device FROM visits w WHERE w.day = v.day AND w.ip = v.ip ORDER BY w.id DESC LIMIT 1) AS device
        FROM visits v WHERE $where GROUP BY day, ip ORDER BY last DESC LIMIT $limit OFFSET $offset", $args)->fetchAll();
}

/** The sites visitors came from since $day, by how many visitors each sent. */
function visit_sources(PDO $db, string $day, int $limit): array
{
    return inbox_query($db, "SELECT source, count(DISTINCT day || ' ' || ip) AS visitors FROM visits WHERE day >= ? AND source != ''
        GROUP BY source ORDER BY visitors DESC, source LIMIT $limit", [$day])->fetchAll();
}

// ---- 配置 › 统计 ----

/** 访客统计 on (unless turned off) and 统计地址 (empty: the site's own /visit.php), settings of the site. */
function stats_settings(Admin $a): array
{
    return ['on' => (string) $a->value("SELECT value FROM settings WHERE key = 'statsOff'") !== '1',
        'url' => (string) $a->value("SELECT value FROM settings WHERE key = 'statsUrl'")];
}

/** The totals, the last 30 days, where the visitors came from, the pages they opened and each visitor; the settings. */
function page_stats(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    $db = visits($a);
    $today = date('Y-m-d', $a->now());
    $since = date('Y-m-d', strtotime("$today -29 days"));
    $days = array_column(inbox_query($db, 'SELECT * FROM days WHERE day >= ?', [$since])->fetchAll(), null, 'day');
    $chart = [];
    for ($d = $today; $d >= $since; $d = date('Y-m-d', strtotime("$d -1 day"))) {
        $chart[] = ['day' => $d, 'visitors' => (int) ($days[$d]['visitors'] ?? 0), 'views' => (int) ($days[$d]['views'] ?? 0)];
    }
    $pager = pager($req, (int) inbox_query($db, 'SELECT count(*) FROM (SELECT 1 FROM visits GROUP BY day, ip)')->fetchColumn(), VISIT_PAGE);
    return $a->view('stats', [
        'totals' => visit_totals($a),
        'chart' => $chart,
        'top' => max(1, ...array_column($chart, 'views')),
        'sources' => visit_sources($db, $since, 20),
        'pages' => inbox_query($db, "SELECT page, count(*) AS views, count(DISTINCT day || ' ' || ip) AS visitors FROM visits WHERE day >= ?
            GROUP BY page ORDER BY views DESC, page LIMIT 20", [$since])->fetchAll(),
        'people' => visit_people($db, '1 = 1', [], VISIT_PAGE, $pager['offset']),
        'pager' => $pager,
        'form' => $form ?? stats_settings($a),
        'errors' => $errors,
        'keep' => VISIT_KEEP_DAYS,
    ], $errors ? 422 : 200);
}

/** Saves 访客统计 and 统计地址, settings of the site: {visit:code} reports there, so the site is built again. */
function do_stats_config(Admin $a, Request $req): Response
{
    $form = ['on' => $req->input('on') === '1', 'url' => one_line($req->input('url'))];
    $url = $form['url'];
    if ($url !== '' && (strlen($url) > 300 || !preg_match(INBOX_URL, $url))) {
        return page_stats($a, $req, $form, ['url' => '请填写 http:// 或 https:// 开头的网址，例如 ' . (inbox_url_hint($req, 'visit.php') ?: 'http://form.example.com/visit.php')]);
    }
    $was = stats_settings($a);
    if ($form['on'] !== $was['on']) {
        $a->change($form['on'] ? '打开了访客统计' : '关闭了访客统计', fn () => $form['on']
            ? $a->run("DELETE FROM settings WHERE key = 'statsOff'")
            : $a->setSetting('statsOff', '1'));
    }
    if ($url !== $was['url']) {
        $a->change($url === '' ? '清空了访客统计的地址' : "访客统计的地址改为 $url", fn () => $url === ''
            ? $a->run("DELETE FROM settings WHERE key = 'statsUrl'")
            : $a->setSetting('statsUrl', $url));
    }
    $a->flash('ok', match (true) {
        !$form['on'] => '访客统计已经关闭，网站不再报告访问。',
        $url === '' => '访客统计已经打开，网站的每个页面都向网站自己的 /visit.php 报告访问。',
        default => '统计地址已经保存，网站的每个页面都会向它报告访问。',
    });
    return Response::redirect('?r=stats');
}
