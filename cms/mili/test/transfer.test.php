<?php
// 内容 › 导出 and 导入 (transfer.php): the entries of a list, or the single pages, in one zip, from one site to another.
declare(strict_types=1);

/** The zip a list gives, kept in a folder of the test; '' when it gives none. */
function exported(Browser $b, string $model = ''): string
{
    $res = $model === '' ? $b->get('pages.export') : $b->get('entries.export', ['model' => $model]);
    if ($res->status !== 200) return '';
    $to = scratch('zip') . '/export.zip';
    rename($res->file, $to);
    return $to;
}

/** Imports the zip with the dialog's choices; the messages after it. */
function imported(Browser $b, string $zip, string $model = '', array $choices = []): string
{
    $res = $b->post($model === '' ? 'pages.import' : 'entries.import', $model === '' ? [] : ['model' => $model], $choices, ['file' => [upload($zip)]]);
    same(303, $res->status, substr(strip_tags($res->body), 0, 500));
    return $b->flashes();
}

/** The files of a zip, name => content. */
function zip_content(string $zip): array
{
    $z = new ZipArchive();
    ok($z->open($zip) === true, "$zip does not open");
    $out = [];
    for ($i = 0; $i < $z->numFiles; $i++) $out[$z->getNameIndex($i)] = $z->getFromIndex($i);
    $z->close();
    return $out;
}

/** The zip with files changed: name => content, null to take it out, or a function that gets the decoded JSON and gives it back. */
function changed_zip(string $zip, array $changes): string
{
    $files = zip_content($zip);
    foreach ($changes as $name => $v) {
        if ($v instanceof Closure) $v = json_encode($v(json_decode($files[$name], true)), JSON_UNESCAPED_UNICODE);
        if ($v === null) unset($files[$name]);
        else $files[$name] = $v;
    }
    $to = scratch('zip') . '/changed.zip';
    $z = new ZipArchive();
    $z->open($to, ZipArchive::CREATE);
    foreach ($files as $name => $text) $z->addFromString($name, $text);
    $z->close();
    return $to;
}

/** Everything of the entries of a model that an export takes along, by slug, the pictures by what they are. */
function content_of(Admin $a, string $model): array
{
    $out = [];
    foreach ($a->all('SELECT e.*, c.slug AS col FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = ? ORDER BY c.slug, e.sort, e.id', [$model]) as $e) {
        $values = $a->all('SELECT f.key, v.lang, v.value FROM entry_values v JOIN model_fields f ON f.id = v.field_id WHERE v.entry_id = ? ORDER BY f.key, v.lang', [$e['id']]);
        foreach ($values as &$v) $v['value'] = preg_replace_callback('~/upload/media/([^"]+)~', fn ($m) => (string) $a->value('SELECT sha256 FROM media WHERE file = ?', [rawurldecode($m[1])]), js_trim($v['value'])); // as a form saves it
        $out[$e['slug']] = [array_intersect_key($e, array_flip(['col', 'status', 'date', 'pinned', 'featured', 'template', 'created_at'])), $values,
            $a->all('SELECT f.key, m.width, m.height FROM entry_media em JOIN media m ON m.id = em.media_id JOIN model_fields f ON f.id = em.field_id WHERE em.entry_id = ? ORDER BY f.key, em.sort', [$e['id']]),
            $a->all('SELECT lang, title, keywords, description FROM entry_seo WHERE entry_id = ? ORDER BY lang', [$e['id']])];
    }
    return $out;
}

/** What must be as it was after an import that was refused: the database but its log, and the files of mili/data. */
function untouched(Browser $b): array
{
    $db = db_dump($b->admin->db);
    unset($db['logs']);
    return [$db, array_filter(tree("$b->root/mili/data"), fn ($f) => !preg_match('#^(site.*\.sqlite|cache/|stats)#', $f), ARRAY_FILTER_USE_KEY)];
}

