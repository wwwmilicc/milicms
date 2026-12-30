<?php
// 开发手册 (help.php) as the admin's page and as Markdown: its parts in one language, the Markdown for an AI or for
// doc/开发手册.md (mili/tools/manual.php), and the codes of the site's own fields. page_help (system.php) adds the site's
// lists. Like help.php, the texts here are written in both languages, so i18n.php skips this file.
declare(strict_types=1);

/**
 * 关于 MILICMS, at the top of the 开发手册 (its page and its Markdown), in the language $ui: paragraphs with `code` in
 * backquotes. MILICMS调试器.exe says the same in 说明 › 关于 (ui.rs, ABOUT).
 */
function milicms_about(string $ui): array
{
    if ($ui === 'en') return [
        'MILICMS is an open-source content management system for company showcase websites, made and tuned for AI. Its tags are clear and simple: easy for an AI to understand when it makes the templates of a site, and easier still for a beginner learning to build a company website of their own. The MILI in its name is Mili, the author\'s little dog: MILICMS was made in memory of Mili, and is open to everyone who wants a website of their own.',
        'It is made for the wave of websites built with AI: let AI help build your company website. Say what kind of site you want; the AI writes the templates by this manual; MILICMS fills them with the company details, products and news entered in the admin and builds the whole site.',
        'A secure CMS that AI has polished again and again, so nobody has to reinvent the wheel. The admin, the tags, the themes and the program that builds the site are ready-made, and AI has checked, tested and corrected them over and over. PHP compatibility counts as much as security: it runs on PHP 8.2 and 8.3 and on ordinary shared hosting, so you need no server of your own and a website costs less to put online.',
        'Tags that read at a glance. `{site:phone}` or `{list}…{/list}` say what they do, so an AI seldom gets them wrong; and when it does, the build names the file and the line and the site stays as it was.',
        'A manual for AI. This manual also comes as Markdown (the link below the contents of the Developer manual page) and has a cheat sheet for AI: hand all of it to an AI and it can write a whole theme.',
        'Old pages into a theme. 生成模板 (Make theme) of the MILICMS debugger turns finished static pages into a theme, with their sections and content.',
        'A static site. Visitors get only pages, styles and pictures: fast, safe, and at home on any host. The admin and the database stay with you.',
        'Ready for search engines. Every page of the themes that come with it has a title, a description, keywords, the canonical address, the other languages, a share image and structured data; each section and entry can also have an SEO title, keywords and description of its own.',
        'May every site made with MILICMS be as lovable as Mili.',
    ];
    return [
        'MILICMS 是一个定位企业展示型网站的开源网站管理系统，专门针对 AI 优化开发：标签清晰简洁，不仅方便 AI 理解制作网站模板，更加方便新手学习搭建属于自己的企业网站。名字里的 MILI，是作者的小狗米莉：MILICMS 为纪念米莉而做，开源给每一个想要自己网站的人。',
        '它顺着 AI 做网站的潮流来设计：让 AI 帮忙做企业网站。你说清楚想要什么样的网站，AI 照着这份手册写模板，MILICMS 把后台里填的公司信息、产品和新闻套进模板，生成整个网站。',
        'AI 反复打磨的安全 CMS，不用重复造轮子。后台、标签、模板和生成网站的程序都是现成的，由 AI 一遍遍检查、测试和修改过。PHP 兼容性和安全性一样看重：PHP 8.2、8.3 都能运行，普通的虚拟主机就能部署，不用另买服务器，部署网站的成本更低。',
        '标签一看就懂。`{site:phone}`、`{list}…{/list}` 这样的写法说的就是它做的事，AI 写起来不容易错；写错了，生成时会指出文件和行号，网站保持原样。',
        '手册写给 AI 读。这份手册还有 Markdown 版（后台「开发手册」页左边目录的下面），里面有一节「给 AI 的速查」：整份交给 AI，它就能写出一套模板。',
        '旧网页直接变模板。MILICMS 调试器的「生成模板」把现成的静态网页自动做成模板，栏目和内容一起带过来。',
        '网站是纯静态的。访客拿到的只有网页、样式和图片：打开快，也安全，放在任何主机上都能用。后台和数据库留在你自己手里。',
        '为搜索引擎做好了准备。自带的模板每一页都写好标题、描述、关键词、规范网址、各语言版本、分享图片和结构化数据；栏目和每条内容还能单独设 SEO 标题、关键词和描述。',
        '愿每一个用 MILICMS 做出来的网站，都像米莉一样招人喜欢。',
    ];
}

