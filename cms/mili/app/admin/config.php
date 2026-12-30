<?php
// 系统配置: the admin's own settings, in the tabs 基础配置, 安全配置 and 添加水印 of 配置 (its fourth tab 统计 is stats.php),
// 邮件通知 (a tab of 扩展, kept here), and each account's own look and language (the icons at the top right). Kept in the table state as config.<group>, never in settings: every setting
// goes into the pages, and a restore keeps state (RESTORE_KEEP).
declare(strict_types=1);

const UI_THEMES = ['light' => '浅色', 'dark' => '深色', 'auto' => '跟随电脑'];
// The colours of the menu, the buttons and the links, in the light and the dark look alike (admin.css, [data-accent]).
// navy (藏青), the default: the navy of the debugger and of the default theme mili. cream (米白): near-neutral greys
// with the caramel that the theme mili gives its buttons.
const UI_ACCENTS = ['navy' => '藏青', 'cream' => '米白', 'teal' => '青绿', 'blue' => '湖蓝', 'purple' => '黛紫', 'red' => '酒红', 'graphite' => '石墨'];
// Each group's values and their defaults; a saved value takes the type of its default.
const CONFIG_DEFAULTS = [
    // baidu_push: the address of Baidu's API for 百度主动推送, with the site's token (baidu_push()); empty is off.
    'basic' => ['theme' => 'light', 'accent' => 'navy', 'lang' => 'zh', 'auto_build' => 0, 'baidu_push' => ''],
    // allow_ips, deny_ips: one IP a line. pw_*: 密码策略, for every new password (password_problem()).
    // tie_ip: another address ends a sign-in (Admin::sameLine()).
    'security' => ['login_limit' => 5, 'login_minutes' => 15, 'idle_minutes' => 30, 'tie_ip' => 1, 'allow_ips' => '', 'deny_ips' => '',
        'pw_min' => 12, 'pw_letters_digits' => 0, 'pw_case' => 0, 'pw_symbol' => 0],
    'mail' => ['host' => '', 'port' => 465, 'secure' => 'ssl', 'user' => '', 'password' => '', 'from' => '', 'to' => '',
        'on_login' => 0, 'on_lock' => 1, 'on_build' => 1, 'on_files' => 1, 'on_https' => 1],
    // file: the uploaded mark, text_file: the text drawn by the browser; both in mili/data.
    'watermark' => ['enabled' => 0, 'type' => 'text', 'text' => '', 'color' => '#ffffff', 'text_file' => '', 'file' => '', 'position' => 'br', 'size' => 20, 'opacity' => 60],
    // 扩展 › 表单留言 (inbox.php): whether a message needs the 验证码 (captcha.php), and the daily mail of the messages, at this time (Beijing time).
    'forms' => ['code' => 1, 'digest' => 1, 'time' => '09:00'],
];
// The whole numbers of the forms: [smallest, largest]. A password is never shorter than 8 characters (ASVS 6.2.1).
const CONFIG_RANGES = ['login_limit' => [3, 20], 'login_minutes' => [5, 1440], 'idle_minutes' => [5, 720], 'pw_min' => [8, 64],
    'port' => [1, 65535], 'size' => [5, 60], 'opacity' => [10, 100]];
// 密码策略's boxes, as the log names them.
const PASSWORD_RULES = ['pw_letters_digits' => '字母和数字都要有', 'pw_case' => '大小写字母都要有', 'pw_symbol' => '要有符号'];
const IDLE_MAX = 720 * 60; // the longest 安全配置 allows: PHP keeps a session file at least this long (index.php)
const IP_LIST_MAX = 200; // IPs in the whitelist or the blacklist
const MAIL_SECURE = ['ssl' => 'SSL/TLS（一般是端口 465）', 'starttls' => 'STARTTLS（一般是端口 587）', 'none' => '不加密（端口 25，不建议）'];
const MAIL_EVENTS = ['on_login' => '有人登录后台', 'on_lock' => '登录失败次数太多，被锁定', 'on_build' => '保存以后自动生成网站失败',
    'on_files' => '网站文件有变动（安全配置 › 文件变动检查）', 'on_https' => 'HTTPS 证书失效，用 https 打不开网站'];