test('内容 导出 and 导入: everything of a list comes back from its zip as it was, with its pictures; what the site has is skipped, replaced or kept beside', function () {
    $b = admin_browser('transfer');
    $b->buildsOnSave(false);
    $a = $b->admin;
    $photo = scratch('png');
    $img = json_decode($b->post('editor.image', [], [], ['image' => [upload(test_png($photo))]])->body, true);
    $id = (int) $a->value("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' LIMIT 1");
    $slug = (string) $a->value('SELECT slug FROM entries WHERE id = ?', [$id]);
    $form = entry_form($a, $id);
    $form['f']['details'] = ['mode' => 'lang', 'zh' => '<p>图 <img src="' . $img['src'] . '" alt="甲"></p>', 'en' => '<p>text</p>', 'fr' => '<p>texte</p>'];
    $res = $b->post('entry', ['id' => $id], ['pinned' => '1', 'seo' => ['title' => ['zh' => '标题 SEO']]] + $form);
    same(303, $res->status, substr(strip_tags($res->body), 0, 800));
    $b->flashes();
    $before = content_of($a, 'product');
    ok(str_contains(json_encode($before[$slug][1]), hash_file('sha256', "{$a->paths['media']}/" . basename(rawurldecode(substr($img['src'], 14))))), 'the test entry has no picture in its text');

    $zip = exported($b, 'product');
    $files = zip_content($zip);
    same(count($before), count(preg_grep('#^entries/\d{4}-[a-z0-9-]+\.json$#', array_keys($files))));
    same([], array_values(array_filter(array_keys($files), fn ($f) => !preg_match('#^(content\.json|entries/.+\.json|media/.+\.(webp|jpe?g|png))$#i', $f))), 'files that do not belong there');
    ok(!preg_match('/password|owner|csrf/', implode('', array_intersect_key($files, array_flip(preg_grep('/json$/', array_keys($files)))))), 'the zip tells of the accounts');
    same([], glob(dirname($a->paths['db']) . '/{tmp-*,transfer-*}', GLOB_BRACE), 'the export leaves files');

    // All there: nothing changes, and it says so.
    $was = untouched($b);
    ok(str_contains($msg = imported($b, $zip, 'product'), '网站上都有了，没有导入什么'), $msg);
    same($was, untouched($b));

    // Deleted and brought back.
    $ids = array_column($a->all("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product'"), 'id');
    $media = (int) $a->value('SELECT count(*) FROM media');
    $b->post('entries', ['model' => 'product'], ['do' => 'delete', 'ids' => $ids]);
    $b->flashes();
    same([], content_of($a, 'product'));
    $built = $a->state('published_version');
    $msg = imported($b, $zip, 'product');
    ok(str_contains($msg, '导入完成：新增 ' . count($before) . ' 条') && !str_contains($msg, '代替') && !str_contains($msg, '不合要求'), $msg);
    same($before, content_of($a, 'product'));
    same($built, $a->state('published_version'), 'an import built the site');
    ok($a->unpublished(), 'nothing says that the site waits for 生成全站');
    same($media, (int) $a->value('SELECT count(*) FROM media'));
    foreach ($a->all('SELECT file, sha256 FROM media') as $m) same($m['sha256'], hash_file('sha256', "{$a->paths['media']}/{$m['file']}"), $m['file']);
    same(303, $b->post('build')->status);
    ok(str_contains($msg = $b->flashes(), '生成') && !str_contains($msg, '失败'), $msg);

    // 覆盖 takes what the zip has, and only pictures nothing else uses go; 两条都留 makes drafts at other addresses.
    // (A zip made now: pictures that were JPG or PNG are WebP since the import, and only the same file is known again.)
    $zip = exported($b, 'product');
    $a->run("UPDATE entry_values SET value = 'changed' WHERE entry_id = (SELECT id FROM entries WHERE slug = ?)", [$slug]);
    ok(str_contains($msg = imported($b, $zip, 'product', ['same' => 'replace']), '覆盖 ' . count($before) . ' 条') && !str_contains($msg, '图片'), $msg);
    same($before, content_of($a, 'product'));
    same($media, (int) $a->value('SELECT count(*) FROM media'), 'pictures the site has were saved again');
    same($media, count(list_files($a->paths['media'])));
    $msg = imported($b, $zip, 'product', ['same' => 'copy']);
    ok(str_contains($msg, '新增 ' . count($before) . ' 条'), $msg);
    $after = content_of($a, 'product');
    same(2 * count($before), count($after));
    same(['draft', $before[$slug][1]], [$after["$slug-2"][0]['status'], $after["$slug-2"][1]]);
    same([], glob(dirname($a->paths['db']) . '/{tmp-*,transfer-*,upload-*}', GLOB_BRACE), 'the import leaves files');
});

