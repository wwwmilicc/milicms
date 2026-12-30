<?php
// The admin, driven the way a browser would: requests in, responses and the database out. The acceptance tests of
// phase 3 are the first three.

/** A browser on the admin of one project copy: it keeps the session cookie's data, its IP and the clock. */
const TEST_RESET_KEY = 'test-reset-key-0001';

final class Browser
{
    public array $session = [];
    public string $ip = '127.0.0.1';
    public string $script = '/index.php'; // the admin's folder is the web root (a subdomain bound to it): nothing of the project by URL
    public string $agent = ''; // the User-Agent it sends
    public string $named = ''; // its own address, as a CDN in front of the site names it
    public string $device = ''; // the cookie of a browser that has signed in
    public int $time;
    public Admin $admin;

    public function __construct(public string $root, array $config = [])
    {
        $this->time = time();
        $this->admin = new Admin(site_paths($root), $config + ['install_key' => 'test-install-key', 'reset_key' => TEST_RESET_KEY, 'allowed_ips' => [], 'debug' => true], fn () => $this->time);
        $this->admin->fetch = fn (string $url) => null; // the self-check reaches no server
    }

    public function get(string $r, array $query = []): Response
    {
        return $this->send(new Request('GET', form_strings(['r' => $r] + $query), [], [], $this->ip, script: $this->script, agent: $this->agent, named: $this->named, device: $this->device));
    }

    private function send(Request $req): Response
    {
        $res = $this->admin->handle($req, $this->session);
        if (isset($res->cookies['device'])) $this->device = $res->cookies['device'][0];
        return $res;
    }

    /** A form sent from the admin's own page, with its CSRF token unless $post has one. */
    public function post(string $r, array $query = [], array $post = [], array $files = [], ?string $origin = 'http://127.0.0.1:8000'): Response
    {
        $post += ['csrf' => $this->session['csrf'] ?? ''];
        return $this->send(new Request('POST', form_strings(['r' => $r] + $query), form_strings($post), $files, $this->ip, '127.0.0.1:8000', false, $origin, script: $this->script, agent: $this->agent, named: $this->named, device: $this->device));
    }

    public function login(string $username = 'owner', string $password = 'correct horse battery'): Response
    {
        $this->get('login');
        return $this->post('login', [], ['username' => $username, 'password' => $password]);
    }

    /** 保存以后自动生成网站, off on a new site: on, a save builds the site before it answers, which most tests look at. */
    public function buildsOnSave(bool $on = true): void
    {
        $this->admin->setConfig('basic', ['auto_build' => (int) $on]);
    }

    /** The messages waiting for the next page, as one string. */
    public function flashes(): string
    {
        $text = implode("\n", array_column($this->session['flash'] ?? [], 1));
        unset($this->session['flash']);
        return $text;
    }
}

/** Query and form values as PHP receives them from a browser: text, or lists of text. */
function form_strings(array $values): array
{
    array_walk_recursive($values, function (&$v) { $v = is_bool($v) ? ($v ? '1' : '') : (string) $v; });
    return $values;
}

/** A project copy with the real content imported, built after every save, an account, and (unless $login is false) signed in. */
function admin_browser(string $name, bool $login = true, array $config = []): Browser
{
    $root = project_copy($name);
    open_root($root);
    $b = new Browser($root, $config);
    $b->buildsOnSave();
    $b->admin->run('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)', ['owner', password_hash('correct horse battery', PASSWORD_DEFAULT), 'x']);
    if ($login) same(303, $b->login()->status, 'sign-in failed');
    return $b;
}

/** Empties 回收站 and 修改历史: the photos only they showed go, as after their 30 days. */
function without_history(Admin $a): void
{
    $a->deleteFiles($a->releaseMedia(history_drop($a, array_column($a->all('SELECT id FROM history'), 'id'))));
}

/** Every row of every table. */
function db_dump(PDO $db): array
{
    $out = [];
    foreach ($db->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $out[$t] = $db->query("SELECT * FROM \"$t\" ORDER BY rowid")->fetchAll(PDO::FETCH_ASSOC);
    }
    return $out;
}

/**
 * The edit form of an entry as the browser sends it back unchanged: f[field code] holds a value per language, or one
 * for every language (same), and which of the two it is (mode).
 */
function entry_form(Admin $a, int $id): array
{
    $e = $a->one('SELECT * FROM entries WHERE id = ?', [$id]);
    $form = ['column' => (string) $e['column_id'], 'slug' => $e['slug'], 'status' => $e['status'], 'date' => $e['date'], 'f' => []];
    foreach ($a->all('SELECT f.key, v.lang, v.value FROM entry_values v JOIN model_fields f ON f.id = v.field_id WHERE v.entry_id = ?', [$id]) as $v) {
        $form['f'][$v['key']][$v['lang'] === '' ? 'same' : $v['lang']] = $v['value'];
    }
    foreach ($form['f'] as $key => $v) $form['f'][$key]['mode'] = isset($v['same']) ? 'same' : 'lang';
    return $form;
}

/** The id of the field $key of the model $model (its code). */
function field_id(Admin $a, string $model, string $key): int
{
    return (int) $a->value('SELECT f.id FROM model_fields f JOIN models m ON m.id = f.model_id WHERE m.key = ? AND f.key = ?', [$model, $key]);
}

/** The page files of a product in every enabled language, relative to html/. */
function product_pages(PDO $db, string $slug): array
{
    $site = load_site($db);
    foreach ($site['entries'] as $item) {
        if ($item['slug'] !== $slug) continue;
        return array_map(fn ($l) => substr(page_url($l['code'], $item['route'], $site['default_lang']), 1) . 'index.html', $site['languages']);
    }
    throw new RuntimeException("$slug is not on the site");
}

function upload(string $file, ?string $name = null, int $error = UPLOAD_ERR_OK): array
{
    return ['name' => $name ?? basename($file), 'tmp_name' => $file, 'error' => $error, 'size' => is_file($file) ? filesize($file) : 0];
}

test('every POST action is refused without the CSRF token, with a wrong one, or from another site, and changes nothing', function () {
    $b = admin_browser('csrf');
    $a = $b->admin;
    $product = $a->one('SELECT e.id, e.slug FROM entries e JOIN entry_media em ON em.entry_id = e.id LIMIT 1');
    $query = ['id' => $product['id'], 'media' => $a->value('SELECT media_id FROM entry_media WHERE entry_id = ?', [$product['id']]), 'dir' => 1, 'group' => 'nav',
        'field' => field_id($a, 'product', 'photos')];
    $form = entry_form($a, (int) $product['id']) + ['username' => 'owner', 'password' => 'correct horse battery', 'password2' => 'correct horse battery',
        'current' => 'correct horse battery', 'reset_key' => TEST_RESET_KEY, 'key' => 'test', 'code' => 'de', 'text' => ['nav.about' => ['en' => 'X']]];
    $photo = scratch('csrf-photo') . '/a.png';
    imagepng(imagecreatetruecolor(10, 10), $photo);
    $files = ['photo' => [upload($photo)]];
    $site = tree("$b->root/html");
    $media = tree($b->admin->paths['media']);
    $before = db_dump($a->db);
    $session = $b->session;
    $routes = array_keys(array_filter(Admin::ROUTES, fn ($r) => $r[1] !== null));
    ok(count($routes) >= 20, 'the route table lost its POST actions');
    foreach ($routes as $r) {
        foreach ([
            'no token' => [['csrf' => ''], 'http://127.0.0.1:8000'],
            'a wrong token' => [['csrf' => str_repeat('0', 64)], 'http://127.0.0.1:8000'],
            'the token as a list' => [['csrf' => [$b->session['csrf']]], 'http://127.0.0.1:8000'],
            'another site' => [[], 'http://evil.example'],
            'another site over HTTPS' => [[], 'https://evil.example'],
            'a sandboxed page' => [[], 'null'],
        ] as $case => [$token, $origin]) {
            $res = $b->post($r, $query, $token + $form, $files, $origin);
            same(403, $res->status, "$r with $case");
        }
    }
    same($before, db_dump($a->db));
    same($site, tree("$b->root/html"));
    same($media, tree($b->admin->paths['media']));
    same($session, $b->session);

    // The same request with the token does its work, so the refusals above were not for another reason. Its page named
    // as https while PHP sees http: a host whose HTTPS ends before PHP (seen on a live host), so the scheme is not compared.
    same(303, $b->post('entry.delete', ['id' => $product['id']], [], [], 'https://127.0.0.1:8000')->status);
    same(0, (int) $a->value('SELECT count(*) FROM entries WHERE id = ?', [$product['id']]));
});

test('a form is from this site by the name and port of its Origin: https where the host ends HTTPS before PHP passes; another site, port or a sandboxed page does not', function () {
    $from = fn (string $host, ?string $origin) => (new Request('POST', [], [], [], '203.0.113.7', $host, false, $origin))->fromThisSite();
    foreach ([['example.com', 'http://example.com'], ['example.com', 'https://example.com'], ['Example.COM:80', 'http://example.com'],
        ['example.com:443', 'https://example.com'], ['127.0.0.1:8000', 'http://127.0.0.1:8000'], ['example.com', null]] as [$host, $origin]) {
        ok($from($host, $origin), "$origin refused on $host");
    }
    foreach (['http://evil.example', 'http://example.com:8080', 'null', 'http://example.com.evil.example', 'http://evil.example/example.com', ''] as $origin) {
        ok(!$from('example.com', $origin), "$origin taken on example.com");
    }
    $b = admin_browser('origin');
    ok(str_contains($b->post('prefs', [], [], [], 'http://evil.example')->body, '浏览器说它来自 http://evil.example，这里是 127.0.0.1:8000。'), 'the refusal does not say what was seen');
});

test('a product edited in the admin shows on its page as soon as it is saved; the description is filtered', function () {
    $b = admin_browser('edit');
    $a = $b->admin;
    same(303, $b->post('build')->status);
    ok(!$a->unpublished(), 'a fresh build left the content unpublished');
    $id = (int) $a->value("SELECT id FROM entries WHERE status = 'published' ORDER BY id LIMIT 1");
    $slug = $a->value('SELECT slug FROM entries WHERE id = ?', [$id]);
    same(200, $b->get('entry', ['id' => $id])->status);

    $form = entry_form($a, $id);
    $form['f']['title']['en'] = 'Renamed & <Tested>';
    // A browser sends the line breaks of a textarea as \r\n.
    $form['f']['details']['fr'] = "<p onclick=\"steal()\">Nouveau <b>texte</b><script>alert(1)</script></p>\r\n<img src=\"x\" onerror=\"alert(1)\"><p>Fin</p>";
    $form['f']['weight'] = ['mode' => 'same', 'same' => '  2.5 kg '];
    $res = $b->post('entry', ['id' => $id], $form);
    same(303, $res->status, $res->body);
    same("?r=entry&id=$id", $res->headers['Location']);
    ok(str_contains($b->flashes(), '网站已经更新'), 'no message that the site was updated');
    same("<p>Nouveau <b>texte</b></p>\n<p>Fin</p>", $a->value("SELECT value FROM entry_values WHERE entry_id = ? AND lang = 'fr' AND field_id = (SELECT id FROM model_fields WHERE key = 'details')", [$id]));

    $html = $a->paths['out'];
    $report = json_decode($a->state('last_build'), true);
    ok($report['ok'] && $report['written'] > 0, 'the build after saving failed: ' . ($report['error'] ?? ''));
    ok(!$a->unpublished(), 'the build after saving did not mark the content as published');
    [$en, $zh, $fr] = array_map(fn ($rel) => file_get_contents("$html/$rel"), product_pages($a->db, $slug));
    ok(str_contains($en, 'Renamed &amp; &lt;Tested&gt;'), 'the new name is not on the English page');
    ok(str_contains($en, '2.5 kg') && !str_contains($en, '  2.5 kg'), 'the weight is not on the page, trimmed');
    ok(str_contains($fr, '<p>Nouveau <b>texte</b></p>') && !str_contains($fr, 'alert(1)') && !str_contains($fr, 'steal'), 'the French description is missing or not filtered');
    ok(!str_contains($zh, 'Renamed'), 'the English name leaked into the Chinese page');
    same(1, (int) $a->value("SELECT count(*) FROM logs WHERE type = 'change' AND message = ?", ["修改产品 $slug"]));
});

