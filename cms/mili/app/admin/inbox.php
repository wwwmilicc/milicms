<?php
// 表单留言: what visitors send with a 自定义表单 once its 接收地址 is set (扩展 › 表单留言). mili/public/form.php keeps each
// message in a database of its own in mili/data/inbox (own_db()): that folder stays writable while the host keeps the
// rest of the site read-only (static mode), and the admin lists what it holds. Once a day, at the time set on that
// page, the messages not mailed yet go in one mail to the recipients of 邮件通知 and are marked as mailed, so none goes
// twice. A message is checked against its form's fields and needs the 验证码 (captcha.php), and one IP, and all of them together, may send only so many.
// Behind a CDN (behind_cdn()) many visitors come from one IP: there the 验证码 stands in for the limits of one IP.
declare(strict_types=1);

// Messages one IP may send in 10 minutes and in a day, all IPs together in a day: a robot can fill neither the host's disk
// nor the owner's mailbox. Over a limit a visitor gets the form's error, which gives the address. Of more than 'kept' the
// oldest go (the owner's choice, 2026-12-28).
const INBOX_LIMITS = ['ip_10min' => 5, 'ip_day' => 20, 'day' => 500, 'kept' => 5000];
const INBOX_MAX_BYTES = 32768; // a message as the browser sends it
const INBOX_VALUE_MAX = ['text' => 200, 'email' => 254, 'tel' => 40, 'textarea' => 5000]; // characters, by FORM_FIELD_TYPES
const INBOX_TIME = '/^([01]\d|2[0-3]):[0-5]\d\z/'; // the time of the daily mail, Beijing time
const INBOX_RETRY = 1800; // seconds before a daily mail that did not go out is tried again
const INBOX_MAIL_MAX = 500; // messages in one mail; the rest wait for the next
const INBOX_URL = '#^https?://[\w.-]+(:\d{1,5})?(/[\w.~/-]*)?\z#'; // an address that receives, of 访客统计: nothing a page could run
// 接收地址 of the forms: such an address, or one of the site itself, which goes on working at another domain, and on https.
const FORM_URL = '#^(https?://[\w.-]+(:\d{1,5})?(/[\w.~/-]*)?|/[\w.-][\w.~/-]*)\z#';

/**
 * The file of a database in mili/data/inbox, 'inbox' (表单留言) or 'visits' (访客统计), whether it is there or not. Its name has 16
 * characters no one can guess, as that of the site's database: on a host that does not heed the rules of .htaccess
 * the messages and the visitors' IPs would otherwise be there for everyone who knows this program.
 */
function own_db(Admin $a, string $what): string
{
    $dir = $a->paths['inbox'];
    if ($have = glob("$dir/$what-*.sqlite")) return $have[0];
    $file = "$dir/$what-" . substr(hash_hmac('sha256', $what, (string) ($a->config['install_key'] ?? '')), 0, 16) . '.sqlite';
    // One of a version before 3.9. While another request has it open, Windows does not rename it: next time.
    $old = "$dir/$what.sqlite";
    return is_file($old) && (is_file("$old-journal") || !@rename($old, $file)) && !is_file($file) ? $old : $file;
}

