<?php
// A small FTP client for 备份 › FTP 上传, on PHP's own sockets as mail.php: the PHP of the debugger, and that of many hosts,
// has no ftp extension. It encrypts when the server can (AUTH TLS; from the start on port 990), only connects outwards
// (passive), and sends a file bit by bit, so that no request takes long and a broken upload goes on where it stopped.
declare(strict_types=1);

const FTP_WAIT = 15; // seconds for a connection or an answer
const FTP_WEB_ROOTS = ['wwwroot', 'public_html', 'htdocs', 'httpdocs', 'www', 'web']; // where the panels of hosts keep the site

/** What went wrong, for the owner. Its code: one of these, or that of the server's answer. */
final class FtpError extends RuntimeException
{
    public const BROKEN = 0;  // the connection failed: it may work the next time
    public const REFUSED = 1; // it is not to go on: the certificate is not the one it should be, for example
    public const NO_TLS = 2;  // the encryption did not come about

    /** Whether to try again in a moment. */
    public function passing(): bool
    {
        return in_array($this->getCode(), [self::BROKEN, self::NO_TLS, 421, 425, 426], true);
    }
}

/** A server's words for the page: one line of UTF-8 without control characters. Old hosts in China answer in GBK. */
function ftp_words(string $s): string
{
    if (!mb_check_encoding($s, 'UTF-8')) $s = (string) mb_convert_encoding($s, 'UTF-8', 'GB18030');
    return mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $s)), 0, 200);
}

final class Ftp
{
    /** What the encryption rests on: '' for none, 'ok' for a certificate this computer trusts, else the SHA-256 of the server's. */
    public string $cert = '';
    /** @var resource */
    private $s;
    private string $peer = ''; // the address it is connected to

    /** $clear: the server encrypts what is said, but not the files (ftp_learn()). */
    public function __construct(private string $host, private int $port, private bool $clear = false) {}

    public function __destruct()
    {
        if (!is_resource($this->s)) return;
        @fwrite($this->s, "QUIT\r\n"); // some hosts allow an account one connection at a time
        @fclose($this->s);
    }

    /** Connects for the first time and finds out how. $secure: auto, encrypted if the server can; must; off. */
    public function meet(string $secure): void
    {
        if ($secure === 'off') {
            $this->dial('');
            return;
        }
        try {
            try {
                $this->dial('ok');
            } catch (FtpError $e) {
                if ($e->getCode() !== FtpError::REFUSED) throw $e;
                $this->dial('any'); // most hosts have no certificate for their FTP that can be checked: then it has to stay the one it is now
            }
        } catch (FtpError $e) {
            if ($e->getCode() === FtpError::BROKEN) throw $e;
            if ($secure === 'must' || $this->port === 990) throw new FtpError('主机不能加密连接。', FtpError::REFUSED);
            $this->dial('');
        }
    }

    /**
     * Connects as $trust says: as $cert was the last time, so that nobody in between can pass for the server, or say that
     * it does not encrypt; 'any': encrypted, whatever the certificate.
     */
    public function dial(string $trust): void
    {
        if (is_resource($this->s)) fclose($this->s);
        $this->s = $this->socket(str_contains($this->host, ':') ? "[$this->host]" : $this->host, $this->port);
        $this->peer = (string) preg_replace('/:\d+\z/', '', (string) stream_socket_get_name($this->s, true));
        $this->cert = '';
        if ($trust !== '' && $this->port === 990) $this->encryptLogin($trust);
        $this->say(null, 220);
        if ($trust === '' || $this->port === 990) return;
        $this->say('AUTH TLS', 234);
        $this->encryptLogin($trust);
    }

    private function encryptLogin(string $trust): void
    {
        error_clear_last();
        if (!$this->encrypt($this->s, $trust)) {
            if (!preg_match('/certificate|fingerprint/i', error_get_last()['message'] ?? '')) throw new FtpError('和主机建立加密连接失败。', FtpError::NO_TLS);
            throw new FtpError('主机的加密证书和保存时不一样，已经停下，密码没有发出去。主机商换了证书的话，点「修改」再保存一次。', FtpError::REFUSED);
        }
        $this->cert = $trust === 'any' ? $this->fingerprint() : $trust;
    }