const MAIL_MAX_TO = 5;
// tl … br: the row (top, middle, bottom), then the column (left, centre, right).
const WATERMARK_TYPES = ['text' => '文字', 'image' => '图片'];
const WATERMARK_TEXT_MAX = 40; // characters
const WATERMARK_POSITIONS = ['tl' => '左上', 'tc' => '上方居中', 'tr' => '右上', 'ml' => '左侧居中', 'mc' => '正中间', 'mr' => '右侧居中', 'bl' => '左下', 'bc' => '下方居中', 'br' => '右下'];

// ---- 基础配置 ----

function page_config(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    return $a->view('config', ['form' => $form ?? $a->config('basic'), 'errors' => $errors, 'themes' => UI_THEMES, 'accents' => UI_ACCENTS, 'langs' => ADMIN_LANGS], $errors ? 422 : 200);
}

function do_config_save(Admin $a, Request $req): Response
{
    $form = ['theme' => $req->input('theme'), 'accent' => $req->input('accent') ?: $a->config('basic')['accent'], 'lang' => $req->input('lang'), 'auto_build' => $req->input('auto_build') === '1' ? 1 : 0,
        'baidu_push' => one_line($req->input('baidu_push'))];
    $errors = array_filter([
        'theme' => isset(UI_THEMES[$form['theme']]) ? '' : '请选择一种界面。',
        'accent' => isset(UI_ACCENTS[$form['accent']]) ? '' : '请选择一种配色。',
        'lang' => isset(ADMIN_LANGS[$form['lang']]) ? '' : '请选择一种语言。',
        'baidu_push' => $form['baidu_push'] === '' || preg_match('~^https?://data\.zz\.baidu\.com/urls\?site=[^\s&]+&token=[\w-]+\z~', $form['baidu_push'])
            ? '' : '请把百度给的接口调用地址整个粘贴进来，像 http://data.zz.baidu.com/urls?site=https://www.example.com&token=… 这样。',
    ]);
    if ($errors) return page_config($a, $req, $form, $errors);
    $a->setConfig('basic', $form);
    $a->log('config', '修改了基础配置');
    $a->flash('ok', '基础配置已经保存。');
    return Response::redirect('?r=config');
}

/** The icons at the top right: your own look, colours or language, and 显示语言 above the lists; then back to the page you were on. */
function do_prefs(Admin $a, Request $req): Response
{
    if (isset(UI_THEMES[$req->input('theme')])) $a->run('UPDATE users SET ui_theme = ? WHERE id = ?', [$req->input('theme'), $a->user['id']]);
    if (isset(UI_ACCENTS[$req->input('accent')])) $a->run('UPDATE users SET ui_accent = ? WHERE id = ?', [$req->input('accent'), $a->user['id']]);
    if (isset(ADMIN_LANGS[$req->input('lang')])) $a->run('UPDATE users SET ui_lang = ? WHERE id = ?', [$req->input('lang'), $a->user['id']]);
    if (in_array($req->input('list_lang'), array_column($a->languages(), 'code'), true)) $a->run('UPDATE users SET list_lang = ? WHERE id = ?', [$req->input('list_lang'), $a->user['id']]);
    // Only a page of this admin, so the form cannot send anyone elsewhere.
    parse_str(ltrim($req->input('back'), '?'), $q);
    $r = is_string($q['r'] ?? null) ? $q['r'] : '';
    return Response::redirect(isset(Admin::ROUTES[$r][0]) ? '?' . http_build_query($q) : '?r=home');
}

// ---- 安全配置 ----

