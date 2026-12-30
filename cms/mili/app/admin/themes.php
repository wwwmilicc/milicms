<?php
// 模板: the themes in template/ (theme.php), the one the site is built with, and the starter a theme brings. A theme can be
// taken away as a zip (导出), brought in as one (导入) and deleted while the site does not use it. Its templates run in the
// sandbox and its files are only what a theme has (theme_file_ok()), but its scripts run in the browser of everyone who
// opens the site, the admin too when it shares the address: only 管理员 brings one in or deletes one, as in restore_backup().
declare(strict_types=1);

const THEME_MAX_FILES = 20_000;
const THEME_MAX_BYTES = 500 << 20; // unpacked

/** What a starter holds, for the page: counted phrases such as "2 种语言"; sections count the ones below others too. */
function starter_summary(array $starter): array
{
    $count = function (array $columns) use (&$count): int {
        return count($columns) + array_sum(array_map(fn ($c) => is_array($c) ? $count((array) ($c['children'] ?? [])) : 0, $columns));
    };
    $n = [
        '种语言' => count((array) ($starter['languages'] ?? [])), '项设置' => count((array) ($starter['settings'] ?? [])), '个模型' => count((array) ($starter['models'] ?? [])),
        '个栏目' => $count((array) ($starter['columns'] ?? [])), '条内容' => count((array) ($starter['entries'] ?? [])), '个表单' => count((array) ($starter['forms'] ?? [])),
    ];
    return array_map(fn ($word, $count) => "$count $word", array_keys(array_filter($n)), array_filter($n));
}

function page_themes(Admin $a, Request $req): Response
{
    $themes = theme_list($a->paths['template']);
    foreach ($themes as $folder => &$t) $t['summary'] = $t['starter'] ? starter_summary($t['starter']) : [];
    unset($t);
    return $a->view('themes', ['themes' => $themes, 'current' => $a->theme(), 'can_change' => may_change_themes($a)] + transfer_view($req));
}

/** A message of one line: the flash shows it as a paragraph. A line that ends with ： leads into the next one. */
function one_paragraph(string $text): string
{
    return preg_replace(['/：\s*\n\s*/u', '/\s*\n\s*/'], ['：', '；'], trim($text));
}

/** The theme named in the request, when it is a theme without problems; else null, after a message. */
function chosen_theme(Admin $a, Request $req): ?array
{
    $themes = theme_list($a->paths['template']);
    $folder = $req->input('theme');
    if (!isset($themes[$folder])) {
        $a->flash('error', '没有这个模板。');
    } elseif ($themes[$folder]['problems']) {
        $a->flash('error', "模板「{$themes[$folder]['name']}」还不完整：" . implode('；', $themes[$folder]['problems']));
    } else {
        return ['folder' => $folder] + $themes[$folder];
    }
    return null;
}

/**
 * Changes the site over to a theme: first a build with it into a scratch folder; the site changes only when that
 * works, and the message says what is wrong when it does not. The pages are made again afterwards, as after any change.
 * With starter=1 the starter of the theme goes into the site first, for a theme that needs sections the site lacks:
 * both, or nothing.
 */
function do_theme_use(Admin $a, Request $req): Response
{
    $theme = chosen_theme($a, $req);
    if ($theme && $theme['folder'] === $a->theme()) {
        $a->flash('ok', '网站已经在用这个模板。');
    } elseif ($theme) {
        ['folder' => $folder, 'name' => $name] = $theme;
        $starter = $req->input('starter') === '1' ? $theme['starter'] : null;
        $warnings = $made = [];
        $use = fn () => $a->setSetting('theme', $folder);
        $try = function () use ($a, $folder, &$warnings): void { $warnings = theme_trial($a->db, $a->paths, $folder); };
        try {
            if ($starter) {
                $made = $a->change("换用模板 {$folder}，导入它的初始内容", fn () => starter_import($a->db, $starter, $a->time(), "{$a->paths['template']}/$folder", $a->paths['media'], function () use ($try, $use): void { $try(); $use(); }));
            } else {
                $try();
                $a->change("换用模板 $folder", $use);
            }
        } catch (Throwable $e) {
            $a->flash('error', "不能换成「{$name}」：用它试着生成网站没有成功，网站保持原样。" . one_paragraph($e->getMessage())
                . ($theme['starter'] && !$starter ? '。网站里可能还没有这套模板要用的栏目：勾上「同时导入它的初始内容」再试一次。' : ''));
            return Response::redirect('?r=themes');
        }
        $a->flash('ok', "已换成「{$name}」。" . ($made ? starter_made($name, $made) : '') . ($warnings ? '试生成时的提示：' . one_paragraph(implode("\n", array_slice($warnings, 0, 5))) . (count($warnings) > 5 ? '……' : '') : ''));
    }
    return Response::redirect('?r=themes');
}

/** What the import of a starter made, for the message. */
function starter_made(string $name, array $made): string
{
    return "已导入「{$name}」的初始内容，共 " . count($made) . ' 个条目：' . implode('、', array_slice($made, 0, 12)) . (count($made) > 12 ? '……' : '。');
}