test('内容 导入 on another site: columns are made below those there, a language it has more gets a text, what its model or theme lacks is said; all into one column', function () {
    $from = admin_browser('transfer-from');
    $from->buildsOnSave(false);
    $zip = exported($from, 'product');
    $b = admin_browser('transfer-to');
    $b->buildsOnSave(false);
    $a = $b->admin;
    $gone = $a->one("SELECT c.id, c.slug, p.slug AS parent FROM columns c JOIN columns p ON p.id = c.parent_id JOIN entries e ON e.column_id = c.id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' AND NOT EXISTS (SELECT 1 FROM columns x WHERE x.parent_id = c.id) ORDER BY c.id DESC LIMIT 1");
    $b->post('entries', ['model' => 'product'], ['do' => 'delete', 'ids' => array_column($a->all('SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = \'product\''), 'id')]);
    // One column with entries is gone here, one language more is there, a field of the zip's model is not.
    $a->run('DELETE FROM columns WHERE id = ?', [$gone['id']]);
    $a->run("INSERT INTO languages (code, name, short, hreflang, html_lang, og_locale, sort, enabled) VALUES ('es', 'Español', 'ES', 'es', 'es', 'es_ES', 9, 0)");
    $lost = $a->one("SELECT f.id, f.name FROM model_fields f JOIN models m ON m.id = f.model_id WHERE m.key = 'product' AND f.type = 'text' AND f.key <> 'title' LIMIT 1");
    $a->run('DELETE FROM model_fields WHERE id = ?', [$lost['id']]);
    $b->flashes();
    $first = json_decode(zip_content($zip)['content.json'], true)['languages'][0]['code'];
    $names = array_values(preg_grep('#^entries/#', array_keys(zip_content($zip))));
    $odd = changed_zip($zip, [$names[0] => fn ($e) => ['template' => 'no-such-page'] + $e, $names[1] => fn ($e) => ['status' => 'draft', 'date' => 'soon', 'created_at' => 'x'] + $e]);
    $msg = imported($b, $odd, 'product');
    ok(str_contains($msg, "新建了栏目 {$gone['slug']}") && str_contains($msg, $lost['name']) && str_contains($msg, 'no-such-page'), $msg);
    same($gone['parent'], $a->value('SELECT p.slug FROM columns c JOIN columns p ON p.id = c.parent_id WHERE c.slug = ?', [$gone['slug']]));
    same(count($names), count(content_of($a, 'product')));
    $e = json_decode(zip_content($odd)[$names[1]], true);
    same(['draft', ''], array_values($a->one('SELECT status, date FROM entries WHERE slug = ?', [$e['slug']])));

    // With the language on, a published entry needs a text in it: the one of the zip's first language, and the message says so.
    $a->run("UPDATE languages SET enabled = 1 WHERE code = 'es'");
    foreach ($a->all('SELECT id FROM columns') as $c) $a->run("INSERT OR IGNORE INTO column_i18n (column_id, lang, name) VALUES (?, 'es', 'X')", [$c['id']]);
    $title = fn (string $slug, string $l) => $a->value("SELECT v.value FROM entry_values v JOIN model_fields f ON f.id = v.field_id JOIN entries e ON e.id = v.entry_id WHERE f.key = 'title' AND e.slug = ? AND v.lang = ?", [$slug, $l]);
    $one = json_decode(zip_content($zip)[$names[0]], true);
    $msg = imported($b, $zip, 'product', ['same' => 'replace', 'to' => (string) $a->value('SELECT id FROM columns WHERE slug = ?', [$gone['slug']])]);
    ok(str_contains($msg, "没有 es 的文字，先用 $first 的代替"), $msg);
    same($one['values']['title'][$first], $title($one['slug'], 'es'));
    same([$gone['slug']], array_values(array_unique(array_column(array_column(content_of($a, 'product'), 0), 'col'))), 'not all are in the column chosen');

    // An account that may not make columns: refused, unless it chooses a column that is there.
    $b->post('entries', ['model' => 'product'], ['do' => 'delete', 'ids' => array_column($a->all('SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id WHERE c.slug = ?', [$gone['slug']]), 'id')]);
    $a->run('DELETE FROM columns WHERE slug = ?', [$gone['slug']]);
    $a->run("INSERT INTO roles (name, menus, created_at) VALUES ('编辑', 'entries', 'x')");
    $a->run("INSERT INTO users (username, password_hash, created_at, role_id) VALUES ('writer', ?, 'x', ?)", [password_hash('correct horse battery', PASSWORD_DEFAULT), (int) $a->value('SELECT max(id) FROM roles')]);
    $b->session = [];
    same(303, $b->login('writer')->status);
    $b->flashes();
    $was = untouched($b);
    ok(str_contains($msg = imported($b, $zip, 'product'), '你的账号不能新建栏目'), $msg);
    same($was, untouched($b));
    same(403, $b->get('pages.export')->status);
    same(403, $b->post('pages.import', [], [], ['file' => [upload($zip)]])->status);
    same(403, $b->post('pages.part', [], ['at' => '0'], ['part' => [upload($zip)]])->status);
    $any = (int) $a->value("SELECT c.id FROM columns c JOIN models m ON m.id = c.model_id WHERE m.key = 'product' LIMIT 1");
    ok(str_contains($msg = imported($b, $zip, 'product', ['to' => (string) $any]), '导入完成'), $msg);
});

