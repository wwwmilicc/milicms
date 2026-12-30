<?php
// 导出 and 导入 of 内容: every entry of a list (产品, 新闻, …), or every single page (单页), in one zip, for this site or
// another MILICMS. In the zip: content.json says what it holds (the model and its fields, the languages, the columns the
// entries are in), entries/0001-<slug>.json is one entry with its texts in every language, its SEO and its settings, and
// media/ has its pictures, those inside the texts too. An import takes the zip for what anyone may have written: every
// name, text and picture passes what the forms of the admin ask, and it is all or nothing.
declare(strict_types=1);

const TRANSFER_FORMAT = 'milicms-content';
const TRANSFER_VERSION = 1;
const TRANSFER_MAX_ZIP = 1 << 30;         // a bigger one is not taken
const TRANSFER_MAX_ENTRY = 8 << 20;       // the texts of one entry
const TRANSFER_PART = 1 << 20;            // a bigger file comes in parts (admin.js) a little smaller than this, all that Nginx takes unless told otherwise
const TRANSFER_SAME = ['skip', 'replace', 'copy']; // what an import does with an address the site has: 跳过, 覆盖, 两条都留

// ---- 导出 ----

/** GET entries.export: the entries of the model asked for. */
function get_entries_zip(Admin $a, Request $req): Response
{
    $model = array_column(list_models($a), null, 'key')[$req->get('model')] ?? null;
    if (!$model) return $a->error(404, '没有这个模型，可能已经删除了。');
    return send_content_zip($a, "m.kind = 'list' AND m.id = {$model['id']}", $model['name'], $model['key'], back_to_entries($req));
}

/** GET pages.export: every single page. */
function get_pages_zip(Admin $a, Request $req): Response
{
    return send_content_zip($a, "m.kind = 'single'", '单页', 'pages', Response::redirect('?r=pages'));
}

/** The zip of the entries of the models $which (SQL) to download, named after them; $none when there are none. */
function send_content_zip(Admin $a, string $which, string $name, string $plain, Response $none): Response
{
    if (!class_exists(ZipArchive::class)) return $a->error(500, '服务器的 PHP 没有 zip 扩展，不能导出。请主机商打开它。');
    @set_time_limit(600);
    $file = tmp_file($a, 'zip');
    $n = write_content_zip($a, $which, $file);
    if (!$n) {
        $a->flash('error', '这里还没有内容，没有可以导出的。');
        return $none;
    }
    $a->log('backup', "导出内容（{$name}）：$n 条");
    $stamp = date('Ymd-His');
    return new Response(200, '', ['Content-Type' => 'application/zip',
        'Content-Disposition' => "attachment; filename=\"content-$plain-$stamp.zip\"; filename*=UTF-8''" . rawurlencode("$name-$stamp.zip")], $file, true);
}

