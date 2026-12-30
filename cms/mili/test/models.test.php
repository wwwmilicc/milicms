<?php
// Phase 6 (doc/CMS建设方案.md §16.9): content models and their fields, a news model with a list page and a page per
// entry, and single pages, all made in the admin and built into the site. The helpers are in admin.test.php.

/** The labels of a field on the site, in the three languages of the test content. */
function labels(string $en, string $zh, string $fr): array
{
    return ['en' => $en, 'zh' => $zh, 'fr' => $fr];
}

/** The site without the model 新闻 it starts with, for the tests that make one of their own. */
function drop_news(Browser $b): void
{
    same(303, $b->post('model.delete', ['id' => $b->admin->value("SELECT id FROM models WHERE key = 'news'")])->status);
    same(null, $b->admin->one("SELECT id FROM models WHERE key = 'news'"), 'the model 新闻 of a new site cannot be deleted');
    $b->flashes();
}

test('模型: a new model starts with a title; fields are typed and checked; what the title, the theme or filled-in values need stays', function () {
    $b = admin_browser('models');
    $a = $b->admin;
    drop_news($b);

    // A name and a code of its own; the code is set once, the kind only while no column uses the model.
    foreach ([['name' => '', 'key' => 'news'], ['name' => '产品', 'key' => 'news'], ['name' => '新闻', 'key' => 'product'], ['name' => '新闻', 'key' => 'News']] as $bad) {
        same(422, $b->post('model', [], $bad + ['kind' => 'list'])->status, json_encode($bad, JSON_UNESCAPED_UNICODE));
    }
    $res = $b->post('model', [], ['name' => '新闻', 'key' => 'news', 'kind' => 'list']);
    $news = (int) $a->value("SELECT id FROM models WHERE key = 'news'");
    same("?r=model&id=$news", $res->headers['Location'] ?? $res->body);
    same([['title', 'text', 'each', 1, -1]], $a->db->query("SELECT key, type, lang_mode, required, sort FROM model_fields WHERE model_id = $news")->fetchAll(PDO::FETCH_NUM));
    same(303, $b->post('model', ['id' => $news], ['name' => '公司新闻', 'key' => 'other', 'kind' => 'single'])->status);
    same(['news', '公司新闻', 'single'], $a->db->query("SELECT key, name, kind FROM models WHERE id = $news")->fetch(PDO::FETCH_NUM));
    same(303, $b->post('model', ['id' => $news], ['name' => '新闻', 'kind' => 'list'])->status);
    $product = (int) $a->value("SELECT id FROM models WHERE key = 'product'");
    same(303, $b->post('model', ['id' => $product], ['name' => '产品', 'kind' => 'single'])->status);
    same('list', $a->value('SELECT kind FROM models WHERE id = ?', [$product]));

    // Fields: a code of their own, a type, and how the languages fill them in, as far as the type allows.
    $add = fn (string $key, string $type, string $mode, string $choices) => $b->post('field', ['model' => $news],
        ['key' => $key, 'name' => "字段 $key", 'type' => $type, 'lang_mode' => $mode, 'choices' => $choices, 'label' => labels(ucfirst($key), $key, ucfirst($key))]);
    foreach ([['summary', 'textarea', 'each'], ['body', 'richtext', 'shared'], ['cover', 'image', 'each'], ['topic', 'select', 'either'], ['views', 'number', 'shared']] as [$key, $type, $mode]) {
        same(303, $add($key, $type, $mode, " Company\r\nIndustry\r\n\r\nCompany ")->status, $key);
    }
    same(['title' => 'each', 'summary' => 'each', 'body' => 'each', 'cover' => 'shared', 'topic' => 'shared', 'views' => 'shared'],
        array_column($a->all('SELECT key, lang_mode FROM model_fields WHERE model_id = ? ORDER BY sort, id', [$news]), 'lang_mode', 'key'));
    same('{"choices":["Company","Industry"]}', $a->value('SELECT options FROM model_fields WHERE id = ?', [field_id($a, 'news', 'topic')]));
    same('{}', $a->value('SELECT options FROM model_fields WHERE id = ?', [field_id($a, 'news', 'views')]));
    same('Topic', $a->value("SELECT label FROM field_i18n WHERE field_id = ? AND lang = 'en'", [field_id($a, 'news', 'topic')]));
    same(1, (int) $a->value("SELECT count(*) FROM logs WHERE type = 'change' AND message = '新增新闻字段 summary'"));
    foreach ([['summary', 'text', '代号已经被'], ['link', 'text', '模板里它们是每条内容自带的值'], ['n', 'text', '代号不能用 id'], ['Bad-Key', 'text', '代号以小写字母开头'], ['kind', 'select', '单选至少要有一个选项'], ['other', 'php', '请选择类型']] as [$key, $type, $error]) {
        $res = $add($key, $type, 'each', '');
        ok($res->status === 422 && str_contains($res->body, $error), "the field $key was not refused with \"$error\"");
    }

    // The title: always there, required, a line of text in each language, first.
    $title = field_id($a, 'news', 'title');
    same(303, $b->post('field', ['id' => $title], ['key' => 'headline', 'name' => '标题', 'type' => 'textarea', 'lang_mode' => 'shared', 'label' => labels('', '', '')])->status);
    same(['title', 'text', 'each', 1], $a->db->query("SELECT key, type, lang_mode, required FROM model_fields WHERE id = $title")->fetch(PDO::FETCH_NUM));
    same(303, $b->post('field.delete', ['id' => $title])->status);
    ok(str_contains($b->flashes(), '标题是每个模型都有的字段，不能删除'), 'no reason given for keeping the title');
    $order = fn () => array_column($a->all('SELECT key FROM model_fields WHERE model_id = ? ORDER BY sort, id', [$news]), 'key');
    same(303, $b->post('field.move', ['id' => field_id($a, 'news', 'views'), 'dir' => -1])->status);
    same(303, $b->post('field.move', ['id' => field_id($a, 'news', 'summary'), 'dir' => -1])->status);
    same(303, $b->post('field.move', ['id' => $title, 'dir' => 1])->status);
    same(['title', 'summary', 'body', 'cover', 'views', 'topic'], $order());

    // A field the theme finds by its code keeps the code and type; a field entries filled in keeps its type.
    $photos = field_id($a, 'product', 'photos');
    same(303, $b->post('field', ['id' => $photos], ['key' => 'pictures', 'name' => '图片', 'type' => 'image', 'lang_mode' => 'each', 'label' => labels('', '', '')])->status);
    same(['photos', 'images', 'shared', '图片'], $a->db->query("SELECT key, type, lang_mode, name FROM model_fields WHERE id = $photos")->fetch(PDO::FETCH_NUM));
    same(303, $b->post('field.delete', ['id' => $photos])->status);
    ok(str_contains($b->flashes(), '网站模板要用字段 photos，不能删除'), 'no reason given for keeping the field the theme needs');
    $weight = field_id($a, 'product', 'weight');
    $labels = array_column($a->all('SELECT lang, label FROM field_i18n WHERE field_id = ?', [$weight]), 'label', 'lang');
    same(303, $b->post('field', ['id' => $weight], ['key' => 'weight', 'name' => '重量', 'type' => 'number', 'lang_mode' => 'each', 'grp' => 'specs', 'label' => $labels])->status);
    same(['text', 'either'], $a->db->query("SELECT type, lang_mode FROM model_fields WHERE id = $weight")->fetch(PDO::FETCH_NUM));

    // A model in use stays; one no column uses goes, with its fields.
    same(303, $b->post('model.delete', ['id' => $product])->status);
    ok(str_contains($b->flashes(), '还有栏目在用模型 产品'), 'no reason given for keeping the model in use');
    same(303, $b->post('model.delete', ['id' => $news])->status);
    same([0, 0], [(int) $a->value('SELECT count(*) FROM models WHERE id = ?', [$news]), (int) $a->value('SELECT count(*) FROM model_fields WHERE model_id = ?', [$news])]);
    same(0, (int) $a->value('SELECT count(*) FROM field_i18n WHERE field_id NOT IN (SELECT id FROM model_fields)'));
});

