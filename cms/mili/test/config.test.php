<?php
// 配置 (its four tabs), each account's own look and language (the icons at the top right), 开发手册, and the English
// admin. Uses Browser, admin_browser(), upload(), field_id() and entry_form() of admin.test.php.

/** An entry of the model product, the one the photo tests upload to. */
function some_product(Admin $a): int
{
    return (int) $a->value("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' ORDER BY e.id LIMIT 1");
}

/** A stand-in for smtp_send() that keeps each mail in $sent. */
function mail_catcher(array &$sent): Closure
{
    return function (array $cfg, array $to, string $subject, string $body) use (&$sent) { $sent[] = compact('cfg', 'to', 'subject', 'body'); };
}

test('基础配置: the look, the colours, the language and building after a save are kept; a wrong choice is refused', function () {
    $b = admin_browser('config-basic');
    $a = $b->admin;
    $b->buildsOnSave(false);
    $res = $b->post('config', [], ['theme' => 'pink', 'accent' => 'pink', 'lang' => 'fr', 'auto_build' => '1']);
    same(422, $res->status);
    foreach (['请选择一种界面。', '请选择一种配色。', '请选择一种语言。'] as $error) ok(str_contains($res->body, $error), "no error $error for a wrong choice");
    ok(str_contains($b->get('config')->body, '<span class="mock" data-accent="teal" aria-hidden="true">'), 'no sample of a colour scheme');
    same(CONFIG_DEFAULTS['basic'], $a->config('basic'));
    same(0, CONFIG_DEFAULTS['basic']['auto_build'], 'a new site builds after every save');

    same('?r=config', $b->post('config', [], ['theme' => 'dark', 'accent' => 'teal', 'lang' => 'en'])->headers['Location']); // auto_build not ticked
    same(['theme' => 'dark', 'accent' => 'teal', 'lang' => 'en', 'auto_build' => 0, 'baidu_push' => ''], $a->config('basic'));
    ok(str_contains($b->flashes(), '基础配置已经保存'), 'no message that it was saved');
    ok(str_contains($b->get('home')->body, '<html lang="en" data-theme="dark" data-accent="teal">'), 'the admin did not change its look, colours and language');
    same('config', $a->value('SELECT type FROM logs ORDER BY id DESC LIMIT 1'));

    // Off, a save leaves the site as it is; on, it builds again.
    $id = some_product($a);
    $form = entry_form($a, $id);
    $form['f']['title']['en'] = 'Not built yet';
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    ok(!str_contains($b->flashes(), '网站已经更新'), 'the site was built with 保存以后自动生成网站 off');
    $b->post('config', [], ['theme' => 'light', 'lang' => 'zh', 'auto_build' => '1']);
    same('teal', $a->config('basic')['accent'], 'a form without the colours changed them'); // an older form
    $b->flashes();
    $form['f']['title']['en'] = 'Built now';
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    ok(str_contains($b->flashes(), '网站已经更新'), 'the site was not built with 保存以后自动生成网站 on');
});

test('the icons at the top right: each account picks its own look, colours and language, then returns to a page of this admin only', function () {
    $b = admin_browser('prefs');
    $a = $b->admin;
    same('?r=columns', $b->post('prefs', [], ['lang' => 'en', 'back' => '?r=columns'])->headers['Location']);
    same('?r=entry&id=3', $b->post('prefs', [], ['theme' => 'dark', 'back' => '?r=entry&id=3'])->headers['Location']);
    same('?r=home', $b->post('prefs', [], ['accent' => 'purple', 'back' => '?r=home'])->headers['Location']);
    same(['ui_theme' => 'dark', 'ui_accent' => 'purple', 'ui_lang' => 'en'], $a->one("SELECT ui_theme, ui_accent, ui_lang FROM users WHERE username = 'owner'"));
    $page = $b->get('columns')->body;
    ok(str_contains($page, '<html lang="en" data-theme="dark" data-accent="purple">'), 'the choice did not change the page');
    ok(str_contains($page, '<button name="accent" value="purple" aria-current="true">'), 'the menu does not show the colours chosen');

    // Another account still follows 基础配置.
    $a->run('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)', ['second', password_hash('another good password', PASSWORD_DEFAULT), 'x']);
    $other = new Browser($b->root);
    same(303, $other->login('second', 'another good password')->status);
    ok(str_contains($other->get('home')->body, '<html lang="zh-CN" data-theme="light" data-accent="navy">'), "one account's choice changed another's");
    $b->post('config', [], ['theme' => 'light', 'accent' => 'red', 'lang' => 'zh']);
    ok(str_contains($other->get('home')->body, 'data-accent="red"'), 'an account without its own colours does not follow 基础配置');
    ok(str_contains($b->get('home')->body, 'data-accent="purple"'), "基础配置 overrode an account's own colours");

    // A wrong value changes nothing, and the way back is never another site or a page that is not one.
    foreach (['https://evil.example/?r=home', '//evil.example/?r=columns', 'javascript:alert(1)', '?r=nope', '?r=prefs', '?r[]=columns', ''] as $back) {
        same('?r=home', $b->post('prefs', [], ['theme' => 'pink', 'accent' => 'pink', 'lang' => 'xx', 'back' => $back])->headers['Location'], "back to $back");
    }
    same(['ui_theme' => 'dark', 'ui_accent' => 'purple', 'ui_lang' => 'en'], $a->one("SELECT ui_theme, ui_accent, ui_lang FROM users WHERE username = 'owner'"));
});