function page_config_security(Admin $a, Request $req, ?array $form = null, array $errors = [], array $totp = []): Response
{
    return $a->view('config-security', ['totp' => totp_view($a, $req, $totp),
        'form' => $form ?? $a->config('security'), 'errors' => $errors, 'ranges' => CONFIG_RANGES,
        'ips' => array_values((array) ($a->config['allowed_ips'] ?? [])), 'my_ip' => $req->ip, 'max_ips' => IP_LIST_MAX, 'files' => filecheck_status($a)], $errors || !empty($totp['error']) ? 422 : 200);
}

/** Saves 安全配置; lists that would shut out the IP saving them are refused. */
function do_config_security(Admin $a, Request $req): Response
{
    [$form, $errors] = config_numbers($req, ['login_limit', 'login_minutes', 'idle_minutes', 'pw_min']);
    foreach (['tie_ip', ...array_keys(PASSWORD_RULES)] as $k) $form[$k] = $req->input($k) === '1' ? 1 : 0;
    foreach (['allow_ips' => '白名单', 'deny_ips' => '黑名单'] as $k => $label) {
        [$ips, $bad] = ip_list($req->input($k));
        $form[$k] = $bad ? $req->input($k) : implode("\n", $ips);
        if ($bad) $errors[$k] = '这些不是 IP 地址：' . implode('、', array_slice($bad, 0, 5)) . (count($bad) > 5 ? '…' : '') . '。每行填一个 IP。';
        elseif (count($ips) > IP_LIST_MAX) $errors[$k] = "{$label}最多填 " . IP_LIST_MAX . ' 个 IP。';
    }
    if (!array_intersect_key($errors, ['allow_ips' => 1, 'deny_ips' => 1]) && !Admin::ipAllowed($a->config, $req->ip, $form)) {
        $denied = !Admin::ipAllowed([], $req->ip, ['deny_ips' => $form['deny_ips']]); // else the whitelist leaves it out
        $errors[$denied ? 'deny_ips' : 'allow_ips'] = ($denied ? '黑名单里有' : '白名单里没有') . "你现在的 IP {$req->ip}，这样保存以后，你自己就打不开后台了。";
    }
    if ($errors) return page_config_security($a, $req, $form, $errors);
    $a->setConfig('security', $form);
    [$allow, $deny] = [count(ip_list($form['allow_ips'])[0]), count(ip_list($form['deny_ips'])[0])];
    $a->log('config', "修改了安全配置：登录失败 {$form['login_limit']} 次锁定 {$form['login_minutes']} 分钟，{$form['idle_minutes']} 分钟没有操作自动退出，白名单 $allow 个 IP，黑名单 $deny 个 IP，密码至少 {$form['pw_min']} 个字符"
        . implode('', array_map(fn ($k) => $form[$k] ? '、' . PASSWORD_RULES[$k] : '', array_keys(PASSWORD_RULES))) . '。' . ($form['tie_ip'] ? '' : '网络地址变了不退出登录。'));
    $a->flash('ok', '安全配置已经保存。');
    return Response::redirect('?r=config.security');
}

/**
 * The IP addresses typed into a list of 安全配置, one a line (spaces, commas and 、 also part them): [each once, as
 * inet_ntop() writes it; the words that are no IP address]. 127.0.0.1, ::1 and localhost are dropped: on PHP's own
 * server they always get in, and on a host they may be a proxy that every visitor comes through.
 */
