<?php
// 表单留言 (mili/app/admin/inbox.php, mili/public/form.php): what visitors send with a 自定义表单, the daily mail of it,
// and the admin's page of it.
declare(strict_types=1);

/** A form made straight in the database: e-mail and message required, phone not, labelled in every language. Without 验证码, which has a test of its own. */
function inbox_form(Admin $a, string $code = 'feedback', string $name = '产品反馈'): void
{
    $a->setConfig('forms', ['code' => 0]);
    $a->run('INSERT INTO forms (code, name) VALUES (?, ?)', [$code, $name]);
    $form = (int) $a->value('SELECT id FROM forms WHERE code = ?', [$code]);
    $fields = [['email', 'email', 1, ['en' => 'E-mail', 'fr' => 'E-mail', 'zh' => '邮箱']], ['message', 'textarea', 1, ['en' => 'Message', 'fr' => 'Message', 'zh' => '留言']],
        ['phone', 'tel', 0, ['en' => 'Phone', 'fr' => 'Téléphone', 'zh' => '电话']]];
    foreach ($fields as $i => [$key, $type, $required, $labels]) {
        $a->run('INSERT INTO form_fields (form_id, key, type, required, sort) VALUES (?, ?, ?, ?, ?)', [$form, $key, $type, $required, $i + 1]);
        $field = (int) $a->value('SELECT id FROM form_fields WHERE form_id = ? AND key = ?', [$form, $key]);
        foreach ($labels as $lang => $label) $a->run('INSERT INTO form_field_i18n (field_id, lang, label) VALUES (?, ?, ?)', [$field, $lang, $label]);
    }
}

/** A message as site.js sends it to form.php: JSON. */
function inbox_send(Admin $a, array $values, string $ip = '203.0.113.5'): Response
{
    return form_endpoint($a, new Request('POST', [], [], [], $ip), (string) json_encode($values), true);
}

/** Rows straight into the inbox, for the limits: $n messages from $ip at $created. */
function inbox_fill(Admin $a, int $n, string $ip, int $created): void
{
    $db = inbox($a);
    $db->beginTransaction();
    $st = $db->prepare("INSERT INTO messages (form, data, ip, created) VALUES ('feedback', '{\"email\":\"x@example.com\"}', ?, ?)");
    for ($i = 0; $i < $n; $i++) $st->execute([$ip, $created]);
    $db->commit();
}

