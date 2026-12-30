<?php
// FTP 上传 (ftp.php, admin/ftp.php) against a small server of its own (ftp-server.php). Uses packed_browser() of packages.test.php.
declare(strict_types=1);

/** A server for as long as the object lives, with the folder $dir and account web / geheim. */
final class FtpHost
{
    public string $dir;
    public int $port;
    private $process;

    public function __construct(public array $options = [])
    {
        $this->dir = scratch('ftp-host');
        $this->port = random_int(20000, 40000);
        $this->start();
    }

    /** Starts it, again with other options on the same port. */
    public function start(array $options = []): void
    {
        $this->stop();
        write_file("$this->dir.json", json_encode($options + $this->options + ['dir' => $this->dir, 'port' => $this->port, 'user' => 'web', 'password' => 'geheim'], JSON_INVALID_UTF8_IGNORE));
        $this->process = proc_open([PHP_BINARY, __DIR__ . '/ftp-server.php', "$this->dir.json"], [['pipe', 'r'], ['file', "$this->dir.out", 'a'], ['file', "$this->dir.out", 'a']], $pipes);
        for ($i = 0; !is_file("$this->dir.ready"); $i++) {
            if ($i > 500) throw new RuntimeException('The FTP server did not start: ' . file_get_contents("$this->dir.out"));
            usleep(20000);
            clearstatcache();
        }
        file_put_contents("$this->dir.log", '');
    }

    public function stop(): void
    {
        if (!$this->process) return;
        proc_terminate($this->process);
        proc_close($this->process);
        $this->process = null;
        @unlink("$this->dir.ready");
    }

    public function __destruct()
    {
        $this->stop();
    }

    /** What it was told since it started. */
    public function log(): string
    {
        return (string) file_get_contents("$this->dir.log");
    }

    public function files(): array
    {
        return array_values(list_files($this->dir));
    }

    /** How ftp_learn() is asked. */
    public function to(array $other = []): array
    {
        return $other + ['host' => '127.0.0.1', 'port' => $this->port, 'user' => 'web', 'password' => 'geheim', 'folder' => '', 'secure' => 'auto'];
    }

    public function open(array $found, float $seconds = INF): Ftp
    {
        $ftp = new Ftp('127.0.0.1', $this->port, $found['clear']);
        $ftp->dial($found['cert']);
        $ftp->login('web', 'geheim');
        $ftp->enter($found['folder']);
        return $ftp;
    }
}

/** What backup.send answers to the page of $b. */
function ftp_send(Browser $b, array $fields): array
{
    $res = $b->post('backup.send', [], $fields);
    return json_decode($res->work ? ($res->work)() : $res->body, true);
}

/** A new certificate signed by nobody, as most hosts have, in a PEM file. */
function ftp_certificate(string $name): string
{
    $conf = scratch('ftp-cert') . '/openssl.cnf';
    write_file($conf, "[req]\ndistinguished_name = dn\n[dn]\n");
    $with = ['config' => $conf, 'private_key_bits' => 2048, 'digest_alg' => 'sha256'];
    $key = openssl_pkey_new($with);
    $cert = openssl_csr_sign(openssl_csr_new(['commonName' => $name], $key, $with), null, $key, 30, $with, random_int(1, 1 << 30));
    openssl_x509_export($cert, $pem);
    openssl_pkey_export($key, $secret, null, $with);
    write_file(dirname($conf) . '/server.pem', $pem . $secret);
    return dirname($conf) . '/server.pem';
}

