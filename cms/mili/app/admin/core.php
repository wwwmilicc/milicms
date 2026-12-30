<?php
// The admin's core: requests and responses, sign-in and sessions, the CSRF and Origin checks every POST passes
// before any page code runs, and what the pages share (views, messages, the change log, sort order, photos).
declare(strict_types=1);

use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/** A message for the person using the admin, such as why an upload was refused. */
final class UserError extends RuntimeException {}

final class Request
{
    /**
     * $files: field name => list of uploads, each ['name', 'tmp_name', 'error', 'size'], for name="x" and name="x[]"
     * alike; for name="x[key]" the upload is under its key.
     */
    public function __construct(
        public string $method = 'GET',
        public array $query = [],
        public array $post = [],
        public array $files = [],
        public string $ip = '127.0.0.1',
        public string $host = '127.0.0.1:8000',
        public bool $https = false,
        public ?string $origin = null,
        public int $length = 0, // Content-Length: PHP drops the whole body when it is above post_max_size
        public string $script = '/index.php', // the URL path of index.php, such as /admin/index.php
        public string $agent = '', // the User-Agent, printable ASCII only, at most 300 characters
        public bool $sameOrigin = false, // the browser, or a proxy in front, says the page is of this site: see fromThisSite()
        public bool $ahead = false, // the page is fetched before it is asked for (admin.js: by the browser itself, or to be kept ready)
        public string $named = '', // the browser's address as a CDN in front names it: see named()
        public string $device = '', // the token of a browser that has signed in before (session.php)
    ) {}

    public static function fromGlobals(): self
    {
        $files = [];
        foreach ($_FILES as $field => $f) {
            foreach ((array) $f['name'] as $i => $name) {
                if (is_array($name)) continue; // name="x[a][b]": not used by any form
                $one = fn (string $k) => is_array($f[$k]) ? $f[$k][$i] : $f[$k];
                $files[$field][$i] = ['name' => $name, 'tmp_name' => $one('tmp_name'), 'error' => $one('error'), 'size' => $one('size')];
            }
        }
        // A host or CDN may end https in front of PHP and say so in a header only. Whoever forges it changes his own answer.
        $https = !in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['', 'off'], true) || stripos((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''), 'https') === 0;
        // A proxy or CDN in front may pass another Host on than the browser's. No page of another site can send these two
        // headers: Sec- ones are the browser's own, and any other it may add only after asking this server, which never agrees.
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $passed = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? ''))[0]);
        $same = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin'
            || $passed !== '' && is_string($origin) && $origin !== 'null' && self::site($origin) === self::site($passed);
        return new self($_SERVER['REQUEST_METHOD'] ?? 'GET', $_GET, $_POST, $files, (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            (string) ($_SERVER['HTTP_HOST'] ?? ''), $https, $origin, (int) ($_SERVER['CONTENT_LENGTH'] ?? 0),
            (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'), substr((string) preg_replace('/[^\x20-\x7e]/', '', (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 300), $same,
            str_starts_with(strtolower((string) ($_SERVER['HTTP_SEC_PURPOSE'] ?? '')), 'prefetch') || isset($_SERVER['HTTP_X_AHEAD']), self::named($_SERVER),
            is_string($token = $_COOKIE[cookie_name('device', $https)] ?? '') && preg_match('/^[0-9a-f]{64}\z/', $token) ? $token : '');
    }

    /**
     * The browser's address as the proxy or CDN in front of the host names it; '' when it names none. Anyone can send such a
     * header, so it is never an IP to count, to list or to allow: it only keeps up a session begun with it (Admin::sameLine()).
     */
    public static function named(array $server): string
    {
        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP'] as $header) {
            $ip = trim(explode(',', (string) ($server[$header] ?? ''))[0]); // the browser first, then each proxy on the way
            $ip = (string) preg_replace('/^(\d+(?:\.\d+){3}):\d+\z/', '$1', $ip); // some add its port
            if (Admin::ipBinary($ip) !== null) return $ip;
        }
        return '';
    }

    /** The name and port of an address, without its scheme and that scheme's own port. */
    private static function site(string $s): string
    {
        return strtolower((string) preg_replace(['~^[a-z][a-z0-9+.-]*://~i', '~:(?:80|443)\z~'], '', $s));
    }

    /** A query parameter as text; '' when missing or not text. */
    public function get(string $key): string
    {
        return is_string($this->query[$key] ?? null) ? $this->query[$key] : '';
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    /**
     * Whether the page that sent this request is of this site, by the name and port of its Origin, which a browser sends
     * with every form: not the scheme, as a host that ends HTTPS before PHP (a CDN, 强制 HTTPS of its panel) shows PHP
     * http where the browser says https. Without an Origin (not a browser): true.
     */
    public function fromThisSite(): bool
    {
        return $this->origin === null || $this->sameOrigin || self::site($this->origin) === self::site($this->host);
    }

    /** A form field as text; '' when missing or not text. */
    public function input(string $key): string
    {
        return is_string($this->post[$key] ?? null) ? $this->post[$key] : '';
    }

    /** A form field sent as name="key[...]"; [] when missing. */
    public function list(string $key): array
    {
        return is_array($this->post[$key] ?? null) ? $this->post[$key] : [];
    }
}

final class Response
{
    public bool $newSessionId = false; // index.php gives the session a new ID (after signing in or out)
    public ?Closure $work = null; // runs once the session is free for other pages, and returns the body (do_publish)
    public array $cookies = []; // what => [value, seconds]: front.php sends them (session.php)

    public function __construct(
        public int $status = 200,
        public string $body = '',
        public array $headers = [],
        public ?string $file = null,     // send this file as the body
        public bool $deleteFile = false, // a temporary file: delete it once sent
    ) {}

    public static function redirect(string $url): self
    {
        return new self(303, '', ['Location' => $url]);
    }

    /** An answer to a request of admin.js. */
    public static function json(array $data): self
    {
        return new self(200, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ['Content-Type' => 'application/json; charset=UTF-8']);
    }
}

final class Admin
{
    public const LANG = 'zh'; // the language the admin is written in: its forms show it first, its lists name things in it

