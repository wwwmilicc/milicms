<?php
// 打包网站 (备份): the site as one zip to unpack on a host, instead of uploading file by file. 整个网站 is all it needs in the web
// root, with the admin and the database; HTML 目录 is the pages alone with the styles, scripts and pictures they show, for a host
// without PHP. Neither has what only this computer needs, or remembers. Only 管理员: the first holds the accounts.
declare(strict_types=1);

// Of mili/: the tests and the starter of the local server; mili/data is put together by package_data().
const PACKAGE_NOT = '~^(data|test)/|^config\.php|^[^/]+\.bat\z|(^|/)(\.DS_Store|Thumbs\.db|desktop\.ini)\z~i';
// Of the table state: what was going on, and what is known of the files and the server here.
const PACKAGE_FORGET = ['building', 'filecheck_base', 'exposure_check', 'old_folder', 'expired_at', 'https', 'ftp', 'ftp_job', 'cdn'];

/** The zip of 打包网站: kind=site or kind=html. */
function get_package(Admin $a, Request $req): Response
{
    if ((int) ($a->user['role_id'] ?? 0) !== ADMIN_ROLE) return $a->error(403, '只有管理员能打包网站：里面有数据库和全部账号。');
    if (!class_exists(ZipArchive::class)) return $a->error(500, '服务器的 PHP 没有 zip 扩展，不能打包。');
    $kind = $req->get('kind');
    if (!in_array($kind, ['site', 'html'], true)) return $a->error(404, '没有这种打包。');
    @set_time_limit(600);
    $file = tmp_file($a, 'zip');
    try {
        $kind === 'site' ? pack_site($a, $file) : pack_html($a, $file);
    } catch (Throwable $e) {
        @unlink($file);
        if (!$e instanceof UserError) throw $e;
        $a->flash('error', $e->getMessage());
        return Response::redirect('?r=backup');
    }
    $a->log('backup', $kind === 'site' ? '打包了整个网站' : '打包了 HTML 目录');
    return new Response(200, '', ['Content-Type' => 'application/zip', 'Content-Disposition' => 'attachment; filename="' . package_name($kind) . '"'], $file, true);
}

/** A host unpacks a package in the web root, where anyone who knows its name could take it away: no one can guess this one. */
function package_name(string $kind): string
{
    return "milicms-$kind-" . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.zip';
}

/** Writes the zip $file; $fill($add, $tree, $scratch) says what goes into it: a file, a folder, and a folder for what is made for it. */
function write_package(string $file, Closure $fill): void
{
    $scratch = "$file-parts";
    mkdir($scratch, 0700);
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CREATE | ZipArchive::EXCL) !== true) throw new RuntimeException("Cannot create $file");
    // A link may lead anywhere, such as out of the site (copy_file()).
    $add = function (string $from, string $as) use ($zip): void {
        if (is_link($from) || !is_file($from)) return;
        if (!$zip->addFile($from, $as)) throw new RuntimeException("Cannot pack $from");
        if (preg_match('/\.(webp|jpe?g|png|gif|zip|gz|woff2)\z/i', $as)) $zip->setCompressionName($as, ZipArchive::CM_STORE); // compressed already
    };
    $tree = function (string $dir, string $as, ?Closure $if = null) use ($add): void {
        foreach (list_files($dir) as $f) if (!$if || $if($f)) $add("$dir/$f", $as . $f);
    };
    try {
        $fill($add, $tree, $scratch);
        if (!$zip->close()) throw new RuntimeException("Cannot write $file");
    } finally {
        @remove_tree($scratch);
    }
}

/** 整个网站: the folders as they are on a host, the database and the pages included. */
function pack_site(Admin $a, string $file): void
{
    $p = $a->paths;
    $root = dirname($p['db'], 3);
    $admin = admin_folder($a);
    if ($admin === '') throw new UserError('找不到后台文件夹。请用 /后台文件夹名/ 这样的网址打开后台，再打包。');
    write_package($file, function (Closure $add, Closure $tree, string $scratch) use ($a, $p, $root, $admin): void {
        foreach (['.htaccess', 'web.config', 'LICENSE.txt', 'NOTICE.txt'] as $f) $add("$root/$f", $f);
        $tree("$root/$admin", "$admin/", fn ($f) => $f === 'index.php' || !preg_match('~\.(' . SCRIPT_EXT . ')\z~i', $f));
        $tree("$root/mili", 'mili/', fn ($f) => !preg_match(PACKAGE_NOT, $f));
        if (is_file("$root/mili/config.php")) {
            write_file("$scratch/config.php", package_config("$root/mili/config.php"));
            $add("$scratch/config.php", 'mili/config.php');
        }
        $tree($p['template'], 'template/');
        foreach (['.htaccess', 'web.config', 'index.html'] as $f) $add(dirname($p['media']) . "/$f", "upload/$f");
        $tree($p['media'], 'upload/media/', fn ($f) => (bool) preg_match(MEDIA_FILE, $f));
        // The pages, and what the owner put beside them, such as the file a search engine asks for; not https.txt: the
        // new host may have no certificate yet (HTTPS).
        $tree($p['out'], 'html/', fn ($f) => publishable($f) && $f !== HTTPS_MARK);
        package_data($a, $scratch, $add);
    });
}

