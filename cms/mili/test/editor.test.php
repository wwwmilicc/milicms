<?php
// The rich text editor (editor.php): what a text keeps, its pictures and its videos. And what the owner sets for lists
// and for the theme: 每页条数, 列表排序, 显示语言, 新增单页.
declare(strict_types=1);

/** A PNG of this size, as a file to upload. */
function test_png(string $dir, int $w = 40, int $h = 30, string $name = 'shot.png'): string
{
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, random_int(0, 255), 120, 60));
    imagepng($im, "$dir/$name");
    return "$dir/$name";
}

test('编辑器: a text keeps tables, colours, sizes, pictures of the site and players of the five video sites; nothing else gets through, and saving twice changes nothing', function () {
    $photo = '<img src="/upload/media/text-1a2b3c4d.webp"';
    foreach ([
        // what stays
        '<p style="text-align:center">x</p>' => 'text-align:center',
        '<p><span style="font-size:20px;background-color:#ff0">x</span></p>' => 'font-size:20px',
        '<p style="text-indent: 2em; line-height: 1.75; text-align: justify;">x</p>' => 'text-indent:2em;line-height:1.75;text-align:justify',
        '<p><span style="font-family: \'microsoft yahei\', \'pingfang sc\', sans-serif;">x</span> H<sub>2</sub>O m<sup>2</sup></p>' => 'yahei',
        '<p><a href="/upload/media/files/text-list-1a2b3c4d.pdf" target="_blank" onclick="x()">x</a></p>' => 'href="/upload/media/files/text-list-1a2b3c4d.pdf"',
        '<p><img style="float: left;" src="/upload/media/text-1a2b3c4d.webp" alt="" width="360" height="240">x</p>' => 'width="360" height="240" loading="lazy" style="float:left;max-width:50%;height:auto;margin:6px 24px 12px 0"',
        '<p><img style="float: right; position: fixed; width: 9000px" src="/upload/media/text-1a2b3c4d.webp">x</p>' => 'style="float:right;max-width:50%;height:auto;margin:6px 0 12px 24px"',
        '<h2>t</h2><hr><blockquote><p>q</p></blockquote>' => '<blockquote><p>q</p></blockquote>',
        '<table style="width:100%"><tbody><tr><td style="text-align:right">a</td></tr></tbody></table>' => 'text-align:right',
        '<p><img src="?r=media&amp;file=text-1a2b3c4d.webp" alt="a" width="80" height="60" onerror="x()"></p>' => $photo,
        '<iframe src="//player.bilibili.com/player.html?bvid=BV1xx411c7mD&p=2" scrolling="no"></iframe>' => 'src="https://player.bilibili.com/player.html?',
        '<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ?start=43"></iframe>' => 'https://www.youtube',
    ] as $in => $kept) {
        $out = purify_details($in);
        ok(str_contains($out, $kept), "lost $kept of $in: $out");
        ok(!preg_match('/onerror|onclick|scrolling|position|9000/', $out), $out);
        same($out, purify_details($out), 'a second save changes the text');
        same($out, purify_details(editor_html($out)), 'opening and saving changes the text');
    }
    foreach ([ // what does not
        '<p>t<img src="https://evil.example/x.png"></p>', '<p>t<img src="https://evil.example/upload/media/x.webp"></p>', '<p>t<img src="/upload/media/../../x.php"></p>',
        '<p>t</p><iframe src="https://evil.example/player.bilibili.com/player.html?bvid=BV1xx411c7mD"></iframe>',
        '<p>t</p><iframe src="https://player.bilibili.com.evil.example/player.html?bvid=BV1xx411c7mD"></iframe>',
        '<p>t</p><iframe srcdoc="<script>alert(1)</script>" src="javascript:alert(1)"></iframe>',
        '<p style="position:fixed;behavior:url(evil)">t</p>', '<p>t<svg onload=alert(1)></svg></p>', '<p>t</p><object data="evil"></object><embed src="evil">',
        '<p style="background:url(https://evil.example/x)">t</p>',
    ] as $in) {
        $out = purify_details($in);
        ok(str_contains($out, 't') && !preg_match('/evil|alert|<img|<iframe|<svg|<object|<embed|position|behavior|url\(/i', $out), "$in: $out");
    }
    same('', purify_details('<p><u></u> </p>'));
    // What the site does not have is left out: a picture, and where a link to an attachment leads.
    $has = ['files/a-1a2b3c4d.pdf' => [null, null], 'b-1a2b3c4d.webp' => ['width' => 4, 'height' => 3]];
    same('<p><a href="/upload/media/files/a-1a2b3c4d.pdf">a</a> <a>gone</a> <a href="/about/">b</a> <img src="/upload/media/b-1a2b3c4d.webp" alt="" width="4" height="3" loading="lazy" style="max-width:100%;height:auto"></p>',
        purify_details('<p><a href="/upload/media/files/a-1a2b3c4d.pdf">a</a> <a href="/upload/media/files/no-1a2b3c4d.pdf">gone</a> <a href="/about/">b</a> <img src="/upload/media/b-1a2b3c4d.webp"><img src="/upload/media/no-1a2b3c4d.webp"></p>', $has));
});