function ip_list(string $text): array
{
    $ips = $bad = [];
    foreach (preg_split('/[\s,;]+/', str_replace(['，', '；', '、'], ' ', $text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
        $bin = Admin::ipBinary($word);
        if ($bin === null) {
            if (strtolower($word) !== 'localhost') $bad[] = mb_strimwidth($word, 0, 40, '…');
        } elseif ($bin !== inet_pton('127.0.0.1') && $bin !== inet_pton('::1')) {
            $ips[inet_ntop($bin)] = true;
        }
    }
    return [array_keys($ips), $bad];
}

/** Whole numbers from the form, each within CONFIG_RANGES: [the values (as typed where wrong), errors]. */
function config_numbers(Request $req, array $keys): array
{
    $form = $errors = [];
    foreach ($keys as $k) {
        [$min, $max] = CONFIG_RANGES[$k];
        $v = js_trim($req->input($k));
        $form[$k] = preg_match('/^\d{1,6}\z/', $v) && (int) $v >= $min && (int) $v <= $max ? (int) $v : $v;
        if (!is_int($form[$k])) $errors[$k] = "请填写整数，范围 {$min}–{$max}。";
    }
    return [$form, $errors];
}

// ---- 邮件通知 ----

function page_config_mail(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    $saved = $a->config('mail');
    $form ??= $saved;
    $form['password'] = ''; // never sent back to the browser
    return $a->view('config-mail', ['form' => $form, 'errors' => $errors, 'has_password' => $saved['password'] !== '', 'secures' => MAIL_SECURE,
        'events' => MAIL_EVENTS, 'max_to' => MAIL_MAX_TO], $errors ? 422 : 200);
}

/** Saves 邮件通知; with the button 保存并发送测试邮件 a test mail goes out with the saved settings. */
function do_config_mail(Admin $a, Request $req): Response
{
    $saved = $a->config('mail');
    $form = ['host' => strtolower(one_line($req->input('host'))), 'secure' => $req->input('secure'), 'user' => one_line($req->input('user')),
        'from' => one_line($req->input('from')), 'to' => implode(', ', mail_list($req->input('to')))];
    foreach (MAIL_EVENTS as $k => $label) $form[$k] = $req->input($k) === '1' ? 1 : 0;
    [$numbers, $errors] = config_numbers($req, ['port']);
    $form += $numbers;
    $password = $req->input('password');
    $form['password'] = $req->input('forget_password') === '1' ? '' : ($password !== '' ? seal_secret($a, $password) : $saved['password']);
    if ($form['host'] !== '' && !preg_match('/^(?=.{1,253}\z)[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*\z/', $form['host'])) $errors['host'] = '请填写服务器的域名或 IP，例如 smtp.qq.com，不带 smtp:// 或端口。';
    if (!isset(MAIL_SECURE[$form['secure']])) $errors['secure'] = '请选择加密方式。';
    if (mb_strlen($form['user']) > 200) $errors['user'] = '账号太长了。';
    if (strlen($password) > 500 || preg_match('/[\r\n]/', $password)) $errors['password'] = '密码不能换行，最多 500 个字符。';
    // The saved password goes only where it was typed for: never to a server, port or account changed without it.
    elseif ($password === '' && $form['password'] !== '' && array_filter(['host', 'port', 'secure', 'user'], fn ($k) => (string) ($form[$k] ?? '') !== (string) $saved[$k])) {
        $errors['password'] = '改了服务器、端口、加密方式或账号，请再填一次密码。';
    }
    if ($form['from'] !== '' && !filter_var($form['from'], FILTER_VALIDATE_EMAIL)) $errors['from'] = '请填写一个邮箱地址。';
    if ($form['from'] === '' && $form['user'] !== '' && !filter_var($form['user'], FILTER_VALIDATE_EMAIL)) $errors['from'] = '账号不是邮箱地址时，请填写发件人邮箱。';
    $to = mail_list($req->input('to'));
    $badTo = array_filter($to, fn ($m) => !filter_var($m, FILTER_VALIDATE_EMAIL));
    if ($badTo) $errors['to'] = '这些不是邮箱地址：' . implode('、', $badTo);
    elseif (count($to) > MAIL_MAX_TO) $errors['to'] = '收件人最多 ' . MAIL_MAX_TO . ' 个邮箱。';
    $test = $req->input('test') === '1';
    if ($test && !$errors && ($form['host'] === '' || !$to)) $errors[$form['host'] === '' ? 'host' : 'to'] = '发送测试邮件要先填好服务器和收件人。';
    if ($errors) {
        $form['to'] = $req->input('to');
        return page_config_mail($a, $req, $form, $errors);
    }
    $a->setConfig('mail', $form);
    $a->log('config', '修改了邮件通知');
    if (!$test) {
        $a->flash('ok', '邮件通知已经保存。');
        return Response::redirect('?r=config.mail');
    }
    try {
        send_mail($a, $a->config('mail'), '测试邮件', "这是一封测试邮件。收到它，说明邮件通知的设置是对的。\n\n发送时间：" . date('Y-m-d H:i:s'));
        $a->log('mail', '发送了测试邮件给 ' . $form['to']);
        $a->flash('ok', '邮件通知已经保存，测试邮件已经发给 ' . $form['to'] . '。没收到的话，看看垃圾邮件。');
    } catch (Throwable $e) {
        $a->log('mail', '测试邮件没有发出：' . $e->getMessage());
        $a->flash('error', '邮件通知已经保存，但测试邮件没有发出：' . $e->getMessage());
    }
    return Response::redirect('?r=config.mail');
}

/** The addresses in a text: separated by commas, semicolons, spaces or line breaks; each once. */
function mail_list(string $text): array
{
    return array_values(array_unique(array_filter(preg_split('/[\s,;，；、]+/u', $text) ?: [], 'strlen')));
}

/**
 * Sends a mail with the settings $cfg to its recipients, in the admin's default language; throws what went wrong. $raw
 * follows the text untranslated: what visitors wrote (表单留言).
 */
function send_mail(Admin $a, array $cfg, string $subject, string $body, string $raw = ''): void
{
    $t = Translator::for($a->config('basic')['lang']);
    $site = (string) $a->value("SELECT value FROM settings WHERE key = 'siteName'") ?: 'MILICMS';
    $cfg['password'] = open_secret($a, $cfg['password']);
    ($a->mailer ?? smtp_send(...))($cfg, mail_list($cfg['to']), "[$site] " . $t->message($subject),
        $t->message($body) . ($raw === '' ? '' : "\n\n$raw") . "\n\n— " . $t->message("$site 网站后台"));
}

/**
 * A notice of 邮件通知 ($event: a key of MAIL_EVENTS), when it is switched on. A failure is written to the log; it never
 * stops what the notice is about.
 */
function notify(Admin $a, string $event, string $subject, string $body): void
{
    $cfg = $a->config('mail');
    if (!$cfg[$event] || $cfg['host'] === '' || $cfg['to'] === '') return;
    try {
        send_mail($a, $cfg, $subject, $body);
    } catch (Throwable $e) {
        $a->log('mail', '邮件通知没有发出：' . $e->getMessage());
    }
}

/**
 * The SMTP password as it is kept: encrypted (AES-256-GCM) with a key made from mili/config.php's install_key, so the
 * database, or a backup of it, does not give it away. $for: another secret, with a key of its own.
 */
function seal_secret(Admin $a, string $plain, string $for = 'mail password'): string
{
    $iv = random_bytes(12);
    $data = openssl_encrypt($plain, 'aes-256-gcm', secret_key($a, $for), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $data);
}

/** The password seal_secret() kept; '' for none. Throws when it no longer opens (install_key changed). */
function open_secret(Admin $a, string $sealed, string $for = 'mail password'): string
{
    if ($sealed === '') return '';
    $raw = (string) base64_decode($sealed, true);
    $plain = strlen($raw) >= 28 ? openssl_decrypt(substr($raw, 28), 'aes-256-gcm', secret_key($a, $for), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16)) : false;
    if ($plain === false) throw new RuntimeException('保存的邮箱密码打不开了（mili/config.php 里的 install_key 改过？），请重新填写密码再保存。');
    return $plain;
}

function secret_key(Admin $a, string $for): string
{
    return hash_hmac('sha256', $for, (string) ($a->config['install_key'] ?? ''), true);
}

// ---- 添加水印 ----

function page_config_watermark(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    $saved = $a->config('watermark');
    $file = fn (string $name) => $name !== '' && is_file(dirname($a->paths['db']) . "/$name") ? dirname($a->paths['db']) . "/$name" : '';
    $mark = $file($saved['type'] === 'text' ? $saved['text_file'] : $saved['file']);
    return $a->view('config-watermark', ['form' => ($form ?? $saved) + $saved, 'errors' => $errors, 'types' => WATERMARK_TYPES, 'positions' => WATERMARK_POSITIONS,
        'ranges' => CONFIG_RANGES, 'text_max' => WATERMARK_TEXT_MAX, 'image' => $file($saved['file']) ? data_uri($file($saved['file'])) : '',
        'preview' => $mark ? watermark_preview($a, ['file' => $mark] + $saved) : ''], $errors ? 422 : 200);
}

/**
 * Saves 添加水印. A text mark comes as the PNG that admin.js draws from the text in the computer's own fonts (the
 * server has none for Chinese); an image mark is uploaded. Each type keeps its mark while the other is in use.
 */
function do_config_watermark(Admin $a, Request $req): Response
{
    $saved = $a->config('watermark');
    $dir = dirname($a->paths['db']);
    [$form, $errors] = config_numbers($req, ['size', 'opacity']);
    $form += ['enabled' => $req->input('enabled') === '1' ? 1 : 0, 'type' => $req->input('type'), 'text' => one_line($req->input('text')),
        'color' => strtolower($req->input('color')), 'position' => $req->input('position')];
    if (!isset(WATERMARK_TYPES[$form['type']])) $errors['type'] = '请选择水印类型。';
    if (mb_strlen($form['text']) > WATERMARK_TEXT_MAX) $errors['text'] = '水印文字最多 40 个字。';
    if (!preg_match('/^#[0-9a-f]{6}\z/', $form['color'])) $errors['color'] = '请选择文字的颜色。';
    if (!isset(WATERMARK_POSITIONS[$form['position']])) $errors['position'] = '请选择水印的位置。';
    $text = $form['type'] === 'text';
    $new = $drawn = null;
    $upload = $req->files['image'][0] ?? null;
    if (!$errors && $upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $new = save_image($upload, $dir, 'watermark');
        } catch (UserError $e) {
            $errors['image'] = $e->getMessage();
        }
    }
    if (!$errors && $form['text'] !== '' && $req->input('text_mark') !== '') {
        try {
            $drawn = save_text_mark($req->input('text_mark'), $dir);
        } catch (UserError $e) {
            $errors['text'] = $e->getMessage();
        }
    }
    $file = $new['file'] ?? ($req->input('remove_image') === '1' ? '' : $saved['file']);
    // Without a new drawing, the old one only fits the same text in the same colour.
    $same = $form['text'] === $saved['text'] && $form['color'] === $saved['color'];
    $textFile = $drawn['file'] ?? ($form['text'] !== '' && $same ? $saved['text_file'] : '');
    if (!$errors && $text && $form['text'] !== '' && $textFile === '') $errors['text'] = '水印文字要由浏览器画成图片：请打开浏览器的 JavaScript，再保存一次。';
    if ($form['enabled'] && $text && $form['text'] === '' && !isset($errors['text'])) $errors['text'] = '开启文字水印要先填写水印文字。';
    if ($form['enabled'] && !$text && $file === '' && !isset($errors['image'])) $errors['image'] = '开启图片水印要先上传水印图片。';
    if ($errors) {
        foreach ([$new, $drawn] as $made) if ($made) @unlink("$dir/{$made['file']}");
        return page_config_watermark($a, $req, $form, $errors);
    }
    $a->setConfig('watermark', $form + ['file' => $file, 'text_file' => $textFile]);
    foreach (['file' => $file, 'text_file' => $textFile] as $k => $now) if ($saved[$k] !== '' && $saved[$k] !== $now) @unlink("$dir/{$saved[$k]}");
    $what = $text ? "文字「{$form['text']}」" : '图片';
    $a->log('config', $form['enabled'] ? "开启了水印：$what" : '修改了水印（没有开启）');
    $a->flash('ok', $form['enabled'] ? '水印已经开启：以后在「内容」里上传的图片都会加上水印。' : '水印设置已经保存，现在没有开启。');
    return Response::redirect('?r=config.watermark');
}