test('安全配置: the sign-in limit, how long it locks and the idle time are the ones saved', function () {
    $b = admin_browser('config-security');
    $a = $b->admin;
    $res = $b->post('config.security', [], ['login_limit' => '2', 'login_minutes' => '5', 'idle_minutes' => '10.5']);
    same(422, $res->status);
    ok(str_contains($res->body, '请填写整数，范围 3–20。') && str_contains($res->body, '请填写整数，范围 5–720。'), 'no error for a number out of range');
    same(CONFIG_DEFAULTS['security'], $a->config('security'));
    same('?r=config.security', $b->post('config.security', [], ['login_limit' => '3', 'login_minutes' => '5', 'idle_minutes' => ' 10 ', 'pw_min' => '12'])->headers['Location']);
    same(['login_limit' => 3, 'login_minutes' => 5, 'idle_minutes' => 10, 'tie_ip' => 0, 'allow_ips' => '', 'deny_ips' => '', 'pw_min' => 12, 'pw_letters_digits' => 0, 'pw_case' => 0, 'pw_symbol' => 0], $a->config('security'));

    $b->time += 10 * 60 - 5;
    same(200, $b->get('home')->status);
    $b->time += 10 * 60 + 1;
    same('?r=login', $b->get('home')->headers['Location']);
    ok(str_contains($b->flashes(), '没有操作超过 10 分钟'), 'not signed out after 10 idle minutes');

    $b->ip = '198.51.100.7';
    foreach (range(1, 3) as $n) ok(str_contains($b->login('owner', 'a wrong guess!')->body, '用户名或密码不对'), "try $n was refused for the wrong reason");
    ok(str_contains($b->login()->body, '登录失败的次数太多，请 5 分钟后再试。'), 'not locked after 3 wrong passwords');
    $b->time += 5 * 60 + 1;
    same(303, $b->login()->status, 'still locked after 5 minutes');
});

test('密码策略: every new password is at least as long as 安全配置 says, never under 8, and has what its boxes ask for', function () {
    // The rule itself: 12 unless set, never under 8 whatever is saved; each box refuses what lacks its kind.
    same('密码至少要 12 个字符。', password_problem('eleven char', 'eleven char', CONFIG_DEFAULTS['security']));
    same('密码至少要 8 个字符。', password_problem('kq7#vbn', 'kq7#vbn', ['pw_min' => 3]));
    same(null, password_problem('kq7#vbnz', 'kq7#vbnz', ['pw_min' => 8]));
    ok(str_contains((string) password_problem('iloveyou', 'iloveyou', ['pw_min' => 8]), '太常见'), 'a common 8-character password was accepted');
    $all = ['pw_min' => 8, 'pw_letters_digits' => 1, 'pw_case' => 1, 'pw_symbol' => 1];
    foreach (['only letters here' => '字母和数字', '2048 13579 2468' => '字母和数字', 'lower case 42' => '大写字母和小写字母', 'NoSymbolHere42' => '符号', '数字7和Aa也算字母' => '符号'] as $pw => $why) {
        ok(str_contains((string) password_problem($pw, $pw, $all), $why), "\"$pw\" was not refused for lacking $why");
    }
    same(null, password_problem('Good one 4 me', 'Good one 4 me', $all));

    $b = admin_browser('password-policy');
    $a = $b->admin;
    $save = fn (array $form) => $b->post('config.security', [], $form + ['login_limit' => '5', 'login_minutes' => '15', 'idle_minutes' => '30']);
    $res = $save(['pw_min' => '7']);
    ok($res->status === 422 && str_contains($res->body, '请填写整数，范围 8–64。'), 'a shortest password under 8 was saved');
    same(12, $a->config('security')['pw_min']);
    same(303, $save(['pw_min' => '8', 'pw_letters_digits' => '1', 'pw_case' => '1', 'pw_symbol' => '1'])->status);
    same(['pw_min' => 8, 'pw_letters_digits' => 1, 'pw_case' => 1, 'pw_symbol' => 1], array_intersect_key($a->config('security'), $all));
    ok(str_contains($a->value("SELECT message FROM logs WHERE type = 'config' ORDER BY id DESC LIMIT 1"), '密码至少 8 个字符、字母和数字都要有、大小写字母都要有、要有符号。'), 'the log does not tell the policy');

    // The pages that set a password say the rule and ask for it.
    $page = $b->get('account')->body;
    ok(str_contains($page, 'minlength="8"') && str_contains($page, '至少 8 个字符，字母和数字都要有，大小写字母都要有，要有符号。'), 'the account page does not tell the policy');
    $change = fn (string $pw) => $b->post('account', [], ['current' => 'correct horse battery', 'password' => $pw, 'password2' => $pw]);
    ok(str_contains($change('no digits Here!')->body, '密码要同时有字母和数字'), 'a password without digits was accepted');
    same(303, $change('Short 4 me')->status);
    ok(str_contains((new Browser($b->root))->get('reset')->body, 'minlength="8"'), '忘记密码 does not ask for the policy');

    $en = Translator::for('en');
    same('The password must be at least 8 characters.', $en->message('密码至少要 8 个字符。'));
    same('At least 8 characters, with letters and digits, with capital and small letters, with a symbol.', $en->message(password_policy($a)['hint']));
});

