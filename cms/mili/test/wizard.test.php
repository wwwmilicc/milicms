<?php
// 安全向导 (wizard.php): the default account's password and name, the admin's folder and the database. Uses Browser and
// admin_browser() of admin.test.php, filecheck_found() of filecheck.test.php.

/** A project copy with the admin's folder, signed in with the default account at /admin/. */
function wizard_browser(string $name): Browser
{
    $root = project_copy($name);
    open_root($root);
    foreach (['index.php', '.htaccess', 'assets/admin.css'] as $f) write_file("$root/admin/$f", (string) file_get_contents(ROOT . "/admin/$f"));
    $b = new Browser($root);
    $b->script = '/admin/index.php';
    $b->buildsOnSave();
    same('?r=wizard', $b->login('admin', '123456')->headers['Location']);
    return $b;
}

test('安全向导: a password and a user name of one\'s own; wrong ones are said there, and nothing is changed', function () {
    $b = wizard_browser('wizard-password');
    $a = $b->admin;
    $body = $b->get('wizard')->body;
    ok(str_contains($body, '<code>123456</code>') && !str_contains($body, 'name="current"') && str_contains($body, 'name="new_username" value="admin"'), 'the step 修改密码');
    $post = fn (array $form) => $b->post('account', [], $form + ['from' => 'wizard', 'new_username' => 'boss', 'password' => 'my own password 42', 'password2' => 'my own password 42']);
    $a->run("INSERT INTO users (username, password_hash, created_at) VALUES ('taken', 'x', 'x')");
    foreach ([[['password' => 'short', 'password2' => 'short'], '至少要 12 个字符'], [['password' => '123456', 'password2' => '123456'], '不能和现在的密码一样'], [['password2' => 'another one 42'], '两次输入的密码不一样'],
        [['new_username' => 'taken'], '已经有这个用户名了'], [['new_username' => str_repeat('x', 51)], '最多 50 个字']] as [$form, $why]) {
        $res = $post($form);
        ok($res->status === 422 && str_contains($res->body, $why) && str_contains($res->body, '安全向导'), "not refused in the wizard: $why");
    }
    same(['admin', 1], array_values($a->one('SELECT username, must_change_password FROM users WHERE id = 1')));
    same('?r=wizard', $post([])->headers['Location']);
    ok(str_contains($b->flashes(), '以后用 boss 登录'), 'no word on the new user name');
    same(['boss', 0], array_values($a->one('SELECT username, must_change_password FROM users WHERE id = 1')));
    ok(str_contains($b->get('wizard')->body, '现在用的是你自己设的密码'), 'the step is not done');
    $other = new Browser($b->root);
    same(200, $other->login('admin', '123456')->status, 'the default account still signs in');
    same(303, $other->login('boss', 'my own password 42')->status);

    // The page 修改我的密码 never changes the user name: its hidden field is for password managers.
    $b->post('account', [], ['current' => 'my own password 42', 'password' => 'my own password 43', 'password2' => 'my own password 43', 'new_username' => 'other', 'username' => 'other']);
    same(['boss'], $a->db->query('SELECT username FROM users WHERE id = 1')->fetchAll(PDO::FETCH_COLUMN));
});

test('安全向导: opens by itself for an administrator once; a role without 配置 sees the password only, and cannot take another user name', function () {
    $b = admin_browser('wizard-once', false);
    same('?r=wizard', $b->login()->headers['Location'], 'the first sign-in of an administrator');
    $body = $b->get('wizard')->body;
    ok(preg_match_all('/id="(password|folder|db|exposed|more)"/', $body) === 5 && str_contains($body, '现在用的是你自己设的密码'), 'the steps');
    same('?r=home', $b->post('wizard')->headers['Location']);
    $b->post('logout');
    same('?r=home', $b->login()->headers['Location'], 'opened a second time');
    ok(str_contains($b->get('config.security')->body, 'href="?r=wizard">安全向导</a>'), 'no way back to the wizard');

    $b->post('users', [], ['username' => 'editor', 'role' => '2']);
    $e = new Browser($b->root);
    same('?r=wizard', $e->login('editor', '123456')->headers['Location']);
    $body = $e->get('wizard')->body;
    ok(str_contains($body, 'id="password"') && !preg_match('/id="(folder|db|exposed|more)"|new_username/', $body), 'a 普通用户 sees the steps of an administrator');
    same('?r=wizard', $e->post('account', [], ['from' => 'wizard', 'new_username' => 'boss', 'password' => 'my own password 42', 'password2' => 'my own password 42'])->headers['Location']);
    same(1, (int) $b->admin->value("SELECT count(*) FROM users WHERE username = 'editor' AND must_change_password = 0"));
    $e->post('logout');
    same('?r=home', $e->login('editor', 'my own password 42')->headers['Location']);
});