test('编辑器 › 插入视频: the address of a video or its share code gives the player; a look-alike address does not', function () {
    foreach (['https://www.bilibili.com/video/BV1GJ411x7h7/?p=3' => 'player.bilibili.com', 'https://youtu.be/dQw4w9WgXcQ?t=1m30s' => 'youtube', 'https://www.youtube.com/shorts/dQw4w9WgXcQ' => 'youtube',
        'https://v.qq.com/x/page/x0044abcdef.html' => 'v.qq.com', 'https://v.youku.com/v_show/id_XNDA0MDg2NzU0OA==.html' => 'player.youku.com', 'https://vimeo.com/76979871' => 'player.vimeo.com'] as $url => $host) {
        $p = video_player($url);
        ok($p !== null && str_contains($p[2], $host), "$url: " . json_encode($p));
        ok(str_contains(purify_details('<iframe src="' . htmlspecialchars($p[2]) . '"></iframe>'), $host), "$url is taken out when the text is saved");
    }
    foreach (['https://evil.example/https://youtu.be/dQw4w9WgXcQ', 'https://youtu.be.evil.example/dQw4w9WgXcQ', 'javascript:alert(1)', '', 'https://www.bilibili.com/bangumi/play/ep1'] as $url) same(null, video_player($url), $url);

    $b = admin_browser('editor-video');
    $r = $b->post('editor.video', [], ['url' => '【标题】 https://www.bilibili.com/video/BV1GJ411x7h7/?p=2']);
    ok($r->status === 200 && str_contains(json_decode($r->body, true)['src'], 'BV1GJ411x7h7'), $r->body);
    $r = $b->post('editor.video', [], ['url' => '<iframe src="//evil.example/x"></iframe>']);
    ok(!isset(json_decode($r->body, true)['src']) && str_contains($r->body, '认不出'), $r->body);
    same(403, $b->post('editor.video', [], ['url' => 'x', 'csrf' => 'wrong'])->status);
});