test('安全配置: the IP whitelist and blacklist decide who opens the admin; mili/config.php always does (localhost on PHP\'s own server only), and no list can shut out whoever saves it', function () {
    $b = admin_browser('config-ips', false);
    $b->ip = '2001:db8::1'; // in each whitelist below
    same(303, $b->login()->status);
    $a = $b->admin;
    $save = fn (Browser $who, string $allow, string $deny = '') => $who->post('config.security', [], ['login_limit' => '5', 'login_minutes' => '15', 'idle_minutes' => '30', 'pw_min' => '12', 'allow_ips' => $allow, 'deny_ips' => $deny]);
    $lists = fn () => array_intersect_key($a->config('security'), ['allow_ips' => 1, 'deny_ips' => 1]);
    $guest = new Browser($b->root);
    $status = function (string $ip) use ($guest) {
        $guest->ip = $ip;
        return $guest->get('login')->status;
    };

    // A word that is no IP address is named, and nothing is saved.
    $res = $save($b, "203.0.113.7\nnope 10.0.0.300", '203.0.113.0/24');
    ok($res->status === 422 && str_contains($res->body, '这些不是 IP 地址：nope、10.0.0.300。') && str_contains($res->body, '这些不是 IP 地址：203.0.113.0/24。'), 'a word that is no IP was saved');
    same(CONFIG_DEFAULTS['security'], $a->config('security'));

    // Each IP once, written the usual way; localhost, 127.0.0.1 and ::1 are dropped: on a host they may be a proxy.
    same('?r=config.security', $save($b, " 203.0.113.7，2001:0DB8:0000::0001\nlocalhost 127.0.0.1 ::1 203.0.113.7 ::ffff:192.0.2.9", '198.51.100.23、127.0.0.1')->headers['Location']);
    same(['allow_ips' => "203.0.113.7\n2001:db8::1\n192.0.2.9", 'deny_ips' => '198.51.100.23'], $lists());
    ok(str_contains($b->get('config.security')->body, "203.0.113.7\n2001:db8::1\n192.0.2.9</textarea>"), 'the whitelist is not shown as saved');
    same('修改了安全配置：登录失败 5 次锁定 15 分钟，30 分钟没有操作自动退出，白名单 3 个 IP，黑名单 1 个 IP，密码至少 12 个字符。网络地址变了不退出登录。', $a->value("SELECT message FROM logs WHERE type = 'config' ORDER BY id DESC LIMIT 1"));
    same([403, 403, 403, 200, 200, 200, 403, 403], array_map($status, ['127.0.0.1', '::1', '::ffff:127.0.0.1', '203.0.113.7', '2001:db8:0::1', '192.0.2.9', '198.51.100.23', '198.51.100.24']));
    ok(str_contains($guest->get('login')->body, '你现在的 IP 是 198.51.100.24'), 'the refusal does not name the IP');

    // Signed in from a listed IP, you cannot save lists that leave you out.
    $c = new Browser($b->root);
    $c->ip = '203.0.113.7';
    same(303, $c->login()->status);
    ok(str_contains($save($c, '203.0.113.8')->body, '白名单里没有你现在的 IP 203.0.113.7，这样保存以后，你自己就打不开后台了。'), 'a whitelist without its saver was saved');
    ok(str_contains($save($c, '203.0.113.7', '203.0.113.7')->body, '黑名单里有你现在的 IP 203.0.113.7'), 'a blacklist with its saver was saved');
    same(['allow_ips' => "203.0.113.7\n2001:db8::1\n192.0.2.9", 'deny_ips' => '198.51.100.23'], $lists());

    // The blacklist beats the whitelist, at once, also for whoever is signed in.
    same(303, $save($b, "203.0.113.7\n2001:db8::1", '203.0.113.7')->status);
    same(403, $c->get('home')->status);
    same([403, 200], array_map($status, ['203.0.113.7', '2001:db8::1']));
    // mili/config.php (FTP) is the way back in: its IPs beat the blacklist and add to the whitelist.
    $ftp = new Browser($b->root, ['allowed_ips' => ['203.0.113.7']]);
    foreach (['203.0.113.7' => 200, '2001:db8::1' => 200, '198.51.100.24' => 403] as $ip => $code) {
        $ftp->ip = $ip;
        same($code, $ftp->get('login')->status, $ip);
    }

    ok(str_contains($save($b, implode("\n", array_map(fn ($i) => '10.0.' . intdiv($i, 256) . '.' . $i % 256, range(0, 200))))->body, '白名单最多填 200 个 IP。'), '201 IPs were saved');
    same(303, $save($b, '', '')->status);
    same(200, $status('198.51.100.24'));
});