test('单页 导出 and 导入: a page with its texts and the SEO of its column, made again where it is missing; its own zip only', function () {
    $b = admin_browser('transfer-pages');
    $b->buildsOnSave(false);
    $a = $b->admin;
    $c = $a->one("SELECT c.id, c.slug, m.key, e.id AS entry FROM columns c JOIN models m ON m.id = c.model_id JOIN entries e ON e.column_id = c.id WHERE m.kind = 'single' ORDER BY c.id LIMIT 1");
    $a->run("UPDATE column_i18n SET seo_title = 'S ' || lang WHERE column_id = ?", [$c['id']]);
    $a->run("UPDATE entries SET status = 'draft' WHERE id = ?", [$c['entry']]);
    $before = content_of($a, $c['key']);
    $texts = $a->all('SELECT lang, name, intro, seo_title FROM column_i18n WHERE column_id = ? ORDER BY lang', [$c['id']]);
    $zip = exported($b);
    $order = array_column($a->all('SELECT slug FROM columns WHERE parent_id IS NULL AND id <> ? ORDER BY sort, id', [$c['id']]), 'slug');
    $b->post('column.delete', ['id' => $c['id']]);
    $b->flashes();
    if ($a->value('SELECT 1 FROM columns WHERE slug = ?', [$c['slug']])) { // the theme needs it: it stays, so take it away by hand
        $a->run('DELETE FROM entries WHERE column_id = ?', [$c['id']]);
        $a->run('DELETE FROM columns WHERE id = ?', [$c['id']]);
    }
    $msg = imported($b, $zip);
    ok(str_contains($msg, '新增 1 条') && str_contains($msg, "新建了栏目 {$c['slug']}"), $msg);
    unset($before[$c['slug']][0]['created_at']);
    $after = content_of($a, $c['key']);
    unset($after[$c['slug']][0]['created_at']);
    ksort($before);
    ksort($after);
    same($before, $after);
    same($texts, $a->all('SELECT i.lang, i.name, i.intro, i.seo_title FROM column_i18n i JOIN columns c ON c.id = i.column_id WHERE c.slug = ? ORDER BY i.lang', [$c['slug']]));
    same([...$order, $c['slug']], array_column($a->all('SELECT slug FROM columns WHERE parent_id IS NULL ORDER BY sort, id'), 'slug'), 'the columns of the site changed places');

    // 覆盖 changes the texts and the SEO, not the name in the navigation.
    $a->run("UPDATE entry_values SET value = 'changed' WHERE entry_id IN (SELECT id FROM entries WHERE slug = ?)", [$c['slug']]);
    $a->run("UPDATE column_i18n SET name = 'N', seo_title = 'other' WHERE column_id = (SELECT id FROM columns WHERE slug = ?)", [$c['slug']]);
    $msg = imported($b, $zip, '', ['same' => 'replace']);
    ok(str_contains($msg, '覆盖 '), $msg);
    same($before[$c['slug']][1], content_of($a, $c['key'])[$c['slug']][1]);
    same(['N', 'S zh'], array_values($a->one("SELECT i.name, i.seo_title FROM column_i18n i JOIN columns c ON c.id = i.column_id WHERE c.slug = ? AND i.lang = 'zh'", [$c['slug']])));

    // The zip of one list is not for another.
    $was = untouched($b);
    ok(str_contains($msg = imported($b, $zip, 'product'), '不是「'), $msg);
    ok(str_contains($msg = imported($b, exported($b, 'product')), '不是「单页」的'), $msg);
    same($was, untouched($b));
    same('?r=pages', $b->post('pages.import')->headers['Location']);
    ok(str_contains($msg = $b->flashes(), '没有选择文件'), $msg);
});

