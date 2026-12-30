<?php
// 文件变动检查 (filecheck.php): the files of the project compared with those confirmed and with what the last build
// wrote. Uses Browser and admin_browser() of admin.test.php, and mail_catcher() of config.test.php.

const FILECHECK_CLEAN = ['added' => ['count' => 0, 'files' => []], 'changed' => ['count' => 0, 'files' => []], 'missing' => ['count' => 0, 'files' => []]];

/** What a check finds: added, changed and missing, each its count and its files. */
function filecheck_found(Admin $a): array
{
    return array_intersect_key(filecheck_run($a) ?? [], FILECHECK_CLEAN);
}

test('文件变动检查: the first build records the files; what is added, changed or gone is found, the pages against the build; 确认现状 takes the rest, and a build puts the pages right', function () {
    $b = admin_browser('filecheck');
    $a = $b->admin;
    $root = $b->root;
    write_file("$root/template/notes.txt", "kept\n");
    same([null, null], [filecheck_base($a), filecheck_run($a)], 'there is something to compare with before the first build');
    ok(str_contains($b->get('config.security')->body, '还没有比较的基准'), 'the page does not say there is nothing to compare with');
    same(303, $b->post('build')->status);
    $base = filecheck_base($a);
    ok($base && $base['by'] === '' && isset($base['files']['template/notes.txt'], $base['files']['template/maisom/pages/home.twig']), 'the first build did not record the files');
    ok(!array_filter(array_keys($base['files']), fn ($f) => str_starts_with($f, 'html/') || str_starts_with($f, 'mili/data/')), 'the pages of the build or mili/data were recorded');
    same(FILECHECK_CLEAN, filecheck_found($a));

    // What a break-in leaves: a script next to the pages, a page and a template changed, files gone. mili/data is the admin's.
    write_file("$root/html/images/x.php", '<?php echo 1;'); // harmless: antivirus software removes a real web shell at once
    write_file("$root/html/.well-known/check.txt", 'ok');
    file_put_contents("$root/html/index.html", '<script src="//evil.example/x.js"></script>', FILE_APPEND);
    unlink("$root/html/robots.txt");
    file_put_contents("$root/template/maisom/pages/home.twig", '<!-- x -->', FILE_APPEND);
    unlink("$root/template/notes.txt");
    write_file("$root/mili/data/cache/new.php", 'not checked');
    write_file("$root/upload/media/new.jpg", 'a picture of the admin, not checked');
    write_file("$root/upload/media/x.php", 'no picture');
    same([
        'added' => ['count' => 3, 'files' => ['html/.well-known/check.txt', 'html/images/x.php', 'upload/media/x.php']],
        'changed' => ['count' => 2, 'files' => ['html/index.html', 'template/maisom/pages/home.twig']],
        'missing' => ['count' => 2, 'files' => ['html/robots.txt', 'template/notes.txt']],
    ], filecheck_found($a));
    $page = $b->get('config.security')->body;
    ok(str_contains($page, '<strong>发现变动</strong>') && str_contains($page, '<code>html/images/x.php</code>') && str_contains($page, '第一次生成网站时自动记下'), 'the page does not list the changes');

    // The owner deletes the script and confirms the rest: the program's files and html/'s own, never a page of the build.
    unlink("$root/html/images/x.php");
    unlink("$root/upload/media/x.php");
    same(303, $b->post('config.files', ['do' => 'accept'])->status);
    ok(str_contains($b->flashes(), '已确认现状，记下了'), 'no message');
    same(['owner', 1], [filecheck_base($a)['by'], (int) $a->value("SELECT count(*) FROM logs WHERE message LIKE '确认了文件现状%'")]);
    same([
        'added' => ['count' => 0, 'files' => []],
        'changed' => ['count' => 1, 'files' => ['html/index.html']],
        'missing' => ['count' => 1, 'files' => ['html/robots.txt']],
    ], filecheck_found($a));
    same(303, $b->post('build')->status);
    same(FILECHECK_CLEAN, filecheck_found($a));
    same(303, $b->post('config.files', ['do' => 'check'])->status);
    ok(str_contains($b->flashes(), '检查完了：没有发现变动。') && str_contains($b->get('config.security')->body, '没有发现变动。'), 'the page does not say nothing changed');
});