test('FTP: finds the folder of the site, sends a file in pieces and goes on where a connection broke, at the address it signed in to', function () {
    $host = new FtpHost();
    mkdir("$host->dir/wwwroot");
    mkdir("$host->dir/logs");
    $found = ftp_learn($host->to());
    same(['cert' => '', 'clear' => false, 'folder' => 'wwwroot'], $found);
    same([], $host->files(), 'the small file it tried with is still there');
    ok(!str_contains($host->log(), 'EPSV'), 'PASV gave the port');

    $data = random_bytes(3_000_000);
    write_file($file = scratch('ftp-file') . '/a.bin', $data);
    $in = fopen($file, 'rb');
    same(3_000_000, $host->open($found)->put($in, 'whole.zip'));
    same($data, file_get_contents("$host->dir/wwwroot/whole.zip"));

    // Slowly, a moment at a time.
    $host->start(['slow' => 4000]);
    [$at, $times] = [0, 0];
    while ($at < 3_000_000 && $times++ < 100) {
        $ftp = null; // this server has one visitor at a time
        $ftp = $host->open($found);
        same($at, $ftp->size('slow.zip'));
        fseek($in, $at);
        $at += $ftp->put($in, 'slow.zip', $at, 0.1);
    }
    ok($times > 1, 'it went in one piece');
    same(sha1($data), sha1((string) file_get_contents("$host->dir/wwwroot/slow.zip")));
    $ftp = null;

    // The connection breaks, once.
    $host->start(['cut' => 1_000_000]);
    rewind($in);
    try {
        $host->open($found)->put($in, 'cut.zip');
        ok(false, 'nobody noticed that it broke');
    } catch (FtpError $e) {
        ok($e->passing(), $e->getMessage());
    }
    $ftp = $host->open($found);
    $at = $ftp->size('cut.zip');
    ok($at > 0 && $at < 3_000_000, "$at there");
    fseek($in, $at);
    $ftp->put($in, 'cut.zip', $at);
    same(sha1($data), sha1((string) file_get_contents("$host->dir/wwwroot/cut.zip")));
    same([true, 0, true], [$ftp->delete('cut.zip'), $ftp->size('cut.zip'), $ftp->delete('cut.zip')]);

    // A login that leads into the site already, a server that knows only EPSV, one that does not know SIZE, a folder of one's own.
    write_file("$host->dir/wwwroot/index.html", 'site');
    mkdir("$host->dir/wwwroot/web");
    $host->start(['login' => 'wwwroot', 'epsv' => true]);
    same('', ftp_learn($host->to())['folder']);
    $host->start(['nosize' => true]);
    same('wwwroot', ftp_learn($host->to())['folder']);
    same(null, $host->open($found)->size('index.html'));
    same('/wwwroot/web', ftp_learn($host->to(['folder' => '/wwwroot/web']))['folder']);
    same(['wwwroot/index.html', 'wwwroot/slow.zip', 'wwwroot/whole.zip'], $host->files());
});

test('FTP: encrypted where the server can, and from then on with nobody else: the password goes neither to another certificate nor unencrypted', function () {
    $host = new FtpHost(['tls' => 'on', 'cert' => ftp_certificate('ftp.example.com')]);
    $found = ftp_learn($host->to());
    ok(preg_match('/^[0-9a-f]{64}\z/', $found['cert']) === 1 && !$found['clear'], json_encode($found));
    $said = $host->log();
    ok(strpos($said, 'AUTH TLS') < strpos($said, 'USER web') && str_contains($said, '* STOR milicms-test-'), $said);
    $data = random_bytes(700_000);
    fwrite($in = fopen('php://temp', 'w+b'), $data);
    rewind($in);
    same(700_000, $host->open($found)->put($in, 'a.zip'));
    same($data, file_get_contents("$host->dir/a.zip"));

    // Someone in between with a certificate of the same name, or who says that there is no encryption.
    foreach ([['cert' => ftp_certificate('ftp.example.com')], ['tls' => 'off']] as $other) {
        $host->start($other);
        throws(fn () => $host->open($found), '/证书和保存时不一样|主机没有接受/u');
        ok(!str_contains($host->log(), 'USER') && !str_contains($host->log(), 'geheim'), $host->log());
    }
    // What the owner wants: always, or never.
    throws(fn () => ftp_learn($host->to(['secure' => 'must'])), '/主机不能加密连接/u');
    ok(!str_contains($host->log(), 'geheim'), 'the password went unencrypted');
    $host->start();
    same('', ftp_learn($host->to(['secure' => 'off']))['cert']);
    ok(!str_contains($host->log(), 'AUTH'), 'it asked for encryption');

    // The login alone, where the server cannot do more; not when it has to be encrypted.
    $host->start(['tls' => 'control']);
    $found = ftp_learn($host->to());
    same([true, 64], [$found['clear'], strlen($found['cert'])]);
    rewind($in);
    same(700_000, $host->open($found)->put($in, 'b.zip'));
    throws(fn () => ftp_learn($host->to(['secure' => 'must'])), '/536 not here/');
});

test('FTP: what goes wrong is said in words, and nothing is left on the host', function () {
    $host = new FtpHost();
    $why = function (array $to, array $options = []) use ($host): string {
        $host->start($options);
        try {
            ftp_learn($host->to($to));
        } catch (FtpError $e) {
            return $e->getMessage();
        }
        return '';
    };
    same('登录不了：账号或密码不对，或者主机不让这样登录。主机说：530 Login incorrect', $why(['password' => 'x']));
    same('主机上没有这个文件夹，或者这个账号进不去。主机说：550 nowhere: No such file or directory', $why(['folder' => 'nowhere']));
    same('主机不让写文件：账号没有写入权限，或者文件夹不对。主机说：553 Permission denied', $why([], ['readonly' => true]));
    same('主机的空间不够了。主机说：552 disk full', $why([], ['full' => 5]));
    ok(str_starts_with($why(['user' => "web\r\nDELE index.html"]), '账号、密码和文件夹里不能换行。'), 'a line of its own');
    same([], $host->files());
    // Old hosts answer in GBK; a control character is no part of a page.
    same('登录失败 [31m', ftp_words(mb_convert_encoding('登录失败', 'GB18030', 'UTF-8') . "\x1b[31m\r\n"));
    same(200, mb_strlen(ftp_words(str_repeat('很长', 300))));
    // Another kind of server, and none.
    $web = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr((string) strrchr(stream_socket_get_name($web, false), ':'), 1);
    fclose($web);
    throws(fn () => ftp_learn($host->to(['port' => $port])), "/^连不上 127\\.0\\.0\\.1:$port/u");
});