    // r => [page for GET, action for POST, open without signing in]. Every POST passes the CSRF and Origin checks first.
    public const ROUTES = [
        'login' => ['page_login', 'do_login', true],
        'login.code' => ['page_login_code', 'do_login_code', true],
        'reset' => ['page_reset', 'do_reset', true],
        'logout' => [null, 'do_logout', false],
        'home' => ['page_home', null, false],
        'wizard' => ['page_wizard', 'do_wizard', false],
        'build' => [null, 'do_build', false],
        'publish' => ['page_publish', 'do_publish', false],
        'check' => [null, 'do_exposure_check', false],
        'columns' => ['page_columns', 'do_columns_save', false],
        'columns.add' => [null, 'do_columns_add', false],
        'columns.export' => ['page_columns_export', null, false],
        'columns.import' => [null, 'do_columns_import', false],
        'column' =>['page_column', 'do_column_save', false],
        'column.delete' => [null, 'do_column_delete', false],
        'entries' => ['page_entries', 'do_entries_batch', false],
        'entries.export' => ['get_entries_zip', null, false],
        'entries.part' => [null, 'do_transfer_part', false],
        'entries.import' => [null, 'do_entries_import', false],
        'entry' => ['page_entry', 'do_entry_save', false],
        'entry.set' => [null, 'do_entry_set', false],
        'entry.copy' => [null, 'do_entry_copy', false],
        'entry.delete' => [null, 'do_entry_delete', false],
        'entry.preview' => [null, 'do_entry_preview', false],
        'entry.autosave' => [null, 'do_entry_autosave', false],
        'entry.version' => ['page_entry_version', 'do_entry_version', false],
        'trash' => ['page_trash', 'do_trash', false],
        'photo.upload' => [null, 'do_photo_upload', false],
        'photo.move' => [null, 'do_photo_move', false],
        'photo.delete' => [null, 'do_photo_delete', false],
        'editor.image' => [null, 'do_editor_image', false],
        'editor.images' => ['get_editor_images', null, false],
        'editor.video' => [null, 'do_editor_video', false],
        'editor.file' => [null, 'do_editor_file', false],
        'editor.links' => ['get_editor_links', null, false],
        'pages' => ['page_pages', null, false],
        'pages.export' => ['get_pages_zip', null, false],
        'pages.part' => [null, 'do_transfer_part', false],
        'pages.import' => [null, 'do_pages_import', false],
        'models' => ['page_models', null, false],
        'model' => ['page_model', 'do_model_save', false],
        'model.delete' => [null, 'do_model_delete', false],
        'field' => ['page_field', 'do_field_save', false],
        'field.move' => [null, 'do_field_move', false],
        'field.delete' => [null, 'do_field_delete', false],
        'texts' => ['page_texts', 'do_texts_save', false],
        'text.add' => [null, 'do_text_add', false],
        'text.delete' => [null, 'do_text_delete', false],
        'slides' => ['page_slides', null, false],
        'slide' => ['page_slide', 'do_slide_save', false],
        'slide.upload' => [null, 'do_slide_upload', false],
        'slide.move' => [null, 'do_slide_move', false],
        'slide.delete' => [null, 'do_slide_delete', false],
        'slides.delete' => [null, 'do_slides_delete', false],
        'links' => ['page_links', null, false],
        'link' => ['page_link', 'do_link_save', false],
        'link.move' => [null, 'do_link_move', false],
        'link.delete' => [null, 'do_link_delete', false],
        'forms' => ['page_forms', null, false],
        'messages' => ['page_messages', 'do_messages_delete', false],
        'messages.config' => [null, 'do_messages_config', false],
        'stats' => ['page_stats', 'do_stats_config', false],
        'messages.send' => [null, 'do_messages_send', false],
        'form' => ['page_form', 'do_form_save', false],
        'form.delete' => [null, 'do_form_delete', false],
        'languages' => ['page_languages', 'do_language_add', false],
        'language.toggle' => [null, 'do_language_toggle', false],
        'language.default' => [null, 'do_language_default', false],
        'language.move' => [null, 'do_language_move', false],
        'themes' => ['page_themes', null, false],
        'theme.use' => [null, 'do_theme_use', false],
        'theme.starter' => [null, 'do_theme_starter', false],
        'theme.export' => ['get_theme_zip', null, false],
        'theme.part' => [null, 'do_transfer_part', false],
        'theme.import' => [null, 'do_theme_import', false],
        'theme.delete' => [null, 'do_theme_delete', false],
        'settings' => ['page_settings', 'do_settings_save', false],
        'settings.https' => [null, 'do_https', false],
        'prefs.https' => [null, 'do_https_found', false], // from whatever page a browser is on: every account
        'site.page' => ['get_site_page', null, false],
        'company' => ['page_company', 'do_company_save', false],
        'backup' => ['page_backup', 'do_restore', false],
        'backup.zip' => ['get_backup_zip', null, false],
        'backup.file' => ['get_backup_file', null, false],
        'backup.package' => ['get_package', null, false],
        'backup.ftp' => [null, 'do_ftp_save', false],
        'backup.ftp.delete' => [null, 'do_ftp_delete', false],
        'backup.ftp.clean' => [null, 'do_ftp_clean', false],
        'backup.send' => [null, 'do_ftp_send', false],
        'account' => ['page_account', 'do_password', false],
        'account.totp' => [null, 'do_totp', false],
        'users' => ['page_users', 'do_user_add', false],
        'user.role' => [null, 'do_user_role', false],
        'roles' => ['page_roles', null, false],
        'role' => ['page_role', 'do_role_save', false],
        'role.delete' => [null, 'do_role_delete', false],
        'user.reset' => [null, 'do_user_reset', false],
        'user.toggle' => [null, 'do_user_toggle', false],
        'user.delete' => [null, 'do_user_delete', false],
        'logs' => ['page_logs', null, false],
        'server' => ['page_server', null, false],
        'about' => ['page_about', null, false],
        'config' => ['page_config', 'do_config_save', false],
        'config.security' => ['page_config_security', 'do_config_security', false],
        'config.files' => [null, 'do_config_files', false],
        'config.db' => [null, 'do_config_db', false],
        'config.key' => [null, 'do_config_key', false],
        'config.folder' => [null, 'do_config_folder', false],
        'config.mail' => ['page_config_mail', 'do_config_mail', false],
        'config.watermark' => ['page_config_watermark', 'do_config_watermark', false],
        'prefs' => [null, 'do_prefs', false],
        'help' => ['page_help', null, false],
        'media' => ['get_media', null, false],
    ];

