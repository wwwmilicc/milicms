<?php
// 文件变动检查 (配置 › 安全配置): whether the files of the site are still the ones put there on purpose. Every file of the
// project but mili/data (the database, backups and sign-ins) and the uploads (the pictures and attachments of upload/media,
// kinds of files no server runs), which the admin writes itself, is compared by its
// fingerprint (sha256): what the build writes in html/ with the list the last build made (mili/data/html-files.json),
// everything else with the list the owner last confirmed (确认现状), kept in the database (state filecheck_base) and made
// by the first build if there is none. A file added, changed or gone is what a break-in leaves behind, such as a PHP
// file put next to the pages. mili/public/form.php checks at most every FILECHECK_EVERY seconds, after it has answered,
// and mails each new set of changes once (邮件通知); the outcome is kept in mili/data/inbox, the folder PHP may write while
// the site is read-only. It finds a change, it does not stop one: someone who can change mili/data can change the lists.
declare(strict_types=1);

const FILECHECK_EVERY = 3000; // seconds between the checks of form.php: one for each run of the host's hourly task
const FILECHECK_LIST_MAX = 100; // files of each kind kept, shown and mailed; the counts are whole
const FILECHECK_KINDS = ['added' => '新增的文件', 'changed' => '改动过的文件', 'missing' => '缺少的文件'];

/** The project folder (holding mili/, template/ and html/), and the folders of it as paths from it: [root, data, out]. */
function filecheck_root(Admin $a): array
{
    $root = dirname($a->paths['out']);
    return [$root, substr(dirname($a->paths['db']), strlen($root) + 1), substr($a->paths['out'], strlen($root) + 1)];
}

/**
 * Every file of the project but mili/data and the uploads (MEDIA_FILE) => its sha256; a link => 'link <where it leads>',
 * never what it leads to. A folder PHP may not read is passed over.
 */
function filecheck_scan(Admin $a): array
{
    [$root, $data] = filecheck_root($a);
    $media = substr($a->paths['media'], strlen($root) + 1) . '/';
    $rel = fn (SplFileInfo $f): string => substr(str_replace('\\', '/', $f->getPathname()), strlen($root) + 1);
    $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        fn (SplFileInfo $f) => ($at = $rel($f)) !== $data && !(str_starts_with($at, $media) && !$f->isLink() && $f->isFile() && preg_match(MEDIA_FILE, substr($at, strlen($media)))),
    ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
    $out = [];
    foreach ($files as $f) $out[$rel($f)] = $f->isLink() ? 'link ' . readlink($f->getPathname()) : (string) @hash_file('sha256', $f->getPathname());
    ksort($out, SORT_STRING);
    return $out;
}

/** The files the last build wrote, as html/<path> => sha256; null where an older build listed no fingerprints. */
function filecheck_built(Admin $a): array
{
    $list = json_decode((string) @file_get_contents($a->paths['manifest']), true);
    if (!is_array($list)) return [];
    $out = [];
    $dir = filecheck_root($a)[2];
    foreach (array_is_list($list) ? array_fill_keys($list, null) : $list as $rel => $hash) $out["$dir/$rel"] = is_string($hash) ? $hash : null;
    return $out;
}

/**
 * The files confirmed (确认现状) for this project: [root, time, by (who confirmed; '' for the first build), files]. Null
 * when there are none, or when they were made in another folder: a copy of the database moved to another computer.
 */
function filecheck_base(Admin $a): ?array
{
    $base = json_decode($a->state('filecheck_base'), true);
    return is_array($base) && is_array($base['files'] ?? null) && norm_path((string) ($base['root'] ?? '')) === norm_path(filecheck_root($a)[0]) ? $base : null;
}