test('新闻: a new model in a column of its own; two entries get a list page, newest first, and a page each; wrong values are refused; the cover is one photo', function () {
    $b = admin_browser('news');
    $a = $b->admin;
    drop_news($b);
    same(303, $b->post('model', [], ['name' => '新闻', 'key' => 'news', 'kind' => 'list'])->status);
    $news = (int) $a->value("SELECT id FROM models WHERE key = 'news'");
    // Texts need no name on the site; short values show in a table, under their names.
    foreach ([['summary', 'textarea', 'each', labels('', '', '')], ['body', 'richtext', 'each', labels('', '', '')], ['cover', 'image', 'shared', labels('', '', '')],
        ['source', 'url', 'shared', labels('Source', '来源', 'Source')], ['topic', 'select', 'shared', labels('Topic', '类别', 'Sujet')],
        ['views', 'number', 'shared', labels('Views', '阅读', 'Vues')]] as [$key, $type, $mode, $label]) {
        same(303, $b->post('field', ['model' => $news], ['key' => $key, 'name' => $key, 'type' => $type, 'lang_mode' => $mode, 'choices' => "Company\nIndustry", 'label' => $label])->status, $key);
    }
    $res = $b->post('column', [], ['parent' => 0, 'model' => $news, 'slug' => 'news', 'is_page' => '1', 'in_nav' => '1', 'list_template' => '', 'item_template' => '',
        'name' => labels('News', '新闻', 'Actualités'), 'intro' => labels('What is new.', '最新消息。', 'Les nouvelles.')]);
    same(303, $res->status, $res->body);
    $col = (int) $a->value("SELECT id FROM columns WHERE slug = 'news'");
    $editor = $b->get('entry', ['column' => $col])->body;
    foreach (['name="f[summary][zh]"', 'name="f[source][same]"', '<option>Industry</option>', 'name="photo[]"'] as $part) {
        ok(str_contains($editor, $part) !== ($part === 'name="photo[]"'), "the editor of a new entry is wrong at $part"); // photos come after the first save
    }

    // Wrong values are refused, each named next to its field, and nothing is saved.
    $entry = fn (string $slug, string $date, array $f) => ['column' => $col, 'slug' => $slug, 'status' => 'published', 'date' => $date,
        'f' => $f + ['title' => labels("$slug en", "$slug zh", "$slug fr")]];
    $res = $b->post('entry', ['column' => $col], $entry('bad', '2026-02-30', ['source' => ['same' => 'javascript:alert(1)'], 'views' => ['same' => '12a'], 'topic' => ['same' => 'Other']]));
    same(422, $res->status);
    foreach (['只能填 http:// 或 https:// 开头的网址', '要填数字', '要从选项里选一个', '要填日期'] as $error) ok(str_contains($res->body, $error), "the error \"$error\" is not shown");
    same(0, (int) $a->value("SELECT count(*) FROM entries WHERE slug = 'bad'"));
    same(422, $b->post('entry', ['column' => $col], $entry('news', '', []))->status); // the column's address
    same(400, $b->post('entry', [], $entry('lost', '', []))->status); // a new entry without its column

    // Two news: a list page, newest first, and a page each, filtered and escaped.
    same(303, $b->post('entry', ['column' => $col], $entry('fair', '2026-04-15', [
        'summary' => labels('We go to the fair.', '我们去参展。', 'Nous allons au salon.'),
        'body' => labels('<p>Booth <b>5.1</b></p><script>alert(1)</script>', '<p>展位 5.1</p>', '<p>Stand <a href="javascript:alert(1)">5.1</a></p>'),
        'source' => ['same' => 'https://www.cantonfair.org.cn/'], 'topic' => ['same' => 'Company'], 'views' => ['same' => '12']]))->status);
    same(303, $b->post('entry', ['column' => $col], $entry('new-fan', '2026-06-01', ['title' => labels('Fan & <Co>', '新风扇', 'Ventilateur')]))->status);
    $report = json_decode($a->state('last_build'), true);
    ok($report['ok'], 'the build failed: ' . ($report['error'] ?? ''));
    $html = $a->paths['out'];
    $list = file_get_contents("$html/news/index.html");
    $at = [strpos($list, 'href="/news/new-fan/"'), strpos($list, 'href="/news/fair/"')];
    ok($at[0] !== false && $at[1] !== false && $at[0] < $at[1], 'the list does not hold both, newest first');
    ok(str_contains($list, 'We go to the fair.') && str_contains($list, '<time datetime="2026-04-15">'), 'a card lacks its summary or date');
    $fair = file_get_contents("$html/news/fair/index.html");
    ok(str_contains($fair, '<p>Booth <b>5.1</b></p>') && !str_contains($fair, 'alert(1)'), 'the body is missing or not filtered');
    ok(str_contains($fair, '<a href="https://www.cantonfair.org.cn/">') && str_contains($fair, '<td>Company</td>') && str_contains($fair, '<td>12</td>'), 'the short values are not in the table');
    ok(str_contains(file_get_contents("$html/zh/news/fair/index.html"), '展位 5.1'), 'the Chinese page is wrong');
    ok(!str_contains(file_get_contents("$html/fr/news/fair/index.html"), 'javascript:'), 'the French link was not filtered');
    ok(str_contains(file_get_contents("$html/news/new-fan/index.html"), 'Fan &amp; &lt;Co&gt;'), 'the title is not escaped');
    ok(str_contains(file_get_contents("$html/index.html"), 'href="/news/"'), 'the column is not in the menu');

    // The cover is one photo: a second one replaces it. Only an image field of the entry's own model takes photos.
    $id = (int) $a->value("SELECT id FROM entries WHERE slug = 'fair'");
    $cover = field_id($a, 'news', 'cover');
    $d = scratch('news-cover');
    imagejpeg(imagecreatetruecolor(800, 600), "$d/a.jpg");
    imagejpeg(imagecreatetruecolor(640, 480), "$d/b.jpg");
    $photos = fn () => $a->all('SELECT m.* FROM entry_media em JOIN media m ON m.id = em.media_id WHERE em.entry_id = ? AND em.field_id = ?', [$id, $cover]);
    same(404, $b->post('photo.upload', ['id' => $id, 'field' => field_id($a, 'product', 'photos')], [], ['photo' => [upload("$d/a.jpg")]])->status);
    same(303, $b->post('photo.upload', ['id' => $id, 'field' => $cover], [], ['photo' => [upload("$d/a.jpg"), upload("$d/b.jpg")]])->status);
    $first = $photos();
    same([1, 800], [count($first), (int) $first[0]['width']]);
    same(303, $b->post('photo.upload', ['id' => $id, 'field' => $cover], [], ['photo' => [upload("$d/b.jpg")]])->status);
    $now = $photos();
    same([1, 640], [count($now), (int) $now[0]['width']]);
    ok(is_file("{$a->paths['media']}/{$first[0]['file']}"), 'the replaced photo is gone, though a version shows it');
    without_history($a);
    ok(!is_file("{$a->paths['media']}/{$first[0]['file']}"), 'the replaced photo was kept');
    ok(str_contains(file_get_contents("$html/news/index.html"), $now[0]['file']) && is_file("{$a->paths['media']}/{$now[0]['file']}"), 'the list does not show the cover');

    // Deleting the image field deletes its photos; the model goes once its column has.
    same(303, $b->post('field.delete', ['id' => $cover])->status);
    ok(!is_file("{$a->paths['media']}/{$now[0]['file']}"), 'the photo of the deleted field was kept');
    same(303, $b->post('entries', [], ['do' => 'delete', 'ids' => array_column($a->all('SELECT id FROM entries WHERE column_id = ?', [$col]), 'id')])->status);
    same(303, $b->post('column.delete', ['id' => $col])->status);
    same(303, $b->post('model.delete', ['id' => $news])->status);
    same(0, (int) $a->value("SELECT count(*) FROM models WHERE key = 'news'"));
    ok(json_decode($a->state('last_build'), true)['ok'] && !is_dir("$html/news"), 'the news pages are still on the site');
});