test('安全向导: 改名 moves the admin to another folder and goes on there; names easy to guess or in use are refused; the file check follows', function () {
    $b = wizard_browser('wizard-folder');
    $a = $b->admin;
    $root = $b->root;
    admin_config("$root/mili/config.php");
    same(303, $b->post('build')->status);
    same(FILECHECK_CLEAN, filecheck_found($a));
    $b->flashes();
    $body = $b->get('wizard')->body;
    ok(str_contains($body, '<code>http://127.0.0.1:8000/admin/</code>') && preg_match('/name="folder" value="([a-z][a-z2-9]{9})"/', $body, $m), 'no address, or no random name');
    ok(folder_problem($a, 'admin', $m[1]) === null, 'the random name is refused');
    ok(str_contains($b->get('home')->body, '后台文件夹的名字太容易猜到'), 'the dashboard does not say so');
    $slug = $a->value('SELECT slug FROM columns WHERE parent_id IS NULL LIMIT 1');
    mkdir("$root/other-folder");
    foreach (['' => '4 到 40 个字', 'abc' => '4 到 40 个字', '../x1234' => '4 到 40 个字', "good\nname" => '4 到 40 个字', '后台目录名' => '4 到 40 个字', 'admin' => '现在的名字', 'administrator' => '太容易猜到',
        'mili' => '已经在用', 'template' => '已经在用', $slug => '已经在用', 'other-folder' => '已经在用', 'upload' => '已经在用', 'html' => '已经在用'] as $name => $why) {
        $res = $b->post('config.folder', [], ['folder' => $name]);
        ok($res->status === 422 && str_contains($res->body, $why), "$name is not refused with $why");
    }
    ok(is_file("$root/admin/index.php"), 'the folder is gone');

    $cwd = getcwd();
    chdir("$root/admin"); // where the web server runs index.php
    $res = $b->post('config.folder', [], ['folder' => 'k7m2xq9dw4']);
    chdir($cwd);
    same([303, '../k7m2xq9dw4/?r=wizard'], [$res->status, $res->headers['Location']]);
    ok(str_contains($b->flashes(), '：http://127.0.0.1:8000/k7m2xq9dw4/'), 'the new address is not said');
    ok(!file_exists("$root/admin") && is_file("$root/k7m2xq9dw4/index.php") && is_file("$root/k7m2xq9dw4/assets/admin.css"), 'the folder did not move whole');
    $b->script = '/k7m2xq9dw4/index.php';
    $body = $b->get('wizard')->body;
    ok(str_contains($body, 'http://127.0.0.1:8000/k7m2xq9dw4/') && !str_contains($body, 'flash error'), 'the wizard at the new address');
    ok(!str_contains($b->get('home')->body, '后台文件夹的名字太容易猜到'), 'the dashboard still says so');
    same(FILECHECK_CLEAN, filecheck_found($a), 'the renamed folder counts as a change');
    same(1, (int) $a->value("SELECT count(*) FROM logs WHERE message = '后台文件夹从 admin 改名为 k7m2xq9dw4'"));

    // The new name of the database is no change of mili/config.php to report; one by someone else still is.
    same('?r=wizard', $b->post('config.db', [], ['from' => 'wizard'])->headers['Location']);
    ok(str_contains($b->get('wizard')->body, '数据库已经是随机的名字'), 'the step is not done');
    same(FILECHECK_CLEAN, filecheck_found($a), 'the new name of the database counts as a change');
    file_put_contents("$root/k7m2xq9dw4/index.php", "\n// changed", FILE_APPEND);
    same(['k7m2xq9dw4/index.php'], filecheck_found($a)['changed']['files']);

    // A later upload brought admin/ back: it opens the admin too.
    write_file("$root/admin/index.php", (string) file_get_contents(ROOT . '/admin/index.php'));
    ok(str_contains($b->get('wizard')->body, '用它们的名字也能打开后台：admin'), 'the second admin folder is not said');

    // At the root of a domain of its own, the folder's name is not in the address.
    $b->script = '/index.php';
    ok(str_contains($b->get('wizard')->body, '直接绑定在后台文件夹上') && !str_contains($b->get('wizard')->body, 'name="folder"'), 'a bound folder can be renamed');
    same(422, $b->post('config.folder', [], ['folder' => 'another-name'])->status);
});