/** Writes the zip $file of the entries of the models $which (SQL), in the order of the site's columns; returns how many. */
function write_content_zip(Admin $a, string $which, string $file): int
{
    $rank = array_flip(array_column(column_tree($a), 'id'));
    $rows = $a->all("SELECT e.*, c.slug AS col, m.id AS model_id, m.key AS model, m.kind FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE $which");
    if (!$rows) return 0;
    usort($rows, fn ($x, $y) => [$rank[$x['column_id']] ?? PHP_INT_MAX, $x['sort'], $x['id']] <=> [$rank[$y['column_id']] ?? PHP_INT_MAX, $y['sort'], $y['id']]);
    $fields = $models = [];
    foreach ($a->all("SELECT m.id, m.key, m.name, m.kind FROM models m WHERE $which ORDER BY m.sort, m.id") as $m) {
        $of = model_fields($a, (int) $m['id']);
        foreach ($of as $f) $fields[$f['id']] = $f;
        $models[] = ['key' => $m['key'], 'name' => $m['name'], 'kind' => $m['kind'], 'fields' => array_map(fn ($f) => ['key' => $f['key'], 'name' => $f['name'], 'type' => $f['type'], 'lang_mode' => $f['lang_mode']], $of)];
    }
    $columns = columns_export_data($a);
    $json = fn (array $v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    $dir = transfer_dir($a);
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CREATE | ZipArchive::EXCL) !== true) throw new RuntimeException("Cannot create $file");
    try {
        $zip->addFromString('content.json', $json(['format' => TRANSFER_FORMAT, 'version' => TRANSFER_VERSION, 'made_with' => 'MILICMS ' . milicms_version(), 'exported_at' => $a->time(),
            'languages' => $columns['languages'], 'models' => $models, 'columns' => prune_columns($columns['columns'], array_flip(array_column($rows, 'col')))]));
        $media = [];
        foreach ($rows as $i => $e) {
            $out = ['slug' => $e['slug'], 'model' => $e['model'], 'column' => $e['col'], 'status' => $e['status'], 'date' => $e['date'], 'pinned' => (bool) $e['pinned'], 'featured' => (bool) $e['featured'],
                'template' => $e['template'], 'created_at' => $e['created_at'], 'values' => [], 'photos' => [], 'seo' => []];
            foreach ($a->all('SELECT field_id, lang, value FROM entry_values WHERE entry_id = ? ORDER BY field_id, lang', [$e['id']]) as $v) {
                $f = $fields[$v['field_id']] ?? null;
                if (!$f) continue;
                $out['values'][$f['key']][$v['lang'] === '' ? 'same' : $v['lang']] = $v['value'];
                if ($f['type'] === 'richtext') foreach (text_media($v['value']) as $p) $media[$p] = true;
            }
            foreach ($a->all('SELECT em.field_id, m.file FROM entry_media em JOIN media m ON m.id = em.media_id WHERE em.entry_id = ? ORDER BY em.field_id, em.sort, m.id', [$e['id']]) as $p) {
                if (!isset($fields[$p['field_id']])) continue;
                $out['photos'][$fields[$p['field_id']]['key']][] = $p['file'];
                $media[$p['file']] = true;
            }
            // The SEO of a single page is that of its column (栏目设置).
            $seo = $e['kind'] === 'single' ? $a->all('SELECT lang, seo_title AS title, seo_keywords AS keywords, seo_description AS description FROM column_i18n WHERE column_id = ?', [$e['column_id']])
                : $a->all('SELECT * FROM entry_seo WHERE entry_id = ?', [$e['id']]);
            foreach ($seo as $r) {
                $texts = array_filter(array_intersect_key($r, array_flip(SEO_TEXTS)), fn ($t) => $t !== '');
                if ($texts) $out['seo'][$r['lang']] = $texts;
            }
            // From files, not from memory: a thousand entries are more than a host gives PHP.
            write_file("$dir/$i.json", $json($out));
            $zip->addFile("$dir/$i.json", sprintf('entries/%04d-%s.json', $i + 1, $e['slug']));
        }
        foreach (array_keys($media) as $f) {
            $f = (string) $f;
            if (!preg_match(MEDIA_FILE, $f) || !is_file("{$a->paths['media']}/$f")) continue; // gone from the server: the site does not show it either
            $zip->addFile("{$a->paths['media']}/$f", "media/$f");
            $zip->setCompressionName("media/$f", ZipArchive::CM_STORE);
        }
        if (!$zip->close()) throw new RuntimeException("Cannot write $file");
    } catch (Throwable $e) {
        @unlink($file);
        throw $e;
    } finally {
        remove_tree($dir);
    }
    return count($rows);
}

/** The tree of columns_export_data() with only the columns whose slug is a key of $keep, and those above them. */
function prune_columns(array $tree, array $keep): array
{
    $out = [];
    foreach ($tree as $c) {
        $below = prune_columns($c['children'] ?? [], $keep);
        if (!isset($keep[$c['slug']]) && !$below) continue;
        unset($c['children']);
        $out[] = $c + ($below ? ['children' => $below] : []);
    }
    return $out;
}

/** An empty folder in mili/data for the files of an export or an import; what one cut off long ago left goes. */
function transfer_dir(Admin $a): string
{
    $data = dirname($a->paths['db']);
    foreach (glob("$data/transfer-*", GLOB_ONLYDIR) ?: [] as $old) if (filemtime($old) < time() - 3600) @remove_tree($old);
    $dir = "$data/transfer-" . bin2hex(random_bytes(6));
    mkdir($dir, 0777, true);
    return $dir;
}

// ---- 导入 ----

/** What the dialog of 导入 (macro content_import) needs: whether it is open, and how much of a file one request may bring. */
function transfer_view(Request $req): array
{
    $limits = array_filter([ini_parse_quantity((string) ini_get('upload_max_filesize')), ini_parse_quantity((string) ini_get('post_max_size'))], fn ($n) => $n > 0);
    return ['import_open' => $req->get('import') === '1', 'part_size' => max(256 << 10, min([TRANSFER_PART, ...$limits]) - (64 << 10))]; // the rest of the form takes some too
}

/** The file that comes in parts for this session; '' while there is none. */
function transfer_upload(Admin $a): string
{
    $token = $a->session['transfer'] ?? '';
    return is_string($token) && preg_match('/^[0-9a-f]{32}\z/', $token) ? dirname($a->paths['db']) . "/upload-$token" : '';
}

/**
 * POST entries.part, pages.part (admin.js): the next part of a zip that is bigger than the host takes at once. at is
 * where it goes: 0 begins a new file, any other must be the end of what is there. Answers in JSON with the size it has.
 */