test('备份 › FTP 上传: an account is kept with its password sealed, the site goes to the host as the package has it, and the zip is deleted there', function () {
    $b = packed_browser('ftp-upload');
    $a = $b->admin;
    $host = new FtpHost(['tls' => 'on', 'cert' => ftp_certificate('ftp.example.com')]);
    mkdir("$host->dir/htdocs");
    $save = ['host' => "ftp://127.0.0.1:$host->port/htdocs/", 'port' => '21', 'user' => 'web', 'password' => 'geheim', 'secure' => 'auto'];
    $res = $b->post('backup.ftp', [], $save);
    same([303, '?r=backup#ftp'], [$res->status, $res->headers['Location']]);
    $page = $b->get('backup')->body;
    ok(str_contains($page, 'FTP 账号已经保存，连接成功：127.0.0.1，可以上传了。') && str_contains($page, '<code>/htdocs</code>'), 'not saved');
    $id = array_key_first(ftp_accounts($a));
    foreach ([$page, $b->get('backup', ['ftp' => $id])->body, $a->state('ftp'), implode(' ', array_column($a->all('SELECT message FROM logs'), 'message'))] as $where) ok(!str_contains($where, 'geheim'), 'the password can be read');
    same('geheim', open_secret($a, ftp_accounts($a)[$id]['password'], FTP_KEY));

    foreach (['site' => 'mili/config.php', 'html' => 'index.html'] as $kind => $has) {
        $r = ftp_send($b, ['do' => 'start', 'id' => $id, 'kind' => $kind]);
        same(['at', 'size'], array_keys($r), json_encode($r, JSON_UNESCAPED_UNICODE));
        ok(str_contains($b->get('backup')->body, '还没有传完'), 'the page does not say that it is not finished');
        $size = $r['size'];
        for ($i = 0; $i < 50 && empty($r['done']) && empty($r['error']); $i++) $r = ftp_send($b, ['do' => 'send']);
        same(['at' => $size, 'size' => $size, 'done' => true], $r);
        [$zip] = ftp_accounts($a)[$id]['sent'];
        same([$kind, $size, true], [$zip['kind'], $zip['size'], $zip['done']]);
        ok(preg_match("/^milicms-$kind-\\d{8}-\\d{6}-[0-9a-f]{8}\\.zip\\z/", $zip['name']) === 1, $zip['name']);
        $z = new ZipArchive();
        same(true, $z->open("$host->dir/htdocs/{$zip['name']}", ZipArchive::CHECKCONS));
        ok($z->getFromName($has) !== false, "no $has");
        if ($kind === 'site') {
            // The accounts of the hosts stay here.
            write_file($db = scratch('ftp-db') . '/site.sqlite', $z->getFromName('mili/data/' . basename($a->paths['db'])));
            $copy = new PDO("sqlite:$db");
            same(0, (int) $copy->query("SELECT count(*) FROM state WHERE key LIKE 'ftp%'")->fetchColumn());
            $copy = null;
        }
        $z->close();
        same([], glob("$b->root/mili/data/tmp-*"), 'the package stays here');
        ok(str_contains($b->get('backup')->body, $zip['name']), 'the page does not name the zip');
        same(303, $b->post('backup.ftp.clean', [], ['id' => $id, 'name' => $zip['name']])->status);
        same([[], []], [$host->files(), ftp_accounts($a)[$id]['sent']]);
    }
    ok($a->value("SELECT count(*) FROM logs WHERE message LIKE '用 FTP 上传了%'") === 2, 'not in the log');

    // Changed: without the password only what does not send it elsewhere.
    foreach ([['host' => 'localhost'], ['port' => '2121'], ['user' => 'other'], ['secure' => 'off']] as $new) {
        $res = $b->post('backup.ftp', [], $new + ['id' => $id, 'host' => '127.0.0.1', 'port' => (string) $host->port, 'password' => ''] + $save);
        same(422, $res->status);
        ok(str_contains($res->body, '改了地址、端口、账号或加密，请再填一次密码。'), json_encode($new));
    }
    same('?r=backup#ftp', $b->post('backup.ftp', [], ['id' => $id, 'host' => '127.0.0.1', 'port' => (string) $host->port, 'folder' => '', 'password' => ''] + $save)->headers['Location']);
    same(['htdocs', 1], [ftp_accounts($a)[$id]['found']['folder'], count(ftp_accounts($a))]);
    same(303, $b->post('backup.ftp.delete', [], ['id' => $id])->status);
    same([], ftp_accounts($a));
});