    // The menu at the left: its groups (一级) and their pages (二级), each page by its route => its icon; the names are
    // in macros.twig (menu_label). entries stands for one item per model: 产品, 新闻, … (content_menu); texts
    // (标签) and slides (扩展) are one item, 扩展, whose first tab is 标签. A role (角色, roles.php) allows whole groups or
    // single pages, 标签 and the rest of 扩展 each by itself.
    public const MENU = [
        'content' => ['pages' => 'page', 'entries' => 'file'],
        'site' => ['settings' => 'gear', 'themes' => 'layers', 'texts' => 'extend', 'slides' => 'extend', 'columns' => 'tree', 'models' => 'box'],
        'system' => ['config' => 'sliders', 'users' => 'users', 'backup' => 'archive', 'logs' => 'history'],
    ];

    // Pages a role allows one by one that the menu shows as one item with tabs: its key => [page => the route its first tab
    // opens], in the order of the tabs. 站点: 站点信息 and 公司信息, then 语言 and 模板. 扩展: 标签, then the rest.
    private const MENU_TABS = ['settings' => ['settings' => 'settings', 'themes' => 'languages'], 'slides' => ['texts' => 'texts', 'slides' => 'slides']];

    // The page of the menu each other route belongs to (by the whole route, else by the part before the dot): it is lit
    // there, and a role must allow that page. A route of a page of the menu belongs to itself.
    public const ROUTE_MENU = ['photo' => 'entries', 'entry' => 'entries', 'column' => 'columns', 'model' => 'models', 'field' => 'models',
        'languages' => 'themes', 'language' => 'themes', 'theme' => 'themes', 'text' => 'texts', 'slide' => 'slides', 'links' => 'slides',
        'link' => 'slides', 'forms' => 'slides', 'form' => 'slides', 'messages' => 'slides', 'config.mail' => 'slides', 'server' => 'logs', 'about' => 'logs',
        'stats' => 'config', 'company' => 'settings', 'site' => 'settings', 'user' => 'users', 'roles' => 'users', 'role' => 'users', 'account' => 'users', 'wizard' => 'config'];

    // What every account may open, whatever its role: the dashboard, building the site, its own password and look, the manual.
    // 安全向导 shows a role without 配置 the password only; the routes of the editor check the role themselves (editor.php).
    private const OPEN = ['home', 'wizard', 'build', 'publish', 'check', 'account', 'logout', 'prefs', 'help', 'media', 'editor'];

    private const HEADERS = [
        'Content-Type' => 'text/html; charset=UTF-8',
        // The editor (TinyMCE) sets inline styles; scripts only from this site; never inside another site's frame. The one
        // thing allowed inline is the list of links the browser may fetch ahead (layout.twig), which runs nothing.
        'Content-Security-Policy' => "default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'inline-speculation-rules'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'; object-src 'none'",
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'same-origin',
        'Cache-Control' => 'no-store',
    ];

    public PDO $db;
    public Request $req;
    public array $session = [];
    public bool $local = PHP_SAPI === 'cli-server'; // on the owner's computer (the debugger), not on a host
    public ?array $user = null;
    private ?array $pages = null; // the pages of the menu the role of $user allows (may()), once read
    public ?Closure $fetch = null; // replaces http_peek() in the tests
    public ?Closure $post = null; // replaces http_post() in the tests
    public ?Closure $mailer = null; // replaces smtp_send() in the tests
    public ?PDO $inbox = null; // the database of 表单留言 (inbox.php), opened when first needed
    public ?PDO $visits = null; // the database of 访客统计 (stats.php), opened when first needed
    public array $cookies = []; // of the answer: Response::$cookies
    private bool $newSessionId = false;
    private bool $changed = false; // this request saved a change (see change())
    private ?Environment $twig = null;
    private string $twigLang = ''; // the language $twig translates to: a test may sign in as users of other languages
    private Closure $clock;

    /** $paths: site_paths() of the project; $config: mili/config.php. $migrate: false only reads the database as it is. */
    public function __construct(public array $paths, public array $config, ?Closure $clock = null, bool $migrate = true)
    {
        $this->clock = $clock ?? time(...);
        $this->db = db_open($paths['db'], $migrate);
    }

    /** $session is $_SESSION, or an array in the tests; the pages change it in place. */
    public function handle(Request $req, array &$session): Response
    {
        $this->req = $req;
        $this->session = &$session;
        $this->user = null;
        $this->pages = null;
        $this->newSessionId = false;
        $this->cookies = [];
        $this->changed = false;
        $waiting = $session['flash'] ?? [];
        try {
            $res = $this->route($req);
            if ($req->ahead) $session['flash'] = $waiting; // what a page fetched ahead has to say, it says when it is opened
            // A saved change waits for the button 生成全站, unless 基础配置 says that it goes online at once. The upload
            // script sends a batch of photos one per request and marks all but the last with defer_build, so the batch
            // is built once; so does a switch in a list, after which it has the site built apart (do_publish).
            if ($this->changed && $req->input('defer_build') === '' && $this->config('basic')['auto_build']) $this->autoBuild();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $this->logError($e);
            try {
                $res = $this->error(500, '出错了，什么都没有改。' . ($this->config['debug'] ?? false ? $e->getMessage() : '详细信息写在 mili/data/logs/admin-errors.log 里。'));
            } catch (Throwable) {
                $res = new Response(500, 'Error', ['Content-Type' => 'text/plain; charset=UTF-8']);
            }
        }
        $res->headers += self::HEADERS;
        $res->newSessionId = $this->newSessionId;
        $res->cookies = $this->cookies;
        return $res;
    }

    private function autoBuild(): void
    {
        $r = run_build($this, true);
        if ($r['ok']) {
            $this->flash('ok', '网站已经更新。');
        } else {
            $this->flash('error', build_failed($this, $r['error']));
        }
    }