function do_transfer_part(Admin $a, Request $req): Response
{
    $upload = $req->files['part'][0] ?? null;
    try {
        if (!$upload) throw new UserError('没有选择文件。');
        check_upload($upload);
        $at = $req->input('at');
        if ($at === '0') {
            $data = dirname($a->paths['db']);
            foreach (glob("$data/upload-*") ?: [] as $old) if (is_file($old) && filemtime($old) < time() - 6 * 3600) @unlink($old); // never finished
            if (($old = transfer_upload($a)) !== '') @unlink($old);
            $a->session['transfer'] = bin2hex(random_bytes(16));
        }
        $file = transfer_upload($a);
        clearstatcache();
        $has = $file !== '' && is_file($file) ? filesize($file) : 0;
        if ($file === '' || $at !== (string) $has) throw new UserError('上传断了，请重新选择文件再试。');
        if ($has + filesize((string) $upload['tmp_name']) > TRANSFER_MAX_ZIP) throw new UserError('压缩包太大了，最多 1 GB。');
        $in = fopen((string) $upload['tmp_name'], 'rb');
        $out = fopen($file, 'ab');
        $n = $in && $out ? stream_copy_to_stream($in, $out) : false;
        if ($in) fclose($in);
        if ($out && !fclose($out)) $n = false;
        if ($n !== filesize((string) $upload['tmp_name'])) throw new UserError('文件写不进去，可能是服务器空间不够。');
        return Response::json(['size' => $has + $n]);
    } catch (UserError $e) {
        return Response::json(['error' => Translator::for($a->uiLang())->message($e->getMessage())]);
    }
}

function do_entries_import(Admin $a, Request $req): Response
{
    $model = array_column(list_models($a), null, 'key')[$req->get('model')] ?? null;
    if (!$model) return $a->error(404, '没有这个模型，可能已经删除了。');
    import_upload($a, $req, [$model], $model['name']);
    return Response::redirect('?' . http_build_query(['r' => 'entries', 'model' => $model['key']]));
}

function do_pages_import(Admin $a, Request $req): Response
{
    import_upload($a, $req, $a->all("SELECT id, key, name FROM models WHERE kind = 'single' ORDER BY sort, id"), '单页');
    return Response::redirect('?r=pages');
}

/** Imports the zip of the form into the models $models (all of one kind), called $name, and says what came of it. */
function import_upload(Admin $a, Request $req, array $models, string $name): void
{
    $parts = $req->input('uploaded') === '1' ? transfer_upload($a) : '';
    try {
        if (!class_exists(ZipArchive::class)) throw new UserError('服务器的 PHP 没有 zip 扩展，不能导入。请主机商打开它。');
        if ($parts === '') check_upload($req->files['file'][0] ?? []);
        $same = $req->input('same');
        $r = import_content($a, $parts !== '' ? $parts : (string) $req->files['file'][0]['tmp_name'], $models, $name, in_array($same, TRANSFER_SAME, true) ? $same : 'skip', (int) $req->input('to'));
        $a->flash('ok', $r);
    } catch (UserError $e) {
        $a->flash('error', '什么都没有导入。' . one_paragraph($e->getMessage()));
    } finally {
        if ($parts !== '') {
            @unlink($parts);
            unset($a->session['transfer']);
        }
    }
}

/** The pictures and attachments of a zip as an import takes them: each checked, kept once, and waiting in $dir until the texts are saved. */
final class ImportPhotos
{
    /** @var array<string, array{file: string, width: int, height: int, id?: int, size?: int, sha256?: string}|null> name in the zip => the picture on this site */
    private array $got = [];
    /** @var array<string, array<string, array>> sha256 => the pictures of this site with this content that no picture of the zip stands for yet, by file */
    private array $known = [];
    /** @var array<string, array> the new ones, by the name they get */
    public array $new = [];

    /** $names: zip_files() of the zip $zip. */
    public function __construct(public readonly Admin $a, private readonly ZipArchive $zip, private readonly array $names, private readonly string $dir)
    {
        mkdir("$dir/media");
        foreach ($a->all('SELECT id, file, width, height, sha256 FROM media WHERE width > 0') as $m) $this->known[$m['sha256']][$m['file']] = $m;
    }

    /** The picture the zip has as media/$name, or null when it has none; a new one gets the name $prefix-….webp. */
    public function get(string $name, string $prefix): ?array
    {
        if (array_key_exists($name, $this->got)) return $this->got[$name];
        $at = $this->names[mb_strtolower("media/$name")] ?? null;
        if (!$at) return $this->got[$name] = null;
        if ($at[2] > UPLOAD_MAX_BYTES) throw new UserError("压缩包里的 {$at[1]}：图片不能超过 20 MB。");
        $tmp = "{$this->dir}/photo";
        file_put_contents($tmp, zip_text($this->zip, $at));
        $sum = hash_file('sha256', $tmp);
        // One the site has is used again: under its own name first, else any that is no other picture of the zip by its name.
        $same = $this->known[$sum] ?? [];
        $has = $same[$name] ?? array_values(array_filter($same, fn ($m) => !isset($this->names[mb_strtolower("media/{$m['file']}")])))[0] ?? null;
        if ($has && is_file("{$this->a->paths['media']}/{$has['file']}")) {
            unset($this->known[$sum][$has['file']]);
            return $this->got[$name] = $has;
        }
        try {
            $img = plain_webp($tmp) ? $this->keep($tmp, $prefix, $sum) : save_image(['name' => basename($name), 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK], "{$this->dir}/media", $prefix);
        } catch (UserError $e) {
            throw new UserError("压缩包里的 {$at[1]}：{$e->getMessage()}");
        }
        return $this->got[$name] = $this->new[$img['file']] = $img;
    }

