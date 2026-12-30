<?php
// The dashboard, the one-click build and the photos shown inside the admin.
declare(strict_types=1);

function page_home(Admin $a, Request $req): Response
{
    $last = json_decode($a->state('last_build') ?: 'null', true);
    return $a->view('home', [
        'last' => $last,
        'auto_build' => $a->config('basic')['auto_build'],
        'problems' => check_site(load_site($a->db)),
        'logins' => $a->all("SELECT * FROM logs WHERE type IN ('login_ok', 'login_failed', 'login_blocked') ORDER BY id DESC LIMIT 10"),
        'changes' => $a->all("SELECT * FROM logs WHERE type IN ('change', 'build') ORDER BY id DESC LIMIT 10"),
        'failed_checks' => count(array_filter(environment_checks($a), fn ($c) => !$c[1])),
        'http_online' => !$req->https && PHP_SAPI !== 'cli-server', // PHP's own server opens the admin on this computer only; 127.0.0.1 on a host may be a proxy
        'ip_list' => ($a->config['allowed_ips'] ?? []) || $a->config('security')['allow_ips'] !== '',
        'checkable' => exposure_checkable(),
        'db_default' => basename($a->paths['db']) === 'site.sqlite', // asks for 随机改名 (do_config_db)
        'initial_password' => (bool) $a->user['must_change_password'],
        // online only: on this computer nobody else can look for the sign-in page
        'folder_default' => PHP_SAPI !== 'cli-server' && in_array(strtolower(admin_folder($a)), WEAK_FOLDERS, true),
        'exposure' => json_decode($a->state('exposure_check') ?: 'null', true),
        // 访客统计: the totals for every role; who the visitors were only for one that may open 配置 › 统计.
        'visits' => visit_totals($a),
        'visits_on' => stats_settings($a)['on'],
        'visitors' => $a->may('config') ? visit_people(visits($a), 'day = ?', [date('Y-m-d', $a->now())], 10) : [],
        'sources' => $a->may('config') ? visit_sources(visits($a), date('Y-m-d', strtotime('-29 days', $a->now())), 8) : [],
    ]);
}

