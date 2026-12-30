<?php
// A small FTP server for ftp.test.php: php ftp-server.php options.json. Accounts and files are those of the options:
//   dir: its folder; port; user, password; tls: off, on, control (the login only), front (from the start); cert: PEM file
//   login: folder the login leads to; full: bytes the disk takes; cut: breaks the connection once after so many bytes;
//   readonly; nosize: does not know SIZE; epsv: only EPSV; slow: microseconds between two reads; say: more words for 530
// It writes what it was told to dir.log, one connection after another.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);

$o = json_decode((string) file_get_contents($argv[1]), true) + ['tls' => 'off', 'login' => '', 'full' => PHP_INT_MAX, 'cut' => 0, 'readonly' => false, 'nosize' => false, 'epsv' => false, 'slow' => 0, 'say' => ''];
$context = stream_context_create(['ssl' => ['local_cert' => $o['cert'] ?? '', 'verify_peer' => false]]);
$server = stream_socket_server("tcp://127.0.0.1:{$o['port']}", $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context) ?: exit($error);
touch("{$o['dir']}.ready");
$log = fn (string $line) => file_put_contents("{$o['dir']}.log", "$line\n", FILE_APPEND);
$encrypt = fn ($s) => @stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_SERVER | STREAM_CRYPTO_METHOD_TLSv1_3_SERVER) === true;

while (true) {
    $s = @stream_socket_accept($server, 3600);
    if (!$s) continue;
    stream_set_timeout($s, 20);
    $log('-- connection');
    if ($o['tls'] === 'front' && !$encrypt($s)) continue;
    $say = function (string $line) use ($s): void {
        @fwrite($s, "$line\r\n");
    };
    $say("220-Welcome\r\n  220 is not the end yet\r\n220 ready");
    [$user, $in, $folder, $data, $private] = ['', false, "/{$o['login']}", null, false];
    while (($line = fgets($s)) !== false) {
        [$command, $arg] = explode(' ', rtrim($line, "\r\n"), 2) + [1 => ''];
        $log(($private ? '* ' : '') . "$command $arg");
        $path = $o['dir'] . rtrim(str_starts_with($arg, '/') ? $arg : rtrim($folder, '/') . "/$arg", '/');
        if ($command === 'AUTH') {
            if ($o['tls'] === 'off') $say('500 AUTH not understood');
            else {
                $say('234 go on');
                if (!$encrypt($s)) break;
            }
        } elseif ($command === 'USER') {
            $user = $arg;
            $say('331 password please');
        } elseif ($command === 'PASS') {
            $in = $user === $o['user'] && $arg === $o['password'];
            $say($in ? '230 welcome' : "530 Login incorrect{$o['say']}");
        } elseif ($command === 'QUIT') {
            $say('221 bye');
            break;
        } elseif (!$in) $say('530 not logged in');
        elseif (in_array($command, ['TYPE', 'PBSZ'], true)) $say('200 ok');
        elseif ($command === 'PROT') {
            $private = $arg === 'P' && $o['tls'] !== 'control';
            $say($arg === 'P' && !$private ? '536 not here' : '200 ok');
        } elseif ($command === 'CWD') {
            if (!is_dir($path)) $say("550 $arg: No such file or directory");
            else {
                $folder = substr($path, strlen($o['dir']));
                $say("250-CWD done\r\n250 in $folder");
            }
        } elseif ($command === 'SIZE' && !$o['nosize']) {
            clearstatcache();
            $say(is_file($path) ? '213 ' . filesize($path) : '550 no such file');
        } elseif ($command === 'DELE') $say(is_file($path) && !$o['readonly'] && unlink($path) ? '250 deleted' : '550 not deleted');
        elseif ($command === 'EPSV' || $command === 'PASV' && !$o['epsv']) {
            $data = stream_socket_server('tcp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
            $port = (int) substr((string) strrchr(stream_socket_get_name($data, false), ':'), 1);
            // The address is that of a router, as many hosts give it: nobody may go there.
            $say($command === 'EPSV' ? "229 Entering Extended Passive Mode (|||$port|)" : '227 Entering Passive Mode (10,255,255,1,' . intdiv($port, 256) . ',' . $port % 256 . ').');
        } elseif ($command === 'STOR' || $command === 'APPE') {
            if ($o['readonly']) {
                $say('553 Permission denied');
                continue;
            }
            $say('150 send it');
            $d = stream_socket_accept($data, 10);
            stream_set_timeout($d, 20);
            if ($private && !$encrypt($d)) {
                $say('425 no encryption');
                continue;
            }
            $file = fopen($path, $command === 'STOR' ? 'wb' : 'ab');
            $has = $command === 'STOR' ? 0 : filesize($path);
            $why = '';
            while (!feof($d) && $why === '') {
                $part = (string) fread($d, 65536);
                if ($o['slow']) usleep($o['slow']);
                if ($has + strlen($part) > $o['full']) $why = '552 disk full';
                elseif ($o['cut'] && $has + strlen($part) > $o['cut']) $why = 'cut';
                else $has += fwrite($file, $part);
            }
            fclose($file);
            fclose($d);
            if ($why === 'cut') {
                $o['cut'] = 0;
                $log('-- cut');
                break;
            }
            $say($why ?: '226 there it is');
        } else $say('502 not here');
    }
    @fclose($s);
}
