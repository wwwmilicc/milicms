<?php
// 栏目 › 导出 and 导入 (columns.php): the navigation of a site as a CSV, the same as 栏目导入.csv of 生成模板.
declare(strict_types=1);

test('栏目 导入: a model the site lacks comes, fields and all, from the starter of a theme in template/; else nothing is imported', function () {
    $b = admin_browser('columns-io');
    $a = $b->admin;
    ok((bool) preg_match('/<dialog id="columns-import"[^>]* open>/', $b->get('columns', ['import' => 1])->body), '?import=1 does not open the dialog of 导入');
    $state = fn () => [$a->all('SELECT * FROM columns ORDER BY id'), $a->all('SELECT * FROM column_i18n ORDER BY column_id, lang'),
        $a->all('SELECT * FROM models ORDER BY id'), $a->all('SELECT * FROM model_fields ORDER BY id'), $a->all('SELECT * FROM entries ORDER BY id')];
    $import = function (string $text, string $name = '栏目.csv') use ($b): string {
        $path = scratch('columns-file') . "/$name";
        file_put_contents($path, $text);
        same(303, $b->post('columns.import', [], [], ['file' => [upload($path)]])->status);
        return $b->flashes();
    };
    // Another site's columns, as 生成模板 writes them: a model of their own, names in Chinese only.
    $events = "网址名(slug),上级栏目(parent),模型(model),名称-中文(name.zh),简介-中文(intro.zh)\r\nevents,,event,活动,近期的活动\r\nexpo,events,event,展会,\r\n";

    // A file that is no CSV, or a model no theme has: nothing is imported.
    $before = $state();
    foreach ([['{"type": "mili-columns", "version": 1}', '栏目.json', '这不是栏目导入文件'], [$events, '栏目.csv', '第 2 行：模型「event」网站里没有，template 里模板的 starter 里也没有']] as [$text, $name, $error]) {
        $flash = $import($text, $name);
        ok(str_contains($flash, $error), "no error \"$error\": $flash");
        same($before, $state());
    }

    // A theme in template/ (not the site's) whose starter has the model: it comes with its fields, then the columns.
    $dir = "{$a->paths['template']}/events-theme";
    mkdir($dir, 0777, true);
    file_put_contents("$dir/theme.json", json_encode(['name' => '活动', 'starter' => ['languages' => [['code' => 'zh', 'name' => '中文']],
        'models' => [['key' => 'event', 'name' => '活动', 'kind' => 'list', 'fields' => [['key' => 'place', 'name' => '地点', 'type' => 'text', 'label' => ['zh' => '地点']]]]]]], JSON_UNESCAPED_UNICODE));
    $flash = $import($events);
    foreach (['新建模型 event', '新增字段 event.place', '新建栏目 events', '新建栏目 expo', '先用 zh 的名称代替'] as $part) ok(str_contains($flash, $part), "the flash does not say \"$part\": $flash");
    $id = (int) $a->value("SELECT id FROM columns WHERE slug = 'events'");
    $langs = array_column($a->languages(), 'code');
    sort($langs);
    same(array_fill_keys($langs, '活动'), array_column($a->all('SELECT lang, name FROM column_i18n WHERE column_id = ? ORDER BY lang', [$id]), 'name', 'lang'));
    same($id, (int) $a->value("SELECT parent_id FROM columns WHERE slug = 'expo'"));
    same(array_fill_keys($langs, '地点'), array_column($a->all("SELECT i.lang, i.label FROM field_i18n i JOIN model_fields f ON f.id = i.field_id
        JOIN models m ON m.id = f.model_id WHERE m.key = 'event' AND f.key = 'place' ORDER BY i.lang"), 'label', 'lang'), 'the labels of the field');
    $build = json_decode($a->state('last_build'), true);
    ok($build['ok'], 'the build after the import failed: ' . ($build['error'] ?? ''));
    ok(is_file("{$a->paths['out']}/events/index.html"), 'the imported column has no page');
});

test('栏目 导出 and 导入 of a CSV: Excel can open it, edit it and save it as UTF-8 or GBK; a wrong row imports nothing', function () {
    $b = admin_browser('columns-csv');
    $a = $b->admin;
    $state = fn () => [$a->all('SELECT * FROM columns ORDER BY id'), $a->all('SELECT * FROM column_i18n ORDER BY column_id, lang')];
    $export = function () use ($b): string {
        $res = $b->get('columns.export');
        same(200, $res->status);
        same('text/csv; charset=UTF-8', $res->headers['Content-Type'] ?? '');
        ok(str_contains($res->headers['Content-Disposition'] ?? '', '.csv"'), 'the CSV is not named .csv');
        ok(str_starts_with($res->body, "\xEF\xBB\xBF"), 'the CSV has no BOM, so Excel shows it garbled');
        return $res->body;
    };
    $import = function (string $csv) use ($b): string {
        $path = scratch('columns-csv') . '/栏目.csv';
        file_put_contents($path, $csv);
        same(303, $b->post('columns.import', [], [], ['file' => [upload($path)]])->status);
        return $b->flashes();
    };

    $csv = $export();
    [$rows, $first] = columns_csv_rows($csv);
    same(array_column(column_tree($a), 'slug'), array_column($rows, 'slug'), 'the rows of the CSV');
    same($a->defaultLang(), $first);
    ok(str_contains(strtok($csv, "\r\n"), '名称-中文(name.zh)'), 'the header has no 名称-中文(name.zh)');
    $top = $rows[0];
    same([2, ''], [$top['line'], $top['parent'] ?? '']);

    // The site's own CSV: it has all of it already.
    $before = $state();
    ok(str_starts_with($import($csv), '网站已经有文件里的全部栏目，没有导入什么。'), 'the own CSV is not all there already');
    same($before, $state());

    // Rows added in Excel: one under a column of the site, one under a row after it; names in Chinese only; a name
    // that starts as a formula does, which the export writes with a ' first. Excel on a Chinese Windows saves GBK.
    $model = $top['model'];
    preg_match_all('/\(([a-z_.]+)\)/', strtok($csv, "\r\n"), $keys);
    $row = fn (array $cells) => implode(',', array_map(fn ($k) => $cells[$k] ?? '', $keys[1])) . "\r\n";
    $added = "\r\n\r\n" . $row(['slug' => 'expo', 'parent' => 'events', 'model' => $model, 'name.zh' => '展会'])
        . $row(['slug' => 'events', 'model' => $model, 'name.zh' => "'=近期活动", 'intro.zh' => '活动简介', 'in_nav' => '否'])
        . $row(['slug' => 'news-cn', 'parent' => $top['slug'], 'model' => $model, 'name.zh' => '公司新闻', 'is_page' => '是']);
    $flash = $import(mb_convert_encoding(substr($csv, 3) . $added, 'GB18030', 'UTF-8'));
    foreach (['新建栏目 events', '新建栏目 expo', '新建栏目 news-cn', '先用 zh 的名称代替'] as $part) ok(str_contains($flash, $part), "the flash does not say \"$part\": $flash");
    $col = fn (string $slug) => $a->one('SELECT c.*, (SELECT slug FROM columns p WHERE p.id = c.parent_id) AS parent FROM columns c WHERE slug = ?', [$slug]);
    same([null, 0], [$col('events')['parent'], (int) $col('events')['in_nav']]);
    same(['events', 1], [$col('expo')['parent'], (int) $col('expo')['in_nav']]);
    same($top['slug'], $col('news-cn')['parent']);
    $names = $a->all('SELECT lang, name, intro FROM column_i18n WHERE column_id = ? ORDER BY lang', [$col('events')['id']]);
    same(['en' => '=近期活动', 'fr' => '=近期活动', 'zh' => '=近期活动'], array_column($names, 'name', 'lang'));
    same('活动简介', $names[0]['intro']);
    ok(json_decode($a->state('last_build'), true)['ok'], 'the build after the CSV import failed');

    // Exported again, the formula stays text; imported again, nothing changes.
    $csv = $export();
    ok(str_contains($csv, ",'=近期活动,"), 'the name that starts with = is not written as text');
    $before = $state();
    ok(str_starts_with($import($csv), '网站已经有文件里的全部栏目'), 'the CSV of the import is not all there already');
    same($before, $state());

    // A wrong row, or a wrong header, imports nothing: not even the rows before it.
    $head = "网址名(slug),上级栏目(parent),模型(model),名称(name.zh),在导航里(in_nav)\r\n";
    $wrong = [
        "网址名(slug),标题(title)\r\nx,y\r\n" => '第 1 行：表头「标题(title)」认不出来',
        "名称(name.zh)\r\n关于\r\n" => '表头里没有「网址名(slug)」这一列',
        $head => '文件里没有栏目',
        $head . "team,,$model,团队,\r\nTeam 2,,$model,团队2,\r\n" => '第 3 行：网址名「Team 2」只能用小写字母',
        $head . "team,,$model,团队,\r\nteam,,$model,团队,\r\n" => '第 3 行：网址名 team 和第 2 行重复了',
        $head . "team,,$model,团队,\r\nboard,team,nope,董事会,\r\n" => '第 3 行：模型「nope」网站里没有',
        $head . "team,nobody,$model,团队,\r\n" => '第 2 行：上级栏目 nobody 文件里和网站里都没有',
        $head . "team,board,$model,团队,\r\nboard,team,$model,董事会,\r\n" => '第 2、3 行：上级栏目绕成了一个圈',
        $head . "team,,$model,团队,也许\r\n" => '第 2 行：在导航里(in_nav) 要写 是 或 否',
        $head . "team,,$model,,\r\n" => '第 2 行：没有名称',
        $head . "team,,$model,团队,\r\nassets,,$model,素材,\r\n" => '第 3 行：顶级栏目不能用 assets',
    ];
    foreach ($wrong as $file => $error) {
        $flash = $import((string) $file);
        ok(str_contains($flash, $error), "no error \"$error\": $flash");
        same($before, $state());
    }
});

test('栏目 only: the list cannot make, change or import a single page, which is of 单页', function () {
    $b = admin_browser('columns-role');
    $a = $b->admin;
    $a->run("INSERT INTO roles (name, menus, created_at) VALUES ('栏目', 'columns', 'x')");
    $a->run("INSERT INTO users (username, password_hash, created_at, role_id) VALUES ('mapper', ?, 'x', ?)", [password_hash('correct horse battery', PASSWORD_DEFAULT), (int) $a->value('SELECT max(id) FROM roles')]);
    $b->session = [];
    same(303, $b->login('mapper')->status);
    $single = $a->one("SELECT c.id, c.model_id, m.key FROM columns c JOIN models m ON m.id = c.model_id WHERE m.kind = 'single' LIMIT 1");
    $list = (int) $a->value("SELECT id FROM models WHERE kind = 'list' LIMIT 1");
    ok($single && $list, 'the test needs a single page and a list model');
    $state = fn () => [$a->all('SELECT * FROM columns ORDER BY id'), $a->all('SELECT * FROM column_i18n ORDER BY column_id, lang'), $a->all('SELECT * FROM entries ORDER BY id')];
    $before = $state();
    $res = $b->post('columns', [], ['col' => [$single['id'] => ['name' => '改名']]]);
    ok($res->status === 422 && str_contains($res->body, '你的账号不能管理单页'), "a single page was changed on the list: $res->status");
    $res = $b->post('columns.add', [], ['parent' => '0', 'model' => (string) $single['model_id'], 'lines' => '关于|sneaky-page']);
    ok($res->status === 422 && str_contains($res->body, '你的账号不能管理单页'), "a single page was added on the list: $res->status");
    $path = scratch('columns-role') . '/栏目.csv';
    file_put_contents($path, "网址名(slug),上级栏目(parent),模型(model),名称-中文(name.zh),简介-中文(intro.zh)\r\nsneaky-page,,{$single['key']},关于,\r\n");
    same(303, $b->post('columns.import', [], [], ['file' => [upload($path)]])->status);
    ok(str_contains($b->flashes(), '你的账号不能管理单页'), 'a single page was imported');
    same($before, $state());
    // The columns of a list are its own.
    same(303, $b->post('columns.add', [], ['parent' => '0', 'model' => (string) $list, 'lines' => 'Events|events-x'])->status);
    same(1, (int) $a->value("SELECT count(*) FROM columns WHERE slug = 'events-x'"));
});