    /** The attachment the zip has as media/$name, or null when it has none: the site's own when that is the same file, else a new one below files/. */
    public function file(string $name): ?array
    {
        if (array_key_exists($name, $this->got)) return $this->got[$name];
        $at = $this->names[mb_strtolower("media/$name")] ?? null;
        if (!$at) return $this->got[$name] = null;
        if ($at[2] > UPLOAD_MAX_BYTES) throw new UserError("压缩包里的 {$at[1]}：附件不能超过 20 MB。");
        $tmp = "{$this->dir}/file";
        file_put_contents($tmp, zip_text($this->zip, $at));
        foreach ($this->a->all("SELECT id, file, width, height, sha256 FROM media WHERE sha256 = ? AND file LIKE 'files/%'", [hash_file('sha256', $tmp)]) as $has) {
            if (is_file("{$this->a->paths['media']}/{$has['file']}")) return $this->got[$name] = $has;
        }
        try {
            $file = save_file(['name' => basename($name), 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK], "{$this->dir}/media", preg_replace('/-[0-9a-f]{8}\z/', '', pathinfo($name, PATHINFO_FILENAME)));
        } catch (UserError $e) {
            throw new UserError("压缩包里的 {$at[1]}：{$e->getMessage()}");
        }
        return $this->got[$name] = $this->new[$file['file']] = $file;
    }

    /** A picture this system made before stays as it is: made again each time, it would lose a little each time. */
    private function keep(string $tmp, string $prefix, string $sum): array
    {
        [$w, $h] = getimagesize($tmp);
        $prefix = trim(preg_replace('/[^a-z0-9-]+/', '-', strtolower($prefix)), '-') ?: 'image';
        do {
            $file = "$prefix-" . bin2hex(random_bytes(4)) . '.webp';
        } while (file_exists("{$this->dir}/media/$file") || file_exists("{$this->a->paths['media']}/$file"));
        copy_file($tmp, "{$this->dir}/media/$file");
        return ['file' => $file, 'width' => $w, 'height' => $h, 'size' => filesize($tmp), 'sha256' => $sum];
    }

    /** Puts the new pictures into the media folder and its table; their ids by file. $moved gets the files, for whoever undoes it. */
    public function place(array &$moved): array
    {
        $ids = [];
        foreach ($this->new as $file => $img) {
            $to = "{$this->a->paths['media']}/$file";
            if (!is_dir(dirname($to))) mkdir(dirname($to), 0777, true);
            if (file_exists($to) || !rename("{$this->dir}/media/$file", $to)) throw new RuntimeException("Cannot write $to");
            $moved[] = $file;
            $ids[$file] = $this->a->addMedia($img);
        }
        return $ids;
    }
}

/** The text of the file zip_files() has at $at. */
function zip_text(ZipArchive $z, array $at): string
{
    [$i, $name, $size] = $at;
    $text = $size === 0 ? '' : $z->getFromIndex($i, $size + 1); // more than the zip said is caught too
    if ($text === false || strlen($text) !== $size) throw new UserError("压缩包已经损坏，读不出 {$name}。");
    return $text;
}

/** The JSON object at $at of the zip. */
function zip_json(ZipArchive $z, array $at): array
{
    if ($at[2] > TRANSFER_MAX_ENTRY) throw new UserError("压缩包里的 {$at[1]} 太大了。");
    $v = json_decode(zip_text($z, $at), true, 64);
    if (!is_array($v)) throw new UserError("压缩包里的 {$at[1]} 不是「导出」写的文件。");
    return $v;
}

/** $v[$k] when it is a text, else ''. */
function text_at(array $v, string $k): string
{
    return is_string($v[$k] ?? null) ? $v[$k] : '';
}

/**
 * Imports the zip $file into the models $models ([{id, key, name}], 单页: all of its kind). $same: what happens to an
 * entry whose address the site has (TRANSFER_SAME); $to: the column all go into, 0 for the one each is in, made when
 * the site lacks it. Returns what to tell the owner; throws UserError, and nothing has changed, when something is wrong.
 */