/**
 * Imports the starter of the theme in use (theme.php: starter_import): what the site lacks, or nothing at all. Not that
 * of another theme: its sample news and company would only be something to delete again.
 */
function do_theme_starter(Admin $a, Request $req): Response
{
    $theme = chosen_theme($a, $req);
    if ($theme && !$theme['starter']) {
        $a->flash('error', "模板「{$theme['name']}」没有自带初始内容。");
    } elseif ($theme && $theme['folder'] !== $a->theme()) {
        $a->flash('error', "网站没有使用模板「{$theme['name']}」，不能导入它的初始内容。先使用它。");
    } elseif ($theme) {
        try {
            $made = $a->change("导入模板 {$theme['folder']} 的初始内容", fn () => starter_import($a->db, $theme['starter'], $a->time(), "{$a->paths['template']}/{$theme['folder']}", $a->paths['media']));
            $a->flash('ok', $made ? starter_made($theme['name'], $made) : '网站已经有这套模板需要的全部内容，没有导入什么。');
        } catch (UserError $e) {
            $a->flash('error', one_paragraph($e->getMessage()));
        }
    }
    return Response::redirect('?r=themes');
}

function may_change_themes(Admin $a): bool
{
    return (int) ($a->user['role_id'] ?? 0) === ADMIN_ROLE;
}

/** 导出模板: the folder of a theme as one zip, for this site or another MILICMS; only the files a theme has. */
function get_theme_zip(Admin $a, Request $req): Response
{
    $folder = $req->get('theme');
    $theme = theme_list($a->paths['template'])[$folder] ?? null;
    if (!$theme) return $a->error(404, '没有这个模板。');
    if (!class_exists(ZipArchive::class)) return $a->error(500, '服务器的 PHP 没有 zip 扩展，不能导出。请主机商打开它。');
    @set_time_limit(600);
    $file = tmp_file($a, 'zip');
    try {
        write_package($file, fn (Closure $add, Closure $tree) => $tree("{$a->paths['template']}/$folder", "$folder/", theme_file_ok(...)));
    } catch (Throwable $e) {
        @unlink($file);
        throw $e;
    }
    $a->log('backup', "导出模板 $folder");
    $version = preg_match('/^[\w.-]{1,20}\z/', $theme['version']) ? "-{$theme['version']}" : '';
    return new Response(200, '', ['Content-Type' => 'application/zip', 'Content-Disposition' => "attachment; filename=\"template-$folder$version.zip\""], $file, true);
}

/** 导入模板: the zip of the form becomes a theme more in template/. The site does not change. */
function do_theme_import(Admin $a, Request $req): Response
{
    if (!may_change_themes($a)) return $a->error(403, '只有管理员能导入和删除模板：模板里的脚本会在每个访客的浏览器里运行。');
    $parts = $req->input('uploaded') === '1' ? transfer_upload($a) : '';
    try {
        if (!class_exists(ZipArchive::class)) throw new UserError('服务器的 PHP 没有 zip 扩展，不能导入。请主机商打开它。');
        $upload = $req->files['file'][0] ?? [];
        if ($parts === '') check_upload($upload);
        [$folder, $name, $wanted, $left] = import_theme($a, $parts !== '' ? $parts : (string) $upload['tmp_name'], $parts !== '' ? $req->input('file_name') : (string) $upload['name']);
        $a->log('change', "导入模板 $folder");
        $a->flash('ok', "已导入模板「{$name}」，在 template/{$folder}/。" . ($folder !== $wanted ? "template/{$wanted}/ 已经有了，没有动它。" : '') . '网站还没有换：要用它，点「使用这个模板」。'
            . ($left ? '压缩包里另有 ' . count($left) . ' 个文件不是模板用的，没有放进去：' . implode('、', array_slice($left, 0, 5)) . (count($left) > 5 ? '……' : '。') : ''));
    } catch (UserError $e) {
        $a->flash('error', '什么都没有导入。' . one_paragraph($e->getMessage()));
    } finally {
        if ($parts !== '') {
            @unlink($parts);
            unset($a->session['transfer']);
        }
    }
    return Response::redirect('?r=themes');
}

/**
 * Puts the theme of the zip $zip, uploaded as $upload, into template/, in a folder of its own: no theme that is there
 * changes. Returns [its folder, its name, the folder it would have had, the files of the zip left out].
 */
