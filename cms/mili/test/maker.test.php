<?php
// 生成模板 (app/maker): a theme made from each static site of test/fixture/maker, written by hand for these tests:
// cn-corp (UTF-8, .html, a Chinese company), gbk-table (GBK, .htm in folders, a layout of tables), bootstrap-en (an
// English shop in the style of Bootstrap 5, its files in assets/, a blog; written by a script, see its pages). Each
// theme builds a site in its trial, and its 栏目导入.csv goes into a site through 栏目 › 导入.
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/maker/make.php';

/** The theme made from a copy of the site test/fixture/maker/$name: what TemplateMaker::run() returns. Made once. */
function made_theme(string $name): array
{
    static $made = [];
    if (!isset($made[$name])) {
        $dir = scratch("maker-$name") . "/$name";
        copy_tree(__DIR__ . "/fixture/maker/$name", $dir);
        $made[$name] = (new TemplateMaker([$dir], null, fn (string $s) => null))->run();
    }
    return $made[$name];
}

test('生成模板: each test site becomes a theme that builds, its pages like the old ones, its parts made of tags', function () {
    // name => [columns, entries, least likeness in %]
    foreach (['cn-corp' => [17, 24, 90], 'gbk-table' => [7, 11, 90], 'bootstrap-en' => [7, 11, 90]] as $name => [$columns, $entries, $least]) {
        $r = made_theme($name);
        ok($r['ok'], "$name: the trial build failed: {$r['error']}");
        same([$name, $columns, $entries], [$r['theme'], $r['columns'], $r['entries']], "$name: what was found");
        ok($r['likeness'] >= $least, "$name: only {$r['likeness']}% like the old pages");
        $dir = $r['themeDir'];
        foreach (['theme.json', 'pages/home.twig', 'pages/list.twig', 'pages/item.twig'] as $f) ok(is_file("$dir/$f"), "$name: no $f");
        ok(is_file($r['report']) && str_contains((string) file_get_contents($r['report']), '试生成'), "$name: no report of the trial");
        $all = implode("\n", array_map('file_get_contents', [...glob("$dir/pages/*.twig"), ...glob("$dir/partials/*.twig")]));
        foreach (['{nav', '{list', '{content:', '{site:'] as $tag) ok(str_contains($all, $tag), "$name: no $tag in the templates");
        // The tags in their short forms, and no title or description that {page:title} and {page:description} give by themselves.
        foreach ([...glob("$dir/pages/*.twig"), ...glob("$dir/partials/*.twig")] as $f) {
            ok(!preg_match('/\{(?:list|sort|content)\b[^{}]* scode=|\sgid=|\{pics[^}]* field=|\s(?:page|filled)=1|\{(?:else)?if\(|\{set title\}/', $t = (string) file_get_contents($f), $m), "$name: a long form in " . basename($f) . ': ' . ($m[0] ?? ''));
            same(short_tags($t), $t, "$name: " . basename($f) . ' can be shorter');
        }
        ok(!preg_match('/\{set (?:title|description)/', (string) file_get_contents("$dir/pages/home.twig")), "$name: home.twig sets what the home page has by itself");
        [$rows] = columns_csv_rows((string) file_get_contents("{$r['dir']}/栏目导入.csv"));
        ok(count($rows) >= $columns, "$name: 栏目导入.csv has " . count($rows) . " rows");
    }
});

test('生成模板: a section of cases is of the model 案例 (case), its fields the ones a new site has; the other sections stay products and news', function () {
    $starter = json_decode((string) file_get_contents(made_theme('cn-corp')['themeDir'] . '/theme.json'), true)['starter'];
    $flat = function (array $columns) use (&$flat): array {
        $out = [];
        foreach ($columns as $c) $out += [$c['slug'] => $c['model']] + $flat($c['children'] ?? []);
        return $out;
    };
    $models = $flat($starter['columns']);
    $cases = array_keys($models, 'case', true);
    ok($cases !== [] && !array_filter($cases, fn ($slug) => !str_contains($slug, 'case')), 'the sections of cases: ' . json_encode($models, JSON_UNESCAPED_UNICODE));
    ok(in_array('product', $models, true) && in_array('news', $models, true), 'no products or no news: ' . json_encode($models));
    $case = array_column($starter['models'], null, 'key')['case'];
    same(['案例', ['summary', 'body', 'photos']], [$case['name'], array_column($case['fields'], 'key')]);
});