    /** @param resource $s */
    private function encrypt($s, string $trust, bool $again = false): bool
    {
        $check = $trust === 'ok';
        $options = ['verify_peer' => $check, 'verify_peer_name' => $check, 'peer_name' => $this->host, 'capture_peer_cert' => true,
            'SNI_enabled' => filter_var($this->host, FILTER_VALIDATE_IP) === false] + ($check || $trust === 'any' ? [] : ['peer_fingerprint' => ['sha256' => $trust]]);
        foreach ($options as $k => $v) stream_context_set_option($s, 'ssl', $k, $v);
        // Many servers take a file only over the encryption of the login, taken up again ($again).
        return @stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT, $again ? $this->s : null) === true;
    }

    private function fingerprint(): string
    {
        return (string) openssl_x509_fingerprint(stream_context_get_options($this->s)['ssl']['peer_certificate'], 'sha256');
    }

    /** @return resource */
    private function socket(string $host, int $port)
    {
        $s = @stream_socket_client("tcp://$host:$port", $errno, $error, FTP_WAIT, STREAM_CLIENT_CONNECT, stream_context_create());
        if (!$s) throw new FtpError("连不上 $host:{$port}（" . ftp_words((string) $error ?: (string) (error_get_last()['message'] ?? '')) . '）。', FtpError::BROKEN);
        stream_set_timeout($s, FTP_WAIT);
        return $s;
    }

    /** Sends $line (null: only listens) and returns the answer, [code, text]. Any code will do without $ok, else one of these. */
    private function say(?string $line, int ...$ok): array
    {
        if ($line !== null) $this->tell($line);
        return $this->hear(strtok((string) $line, ' ') ?: '', ...$ok);
    }

    private function tell(string $line): void
    {
        if (preg_match('/[\r\n\0]/', $line)) throw new FtpError('账号、密码和文件夹里不能换行。', FtpError::REFUSED);
        if (!@fwrite($this->s, "$line\r\n")) throw new FtpError('和主机的连接断了。', FtpError::BROKEN);
    }

    /** The next answer, to $command. */
    private function hear(string $command, int ...$ok): array
    {
        // An answer of several lines has "-" after its code, and ends with the code and a space. Between them is any text.
        [$code, $text] = ['', ''];
        for ($i = 0; $i < 500; $i++) {
            $l = @fgets($this->s, 4096);
            if ($l === false) throw new FtpError(stream_get_meta_data($this->s)['timed_out'] ? '主机很久没有回应。' : '和主机的连接断了。', FtpError::BROKEN);
            $answer = preg_match('/^(\d{3})(-?)(.*)/s', $l, $m) === 1;
            if (!$answer && $code === '') throw new FtpError('这个端口回应的不是 FTP。FTP 一般是 21；SFTP（端口 22）是另一种，这里不能用。', FtpError::REFUSED);
            $code = $code ?: $m[1];
            $text .= $answer && $m[1] === $code ? $m[3] : $l;
            if ($answer && $m[1] === $code && $m[2] === '') break;
        }
        if ($ok && !in_array((int) $code, $ok, true)) throw new FtpError($this->why((int) $code, $command, ftp_words($text)), max(100, (int) $code));
        return [(int) $code, trim($text)];
    }

    /** What an answer means, with the server's own words. */
    private function why(int $code, string $command, string $words): string
    {
        return match (true) {
            $code === 421 => '主机暂时不接受连接，可能连接太多了，过几分钟再试。',
            in_array($code, [425, 426], true) => '传文件的连接没有接通。',
            in_array($code, [452, 552], true) => '主机的空间不够了。',
            in_array($command, ['USER', 'PASS'], true) => '登录不了：账号或密码不对，或者主机不让这样登录。',
            $command === 'CWD' => '主机上没有这个文件夹，或者这个账号进不去。',
            in_array($command, ['STOR', 'APPE'], true) => '主机不让写文件：账号没有写入权限，或者文件夹不对。',
            default => '主机没有接受。',
        } . "主机说：$code $words";
    }

    public function login(string $user, string $password): void
    {
        [$code] = $this->say("USER $user", 230, 331);
        if ($code === 331) $this->say("PASS $password", 230, 202);
        $this->say('OPTS UTF8 ON'); // for the names of folders; a server that has no other refuses it
        $this->say('TYPE I', 200);
        if ($this->cert === '') return;
        $this->say('PBSZ 0');
        $this->clear ? $this->say('PROT C') : $this->say('PROT P', 200);
    }

    public function enter(string $folder): void
    {
        if ($folder !== '') $this->say("CWD $folder", 200, 250);
    }

    /** Enters the folder of the site and returns its name: '' when the login leads there already, or nothing looks like it. */
    public function findRoot(): string
    {
        foreach (['index.html', 'index.php', '.htaccess', 'web.config'] as $f) if ($this->size($f)) return '';
        foreach (FTP_WEB_ROOTS as $folder) if ($this->say("CWD $folder")[0] === 250) return $folder;
        return '';
    }

    /** How much of a file is there: 0 for none; null when the server does not say. */
    public function size(string $name): ?int
    {
        [$code, $text] = $this->say("SIZE $name");
        if ($code === 550) return 0;
        return $code === 213 && preg_match('/^\d{1,15}\z/', $text) ? (int) $text : null;
    }

    /** Deletes a file; false when it is still there. */
    public function delete(string $name): bool
    {
        return intdiv($this->say("DELE $name")[0], 100) === 2 || $this->size($name) === 0;
    }

    /**
     * Sends the file $in, from where it is read, to $name for about $seconds; $at: how much of it is there already. Returns
     * how many bytes went.
     *
     * @param resource $in
     */
    public function put($in, string $name, int $at = 0, float $seconds = INF): int
    {
        $d = $this->dataSocket();
        [$sent, $whole] = [0, true];
        try {
            $command = $at ? 'APPE' : 'STOR';
            $tls = $this->cert !== '' && !$this->clear;
            // The certificate has to be that of the login: the same server.
            $encrypt = fn () => $this->encrypt($d, $this->fingerprint(), true) || throw new FtpError('传文件的加密连接没有接通。', FtpError::NO_TLS);
            $this->tell("$command $name");
            // Nearly all servers answer first and encrypt then; one that says nothing waits for the encryption.
            [$answers, $none] = [[$this->s], null];
            $early = $tls && !stream_select($answers, $none, $none, 2);
            if ($early) $encrypt();
            $this->hear($command, 125, 150);
            if ($tls && !$early) $encrypt();
            $until = microtime(true) + $seconds;
            while ($whole && microtime(true) < $until && ($part = (string) fread($in, 65536)) !== '') {
                for ($done = 0; $whole && $done < strlen($part); $done += (int) $n) $whole = (bool) ($n = @fwrite($d, substr($part, $done)));
                $sent += $done;
            }
            foreach ([$d, $this->s] as $s) stream_set_timeout($s, 4 * FTP_WAIT); // the rest may still be on its way over a slow line
            // What the server sent meanwhile (TLS) has to be read: closing before that would cut off what it has not read yet.
            stream_set_blocking($d, false);
            @fread($d, 8192);
            stream_set_blocking($d, true);
            if ($tls) @stream_socket_enable_crypto($d, false);
            @stream_socket_shutdown($d, STREAM_SHUT_WR);
            while (!feof($d) && @fread($d, 8192)) continue;
        } finally {
            @fclose($d);
        }
        $this->say(null, 226, 250); // or why it ended, such as a full disk
        if (!$whole) throw new FtpError('传到一半，和主机的连接断了。', FtpError::BROKEN);
        return $sent;
    }

    /**
     * Connects to where the server waits for a file. Only the port it names counts: behind a router many name an address
     * that leads nowhere, and one that is not to be trusted could name another computer.
     *
     * @return resource
     */
    private function dataSocket()
    {
        [$code, $text] = str_contains($this->peer, ':') ? [0, ''] : $this->say('PASV');
        if ($code === 227 && preg_match('/\d+,\d+,\d+,\d+,(\d{1,3}),(\d{1,3})/', $text, $m)) $port = $m[1] * 256 + $m[2];
        elseif (preg_match('/\|\|\|(\d{1,5})\|/', $this->say('EPSV', 229)[1], $m)) $port = (int) $m[1];
        else throw new FtpError('主机没有给出传文件的端口。', FtpError::REFUSED);
        try {
            return $this->socket($this->peer, $port);
        } catch (FtpError) {
            throw new FtpError("登录成功了，但传文件的端口连不上，被防火墙挡住了：$port 端口。请主机商放开 FTP 的被动端口。", FtpError::BROKEN);
        }
    }
}