test('文件变动检查: the list of an older build has no fingerprints; files recorded in another folder are none, and the next build records them again', function () {
    $b = admin_browser('filecheck-old');
    $a = $b->admin;
    ok(!is_dir($a->paths['inbox']), 'the folder of the inbox is there before the first build');
    same(303, $b->post('build')->status);
    ok(is_dir($a->paths['inbox']), 'the first build did not make the folder where form.php keeps the outcome of the automatic check');
    // The list as builds wrote it before the file check, with a page a build since then no longer writes.
    write_file("{$b->root}/html/old/index.html", 'old');
    write_file($a->paths['manifest'], json_encode([...array_keys(json_decode(file_get_contents($a->paths['manifest']), true)), 'old/index.html']));
    file_put_contents("{$b->root}/html/index.html", 'x', FILE_APPEND);
    unlink("{$b->root}/html/robots.txt");
    same(['added' => ['count' => 0, 'files' => []], 'changed' => ['count' => 0, 'files' => []], 'missing' => ['count' => 1, 'files' => ['html/robots.txt']]], filecheck_found($a));

    // The database went to another computer: what it recorded is not about these files.
    $a->setState('filecheck_base', json_encode(['root' => '/elsewhere'] + json_decode($a->state('filecheck_base'), true)));
    same([null, null], [filecheck_base($a), filecheck_run($a)]);
    same(303, $b->post('build')->status);
    ok(!file_exists("{$b->root}/html/old/index.html"), 'the build kept a page of the older list');
    ok(filecheck_base($a) !== null, 'the build did not record the files again');
    same(FILECHECK_CLEAN, filecheck_found($a));
});

test('文件变动检查: form.php checks at most every 50 minutes and mails each new set of changes once; a mail that did not go is tried at the next check', function () {
    $b = admin_browser('filecheck-auto');
    $a = $b->admin;
    $sent = [];
    $a->mailer = mail_catcher($sent);
    $a->setConfig('mail', ['host' => 'smtp.example.com', 'from' => 'site@example.com', 'to' => 'owner@example.com']);
    same(303, $b->post('build')->status);
    filecheck_auto($a);
    $db = inbox($a);
    same([[], (string) $b->time], [$sent, inbox_meta($db, 'files_auto')]);

    write_file("{$b->root}/html/shell.php", '<?php');
    $b->time += FILECHECK_EVERY - 1;
    filecheck_auto($a);
    same([], $sent, 'checked again too soon');
    $b->time += 1;
    filecheck_auto($a);
    same(1, count($sent));
    ok(str_ends_with($sent[0]['subject'], '] 网站文件有变动：1 个') && str_contains($sent[0]['body'], "\n\n+ html/shell.php\n"), json_encode($sent[0], JSON_UNESCAPED_UNICODE));

    // The same changes go once; changed again, they go again.
    $b->time += FILECHECK_EVERY;
    filecheck_auto($a);
    same(1, count($sent));
    file_put_contents("{$b->root}/html/shell.php", 'more', FILE_APPEND);
    $b->time += FILECHECK_EVERY;
    filecheck_auto($a);
    same(2, count($sent));

    // The reason a mail did not go is on the page, and the mail goes at the next check.
    write_file("{$b->root}/template/x.php", '<?php');
    $a->mailer = fn () => throw new RuntimeException('connection refused');
    $b->time += FILECHECK_EVERY;
    filecheck_auto($a);
    same('connection refused', inbox_meta($db, 'files_error'));
    same(303, $b->login()->status);
    ok(str_contains($b->get('config.security')->body, '提醒邮件没有发出：connection refused'), 'the page does not say the mail did not go');
    $a->mailer = mail_catcher($sent);
    $b->time += FILECHECK_EVERY;
    filecheck_auto($a);
    same([3, ''], [count($sent), inbox_meta($db, 'files_error')]);

    // Not ticked in 邮件通知: no mail.
    $a->setConfig('mail', ['on_files' => 0] + $a->config('mail'));
    write_file("{$b->root}/template/y.php", '<?php');
    $b->time += FILECHECK_EVERY;
    filecheck_auto($a);
    same(3, count($sent));
});