/** The text mark admin.js drew, sent as a data: URI of a PNG, saved in $dir like an uploaded mark. */
function save_text_mark(string $uri, string $dir): array
{
    $head = 'data:image/png;base64,';
    $png = str_starts_with($uri, $head) && strlen($uri) <= 4_000_000 ? base64_decode(substr($uri, strlen($head)), true) : false;
    if (!$png) throw new UserError('水印文字没有画成图片，请再保存一次。');
    $tmp = tempnam($dir, 'mark'); // not the system's folder, which open_basedir may keep PHP out of
    try {
        file_put_contents($tmp, $png);
        return save_image(['name' => 'text.png', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($png)], $dir, 'watermark-text');
    } finally {
        @unlink($tmp);
    }
}

/** What save_image() puts on a photo of an entry, or null while 添加水印 is off. */
function watermark_options(Admin $a): ?array
{
    $wm = $a->config('watermark');
    $name = $wm['type'] === 'text' ? $wm['text_file'] : $wm['file'];
    $file = dirname($a->paths['db']) . "/$name";
    return $wm['enabled'] && $name !== '' && is_file($file) ? ['file' => $file] + $wm : null;
}

/** A sample photo with the watermark, as a data: URI: the newest photo of an entry, or a plain grey one. */
function watermark_preview(Admin $a, array $wm): string
{
    $m = $a->one("SELECT m.file FROM media m JOIN entry_media em ON em.media_id = m.id WHERE m.file NOT LIKE 'files/%' ORDER BY m.id DESC LIMIT 1");
    $src = $m ? @imagecreatefromstring((string) @file_get_contents("{$a->paths['media']}/{$m['file']}")) : false;
    $w = 640;
    $h = $src ? max(1, (int) round(imagesy($src) * $w / imagesx($src))) : 427;
    $img = imagecreatetruecolor($w, min($h, 800));
    if ($src) imagecopyresampled($img, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));
    else imagefill($img, 0, 0, imagecolorallocate($img, 200, 204, 212));
    add_watermark($img, $wm);
    ob_start();
    imagejpeg($img, null, 80);
    return 'data:image/jpeg;base64,' . base64_encode((string) ob_get_clean());
}

