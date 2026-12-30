<?php
// 安全向导 (?r=wizard): what to set before the admin is used in earnest: a password of one's own, another name for the
// admin's folder and for the database, and the rest one after another. do_login opens it for an account that still has
// the initial password, each time, and once for an administrator; every step can wait (稍后再说), and 配置 › 安全配置 opens
// it again. A role without 配置 sees the step 修改密码 only.
declare(strict_types=1);

// Names for the admin's folder that anyone looking for a sign-in page tries first.
const WEAK_FOLDERS = ['admin', 'admins', 'admin1', 'admin123', 'admin888', 'administrator', 'manage', 'manager', 'management', 'backend',
    'backstage', 'console', 'dashboard', 'login', 'system', 'root', 'user', 'users', 'houtai', 'guanli', 'guanliyuan', 'wp-admin', 'milicms',
    'mili-admin', 'cms-admin', 'site-admin', 'webadmin', 'test', 'demo', 'index', 'home'];
const FOLDER_NAME = '/^[a-z0-9][a-z0-9-]{3,39}\z/';

/** Whether signing in opens the wizard instead of the dashboard. */
function wizard_due(Admin $a): bool
{
    return $a->user['must_change_password'] || $a->may('config') && $a->state('wizard') === '';
}

/** $errors: password, folder. $form: what was typed, username and folder. */
function page_wizard(Admin $a, Request $req, array $errors = [], array $form = []): Response
{
    $all = $a->may('config');
    // Once by itself: whoever can download the database needs no password.
    if ($all && exposure_checkable() && $a->state('exposure_check') === '') exposure_save($a, $req);
    $folder = $all ? admin_folder($a) : '';
    if ($folder !== '' && ($old = $a->state('old_folder')) !== '') { // left empty by move_admin(); any other is not deleted
        @rmdir(dirname($a->paths['db'], 3) . "/$old");
        $a->setState('old_folder', '');
    }
    $others = $folder === '' ? [] : other_admin_folders($a, $folder);
    $rows = $all && exposure_checkable() ? (json_decode($a->state('exposure_check') ?: 'null', true)['rows'] ?? []) : [];
    $mail = $a->config('mail');
    $done = ['password' => !$a->user['must_change_password']];
    if ($all) {
        if ($folder !== '') $done['folder'] = !in_array(strtolower($folder), WEAK_FOLDERS, true) && !$others;
        $done['db'] = basename($a->paths['db']) !== 'site.sqlite';
        if (exposure_checkable()) $done['files'] = !array_intersect(['exposed', 'blocked'], array_column($rows, 1));
    }
    return $a->view('wizard', [
        'errors' => $errors,
        'username' => $form['username'] ?? $a->user['username'],
        'folder_new' => $form['folder'] ?? random_folder(),
        'all' => $all,
        'done' => $done,
        'left' => count(array_filter($done, fn ($ok) => !$ok)),
        'default_password' => $default = default_password($a->user),
        'ask_current' => !$default,
        'rename_user' => $a->may('users'),
        'pw' => password_policy($a),
        'folder' => $folder,
        'folder_others' => $others,
        'address' => admin_address($req),
        'exposed' => array_column(array_filter($rows, fn ($r) => $r[1] === 'exposed'), 0),
        'unknown' => array_column(array_filter($rows, fn ($r) => $r[1] === 'unknown'), 0),
        'blocked' => in_array('blocked', array_column($rows, 1), true),
        'local' => PHP_SAPI === 'cli-server',
        'https' => $req->https,
        'my_ip' => $req->ip,
        'ip_list' => ($a->config['allowed_ips'] ?? []) || $a->config('security')['allow_ips'] !== '',
        'login_mail' => $mail['on_login'] && $mail['host'] !== '' && $mail['to'] !== '',
    ], $errors ? 422 : 200);
}

/** 稍后再说, or 完成: on to the dashboard. The account that keeps the initial password is asked again at its next sign-in. */
function do_wizard(Admin $a, Request $req): Response
{
    if ($a->may('config') && $a->state('wizard') === '') $a->setState('wizard', $a->time());
    return Response::redirect('?r=home');
}

/** Where a form of the wizard that another page has too goes back to. */
function wizard_back(Request $req, string $else = '?r=home'): string
{
    return $req->input('from') === 'wizard' ? '?r=wizard' : $else;
}

/** The address of the admin as the browser asked for it, '' when its Host is no plain name. */
function admin_address(Request $req): string
{
    if (!preg_match('/^[\w.-]+(:\d{1,5})?\z/', $req->host)) return '';
    return ($req->https ? 'https' : 'http') . "://$req->host" . rtrim(str_replace('\\', '/', dirname($req->script)), '/') . '/';
}

/**
 * The name of the admin's folder beside mili/, as the disk spells it. '' when the address does not show it: a domain
 * bound to the folder itself, which can only be renamed together with that binding.
 */