test('编辑器 › 图片: uploaded, chosen, shown on the site, kept while a text shows it; only by an account that may write texts', function () {
    $b = admin_browser('editor-photo');
    $a = $b->admin;
    $dir = dirname($b->root);
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    $up = fn (string $file, ?string $name = null) => ['image' => [upload($file, $name)]];
    $r = $b->post('editor.image', [], [], $up(test_png($dir)));
    same(200, $r->status, $r->body);
    $img = json_decode($r->body, true);
    ok(preg_match('/^\?r=media&file=(text-[0-9a-f]{8}\.webp)$/', $img['src'], $m) === 1 && $img['width'] === 40 && $img['height'] === 30, $r->body);
    $file = $m[1];
    ok(is_file("{$a->paths['media']}/$file"), 'the picture is not kept');
    $shown = $b->get('media', ['file' => $file]);
    ok($shown->status === 200 && $shown->headers['Content-Type'] === 'image/webp', 'the editor cannot show it');
    same(404, $b->get('media', ['file' => '../config.php'])->status);
    ok(str_contains($b->get('editor.images')->body, $file), 'it cannot be chosen again');

    // What is no picture is refused, and leaves nothing.
    $n = count(glob("{$a->paths['media']}/*"));
    file_put_contents("$dir/x.php", '<?php echo 1;');
    foreach ([['image' => [upload("$dir/x.php", 'x.png')]], [], ['image' => [upload("$dir/none.png", 'none.png', UPLOAD_ERR_INI_SIZE)]]] as $bad) ok(str_starts_with($b->post('editor.image', [], [], $bad)->body, '{"error":'), 'taken');
    same(403, $b->post('editor.image', [], ['csrf' => 'wrong'], $up(test_png($dir)))->status);
    same($n, count(glob("{$a->paths['media']}/*")));

    // In the text of an entry: the site shows it and has its file; taken out of the text, the file goes with the last version that shows it.
    $id = (int) $a->value("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' ORDER BY e.id LIMIT 1");
    $form = entry_form($a, $id);
    $rich = array_values(array_filter($a->all("SELECT f.key FROM model_fields f JOIN models m ON m.id = f.model_id WHERE m.key = 'product' AND f.type = 'richtext'")))[0]['key'];
    $form['f'][$rich]['en'] = "<p>See <img src=\"?r=media&amp;file=$file\" alt=\"shot\"></p>";
    same(303, $b->post('entry', ['id' => $id], $form)->status, $b->flashes());
    ok(str_contains((string) $a->value('SELECT value FROM entry_values v JOIN model_fields f ON f.id = v.field_id WHERE v.entry_id = ? AND v.lang = ? AND f.key = ?', [$id, 'en', $rich]), "/upload/media/$file\""), 'the text keeps the address of the admin');
    ok(str_contains($b->get('entry', ['id' => $id])->body, htmlspecialchars("?r=media&amp;file=$file")), 'the editor does not show the picture of the text');
    $a->run('UPDATE media SET created_at = ? WHERE file = ?', [$a->time(-3 * 86400), $file]);
    same(200, $b->post('editor.image', [], [], $up(test_png($dir)))->status);
    ok(is_file("{$a->paths['media']}/$file"), 'a picture in use was deleted');
    $form['f'][$rich]['en'] = '<p>Nothing</p>';
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    same(200, $b->post('editor.image', [], [], $up(test_png($dir)))->status);
    ok(is_file("{$a->paths['media']}/$file"), 'a picture a version shows was deleted');
    without_history($a);
    same(200, $b->post('editor.image', [], [], $up(test_png($dir)))->status);
    ok(!is_file("{$a->paths['media']}/$file"), 'a picture nothing shows is kept for good');

    // An account whose role has neither 内容 nor 标签, and nobody at all.
    same(303, $b->post('role', [], ['name' => '统计', 'menus' => ['logs']])->status);
    same(303, $b->post('users', [], ['username' => 'reader', 'role' => (string) $a->value("SELECT id FROM roles WHERE name = '统计'")])->status);
    preg_match('/初始密码 (\S+) /u', $b->flashes(), $m);
    $e = new Browser($b->root);
    same(303, $e->login('reader', $m[1])->status);
    same(303, $e->post('account', [], ['current' => $m[1], 'password' => 'reader password 1', 'password2' => 'reader password 1'])->status);
    file_put_contents("$dir/a.pdf", '%PDF-1.4');
    foreach ([$e, new Browser($b->root)] as $other) {
        ok(!str_contains($other->post('editor.file', [], [], ['file' => [upload("$dir/a.pdf")]])->body, '"href"'), 'attached without the right to');
        ok(!str_contains($other->get('editor.links')->body, '"links"'), 'the pages are told without the right to');
        ok(!str_contains($other->post('editor.image', [], [], $up(test_png($dir)))->body, '"src"'), 'uploaded without the right to');
        ok(!str_contains($other->get('editor.images')->body, '"images"'), 'listed without the right to');
    }
    ok(str_contains($e->post('editor.image', [], [], $up(test_png($dir)))->body, '你的账号不能上传图片'), 'the reason is not said');
});