test('模型模板: a model sets the templates of its pages, news its own; a column follows its model unless it chooses one; only the theme\'s templates', function () {
    $b = admin_browser('model-templates');
    $a = $b->admin;
    drop_news($b);

    // The update gave the product model the templates most of its columns had; those columns follow it now.
    $product = $a->one("SELECT * FROM models WHERE key = 'product'");
    same(['category', 'product'], [$product['list_template'], $product['item_template']]);
    same(['products', ''], array_values($a->one("SELECT list_template, item_template FROM columns WHERE slug = 'products'")));
    same(0, (int) $a->value("SELECT count(*) FROM columns WHERE list_template = 'category' OR item_template = 'product'"));
    same(['page', ''], array_values($a->one("SELECT list_template, item_template FROM models WHERE key = 'page'")));
    ok(preg_match('#<code>category</code></td><td><code>product</code>#', $b->get('models')->body) === 1, 'the list of models does not show the templates');

    // News gets an item page of its own, a template the theme adds.
    write_file("{$a->paths['template']}/maisom/pages/news.twig", "{set title={content:title} description=''}{include file=partials/header}<article class=\"news-page\">{content:title}</article>{include file=partials/footer}");
    $model = ['name' => '新闻', 'key' => 'news', 'kind' => 'list', 'list_template' => 'list', 'item_template' => 'news'];
    foreach ([['item_template' => '../home'], ['item_template' => 'home'], ['list_template' => 'nothing']] as $bad) {
        $res = $b->post('model', [], $bad + $model);
        ok($res->status === 422 && str_contains($res->body, '请从列表里选择模板。'), 'a template not in the theme was taken: ' . json_encode($bad));
    }
    same(303, $b->post('model', [], $model)->status);
    $news = (int) $a->value("SELECT id FROM models WHERE key = 'news'");
    same(['list', 'news'], array_values($a->one('SELECT list_template, item_template FROM models WHERE id = ?', [$news])));
    $form = $b->get('model', ['id' => $news])->body;
    ok(str_contains($form, '<option value="news" selected>新闻（news）</option>') && str_contains($form, '<option value="item">通用内容页（item）</option>'), 'the model form does not show its templates');

    same(303, $b->post('column', [], ['parent' => 0, 'model' => $news, 'slug' => 'news', 'is_page' => '1', 'in_nav' => '0', 'list_template' => '', 'item_template' => '',
        'name' => labels('News', '新闻', 'Actualités'), 'intro' => labels('', '', '')])->status);
    $col = (int) $a->value("SELECT id FROM columns WHERE slug = 'news'");
    ok(str_contains($b->get('column', ['id' => $col])->body, '<option value="">跟随模型：新闻（news）</option>'), 'a column cannot follow its model');
    same(303, $b->post('entry', ['column' => $col], ['column' => $col, 'slug' => 'fair', 'status' => 'published', 'date' => '2026-04-15',
        'f' => ['title' => labels('Fair', '展会', 'Salon')]])->status);
    $page = fn () => file_get_contents("{$a->paths['out']}/news/fair/index.html");
    ok(str_contains($page(), '<article class="news-page">Fair</article>'), 'the news page does not use the template of its model');

    // The model changes the pages of every column that follows it; a column's own choice wins.
    same(303, $b->post('model', ['id' => $news], ['item_template' => 'item'] + $model)->status);
    ok(!str_contains($page(), 'news-page'), 'the column did not follow its model');
    $column = column_form($a, $a->one('SELECT * FROM columns WHERE id = ?', [$col]));
    same(303, $b->post('column', ['id' => $col], ['item_template' => 'news', 'is_page' => '1', 'in_nav' => '0'] + $column)->status);
    ok(str_contains($page(), 'news-page'), 'the column\'s own template did not win');
    ok(json_decode($a->state('last_build'), true)['ok'], 'the build failed');
});

