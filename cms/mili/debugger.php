<?php
// What MILICMS调试器.exe asks the site. It runs this with its own PHP in the folder that holds mili/, template/ and html/.
//   php mili/debugger.php tags   the tags of its pages (tag_catalog(): snippets.php), the same for every site.
//   php mili/debugger.php check  builds the site with its theme into a scratch folder, as mili/tools/check-theme.php
//                                does without --fresh: what stops the build, or the warnings. Nothing of the site changes.
//                                Exit code 0: the site builds; 1: it does not.
//   php mili/debugger.php make <file or folder>…
//                                生成模板 (app/maker): a theme from static pages, written to cms模板 in the folder of the
//                                pages. A line for each step, then one record: RESULT, ok (1 or 0), the theme's name, its
//                                folder, the output folder, the report, columns, entries, likeness (%), the error, its
//                                fields separated by \x1F. Exit code 0: the theme builds a site; 1: it does not; 2: no theme.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/app/bootstrap.php';

$p = site_paths(dirname(__DIR__));
switch ($argv[1] ?? '') {
    case 'tags':
        echo tag_catalog();
        exit(0);
    case 'check':
        try {
            if (!is_file($p['db'])) throw new RuntimeException('还没有网站的数据库 mili/data/site.sqlite：先打开后台建好网站。');
            $db = db_open($p['db']);
            $name = theme_name(array_column($db->query("SELECT key, value FROM settings WHERE key = 'theme'")->fetchAll(), 'value', 'key'), $p['template']);
            $problems = theme_list($p['template'])[$name]['problems'] ?? ["template/$name 不存在"];
            if ($problems) throw new RuntimeException("模板 $name 不完整：\n" . implode("\n", $problems));
            $warnings = theme_trial($db, $p, $name);
            echo "可以生成：网站用模板 $name 生成没有问题，", count($warnings), " 个提醒。\n";
            foreach ($warnings as $w) echo "提醒：$w\n";
            $code = 0;
        } catch (Throwable $e) {
            echo "不能生成：{$e->getMessage()}\n";
            $code = 1;
        }
        exit($code);
    case 'make':
        require_once __DIR__ . '/app/maker/make.php';
        $paths = array_slice($argv, 2);
        try {
            if (!$paths) throw new RuntimeException('没有网页：把网页或它们所在的文件夹拖进来。');
            $r = (new TemplateMaker($paths, null, function (string $s): void { echo $s, "\n"; }))->run();
        } catch (Throwable $e) {
            echo "不能生成模板：{$e->getMessage()}\n", "RESULT\x1F0\x1F\x1F\x1F\x1F\x1F0\x1F0\x1F0\x1F", str_replace(["\x1E", "\x1F", "\n", "\r"], ' ', $e->getMessage()), "\n";
            exit(2);
        }
        $field = fn ($v) => str_replace(["\x1F", "\n", "\r"], ' ', (string) $v);
        echo 'RESULT', "\x1F", implode("\x1F", array_map($field, [$r['ok'] ? 1 : 0, $r['theme'], $r['themeDir'], $r['dir'], $r['report'],
            $r['columns'], $r['entries'], $r['likeness'], $r['error']])), "\n";
        exit($r['ok'] ? 0 : 1);
    default:
        fwrite(STDERR, "Usage: php mili/debugger.php tags|check|make <file or folder>…\n");
        exit(2);
}
