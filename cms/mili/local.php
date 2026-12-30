<?php
// Only on PHP's own server on this computer (the debugger, 启动后台.bat), which answers one request at a time: has the site
// built by a process of its own, so the admin's pages keep opening meanwhile. No host uses this file (publish_process() in
// app/admin/system.php looks); without it the build runs in the request, as on a host. The command is fixed, without a
// shell: this PHP, mili/build.php, and what build.php reads as the name of the build and the number of the account.
return static function (string $stamp, bool $all, int $user): bool {
    if (PHP_SAPI !== 'cli-server' || PHP_BINARY === '' || !function_exists('proc_open') || !preg_match('/^\d+:[0-9a-f]{8}$/D', $stamp)) return false;
    $ini = php_ini_loaded_file();
    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $run = @proc_open([PHP_BINARY, ...($ini ? ['-c', $ini] : []), '-d', 'memory_limit=' . ini_get('memory_limit'), __DIR__ . '/build.php', $all ? '--all' : '--saved', $stamp, (string) $user],
        [['file', $null, 'r'], ['file', $null, 'w'], ['file', $null, 'w']], $pipes, dirname(__DIR__), null, ['bypass_shell' => true]);
    return is_resource($run); // not closed here: that would wait for it
};