/**
 * HTML 目录: the pages of the content as it is saved now, with copies of the styles, scripts and pictures whatever
 * 「HTML 目录」 of 站点信息 says. They are built apart, in the folder of the package: html/ and the settings stay as they are.
 */
function pack_html(Admin $a, string $file): void
{
    $p = $a->paths;
    write_package($file, function (Closure $add, Closure $tree, string $scratch) use ($a, $p): void {
        $apart = ['apart' => true, 'out' => "$scratch/html", 'staging' => "$scratch/build", 'offline' => "$scratch/offline", 'backups' => ''];
        try {
            build_site($a->db, $apart + $p, true);
        } catch (RuntimeException $e) {
            throw new UserError('没有打包，网站生成不了：' . rtrim((string) strtok($e->getMessage(), "\n"), '：:') . '。点「生成全站」，仪表盘会列出全部原因。');
        }
        $tree("$scratch/html", '', publishable(...));
        // What the owner put into html/, such as the file a search engine asks for: the build did not write it there.
        $built = is_file($p['manifest']) ? (array) json_decode((string) file_get_contents($p['manifest']), true) : [];
        $tree($p['out'], '', fn ($f) => publishable($f) && $f !== HTTPS_MARK && !isset($built[$f]) && !is_file("$scratch/html/$f"));
    });
}

/**
 * mili/config.php without the reset key: the host makes its own (renew_reset_key()). Whoever downloads a package, and is
 * an administrator no more one day, cannot set the owner a new password with it.
 */
function package_config(string $file): string
{
    ob_start(); // as admin_config()
    $config = require $file;
    ob_end_clean();
    $key = is_array($config) ? (string) ($config['reset_key'] ?? '') : '';
    $text = (string) preg_replace("~^[ \t]*// reset_key:.*\R|^[ \t]*'reset_key'[ \t]*=>.*\R~m", '', (string) file_get_contents($file));
    // Written by hand in another way: then the settings alone, without the comments.
    if (!str_contains($text, 'reset_key') && ($key === '' || !str_contains($text, $key))) return $text;
    $text = "<?php\nreturn [\n";
    foreach (array_diff_key($config, ['reset_key' => 1]) as $k => $v) $text .= '    ' . var_export($k, true) . ' => ' . var_export($v, true) . ",\n";
    return "$text];\n";
}

/** mili/data of the whole site: the database under its own name, the messages and the visits, and the files the admin keeps beside them. */
function package_data(Admin $a, string $scratch, Closure $add): void
{
    $data = dirname($a->paths['db']);
    $name = basename($a->paths['db']);
    db_copy($a->db, "$scratch/$name");
    $copy = new PDO("sqlite:$scratch/$name", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $copy->exec('DELETE FROM logs; DELETE FROM drafts; DELETE FROM devices');
    $copy->prepare('DELETE FROM state WHERE key IN (' . implode(', ', array_fill(0, count(PACKAGE_FORGET), '?')) . ')')->execute(PACKAGE_FORGET);
    $copy->exec('VACUUM');
    $copy = null; // Windows deletes no open file
    $add("$scratch/$name", "mili/data/$name");
    foreach (['inbox', 'visits'] as $what) {
        $file = own_db($a, $what);
        if (!is_file($file)) continue;
        $as = basename($file);
        db_copy($what === 'inbox' ? inbox($a) : visits($a), "$scratch/$as");
        $add("$scratch/$as", "mili/data/inbox/$as");
    }
    foreach (['index.html', 'html-files.json', 'backups/index.html', 'cache/index.html', 'inbox/index.html', 'logs/index.html', 'sessions/index.html'] as $f) $add("$data/$f", "mili/data/$f");
    foreach (glob("$data/watermark*") ?: [] as $f) $add($f, 'mili/data/' . basename($f));
    if (site_is_closed($a->db)) foreach (list_files($a->paths['offline']) as $f) $add("{$a->paths['offline']}/$f", "mili/data/offline/$f");
}