/** The version of MILICMS: the newest of its changelog (changelog.php), such as 3.1. */
function milicms_version(): string
{
    return milicms_log('zh')[0]['version'];
}

/**
 * The changelog of MILICMS (changelog.php), newest first, in the language $lang (the admin's, or a site page's) or else
 * in English: [['version' => '3.1', 'date' => '2026-12-06' or '', 'items' => [HTML, …]], …].
 */
function milicms_log(string $lang): array
{
    static $log = null;
    $log ??= require __DIR__ . '/changelog.php';
    return array_map(fn ($v) => ['items' => array_map(fn ($item) => $item[$lang] ?? $item['en'], $v['items'])] + $v, $log);
}

/** The parts of help.php in the language $ui (zh or en), their texts still with `code` in backquotes. */
function help_sections(string $ui): array
{
    $pick = fn (array|string $t): string => is_array($t) ? ($t[$ui] ?? $t['zh']) : $t;
    $name = fn (string $n): string => explode(' · ', $n, 2)[$ui === 'en' ? 1 : 0] ?? $n; // "自动转义 · Escaping": one side
    $out = [];
    foreach (require __DIR__ . '/help.php' as $s) {
        $out[] = ['id' => $s['id'], 'title' => $pick($s['title']), 'intro' => $pick($s['intro'] ?: ''),
            'items' => array_map(fn (array $i) => ['name' => $name($i['name']), 'code' => $pick($i['code']), 'text' => $pick($i['text']),
                'example' => rtrim($i['example']), 'search' => "{$i['name']} {$i['search']}"], $s['items'])];
    }
    return $out;
}

/**
 * The manual as Markdown in the language $ui, for an AI or a file: the parts of help.php, then with $site (the lists
 * of page_help) this site's own names. Without $site it is doc/开发手册.md (mili/tools/manual.php).
 */