/** What the server must offer, as [label, ok, value]; the plan's chapter 13. */
function environment_checks(Admin $a): array
{
    $bytes = function (string $v): int {
        $n = (int) $v;
        return match (strtolower(substr(trim($v), -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
    };
    $sqlite = (string) $a->value('SELECT sqlite_version()');
    $checks = [
        ['PHP 版本（8.2 或更新）', PHP_VERSION_ID >= 80200, PHP_VERSION],
        ['SQLite 版本（3.7.17 或更新）', version_compare($sqlite, SQLITE_MIN, '>='), $sqlite],
    ];
    foreach (['pdo_sqlite', 'gd', 'fileinfo', 'mbstring', 'zip'] as $ext) $checks[] = ["扩展 $ext", extension_loaded($ext), extension_loaded($ext) ? '有' : '没有'];
    $webp = function_exists('imagewebp') && (imagetypes() & IMG_WEBP);
    $checks[] = ['GD 能写 WebP', $webp, $webp ? '能' : '不能，图片会存成 JPG'];
    foreach (['mili/data' => dirname($a->paths['db']), 'upload/media' => $a->paths['media'], 'html' => $a->paths['out']] as $label => $dir) {
        $ok = is_dir($dir) ? is_writable($dir) : is_writable(dirname($dir));
        $checks[] = ["$label 可写", $ok, $ok ? '可写' : '不可写'];
    }
    $upload = ini_get('upload_max_filesize');
    $post = ini_get('post_max_size');
    $memory = ini_get('memory_limit');
    $checks[] = ['单个上传文件（建议 10M 以上）', $bytes($upload) >= 10 << 20, $upload];
    $checks[] = ['一次提交的大小（post_max_size）', $bytes($post) >= $bytes($upload), $post];
    $checks[] = ['内存（建议 128M 以上）', $memory === '-1' || $bytes($memory) >= 128 << 20, $memory];
    // ASVS 7.2.3: a session ID must carry at least 128 random bits (PHP's default: 32 characters × 4 bits).
    $length = ini_get('session.sid_length'); // deprecated in PHP 8.4; once removed, PHP always uses its default
    $bits = $length === false ? 128 : (int) $length * (int) ini_get('session.sid_bits_per_character');
    $checks[] = ['登录会话 ID 的随机性（至少 128 位）', $bits >= 128, "$bits 位"];
    return $checks;
}

/** Files no URL may download (plan 11.1), from the project root: the database (by its name), the settings, the program. */
function private_files(Admin $a): array
{
    return ['mili/data/' . basename($a->paths['db']), 'mili/config.php', 'mili/app/bootstrap.php'];
}

/** A file every page needs, from the project root: the rules of the server must let it through (PUBLISHABLE); the icon, as every theme has it. */
function shown_file(Admin $a): string
{
    return "template/{$a->theme()}/assets/img/favicon.ico";
}

/** The self-check cannot run on PHP's own server (mili/启动后台.bat): it answers one request at a time, never its own. */
function exposure_checkable(): bool
{
    return PHP_SAPI !== 'cli-server';
}

/**
 * Asks the web server, as any visitor could, for private_files(), and for shown_file() while the site is open: at the
 * admin's address (assuming its folders match the URL path: the project folder holds the admin's folder, so with the
 * admin at the root of its domain the project is outside the web root and nothing is asked there), and at the site's
 * address unless that is the example.
 * Returns [url, result, note] rows. result: 'ok' (refused, missing, or not the file; the one of shown_file() came back),
 * 'exposed' (a private file came back), 'blocked' (that of shown_file() did not: the rules are those of an older version,
 * and the pages have no styles), 'unknown' (no answer or a redirect: open the URL in a browser).
 */
function exposure_check(Admin $a, Request $req): array
{
    $root = dirname($a->paths['db'], 3);
    $urls = [];
    $shown = shown_file($a);
    $files = [...private_files($a), ...(site_is_closed($a->db) ? [] : [$shown])]; // closed: every address is the closed page
    if (preg_match('/^[\w.-]+(:\d+)?\z/', $req->host)) {
        $dir = array_values(array_filter(explode('/', str_replace('\\', '/', dirname($req->script))), 'strlen')); // e.g. [admin]
        $depth = count($dir) - 1; // how far the project root is below the web root; negative: above it
        if ($depth >= 0) foreach ($files as $file) {
            $urls[($req->https ? 'https' : 'http') . "://$req->host/" . implode('/', [...array_slice($dir, 0, $depth), $file])] = $file;
        }
    }
    $site = rtrim((string) $a->value("SELECT value FROM settings WHERE key = 'siteUrl'"), '/');
    if (preg_match('#^https?://[\w.-]+(:\d+)?\z#', $site) && !preg_match(PLACEHOLDER_SITE, $site)) foreach ($files as $file) $urls["$site/$file"] = $file;

    $rows = $silent = []; // $silent: the addresses that gave no answer, not waited for again with each file
    foreach ($urls as $url => $file) {
        $at = substr($url, 0, -strlen($file));
        $head = (string) @file_get_contents("$root/$file", false, null, 0, 64); // '' for a missing file: nothing to expose
        $answer = isset($silent[$at]) ? null : ($a->fetch ?? http_peek(...))($url, (string) ($_SERVER['SERVER_ADDR'] ?? $_SERVER['LOCAL_ADDR'] ?? '')); // LOCAL_ADDR: IIS
        if ($answer === null) $silent[$at] = true;
        [$result, $note] = match (true) {
            $answer === null => ['unknown', '没有回应'],
            $answer[0] >= 300 && $answer[0] < 400 => ['unknown', "跳转（{$answer[0]}）"],
            $file === $shown => $answer[0] < 300 && $head !== '' && str_starts_with($answer[1], $head) ? ['ok', (string) $answer[0]] : ['blocked', "应该能打开（{$answer[0]}）"],
            $answer[0] < 300 && $head !== '' && str_starts_with($answer[1], $head) => ['exposed', '能下载到文件内容'],
            default => ['ok', (string) $answer[0]],
        };
        $rows[] = [$url, $result, $note];
    }
    return $rows;
}

/** [status, start of the body] of a GET, or null when nothing answers within 3 seconds. $self: see http_request(). */
function http_peek(string $url, string $self = ''): ?array
{
    return http_request($url, "GET %s HTTP/1.0\r\nRange: bytes=0-1023\r\n", '', 3, $self);
}

/** [status, start of the body] of a POST of plain text, or null when nothing answers within 5 seconds. */
function http_post(string $url, string $text): ?array
{
    return http_request($url, "POST %s HTTP/1.0\r\nContent-Type: text/plain\r\nContent-Length: " . strlen($text) . "\r\n", $text, 5);
}

/**
 * One HTTP/1.0 request (never chunked): $head is its first lines, %s the path and query of $url. Only to a public
 * address, or to $self (this server's, SERVER_ADDR): never into the network around the server, whatever a Host header
 * or a setting names. It connects to the address it checked, so the name cannot point elsewhere in between.
 */
function http_request(string $url, string $head, string $body, int $wait, string $self = ''): ?array
{
    $u = parse_url($url);
    $tls = ($u['scheme'] ?? '') === 'https';
    $name = trim((string) ($u['host'] ?? ''), '[]');
    $ip = filter_var($name, FILTER_VALIDATE_IP) ? $name : gethostbyname($name);
    if (!filter_var($ip, FILTER_VALIDATE_IP) || $ip !== $self && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) return null;
    $h = @stream_socket_client(($tls ? 'ssl://' : 'tcp://') . (str_contains($ip, ':') ? "[$ip]" : $ip) . ':' . ($u['port'] ?? ($tls ? 443 : 80)),
        $errno, $error, $wait, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['peer_name' => $name]]));
    if (!$h) return null;
    stream_set_timeout($h, $wait);
    $host = $u['host'] . (isset($u['port']) ? ":{$u['port']}" : '');
    fwrite($h, sprintf($head, ($u['path'] ?? '/') . (isset($u['query']) ? "?{$u['query']}" : '')) . "Host: $host\r\nConnection: close\r\n\r\n$body");
    $data = '';
    while (strlen($data) < 65536 && !feof($h) && ($chunk = fread($h, 8192)) !== false && $chunk !== '') $data .= $chunk;
    fclose($h);
    if (!preg_match('#^HTTP/\d\.\d (\d{3})#', $data, $m)) return null;
    $body = strpos($data, "\r\n\r\n");
    return [(int) $m[1], $body === false ? '' : substr($data, $body + 4)];
}

function do_exposure_check(Admin $a, Request $req): Response
{
    if (!exposure_checkable()) return Response::redirect(wizard_back($req));
    $found = array_column(exposure_save($a, $req), 1);
    if (in_array('exposed', $found, true)) $a->flash('error', '有文件能用网址直接下载，见下面的网址检查。');
    if (in_array('blocked', $found, true)) $a->flash('error', '网页的图片和样式打不开：主机上的伪静态规则是旧的。Nginx 重新粘贴 mili/nginx.conf，Apache 重新上传根目录和 template、upload 里的 .htaccess，Windows 主机重新上传这几处的 web.config。域名绑定在 html 文件夹上的，在「站点信息」把「HTML 目录」改成「生成全量网站」，再生成一次。');
    if (!array_intersect(['exposed', 'blocked'], $found)) $a->flash('ok', '网址检查完成。');
    return Response::redirect(wizard_back($req));
}

/** Runs exposure_check() and keeps its rows for the dashboard and 安全向导. */
function exposure_save(Admin $a, Request $req): array
{
    $rows = exposure_check($a, $req);
    $a->setState('exposure_check', json_encode(['time' => $a->time(), 'rows' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $rows;
}

function do_build(Admin $a, Request $req): Response
{
    $ok = run_build($a)['ok'];
    $a->flash($ok ? 'ok' : 'error', $ok ? (site_is_closed($a->db) ? '生成完成。网站现在是关闭的，在「站点 › 站点信息」里开启以后，访客才能看到。' : '生成完成，网站已经更新。') : '生成失败，网站保持原样没有改动。原因见下面的报告。');
    return Response::redirect('?r=home');
}

/** What a failed build after a save tells whoever saved, once the owner's mailbox knows too. */
function build_failed(Admin $a, string $error): string
{
    notify($a, 'on_build', '网站自动生成失败', "保存以后自动生成网站失败，网站还是原来的样子。\n账号：" . ($a->user['username'] ?? '') . "\n原因：$error");
    return '已经保存，但网站没有更新：' . rtrim((string) strtok($error, "\n"), '：:') . '。原因见仪表盘。';
}

// ---- The site updated apart from the page: after a switch in a list the page goes on at once ----

/**
 * How far the site is behind what was saved: building; done; failed, with the reason; or waiting, for the button 生成全站
 * or, when a save goes online by itself (auto, 基础配置), for a build. built: the time of the last one. The state "building"
 * holds since when, and which build it is.
 */
function publish_state(Admin $a): array
{
    $last = json_decode($a->state('last_build'), true) ?: [];
    $is = ['auto' => (bool) $a->config('basic')['auto_build'], 'built' => (string) ($last['time'] ?? '')];
    $age = $a->now() - (int) $a->state('building');
    // One of a process that died: after a few seconds it no longer holds the lock of the build.
    if ($age < 5 || $age < 600 && build_running($a->paths)) return ['state' => 'building'] + $is;
    if (!$a->unpublished()) return ['state' => 'done'] + $is;
    if ($last['ok'] ?? true) return ['state' => 'waiting'] + $is;
    $why = '网站没有更新：' . rtrim((string) strtok((string) ($last['error'] ?? ''), "\n"), '：:') . '。原因见仪表盘。';
    return ['state' => 'failed', 'error' => Translator::for($a->uiLang())->message($why)] + $is;
}

function page_publish(Admin $a, Request $req): Response
{
    return Response::json(publish_state($a));
}

/**
 * Has the site updated behind the page: the button 生成全站 (all), or a save that goes online by itself. On this computer
 * PHP's own server does one thing at a time, so a process of its own does it; on a host this request does, once its
 * session is free for the other pages (Response::$work). here: the process did not come to it.
 */
function do_publish(Admin $a, Request $req): Response
{
    $is = publish_state($a);
    $all = $req->input('all') !== '';
    if (!$all && (!$a->unpublished() || !$is['auto'])) return Response::json($is);
    $stamp = $a->now() . ':' . bin2hex(random_bytes(4));
    $a->setState('building', $stamp);
    $res = Response::json(['state' => 'building'] + $is);
    if ($req->input('here') === '' && publish_process($a, $stamp, $all)) return $res;
    $res->work = fn (): string => Response::json(publish_now($a, $stamp, $all))->body;
    return $res;
}

/** Builds the site, or without $all only what is not published yet; the state after it. $stamp: the state "building" of this build, unless a later one began. */
function publish_now(Admin $a, string $stamp, bool $all): array
{
    try {
        if ($all) {
            run_build($a, true, true);
        } elseif ($a->unpublished()) {
            $r = run_build($a, true);
            if (!$r['ok']) build_failed($a, $r['error']);
        }
    } finally {
        if ($a->state('building') === $stamp) $a->setState('building', '');
    }
    return publish_state($a);
}

/** On PHP's own server, a process of its own builds the site (mili/local.php). False on a host, or when it cannot. */
function publish_process(Admin $a, string $stamp, bool $all): bool
{
    $file = dirname(__DIR__, 2) . '/local.php';
    return PHP_SAPI === 'cli-server' && is_file($file) && (require $file)($stamp, $all, (int) ($a->user['id'] ?? 0));
}

/**
 * Builds the site and keeps the report for the dashboard. $auto: the build after a save, which waits for a build
 * already running, and is logged only when it fails (the save itself is in the log), unless $log.
 */
function run_build(Admin $a, bool $auto = false, ?bool $log = null): array
{
    $log ??= !$auto;
    $version = $a->state('content_version') ?: '0';
    $start = microtime(true);
    @set_time_limit(300);
    try {
        $r = build_site($a->db, $a->paths, $auto);
        $report = ['ok' => true, 'pages' => count($r['pages']), 'written' => $r['written'], 'deleted' => $r['deleted'], 'warnings' => $r['warnings']];
        $a->setState('published_version', $version);
        if (!filecheck_base($a)) filecheck_accept($a, ''); // the files the 文件变动检查 compares with, until the owner confirms others
        if ($log) $a->log('build', "生成全站：{$report['pages']} 个页面，写入 {$r['written']} 个文件，删除 {$r['deleted']} 个文件");
    } catch (Throwable $e) {
        if (!$e instanceof RuntimeException) $a->logError($e);
        $report = ['ok' => false, 'error' => $e->getMessage()];
        $a->log('build', '生成失败：' . strtok($e->getMessage(), "\n"));
    }
    $report += ['time' => $a->time(), 'seconds' => round(microtime(true) - $start, 1)];
    $a->setState('last_build', json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    if ($report['ok'] && !$r['closed']) baidu_push($a, array_values(array_intersect($r['added'], $r['pages']))); // none of a closed site
    return $report;
}

/**
 * 百度主动推送 (基础配置): the pages a build published for the first time go to Baidu's API, which then indexes them
 * sooner. Only from the admin opened at the site's own address: on this computer the pages are not online yet. Logged.
 */
function baidu_push(Admin $a, array $added): void
{
    $api = $a->config('basic')['baidu_push'];
    $base = rtrim((string) $a->value("SELECT value FROM settings WHERE key = 'siteUrl'"), '/');
    $host = strtolower((string) parse_url($base, PHP_URL_HOST));
    if ($api === '' || $host === '' || $host !== strtolower((string) preg_replace('/:\d+\z/', '', $a->req->host))) return;
    $urls = [];
    foreach ($added as $rel) if (preg_match('~(^|/)index\.html\z~', $rel)) $urls[] = $base . '/' . substr($rel, 0, -strlen('index.html'));
    if (!$urls) return;
    $urls = array_slice($urls, 0, 2000); // the most one push takes
    $answer = ($a->post ?? http_post(...))($api, implode("\n", $urls));
    $r = json_decode($answer[1] ?? '', true);
    $a->log('build', match (true) {
        isset($r['success']) => '百度推送：提交 ' . count($urls) . " 个网址，收下 " . (int) $r['success'] . ' 个，今天还能推送 ' . (int) ($r['remain'] ?? 0) . ' 个',
        isset($r['message']) && is_string($r['message']) => '百度推送失败：' . mb_substr($r['message'], 0, 200),
        default => '百度推送失败：' . ($answer === null ? '百度没有回应' : "HTTP {$answer[0]}"),
    });
}

/** A photo from upload/media, by its id or, in the editor, by its file, for the admin's pages; only files listed in the media table. */
function get_media(Admin $a, Request $req): Response
{
    $m = $req->get('file') !== '' ? $a->one('SELECT file FROM media WHERE file = ?', [$req->get('file')]) : $a->one('SELECT file FROM media WHERE id = ?', [$req->int('id')]);
    $file = $m ? "{$a->paths['media']}/{$m['file']}" : '';
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    // An attachment (a label of the type 附件) is saved, never opened in the admin's own pages.
    if ($m && isset(ATTACHMENT_TYPES[$ext]) && is_file($file)) {
        return new Response(200, '', ['Content-Type' => 'application/octet-stream', 'Content-Disposition' => 'attachment; filename="' . basename($file) . '"',
            'Cache-Control' => 'private, max-age=86400'], $file);
    }
    $type = ['webp' => 'image/webp', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'][$ext] ?? null;
    if (!$m || !$type || !is_file($file)) return $a->error(404, '没有这张图片。');
    return new Response(200, '', ['Content-Type' => $type, 'Cache-Control' => 'private, max-age=86400'], $file); // a file never changes: a new upload gets a new name
}

// 系统日志: the kinds it filters by, and the kind each type of log row is listed under.
const LOG_KINDS = ['login' => '登录', 'change' => '修改', 'build' => '生成', 'backup' => '备份', 'user' => '账号', 'config' => '配置', 'mail' => '邮件'];
const LOG_TYPES = [
    'login_ok' => 'login', 'login_failed' => 'login', 'login_blocked' => 'login', 'logout' => 'login',
    'change' => 'change', 'build' => 'build', 'backup' => 'backup', 'setup' => 'user', 'password' => 'user', 'user' => 'user',
    'config' => 'config', 'mail' => 'mail',
];
const LOG_PAGE = 50; // rows per page

function page_logs(Admin $a, Request $req): Response
{
    $kind = array_key_exists($req->get('kind'), LOG_KINDS) ? $req->get('kind') : '';
    $q = mb_substr(one_line($req->get('q')), 0, 100);
    $where = ['1 = 1'];
    $args = [];
    if ($kind !== '') {
        $types = array_keys(LOG_TYPES, $kind, true);
        $where[] = 'type IN (' . implode(', ', array_fill(0, count($types), '?')) . ')';
        array_push($args, ...$types);
    }
    if ($q !== '') {
        $where[] = "(username LIKE ? ESCAPE '\\' OR ip LIKE ? ESCAPE '\\' OR message LIKE ? ESCAPE '\\')";
        $like = '%' . addcslashes($q, '%_\\') . '%';
        array_push($args, $like, $like, $like);
    }
    $from = ' FROM logs WHERE ' . implode(' AND ', $where);
    $total = (int) $a->value("SELECT count(*)$from", $args);
    $pager = pager($req, $total, LOG_PAGE);
    $rows = $a->all("SELECT *$from ORDER BY id DESC LIMIT " . LOG_PAGE . " OFFSET {$pager['offset']}", $args);
    foreach ($rows as &$r) {
        $r['kind'] = LOG_KINDS[LOG_TYPES[$r['type']] ?? ''] ?? $r['type'];
        $r['device'] = agent_label($r['agent']);
    }
    return $a->view('logs', ['rows' => $rows, 'kinds' => LOG_KINDS, 'kind' => $kind, 'q' => $q, 'pager' => $pager]);
}

/** "Chrome · Windows" from a User-Agent, '' when it names nothing known: enough to notice a strange device, not exact. */
function agent_label(string $agent): string
{
    $browser = match (true) {
        str_contains($agent, 'MicroMessenger/') => '微信',
        str_contains($agent, 'Edg/') || str_contains($agent, 'EdgiOS/') => 'Edge',
        str_contains($agent, 'OPR/') => 'Opera',
        str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS/') => 'Firefox',
        str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS/') => 'Chrome',
        str_contains($agent, 'Safari/') => 'Safari',
        default => '',
    };
    $system = match (true) {
        str_contains($agent, 'Windows') => 'Windows',
        str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
        str_contains($agent, 'Android') => 'Android',
        str_contains($agent, 'Mac OS X') => 'macOS',
        str_contains($agent, 'Linux') => 'Linux',
        default => '',
    };
    return implode(' · ', array_filter([$browser, $system]));
}

/** 服务器信息: what runs the admin, how much it stores, and the checks the dashboard warns about. */
function page_server(Admin $a, Request $req): Response
{
    $mb = fn (int|float $bytes) => match (true) {
        $bytes < 1048576 => ceil($bytes / 1024) . ' KB',
        $bytes < 1073741824 => number_format($bytes / 1048576, 1) . ' MB',
        default => number_format($bytes / 1073741824, 1) . ' GB',
    };
    $folder = function (string $dir) use ($mb): string {
        $files = list_files($dir);
        return count($files) . ' 个文件，' . $mb(array_sum(array_map(fn ($f) => filesize("$dir/$f"), $files)));
    };
    $free = function_exists('disk_free_space') ? @disk_free_space(dirname($a->paths['db'])) : false;
    $gd = function_exists('gd_info') ? gd_info() : [];
    $formats = array_keys(array_filter(['JPEG' => $gd['JPEG Support'] ?? false, 'PNG' => $gd['PNG Support'] ?? false, 'WebP' => $gd['WebP Support'] ?? false]));
    $seconds = (int) ini_get('max_execution_time');
    $extensions = get_loaded_extensions();
    natcasesort($extensions);
    $rows = [
        ['程序', 'MILICMS 网站后台，数据库结构第 ' . $a->value('PRAGMA user_version') . ' 版'],
        ['PHP', PHP_VERSION . '（' . PHP_SAPI . '）'],
        ['操作系统', PHP_OS_FAMILY . (function_exists('php_uname') ? ' ' . php_uname('r') : '')],
        ['网页服务器', (string) ($_SERVER['SERVER_SOFTWARE'] ?? '') ?: '没有报告'],
        ['后台地址', $req->host],
        ['服务器时间', date('Y-m-d H:i:s') . '（' . date_default_timezone_get() . '）'],
        ['数据库', 'SQLite ' . $a->value('SELECT sqlite_version()') . '，' . $mb((int) filesize($a->paths['db']))],
        ['图片', $folder($a->paths['media'])],
        ['生成的网站', $folder($a->paths['out'])],
        ['磁盘剩余空间', $free === false ? '主机不提供' : $mb($free)],
        ['上传限制', '单个文件 ' . ini_get('upload_max_filesize') . '，一次提交 ' . ini_get('post_max_size') . '，一次最多 ' . ini_get('max_file_uploads') . ' 个文件'],
        ['程序加速', filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOL) ? 'OPcache 已开启' : 'OPcache 没有开启。在主机面板的 PHP 设置里打开它，后台打开得更快'],
        ['内存和时间', '内存上限 ' . ini_get('memory_limit') . '，运行时间上限 ' . ($seconds ? "$seconds 秒" : '不限')],
        ['GD 图片库', $gd ? ($gd['GD Version'] ?? '') . '：' . implode('、', $formats) : '没有'],
        ['已加载的扩展', implode(', ', $extensions)],
    ];
    return $a->view('server', ['rows' => $rows, 'checks' => environment_checks($a)]);
}

/** CMS 介绍: what MILICMS is, why its author made it, and its license: the file LICENSE.txt beside mili/, which may be missing on a host. */
function page_about(Admin $a, Request $req): Response
{
    return $a->view('about', ['version' => milicms_version(), 'license' => (string) @file_get_contents(dirname(__DIR__, 3) . '/LICENSE.txt')]);
}

// ---- 开发手册 ----

/**
 * 开发手册: the guide to the template tags, a page of its own (the icon at the top right opens it in a new tab), and
 * with format=md the same as Markdown, to hand to an AI. The reference is help.php, written in both languages of the
 * admin; after it, the names this site's own data gives a template: its labels, settings, sections, models and
 * fields, slides, links and forms.
 */
function page_help(Admin $a, Request $req): Response
{
    $ui = $a->uiLang();
    $site = help_site($a);
    if ($req->get('format') === 'md') {
        // plain text, so that every browser shows it to copy or save
        return new Response(200, help_markdown($ui, $site), ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
    $sections = array_map(fn (array $s) => ['intro' => help_markup($s['intro']),
        'items' => array_map(fn (array $i) => ['text' => help_markup($i['text'])] + $i, $s['items'])] + $s, help_sections($ui));
    return $a->view('help', $site + ['sections' => $sections, 'about' => array_map('help_markup', milicms_about($ui)), 'label_types' => LABEL_TYPES, 'field_types' => FIELD_TYPES,
        'lang_modes' => LANG_MODES, 'model_kinds' => MODEL_KINDS, 'sandbox' => ['tags' => SANDBOX_TAGS, 'filters' => SANDBOX_FILTERS, 'tests' => SANDBOX_TESTS]]);
}