test('邮件通知: the password is kept sealed; a test mail goes out with what was saved; a wrong value saves nothing', function () {
    $b = admin_browser('config-mail');
    $a = $b->admin;
    $sent = [];
    $a->mailer = mail_catcher($sent);
    $form = ['host' => ' SMTP.Example.com ', 'port' => '465', 'secure' => 'ssl', 'user' => 'alerts@example.com', 'password' => 'p@ss wörd', 'from' => '',
        'to' => "boss@example.com；ops@example.com\nboss@example.com", 'on_lock' => '1', 'on_build' => '1'];
    same('?r=config.mail', $b->post('config.mail', [], $form)->headers['Location']);
    $saved = $a->config('mail');
    same(['smtp.example.com', 'boss@example.com, ops@example.com', 0, 1, 1], [$saved['host'], $saved['to'], $saved['on_login'], $saved['on_lock'], $saved['on_build']]);
    ok(!str_contains($a->state('config.mail'), 'p@ss'), 'the password was kept as typed');
    same('p@ss wörd', open_secret($a, $saved['password']));
    ok(!str_contains($b->get('config.mail')->body, 'p@ss'), 'the page shows the password');
    same([], $sent, 'a mail was sent without 发送测试邮件');

    // Left empty, the password stays; but it goes only where it was typed for: another server, port, encryption or
    // account needs it typed again.
    $form['password'] = '';
    $b->post('config.mail', [], $form);
    same($saved['password'], $a->config('mail')['password']);
    foreach (['host' => 'smtp.evil.example', 'port' => '25', 'secure' => 'none', 'user' => 'thief@example.com'] as $k => $v) {
        $res = $b->post('config.mail', [], [$k => $v, 'test' => '1'] + $form);
        ok($res->status === 422 && str_contains($res->body, '改了服务器、端口、加密方式或账号，请再填一次密码。'), "$k changed without the password");
    }
    same([$saved['password'], 'smtp.example.com'], [$a->config('mail')['password'], $a->config('mail')['host']]);
    same([], $sent, 'the password went to a server changed without it');

    $site = (string) $a->value("SELECT value FROM settings WHERE key = 'siteName'") ?: 'MILICMS';
    $b->flashes();
    same('?r=config.mail', $b->post('config.mail', [], ['test' => '1'] + $form)->headers['Location']);
    same(1, count($sent));
    same([['boss@example.com', 'ops@example.com'], 'p@ss wörd', 'smtp.example.com', "[$site] 测试邮件"], [$sent[0]['to'], $sent[0]['cfg']['password'], $sent[0]['cfg']['host'], $sent[0]['subject']]);
    ok(str_contains($sent[0]['body'], '这是一封测试邮件'), $sent[0]['body']);
    ok(str_contains($b->flashes(), '测试邮件已经发给 boss@example.com, ops@example.com'), 'no message that the test mail went out');

    // In the language of 基础配置, with no Chinese left.
    $a->setConfig('basic', ['lang' => 'en']);
    $b->post('config.mail', [], ['test' => '1'] + $form);
    same("[$site] Test email", $sent[1]['subject']);
    ok(!preg_match('/' . I18N_HAN . '/u', $sent[1]['subject'] . $sent[1]['body']), $sent[1]['body']);
    $a->setConfig('basic', ['lang' => 'zh']);

    // A failure is said and written to the log; what was typed is saved all the same.
    $a->mailer = fn () => throw new RuntimeException('连不上邮件服务器 smtp.example.com:465');
    $b->flashes();
    $b->post('config.mail', [], ['test' => '1', 'port' => '587', 'secure' => 'starttls', 'password' => 'p@ss wörd'] + $form);
    ok(str_contains($b->flashes(), '邮件通知已经保存，但测试邮件没有发出：连不上邮件服务器'), 'no message that the test mail failed');
    same(['mail', '测试邮件没有发出：连不上邮件服务器 smtp.example.com:465'], array_values($a->one('SELECT type, message FROM logs ORDER BY id DESC LIMIT 1')));
    same([587, 'starttls'], [$a->config('mail')['port'], $a->config('mail')['secure']]);

    // 忘记密码 clears it.
    $b->post('config.mail', [], ['forget_password' => '1'] + $form);
    same('', $a->config('mail')['password']);

    $before = $a->state('config.mail');
    foreach ([
        [['host' => 'smtp://smtp.example.com:465'], '请填写服务器的域名或 IP'],
        [['to' => 'a@example.com, not-an-address'], '这些不是邮箱地址：not-an-address'],
        [['to' => implode(',', array_map(fn ($n) => "u$n@example.com", range(1, 6)))], '收件人最多 5 个邮箱。'],
        [['port' => '70000'], '请填写整数，范围 1–65535。'],
        [['secure' => 'tls'], '请选择加密方式。'],
        [['user' => 'alerts'], '账号不是邮箱地址时，请填写发件人邮箱。'],
        [['from' => 'alerts at example'], '请填写一个邮箱地址。'],
        [['password' => "line\r\nbreak"], '密码不能换行'],
        [['host' => '', 'test' => '1'], '发送测试邮件要先填好服务器和收件人。'],
    ] as [$wrong, $error]) {
        $res = $b->post('config.mail', [], $wrong + $form);
        same(422, $res->status, $error);
        ok(str_contains($res->body, $error), "no error \"$error\"");
    }
    same($before, $a->state('config.mail'));
});