function help_markdown(string $ui, ?array $site = null): string
{
    $en = $ui === 'en';
    $h = fn (string $zh, string $english): string => $en ? $english : $zh;
    $codes = fn (string $code): string => implode(' ', array_map(fn ($c) => "`$c`", preg_split('/\s{2,}/', trim($code))));
    $md = $h("# MILICMS 开发手册\n\n网站模板的写法：cms 标签、模板文件和 Twig，后台「开发手册」页的 Markdown 版。代码块是模板里的写法，例子里的 products、news、photos、specs、home、footer、feedback 是本站在用的名字，换成自己的就行。\n\n网站：[www.mili.cc](http://www.mili.cc)　版权归 cxyx@qq.com 所有。有问题请联系 cxyx@qq.com。\n",
        "# MILICMS developer manual\n\nHow the templates of the site are written: the cms tags, the template files and Twig, as on the Developer manual page of the admin. Code blocks are what a template says; the names products, news, photos, specs, home, footer and feedback in them are the ones this site uses: put in your own.\n\nWebsite: [www.mili.cc](http://www.mili.cc). Copyright belongs to cxyx@qq.com. Questions? Contact cxyx@qq.com.\n");
    $md .= "\n## " . $h('关于 MILICMS', 'About MILICMS') . "\n\n" . implode("\n\n", milicms_about($ui)) . "\n";
    foreach (help_sections($ui) as $s) {
        $md .= "\n## {$s['title']}\n" . ($s['intro'] !== '' ? "\n{$s['intro']}\n" : '');
        foreach ($s['items'] as $i) {
            $md .= "\n### {$i['name']}\n" . ($i['code'] !== '' ? "\n" . $codes($i['code']) . "\n" : '') . "\n{$i['text']}\n";
            if ($i['example'] !== '') $md .= "\n```twig\n{$i['example']}\n```\n";
        }
    }
    if ($site === null) return $md;
    $tr = Translator::for($en ? 'en' : 'zh');
    $cell = fn (mixed $s): string => str_replace(['|', "\r", "\n"], ['\|', ' ', ' '], (string) $s);
    $short = fn (string $s): string => $cell(mb_strimwidth(trim(strip_tags($s)), 0, 80, '…'));
    $table = fn (array $head, array $rows): string => "\n| " . implode(' | ', $head) . " |\n|" . str_repeat(' --- |', count($head)) . "\n"
        . implode('', array_map(fn ($r) => '| ' . implode(' | ', $r) . " |\n", $rows));
    $md .= "\n## " . $h('本站的名字', 'The names of this site') . "\n\n" . $h('这些名字来自本站的数据库，导出时是这样。', 'From the database of this site, as it was when this was made.') . "\n";
    $md .= "\n### " . $h('标签', 'Labels') . "\n" . $table([$h('代码', 'Code'), $h('类型', 'Type'), $h('说明或现在的值', 'Description or value')],
        array_map(fn ($l) => ['`' . $cell($l['code']) . '`', $tr->message(LABEL_TYPES[$l['type']] ?? $l['type']), $short($l['description'] ?: $l['value'])], $site['labels']));
    $md .= "\n### " . $h('网站设置', 'Settings') . "\n" . $table([$h('代码', 'Code'), $h('现在的值', 'Value')],
        array_map(fn ($s) => ['`' . $cell($s['code']) . '`', $short($s['value'])], $site['settings']));
    $md .= "\n### " . $h('栏目', 'Sections') . "\n" . $table([$h('网址名', 'URL name'), $h('名称', 'Name'), $h('模型', 'Model'), $h('模板', 'Templates')],
        array_map(fn ($c) => ['`' . $c['slug'] . '`', $cell($c['name']), '`' . $c['model'] . '`', !$c['is_page'] ? $h('没有自己的页面', 'No page of its own')
            : "pages/{$c['list_template']}.twig" . ($c['kind'] === 'list' ? ", pages/{$c['item_template']}.twig" : '')], $site['columns']));
    foreach ($site['models'] as $m) {
        $md .= "\n### " . $h('模型', 'Model') . " {$m['name']} `model={$m['key']}`\n" . $table([$h('代码', 'Code'), $h('字段', 'Field'), $h('类型', 'Type'), $h('分组', 'Group')],
            array_map(fn ($f) => ['`' . $cell($f['code']) . '`', $cell($f['field_name']), $tr->message(FIELD_TYPES[$f['type']] ?? $f['type']), $f['grp'] === '' ? '' : "`{$f['grp']}`"], $m['fields']));
    }
    $md .= "\n### " . $h('轮播、友情链接和表单', 'Slides, links and forms') . "\n\n";
    foreach ($site['slide_groups'] as $g) $md .= "- `{slide {$g['grp']}}`" . $h("：轮播图片，{$g['n']} 张", ": slides, {$g['n']}") . "\n";
    foreach ($site['link_groups'] as $g) $md .= "- `{link {$g['grp']}}`" . $h("：友情链接，{$g['n']} 个", ": links, {$g['n']}") . "\n";
    foreach ($site['forms'] as $f) $md .= "- `{form {$f['code']}}`" . $h('：表单 ', ': the form ') . $cell($f['name']) . "\n";
    $md .= "\n### " . $h('Twig 允许的写法', 'What Twig allows') . "\n\n" . $h('标签', 'Tags') . ': `' . implode('` `', SANDBOX_TAGS) . "`\n\n"
        . $h('过滤器', 'Filters') . ': `' . implode('` `', SANDBOX_FILTERS) . "`\n\n" . $h('测试', 'Tests') . ': `' . implode('` `', SANDBOX_TESTS) . "`\n";
    return $md;
}