function data_uri(string $file): string
{
    $type = ['webp' => 'image/webp', 'png' => 'image/png'][strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'image/jpeg';
    return "data:$type;base64," . base64_encode((string) file_get_contents($file));
}

/**
 * 随机改名 (安全向导 and the dashboard ask while the database is still site.sqlite): gives the database the random name
 * site-<16 hex digits>.sqlite, so that no one can guess its URL, and writes that name into mili/config.php ('db',
 * read by db_name()). Nothing changes when either step fails.
 */
function do_config_db(Admin $a, Request $req): Response
{
    $old = $a->paths['db'];
    $back = wizard_back($req);
    if (basename($old) !== 'site.sqlite') {
        $a->flash('ok', '数据库已经是随机的名字了。');
        return Response::redirect($back);
    }
    $new = dirname($old) . '/site-' . bin2hex(random_bytes(8)) . '.sqlite';
    $file = dirname($old, 2) . '/config.php';
    $error = null;
    $was = (string) @hash_file('sha256', $file);
    $done = false; // by a click before this one, in another tab
    // Waits for a build that is running, and keeps the next one out while the file moves.
    $lock = fopen($a->paths['lock'], 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException("Cannot lock {$a->paths['lock']}");
    try {
        unset($a->db); // Windows renames no file that is open
        if (!is_file($old)) { // opened by its new name below, so no empty site.sqlite is made
            $new = dirname($old) . '/' . db_name(dirname($old, 3));
            $done = true;
        } elseif (!@rename($old, $new)) {
            $error = '数据库文件正被别的程序打开，没有改名。请稍后再试一次。';
        } else {
            try {
                config_set($file, 'db', basename($new), 'The database in mili/data: a random name, so that no one can guess its URL.');
            } catch (Throwable $e) {
                @rename($new, $old);
                $error = $e instanceof UserError ? $e->getMessage() : '不能写入 mili/config.php，数据库没有改名。请让主机允许 PHP 写这个文件，再试一次。';
            }
        }
    } finally {
        $a->db = db_open(is_file($new) ? $new : $old);
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    if ($error !== null) {
        $a->flash('error', $error);
        return Response::redirect($back);
    }
    $a->paths['db'] = $new;
    if ($done) {
        $a->flash('ok', '数据库已经是随机的名字了。');
        return Response::redirect($back);
    }
    filecheck_expect($a, substr($file, strlen(dirname($old, 3)) + 1), $was);
    $a->log('config', '把数据库改成了随机的名字（写在 mili/config.php 里）。');
    $a->flash('ok', '数据库已经改成随机的名字（写在 mili/config.php 里），网站和后台照常使用。');
    return Response::redirect($back);
}

const RESET_KEY_NOTE = 'reset_key: what the sign-in page asks for when a password is forgotten. Whoever has it can set a new one for any account, once: then the key is another one.';

/**
 * Sets $key => $value, letters and digits, in the settings file $file (mili/config.php), with the line $note above it when it is new,
 * and keeps the rest of it as it is. The file is written whole under another name, tried, and then swapped in, so a request
 * never reads half of it, nor one that does not give $value back.
 */
function config_set(string $file, string $key, string $value, string $note): void
{
    $was = (string) file_get_contents($file);
    $line = "    '$key' => '$value',";
    $php = match (true) {
        (bool) preg_match("/^[ \t]*'$key'[ \t]*=>.*$/m", $was) => preg_replace("/^[ \t]*'$key'[ \t]*=>.*$/m", $line, $was, 1),
        (bool) preg_match('/^return \[[ \t]*\r?$/m', $was) => preg_replace('/^return \[[ \t]*\r?$/m', "return [\n    // $note\n$line", $was, 1),
        default => throw new UserError('mili/config.php 的写法和原来的不一样，没法自动改，数据库没有改名。'),
    };
    // What the comment above install_key said of it before 3.19.
    if ($key === 'reset_key') $php = preg_replace("~^([ \t]*// ).*\R(?=[ \t]*'install_key'[ \t]*=>)~m", "\${1}Seals what the admin keeps secret, such as the password of the mailbox: another one makes those unreadable.\n", $php, 1);
    $write = function (string $text) use ($file, $key): mixed {
        $tmp = "$file.tmp-" . bin2hex(random_bytes(4));
        try {
            $config = @file_put_contents($tmp, $text) === false ? null : require $tmp;
            if (!is_array($config) || !@rename($tmp, $file)) throw new RuntimeException("Cannot write $file");
        } catch (Throwable $e) {
            @unlink($tmp);
            throw $e;
        }
        if (function_exists('opcache_invalidate')) @opcache_invalidate($file, true);
        return $config[$key] ?? null;
    };
    if ($write($php) === $value && ($key !== 'db' || (require $file)[$key] === $value)) return;
    // Something further down in the file sets another one; or, for the database, PHP still gives the old file, and the next
    // request would look for the database by its old name.
    $write($was);
    throw new RuntimeException("$file does not give the new value back");
}