test('编辑器 › 附件: a PDF, Office or ZIP file is kept as it is and linked, is on the site while a text links to it, and only comes from an account that may write texts', function () {
    $b = admin_browser('editor-file');
    $a = $b->admin;
    $dir = dirname($b->root);
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    file_put_contents("$dir/list.pdf", $pdf = '%PDF-1.4 ' . random_int(0, PHP_INT_MAX));
    $up = fn (string $name, ?string $file = null) => ['file' => [upload($file ?? "$dir/list.pdf", $name)]];
    $send = fn (array $files, array $post = [], ?Browser $as = null) => ($as ?? $b)->post('editor.file', [], $post, $files);
    $r = $send($up('Price List 2026（新）.pdf'));
    $got = json_decode($r->body, true);
    ok(preg_match('~^/upload/media/(files/text-price-list-2026-[0-9a-f]{8}\.pdf)\z~', $got['href'] ?? '', $m) === 1, $r->body);
    same(['Price List 2026（新）.pdf', strlen($pdf)], [$got['name'], $got['size']]);
    $file = $m[1];
    same($pdf, file_get_contents("{$a->paths['media']}/$file"));
    ok(preg_match('~^/upload/media/files/text-[0-9a-f]{8}\.pdf\z~', json_decode($send($up('..\\..\\价目表.PDF'))->body, true)['href']) === 1, 'a name without Latin letters');
    ok(!str_contains($b->get('editor.images')->body, 'files'), 'an attachment is among the pictures');

    // What is none of these is refused, and leaves nothing.
    $n = count(tree($a->paths['media']));
    file_put_contents("$dir/x.php", '<?php echo 1;');
    foreach ([$up('x.php', "$dir/x.php"), $up('x.pdf', "$dir/x.php"), $up('list.pdf.html'), $up('list.svg'), [], ['file' => [upload("$dir/no.pdf", 'no.pdf', UPLOAD_ERR_INI_SIZE)]]] as $bad) ok(str_starts_with($send($bad)->body, '{"error":'), 'taken: ' . json_encode($bad));
    same(403, $send($up('a.pdf'), ['csrf' => 'wrong'])->status);
    ok(!str_contains($send($up('a.pdf'), [], new Browser($b->root))->body, '"href"'), 'uploaded by nobody');
    same($n, count(tree($a->paths['media'])));

    // In a text: on the site, also where the whole site is copied; kept while the text or one of its versions links to it.
    $id = (int) $a->value("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' ORDER BY e.id LIMIT 1");
    $rich = (string) $a->value("SELECT f.key FROM model_fields f JOIN models m ON m.id = f.model_id WHERE m.key = 'product' AND f.type = 'richtext' ORDER BY f.id LIMIT 1");
    $form = entry_form($a, $id);
    $form['f'][$rich]['en'] = "<p>See <a title=\"t\" href=\"/upload/media/$file\" target=\"_blank\">the list</a> and <a href=\"/upload/media/files/text-gone-1a2b3c4d.pdf\">another</a></p>";
    same(303, $b->post('entry', ['id' => $id], $form)->status, $b->flashes());
    $kept = (string) $a->value('SELECT value FROM entry_values v JOIN model_fields f ON f.id = v.field_id WHERE v.entry_id = ? AND v.lang = ? AND f.key = ?', [$id, 'en', $rich]);
    ok(str_contains($kept, "href=\"/upload/media/$file\"") && !str_contains($kept, 'gone'), $kept);
    same(303, $b->post('settings', [], ['set' => ['html' => 'full']])->status);
    same($pdf, (string) file_get_contents("{$a->paths['out']}/upload/media/$file"), 'the whole site lacks it');
    $a->run('UPDATE media SET created_at = ? WHERE file LIKE ?', [$a->time(-3 * 86400), 'files/text-%']);
    $send($up('b.pdf'));
    ok(is_file("{$a->paths['media']}/$file"), 'an attachment in use was deleted');
    same(1, count(glob("{$a->paths['media']}/files/text-[0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f].pdf")) + 1, 'one no text links to is kept for good');
    $form['f'][$rich]['en'] = '<p>Nothing</p>';
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    $send($up('b.pdf'));
    ok(is_file("{$a->paths['media']}/$file"), 'an attachment a version links to was deleted');
    without_history($a);
    $send($up('b.pdf'));
    ok(!is_file("{$a->paths['media']}/$file"), 'an attachment nothing links to is kept for good');
});