/** Takes the files as they are as the ones put there on purpose, but for those of the build: a build puts them right. */
function filecheck_accept(Admin $a, string $by): int
{
    if (!is_dir($a->paths['inbox'])) @mkdir($a->paths['inbox'], 0700, true); // now, before the site is set read-only: the automatic check keeps its outcome there
    $files = array_diff_key(filecheck_scan($a), filecheck_built($a));
    $a->setState('filecheck_base', json_encode(['root' => filecheck_root($a)[0], 'time' => $a->now(), 'by' => $by, 'files' => $files], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    return count($files);
}

/** Keeps $files as the ones confirmed, by whom and when as before. */
function filecheck_keep(Admin $a, array $base, array $files): void
{
    ksort($files, SORT_STRING);
    $a->setState('filecheck_base', json_encode(['files' => $files] + $base, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}

/** The program renamed the folder $old to $new (后台目录改名): its files are looked for there, each still with its fingerprint. */
function filecheck_moved(Admin $a, string $old, string $new): void
{
    $base = filecheck_base($a);
    if (!$base) return;
    $files = [];
    foreach ($base['files'] as $rel => $hash) $files[str_starts_with((string) $rel, "$old/") ? $new . substr((string) $rel, strlen($old)) : $rel] = $hash;
    filecheck_keep($a, $base, $files);
}

/** The program itself changed the file $rel, whose sha256 was $was: no change to report, unless it had one before. */
function filecheck_expect(Admin $a, string $rel, string $was): void
{
    $base = filecheck_base($a);
    if (!$base || ($base['files'][$rel] ?? null) !== $was) return;
    filecheck_keep($a, $base, [$rel => (string) @hash_file('sha256', filecheck_root($a)[0] . "/$rel")] + $base['files']);
}

/** The admin put the folder $dir (from the project root) there, or took it away: its files as they are now are no change to report. */
function filecheck_folder(Admin $a, string $dir): void
{
    $base = filecheck_base($a);
    if (!$base) return;
    $files = array_filter($base['files'], fn ($rel) => !str_starts_with((string) $rel, "$dir/"), ARRAY_FILTER_USE_KEY);
    $at = filecheck_root($a)[0] . "/$dir";
    foreach (list_files($at) as $f) $files["$dir/$f"] = (string) @hash_file('sha256', "$at/$f");
    filecheck_keep($a, $base, $files);
}

/**
 * Runs $fn while no build writes in html/ (the build's lock, shared). Null without running it when a build is running
 * and $wait is false.
 */
function filecheck_locked(Admin $a, bool $wait, Closure $fn): mixed
{
    $lock = @fopen($a->paths['lock'], 'r'); // never made here: PHP may not write mili/data while the site is read-only
    if (!$lock) return $fn(); // no build has run
    try {
        return flock($lock, LOCK_SH | ($wait ? 0 : LOCK_NB)) ? $fn() : null;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** What differs from $want (path => sha256, null: any content): added, changed, missing => [path => sha256 now]. */
function filecheck_diff(array $now, array $want): array
{
    $out = ['added' => array_diff_key($now, $want), 'changed' => [], 'missing' => []];
    foreach ($want as $rel => $hash) {
        if (!isset($now[$rel])) $out['missing'][$rel] = '';
        elseif ($hash !== null && $hash !== $now[$rel]) $out['changed'][$rel] = $now[$rel];
    }
    return $out;
}

/**
 * Compares the files with what they should be, and keeps the outcome for 安全配置 (inbox meta files_report). $auto: the
 * check of form.php, which mails each new set of changes once. Returns the outcome; null when there is nothing to
 * compare with yet, or a build is running.
 */
function filecheck_run(Admin $a, bool $auto = false): ?array
{
    $base = filecheck_base($a);
    $diff = $base ? filecheck_locked($a, !$auto, fn () => filecheck_diff(filecheck_scan($a), filecheck_built($a) + $base['files'])) : null;
    if ($diff === null) return null;
    $report = ['time' => $a->now(), 'auto' => $auto];
    foreach ($diff as $kind => $files) $report[$kind] = ['count' => count($files), 'files' => array_slice(array_keys($files), 0, FILECHECK_LIST_MAX)];
    $db = inbox($a);
    inbox_set($db, ['files_report' => json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
    if ($auto) filecheck_alert($a, $db, $diff);
    return $report;
}

/**
 * Mails a set of changes not mailed yet to the recipients of 邮件通知, when 网站文件有变动 is ticked there. One that did
 * not go is tried at the next check; its reason is kept for 安全配置.
 */
function filecheck_alert(Admin $a, PDO $db, array $diff): void
{
    $sum = array_filter($diff) ? hash('sha256', serialize($diff)) : '';
    if ($sum === inbox_meta($db, 'files_alerted')) return;
    $cfg = $a->config('mail');
    try {
        if ($sum !== '' && $cfg['on_files']) {
            if ($cfg['host'] === '' || $cfg['to'] === '') throw new RuntimeException('「扩展 › 邮件通知」还没有填好邮件服务器和收件人。');
            $list = [];
            foreach (['added' => '+', 'changed' => '*', 'missing' => '-'] as $kind => $mark) {
                foreach (array_slice(array_keys($diff[$kind]), 0, FILECHECK_LIST_MAX) as $rel) $list[] = "$mark $rel";
                if (count($diff[$kind]) > FILECHECK_LIST_MAX) $list[] = "$mark …";
            }
            send_mail($a, $cfg, '网站文件有变动：' . array_sum(array_map('count', $diff)) . ' 个', "网站的文件和确认过的不一样，清单在下面：+ 新增的，* 改动过的，- 缺少的。\n"
                . "如果不是你或者你请的技术人员改的，网站可能被人入侵了：请尽快到后台「配置 › 安全配置」查看，删掉不认识的文件，再改掉 FTP 和后台的密码。\n"
                . '如果是自己改的，在那里点「确认现状」，这些变动就不再提醒。', implode("\n", $list));
        }
        inbox_set($db, ['files_alerted' => $sum, 'files_error' => '']);
    } catch (Throwable $e) {
        inbox_set($db, ['files_error' => $e->getMessage()]);
    }
}

/** The check of form.php: at most every FILECHECK_EVERY seconds, one at a time. */
function filecheck_auto(Admin $a): void
{
    $db = inbox($a);
    $due = fn () => $a->now() - (int) inbox_meta($db, 'files_auto') >= FILECHECK_EVERY;
    if (!$due()) return;
    $lock = @fopen("{$a->paths['inbox']}/filecheck.lock", 'c');
    if (!$lock) return;
    try {
        if (!flock($lock, LOCK_EX | LOCK_NB) || !$due()) return;
        inbox_set($db, ['files_auto' => $a->now()]);
        filecheck_run($a, true);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** What 安全配置 shows: the files confirmed, the last check, a mail that did not go. */
function filecheck_status(Admin $a): array
{
    $base = filecheck_base($a);
    $db = is_file(own_db($a, 'inbox')) ? inbox($a) : null;
    $report = $db && $base ? json_decode(inbox_meta($db, 'files_report'), true) : null;
    if (!is_array($report) || $report['time'] < $base['time']) $report = null; // made before the files were confirmed
    return [
        'base' => $base ? ['time' => date('Y-m-d H:i', $base['time']), 'by' => $base['by'], 'count' => count($base['files'])] : null,
        'report' => $report ? ['time' => date('Y-m-d H:i', $report['time']), 'total' => array_sum(array_column(array_intersect_key($report, FILECHECK_KINDS), 'count'))] + $report : null,
        'error' => $db ? inbox_meta($db, 'files_error') : '',
        'kinds' => FILECHECK_KINDS,
        'every' => intdiv(FILECHECK_EVERY, 60),
    ];
}

/** 现在检查, or 确认现状 and then a check. */
function do_config_files(Admin $a, Request $req): Response
{
    $done = '';
    if ($req->get('do') === 'accept') {
        $n = filecheck_locked($a, true, fn () => filecheck_accept($a, (string) $a->user['username']));
        $a->log('config', "确认了文件现状：记下 $n 个文件，以后检查和它们比较。");
        $done = "已确认现状，记下了 $n 个文件。";
    }
    $report = filecheck_run($a);
    $a->flash('ok', $done . match (true) {
        $report === null => '还没有确认过现状，没有可以比较的。',
        $report['added']['count'] + $report['changed']['count'] + $report['missing']['count'] === 0 => '检查完了：没有发现变动。',
        default => '检查完了：发现变动，清单在下面。',
    });
    return Response::redirect('?r=config.security#files');
}