test('邮件通知 goes out when someone signs in, once when signing in is locked, and when a build after a save fails', function () {
    $b = admin_browser('notify');
    $a = $b->admin;
    $b->post('config.mail', [], ['host' => 'smtp.example.com', 'port' => '465', 'secure' => 'ssl', 'user' => 'alerts@example.com', 'password' => 'pw',
        'to' => 'boss@example.com', 'on_login' => '1', 'on_lock' => '1', 'on_build' => '1']);
    $b->post('config.security', [], ['login_limit' => '3', 'login_minutes' => '15', 'idle_minutes' => '30', 'pw_min' => '12']);
    $sent = [];
    $other = new Browser($b->root);
    $other->admin->mailer = mail_catcher($sent);
    $other->ip = '203.0.113.7';
    foreach (range(1, 5) as $n) $other->login('owner', 'a wrong guess!');
    same(['后台登录被锁定'], array_map(fn ($m) => substr($m['subject'], strpos($m['subject'], '] ') + 2), $sent), 'not one mail for the lock');
    ok(str_contains($sent[0]['body'], "账号：owner\nIP 地址：203.0.113.7"), $sent[0]['body']);
    // Locked from another IP in the same 15 minutes: written down, but not mailed again.
    $other->ip = '198.51.100.9';
    $other->login('owner', 'a wrong guess!');
    same(1, count($sent), 'a second mail in the same 15 minutes');
    same(1, (int) $a->value("SELECT count(*) FROM logs WHERE type = 'login_blocked' AND ip = '198.51.100.9'"));

    $other->device = $b->device; // the owner's own browser: others' failures do not lock it
    $other->ip = '127.0.0.1';
    same(303, $other->login()->status);
    same(2, count($sent));
    ok(str_contains($sent[1]['subject'], '有人登录了后台') && str_contains($sent[1]['body'], 'IP 地址：127.0.0.1'), $sent[1]['body']);

    $b->post('config.mail', [], ['host' => 'smtp.example.com', 'port' => '465', 'secure' => 'ssl', 'user' => 'alerts@example.com', 'to' => 'boss@example.com', 'on_build' => '1']);
    $other->post('logout');
    same(303, $other->login()->status);
    same(2, count($sent), 'a mail for an event that is switched off');

    $a->mailer = mail_catcher($sent);
    unlink("$b->root/template/maisom/assets/css/site.css");
    $id = some_product($a);
    $form = entry_form($a, $id);
    $form['f']['title']['en'] = 'Breaks the build';
    $b->flashes();
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    ok(str_contains($b->flashes(), '已经保存，但网站没有更新：有断链'), 'no message that the build failed');
    same(3, count($sent));
    ok(str_contains($sent[2]['subject'], '网站自动生成失败') && str_contains($sent[2]['body'], "账号：owner\n原因：有断链"), $sent[2]['body']);
});