test('编辑器 › 链接: offers the pages of the site in the language being written, drafts not', function () {
    $b = admin_browser('editor-links');
    $a = $b->admin;
    same(303, $b->post('build')->status);
    $e = $a->one("SELECT e.id, e.slug FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' AND e.status = 'published' ORDER BY e.id LIMIT 1");
    $links = fn (string $lang) => json_decode($b->get('editor.links', ['lang' => $lang])->body, true)['links'];
    $flat = function (array $l) use (&$flat) { return array_merge(...array_map(fn ($x) => isset($x['menu']) ? $flat($x['menu']) : [$x['value']], $l)); };
    $default = $a->defaultLang();
    $other = $default === 'zh' ? 'en' : 'zh';
    foreach ([$default => '/', $other => "/$other/"] as $lang => $start) {
        $all = $flat($links($lang));
        same($start, $all[0]);
        ok(!array_filter($all, fn ($v) => !str_starts_with($v, $start) || !is_file($a->paths['out'] . $v . 'index.html')), "$lang: " . json_encode($all));
        ok((bool) array_filter($all, fn ($v) => str_ends_with($v, "/{$e['slug']}/")), "$lang lacks {$e['slug']}");
    }
    same($flat($links($default)), $flat($links('xx')), 'a language the site does not have');
    $a->run("UPDATE entries SET status = 'draft' WHERE id = ?", [$e['id']]);
    ok(!array_filter($flat($links($default)), fn ($v) => str_ends_with($v, "/{$e['slug']}/")), 'a draft is offered');
    ok(!str_contains((new Browser($b->root))->get('editor.links')->body, 'links'), 'told to nobody');
});

test('每页条数 and 列表排序: the model sets them, a section may have its own, the template says what holds without; pinned first; previous and next follow', function () {
    $b = admin_browser('list-settings');
    $a = $b->admin;
    drop_news($b);
    write_file("{$a->paths['template']}/maisom/pages/list.twig", "{set title={sort:name} description=''}{include file=partials/header}<ol>{list num=2 order=date page}<li>[title]</li>{/list}</ol><i>{page:count}</i>{include file=partials/footer}");
    write_file("{$a->paths['template']}/maisom/pages/item.twig", "{set title={content:title} description=''}{include file=partials/header}<b class=\"next\">{content:nexttitle}</b>{include file=partials/footer}");
    $model = ['name' => '新闻', 'key' => 'news', 'kind' => 'list', 'list_template' => 'list', 'item_template' => 'item'];
    same(303, $b->post('model', [], $model)->status);
    $news = (int) $a->value("SELECT id FROM models WHERE key = 'news'");
    $column = ['parent' => 0, 'model' => $news, 'slug' => 'news', 'is_page' => '1', 'in_nav' => '0', 'list_template' => '', 'item_template' => '', 'name' => labels('News', '新闻', 'Actualités'), 'intro' => labels('', '', '')];
    same(303, $b->post('column', [], $column)->status);
    $col = (int) $a->value("SELECT id FROM columns WHERE slug = 'news'");
    foreach (['A' => '2026-01-03', 'B' => '2026-01-01', 'C' => '2026-01-02'] as $t => $date) {
        same(303, $b->post('entry', ['column' => $col], ['column' => $col, 'slug' => strtolower($t), 'status' => 'published', 'date' => $date, 'f' => ['title' => labels($t, $t, $t)]])->status, $b->flashes());
    }
    $see = function () use ($a) {
        $html = (string) file_get_contents("{$a->paths['out']}/news/index.html");
        preg_match_all('/<li>([ABC])<\/li>/', substr($html, strpos($html, '<ol>')), $m);
        preg_match('/<i>(\d+)<\/i>/', $html, $n);
        return implode('', $m[1]) . ' ' . $n[1];
    };
    $next = fn (string $slug) => preg_match('/<b class="next">(.)<\/b>/', (string) file_get_contents("{$a->paths['out']}/news/$slug/index.html"), $m) ? $m[1] : '';
    same('AC 2', $see(), 'without a setting: as the template says');

    same(303, $b->post('model', ['id' => $news], ['per_page' => '3', 'list_order' => 'date-asc'] + $model)->status, $b->flashes());
    same('BCA 1', $see(), 'the model');
    same('CA', $next('b') . $next('c'), 'next does not follow the list');
    ok(str_contains($b->get('column', ['id' => $col])->body, '跟随模型：3') && str_contains($b->get('column', ['id' => $col])->body, '跟随模型：日期，旧的在前'), 'the section does not say what it follows');

    same(303, $b->post('column', ['id' => $col], ['per_page' => '1', 'list_order' => 'new'] + $column)->status, $b->flashes());
    same('C 3', $see(), 'the section');
    ok(is_file("{$a->paths['out']}/news/page/3/index.html"), 'no third page');
    $id = (int) $a->value("SELECT id FROM entries WHERE slug = 'a'");
    $a->run('UPDATE entries SET pinned = 1 WHERE id = ?', [$id]);
    same(303, $b->post('column', ['id' => $col], ['per_page' => '200', 'list_order' => 'new'] + $column)->status);
    same('ACB 1', $see(), 'pinned ones first');
    same(303, $b->post('column', ['id' => $col], ['per_page' => '', 'list_order' => ''] + $column)->status);
    same('ABC 1', $see(), 'back to the model');

    foreach ([['per_page' => '201'], ['per_page' => '-3'], ['per_page' => 'x'], ['list_order' => 'random']] as $bad) {
        same(422, $b->post('column', ['id' => $col], $bad + $column)->status, json_encode($bad));
        same(422, $b->post('model', ['id' => $news], $bad + $model)->status, json_encode($bad));
    }
    // 导出 and 导入 keep them.
    same(303, $b->post('column', ['id' => $col], ['per_page' => '7', 'list_order' => 'date'] + $column)->status);
    ok(preg_match('/^.*news.*,7,date\b/m', $b->get('columns.export')->body) === 1, 'the CSV lacks them: ' . substr($b->get('columns.export')->body, 0, 600));
});