/** The database of 表单留言, made the first time it is needed. */
function inbox(Admin $a): PDO
{
    if ($a->inbox) return $a->inbox;
    $dir = $a->paths['inbox'];
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $db = new PDO('sqlite:' . own_db($a, 'inbox'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA busy_timeout = 5000');
    if (!$db->query("SELECT 1 FROM sqlite_master WHERE name = 'codes'")->fetchColumn()) {
        $db->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS messages (
              id INTEGER PRIMARY KEY,
              form TEXT NOT NULL,             -- the code of the form
              lang TEXT NOT NULL DEFAULT '',  -- the language of the page it was sent from
              page TEXT NOT NULL DEFAULT '',  -- the address of that page
              data TEXT NOT NULL,             -- JSON: field key => value, in the order of the form
              ip TEXT NOT NULL,
              created INTEGER NOT NULL,       -- Unix time
              mailed INTEGER                  -- when the daily mail took it; NULL until then
            );
            CREATE INDEX IF NOT EXISTS messages_ip ON messages (ip, created);
            CREATE INDEX IF NOT EXISTS messages_created ON messages (created);
            CREATE TABLE IF NOT EXISTS meta (key TEXT PRIMARY KEY, value TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS codes (    -- the 验证码 used up in the last hour (captcha.php)
              id TEXT PRIMARY KEY,
              ip TEXT NOT NULL,               -- visitor_ip() of the sender
              wrong INTEGER NOT NULL,
              used INTEGER NOT NULL           -- Unix time
            );
            SQL);
        // digest_last: the first daily mail goes at the first time set after this
        foreach (['digest_last' => (string) $a->now(), 'captcha_key' => bin2hex(random_bytes(32))] as $k => $v) inbox_query($db, 'INSERT OR IGNORE INTO meta (key, value) VALUES (?, ?)', [$k, $v]);
    }
    // Made by 3.12 to 3.15, in a way the old SQLite of some hosts cannot read (SQLITE_MIN): the whole file, that is.
    if ($db->query("SELECT 1 FROM sqlite_master WHERE name = 'codes' AND sql LIKE '%WITHOUT ROWID'")->fetchColumn()) {
        $db->exec('BEGIN IMMEDIATE; CREATE TABLE codes_new (id TEXT PRIMARY KEY, ip TEXT NOT NULL, wrong INTEGER NOT NULL, used INTEGER NOT NULL);
            INSERT INTO codes_new SELECT id, ip, wrong, used FROM codes; DROP TABLE codes; ALTER TABLE codes_new RENAME TO codes; COMMIT');
    }
    return $a->inbox = $db;
}

function inbox_query(PDO $db, string $sql, array $args = []): PDOStatement
{
    $st = $db->prepare($sql);
    $st->execute($args);
    return $st;
}

/** A value of the inbox's own (the daily mail's times and outcome); '' when not set. */
function inbox_meta(PDO $db, string $key): string
{
    return (string) inbox_query($db, 'SELECT value FROM meta WHERE key = ?', [$key])->fetchColumn();
}

function inbox_set(PDO $db, array $values): void
{
    foreach ($values as $k => $v) db_put($db, 'meta', ['key' => $k], ['value' => (string) $v]);
}

/**
 * Keeps a message sent with a 自定义表单: $values as the site's form sends them, _form naming the form, _lang and _page
 * the page, _token and _code the 验证码. Returns '' when it is kept, and when the hidden field _honey shows a robot (told the same, nothing kept);
 * else what was wrong: form (no such form), missing (a required field is empty), invalid (too long, or not an e-mail
 * address), code (the 验证码 is missing, wrong or used), busy (over a limit of INBOX_LIMITS, or too many wrong codes).
 */
function inbox_receive(Admin $a, array $values, string $ip): string
{
    $text = fn (string $k) => is_string($values[$k] ?? null) ? $values[$k] : '';
    if (trim($text('_honey')) !== '') return '';
    $form = $a->one('SELECT id FROM forms WHERE code = ?', [$text('_form')]);
    if (!$form) return 'form';
    $data = [];
    foreach ($a->all('SELECT key, type, required FROM form_fields WHERE form_id = ? ORDER BY sort, id', [$form['id']]) as $f) {
        $v = $text($f['key']);
        if (!mb_check_encoding($v, 'UTF-8')) return 'invalid';
        // No control characters, nor the ones that turn text around: what the admin shows is what was sent. The line
        // breaks of Unicode are line breaks, which a mail reader shows: in one line they would start a line of the mail.
        $v = (string) preg_replace(['/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f\x{200e}\x{200f}\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', '/[\x{85}\x{2028}\x{2029}]/u'], ['', "\n"], $v);
        $v = $f['type'] === 'textarea' ? multi_line($v) : one_line($v);
        if (mb_strlen($v) > (INBOX_VALUE_MAX[$f['type']] ?? INBOX_VALUE_MAX['text'])) return 'invalid';
        if ($v === '' && $f['required']) return 'missing';
        if ($v !== '' && $f['type'] === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) return 'invalid';
        $data[$f['key']] = $v;
    }
    if (!array_filter($data, 'strlen')) return 'missing';
    // Last, so that a mistake in a field does not cost the visitor a code.
    if ($a->config('forms')['code'] && ($why = captcha_check($a, $text('_token'), $text('_code'), $ip)) !== '') return $why;

    $lang = in_array($text('_lang'), array_column($a->all('SELECT code FROM languages'), 'code'), true) ? $text('_lang') : '';
    // a page of the site: the mail links to it
    $page = preg_match('#^https?://[^\s<>"\'\\\\]{1,300}\z#u', $text('_page')) && of_site($a, $text('_page')) ? $text('_page') : '';
    $db = inbox($a);
    $db->sqliteCreateFunction('visitor_ip', fn ($ip) => visitor_ip((string) $ip), 1); // one IPv6 /64 is one sender (stats.php)
    $net = visitor_ip($ip);
    $now = $a->now();
    $count = fn (string $where, array $args) => (int) inbox_query($db, "SELECT count(*) FROM messages WHERE $where", $args)->fetchColumn();
    // Counted and kept in one locked step: messages sent at the same moment each see the others.
    $db->exec('BEGIN IMMEDIATE');
    try {
        $shared = $a->config('forms')['code'] && behind_cdn($a);
        $busy = !$shared && ($count('created > ? AND visitor_ip(ip) = ?', [$now - 600, $net]) >= INBOX_LIMITS['ip_10min'] || $count('created > ? AND visitor_ip(ip) = ?', [$now - 86400, $net]) >= INBOX_LIMITS['ip_day'])
            || $count('created > ?', [$now - 86400]) >= INBOX_LIMITS['day'];
        if (!$busy) {
            inbox_query($db, 'INSERT INTO messages (form, lang, page, data, ip, created) VALUES (?, ?, ?, ?, ?, ?)',
                [$text('_form'), $lang, $page, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $ip, $now]);
            $over = $count('1', []) - INBOX_LIMITS['kept'];
            if ($over > 0) inbox_query($db, "DELETE FROM messages WHERE id IN (SELECT id FROM messages ORDER BY created, id LIMIT $over)");
        }
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
    return $busy ? 'busy' : '';
}

/**
 * Whether a request to form.php or visit.php comes from a page of the site, by the Origin a browser sends with it: of
 * the site's address (www. or not), of this host, or of this computer (a preview); none, from no browser. Else the
 * pages of another site could make each of their visitors send, and the limits by IP would not hold. "null" (a
 * sandboxed frame, a file) is no page of the site.
 */
function from_site_page(Admin $a, Request $req): bool
{
    return $req->fromThisSite() || of_site($a, (string) $req->origin);
}

/** Whether $url is at the site's address (www. or not) or on this computer (a preview). */
function of_site(Admin $a, string $url): bool
{
    $host = fn (string $url) => (string) preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
    $from = $host($url);
    return $from !== '' && ($from === $host((string) $a->value("SELECT value FROM settings WHERE key = 'siteUrl'")) || in_array($from, ['localhost', '127.0.0.1', '[::1]'], true));
}

/**
 * mili/public/form.php: a message from the site (POST: JSON from site.js, or a plain form where JavaScript is off), or
 * the browser's question before it sends JSON to another address (OPTIONS). GET only says the address works: form.php
 * then sends the daily mail if it is due, so the host's scheduled task may open it. JSON is answered as FormSubmit
 * does, {"success": true}, so site.js works with either; a plain form gets a short page in the page's language: the
 * 验证码 to fill in first, then whether it was sent. GET ?code=1 gives site.js a new 验证码, {} when none is asked for.
 * $json: the body when it was sent as JSON, at most INBOX_MAX_BYTES + 1 bytes of it.
 */
function form_endpoint(Admin $a, Request $req, ?string $json, bool $wantsJson): Response
{
    // A page of the site may be on another host (no cookie goes with it); the page it answers with runs nothing and
    // loads nothing.
    $headers = ['Access-Control-Allow-Origin' => '*', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer',
        'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'"];
    if ($req->method === 'OPTIONS') {
        return new Response(204, '', ['Access-Control-Allow-Methods' => 'POST', 'Access-Control-Allow-Headers' => 'Content-Type', 'Access-Control-Max-Age' => '86400'] + $headers);
    }
    if ($req->method === 'GET' && $req->get('code') !== '') {
        return new Response(200, (string) json_encode($a->config('forms')['code'] ? captcha_new($a) : (object) [], JSON_UNESCAPED_SLASHES), ['Content-Type' => 'application/json'] + $headers);
    }
    if (in_array($req->method, ['GET', 'HEAD'], true)) return new Response(200, "ok\n", ['Content-Type' => 'text/plain; charset=UTF-8'] + $headers);
    if ($req->method !== 'POST') return new Response(405, '', ['Allow' => 'GET, POST, OPTIONS'] + $headers);

    $values = $json !== null ? (strlen($json) <= INBOX_MAX_BYTES ? json_decode($json, true, 2) : null) : ($req->length > 0 && $req->length <= INBOX_MAX_BYTES ? $req->post : null);
    $why = !from_site_page($a, $req) ? 'origin' : (is_array($values) ? inbox_receive($a, $values, $req->ip) : 'invalid');
    $status = match ($why) { '' => 200, 'busy' => 429, 'origin' => 403, default => 400 };
    if ($json !== null || $wantsJson) {
        return new Response($status, (string) json_encode($why === '' ? ['success' => true] : ['success' => false, 'message' => $why]), ['Content-Type' => 'application/json'] + $headers);
    }
    if ($why === 'code') {
        // It sends to this address again, so the browser has to name the page it comes from (from_site_page()). Not an error yet: 200.
        return new Response(200, form_code_page($a, $values), ['Content-Type' => 'text/html; charset=UTF-8', 'Referrer-Policy' => 'same-origin',
            'Content-Security-Policy' => str_replace("form-action 'none'", "form-action 'self'; img-src data:", $headers['Content-Security-Policy'])] + $headers);
    }
    return new Response($status, form_reply_page($a, is_array($values) ? $values : [], $why === ''), ['Content-Type' => 'text/html; charset=UTF-8'] + $headers);
}

/** The language of the page a form was sent from, for the page that answers it. */
function form_lang(Admin $a, array $values): string
{
    return is_string($values['_lang'] ?? null) && $a->value('SELECT 1 FROM languages WHERE code = ?', [$values['_lang']]) ? $values['_lang'] : $a->defaultLang();
}

/** A page of form.php: $html in it, already escaped. */
function form_page(Admin $a, string $lang, string $html): string
{
    $site = (string) $a->value("SELECT value FROM settings WHERE key = 'siteName'") ?: 'Home';
    return '<!doctype html><html lang="' . esc($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . esc($site) . '</title><style>body{max-width:36rem;margin:15vh auto;padding:0 16px;font:17px/1.6 system-ui,sans-serif}'
        . 'img{display:block;margin:0 0 16px;border:1px solid #ccd2dd;border-radius:8px}input,button{padding:9px 14px;font:inherit}</style></head><body>' . $html . "</body></html>\n";
}

/**
 * The page a form without a 验证码 of its own (no JavaScript, or a template that has none) gets when it is sent: the
 * picture, and what the visitor wrote in hidden fields, sent on with the digits. So every form works with it.
 */
function form_code_page(Admin $a, array $values): string
{
    $lang = form_lang($a, $values);
    $w = system_words($lang);
    $new = captcha_new($a);
    $html = '<form method="post"><p>' . esc(($values['_code'] ?? '') === '' ? $w['code'] : $w['code_wrong']) . '</p><input type="hidden" name="_token" value="' . esc($new['token']) . '">';
    foreach ($values as $k => $v) if (is_string($v) && mb_check_encoding($v, 'UTF-8') && !in_array($k, ['_token', '_code'], true)) $html .= '<input type="hidden" name="' . esc((string) $k) . '" value="' . esc($v) . '">';
    return form_page($a, $lang, $html . '<img src="' . $new['image'] . '" alt="" width="150" height="50"><input name="_code" aria-label="' . esc($w['code']) . '" inputmode="numeric" autocomplete="off" maxlength="'
        . CAPTCHA_DIGITS . '" size="8" required autofocus> <button>' . esc($w['send']) . '</button></form>');
}

/** The page a form sent without JavaScript gets: the site's own words for sent or not sent, and the way back. */
function form_reply_page(Admin $a, array $values, bool $ok): string
{
    $setting = fn (string $k) => (string) $a->value('SELECT value FROM settings WHERE key = ?', [$k]);
    $lang = form_lang($a, $values);
    // Back to the page the form was on when it is a page of the site: the admin's address links to no other site.
    $base = rtrim($setting('siteUrl'), '/');
    $page = is_string($values['_page'] ?? null) ? $values['_page'] : '';
    $back = $base !== '' && str_starts_with($page, "$base/") && preg_match('#^https?://[^\s<>"\'\\\\]{1,300}\z#', $page) ? $page : $setting('siteUrl');
    // A label of the 标签 page, else the theme's own word.
    $key = $ok ? 'form.success' : 'form.error';
    $text = $a->value('SELECT value FROM ui_strings WHERE key = ? AND lang = ?', [$key, $lang]);
    if ($text === false) {
        try {
            $text = theme_words("{$a->paths['template']}/" . $a->theme(), [$lang], $a->defaultLang())[$lang][$key] ?? '';
        } catch (RuntimeException) {
            $text = '';
        }
    }
    $mail = $setting('email');
    $site = $setting('siteName') ?: 'Home';
    return form_page($a, $lang, '<p>' . esc((string) $text) . (!$ok && $mail !== '' ? ' <a href="mailto:' . esc($mail) . '">' . esc($mail) . '</a>' : '') . '</p>'
        . ($back !== '' ? '<p><a href="' . esc($back) . '">' . esc($site) . '</a></p>' : ''));
}

/** When the daily mail is due next: the first time set after the last one went (or after the time was set). */
function inbox_next(array $cfg, int $last): int
{
    $at = (int) strtotime("today {$cfg['time']}", $last);
    return $at > $last ? $at : (int) strtotime("tomorrow {$cfg['time']}", $last);
}

/** Whether the daily mail is due: switched on, its time passed since the last one, and not just tried in vain. */
function inbox_due(array $cfg, int $now, int $last, int $tried): bool
{
    return $cfg['digest'] && preg_match(INBOX_TIME, $cfg['time']) && $now >= inbox_next($cfg, $last) && $now - $tried >= INBOX_RETRY;
}

/**
 * The daily mail of 表单留言, when due or, with $force, now: the messages not mailed yet, oldest first (at most
 * INBOX_MAIL_MAX), go in one mail to the recipients of 邮件通知 and are then marked as mailed, so none goes twice.
 * Returns how many went (0: none waiting), or null when it was not due or another request is sending it. What kept the
 * mail from going is kept for the admin's page and thrown; it is tried again after INBOX_RETRY seconds.
 */
function inbox_digest(Admin $a, bool $force = false): ?int
{
    $dir = $a->paths['inbox'];
    if (!is_file(own_db($a, 'inbox'))) return 0; // no message has come yet
    $db = inbox($a);
    $lock = @fopen("$dir/digest.lock", 'c');
    if (!$lock) return null;
    try {
        if (!flock($lock, LOCK_EX | LOCK_NB)) return null;
        $now = $a->now();
        if (!$force && !inbox_due($a->config('forms'), $now, (int) inbox_meta($db, 'digest_last'), (int) inbox_meta($db, 'digest_tried'))) return null;
        $rows = inbox_query($db, 'SELECT * FROM messages WHERE mailed IS NULL ORDER BY id LIMIT ' . INBOX_MAIL_MAX)->fetchAll();
        try {
            if ($rows) {
                $cfg = $a->config('mail');
                if ($cfg['host'] === '' || $cfg['to'] === '') throw new RuntimeException('「扩展 › 邮件通知」还没有填好邮件服务器和收件人。');
                $waiting = (int) inbox_query($db, 'SELECT count(*) FROM messages WHERE mailed IS NULL')->fetchColumn();
                $full = inbox_nearly_full($db);
                send_mail($a, $cfg, count($rows) . ' 条新的表单留言', '网站上的自定义表单收到了新的留言，按收到的先后排在下面。全部留言在后台「扩展 › 表单留言」里。'
                    . ($waiting > count($rows) ? "\n这封邮件放不下的还有 " . ($waiting - count($rows)) . ' 条，下次一起发。' : '')
                    . ($full ? "\n后台已经存了 $full 条留言，最多存 " . INBOX_LIMITS['kept'] . ' 条。存满以后，每来一条新的就自动删掉最旧的一条，要保留的请先抄下来。' : ''), inbox_mail_text($a, $rows));
                inbox_query($db, 'UPDATE messages SET mailed = ? WHERE id IN (' . implode(', ', array_map('intval', array_column($rows, 'id'))) . ')', [$now]);
            }
        } catch (Throwable $e) {
            inbox_set($db, ['digest_tried' => $now, 'digest_error' => $e->getMessage()]);
            throw $e;
        }
        inbox_set($db, ['digest_last' => $now, 'digest_ran' => $now, 'digest_sent' => count($rows), 'digest_tried' => 0, 'digest_error' => '']);
        return count($rows);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** How many messages are kept, once that is near the most kept (INBOX_LIMITS), from which on the oldest go; else null. */
function inbox_nearly_full(PDO $db): ?int
{
    $n = (int) inbox_query($db, 'SELECT count(*) FROM messages')->fetchColumn();
    return $n >= INBOX_LIMITS['kept'] * 0.9 ? $n : null;
}

/** The messages of the daily mail as the visitors wrote them, each under its form, time and page, in the mail's language. */
function inbox_mail_text(Admin $a, array $rows): string
{
    $lang = $a->config('basic')['lang'];
    $t = Translator::for($lang);
    $colon = $lang === 'zh' ? '：' : ': ';
    $sp = $lang === 'zh' ? '' : ' '; // after a label's colon: message() trims the space its English ends with
    $forms = inbox_forms($a, $lang);
    $out = [];
    foreach ($rows as $i => $m) {
        $f = $forms[$m['form']] ?? ['name' => $m['form'], 'labels' => []];
        $lines = ['———— ' . ($i + 1) . ' / ' . count($rows) . ' ————', $t->message('表单：') . "$sp{$f['name']} ({$m['form']})", $t->message('时间：') . $sp . date('Y-m-d H:i', (int) $m['created'])];
        if ($m['page'] !== '') $lines[] = $t->message('页面：') . $sp . $m['page'];
        $lines[] = $t->message('IP 地址：') . $sp . $m['ip'];
        $lines[] = '';
        foreach (json_decode($m['data'], true) ?: [] as $key => $value) {
            if ((string) $value === '') continue;
            $label = $f['labels'][$key] ?? $key;
            // A value of more lines is indented, so a visitor cannot write lines that look like the mail's own.
            $lines[] = str_contains((string) $value, "\n") ? $label . rtrim($colon) . "\n    " . str_replace("\n", "\n    ", (string) $value) : "$label$colon$value";
        }
        $out[] = implode("\n", $lines);
    }
    return implode("\n\n", $out);
}

/** Every form by its code: its name, and the names of its fields in $lang (else the site's default language's). */
function inbox_forms(Admin $a, string $lang): array
{
    $out = [];
    foreach ($a->all('SELECT code, name FROM forms ORDER BY id') as $f) $out[$f['code']] = ['name' => $f['name'], 'labels' => []];
    foreach ($a->all("SELECT f.code, ff.key, i.label FROM form_field_i18n i JOIN form_fields ff ON ff.id = i.field_id JOIN forms f ON f.id = ff.form_id
        WHERE i.label <> '' ORDER BY i.lang = ? DESC, i.lang = ? DESC", [$lang, $a->defaultLang()]) as $r) {
        $out[$r['code']]['labels'][$r['key']] ??= $r['label'];
    }
    return $out;
}

/** How many messages each form has (code => count), [] before the first one. */
function inbox_counts(Admin $a): array
{
    if (!is_file(own_db($a, 'inbox'))) return [];
    return array_column(inbox_query(inbox($a), 'SELECT form, count(*) AS n FROM messages GROUP BY form')->fetchAll(), 'n', 'form');
}

// ---- 扩展 › 表单留言 ----

/** The messages, newest first, of every form or of one (?form=), and the settings of receiving and mailing them. */
function page_messages(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    $db = inbox($a);
    $code = $req->get('form');
    [$where, $args] = $code !== '' ? ['WHERE form = ?', [$code]] : ['', []];
    $pager = pager($req, (int) inbox_query($db, "SELECT count(*) FROM messages $where", $args)->fetchColumn());
    $forms = inbox_forms($a, $a->uiLang());
    $rows = [];
    foreach (inbox_query($db, "SELECT * FROM messages $where ORDER BY id DESC LIMIT " . PAGE_SIZE . " OFFSET {$pager['offset']}", $args) as $m) {
        $values = [];
        foreach (json_decode($m['data'], true) ?: [] as $k => $v) if ((string) $v !== '') $values[] = ['label' => $forms[$m['form']]['labels'][$k] ?? $k, 'value' => (string) $v];
        $rows[] = $m + ['form_name' => $forms[$m['form']]['name'] ?? $m['form'], 'values' => $values,
            'summary' => mb_strimwidth(implode(' / ', array_map(fn ($v) => one_line($v['value']), array_slice($values, 0, 3))), 0, 90, '…')];
    }
    $cfg = $a->config('forms');
    $mail = $a->config('mail');
    $meta = fn (string $k) => inbox_meta($db, $k);
    return $a->view('messages', ['rows' => $rows, 'pager' => $pager, 'code' => $code, 'forms' => $forms, 'errors' => $errors,
        'form' => $form ?? ['url' => (string) $a->value("SELECT value FROM settings WHERE key = 'formUrl'")] + $cfg,
        'suggest' => inbox_url_hint($req), 'mail_ready' => $mail['host'] !== '' && $mail['to'] !== '', 'mail_to' => $mail['to'],
        'waiting' => (int) inbox_query($db, 'SELECT count(*) FROM messages WHERE mailed IS NULL')->fetchColumn(),
        'full' => inbox_nearly_full($db), 'kept_max' => INBOX_LIMITS['kept'],
        'next' => inbox_next($cfg, (int) $meta('digest_last')), 'ran' => (int) $meta('digest_ran'), 'sent' => $meta('digest_sent'),
        'tried' => (int) $meta('digest_tried'), 'error' => $meta('digest_error')], $errors ? 422 : 200);
}

/**
 * The address of mili/public/form.php (or $file next to it) on this admin's host, where the project's folder is the web
 * root: /form.php (mili/router.php, the root .htaccess and web.config). '' where the admin's folder is the root of a
 * subdomain of its own: the forms then go to a subdomain bound to mili/public, which the admin cannot know.
 */
function inbox_url_hint(Request $req, string $file = 'form.php'): string
{
    $dir = rtrim(str_replace('\\', '/', dirname($req->script)), '/'); // the admin's folder: /admin, or '' at the root
    return $dir === '' ? '' : ($req->https ? 'https' : 'http') . "://$req->host" . rtrim(str_replace('\\', '/', dirname($dir)), '/') . "/$file";
}

/**
 * Saves 接收地址, a setting of the site (the theme's forms send to it, so the site is built again), 验证码 and the daily mail.
 * The first mail at a new time goes at that time, not at once for a time already past today.
 */
function do_messages_config(Admin $a, Request $req): Response
{
    $form = ['url' => one_line($req->input('url')), 'code' => $req->input('code') === '1' ? 1 : 0, 'digest' => $req->input('digest') === '1' ? 1 : 0, 'time' => one_line($req->input('time'))];
    $errors = [];
    if ($form['url'] !== '' && (strlen($form['url']) > 300 || !preg_match(FORM_URL, $form['url']))) $errors['url'] = '请填写 /form.php，或者 http:// 或 https:// 开头的网址，例如 ' . (inbox_url_hint($req) ?: 'http://form.example.com/form.php');
    if (!preg_match(INBOX_TIME, $form['time'])) $errors['time'] = '请填写时间，例如 09:00。';
    if ($errors) return page_messages($a, $req, $form, $errors);
    if ($form['url'] !== (string) $a->value("SELECT value FROM settings WHERE key = 'formUrl'")) {
        $a->change($form['url'] === '' ? '清空了表单的接收地址' : "表单的接收地址改为 {$form['url']}", fn () => $form['url'] === ''
            ? $a->run("DELETE FROM settings WHERE key = 'formUrl'")
            : $a->setSetting('formUrl', $form['url']));
    }
    $saved = $a->config('forms');
    $a->setConfig('forms', $form);
    if ($form['digest'] !== $saved['digest'] || $form['time'] !== $saved['time']) inbox_set(inbox($a), ['digest_last' => $a->now()]);
    $a->log('config', ($form['digest'] ? "修改了表单留言的设置：每天汇总发送，时间 {$form['time']}" : '修改了表单留言的设置：不汇总发送') . ($form['code'] ? '，要填验证码' : '，不用填验证码'));
    $a->flash('ok', '表单留言的设置已经保存。');
    return Response::redirect('?r=messages');
}

/** 现在发送: the daily mail at once, with every message not mailed yet. */
function do_messages_send(Admin $a, Request $req): Response
{
    try {
        $n = inbox_digest($a, true);
        if ($n === null) {
            $a->flash('error', '另一个请求正在发送留言，请稍后刷新本页看结果。');
        } elseif ($n === 0) {
            $a->flash('ok', '没有要发送的留言。');
        } else {
            $a->log('mail', "发送了 $n 条表单留言");
            $a->flash('ok', "$n 条留言已经发给 " . $a->config('mail')['to'] . '。');
        }
    } catch (Throwable $e) {
        $a->log('mail', '表单留言没有发出：' . $e->getMessage());
        $a->flash('error', '留言没有发出：' . $e->getMessage());
    }
    return Response::redirect('?r=messages');
}

/** Deletes the ticked messages (ids[]), or the one of a row's own button (?id=). */
function do_messages_delete(Admin $a, Request $req): Response
{
    $ids = array_values(array_unique(array_filter(array_map(fn ($v) => is_string($v) ? (int) $v : 0, $req->list('ids') ?: [$req->get('id')]))));
    $back = '?' . http_build_query(array_filter(['r' => 'messages', 'form' => $req->get('form'), 'page' => $req->get('page')]));
    if (!$ids) {
        $a->flash('error', '没有勾选留言。先在左边勾选，再点删除。');
        return Response::redirect($back);
    }
    $n = inbox_query(inbox($a), 'DELETE FROM messages WHERE id IN (' . implode(', ', $ids) . ')')->rowCount();
    $a->log('change', "删除了 $n 条表单留言");
    $a->flash('ok', "已删除 $n 条留言。");
    return Response::redirect($back);
}