test('页面模板 of an entry: its own choice, else the page the theme has for its URL name, else the item template of its column; a copy keeps the choice', function () {
    $b = admin_browser('entry-template');
    $a = $b->admin;
    drop_news($b);
    $pages = "{$a->paths['template']}/maisom/pages";
    $twig = fn (string $class) => "{set title={content:title} description=''}{include file=partials/header}<article class=\"$class\">{content:title}</article>{include file=partials/footer}";
    same(303, $b->post('model', [], ['name' => '新闻', 'key' => 'news', 'kind' => 'list', 'list_template' => 'list', 'item_template' => 'item'])->status);
    $news = (int) $a->value("SELECT id FROM models WHERE key = 'news'");
    same(303, $b->post('column', [], ['parent' => 0, 'model' => $news, 'slug' => 'news', 'is_page' => '1', 'in_nav' => '0', 'list_template' => '', 'item_template' => '',
        'name' => labels('News', '新闻', 'Actualités'), 'intro' => labels('', '', '')])->status);
    $col = (int) $a->value("SELECT id FROM columns WHERE slug = 'news'");
    $form = ['column' => $col, 'slug' => 'fair', 'status' => 'published', 'date' => '2026-04-15', 'f' => ['title' => labels('Fair', '展会', 'Salon')]];
    same(303, $b->post('entry', ['column' => $col], $form)->status);
    $id = (int) $a->value("SELECT id FROM entries WHERE slug = 'fair'");
    $page = fn (string $slug = 'fair') => (string) file_get_contents("{$a->paths['out']}/news/$slug/index.html");
    $edit = fn (int $id) => $b->get('entry', ['id' => $id])->body;
    ok(str_contains($edit($id), '<option value="">默认：通用内容页（item）</option>') && str_contains($edit($id), '<option value="page">通用单页（page）</option>'), 'the edit page does not offer the templates');

    // The page made for it is found by the name of the item template and its URL name, without a choice.
    write_file("$pages/item-fair.twig", $twig('fair-page'));
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    ok(str_contains($page(), '<article class="fair-page">Fair</article>'), 'the page of its own was not used');
    ok(str_contains($edit($id), '<option value="">默认：item-fair</option>'), 'the edit page does not say which one it uses');

    // A choice wins; one the theme does not have is refused.
    same(303, $b->post('entry', ['id' => $id], ['template' => 'page'] + $form)->status);
    ok(!str_contains($page(), 'fair-page') && str_contains($page(), 'Fair'), 'the choice did not win');
    ok(str_contains($edit($id), '<option value="page" selected>'), 'the choice is not shown');
    foreach (['../home', 'home', 'nothing', 'item.twig'] as $bad) {
        $res = $b->post('entry', ['id' => $id], ['template' => $bad] + $form);
        ok($res->status === 422 && str_contains($res->body, '请从列表里选择页面模板。'), "$bad was taken");
    }
    same('page', $a->value('SELECT template FROM entries WHERE id = ?', [$id]));

    // A copy keeps it.
    same(303, $b->post('entry.copy', ['id' => $id])->status);
    same('page', $a->value("SELECT template FROM entries WHERE slug = 'fair-2'"));

    // A choice the theme no longer has: the default instead, and the build says so; saving the entry again is no error.
    write_file("$pages/fair-week.twig", $twig('week'));
    same(303, $b->post('entry', ['id' => $id], ['template' => 'fair-week'] + $form)->status);
    ok(str_contains($page(), 'class="week"'), 'the new template was not used');
    unlink("$pages/fair-week.twig");
    same(303, $b->post('entry', ['id' => $id], ['template' => 'fair-week'] + $form)->status);
    ok(str_contains($page(), 'fair-page'), 'the default did not take over');
    ok(str_contains(implode("\n", json_decode($a->state('last_build'), true)['warnings']), '这条内容 fair 选的页面模板 fair-week 在这套模板里没有，改用 item-fair'), 'the build does not say so');
});