    /**
     * Whether $ip may open the admin. On PHP's own server ($local: the debugger, 启动后台.bat) 127.0.0.1 and ::1 always
     * may, and no other does (router.php, route()); on a host they are IPs like any other, as a proxy in front of PHP may
     * give every visitor one of them. So may the IPs in mili/config.php's allowed_ips: changing that file by FTP is the
     * way back in after a mistake. Then the blacklist of 安全配置 ($security['deny_ips']) keeps its IPs out, and once
     * allowed_ips or the whitelist ($security['allow_ips']) lists any IP, only the listed get in. Any spelling of an IPv6
     * address matches, and 1.2.3.4 matches ::ffff:1.2.3.4.
     */
    public static function ipAllowed(array $config, string $ip, array $security = [], bool $local = PHP_SAPI === 'cli-server'): bool
    {
        $mine = self::ipBinary($ip);
        $listed = fn (array $list) => $mine !== null && in_array($mine, array_map(self::ipBinary(...), $list), true);
        $saved = fn (string $k) => preg_split('/\s+/', (string) ($security[$k] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $fixed = (array) ($config['allowed_ips'] ?? []);
        if ($local && $listed(['127.0.0.1', '::1']) || $listed($fixed)) return true;
        if ($listed($saved('deny_ips'))) return false;
        $allow = $saved('allow_ips');
        return !$fixed && !$allow || $listed($allow);
    }

    /** $s packed by inet_pton(), an IPv4 address written as IPv6 (::ffff:1.2.3.4) as IPv4; null when it is no IP address. */
    public static function ipBinary(mixed $s): ?string
    {
        $b = is_string($s) ? @inet_pton(trim($s)) : false;
        if ($b === false) return null;
        return strlen($b) === 16 && str_starts_with($b, str_repeat("\0", 10) . "\xff\xff") ? substr($b, 12) : $b;
    }

    /** The answer to an IP that is not in the list. It names the visitor's own IP, so the owner can add a new one. */
    public static function forbidden(string $ip): Response
    {
        return new Response(403, "Forbidden\n这个后台只允许指定的 IP 访问。你现在的 IP 是 $ip 。\n", ['Content-Type' => 'text/plain; charset=UTF-8'] + self::HEADERS);
    }

    /**
     * Every page of the admin while mili/data cannot be written: the host keeps the whole site read-only (static mode).
     * No sign-in form, so nothing to guess passwords at; the site itself is not affected.
     */
    public static function closed(): Response
    {
        $html = <<<'HTML'
            <!doctype html>
            <html lang="zh-CN">
            <head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
            <title>后台已关闭 · MILICMS 网站后台</title><link rel="icon" href="data:,"><link rel="stylesheet" href="assets/admin.css"></head>
            <body class="bare"><div class="auth">
            <section class="auth-brand"><p class="brand"><span class="mark">MILICMS</span><span class="sub">网站后台</span></p></section>
            <main class="auth-main"><div class="card">
            <h1>后台已关闭</h1>
            <p>网站现在是只读的（全静态模式），后台不能登录，也不能修改内容。访客照常浏览网站。</p>
            <p>要在线修改：在主机控制面板里放开 <code>mili/data</code>、<code>html</code> 和 <code>upload</code> 三个目录的写权限，再刷新这个页面。改完后可以再设回只读。</p>
            </div></main>
            </div></body>
            </html>

            HTML;
        return new Response(503, $html, ['Retry-After' => '3600'] + self::HEADERS);
    }

    private function route(Request $req): Response
    {
        if (!self::ipAllowed($this->config, $req->ip, $this->config('security'))) return self::forbidden($req->ip);
        // On PHP's own server (the debugger, 启动后台.bat) the admin is for this computer only: with 局域网访问 on, others
        // reach the server for the site. By the name too, as it answers any name a page of another site points there (DNS
        // rebinding), and that page would pass the Origin check below. The site there is at localhost, another origin
        // (router.php, which refuses other computers before this does).
        if (PHP_SAPI === 'cli-server' && (!in_array($req->ip, ['127.0.0.1', '::1'], true) || !preg_match('/^127\.0\.0\.1(:\d+)?\z/', $req->host))) return $this->error(403, '本机的后台只能用 127.0.0.1 打开。');
        $r = $req->get('r') ?: 'home';
        $post = $req->method === 'POST';
        if (!$post && !in_array($req->method, ['GET', 'HEAD'], true)) return $this->error(405, '不支持这种请求。');
        $route = self::ROUTES[$r] ?? null;
        $handler = $route[$post ? 1 : 0] ?? null;
        if ($handler === null) return $this->error(404, '没有这个页面。');

        if ($post) {
            if ($req->length > 0 && !$req->post && !$req->files) {
                return $this->error(413, '提交的内容超过了服务器允许的大小（post_max_size = ' . ini_get('post_max_size') . '），什么都没有改。'
                    . ($r === 'backup' ? '备份包太大时，用 FTP 把它放进 mili/data/backups/，再在本页的列表里还原。' : '图片请少选几张，或者先缩小。'));
            }
            // A browser always names the page a form was sent from; another site's page is refused, even with a token.
            if (!$req->fromThisSite()) {
                return $this->error(403, '这个请求来自别的网站，已经拒绝。' . "浏览器说它来自 {$req->origin}，这里是 {$req->host}。");
            }
            $token = $this->session['csrf'] ?? '';
            if (!is_string($token) || $token === '' || !hash_equals($token, $req->input('csrf'))) {
                return $this->error(403, '页面已经过期，或者请求不完整，已经拒绝，什么都没有改。请刷新页面后再试。');
            }
        }
        $this->session['csrf'] ??= bin2hex(random_bytes(32));

        if (!$this->value('SELECT 1 FROM users LIMIT 1')) default_account($this);
        if (!$route[2]) {
            $why = $this->checkSession($req);
            if ($why !== null) {
                if ($why !== '') $this->flash('error', $why);
                return Response::redirect('?r=login');
            }
            // Every page and action is checked here, not only hidden from the menu.
            foreach ($this->menuPages($r, $req) as $page) {
                if (!$this->may($page)) return $this->error(403, '你的账号的角色不能打开这一页。需要的话，请能管理账号的人在「用户 › 角色」里给这个角色加上它。');
            }
        }
        // A message waiting is shown once: not on a page that may never be opened. The browser drops this answer and asks again.
        if ($req->ahead && !empty($this->session['flash'])) return new Response(503, '', ['Content-Type' => 'text/plain; charset=UTF-8']);
        if ($post && $req->files) $this->reachUploads($req);
        return $handler($this, $req);
    }

    /**
     * A host may keep PHP to the site's own folders (open_basedir) and still put uploads elsewhere: PHP can move such a file
     * here, but not read it there. Deleted when the request ends.
     */
    private function reachUploads(Request $req): void
    {
        foreach ($req->files as &$uploads) foreach ($uploads as &$u) {
            if ($u['error'] !== UPLOAD_ERR_OK || @is_readable((string) $u['tmp_name'])) continue;
            $to = dirname($this->paths['db']) . '/upload-' . bin2hex(random_bytes(8));
            if (!@move_uploaded_file((string) $u['tmp_name'], $to)) continue;
            register_shutdown_function(fn () => @unlink($to));
            $u['tmp_name'] = $to;
        }
    }

    /** Whether the role of the account signed in allows this page of the menu (a route of MENU). */
    public function may(string $page): bool
    {
        if ($this->user === null) return false;
        $this->pages ??= role_pages((string) $this->value('SELECT menus FROM roles WHERE id = ?', [(int) ($this->user['role_id'] ?? 0)]));
        return in_array($page, $this->pages, true);
    }

    /**
     * The pages of the menu the role must allow for route $r: none for what every account opens. The content of a
     * single page, and the column it is, belong to 单页 (pages); other entries to entries, other columns to 栏目. A
     * route of no page is its own name, which no role allows.
     */
    private function menuPages(string $r, Request $req): array
    {
        $base = explode('.', $r)[0];
        if (in_array($base, self::OPEN, true)) return [];
        $kind = fn (string $sql, int $id) => $id ? $this->value($sql, [$id]) : null;
        if ($base === 'entry' || $base === 'photo') {
            $single = ($req->int('id') ? $kind('SELECT m.kind FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE e.id = ?', $req->int('id'))
                : $kind('SELECT m.kind FROM columns c JOIN models m ON m.id = c.model_id WHERE c.id = ?', $req->int('column'))) === 'single';
            return [$single ? 'pages' : 'entries'];
        }
        if ($base === 'column') { // the column as it is, and the model it is given
            $kinds = array_filter([$kind('SELECT m.kind FROM columns c JOIN models m ON m.id = c.model_id WHERE c.id = ?', $req->int('id')),
                // the model as do_column_save reads it: from the form when saving, never the address
                $kind('SELECT kind FROM models WHERE id = ?', $req->method === 'POST' ? (int) $req->input('model') : $req->int('model'))]);
            return array_values(array_unique(array_map(fn ($k) => $k === 'single' ? 'pages' : 'columns', $kinds ?: ['list'])));
        }
        if ($base === 'trash') return [TRASH_OF[$req->get('of')] ?? 'entries'];
        // 邮件通知 is a tab of 扩展, but it holds the mailbox password and the notices of sign-ins and locks: 配置 too.
        if ($r === 'config.mail') return ['slides', 'config'];
        return [self::ROUTE_MENU[$r] ?? self::ROUTE_MENU[$base] ?? $base];
    }

    /** null when signed in; otherwise why not ('' when nobody signed in). */
    private function checkSession(Request $req): ?string
    {
        $uid = $this->session['uid'] ?? null;
        if (!is_int($uid)) return '';
        $user = $this->one('SELECT * FROM users WHERE id = ?', [$uid]);
        $idle = $this->config('security')['idle_minutes'];
        $why = match (true) {
            $user === null || !hash_equals((string) ($this->session['pw'] ?? ''), self::fingerprint($user)) => '账号或密码已经改了，请重新登录。',
            (bool) $user['disabled'] => '这个账号已经停用。',
            !$this->sameLine($this->session, $req) => self::MOVED,
            $this->now() - (int) ($this->session['seen'] ?? 0) > $idle * 60 => "没有操作超过 $idle 分钟，已经自动退出，请重新登录。",
            default => null,
        };
        if ($why !== null) {
            $this->signOut();
            if ($why === self::MOVED) $this->session['moved'] = true; // the sign-in page offers the way out of it
            return $why;
        }
        $this->session['seen'] = $this->now();
        $this->user = $user;
        return null;
    }

    private const MOVED = '网络地址变了，为了安全，请重新登录。如果每次登录后都这样，是因为网站前面有 CDN：登录时勾上「网站前面有 CDN」。';

    /**
     * Whether $req comes over the line that $from (a session, or its wait for the 验证码) was begun on: a stolen cookie is of no
     * use on another. One /64 of IPv6 is one line, and its computers change their address daily. A CDN in front may come from
     * another IP each time: there the address it names counts, if it named one from the start, so that a header alone gets
     * no one into a session of a site without a CDN. $from['ip'] is null where the one signing in said that a CDN changes it.
     */
    public function sameLine(array $from, Request $req): bool
    {
        [$ip, $named] = [$from['ip'] ?? null, $from['named'] ?? ''];
        return $ip === null || visitor_ip($ip) === visitor_ip($req->ip) || $named !== '' && visitor_ip($named) === visitor_ip($req->named)
            || !$this->config('security')['tie_ip'];
    }

    /** The end of a wait for the 验证码 because of the address: said as for a session, on the sign-in page. */
    public function movedAway(): void
    {
        unset($this->session['code']);
        $this->session['moved'] = true;
        $this->flash('error', self::MOVED);
    }

    /**
     * Ties the session to the user, this line (sameLine()), the password and 两步验证: a new one of those signs it out. Signed in
     * again after a new password of their own, whoever said that a CDN changes the address (signed_in()) stays untied.
     */
    public function signIn(array $user): void
    {
        $untied = ($this->session['uid'] ?? null) === (int) $user['id'] && !isset($this->session['ip']);
        $this->session = [
            'csrf' => bin2hex(random_bytes(32)),
            'uid' => (int) $user['id'],
            'ip' => $untied ? null : $this->req->ip,
            'named' => $this->req->named,
            'seen' => $this->now(),
            'pw' => self::fingerprint($user),
        ];
        $this->user = $user;
        $this->pages = null;
        $this->newSessionId = true;
    }

    public function signOut(): void
    {
        $this->session = ['csrf' => bin2hex(random_bytes(32))];
        $this->user = null;
        $this->pages = null;
        $this->newSessionId = true;
    }

    public static function fingerprint(array $user): string
    {
        return substr(hash('sha256', $user['password_hash'] . $user['totp']), 0, 16);
    }

    public function now(): int
    {
        return ($this->clock)();
    }

    /** UTC time as stored in the database, $offset seconds from now. */
    public function time(int $offset = 0): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $this->now() + $offset);
    }