test('备份 › FTP 上传: broken off, it goes on where it stopped; given up, nothing stays here or there; what cannot work is said', function () {
    $b = packed_browser('ftp-broken');
    $a = $b->admin;
    $host = new FtpHost();
    $save = ['host' => '127.0.0.1', 'port' => (string) $host->port, 'user' => 'web', 'password' => 'geheim', 'folder' => '', 'secure' => 'auto'];
    // Kept, though it does not work yet: the form shows it again.
    $b->post('backup.ftp', [], ['password' => 'wrong'] + $save);
    $id = array_key_first(ftp_accounts($a));
    $page = $b->get('backup', ['ftp' => $id])->body;
    ok(str_contains($page, 'FTP 账号已经保存，但现在不能上传。登录不了：') && str_contains($page, '没有连上') && !str_contains($page, 'data-kind="site"'), 'no word on it');
    ok(str_contains(ftp_send($b, ['do' => 'start', 'id' => $id, 'kind' => 'site'])['error'], '还没有连接成功过'), 'it went on');
    $b->post('backup.ftp', [], ['id' => $id] + $save);
    ok(str_contains($b->get('backup')->body, 'data-kind="site"'), 'it does not work');

    $host->start(['cut' => 200_000]);
    $size = ftp_send($b, ['do' => 'start', 'id' => $id, 'kind' => 'site'])['size'];
    $r = ftp_send($b, ['do' => 'send']);
    same(true, $r['again'] ?? null, json_encode($r, JSON_UNESCAPED_UNICODE));
    $name = $host->files()[0];
    ok(filesize("$host->dir/$name") > 0, 'nothing arrived');
    $r = ftp_send($b, ['do' => 'send']);
    same(true, $r['done'] ?? null, json_encode($r, JSON_UNESCAPED_UNICODE));
    ok(str_contains($host->log(), "APPE $name"), 'it began anew');
    same($size, filesize("$host->dir/$name"));
    same(true, (new ZipArchive())->open("$host->dir/$name", ZipArchive::CHECKCONS));
    $b->post('backup.ftp.clean', [], ['id' => $id, 'name' => $name]);

    // Given up half way.
    $host->start(['cut' => 200_000]);
    ftp_send($b, ['do' => 'start', 'id' => $id, 'kind' => 'site']);
    ftp_send($b, ['do' => 'send']);
    same(1, count($host->files()));
    same(['done' => true], ftp_send($b, ['do' => 'stop']));
    same([[], [], [], ''], [$host->files(), glob("$b->root/mili/data/tmp-*"), ftp_accounts($a)[$id]['sent'], $a->state('ftp_job')]);
    same(['done' => true], ftp_send($b, ['do' => 'send']), 'there is nothing to send');
    // The server is away: told at once, before anything is packed.
    $host->stop();
    $r = ftp_send($b, ['do' => 'start', 'id' => $id, 'kind' => 'site']);
    same([true, []], [$r['again'], glob("$b->root/mili/data/tmp-*")]);
    ok(str_contains($r['error'], '连不上 127.0.0.1'), $r['error']);

    foreach (['host' => ['', 'a b', 'http://x', '-x.com', '../x'], 'port' => ['0', '65536', '22', 'x'], 'user' => ['', str_repeat('x', 201)], 'password' => ['', "a\nb"], 'secure' => ['x'], 'folder' => [str_repeat('x', 201)]] as $field => $values) {
        foreach ($values as $v) same(422, $b->post('backup.ftp', [], [$field => $v] + $save)->status, "$field = $v");
    }
    same(1, count(ftp_accounts($a)));

    // Not for other roles: the package has the database.
    $a->run("INSERT INTO roles (id, name, menus, created_at) VALUES (9, '编辑', '[\"backup\"]', 'x')");
    $a->run('UPDATE users SET role_id = 9');
    ok(!str_contains($b->get('backup')->body, 'id="ftp"'), 'the card is shown');
    foreach (['backup.ftp' => $save, 'backup.ftp.delete' => ['id' => $id], 'backup.ftp.clean' => ['id' => $id, 'name' => $name], 'backup.send' => ['do' => 'start', 'id' => $id, 'kind' => 'site']] as $r => $fields) same(403, $b->post($r, [], $fields)->status, $r);
});