test('内容 导出 and 导入: an attachment a text links to goes along; the site keeps its own when it has the same, else gets it as a new one', function () {
    $b = admin_browser('transfer-attachment');
    $b->buildsOnSave(false);
    $a = $b->admin;
    $dir = scratch('attachment');
    file_put_contents("$dir/list.pdf", $pdf = '%PDF-1.4 list');
    $href = json_decode($b->post('editor.file', [], [], ['file' => [upload("$dir/list.pdf")]])->body, true)['href'];
    $e = $a->one("SELECT e.id, e.slug FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' ORDER BY e.id LIMIT 1");
    $rich = (string) $a->value("SELECT f.key FROM model_fields f JOIN models m ON m.id = f.model_id WHERE m.key = 'product' AND f.type = 'richtext' ORDER BY f.id LIMIT 1");
    $form = entry_form($a, (int) $e['id']);
    $form['f'][$rich]['en'] = "<p><a href=\"$href\" target=\"_blank\">list</a></p>";
    same(303, $b->post('entry', ['id' => $e['id']], $form)->status, $b->flashes());
    $text = fn () => (string) $a->value("SELECT v.value FROM entry_values v JOIN entries e ON e.id = v.entry_id JOIN model_fields f ON f.id = v.field_id WHERE e.slug = ? AND v.lang = 'en' AND f.key = ?", [$e['slug'], $rich]);
    $zip = exported($b, 'product');
    $name = 'media/' . substr($href, strlen(MEDIA_URL));
    same($pdf, zip_content($zip)[$name] ?? null, 'the zip lacks it');

    // The site still has the file: used again. It is gone: made anew, under a new name.
    $was = $text();
    imported($b, $zip, 'product', ['same' => 'replace']);
    same($was, $text());
    $b->post('entry.delete', ['id' => $e['id']]);
    without_history($a);
    $a->deleteFiles($a->releaseMedia(array_column($a->all("SELECT id FROM media WHERE file LIKE 'files/text-%'"), 'id')));
    if ($a->value('SELECT 1 FROM entries WHERE slug = ?', [$e['slug']])) $a->run('DELETE FROM entries WHERE slug = ?', [$e['slug']]);
    @unlink($a->paths['media'] . substr($name, 5));
    $a->run("DELETE FROM media WHERE file LIKE 'files/text-%'");
    $msg = imported($b, $zip, 'product');
    ok(str_contains($msg, '新增 1 条') && str_contains($msg, '附件 1 个'), $msg);
    ok(preg_match('~^<p><a href="/upload/media/(files/text-list-[0-9a-f]{8}\.pdf)"~', $text(), $m) === 1 && $m[1] !== substr($name, 6), $text());
    same($pdf, file_get_contents("{$a->paths['media']}/$m[1]"));

    // A zip whose attachment is something else: refused, nothing changes.
    $was = untouched($b);
    $a->run('DELETE FROM entries WHERE slug = ?', [$e['slug']]);
    $msg = imported($b, changed_zip($zip, [$name => '<?php evil();']), 'product');
    ok(str_contains($msg, '不是 .pdf 文件'), $msg);
    same($was[1], untouched($b)[1]);
});