test('单页 › 状态: a page switched off leaves the site, its menu and the links to it, its content stays; saving it does not switch it on; the search', function () {
    $b = admin_browser('single-off');
    $a = $b->admin;
    // The theme itself links to the page, and lists the top sections. Before the first build: PHP keeps a template it has compiled.
    $footer = "{$a->paths['template']}/maisom/partials/footer.twig";
    file_put_contents($footer, str_replace('</footer>', '<p class="more-about"><a href="{sort:link about-us}">Read more</a></p>{sort}<i>[scode]</i>{/sort}{sort about-us}<b>[name]</b>{/sort}</footer>', file_get_contents($footer), $n));
    same(1, $n);
    $model = (int) $a->value("SELECT id FROM models WHERE key = 'page'");
    same(303, $b->post('column', [], ['parent' => 0, 'model' => $model, 'slug' => 'about-us', 'is_page' => '1', 'in_nav' => '1', 'list_template' => '', 'item_template' => '',
        'name' => labels('About us', '关于我们', 'À propos'), 'intro' => labels('Who we are.', '我们是谁。', 'Qui sommes-nous.')])->status);
    $id = (int) $a->value("SELECT id FROM entries WHERE slug = 'about-us'");
    $build = function () use ($a) {
        $r = run_build($a, true);
        ok($r['ok'], json_encode($r, JSON_UNESCAPED_UNICODE));
        return file_get_contents("{$a->paths['out']}/index.html");
    };
    $home = $build();
    ok(str_contains($home, '<p class="more-about"><a href="/about-us/">Read more</a></p>') && str_contains($home, '<i>about-us</i>') && str_contains($home, '<b>About us</b>'), 'the page is not linked');

    $res = $b->post('entry.set', ['id' => $id, 'set' => 'status', 'on' => 0, 'q' => 'about']);
    same([303, "?r=pages&q=about#e$id"], [$res->status, $res->headers['Location']]);
    ok(str_contains($b->flashes(), '已关闭单页 about-us'), 'no word on it');
    $home = $build();
    ok(!is_dir("{$a->paths['out']}/about-us") && !is_dir("{$a->paths['out']}/zh/about-us"), 'the page is still on the site');
    foreach (['about-us', 'more-about', 'About us'] as $s) ok(!str_contains($home, $s), "the home page still has $s");
    ok(!str_contains(file_get_contents("{$a->paths['out']}/sitemap.xml"), 'about-us'), 'it is in the sitemap');
    $body = $b->get('pages')->body;
    ok(preg_match("#<tr id=\"e$id\">.*?</tr>#s", $body, $m) && str_contains($m[0], 'aria-checked="false"') && !str_contains($m[0], '在网站上查看'), 'the list does not show it as off');

    ok(str_contains($b->get('entry', ['id' => $id])->body, '这个单页的状态是关'), 'the editor does not say that it is off');
    $form = entry_form($a, $id);
    $form['f']['content'] = labels('<p>New.</p>', '<p>新的。</p>', '<p>Neuf.</p>');
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    ok(str_contains($b->flashes(), '这个单页的状态是关'), 'saving does not say that it is off');
    same('draft', $a->value('SELECT status FROM entries WHERE id = ?', [$id]));
    same(303, $b->post('entry.set', ['id' => $id, 'set' => 'status', 'on' => 1])->status);
    ok(str_contains($build(), 'href="/about-us/"') && str_contains(file_get_contents("{$a->paths['out']}/zh/about-us/index.html"), '新的。'), 'it did not come back');

    foreach (['关于我' => true, 'ABOUT-U' => true, '%' => false, 'nothing' => false] as $q => $found) {
        same($found, str_contains($b->get('pages', ['q' => $q])->body, "<tr id=\"e$id\">"), "searching $q");
    }
});

