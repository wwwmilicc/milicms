<?php
// Backup and restore. A full backup is one zip: the database as site.sqlite, every photo under media/ and the theme
// the site is built with under template/<folder>/, so that one file brings the whole site back on another MILICMS. A
// restore unpacks and checks the whole backup in a folder of its own before anything changes, saves what is there now
// as a full backup of its own, then swaps in the photos, the theme and the content in one go. Accounts and the logs
// stay as they are, and no full backup holds them.
declare(strict_types=1);

const RESTORE_KEEP = ['users', 'devices', 'roles', 'logs', 'state']; // the admin's own tables: who may sign in and open what, what happened, the build state
const RESTORE_MAX_BYTES = 4 * 1024 ** 3;          // unpacked; a bigger backup is refused before anything is written
const RESTORE_MAX_FILES = 100_000;
const ZIP_NOISE = '#(^|/)(__MACOSX/|(\.DS_Store|Thumbs\.db|desktop\.ini)\z)#i'; // what Mac and Windows add to a folder they show
const RESTORE_SAVED = 3;                          // before-restore-*.zip kept in mili/data/backups

function page_backup(Admin $a, Request $req, ?array $ftp = null, array $errors = []): Response
{
    $backups = [];
    foreach (db_copies($a->paths['backups']) as $f) $backups[] = ['name' => basename($f), 'size' => filesize($f)];
    [$backups, $pager] = page_rows($req, $backups);
    [$zips, $zpager] = page_rows($req, array_values(server_backups($a)), PAGE_SIZE, 'zpage');
    $media = list_files($a->paths['media']);
    $size = array_sum(array_map(fn ($f) => filesize("{$a->paths['media']}/$f"), $media));
    // The biggest upload PHP accepts: the smaller of the two limits; 0 is no limit.
    $limits = array_filter([ini_parse_quantity((string) ini_get('upload_max_filesize')), ini_parse_quantity((string) ini_get('post_max_size'))]);
    $admin = (int) ($a->user['role_id'] ?? 0) === ADMIN_ROLE;
    return $a->view('backup', ['backups' => $backups, 'pager' => $pager, 'zips' => $zips, 'zpager' => $zpager, 'photos' => count($media),
        'photo_bytes' => $size, 'theme' => $a->theme(), 'zip' => class_exists(ZipArchive::class), 'upload_limit' => $limits ? min($limits) : 0,
        'is_admin' => $admin, 'waiting' => $a->unpublished(), 'ftp' => $admin ? ftp_view($a, $req, $ftp, $errors) : null,
        'first_password' => (bool) array_filter($a->all('SELECT * FROM users WHERE must_change_password = 1'), default_password(...))], $errors ? 422 : 200);
}

/**
 * A file of a theme folder that a full backup holds and a restore takes back: what the build reads (theme.json, the
 * words in lang/, the templates in pages/ and partials/) and the assets it publishes. No dotfile, no other place.
 */
function theme_file_ok(string $rel): bool
{
    if (preg_match('#(^|/)\.#', $rel)) return false;
    return $rel === 'theme.json' || preg_match('#^lang/[a-z0-9_-]+\.json\z#i', $rel) || preg_match('#^(pages|partials)/[a-z0-9_-]+(/[a-z0-9_-]+)*\.twig\z#i', $rel)
        || (str_starts_with($rel, 'assets/') && publishable($rel));
}

/** A full backup to download: written to mili/data, sent, then deleted. */
function get_backup_zip(Admin $a, Request $req): Response
{
    if (!class_exists(ZipArchive::class)) return $a->error(500, '服务器的 PHP 没有 zip 扩展，不能打包下载。可以用 FTP 下载 mili/data/、upload/ 和 template/。');
    @set_time_limit(600); // many photos take longer than the 30 seconds of a host
    $file = tmp_file($a, 'zip');
    write_full_backup($a, $file);
    $a->log('backup', '下载了完整备份');
    return new Response(200, '', ['Content-Type' => 'application/zip', 'Content-Disposition' => 'attachment; filename="milicms-backup-' . date('Ymd-His') . '.zip"'], $file, true);
}