test('a product deleted in the admin loses its page in every language at once, and its photos when it leaves 回收站', function () {
    $b = admin_browser('delete');
    $a = $b->admin;
    same(303, $b->post('build')->status);
    $p = $a->one("SELECT e.id, e.slug FROM entries e WHERE status = 'published' AND EXISTS (SELECT 1 FROM entry_media WHERE entry_id = e.id)
        AND NOT EXISTS (SELECT 1 FROM entry_media em JOIN columns c ON c.cover_media_id = em.media_id WHERE em.entry_id = e.id) ORDER BY id LIMIT 1");
    $pages = product_pages($a->db, $p['slug']);
    same(3, count($pages));
    $photos = array_column($a->all('SELECT m.file FROM entry_media em JOIN media m ON m.id = em.media_id WHERE em.entry_id = ?', [$p['id']]), 'file');
    $html = $a->paths['out'];
    foreach ($pages as $rel) ok(is_file("$html/$rel"), "$rel was not built");
    foreach ($photos as $f) ok(is_file("{$a->paths['media']}/$f") && str_contains(file_get_contents("$html/{$pages[0]}"), media_url($f)), "$f is not on the page");
    ok(!is_dir("$html/images") && !is_dir("$html/upload") && !is_dir("$html/assets"), 'html/ holds a copy of the pictures');

    same(303, $b->post('entry.delete', ['id' => $p['id']])->status);
    $messages = $b->flashes();
    ok(str_contains($messages, "已删除产品 {$p['slug']}") && str_contains($messages, '网站已经更新'), "missing messages: $messages");
    foreach ($photos as $f) ok(is_file("{$a->paths['media']}/$f"), "$f is gone, though the product can be put back");
    same(303, $b->post('trash', ['of' => 'entries', 'model' => 'product'], ['do' => 'empty'])->status);
    foreach ($photos as $f) ok(!is_file("{$a->paths['media']}/$f"), "$f is still in upload/media");
    same(0, (int) $a->value('SELECT count(*) FROM media WHERE file IN (' . implode(',', array_fill(0, count($photos), '?')) . ')', $photos));
    $report = json_decode($a->state('last_build'), true);
    ok($report['ok'], 'the build failed: ' . ($report['error'] ?? ''));
    same(count($pages), $report['deleted']);
    same([], bare_folders($html, ['index.html']), 'a folder of the site has no page');
    foreach ($pages as $rel) ok(!file_exists("$html/$rel"), "$rel is still on the site");
    ok(!str_contains(file_get_contents("$html/sitemap.xml"), "/{$p['slug']}/"), 'the sitemap still lists the product');
});

test('sign-in: five failures lock the IP and the user name for 15 minutes; every attempt is logged', function () {
    // A user name that does not exist is checked as long as a real one.
    same(password_get_info(password_hash('x', password_algo()))['options'], password_get_info(dummy_hash())['options']);
    ok(!password_verify('', dummy_hash()), 'the dummy hash takes a password');
    $b = admin_browser('login', false);
    $a = $b->admin;
    for ($i = 0; $i < 5; $i++) ok(str_contains($b->login('owner', 'wrong password!')->body, '用户名或密码不对'), 'a wrong password was not refused');
    $res = $b->login();
    ok(str_contains($res->body, '登录失败的次数太多') && !isset($b->session['uid']), 'the right password went through while locked');
    $b->ip = '10.0.0.2'; // another IP, same user name: still locked
    ok(str_contains($b->login()->body, '登录失败的次数太多'), 'the user name was not locked');
    $b->ip = '127.0.0.1';
    ok(str_contains($b->login('someone', 'x')->body, '登录失败的次数太多'), 'the IP was not locked');
    $b->ip = '10.0.0.3';
    ok(str_contains($b->login('someone', 'x')->body, '用户名或密码不对'), 'an unrelated IP and name were locked');
    // A refused try is written down once per IP and window, so the log does not grow with every one.
    same(['login_failed' => 6, 'login_blocked' => 2], array_column($a->all("SELECT type, count(*) AS n FROM logs GROUP BY type ORDER BY type DESC"), 'n', 'type'));

    $b->ip = '127.0.0.1';
    $b->time += CONFIG_DEFAULTS['security']['login_minutes'] * 60 + 1;
    $res = $b->login();
    same(303, $res->status);
    ok($res->newSessionId && is_int($b->session['uid']), 'signing in did not change the session ID');
    same(200, $b->get('home')->status);
    same('login_ok', $a->value("SELECT type FROM logs WHERE username = 'owner' ORDER BY id DESC LIMIT 1"));

    // Failures for the user name elsewhere, or from the same IP, do not lock out a browser the owner has signed in with before.
    $b->post('logout');
    $guess = new Browser($b->root);
    $guess->time = $b->time;
    foreach (range(1, 6) as $n) {
        $guess->ip = $n < 6 ? "198.51.100.$n" : '127.0.0.1';
        $guess->login('owner', 'a wrong guess!');
    }
    $guess->ip = '203.0.113.50'; // another browser is still locked: it could be the one guessing
    ok(str_contains($guess->login()->body, '登录失败的次数太多'), 'a new browser was not locked');
    $guess->device = str_repeat('a', 64); // a token not given out here is none
    ok(str_contains($guess->login()->body, '登录失败的次数太多'), 'a made-up token went for a known browser');
    $b->ip = '203.0.113.51';
    same(303, $b->login()->status, 'the owner was locked out by failures elsewhere');
    ok(str_contains($b->login('nobody', 'correct horse battery')->body, '用户名或密码不对'), 'an unknown user name signed in');
    // Its own failures count, whatever IP it has: a cookie someone took is no way to guess for ever. For another account it is none.
    $b->post('logout');
    foreach (range(1, 5) as $n) {
        $b->ip = "192.0.2.$n";
        ok(str_contains($b->login('owner', 'a wrong guess!')->body, '用户名或密码不对'), "try $n of the known browser was refused");
    }
    ok(str_contains($b->login()->body, '登录失败的次数太多'), 'a known browser may guess for ever');

    // Failed and refused sign-ins older than 90 days are deleted.
    $b->time += LOGIN_LOG_DAYS * 86400 + 1;
    $b->login('owner', 'a wrong guess!');
    same(1, (int) $a->value("SELECT count(*) FROM logs WHERE type IN ('login_failed', 'login_blocked')"));
});

test('a session ends after 30 minutes without a request, on another IP, after a password change, and on sign-out', function () {
    $b = admin_browser('session');
    $b->time += CONFIG_DEFAULTS['security']['idle_minutes'] * 60 - 5;
    same(200, $b->get('home')->status);
    $b->time += CONFIG_DEFAULTS['security']['idle_minutes'] * 60 + 1;
    same('?r=login', $b->get('home')->headers['Location']);
    ok(str_contains($b->flashes(), '没有操作超过 30 分钟'), 'no message about the timeout');

    $b->login();
    $b->ip = '203.0.113.9';
    same('?r=login', $b->get('home')->headers['Location']);
    $b->ip = '127.0.0.1';

    $b->login();
    $b->admin->run("UPDATE users SET password_hash = ? WHERE username = 'owner'", [password_hash('another long password', PASSWORD_DEFAULT)]);
    same('?r=login', $b->get('home')->headers['Location']);

    $b->login('owner', 'another long password');
    same(303, $b->post('logout')->status);
    same('?r=login', $b->get('home')->headers['Location']);

    // Changing the password here keeps this session and ends the others.
    $other = new Browser($b->root);
    same(303, $other->login('owner', 'another long password')->status);
    $b->login('owner', 'another long password');
    ok(str_contains($b->post('account', [], ['current' => 'wrong', 'password' => 'a new password 123', 'password2' => 'a new password 123'])->body, '现在的密码不对'), 'a wrong current password was accepted');
    ok(str_contains($b->post('account', [], ['current' => 'another long password', 'password' => 'short', 'password2' => 'short'])->body, '至少要 12 个字符'), 'a short password was accepted');
    same(303, $b->post('account', [], ['current' => 'another long password', 'password' => 'a new password 123', 'password2' => 'a new password 123'])->status);
    same(200, $b->get('home')->status);
    same('?r=login', $other->get('home')->headers['Location']);
    same(1, (int) $b->admin->value("SELECT count(*) FROM logs WHERE type = 'login_failed'")); // the right tries left none

    // A stolen session cannot guess the password: wrong tries count as failed logins and too many end the session.
    $b->admin->run("DELETE FROM logs WHERE type = 'login_failed'");
    $wrong = ['current' => 'a guess', 'password' => 'yet another password', 'password2' => 'yet another password'];
    for ($k = 0; $k < 5; $k++) ok(str_contains($b->post('account', [], $wrong)->body, '现在的密码不对'), 'a wrong current password was accepted');
    ok(str_contains($b->post('account', [], ['current' => 'a new password 123'] + $wrong)->body, '现在的密码错了太多次，已经退出登录'), 'the session lived on');
    same('?r=login', $b->get('home')->headers['Location']);
    ok(str_contains($b->post('login', [], ['username' => 'owner', 'password' => 'a new password 123'])->body, '登录失败的次数太多'), 'the login did not wait');
    ok(password_verify('a new password 123', $b->admin->value("SELECT password_hash FROM users WHERE username = 'owner'")), 'the password changed');
});

test('忘记密码: the reset key sets a new password and signs in; a wrong key or name counts as a failed login', function () {
    $b = admin_browser('reset', false);
    $other = new Browser($b->root);
    same(303, $other->login()->status);
    ok(str_contains($login = $b->get('login')->body, 'href="?r=reset"'), 'the login page has no link to 忘记密码');
    ok(str_contains($login, '<picture class="auth-mili">') && str_contains($login, 'src="assets/millie.svg"'), 'the login page lacks 米莉');
    same(200, $b->get('reset')->status);
    $new = ['username' => 'owner', 'reset_key' => TEST_RESET_KEY, 'password' => 'a brand new password', 'password2' => 'a brand new password'];
    foreach ([['reset_key' => 'test-install-key', 'install_key' => 'test-install-key'], ['username' => 'nobody']] as $wrong) {
        ok(str_contains($b->post('reset', [], $wrong + $new)->body, '用户名或重设密钥不对'), 'a wrong key or name was taken');
    }
    same(2, (int) $b->admin->value("SELECT count(*) FROM logs WHERE type = 'login_failed'"));
    ok(str_contains($b->post('reset', [], ['password2' => 'something else!'] + $new)->body, '两次输入的密码不一样'), 'different passwords were taken');
    same(2, (int) $b->admin->value("SELECT count(*) FROM logs WHERE type = 'login_failed'")); // the right key is no failure

    same('?r=home', $b->post('reset', [], $new)->headers['Location']);
    same(200, $b->get('home')->status);
    same('?r=login', $other->get('home')->headers['Location']); // the old password's sessions are over
    same(1, (int) $b->admin->value("SELECT count(*) FROM logs WHERE type = 'password' AND message = '用重设密钥重设了密码'"));
    same(303, (new Browser($b->root))->login('owner', 'a brand new password')->status);

    // Guessing the key stops at the login's limit, as guessing the password does.
    $guess = new Browser($b->root);
    $guess->get('reset');
    for ($k = 0; $k < 3; $k++) $guess->post('reset', [], ['reset_key' => "guess $k"] + $new);
    ok(str_contains($guess->post('reset', [], $new)->body, '失败的次数太多'), 'the key could be guessed without end');
});

test('复制一份: a draft copy at the next free address, with the values and the same photos; deleting it keeps the photos of the original', function () {
    $b = admin_browser('copy');
    $a = $b->admin;
    $e = $a->one("SELECT e.* FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id
        WHERE m.kind = 'list' AND e.status = 'published' AND EXISTS (SELECT 1 FROM entry_media WHERE entry_id = e.id) ORDER BY e.id LIMIT 1");
    ok(str_contains($b->get('entry', ['id' => $e['id']])->body, '复制一份'), 'the entry page has no 复制一份');
    $res = $b->post('entry.copy', ['id' => $e['id']]);
    $copy = $a->one('SELECT * FROM entries WHERE slug = ?', ["{$e['slug']}-2"]);
    same("?r=entry&id={$copy['id']}", $res->headers['Location']);
    same(['draft', $e['column_id'], $e['date']], [$copy['status'], $copy['column_id'], $copy['date']]);
    same((int) $a->value('SELECT max(sort) FROM entries WHERE column_id = ?', [$e['column_id']]), (int) $copy['sort']);
    $values = fn ($id) => $a->all('SELECT field_id, lang, value FROM entry_values WHERE entry_id = ? ORDER BY field_id, lang', [$id]);
    $photos = fn ($id) => $a->all('SELECT field_id, media_id, sort FROM entry_media WHERE entry_id = ? ORDER BY field_id, sort', [$id]);
    ok($values($e['id']) !== [] && $photos($e['id']) !== [], 'the entry has no values or photos');
    same([$values($e['id']), $photos($e['id'])], [$values($copy['id']), $photos($copy['id'])]);
    same(303, $b->post('entry.copy', ['id' => $e['id']])->status);
    ok((bool) $a->value('SELECT 1 FROM entries WHERE slug = ?', ["{$e['slug']}-3"]), 'the second copy did not take the next free address');

    $files = array_column($a->all('SELECT m.file FROM entry_media em JOIN media m ON m.id = em.media_id WHERE em.entry_id = ?', [$e['id']]), 'file');
    same(303, $b->post('entry.delete', ['id' => $copy['id']])->status);
    foreach ($files as $f) ok(is_file("{$a->paths['media']}/$f"), "$f went with the copy");
    same(count($files), (int) $a->value('SELECT count(*) FROM entry_media WHERE entry_id = ?', [$e['id']]));
    ok(json_decode($a->state('last_build'), true)['ok'], 'the build failed');

    $single = (int) $a->value("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.kind = 'single' LIMIT 1");
    if ($single) same(400, $b->post('entry.copy', ['id' => $single])->status);
});

test('a new site has the account admin with the password 123456, which the login page tells until it is changed', function () {
    $root = project_copy('first');
    open_root($root);
    $b = new Browser($root);
    same(0, (int) $b->admin->value('SELECT count(*) FROM users'));
    same('?r=login', $b->get('home')->headers['Location']);
    $body = $b->get('login')->body;
    ok(str_contains($body, '用户名 <code>admin</code>，默认密码 <code>123456</code>') && str_contains($body, 'name="username" value="admin"'), 'the login page does not tell the first account');
    same([['username' => 'admin', 'must_change_password' => 1, 'role_id' => 1]], $b->admin->all('SELECT username, must_change_password, role_id FROM users'));
    same(1, (int) $b->admin->value("SELECT count(*) FROM logs WHERE type = 'setup'"), 'made more than once, or not in the log');
    same(404, $b->get('setup')->status);
    ok(str_contains($b->login('admin', '1234567')->body, '用户名或密码不对'), 'another password signs in');
    $res = $b->login('admin', '123456');
    same([303, '?r=wizard'], [$res->status, $res->headers['Location']]);
    ok($res->newSessionId, 'no new session ID');
    $page = fn () => (new Browser($root))->get('login')->body;
    ok(str_contains($page(), '默认密码 <code>123456</code>'), 'the login page tells the password no more, and it is not changed yet');
    // An account more, and the page would tell which one was reset.
    $b->admin->run("INSERT INTO users (username, password_hash, created_at) VALUES ('second', 'x', '2026-12-24T00:00:00Z')");
    ok(!str_contains($page(), '123456'), 'the login page tells of an account of several');
    $b->admin->run("DELETE FROM users WHERE username = 'second'");
    same(303, $b->post('account', [], ['password' => 'my own password 42', 'password2' => 'my own password 42'])->status);
    ok(!str_contains($page(), '123456') && !str_contains($page(), '默认密码'), 'the login page still tells the password after it was changed');

    // A site with an account of its own gets no other, and its login page tells nothing.
    $own = admin_browser('first-own', false);
    ok(!str_contains($own->get('login')->body, '123456'), 'the login page tells of a default account that is not there');
    same(['owner'], array_column($own->admin->all('SELECT username FROM users'), 'username'));
});

test('an account with an initial password is asked at each sign-in to change it, and may put that off', function () {
    $b = admin_browser('initial', false);
    $b->admin->run("UPDATE users SET must_change_password = 1 WHERE username = 'owner'");
    same('?r=wizard', $b->login()->headers['Location']);
    ok(str_contains($b->get('wizard')->body, '稍后再说'), 'nothing to put it off with');
    same('?r=home', $b->post('wizard')->headers['Location']);
    $home = $b->get('home');
    ok($home->status === 200 && str_contains($home->body, '你还在用初始密码'), 'the dashboard does not remind of the initial password');
    same(200, $b->get('entries')->status);
    same(303, $b->post('logout')->status);
    same('?r=wizard', $b->login()->headers['Location'], 'not asked again at the next sign-in');
    $b->post('logout');

    $b->login();
    $keep = ['current' => 'correct horse battery', 'password' => 'correct horse battery', 'password2' => 'correct horse battery'];
    ok(str_contains($b->post('account', [], $keep)->body, '不能和现在的密码一样'), 'the initial password was kept');
    same(1, (int) $b->admin->value("SELECT must_change_password FROM users WHERE username = 'owner'"));
    same(303, $b->post('account', [], ['current' => 'correct horse battery', 'password' => 'my own password 42', 'password2' => 'my own password 42'])->status);
    same(0, (int) $b->admin->value("SELECT must_change_password FROM users WHERE username = 'owner'"));
    ok(!str_contains($b->get('home')->body, '你还在用初始密码'), 'the dashboard still reminds');
    $b->post('logout');
    same('?r=home', $b->login('owner', 'my own password 42')->headers['Location'], 'still asked');
});

test('uploads: a PHP file named .jpg and an SVG are refused; a photo is shrunk and encoded again without its metadata', function () {
    $b = admin_browser('upload');
    $a = $b->admin;
    $id = (int) $a->value("SELECT id FROM entries WHERE status = 'published' ORDER BY id LIMIT 1");
    $field = field_id($a, 'product', 'photos');
    $count = fn () => (int) $a->value('SELECT count(*) FROM entry_media WHERE entry_id = ?', [$id]);
    $before = $count();
    $d = scratch('uploads');
    write_file("$d/shell.jpg", '<?php system($_GET["c"]); ?>');
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
    write_file("$d/logo.svg", $svg);
    write_file("$d/logo.png", $svg);
    // A camera photo: 2400×1800 with an EXIF block holding a location and some PHP.
    $img = imagecreatetruecolor(2400, 1800);
    imagefilledrectangle($img, 0, 0, 1199, 1799, imagecolorallocate($img, 200, 30, 30));
    ob_start();
    imagejpeg($img, null, 90);
    $jpeg = ob_get_clean();
    $exif = "Exif\0\0GPS 22.5431N 114.0579E <?php echo 'x'; ?>";
    write_file("$d/camera.JPG", substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2));
    // A PNG with a transparent background.
    $png = imagecreatetruecolor(300, 200);
    imagealphablending($png, false);
    imagesavealpha($png, true);
    imagefill($png, 0, 0, imagecolorallocatealpha($png, 0, 0, 0, 127));
    imagefilledellipse($png, 150, 100, 100, 100, imagecolorallocate($png, 0, 0, 255));
    imagepng($png, "$d/round.png");

    $files = ['photo' => [upload("$d/shell.jpg"), upload("$d/logo.svg"), upload("$d/logo.png"), upload("$d/camera.JPG"), upload("$d/round.png"),
        upload("$d/big.jpg", 'big.jpg', UPLOAD_ERR_INI_SIZE)]];
    // The upload script asks for the build only with the last photo of a batch.
    $site = tree($a->paths['out']);
    same(303, $b->post('photo.upload', ['id' => $id, 'field' => $field], ['defer_build' => '1'], $files)->status);
    $messages = $b->flashes();
    foreach (['shell.jpg：文件内容不是 JPG、PNG 或 WebP 图片', 'logo.svg：只能上传 JPG、PNG 或 WebP 图片', 'logo.png：文件内容不是 JPG、PNG 或 WebP 图片',
        'big.jpg：文件太大', '上传了 2 张图片'] as $m) ok(str_contains($messages, $m), "missing message: $m\n$messages");
    ok(!str_contains($messages, '网站已经更新'), 'a photo marked defer_build was built');
    same($before + 2, $count());
    ok($a->unpublished(), 'uploads did not mark the content as changed');
    same($site, tree($a->paths['out']));

    $new = $a->all('SELECT m.* FROM entry_media em JOIN media m ON m.id = em.media_id WHERE em.entry_id = ? ORDER BY em.sort DESC LIMIT 2', [$id]);
    [$round, $camera] = $new;
    same([1600, 1200], [$camera['width'], $camera['height']]);
    same([300, 200], [$round['width'], $round['height']]);
    foreach ($new as $m) {
        $file = "{$a->paths['media']}/{$m['file']}";
        ok((bool) preg_match('/^[a-z0-9-]+-[0-9a-f]{8}\.webp$/', $m['file']), "a name the system did not choose: {$m['file']}");
        same('image/webp', (new finfo(FILEINFO_MIME_TYPE))->file($file));
        same(hash_file('sha256', $file), $m['sha256']);
        ok(!str_contains(file_get_contents($file), 'GPS') && !str_contains(file_get_contents($file), '<?php'), 'the metadata survived');
    }
    $out = imagecreatefromwebp("{$a->paths['media']}/{$round['file']}");
    same(127, (imagecolorat($out, 0, 0) >> 24) & 0x7F, 'the transparent background became opaque');

    // Deleting a photo takes it off the site, which is built with every change so far; its file goes with the last version that shows it.
    same(303, $b->post('photo.delete', ['id' => $id, 'field' => $field, 'media' => $round['id']])->status);
    ok(is_file("{$a->paths['media']}/{$round['file']}"), 'the deleted photo is gone, though a version shows it');
    without_history($a);
    ok(!is_file("{$a->paths['media']}/{$round['file']}"), 'the deleted photo is still in upload/media');
    same($before + 1, $count());
    ok(!$a->unpublished(), 'the site was not built after the change');
    $page = file_get_contents("{$a->paths['out']}/" . product_pages($a->db, (string) $a->value('SELECT slug FROM entries WHERE id = ?', [$id]))[0]);
    ok(str_contains($page, media_url($camera['file'])) && !str_contains($page, media_url($round['file'])), 'the site does not show the photos as they are now');
});

test('the product description keeps text, headings, lists, links, tables and colours, and drops everything else', function () {
    same('', purify_details('<p> </p><p><br></p><p>&nbsp;</p>'));
    same('', purify_details('<script>alert(1)</script><style>p{}</style>'));
    $out = purify_details('<p onclick="x()" style="color:red" class="c">Hi <b>bold</b> <em>em</em> <a href="javascript:alert(1)">bad</a> '
        . '<a href="https://maisom.com/x" target="_blank" onmouseover="x()">good</a></p><img src="x" onerror="alert(1)"><h3>T</h3><h1>Big</h1>'
        . '<ul><li>a</li></ul><table><tr><td colspan="2">c</td></tr></table><iframe src="//evil.example"></iframe><form action="//evil.example"><input></form>'
        . '<svg><script>alert(2)</script></svg><a href="data:text/html,x">d</a>');
    ok(!preg_match('/onclick|onmouseover|onerror|class=|javascript:|data:|<img|<iframe|<form|<input|<svg|<script|alert|<h1/i', $out), $out);
    foreach (['<p style="color:#FF0000;">Hi', '<b>bold</b>', '<em>em</em>', '<a href="https://maisom.com/x" target="_blank" rel="noreferrer noopener">good</a>', '<h3>T</h3>', 'Big', '<li>a</li>', '<td colspan="2">c</td>'] as $kept) {
        ok(str_contains($out, $kept), "lost $kept: $out");
    }
});

test('every page opens when signed in, and none without signing in; the security headers are sent', function () {
    $b = admin_browser('pages');
    $a = $b->admin;
    same(303, $b->post('build')->status);
    $product = (int) $a->value('SELECT id FROM entries ORDER BY id LIMIT 1');
    $sub = (int) $a->value('SELECT column_id FROM entries ORDER BY id LIMIT 1');
    $top = (int) $a->value('SELECT parent_id FROM columns WHERE id = ?', [$sub]);
    $root = (int) $a->value('SELECT id FROM columns WHERE parent_id IS NULL');
    $field = (int) $a->value("SELECT id FROM model_fields WHERE grp = 'specs' ORDER BY id LIMIT 1");
    $model = (int) $a->value("SELECT id FROM models WHERE key = 'product'");
    $media = (int) $a->value('SELECT media_id FROM entry_media LIMIT 1');
    $backup = basename(glob("$b->root/mili/data/backups/site-*.sqlite.gz")[0]);
    $pages = [['home', []], ['entries', []], ['entries', ['column' => $top, 'q' => 'fan', 'per' => 50, 'page' => 9]], ['entries', ['column' => 99999]],
        ['entry', ['id' => $product]], ['entry', ['column' => $sub]], ['entry', []], ['pages', []], ['columns', []], ['column', ['id' => $root]], ['column', ['id' => $top]],
        ['column', ['id' => $sub]], ['column', ['parent' => 0]], ['column', ['parent' => $top]], ['column', ['parent' => $sub]],
        ['models', []], ['model', []], ['model', ['id' => $model]], ['field', ['model' => $model]], ['field', ['id' => $field]], ['texts', []], ['texts', ['group' => 'hero']], ['languages', []], ['settings', []],
        ['company', []], ['backup', []], ['account', []], ['users', []], ['logs', []], ['logs', ['kind' => 'login', 'q' => 'owner', 'page' => 9]],
        ['server', []], ['about', []], ['config', []], ['config.security', []], ['config.mail', []], ['config.watermark', []], ['themes', []], ['help', []]];
    foreach ($pages as [$r, $q]) {
        $res = $b->get($r, $q);
        same(200, $res->status, "$r " . json_encode($q) . "\n" . substr(strip_tags($res->body), 0, 600));
        ok(str_contains($res->body, '<h1>'), "$r has no heading");
    }
    $res = $b->get('home');
    foreach (['Content-Security-Policy' => "script-src 'self'", 'X-Frame-Options' => 'DENY', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store'] as $h => $v) {
        ok(str_contains($res->headers[$h] ?? '', $v), "header $h");
    }
    same(404, $b->get('entry', ['id' => 99999])->status);
    same(404, $b->get('model', ['id' => 99999])->status);
    same(404, $b->get('field', ['model' => 99999])->status);
    same(404, $b->get('nothing')->status);
    same(404, $b->get('build')->status); // an action is never a GET
    $photo = $b->get('media', ['id' => $media]);
    ok($photo->status === 200 && is_file($photo->file) && str_starts_with($photo->headers['Content-Type'], 'image/'), 'a photo does not open');
    same(404, $b->get('media', ['id' => 99999])->status);
    $file = $b->get('backup.file', ['name' => $backup]);
    same(200, $file->status);
    same(404, $b->get('backup.file', ['name' => '../site.sqlite'])->status);
    // What a download cut off long ago left goes; a newer one may be another download still running.
    $data = dirname($a->paths['db']);
    write_file("$data/tmp-old.sqlite", 'x');
    touch("$data/tmp-old.sqlite", time() - 7200);
    write_file("$data/tmp-new.zip", 'x');
    $zip = $b->get('backup.zip');
    same(200, $zip->status);
    same([false, true], [is_file("$data/tmp-old.sqlite"), is_file("$data/tmp-new.zip")]);
    $z = new ZipArchive();
    ok($z->open($zip->file) === true && $z->locateName('site.sqlite') !== false && $z->numFiles === 1 + count(list_files($a->paths['media'])) + count(list_files("{$a->paths['template']}/{$a->theme()}")), 'the backup is incomplete');
    $photo = 'media/' . list_files($a->paths['media'])[0];
    same(ZipArchive::CM_STORE, $z->statName($photo)['comp_method'], "$photo is deflated");
    $z->close();
    unlink($zip->file);

    $guest = new Browser($b->root);
    foreach ($pages as [$r, $q]) same('?r=login', $guest->get($r, $q)->headers['Location'] ?? '', "$r opens without signing in");
    same('?r=login', $guest->get('media', ['id' => $media])->headers['Location'] ?? '');
    same('?r=login', $guest->get('backup.zip')->headers['Location'] ?? '');

    $listed = new Browser($b->root, ['allowed_ips' => ['10.1.1.1']]);
    $listed->ip = '10.1.1.2';
    same(403, $listed->get('login')->status);
    $listed->ip = '10.1.1.1';
    same(200, $listed->get('login')->status);
    foreach (['127.0.0.1', '::1'] as $ip) { // on a host like any IP: a proxy in front of PHP may give it to every visitor
        $listed->ip = $ip;
        same(403, $listed->get('login')->status, "$ip got in");
    }
});

/** A copy of the full backup $zip: its database changed by $sql, its files replaced or removed (null), entries added as they are. */
function changed_backup(string $zip, string $sql = '', array $files = [], array $raw = []): string
{
    $dir = scratch('backup');
    $z = new ZipArchive();
    ok($z->open($zip) === true && $z->extractTo($dir), "cannot unpack $zip");
    $z->close();
    if ($sql !== '') {
        $db = new PDO("sqlite:$dir/site.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec($sql);
        $db = null;
    }
    foreach ($files as $name => $content) $content === null ? unlink("$dir/$name") : write_file("$dir/$name", $content);
    $z = new ZipArchive();
    $z->open("$dir.zip", ZipArchive::CREATE);
    foreach (list_files($dir) as $f) $z->addFile("$dir/$f", $f);
    foreach ($raw as $name => $content) $z->addFromString($name, $content);
    $z->close();
    return "$dir.zip";
}

test('a full backup brings back every text and photo and the theme, keeps the accounts, and the restore can itself be undone', function () {
    $b = admin_browser('restore');
    $a = $b->admin;
    $name = $a->theme();
    $theme = "{$a->paths['template']}/$name";
    write_file("$theme/notes.txt", 'Notes of the owner, no part of the theme');
    $backup = scratch('restore-zip') . '/maisom-backup.zip';
    rename($b->get('backup.zip')->file, $backup);
    $z = new ZipArchive();
    $z->open($backup);
    $packed = [];
    for ($i = 0; $i < $z->numFiles; $i++) if (str_starts_with($f = $z->getNameIndex($i), 'template/')) $packed[] = $f;
    $z->close();
    same(array_map(fn ($f) => "template/$name/$f", array_values(array_diff(list_files($theme), ['notes.txt']))), $packed, 'the backup holds the theme, without what no restore takes back');
    $content = fn () => array_diff_key(db_dump($a->db), array_flip([...RESTORE_KEEP, 'addresses'])); // the build keeps those itself
    $before = [$content(), tree($a->paths['media']), tree($theme)];

    // After the backup: a product renamed, one of its photos deleted, a template of the theme changed, a second account.
    write_file("$theme/pages/home.twig", file_get_contents("$theme/pages/home.twig") . "{# changed after the backup #}\n");
    $id = (int) $a->value("SELECT e.id FROM entries e JOIN entry_media em ON em.entry_id = e.id WHERE e.status = 'published' ORDER BY e.id LIMIT 1");
    $form = entry_form($a, $id);
    $form['f']['title'][$a->defaultLang()] = 'Renamed after the backup';
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    same(303, $b->post('photo.delete', ['id' => $id, 'field' => field_id($a, 'product', 'photos'), 'media' => $a->value('SELECT media_id FROM entry_media WHERE entry_id = ? LIMIT 1', [$id])])->status);
    $a->run("INSERT INTO users (username, password_hash, created_at) VALUES ('second', 'x', 'x')");
    $b->flashes();
    $changed = [$content(), tree($a->paths['media']), tree($theme)];
    $page = "{$a->paths['out']}/" . product_pages($a->db, (string) $a->value('SELECT slug FROM entries WHERE id = ?', [$id]))[0];
    ok(str_contains(file_get_contents($page), 'Renamed after the backup'), 'the change is not on the site');

    same(303, $b->post('backup', [], [], ['backup' => [upload($backup)]])->status);
    $messages = $b->flashes();
    ok(str_contains($messages, '已经从 maisom-backup.zip 还原') && str_contains($messages, "备份里的模板 $name 也还原了") && str_contains($messages, '网站已经更新'), $messages);
    same($before, [$content(), tree($a->paths['media']), tree($theme)]);
    same(['owner', 'second'], $a->db->query('SELECT username FROM users ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    ok(!str_contains(file_get_contents($page), 'Renamed after the backup'), 'the site still shows the change');
    same([], glob(dirname($a->paths['db']) . '/restore-*'));

    // What was there before is listed as a backup of its own; restoring it brings the change back.
    $saved = array_keys(server_backups($a));
    ok(count($saved) === 1 && str_starts_with($saved[0], 'before-restore-'), json_encode($saved));
    same(200, $b->get('backup.file', ['name' => $saved[0]])->status);
    ok(str_contains($b->get('backup')->body, $saved[0]), 'the saved backup is not on the page');
    same(303, $b->post('backup', ['name' => $saved[0]])->status);
    ok(str_contains($b->flashes(), '网站已经更新'), 'the undo was not built');
    same($changed, [$content(), tree($a->paths['media']), tree($theme)]);
    ok(str_contains(file_get_contents($page), 'Renamed after the backup'), 'the undo did not reach the site');

    // Restoring the oldest of more copies than are kept: the others beyond go, the one restored from stays.
    $dir = $a->paths['backups'];
    foreach (glob("$dir/before-restore-*.zip") as $f) unlink($f);
    foreach (['20000101', '20010101', '20020101', '20030101'] as $day) copy($backup, "$dir/before-restore-$day-000000-0000aaaa.zip");
    same(303, $b->post('backup', ['name' => 'before-restore-20000101-000000-0000aaaa.zip'])->status);
    ok(str_contains($b->flashes(), '网站已经更新'), 'the oldest copy was not restored');
    $left = array_map('basename', glob("$dir/before-restore-*.zip"));
    same(['before-restore-20000101-000000-0000aaaa.zip', 'before-restore-20020101-000000-0000aaaa.zip', 'before-restore-20030101-000000-0000aaaa.zip'], array_slice($left, 0, 3));
    same(4, count($left), json_encode($left)); // and the copy of what was there
});

test('a full backup is restored on a host that keeps PHP to the folders of the site (open_basedir)', function () {
    // Only the step SQLite takes: every request in a process kept so would take minutes here.
    $b = admin_browser("restore-owner's");
    $a = $b->admin;
    $other = "$b->root/mili/data/other.sqlite";
    db_copy($a->db, $other);
    $a->run("UPDATE settings SET value = 'changed after the backup' WHERE key = 'email'");
    $run = "$b->root/run.php";
    file_put_contents($run, '<?php require ' . var_export(ROOT . '/mili/app/bootstrap.php', true) . ';'
        . ' $a = new Admin(site_paths($argv[1]), []); $a->req = new Request; copy_tables($a, $argv[2], "other"); echo "done";');
    $allowed = implode(PATH_SEPARATOR, [ROOT, realpath(sys_get_temp_dir()), sys_get_temp_dir()]);
    $p = proc_open([PHP_BINARY, '-d', "open_basedir=\"$allowed\"", $run, $b->root, $other], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
    $out = stream_get_contents($pipes[1]);
    ok(proc_close($p) === 0 && $out === 'done', $out);
    ok($a->value("SELECT value FROM settings WHERE key = 'email'") !== 'changed after the backup', 'the text is not back');
});

test('a folder is moved as soon as no file in it is open; a restore that cannot move one says so and changes nothing (Windows)', function () {
    if (PHP_OS_FAMILY !== 'Windows') return; // others move a folder whatever is open in it
    $b = admin_browser('restore-busy');
    $a = $b->admin;
    $css = "{$a->paths['template']}/{$a->theme()}/assets/css/main.css";
    write_file($css, 'a{}');
    $backup = scratch('restore-busy-zip') . '/b.zip';
    rename($b->get('backup.zip')->file, $backup);
    write_file($css, 'b{}');
    $hold = fopen($css, 'r'); // as the web server does while it sends the file
    ok(!move_dir(dirname($css), dirname($css) . '-moved', 0.2) && is_file($css), 'a folder with an open file was moved');
    same(303, $b->post('backup', [], [], ['backup' => [upload($backup)]])->status);
    $said = $b->flashes();
    ok(str_contains($said, '没有还原：没能换掉 template/') && file_get_contents($css) === 'b{}' && glob("{$a->paths['media']}/*"), $said);
    fclose($hold);
    // Open for a second in another program: the restore waits for it.
    $other = proc_open([PHP_BINARY, '-r', '$f = fopen($argv[1], "r"); echo "open"; usleep(1000000);', $css], [1 => ['pipe', 'w']], $pipes);
    same('open', fread($pipes[1], 4));
    same(303, $b->post('backup', [], [], ['backup' => [upload($backup)]])->status);
    proc_close($other);
    $said = $b->flashes();
    ok(str_contains($said, '已经从 b.zip 还原') && file_get_contents($css) === 'a{}', $said);
    same([], glob(dirname($a->paths['db']) . '/restore-*'));
});

test('a full backup takes the theme of the site to another one, by its folder name, and the site is built with it; a role other than 管理员 restores all but the theme', function () {
    $from = admin_browser('theme-from');
    $t = $from->admin->paths['template'];
    copy_tree("$t/" . $from->admin->theme(), "$t/acme");
    write_file("$t/acme/pages/home.twig", file_get_contents("$t/acme/pages/home.twig") . "<!-- made with acme -->\n");
    $from->admin->setSetting('theme', 'acme');
    $zip = scratch('theme-zip') . '/acme.zip';
    rename($from->get('backup.zip')->file, $zip);
    // It leaves out the accounts, the logs and the state, which a restore keeps as they are.
    $dir = scratch('theme-zip-db');
    $z = new ZipArchive();
    ok($z->open($zip) === true && $z->extractTo($dir, 'site.sqlite'), 'the backup has no site.sqlite');
    $z->close();
    same([0, 0, 0], array_map(fn ($t) => (int) (new PDO("sqlite:$dir/site.sqlite"))->query("SELECT count(*) FROM $t")->fetchColumn(), ['users', 'logs', 'state']));

    $b = admin_browser('theme-to');
    $a = $b->admin;
    ok(!is_dir("{$a->paths['template']}/acme"), 'the other site has acme already');
    $templates = tree($a->paths['template']);
    $a->run("INSERT INTO roles (name, menus, created_at) VALUES ('备份', 'backup', 'x')");
    $a->run("INSERT INTO users (username, password_hash, created_at, role_id) VALUES ('keeper', ?, 'x', ?)", [password_hash('correct horse battery', PASSWORD_DEFAULT), (int) $a->value('SELECT max(id) FROM roles')]);
    $b->session = [];
    same(303, $b->login('keeper')->status);
    // A copy of the database holds the accounts: only 管理员 downloads one.
    copy($a->paths['db'], "{$a->paths['backups']}/site-20260101-000000.sqlite");
    same(403, $b->get('backup.file', ['name' => 'site-20260101-000000.sqlite'])->status);
    same(303, $b->post('backup', [], [], ['backup' => [upload($zip)]])->status);
    $messages = $b->flashes();
    ok(str_contains($messages, '已经从 acme.zip 还原') && str_contains($messages, '备份里的模板 acme 没有一起还原，只有管理员能还原模板'), $messages);
    same('acme', $a->value("SELECT value FROM settings WHERE key = 'theme'"));
    same($templates, tree($a->paths['template']));

    $b->session = [];
    same(303, $b->login()->status);
    same(303, $b->post('backup', [], [], ['backup' => [upload($zip)]])->status);
    $messages = $b->flashes();
    ok(str_contains($messages, '备份里的模板 acme 也还原了') && str_contains($messages, '网站已经更新'), $messages);
    same(200, $b->get('backup.file', ['name' => 'site-20260101-000000.sqlite.gz'])->status);
    same(tree("$t/acme"), tree("{$a->paths['template']}/acme"));
    ok(str_contains(file_get_contents("{$a->paths['out']}/index.html"), '<!-- made with acme -->'), 'the site is not built with acme');
});

test('a restore refuses a damaged, foreign or unsafe backup and changes nothing; rich text is filtered again', function () {
    $b = admin_browser('restore-refused');
    $a = $b->admin;
    $theme = $a->theme();
    $good = scratch('refused-zip') . '/good.zip';
    rename($b->get('backup.zip')->file, $good);
    $z = new ZipArchive();
    $z->open($good);
    $database = $z->getFromName('site.sqlite');
    $z->close();
    $photo = $a->one('SELECT m.id, m.file FROM media m JOIN entry_media em ON em.media_id = m.id ORDER BY m.id LIMIT 1');
    $d = scratch('refused');
    write_file("$d/text.zip", 'not a zip at all');
    $ihdr = 'IHDR' . pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0);
    $huge = "\x89PNG\r\n\x1a\n" . pack('N', 13) . $ihdr . pack('N', crc32($ihdr)); // a header is all the check reads
    $cases = [
        'not a zip' => ["$d/text.zip", '不是完整备份的压缩包'],
        'photos only' => [changed_backup($good, '', ['site.sqlite' => null]), '没有数据库文件 site.sqlite'],
        'a path out of the folder' => [changed_backup($good, '', [], ['../evil.php' => '<?php']), '不认识的文件：../evil.php'],
        'a script among the photos' => [changed_backup($good, '', [], ['media/shell.php' => '<?php']), '不认识的文件：media/shell.php'],
        'a script named as a photo' => [changed_backup($good, '', ["media/{$photo['file']}" => '<?php system($_GET["c"]);']), "media/{$photo['file']} 不是 JPG"],
        'a photo too big to decode' => [changed_backup($good, '', ["media/{$photo['file']}" => $huge]), "media/{$photo['file']}：图片是 20000×20000 像素，太大了"],
        'two databases' => [changed_backup($good, '', [], ['copy/site.sqlite' => 'x']), '不止一个 site.sqlite'],
        'not a database' => [changed_backup($good, '', ['site.sqlite' => str_repeat('x', 100)]), '不是 SQLite 数据库'],
        'a damaged database' => [changed_backup($good, '', ['site.sqlite' => substr($database, 0, 4096)]), '已经损坏'],
        'a newer admin' => [changed_backup($good, 'PRAGMA user_version = 99'), '更新版本的后台'],
        'a trigger' => [changed_backup($good, 'CREATE TRIGGER t AFTER INSERT ON logs BEGIN DELETE FROM logs; END'), '不是这个后台生成的'],
        'a table of a module of SQLite' => [changed_backup($good, 'CREATE VIRTUAL TABLE v USING fts3(x)'), '不是这个后台生成的'],
        // A new SQLite does not make a table that calls it, an old one does and would run it.
        'a table that names a function that runs code of the file' => [changed_backup($good, "CREATE TABLE w (x CHECK (x <> 'fts3_tokenizer(1, 2)'))"), '不是这个后台生成的'],
        'two default languages' => [changed_backup($good, 'UPDATE languages SET is_default = 1'), '要有一种默认语言，而且只能有一种'],
        'no default language' => [changed_backup($good, 'UPDATE languages SET is_default = 0'), '要有一种默认语言，而且只能有一种'],
        'a language code that is a path' => [changed_backup($good, "UPDATE languages SET code = '../x' WHERE id = (SELECT max(id) FROM languages)"), '语言代号不合格'],
        'a photo name that is a path' => [changed_backup($good, "UPDATE media SET file = '../../config.php' WHERE id = {$photo['id']}"), '图片文件名不合格'],
        'a missing photo' => [changed_backup($good, '', ["media/{$photo['file']}" => null]), "缺少图片 media/{$photo['file']}"],
        'rows that do not fit together' => [changed_backup($good, "DELETE FROM media WHERE id = {$photo['id']}"), '外键检查没有通过'],
        'a script in the theme' => [changed_backup($good, '', [], ["template/$theme/pages/shell.php" => '<?php']), "不认识的文件：template/$theme/pages/shell.php"],
        'a script named as an asset' => [changed_backup($good, '', [], ["template/$theme/assets/x.php.css" => '<?php']), "不认识的文件：template/$theme/assets/x.php.css"],
        'server settings in the theme' => [changed_backup($good, '', [], ["template/$theme/assets/.htaccess" => 'SetHandler application/x-httpd-php']), "不认识的文件：template/$theme/assets/.htaccess"],
        'a theme folder that is a path' => [changed_backup($good, '', [], ['template/../mili/x.twig' => 'x']), '不认识的文件：template/../mili/x.twig'],
        'a theme without its home page' => [changed_backup($good, '', ["template/$theme/pages/home.twig" => null]), "备份里的模板 $theme 不能用：缺少 pages/home.twig"],
    ];
    $state = fn () => [db_dump($a->db), tree($a->paths['media']), tree($a->paths['out']), glob(dirname($a->paths['db']) . '/restore-*'), tree($a->paths['template']), server_backups($a)];
    $start = $state();
    foreach ($cases as $case => [$file, $why]) {
        same(303, $b->post('backup', [], [], ['backup' => [upload($file, 'x.zip')]])->status, $case);
        $messages = $b->flashes();
        ok(str_contains($messages, '没有还原：') && str_contains($messages, $why), "$case: $messages");
        same($start, $state(), $case);
    }
    foreach ([[UPLOAD_ERR_INI_SIZE, 'upload_max_filesize'], [UPLOAD_ERR_NO_FILE, '没有选择备份文件']] as [$error, $why]) {
        $b->post('backup', [], [], ['backup' => [upload("$d/none.zip", 'big.zip', $error)]]);
        ok(str_contains($b->flashes(), $why), $why);
    }
    $b->post('backup', ['name' => '../site.sqlite']);
    ok(str_contains($b->flashes(), '没有这个备份'), 'a path was taken as the name of a backup');
    same($start, $state());

    // Past every check, the copy fails (a setting that is there twice): the photos and the theme go back as they were. Only
    // the copy of what was there, saved before the swap, stays.
    $other = changed_backup($good, 'CREATE TABLE twice (key TEXT, value TEXT NOT NULL); INSERT INTO twice SELECT key, value FROM settings; INSERT INTO twice SELECT key, value FROM settings;
        DROP TABLE settings; ALTER TABLE twice RENAME TO settings', ["template/$theme/pages/home.twig" => 'Another home page']);
    same(303, $b->post('backup', [], [], ['backup' => [upload($other, 'x.zip')]])->status);
    ok(str_contains($b->flashes(), '不符合要求（表 settings）'), 'the copy did not fail');
    same(array_slice($start, 0, 5), array_slice($state(), 0, 5));
    same(1, count(server_backups($a)));

    // A script in the rich text is dropped, as the editor's form drops it.
    $rich = (int) $a->value("SELECT id FROM model_fields WHERE type = 'richtext' LIMIT 1");
    $entry = (int) $a->value('SELECT min(id) FROM entries');
    $lang = $a->defaultLang();
    $file = changed_backup($good, "INSERT OR REPLACE INTO entry_values (entry_id, field_id, lang, value) VALUES ($entry, $rich, '$lang', '<p>Kept</p><script>alert(1)</script>')");
    same(303, $b->post('backup', [], [], ['backup' => [upload($file, 'rich.zip')]])->status);
    ok(str_contains($b->flashes(), '已经从 rich.zip 还原'), 'the backup with rich text was refused');
    same('<p>Kept</p>', $a->value('SELECT value FROM entry_values WHERE entry_id = ? AND field_id = ? AND lang = ?', [$entry, $rich, $lang]));
});

test('columns, specification rows, texts, languages and settings are edited, checked and built', function () {
    $b = admin_browser('catalog');
    $a = $b->admin;
    $all = fn (string $en, string $zh, string $fr) => ['en' => $en, 'zh' => $zh, 'fr' => $fr];
    $root = (int) $a->value("SELECT id FROM columns WHERE slug = 'products'");
    $model = (int) $a->value("SELECT id FROM models WHERE key = 'product'");

    // A category (a column with its own page) with a subcategory (one that only groups) and one product; a column
    // with something in it is not deleted.
    $column = ['model' => $model, 'item_template' => 'product'];
    same(303, $b->post('column', [], $column + ['parent' => $root, 'slug' => 'test-cat', 'is_page' => '1', 'list_template' => 'category',
        'name' => $all('Test', '测试', 'Essai'), 'intro' => $all('Intro', '简介', 'Intro')])->status);
    $cat = (int) $a->value("SELECT id FROM columns WHERE slug = 'test-cat'");
    same(422, $b->post('column', [], $column + ['parent' => $cat, 'slug' => 'test-cat', 'name' => $all('S', 'S', 'S')])->status); // slug taken
    same(303, $b->post('column', [], $column + ['parent' => $cat, 'slug' => 'test-sub', 'name' => $all('Sub', '子类', 'Sous')])->status);
    $sub = (int) $a->value("SELECT id FROM columns WHERE slug = 'test-sub'");
    same(303, $b->post('entry', ['column' => $sub], ['column' => $sub, 'slug' => 'test-item', 'status' => 'published', 'f' => ['title' => $all('Item', '产品', 'Article')]])->status);
    same(303, $b->post('column.delete', ['id' => $cat])->status);
    ok(str_contains($b->flashes(), '里面还有子栏目或内容'), 'a column with a column below it was deleted');

    // A specification row, the interface texts, the settings, and a home page photo.
    $spec = ['name' => '电压', 'type' => 'text', 'lang_mode' => 'either', 'grp' => 'specs', 'label' => $all('Voltage', '电压', 'Tension')];
    same(303, $b->post('field', ['model' => $model], ['key' => 'voltage'] + $spec)->status);
    same(422, $b->post('field', ['model' => $model], ['key' => 'Voltage!'] + $spec)->status);
    same(303, $b->post('texts', ['group' => 'hero'], ['text' => ['hero.lead' => ['en' => "Made\r\nwell"], 'no.such.key' => ['en' => 'x']]])->status);
    same("Made\nwell", $a->value("SELECT value FROM ui_strings WHERE key = 'hero.lead' AND lang = 'en'"));
    same(0, (int) $a->value("SELECT count(*) FROM ui_strings WHERE key = 'no.such.key'"));
    $settings = array_column($a->all('SELECT key, value FROM settings'), 'value', 'key');
    $res = $b->post('settings', [], ['set' => ['siteUrl' => 'maisom.com', 'social.x' => 'http://x.com/m', 'formsubmitId' => 'a@b.co?_next=https://x.com',
        'analytics.ga4' => "G-1');alert(1)//"], 'text' => ['copyright' => ['fr' => ' ']]]);
    same(422, $res->status);
    foreach (['正式网址要填网站的地址', '要以 https:// 开头', 'FormSubmit 只能填邮箱', '要填 GA4 的衡量 ID', '没有填写'] as $error) ok(str_contains($res->body, $error), "the settings error \"$error\" is not shown");
    same($settings, array_column($a->all('SELECT key, value FROM settings'), 'value', 'key'));
    $photo = scratch('hero') . '/hero.jpg';
    imagejpeg(imagecreatetruecolor(1000, 1000), $photo);
    same(303, $b->post('settings', [], ['set' => ['siteUrl' => 'http://www.maisom-test.com']], ['image_hero' => [upload($photo)]])->status);
    same('http://www.maisom-test.com', $a->value("SELECT value FROM settings WHERE key = 'siteUrl'"));
    same($settings['email'], $a->value("SELECT value FROM settings WHERE key = 'email'")); // a field left out keeps its value
    $hero = $a->value("SELECT value FROM settings WHERE key = 'image.hero'");
    same([624, 912], array_slice(getimagesize("{$a->paths['media']}/$hero"), 0, 2));

    // Languages: the default one cannot be switched off; a new one starts switched off, at 0 %.
    $en = (int) $a->value("SELECT id FROM languages WHERE code = 'en'");
    same(303, $b->post('language.toggle', ['id' => $en])->status);
    ok(str_contains($b->flashes(), '默认语言不能停用'), 'the default language was switched off');
    same(303, $b->post('languages', [], ['code' => 'de', 'name' => 'Deutsch', 'short' => 'DE', 'hreflang' => 'de', 'html_lang' => 'de', 'og_locale' => 'de_DE'])->status);
    same(0, (int) $a->value("SELECT enabled FROM languages WHERE code = 'de'"));
    ok(str_contains($b->get('languages')->body, '0%'), 'no progress for the new language');
    check_site(load_site($a->db, true), $progress);
    ok($progress['de']['total'] > 0 && $progress['de']['done'] === 0 && $progress['en']['done'] === $progress['en']['total'], json_encode($progress));

    // The build shows all of it; then the empty categories go, and so do their pages.
    same(303, $b->post('build')->status);
    $report = json_decode($a->state('last_build'), true);
    ok($report['ok'], 'the build failed: ' . ($report['error'] ?? ''));
    $html = $a->paths['out'];
    ok(is_file("$html/products/test-cat/test-item/index.html") && is_file("$html/fr/products/test-cat/index.html"), 'the new category was not built');
    ok(str_contains(file_get_contents("$html/products/test-cat/test-item/index.html"), 'Voltage'), 'the new specification row is not on the page');
    ok(str_contains(file_get_contents("$html/index.html"), "/upload/media/$hero") && is_file("{$a->paths['media']}/$hero"), 'the home page photo is not on the site');
    ok(!is_dir("$html/de"), 'a disabled language was built');

    same(303, $b->post('entry.delete', ['id' => $a->value("SELECT id FROM entries WHERE slug = 'test-item'")])->status);
    same(303, $b->post('column.delete', ['id' => $sub])->status);
    same(303, $b->post('column.delete', ['id' => $cat])->status);
    same(0, (int) $a->value("SELECT count(*) FROM columns WHERE slug LIKE 'test-%'"));
    same(303, $b->post('settings', [], ['reset_image_hero' => '1'])->status);
    ok(!is_file("{$a->paths['media']}/$hero"), 'the replaced home page photo was kept');
    same(303, $b->post('build')->status);
    ok(json_decode($a->state('last_build'), true)['ok'], 'the second build failed');
    ok(!is_dir("$html/products/test-cat") && !is_file("{$a->paths['media']}/$hero"), 'the deleted category is still on the site');
    ok(str_contains(file_get_contents("$html/index.html"), '/template/maisom/assets/img/hero.webp'), 'the template photo did not come back');
});

test('SEO of a column and of an entry: saved for each language, too long refused, copied with the entry and on the built pages; a single page has it on its column; the share image', function () {
    $b = admin_browser('seo');
    $a = $b->admin;
    $c = $a->one("SELECT c.* FROM columns c JOIN models m ON m.id = c.model_id WHERE m.kind = 'list' AND c.is_page = 1 ORDER BY c.id LIMIT 1");
    // The edit form of the column as the browser sends it back unchanged.
    $form = ['parent' => $c['parent_id'] ?? 0, 'model' => $c['model_id'], 'slug' => $c['slug'], 'list_template' => $c['list_template'], 'item_template' => $c['item_template'],
        'cover' => $c['cover_media_id'] ?? '', 'name' => [], 'intro' => []] + array_filter(['is_page' => '1', 'in_nav' => $c['in_nav'] ? '1' : null]);
    foreach ($a->all('SELECT lang, name, intro FROM column_i18n WHERE column_id = ?', [$c['id']]) as $t) [$form['name'][$t['lang']], $form['intro'][$t['lang']]] = [$t['name'], $t['intro']];
    ok(str_contains($b->get('column', ['id' => $c['id']])->body, 'name="seo[title][en]"'), 'the column form has no SEO');
    $res = $b->post('column', ['id' => $c['id']], $form + ['seo' => ['title' => ['en' => str_repeat('长', 201)]]]);
    ok($res->status === 422 && str_contains($res->body, '最多 200 个字，现在 201 个'), 'a title too long was saved');
    same(303, $b->post('column', ['id' => $c['id']], $form + ['seo' => ['title' => ['en' => ' Our range '], 'keywords' => ['en' => "a,\r\nb"], 'description' => ['en' => "One.\r\nTwo."]]])->status);
    $seo = fn (string $lang) => $a->one('SELECT seo_title, seo_keywords, seo_description FROM column_i18n WHERE column_id = ? AND lang = ?', [$c['id'], $lang]);
    same([['seo_title' => 'Our range', 'seo_keywords' => 'a, b', 'seo_description' => "One.\nTwo."], ['seo_title' => '', 'seo_keywords' => '', 'seo_description' => '']], [$seo('en'), $seo('zh')]);
    ok(str_contains($b->get('column', ['id' => $c['id']])->body, '<details class="seo" open>'), 'the filled-in SEO is closed');
    $site = load_site($a->db);
    $html = $a->paths['out'];
    ok(str_contains(file_get_contents($html . page_url('en', $site['columns'][$c['id']]['route'], $site['default_lang']) . 'index.html'), '<title>Our range</title>'), 'the column page has not its SEO title');

    // An entry: a row only for the languages filled in; copied with it; gone when emptied.
    $id = (int) $a->value("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.kind = 'list' AND e.status = 'published' ORDER BY e.id LIMIT 1");
    $slug = $a->value('SELECT slug FROM entries WHERE id = ?', [$id]);
    ok(str_contains($b->get('entry', ['id' => $id])->body, 'name="seo[description][zh]"'), 'the entry form has no SEO');
    $entry = entry_form($a, $id);
    same(422, $b->post('entry', ['id' => $id], $entry + ['seo' => ['description' => ['zh' => str_repeat('长', 501)]]])->status);
    same(303, $b->post('entry', ['id' => $id], $entry + ['seo' => ['title' => ['zh' => '加湿器 | 迈森'], 'keywords' => ['zh' => '加湿器']]])->status);
    $rows = fn (int $id) => $a->all('SELECT lang, title, keywords, description FROM entry_seo WHERE entry_id = ? ORDER BY lang', [$id]);
    same([['lang' => 'zh', 'title' => '加湿器 | 迈森', 'keywords' => '加湿器', 'description' => '']], $rows($id));
    [$en, $zh] = array_map(fn ($rel) => file_get_contents("$html/$rel"), array_slice(product_pages($a->db, $slug), 0, 2));
    ok(str_contains($zh, '<title>加湿器 | 迈森</title>') && !str_contains($en, '迈森</title>'), 'the SEO title is not on the Chinese page only');
    same(303, $b->post('entry.copy', ['id' => $id])->status);
    same($rows($id), $rows((int) $a->value('SELECT id FROM entries WHERE slug = ?', ["$slug-2"])));
    same(303, $b->post('entry', ['id' => $id], $entry)->status);
    same([], $rows($id));

    // A single page: its SEO is that of its column.
    $single = (int) $a->value("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.kind = 'single' LIMIT 1");
    ok($single > 0, 'the fixture has no single page');
    $body = $b->get('entry', ['id' => $single])->body;
    ok(!str_contains($body, 'name="seo[') && str_contains($body, '这个页面的 SEO 标题、关键词和描述在'), 'the single page has an SEO of its own');
    same(303, $b->post('entry', ['id' => $single], entry_form($a, $single) + ['seo' => ['title' => ['en' => 'X']]])->status);
    same([], $rows($single));

    // The share image: cropped to 1200×630 and on the site.
    $file = scratch('share') . '/share.jpg';
    imagejpeg(imagecreatetruecolor(1600, 1000), $file);
    same(303, $b->post('settings', [], [], ['image_share' => [upload($file)]])->status);
    $share = $a->value("SELECT value FROM settings WHERE key = 'image.share'");
    same([1200, 630], array_slice(getimagesize("{$a->paths['media']}/$share"), 0, 2));
    ok(json_decode($a->state('last_build'), true)['ok'], 'the build failed');
});

test('百度主动推送: the pages a build publishes for the first time go to Baidu, only from the admin at the site address; the answer is logged', function () {
    $b = admin_browser('baidu');
    $a = $b->admin;
    $basic = ['theme' => 'light', 'accent' => 'navy', 'lang' => 'zh']; // without auto_build: a save leaves its pages unpublished
    $res = $b->post('config', [], $basic + ['baidu_push' => 'http://evil.example/urls?site=https://www.example.com&token=abc']);
    ok($res->status === 422 && str_contains($res->body, '接口调用地址整个粘贴进来'), 'another address was taken');
    $api = 'http://data.zz.baidu.com/urls?site=https://www.example.com&token=abc123';
    same(303, $b->post('config', [], $basic + ['baidu_push' => " $api "])->status);
    same([0, $api], [$a->config('basic')['auto_build'], $a->config('basic')['baidu_push']]);
    $sent = [];
    $answer = [200, '{"remain":98,"success":3}'];
    $a->post = function (string $url, string $text) use (&$sent, &$answer): ?array {
        $sent[] = [$url, $text];
        return $answer;
    };
    $col = (int) $a->value("SELECT c.id FROM columns c JOIN models m ON m.id = c.model_id WHERE m.kind = 'list' ORDER BY c.id LIMIT 1");
    $add = fn (string $slug) => same(303, $b->post('entry', ['column' => $col], ['column' => $col, 'slug' => $slug, 'status' => 'published',
        'f' => ['title' => ['en' => 'New', 'zh' => '新', 'fr' => 'Neuf']]])->status);

    // Built on this computer: nothing goes out. At the site address: the pages of the new entry, once.
    $add('new-here');
    ok(run_build($a)['ok'], 'the build failed');
    same([], $sent);
    $add('new-there');
    $a->req = new Request(host: 'WWW.Example.com:443');
    ok(run_build($a)['ok'], 'the build failed');
    $urls = array_map(fn ($rel) => 'https://www.example.com/' . substr($rel, 0, -strlen('index.html')), product_pages($a->db, 'new-there'));
    same(1, count($sent));
    same($api, $sent[0][0]);
    $lines = explode("\n", $sent[0][1]);
    sort($lines);
    sort($urls);
    same($urls, $lines);
    ok(run_build($a)['ok'], 'the build failed');
    same(1, count($sent));

    // What Baidu answers, in the log.
    $answer = [401, '{"error":401,"message":"token is not valid"}'];
    baidu_push($a, ['index.html', 'assets/css/site.css']);
    same(['https://www.example.com/'], explode("\n", $sent[1][1]));
    $answer = null;
    baidu_push($a, ['index.html']);
    same(['百度推送：提交 3 个网址，收下 3 个，今天还能推送 98 个', '百度推送失败：token is not valid', '百度推送失败：百度没有回应'],
        array_column($a->all("SELECT message FROM logs WHERE message LIKE '百度推送%' ORDER BY id"), 'message'));
});

test('搜索引擎验证: the code of the <meta> tag of Google, Bing or Baidu is kept, pasted alone or in the whole tag; anything else is refused', function () {
    $b = admin_browser('verify');
    $a = $b->admin;
    $google = '<meta name="google-site-verification" content="AbC-123_xyz.Q" />';
    $res = $b->post('settings', [], ['set' => ['verify.google' => $google, 'verify.baidu' => 'codeva-abc" onload="alert(1)']]);
    same(422, $res->status);
    ok(str_contains($res->body, '验证代码只能有字母、数字'), 'no message for a wrong code');
    same(0, (int) $a->value("SELECT count(*) FROM settings WHERE key LIKE 'verify.%'"));
    same(303, $b->post('settings', [], ['set' => ['verify.google' => $google, 'verify.bing' => ' 0123456789ABCDEF0123456789ABCDEF ',
        'verify.baidu' => "<meta name='baidu-site-verification' content='codeva-Ab12Cd34' />"]])->status);
    same(['verify.baidu' => 'codeva-Ab12Cd34', 'verify.bing' => '0123456789ABCDEF0123456789ABCDEF', 'verify.google' => 'AbC-123_xyz.Q'],
        array_column($a->all("SELECT key, value FROM settings WHERE key LIKE 'verify.%' ORDER BY key"), 'value', 'key'));
    ok(str_contains($b->get('settings')->body, 'name="set[verify.google]" value="AbC-123_xyz.Q"'), 'the form does not show the code');
});

test('站点信息: the logo keeps its proportions and transparency; the header and footer of every page show it until it is reset', function () {
    $b = admin_browser('logo');
    $a = $b->admin;
    ok(str_contains($b->get('settings')->body, 'name="image_logo"'), 'no logo upload on 站点信息');
    $file = scratch('logo') . '/logo.png';
    $img = imagecreatetruecolor(600, 150);
    imagesavealpha($img, true);
    imagealphablending($img, false);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    imagefilledrectangle($img, 20, 20, 200, 130, imagecolorallocate($img, 27, 43, 87));
    imagepng($img, $file);
    same(303, $b->post('settings', [], [], ['image_logo' => [upload($file)]])->status);
    $logo = $a->value("SELECT value FROM settings WHERE key = 'image.logo'");
    $saved = imagecreatefromstring(file_get_contents("{$a->paths['media']}/$logo"));
    same([600, 150], [imagesx($saved), imagesy($saved)]);
    same(127, imagecolorsforindex($saved, imagecolorat($saved, 590, 5))['alpha'], 'the background is no longer transparent');
    $build = json_decode($a->state('last_build'), true);
    ok($build['ok'], 'the build failed: ' . ($build['error'] ?? ''));
    $html = $a->paths['out'];
    foreach (['index.html', 'products/index.html', 'zh/index.html'] as $page) {
        $src = file_get_contents("$html/$page");
        ok(substr_count($src, "/upload/media/$logo") === 2 && !str_contains($src, 'logo-navy.png') && !str_contains($src, 'logo-white.png'), "$page does not show the logo in the header and footer");
    }

    same(303, $b->post('settings', [], ['reset_image_logo' => '1'])->status);
    ok(!is_file("{$a->paths['media']}/$logo"), 'the logo was kept after the reset');
    $src = file_get_contents("$html/index.html");
    ok(str_contains($src, '<img src="/template/maisom/assets/img/logo-navy.png" alt="MAISOM" width="347" height="102">') && str_contains($src, '<img class="footer-logo" src="/template/maisom/assets/img/logo-white.png"'), 'the template logo did not come back');
});

test('站点信息 › 网站名称 starts as MILICMS and names the admin: its top left, its browser tabs and its sign-in page', function () {
    $b = admin_browser('site-name');
    ok(str_contains($b->get('settings')->body, 'name="set[siteName]" value="MILICMS"'), 'the name does not start as MILICMS');
    $res = $b->post('settings', [], ['set' => ['siteName' => '  ']]);
    ok($res->status === 422 && str_contains($res->body, '网站名称没有填写'), 'an empty name was saved');
    same(303, $b->post('settings', [], ['set' => ['siteName' => 'Acme 贸易']])->status);
    $body = $b->get('home')->body;
    ok(str_contains($body, ' title="仪表盘">A<span class="mark-rest">cme 贸易</span></a>') && str_contains($body, '· Acme 贸易 网站后台</title>'), 'the admin does not show the new name');
    $b->post('logout');
    ok(str_contains($b->get('login')->body, '<span class="mark">Acme 贸易</span>'), 'the sign-in page does not show the new name');
});

test('栏目: a column moves anywhere but into itself; taken or reserved addresses, missing templates and the column the theme needs are refused', function () {
    $b = admin_browser('columns');
    $a = $b->admin;
    $col = fn (string $slug) => $a->one('SELECT * FROM columns WHERE slug = ?', [$slug]);
    // The edit form of a column as the browser sends it back unchanged.
    $form = function (array $c) use ($a): array {
        $f = ['parent' => $c['parent_id'] ?? 0, 'model' => $c['model_id'], 'slug' => $c['slug'], 'is_page' => (bool) $c['is_page'], 'in_nav' => (bool) $c['in_nav'], 'list_template' => $c['list_template'],
            'item_template' => $c['item_template'], 'cover' => $c['cover_media_id'] ?? '', 'name' => [], 'intro' => []];
        foreach ($a->all('SELECT lang, name, intro FROM column_i18n WHERE column_id = ?', [$c['id']]) as $t) {
            $f['name'][$t['lang']] = $t['name'];
            $f['intro'][$t['lang']] = $t['intro'];
        }
        return $f;
    };
    $root = $col('products');
    $cat = $a->one('SELECT * FROM columns WHERE parent_id = ? ORDER BY sort LIMIT 1', [$root['id']]);
    $other = $a->one('SELECT * FROM columns WHERE parent_id = ? ORDER BY sort DESC LIMIT 1', [$root['id']]);
    $sub = $a->one('SELECT * FROM columns WHERE parent_id = ? ORDER BY sort LIMIT 1', [$cat['id']]);
    $body = $b->get('columns')->body;
    ok(strpos($body, "id=\"c{$root['id']}\"") < strpos($body, "id=\"c{$cat['id']}\"") && strpos($body, "id=\"c{$cat['id']}\"") < strpos($body, "id=\"c{$sub['id']}\""), 'the tree is not in site order');
    ok(!str_contains($body, "action=\"?r=column.delete&amp;id={$root['id']}\""), 'the column the theme needs can be deleted');

    $columns = fn () => [$a->all('SELECT * FROM columns ORDER BY id'), $a->all('SELECT * FROM column_i18n ORDER BY column_id, lang')];
    $before = $columns();
    // Not into itself or below itself; not at the top with the address of a language or a folder of the build.
    foreach ([$cat['id'], $sub['id']] as $parent) same(422, $b->post('column', ['id' => $cat['id']], ['parent' => $parent] + $form($cat))->status);
    // The admin's folder too: its first name admin, and the name it has now.
    $b->script = '/houtai/index.php';
    foreach (['en', 'fr', 'assets', 'admin', 'houtai', 'mili', 'template', 'upload', 'html'] as $slug) same(422, $b->post('column', ['id' => $sub['id']], ['parent' => 0, 'slug' => $slug] + $form($sub))->status, $slug);
    $b->script = '/index.php';
    // Only a template the theme has; home is the home page's.
    $res = $b->post('column', ['id' => $cat['id']], ['list_template' => 'home'] + $form($cat));
    ok($res->status === 422 && str_contains($res->body, '请从列表里选择页面模板'), 'the home template was taken for a column');
    same(422, $b->post('column', ['id' => $sub['id']], ['item_template' => '../products'] + $form($sub))->status);
    same(422, $b->post('column', ['id' => $sub['id']], ['cover' => 99999] + $form($sub))->status);
    // The column the theme finds by name keeps its address, and stays.
    $res = $b->post('column', ['id' => $root['id']], ['slug' => 'catalog'] + $form($root));
    ok($res->status === 422 && str_contains($res->body, '网站模板用网址名 products'), 'the column the theme needs was renamed');
    same(303, $b->post('column.delete', ['id' => $root['id']])->status);
    ok(str_contains($b->flashes(), '不能删除'), 'no reason given for keeping the column the theme needs');
    same($before, $columns());

    // A new column starts like the last one beside it: below a category, one that only groups, of the same model, with
    // the templates of the model.
    $res = $b->get('column', ['parent' => $cat['id']]);
    ok(str_contains($res->body, 'value="1"> 有自己的页面') && str_contains($res->body, "<option value=\"{$cat['model_id']}\" selected>") && !str_contains($res->body, '<option value="product" selected>'), 'a new subcategory does not start like the others');
    ok(str_contains($b->get('column', ['parent' => $root['id']])->body, 'value="1" checked> 有自己的页面'), 'a new category does not start with a page of its own');

    // The model stays while the column holds entries.
    $news = (int) $a->value("SELECT id FROM models WHERE key = 'news'");
    same(303, $b->post('column', ['id' => $sub['id']], ['model' => $news] + $form($sub))->status);
    same($sub['model_id'], $col($sub['slug'])['model_id']);
    // Moved to another category: last there, and the pages of its products move with it.
    same(303, $b->post('column', ['id' => $sub['id']], ['parent' => $other['id']] + $form($sub))->status);
    $moved = $col($sub['slug']);
    same([$other['id'], (int) $a->value('SELECT max(sort) FROM columns WHERE parent_id = ?', [$other['id']])], [$moved['parent_id'], $moved['sort']]);
    ok(json_decode($a->state('last_build'), true)['ok'], 'the build after the move failed');
    $item = $a->value("SELECT slug FROM entries WHERE column_id = ? AND status = 'published' ORDER BY id LIMIT 1", [$sub['id']]);
    ok(is_file("{$a->paths['out']}/products/{$other['slug']}/$item/index.html") && file_get_contents("{$a->paths['out']}/products/{$cat['slug']}/$item/moved.txt") === "/products/{$other['slug']}/$item/\n", 'the product page did not move with its column');
    // Any column takes a photo of the entries in it as its cover.
    $photo = (int) $a->value('SELECT em.media_id FROM entry_media em JOIN entries e ON e.id = em.entry_id WHERE e.column_id = ? ORDER BY em.sort LIMIT 1', [$sub['id']]);
    same(303, $b->post('column', ['id' => $sub['id']], ['cover' => $photo] + $form($moved))->status);
    same($photo, $col($sub['slug'])['cover_media_id']);
});

test('栏目 list: names, addresses, models, templates and order are changed in place and saved together, or not at all', function () {
    $b = admin_browser('columns-list');
    $a = $b->admin;
    $root = $a->one("SELECT * FROM columns WHERE slug = 'products'");
    [$cat, $other] = $a->all('SELECT * FROM columns WHERE parent_id = ? ORDER BY sort, id LIMIT 2', [$root['id']]);
    $body = $b->get('columns')->body;
    ok(str_contains($body, "form=\"columns-form\" name=\"col[{$cat['id']}][slug]\"") && str_contains($body, '保存全部'), 'the list cannot be edited');
    ok((bool) preg_match('/name="col\[' . $root['id'] . '\]\[slug\]"[^>]*readonly/', $body), 'the address the theme needs can be changed');
    ok((bool) preg_match('/name="col\[' . $cat['id'] . '\]\[model\]"[^>]*disabled/', $body) === false, 'a column without entries of its own cannot change its model');
    $state = fn () => [$a->all('SELECT * FROM columns ORDER BY id'), $a->all('SELECT * FROM column_i18n ORDER BY column_id, lang')];
    $before = $state();

    // Anything wrong: nothing is saved, each problem shows at its row, and what was typed stays.
    $res = $b->post('columns', [], ['col' => [
        $cat['id'] => ['name' => '新名字', 'slug' => 'Bad Slug'],
        $other['id'] => ['sort' => 'x', 'list_template' => '../home'],
        $root['id'] => ['slug' => 'catalog'],
    ]]);
    same(422, $res->status);
    foreach (['网址名只能用小写字母', '排序要填数字', '请从列表里选择页面模板', '网站模板用网址名 products'] as $error) ok(str_contains($res->body, $error), "the error \"$error\" is not shown");
    ok(str_contains($res->body, 'value="Bad Slug"') && str_contains($res->body, 'value="新名字"'), 'what was typed is lost');
    $res = $b->post('columns', [], ['col' => [$cat['id'] => ['slug' => 'same-new'], $other['id'] => ['slug' => 'same-new']]]);
    ok($res->status === 422 && substr_count($res->body, '上面不止一个栏目填了这个网址名') === 2, 'two columns were given one address');
    same($before, $state());

    // Saved together: the Chinese name, an address (the pages move with it), a template and the order. (Not the list
    // template: the theme's product pages link to the sections of category.twig, so the build would refuse the generic
    // list.) The model of
    // a column holding entries stays; an empty one can become a single page, which is then made.
    $empty = $a->run("INSERT INTO columns (parent_id, model_id, slug, sort, is_page, list_template, item_template) VALUES (NULL, ?, 'empty-col', 99, 1, '', '')", [$cat['model_id']]);
    foreach (['en' => 'Empty', 'zh' => '空栏目', 'fr' => 'Vide'] as $l => $n) $a->run('INSERT INTO column_i18n (column_id, lang, name, intro) VALUES (?, ?, ?, ?)', [$empty, $l, $n, '']);
    $sub = (int) $a->value('SELECT id FROM columns WHERE parent_id = ? LIMIT 1', [$cat['id']]);
    $page = (int) $a->value("SELECT id FROM models WHERE key = 'page'");
    $en = $a->value("SELECT name FROM column_i18n WHERE column_id = ? AND lang = 'en'", [$cat['id']]);
    $res = $b->post('columns', [], ['col' => [
        $cat['id'] => ['name' => '  新的中文名  ', 'slug' => "{$cat['slug']}-new", 'item_template' => '', 'sort' => '2'],
        $sub => ['model' => $page],
        $empty => ['model' => $page],
    ]]);
    same(303, $res->status, $res->body);
    ok(str_contains($b->flashes(), '新的单页请在「单页」里填写内容'), 'no word on the new single page');
    $now = $a->one('SELECT * FROM columns WHERE id = ?', [$cat['id']]);
    same(["{$cat['slug']}-new", '', ''], [$now['slug'], $now['list_template'], $now['item_template']]); // both follow the model
    same(['新的中文名', $en], [$a->value("SELECT name FROM column_i18n WHERE column_id = ? AND lang = 'zh'", [$cat['id']]), $a->value("SELECT name FROM column_i18n WHERE column_id = ? AND lang = 'en'", [$cat['id']])]);
    same([$other['id'], $cat['id']], array_map('intval', array_column($a->all('SELECT id FROM columns WHERE parent_id = ? ORDER BY sort, id LIMIT 2', [$root['id']]), 'id')));
    same($cat['model_id'], $a->value('SELECT model_id FROM columns WHERE id = ?', [$sub]));
    same(['empty-col', '空栏目'], [$a->value('SELECT slug FROM entries WHERE column_id = ?', [$empty]),
        $a->value("SELECT v.value FROM entry_values v JOIN entries e ON e.id = v.entry_id WHERE e.column_id = ? AND v.lang = 'zh'", [$empty])]);
    same(1, (int) $a->value("SELECT count(*) FROM logs WHERE type = 'change' AND message LIKE ?", ["修改栏目 {$cat['slug']}-new、empty-col，调整栏目顺序"]));
    $html = $a->paths['out'];
    $build = json_decode($a->state('last_build'), true);
    ok($build['ok'], 'the build after saving failed: ' . ($build['error'] ?? ''));
    ok(is_file("$html/products/{$cat['slug']}-new/index.html") && !is_dir("$html/products/{$cat['slug']}") && is_file("$html/empty-col/index.html"), 'the pages do not follow the columns');

    // Sent again unchanged: nothing to save.
    same(303, $b->post('columns', [], ['col' => [$cat['id'] => ['slug' => "{$cat['slug']}-new", 'sort' => '2']]])->status);
    ok(str_contains($b->flashes(), '没有修改'), 'an unchanged list was saved');
});

test('栏目 批量新增: one column a line, named in every language, like the columns beside it; any wrong line adds none', function () {
    $b = admin_browser('columns-batch');
    $a = $b->admin;
    $decor = $a->one("SELECT * FROM columns WHERE slug = 'home-decor'");
    $last = $a->one('SELECT * FROM columns WHERE parent_id = ? ORDER BY sort DESC LIMIT 1', [$decor['id']]);
    $open = '/<dialog id="columns-batch"[^>]* open>/';
    $body = $b->get('columns')->body;
    ok(str_contains($body, 'data-dialog="columns-batch"') && !preg_match($open, $body), 'no closed dialog of 批量新增 on the list');
    ok((bool) preg_match($open, $b->get('columns', ['batch' => 1])->body), '?batch=1 does not open it');
    $state = fn () => [$a->all('SELECT * FROM columns ORDER BY id'), $a->all('SELECT * FROM column_i18n ORDER BY column_id, lang')];
    $before = $state();

    $res = $b->post('columns.add', [], ['parent' => $decor['id'], 'model' => '0', 'lines' => "花瓶|vases\r\n|empty\r\n摆件|Bad Slug\r\n托盘|vases\r\n灯具|tableware"]);
    same(422, $res->status);
    ok((bool) preg_match($open, $res->body) && str_contains($res->body, "托盘|vases\n灯具|tableware</textarea>"), 'the dialog or what was typed is gone');
    foreach (['第 2 行：请写栏目名称', '第 3 行：网址名只能用小写字母', '第 4 行：网址名 vases 和第 1 行重复', '第 5 行：这个网址名已经被别的栏目或内容用了'] as $error) {
        ok(str_contains($res->body, $error), "the error \"$error\" is not shown");
    }
    ok(!str_contains($res->body, '第 1 行：'), 'a good line is called wrong');
    same($before, $state());

    // Blank lines are skipped; an English name makes the address, a Chinese one is numbered.
    same(303, $b->post('columns.add', [], ['parent' => $decor['id'], 'model' => '0', 'lines' => "花瓶｜vases\n  \nTea Sets\n摆件"])->status);
    $flash = $b->flashes();
    ok(str_contains($flash, '已新增 3 个栏目：vases、tea-sets、home-decor-1') && str_contains($flash, '网址名 home-decor-1 是自动编的'), "the flash does not say what was added: $flash");
    $new = $a->all('SELECT * FROM columns WHERE parent_id = ? AND sort > ? ORDER BY sort', [$decor['id'], $last['sort']]);
    same(['vases', 'tea-sets', 'home-decor-1'], array_column($new, 'slug'));
    foreach ($new as $c) same([$last['model_id'], $last['is_page'], $last['in_nav'], $last['item_template']], [$c['model_id'], $c['is_page'], $c['in_nav'], $c['item_template']]);
    same(['en' => '花瓶', 'fr' => '花瓶', 'zh' => '花瓶'], array_column($a->all('SELECT lang, name FROM column_i18n WHERE column_id = ? ORDER BY lang', [$new[0]['id']]), 'name', 'lang'));
    same(1, (int) $a->value("SELECT count(*) FROM logs WHERE type = 'change' AND message = '批量新增栏目 vases、tea-sets、home-decor-1'"));

    // A single page chosen at the top: made with its content, as from 新增栏目.
    $page = (int) $a->value("SELECT id FROM models WHERE key = 'page'");
    same(303, $b->post('columns.add', [], ['parent' => '0', 'model' => (string) $page, 'lines' => '关于我们|about-us'])->status);
    ok(str_contains($b->flashes(), '新的单页请在「单页」里填写内容'), 'no word on the new single page');
    same('about-us', $a->value('SELECT e.slug FROM entries e JOIN columns c ON c.id = e.column_id WHERE c.slug = ?', ['about-us']));
    $build = json_decode($a->state('last_build'), true);
    ok($build['ok'], 'the build after adding failed: ' . ($build['error'] ?? ''));
    ok(is_file("{$a->paths['out']}/about-us/index.html"), 'the new single page has no page');
});

test('lists show 20 rows a page with a bar to the others; 栏目 shows every column on one page', function () {
    $b = admin_browser('pager');
    $a = $b->admin;
    for ($i = 1; $i <= 25; $i++) $a->run('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)', ["user$i", 'x', 'x']);
    $first = $b->get('users')->body; // the owner, then user1 to user25
    ok(str_contains($first, '共 26 条，第 1 / 2 页') && str_contains($first, '<strong>user19</strong>') && !str_contains($first, '<strong>user20</strong>')
        && str_contains($first, 'href="?r=users&amp;page=2" rel="next"'), 'page 1 of 用户 is wrong');
    $last = $b->get('users', ['page' => 9])->body; // past the end: the last page
    ok(str_contains($last, '<strong>user25</strong>') && !str_contains($last, '<strong>user19</strong>') && str_contains($last, 'aria-current="page">2</span>')
        && !str_contains($last, 'rel="next"'), 'the last page of 用户 is wrong');
    foreach (['models', 'languages', 'account'] as $r) ok(str_contains($b->get($r)->body, '<div class="pager">'), "$r has no pager");
    foreach (['links', 'forms'] as $r) ok(!str_contains($b->get($r)->body, '共 0 条'), "the empty list $r counts its rows");

    same(303, $b->post('columns.add', [], ['parent' => '0', 'model' => '0', 'lines' => "Extra A
Extra B
Extra C"])->status);
    // 栏目 is never paged: with far more than 20 columns, every one is on the page, which saves back to itself.
    $big = (int) $a->value("SELECT id FROM columns WHERE slug = 'extra-b'");
    same(303, $b->post('columns.add', [], ['parent' => (string) $big, 'model' => '0', 'lines' => implode("\n", array_map(fn ($i) => "Sub $i", range(1, 24)))])->status);
    $all = $b->get('columns', ['page' => 2])->body; // an old link to page 2 shows the same whole list
    preg_match_all('/name="col\[(\d+)\]\[slug\]"/', $all, $m);
    same((int) $a->value('SELECT count(*) FROM columns'), count($m[1]));
    ok((int) $a->value('SELECT count(*) FROM columns') > 25 && !str_contains($all, 'rel="next"') && str_contains($all, 'action="?r=columns" id="columns-form"'), '栏目 is paged');
    // A top-level column with columns below it has the arrow that folds them (admin.js); every row names its tree.
    $id = (int) $a->value("SELECT id FROM columns WHERE slug = 'extra-c'");
    ok(str_contains($all, "data-fold=\"$big\"") && substr_count($all, "data-top=\"$big\"") === 25 && !str_contains($all, "data-fold=\"$id\""), '栏目 does not fold by top-level column');
    $res = $b->post('columns', [], ['col' => [$id => ['slug' => 'extra-c2']]]);
    same('?r=columns', $res->headers['Location'] ?? $res->body);
    same('extra-c2', $a->value('SELECT slug FROM columns WHERE id = ?', [$id]));

    // 轮播图片 keeps each slideshow whole too: a of 15 photos and b of 10 are on a page each.
    $photo = sys_get_temp_dir() . '/maisom-pager-' . bin2hex(random_bytes(4)) . '.png';
    imagepng(imagecreatetruecolor(40, 50), $photo);
    same(303, $b->post('slide', [], ['grp' => 'a'], ['image' => [upload($photo)]])->status);
    $media = (int) $a->value('SELECT media_id FROM slides');
    for ($i = 1; $i <= 24; $i++) $a->run('INSERT INTO slides (grp, media_id, link, sort) VALUES (?, ?, ?, ?)', [$i < 15 ? 'a' : 'b', $media, '', $i]);
    [$one, $two] = [$b->get('slides')->body, $b->get('slides', ['page' => 2])->body];
    ok(str_contains($one, '共 25 条，第 1 / 2 页') && str_contains($one, 'id="g-a"') && !str_contains($one, 'id="g-b"') && str_contains($two, 'id="g-b"')
        && !str_contains($two, 'id="g-a"'), 'a slideshow was split, or a page holds the wrong ones');
});

test('扩展: 轮播图片 turn in the arch of the home page and 友情链接 fill a column of the footer; both are checked, ordered and deleted with their photos', function () {
    $b = admin_browser('extend');
    $a = $b->admin;
    $photo = sys_get_temp_dir() . '/maisom-slide-' . bin2hex(random_bytes(4)) . '.png';
    imagepng(imagecreatetruecolor(40, 50), $photo);
    $home = fn (string $page = 'index.html') => (string) file_get_contents("{$a->paths['out']}/$page");
    $order = fn () => array_map('intval', array_column($a->all('SELECT id FROM slides ORDER BY sort, id'), 'id'));

    // 扩展 is in the menu between 站点 and 栏目, lit on each of its tabs.
    foreach (['texts', 'slides', 'links', 'forms'] as $r) {
        $body = $b->get($r)->body;
        ok(preg_match('/>站点<.*?>扩展<.*?>栏目</s', $body) && preg_match('/href="\?r=texts" draggable="false" aria-current="page"/', $body)
            && preg_match('/<nav class="page-tabs".*标签.*轮播图片.*友情链接.*自定义表单/s', $body), "$r is not under 扩展");
    }

    // 新建轮播 needs a code and photos; a slide's link that runs script, or its title in some languages only, is refused.
    $res = $b->post('slide', [], ['grp' => 'Home!']);
    ok($res->status === 422 && str_contains($res->body, '请选择一张图片') && str_contains($res->body, '分组用小写英文字母开头'), 'a wrong slideshow was not refused');
    same(0, (int) $a->value('SELECT count(*) FROM slides'));
    same(303, $b->post('slide', [], ['grp' => 'home'], ['image' => [upload($photo)]])->status);
    same("已添加 1 张图片到轮播 home。\n网站已经更新。", $b->flashes());
    [$first] = $order();
    $res = $b->post('slide', ['id' => $first], ['grp' => 'home', 'link' => 'javascript:alert(1)', 'title' => ['en' => 'Fans', 'fr' => '', 'zh' => '']]);
    ok($res->status === 422 && str_contains($res->body, '只能填 http://') && str_contains($res->body, '也要填'), 'a wrong slide was not refused');
    same(303, $b->post('slide', ['id' => $first], ['grp' => 'home', 'link' => '/products/', 'title' => ['en' => 'Fans', 'fr' => 'Ventilateurs', 'zh' => '风扇']])->status);

    // 上传 on the slideshow's card: each photo its last slide, with no text yet.
    $res = $b->post('slide.upload', ['grp' => 'home'], [], ['image' => [upload($photo)]]);
    same('?r=slides#g-home', $res->headers['Location'] ?? $res->body);
    [$first, $second] = $order();
    same('', $a->value('SELECT link FROM slides WHERE id = ?', [$second]));
    $file = (string) $a->value('SELECT m.file FROM slides s JOIN media m ON m.id = s.media_id WHERE s.id = ?', [$first]);
    ok(preg_match_all('/class="slide[ "]/', $home()) === 2 && str_contains($home(), '<a class="slide is-current" href="/products/"><img src="/upload/media/' . $file . '" alt="Fans"')
        && str_contains($home(), 'class="slides-toggle"') && str_contains($home('fr/index.html'), 'alt="Ventilateurs"') && is_file("{$a->paths['media']}/$file"),
        'the home page does not show the slides');
    // The admin shows the slideshow as one card of its photos, with its own upload.
    $page = $b->get('slides')->body;
    ok(substr_count($page, '<section class="card" id="g-home">') === 1 && substr_count($page, 'href="?r=slide&amp;id=') === 2 && str_contains($page, '<ol class="photos">')
        && str_contains($page, '<div class="pager">') && str_contains($page, 'action="?r=slide.upload&amp;grp=home&amp;page=1"') && str_contains($page, 'data-confirm="删除轮播 home 和它的 2 张图片？"'),
        'the slideshow is not one card of its photos');

    same(303, $b->post('slide.move', ['id' => $second, 'dir' => -1])->status);
    same([$second, $first], $order());
    // A new photo replaces the old one, which goes.
    same(303, $b->post('slide', ['id' => $first], ['grp' => 'home', 'link' => '/products/', 'title' => ['en' => 'Fans', 'fr' => 'Ventilateurs', 'zh' => '风扇']], ['image' => [upload($photo)]])->status);
    ok(!$a->value('SELECT 1 FROM media WHERE file = ?', [$file]) && !is_file("{$a->paths['media']}/$file"), 'the replaced photo was kept');

    // 新建轮播 with several photos makes as many slides, in the order chosen; one bad photo saves none. A slideshow's
    // card takes them one by one: a bad one is named and the others are kept.
    $dir = scratch('extend-photos');
    $photos = array_map(function (int $w) use ($dir) {
        imagepng(imagecreatetruecolor($w, 50), "$dir/$w.png");
        return upload("$dir/$w.png");
    }, [41, 42, 43]);
    file_put_contents("$dir/notes.jpg", 'not a photo');
    $files = fn () => count(glob("{$a->paths['media']}/slide-*"));
    $kept = $files();
    $res = $b->post('slide', [], ['grp' => 'home'], ['image' => [$photos[0], upload("$dir/notes.jpg"), $photos[1]]]);
    ok($res->status === 422 && str_contains($res->body, 'notes.jpg：文件内容不是 JPG、PNG 或 WebP 图片'), 'a bad photo among several was not refused');
    ok($order() === [$second, $first] && $files() === $kept, 'a refused batch of photos left slides or files');
    same(303, $b->post('slide', [], ['grp' => 'home'], ['image' => array_slice($photos, 0, 2)])->status);
    same("已添加 2 张图片到轮播 home。\n网站已经更新。", $b->flashes());
    same(303, $b->post('slide.upload', ['grp' => 'home', 'page' => 1], [], ['image' => [upload("$dir/notes.jpg"), $photos[2]]])->status);
    ok(str_contains($b->flashes(), "notes.jpg：文件内容不是 JPG、PNG 或 WebP 图片。\n上传了 1 张图片。"), 'the card did not name the bad photo');
    $added = array_slice($order(), 2);
    same([41, 42, 43], array_map(fn ($id) => (int) $a->value('SELECT m.width FROM slides s JOIN media m ON m.id = s.media_id WHERE s.id = ?', [$id]), $added));
    ok(preg_match_all('/class="slide[ "]/', $home()) === 5, 'the home page does not show all five slides');
    same(404, $b->post('slide.upload', ['grp' => 'Home!'], [], ['image' => [$photos[0]]])->status);
    // 换一张 takes one photo only.
    same(303, $b->post('slide', ['id' => $added[0]], ['grp' => 'home', 'link' => ''], ['image' => [$photos[2], $photos[1]]])->status);
    ok(count($order()) === 5 && $files() === $kept + 3, 'replacing a photo with two made another slide or kept a file');
    same("已保存。\n网站已经更新。", $b->flashes());
    same(303, $b->post('slide.delete', ['id' => $added[0]])->status);
    same("图片已删除。\n网站已经更新。", $b->flashes());
    // 删除轮播 takes all its slides and their photos.
    same(303, $b->post('slides.delete', ['grp' => 'home'])->status);
    same("已删除轮播 home 和它的 4 张图片。\n网站已经更新。", $b->flashes());
    ok(!$a->value('SELECT count(*) FROM slides') && !$a->value("SELECT count(*) FROM media WHERE file LIKE 'slide-%'") && $files() === 0
        && str_contains($home(), '<img src="/template/maisom/assets/img/hero.webp"'), 'the deleted slideshow stayed');
    same(404, $b->post('slides.delete', ['grp' => 'home'])->status);

    // A link: checked like a slide; the footer lists the group "footer" under its heading, only while there is one.
    $res = $b->post('link', [], ['grp' => 'Footer!', 'name' => '', 'url' => 'javascript:alert(1)']);
    ok($res->status === 422 && str_contains($res->body, '分组用小写英文字母开头') && str_contains($res->body, '请填写名称') && str_contains($res->body, '只能填 http://'), 'a wrong link was not refused');
    ok(!str_contains($home(), 'footer-grid has-links'), 'the footer has a column of links without any');
    $link = ['grp' => 'footer', 'name' => 'Partner & Co', 'url' => 'https://partner.example.com/'];
    same(303, $b->post('link', [], $link, ['logo' => [upload($photo)]])->status);
    $logo = (string) $a->value('SELECT m.file FROM links l JOIN media m ON m.id = l.media_id');
    ok(str_contains($home(), 'footer-grid has-links') && str_contains($home(), '<h2 class="footer-heading">Links</h2><ul><li><a href="https://partner.example.com/" target="_blank" rel="noopener">Partner &amp; Co</a>')
        && str_contains($home('fr/index.html'), '<h2 class="footer-heading">Liens</h2>') && is_file("{$a->paths['media']}/$logo"), 'the footer does not list the link');
    $id = (int) $a->value('SELECT id FROM links');
    same(303, $b->post('link', ['id' => $id], $link + ['drop_logo' => '1'])->status);
    ok($a->value('SELECT media_id FROM links') === null && !is_file("{$a->paths['media']}/$logo"), 'the dropped logo was kept');
    same(303, $b->post('link.delete', ['id' => $id])->status);
    ok(!$a->value('SELECT count(*) FROM links') && !str_contains($home(), 'footer-grid has-links'), 'the deleted link stayed');
});

test('扩展: a 自定义表单 is saved with its fields in order and shown by partials/custom-form.twig; one the theme shows keeps its code and cannot be deleted', function () {
    $b = admin_browser('forms');
    $a = $b->admin;
    // The theme shows the form. (Changed before the first build: a process compiles a template once.)
    $footer = "{$a->paths['template']}/maisom/partials/footer.twig";
    file_put_contents($footer, file_get_contents($footer) . "{include file=partials/custom-form code=feedback}\n");
    $field = fn (string $key, string $type, array $label, array $more = []) => ['key' => $key, 'type' => $type, 'label' => array_combine(['en', 'fr', 'zh'], $label)] + $more;

    $res = $b->post('form', [], ['name' => '', 'code' => 'Feed back', 'fields' => [
        $field('name', 'text', ['Name', 'Nom', '']),
        $field('name', 'email', ['E-mail', 'E-mail', '邮箱']),
        ['key' => '', 'type' => 'text', 'label' => ['en' => '', 'fr' => '', 'zh' => '']], // an empty row is left out
    ]]);
    ok($res->status === 422 && str_contains($res->body, '请填写名称') && str_contains($res->body, '代号用小写英文字母开头') && str_contains($res->body, '请填写中文的名称')
        && str_contains($res->body, '代号 name 重复了'), 'a wrong form was not refused');
    same(0, (int) $a->value('SELECT count(*) FROM forms'));

    same(303, $b->post('form', [], ['name' => '产品反馈', 'code' => 'feedback', 'fields' => [
        $field('message', 'textarea', ['Message', 'Message', '留言'], ['required' => '1', 'sort' => '2']),
        $field('email', 'email', ['E-mail', 'E-mail', '邮箱'], ['required' => '1', 'sort' => '1']),
        $field('phone', 'tel', ['Phone', 'Téléphone', '电话'], ['sort' => '3']),
    ]])->status);
    $id = (int) $a->value('SELECT id FROM forms');
    same(['email', 'message', 'phone'], array_column($a->all('SELECT key FROM form_fields WHERE form_id = ? ORDER BY sort', [$id]), 'key'));
    $page = (string) file_get_contents("{$a->paths['out']}/index.html");
    $form = substr($page, (int) strpos($page, '<form id="form-feedback"'));
    $form = substr($form, 0, (int) strpos($form, '</form>'));
    ok(str_contains($form, 'class="inquiry-form" method="POST" action="https://formsubmit.co/') && str_contains($form, 'name="_subject" value="产品反馈 (EN)"')
        && strpos($form, 'name="email" type="email" autocomplete="email" required') < strpos($form, '<textarea id="form-feedback-message" name="message" rows="5" required>')
        && str_contains($form, '<input id="form-feedback-phone" name="phone" type="tel" autocomplete="tel">'), 'the site does not show the form');

    // Shown by the theme: its code stays and it cannot be deleted. A field ticked 删除 goes.
    $body = $b->get('form', ['id' => $id])->body;
    ok(str_contains($body, '网站模板用这个代号显示表单，不能改。') && str_contains($b->get('forms')->body, '模板在用'), 'the code of a form the theme shows can be changed');
    same(303, $b->post('form', ['id' => $id], ['name' => '产品反馈', 'code' => 'other', 'fields' => [
        $field('email', 'email', ['E-mail', 'E-mail', '邮箱'], ['old' => '1', 'required' => '1', 'sort' => '1']),
        $field('message', 'textarea', ['Message', 'Message', '留言'], ['old' => '1', 'sort' => '2', 'delete' => '1']),
        $field('phone', 'tel', ['Phone', 'Téléphone', '电话'], ['old' => '1', 'sort' => '3']),
    ]])->status);
    same(['feedback', ['email', 'phone']], [$a->value('SELECT code FROM forms'), array_column($a->all('SELECT key FROM form_fields ORDER BY sort'), 'key')]);
    same(303, $b->post('form.delete', ['id' => $id])->status);
    ok(str_contains($b->flashes(), '网站模板要用表单 feedback，不能删除。') && (int) $a->value('SELECT count(*) FROM forms') === 1, 'a form the theme shows was deleted');

    same(303, $b->post('form', [], ['name' => '调查', 'code' => 'survey', 'fields' => [$field('answer', 'text', ['Answer', 'Réponse', '回答'])]])->status);
    $survey = (int) $a->value("SELECT id FROM forms WHERE code = 'survey'");
    same(303, $b->post('form.delete', ['id' => $survey])->status);
    ok(str_contains($b->flashes(), '已删除表单 调查') && !$a->value('SELECT count(*) FROM form_fields WHERE form_id = ?', [$survey]), 'an unused form was not deleted');
});

test('标签: 新增标签 adds a label in every language for t() to show; any label can be deleted, and where the theme shows it the page shows its key', function () {
    $b = admin_browser('labels');
    $a = $b->admin;
    $open = '/<dialog id="text-new"[^>]* open>/';
    $body = $b->get('texts', ['group' => 'hero'])->body;
    ok(str_contains($body, 'data-dialog="text-new"') && !preg_match($open, $body), 'no closed dialog of 新增标签');
    ok(str_contains($body, 'formaction="?r=text.delete&amp;key=hero.lead"'), 'a label the theme shows does not offer 删除');
    // Only the labels of the owner's: the theme's own words, the texts of 站点 and the single pages are not here.
    $groups = array_keys(text_groups($a));
    sort($groups);
    same(['cats', 'hero', 'oem'], $groups);
    $state = fn () => [$a->all('SELECT * FROM ui_strings ORDER BY key, lang'), $a->all('SELECT * FROM labels ORDER BY key')];
    $before = $state();

    $res = $b->post('text.add', ['group' => 'hero'], ['group' => 'hero', 'name' => 'lead', 'text' => ['zh' => '引言', 'en' => ' ', 'fr' => 'Intro']]);
    ok($res->status === 422 && preg_match($open, $res->body) && str_contains($res->body, '已经有标签 hero.lead 了') && str_contains($res->body, '请填写English的文字')
        && str_contains($res->body, 'value="lead"'), 'a taken name or a missing text was not refused');
    $res = $b->post('text.add', [], ['group' => 'nope', 'name' => '1x', 'text' => ['zh' => 'a', 'en' => 'a', 'fr' => 'a']]);
    ok($res->status === 422 && str_contains($res->body, '请从列表里选择分组') && str_contains($res->body, '代号用英文字母开头'), 'a wrong group or name was not refused');
    same($before, $state());

    // Shown by the theme. (The template is changed first: a process compiles a template once, at its first build.)
    $footer = "{$a->paths['template']}/maisom/partials/footer.twig";
    $theme = file_get_contents($footer);
    file_put_contents($footer, $theme . "<p class=\"hotline\">{{ t('custom.hotline') }}</p>\n");
    same(303, $b->post('text.add', [], ['group' => 'custom', 'name' => 'hotline', 'type' => 'textarea', 'text' => ['zh' => '热线 400-800', 'en' => 'Hotline 400-800', 'fr' => 'Ligne directe 400-800']])->status);
    ok(str_contains($b->flashes(), '{label:custom.hotline}'), 'the flash does not say how to show it');
    same(['en' => 'Hotline 400-800', 'fr' => 'Ligne directe 400-800', 'zh' => '热线 400-800'], array_column($a->all("SELECT lang, value FROM ui_strings WHERE key = 'custom.hotline' ORDER BY lang"), 'value', 'lang'));
    ok(str_contains((string) file_get_contents("{$a->paths['out']}/index.html"), '<p class="hotline">Hotline 400-800</p>'), 'the site does not show the new label');
    ok(str_contains($b->get('texts', ['group' => 'custom'])->body, 'formaction="?r=text.delete&amp;key=custom.hotline"'), 'a label the theme shows does not offer 删除');
    same(303, $b->post('text.delete', ['key' => 'custom.hotline'])->status);
    ok(str_contains($b->flashes(), '已删除标签 custom.hotline') && $state() === $before, 'the label was not deleted');
    same(1, (int) $a->value("SELECT count(*) FROM logs WHERE type = 'change' AND message = '删除标签 custom.hotline'"));
    // The theme still shows it: every page is built, the page shows the key where the text was, and the report says so.
    $report = json_decode((string) $a->state('last_build'), true);
    ok($report['ok'] && in_array('找不到标签 custom.hotline（可能已经删除），网页上显示它的代号 custom.hotline', $report['warnings'], true), json_encode($report, JSON_UNESCAPED_UNICODE));
    foreach (['index.html', 'zh/index.html', 'fr/products/index.html'] as $page) {
        ok(str_contains((string) file_get_contents("{$a->paths['out']}/$page"), '<p class="hotline">custom.hotline</p>'), "$page does not show the key of the deleted label");
    }
    file_put_contents($footer, $theme);
});

test('标签: a label over a word of the theme\'s own (lang/<code>.json) shows instead of it; deleted, the word is back', function () {
    $b = admin_browser('label-over-word');
    $a = $b->admin;
    $skip = fn () => preg_match('#<a class="skip" href="\#main">([^<]*)</a>#', (string) file_get_contents("{$a->paths['out']}/index.html"), $m) ? $m[1] : '';
    same(303, $b->post('build')->status);
    same('Skip to content', $skip());
    // As one added before the theme had the word.
    $a->run("INSERT INTO labels (key, type, description) VALUES ('nav.skip', 'text', '')");
    foreach (['zh' => '跳到正文', 'en' => 'Straight to the page', 'fr' => 'Aller au contenu'] as $l => $v) $a->run('INSERT INTO ui_strings (key, lang, value) VALUES (?, ?, ?)', ['nav.skip', $l, $v]);
    same(303, $b->post('build')->status);
    same('Straight to the page', $skip());
    ok(str_contains($b->get('texts', ['group' => 'nav'])->body, 'formaction="?r=text.delete&amp;key=nav.skip"'), 'a label over a word of the theme does not offer 删除');
    same(303, $b->post('text.delete', ['key' => 'nav.skip'])->status);
    same([0, 'Skip to content'], [(int) $a->value("SELECT count(*) FROM ui_strings WHERE key = 'nav.skip'"), $skip()]);
});

test('标签 types: each is edited as its type wants; t() gives the theme a text, HTML, a date, a switch, or the address of a photo or an attachment, which a backup keeps', function () {
    $b = admin_browser('label-types');
    $a = $b->admin;
    // The theme shows them. (Changed before the first build: a process compiles a template once.)
    $footer = "{$a->paths['template']}/maisom/partials/footer.twig";
    file_put_contents($footer, file_get_contents($footer) . "<div class=\"typed\">[{{ t('custom.motto') }}][{{ t('custom.notice') }}][{{ t('custom.fair') }}][{{ t('custom.sale') ? 'on' : 'off' }}][{{ t('custom.banner') }}][{{ t('custom.catalog') }}]</div>\n");
    $typed = fn () => preg_match('#<div class="typed">(.*?)</div>#s', (string) file_get_contents("{$a->paths['out']}/index.html"), $m) ? $m[1] : '';
    $add = fn (string $name, string $type, array $text = [], string $description = '') => $b->post('text.add', [], ['group' => 'custom', 'name' => $name,
        'type' => $type, 'description' => $description, 'text' => $text + ['en' => '', 'fr' => '', 'zh' => '']]);
    $file = fn (string $key) => (string) $a->value('SELECT m.file FROM labels l JOIN media m ON m.id = l.media_id WHERE l.key = ?', [$key]);
    $photo = sys_get_temp_dir() . '/maisom-label-' . bin2hex(random_bytes(4)) . '.png';
    imagepng(imagecreatetruecolor(60, 40), $photo);
    $pdf = sys_get_temp_dir() . '/maisom-catalog-' . bin2hex(random_bytes(4)) . '.pdf';
    file_put_contents($pdf, "%PDF-1.4\n% a catalogue\n");
    $fake = sys_get_temp_dir() . '/maisom-fake-' . bin2hex(random_bytes(4)) . '.pdf';
    file_put_contents($fake, '<script>alert(1)</script>');

    // The types of a label, 单行文本 first; one it does not know, a long description or a missing text is refused.
    $body = $b->get('texts', ['group' => 'hero'])->body;
    ok(str_contains($body, '<select name="type" class="label-type"><option value="text" selected>单行文本</option><option value="textarea">多行文本</option><option value="date">时间</option><option value="image">图片</option><option value="file">附件</option><option value="richtext">编辑器</option><option value="switch">开关</option><option value="url">链接</option></select>')
        && str_contains($body, 'name="description"'), 'the dialog does not offer the types');
    $res = $add('x', 'video', [], str_repeat('长', 101));
    ok($res->status === 422 && str_contains($res->body, '请选择标签类型') && str_contains($res->body, '标签描述最多 100 个字'), 'a wrong type or description was not refused');
    $res = $add('motto', 'text', ['en' => 'Made well', 'fr' => 'Bien fait']);
    ok($res->status === 422 && str_contains($res->body, '请填写中文的文字'), 'a text missing a language was not refused');

    // A text in every language; the other types need nothing yet, and t() gives '' for them until they are set.
    same(303, $add('motto', 'text', ['en' => "Made\nwell", 'fr' => 'Bien fait', 'zh' => '用心制造'], '页脚的口号')->status);
    same(303, $add('notice', 'richtext', ['en' => "Fair <b>soon</b>\nBooth 12", 'fr' => 'Salon', 'zh' => '展会'])->status);
    foreach (['fair' => 'date', 'sale' => 'switch', 'banner' => 'image', 'catalog' => 'file'] as $name => $type) same(303, $add($name, $type)->status);
    ok(str_contains($b->flashes(), '已新增标签 custom.catalog，请在下面设置它的值'), 'the message does not say where the value is set');
    same(['custom.motto' => 'text', 'custom.notice' => 'richtext', 'custom.fair' => 'date', 'custom.sale' => 'switch', 'custom.banner' => 'image', 'custom.catalog' => 'file'],
        array_column($a->all("SELECT key, type FROM labels WHERE key LIKE 'custom.%' ORDER BY rowid"), 'type', 'key'));
    same(6, (int) $a->value("SELECT count(*) FROM ui_strings WHERE key IN ('custom.motto', 'custom.notice')"));
    same("[Made well][<p>Fair &lt;b&gt;soon&lt;/b&gt;<br>\nBooth 12</p>][][off][][]", $typed());

    $body = $b->get('texts', ['group' => 'custom'])->body;
    ok(str_contains($body, 'enctype="multipart/form-data"') && str_contains($body, '<script src="assets/tinymce/tinymce.min.js" defer></script>')
        && str_contains($body, '<code>custom.motto</code> <span class="label-kind">单行文本</span><small class="label-desc">页脚的口号</small>')
        && str_contains($body, '<input name="text[custom.motto][en]" value="Made well"') && str_contains($body, '<textarea class="rich" name="text[custom.notice][en]"')
        && str_contains($body, '<input type="date" name="value[custom.fair]" value=""') && str_contains($body, '<input type="checkbox" name="value[custom.sale]" value="1">')
        && str_contains($body, '<input type="file" name="upload[custom.banner]" accept="image/jpeg,image/png,image/webp"')
        && str_contains($body, '<input type="file" name="upload[custom.catalog]" accept=".pdf,'), 'the labels are not edited as their types want');

    // A wrong date or file is named and left as it was; the rest is saved. The editor's HTML is filtered.
    same(303, $b->post('texts', ['group' => 'custom'], ['text' => ['custom.notice' => ['en' => '<p onclick="x()">Fair <script>alert(1)</script><strong>soon</strong></p>']],
        'value' => ['custom.fair' => 'next week', 'custom.sale' => '1']], ['upload' => ['custom.banner' => upload($photo), 'custom.catalog' => upload($fake, 'catalog.pdf')]])->status);
    $flash = $b->flashes();
    ok(str_contains($flash, '已保存 3 处修改') && str_contains($flash, 'custom.fair：要填日期') && str_contains($flash, 'custom.catalog：文件内容不是 .pdf 文件'), $flash);
    $banner = $file('custom.banner');
    same("[Made well][<p>Fair <strong>soon</strong></p>][][on][/upload/media/$banner][]", $typed());
    ok(str_starts_with($banner, 'label-custom-banner-') && is_file("{$a->paths['media']}/$banner"), 'the photo is not published');

    same(303, $b->post('texts', ['group' => 'custom'], ['value' => ['custom.fair' => '2026-12-01', 'custom.sale' => '']], ['upload' => ['custom.catalog' => upload($pdf, 'Catalog 2026.PDF')]])->status);
    $catalog = $file('custom.catalog');
    ok(preg_match('#^files/custom-catalog-[0-9a-f]{8}\.pdf$#', $catalog) && $typed() === "[Made well][<p>Fair <strong>soon</strong></p>][2026-12-01][off][/upload/media/$banner][/upload/media/$catalog]"
        && file_get_contents("{$a->paths['media']}/$catalog") === file_get_contents($pdf), 'the date, the switch or the attachment did not reach the site');
    $res = $b->get('media', ['id' => $a->value("SELECT media_id FROM labels WHERE key = 'custom.catalog'")]);
    same('attachment; filename="' . basename($catalog) . '"', $res->headers['Content-Disposition'] ?? '');
    $a->run("UPDATE labels SET value = 'soon' WHERE key = 'custom.fair'");
    ok(in_array('标签 custom.fair：要填日期，例如 2026-12-01', check_site(load_site($a->db)), true), 'a wrong date does not stop the build');
    $a->run("UPDATE labels SET value = '2026-12-01' WHERE key = 'custom.fair'");

    // A backup keeps the photo and the attachment: taken away, they come back with it.
    $backup = scratch('label-zip') . '/labels-backup.zip';
    rename($b->get('backup.zip')->file, $backup);
    same(303, $b->post('texts', ['group' => 'custom'], ['drop' => ['custom.banner' => '1', 'custom.catalog' => '1']])->status);
    ok(!is_file("{$a->paths['media']}/$banner") && !is_file("{$a->paths['media']}/$catalog")
        && $typed() === '[Made well][<p>Fair <strong>soon</strong></p>][2026-12-01][off][][]', 'the files taken away stayed');
    same(303, $b->post('backup', [], [], ['backup' => [upload($backup)]])->status);
    ok(str_contains($b->flashes(), '网站已经更新') && $typed() === "[Made well][<p>Fair <strong>soon</strong></p>][2026-12-01][off][/upload/media/$banner][/upload/media/$catalog]"
        && is_file("{$a->paths['media']}/$catalog"), 'the restore did not bring the files back');

    // A label the theme does not show goes with its photo.
    same(303, $add('extra', 'image')->status);
    same(303, $b->post('texts', ['group' => 'custom'], [], ['upload' => ['custom.extra' => upload($photo)]])->status);
    $extra = $file('custom.extra');
    same(303, $b->post('text.delete', ['key' => 'custom.extra'])->status);
    ok(str_contains($b->flashes(), '已删除标签 custom.extra') && !$a->value("SELECT 1 FROM labels WHERE key = 'custom.extra'")
        && !$a->value('SELECT 1 FROM media WHERE file = ?', [$extra]) && !is_file("{$a->paths['media']}/$extra"), 'the deleted label kept its photo');
});

test('标签 链接: one address for every language, checked as a link field is when saved and at the build; a name may have - as a URL name has', function () {
    $b = admin_browser('label-url');
    $a = $b->admin;
    $footer = "{$a->paths['template']}/maisom/partials/footer.twig";
    file_put_contents($footer, file_get_contents($footer) . "<div class=\"typed\">[{{ t('custom.fan-pro') }}]</div>
");
    $typed = fn (string $page) => preg_match('#<div class="typed">(.*?)</div>#s', (string) file_get_contents("{$a->paths['out']}/$page"), $m) ? $m[1] : '';
    $add = fn (string $name) => $b->post('text.add', [], ['group' => 'custom', 'name' => $name, 'type' => 'url', 'description' => '下载地址', 'text' => ['en' => '', 'fr' => '', 'zh' => '']]);
    same(422, $add('fan pro')->status);
    same(303, $add('fan-pro')->status);
    same('url', $a->value("SELECT type FROM labels WHERE key = 'custom.fan-pro'"));
    ok(str_contains($b->get('texts', ['group' => 'custom'])->body, '<input name="value[custom.fan-pro]" value="" maxlength="500" inputmode="url" placeholder="https://"'), 'no box for the address');

    // An address that is no link is named and not saved; a link reaches every language.
    same(303, $b->post('texts', ['group' => 'custom'], ['value' => ['custom.fan-pro' => 'javascript:alert(1)']])->status);
    ok(str_contains($b->flashes(), 'custom.fan-pro：只能填 http:// 或 https:// 开头的网址'), 'a wrong address was saved');
    same('', $a->value("SELECT value FROM labels WHERE key = 'custom.fan-pro'"));
    same(303, $b->post('texts', ['group' => 'custom'], ['value' => ['custom.fan-pro' => ' https://example.com/fan.zip ']])->status);
    same('[https://example.com/fan.zip]', $typed('index.html'));
    same('[https://example.com/fan.zip]', $typed('zh/index.html'));
    ok(str_contains($b->get('texts', ['group' => 'custom'])->body, 'value="https://example.com/fan.zip"'), 'the address is not shown');
    $a->run("UPDATE labels SET value = 'javascript:x' WHERE key = 'custom.fan-pro'");
    ok(in_array('标签 custom.fan-pro：只能填 http:// 或 https:// 开头的网址、mailto: 邮箱、tel: 电话，或者 / 开头的站内地址', check_site(load_site($a->db)), true), 'a wrong address does not stop the build');
});

test('内容 lists entries in site order, filters by a column and those below it, searches as plain text and pages; ticked rows change together', function () {
    $b = admin_browser('entries');
    $a = $b->admin;
    $root = (int) $a->value("SELECT id FROM columns WHERE slug = 'products'");
    [$cat, $cat2] = array_map('intval', array_column($a->all('SELECT id FROM columns WHERE parent_id = ? ORDER BY sort LIMIT 2', [$root]), 'id'));
    $slugs = fn (string $body) => preg_match_all('#<code>([a-z0-9-]+)</code>#', preg_replace('#<dialog id="changelog".*?</dialog>#s', '', $body), $m) ? $m[1] : []; // not the changelog's
    same(303, $b->post('columns', [], ['col' => [$cat => ['sort' => '2']]])->status); // so the ids are no longer in site order
    $order = 'FROM entries e JOIN columns s ON s.id = e.column_id JOIN columns c ON c.id = s.parent_id';
    same(array_column($a->all("SELECT e.slug $order ORDER BY c.sort, c.id, s.sort, s.id, e.sort, e.id"), 'slug'), $slugs($b->get('entries', ['per' => 100])->body));
    same(array_column($a->all("SELECT e.slug $order WHERE c.id = ? ORDER BY s.sort, s.id, e.sort, e.id", [$cat]), 'slug'), $slugs($b->get('entries', ['column' => $cat, 'per' => 100])->body));
    $first = $a->one("SELECT e.id, e.slug, v.value AS title FROM entries e JOIN entry_values v ON v.entry_id = e.id JOIN model_fields f ON f.id = v.field_id
        WHERE f.key = 'title' AND v.lang = 'zh' ORDER BY e.id LIMIT 1");
    ok(in_array($first['slug'], $slugs($b->get('entries', ['q' => mb_substr($first['title'], 1, 3)])->body), true), 'the search missed a Chinese title');
    ok(str_contains($b->get('entries', ['q' => '%'])->body, '没有符合条件的内容'), '% matched as a wildcard');
    // 20 a page: three more make a second page, which links back to the first.
    $total = (int) $a->value('SELECT count(*) FROM entries');
    for ($i = $total; $i < 23; $i++) $a->run("INSERT INTO entries (column_id, slug, status, sort, created_at, updated_at) VALUES (?, ?, 'draft', 99, '', '')", [$cat2, "extra-$i"]);
    $res = $b->get('entries', ['page' => 2]);
    ok(str_contains($res->body, '第 2 / 2 页') && str_contains($res->body, 'href="?r=entries&amp;model=product&amp;page=1" rel="prev"') && count($slugs($res->body)) === 3, 'the second page is wrong');

    // Two entries of one column, ticked: drafts, published again, then moved to the end of another column, in order.
    $sub = (int) $a->value('SELECT column_id FROM entries GROUP BY column_id HAVING count(*) > 3 ORDER BY column_id LIMIT 1');
    $ids = array_map('intval', array_column($a->all('SELECT id FROM entries WHERE column_id = ? ORDER BY sort, id LIMIT 2', [$sub]), 'id'));
    $status = fn () => array_column($a->all('SELECT status FROM entries WHERE id IN (' . implode(', ', $ids) . ')'), 'status');
    $res = $b->post('entries', ['column' => $cat, 'q' => 'a b', 'per' => 50, 'page' => 2], ['do' => 'draft', 'ids' => $ids]);
    same("?r=entries&column=$cat&q=a+b&per=50&page=2", $res->headers['Location']);
    ok(str_contains($b->flashes(), '已把 2 条内容设为草稿'), 'no message about the drafts');
    same(['draft', 'draft'], $status());
    same(303, $b->post('entries', [], ['do' => 'published', 'ids' => $ids])->status);
    same(['published', 'published'], $status());
    $to = (int) $a->value('SELECT id FROM columns WHERE parent_id = ? ORDER BY sort DESC LIMIT 1', [$cat2]);
    same(303, $b->post('entries', [], ['do' => 'move', 'to' => $to, 'ids' => array_reverse($ids)])->status);
    same($ids, array_map('intval', array_slice(array_column($a->all('SELECT id FROM entries WHERE column_id = ? ORDER BY sort, id', [$to]), 'id'), -2)));
    // Not into a column of another model; nothing ticked, or an unknown action, changes nothing.
    $news = (int) $a->value("SELECT id FROM models WHERE key = 'news'");
    $elsewhere = $a->run("INSERT INTO columns (parent_id, model_id, slug, sort, is_page, list_template, item_template) VALUES (NULL, ?, 'news', 9, 0, '', 'product')", [$news]);
    $before = db_dump($a->db);
    same(303, $b->post('entries', [], ['do' => 'move', 'to' => $elsewhere, 'ids' => $ids])->status);
    ok(str_contains($b->flashes(), '模型和栏目 news 不同'), 'no reason given for refusing the move');
    same(303, $b->post('entries', [], ['do' => 'delete'])->status);
    ok(str_contains($b->flashes(), '没有勾选内容'), 'no message that nothing was ticked');
    same(400, $b->post('entries', [], ['do' => 'drop', 'ids' => $ids])->status);
    same($before, db_dump($a->db));
    $a->run('DELETE FROM columns WHERE id = ?', [$elsewhere]);

    // The ticked ones are deleted; the photos no one else uses go once 回收站 is emptied.
    $photos = array_column($a->all('SELECT m.file FROM entry_media em JOIN media m ON m.id = em.media_id WHERE em.entry_id IN (' . implode(', ', $ids) . ')
        AND m.id NOT IN (SELECT cover_media_id FROM columns WHERE cover_media_id IS NOT NULL)'), 'file');
    same(303, $b->post('entries', [], ['do' => 'delete', 'ids' => [...$ids, 99999]])->status);
    ok(str_contains($b->flashes(), '已删除 2 条内容'), 'no message about the deletion');
    same(0, (int) $a->value('SELECT count(*) FROM entries WHERE id IN (' . implode(', ', $ids) . ')'));
    foreach ($photos as $f) ok(is_file("{$a->paths['media']}/$f"), "$f is gone");
    without_history($a);
    foreach ($photos as $f) ok(!is_file("{$a->paths['media']}/$f"), "$f was kept");
    ok(json_decode($a->state('last_build'), true)['ok'], 'the build after the deletion failed');
});

test('内容 lists: 状态, 置顶 and 推荐 change with a click, 排序 puts entries at the places typed in, 复制 makes drafts; the site follows', function () {
    $b = admin_browser('switches');
    $a = $b->admin;
    $sub = (int) $a->value("SELECT column_id FROM entries WHERE status = 'published' GROUP BY column_id HAVING count(*) > 3 ORDER BY column_id LIMIT 1");
    $list = fn () => $b->get('entries', ['column' => $sub, 'per' => 100])->body;
    $shown = fn (int $n = 4) => preg_match_all('#<tr id="e(\d+)">#', $list(), $m) ? array_slice(array_map('intval', $m[1]), 0, $n) : [];
    $switches = fn (int $id) => preg_match("#<tr id=\"e$id\">.*?</tr>#s", $list(), $m) && preg_match_all('#role="switch" aria-checked="(true|false)"#', $m[0], $s) ? $s[1] : [];
    $set = fn (int $id, string $what, int $on, array $q = []) => $b->post('entry.set', ['id' => $id, 'set' => $what, 'on' => $on] + $q);
    $built = fn () => ok(json_decode($a->state('last_build'), true)['ok'], 'the build failed: ' . $a->state('last_build'));
    [$w, $x, $y, $z] = $shown();
    same(['true', 'false', 'false'], $switches($y));

    // 置顶: first in the admin and on the site, whatever its place in the column; back to the list as it was.
    $res = $set($y, 'pinned', 1, ['model' => 'product', 'column' => $sub]);
    same([303, "?r=entries&model=product&column=$sub#e$y"], [$res->status, $res->headers['Location']]);
    same([[$y, $w, $x, $z], ['true', 'true', 'false']], [$shown(), $switches($y)]);
    $built();
    $site = load_site($a->db);
    same($y, current(array_filter($site['entries'], fn ($e) => $e['column'] === $sub))['id']);
    $slug = fn (int $id) => (string) $a->value('SELECT slug FROM entries WHERE id = ?', [$id]);
    $logged = fn (string $message) => (int) $a->value("SELECT count(*) FROM logs WHERE type = 'change' AND message = ?", [$message]);
    same(303, $set($y, 'pinned', 1)->status);
    same(1, $logged("置顶：{$slug($y)}"), 'a switch that is on already was changed again');

    // 推荐 and 状态: a draft leaves the site, and comes back as it was.
    same(303, $set($x, 'featured', 1)->status);
    $page = "{$a->paths['out']}/{$site['entries'][$x]['route']}index.html";
    ok(is_file($page), 'the page is not there');
    same(303, $set($x, 'status', 0)->status);
    ok(str_contains($b->flashes(), '设为草稿，网站上不再显示'), 'no word on the draft');
    same(['false', 'false', 'true'], $switches($x));
    ok(!is_file($page), 'the draft is still on the site');
    $set($x, 'status', 1);
    $built();
    ok(is_file($page) && load_site($a->db)['entries'][$x]['featured'], 'it did not come back as it was');

    // Nothing else can be set, and a single page has only 状态.
    $single = (int) $a->value("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.kind = 'single' LIMIT 1");
    $before = db_dump($a->db);
    same([400, 400, 404, 400], [$set($x, 'slug', 1)->status, $set($x, '', 1)->status, $set(99999, 'pinned', 1)->status, $set($single, 'pinned', 1)->status]);
    same($before, db_dump($a->db));

    // 排序: the numbers that were changed; the others keep their order. 置顶 stays first until it is taken off.
    $sort = function (array $to) use ($a, $b, $sub) {
        $was = array_map(fn ($k) => (string) ($k + 1), array_flip(column_order($a, $sub)));
        return $b->post('entries', ['model' => 'product'], ['do' => 'sort', 'was' => $was, 'sort' => $to + $was]);
    };
    same('?r=entries&model=product', $sort([$z => '1'])->headers['Location']);
    ok(str_contains($b->flashes(), '已保存 1 条内容的顺序'), 'no word on the order');
    same([$y, $z, $w, $x], $shown());
    $set($y, 'pinned', 0);
    same([$z, $y, $w, $x], $shown());
    $sort([$x => '1', $z => '3']);
    same([$x, $y, $z, $w], $shown());
    $sort([$x => '9999']);
    $all = $shown(100);
    same([$x, $y], [end($all), $all[0]], 'a number past the end is the last place');
    $before = db_dump($a->db);
    foreach (['0', '-1', 'a', '', '1.5'] as $bad) {
        $sort([$x => $bad]);
        ok(str_contains($b->flashes(), '从 1 开始的数字'), "the place $bad was taken");
    }
    $sort([]);
    ok(str_contains($b->flashes(), '顺序没有改动'), 'nothing was changed, but it says so');
    same($before, db_dump($a->db));

    // 复制: drafts at the end of their column, or of the one chosen, neither pinned nor featured; not into another model's.
    same(303, $b->post('entries', ['column' => $sub], ['do' => 'copy', 'to' => '', 'ids' => [$w, $x]])->status);
    ok(str_contains($b->flashes(), '已复制 2 条内容'), 'no word on the copies');
    $copies = $a->all("SELECT slug, status, featured FROM entries WHERE column_id = ? AND id > ? ORDER BY slug", [$sub, max(array_keys($site['entries']))]);
    $names = ["{$slug($w)}-2", "{$slug($x)}-2"];
    sort($names);
    same(array_map(fn ($s) => ['slug' => $s, 'status' => 'draft', 'featured' => 0], $names), $copies);
    same(1, (int) $a->value('SELECT featured FROM entries WHERE id = ?', [$x]));
    $to = (int) $a->value('SELECT column_id FROM entries e JOIN columns c ON c.id = e.column_id WHERE c.id <> ? AND c.model_id = (SELECT model_id FROM columns WHERE id = ?) LIMIT 1', [$sub, $sub]);
    $b->post('entries', [], ['do' => 'copy', 'to' => $to, 'ids' => [$w]]);
    same($to, (int) $a->value('SELECT column_id FROM entries WHERE slug = ?', ["{$slug($w)}-3"]));
    $elsewhere = $a->run("INSERT INTO columns (parent_id, model_id, slug, sort, is_page, list_template, item_template) VALUES (NULL, (SELECT id FROM models WHERE key = 'news'), 'news', 9, 0, '', '')");
    $before = db_dump($a->db);
    $b->post('entries', [], ['do' => 'copy', 'to' => $elsewhere, 'ids' => [$w]]);
    ok(str_contains($b->flashes(), '不能复制过去'), 'no reason given for refusing the copy');
    same($before, db_dump($a->db));
});

test('菜单 内容: 单页, then a list for each model, with its own entries, columns and 新增; a model added is there at once; 扩展 is in 网站', function () {
    $b = admin_browser('content-menu');
    $a = $b->admin;
    $menu = function (string $body): array {
        $out = [];
        foreach (array_slice(explode('<div class="nav-group">', explode('</nav>', $body)[0]), 1) as $g) {
            preg_match('#<p class="nav-label"[^>]*>(.*?)</p>#', $g, $name);
            preg_match_all('#<span class="nav-text">(.*?)</span>#', $g, $items);
            $out[$name[1]] = $items[1];
        }
        return $out;
    };
    $lit = fn (string $body) => preg_match('#aria-current="page"><svg.*?<span class="nav-text">(.*?)</span>#s', explode('</nav>', $body)[0], $m) ? $m[1] : '';
    $body = $b->get('home')->body;
    same(['内容' => ['单页', '产品', '新闻', '案例'], '网站' => ['站点', '扩展', '栏目', '模型'], '系统' => ['配置', '用户', '备份', '日志']], $menu($body));
    foreach (['pages', 'entries&amp;model=product', 'entries&amp;model=news', 'entries&amp;model=case'] as $r) ok(str_contains($body, "class=\"nav-link\" href=\"?r=$r\""), "no link to $r");
    // The menu is narrow; a name too long for it makes it wider.
    ok(str_contains($body, '<body class="app">') && str_contains($body, 'aria-valuenow="144"'), 'the menu is not the narrow one');
    $a->run("UPDATE models SET name = '行业解决方案' WHERE key = 'case'");
    ok(str_contains($long = $b->get('home')->body, '<body class="app side-long">') && str_contains($long, 'aria-valuenow="184"') && str_contains($long, '行业解决方案'), 'a long name does not widen the menu');
    $a->run("UPDATE models SET name = '案例' WHERE key = 'case'");

    // 案例 has no column yet: neither its list nor 新增案例 can go on, and both say what to do first.
    foreach (['entries', 'entry'] as $r) {
        $body = $b->get($r, ['model' => 'case'])->body;
        ok(str_contains($body, '还没有模型是「案例」的栏目') && $lit($body) === '案例' && !str_contains($body, 'href="?r=entry&amp;model=case"'), "$r without a column");
    }
    $case = (int) $a->value("SELECT id FROM models WHERE key = 'case'");
    ok(str_contains($b->get('entries', ['model' => 'case'])->body, "href=\"?r=column&amp;parent=0&amp;model=$case\""), 'no way to the column it needs');
    $column = fn (string $slug, int $parent = 0) => ['parent' => $parent, 'model' => $case, 'slug' => $slug, 'is_page' => '1', 'in_nav' => '1', 'list_template' => '', 'item_template' => '',
        'name' => ['en' => ucfirst($slug), 'zh' => "栏目 $slug", 'fr' => ucfirst($slug)]];
    same(303, $b->post('column', [], $column('cases'))->status);
    $col = (int) $a->value("SELECT id FROM columns WHERE slug = 'cases'");

    // One column: 新增案例 opens the form in it at once. The list shows the cases only, and lights its item, as the entry does.
    $form = $b->get('entry', ['model' => 'case'])->body;
    ok(str_contains($form, '<h1>新增案例') && str_contains($form, "action=\"?r=entry&amp;column=$col\"") && str_contains($form, 'name="f[summary][zh]"') && $lit($form) === '案例', '新增案例 does not open the form');
    same(303, $b->post('entry', ['column' => $col], ['column' => $col, 'slug' => 'hotel', 'status' => 'published', 'date' => '2026-12-01',
        'f' => ['title' => ['en' => 'A hotel', 'zh' => '一家酒店', 'fr' => 'Un hôtel'], 'summary' => ['en' => 'Fans.', 'zh' => '风扇。', 'fr' => 'Ventilateurs.'], 'body' => ['en' => '<p>Done.</p>', 'zh' => '<p>完成。</p>', 'fr' => '<p>Fait.</p>']]])->status);
    $id = (int) $a->value("SELECT id FROM entries WHERE slug = 'hotel'");
    ok(json_decode($a->state('last_build'), true)['ok'] && is_file("{$a->paths['out']}/cases/hotel/index.html"), 'a theme without cases.twig and case.twig does not build: ' . $a->state('last_build'));
    $ids = fn (array $q) => preg_match_all('#<tr id="e(\d+)">#', $b->get('entries', $q + ['per' => 100])->body, $m) ? array_map('intval', $m[1]) : [];
    same([$id], $ids(['model' => 'case']));
    ok(str_contains($b->get('entries', ['model' => 'case'])->body, 'title="一家酒店 · hotel">一家酒店</a></span><code>hotel</code></div></td>'), 'the title and its address are not one line');
    ok(!in_array($id, $ids(['model' => 'product']), true) && $ids(['model' => 'product']) !== [], 'a case is among the products');
    same($ids(['model' => 'product']), $ids([]), 'without a model it is the first list model');
    same([$id], $ids(['column' => $col]), 'the link of 栏目 names the column only');
    same('案例', $lit($b->get('entries', ['column' => $col])->body));
    same([$id], $ids(['model' => 'case', 'column' => (int) $a->value("SELECT id FROM columns WHERE slug = 'products'")]), 'a column of another model');
    same($ids([]), $ids(['model' => 'nothing']));
    $body = $b->get('entry', ['id' => $id])->body;
    ok($lit($body) === '案例' && str_contains($body, "<a href=\"?r=entries&amp;column=$col\">案例</a>"), 'the entry does not belong to 案例');

    // The columns to choose from are the model's, others only above one of them; every action comes back to the list.
    $body = $b->get('entries', ['model' => 'case'])->body;
    ok(str_contains($body, "<option value=\"$col\">") && !str_contains($body, '>Fans<') && preg_match_all('#<option value="\d+"[^>]*>　*(?:栏目|风扇)#u', preg_replace('#<dialog.*?</dialog>#s', '', $body)) === 2, 'the columns of the other models are offered');
    ok(str_contains($body, 'action="?r=entries&amp;model=case"') && str_contains($body, 'name="model" value="case"'), 'the model is not kept');
    same('?r=entries&model=case', $b->post('entries', ['model' => 'case'], ['do' => 'draft', 'ids' => [$id]])->headers['Location']);
    $products = (int) $a->value("SELECT id FROM columns WHERE slug = 'products'");
    same(303, $b->post('column', [], $column('more-cases', $products))->status);
    $body = $b->get('entry', ['model' => 'case'])->body;
    ok(str_contains($body, '放在哪个栏目') && str_contains($body, "<option value=\"$products\" disabled>") && substr_count($body, '<option value="') === 4, 'two columns: which one is not asked, or others are offered');

    // A model made in 模型 has its list at once, last; one that is a single page has none. English names them in English.
    same(303, $b->post('model', [], ['name' => '活动', 'key' => 'event', 'kind' => 'list'])->status);
    same(303, $b->post('model', [], ['name' => '专题', 'key' => 'topic', 'kind' => 'single'])->status);
    same(['单页', '产品', '新闻', '案例', '活动'], $menu($b->get('home')->body)['内容']);
    $a->run("UPDATE users SET ui_lang = 'en' WHERE username = 'owner'");
    same(['Single pages', 'Products', 'News', 'Cases', '活动'], $menu($b->get('home')->body)['Content']);
});

test('公司信息 and 站点信息 put contact details, keywords, statistics and the ICP number on the pages, each only when filled in', function () {
    $b = admin_browser('company');
    $a = $b->admin;
    $settings = fn () => array_column($a->all('SELECT key, value FROM settings ORDER BY key'), 'value', 'key');
    $before = $settings();
    $res = $b->post('company', [], ['set' => ['company.qq' => '0123', 'company.phone' => 'call us', 'email' => 'no-address'], 'text' => ['company.name' => ['zh' => ' ']]]);
    same(422, $res->status);
    foreach (['QQ 号是 5 到 12 位数字', '只能填号码', '联系邮箱的格式不对', '没有填写'] as $error) ok(str_contains($res->body, $error), "the company error \"$error\" is not shown");
    same($before, $settings());

    $qr = scratch('wechat') . '/qr.png';
    imagepng(imagecreatetruecolor(600, 500), $qr);
    same(303, $b->post('company', [], [
        'set' => ['company.person' => 'Angela Yan', 'company.phone' => '+86 (21) 6000-0000', 'company.qq' => '123456'],
        'text' => ['company.address' => ['en' => 'No. 1 Test Road, Shanghai']],
        'lang' => ['company.other' => ['en' => "Mon–Fri 9:00–18:00\r\n<b>Closed</b> on holidays"]],
    ], ['image_wechat' => [upload($qr)]])->status);
    $wechat = $a->value("SELECT value FROM settings WHERE key = 'image.wechat'");
    same([430, 430], array_slice(getimagesize("{$a->paths['media']}/$wechat"), 0, 2));
    same(0, (int) $a->value("SELECT count(*) FROM settings WHERE key IN ('company.fax', 'company.other.zh')")); // nothing stored for an empty field
    same('No. 1 Test Road, Shanghai', $a->value("SELECT value FROM settings WHERE key = 'company.address.en'")); // a text per language is a setting
    same(303, $b->post('settings', [], ['set' => ['icp' => '沪ICP备12345678号-1', 'analytics.ga4' => 'G-TEST1234', 'analytics.baidu' => str_repeat('0f', 16)],
        'lang' => ['keywords' => ['zh' => '小家电, 厨房用品']]])->status);

    same(303, $b->post('build')->status);
    ok(json_decode($a->state('last_build'), true)['ok'], 'the build failed');
    $en = file_get_contents("{$a->paths['out']}/index.html");
    $zh = file_get_contents("{$a->paths['out']}/zh/index.html");
    foreach ([
        'the contact person' => 'Contact</span> Angela Yan</p>',
        'a phone number to tap' => '<a href="tel:+862160000000">+86 (21) 6000-0000</a>',
        'the QQ number' => 'QQ</span> 123456</p>',
        'the address' => '<p>No. 1 Test Road, Shanghai</p>',
        'the other text, escaped, line by line' => "<p>Mon–Fri 9:00–18:00<br>\n&lt;b&gt;Closed&lt;/b&gt; on holidays</p>",
        'the WeChat QR code' => "/upload/media/$wechat",
        'the ICP number' => '<a href="https://beian.miit.gov.cn/" target="_blank" rel="noopener">沪ICP备12345678号-1</a>',
        'Google Analytics' => 'gtag/js?id=G-TEST1234"></script>',
        'its settings, escaped for the script' => "gtag('config','G\\u002DTEST1234');",
        'Baidu statistics' => 'hm.js?' . str_repeat('0f', 16),
    ] as $what => $html) ok(str_contains($en, $html), "$what is not on the page");
    ok(is_file("{$a->paths['media']}/$wechat"), 'the QR code is not on the site');
    ok(str_contains($zh, '<meta name="keywords" content="小家电, 厨房用品">') && !str_contains($en, 'name="keywords"'), 'the keywords are not per language');
    ok(!str_contains($en, '>Fax</span>') && !str_contains($en, '>Mobile</span>') && !str_contains($zh, 'Mon–Fri'), 'an empty field is on the page');

    same(303, $b->post('company', [], ['reset_image_wechat' => '1'])->status);
    ok(!is_file("{$a->paths['media']}/$wechat"), 'the removed QR code was kept');
});

test('a failed build leaves the site as it was and reports why', function () {
    $b = admin_browser('build-fail');
    $a = $b->admin;
    same(303, $b->post('build')->status);
    $site = tree($a->paths['out']);
    $a->run("UPDATE settings SET value = '' WHERE key = 'email'");
    same(303, $b->post('build')->status);
    ok(str_contains($b->flashes(), '生成失败'), 'no message');
    $report = json_decode($a->state('last_build'), true);
    ok(!$report['ok'] && str_contains($report['error'], '网站设置：联系邮箱 没有填写'), json_encode($report, JSON_UNESCAPED_UNICODE));
    same($site, tree($a->paths['out']));
    ok(str_contains($b->get('home')->body, '网站设置：联系邮箱 没有填写'), 'the dashboard does not list the problem');
});

test('a change is kept when the build after it fails, and the site stays as it was', function () {
    $b = admin_browser('auto-build-fail');
    $a = $b->admin;
    same(303, $b->post('build')->status);
    $site = tree($a->paths['out']);
    $a->run("UPDATE settings SET value = '' WHERE key = 'email'");
    $id = (int) $a->value("SELECT id FROM entries WHERE status = 'published' ORDER BY id LIMIT 1");
    $form = entry_form($a, $id);
    $form['f']['title']['en'] = 'Saved anyway';
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    $messages = $b->flashes();
    ok(str_contains($messages, '已经保存，但网站没有更新：内容检查没有通过。原因见仪表盘。'), $messages);
    same('Saved anyway', $a->value("SELECT value FROM entry_values WHERE entry_id = ? AND lang = 'en' AND field_id = (SELECT id FROM model_fields WHERE key = 'title')", [$id]));
    ok($a->unpublished(), 'the dashboard does not know the site needs a build');
    same($site, tree($a->paths['out']));
});

test('with an IP list, other IPs get 403 naming their IP from every page and action, before anything is read or written', function () {
    $b = admin_browser('ip-list', true, ['allowed_ips' => ['127.0.0.1']]);
    $a = $b->admin;
    $before = db_dump($a->db);
    $session = $b->session;
    $b->ip = '198.51.100.23';
    foreach (array_keys(Admin::ROUTES) as $r) {
        foreach (['GET', 'POST'] as $method) {
            $res = $method === 'GET' ? $b->get($r) : $b->post($r);
            same(403, $res->status, "$method $r");
            ok(str_contains($res->body, '你现在的 IP 是 198.51.100.23'), "$method $r does not name the IP");
            same('nosniff', $res->headers['X-Content-Type-Options'] ?? '');
        }
    }
    same($before, db_dump($a->db));
    same($session, $b->session);

    $allow = fn (array|string $list, string $ip) => Admin::ipAllowed(['allowed_ips' => $list], $ip);
    ok($allow([], '198.51.100.23') && $allow(['2001:db8::1'], '2001:0db8:0000::0001') && $allow([' 203.0.113.7 '], '203.0.113.7'), 'a listed IP was refused');
    ok($allow(['203.0.113.7'], '::ffff:203.0.113.7') && $allow(['::ffff:203.0.113.7'], '203.0.113.7'), 'an IPv4 address written as IPv6 was refused');
    ok($allow('203.0.113.7', '203.0.113.7'), 'a single IP written without the list brackets was refused');
    ok(!$allow(['203.0.113.7'], '203.0.113.70') && !$allow(['203.0.113.7'], '') && !$allow(['not an ip'], 'not an ip') && !$allow([''], ''), 'an unlisted IP got in');
    // With the lists of 安全配置: mili/config.php adds to the whitelist and beats the blacklist; localhost always gets
    // in on PHP's own server ($local, the debugger) only, on a host it is like any IP.
    $lists = fn (string $ip, array $fixed = [], string $allow = '', string $deny = '', bool $local = false) => Admin::ipAllowed(['allowed_ips' => $fixed], $ip, ['allow_ips' => $allow, 'deny_ips' => $deny], $local);
    ok($lists('127.0.0.1', ['203.0.113.7'], '203.0.113.8', '127.0.0.1', true) && $lists('::1', [], '203.0.113.8', '', true) && $lists('::ffff:127.0.0.1', ['203.0.113.7'], '', '', true), 'localhost was refused on PHP\'s own server');
    ok(!$lists('127.0.0.1', ['203.0.113.7']) && !$lists('::1', [], '203.0.113.8') && $lists('127.0.0.1'), 'on a host 127.0.0.1 is not like any IP');
    ok($lists('203.0.113.7', ['203.0.113.7'], '', '203.0.113.7') && $lists('203.0.113.8', ['203.0.113.7'], "203.0.113.8\n2001:db8::1"), 'mili/config.php and the whitelist do not add up');
    ok(!$lists('203.0.113.8', [], "203.0.113.8\n203.0.113.9", '203.0.113.8') && !$lists('203.0.113.10', [], '203.0.113.8') && $lists('203.0.113.10', [], '', '203.0.113.8'), 'a list does not count');
});

test('while mili/data cannot be written, the admin is closed: no sign-in form, and it says how to open it', function () {
    $p = site_paths(project_copy('closed'));
    ok(admin_writable($p), 'a writable copy is reported read-only');
    touch($p['db']);
    chmod($p['db'], 0444);
    try {
        ok(!admin_writable($p), 'a read-only database is reported writable');
    } finally {
        chmod($p['db'], 0666);
    }
    $file = scratch('closed-file') . '/data';
    touch($file); // a folder that is a file: nothing can be written in it
    ok(!admin_writable(['db' => "$file/site.sqlite"] + $p), 'a folder that cannot be written is reported writable');
    same([], glob(dirname($p['db']) . '/.write-test-*'), 'the test file was left behind');

    $res = Admin::closed();
    same(503, $res->status);
    ok(str_contains($res->body, '后台已关闭') && str_contains($res->body, 'mili/data') && !str_contains($res->body, '<form'), $res->body);
    foreach (['X-Frame-Options' => 'DENY', 'Cache-Control' => 'no-store'] as $h => $v) same($v, $res->headers[$h] ?? '', $h);
});

test('the self-check asks for the database, settings and program by URL; 安全向导 runs it once by itself, for whoever may open 配置', function () {
    $b = admin_browser('exposure');
    $root = $b->root;
    $b->script = '/admin/index.php'; // the whole project in the web root
    $asked = [];
    $answers = ['http://127.0.0.1:8000/mili/data/site.sqlite' => fn () => [206, file_get_contents("$root/mili/data/site.sqlite", false, null, 0, 1024)]]; // as it is by then
    $b->admin->fetch = function (string $url) use (&$asked, &$answers) {
        $asked[] = $url;
        $answer = array_key_exists($url, $answers) ? $answers[$url] : [404, 'Not Found'];
        return $answer instanceof Closure ? $answer() : $answer;
    };
    $b->post('users', [], ['username' => 'helper', 'role' => '2']);
    $helper = new Browser($root);
    $helper->script = $b->script;
    $helper->admin = $b->admin;
    $helper->login('helper', '123456');
    same(200, $helper->get('wizard')->status);
    same([], $asked, 'a role without 配置 made the server send requests');
    $body = $b->get('wizard')->body;
    ok(str_contains($body, '能用网址直接下载') && str_contains($body, '<li><code>http://127.0.0.1:8000/mili/data/site.sqlite</code></li>'), 'the wizard does not say the database can be downloaded');
    $shown = '/template/maisom/assets/img/favicon.ico'; // the pages show it: it must come, where the others must not
    same(['http://127.0.0.1:8000/mili/data/site.sqlite', 'http://127.0.0.1:8000/mili/config.php', 'http://127.0.0.1:8000/mili/app/bootstrap.php', "http://127.0.0.1:8000$shown"], $asked);
    ok(str_contains($body, '网页的图片和样式打不开：主机上的伪静态规则是旧的'), 'the wizard does not say the rules are those of an older version');
    $icon = [200, file_get_contents("$root$shown", false, null, 0, 1024)];
    [$asked, $answers] = [[], ["http://127.0.0.1:8000$shown" => $icon]];
    $b->get('wizard');
    same([], $asked, 'the wizard checks each time it opens');
    same('?r=wizard', $b->post('check', [], ['from' => 'wizard'])->headers['Location']);
    ok(count($asked) === 4 && str_contains($b->get('wizard')->body, '用网址下载不到数据库'), 'the wizard does not show the new check');

    // The dashboard's check asks the site's address too. A PHP file that runs instead of being sent is no leak.
    $b->admin->run("UPDATE settings SET value = 'http://www.maisom-test.com' WHERE key = 'siteUrl'");
    $answers = ['http://www.maisom-test.com/mili/data/site.sqlite' => [301, ''], 'http://www.maisom-test.com/mili/config.php' => [200, ''],
        'http://www.maisom-test.com/mili/app/bootstrap.php' => null, "http://www.maisom-test.com$shown" => $icon, "http://127.0.0.1:8000$shown" => $icon];
    $b->flashes();
    same(303, $b->post('check')->status);
    ok(str_contains($b->flashes(), '网址检查完成'), 'no message');
    $rows = json_decode($b->admin->state('exposure_check'), true)['rows'];
    same(['ok', 'ok', 'ok', 'ok', 'unknown', 'ok', 'unknown', 'unknown'], array_column($rows, 1)); // the last is not asked: the address gave no answer
    same('http://www.maisom-test.com/mili/data/site.sqlite', $rows[4][0]);
    // The rules of an older version refuse what the pages show from beside html/.
    $answers["http://127.0.0.1:8000$shown"] = [403, 'Forbidden'];
    $b->post('check');
    ok(str_contains($b->flashes(), '网页的图片和样式打不开') && str_contains($b->get('home')->body, '✗ 打不开'), 'the dashboard does not say the pages have no styles');
    ok(str_contains($b->get('home')->body, '没有回应'), 'the dashboard does not show the check');

    // A host that lets no program ask its own site gives no answer: asked once, not 3 seconds for each file.
    $asked = [];
    $answers = ['http://127.0.0.1:8000/mili/data/site.sqlite' => null, 'http://www.maisom-test.com/mili/data/site.sqlite' => null];
    same(array_fill(0, 8, 'unknown'), array_column(exposure_check($b->admin, new Request(script: '/admin/index.php')), 1));
    same(2, count($asked), 'a silent address was asked again');

    // Which URLs reach the project depends on where the web root is; a file above it has none.
    $b->admin->run("UPDATE settings SET value = 'https://www.example.com' WHERE key = 'siteUrl'");
    $urls = fn (string $script, string $host = 'h.test') => array_column(exposure_check($b->admin, new Request(host: $host, script: $script)), 0);
    same(['http://h.test/mili/data/site.sqlite', 'http://h.test/mili/config.php', 'http://h.test/mili/app/bootstrap.php', "http://h.test$shown"], $urls('/admin/index.php'));
    $b->admin->setState('site_closed', '1'); // every address is the closed page then
    same(3, count($urls('/admin/index.php')));
    $b->admin->setState('site_closed', '');
    same([], $urls('/index.php')); // the admin's folder itself is the web root
    same('http://h.test/web/mili/data/site.sqlite', $urls('/web/admin/index.php')[0]);
    same([], $urls('/admin/index.php', "h.test\nX-Evil: 1"));
});

test('http_peek reads the status and the start of a file from a real server, and gives up on a closed port', function () {
    $d = scratch('peek');
    write_file("$d/data/site.sqlite", 'SQLite format 3' . str_repeat("\0", 2000));
    $port = random_int(20000, 40000);
    $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $d], [['pipe', 'r'], ['file', "$d/out.log", 'w'], ['file', "$d/err.log", 'w']], $pipes);
    try {
        for ($i = 0; $i < 50 && !($s = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1)); $i++) usleep(100000);
        ok((bool) $s, 'the test server did not start');
        fclose($s);
        [$status, $body] = http_peek("http://127.0.0.1:$port/data/site.sqlite", '127.0.0.1');
        ok(in_array($status, [200, 206], true) && str_starts_with($body, 'SQLite format 3'), "$status " . substr($body, 0, 40));
        same(404, http_peek("http://127.0.0.1:$port/missing.txt", '127.0.0.1')[0]);
        // Into the server's own network only at its own address: a Host header or a setting names no other.
        foreach (["http://127.0.0.1:$port/data/site.sqlite", "http://localhost:$port/data/site.sqlite", 'http://10.0.0.5:6379/', 'http://[::1]:80/'] as $url) {
            same(null, http_peek($url, '192.0.2.1'), $url);
        }
    } finally {
        proc_terminate($server);
        proc_close($server);
    }
    same(null, http_peek("http://127.0.0.1:$port/data/site.sqlite", '127.0.0.1'));
});

test('mili/router.php: one port of PHP\'s own server serves html/ and mili/public (visit.php) at localhost, the admin\'s folder at 127.0.0.1, nothing else of the site folder', function () {
    $d = scratch('router');
    write_file("$d/mili/router.php", (string) file_get_contents(ROOT . '/mili/router.php'));
    write_file("$d/html/index.html", 'home');
    write_file("$d/html/about/index.html", 'about');
    write_file("$d/admin/index.php", '<?php echo $_SERVER["SCRIPT_NAME"], " ", basename(getcwd());');
    write_file("$d/admin/assets/admin.css", 'b{}');
    write_file("$d/html/admin/index.html", 'a column with the admin\'s name');
    write_file("$d/houtai/index.php", '<?php echo $_SERVER["SCRIPT_NAME"], " ", basename(getcwd());'); // renamed
    write_file("$d/mili/public/visit.php", '<?php echo "ok";');
    write_file("$d/mili/config.php", 'secret');
    write_file("$d/template/t/index.twig", 'secret');
    foreach (['t/theme.json', 't/assets/x.php', 't/assets/x.php.css', 't/assets/.htaccess', 't/assets/x.svg', 't/pages/x.css', 'x.css'] as $f) write_file("$d/template/$f", 'secret');
    write_file("$d/template/t/assets/css/site.css", 'a{}');
    foreach (['x.php', 'x.webp', 'media/x.php', 'media/x.html', 'media/x.php.webp', 'media/.htaccess', 'index.php'] as $f) write_file("$d/upload/$f", 'secret');
    write_file("$d/upload/media/a b/c.webp", 'photo');
    write_file("$d/upload/media/files/c.pdf", 'pdf');
    write_file("$d/html/planted.php", '<?php echo "ran";');
    write_file("$d/html/.htaccess", 'secret');
    write_file("$d/html/web.config", 'secret');
    write_file("$d/html/.well-known/acme", 'token');
    $port = random_int(20000, 40000);
    $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', 'html', 'mili/router.php'], [['pipe', 'r'], ['file', "$d/out.log", 'w'], ['file', "$d/err.log", 'w']], $pipes, $d);
    // The path exactly as written, of the site or (at 127.0.0.1) of the admin: [status, body, head]. From 127.0.0.2 it
    // is another computer for the server, as one of the network is while 局域网访问 is on.
    $get = function (string $path, string $host = 'localhost', string $from = '127.0.0.1', string $more = '') use ($port): array {
        $s = stream_socket_client("tcp://127.0.0.1:$port", $errno, $error, 2, STREAM_CLIENT_CONNECT, stream_context_create(['socket' => ['bindto' => "$from:0"]]));
        fwrite($s, "GET $path HTTP/1.0\r\nHost: $host:$port\r\n$more\r\n");
        [$head, $body] = explode("\r\n\r\n", (string) stream_get_contents($s), 2) + ['', ''];
        fclose($s);
        return [(int) substr($head, 9, 3), $body, $head];
    };
    try {
        for ($i = 0; $i < 50 && !($s = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1)); $i++) usleep(100000);
        ok((bool) $s, 'the test server did not start');
        fclose($s);
        same([200, 'home'], array_slice($get('/'), 0, 2));
        same([200, 'about'], array_slice($get('/about/'), 0, 2));
        same([200, '/admin/index.php admin'], array_slice($get('/admin/', '127.0.0.1'), 0, 2)); // as on a host with the project folder as the web root
        same([200, '/houtai/index.php houtai'], array_slice($get('/houtai/', '127.0.0.1'), 0, 2));
        // Two origins: the admin at 127.0.0.1, the site at localhost; each name sends the other on, with the same port.
        ok(str_contains($get('/about/?a=1', '127.0.0.1')[2], "Location: http://localhost:$port/about/?a=1"), 'the site opened at 127.0.0.1');
        ok(str_contains($get('/admin/?r=login')[2], "Location: http://127.0.0.1:$port/admin/?r=login"), 'the admin opened at localhost');
        $css = $get('/admin/assets/admin.css', '127.0.0.1');
        ok($css[0] === 200 && $css[1] === 'b{}' && str_contains($css[2], 'Content-Type: text/css'), $css[2]);
        same([200, 'ok'], array_slice($get('/visit.php'), 0, 2));
        // What a page shows from beside html/: a theme's assets/ and the uploads, each time as it is now; nothing else there.
        $css = $get('/template/t/assets/css/site.css');
        ok($css[0] === 200 && $css[1] === 'a{}' && str_contains($css[2], 'Content-Type: text/css') && str_contains($css[2], 'Cache-Control: no-cache') && preg_match('/^ETag: (\S+)/m', $css[2], $tag), $css[2]);
        same([304, ''], array_slice($get('/template/t/assets/css/site.css', more: "If-None-Match: $tag[1]\r\n"), 0, 2));
        same([[200, 'photo'], [200, 'pdf']], [array_slice($get('/upload/media/a%20b/c.webp', '192.168.1.5', '127.0.0.2'), 0, 2), array_slice($get('/upload/media/files/c.pdf'), 0, 2)]);
        foreach (['/template/t/theme.json', '/template/t/assets/x.php', '/template/t/assets/x.php.css', '/template/t/assets/.htaccess', '/template/t/assets/x.svg', '/template/t/pages/x.css', '/template/x.css', '/template/t/assets/',
            '/template/t/assets/../theme.json', '/upload/x.php', '/upload/x.webp', '/upload/media/x.php', '/upload/media/x.html', '/upload/media/x.php.webp', '/upload/media/.htaccess', '/upload/index.php', '/upload/', '/upload/media/'] as $path) {
            foreach (['localhost', '127.0.0.1'] as $host) ok(!str_contains($get($path, $host)[1], 'secret'), "$path was served at $host");
        }
        foreach (['/mili/config.php', '/template/t/index.twig', '/../mili/config.php', '/admin/../../config.php', '/%2e%2e/mili/config.php', '/admin/..%5c..%5cconfig.php'] as $path) {
            ok(!str_contains($get($path)[1], 'secret'), "$path was served");
        }
        same(400, $get('/../mili/config.php')[0]);
        same([400, ''], array_slice($get('/admin/index.php::$DATA', '127.0.0.1'), 0, 2)); // the file's source on Windows
        // Another computer opens the site by this one's IP, and the admin by no name: a Host header is only what it says.
        same([200, 'home'], array_slice($get('/', '192.168.1.5', '127.0.0.2'), 0, 2));
        same([200, 'ok'], array_slice($get('/visit.php', '192.168.1.5', '127.0.0.2'), 0, 2));
        foreach (['192.168.1.5', '127.0.0.1', 'localhost'] as $host) foreach (['/admin/', '/admin', '//admin/', '/ADMIN/', '/admin/index.php', '/admin/assets/admin.css', '/houtai/?r=login'] as $path) {
            [$status, $body] = $get($path, $host, '127.0.0.2');
            ok($status !== 200 && !str_contains($body, 'index.php') && !str_contains($body, 'b{}'), "$path was opened as $host by another computer: $status $body");
        }
        ok(str_contains($get('/admin/', '192.168.1.5', '127.0.0.2')[1], '后台只能在运行它的那台电脑上打开'), 'it does not say why');
        // html/ holds only the site: no program there runs, no hidden file shows, as on a host (.htaccess).
        foreach (['/planted.php', '//planted.php', '/planted.php/x', '/planted.php.', '/planted.php%20', '/planted.php#x', '/PLANTED.PHP', '/%70lanted.php', '/.htaccess', '/web.config', '/x/../planted.php'] as $path) {
            [$status, $body] = $get($path);
            ok(in_array($status, [400, 403, 404], true) && !str_contains($body, 'ran') && !str_contains($body, 'secret'), "$path was served: $status $body");
        }
        same([200, 'token'], array_slice($get('/.well-known/acme'), 0, 2)); // HTTPS certificates
    } finally {
        proc_terminate($server);
        proc_close($server);
    }
});

test('passwords: common ones are refused, ones longer than bcrypt reads too, and signing out clears the browser', function () {
    $b = admin_browser('passwords');
    $change = fn (string $pw) => $b->post('account', [], ['current' => 'correct horse battery', 'password' => $pw, 'password2' => $pw]);
    foreach (['password1234', 'QWERTYUIOP12', '123456789012'] as $pw) ok(str_contains($change($pw)->body, '太常见'), "$pw was accepted");
    ok(str_contains($change(str_repeat('长', 30) . 'end')->body, '最多 72 个字节'), 'bcrypt would have cut the password short'); // 93 bytes
    same('"cache", "storage"', $b->post('logout')->headers['Clear-Site-Data'] ?? '');
});

test('passwords are bcrypt, which every host checks: Argon2id becomes bcrypt at the next sign-in; a hash this PHP cannot check makes a failed sign-in say how to set a new password', function () {
    $b = admin_browser('hashes', false);
    $a = $b->admin;
    $hint = fn (string $name) => str_contains($b->login($name, 'not the password')->body, '用 mili/config.php 里的重设密钥重新设置密码');
    ok(!$hint('owner'), 'a hint while every hash can be checked');
    // Data uploaded to a host whose PHP lacks the algorithm of a hash: here, one that no PHP has.
    $a->run('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)', ['other', '$scrypt$ln=16,r=8,p=1$c2FsdA$aGFzaA', 'x']);
    ok($hint('owner') && $hint('nobody'), 'no hint, or one that depends on the user name');
    if (defined('PASSWORD_ARGON2ID')) {
        $a->run("UPDATE users SET password_hash = ? WHERE username = 'owner'", [password_hash('correct horse battery', PASSWORD_ARGON2ID)]);
        same(303, $b->login()->status);
        same('bcrypt', password_get_info((string) $a->value("SELECT password_hash FROM users WHERE username = 'owner'"))['algoName']);
    }
    $b->post('logout');
    same(303, $b->login()->status, 'the bcrypt one does not sign in');
});

test('data first opened on a host whose PHP checks none of its password hashes: the login page asks at once for a new password with the reset key', function () {
    $b = admin_browser('unchecked', false);
    $a = $b->admin;
    same(200, $b->get('login')->status, 'sent away while a password can be checked');
    $a->run('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)', ['other', '$scrypt$x', 'x']);
    $a->run("UPDATE users SET password_hash = '\$scrypt\$x' WHERE username = 'owner'");
    same('?r=reset', $b->get('login')->headers['Location'] ?? '', 'no account can sign in, yet the login page stays');
    ok(str_contains($b->get('reset')->body, '请用重设密钥设置一次新密码'), 'the reset page does not say why');
    $new = ['username' => 'owner', 'reset_key' => TEST_RESET_KEY, 'password' => 'a brand new password', 'password2' => 'a brand new password'];
    same('?r=home', $b->post('reset', [], $new)->headers['Location'] ?? '');
    $b->post('logout');
    same(200, $b->get('login')->status, 'sent away though one account can sign in again');
    same(303, $b->login('owner', 'a brand new password')->status);
});

test('用户: an account added here signs in once with its initial password; disabled, reset or deleted, it is out at once', function () {
    $b = admin_browser('users');
    $a = $b->admin;
    $initial = function () use ($b): string {
        ok(preg_match('/初始密码 (\S+) /u', $b->flashes(), $m) === 1, 'no initial password shown');
        return $m[1];
    };
    // 新增账号 in the page head opens a dialog; without script its link opens the page with the dialog open, as does
    // a name to correct.
    $open = '/<dialog id="user-new"[^>]* open>/';
    $body = $b->get('users')->body;
    ok(preg_match('#<div class="page-actions"><a class="button primary" href="\?r=users&amp;new=1" data-dialog="user-new">#', $body) && str_contains($body, '<dialog id="user-new"') && !preg_match($open, $body), 'no closed dialog for a new account, opened from the page head');
    ok((bool) preg_match($open, $b->get('users', ['new' => 1])->body), 'the page for a new account without script does not show the dialog open');
    $res = $b->post('users', [], ['username' => 'owner']);
    ok($res->status === 422 && str_contains($res->body, '已经有这个用户名了') && preg_match($open, $res->body), 'a second owner was added, or the dialog is closed over the error');
    // Your own password is also one click away on every page: the name at the top right opens 修改密码.
    ok((bool) preg_match('#<details class="who" data-menu>.*?<div class="who-menu">.*?<a href="\?r=account">.*?修改密码</a>#s', $b->get('home')->body), 'the name at the top right does not lead to 修改密码');
    ok(str_contains($b->post('users', [], ['username' => ' '])->body, '请填写用户名'), 'an account without a name was added');
    same(303, $b->post('users', [], ['username' => 'helper', 'role' => '1'])->status);
    $password = $initial();
    same('123456', $password);
    $id = (int) $a->value("SELECT id FROM users WHERE username = 'helper'");

    // The initial password signs in, and the first page asks to change it; it is not asked for again, as anyone knows it.
    $helper = new Browser($b->root);
    same('?r=wizard', $helper->login('helper', $password)->headers['Location']);
    ok(!str_contains($helper->get('account')->body, 'name="current"'), 'the initial password is asked for');
    same(303, $helper->post('account', [], ['password' => 'helper password 1', 'password2' => 'helper password 1'])->status);
    same(200, $helper->get('home')->status);

    // Disabled: its open session ends, and even the right password is refused.
    same(303, $b->post('user.toggle', ['id' => $id])->status);
    same('?r=login', $helper->get('home')->headers['Location']);
    ok(str_contains($helper->login('helper', 'helper password 1')->body, '这个账号已经停用'), 'a disabled account signed in');
    same(303, $b->post('user.toggle', ['id' => $id])->status);
    same(303, $helper->login('helper', 'helper password 1')->status);

    // Reset: the session ends, the old password stops working, and the initial one is to be changed again.
    same(303, $b->post('user.reset', ['id' => $id])->status);
    $reset = $initial();
    same('?r=login', $helper->get('home')->headers['Location']);
    ok(str_contains($helper->login('helper', 'helper password 1')->body, '用户名或密码不对'), 'the old password still works');
    same('?r=wizard', $helper->login('helper', $reset)->headers['Location']);

    // Nobody disables, resets or deletes their own account here; a missing one is a 404.
    $me = $a->one("SELECT id, password_hash, disabled FROM users WHERE username = 'owner'");
    foreach (['user.toggle', 'user.reset', 'user.delete'] as $r) same('?r=users', $b->post($r, ['id' => $me['id']])->headers['Location'], $r);
    ok(str_contains($b->flashes(), '不能停用、删除自己的账号'), 'no word on why');
    same($me, $a->one("SELECT id, password_hash, disabled FROM users WHERE username = 'owner'"));
    same(404, $b->post('user.delete', ['id' => 99999])->status);

    same(303, $b->post('user.delete', ['id' => $id])->status);
    same('?r=login', $helper->get('home')->headers['Location']);
    same(1, (int) $a->value('SELECT count(*) FROM users'));
    same(['新增账号 helper', '停用账号 helper', '启用账号 helper', '重设账号 helper 的密码', '删除账号 helper'],
        array_column($a->all("SELECT message FROM logs WHERE type = 'user' ORDER BY id"), 'message'));
    same(200, $b->get('home')->status, 'the owner was signed out');
});

test('角色: an account opens only the parts of the menu its role allows, in the menu and by address; 管理员 stays whole, and someone can always manage the accounts', function () {
    $b = admin_browser('roles');
    $a = $b->admin;
    same(['管理员', '普通用户'], array_column($a->all('SELECT name FROM roles ORDER BY id'), 'name'));
    same(1, (int) $a->value("SELECT role_id FROM users WHERE username = 'owner'"), 'an account there was is no longer an administrator');
    same(['pages', 'entries', 'settings', 'themes', 'texts', 'slides', 'columns', 'models', 'config', 'users', 'backup', 'logs'], role_pages('*'));
    same(['pages', 'entries', 'settings', 'themes', 'texts', 'slides', 'columns', 'models'], role_pages('content,site'));
    same('content', role_menus(['content', 'pages', 'nothing']), 'a group ticked with its pages is kept as the group, which also gives the pages added later');
    same('pages,entries,columns,models,logs', role_menus(['logs', 'models', 'pages', 'entries', 'columns']));

    // 角色 is the tab right of 用户, and the menu lights 用户 on both.
    foreach (['users', 'roles', 'role'] as $r) {
        $body = $b->get($r)->body;
        ok(preg_match('/href="\?r=users" draggable="false" aria-current="page"><svg[^>]*>.*?<\/svg><span class="nav-text">用户</s', $body) && ($r === 'role' || preg_match('/<nav class="page-tabs".*?>用户<.*?>角色</s', $body)), "$r is not under 用户");
    }
    // 邮件通知 is the tab right of 表单留言 under 扩展, 统计 the tab right of 添加水印 under 配置.
    foreach (['config.mail' => ['slides', '扩展', '>表单留言<\/a><\/li><li><a href="\?r=config\.mail" aria-current="page">邮件通知<'],
        'stats' => ['config', '配置', '>添加水印<\/a><\/li><li><a href="\?r=stats" aria-current="page">统计<']] as $r => [$page, $menu, $tab]) {
        $body = $b->get($r)->body;
        ok(preg_match('/href="\?r=' . ($page === 'slides' ? 'texts' : $page) . '" draggable="false" aria-current="page"><svg[^>]*>.*?<\/svg><span class="nav-text">' . $menu . '</s', $body) && preg_match('/' . $tab . '/', $body), "$r is not under $menu");
    }

    // A 普通用户: 内容 and 网站 in the menu; 系统 neither in the menu nor by its address, nor the log on the dashboard.
    same(303, $b->post('users', [], ['username' => 'editor', 'role' => '2'])->status);
    ok(preg_match('/初始密码 (\S+) /u', $b->flashes(), $m) === 1, 'no initial password');
    $editor = (int) $a->value("SELECT id FROM users WHERE username = 'editor'");
    same(2, (int) $a->value('SELECT role_id FROM users WHERE id = ?', [$editor]));
    $e = new Browser($b->root);
    same(303, $e->login('editor', $m[1])->status);
    same(303, $e->post('account', [], ['current' => $m[1], 'password' => 'editor password 1', 'password2' => 'editor password 1'])->status);
    $home = $e->get('home');
    same(200, $home->status);
    $labels = fn (string $body) => preg_match_all('/<span class="nav-text">(.+?)<\/span>/u', $body, $x) ? $x[1] : [];
    same(['单页', '产品', '新闻', '案例', '站点', '扩展', '栏目', '模型'], $labels($home->body));
    ok(str_contains($home->body, '>内容</p>') && str_contains($home->body, '>网站</p>') && !str_contains($home->body, '>系统</p>'), 'the groups of the menu');
    ok(!str_contains($home->body, '最近的登录') && !str_contains($home->body, '?r=logs'), 'the dashboard shows the log');
    ok(str_contains($home->body, '<span>今日访客</span>') && !str_contains($home->body, '今天的访客') && !str_contains($home->body, '?r=stats'), 'the dashboard shows who the visitors were');
    foreach (['entries', 'pages', 'columns', 'models', 'settings', 'texts', 'slides', 'links', 'themes', 'languages', 'account', 'help'] as $r) same(200, $e->get($r)->status, $r);
    // 邮件通知 is a tab of 扩展, but holds the mailbox password and the notices of sign-ins: 配置 too.
    ok(str_contains($e->get('messages')->body, '>表单留言<') && !str_contains($e->get('slides')->body, 'config.mail') && !str_contains($e->get('messages')->body, 'config.mail'), '扩展 shows 邮件通知 to a role without 配置');
    foreach (['config', 'config.security', 'config.mail', 'users', 'roles', 'role', 'backup', 'logs', 'server', 'about', 'stats'] as $r) {
        $res = $e->get($r);
        ok($res->status === 403 && str_contains($res->body, '你的账号的角色不能打开这一页'), "$r opened");
    }
    $content = fn () => array_diff_key(db_dump($a->db), ['logs' => 1, 'state' => 1]);
    $before = $content();
    $refused = [['users', [], ['username' => 'sneaky', 'role' => '1']], ['user.role', ['id' => $editor], ['role' => '1']], ['user.delete', ['id' => 1], []],
        ['role', [], ['name' => 'all', 'menus' => ['system']]], ['role', ['id' => 2], ['name' => '普通用户', 'menus' => ['system']]], ['role.delete', ['id' => 2], []],
        ['config.security', [], ['allow_ips' => '203.0.113.7']], ['config.folder', [], ['folder' => 'sneaky']], ['config.db', [], []], ['backup', [], []], ['stats', [], ['url' => 'http://evil.example/visit.php']],
        ['config.mail', [], ['host' => 'evil.example', 'port' => '25', 'secure' => 'none', 'to' => 'x@evil.example', 'test' => '1']]];
    foreach ($refused as [$r, $q, $post]) same(403, $e->post($r, $q, $post)->status, "$r was done");
    same($before, $content(), 'a refused action changed something');
    same(303, $e->post('build')->status, 'a 普通用户 cannot build the site');

    // 标签 is the first tab of 扩展 and what the menu opens; a role with only one of the two sees its own tabs only.
    $tabs = fn (string $body) => preg_match('#<nav class="page-tabs".*?</nav>#s', $body, $x) && preg_match_all('#<a href="\?r=([a-z.]+)"[^>]*>(.+?)</a>#u', $x[0], $y) ? array_combine($y[1], $y[2]) : [];
    $all = ['texts' => '标签', 'slides' => '轮播图片', 'links' => '友情链接', 'forms' => '自定义表单', 'messages' => '表单留言', 'config.mail' => '邮件通知'];
    foreach (array_keys($all) as $r) same($all, $tabs($b->get($r)->body), $r);
    $body = $b->get('texts')->body;
    ok(str_contains($body, '<h1>扩展</h1>') && str_contains($body, '<a href="?r=texts" aria-current="page">标签</a>') && preg_match('/href="\?r=texts" draggable="false" aria-current="page"><svg[^>]*>.*?<\/svg><span class="nav-text">扩展</s', $body) === 1, '标签 is not the first tab of 扩展');
    same(array_diff_key($all, ['config.mail' => 1]), $tabs($e->get('texts')->body), '扩展 shows 邮件通知 to a role without 配置');
    foreach (['texts' => [['texts' => '标签'], ['slides', 'links', 'forms', 'messages', 'config.mail']], 'slides,config' => [array_diff_key($all, ['texts' => 1]), ['texts']]] as $menus => [$sees, $closed]) {
        $a->run('UPDATE roles SET menus = ? WHERE id = 2', [$menus]);
        $first = array_key_first($sees);
        $home = $e->get('home')->body;
        ok(str_contains($home, 'href="?r=' . $first . '" draggable="false"') && substr_count($home, '<span class="nav-text">扩展</span>') === 1, "the item 扩展 of a role with $menus");
        same($sees, $tabs($e->get($first)->body), "the tabs of a role with $menus");
        foreach ($closed as $r) same(403, $e->get($r)->status, "$r opens for a role with $menus");
    }
    // 站点 is one item too: 站点信息 and 公司信息 (settings), then 语言 and 模板 (themes), each tab only for a role that has it.
    $all = ['settings' => '站点信息', 'company' => '公司信息', 'languages' => '语言', 'themes' => '模板'];
    foreach (array_keys($all) as $r) {
        $body = $b->get($r)->body;
        same($all, $tabs($body), $r);
        ok(str_contains($body, '<h1>站点</h1>') && preg_match('/href="\?r=settings" draggable="false" aria-current="page"><svg[^>]*>.*?<\/svg><span class="nav-text">站点</s', $body) === 1, "$r is not under 站点");
    }
    foreach (['settings' => [['settings', 'company'], ['languages', 'themes']], 'themes' => [['languages', 'themes'], ['settings', 'company']]] as $menus => [$sees, $closed]) {
        $a->run('UPDATE roles SET menus = ? WHERE id = 2', [$menus]);
        $home = $e->get('home')->body;
        ok(str_contains($home, 'href="?r=' . $sees[0] . '" draggable="false"') && $labels($home) === ['站点'], "the item 站点 of a role with $menus");
        same(array_intersect_key($all, array_flip($sees)), $tabs($e->get($sees[0])->body), "the tabs of a role with $menus");
        foreach ($closed as $r) same(403, $e->get($r)->status, "$r opens for a role with $menus");
    }
    $a->run("UPDATE roles SET menus = 'content,site' WHERE id = 2");

    // 单页 only: the content and the column of a single page, nothing of the other sections.
    same(303, $b->post('role', [], ['name' => '单页编辑', 'menus' => ['pages']])->status);
    $role = (int) $a->value("SELECT id FROM roles WHERE name = '单页编辑'");
    same('pages', $a->value('SELECT menus FROM roles WHERE id = ?', [$role]));
    same(303, $b->post('user.role', ['id' => $editor], ['role' => $role])->status);
    ok(str_contains($b->flashes(), '的角色已改为「单页编辑」'), 'no word on the new role');
    same(['单页'], $labels($e->get('home')->body));
    $find = fn (string $kind) => $a->one("SELECT e.id, c.id AS column_id, m.id AS model_id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.kind = ? LIMIT 1", [$kind]);
    $single = $find('single');
    $list = $find('list');
    ok($single && $list, 'the test needs a single page and a list');
    foreach ([['pages', []], ['entry', ['id' => $single['id']]], ['column', ['id' => $single['column_id']]], ['column', ['model' => $single['model_id']]]] as [$r, $q]) {
        same(200, $e->get($r, $q)->status, "$r " . json_encode($q));
    }
    foreach ([['entries', []], ['columns', []], ['entry', ['id' => $list['id']]], ['entry', ['column' => $list['column_id']]], ['column', ['id' => $list['column_id']]], ['column', ['model' => $list['model_id']]], ['settings', []]] as [$r, $q]) {
        same(403, $e->get($r, $q)->status, "$r " . json_encode($q));
    }
    same(403, $e->post('photo.delete', ['id' => $list['id'], 'field' => 1, 'media' => 1])->status, 'a photo of a list was deleted');
    same(403, $e->post('column', ['id' => $single['column_id']], ['model' => $list['model_id']])->status, 'a single page was turned into a section');
    // The model is checked where saving reads it, in the form: one named in the address does not count.
    same(403, $e->post('column', ['id' => $single['column_id'], 'model' => $single['model_id']], ['model' => $list['model_id']])->status, 'a model in the address passed for the one in the form');
    same(403, $e->post('column', ['model' => $single['model_id']], ['model' => $list['model_id'], 'name' => 'Sneaky', 'slug' => 'sneaky'])->status, 'a section was made as a single page');

    // 管理员 cannot be changed or deleted; a role in use is not deleted; nobody changes their own role, or takes 用户 from it.
    $admin = $a->one('SELECT * FROM roles WHERE id = 1');
    foreach ([$b->get('role', ['id' => 1]), $b->post('role', ['id' => 1], ['name' => 'x', 'menus' => ['content']]), $b->post('role.delete', ['id' => 1])] as $res) same('?r=roles', $res->headers['Location'] ?? '');
    same(3, substr_count($b->flashes(), '「管理员」可以打开全部菜单'), 'no word on why');
    same($admin, $a->one('SELECT * FROM roles WHERE id = 1'));
    same(422, $b->post('role', [], ['name' => '普通用户', 'menus' => ['content']])->status, 'two roles of the same name');
    same(303, $b->post('role.delete', ['id' => $role])->status);
    ok(str_contains($b->flashes(), '还有账号是「单页编辑」这个角色'), 'a role in use was deleted');
    same(303, $b->post('user.role', ['id' => 1], ['role' => $role])->status);
    ok(str_contains($b->flashes(), '不能改自己的角色'), 'no word on why');
    same(1, (int) $a->value('SELECT role_id FROM users WHERE id = 1'));
    $a->run("UPDATE roles SET menus = 'pages,users' WHERE id = ?", [$role]);
    $a->run('UPDATE users SET role_id = ? WHERE id = 1', [$role]);
    same(303, $b->post('role', ['id' => $role], ['name' => '单页编辑', 'menus' => ['pages', 'system', 'users']])->status);
    same('pages,system', $a->value('SELECT menus FROM roles WHERE id = ?', [$role]), 'the pages of a group ticked are kept apart');
    $res = $b->post('role', ['id' => $role], ['name' => '单页编辑', 'menus' => ['pages', 'logs']]);
    ok($res->status === 422 && str_contains($res->body, '去掉「用户」后'), 'an account took 用户 from its own role');
    same('pages,system', $a->value('SELECT menus FROM roles WHERE id = ?', [$role]));
    $a->run('UPDATE users SET role_id = 1 WHERE id = 1');
    same(303, $b->post('user.role', ['id' => $editor], ['role' => '2'])->status);
    same(303, $b->post('role.delete', ['id' => $role])->status);
    same(null, $a->one('SELECT * FROM roles WHERE id = ?', [$role]));
    same(['新增账号 editor', '新建角色 单页编辑：pages', '账号 editor 的角色改为 单页编辑', '修改角色 单页编辑：pages,system', '账号 editor 的角色改为 普通用户', '删除角色 单页编辑'],
        array_column($a->all("SELECT message FROM logs WHERE type = 'user' ORDER BY id"), 'message'));
});

test('系统日志 shows each event with the device it came from, filters by kind, searches as plain text and pages', function () {
    $b = admin_browser('logs', false);
    $a = $b->admin;
    $b->agent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
    $b->login('owner', 'a wrong password');
    $b->login();
    same($b->agent, $a->value("SELECT agent FROM logs WHERE type = 'login_ok'"));
    // 日志 in the menu, after 备份, lit on all of its tabs: 系统日志 first, then 服务器信息 and CMS 介绍.
    foreach (['logs', 'server', 'about'] as $r) {
        $body = $b->get($r)->body;
        ok(preg_match('/>备份<.*?href="\?r=logs" draggable="false" aria-current="page"><svg[^>]*>.*?<\/svg><span class="nav-text">日志</s', $body) && !str_contains($body, 'href="?r=server" draggable')
            && str_contains($body, '<h1>日志</h1>') && preg_match('/<nav class="page-tabs".*?>系统日志<.*?>服务器信息<.*?>CMS 介绍</s', $body)
            && str_contains($body, '<a href="?r=' . $r . '" aria-current="page">'), "$r is not under 日志");
    }
    $body = $b->get('logs')->body;
    ok(str_contains($body, 'Chrome · Windows') && str_contains($body, '<td class="bad">用户名或密码不对</td>'), 'the sign-ins are not listed');
    ok(str_contains($b->get('logs', ['kind' => 'build'])->body, '没有符合条件的记录'), 'the kind filter lets sign-ins through');
    ok(str_contains($b->get('logs', ['q' => '密码不对'])->body, '用户名或密码不对'), 'the search does not find the failed sign-in');
    ok(str_contains($b->get('logs', ['q' => '%'])->body, '没有符合条件的记录'), 'a % in the search matched everything');

    // What a browser calls itself is shown, never run.
    $b->agent = '"><script>alert(1)</script>';
    $b->post('logout');
    $b->login();
    ok(!str_contains($b->get('logs')->body, '<script>alert(1)'), 'the User-Agent went into the page as HTML');

    foreach (range(1, LOG_PAGE + 5) as $i) $a->run("INSERT INTO logs (type, username, message, created_at) VALUES ('change', 'owner', ?, ?)", ["修改 $i", $a->time()]);
    $first = $b->get('logs', ['kind' => 'change'])->body;
    ok(str_contains($first, '第 1 / 2 页') && str_contains($first, 'href="?r=logs&amp;kind=change&amp;page=2" rel="next"') && !str_contains($first, '<td>修改 1</td>'), 'page 1 is wrong');
    $last = $b->get('logs', ['kind' => 'change', 'page' => 99])->body;
    ok(str_contains($last, '第 2 / 2 页') && str_contains($last, '<td>修改 1</td>') && !str_contains($last, 'rel="next"'), 'a page past the end does not show the last one');
});

test('agent_label names the browser and the system it knows, and nothing else', function () {
    $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
    same('Chrome · Windows', agent_label($chrome));
    same('Edge · Windows', agent_label("$chrome Edg/131.0.0.0"));
    same('Safari · iOS', agent_label('Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1'));
    same('微信 · Android', agent_label('Mozilla/5.0 (Linux; Android 14; V2309A) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/116.0.0.0 Mobile Safari/537.36 MicroMessenger/8.0.50'));
    same('Firefox · macOS', agent_label('Mozilla/5.0 (Macintosh; Intel Mac OS X 14.5; rv:128.0) Gecko/20100101 Firefox/128.0'));
    same('', agent_label('curl/8.4.0'));
    same('', agent_label(''));
});

test('form.php, visit.php and the admin turn off showing errors before they read anything: a broken mili/config.php shows no path of the server', function () {
    foreach (['admin/index.php', 'mili/public/form.php', 'mili/public/visit.php'] as $f) {
        $php = (string) file_get_contents(ROOT . "/$f");
        $off = strpos($php, "ini_set('display_errors', '0');");
        ok($off !== false && $off < strpos($php, 'require '), $f);
    }
});

test('IIS: mili/ refuses every file by URL, as its .htaccess does; mili/public lets its own through', function () {
    foreach (['mili' => 'false', 'template' => 'false', 'mili/public' => 'true'] as $dir => $allowed) {
        $xml = simplexml_load_file(ROOT . "/$dir/web.config");
        ok($xml !== false && is_file(ROOT . "/$dir/.htaccess"), $dir);
        same($allowed, (string) $xml->{'system.webServer'}->security->requestFiltering->fileExtensions['allowUnlisted'], $dir);
    }
});

test('缓存 mili/data/cache: the compiled views are signed; one altered, foreign or unsigned is never run and made anew; without a key or a folder the pages come all the same', function () {
    // In a process of its own, as a request is: Twig writes and loads a compiled view once a process, and the tests before had this one.
    if (getenv('ALONE') === false) {
        putenv('ALONE=1');
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(ROOT . '/mili/test/run.php') . ' "compiled views are signed" 2>&1', $out, $code);
        putenv('ALONE');
        ok($code === 0 && end($out) === '1 passed, 0 failed', implode("\n", $out));
        return;
    }
    $b = admin_browser('view-cache', config: ['install_key' => 'key one']);
    $root = $b->root;
    $dir = "$root/mili/data/cache";
    $shown = fn (Browser $x) => preg_replace('/name="csrf" value="[^"]*"/', '', $x->get('columns')->body);
    $page = $shown($b);
    $files = array_values(array_filter(glob("$dir/*.php"), fn ($f) => str_starts_with(basename($f), 'columns-')));
    same(1, count($files), 'the view is not kept');
    ok(!glob("$dir/*.tmp") && is_file("$dir/index.html"), 'a part of a file was left, or the folder can be listed');
    $good = (string) file_get_contents($files[0]);
    // By its own URL, where a server's rules are missing, a file ends at once: no Twig, no output, no error.
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($files[0]) . ' 2>&1', $said, $code);
    same([[], 0], [$said, $code]);

    // Each in a process of its own, as a server's request is: Twig loads a compiled view once a process.
    $run = function (string $key) use ($root): string {
        $code = 'require ' . var_export(ROOT . '/mili/app/bootstrap.php', true) . '; $c = new ViewCache(' . var_export("$root/mili/data/cache", true) . ', ' . var_export($key, true) . ');'
            . '$f = glob(' . var_export("$root/mili/data/cache/columns-*.php", true) . ')[0]; $n = count(get_declared_classes()); class_exists("Twig\\\\Template"); $n = count(get_declared_classes()); $c->load($f);'
            . 'echo count(get_declared_classes()) > $n ? "run" : "not run", defined("PWNED") ? " and pwned" : "";';
        file_put_contents("$root/run.php", '<?php ' . $code);
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$root/run.php") . ' 2>&1', $out);
        return implode("\n", $out);
    };
    same('run', $run('key one'));
    same('not run', $run('key two'), 'signed with another key');
    foreach (['a line added' => $good . "\ndefine('PWNED', 1);", 'no signature' => "<?php\ndefine('PWNED', 1);", 'a line before' => "<?php define('PWNED', 1);\n" . substr($good, 6), 'empty' => ''] as $what => $text) {
        file_put_contents($files[0], $text);
        same('not run', $run('key one'), $what);
    }
    // The signature of one view does not fit another.
    file_put_contents($files[0], (string) file_get_contents(glob("$dir/home-*.php")[0] ?? glob("$dir/layout-*.php")[0]));
    same('not run', $run('key one'), 'the file of another view');

    foreach (['no key' => [], 'no folder' => ['install_key' => 'key one']] as $what => $config) {
        $c = admin_browser('view-cache-' . strlen($what), config: $config);
        $dir = "$c->root/mili/data/cache";
        if ($config) {
            if (is_dir($dir)) remove_tree($dir);
            file_put_contents($dir, 'a file where the folder should be');
        }
        ok($page === $shown($c), "$what: another page");
        same([], glob("$dir/*.php"), $what);
    }
});

test('a page the browser asks for ahead passes the same checks, and leaves a waiting message to the page that shows it', function () {
    $b = admin_browser('ahead');
    $ahead = fn (Browser $x, string $r, string $method = 'GET') => $x->admin->handle(new Request($method, ['r' => $r], [], [], $x->ip, script: $x->script, agent: $x->agent, ahead: true), $x->session);
    same($b->get('columns')->body, $ahead($b, 'columns')->body);
    ok(str_contains($ahead($b, 'columns')->headers['Cache-Control'], 'no-store'), 'the browser may keep the page');
    $b->admin->run("UPDATE roles SET menus = 'pages' WHERE id = 2");
    same(303, $b->post('users', [], ['username' => 'writer', 'role' => '2'])->status);
    $res = $ahead($b, 'pages'); // the new account's first password waits
    same([503, ''], [$res->status, $res->body]);
    ok(preg_match('/初始密码 (\S+) /u', $b->get('users')->body, $m) === 1, 'the message was used up by a page nobody saw');
    same(200, $ahead($b, 'pages')->status);
    $w = new Browser($b->root);
    same('?r=login', $ahead($w, 'pages')->headers['Location'] ?? '', 'a page ahead without signing in');
    $w->login('writer', $m[1]);
    same(200, $ahead($w, 'pages')->status);
    same(403, $ahead($w, 'users')->status, 'a page ahead that the role does not have');
});

test('CMS 介绍: the license whole, the source code, and every part that comes with the program under its own license', function () {
    $license = (string) file_get_contents(ROOT . '/LICENSE.txt');
    // the text of https://www.apache.org/licenses/LICENSE-2.0.txt, unchanged
    same('cfc7749b96f63bd31c3c42b5c471bf756814053e847c10f3eb003417bc523d30', hash('sha256', $license));
    $notice = (string) file_get_contents(ROOT . '/NOTICE.txt');
    same('Apache-2.0', json_decode((string) file_get_contents(ROOT . '/mili/composer.json'), true)['license']);
    $b = admin_browser('about');
    foreach (['zh' => ['>作者的话<', '「米莉CMS」', '代表米莉，感谢您的支持和赞助。'], 'en' => ['>A word from the author<', 'in memory of Mili', 'On behalf of Mili']] as $ui => $words) {
        $b->post('prefs', [], ['lang' => $ui]);
        $res = $b->get('about');
        same(200, $res->status, $ui);
        $body = html_entity_decode($res->body, ENT_QUOTES | ENT_HTML5);
        foreach ([...$words, $license, milicms_version(), 'href="https://github.com/wwwmilicc/milicms/"', 'src="assets/mili-wx.png"'] as $w) ok(str_contains($body, $w), "$ui: " . substr($w, 0, 60));
        if ($ui === 'en') ok(!preg_match('/\p{Han}/u', preg_replace('~^.*<main|<p class="credit">.*~s', '', $body)), 'Chinese on the English page');
        // What Composer brought: its license is the one the page and NOTICE name, and its text is there.
        foreach (json_decode((string) file_get_contents(ROOT . '/mili/composer.lock'), true)['packages'] as $p) {
            ok(str_contains($body, "<td>{$p['license'][0]}</td>") && str_contains($notice, "  {$p['license'][0]}\n"), "$ui: {$p['name']}");
            ok(str_contains($notice, "mili/vendor/{$p['name']}/LICENSE"), "NOTICE: {$p['name']}");
        }
    }
    preg_match_all('~^  ((?:mili|admin)/\S+)$~m', str_replace("\r", '', $notice), $m);
    ok(count($m[1]) >= 8, 'the files NOTICE names');
    foreach ($m[1] as $f) ok(is_file(ROOT . "/$f"), "NOTICE names $f");
});