test('单页: a column of the single page model is a page, or a part of one; its content is edited like an entry, built, in the menu, and deleted with its column', function () {
    $b = admin_browser('single');
    $a = $b->admin;
    $model = (int) $a->value("SELECT id FROM models WHERE key = 'page'");
    $column = ['parent' => 0, 'model' => $model, 'slug' => 'about-us', 'is_page' => '1', 'in_nav' => '1', 'list_template' => '', 'item_template' => 'product',
        'name' => labels('About us', '关于我们', 'À propos'), 'intro' => labels('Who we are.', '我们是谁。', 'Qui sommes-nous.')];
    $res = $b->post('column', [], $column);
    same(303, $res->status, $res->body);
    $col = $a->one("SELECT * FROM columns WHERE slug = 'about-us'");
    same([1, ''], [$col['is_page'], $col['item_template']]); // no entries of its own
    $page = $a->one('SELECT * FROM entries WHERE column_id = ?', [$col['id']]);
    same("?r=entry&id={$page['id']}", $res->headers['Location']);
    ok(str_contains($b->flashes(), '现在填写单页的内容'), 'no word on filling in the page');
    same(['about-us', 'published'], [$page['slug'], $page['status']]);
    same('关于我们', $a->value("SELECT value FROM entry_values WHERE entry_id = ? AND lang = 'zh' AND field_id = ?", [$page['id'], field_id($a, 'page', 'title')]));

    // On 单页, not in a list of entries; its editor has no column, address or status.
    ok(str_contains($b->get('pages')->body, "?r=entry&amp;id={$page['id']}"), 'the page is not on 单页');
    ok(!str_contains($b->get('entries')->body, "?r=entry&amp;id={$page['id']}"), 'the page is listed with the entries');
    $editor = $b->get('entry', ['id' => $page['id']])->body;
    ok(!str_contains($editor, 'name="slug"') && !str_contains($editor, 'name="status"') && str_contains($editor, 'name="f[content][zh]"'), 'the editor is not a single page\'s');

    // Its content, filtered; the form cannot move it, rename it or make it a draft.
    $form = entry_form($a, (int) $page['id']);
    $form['f']['content'] = labels('<p>We <b>make</b> fans.</p><script>alert(1)</script>', '<p>我们做风扇。</p>', '<p>Nous <i>faisons</i> des ventilateurs.</p><img src=x onerror=alert(1)>');
    $res = $b->post('entry', ['id' => $page['id']], ['slug' => 'moved', 'status' => 'draft', 'column' => 1] + $form);
    same(303, $res->status, $res->body);
    same([$col['id'], 'about-us', 'published'], $a->db->query("SELECT column_id, slug, status FROM entries WHERE id = {$page['id']}")->fetch(PDO::FETCH_NUM));
    same('<p>We <b>make</b> fans.</p>', $a->value("SELECT value FROM entry_values WHERE entry_id = ? AND lang = 'en' AND field_id = ?", [$page['id'], field_id($a, 'page', 'content')]));
    same(1, (int) $a->value("SELECT count(*) FROM logs WHERE type = 'change' AND message = '修改单页 about-us'"));
    same(400, $b->post('entry.delete', ['id' => $page['id']])->status); // only with its column

    // On the site in every language, and in the menu of every page.
    ok(json_decode($a->state('last_build'), true)['ok'], 'the build failed');
    $html = $a->paths['out'];
    $en = file_get_contents("$html/about-us/index.html");
    ok(str_contains($en, 'About us') && str_contains($en, 'Who we are.') && str_contains($en, '<p>We <b>make</b> fans.</p>') && !str_contains($en, 'alert(1)'), 'the English page is wrong');
    ok(str_contains(file_get_contents("$html/zh/about-us/index.html"), '我们做风扇。'), 'the Chinese page is wrong');
    ok(!str_contains(file_get_contents("$html/fr/about-us/index.html"), 'onerror'), 'the French page is not filtered');
    ok(str_contains(file_get_contents("$html/index.html"), 'href="/about-us/"') && str_contains(file_get_contents("$html/sitemap.xml"), '/about-us/'), 'the page is not in the menu or the sitemap');

    // Its address follows the column's; deleting the column deletes the page and its pages.
    same(303, $b->post('column', ['id' => $col['id']], ['slug' => 'company'] + $column)->status);
    same('company', $a->value('SELECT slug FROM entries WHERE id = ?', [$page['id']]));
    ok(is_file("$html/company/index.html") && file_get_contents("$html/about-us/moved.txt") === "/company/\n", 'the page did not move with its column');
    same(303, $b->post('column.delete', ['id' => $col['id']])->status);
    same(0, (int) $a->value('SELECT count(*) FROM entries WHERE id = ?', [$page['id']]));
    ok(!is_dir("$html/company"), 'the deleted page is still on the site');

    // Unticked, it is not a page of its own: its content shows where the theme puts it, as about on the home page.
    same(303, $b->post('column', [], ['slug' => 'team', 'is_page' => '0', 'in_nav' => '0'] + $column)->status);
    $col = $a->one("SELECT * FROM columns WHERE slug = 'team'");
    $page = $a->one('SELECT * FROM entries WHERE column_id = ?', [$col['id']]);
    same([0, 'team', 'published'], [$col['is_page'], $page['slug'], $page['status']]);
    ok(json_decode($a->state('last_build'), true)['ok'] && !is_dir("$html/team"), 'a part of a page was built as a page');
    $list = $b->get('pages')->body;
    ok(str_contains($list, '不单独成页') && !str_contains($list, '/team/'), '单页 gives it an address');
    ok(str_contains($b->get('entry', ['id' => $page['id']])->body, '不单独成页'), 'the editor does not say where it shows');

    // In the menu it links to its part of the home page, which the theme has to have: here it has not.
    same(303, $b->post('column', ['id' => $col['id']], ['slug' => 'team', 'is_page' => '0', 'in_nav' => '1'] + $column)->status);
    $report = json_decode($a->state('last_build'), true);
    ok(!$report['ok'] && str_contains($report['error'], '断链 /#team'), json_encode($report, JSON_UNESCAPED_UNICODE));
});