test('添加水印: a photo uploaded to an entry gets the mark, an image or a text, where and as solid as set; the mark keeps its transparency', function () {
    $b = admin_browser('watermark');
    $a = $b->admin;
    $settings = ['enabled' => '1', 'type' => 'image', 'color' => '#ffffff', 'position' => 'br', 'size' => '20', 'opacity' => '100'];
    $res = $b->post('config.watermark', [], $settings);
    same(422, $res->status);
    ok(str_contains($res->body, '开启图片水印要先上传水印图片。'), 'turned on without a mark');
    same(CONFIG_DEFAULTS['watermark'], $a->config('watermark'));

    // The mark: a red block in the middle of a clear PNG, 200 × 100.
    $dir = scratch('watermark');
    $mark = imagecreatetruecolor(200, 100);
    imagealphablending($mark, false);
    imagesavealpha($mark, true);
    imagefill($mark, 0, 0, imagecolorallocatealpha($mark, 0, 0, 0, 127));
    imagefilledrectangle($mark, 50, 25, 149, 74, imagecolorallocate($mark, 255, 0, 0));
    imagepng($mark, "$dir/mark.png");
    same('?r=config.watermark', $b->post('config.watermark', [], $settings, ['image' => [upload("$dir/mark.png")]])->headers['Location']);
    $first = dirname($a->paths['db']) . '/' . $a->config('watermark')['file'];
    ok(is_file($first), 'the mark was not kept');
    ok(str_contains($b->get('config.watermark')->body, 'src="data:image/jpeg;base64,'), 'no preview');
    ok(str_contains($b->get('config.watermark')->body, '>添加水印</a>'), 'the tab is not called 添加水印');

    // A white photo of 1000 × 800: the mark is 20 % of its width, 200 × 100, 3 % of 800 = 24 px from the edges.
    $photo = imagecreatetruecolor(1000, 800);
    imagefill($photo, 0, 0, imagecolorallocate($photo, 255, 255, 255));
    imagejpeg($photo, "$dir/photo.jpg", 95);
    [$id, $field] = [some_product($a), field_id($a, 'product', 'photos')];
    $uploaded = function () use ($a, $b, $dir, $id, $field): GdImage {
        same(303, $b->post('photo.upload', ['id' => $id, 'field' => $field], ['defer_build' => '1'], ['photo' => [upload("$dir/photo.jpg")]])->status);
        return imagecreatefromstring(file_get_contents("{$a->paths['media']}/" . $a->value('SELECT file FROM media ORDER BY id DESC LIMIT 1')));
    };
    $rgb = fn (GdImage $img, int $x, int $y): array => array_slice(array_values(imagecolorsforindex($img, imagecolorat($img, $x, $y))), 0, 3);
    $red = fn (array $c) => $c[0] > 200 && $c[1] < 70 && $c[2] < 70;
    $white = fn (array $c) => min($c) > 230;

    $img = $uploaded();
    ok($red($rgb($img, 875, 725)), 'no mark at the bottom right: ' . json_encode($rgb($img, 875, 725)));
    ok($white($rgb($img, 786, 686)), 'the clear part of the mark is not clear: ' . json_encode($rgb($img, 786, 686)));
    ok($white($rgb($img, 124, 74)), 'a mark at the top left');

    // Half as solid, at the top left; the mark stays when no new one is chosen.
    $b->post('config.watermark', [], ['position' => 'tl', 'opacity' => '50'] + $settings);
    $img = $uploaded();
    $c = $rgb($img, 124, 74);
    ok($c[0] > 230 && $c[1] > 90 && $c[1] < 170, 'not a half solid mark at the top left: ' . json_encode($c));
    ok($white($rgb($img, 875, 725)), 'a mark still at the bottom right');

    // Off: no mark. A new mark replaces the file; removed, the file goes.
    $b->post('config.watermark', [], ['enabled' => ''] + $settings);
    ok($white($rgb($uploaded(), 875, 725)), 'a mark while 添加水印 is off');
    $b->post('config.watermark', [], ['enabled' => ''] + $settings, ['image' => [upload("$dir/mark.png")]]);
    $second = dirname($a->paths['db']) . '/' . $a->config('watermark')['file'];
    ok(is_file($second) && !is_file($first), 'the old mark was kept');
    $b->post('config.watermark', [], ['enabled' => '', 'remove_image' => '1'] + $settings);
    same('', $a->config('watermark')['file']);
    ok(!is_file($second), 'the removed mark was kept');

    // A text mark comes as the PNG admin.js drew from the text; here the red block stands in for it.
    $text = ['type' => 'text', 'text' => 'MAISOM', 'color' => '#FF0000'] + $settings;
    $drawing = 'data:image/png;base64,' . base64_encode(file_get_contents("$dir/mark.png"));
    foreach ([
        [['text' => ''], '开启文字水印要先填写水印文字。'],
        [[], '水印文字要由浏览器画成图片'],
        [['text_mark' => 'data:image/png;base64,***'], '水印文字没有画成图片，请再保存一次。'],
        [['text_mark' => 'data:image/png;base64,' . base64_encode('not a png')], '文件内容不是 JPG、PNG 或 WebP 图片。'],
        [['text_mark' => $drawing, 'color' => 'red'], '请选择文字的颜色。'],
        [['text_mark' => $drawing, 'text' => str_repeat('字', 41)], '水印文字最多 40 个字。'],
        [['text_mark' => $drawing, 'type' => 'video'], '请选择水印类型。'],
    ] as [$change, $message]) {
        $res = $b->post('config.watermark', [], $change + $text);
        ok($res->status === 422 && str_contains($res->body, $message), "no error: $message");
    }
    same('', $a->config('watermark')['text_file']);
    same([], glob(dirname($a->paths['db']) . '/watermark*'), 'a refused drawing was kept');
    same('?r=config.watermark', $b->post('config.watermark', [], ['text_mark' => $drawing] + $text)->headers['Location']);
    $wm = $a->config('watermark');
    ok($wm['type'] === 'text' && $wm['text'] === 'MAISOM' && $wm['color'] === '#ff0000' && is_file(dirname($a->paths['db']) . "/{$wm['text_file']}"), 'the text mark was not kept');
    ok(str_contains($b->get('config.watermark')->body, 'value="text" checked'), 'the page does not show the text type');
    $img = $uploaded();
    ok($red($rgb($img, 875, 725)) && $white($rgb($img, 124, 74)), 'no text mark at the bottom right');
    // Saved again without a new drawing, the same text keeps it; another text without one is refused.
    same(303, $b->post('config.watermark', [], $text)->status);
    same($wm['text_file'], $a->config('watermark')['text_file']);
    ok(str_contains($b->post('config.watermark', [], ['text' => 'MAISOM LTD'] + $text)->body, '水印文字要由浏览器画成图片'), 'a new text kept the old drawing');
    // Each type keeps its own mark; the image type has none now. Without text the drawing goes.
    ok(str_contains($b->post('config.watermark', [], ['type' => 'image'] + $text)->body, '开启图片水印要先上传水印图片。'), 'the image type used the text mark');
    same(303, $b->post('config.watermark', [], ['text' => '', 'enabled' => ''] + $text)->status);
    ok($a->config('watermark')['text_file'] === '' && !is_file(dirname($a->paths['db']) . "/{$wm['text_file']}"), 'the drawing of a removed text was kept');
});