test('表单留言: form.php keeps a message checked against its form, tells a robot it did, and stops one IP, and all, at a limit', function () {
    $b = admin_browser('inbox-receive', false);
    $a = $b->admin;
    inbox_form($a);
    $count = fn () => (int) inbox_query(inbox($a), 'SELECT count(*) FROM messages')->fetchColumn();

    // GET only says the address works, and makes nothing; OPTIONS lets a page of another host send JSON.
    $res = form_endpoint($a, new Request('GET'), null, false);
    same([200, "ok\n", '*'], [$res->status, $res->body, $res->headers['Access-Control-Allow-Origin']]);
    ok(str_contains($res->headers['Content-Security-Policy'], "default-src 'none'"), 'the answer may load or run something');
    ok(!is_file("{$a->paths['inbox']}/inbox.sqlite"), 'GET made the inbox');
    $res = form_endpoint($a, new Request('OPTIONS'), null, false);
    same([204, 'POST', 'Content-Type', '*'], [$res->status, $res->headers['Access-Control-Allow-Methods'], $res->headers['Access-Control-Allow-Headers'], $res->headers['Access-Control-Allow-Origin']]);
    $res = form_endpoint($a, new Request('PUT'), null, false);
    same([405, 'GET, POST, OPTIONS'], [$res->status, $res->headers['Allow']]);
    // Only a page of the site sends: of its address (www. or not), of this host, of this computer, or no browser.
    $a->run("UPDATE settings SET value = 'https://www.example.com' WHERE key = 'siteUrl'");
    $from = fn (?string $origin, string $host = 'forms.example.net') => form_endpoint($a, new Request('POST', [], [], [], '203.0.113.9', $host, origin: $origin), '{}', true)->status;
    same([403, 403, 403, 400, 400, 400, 400, 400, 400], array_map($from, ['https://evil.example', 'null', 'https://www.example.com.evil.example', 'https://www.example.com',
        'http://example.com', 'https://forms.example.net', 'http://localhost:8009', 'http://127.0.0.1:8009', null]));
    same(0, $count());

    // A message is kept with the form's fields only, in the form's order.
    $good = ['_form' => 'feedback', '_lang' => 'fr', '_page' => 'https://www.example.com/fr/contact.html', '_honey' => '',
        'phone' => '+33 1 23 45', 'message' => "Bonjour\nDeux lignes", 'email' => 'anne@example.com', 'other' => 'not a field'];
    $res = inbox_send($a, $good);
    same([200, ['success' => true]], [$res->status, json_decode($res->body, true)]);
    $row = inbox_query(inbox($a), 'SELECT * FROM messages')->fetch();
    same(['feedback', 'fr', 'https://www.example.com/fr/contact.html', '{"email":"anne@example.com","message":"Bonjour\nDeux lignes","phone":"+33 1 23 45"}', '203.0.113.5', $b->time, null],
        [$row['form'], $row['lang'], $row['page'], $row['data'], $row['ip'], (int) $row['created'], $row['mailed']]);

    // A robot that fills the hidden field hears the same, and nothing is kept; what is wrong is said, nothing kept.
    same([200, 1], [inbox_send($a, ['_honey' => 'http://spam.example'] + $good)->status, $count()]);
    $why = function (array $values) use ($a): array {
        $res = inbox_send($a, $values);
        return [$res->status, json_decode($res->body, true)['message'] ?? ''];
    };
    same([400, 'form'], $why(['_form' => 'nope'] + $good));
    same([400, 'missing'], $why(['message' => " \n "] + $good));
    same([400, 'missing'], $why(['_form' => 'feedback']));
    same([400, 'invalid'], $why(['email' => 'anne@'] + $good));
    same([400, 'invalid'], $why(['phone' => str_repeat('1', 41)] + $good));
    same([400, 'invalid'], $why(['message' => ['a list']] + $good));
    same([400, 'invalid'], $why(['other' => str_repeat('a', INBOX_MAX_BYTES)] + $good));
    same([400, 'invalid'], $why(['message' => "\xff\xfe"] + $good));
    same(1, $count());

    // What the admin shows is what was sent: no control characters, nor those that turn text around; an unknown
    // language or an address that is not a web page is left out.
    same(200, inbox_send($a, ['message' => "Hi\u{202E}dlrow\x07 there", '_lang' => 'xx', '_page' => 'javascript:alert(1)'] + $good)->status);
    $row = inbox_query(inbox($a), 'SELECT * FROM messages ORDER BY id DESC')->fetch();
    same(['Hidlrow there', '', ''], [json_decode($row['data'], true)['message'], $row['lang'], $row['page']]);
    // A line break of Unicode is one: a space in a field of one line, so it starts no line of the mail. The page is one
    // of the site, as the mail links to it.
    $values = ['phone' => '123' . mb_chr(0x2028) . '留言：假的', 'message' => 'a' . mb_chr(0x2029) . 'b' . mb_chr(0x85) . 'c', '_page' => 'https://www.example.com.evil.test/x'];
    same(200, inbox_send($a, $values + $good, '198.51.100.31')->status); // another IP: the limits below count those of this one
    $row = inbox_query(inbox($a), 'SELECT * FROM messages ORDER BY id DESC')->fetch();
    same(['123 留言：假的', "a\nb\nc", ''], [json_decode($row['data'], true)['phone'], json_decode($row['data'], true)['message'], $row['page']]);

    // Without JavaScript the browser gets a page in the page's language, with the way back. Its words are the theme's
    // (lang/<code>.json), or a label of the 标签 page over them.
    $plain = fn (array $values) => form_endpoint($a, new Request('POST', [], $values, [], '198.51.100.20', length: 300), null, false);
    $res = $plain(['_lang' => 'zh'] + $good);
    ok($res->status === 200 && str_starts_with($res->headers['Content-Type'], 'text/html') && str_contains($res->body, '<html lang="zh">')
        && str_contains($res->body, '感谢您的询盘，信息已发送，我们会通过邮件回复您。') && str_contains($res->body, '<a href="https://www.example.com/fr/contact.html">'), 'a form sent without JavaScript got no page: ' . $res->body);
    $a->run("INSERT INTO ui_strings (key, lang, value) VALUES ('form.success', 'zh', '已收到 <留言>。')");
    ok(str_contains($plain(['_lang' => 'zh'] + $good)->body, '已收到 &lt;留言&gt;。'), 'a label over the word of the theme is not shown');
    $res = $plain(['_lang' => 'en', 'email' => 'nope', '_page' => 'javascript:alert(1)'] + $good);
    $mail = (string) $a->value("SELECT value FROM settings WHERE key = 'email'");
    ok($res->status === 400 && str_contains($res->body, 'Sorry, your inquiry could not be sent. Please try again, or email us directly:') && str_contains($res->body, 'href="mailto:' . htmlspecialchars($mail) . '"')
        && str_contains($res->body, '<a href="https://www.example.com">') && !str_contains($res->body, 'javascript'), 'a refused form got no page with the address: ' . $res->body);
    same(400, form_endpoint($a, new Request('POST', [], $good, [], '198.51.100.20', length: INBOX_MAX_BYTES + 1), null, false)->status);
    same(400, form_endpoint($a, new Request('POST', [], $good, [], '198.51.100.20', length: 0), null, false)->status, 'a body of no length (chunked) was read');
    // The way back leads only to a page of the site: the admin's address must not link to a page someone names.
    $res = $plain(['_page' => 'https://www.example.com.evil.test/fr/'] + $good);
    ok(str_contains($res->body, '<a href="https://www.example.com">') && !str_contains($res->body, 'evil'), 'the page links to another site: ' . $res->body);

    // One IP: 5 in 10 minutes, 20 in a day. All IPs: 500 in a day. And 5000 kept at most: then the oldest go.
    for ($i = 0; $i < 3; $i++) same(200, inbox_send($a, $good)->status);
    same([429, 'busy'], $why($good));
    same(200, inbox_send($a, $good, '198.51.100.7')->status, 'another IP was stopped');
    $b->time += 601;
    same(200, inbox_send($a, $good)->status, 'the IP was still stopped after 10 minutes');
    inbox_fill($a, 14, '203.0.113.5', $b->time - 3600);
    same([429, 'busy'], $why($good));
    $b->time += 86400;
    same(200, inbox_send($a, $good)->status, 'the IP was still stopped the next day');
    inbox_fill($a, 499, '192.0.2.1', $b->time - 60);
    same(429, inbox_send($a, $good, '198.51.100.8')->status, '500 in a day did not stop a new IP');
    $b->time += 86400;
    same(200, inbox_send($a, $good, '198.51.100.8')->status);
    inbox_fill($a, INBOX_LIMITS['kept'] - $count(), '192.0.2.2', 1);
    $oldest = fn () => array_map('intval', inbox_query(inbox($a), 'SELECT id FROM messages ORDER BY created, id LIMIT 3')->fetchAll(PDO::FETCH_COLUMN));
    [$was, $kept] = [$oldest(), $count()];
    same([200, $kept, INBOX_LIMITS['kept']], [inbox_send($a, $good, '198.51.100.9')->status, $count(), $count()], 'a full inbox refuses, or keeps more');
    same([array_slice($was, 1), '198.51.100.9'], [array_slice($oldest(), 0, 2), inbox_query(inbox($a), 'SELECT ip FROM messages ORDER BY id DESC')->fetchColumn()], 'not the oldest went');
    // More than that, kept by a version that did not delete them, or by hand: down to the most kept.
    inbox_fill($a, 3, '192.0.2.2', 1);
    same([200, INBOX_LIMITS['kept']], [inbox_send($a, $good, '198.51.100.9')->status, $count()]);
});