/**
 * This site's own names for the end of the manual: its labels, settings, sections, models with their fields, slide
 * and link groups and forms, named in the admin's language.
 */
function help_site(Admin $a): array
{
    // Names in the admin's own language where the site has it, as the other lists do.
    $lang = $a->value('SELECT code FROM languages WHERE code = ?', [Admin::LANG]) ?: $a->defaultLang();
    $labels = $a->all("SELECT k.key, coalesce(l.type, 'textarea') AS type, coalesce(l.description, '') AS description,
            coalesce((SELECT value FROM ui_strings WHERE key = k.key AND lang = ?), l.value, '') AS value
        FROM (SELECT key FROM ui_strings UNION SELECT key FROM labels) k LEFT JOIN labels l ON l.key = k.key ORDER BY k.key", [$lang]);
    foreach ($labels as &$l) $l['code'] = "{label:{$l['key']}}";
    unset($l);
    // The templates a section is built with: its own, else its model's (migration 013).
    $columns = $a->all("SELECT c.slug, m.key AS model, m.kind, c.is_page,
            coalesce(nullif(c.list_template, ''), nullif(m.list_template, ''), CASE m.kind WHEN 'single' THEN 'page' ELSE 'list' END) AS list_template,
            coalesce(nullif(c.item_template, ''), nullif(m.item_template, ''), 'item') AS item_template,
            coalesce((SELECT name FROM column_i18n WHERE column_id = c.id AND lang = ?), '') AS name
        FROM columns c JOIN models m ON m.id = c.model_id ORDER BY c.sort, c.id", [$lang]);
    $models = [];
    foreach ($a->all('SELECT m.key, m.name, m.kind, f.key AS field, f.name AS field_name, f.type, f.lang_mode, f.grp
        FROM models m LEFT JOIN model_fields f ON f.model_id = m.id ORDER BY m.sort, m.id, f.sort, f.id') as $r) {
        $models[$r['key']] ??= ['key' => $r['key'], 'name' => $r['name'], 'kind' => $r['kind'], 'fields' => []];
        if ($r['field'] !== null) $models[$r['key']]['fields'][] = $r + ['code' => help_field_code($r['field'], $r['type'])];
    }
    // A setting kept for each language (keywords.en, keywords.zh) is one {site:keywords}, shown in the admin's language.
    $codes = array_column($a->all('SELECT code FROM languages'), 'code');
    $settings = [];
    foreach ($a->all('SELECT key, value FROM settings ORDER BY key') as $s) {
        $dot = strrpos($s['key'], '.');
        $own = $dot !== false && in_array(substr($s['key'], $dot + 1), $codes, true);
        $key = $own ? substr($s['key'], 0, $dot) : $s['key'];
        if (!isset($settings[$key]) || $own && substr($s['key'], $dot + 1) === $lang) $settings[$key] = ['key' => $key, 'value' => $s['value'], 'code' => '{site:' . site_tag($key) . '}'];
    }
    return ['labels' => $labels, 'columns' => $columns, 'models' => array_values($models), 'settings' => array_values($settings),
        'slide_groups' => $a->all('SELECT grp, count(*) AS n FROM slides GROUP BY grp ORDER BY grp'),
        'link_groups' => $a->all('SELECT grp, count(*) AS n FROM links GROUP BY grp ORDER BY grp'),
        'forms' => $a->all('SELECT code, name FROM forms ORDER BY code')];
}

/**
 * The tags of MILICMS调试器.exe (mili/debugger.php tags): snippets.php by tab and group, the same for every site. One record
 * for each tab (T, name, icon, about), group (G, name) and tag (I, name, code, how to use it): the fields of a record are
 * separated by \x1F, the record ends with \x1E, which no text keeps. Chinese only, like the exe.
 */
function tag_catalog(): string
{
    $out = '';
    $put = function (string ...$fields) use (&$out): void {
        $out .= implode("\x1F", str_replace(["\x1E", "\x1F", "\r"], '', $fields)) . "\x1E";
    };
    foreach (require __DIR__ . '/snippets.php' as $tab => $t) {
        $put('T', $tab, $t['icon'], $t['about']);
        foreach ($t['groups'] as $group => $items) {
            if ($group !== '') $put('G', (string) $group);
            foreach ($items as $i) $put('I', ...$i);
        }
    }
    return $out;
}

/** How a template shows a field of an entry, by its type (help.php: 内容的值). */
function help_field_code(string $key, string $type): string
{
    return match ($type) {
        'images' => "{pics $key}[src]{/pics}",
        'switch' => "{if {content:$key}}…{/if}",
        'textarea' => "{content:$key|nl2br}",
        default => "{content:$key}",
    };
}

/** A text of help.php as HTML: escaped, with `code` in backquotes set as code. */
function help_markup(string $text): string
{
    return (string) preg_replace('/`([^`]+)`/', '<code>$1</code>', htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

/**
 * The 开发手册 as chapters of a website, in the language $ui (zh or en): 关于 MILICMS, then one for each part of
 * help.php, as rich text purify_details keeps (an item's codes under its name, its example in <pre><code>). The
 * 开发手册 section of the theme mili has them (mili/tools/manual.php writes them into its starter).
 */
function help_chapters(string $ui): array
{
    // Quotes as they are, as purify_details writes them: what an import keeps is what this gives.
    $esc = fn (string $s): string => htmlspecialchars($s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $mark = fn (string $s): string => (string) preg_replace('/`([^`]+)`/', '<code>$1</code>', $esc($s)); // help_markup
    $plain = fn (string $s): string => mb_strimwidth(str_replace('`', '', $s), 0, 240, '…', 'UTF-8');
    $about = milicms_about($ui);
    $out = [['slug' => 'manual-about', 'title' => $ui === 'en' ? 'About MILICMS' : '关于 MILICMS', 'summary' => $plain($about[0]),
        'body' => implode('', array_map(fn ($p) => '<p>' . $mark($p) . '</p>', $about))]];
    foreach (help_sections($ui) as $s) {
        $body = $s['intro'] !== '' ? '<p>' . $mark($s['intro']) . '</p>' : '';
        foreach ($s['items'] as $i) {
            $body .= '<h3>' . $esc($i['name']) . '</h3>';
            if ($i['code'] !== '') $body .= '<p>' . implode(' ', array_map(fn ($c) => '<code>' . $esc($c) . '</code>', preg_split('/\s{2,}/', trim($i['code'])))) . '</p>';
            $body .= '<p>' . $mark($i['text']) . '</p>';
            if ($i['example'] !== '') $body .= '<pre><code>' . $esc($i['example']) . '</code></pre>';
        }
        $summary = $s['intro'] !== '' ? $s['intro'] : implode($ui === 'en' ? ', ' : '、', array_column($s['items'], 'name'));
        $out[] = ['slug' => "manual-{$s['id']}", 'title' => $s['title'], 'summary' => $plain($summary), 'body' => $body];
    }
    return $out;
}

/**
 * The chapters as entries of a starter (theme.json) for the section $column, in the languages $langs: Chinese in zh,
 * English in all the others until the manual is written in them.
 */
function help_starter_entries(string $column, array $langs): array
{
    $book = ['zh' => help_chapters('zh'), 'en' => help_chapters('en')];
    $out = [];
    foreach ($book['zh'] as $n => $c) {
        $values = [];
        foreach (['title', 'summary', 'body'] as $k) foreach ($langs as $l) $values[$k][$l] = $book[$l === 'zh' ? 'zh' : 'en'][$n][$k];
        $out[] = ['column' => $column, 'slug' => $c['slug'], 'values' => $values];
    }
    return $out;
}