test('开发手册: every tag with an example that the site templates accept, in Chinese and in English, and as Markdown', function () {
    $b = admin_browser('help');
    $res = $b->get('help');
    same(200, $res->status);
    foreach (['<title>开发手册', '{list scode=', '{site:siteName}', '{label:', 'scode=', 'data-help-search', 'data-copy', '<h2>关于 MILICMS</h2>', '小狗米莉', '<code>{site:phone}</code>', '给米莉买狗粮', 'src="assets/mili-wx.png"', 'src="assets/millie.svg"'] as $s) ok(str_contains($res->body, $s), "the manual lacks $s");
    // The Markdown, for an AI: the same manual with this site's names, as plain text.
    $md = $b->get('help', ['format' => 'md']);
    ok(str_starts_with($md->headers['Content-Type'] ?? '', 'text/plain') && str_starts_with($md->body, "# MILICMS 开发手册") && str_contains($md->body, "\n## 关于 MILICMS\n\nMILICMS 是一个定位企业展示型网站的开源网站管理系统") && str_contains($md->body, '`{label:'), 'the Markdown manual is wrong');
    $b->post('prefs', [], ['lang' => 'en', 'back' => '?r=help']);
    ok(str_contains($en = $b->get('help')->body, '<title>Developer manual') && str_contains($en, '<h2>About MILICMS</h2>') && str_contains($en, 'in memory of Mili') && str_contains($en, 'dog food for Mili'), 'the manual is not in English');
    ok(str_starts_with($b->get('help', ['format' => 'md'])->body, '# MILICMS developer manual'), 'the Markdown manual is not in English');
    // dev/doc/开发手册.md is the Markdown without the site's names: mili/tools/manual.php writes it again after help.php changes. The public repository has no dev/.
    if (is_dir(dirname(ROOT) . '/dev/doc')) same(help_markdown('zh'), file_get_contents(dirname(ROOT) . '/dev/doc/开发手册.md'));
    // So are the chapters of the 开发手册 section of the theme mili, which a save keeps as they are.
    $mili = json_decode(file_get_contents(ROOT . '/template/mili/theme.json'), true)['starter'];
    same(help_starter_entries('manual', array_column($mili['languages'], 'code')), array_values(array_filter($mili['entries'], fn ($e) => $e['column'] === 'manual')));
    foreach (help_chapters('en') as $c) same($c['body'], purify_details($c['body']));

    // Each example compiles in the sandbox of the site's templates, so the manual teaches nothing a build refuses.
    $twig = (fn () => $this->twig)->call(new Pages(__DIR__ . '/fixture/template/maisom', ['languages' => [], 'default_lang' => 'en', 'settings' => []]));
    $n = 0;
    foreach (require ROOT . '/mili/app/admin/help.php' as $s) foreach ($s['items'] as $i) {
        if (trim($i['example']) === '') continue;
        try {
            $twig->createTemplate(cms_tags($i['example'], ['price', 'content', 'specs', 'photos']))->unwrap()->ensureSecurityChecked();
        } catch (Throwable $e) {
            throw new RuntimeException("{$i['name']}: {$e->getMessage()}");
        }
        $n++;
    }
    ok($n >= 40, "only $n examples");
    throws(fn () => $twig->createTemplate('{{ [1]|shuffle|first }}')->unwrap()->ensureSecurityChecked(), '/shuffle/');
});

test('开发手册: the recipes of the cheat sheet for an AI are the files of the theme basic of the tests, which uses only the tags the sheet lists', function () {
    $items = array_merge(...array_column(require ROOT . '/mili/app/admin/help.php', 'items'));
    $n = 0;
    foreach ($items as $i) {
        if (!isset($i['file'])) continue;
        $file = trim((string) preg_replace('/^\{#.*?#\}\s*/s', '', str_replace("\r\n", "\n", (string) file_get_contents(__DIR__ . "/fixture/template/basic/{$i['file']}"))));
        same($file, trim($i['example']), "{$i['file']} is not the recipe of the manual: write the file into help.php again");
        $n++;
    }
    ok($n >= 8, "only $n recipes");
    // The tag words the sheet lists in both languages (`{site:code}` is site, `{if(condition)}` is if), without its last line of "anything else".
    $listed = [];
    foreach ($items as $i) {
        if (empty($i['tags'])) continue;
        foreach ($i['text'] as $text) {
            foreach (explode("\n", $text) as $line) {
                if (str_starts_with($line, '别的') || str_starts_with($line, 'Anything else')) continue;
                preg_match_all('/`\{([a-z]+)[:}\s(]/', $line, $m);
                $listed = array_merge($listed, $m[1]);
            }
        }
    }
    $listed = array_unique($listed);
    ok(count($listed) >= 15, 'the tags of the sheet were not read: ' . implode(' ', $listed));
    $used = [];
    foreach ([...glob(__DIR__ . '/fixture/template/basic/pages/*.twig'), ...glob(__DIR__ . '/fixture/template/basic/partials/*.twig')] as $f) {
        preg_match_all('/\{\/?([a-z]+)(?=[\s:}|(])|\[([a-z]+):/', (string) preg_replace('/\{#.*?#\}/s', '', (string) file_get_contents($f)), $m);
        $used = array_merge($used, array_filter($m[1]), array_filter($m[2]));
    }
    same([], array_values(array_diff(array_unique($used), $listed)), 'basic uses a tag the cheat sheet does not list');
});