test('显示语言: chosen at the right of a list it is kept for the account, in every list; 栏目 changes the names of that language', function () {
    $b = admin_browser('list-language');
    $a = $b->admin;
    $title = fn (string $lang) => (string) $a->value("SELECT name FROM column_i18n t JOIN columns c ON c.id = t.column_id WHERE c.parent_id IS NULL AND t.lang = ? ORDER BY c.sort, c.id LIMIT 1", [$lang]);
    foreach ([['entries', []], ['pages', []], ['columns', []]] as [$r, $q]) ok(preg_match('/<select name="list_lang"[^>]*>.*?<option value="zh" selected>/s', $b->get($r, $q)->body) === 1, "$r does not start in Chinese");
    same(303, $b->post('prefs', [], ['list_lang' => 'fr', 'back' => '?r=columns'])->status);
    foreach (['entries', 'pages', 'columns'] as $r) ok(str_contains($b->get($r)->body, '<option value="fr" selected>'), "$r forgot the language");
    ok(str_contains($b->get('columns')->body, 'value="' . htmlspecialchars($title('fr')) . '"'), '栏目 shows other names');
    $again = new Browser($b->root);
    $again->login();
    ok(str_contains($again->get('entries')->body, '<option value="fr" selected>'), 'forgotten at the next sign-in');
    same(303, $b->post('prefs', [], ['list_lang' => 'xx', 'back' => '?r=columns'])->status);
    ok(str_contains($b->get('columns')->body, '<option value="fr" selected>'), 'a language the site does not have was taken');
});

test('新增单页 is a tab beside 单页; what is saved there goes on to its content', function () {
    $b = admin_browser('new-page');
    $a = $b->admin;
    $model = (int) $a->value("SELECT id FROM models WHERE kind = 'single' ORDER BY sort, id LIMIT 1");
    ok(preg_match('#<nav class="page-tabs".*?\?r=pages" aria-current="page">单页</a>.*?<a href="\?r=column&amp;model=' . $model . '">新增单页</a>#s', $b->get('pages')->body) === 1, 'the tabs of 单页');
    $page = $b->get('column', ['model' => $model])->body;
    ok(str_contains($page, '<h1>新增单页</h1>') && preg_match('#aria-current="page">新增单页</a>#', $page) === 1, 'the page of the tab');
    $res = $b->post('column', ['model' => $model], ['parent' => 0, 'model' => $model, 'slug' => 'contact-us', 'is_page' => '1', 'in_nav' => '1', 'list_template' => '', 'item_template' => '', 'name' => labels('Contact us', '联系我们', 'Contact'), 'intro' => labels('', '', '')]);
    $id = (int) $a->value("SELECT id FROM entries WHERE slug = 'contact-us'");
    same([303, "?r=entry&id=$id"], [$res->status, $res->headers['Location'] ?? '']);
    $res = $b->post('column', ['model' => $model], ['parent' => 0, 'model' => $model, 'slug' => 'contact-us', 'name' => labels('x', 'x', 'x')]);
    ok($res->status === 422 && str_contains($res->body, '<h1>新增单页</h1>'), 'an error leaves the tab');
});