function admin_folder(Admin $a): string
{
    $name = basename(str_replace('\\', '/', dirname($a->req->script)));
    $root = dirname($a->paths['db'], 3);
    if ($name === '' || $name === '.' || !is_file("$root/$name/index.php")) return '';
    $same = array_values(array_filter(scandir($root) ?: [], fn ($n) => strcasecmp($n, $name) === 0));
    return in_array($name, $same, true) ? $name : ($same[0] ?? '');
}

/** Other folders beside mili/ that open the admin too, such as the admin/ of a later upload. */
function other_admin_folders(Admin $a, string $folder): array
{
    $root = dirname($a->paths['db'], 3);
    $out = [];
    foreach (scandir($root) ?: [] as $n) {
        if ($n[0] === '.' || strcasecmp($n, $folder) === 0 || in_array(strtolower($n), RESERVED_FOLDERS, true)) continue;
        if (is_dir("$root/$n") && is_file("$root/$n/index.php") && str_contains((string) @file_get_contents("$root/$n/index.php", false, null, 0, 8192), '/front.php')) $out[] = $n;
    }
    return $out;
}

/** A letter, then 9 letters and digits without look-alikes: about 48 bits. */
function random_folder(): string
{
    $letters = 'abcdefghijkmnpqrstuvwxyz';
    $name = $letters[random_int(0, strlen($letters) - 1)];
    $chars = $letters . '23456789';
    while (strlen($name) < 10) $name .= $chars[random_int(0, strlen($chars) - 1)];
    return $name;
}

/** Why the admin's folder cannot get the name $new, or null. The other way round, columns.php refuses its name to a column. */
function folder_problem(Admin $a, string $old, string $new): ?string
{
    $root = dirname($a->paths['db'], 3);
    return match (true) {
        !preg_match(FOLDER_NAME, $new) => '文件夹名要 4 到 40 个字，只能用小写字母、数字和 -，不能用 - 开头。',
        $new === strtolower($old) => '这就是现在的名字，请换一个。',
        in_array($new, WEAK_FOLDERS, true) => '这个名字太容易猜到，请换一个。',
        in_array($new, RESERVED_SLUGS, true), file_exists("$root/$new"), file_exists("{$a->paths['out']}/$new"),
        (bool) $a->value('SELECT 1 FROM columns WHERE slug = ?', [$new]), (bool) $a->value('SELECT 1 FROM languages WHERE code = ?', [$new])
            => "网站已经在用 /$new/ 这个地址，请换一个。",
        default => null,
    };
}

/**
 * Moves the admin's folder by copying it, where renaming fails: on a Windows host with FastCGI (IIS) PHP keeps the
 * index.php it is running open, and Windows then renames no folder above it, though it deletes the file. False when
 * the old address still works, and then nothing has changed.
 */
function move_admin(string $old, string $new): bool
{
    try {
        copy_tree($old, $new);
        $ok = is_file("$new/index.php") && hash_file('sha256', "$old/index.php") === hash_file('sha256', "$new/index.php") && @unlink("$old/index.php");
    } catch (Throwable) {
        $ok = false;
    }
    // What cannot be deleted yet is not worth a line in the log: index.php is there until this request ends, and with it
    // the old folder, empty but for that; page_wizard() deletes it.
    set_error_handler(fn () => true);
    try {
        remove_tree($ok ? $old : $new);
    } catch (Throwable) {
    } finally {
        restore_error_handler();
    }
    return $ok;
}

/**
 * 后台目录改名: renames the admin's folder, which is its address, and goes on at the new one. The session's cookie is for
 * every path, so the sign-in stays. The rewrite rules, router.php and the debugger find the folder by its index.php.
 */
function do_config_folder(Admin $a, Request $req): Response
{
    $old = admin_folder($a);
    $new = strtolower(js_trim($req->input('folder')));
    $error = $old === '' ? '后台的域名直接绑定在后台文件夹上，不能在这里改名。' : folder_problem($a, $old, $new);
    $root = dirname($a->paths['db'], 3);
    if ($error === null) {
        @chdir($root); // Windows renames no folder a program is in, and PHP is in the one of index.php
        $ok = move_dir("$root/$old", "$root/$new", 1) || move_admin("$root/$old", "$root/$new");
        if (!$ok) $error = '主机没有让程序改这个文件夹的名字，什么都没有改。可以用 FTP 或主机的文件管理把它改名，效果一样；在自己电脑上，先关掉打开着这个文件夹的窗口再试。';
    }
    if ($error !== null) return page_wizard($a, $req, ['folder' => $error], ['folder' => $new]);
    clearstatcache();
    if (is_dir("$root/$old")) $a->setState('old_folder', $old);
    filecheck_moved($a, $old, $new);
    $address = admin_address(new Request(host: $req->host, https: $req->https, script: preg_replace('~[^/]+(?=/[^/]*\z)~', $new, $req->script)));
    $a->log('config', "后台文件夹从 $old 改名为 $new");
    $a->flash('ok', "后台文件夹已经改名，旧地址打不开了。请马上收藏新地址：$address");
    return Response::redirect("../$new/?r=wizard");
}
