<?php
// FTP 上传 (备份 › 打包网站): the FTP accounts of hosts, and the upload of a package to one of them. The accounts are kept in the
// table state (key ftp), which no full backup and no package holds, the password sealed as the one of 邮件通知. The page
// (admin.js) asks for one bit of the upload after another: none takes long, and one that broke off goes on where it
// stopped, also after the page was closed. FTP cannot unpack: that is done in the panel of the host. Only 管理员.
declare(strict_types=1);

const FTP_MAX = 20;       // accounts
const FTP_SLICE = 8.0;    // seconds of an upload per request; on PHP's own server, which does one thing at a time, less
const FTP_SECURE = ['auto' => '能加密就加密', 'must' => '一定要加密', 'off' => '不加密'];
const FTP_KEY = 'ftp password';

/** The accounts: id => {id, host, port, user, password (sealed), folder ('' asks to find it), secure, found: what ftp_learn() found or null, sent: the zips on the host, the newest first}. */
function ftp_accounts(Admin $a): array
{
    return array_column(json_decode($a->state('ftp'), true) ?: [], null, 'id');
}

/** Changes the accounts by $change, which gets them by reference: nothing another request saved meanwhile is lost. */
function ftp_change(Admin $a, Closure $change): void
{
    $a->db->exec('BEGIN IMMEDIATE');
    try {
        $all = ftp_accounts($a);
        $change($all);
        $a->setState('ftp', json_encode(array_values($all), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $a->db->exec('COMMIT');
    } catch (Throwable $e) {
        $a->db->exec('ROLLBACK');
        throw $e;
    }
}

/** The upload that goes on or was left: {account, kind, file, name, size, at}; null for none, or when its package is gone. */
function ftp_job(Admin $a): ?array
{
    $job = json_decode($a->state('ftp_job'), true);
    return is_array($job) && is_file(ftp_job_file($a, $job)) ? $job : null;
}

function ftp_job_file(Admin $a, array $job): string
{
    return dirname($a->paths['db']) . '/' . basename($job['file']);
}

/** A message for the card, which the browser goes to after a change: the top of the page may be out of sight. */
function ftp_say(Admin $a, string $kind, string $message): void
{
    $a->session['ftp_said'] = [$kind, $message];
}

/** What the card of the page 备份 shows. $form: the input that could not be saved. */
function ftp_view(Admin $a, Request $req, ?array $form = null, array $errors = []): array
{
    $all = ftp_accounts($a);
    $edit = $all[$req->input('id') ?: $req->get('ftp')] ?? null;
    $job = ftp_job($a);
    $said = $a->session['ftp_said'] ?? null;
    if (!$req->ahead) unset($a->session['ftp_said']);
    return ['said' => $said, 'accounts' => array_map(fn ($s) => array_diff_key($s, ['password' => 1]), array_values($all)), 'edit' => $edit['id'] ?? '', 'errors' => $errors,
        'open' => !$all || $edit || $form || $req->get('ftp') === 'new' && count($all) < FTP_MAX, 'form' => $form ?? $edit ?? ['host' => '', 'port' => 21, 'user' => '', 'folder' => '', 'secure' => 'auto'], 'secure' => FTP_SECURE,
        'job' => $job ? $job + ['host' => $all[$job['account']]['host'] ?? ''] : null, 'full' => count($all) >= FTP_MAX];
}

/** The answer to who may not: these accounts and packages are for 管理员 alone. */
function ftp_refused(Admin $a): ?Response
{
    return (int) ($a->user['role_id'] ?? 0) === ADMIN_ROLE ? null : $a->error(403, '只有管理员能用 FTP 上传：包里有数据库和全部账号。');
}

/** POST backup.ftp: saves an account, new or changed, and tries it out at once. */
function do_ftp_save(Admin $a, Request $req): Response
{
    if ($no = ftp_refused($a)) return $no;
    $all = ftp_accounts($a);
    $id = $req->input('id');
    $old = $all[$id] ?? null;
    if ($id !== '' && !$old) return $a->error(404, '没有这个 FTP 账号，可能已经删除了。');
    $form = ['id' => $id, 'host' => one_line($req->input('host')), 'port' => $req->input('port') === '' ? '21' : one_line($req->input('port')), 'user' => one_line($req->input('user')),
        'folder' => str_replace('\\', '/', one_line($req->input('folder'))), 'secure' => $req->input('secure')];
    // Often the whole address is copied: ftp://host:port/folder
    if (preg_match('~^ftps?://(?:[^/@]*@)?(\[[^\]]*\]|[^/:]*)(?::(\d+))?(/.*)?\z~i', $form['host'], $m)) {
        $form['host'] = $m[1];
        if (($m[2] ?? '') !== '') $form['port'] = $m[2];
        if ($form['folder'] === '') $form['folder'] = rtrim($m[3] ?? '', '/');
    }
    $form['host'] = strtolower(trim($form['host'], '[]'));
    $password = $req->input('password');
    $errors = [];
    if (!filter_var($form['host'], FILTER_VALIDATE_IP) && !preg_match('/^(?=.{1,253}\z)[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*\z/', $form['host'])) $errors['host'] = '请填写主机商给的 FTP 地址，域名或 IP，例如 ftp.example.com。';
    if (!preg_match('/^\d{1,5}\z/', $form['port']) || $form['port'] < 1 || $form['port'] > 65535) $errors['port'] = '端口是 1 到 65535 的数字，一般是 21。';
    elseif ((int) $form['port'] === 22) $errors['port'] = '22 是 SFTP 的端口，是另一种协议，这里不能用。FTP 一般是 21。';
    if ($form['user'] === '' || mb_strlen($form['user']) > 200) $errors['user'] = '请填写 FTP 账号。';
    if (strlen($password) > 500 || preg_match('/[\r\n\0]/', $password)) $errors['password'] = '密码不能换行，最多 500 个字符。';
    elseif ($password === '' && !$old) $errors['password'] = '请填写 FTP 密码。';
    // The saved password goes only where it was typed for (do_config_mail()).
    elseif ($password === '' && array_filter(['host', 'port', 'user', 'secure'], fn ($k) => (string) $form[$k] !== (string) $old[$k])) $errors['password'] = '改了地址、端口、账号或加密，请再填一次密码。';
    if (mb_strlen($form['folder']) > 200) $errors['folder'] = '文件夹太长了。';
    if (!isset(FTP_SECURE[$form['secure']])) $errors['secure'] = '请选择加密方式。';
    if (!$old && count($all) >= FTP_MAX) $errors['host'] = '最多保存 ' . FTP_MAX . ' 个 FTP 账号，请先删掉不用的。';
    if ($errors) return page_backup($a, $req, $form, $errors);

    $account = ['id' => $id ?: bin2hex(random_bytes(6)), 'port' => (int) $form['port'], 'password' => $password !== '' ? seal_secret($a, $password, FTP_KEY) : $old['password']] + $form + ['found' => null];
    @set_time_limit(300);
    try {
        $account['found'] = ftp_learn(['password' => ftp_password($a, $account)] + $account);
        ftp_say($a, 'ok', "FTP 账号已经保存，连接成功：{$account['host']}，可以上传了。");
    } catch (FtpError | UserError $e) {
        ftp_say($a, 'error', "FTP 账号已经保存，但现在不能上传。{$e->getMessage()}");
    }
    ftp_change($a, function (array &$all) use ($account): void {
        $all[$account['id']] = ['sent' => $all[$account['id']]['sent'] ?? []] + $account;
    });
    $a->log('backup', "保存了 FTP 账号 {$account['user']}@{$account['host']}");
    return Response::redirect('?r=backup' . ($account['found'] ? '' : "&ftp={$account['id']}") . '#ftp');
}

/** Its password as it was typed. */
function ftp_password(Admin $a, array $account): string
{
    try {
        return open_secret($a, $account['password'], FTP_KEY);
    } catch (RuntimeException) {
        throw new UserError('保存的 FTP 密码打不开了（mili/config.php 里的 install_key 改过？），请点「修改」重新填写密码。');
    }
}

/** POST backup.ftp.delete: forgets an account; nothing changes on the host. */
function do_ftp_delete(Admin $a, Request $req): Response
{
    if ($no = ftp_refused($a)) return $no;
    $account = ftp_accounts($a)[$req->input('id')] ?? null;
    if (!$account) return $a->error(404, '没有这个 FTP 账号，可能已经删除了。');
    if ((ftp_job($a)['account'] ?? '') === $account['id']) ftp_end($a);
    ftp_change($a, function (array &$all) use ($account): void {
        unset($all[$account['id']]);
    });
    $a->log('backup', "删除了 FTP 账号 {$account['user']}@{$account['host']}");
    ftp_say($a, 'ok', "FTP 账号已经删除，主机上的文件没有动：{$account['host']}");
    return Response::redirect('?r=backup#ftp');
}

/** POST backup.ftp.clean: deletes a zip that was sent from the host, once it is unpacked there. */
function do_ftp_clean(Admin $a, Request $req): Response
{
    if ($no = ftp_refused($a)) return $no;
    $account = ftp_accounts($a)[$req->input('id')] ?? null;
    $zip = array_column($account['sent'] ?? [], null, 'name')[$req->input('name')] ?? null;
    if (!$zip) return $a->error(404, '没有这个文件的记录，可能已经删除了。');
    try {
        if (!ftp_open($a, $account)->delete($zip['name'])) throw new UserError('主机不让删除。请在主机面板的文件管理里删掉它。');
        ftp_note($a, $account['id'], $zip['name'], null);
        $a->log('backup', "删除了主机上的 zip：{$account['host']}，{$zip['name']}");
        ftp_say($a, 'ok', "主机上的 zip 已经删除：{$zip['name']}");
    } catch (FtpError | UserError $e) {
        ftp_say($a, 'error', "主机上的 zip 没有删掉。{$e->getMessage()}");
    }
    return Response::redirect('?r=backup#ftp');
}

/** Signs in to an account that worked when it was saved, in the folder it sends to. */
function ftp_open(Admin $a, array $account): Ftp
{
    $found = $account['found'] ?? throw new UserError('这个 FTP 账号还没有连接成功过。请点「修改」，再保存一次。');
    $password = ftp_password($a, $account);
    $ftp = new Ftp($account['host'], (int) $account['port'], $found['clear']);
    $ftp->dial($found['cert']);
    $ftp->login($account['user'], $password);
    $ftp->enter($found['folder']);
    return $ftp;
}

/** Notes a zip on the host of an account, {name, kind, size, time, done}; null: it is gone. */
function ftp_note(Admin $a, string $id, string $name, ?array $zip): void
{
    ftp_change($a, function (array &$all) use ($id, $name, $zip): void {
        if (!isset($all[$id])) return;
        $rest = array_values(array_filter($all[$id]['sent'], fn ($z) => $z['name'] !== $name));
        $all[$id]['sent'] = $zip ? [['name' => $name] + $zip, ...$rest] : $rest;
    });
}

/** Ends the upload here: its package and the note of it go. */
function ftp_end(Admin $a): void
{
    if ($job = ftp_job($a)) @unlink(ftp_job_file($a, $job));
    $a->setState('ftp_job', '');
}

/**
 * POST backup.send (admin.js), answers in JSON. do=start packs the site (kind) for an account; do=send sends the next bit
 * and says how much is there (at, size) or done; do=stop gives it up and deletes what went to the host. error: why it
 * does not go on; again: it may a moment later.
 */
function do_ftp_send(Admin $a, Request $req): Response
{
    if ($no = ftp_refused($a)) return $no;
    $do = $req->input('do');
    $step = match ($do) {
        'start' => fn () => ftp_start($a, $req->input('id'), $req->input('kind')),
        'send' => fn () => ftp_send_on($a),
        'stop' => fn () => ftp_stop($a),
        default => null,
    };
    if (!$step) return $a->error(404, '没有这个页面。');
    $res = Response::json([]);
    // Other pages can be opened meanwhile (Response::$work).
    $res->work = function () use ($a, $step): string {
        @set_time_limit(600);
        ignore_user_abort(true);
        $say = Translator::for($a->uiLang());
        try {
            $answer = $step();
        } catch (FtpError | UserError $e) {
            $answer = ['error' => $say->message($e->getMessage()), 'again' => $e instanceof FtpError && $e->passing()];
        } catch (Throwable $e) {
            $a->logError($e);
            $answer = ['error' => $say->message('出错了，上传停下了。详细信息写在 mili/data/logs/admin-errors.log 里。'), 'again' => false];
        }
        return Response::json($answer)->body;
    };
    return $res;
}

function ftp_start(Admin $a, string $id, string $kind): array
{
    $account = ftp_accounts($a)[$id] ?? throw new UserError('没有这个 FTP 账号，可能已经删除了。');
    if (!in_array($kind, ['site', 'html'], true)) throw new UserError('没有这种打包。');
    if (!class_exists(ZipArchive::class)) throw new UserError('服务器的 PHP 没有 zip 扩展，不能打包。');
    ftp_open($a, $account); // before the packing, which takes a while
    ftp_end($a); // one left before
    $file = tmp_file($a, 'zip');
    try {
        $kind === 'site' ? pack_site($a, $file) : pack_html($a, $file);
    } catch (Throwable $e) {
        @unlink($file);
        throw $e;
    }
    $job = ['account' => $id, 'kind' => $kind, 'file' => basename($file), 'name' => package_name($kind), 'size' => filesize($file), 'at' => 0];
    $a->setState('ftp_job', json_encode($job));
    return ['at' => 0, 'size' => $job['size']];
}

function ftp_send_on(Admin $a): array
{
    $job = ftp_job($a);
    if (!$job) return ['done' => true]; // sent by the request that was on its way when the page was left; or gone: the page says what is there
    $account = ftp_accounts($a)[$job['account']] ?? throw new UserError('没有这个 FTP 账号，可能已经删除了。');
    $file = ftp_job_file($a, $job);
    touch($file); // tmp_file() deletes old ones
    $in = fopen($file, 'rb');
    // A request the host cut off may still be sending: two at a time would spoil the file.
    if (!$in || !flock($in, LOCK_EX | LOCK_NB)) throw new FtpError('上一段还没有传完。', FtpError::BROKEN);
    try {
        $ftp = ftp_open($a, $account);
        [$name, $size, $zip] = [$job['name'], $job['size'], ['kind' => $job['kind'], 'size' => $job['size'], 'time' => $a->time(), 'done' => false]];
        if ($job['at'] === 0) ftp_note($a, $account['id'], $name, $zip);
        $at = $ftp->size($name) ?? $job['at']; // the server knows best how much of the last bit arrived
        if ($at > $size) $at = 0;
        if ($at < $size) {
            fseek($in, $at);
            $at += $ftp->put($in, $name, $at, $a->local ? FTP_SLICE / 3 : FTP_SLICE);
        }
        $a->setState('ftp_job', json_encode(['at' => $at] + $job));
        if ($at < $size) return ['at' => $at, 'size' => $size];
        if (($ftp->size($name) ?? $size) !== $size) throw new FtpError('传过去的文件大小不对。', FtpError::BROKEN);
        ftp_note($a, $account['id'], $name, ['done' => true] + $zip);
    } finally {
        flock($in, LOCK_UN);
        fclose($in);
    }
    ftp_end($a);
    $a->log('backup', ($job['kind'] === 'site' ? '用 FTP 上传了整个网站到 ' : '用 FTP 上传了 HTML 目录到 ') . $account['host']);
    return ['at' => $size, 'size' => $size, 'done' => true];
}

function ftp_stop(Admin $a): array
{
    $job = ftp_job($a);
    ftp_end($a);
    $account = ftp_accounts($a)[$job['account'] ?? ''] ?? null;
    if ($job && $account && in_array($job['name'], array_column($account['sent'], 'name'), true)) {
        try {
            if (ftp_open($a, $account)->delete($job['name'])) ftp_note($a, $account['id'], $job['name'], null);
        } catch (FtpError | UserError) {
            // It stays in the list of the account, with a button to delete it.
        }
    }
    return ['done' => true];
}