/** The name of a new file in mili/data to send as a download. What one cut off before it was sent left there goes. */
function tmp_file(Admin $a, string $ext): string
{
    $data = dirname($a->paths['db']);
    foreach (glob("$data/tmp-*") ?: [] as $old) {
        if (filemtime($old) >= time() - 3600) continue;
        if (is_dir($old)) @remove_tree($old); // of write_package()
        else @unlink($old);
    }
    return "$data/tmp-" . bin2hex(random_bytes(6)) . ".$ext";
}

/** An automatic copy of the database, or a full backup kept in mili/data/backups. */
function get_backup_file(Admin $a, Request $req): Response
{
    $name = $req->get('name');
    $file = "{$a->paths['backups']}/$name";
    $copy = preg_match('/^site-\d{8}-\d{6}(-[0-9a-f]{8})?\.sqlite(\.gz)?\z/', $name, $packed) === 1;
    if (!($copy || isset(server_backups($a)[$name])) || !is_file($file)) return $a->error(404, '没有这个备份。');
    // A copy of the database holds every account's password hash: only 管理员 takes one away.
    if ($copy && (int) ($a->user['role_id'] ?? 0) !== ADMIN_ROLE) return $a->error(403, '只有管理员能下载数据库的自动备份：里面有全部账号。');
    if (isset($packed[2])) { // sent unpacked, ready to be put in place
        $sent = tmp_file($a, 'sqlite');
        gunzip_file($file, $sent);
        return new Response(200, '', ['Content-Type' => 'application/octet-stream', 'Content-Disposition' => 'attachment; filename="' . substr($name, 0, -3) . '"'], $sent, true);
    }
    // A zip put there by FTP may have any name: plain letters for old browsers, the real name for the others.
    $plain = preg_replace('/[^\w.-]/', '_', $name);
    return new Response(200, '', ['Content-Type' => 'application/octet-stream', 'Content-Disposition' => "attachment; filename=\"$plain\"; filename*=UTF-8''" . rawurlencode($name)], $file);
}

/** The full backups in mili/data/backups, newest first, by file name: saved before each restore, or put there by FTP. */
function server_backups(Admin $a): array
{
    $out = [];
    foreach (glob("{$a->paths['backups']}/*.zip") ?: [] as $f) $out[basename($f)] = ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)];
    uasort($out, fn ($x, $y) => [$y['time'], $y['name']] <=> [$x['time'], $x['name']]);
    return $out;
}

/**
 * Writes the full backup $file with the theme folders $themes, by default the one the site is built with; it is built
 * under a temporary name, so $file is never half written.
 */