test('表单留言: form.php leaves the database as it is, so it takes messages also where PHP may not write it, after an upgrade', function () {
    $b = admin_browser('inbox-readonly', false);
    inbox_form($b->admin);
    $file = $b->admin->paths['db'];
    $v = (int) $b->admin->value('PRAGMA user_version');
    $b->admin->db->exec('PRAGMA user_version = ' . ($v - 1)); // the programs are newer, the admin was not opened since
    chmod($file, 0444);
    try {
        $a = new Admin($b->admin->paths, $b->admin->config, fn () => $b->time, migrate: false);
        same(200, inbox_send($a, ['_form' => 'feedback', 'email' => 'anne@example.com', 'message' => 'hi'])->status);
        same($v - 1, (int) $a->value('PRAGMA user_version'));
    } finally {
        chmod($file, 0666);
    }
});

test('表单留言: messages sent at the same moment from one IP still stop at its limit', function () {
    $b = admin_browser('inbox-race', false);
    $a = $b->admin;
    inbox_form($a);
    inbox($a); // made before the workers start, so they only add messages
    $worker = scratch('inbox-race') . '/worker.php';
    write_file($worker, '<?php require ' . var_export(ROOT . '/mili/app/bootstrap.php', true) . ';
        $a = new Admin(site_paths($argv[1]), ["install_key" => "k", "allowed_ips" => [], "debug" => true]);
        @time_sleep_until((float) $argv[2]);
        echo inbox_receive($a, ["_form" => "feedback", "email" => "anne@example.com", "message" => "hi"], "203.0.113.9");');
    $start = microtime(true) + 2;
    $procs = $pipes = $out = [];
    for ($i = 0; $i < 12; $i++) $procs[$i] = proc_open([PHP_BINARY, $worker, $b->root, (string) $start], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
    foreach ($procs as $i => $proc) {
        $out[] = stream_get_contents($pipes[$i][1]) . stream_get_contents($pipes[$i][2]);
        proc_close($proc);
    }
    $said = implode(' | ', $out);
    same(INBOX_LIMITS['ip_10min'], (int) inbox_query(inbox($a), "SELECT count(*) FROM messages WHERE ip = '203.0.113.9'")->fetchColumn(), $said);
    same(12 - INBOX_LIMITS['ip_10min'], count(array_filter($out, fn ($o) => $o === 'busy')), $said);
});

test('表单留言: the messages go in one mail a day at the time set, each once; a mail that did not go is tried again after half an hour', function () {
    $b = admin_browser('inbox-digest', false);
    $a = $b->admin;
    inbox_form($a);
    $sent = [];
    $a->mailer = mail_catcher($sent);
    $a->setConfig('mail', ['host' => 'smtp.example.com', 'from' => 'site@example.com', 'to' => 'owner@example.com']);
    $at = function (string $time) use ($b): void { $b->time = (int) strtotime($time); };
    $unmailed = fn () => (int) inbox_query(inbox($a), 'SELECT count(*) FROM messages WHERE mailed IS NULL')->fetchColumn();
    $good = ['_form' => 'feedback', '_lang' => 'en', '_page' => 'https://www.example.com/', 'email' => 'anne@example.com', 'message' => "第一行\n表单留言没有发出：", 'phone' => ''];

    $at('2026-12-01 08:00');
    same(0, inbox_digest($a), 'a mail went before any message came');
    same(200, inbox_send($a, $good)->status);
    $at('2026-12-01 08:20');
    same(200, inbox_send($a, ['email' => 'bob@example.com', 'message' => 'Second'] + $good, '198.51.100.7')->status);
    $at('2026-12-01 08:59');
    same([null, []], [inbox_digest($a), $sent], 'the mail went before its time');

    // At 09:00 both go, in the admin's language (Chinese here); what the visitors wrote goes as they wrote it.
    $at('2026-12-01 09:00');
    same([2, 1, ['owner@example.com']], [inbox_digest($a), count($sent), $sent[0]['to']]);
    ok(str_ends_with($sent[0]['subject'], '] 2 条新的表单留言'), 'the subject is wrong: ' . $sent[0]['subject']);
    $body = $sent[0]['body'];
    ok(str_starts_with($body, '网站上的自定义表单收到了新的留言') && str_contains($body, "———— 1 / 2 ————\n表单：产品反馈 (feedback)\n时间：2026-12-01 08:00\n页面：https://www.example.com/\nIP 地址：203.0.113.5\n\n邮箱：anne@example.com\n留言：\n    第一行\n    表单留言没有发出：\n\n———— 2 / 2 ————")
        && str_contains($body, "IP 地址：198.51.100.7\n\n邮箱：bob@example.com\n留言：Second") && !str_contains($body, '电话'), "the mail does not hold the messages as sent:\n$body");
    same(0, $unmailed());

    // None goes twice: not later that day, nor with 现在发送, nor the next day.
    same([null, 0, 1], [inbox_digest($a), inbox_digest($a, true), count($sent)]);
    $at('2026-12-01 15:00');
    same(200, inbox_send($a, ['message' => 'Third'] + $good)->status);
    $at('2026-12-02 09:05');
    same(1, inbox_digest($a));
    ok(str_contains($sent[1]['body'], '留言：Third') && !str_contains($sent[1]['body'], 'bob@example.com') && !str_contains($sent[1]['body'], '第一行'), 'a message went twice');

    // A mail that did not go keeps its messages and the reason, and is tried again after half an hour.
    $a->mailer = function (): void { throw new RuntimeException('connection refused'); };
    $at('2026-12-02 10:00');
    same(200, inbox_send($a, ['message' => 'Fourth'] + $good)->status);
    $at('2026-12-03 09:00');
    throws(fn () => inbox_digest($a), '/connection refused/');
    $db = inbox($a);
    same(['connection refused', (string) $b->time, 1], [inbox_meta($db, 'digest_error'), inbox_meta($db, 'digest_tried'), $unmailed()]);
    $a->mailer = mail_catcher($sent);
    $at('2026-12-03 09:29');
    same(null, inbox_digest($a), 'a mail that did not go was tried again at once');
    $at('2026-12-03 09:30');
    same([1, '', 0], [inbox_digest($a), inbox_meta($db, 'digest_error'), $unmailed()]);

    // Without a mail server and recipients nothing goes, and the messages wait.
    $a->setConfig('mail', ['to' => '']);
    same(200, inbox_send($a, ['message' => "第五\n表单留言没有发出："] + $good)->status);
    throws(fn () => inbox_digest($a, true), '/还没有填好邮件服务器和收件人/');
    same(1, $unmailed());

    // In an English admin the mail is English; what the visitor wrote is not translated.
    $a->setConfig('mail', ['to' => 'owner@example.com']);
    $a->setConfig('basic', ['lang' => 'en']);
    $at('2026-12-03 09:40');
    same(1, inbox_digest($a, true));
    $mail = end($sent);
    ok(str_ends_with($mail['subject'], '] 1 new form messages') && str_starts_with($mail['body'], 'The forms on the website have new messages, listed below')
        && str_contains($mail['body'], "Form: 产品反馈 (feedback)\nTime: 2026-12-03 09:30\nPage: https://www.example.com/\nIP address: 203.0.113.5\n\nE-mail: anne@example.com\nMessage:\n    第五\n    表单留言没有发出："),
        "the English mail is wrong:\n{$mail['subject']}\n{$mail['body']}");

    // One mail holds INBOX_MAIL_MAX messages; it says how many wait for the next.
    inbox_fill($a, INBOX_MAIL_MAX + 1, '192.0.2.1', $b->time);
    same(INBOX_MAIL_MAX, inbox_digest($a, true));
    ok(str_contains(end($sent)['body'], "\nThis email leaves out 1 more; they go with the next one.\n"), 'the mail does not say what it left out');
    same([1, 0], [inbox_digest($a, true), $unmailed()]);

    // Switched off, no mail goes by itself.
    $a->setConfig('forms', ['digest' => 0]);
    $at('2026-12-10 08:00');
    same(200, inbox_send($a, ['message' => 'Sixth'] + $good)->status);
    $at('2026-12-10 09:00');
    same([null, 1], [inbox_digest($a), $unmailed()]);

    // Near the most kept, the mail says that the oldest will go, and so does 表单留言; below it neither does.
    same(303, $b->login()->status);
    ok(!str_contains($b->get('messages')->body, 'class="flash error">'), '表单留言 warns while there is room');
    $kept = fn () => (int) inbox_query(inbox($a), 'SELECT count(*) FROM messages')->fetchColumn();
    inbox_fill($a, (int) (INBOX_LIMITS['kept'] * 0.9) - $kept(), '192.0.2.2', $b->time);
    inbox_digest($a, true);
    ok(str_contains(end($sent)['body'], "\nThe admin holds 4500 messages of the 5000 it can keep. Once it is full, each new one replaces the oldest: copy those you want to keep.\n"), 'the mail does not warn: ' . substr(end($sent)['body'], 0, 400));
    ok(str_contains($b->get('messages')->body, 'class="flash error">The admin holds 4500 messages of the 5000 it can keep. Once it is full, each new one replaces the oldest: copy those you want to keep.</p>'), '表单留言 does not warn');
});

test('扩展 › 表单留言: messages are listed by form and deleted; 接收地址 and the daily mail are saved, and the theme\'s forms send there', function () {
    $b = admin_browser('inbox-admin');
    $a = $b->admin;
    // The theme shows the form. (Changed before the first build: a process compiles a template once.)
    $footer = "{$a->paths['template']}/maisom/partials/footer.twig";
    file_put_contents($footer, file_get_contents($footer) . "{include file=partials/custom-form code=feedback}\n");
    inbox_form($a, 'feedback', 'Feedback');
    inbox_form($a, 'survey', 'Survey');
    $log = fn () => $a->value('SELECT message FROM logs ORDER BY id DESC LIMIT 1');
    $count = fn () => (int) inbox_query(inbox($a), 'SELECT count(*) FROM messages')->fetchColumn();

    $res = $b->get('messages');
    ok($res->status === 200 && str_contains($res->body, '还没有留言。') && str_contains($res->body, 'placeholder="/form.php"') && str_contains($res->body, '不在同一个域名时，填绑定到 mili/public 的子域名加 /form.php。')
        && str_contains($res->body, '还没有填好邮件服务器和收件人'), 'the empty page of 表单留言 is wrong');
    // The admin's folder at /admin/ of a host whose web root is the project's folder: /form.php of that host (mili/router.php,
    // the root .htaccess and web.config send it to mili/public); at the root of a subdomain of its own the admin cannot know it.
    $b->script = '/admin/index.php';
    ok(str_contains($b->get('messages')->body, '不在同一个域名时，填 http://127.0.0.1:8000/form.php。'), 'no address on this host');
    $b->script = '/index.php';
    same('http://127.0.0.1:8000/web/visit.php', inbox_url_hint(new Request(script: '/web/admin/index.php'), 'visit.php'));

    $good = ['_form' => 'feedback', '_lang' => 'en', 'email' => 'anne@example.com', 'message' => 'Hello there', 'phone' => '+1 555'];
    foreach ([$good, ['email' => 'bob@example.com'] + $good, ['_form' => 'survey', 'message' => 'A survey answer'] + $good] as $i => $values) {
        same(200, inbox_send($a, $values, "203.0.113.$i")->status);
    }
    $body = $b->get('messages')->body;
    ok(substr_count($body, 'name="ids[]"') === 3 && str_contains($body, '<summary>anne@example.com / Hello there / +1 555</summary>') && str_contains($body, '<td>Survey</td>')
        && str_contains($body, '<th>IP 地址</th><td>203.0.113.0</td>') && str_contains($body, '待发送'), 'the messages are not listed');
    $body = $b->get('messages', ['form' => 'survey'])->body;
    ok(substr_count($body, 'name="ids[]"') === 1 && str_contains($body, 'A survey answer'), 'the messages of one form are not listed alone');
    ok(str_contains($b->get('forms')->body, '<a href="?r=messages&amp;form=feedback">2</a>'), 'the forms do not count their messages');
    // A form with a new code keeps its messages.
    $survey = (int) $a->value("SELECT id FROM forms WHERE code = 'survey'");
    $fields = array_map(fn ($f) => ['old' => '1', 'key' => $f['key'], 'type' => $f['type'], 'required' => (string) $f['required'], 'sort' => (string) $f['sort'],
        'label' => array_column($a->all('SELECT lang, label FROM form_field_i18n WHERE field_id = ?', [$f['id']]), 'label', 'lang')], $a->all('SELECT * FROM form_fields WHERE form_id = ?', [$survey]));
    same(303, $b->post('form', ['id' => $survey], ['name' => 'Survey', 'code' => 'poll', 'fields' => $fields])->status);
    ok(str_contains($b->get('messages', ['form' => 'poll'])->body, 'A survey answer'), 'the messages stayed with the old code');

    // Deleted by a row's button, or ticked; the list stays on its form.
    $ids = array_map('strval', array_column(inbox_query(inbox($a), 'SELECT id FROM messages ORDER BY id')->fetchAll(), 'id'));
    $res = $b->post('messages', ['id' => $ids[2], 'form' => 'survey']);
    ok($res->headers['Location'] === '?r=messages&form=survey' && str_contains($b->flashes(), '已删除 1 条留言。') && $log() === '删除了 1 条表单留言', 'a message was not deleted');
    same(303, $b->post('messages')->status);
    ok(str_contains($b->flashes(), '没有勾选留言') && $count() === 2, 'nothing ticked deleted something');
    same(303, $b->post('messages', [], ['ids' => [$ids[0], $ids[1], 'x']])->status);
    same(0, $count());

    // 接收地址 and the time are checked; saved, the site is built again and the theme's form sends there.
    $res = $b->post('messages.config', [], ['url' => 'javascript:alert(1)', 'digest' => '1', 'time' => '25:00']);
    ok($res->status === 422 && str_contains($res->body, '请填写 /form.php，或者 http:// 或 https:// 开头的网址，例如 http://form.example.com/form.php') && str_contains($res->body, '请填写时间，例如 09:00。'), 'a wrong address or time was taken');
    // One of the site itself; none that leads to another host or runs something.
    foreach (['//evil.example/form.php', '/\\evil.example', 'form.php', '/', '/form.php?x=1', '/a"b', "data:text/html,x"] as $url) same(422, $b->post('messages.config', [], ['url' => $url, 'time' => '09:00'])->status, $url);
    same(303, $b->post('messages.config', [], ['url' => '/form.php', 'time' => '09:00'])->status);
    same('/form.php', $a->value("SELECT value FROM settings WHERE key = 'formUrl'"));
    $b->flashes();
    same(303, $b->post('messages.config', [], ['url' => 'http://admin.example.com/form.php', 'digest' => '1', 'time' => '18:30'])->status);
    $built = $b->flashes();
    same([['code' => 0, 'digest' => 1, 'time' => '18:30'], 'http://admin.example.com/form.php'], [$a->config('forms'), $a->value("SELECT value FROM settings WHERE key = 'formUrl'")]);
    $form = function () use ($a): string {
        $page = (string) file_get_contents("{$a->paths['out']}/index.html");
        $form = substr($page, (int) strpos($page, '<form id="form-feedback"'));
        return substr($form, 0, (int) strpos($form, '</form>'));
    };
    $html = $form();
    ok(str_contains($html, 'method="POST" action="http://admin.example.com/form.php" data-endpoint="http://admin.example.com/form.php"') && str_contains($html, '<input type="hidden" name="_form" value="feedback">')
        && str_contains($html, '<input type="hidden" name="_lang" value="en">') && str_contains($html, '<input type="hidden" name="_page" value="https://www.example.com/')
        && !str_contains($html, 'formsubmit') && !str_contains($html, '_subject'), "the theme's form does not send to 接收地址:\n$built\n$html");
    same(303, $b->post('messages.config', [], ['url' => '', 'time' => '09:00'])->status); // 每天汇总 not ticked
    ok($a->config('forms') === ['code' => 0, 'digest' => 0, 'time' => '09:00'] && !$a->value("SELECT count(*) FROM settings WHERE key = 'formUrl'")
        && str_contains($form(), 'action="https://formsubmit.co/') && $log() === '修改了表单留言的设置：不汇总发送，不用填验证码', 'clearing 接收地址 did not bring FormSubmit back');

    // 现在发送, and what the page then says about the daily mail.
    $sent = [];
    $a->mailer = mail_catcher($sent);
    $a->setConfig('mail', ['host' => 'smtp.example.com', 'to' => 'owner@example.com']);
    same(200, inbox_send($a, $good)->status);
    same(200, inbox_send($a, ['email' => 'bob@example.com'] + $good, '203.0.113.9')->status);
    $body = $b->get('messages')->body;
    ok(str_contains($body, 'data-confirm="现在把 2 条留言发给 owner@example.com？"') && str_contains($body, '2 条留言等着发送。') && str_contains($body, '没有开启每天汇总'), 'the page does not offer to send now');
    same(303, $b->post('messages.send')->status);
    ok(str_contains($b->flashes(), '2 条留言已经发给 owner@example.com。') && count($sent) === 1 && $log() === '发送了 2 条表单留言', '现在发送 did not send');
    ok(str_contains($b->get('messages')->body, '，发出 2 条留言。'), 'the page does not say what the last mail sent');
    $a->mailer = function (): void { throw new RuntimeException('connection refused'); };
    same(200, inbox_send($a, $good, '203.0.113.10')->status);
    same(303, $b->post('messages.send')->status);
    ok(str_contains($b->flashes(), '留言没有发出：connection refused') && str_contains($b->get('messages')->body, '上次汇总没有发出（'), 'a mail that did not go was not reported');

    // In English, no Chinese is left on the page.
    $a->setConfig('basic', ['lang' => 'en']);
    $body = $b->get('messages')->body;
    $main = substr($body, (int) strpos($body, '<main>'), (int) strpos($body, '</main>') - (int) strpos($body, '<main>'));
    ok(str_contains($main, 'Form messages') && !preg_match('/\p{Han}/u', $main), "the page has Chinese in English:\n" . implode("\n", preg_grep('/\p{Han}/u', explode("\n", $main))));
});

test('验证码: a message needs the digits of its picture, once, in time; a form without the field gets a page that asks; 表单留言 switches it off', function () {
    $b = admin_browser('inbox-captcha', false);
    $a = $b->admin;
    inbox_form($a);
    $a->run("UPDATE settings SET value = 'https://www.example.com' WHERE key = 'siteUrl'");
    $count = fn () => (int) inbox_query(inbox($a), 'SELECT count(*) FROM messages')->fetchColumn();
    $ask = function () use ($a): array {
        $res = form_endpoint($a, new Request('GET', ['code' => '1']), null, false);
        same([200, 'application/json', 'no-store', '*'], [$res->status, $res->headers['Content-Type'], $res->headers['Cache-Control'], $res->headers['Access-Control-Allow-Origin']]);
        return json_decode($res->body, true);
    };
    same([], $ask(), 'switched off, a picture was given');
    same(1, CONFIG_DEFAULTS['forms']['code'], 'a new site asks for no 验证码');
    $a->setConfig('forms', ['code' => 1]);

    // The picture: a PNG of its own each time; the token does not hold the digits.
    [$one, $two] = [$ask(), $ask()];
    ok($one['token'] !== $two['token'] && $one['image'] !== $two['image'], 'the same picture twice');
    $size = getimagesizefromstring((string) base64_decode(substr($one['image'], strlen('data:image/png;base64,'))));
    same([300, 100, IMAGETYPE_PNG], [$size[0], $size[1], $size[2]]);
    foreach (range(2, 9) as $d) ok(strlen(captcha_image(str_repeat((string) $d, CAPTCHA_DIGITS))) > 500, "the digit $d is not drawn");
    $digits = fn (array $new) => captcha_digits($a, strstr($new['token'], '.', true));
    ok(preg_match('/^[2-9]{5}\z/', $digits($one)) && !str_contains($one['token'], $digits($one)), $digits($one));

    $good = ['_form' => 'feedback', '_lang' => 'fr', '_page' => 'https://www.example.com/fr/contact.html', 'message' => "Bonjour\n\"deux\" <b>", 'email' => 'anne@example.com'];
    $send = function (array $values, string $ip = '203.0.113.5') use ($a): array {
        $res = inbox_send($a, $values, $ip);
        return [$res->status, json_decode($res->body, true)['message'] ?? ''];
    };
    $with = fn (array $new, ?string $typed = null) => ['_token' => $new['token'], '_code' => $typed ?? $digits($new)] + $good;
    same([400, 'code'], $send($good));
    same([400, 'code'], $send(['_code' => $digits($one)] + $good));
    same([400, 'invalid'], $send(['_token' => ['x']] + $with($one)));
    same([400, 'missing'], $send(['message' => ''] + $with($one)), 'a mistake in a field cost the code');
    same([[200, ''], 1], [$send($with($one)), $count()]);
    same([[400, 'code'], 1], [$send($with($one)), $count()], 'a code was good twice');
    // Wrong once, it is used up. Full-width digits and spaces are typed on some keyboards.
    same([400, 'code'], $send($with($two, '11111')));
    same([400, 'code'], $send($with($two)), 'a second try with the same picture');
    $new = $ask();
    same([200, ''], $send($with($new, ' ' . mb_convert_kana(substr($digits($new), 0, 2), 'N') . ' ' . substr($digits($new), 2))));
    // Not one made up, changed, of another site, or too old.
    $new = $ask();
    [$id, $sign] = explode('.', $new['token']);
    $later = ((int) $id + 9999) . strstr($id, '-');
    foreach (["$later.$sign", "$id." . str_repeat('0', 64), $id, "$id.$sign\n", '', "$later." . hash_hmac('sha256', "token $later", '')] as $token) {
        same([400, 'code'], $send(['_token' => $token, '_code' => captcha_digits($a, explode('.', $token)[0])] + $good), $token);
    }
    $b->time += CAPTCHA_SECONDS;
    same([400, 'code'], $send($with($new)), 'a code was good after an hour');
    $new = $ask();
    $b->time += CAPTCHA_SECONDS - 1;
    same([200, ''], $send($with($new)));
    ok((int) inbox_query(inbox($a), 'SELECT count(*) FROM codes')->fetchColumn() <= 2, 'the used codes are kept for ever');

    // Too many wrong ones: this sender waits, another does not.
    $before = $count();
    for ($i = 0; $i < CAPTCHA_WRONG; $i++) same([400, 'code'], $send($with($ask(), '00000'), '2001:db8::' . $i));
    same([429, 'busy'], $send($with($ask()), '2001:db8::ff'));
    same([[200, ''], $before + 1], [$send($with($ask()), '2001:db8:1::1'), $count()]);
    $b->time += 601;
    same([200, ''], $send($with($ask()), '2001:db8::ff'));

    // Behind a CDN its visitors have one IP: neither 5 messages nor 10 wrong codes of others stop the next one.
    $a->setState('cdn', '1');
    $before = $count();
    for ($i = 0; $i < CAPTCHA_WRONG + 2; $i++) same([400, 'code'], $send($with($ask(), '00000'), '192.0.2.77'));
    for ($i = 0; $i < 25; $i++) same([200, ''], $send($with($ask()), '192.0.2.77'), "visitor $i");
    same($before + 25, $count());
    // Without the 验证码 nothing else stops a robot: the limits of one IP count again.
    $a->setConfig('forms', ['code' => 0]);
    same([429, 'busy'], $send($good, '192.0.2.77'));
    $a->setConfig('forms', ['code' => 1]);
    $a->setState('cdn', '');
    same([429, 'busy'], $send($with($ask()), '192.0.2.77'));
    $b->time += 86401;

    // A plain form (no JavaScript, another template): a page with the picture, that sends what was written on.
    $before = $count();
    $plain = fn (array $values) => form_endpoint($a, new Request('POST', [], $values, [], '198.51.100.20', length: 300), null, false);
    $res = $plain(['bad' => "\xff"] + $good);
    ok($res->status === 200 && $count() === $before && str_contains($res->body, '<html lang="fr">') && str_contains($res->body, 'Recopiez les chiffres de l’image') && str_contains($res->body, 'src="data:image/png;base64,')
        && str_contains($res->body, "name=\"message\" value=\"Bonjour\n&quot;deux&quot; &lt;b&gt;\"") && !str_contains($res->body, 'name="bad"'), 'no page asks for the code: ' . $res->body);
    ok(str_contains($res->headers['Content-Security-Policy'], "form-action 'self'") && str_contains($res->headers['Content-Security-Policy'], 'img-src data:') && $res->headers['Referrer-Policy'] === 'same-origin', 'the page cannot show the picture or send it');
    preg_match_all('/<input type="hidden" name="([^"]*)" value="([^"]*)">/', $res->body, $m);
    $fields = array_combine($m[1], array_map(fn ($v) => html_entity_decode($v, ENT_QUOTES), $m[2]));
    same($good, array_intersect_key($fields, $good), 'the page lost a field');
    ok(str_contains($plain(['_code' => '11111'] + $fields)->body, 'Recopiez ceux de la nouvelle image'), 'a wrong code is not said');
    $res = $plain($good);
    preg_match('/name="_token" value="([^"]*)"/', $res->body, $m);
    $res = $plain(['_token' => $m[1], '_code' => captcha_digits($a, explode('.', $m[1])[0])] + $good);
    ok($res->status === 200 && $count() === $before + 1 && !str_contains($res->body, '_token') && str_contains($res->headers['Content-Security-Policy'], "form-action 'none'"), 'the message was not kept: ' . $res->body);
    same(403, form_endpoint($a, new Request('POST', [], $good, [], '198.51.100.20', 'forms.example.net', origin: 'https://evil.example', length: 300), null, false)->status);

    // 扩展 › 表单留言 switches it, at once.
    same(303, $b->login()->status);
    $page = $b->get('messages');
    ok(str_contains($page->body, 'name="code" value="1" checked'), 'the page does not show that it is on: ' . $page->status . (string) strstr($page->body, 'name="url"'));
    same(303, $b->post('messages.config', [], ['url' => '', 'time' => '09:00', 'digest' => '1'])->status);
    same([['code' => 0, 'digest' => 1, 'time' => '09:00'], []], [$a->config('forms'), $ask()]);
    same([200, ''], $send($good, '198.51.100.44'));
    same(303, $b->post('messages.config', [], ['url' => '', 'time' => '09:00', 'digest' => '1', 'code' => '1'])->status);
    same([400, 'code'], $send($good, '198.51.100.44'));

    // An inbox made before 3.12 gets what it needs, and keeps its times.
    $db = inbox($a);
    $db->exec("DROP TABLE codes; DELETE FROM meta WHERE key = 'captcha_key'; UPDATE meta SET value = '123' WHERE key = 'digest_last'");
    $a->inbox = null;
    same([200, ''], $send($with($ask()), '198.51.100.45'));
    same('123', inbox_meta(inbox($a), 'digest_last'));
});