test('内容 导入: a forged or damaged zip changes nothing, or brings only what the forms of the admin would take', function () {
    $b = admin_browser('transfer-forged');
    $b->buildsOnSave(false);
    $a = $b->admin;
    $zip = exported($b, 'product');
    $files = zip_content($zip);
    $names = array_values(preg_grep('#^entries/#', array_keys($files)));
    $photo = array_values(preg_grep('#^media/.+webp$#', array_keys($files)))[0];
    $new = fn ($e) => ['slug' => 'forged'] + $e;
    $was = untouched($b);
    $dir = scratch('forged');
    file_put_contents("$dir/text.zip", 'not a zip');
    file_put_contents("$dir/cut.zip", substr((string) file_get_contents($zip), 0, 5000));
    foreach ([
        'no zip' => ["$dir/text.zip", '不是「导出」做的'],
        'cut off' => ["$dir/cut.zip", '不是「导出」做的'],
        'a script beside' => [changed_zip($zip, ['shell.php' => '<?php']), '不认识的文件'],
        'a script among the pictures' => [changed_zip($zip, ['media/x.php' => '<?php']), '不认识的文件'],
        'a script with two endings' => [changed_zip($zip, ['media/x.php.jpg' => '<?php']), '不认识的文件'],
        'out of the folder' => [changed_zip($zip, ['media/../../../evil.webp' => 'x']), '不认识的文件'],
        'a dotfile' => [changed_zip($zip, ['media/.htaccess' => 'x']), '不认识的文件'],
        'one file twice' => [changed_zip($zip, ['media/A.webp' => 'x', 'media/a.webp' => 'y']), '重复的文件'],
        'no list' => [changed_zip($zip, ['content.json' => null]), '没有 content.json'],
        'another kind of file' => [changed_zip($zip, ['content.json' => '{"format": "x", "version": 1}']), '没有 content.json'],
        'no JSON' => [changed_zip($zip, ['content.json' => '{']), '不是「导出」写的文件'],
        'of a later version' => [changed_zip($zip, ['content.json' => fn ($c) => ['version' => 2] + $c]), '更新版本'],
        'of a model there is not' => [changed_zip($zip, ['content.json' => fn ($c) => ['models' => [['key' => 'gadget', 'name' => '小工具', 'fields' => []]]] + $c]), '还没有代号是 gadget 的模型'],
        'a bad address' => [changed_zip($zip, [$names[0] => fn ($e) => ['slug' => '../x'] + $e]), '不是「导出」写的文件'],
        'one address twice' => [changed_zip($zip, [$names[0] => fn ($e) => ['slug' => json_decode($files[$names[1]], true)['slug']] + $e]), '不是「导出」写的文件'],
        'lists where texts belong' => [changed_zip($zip, [$names[0] => fn ($e) => ['slug' => ['a'], 'column' => 5] + $e]), '不是「导出」写的文件'],
        'a script called a picture' => [changed_zip($zip, [$names[0] => $new, $photo => '<?php evil();', ...array_fill_keys(array_filter(array_keys($files), fn ($f) => str_starts_with($f, 'media/')), '<?php evil();')]), '不是 JPG、PNG 或 WebP'],
        'a column nobody knows' => [changed_zip($zip, [$names[0] => fn ($e) => ['slug' => 'forged', 'column' => 'nowhere'] + $e]), '没有栏目 nowhere'],
        'published without a title' => [changed_zip($zip, [$names[0] => fn ($e) => ['slug' => 'forged', 'status' => 'published', 'values' => []] + $e]), '导入后网站还不能生成'],
    ] as $what => [$file, $error]) {
        $msg = imported($b, $file, 'product');
        ok(str_contains($msg, '什么都没有导入') && str_contains($msg, $error), "$what: $msg");
        same($was, untouched($b), "$what changed something");
    }
    same(404, $b->post('entries.import', ['model' => 'nothing'], [], ['file' => [upload($zip)]])->status);
    same(404, $b->get('entries.export', ['model' => 'nothing'])->status);

    // What comes in is filtered as the forms do it; a picture with something behind it is made again.
    $evil = $files[$photo] . '<?php evil(); ?>';
    $html = '<p onclick="evil()">ok<script>evil()</script><img src="/upload/media/' . url_path(substr($photo, 6)) . '" onerror="evil()"><img src="https://evil.example/x.png"><img src="/upload/media/gone-1a2b3c4d.webp"><iframe src="https://evil.example/"></iframe></p>';
    $msg = imported($b, changed_zip($zip, [$photo => $evil, $names[0] => fn ($e) => ['slug' => 'forged', 'template' => '../../config', 'date' => '2026-99-99',
        'values' => ['details' => ['zh' => $html, 'en' => $html, 'fr' => $html], 'title' => ['zh' => "一\n行", 'en' => str_repeat('x', 900), 'fr' => 'F', 'xx' => 'y'], 'no such' => ['zh' => 'z']] + $e['values'],
        'photos' => ['photos' => [substr($photo, 6), '../../config.php', 'files/x.pdf', ['a']]], 'seo' => ['zh' => ['title' => str_repeat('s', 900)], 'xx' => ['title' => 'x']]] + $e]), 'product');
    ok(str_contains($msg, '新增 1 条') && str_contains($msg, 'forged（'), $msg);
    $e = $a->one("SELECT * FROM entries WHERE slug = 'forged'");
    same(['', ''], [$e['template'], $e['date']]);
    $values = json_encode($a->all('SELECT lang, value FROM entry_values WHERE entry_id = ?', [$e['id']]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ok(!preg_match('/evil|script|iframe|gone-1a2b3c4d|xxxx|\\\\n/', $values) && str_contains($values, '一 行'), $values);
    ok(preg_match('~<img src=\\\\"/upload/media/(text-[0-9a-f]{8}\.(?:webp|jpg))\\\\"~', $values, $m) === 1, $values);
    foreach ($a->all('SELECT m.file, m.sha256 FROM media m WHERE m.file = ? OR m.id IN (SELECT media_id FROM entry_media WHERE entry_id = ?)', [$m[1], $e['id']]) as $p) {
        $text = (string) file_get_contents("{$a->paths['media']}/{$p['file']}");
        ok(!str_contains($text, 'evil') && hash('sha256', $text) === $p['sha256'], "{$p['file']} has the script in it");
    }
    same(200, mb_strlen((string) $a->value("SELECT title FROM entry_seo WHERE entry_id = ? AND lang = 'zh'", [$e['id']])));
    same(1, (int) $a->value('SELECT count(*) FROM entry_seo WHERE entry_id = ?', [$e['id']]));
});

test('内容 导入 of a big file: it comes in parts, in order, for the session that sends it only, and is gone afterwards', function () {
    $b = admin_browser('transfer-parts');
    $b->buildsOnSave(false);
    $a = $b->admin;
    $zip = exported($b, 'product');
    $all = content_of($a, 'product');
    $b->post('entries', ['model' => 'product'], ['do' => 'delete', 'ids' => array_column($a->all("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product'"), 'id')]);
    $b->flashes();
    $text = (string) file_get_contents($zip);
    $size = (int) ceil(strlen($text) / 3);
    $dir = scratch('parts');
    $send = function (Browser $who, int $at, string $piece, array $more = []) use ($dir): array {
        file_put_contents("$dir/part", $piece);
        $res = $who->post('entries.part', ['model' => 'product'], ['at' => (string) $at] + $more, ['part' => [upload("$dir/part")]]);
        return [$res->status, json_decode($res->body, true)];
    };
    $data = dirname($a->paths['db']);
    same(200, $send($b, 0, substr($text, 0, $size))[0]);
    ok(isset($send($b, 5, 'x')[1]['error']), 'a part in the wrong place is taken');
    same(403, $send($b, $size, 'x', ['csrf' => 'wrong'])[0]);
    $other = new Browser($b->root);
    same(303, $other->login()->status);
    ok(isset($send($other, $size, 'x')[1]['error']), 'another session adds to the file');
    ok(str_contains($msg = imported($other, "$dir/none", 'product', ['uploaded' => '1']), '什么都没有导入'), $msg);
    same($size, filesize(glob("$data/upload-*")[0]));
    same(['size' => 2 * $size], $send($b, $size, substr($text, $size, $size))[1]);
    same(['size' => strlen($text)], $send($b, 2 * $size, substr($text, 2 * $size))[1]);
    $res = $b->post('entries.import', ['model' => 'product'], ['uploaded' => '1']);
    ok($res->status === 303 && str_contains($msg = $b->flashes(), '导入完成：新增 ' . count($all) . ' 条'), $msg);
    same($all, content_of($a, 'product'));
    same([], glob("$data/{upload-*,transfer-*}", GLOB_BRACE), 'the file is left');
    $b->post('entries.import', ['model' => 'product'], ['uploaded' => '1']);
    ok(str_contains($msg = $b->flashes(), '没有选择文件'), $msg);
});

test('内容: 导入 and 导出 are at the top right of every list and of 单页, in Chinese and English', function () {
    $b = admin_browser('transfer-buttons');
    $b->buildsOnSave(false);
    $a = $b->admin;
    $a->run("INSERT INTO models (key, name, kind, sort) VALUES ('gadget', '小工具', 'list', 9)");
    foreach ([...array_map(fn ($m) => ['entries', ['model' => $m['key']]], list_models($a)), ['pages', []]] as [$r, $q]) {
        $page = $b->get($r, $q)->body;
        $query = $q ? '&amp;model=' . $q['model'] : '';
        ok(str_contains($page, "href=\"?r=$r.export$query\"") && str_contains($page, "action=\"?r=$r.import$query\"") && str_contains($page, 'data-dialog="content-import"'), "$r {$query} has no 导入 and 导出");
        ok(!preg_match('/<dialog id="content-import"[^>]* open>/', $page) && preg_match('/<dialog id="content-import"[^>]* open>/', $b->get($r, $q + ['import' => 1])->body) === 1, "$r: ?import=1");
        same($r === 'entries', str_contains($page, 'value="copy"'), $r);
    }
    same(303, $b->get('entries.export', ['model' => 'gadget'])->status);
    ok(str_contains($msg = $b->flashes(), '没有可以导出的'), $msg);
    $a->run("UPDATE users SET ui_lang = 'en'");
    $page = $b->get('entries', ['model' => 'product'])->body;
    ok(str_contains($page, 'Keep both') && str_contains($page, 'Export'), 'the dialog is not in English');
    $t = Translator::for('en');
    foreach (['导入完成：新增 3 条，覆盖 2 条，图片 5 张。新建了栏目 fans。跳过了 4 条网址名已经有的。压缩包里没有 es 的文字，先用 zh 的代替。', '什么都没有导入。压缩包里有不认识的文件：x.php', '导出内容（product）：5 条'] as $s) {
        ok(!preg_match('/\p{Han}/u', $t->message($s)), $t->message($s));
    }
});