test('生成模板: the language of the starter has its own name, also when the site has news or cases', function () {
    foreach (['cn-corp' => ['zh', '中文', '中文'], 'gbk-table' => ['zh', '中文', '中文'], 'bootstrap-en' => ['en', 'English', 'EN']] as $name => $want) {
        $languages = json_decode((string) file_get_contents(made_theme($name)['themeDir'] . '/theme.json'), true)['starter']['languages'];
        same([$want], array_map(fn ($l) => [$l['code'], $l['name'], $l['short']], $languages), $name);
    }
});

test('生成模板: a slideshow becomes {slide home} with its slides in the starter; dates, authors, 上一篇 as the pages had them', function () {
    foreach (['cn-corp' => 2, 'bootstrap-en' => 3, 'gbk-table' => 0] as $name => $count) {
        $r = made_theme($name);
        $home = (string) file_get_contents("{$r['themeDir']}/pages/home.twig");
        same($count > 0, str_contains($home, '{slide home}'), "$name: {slide home} in home.twig");
        same($count > 0, str_contains((string) file_get_contents($r['report']), '轮播图片 → {slide home}'), "$name: {slide home} in the report");
        $starter = json_decode((string) file_get_contents("{$r['themeDir']}/theme.json"), true)['starter'];
        same($count, count($starter['slides']['home'] ?? []), "$name: the slides of the starter");
    }
    $r = made_theme('bootstrap-en');
    $slide = json_decode((string) file_get_contents("{$r['themeDir']}/theme.json"), true)['starter']['slides']['home'][0];
    same(['assets/img/hero-1.jpg', '/products/tents/', ['en' => 'Sleep under the stars'], ['en' => 'Tents for one night or for a month.']],
        [$slide['image'], $slide['link'] ?? null, $slide['title'] ?? null, $slide['subtitle'] ?? null], 'bootstrap-en: the first slide');
    $home = (string) file_get_contents("{$r['themeDir']}/pages/home.twig");
    ok(str_contains($home, '<div class="carousel-item{first} active{/first}">') && str_contains($home, '<h2>[title]</h2><p>[subtitle]</p>'), "bootstrap-en: the slide's template:
$home");
    $post = (string) file_get_contents("{$r['themeDir']}/pages/news.twig");
    ok(str_contains($post, "<time>{content:date style='F j, Y'}</time> · By {content:author}"), "bootstrap-en: the date and author of a post:
$post");
    // The site calls the older news 上一篇: the entry after this one in the list, newest first.
    $news = (string) file_get_contents(made_theme('cn-corp')['themeDir'] . '/pages/news.twig');
    ok(str_contains($news, '上一篇：{if {content:nextlink}}'), "cn-corp: 上一篇 should link the next entry:
$news");
});

test('生成模板: CSS of the page with braces, Twig in a comment and &quot; in a style stays text, its url() converted', function () {
    $dir = scratch('maker-css') . '/cn-corp';
    copy_tree(__DIR__ . '/fixture/maker/cn-corp', $dir);
    foreach (glob("$dir/*.html") as $f) {
        $html = str_replace('</head>', "<style>@media(max-width:600px){#nav{color:red}} .hero{background:url(images/nybanner.jpg)} /* {{ 7*7 }} */</style>\n</head>", (string) file_get_contents($f));
        file_put_contents($f, str_replace('style="background-image:url(images/nybanner.jpg)"', 'style="font-family:&quot;Microsoft YaHei&quot;;background-image:url(images/nybanner.jpg)"', $html));
    }
    file_put_contents("$dir/css/style.css", '.root{background:url(/images/nybanner.jpg)} .rel{background:url(../images/nybanner.jpg)}', FILE_APPEND);
    $r = (new TemplateMaker([$dir], null, fn (string $s) => null))->run();
    ok($r['ok'], "the trial build failed: {$r['error']}");
    // The style sheet goes along as a file, which no build changes: relative addresses only.
    ok(str_contains((string) file_get_contents("{$r['themeDir']}/assets/css/style.css"), '.root{background:url(../images/nybanner.jpg)} .rel{background:url(../images/nybanner.jpg)}'), 'the addresses in the style sheet');
    $all = implode("\n", array_map('file_get_contents', [...glob("{$r['themeDir']}/pages/*.twig"), ...glob("{$r['themeDir']}/partials/*.twig")]));
    ok(str_contains($all, "{{ '{' }}#nav{color:red}} .hero{background:url(/assets/images/nybanner.jpg)} /* {{ '{' }}{ 7*7 }} */"), "the style:\n$all");
    ok(str_contains($all, 'style="font-family:&quot;Microsoft YaHei&quot;;background-image:url(/assets/images/nybanner.jpg)"'), "the style attribute:\n$all");
});

test('生成模板: a link in the folder to a file outside it is not copied into the theme', function () {
    $dir = scratch('maker-link');
    copy_tree(__DIR__ . '/fixture/maker/cn-corp', "$dir/cn-corp");
    file_put_contents("$dir/secret.png", 'not of the site');
    if (!@symlink("$dir/secret.png", "$dir/cn-corp/images/x.png")) return; // Windows without the right to make links
    file_put_contents("$dir/cn-corp/about.html", str_replace('</body>', '<img src="images/x.png"></body>', (string) file_get_contents("$dir/cn-corp/about.html")));
    $r = (new TemplateMaker(["$dir/cn-corp"], null, fn (string $s) => null))->run();
    ok($r['ok'], "the trial build failed: {$r['error']}");
    ok(!glob("{$r['themeDir']}/assets/images/x.png"), 'the link was copied');
});

test('生成模板: a page declared UTF-8 with a bad byte stays UTF-8; one declared UTF-8 but written in GBK is read as GBK', function () {
    $f = scratch('maker-utf8') . '/a.html';
    file_put_contents($f, "<meta charset=\"utf-8\"><title>关于我们\xE5</title>");
    same('<meta charset="utf-8"><title>关于我们?</title>', mk_read_html($f)[0]);
    file_put_contents($f, '<meta charset="utf-8"><title>' . mb_convert_encoding('关于我们', 'GB18030', 'UTF-8') . '</title>');
    same('<meta charset="utf-8"><title>关于我们</title>', mk_read_html($f)[0]);
});

test('生成模板: 栏目导入.csv goes into a site through 栏目 › 导入, the models it lacks from the theme put into template/', function () {
    $b = admin_browser('maker-import');
    $a = $b->admin;
    $r = made_theme('cn-corp');
    copy_tree($r['themeDir'], "{$a->paths['template']}/{$r['theme']}");
    same(303, $b->post('columns.import', [], [], ['file' => [upload("{$r['dir']}/栏目导入.csv")]])->status);
    $flash = $b->flashes();
    ok(str_contains($flash, '已导入') && str_contains($flash, '新建栏目'), "the import did not add columns: $flash");
    [$rows] = columns_csv_rows((string) file_get_contents("{$r['dir']}/栏目导入.csv"));
    foreach ($rows as $c) ok((bool) $a->value('SELECT 1 FROM columns WHERE slug = ?', [$c['slug']]), "no column {$c['slug']} after the import");
    $build = json_decode($a->state('last_build'), true);
    ok($build['ok'], 'the build after the import failed: ' . ($build['error'] ?? ''));
});