    // ---- Database ----

    public function all(string $sql, array $args = []): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($args);
        return $st->fetchAll();
    }

    public function one(string $sql, array $args = []): ?array
    {
        return $this->all($sql, $args)[0] ?? null;
    }

    public function value(string $sql, array $args = []): mixed
    {
        $st = $this->db->prepare($sql);
        $st->execute($args);
        return $st->fetchColumn();
    }

    /** Runs a statement; returns the new row's id for an INSERT. */
    public function run(string $sql, array $args = []): int
    {
        $this->db->prepare($sql)->execute($args);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Runs $fn in one transaction with a log entry and a new content version, so the dashboard knows the site
     * needs a build, unless no page shows what changes ($build false). Nothing is kept when $fn throws.
     */
    public function change(string $message, callable $fn, bool $build = true): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $fn();
            if ($build && !$this->db->exec("UPDATE state SET value = value + 1 WHERE key = 'content_version'")) $this->setState('content_version', '1');
            $this->log('change', $message);
            $this->db->commit();
            if ($build) $this->changed = true;
            return $result;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function state(string $key): string
    {
        return (string) ($this->value('SELECT value FROM state WHERE key = ?', [$key]) ?: '');
    }

    public function setState(string $key, string $value): void
    {
        db_put($this->db, 'state', ['key' => $key], ['value' => $value]);
    }

    /** Saves a setting of the site (站点信息 and the like). */
    public function setSetting(string $key, string $value): void
    {
        db_put($this->db, 'settings', ['key' => $key], ['value' => $value]);
    }

    /** A group of 系统配置 (CONFIG_DEFAULTS): the saved values, each of the type of its default, and the defaults for the rest. */
    public function config(string $group): array
    {
        $saved = json_decode($this->state("config.$group") ?: '[]', true);
        $out = CONFIG_DEFAULTS[$group];
        foreach ($out as $k => $default) {
            if (is_array($saved) && is_scalar($saved[$k] ?? null)) $out[$k] = is_int($default) ? (int) $saved[$k] : (string) $saved[$k];
        }
        return $out;
    }

    public function setConfig(string $group, array $values): void
    {
        $this->setState("config.$group", json_encode(array_intersect_key($values, CONFIG_DEFAULTS[$group]) + $this->config($group), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** The admin's language for whoever is signed in: their own choice (the icon at the top right), else 基础配置's. */
    public function uiLang(): string
    {
        $lang = (string) ($this->user['ui_lang'] ?? '') ?: $this->config('basic')['lang'];
        return isset(ADMIN_LANGS[$lang]) ? $lang : 'zh';
    }

    /** The admin's look (UI_THEMES), chosen the same way. */
    public function uiTheme(): string
    {
        $theme = (string) ($this->user['ui_theme'] ?? '') ?: $this->config('basic')['theme'];
        return isset(UI_THEMES[$theme]) ? $theme : 'light';
    }

    /** The admin's colours (UI_ACCENTS), chosen the same way. */
    public function uiAccent(): string
    {
        $accent = (string) ($this->user['ui_accent'] ?? '') ?: $this->config('basic')['accent'];
        return isset(UI_ACCENTS[$accent]) ? $accent : 'navy';
    }

    /** True when something changed after the last successful build. */
    public function unpublished(): bool
    {
        return ($this->state('content_version') ?: '0') !== ($this->state('published_version') ?: '0');
    }

    /** $device: the browser a failed sign-in came from (known_device()). */
    public function log(string $type, string $message, ?string $username = null, int $device = 0): void
    {
        $this->run('INSERT INTO logs (type, username, message, ip, agent, created_at' . ($device ? ', device' : '') . ') VALUES (?, ?, ?, ?, ?, ?' . ($device ? ', ?' : '') . ')',
            [$type, mb_substr($username ?? (string) ($this->user['username'] ?? ''), 0, 100), $message, $this->req->ip, $this->req->agent, $this->time(), ...($device ? [$device] : [])]);
    }

    public function logError(Throwable $e): void
    {
        $dir = $this->paths['logs'];
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
        @error_log(date('c') . ' ' . ($this->req->query['r'] ?? '') . " $e\n\n", 3, "$dir/admin-errors.log");
    }

    /** Every language, the disabled ones too: their texts are filled in before they go online. */
    /**
     * The languages for the edit pages: the admin's own (Chinese, the language it is written in) first, then the
     * site's order. The site's order and its default language are set on the page 语言.
     */
    public function languages(): array
    {
        return $this->all('SELECT * FROM languages ORDER BY code = ? DESC, sort, id', [self::LANG]);
    }

    public function defaultLang(): string
    {
        return (string) $this->value('SELECT code FROM languages WHERE is_default = 1');
    }

    /** The theme (folder of template/) the site is built with: the setting "theme", else theme_name()'s fallback. */
    public function theme(): string
    {
        return theme_name(['theme' => (string) $this->value("SELECT value FROM settings WHERE key = 'theme'")], $this->paths['template']);
    }

    /**
     * The language of the site that lists show titles and column names in: 显示语言, chosen at the right above a list and kept
     * for the account, else the admin's own (Chinese), else the site's default.
     */
    public function listLang(): string
    {
        $codes = array_column($this->languages(), 'code');
        $mine = (string) ($this->user['list_lang'] ?? '');
        return in_array($mine, $codes, true) ? $mine : (in_array(self::LANG, $codes, true) ? self::LANG : $this->defaultLang());
    }

    /**
     * id => name for lists, from rows of (id, lang, name): in the language of the lists (listLang()), else the admin's
     * own language's (Chinese), else the site's default language's, else the first one filled in.
     */
    public function names(string $sql): array
    {
        $rank = [$this->listLang() => 0] + [self::LANG => 1] + [$this->defaultLang() => 2];
        $out = $best = [];
        foreach ($this->db->query($sql)->fetchAll(PDO::FETCH_NUM) as [$id, $lang, $name]) {
            if (js_trim((string) $name) === '' || ($best[$id] ?? 4) <= ($rank[$lang] ?? 3)) continue;
            [$out[$id], $best[$id]] = [$name, $rank[$lang] ?? 3];
        }
        return $out;
    }

    /** Moves a row one place up ($dir < 0) or down among the rows matching $where; their sort becomes 0, 1, 2… */
    public function move(string $table, string $key, string $where, array $args, int $id, int $dir): void
    {
        $ids = array_map('intval', array_column($this->all("SELECT $key FROM $table WHERE $where ORDER BY sort, $key", $args), $key));
        $i = array_search($id, $ids, true);
        $j = $i === false ? -1 : $i + ($dir < 0 ? -1 : 1);
        if ($j < 0 || $j >= count($ids)) return;
        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        foreach ($ids as $n => $x) $this->run("UPDATE $table SET sort = ? WHERE $where AND $key = ?", [$n, ...$args, $x]);
    }

    /** Adds an uploaded photo (see save_image) to the media table; returns its id. */
    public function addMedia(array $img): int
    {
        return $this->run('INSERT INTO media (file, width, height, size, sha256, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$img['file'], $img['width'], $img['height'], $img['size'], $img['sha256'], $this->time()]);
    }

    /**
     * Deletes the media rows in $ids that no entry, column cover, image setting, slide, link, label or rich text uses any
     * more, nor a row of 回收站 or 修改历史 (history.php).
     * Returns their files, for deleteFiles() once the transaction is committed.
     */
    public function releaseMedia(array $ids): array
    {
        $files = [];
        foreach (array_unique(array_filter($ids)) as $id) {
            $m = $this->one("SELECT id, file FROM media WHERE id = ?
                AND NOT EXISTS (SELECT 1 FROM entry_media WHERE media_id = media.id)
                AND NOT EXISTS (SELECT 1 FROM columns WHERE cover_media_id = media.id)
                AND NOT EXISTS (SELECT 1 FROM slides WHERE media_id = media.id)
                AND NOT EXISTS (SELECT 1 FROM links WHERE media_id = media.id)
                AND NOT EXISTS (SELECT 1 FROM labels WHERE media_id = media.id)
                AND NOT EXISTS (SELECT 1 FROM history_media WHERE media_id = media.id)
                AND NOT EXISTS (SELECT 1 FROM settings WHERE key LIKE 'image.%' AND value = media.file)", [$id]);
            if ($m === null || text_photo_used($this, $m['file'])) continue;
            $this->run('DELETE FROM media WHERE id = ?', [$m['id']]);
            $files[] = $m['file'];
        }
        return $files;
    }

    /** Deletes photos and attachments from the media folder, and the folders this leaves empty. */
    public function deleteFiles(array $files): void
    {
        $base = $this->paths['media'];
        foreach ($files as $rel) {
            if (str_contains("/$rel/", '/../') || !is_file("$base/$rel")) continue;
            @unlink("$base/$rel");
            for ($dir = dirname($rel); $dir !== '.' && @rmdir("$base/$dir"); $dir = dirname($dir));
        }
    }

    // ---- Pages ----

    public function flash(string $kind, string $message): void
    {
        $this->session['flash'][] = [$kind, $message];
    }

    public function view(string $template, array $vars = [], int $status = 200): Response
    {
        $flash = $this->session['flash'] ?? [];
        unset($this->session['flash']);
        $route = $this->req->get('r') ?: 'home';
        $base = explode('.', $route)[0];
        // The groups and pages the role allows; a group without one is left out. An item is lit by its key (section).
        $menu = $allowed = $tabbed = [];
        foreach (self::MENU_TABS as $key => $tabs) foreach ($tabs as $page => $r) $tabbed[$page] = [$key, $r];
        foreach (self::MENU as $group => $pages) {
            $items = [];
            foreach (array_filter($pages, $this->may(...), ARRAY_FILTER_USE_KEY) as $page => $icon) {
                $allowed[] = $page;
                if ($page === 'entries') {
                    array_push($items, ...content_menu($this));
                    continue;
                }
                [$key, $r] = $tabbed[$page] ?? [$page, $page];
                // one item for the pages of MENU_TABS, opening the first the role allows
                if (!in_array($key, array_column($items, 'key'), true)) $items[] = ['key' => $key, 'r' => $r, 'q' => [], 'icon' => $icon];
            }
            if ($items) $menu[] = ['key' => $group, 'items' => $items];
        }
        $page = self::ROUTE_MENU[$route] ?? self::ROUTE_MENU[$base] ?? $base;
        $vars += [
            'route' => $route,
            'section' => $tabbed[$page][0] ?? $page,
            'menu' => $menu,
            'allowed' => $allowed, // the pages of the menu it may open
            'user' => $this->user ? ['username' => $this->user['username']] : null, // never the password hash
            'flash' => $flash,
            'unpublished' => $this->user !== null && $this->unpublished(),
            'site_state' => $this->user !== null ? publish_state($this)['state'] : 'done',
            'site_closed' => $this->user !== null && site_is_closed($this->db),
            'preview_url' => $this->user !== null ? $this->previewUrl() : '',
            'site_name' => (string) $this->value("SELECT value FROM settings WHERE key = 'siteName'") ?: 'MILICMS', // 站点信息 › 网站名称
            // after 网站后台 at the top left, signed in only: a click opens the changelog (also ?changelog=1 without script)
            'version' => milicms_version(),
            'changelog' => $this->user !== null && $this->req->get('changelog') === '1' ? milicms_log($this->uiLang()) : [], // admin.js fetches it at the click
            'assets' => '?v=' . self::assets(),
            'ui_lang' => $this->uiLang(),
            'ui_theme' => $this->uiTheme(),
            'ui_accent' => $this->uiAccent(),
            'ui_langs' => ADMIN_LANGS,
            'ui_themes' => UI_THEMES,
            'ui_accents' => UI_ACCENTS,
            'back' => '?' . http_build_query($this->req->query), // where the icons at the top right return to
            'https_probe' => $probe = $this->user !== null && !$this->req->ahead ? https_probe($this) : '',
        ];
        $headers = $probe === '' ? [] : ['Content-Security-Policy' => self::HEADERS['Content-Security-Policy'] . "; connect-src 'self' " . strstr($probe, '/visit.php', true)];
        return new Response($status, $this->twig()->render("$template.twig", $vars), $headers);
    }

    /**
     * Where the owner looks at the site: on this computer (PHP's own server, MILICMS调试器.exe or mili/启动后台.bat, with
     * mili/router.php) the root of the same port at localhost, another origin than the admin's 127.0.0.1; online, the
     * address in 网站设置 unless it is still the example. '' when there is none.
     */
    public function previewUrl(): string
    {
        if (PHP_SAPI === 'cli-server') return preg_match('/^[\w.-]+(:\d{1,5})?\z/', $this->req->host, $m) ? 'http://localhost' . ($m[1] ?? '') . '/' : '';
        $site = rtrim((string) $this->value("SELECT value FROM settings WHERE key = 'siteUrl'"), '/');
        return preg_match('#^https?://[\w.-]+(:\d+)?\z#', $site) && !preg_match(PLACEHOLDER_SITE, $site) ? "$site/" : '';
    }

    /** After the names of the admin's styles and scripts: another once a file changes, so a browser may keep them and never shows old ones. */
    private static function assets(): string
    {
        $dir = dirname((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) . '/assets';
        return hash('crc32b', milicms_version() . implode(',', array_map(fn ($f) => (int) @filemtime("$dir/$f"), ['admin.css', 'admin.js', 'admin-early.js', 'editor.js'])));
    }

    public function error(int $status, string $message): Response
    {
        return $this->view('error', ['message' => $message], $status);
    }

    private function twig(): Environment
    {
        $lang = $this->uiLang();
        if ($this->twig === null || $this->twigLang !== $lang) {
            $this->twig = admin_twig(Translator::for($lang), fn () => (string) ($this->session['csrf'] ?? ''));
            $secret = (string) ($this->config['install_key'] ?? '');
            if ($secret !== '') $this->twig->setCache(new ViewCache(cache_dir($this->paths), $secret)); // compiled once, not on every click
            $this->twigLang = $lang;
        }
        return $this->twig;
    }
}

/** The admin's Twig: its views, the functions they call, and for English the translation (i18n.php). */
function admin_twig(Translator $t, Closure $csrf): Environment
{
    // A compiled template is a PHP class named after what it is made from, and a class stays for the rest of the process
    // and in the cache (cache.php): the text of the view, the dictionary (one class per language) and this program's version.
    $loader = new class(dirname(__DIR__, 2) . '/views', '#' . hash('xxh3', milicms_version() . serialize($t->dict))) extends FilesystemLoader {
        private array $keys = [];

        public function __construct(string $dir, private string $lang)
        {
            parent::__construct($dir);
        }

        public function getCacheKey(string $name): string
        {
            return $this->keys[$name] ??= parent::getCacheKey($name) . $this->lang . hash('xxh128', $this->getSourceContext($name)->getCode());
        }
    };
    $twig = new Environment($loader, ['autoescape' => 'html', 'strict_variables' => true]);
    $twig->addFunction(new TwigFunction('url', fn (string $r, array $q = []) => '?' . http_build_query(['r' => $r] + $q)));
    $twig->addFunction(new TwigFunction('csrf_field', fn () => '<input type="hidden" name="csrf" value="' . htmlspecialchars($csrf()) . '">', ['is_safe' => ['html']]));
    $twig->addFilter(new TwigFilter('editor_html', editor_html(...)));
    $twig->addFilter(new TwigFilter('tr', $t->message(...)));
    $twig->addFilter(new TwigFilter('content_label', $t->contentLabel(...)));
    $twig->addFilter(new TwigFilter('text_width', fn ($s): int => mb_strwidth(trim((string) $s), 'UTF-8'))); // a Chinese character counts 2
    if ($t->dict) $twig->addNodeVisitor(new TranslateTemplates($t));
    return $twig;
}

/** mili/config.php, written with a random install key the first time the admin opens; the reset key follows (renew_reset_key()). */
function admin_config(string $file): array
{
    if (!is_file($file)) {
        $key = bin2hex(random_bytes(12));
        $php = <<<PHP
        <?php
        // Settings of the admin. This file is outside mili/public/, so no URL reaches it. Keep it private.
        return [
            // Seals what the admin keeps secret, such as the password of the mailbox: another one makes those unreadable.
            'install_key' => '$key',
            // Only these IP addresses may open the admin, such as ['203.0.113.7']. Empty: every address.
            // Strongly advised when the admin is online without HTTPS.
            'allowed_ips' => [],
            // true shows error details in the browser. Keep false on the server.
            'debug' => false,
        ];

        PHP;
        $h = @fopen($file, 'x'); // never overwrites a file another request has just written
        if ($h) {
            fwrite($h, $php);
            fclose($h);
        }
        if (!is_file($file)) throw new RuntimeException("Cannot create $file");
    }
    ob_start(); // an editor such as Notepad may put an invisible mark before <?php, which would go out ahead of the headers
    $config = require $file;
    ob_end_clean();
    return (is_array($config) ? $config : []) + ['install_key' => '', 'allowed_ips' => [], 'debug' => false];
}

/**
 * Whether PHP may write mili/data and the database; not while the host keeps the site read-only. Writes a real file,
 * since is_writable() can be wrong where the host uses access lists.
 */
function admin_writable(array $p): bool
{
    $probe = dirname($p['db']) . '/.write-test-' . bin2hex(random_bytes(6));
    if (@file_put_contents($probe, '') === false) return false;
    @unlink($probe);
    return !is_file($p['db']) || is_writable($p['db']);
}

/** One line of text from a form: line breaks become spaces, spaces around it are dropped. */
function one_line(mixed $value): string
{
    return is_string($value) ? js_trim(preg_replace('/[\r\n]+/', ' ', $value)) : '';
}

/** Text from a textarea: Windows line breaks become \n, spaces around it are dropped. */
function multi_line(mixed $value): string
{
    return is_string($value) ? js_trim(str_replace(["\r\n", "\r"], "\n", $value)) : '';
}

const PAGE_SIZE = 20; // rows a page on the admin's lists; 内容 lets the owner choose (ENTRY_PAGE_SIZES)

/**
 * The page of a list of $total rows that ?$key= asks for, the nearest one when there is no such page: [page, pages,
 * total, offset, key], for LIMIT and OFFSET or array_slice, and for the bar under the list (the pager macro).
 */
function pager(Request $req, int $total, int $per = PAGE_SIZE, string $key = 'page'): array
{
    $pages = max(1, (int) ceil($total / $per));
    $page = min(max(1, $req->int($key)), $pages);
    return ['page' => $page, 'pages' => $pages, 'total' => $total, 'offset' => ($page - 1) * $per, 'key' => $key];
}

/** One page of a list held whole: [the rows on it, its pager()]. */
function page_rows(Request $req, array $rows, int $per = PAGE_SIZE, string $key = 'page'): array
{
    $pager = pager($req, count($rows), $per, $key);
    return [array_slice($rows, $pager['offset'], $per), $pager];
}

/**
 * One page of a list made of blocks that stay whole, such as a tree of columns or a slideshow: blocks are put on a
 * page while it holds no more than $per rows, and a bigger block has a page of its own. [the blocks on it, keys kept,
 * its pager()], the pager counting rows.
 */
function page_blocks(Request $req, array $blocks, int $per = PAGE_SIZE): array
{
    $sheets = [];
    $n = 0; // rows on the last sheet
    foreach ($blocks as $k => $rows) {
        if (!$sheets || $n + count($rows) > $per) [$sheets[], $n] = [[], 0];
        $sheets[array_key_last($sheets)][$k] = $rows;
        $n += count($rows);
    }
    $pager = ['total' => array_sum(array_map('count', $blocks))] + pager($req, count($sheets), 1);
    return [$sheets[$pager['page'] - 1] ?? [], $pager];
}

/**
 * A slug is used by a column or entry other than $table row $id: every page URL must stay unique. The content of a
 * single page does not count: it has the slug of its column, and no page of its own.
 */
function slug_taken(Admin $a, string $slug, string $table, int $id): bool
{
    return (bool) $a->value("SELECT (SELECT count(*) FROM columns WHERE slug = ? AND NOT (? = 'columns' AND id = ?))
        + (SELECT count(*) FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id
            WHERE e.slug = ? AND m.kind = 'list' AND NOT (? = 'entries' AND e.id = ?))", [$slug, $table, $id, $slug, $table, $id]);
}