function write_full_backup(Admin $a, string $file, ?array $themes = null): void
{
    $tmp = dirname($a->paths['db']) . '/tmp-' . bin2hex(random_bytes(6));
    db_copy($a->db, "$tmp.sqlite");
    try {
        // Without the accounts (password hashes), the logs and the state (tokens), which a restore keeps as they are
        // (RESTORE_KEEP): whoever may download a backup (备份) is not given the admins' passwords with it.
        (new PDO("sqlite:$tmp.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]))->exec('DELETE FROM devices; DELETE FROM users; DELETE FROM logs; DELETE FROM state; DELETE FROM drafts; VACUUM');
        $zip = new ZipArchive();
        if ($zip->open("$tmp.zip", ZipArchive::CREATE | ZipArchive::EXCL) !== true) throw new RuntimeException("Cannot create $tmp.zip");
        $zip->addFile("$tmp.sqlite", 'site.sqlite');
        // Only what a restore takes back: a stray file in the folder would make the backup impossible to restore.
        foreach (list_files($a->paths['media']) as $f) {
            if (!preg_match(MEDIA_FILE, $f)) continue;
            $zip->addFile("{$a->paths['media']}/$f", "media/$f");
            $zip->setCompressionName("media/$f", ZipArchive::CM_STORE); // compressed already: deflate would only take time
        }
        foreach ($themes ?? [$a->theme()] as $name) {
            $dir = "{$a->paths['template']}/$name";
            // A link may lead anywhere, such as to the database (copy_file()).
            foreach (list_files($dir) as $f) if (theme_file_ok($f) && !is_link("$dir/$f")) $zip->addFile("$dir/$f", "template/$name/$f");
        }
        if (!$zip->close()) throw new RuntimeException("Cannot write $tmp.zip");
        if (!is_dir(dirname($file))) mkdir(dirname($file), 0777, true);
        if (!rename("$tmp.zip", $file)) throw new RuntimeException("Cannot move $tmp.zip to $file");
    } catch (Throwable $e) {
        @unlink("$tmp.zip");
        throw $e;
    } finally {
        @unlink("$tmp.sqlite");
    }
}

/** Restores an uploaded full backup, or one in mili/data/backups named in the query. */
function do_restore(Admin $a, Request $req): Response
{
    try {
        if (!class_exists(ZipArchive::class)) throw new UserError('服务器的 PHP 没有 zip 扩展，不能还原。');
        $name = $req->get('name');
        if ($name !== '') {
            if (!isset(server_backups($a)[$name])) throw new UserError('没有这个备份。');
            [$file, $label] = ["{$a->paths['backups']}/$name", $name];
        } else {
            $upload = $req->files['backup'][0] ?? ['error' => UPLOAD_ERR_NO_FILE];
            $error = (int) $upload['error'];
            if ($error !== UPLOAD_ERR_OK) {
                throw new UserError(match ($error) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => '备份包超过了服务器允许上传的大小（upload_max_filesize = ' . ini_get('upload_max_filesize') . '）。可以用 FTP 把它放进 mili/data/backups/，再在本页的列表里还原。',
                    UPLOAD_ERR_NO_FILE => '没有选择备份文件。',
                    UPLOAD_ERR_PARTIAL => '文件只上传了一部分，请重试。',
                    default => "上传失败（错误代码 {$error}），请检查服务器的临时目录。",
                });
            }
            [$file, $label] = [(string) $upload['tmp_name'], mb_substr(basename((string) $upload['name']), 0, 100)];
        }
        $r = restore_backup($a, $file, $label);
    } catch (UserError $e) {
        $a->flash('error', '没有还原：' . $e->getMessage());
        return Response::redirect('?r=backup');
    }
    $a->flash('ok', "已经从 $label 还原：{$r['entries']} 篇内容、{$r['photos']} 张图片。还原前的内容另存为 {$r['saved']}，在本页的列表里。"
        . ($r['themes'] ? '备份里的模板 ' . implode('、', $r['themes']) . ' 也还原了。' : '')
        . ($r['skipped'] ? '备份里的模板 ' . implode('、', $r['skipped']) . ' 没有一起还原，只有管理员能还原模板。' : ''));
    return Response::redirect('?r=backup');
}

/**
 * Puts each staged folder in the place of the live one: [live => [staged, before]], what was live going to before.
 * Returns what puts everything back; when a move fails, it puts back what it moved and throws.
 */
function swap_dirs(array $moves): Closure
{
    $done = [];
    $undo = function () use (&$done): void {
        foreach (array_reverse($done) as [$live, $staged, $before, $had]) {
            move_dir($live, $staged);
            if ($had) move_dir($before, $live);
        }
    };
    foreach ($moves as $live => [$staged, $before]) {
        $had = is_dir($live);
        $moved = !$had || move_dir($live, $before);
        if (!$moved || !move_dir($staged, $live)) {
            if ($had && $moved) move_dir($before, $live);
            $undo();
            $dir = basename(dirname($live)) . '/' . basename($live);
            throw new UserError("没能换掉 $dir 文件夹，可能有访客正在打开里面的图片，或者主机不让程序改它。请过一会儿再试，或者先在「站点信息」把网站状态拨到关闭，还原后再开启。");
        }
        $done[] = [$live, $staged, $before, $had];
    }
    return $undo;
}

/**
 * Replaces the content, the photos and the themes with those of the full backup $zip; returns how many entries and
 * photos it holds, the themes it brought (themes) and those it left out (skipped), and the name of the saved copy of
 * what was there. A refused backup changes nothing.
 */
function restore_backup(Admin $a, string $zip, string $label): array
{
    @set_time_limit(600);
    $p = $a->paths;
    $data = dirname($p['db']);
    foreach (glob("$data/restore-*", GLOB_ONLYDIR) ?: [] as $old) @remove_tree($old); // left by a restore that was cut off
    $stage = "$data/restore-" . bin2hex(random_bytes(6));
    mkdir("$stage/media", 0777, true);
    mkdir("$stage/template-before");
    try {
        // The copy of what is there now needs about as much room again as the database, photos and theme take now.
        $size = fn (string $dir) => array_sum(array_map(fn ($f) => filesize("$dir/$f"), list_files($dir)));
        unpack_backup($zip, $stage, filesize($p['db']) + $size($p['media']) + $size("{$p['template']}/" . $a->theme()));
        // Each opens the file itself and closes it when done. A database passed to a function stays open as long as an
        // error thrown in it, and Windows cannot delete an open file.
        check_backup_db("$stage/site.sqlite", $a->db);
        $counts = check_backup("$stage/site.sqlite", "$stage/media");
        $themes = array_map('basename', glob("$stage/template/*", GLOB_ONLYDIR) ?: []);
        foreach ($themes as $name) {
            $problems = theme_info("$stage/template/$name")['problems'];
            if ($problems) throw new UserError("备份里的模板 $name 不能用：" . implode('；', $problems));
        }
        // A theme's scripts run in the browser of everyone who opens the site, the admin too when it shares the
        // address: only 管理员 brings one in, as only someone with the server's files could before.
        $skipped = (int) ($a->user['role_id'] ?? 0) === ADMIN_ROLE ? [] : $themes;
        $themes = array_values(array_diff($themes, $skipped));

        // Waits for a build that is running, and keeps the next one out until photos, theme and content match again.
        $lock = fopen($p['lock'], 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException("Cannot lock {$p['lock']}");
        try {
            // What is there now: the theme the site is built with, and every theme the backup replaces.
            $saved = "{$p['backups']}/before-restore-" . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.zip';
            write_full_backup($a, $saved, array_values(array_unique([$a->theme(), ...array_filter($themes, fn ($n) => is_dir("{$p['template']}/$n"))])));

            $moves = [$p['media'] => ["$stage/media", "$stage/media-before"]];
            foreach ($themes as $name) {
                $live = "{$p['template']}/$name";
                // What no backup holds stays, such as the owner's notes or sources in the folder.
                foreach (list_files($live) as $f) if (!theme_file_ok($f) && !is_link("$live/$f")) copy_file("$live/$f", "$stage/template/$name/$f");
                $moves[$live] = ["$stage/template/$name", "$stage/template-before/$name"];
            }
            $undo = swap_dirs($moves);
            try {
                copy_tables($a, "$stage/site.sqlite", $label);
            } catch (Throwable $e) {
                $undo(); // the photos and themes as they were
                throw $e;
            }
            // Only now, and never the one restored from: a restore that fails keeps every copy to go back to.
            $older = glob("{$p['backups']}/before-restore-*.zip") ?: [];
            rsort($older);
            foreach (array_slice($older, RESTORE_SAVED) as $f) if (realpath($f) !== realpath($zip)) @unlink($f);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    } finally {
        @remove_tree($stage);
    }
    return $counts + ['themes' => $themes, 'skipped' => $skipped, 'saved' => basename($saved)];
}

/**
 * The files of the zip $z of someone, which this admin writes with the file $main in it: [name in lower case => [index,
 * name, size]], $total being their size. Refuses any other than $main and those $known (a function of the name) takes, one
 * twice, more than fits; $what is what the messages call the zip, $not what they say when $main is not there.
 */
function zip_files(ZipArchive $z, string $main, Closure $known, string $what, string $not, int &$total): array
{
    // One unpacked and zipped again may have everything inside one folder.
    $prefix = null;
    for ($i = 0; $i < $z->numFiles; $i++) {
        if (!preg_match('#^([^/]+/)?' . preg_quote($main, '#') . '\z#', str_replace('\\', '/', (string) $z->getNameIndex($i)), $m)) continue;
        if ($prefix !== null) throw new UserError("{$what}里有不止一个 {$main}。");
        $prefix = $m[1] ?? '';
    }
    if ($prefix === null) throw new UserError($not);
    $files = [];
    $total = 0;
    for ($i = 0; $i < $z->numFiles; $i++) {
        $stat = $z->statIndex($i);
        $name = str_replace('\\', '/', (string) $stat['name']);
        if (str_ends_with($name, '/') || preg_match(ZIP_NOISE, $name)) continue; // a folder
        $rel = str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : '';
        if ($rel !== $main && !$known($rel)) throw new UserError("{$what}里有不认识的文件：$name");
        $key = mb_strtolower($rel); // one file on Windows
        if (isset($files[$key])) throw new UserError("{$what}里有重复的文件：$name");
        $files[$key] = [$i, $rel, (int) $stat['size']];
        $total += (int) $stat['size'];
    }
    if (count($files) > RESTORE_MAX_FILES || $total > RESTORE_MAX_BYTES) throw new UserError("{$what}解开后太大（超过 " . RESTORE_MAX_FILES . ' 个文件或 4 GB）。');
    return $files;
}

/**
 * Unpacks site.sqlite, the photos and the theme folders of the zip $zip into $dir. Refuses any other file, a path out
 * of the folder, a photo that is not an image, and a backup that does not fit: $reserve bytes are needed besides.
 */
function unpack_backup(string $zip, string $dir, int $reserve): void
{
    $z = new ZipArchive();
    if (@file_get_contents($zip, false, null, 0, 4) !== "PK\x03\x04" || $z->open($zip, ZipArchive::RDONLY) !== true) {
        throw new UserError('这不是完整备份的压缩包（.zip）。');
    }
    try {
        $total = 0;
        $todo = zip_files($z, 'site.sqlite', fn (string $rel) => (str_starts_with($rel, 'media/') && preg_match(MEDIA_FILE, substr($rel, 6)))
            || (preg_match('#^template/[a-z0-9_-]+/(.+)\z#', $rel, $t) && theme_file_ok($t[1])), '备份包', '备份包里没有数据库文件 site.sqlite，不是完整备份。', $total);
        $free = function_exists('disk_free_space') ? @disk_free_space($dir) : false;
        if ($free !== false && $free < $total + $reserve + 50 * 1024 * 1024) {
            throw new UserError('服务器空间不够：还原需要大约 ' . ceil(($total + $reserve) / 1048576 + 50) . ' MB。');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        foreach ($todo as [$i, $rel, $size]) {
            $target = "$dir/$rel";
            if (!unzip_file($z, $i, $target, $size)) throw new UserError("备份包已经损坏，读不出 {$rel}。");
            if ($rel === 'site.sqlite' || str_starts_with($rel, 'template/')) continue; // a theme's files are published as the build finds them
            $ext = pathinfo($rel, PATHINFO_EXTENSION);
            if (isset(ATTACHMENT_TYPES[strtolower($ext)])) {
                if (!attachment_ok($target, $ext)) throw new UserError("备份包里的 $rel 不是 .$ext 文件。");
                continue;
            }
            $info = @getimagesize($target);
            if (!$info || (IMAGE_TYPES[$info[2]] ?? null) !== $finfo->file($target)) throw new UserError("备份包里的 $rel 不是 JPG、PNG 或 WebP 图片。");
            // as save_image(): the watermark and the sizes decode it
            if ($info[0] * $info[1] > UPLOAD_MAX_PIXELS) throw new UserError("备份包里的 {$rel}：图片是 {$info[0]}×{$info[1]} 像素，太大了，请先缩小到 6000 像素以内。");
        }
    } finally {
        $z->close();
    }
}

/** Writes the file $i of the zip $z, $size bytes as it says, to $target, which is not there yet; false when that is not what comes out. */
function unzip_file(ZipArchive $z, int $i, string $target, int $size): bool
{
    if (!is_dir(dirname($target))) mkdir(dirname($target), 0777, true);
    $in = $z->getStreamIndex($i);
    $out = @fopen($target, 'xb');
    $n = $in && $out ? stream_copy_to_stream($in, $out, $size + 1) : false; // more than the zip said is caught too
    if ($in) fclose($in);
    if ($out) fclose($out);
    return $n === $size;
}

/** A database from elsewhere, opened as SQLite advises: no functions run from its schema, every page checked when read. */
function untrusted_db(string $file): PDO
{
    $db = new PDO("sqlite:$file", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA trusted_schema = OFF');
    $db->exec('PRAGMA cell_size_check = ON');
    $db->exec('PRAGMA foreign_keys = ON'); // as db_open(), for the migrations
    return $db;
}

/** Has SQLite check the unpacked database, brings it up to this admin's version, and compares its tables with ours. */
function check_backup_db(string $file, PDO $main): void
{
    if (@file_get_contents($file, false, null, 0, 16) !== "SQLite format 3\0") throw new UserError('备份包里的 site.sqlite 不是 SQLite 数据库。');
    $db = untrusted_db($file);
    try {
        // Before anything runs from its schema: an old SQLite knows no trusted_schema, and with FTS3 a CHECK that calls
        // fts3_tokenizer() can run code of the file's own. No table of this admin has any of this.
        $foreign = $db->query("SELECT count(*) FROM sqlite_master WHERE type NOT IN ('table', 'index') OR sql LIKE '%virtual%' OR sql LIKE '%tokenizer%' OR sql LIKE '%load_extension%'")->fetchColumn();
        $check = $foreign ? ['ok'] : $db->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        if (preg_match(SQLITE_TOO_OLD, $e->getMessage())) {
            throw new UserError('这个备份来自 3.15 或更早的版本，主机的 SQLite 太旧，读不了它。请在自己的电脑上用 MILICMS 调试器打开后台，在那里还原，再重新「打包整个网站」上传。');
        }
        [$foreign, $check] = [0, []];
    }
    if ($foreign) throw new UserError('备份包里的数据库不是这个后台生成的。');
    if ($check !== ['ok']) throw new UserError('备份包里的数据库已经损坏。');
    $version = (int) $db->query('PRAGMA user_version')->fetchColumn();
    $current = (int) $main->query('PRAGMA user_version')->fetchColumn();
    if ($version > $current) throw new UserError("这个备份来自更新版本的后台（数据版本 {$version}，这里是 {$current}），请先把后台升级到同样的版本。");
    if ($version < 1) throw new UserError('备份包里的数据库不是这个后台生成的。');
    try {
        db_migrate($db, dirname($file) . '/backups');
    } catch (PDOException $e) {
        throw new UserError('备份里的数据库无法升级到现在的版本：' . $e->getMessage());
    }
    foreach ($main->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) {
        if (table_columns($db, $t) !== table_columns($main, $t)) throw new UserError("备份的数据结构和现在的后台不一致（表 {$t}）。");
    }
}

/** The column names of table $t, sorted; [] when there is no such table. */
function table_columns(PDO $db, string $t): array
{
    $cols = array_column($db->query("PRAGMA table_info(\"$t\")")->fetchAll(PDO::FETCH_ASSOC), 'name');
    sort($cols);
    return $cols;
}

/**
 * Checks what the build and the admin take from the database as names of files and folders, that every photo the
 * site shows is in the backup, and that the rows fit together; filters the rich text again, as the editor's form does.
 * Returns how many entries and photos the backup holds.
 */
function check_backup(string $file, string $media): array
{
    $db = untrusted_db($file);
    foreach ($db->query('SELECT code FROM languages')->fetchAll(PDO::FETCH_COLUMN) as $code) {
        if (!preg_match(LANG_CODE, (string) $code)) throw new UserError("备份里的语言代号不合格：$code");
    }
    // One, or no language at all: a new site.
    if ($db->query('SELECT count(*) > 0 AND sum(is_default = 1) <> 1 FROM languages')->fetchColumn()) throw new UserError('备份里要有一种默认语言，而且只能有一种。');
    $files = $db->query('SELECT file FROM media')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($files as $f) if (!preg_match(MEDIA_FILE, (string) $f)) throw new UserError("备份里的图片文件名不合格：$f");
    // A photo nothing shows may be missing, as it may be on the server the backup came from.
    $shown = $db->query("SELECT file FROM media WHERE id IN (SELECT media_id FROM entry_media UNION SELECT cover_media_id FROM columns
        UNION SELECT media_id FROM slides UNION SELECT media_id FROM links UNION SELECT media_id FROM labels)
        UNION SELECT value FROM settings WHERE key LIKE 'image.%' AND value <> ''")->fetchAll(PDO::FETCH_COLUMN);
    // Those in the texts too: a picture the media table does not have is taken out of them below.
    $texts = $db->query("SELECT value FROM entry_values WHERE instr(value, '" . MEDIA_URL . "') UNION ALL SELECT value FROM ui_strings WHERE instr(value, '" . MEDIA_URL . "')")->fetchAll(PDO::FETCH_COLUMN);
    $inTexts = array_unique(array_merge([], ...array_map(fn ($t) => text_media((string) $t), $texts)));
    foreach ([...$shown, ...array_intersect($inTexts, $files)] as $f) {
        if (!preg_match(MEDIA_FILE, (string) $f) || !is_file("$media/$f")) throw new UserError("备份包里缺少图片 media/$f");
    }
    if ($db->query('PRAGMA foreign_key_check')->fetchAll()) throw new UserError('备份里的数据互相对不上（外键检查没有通过）。');
    purify_richtext($db);
    return ['entries' => (int) $db->query('SELECT count(*) FROM entries')->fetchColumn(), 'photos' => count($files)];
}

/** Filters every rich text of the database $db again, as the editor's form does, its pictures too: only those of the media table stay. */
function purify_richtext(PDO $db): void
{
    foreach ($db->query("SELECT v.rowid AS id, v.value FROM entry_values v JOIN model_fields f ON f.id = v.field_id WHERE f.type = 'richtext'")->fetchAll() as $v) {
        $clean = purify_details((string) $v['value'], $db);
        if ($clean === $v['value']) continue;
        if ($clean === '') $db->prepare('DELETE FROM entry_values WHERE rowid = ?')->execute([$v['id']]);
        else $db->prepare('UPDATE entry_values SET value = ? WHERE rowid = ?')->execute([$clean, $v['id']]);
    }
    foreach ($db->query("SELECT s.rowid AS id, s.value FROM ui_strings s JOIN labels l ON l.key = s.key WHERE l.type = 'richtext'")->fetchAll() as $v) {
        $clean = purify_details((string) $v['value'], $db);
        if ($clean !== $v['value']) $db->prepare('UPDATE ui_strings SET value = ? WHERE rowid = ?')->execute([$clean, $v['id']]);
    }
}

/** Replaces every table but RESTORE_KEEP with its copy in the checked database $file, in one transaction. */
function copy_tables(Admin $a, string $file, string $label): void
{
    // Off while copying: a table copied before the one it points to would fail. check_backup() checked the keys.
    $a->db->exec('PRAGMA foreign_keys = OFF'); // outside the transaction: SQLite ignores it inside one
    try {
        // The name inside the statement: with open_basedir set, as many hosts do, PHP lets SQLite open only a file it can read there.
        $a->db->exec('ATTACH DATABASE ' . $a->db->quote($file) . ' AS restored');
        try {
            $a->change("还原了完整备份 $label", function () use ($a) {
                $tables = $a->db->query("SELECT name FROM main.sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
                foreach (array_diff($tables, RESTORE_KEEP) as $t) {
                    $cols = implode(', ', array_map(fn ($c) => "\"$c\"", array_column($a->all("PRAGMA main.table_info(\"$t\")"), 'name')));
                    $a->db->exec("DELETE FROM main.\"$t\"");
                    try {
                        $a->db->exec("INSERT INTO main.\"$t\" ($cols) SELECT $cols FROM restored.\"$t\"");
                    } catch (PDOException $e) {
                        throw new UserError("备份里的数据不符合要求（表 {$t}）：" . $e->getMessage());
                    }
                    // No column holds a BLOB. One reads as the same text in PHP but equals no text in SQL: a type 'richtext'
                    // kept as one would pass the filter unseen.
                    if ($a->value("SELECT 1 FROM main.\"$t\" WHERE 'blob' IN (" . preg_replace('/"[^"]+"/', 'typeof($0)', $cols) . ') LIMIT 1')) throw new UserError("备份里的数据不符合要求（表 {$t}）。");
                }
                // Again, now that the values have the types of our own columns: a forged backup may keep an id as the text
                // '03', which joins nothing in check_backup() and becomes 3 here.
                purify_richtext($a->db);
                $a->run('DELETE FROM drafts'); // of accounts there, over entries that are others now
            });
        } finally {
            $a->db->exec('DETACH DATABASE restored');
        }
    } finally {
        $a->db->exec('PRAGMA foreign_keys = ON');
    }
}