function import_content(Admin $a, string $file, array $models, string $name, string $same, int $to): string
{
    @set_time_limit(600);
    $models = array_column($models, null, 'key');
    $single = !$models || $a->value('SELECT kind FROM models WHERE id = ?', [reset($models)['id']]) === 'single';
    if ($single && $same === 'copy') $same = 'skip'; // a page is its column: there is no second one
    $target = $to && !$single ? $a->one('SELECT id, slug FROM columns WHERE id = ? AND model_id = ?', [$to, reset($models)['id']]) : null;
    if ($to && !$single && !$target) throw new UserError('没有这个栏目，可能已经删除了。请重新选择放到哪个栏目。');
    $z = new ZipArchive();
    if (@file_get_contents($file, false, null, 0, 4) !== "PK\x03\x04" || $z->open($file, ZipArchive::RDONLY) !== true) throw new UserError('这不是「导出」做的压缩包（.zip）。');
    $dir = transfer_dir($a);
    try {
        $total = 0;
        $names = zip_files($z, 'content.json', fn (string $rel) => preg_match('#^entries/[a-z0-9-]+\.json\z#', $rel)
            || (str_starts_with($rel, 'media/') && preg_match(MEDIA_FILE, substr($rel, 6))), '压缩包', '这不是「导出」做的压缩包：里面没有 content.json。', $total);
        $free = function_exists('disk_free_space') ? @disk_free_space($dir) : false;
        if ($free !== false && $free < $total + 50 * 1024 * 1024) throw new UserError('服务器空间不够：导入需要大约 ' . ceil($total / 1048576 + 50) . ' MB。');
        $info = zip_json($z, $names['content.json']);
        if (text_at($info, 'format') !== TRANSFER_FORMAT) throw new UserError('这不是「导出」做的压缩包：里面没有 content.json。');
        if (($info['version'] ?? 0) !== TRANSFER_VERSION) throw new UserError('这个压缩包来自更新版本的 MILICMS，请先升级这个网站的程序。');
        $list = fn (array $v, string $k) => array_filter(is_array($v[$k] ?? null) ? $v[$k] : [], 'is_array');
        $theirs = array_column($list($info, 'models'), null, 'key');
        foreach ($theirs as $key => $m) {
            if (isset($models[$key])) continue;
            $called = mb_substr(one_line(text_at($m, 'name')), 0, 40) ?: $key;
            throw new UserError($a->value('SELECT 1 FROM models WHERE key = ?', [(string) $key]) ? "压缩包里是「{$called}」的内容，不是「{$name}」的。请到「{$called}」的列表里导入。"
                : "压缩包里是「{$called}」的内容，这个网站还没有代号是 {$key} 的模型。请先在「模型」里新增它。");
        }
        if (!$theirs) throw new UserError('这不是「导出」做的压缩包：里面没有 content.json。');

        $langs = array_column($a->languages(), 'code');
        $enabled = array_column(array_filter($a->languages(), fn ($l) => $l['enabled']), 'code');
        $first = text_at(array_values($list($info, 'languages'))[0] ?? [], 'code');
        $fields = $lost = [];
        foreach ($models as $key => $m) {
            $fields[$key] = array_column(model_fields($a, (int) $m['id']), null, 'key');
            foreach (isset($theirs[$key]) ? $list($theirs[$key], 'fields') : [] as $f) {
                if (!isset($fields[$key][text_at($f, 'key')])) $lost[] = mb_substr(one_line(text_at($f, 'name')), 0, 40) ?: text_at($f, 'key');
            }
        }
        $photos = new ImportPhotos($a, $z, $names, $dir);
        $templates = theme_pages($a);
        $notes = ['lost' => array_unique($lost), 'filled' => [], 'bad' => [], 'template' => []];
        $count = ['add' => 0, 'replace' => 0, 'skip' => 0, 'taken' => []];
        $seen = $need = [];
        $todo = 0;
        foreach ($names as $at) {
            if (!str_starts_with($at[1], 'entries/')) continue;
            $e = zip_json($z, $at);
            $slug = text_at($e, 'slug');
            $model = $models[text_at($e, 'model')] ?? throw new UserError("压缩包里的 {$at[1]} 不是「导出」写的文件。");
            $column = text_at($e, 'column');
            if (!preg_match('/^[a-z0-9-]{1,200}\z/', $slug) || !preg_match('/^[a-z0-9-]{1,200}\z/', $column) || isset($seen[$slug])) throw new UserError("压缩包里的 {$at[1]} 不是「导出」写的文件。");
            $seen[$slug] = true;
            // What is at this address now: an entry of the model (a single page is at that of its column), or something else.
            $old = $a->one('SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id WHERE e.slug = ? AND c.model_id = ?', [$slug, $model['id']]);
            $taken = !$old && ($a->value('SELECT 1 FROM entries WHERE slug = ? UNION ALL SELECT 1 FROM columns WHERE slug = ?', [$slug, $slug]));
            if (($old || $taken) && $same === 'copy') {
                for ($n = 2; isset($seen["$slug-$n"]) || slug_taken($a, "$slug-$n", 'entries', 0); $n++);
                $slug = "$slug-$n";
                $seen[$slug] = true;
                $e['status'] = 'draft';
                $old = null;
            } elseif ($taken) {
                $count['taken'][] = $slug;
                continue;
            } elseif ($old && $same === 'skip') {
                $count['skip']++;
                continue;
            }
            if ($target) $column = $target['slug'];
            elseif ($single) {
                $column = $slug;
                if (!$old) $need[$column] = $model['key'];
            } else {
                $has = $a->one('SELECT model_id FROM columns WHERE slug = ?', [$column]);
                if ($has && $has['model_id'] !== $model['id']) throw new UserError("{$slug} 原来在栏目 {$column} 里，这个网站的栏目 {$column} 是别的模型。请在「放到哪个栏目」里选一个。");
                if (!$has) $need[$column] = $model['key'];
            }
            $count[$old ? 'replace' : 'add']++;
            $row = import_entry($e, $fields[$model['key']], $langs, $enabled, $first, $photos, $slug, $notes);
            if (!in_array($row['template'], ['', ...$templates], true)) {
                $notes['template'][$row['template']] = true;
                $row['template'] = '';
            }
            // Only what the zip's model has is replaced; a field it does not know keeps its value.
            $row += ['id' => (int) ($old['id'] ?? 0), 'slug' => $slug, 'model' => $model['key'], 'column' => $column,
                'fields' => array_column(array_intersect_key($fields[$model['key']], array_flip(array_map(fn ($f) => text_at($f, 'key'), $list($theirs[$model['key']] ?? [], 'fields')))), 'id')];
            write_file("$dir/" . $todo++ . '.json', json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }
        if (!$todo) return '压缩包里的内容网站上都有了，没有导入什么。' . ($count['skip'] ? '想换成压缩包里的，导入时在「网址名已经有的」里选「覆盖」。' : '') . import_notes($count, $notes, []);

        $made = [];
        $columns = $need ? missing_columns($a, prune_columns(checked_columns($info['columns'] ?? null), $need), $need) : [];
        if ($count['replace']) backup_db($a->db, $a->paths['backups']); // what is replaced can be looked up there
        $moved = [];
        try {
            $files = $a->change("导入内容（{$name}）：新增 {$count['add']} 条，覆盖 {$count['replace']} 条", function () use ($a, $dir, $todo, $columns, $photos, $langs, $first, $single, &$made, &$moved, &$notes) {
                $before = check_site(load_site($a->db));
                foreach ($columns as [$c, $parent]) {
                    $at = "栏目 {$c['slug']}";
                    try {
                        starter_columns($a->db, import_fill_names([$c], $langs, $first, $notes['filled']), $parent === '' ? null : (int) $a->value('SELECT id FROM columns WHERE slug = ?', [$parent]), $a->time(), $made, $at);
                    } catch (UserError $e) {
                        throw new UserError(str_replace(["starter：{$at}[0]", 'starter：'], [$at, ''], $e->getMessage()));
                    }
                }
                $ids = $photos->place($moved);
                $old = [];
                for ($i = 0; $i < $todo; $i++) {
                    $row = json_decode((string) file_get_contents("$dir/$i.json"), true);
                    array_push($old, ...with_version($a, (int) $row['id'], '导入', fn () => write_import($a, $row, $ids, $single), $old));
                }
                $problems = array_diff(check_site(load_site($a->db)), $before);
                if ($problems) throw new UserError("导入后网站还不能生成：\n" . implode("\n", array_slice($problems, 0, 12)));
                return $a->releaseMedia($old);
            });
        } catch (Throwable $e) {
            $a->deleteFiles($moved);
            throw $e;
        }
        $a->deleteFiles($files);
    } finally {
        $z->close();
        remove_tree($dir);
    }
    $pictures = count(array_filter($photos->new, fn ($f) => $f['width'] !== null));
    return "导入完成：新增 {$count['add']} 条" . ($count['replace'] ? "，覆盖 {$count['replace']} 条" : '') . ($pictures ? "，图片 $pictures 张" : '') . ($pictures < count($photos->new) ? '，附件 ' . count($photos->new) - $pictures . ' 个' : '') . '。' . import_notes($count, $notes, $made);
}

/** What else there is to say after an import: what was made, skipped, filled in and left out. */
function import_notes(array $count, array $notes, array $made): string
{
    $some = fn (array $v) => implode('、', array_slice($v, 0, 10)) . (count($v) > 10 ? '……' : '');
    $made = array_map(fn ($m) => substr($m, strlen('新建栏目 ')), array_filter($made, fn ($m) => str_starts_with($m, '新建栏目 ')));
    return ($made ? '新建了栏目 ' . $some($made) . '。' : '')
        . ($count['skip'] && ($count['add'] || $count['replace']) ? "跳过了 {$count['skip']} 条网址名已经有的。" : '')
        . ($count['taken'] ? '没有导入 ' . $some($count['taken']) . '：网址名被别的栏目或内容用了。' : '')
        . ($notes['filled'] ? '压缩包里没有 ' . implode('、', array_keys($notes['filled'])) . ' 的文字，先用 ' . implode('、', array_unique($notes['filled'])) . ' 的代替。' : '')
        . ($notes['lost'] ? '这里的模型没有 ' . $some($notes['lost']) . '，这些项目没有导入。' : '')
        . ($notes['bad'] ? '这些内容不合要求，没有填：' . $some($notes['bad']) . '。' : '')
        . ($notes['template'] ? '网站模板没有页面 ' . $some(array_map('strval', array_keys($notes['template']))) . '，用它的内容改成自动选择。' : '');
}

/** The columns of content.json as a tree starter_columns() reads; what is no column is left out. */
function checked_columns(mixed $tree, int $depth = 0): array
{
    $out = [];
    foreach (is_array($tree) && $depth < 20 ? $tree : [] as $c) {
        if (!is_array($c) || !preg_match('/^[a-z0-9-]{1,200}\z/', text_at($c, 'slug'))) continue;
        $out[] = ['children' => checked_columns($c['children'] ?? null, $depth + 1)] + $c;
    }
    return $out;
}

/**
 * The columns of the tree $tree the site lacks, those above first, each with the slug of the one above it. An account
 * may make them only when it manages columns (栏目), or single pages (单页) for those. $need: the slugs that must be there,
 * each with the code of its model.
 */
function missing_columns(Admin $a, array $tree, array $need): array
{
    $out = [];
    $walk = function (array $tree, string $parent) use ($a, &$walk, &$out): void {
        foreach ($tree as $c) {
            if (!$a->value('SELECT 1 FROM columns WHERE slug = ?', [$c['slug']])) {
                $kind = $a->value('SELECT kind FROM models WHERE key = ?', [text_at($c, 'model')]);
                if (!$a->may($kind === 'single' ? 'pages' : 'columns')) throw new UserError("这个网站没有栏目 {$c['slug']}，你的账号不能新建栏目。请在「放到哪个栏目」里选一个，或者让管理员导入。");
                $out[] = [array_diff_key($c, ['children' => 0]), $parent];
            }
            $walk($c['children'] ?? [], $c['slug']);
        }
    };
    $walk($tree, '');
    $there = array_column(array_column($out, 0), 'model', 'slug');
    foreach ($need as $slug => $model) if (($there[$slug] ?? null) !== $model) throw new UserError("这个网站没有栏目 {$slug}，压缩包里也没有它的设置。请先新建它。");
    return $out;
}

/**
 * One entry of the zip, cleaned as the form of an entry cleans it: status, date, pinned, featured, template, created_at,
 * values [[field id, lang, value]], photos [[field id, file]] and seo. Its pictures are taken into $photos on the way.
 */
function import_entry(array $e, array $fields, array $langs, array $enabled, string $first, ImportPhotos $photos, string $slug, array &$notes): array
{
    $published = text_at($e, 'status') === 'published';
    $date = text_at($e, 'date');
    $made = text_at($e, 'created_at');
    $row = ['status' => $published ? 'published' : 'draft', 'date' => field_problem(['type' => 'date'], $date) === '' ? $date : '', 'pinned' => ($e['pinned'] ?? false) === true, 'featured' => ($e['featured'] ?? false) === true,
        'template' => one_line(text_at($e, 'template')), 'created_at' => preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/', $made) ? $made : '', 'values' => [], 'photos' => [], 'seo' => []];
    $values = is_array($e['values'] ?? null) ? $e['values'] : [];
    $pictures = is_array($e['photos'] ?? null) ? $e['photos'] : [];
    foreach ($fields as $key => $f) {
        if (in_array($f['type'], PHOTO_TYPES, true)) {
            $files = array_filter(is_array($pictures[$key] ?? null) ? $pictures[$key] : [], 'is_string');
            $got = [];
            foreach ($files as $p) if ($img = $photos->get($p, $slug)) $got[$img['file']] = true;
            foreach (array_slice(array_keys($got), 0, $f['type'] === 'image' ? 1 : null) as $p) $row['photos'][] = [(int) $f['id'], (string) $p];
            continue;
        }
        $given = [];
        foreach (is_array($values[$key] ?? null) ? $values[$key] : [] as $l => $v) {
            if (!is_string($v) || $v === '') continue;
            $v = $f['type'] === 'richtext' ? import_text($v, $photos) : field_input($photos->a->db, $f, $v);
            if ($v === '') continue;
            if (field_problem($f, $v) !== '') $notes['bad']["$slug $key"] = "{$slug}（{$f['name']}）";
            else $given[(string) $l] = $v;
        }
        if (!$given) continue;
        $by = array_diff_key($given, ['same' => 0]);
        $any = isset($by[$first]) ? $first : (string) array_key_first($by); // the language whose text stands in for one that has none
        if ($f['lang_mode'] === 'shared' || !$by) {
            $value = $given['same'] ?? $by[$any];
            foreach ($f['lang_mode'] === 'each' ? $langs : [''] as $l) $row['values'][] = [(int) $f['id'], $l, $value];
            continue;
        }
        $none = !array_intersect_key($by, array_flip($langs)); // in none of the languages of this site
        foreach ($langs as $l) {
            $value = $by[$l] ?? '';
            if ($value === '' && ($published || $none) && in_array($l, $enabled, true)) {
                $value = $by[$any];
                $notes['filled'][$l] = $any;
            }
            if ($value !== '') $row['values'][] = [(int) $f['id'], $l, $value];
        }
    }
    foreach ($langs as $l) {
        $given = is_array($e['seo'][$l] ?? null) ? $e['seo'][$l] : [];
        $texts = seo_texts($given);
        if (implode('', $texts) !== '') $row['seo'][$l] = $texts;
    }
    return $row;
}

/**
 * A rich text of the zip with the pictures and attachments as this site has them, filtered as the editor's is; a picture
 * the zip lacks is left out, and a link to a file it lacks leads nowhere.
 */
function import_text(string $html, ImportPhotos $photos): string
{
    $known = [];
    $html = preg_replace_callback('~(<img\s[^>]*?\bsrc=")([^"]*)~i', function (array $m) use ($photos, &$known) {
        $name = text_photo(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $img = $name === '' ? null : $photos->get($name, TEXT_PHOTO);
        if (!$img) return $m[1];
        $known[$img['file']] = ['width' => $img['width'], 'height' => $img['height']];
        return $m[1] . esc(media_url($img['file']));
    }, $html);
    $html = preg_replace_callback('~(<a\s[^>]*?\bhref=")([^"]*)~i', function (array $m) use ($photos, &$known) {
        $name = text_file(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $file = $name === '' ? null : (str_starts_with($name, 'files/') ? $photos->file($name) : $photos->get($name, TEXT_PHOTO));
        if (!$file) return $m[0];
        $known[$file['file']] = ['width' => (int) $file['width'], 'height' => (int) $file['height']];
        return $m[1] . esc(media_url($file['file']));
    }, (string) $html);
    return purify_details(multi_line((string) $html), $known);
}

/** Saves a row import_entry() made, in the transaction of the import; returns the ids of the photos it no longer has. */
function write_import(Admin $a, array $r, array $media, bool $single): array
{
    $id = $r['id'];
    $column = (int) $a->value('SELECT id FROM columns WHERE slug = ?', [$single ? $r['slug'] : $r['column']]);
    if ($single && !$id) $id = (int) $a->value('SELECT id FROM entries WHERE column_id = ?', [$column]); // made with its column
    $now = $a->time();
    $old = [];
    if ($single) {
        $a->run('UPDATE entries SET status = ?, date = ?, updated_at = ? WHERE id = ?', [$r['status'], $r['date'], $now, $id]);
    } else {
        $was = $id ? $a->one('SELECT column_id, sort FROM entries WHERE id = ?', [$id]) : null;
        $sort = $was && (int) $was['column_id'] === $column ? (int) $was['sort'] : (int) $a->value('SELECT coalesce(max(sort), -1) + 1 FROM entries WHERE column_id = ?', [$column]);
        $row = [$column, $r['status'], $r['date'], (int) $r['pinned'], (int) $r['featured'], $r['template'], $sort, $now];
        if ($id) $a->run("UPDATE entries SET column_id = ?, status = ?, date = ?, pinned = ?, featured = ?, template = ?, sort = ?, updated_at = ?, publish_at = '' WHERE id = ?", [...$row, $id]);
        else $id = $a->run('INSERT INTO entries (column_id, status, date, pinned, featured, template, sort, updated_at, slug, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$row, $r['slug'], $r['created_at'] ?: $now]);
    }
    foreach ($r['fields'] as $f) {
        array_push($old, ...array_column($a->all('SELECT media_id FROM entry_media WHERE entry_id = ? AND field_id = ?', [$id, $f]), 'media_id'));
        $a->run('DELETE FROM entry_values WHERE entry_id = ? AND field_id = ?', [$id, $f]);
        $a->run('DELETE FROM entry_media WHERE entry_id = ? AND field_id = ?', [$id, $f]);
    }
    foreach ($r['values'] as [$f, $l, $v]) db_put($a->db, 'entry_values', ['entry_id' => $id, 'field_id' => $f, 'lang' => $l], ['value' => $v]);
    foreach ($r['photos'] as $k => [$f, $file]) $a->run('INSERT INTO entry_media (entry_id, field_id, media_id, sort) VALUES (?, ?, ?, ?)', [$id, $f, $media[$file] ?? $a->value('SELECT id FROM media WHERE file = ?', [$file]), $k]);
    if ($single) {
        $a->run("UPDATE column_i18n SET seo_title = '', seo_keywords = '', seo_description = '' WHERE column_id = ?", [$column]);
        foreach ($r['seo'] as $l => $texts) $a->run('UPDATE column_i18n SET seo_title = ?, seo_keywords = ?, seo_description = ? WHERE column_id = ? AND lang = ?', [...$texts, $column, $l]);
    } else {
        $a->run('DELETE FROM entry_seo WHERE entry_id = ?', [$id]);
        foreach ($r['seo'] as $l => $texts) $a->run('INSERT INTO entry_seo (entry_id, lang, ' . implode(', ', SEO_TEXTS) . ') VALUES (?, ?, ?, ?, ?)', [$id, $l, ...$texts]);
    }
    return $old;
}