test('English: every Chinese text of the admin has its English, and a message put together from pieces reads right', function () {
    $en = Translator::for('en');
    same([], array_keys(array_diff_key(i18n_template_texts(admin_twig(new Translator(), fn () => ''), ROOT . '/mili/views'), $en->dict)));
    same([], array_keys(array_diff_key(i18n_php_texts([ROOT . '/mili/app']), $en->messages)));
    same('Signed out after 30 idle minutes. Sign in again.', $en->message('没有操作超过 30 分钟，已经自动退出，请重新登录。'));
    same('Too many wrong passwords. Try again in 15 minutes.', $en->message('登录失败的次数太多，请 15 分钟后再试。'));
    same('These are not email addresses: x, y', $en->message('这些不是邮箱地址：x、y'));
    same(['Delete ', 'Delete '], [$en->markup('删除'), $en->markup('删除 ')]); // the English's own space, not two
    same('Saved, but the website was not updated: There are broken links. See the Dashboard for the reason.', $en->message('已经保存，但网站没有更新：有断链。原因见仪表盘。'));
});

test('随机改名: the dashboard asks while the database is site.sqlite; its random name goes into mili/config.php, and the admin, a build and the URL check follow it', function () {
    $b = admin_browser('dbname');
    $root = $b->root;
    admin_config("$root/mili/config.php"); // as the admin's index.php makes it
    ok(str_contains($b->get('home')->body, '>随机改名</button>'), 'the dashboard does not ask'); // the changelog names it too
    same(303, $b->post('config.db')->status);
    ok(str_contains($b->flashes(), '数据库已经改成随机的名字'), 'no message');
    $name = basename($b->admin->paths['db']);
    ok((bool) preg_match('/^site-[0-9a-f]{16}\.sqlite\z/', $name), $name);
    ok(!is_file("$root/mili/data/site.sqlite") && is_file("$root/mili/data/$name"), 'the file did not move');
    $config = require "$root/mili/config.php";
    ok($config['db'] === $name && strlen($config['install_key']) === 24 && $config['allowed_ips'] === [], 'config.php lost a setting');
    same($name, db_name($root));
    ok(!str_contains($b->get('home')->body, '>随机改名</button>'), 'the dashboard still asks');
    same(303, (new Browser($root))->login()->status, 'a new request did not find the accounts');
    same(303, $b->post('config.db')->status);
    ok(str_contains($b->flashes(), '已经是随机的名字'), 'a second time did something');
    same([$name], array_map('basename', glob("$root/mili/data/*.sqlite")));
    // A click in another tab, sent before the first was done: it waits, then finds the database moved, and opens it by
    // its new name, not as an empty site.sqlite.
    $stale = $b->admin;
    $stale->paths['db'] = "$root/mili/data/site.sqlite";
    do_config_db($stale, new Request(script: '/admin/index.php'));
    same([$name], array_map('basename', glob("$root/mili/data/*.sqlite")));
    same(["$root/mili/data/$name", 1], [$stale->paths['db'], (int) $stale->value('SELECT count(*) FROM users WHERE id = 1')]);
    same("http://127.0.0.1:8000/mili/data/$name", array_column(exposure_check($b->admin, new Request(script: '/admin/index.php')), 0)[0]);
    ok(build_site(open_root($root), site_paths($root))['ok'] ?? true, 'the build did not find the database');
    // config.php made anew (deleted to start over): the one renamed database is still the site's
    unlink("$root/mili/config.php");
    same($name, db_name($root));
    touch("$root/mili/data/site.sqlite"); // an empty one a request made while the database was being renamed
    same($name, db_name($root));
});

test('随机改名: a mili/config.php written another way keeps the database as it was', function () {
    $b = admin_browser('dbname-kept');
    $root = $b->root;
    write_file("$root/mili/config.php", "<?php\nreturn array('install_key' => 'k');\n");
    same(303, $b->post('config.db')->status);
    ok(str_contains($b->flashes(), '写法和原来的不一样'), 'no reason given');
    same(['site.sqlite'], array_map('basename', glob("$root/mili/data/*.sqlite")));
    same("<?php\nreturn array('install_key' => 'k');\n", file_get_contents("$root/mili/config.php"));
    same('site.sqlite', db_name($root));
    ok(str_contains($b->get('home')->body, '随机改名'), 'the dashboard stopped asking');
});

test('版本和更新日志: after 网站后台 the version of the newest log entry; ?changelog=1, which a click fetches, has the log in the admin\'s language; signed out there is none', function () {
    $v = (require ROOT . '/mili/app/admin/changelog.php')[0];
    same($v['version'], milicms_version());
    $b = admin_browser('changelog');
    $body = $b->get('home')->body;
    ok(str_contains($body, '网站后台<a class="version" href="') && str_contains($body, " data-dialog=\"changelog\" title=\"更新日志\">v{$v['version']}</a>"), 'no version after 网站后台');
    ok(!str_contains($body, 'id="changelog"') && !str_contains($body, $v['items'][0]['zh']), 'every page carries the log');
    $body = $b->get('home', ['changelog' => '1'])->body;
    ok(str_contains($body, 'aria-labelledby="changelog-title" open>') && str_contains($body, "<h3>v{$v['version']} · {$v['date']}</h3><ul><li>{$v['items'][0]['zh']}</li>"), '?changelog=1 does not open the log');
    $b->admin->setConfig('basic', ['lang' => 'en']);
    ok(str_contains($b->get('home', ['changelog' => '1'])->body, "<li>{$v['items'][0]['en']}</li>"), 'the English admin does not show the English log');
    $b->post('logout');
    ok(!str_contains($b->get('login', ['changelog' => '1'])->body, 'id="changelog"'), 'the sign-in page has the log');
});
