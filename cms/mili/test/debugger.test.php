<?php
// The tags of MILICMS调试器.exe (mili/debugger.php tags): tag_catalog() with app/admin/snippets.php, the same for every site.
declare(strict_types=1);

/** The records of tag_catalog(), each a list of its fields. */
function catalog_records(string $out): array
{
    ok(str_ends_with($out, "\x1E"), 'the last record is not ended');
    return array_map(fn ($r) => explode("\x1F", $r), explode("\x1E", substr($out, 0, -1)));
}

test('MILICMS调试器: each page of tags has its icon and line, and each tag compiles in the sandbox of the site templates', function () {
    $records = catalog_records(tag_catalog());
    $tabs = array_values(array_filter($records, fn ($r) => $r[0] === 'T'));
    same(['网页', '首页', '单页', '列表页', '详情页', '表单搜索', '语法', '标签速查'], array_column($tabs, 1));
    foreach ($tabs as $t) {
        same(4, count($t), 'a page without its icon and line: ' . implode(' | ', $t));
        ok(preg_match('/^E[0-9A-F]{3}$/', $t[2]) === 1, "{$t[1]}: the icon {$t[2]} is not a glyph of Segoe MDL2 Assets");
        ok($t[3] !== '', "{$t[1]}: no line under the name");
    }
    same([], array_values(array_filter($records, fn ($r) => !in_array($r[0], ['T', 'G', 'I'], true))), 'a record of another kind');

    // Each code works when pasted: a value of a list ([title], [slide:image]) is pasted inside its list.
    $twig = (fn () => $this->twig)->call(new Pages(__DIR__ . '/fixture/template/maisom', ['languages' => [], 'default_lang' => 'en', 'settings' => []]));
    $lists = ['list' => '{list}%s{/list}', 'nav' => '{nav}%s{/nav}', 'sort' => '{sort}%s{/sort}', 'pics' => '{pics}%s{/pics}', 'field' => '{field}%s{/field}',
        'lang' => '{lang}%s{/lang}', 'position' => '{position}%s{/position}', 'slide' => '{slide home}%s{/slide}', 'link' => '{link footer}%s{/link}',
        'form' => '{form feedback}%s{/form}'];
    $fields = ['price', 'content']; // [price] is a field of the site's model
    $n = $short = 0;
    foreach ($records as $r) {
        if ($r[0] !== 'I') continue;
        same(4, count($r), 'a tag without its name, code and text: ' . implode(' | ', $r));
        ok($r[1] !== '' && $r[2] !== '' && $r[3] !== '', 'an empty field: ' . implode(' | ', $r));
        // The generator is for any theme: the words of a theme's lang/*.json are only in the tag that explains them.
        ok($r[1] === '界面文字' || !str_contains($r[2], '{label:'), "{$r[1]}: a word of one theme: {$r[2]}");
        $code = $r[2];
        preg_match_all('/\[(\w+):/', $code, $m);
        foreach (array_unique($m[1]) as $kind) if (isset($lists[$kind]) && !preg_match('/\{' . $kind . '[\s}]/', $code)) $code = sprintf($lists[$kind], $code);
        // [title] outside a list is text, and {if [active]} there a slip: alone in the catalogue they are of {list} or {nav}
        if (preg_match('/^(?:[^{]*|\{if )\[([a-z]+)[\s\]|]/', $code, $m)) {
            $code = sprintf($lists[in_array($m[1], ['i', 'n', ...CMS_ENTRY_FIELDS, ...$fields], true) ? 'list' : 'nav'], $code);
            $short++;
        }
        // the cards teach the short forms: {list news}, [title], {if [i]=1}; {set title=…} only for another title
        ok(!preg_match('/\{(?:list|sort|content)\b[^{}]* scode=|\sgid=|\{pics[^}]* field=|\{form[^}]* code=|\s(?:page|filled|required)=1|\{(?:else)?if\(/', $r[2], $m), "{$r[1]}: a long form: " . ($m[0] ?? ''));
        ok($r[1] === '另设标题和描述' || !str_contains($r[2], '{set title='), "{$r[1]}: {page:title} needs no {set title=…}");
        try {
            $made = cms_tags($code, $fields);
            ok(!preg_match('/\[[a-z]+(?:\s[^\]]*)?\]/', $made), "a value that stays text: $made");
            $twig->createTemplate($made)->unwrap()->ensureSecurityChecked();
        } catch (Throwable $e) {
            throw new RuntimeException("{$r[1]}: {$e->getMessage()}\n$code");
        }
        $n++;
    }
    ok($n >= 200 && $short >= 8, "only $n tags, $short of them short values");
});

test('MILICMS调试器: 三级导航 nests three levels of the navigation, and a level without columns has no <ul>', function () {
    $t = tag_site();
    foreach ((require ROOT . '/mili/app/admin/snippets.php')['网页']['groups']['页头'] as $item) if ($item[0] === '三级导航') $code = $item[1];
    $html = tag_render($t, $code, 'zh');
    ok((bool) preg_match('#<li><a href="/zh/products/">[^<]+</a>\s*<ul><li><a href="/zh/products/smart-appliances/">[^<]+</a>\s*<ul><li><a href="/zh/products/smart-appliances/\#fans">#', $html), "no third level: $html");
    ok(!str_contains($html, '<ul></ul>'), "an empty level: $html");
});