/**
 * Tries all that an upload needs with a small file, which it deletes again, and returns what it learned: cert (Ftp), clear
 * (Ftp) and folder. $to: host, port, user, password, secure (Ftp::meet()) and folder, '' for the one of the site.
 */
function ftp_learn(array $to): array
{
    $encrypted = false;
    $try = function (bool $clear) use ($to, &$encrypted): array {
        $ftp = new Ftp($to['host'], $to['port'], $clear);
        $ftp->meet($to['secure']);
        $encrypted = $ftp->cert !== '';
        $ftp->login($to['user'], $to['password']);
        $folder = $to['folder'];
        $folder === '' ? $folder = $ftp->findRoot() : $ftp->enter($folder);
        $name = 'milicms-test-' . bin2hex(random_bytes(6)) . '.txt';
        try {
            foreach ([0 => 'MILICMS', 7 => " test\n"] as $at => $text) { // the second one as an upload that goes on
                fwrite($file = fopen('php://memory', 'w+b'), $text);
                rewind($file);
                $ftp->put($file, $name, $at);
            }
            if (!in_array($ftp->size($name), [13, null], true)) throw new FtpError('试传的文件到了主机上不完整。', FtpError::REFUSED);
        } finally {
            try {
                $ftp->delete($name);
            } catch (FtpError) {
            }
        }
        return ['cert' => $ftp->cert, 'clear' => $clear, 'folder' => $folder];
    };
    try {
        return $try(false);
    } catch (FtpError $e) {
        // The login went well and the file did not: some servers cannot encrypt files, or not in a way that works here.
        if (!$encrypted || $to['secure'] !== 'auto' || in_array($e->getCode(), [452, 530, 550, 552, 553], true)) throw $e;
        try {
            return $try(true);
        } catch (FtpError) {
            throw $e;
        }
    }
}