function import_theme(Admin $a, string $zip, string $upload): array
{
    @set_time_limit(600);
    $z = new ZipArchive();
    if (@file_get_contents($zip, false, null, 0, 4) !== "PK\x03\x04" || $z->open($zip, ZipArchive::RDONLY) !== true) throw new UserError('这不是压缩包（.zip）。');
    $dir = transfer_dir($a);
    try {
        [$wanted, $files, $left] = theme_zip_files($z, $upload);
        $bytes = array_sum(array_column($files, 2));
        $free = function_exists('disk_free_space') ? @disk_free_space($dir) : false;
        if ($free !== false && $free < $bytes + (20 << 20)) throw new UserError('服务器空间不够：导入需要大约 ' . ceil($bytes / 1048576 + 20) . ' MB。');
        foreach ($files as [$i, $rel, $size]) if (!unzip_file($z, $i, "$dir/theme/$rel", $size)) throw new UserError("压缩包已经损坏，读不出 {$rel}。");
        $theme = theme_info("$dir/theme");
        if ($theme['problems']) throw new UserError('这套模板不完整：' . implode('；', $theme['problems']) . '。');
        $base = $a->paths['template'];
        for ($n = 1, $folder = $wanted; file_exists("$base/$folder"); $folder = "$wanted-$n") $n++;
        if (!move_dir("$dir/theme", "$base/$folder")) throw new UserError('放不进 template 文件夹：主机不让程序写它。请用 FTP 把模板的文件夹传进 template/。');
    } finally {
        $z->close();
        @remove_tree($dir);
    }
    filecheck_folder($a, substr("$base/$folder", strlen(filecheck_root($a)[0]) + 1));
    return [$folder, $theme['name'], $wanted, $left];
}

/**
 * What a zip of someone holds of a theme: [the folder for it, [[index, path in the theme, size], …], the names left out].
 * The theme is where its theme.json is, at any depth. Only what a theme has is taken: no program, no .htaccess.
 */
function theme_zip_files(ZipArchive $z, string $upload): array
{
    $names = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $name = str_replace('\\', '/', (string) $z->getNameIndex($i));
        if (!str_ends_with($name, '/') && !preg_match(ZIP_NOISE, $name)) $names[$i] = $name;
    }
    $at = array_values(preg_grep('#(^|/)theme\.json\z#', $names));
    if (!$at) throw new UserError('压缩包里没有 theme.json，不是一套模板。');
    if (count($at) > 1) throw new UserError('压缩包里有不止一套模板：' . implode('、', array_slice($at, 0, 5)) . '。请一套一套导入。');
    $prefix = substr($at[0], 0, -strlen('theme.json'));
    $files = $left = [];
    foreach ($names as $i => $name) {
        $rel = $prefix === '' || str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : '';
        if ($rel === '' || !theme_file_ok($rel) || preg_match('/[\x00-\x1f*?"<>|]/', $rel)) {
            $left[] = $name;
            continue;
        }
        $key = mb_strtolower($rel); // one file on Windows
        if (isset($files[$key])) throw new UserError("压缩包里有重复的文件：$name");
        $files[$key] = [$i, $rel, (int) $z->statIndex($i)['size']];
    }
    if (count($files) > THEME_MAX_FILES || array_sum(array_column($files, 2)) > THEME_MAX_BYTES) throw new UserError('模板解开后太大（超过 ' . THEME_MAX_FILES . ' 个文件或 500 MB）。');
    // Its own folder in the zip, else the zip, gives it its name.
    $name = $prefix !== '' ? basename(rtrim($prefix, '/')) : (string) preg_replace('/\.zip\z/i', '', $upload);
    $folder = trim(substr(trim((string) preg_replace('/[^a-z0-9_-]+/', '-', strtolower($name)), '-_'), 0, 40), '-_');
    return [$folder !== '' ? $folder : 'theme', array_values($files), $left];
}

/** 删除模板: a theme the site does not use, with everything in its folder. */
function do_theme_delete(Admin $a, Request $req): Response
{
    if (!may_change_themes($a)) return $a->error(403, '只有管理员能导入和删除模板：模板里的脚本会在每个访客的浏览器里运行。');
    $folder = $req->input('theme');
    $theme = theme_list($a->paths['template'])[$folder] ?? null; // one that is not complete as well
    try {
        if (!$theme) throw new UserError('没有这个模板。');
        delete_theme($a, $folder);
        $a->log('change', "删除模板 $folder");
        $a->flash('ok', "已删除模板「{$theme['name']}」（template/{$folder}/）。");
    } catch (UserError $e) {
        $a->flash('error', $e->getMessage());
    }
    return Response::redirect('?r=themes');
}

function delete_theme(Admin $a, string $folder): void
{
    $base = $a->paths['template'];
    // What a link leads to is not the theme's: it may be another site.
    if (realpath("$base/$folder") !== realpath($base) . DIRECTORY_SEPARATOR . $folder) throw new UserError("template/{$folder} 是一个链接，请用 FTP 删除。");
    $lock = fopen($a->paths['lock'], 'c'); // a build, or the trial of a change to this theme, may be reading it
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException("Cannot lock {$a->paths['lock']}");
    try {
        if ($folder === $a->theme()) throw new UserError('这个模板正在使用，不能删除。先换用别的模板，再删除它。');
        // Out of template/ in one step: a folder with a file someone has open stays whole.
        $dir = transfer_dir($a);
        $moved = move_dir("$base/$folder", "$dir/theme");
        @remove_tree($dir);
        if (!$moved) throw new UserError("没能删除 template/{$folder}/：可能有人正在打开里面的文件，或者主机不让程序改它。请过一会儿再试，或者用 FTP 删除。");
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    filecheck_folder($a, substr("$base/$folder", strlen(filecheck_root($a)[0]) + 1));
}
