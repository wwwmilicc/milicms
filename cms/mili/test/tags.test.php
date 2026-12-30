<?php
// The cms tags of the 开发手册 (mili/app/tags.php): what each becomes in Twig, line for line; what each shows on the
// pages of the test content; the errors, which name the template and the line; the names they protect in the admin.

/** The test content with a single page (about), a form (ask), a slide (home), two links (footer) and dates on the entries. */
function tag_site(): array
{
    $root = project_copy('tags');
    $db = open_root($root);
    // Migration 015 made about a part of the home page: here it is a page of its own, with the content below.
    $about = (int) $db->query("SELECT id FROM columns WHERE slug = 'about'")->fetchColumn();
    $db->exec("DELETE FROM entries WHERE column_id = $about");
    $db->exec("DELETE FROM column_i18n WHERE column_id = $about");
    $db->exec("UPDATE columns SET sort = 99, is_page = 1, in_nav = 0, cover_media_id = NULL WHERE id = $about");
    $db->exec("INSERT INTO column_i18n (column_id, lang, name, intro) VALUES ($about, 'en', 'About', 'Who we are'), ($about, 'zh', '关于', ''), ($about, 'fr', 'À propos', '')");
    $db->exec("INSERT INTO entries (column_id, slug, status, date, created_at, updated_at) VALUES ($about, 'about-page', 'published', '', '', '')");
    $page = (int) $db->lastInsertId();
    $db->exec("INSERT INTO entry_values (entry_id, field_id, lang, value) SELECT $page, id, 'en', CASE key WHEN 'title' THEN 'About MAISOM'
        ELSE '<p>We make <b>fans</b> &amp; more.</p>' END FROM model_fields WHERE model_id = (SELECT id FROM models WHERE key = 'page')");
    // Two photo fields on single pages, a photo, then two in a gallery: {pics} takes those of both.
    $db->exec("INSERT INTO model_fields (model_id, key, name, type, lang_mode, sort) SELECT id, 'badge', '徽章', 'image', 'shared', 90 FROM models WHERE key = 'page'");
    $db->exec("INSERT INTO model_fields (model_id, key, name, type, lang_mode, sort) SELECT id, 'gallery', '相册', 'images', 'shared', 91 FROM models WHERE key = 'page'");
    $media = $db->query('SELECT id FROM media ORDER BY file LIMIT 3')->fetchAll(PDO::FETCH_COLUMN);
    foreach ([['badge', $media[0], 1], ['gallery', $media[2], 1], ['gallery', $media[1], 2]] as [$key, $file, $sort]) {
        $db->prepare("INSERT INTO entry_media (entry_id, field_id, media_id, sort) SELECT ?, id, ?, ? FROM model_fields WHERE key = ? AND model_id = (SELECT id FROM models WHERE key = 'page')")
            ->execute([$page, $file, $sort, $key]);
    }
    $db->exec("INSERT INTO forms (code, name) VALUES ('ask', 'Ask')");
    $db->exec("INSERT INTO form_fields (form_id, key, type, required, sort) VALUES ((SELECT id FROM forms WHERE code = 'ask'), 'email', 'email', 1, 1)");
    $db->exec("INSERT INTO form_field_i18n (field_id, lang, label) VALUES ((SELECT id FROM form_fields WHERE key = 'email'), 'en', 'E-mail')");
    $db->exec("INSERT INTO slides (grp, media_id, link, sort) VALUES ('home', (SELECT id FROM media ORDER BY file LIMIT 1), '/products/', 1)");
    $db->exec("INSERT INTO slide_i18n (slide_id, lang, title, subtitle) VALUES (last_insert_rowid(), 'en', 'Hello', 'World')");
    $db->exec("INSERT INTO links (grp, name, url, sort) VALUES ('footer', 'Partner', 'https://example.com/', 1), ('footer', 'Us', '/about/', 2)");
    $db->exec("UPDATE entries SET date = date('2026-01-01', '+' || id || ' days') WHERE slug != 'about-page'"); // the newest has the highest id
    return ['theme' => site_paths($root)['template'] . '/maisom', 'site' => load_site($db)];
}

/**
 * $source rendered as a page of the theme: the home page, or the page of the column or entry with $slug. Each in a
 * file of its own (pages/zz-N.twig): Twig keeps what it compiled from a path for the rest of the PHP process.
 */
function tag_render(array $t, string $source, string $lang = 'en', string $slug = ''): string
{
    static $n = 0;
    $name = 'pages/zz-' . ++$n . '.twig';
    write_file("{$t['theme']}/$name", $source);
    $site = $t['site'];
    $vars = ['lang' => $lang, 'language' => current(array_filter($site['languages'], fn ($l) => $l['code'] === $lang)), 'languages' => $site['languages'],
        'default_lang' => $site['default_lang'], 'base_url' => 'https://www.maisom-test.com', 'year' => 2026, 'route' => ''];
    $trail = function (array $c) use ($site): array {
        for ($out = []; $c !== null; $c = $site['columns'][$c['parent'] ?? 0] ?? null) array_unshift($out, $c);
        return $out;
    };
    foreach ($site['columns'] as $c) if ($c['slug'] === $slug) $vars = ['column' => $c, 'trail' => $trail($c), 'route' => (string) $c['route']] + $vars;
    foreach ($site['entries'] as $e) {
        if ($e['slug'] === $slug) $vars = ['entry' => $e, 'column' => $site['columns'][$e['column']], 'trail' => $trail($site['columns'][$e['column']]), 'route' => $e['route']] + $vars;
    }
    return (new Pages($t['theme'], $site))->render($name, $vars);
}

/** Each [source, line, start of the message]: cms_tags() stops there with that message. */
function tag_errors(array $cases): void
{
    foreach ($cases as [$in, $line, $why]) {
        try {
            cms_tags($in);
            throw new AssertionError("no error for $in");
        } catch (Twig\Error\SyntaxError $e) {
            ok(str_starts_with($e->getRawMessage(), $why), "$in: {$e->getRawMessage()}");
            same($line, $e->getTemplateLine(), $in);
        }
    }
}

test('cms tags become Twig line for line; Twig and text that is no tag stay as they are; a wrong tag names its line', function () {
    foreach ([
        '{site:siteName} {label:nav.about} {sort:name} {lang:code}' => "{{ cms_page('site', 'siteName') }} {{ t('nav.about') }} {{ cms_page('sort', 'name') }} {{ cms_page('lang', 'code') }}",
        // an element with values shows only when one of them is filled; those of its attributes count when it has none inside
        // behind the address of a column in an <a>: whether it opens a new page (打开方式 of its 跳转链接)
        '{nav}<a href="[nav:link]">[nav:name]</a>{/nav}' => "{% for _cms_nav in cms_list('nav', {}) %}{% if cms_filled(cms_item('nav', _cms_nav, 'name')) %}<a href=\"{{ cms_item('nav', _cms_nav, 'link')|cms_attr('url') }}\"{{ (cms_item('nav', _cms_nav, 'link!') ? ' target=\"_blank\" rel=\"noopener\"' : '')|raw }}>{{ cms_item('nav', _cms_nav, 'name') }}</a>{% endif %}{% endfor %}",
        // sep=: between two items
        '{lang sep=" | "}[lang:code]{/lang}' => "{% for _cms_lang in cms_list('lang', {}) %}{% if not loop.first %} | {% endif %}{{ cms_item('lang', _cms_lang, 'code') }}{% endfor %}",
        '{list scode={sort:scode} num=5}[list:date style=Y-m-d]{else}-{/list}'
            => "{% for _cms_list in cms_list('list', {scode: cms_page('sort', 'scode'), num: '5'}) %}{{ (cms_item('list', _cms_list, 'date')|cms_fmt({style: 'Y-m-d'})) }}{% else %}-{% endfor %}",
        // as= names the items; a list inside another uses the outer item in its parameters
        '{sort parent=products as=cat}{sort parent=[cat:scode] as=sub}[sub:name][cat:i]{/sort}{/sort}'
            => "{% for _cms_cat in cms_list('sort', {parent: 'products'}) %}{% for _cms_sub in cms_list('sort', {parent: cms_item('sort', _cms_cat, 'scode')}) %}{{ cms_item('sort', _cms_sub, 'name') }}{{ cms_item('sort', _cms_cat, 'i') }}{% endfor %}{% endfor %}",
        // a tag in a condition needs no quotes; with them it is the same
        "{if([list:title]=='a' && !'[list:hot]' || [list:i] != 2)}x{elseif({sort:scode}=='fans')}y{else}z{/if}"
            => "{% if cms_item('list', _cms_list ?? null, 'title')=='a' and not cms_item('list', _cms_list ?? null, 'hot') or cms_item('list', _cms_list ?? null, 'i') != 2 %}x{% elseif cms_page('sort', 'scode')=='fans' %}y{% else %}z{% endif %}",
        "[list:title len=10 more='…'] [list:title|upper] {content:details drophtml=1}"
            => "{{ (cms_item('list', _cms_list ?? null, 'title')|cms_fmt({len: '10', more: '…'})) }} {{ (cms_item('list', _cms_list ?? null, 'title')|upper) }} {{ (cms_page('content', 'details')|cms_fmt({drophtml: '1'})) }}",
        // what only the first or the last item shows, and an image that loads when it comes near
        '{list}{first}<ul>{/first}<li><img src="[list:cover]" {lazy}></li>{last}</ul>{/last}{/list}'
            => "{% for _cms_list in cms_list('list', {}) %}{% if loop.first %}<ul>{% endif %}{% if cms_filled(cms_item('list', _cms_list, 'cover')) %}<li><img src=\"{{ cms_item('list', _cms_list, 'cover')|cms_attr('url') }}\" {{ cms_lazy() }}></li>{% endif %}{% if loop.last %}</ul>{% endif %}{% endfor %}",
        // default= when the value is empty; {sort:…} of another column
        '{site:hero default=/assets/img/hero.webp} {content:summary default={sort:intro}} {sort:link scode=products}'
            => "{{ (cms_page('site', 'hero')|default('/assets/img/hero.webp')) }} {{ (cms_page('content', 'summary')|default(cms_page('sort', 'intro'))) }} {{ cms_page('sort', 'link', scode: 'products') }}",
        // a partial by its name, a file of the theme by its path; file= is the long form
        '{include head}{include x.html}{include blocks/hero}{include file=partials/head}'
            => "{% include 'partials/head.twig' %}{% include 'partials/x.html' %}{% include 'blocks/hero.twig' %}{% include 'partials/head.twig' %}",
        "{{ '{site:x}' }}{% verbatim %}{site:y}{% endverbatim %}{# {site:z} #} a[0] [note:x] {foo:bar} .a { content: '' } {lang:'en'} {id} {name} {first-name} { list } {iffy} {Note:x} {/}"
            => "{{ '{site:x}' }}{% verbatim %}{site:y}{% endverbatim %}{# {site:z} #} a[0] [note:x] {foo:bar} .a { content: '' } {lang:'en'} {id} {name} {first-name} { list } {iffy} {Note:x} {/}",
        // in a script or a style only the values are tags: the braces of the code stay, also those that look like a tag
        '<script>!function(f){if(f.fbq)return;f.fbq=1}(window);const {lang, form} = o;{first}{lazy}</script><STYLE>.a{color:red}@media (x){.b{margin:0}}</STYLE>{lang}[lang:code]{/lang}'
            => "<script>!function(f){if(f.fbq)return;f.fbq=1}(window);const {lang, form} = o;{first}{lazy}</script><STYLE>.a{color:red}@media (x){.b{margin:0}}</STYLE>{% for _cms_lang in cms_list('lang', {}) %}{{ cms_item('lang', _cms_lang, 'code') }}{% endfor %}",
        // a value in the code is escaped for it; in the start tag it stays HTML
        '<script type="application/ld+json">{"name":"{site:siteName}"}</script>' => "<script type=\"application/ld+json\">{\"name\":\"{{ cms_page('site', 'siteName')|e('js') }}\"}</script>",
        '<script src="/a.js?v={site:v}">var a=\'{site:a|upper}\';</script><style>.a{content:"{label:x}"}</style>{site:b}'
            => "<script src=\"/a.js?v={{ cms_page('site', 'v')|cms_attr }}\">var a='{{ (cms_page('site', 'a')|upper)|e('js') }}';</script><style>.a{content:\"{{ t('x')|e('css') }}\"}</style>{{ cms_page('site', 'b') }}",
        // a value in a start tag is in an attribute: rich text there is its text (cms_attr); a > in a tag in it is no end
        '<li{if([list:i]>1)} class="x"{/if} title="{label:b}">{label:c}'
            => "<li{% if cms_item('list', _cms_list ?? null, 'i')>1 %} class=\"x\"{% endif %} title=\"{{ t('b')|cms_attr }}\">{{ t('c') }}",
        // a link at the start of href, src…, but not after the template's own mailto: or /; JavaScript in onclick…;
        // outside quotes, alone or not, and where a name would be
        '<a href="{if(1)}{site:a}{/if}" data-x="{site:b}" src="mailto:{site:c}" action=/s/{site:d} onclick="go(\'{site:e}\')" title={site:f} alt=[list:g]{site:h} {site:i}>'
            => "<a href=\"{% if 1 %}{{ cms_page('site', 'a')|cms_attr('url') }}{% endif %}\" data-x=\"{{ cms_page('site', 'b')|cms_attr }}\" src=\"mailto:{{ cms_page('site', 'c')|cms_attr }}\" action=/s/{{ cms_page('site', 'd')|cms_attr('', 1) }} onclick=\"go('{{ cms_page('site', 'e')|cms_attr('js') }}')\" title={{ cms_page('site', 'f')|cms_attr('', 2) }} alt={{ cms_item('list', _cms_list ?? null, 'g')|cms_attr('', 1) }}{{ cms_page('site', 'h')|cms_attr('', 1) }} {{ cms_page('site', 'i')|cms_attr('', 1) }}>",
        // a label in another language, and what it shows when it is empty or not there
        '{label:k lang=zh default=X}' => "{{ t('k', lang: 'zh', default: 'X') }}",
        // a piece put in inside a list reads its item by the name of its kind, also when as= names it otherwise
        '{list as=item}{include card}{/list}' => "{% for _cms_item in cms_list('list', {}) %}{% include 'partials/card.twig' with {_cms_list: _cms_item} %}{% endfor %}",
        // a script in an HTML comment is no script, and only its own end tag ends one
        '<!-- <script> --><p>{site:a}</p><script>s=\'<style>\';</script>{site:b}{if(1)}{/if}'
            => "<!-- <script> -->{% if cms_filled(cms_page('site', 'a')) %}<p>{{ cms_page('site', 'a') }}</p>{% endif %}<script>s='<style>';</script>{{ cms_page('site', 'b') }}{% if 1 %}{% endif %}",
    ] as $in => $out) {
        same($out, cms_tags($in), $in);
    }
    // A tag over several lines keeps them inside its Twig, so Twig counts the lines the author wrote.
    same("{% if cms_item('list', _cms_list ?? null, 'i')\n== 1 \n%}\n{{ cms_page('site', 'a') }}\n{% endif %}\n", cms_tags("{if([list:i]\n== 1\n)}\n{site:a}\n{/if}\n"));
    same("{% for _cms_list in cms_list('list', {scode: 'a'}) \n%}{% endfor %}", cms_tags("{list\nscode=a}{/list}"));

    tag_errors([
        ['{list foo=1}{/list}', 1, '{list} 没有参数 foo，可以用 scode、model、order、featured、page、start、num、sep、as'],
        ['{nav sep={site:x}}{/nav}', 1, '{nav sep=…}：sep= 是两项之间的文字，里面不能有 { 和 }'],
        ['{page:position foo=1}', 1, '{page:position} 没有参数 foo，可以用 sep、home、'],
        ['{position}[position:name]', 1, '{position} 没有对应的 {/position}；整条面包屑一个标签就是 {page:position}'],
        ['{slide gid=home more="x"}{/slide}', 1, '{slide} 没有参数 more'],
        // grp= was the old name of {field}'s gid=; every list with gid= points there
        ['{field grp=specs filled=1}{/field}', 1, '{field grp=specs} 要改成 {field gid=specs}，分组统一写 gid='],
        ['{link grp="footer"}{/link}', 1, '{link grp="footer"} 要改成 {link gid="footer"}'],
        ['{list grp=a}{/list}', 1, '{list} 没有参数 grp'],
        ["a\n\n{nav}\n[nav:name]", 3, '{nav} 没有对应的 {/nav}'],
        ["{if(1)}\n{/list}", 2, '{/list} 关不上第 1 行的 {if}'],
        ['{/list}', 1, '{/list} 前面没有 {list}'],
        ['{else}', 1, '{else} 要写在 {if} 或列表标签里面'],
        ['{if(1)}{else if(2)}{/if}', 1, '要写成 {else} 或 {elseif 条件}'],
        ['{nav}{elseif(1)}{/nav}', 1, '{elseif …} 要写在 {if} 里面'],
        ['{if}{/if}', 1, '{if} 里没有条件，要写成 {if 条件}'],
        ['{if(1) x}{/if}', 1, '要写成 {if 条件}'],
        ['{if()}{/if}', 1, '{if} 里没有条件'],
        ['{first}x{/first}', 1, '{first} 要写在列表标签里面'],
        ["{list}{first}\n{/list}", 2, '{/list} 关不上第 1 行的 {first}'],
        ['{list scode=a scode=b}{/list}', 1, '参数 scode 写了两次'],
        ['{list num}{/list}', 1, '「num」后面要写 = 和它的值'],
        ['{lang num}{/lang}', 1, '看不懂「num」：参数要写成 名字=值'],
        ['{list as=Big}{/list}', 1, 'as=Big：名字只能用小写字母、数字和下划线，以字母开头'],
        ["\n\n[list:title foo=1]", 3, '[list:title] 没有参数 foo，可以用 style、len、more、drophtml、default、lang'],
        ['{content:title scode=a}', 1, '{content:title} 没有参数 scode，可以用 style、len、more、drophtml、default、lang'],
        ["\n{site:siteName", 2, '标签没有结束：{site:siteName'],
        ['{include ../mili/data/site.sqlite}', 1, '要写成 {include 名字}'],
        ['{include file=../mili/data/site.sqlite}', 1, '要写成 {include 名字}'],
        // the tags of before
        ["x\n{cms:list scode=a}", 2, '{cms:list} 要改成 {list}，标签前面不再写 cms:'],
        ['{/cms:if}', 1, '{/cms:if} 要改成 {/if}'],
        ['<script>{cms:if({site:a})}</script>', 1, '{cms:if} 要改成 {if}'],
        // slips of a tag word
        ["x\n{lst}", 2, '没有 {lst} 这个标签，是不是 {list}？'],
        ['{lsit scode=a}', 1, '没有 {lsit} 这个标签，是不是 {list}？'],
        ['{lsit news}', 1, '没有 {lsit} 这个标签，是不是 {list}？'],
        ['{lsit news num=3}', 1, '没有 {lsit} 这个标签，是不是 {list}？'],
        ['{inclde header}', 1, '没有 {inclde} 这个标签，是不是 {include}？'],
        ['{elsif [i]=1}', 1, '没有 {elsif} 这个标签，是不是 {elseif}？'],
        ['{for item in list}', 1, '没有 {for} 这个标签，一项一项地列出用 {list}'],
        ['{list}{/lsit}', 1, '没有 {/lsit} 这个标签，是不是 {/list}？'],
        ['{Lang}{/lang}', 1, '没有 {Lang} 这个标签，是不是 {lang}？'],
        ['{if(1)}{elsif(2)}{/if}', 1, '没有 {elsif} 这个标签，是不是 {elseif}？'],
        ['{list}{frist}{/list}', 1, '没有 {frist} 这个标签，是不是 {first}？'],
        ['{news scode=a}', 1, '没有 {news} 这个标签，列表标签有 nav、sort、list、content'],
        ['{/foo}', 1, '没有 {/foo} 这个标签'],
        ["{list}\n{/list }", 2, '要写成 {/list}，里面不要有空格'],
        ['{if(1)}{/ if}', 1, '要写成 {/if}，里面不要有空格'],
        ['{stie:email}', 1, '没有 {stie:…} 这个标签，是不是 {site:…}？'],
        ['{Label:nav.about}', 1, '没有 {Label:…} 这个标签，是不是 {label:…}？'],
        ['{list}[lsit:title]{/list}', 1, '没有 [lsit:…] 这个标签，是不是 [list:…]？'],
        ['{sort as=column}[colum:name]{/sort}', 1, '没有 [colum:…] 这个标签，是不是 [column:…]？'],
        ['{nav}[nva:name]{/nav}', 1, '没有 [nva:…] 这个标签，是不是 [nav:…]？'],
        // an item's name is checked while the list may still be empty; after {else} there is no item
        ['{slide gid=x}[slide:titel]{/slide}', 1, '[slide:titel]：没有 titel 这一项，可以用 i、n、src、link、title、subtitle'],
        ["{list}\n{else}[list:title]{/list}", 2, '[list:…] 不能写在列表的 {else} 后面'],
        // what one parameter would leave out, and a slip of a parameter of a label
        ['{sort scode=a parent=b}{/sort}', 1, '{sort} 的 scode= 和 parent= 只能写一个'],
        ['{list scode=a model=b}{/list}', 1, '{list} 的 scode= 和 model= 只能写一个'],
        ['{label:x deafult=X}', 1, '{label:x} 的参数 deafult= 是不是 default=？'],
        // a value without its name, a tag of another CMS
        ['{page}', 1, '没有 {page} 这个标签，要写成 {page:名字}，分页条是 {page:bar}'],
        ['<p>{breadcrumb}</p>', 1, '没有 {breadcrumb} 这个标签，面包屑用 {page:position}'],
        // a list or a condition around code in a script stands outside it
        ["{if(1)}<script>\n{/if}</script>", 2, '<script> 和 <style> 里面只认 {site:…} 这样的值，{if}…{/if} 要写在它们外面'],
    ]);
});

test('cms tags show the content of the page being built: menus, columns, entries, photos, slides, links, forms, languages and the trail', function () {
    $t = tag_site();
    $one = fn (string $src, string $lang = 'en', string $slug = '') => tag_render($t, $src, $lang, $slug);

    // Menus: the top columns in the menu; a list inside one uses the outer item, which is back after it.
    // A single page without a page of its own (migration 015) links to its part of the home page.
    same('Products:/products/(Smart Appliances)Products;Our Service:/#service()Our Service;Work With Us:/#work-with-us()Work With Us;Contact:/#contact()Contact;',
        $one('{nav}[nav:name]:[nav:link]({nav parent=[nav:scode] num=1}[nav:name]{/nav})[nav:name];{/nav}'));
    same('/zh/#service|/#contact', $one('{sort:link scode=service}', 'zh') . '|' . $one('{content scode=contact}[content:link]{/content}'));
    // Columns in the order written; a column without a page links to the page above it; names are escaped.
    same('Fans|/products/smart-appliances/#fans|smart-appliances|Smart Appliances|products;Home &amp; &quot;Decor&quot; &lt;Living&gt;|/products/home-decor/|products|Products|products;',
        $one('{sort scode=fans,home-decor}[sort:name]|[sort:link]|[sort:pcode]|[sort:parentname]|[sort:tcode];{/sort}'));
    same('1:Smart Appliances 2:Home', substr($one('{sort parent=products}[sort:i]:[sort:name] {/sort}'), 0, 25));
    // {sort:…} of another column, without a list; of no column when scode= is empty.
    same('/products/|1|', $one('{sort:link scode=products}|{sort:active scode=products}|{sort:active scode=home-decor}', 'en', 'fans'));
    same('|Products', $one('{sort:name scode={sort:pcode}}|{sort:name scode={sort:tcode}}', 'en', 'products'));

    // Entries: of a column and those below it, num, start, newest first; len cuts, style writes the date.
    $all = array_values(array_filter($t['site']['entries'], fn ($e) => in_array($t['site']['columns'][$e['column']]['slug'], ['fans', 'timers', 'humidifiers', 'aroma-diffusers'], true)));
    same(count($all), (int) $one('{sort:rows scode=smart-appliances}'));
    same($all[1]['title']['en'] . ';', $one('{list scode=smart-appliances start=2 num=1}[list:title];{/list}'));
    $newest = $all;
    usort($newest, fn ($a, $b) => $b['id'] <=> $a['id']);
    same(sprintf('%s %s', $newest[0]['title']['en'], date('d/m/Y', strtotime($newest[0]['date']))), $one('{list scode=smart-appliances order=date num=1}[list:title] [list:date style=d/m/Y]{/list}'));
    same('Portable…|/products/smart-appliances/portable-mini-fan/|Fans|/upload/media/fans/portable-mini-fan/01.webp',
        $one('{list scode=fans num=1}[list:title len=8]|[list:link]|[list:sortname]|[list:cover]{/list}'));
    same('none', $one('{list model=page}[list:title]{else}none{/list}'));
    // What only the first or the last item shows; {else} in {last} is every other item; an outer list's first and last
    // are back after a list inside it.
    same('<en|zh|fr>', $one('{lang as=a}{first}<{/first}{lang num=1}{/lang}[a:code]{last}>{else}|{/last}{/lang}'));
    // {lazy}: the first image of the page loads at once, the others when they come near.
    same('<img fetchpriority="high"><img loading="lazy" decoding="async"><img loading="lazy" decoding="async">', $one('{lang}<img {lazy}>{/lang}'));

    // A single page: rich text as HTML, or without it; {content} by its column.
    same('About MAISOM|<p>We make <b>fans</b> &amp; more.</p>|We make fans &amp; more.', $one('{content scode=about}[content:title]|[content:content]|[content:content drophtml=1]{/content}'));
    same('About MAISOM|We make…', $one('{content:title}|{content:content len=7}', 'en', 'about'));

    // The page of an entry: its column, the trail with the home page, its photos, the entries next to it.
    $entry = $t['site']['entries'][(int) array_search('mushroom-humidifier', array_column($t['site']['entries'], 'slug', 'id'), true)];
    same('蘑菇加湿器|加湿器|/zh/products/smart-appliances/#humidifiers', $one('{content:title}|{sort:name}|{content:sortlink}', 'zh', 'mushroom-humidifier'));
    same('首页>产品中心>智能家电>加湿器>蘑菇加湿器(here)', $one('{position home={label:category.home}}[position:name]{if([position:active])}(here){else}>{/if}{/position}', 'zh', 'mushroom-humidifier'));
    same(array_map(fn ($f) => '/upload/media/' . $f, array_slice($entry['fields']['photos'], 0, 2)), explode(' ', trim($one('{pics num=2}[pics:src] {/pics}', 'zh', 'mushroom-humidifier'))));
    same('*智能家电 家居', mb_substr($one('{sort parent=products}{if([sort:active])}*{/if}[sort:name] {/sort}', 'zh', 'mushroom-humidifier'), 0, 8));

    // Site, labels, languages (this page in each), slides, links and forms.
    // nav.menu: a word of the theme's own (lang/en.json); hero.eyebrow: a label of the 标签 page.
    same('MILICMS|Menu|OEM / ODM Manufacturing Partner|en', $one('{site:siteName}|{label:nav.menu}|{label:hero.eyebrow}|{lang:html_lang}'));
    same('en=/products/smart-appliances/* zh=/zh/products/smart-appliances/ fr=/fr/products/smart-appliances/ ', $one('{lang}[lang:code]=[lang:link]{if([lang:active])}*{/if} {/lang}', 'en', 'smart-appliances'));
    ok(preg_match('#^/upload/media/\S+\|Hello\|World\|/products/$#', $one('{slide gid=home}[slide:src]|[slide:title]|[slide:subtitle]|[slide:link]{/slide}')) === 1, 'the slide');
    // external: the address of another site
    same('Partner|https://example.com/|1;Us|/about/|;', $one('{link gid=footer}[link:name]|[link:link]|[link:external];{/link}'));
    same('email|email|E-mail|1', $one('{form code=ask}[form:key]|[form:type]|[form:label]|[form:required]{/form}'));
    // A page without a column or an entry has none of their values; default= shows another then.
    same('||/template/maisom/assets/img/hero.webp', $one('{sort:name}|{content:title}|{content:photos default=/assets/img/hero.webp}'));

    // A mistake stops the build with the template and the line.
    foreach ([
        "\n{list scode=fans}[list:bogus]{/list}" => '第 2 行：内容没有 bogus 这一项',
        "{list scode=nowhere}{/list}" => '第 1 行：没有网址名是 nowhere 的栏目',
        "\n\n[list:title]" => '第 3 行：[list:title] 要写在 {list}…{/list} 里面',
        '{slide}{/slide}' => '第 1 行：{slide} 后面要写它的代号，例如 {slide home}',
        '{content scode=fans}{/content}' => '第 1 行：scode=fans 不是单页栏目，{content} 只读单页栏目的内容',
        '{list scode=fans order=hits}{/list}' => '第 1 行：{list} 的 order= 可以写 sorting（后台里的顺序）、date（日期，新的在前）',
        '{pics title}{/pics}' => '第 1 行：{pics} 后面要写图片字段的代号：没有图片字段 title',
        '{sort:name scode=nowhere}' => '第 1 行：没有网址名是 nowhere 的栏目',
        '{link gid=footer}[link:url]{/link}' => '第 1 行：[link:url]：没有 url 这一项，可以用 i、n、name、link、logo、external',
        '{lang:flag}' => '第 1 行：语言没有 flag 这一项',
        "{if(1)}\n{lst}{/if}" => '第 2 行：没有 {lst} 这个标签，是不是 {list}？',
        '.a{content:none}' => '第 1 行：内容没有 none 这一项', // CSS in a template: write content: with a space
        '{site:phon}' => '第 1 行：{site:phon}：没有 phon 这一项，是不是 {site:phone}？',
        '{lang num=abc}{/lang}' => '第 1 行：{lang} 的 num= 要写数字，不是 abc',
        // Twig's own errors, said without the folder of the theme on the server
        '{page:nothing}' => '第 1 行：{page:nothing} 没有值：先用 {set nothing=…} 设',
        // text to compare with, without its quotes
        "{if {sort:scode}=products}x{/if}" => "第 1 行：{page:products} 没有值：先用 {set products=…} 设，或在 {include} 后面写 products=… 传进来；条件里的文字要加引号：'products'",
        "\n{include nowhere}" => '第 2 行：找不到模板文件 partials/nowhere.twig',
    ] as $src => $why) {
        throws(fn () => $one($src, 'en', 'about'), '/^模板 pages\/zz-\d+\.twig ' . preg_quote($why, '/') . '/u');
    }
});

test('置顶 and 推荐: pinned entries come first in every {list}, {list featured} gives only the featured ones, [pinned] and [featured] mark them', function () {
    $t = tag_site();
    $one = function (string $src, string $slug = '') use (&$t) { // $t as it is changed below
        return tag_render($t, $src, 'en', $slug);
    };
    $ids = array_map('intval', explode(' ', trim($one('{list smart-appliances}[id] {/list}'))));
    ok(count($ids) > 2, 'too few entries to try it');
    same('|', $one('{list smart-appliances num=1}[pinned]|[featured]{/list}'));
    same('none', $one('{list smart-appliances featured}[id]{else}none{/list}'));
    $last = end($ids);
    $t['site']['entries'][$last]['pinned'] = true;
    foreach ([$ids[0], $last] as $id) $t['site']['entries'][$id]['featured'] = true;
    $rest = array_values(array_diff($ids, [$last]));
    same(implode(' ', [$last, ...$rest]) . ' ', $one('{list smart-appliances}[id] {/list}'));
    $newest = $rest;
    rsort($newest); // the newest has the highest id
    same(implode(' ', [$last, ...$newest]) . ' ', $one('{list smart-appliances order=date}[id] {/list}'), 'by date');
    same("$last:1:1 {$ids[0]}::1 ", $one('{list smart-appliances featured}[id]:[pinned]:[featured] {/list}'));
    same("$last ", $one('{list model=product featured num=1}[id] {/list}'));
    same("$last top", $one("{list featured num=1}[id]{if [pinned]} top{/if}{/list}", 'smart-appliances'));
    same((string) $last, $one("{{ (entries('product')|first).id }}"));
    same($one('{list smart-appliances featured}[id] {/list}'), $one('{list scode=smart-appliances featured=1}[list:id] {/list}'));
});

test('an element whose values are all empty is left out with its text, so an empty value needs no {if}; sep= between items; {page:position}', function () {
    $t = tag_site();
    $one = fn (string $src, string $lang = 'en', string $slug = '') => tag_render($t, $src, $lang, $slug);
    same('', $one('{site:fax}'), 'fax is empty in the test site');
    // the element goes with its text and pictures; one around it stays while another value in it is filled
    same('<p>© MILICMS </p>', $one('<p>Fax: <img src="/fax.png" alt="">{site:fax}</p><p>© {site:siteName} <a href="https://beian.miit.gov.cn/" target="_blank">{site:fax}</a></p>'));
    // a label is the theme's own text: alone it stays, with an empty value it goes
    same('<p>Menu</p>', $one('<p>{label:nav.menu}</p><p><span>{label:nav.menu}</span> {site:fax}</p>'));
    // a picture goes when its src is empty, whatever its alt; a list counts as its items
    same('|<ul><li>en</li></ul>', $one('{lang num=1}<img src="{site:fax}" alt="[lang:name]">{/lang}<ul>{list model=page}<li>[list:title]</li>{/list}</ul>|<ul>{lang num=1}<li>[lang:code]</li>{/lang}</ul>'));
    // over several lines only an element of nothing but tags goes; one with text of its own stays
    same("x|<div>\nHello\n</div>", $one("<div>\n<p>{site:fax}</p>\n{site:fax}\n</div>x|<div>\nHello\n<p>{site:fax}</p>\n</div>"));
    // the line break after an element goes with it, and stays after one shown (Twig drops a newline after {% endif %})
    same("<a>MILICMS</a>\n<a>b</a>\n<a>c</a>", $one("<a>{site:siteName}</a>\n<a>{site:fax}</a>\n<a>b</a>\r\n<a>{site:fax}</a>\r\n<a>c</a>"));
    // what the theme decides on stays: an {if} in it, a list with {else}, a cell of a table
    same('<p>a</p><ul>none</ul><td></td>', $one('<p>{if(1)}a{/if}{site:fax}</p><ul>{list model=page}[list:title]{else}none{/list}</ul><td>{site:fax}</td>'));
    // sep= stands between two items
    same('en | zh | fr', $one('{lang sep=" | "}[lang:code]{/lang}'));
    // lists of one kind in each other: each level is left out by its own items, though the tags are written the same
    $html = $one('{sort parent=products}<li>[name]<ul>{sort parent=[scode]}<li>[name]<ul>{sort parent=[scode]}<li>[name]</li>{/sort}</ul></li>{/sort}</ul></li>{/sort}');
    ok(str_contains($html, '<li>Smart Appliances<ul><li>Fans</li>') && !str_contains($html, '<ul></ul>'), "an empty level: $html");
    // {page:position}: the whole breadcrumb, this page as text
    same('<a href="/zh/">首页</a> &gt; <a href="/zh/products/">产品中心</a> &gt; ', mb_substr($one('{page:position}', 'zh', 'mushroom-humidifier'), 0, 65));
    ok(str_ends_with($one('{page:position}', 'zh', 'mushroom-humidifier'), ' &gt; <span aria-current="page">蘑菇加湿器</span>'), 'this page');
    same('<a href="/">Start</a> / <span aria-current="page">About</span>', $one('{page:position sep=" / " home=Start}', 'en', 'about'));
});

test('the page tags: {set} and {page:…}, {include} with values, a label with its {name}s, lang=, |filters with tags, and the fields of the content', function () {
    // What they become in Twig.
    foreach ([
        "{set title='{label:k} — X' description={sort:intro}}{page:title}" => "{% set title = (t('k') ~ ' — X') %}{% set description = cms_page('sort', 'intro') %}{{ cms_seo('title', title ?? null, name ?? null) }}",
        '{set intro}[sort:name]{/set}' => "{% set intro %}{{ cms_item('sort', _cms_sort ?? null, 'name') }}{% endset %}",
        '{include custom-form code=ask n=[list:i]}' => "{% include 'partials/custom-form.twig' with {code: 'ask', n: cms_item('list', _cms_list ?? null, 'i')} %}",
        '{include file=partials/custom-form code=ask}' => "{% include 'partials/custom-form.twig' with {code: 'ask'} %}",
        '{label:category.inquire name=[sort:name]}' => "{{ fmt(t('category.inquire'), {name: cms_item('sort', _cms_sort ?? null, 'name')}) }}",
        '[sort:name lang=default] {sort:name lang=zh} {sort:name lang=zh scode=fans}'
            => "{{ cms_item('sort', _cms_sort ?? null, 'name', lang: 'default') }} {{ cms_page('sort', 'name', lang: 'zh') }} {{ cms_page('sort', 'name', lang: 'zh', scode: 'fans') }}",
        '{content:title|default({sort:name})}' => "{{ (cms_page('content', 'title')|default(cms_page('sort', 'name'))) }}",
        '{lang start=2 num=1}{/lang}' => "{% for _cms_lang in cms_list('lang', {start: '2', num: '1'}) %}{% endfor %}",
    ] as $in => $out) {
        same($out, cms_tags($in), $in);
    }
    tag_errors([
        ['{set x}{else}{/set}', 1, '{else} 要写在 {if} 或列表标签里面'],
        ["{set x}\n", 1, '{set 名字} 没有对应的 {/set}'],
        ['{/set}', 1, '{/set} 前面没有 {set 名字}'],
        ['{set }', 1, '要写成 {set 名字=值} 或 {set 名字}…{/set}'],
        ['{page:Title}', 1, '{page:Title}：名字只能用小写字母、数字和下划线，以字母开头'],
        ['{page:title lang=en}', 1, '{page:title} 没有参数 lang，可以用 style、len、more、drophtml、default'],
    ]);

    $t = tag_site();
    $one = fn (string $src, string $lang = 'en', string $slug = '') => tag_render($t, $src, $lang, $slug);
    // A value set and shown; a captured one is escaped once, not again where it is shown. One first set inside a list
    // is gone after it.
    same('Fans — MAISOM', $one("{set title='{sort:name} — MAISOM'}{page:title}", 'en', 'fans'));
    same('It&#39;s \\ &quot;new&quot;|y', $one("{set x='It\\'s \\\\ \"new\"'}{page:x}|{if({page:x}=='It\\'s \\\\ \"new\"')}y{/if}")); // \' and \\ in quotes
    same('Home &amp; &quot;Decor&quot; &lt;Living&gt;!', $one('{sort scode=home-decor}{set name}[sort:name]!{/set}{page:name}{/sort}'));
    throws(fn () => $one('{lang}{set x=1}{/lang}{page:x}'), '/\{page:x\} 没有值/u');
    // An included file sees what {include} gives it as {page:…}; inside a list, the item by the name of its kind.
    write_file("{$t['theme']}/partials/zz-inc.twig", '[{page:code}|{page:n}]');
    same('[ask|2]', $one('{include zz-inc code=ask n=2}'));
    write_file("{$t['theme']}/partials/zz-card.twig", '[list:title];');
    same('Portable Mini Fan;', $one('{list scode=fans num=1 as=item}{include zz-card}{/list}'));
    // A label's {name}s; lang= shows a value in another language, or in the default one; |filters take tags too.
    same('Inquire about Fans', $one('{label:category.inquire name={sort:name}}', 'en', 'fans'));
    $rich = $t; // a rich-text label stays HTML with its {name}s, and what goes in is escaped
    $rich['site']['labels']['zz.rich'] = ['type' => 'richtext', 'value' => ''];
    $rich['site']['ui']['en']['zz.rich'] = '<p>Ask about <b>{name}</b></p>';
    same('<p>Ask about <b>Fans &amp; &lt;more&gt;</b></p>', tag_render($rich, "{label:zz.rich name='Fans & <more>'}"));
    // In an attribute rich text is only its text, so its HTML cannot add one (a label made 编辑器 by someone with only 标签).
    $rich['site']['labels']['category.imageAlt'] = ['type' => 'richtext', 'value' => ''];
    $rich['site']['ui']['en']['category.imageAlt'] = '<a title="x onload=alert(1) y">t</a>';
    same('<img src="/a.png" alt="t"><p><a title="x onload=alert(1) y">t</a></p>', tag_render($rich, '<img src="/a.png" alt="{label:category.imageAlt}"><p>{label:category.imageAlt}</p>'));
    // A value is escaped for its attribute: a link that would run (javascript:, also with a tab or spaces in front) is
    // left out, an address stays; in onclick it is a JavaScript string, where &#39; would be a quote; outside quotes
    // its spaces and = cannot end the value or add one, and an empty one alone is "".
    $attr = $t;
    $attr['site']['settings'] = ['social.x' => "java\tscript:alert(1)", 'social.facebook' => ' JavaScript:alert(1)', 'social.linkedin' => 'https://l.in/m?a=1&b=2',
        'company.phone' => "x' onmouseover=alert(1) y", 'company.fax' => ''] + $attr['site']['settings'];
    same('<a href="">a</a><a href="">b</a><a href="https://l.in/m?a=1&amp;b=2">c</a><a href="/go/x&#39; onmouseover=alert(1) y">d</a>',
        tag_render($attr, '<a href="{site:social.x}">a</a><a href="{site:social.facebook}">b</a><a href="{site:social.linkedin}">c</a><a href="/go/{site:company.phone}">d</a>'));
    same("<a onclick=\"go('x\x5cu0027\x5cu0020onmouseover\x5cu003Dalert\x5cu00281\x5cu0029\x5cu0020y')\">e</a>", tag_render($attr, '<a onclick="go(\'{site:company.phone}\')">e</a>')); // \x5c: a backslash
    same('<img alt="" title=x&#39;&#32;onmouseover&#61;alert(1)&#32;y>', tag_render($attr, '<img alt={site:company.fax} title={site:company.phone}>'));
    // A label, a language and the trail in another language; default= also for a label that is not there.
    same('菜单|中文|产品中心|X', $one('{label:nav.menu lang=zh}|{lang:name lang=zh}|{position num=1}[position:name lang=zh]{/position}|{label:no.such default=X}', 'en', 'mushroom-humidifier'));
    // The summary of a single page, which has only rich text; |nl2br leaves rich text as it is.
    same('We make fans &amp; more.|<p>We make <b>fans</b> &amp; more.</p>', $one('{content:summary}|{content:content|nl2br}', 'en', 'about'));
    same('智能家电|Smart Appliances|风扇', $one('{sort scode=smart-appliances}[sort:name lang=zh]|[sort:name lang=default]{/sort}|{sort:name lang=zh scode=fans}', 'zh'));
    same('About|Smart Appliances', $one('{content:intro default={sort:name}}|{sort scode=smart-appliances}{content:details default=[sort:name]}{/sort}', 'en', 'about'));
    same('tel:+867551234 https://wa.me/861727773 https://wa.me/8613800138000', $one("{{ '+86 (755) 1234'|tel_link }} {{ '+86 172 7773'|whatsapp_link }} {site:whatsapp|whatsapp_link}"));
    // A setting by its short name: {site:phone} is company.phone, {site:wechat} the photo of image.wechat, {site:company}
    // company.name in the language of the page; the keys themselves work the same.
    $set = $t;
    $set['site']['settings'] = ['company.phone' => '+86 755 1234', 'image.wechat' => 'wx.png', 'company.name.zh' => '迈森', 'company.name.en' => 'Maisom',
        'social.x' => 'https://x.com/m', 'company.fax' => ''] + $set['site']['settings'];
    same('+86 755 1234|/upload/media/wx.png|迈森|https://x.com/m||tel:+867551234', tag_render($set, '{site:phone}|{site:wechat}|{site:company}|{site:x}|{site:fax}|{site:phone|tel_link}', 'zh'));
    same('+86 755 1234|/upload/media/wx.png|Maisom|https://x.com/m|', tag_render($set, '{site:company.phone}|{site:image.wechat}|{site:company.name}|{site:social.x}|{site:company.fax}'));
    // Languages: their home pages, og:locale, which is the default one; start= and num= on any list.
    same('en:/:en_US:1;zh:/zh/:zh_CN:;fr:/fr/:fr_FR:;', $one('{lang}[lang:code]:[lang:home]:[lang:og_locale]:[lang:default];{/lang}', 'fr', 'fans'));
    same('zh', $one('{lang start=2 num=1}[lang:code]{/lang}'));
    // Photos: of every photo field, in the order of the model, or of one; the cover is the first, piccount counts them.
    $about = current(array_filter($t['site']['columns'], fn ($c) => $c['slug'] === 'about'))['page'];
    $photos = array_map(fn ($f) => '/upload/media/' . url_path($f), [$about['fields']['badge'], ...$about['fields']['gallery']]);
    same(implode(' ', $photos) . ' ', $one('{pics}[pics:src] {/pics}', 'en', 'about'));
    same($photos[1] . ' ', $one('{pics field=gallery num=1}[pics:src] {/pics}', 'en', 'about'));
    same("3|{$photos[0]}", $one('{content:piccount}|{content:cover}', 'en', 'about'));
    // The fields of the content: of a group, of some types, only the filled ones; the title is never one of them.
    $entry = $t['site']['entries'][(int) array_search('mushroom-humidifier', array_column($t['site']['entries'], 'slug', 'id'), true)];
    $specs = array_filter($t['site']['models']['product']['fields'], fn ($f) => $f['grp'] === 'specs');
    $filled = array_filter($specs, fn ($f) => js_trim((string) (is_array($v = $entry['fields'][$f['key']] ?? '') ? $v['en'] ?? '' : $v)) !== '');
    same(implode(',', array_keys($specs)), rtrim($one('{field gid=specs}[field:key],{/field}', 'en', 'mushroom-humidifier'), ','));
    same(implode(',', array_keys($filled)), rtrim($one('{field gid=specs filled=1}[field:key],{/field}', 'en', 'mushroom-humidifier'), ','));
    same('intro|textarea,details|richtext,', $one('{field type=textarea,richtext}[field:key]|[field:type],{/field}', 'en', 'mushroom-humidifier'));
    same('content:<p>We make <b>fans</b> &amp; more.</p>;', $one('{field type=richtext filled=1}[field:key]:[field:value];{/field}', 'en', 'about'));
    // A form: only its required fields, each with the form's name.
    same('email Ask;', $one('{form code=ask required=1}[form:key] [form:formname];{/form}'));
    // A mistake in a value names its line.
    throws(fn () => $one("\n{sort:name lang=xx}", 'en', 'fans'), '/第 2 行：lang=xx：网站没有这个语言/u');
});

test('the short forms: a name after its tag, a switch alone, [title] of the innermost list, {if} without brackets; each is the Twig of its long form', function () {
    foreach ([ // short => long
        '{list news num=5}<a href="[link]">[title]</a>{/list}' => '{list scode=news num=5}<a href="[list:link]">[list:title]</a>{/list}',
        '{list num=12 page order=date}{/list}{field specs filled}{/field}{form ask required}{/form}' => '{list num=12 page=1 order=date}{/list}{field gid=specs filled=1}{/field}{form code=ask required=1}{/form}',
        "{sort a,b}{/sort}{sort {sort:scode}}{/sort}{content about}{/content}{pics photos}{/pics}{slide 'home'}{/slide}{link footer num=3}{/link}"
            => "{sort scode=a,b}{/sort}{sort scode={sort:scode}}{/sort}{content scode=about}{/content}{pics field=photos}{/pics}{slide gid='home'}{/slide}{link gid=footer num=3}{/link}",
        // a list inside another: its parameters are of the outer item, [name] in it is of its own
        '{nav}[name]{nav [scode]}[name]{list [scode]}[title]{/list}{/nav}{/nav}' => '{nav}[nav:name]{nav parent=[nav:scode]}[nav:name]{list scode=[nav:scode]}[list:title]{/list}{/nav}{/nav}',
        '{sort as=cat}{list [scode]}[cat:name][title]{else}[name]{/list}[name]{/sort}' => '{sort as=cat}{list scode=[cat:scode]}[cat:name][list:title]{else}[cat:name]{/list}[cat:name]{/sort}',
        // formats, filters, a field of a model, in an attribute, in a label
        "[more]{list}[title len=8 more='…'] [title|upper] [date style=Y-m-d] [price] [content drophtml]<i title=\"[title]\" id=\"p-[slug]\" class=\"n[i]\">{label:x.[slug] default=[link]}{/list}"
            => "[more]{list}[list:title len=8 more='…'] [list:title|upper] [list:date style=Y-m-d] [list:price] [list:content drophtml=1]<i title=\"[list:title]\" id=\"p-[list:slug]\" class=\"n[list:i]\">{label:x.[list:slug] default=[list:link]}{/list}",
        "{list}{if [i]=1 && [title]!='a=b'}x{elseif ([n] % 2 = 0) || !{sort:pcode}}y{/if}{/list}" => "{list}{if([list:i]==1 && [list:title]!='a=b')}x{elseif(([list:n] % 2 == 0) || !{sort:pcode})}y{/if}{/list}",
        "{if{page:count}>1}{/if}{if {content:date}|date(format='Y')>=2026}{/if}" => "{if({page:count}>1)}{/if}{if({content:date}|date(format='Y')>=2026)}{/if}",
    ] as $short => $long) {
        same($want = cms_tags($long, ['price', 'content']), cms_tags($short, ['price', 'content']), $short);
        ok(str_contains($want, 'cms_'), "$long has no tags");
    }
    // Text stays: outside a list, a word no item has, code with an index, an index in Twig, the code of a script.
    foreach (['[title] a[0] [more] data[name]', '<script>a[i]=[title];</script>', '{{ [1, 2][0] }}'] as $text) same($text, cms_tags($text));
    same("{% for _cms_list in cms_list('list', {}) %}[more] a[0] [price] [title of it]<script>a[i]=[title];b='{{ cms_item('list', _cms_list, 'title')|e('js') }}'</script>{% endfor %}",
        cms_tags("{list}[more] a[0] [price] [title of it]<script>a[i]=[title];b='[list:title]'</script>{/list}"));
    tag_errors([
        ["{list}\n[titel]{/list}", 2, '没有 [titel] 这个标签，是不是 [title]？'],
        ['{if [active]}x{/if}', 1, '[active] 要写在列表标签里面，例如 {nav}…{/nav}；partials 里的文件要写全：[nav:active]'],
        ['{list}{if [i]=1 || [active]}x{/if}{/list}', 1, '[active] 要写在列表标签里面，例如 {nav}'],
        ['{sort a}{list [scode]}[name]{/list}{/sort}', 1, '[name]：最里面的列表没有 name 这一项，外面那层的要写成 [sort:name]'],
        ['{list}{else}[title]{/list}', 1, '[title] 不能写在列表的 {else} 后面'],
        ['{list}[title foo=1]{/list}', 1, '[list:title] 没有参数 foo'],
        ['{list a b}{/list}', 1, '「a」和「b」：标签后面只能写一个名字，几个栏目用逗号隔开'],
        ['{list a scode=b}{/list}', 1, '参数 scode 写了两次'],
        ['{list a model=b}{/list}', 1, '{list} 的 scode= 和 model= 只能写一个'],
        ['{field filed}{/field}', 1, '「filed」是不是 filled？gid 就叫 filed 时，写成 gid=filed'],
        ['{list 新闻}{/list}', 1, '看不懂「新闻」'],
        ['{lang en}{/lang}', 1, '看不懂「en」'],
        ['{if:[list:i]=1}{/if}', 1, '要写成 {if 条件}，后面是空格，不是冒号'],
        ['{if 1}{end if}', 1, '{end if} 要写成 {/if}'],
        ['{if 1}{endif}', 1, '没有 {endif} 这个标签，要写成 {/if}'],
    ]);

    // On a page: the menu with its submenus, a list with a field of its model.
    $t = tag_site();
    $one = fn (string $src, string $lang = 'en', string $slug = '') => tag_render($t, $src, $lang, $slug);
    same('Products(Smart Appliances,)', $one('{nav num=1}[name]({nav [scode] num=1}[name],{/nav}){/nav}'));
    same($one('{list scode=fans num=2}[list:i].[list:title]|[list:details];{/list}'), $html = $one('{list fans num=2}[i].[title]|[details];{/list}'));
    ok(!str_contains($html, '[') && str_contains($html, '<p>'), "details, a field of the model, is not read: $html");
    same('Partner', $one('{link footer num=1}{if [external]}[name]{/if}{/link}'));
    same('=2', $one('{list cakes-pastries num=2}{if [i]=2}=[i]{/if}{/list}'));
});

test('a page has a name, a title and a description without {set}: of its entry, its section or the site', function () {
    $t = tag_site();
    $t['site']['settings'] = ['siteName' => 'Shop', 'title.en' => 'Shop: fans and more', 'description.en' => 'All we sell.'] + $t['site']['settings'];
    $page = '{page:name}|{page:title}|{page:description}';
    $one = function (string $slug, string $src = '') use (&$t, $page) { return html_entity_decode(tag_render($t, $src . $page, 'en', $slug), ENT_QUOTES); };
    same('Shop|Shop: fans and more|All we sell.', $one(''));
    foreach ($t['site']['columns'] as &$x) if ($x['slug'] === 'smart-appliances') $x['intro'] = ['en' => 'Fans, timers, mist.'];
    unset($x);
    same('Smart Appliances|Smart Appliances — Shop|Fans, timers, mist.', $one('smart-appliances'));
    foreach ($t['site']['entries'] as &$x) if ($x['slug'] === 'mushroom-humidifier') [$x['title'], $x['fields']['intro']] = [['en' => 'Mushroom'], ['en' => 'Quiet mist.']];
    unset($x);
    same('Mushroom|Mushroom — Shop|Quiet mist.', $one('mushroom-humidifier'));
    // A single page is called what its content is; it has the intro of its column, else the start of its text.
    same('About MAISOM|About MAISOM — Shop|Who we are', $one('about'));
    foreach ($t['site']['columns'] as &$x) if ($x['slug'] === 'about') $x['intro'] = [];
    unset($x);
    same('About MAISOM|About MAISOM — Shop|We make fans & more.', $one('about'));
    // {set name=…} names the page and its title, {set title=…} the title alone; an included header sees them.
    same('Search|Search — Shop|All we sell.', $one('', '{set name=Search}'));
    same('About MAISOM|T|D', $one('about', '{set title=T description=D}'));
    write_file("{$t['theme']}/partials/zz-head.twig", '{page:title}');
    same('Search — Shop', tag_render($t, '{set name=Search}{include zz-head}'));
});

test('short_tags() writes a template in the short forms: the same Twig, Twig and scripts as they are, as= only where it is needed', function () {
    require_once ROOT . '/mili/app/maker/short.php';
    foreach ([
        '{list num=5 page=1 scode={sort:scode}}<a href="[list:link]">[list:title len=9] [list:price]</a>{if([list:i]==1 && [list:title]!=\'a==b\')}x{/if}{/list}'
            => '{list {sort:scode} num=5 page}<a href="[link]">[title len=9] [price]</a>{if [i]=1 && [title]!=\'a==b\'}x{/if}{/list}',
        '{nav}[nav:name]{nav parent=[nav:scode] as=sub}[sub:name]{/nav}{/nav}' => '{nav}[name]{nav [scode]}[name]{/nav}{/nav}',
        '{sort parent=a as=cat}{sort parent=[scode]}[name][cat:i]{/sort}{/sort}' => '{sort parent=a as=cat}{sort parent=[scode]}[name][cat:i]{/sort}{/sort}',
        '{sort parent=a as=cat}{sort parent=[cat:scode] as=sub}[sub:name][cat:i]{/sort}{/sort}' => '{sort parent=a}{sort parent=[scode] as=sub}[name][sort:i]{/sort}{/sort}',
        '{list scode=a}<script>x="[list:title]"</script>{{ \'[list:title]\' }}[list:nofield]{/list}[list:title]' => '{list a}<script>x="[list:title]"</script>{{ \'[list:title]\' }}[list:nofield]{/list}[list:title]',
        '{list scode=page}{/list}{slide gid="home"}{/slide}{field gid=specs filled=\'1\'}{/field}' => '{list scode=page}{/list}{slide "home"}{/slide}{field specs filled}{/field}',
    ] as $long => $short) {
        same($short, short_tags($long, ['price']), $long);
        same($short, short_tags($short, ['price']), "$short again");
    }
    // The theme that comes with the program is written so, and the one of the tests with the recipes of the manual.
    foreach (['basic' => __DIR__ . '/fixture/template/basic', 'mili' => ROOT . '/template/mili'] as $theme => $dir) foreach (list_files($dir) as $f) {
        if (!str_ends_with($f, '.twig')) continue;
        $src = file_get_contents("$dir/$f");
        same($src, short_tags($src, ['mark', 'download', 'photos', 'intro', 'body']), "$theme/$f: run php mili/tools/short-tags.php $theme --write");
    }
});

test('a label for each entry: {label:NAME.[list:slug]} is the label named after the URL name of the item; empty, its default=', function () {
    same("{{ t(('download.' ~ cms_item('list', _cms_list ?? null, 'slug')), default: cms_item('list', _cms_list ?? null, 'link')) }}",
        cms_tags('{label:download.[list:slug] default=[list:link]}'));
    same("{{ t(('download.' ~ cms_page('content', 'slug'))) }}", cms_tags('{label:download.{content:slug}}'));
    tag_errors([['{label:download.[nosuch:slug]}', 1, '{label:download.…}：点后面要写一个标签，例如 {label:download.[list:slug]}']]);

    $t = tag_site();
    [$first, $second] = explode(';', tag_render($t, '{list scode=cakes-pastries num=2}[list:slug];{/list}'));
    $link = tag_render($t, '{list scode=cakes-pastries start=2 num=1}[list:link]{/list}');
    ok($first !== '' && str_ends_with($link, "/$second/"), "$first $second $link");
    same($first, tag_render($t, '{content:slug}', 'en', $first));
    // One label for every language (链接): the first cake has its own; the second has none, so its button is left out
    // (a label counts as the theme's text, {page:…} as a value).
    $t['site']['labels']["download.$first"] = ['type' => 'url', 'value' => 'https://example.com/a.zip'];
    foreach (['en', 'zh'] as $lang) {
        same('<a href="https://example.com/a.zip">get</a>', tag_render($t, "{list scode=cakes-pastries num=2}{set dl={label:download.[list:slug] default=''}}<a href=\"{page:dl}\">get</a>{/list}", $lang));
    }
    same("https://example.com/a.zip;$link;", tag_render($t, '{list scode=cakes-pastries num=2}{label:download.[list:slug] default=[list:link]};{/list}'));
});

test('{page:schema}: JSON-LD for search engines, the organisation and the site on the home page, the page with its days and its breadcrumb on another; none without a whole site URL', function () {
    same("{{ cms_paging('schema') }}", cms_tags('{page:schema}'));
    tag_errors([['{set schema=1}', 1, '{set schema=…}：{page:schema} 是分页条的标签']]);
    $t = tag_site();
    $base = 'https://www.maisom-test.com';
    $t['site']['settings'] = ['siteUrl' => "$base/", 'company.name.en' => 'MAISOM </script> & Co', 'company.phone' => '+86 20 1234 5678',
        'social.x' => 'https://x.com/maisom', 'social.facebook' => 'https://www.facebook.com/maisom?ref=site&lang=en', 'social.youtube' => ''] + $t['site']['settings'];
    $json = function (string $html): array {
        ok(preg_match('#^<script type="application/ld\+json">([^<]*)</script>$#', $html, $m) === 1, "one script, nothing in it that ends it: $html");
        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    };
    [$org, $web] = $json(tag_render($t, '{page:schema}'))['@graph'];
    same(['@type' => 'Organization', '@id' => "$base/#organization", 'name' => 'MAISOM </script> & Co', 'url' => "$base/"], array_slice($org, 0, 4));
    same('+86 20 1234 5678', $org['telephone']);
    same(['https://www.facebook.com/maisom?ref=site&lang=en', 'https://x.com/maisom'], $org['sameAs']); // filled ones, by name
    same(['WebSite', "$base/", 'en', ['@id' => "$base/#organization"]], [$web['@type'], $web['url'], $web['inLanguage'], $web['publisher']]);
    $zh = current(array_filter($t['site']['languages'], fn ($l) => $l['code'] === 'zh'));
    $web = $json(tag_render($t, '{page:schema}', 'zh'))['@graph'][1];
    same(["$base/zh/", $zh['html_lang']], [$web['url'], $web['inLanguage']]);

    // Another page: the page and its breadcrumb, as {position} has it, from the name of the site and with whole addresses.
    $slug = explode(';', tag_render($t, '{list scode=cakes-pastries num=1}[list:slug];{/list}'))[0];
    $crumbs = array_map(fn ($c) => array_map(fn ($v) => html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), explode('¦', $c)),
        array_filter(explode('§', tag_render($t, '{position home={site:siteName}}[position:name]¦[position:link]§{/position}', 'en', $slug))));
    ok(count($crumbs) > 2, 'the site, the sections and the entry');
    [$page, $list] = $json(tag_render($t, '{page:schema}', 'en', $slug))['@graph'];
    same(array_map(fn ($c, $n) => ['@type' => 'ListItem', 'position' => $n + 1, 'name' => $c[0], 'item' => $base . $c[1]], $crumbs, array_keys($crumbs)),
        $list['itemListElement']);
    $url = $base . end($crumbs)[1];
    same(['WebPage', "$url#webpage", $url, end($crumbs)[0], 'en', ['@id' => "$base/#website"], ['@id' => "$url#breadcrumb"], "$url#breadcrumb"],
        [$page['@type'], $page['@id'], $page['url'], $page['name'], $page['inLanguage'], $page['isPartOf'], $page['breadcrumb'], $list['@id']]);
    same(['@type' => 'Organization', '@id' => "$base/#organization", 'name' => 'MAISOM </script> & Co'], $page['publisher']);
    $plain = fn (string $tag, string $slug) => html_entity_decode(tag_render($t, $tag, 'en', $slug), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    same([$plain('{content:summary len=160}', $slug), $plain('{page:image}', $slug)], [$page['description'] ?? '', $page['image'] ?? '']);
    // A single page's summary is all its text: cut like a description.
    $about = $json(tag_render($t, '{page:schema}', 'en', 'about'))['@graph'][0];
    ok(mb_strlen($about['description']) <= 161 && !str_contains($about['description'], '<'), 'the whole text of a single page');
    $entry = current(array_filter($t['site']['entries'], fn ($e) => $e['slug'] === $slug));
    ok(preg_match('/^\d{4}-\d{2}-\d{2}\z/', $entry['updated']) === 1, 'no day of the last save');
    same($entry['updated'], $page['dateModified']);
    // The list of a section: a CollectionPage of the day of its newest entry; a single page: a WebPage.
    $col = $t['site']['columns'][$entry['column']];
    $node = $json(tag_render($t, '{page:schema}', 'en', $col['slug']))['@graph'][0];
    same(['CollectionPage', page_days($t['site'])[$col['route']]], [$node['@type'], $node['dateModified']]);
    same('WebPage', $json(tag_render($t, '{page:schema}', 'en', 'about'))['@graph'][0]['@type']);

    // 搜索引擎验证: the tag with the code, none without one.
    $meta = '<meta name="google-site-verification" content="{site:verify.google}">';
    same('', tag_render($t, $meta));
    $t['site']['settings']['verify.google'] = 'AbC-123_xyz.Q';
    same('<meta name="google-site-verification" content="AbC-123_xyz.Q">', tag_render($t, $meta));
    $t['site']['settings']['siteUrl'] = '';
    same('<head></head>', tag_render($t, '<head>{page:schema}</head>'));
});

test('SEO of a page: what is filled in for its column or entry wins over {set}; keywords come from the columns above, then {set}, then the site; {page:image} is the whole address of a photo or of the share image', function () {
    same("{{ cms_seo('description', description ?? null) }}{{ cms_seo('keywords', keywords ?? null) }}{{ cms_seo('image', image ?? null) }}", cms_tags('{page:description}{page:keywords}{page:image}'));
    $t = tag_site();
    $base = 'https://www.maisom-test.com';
    $t['site']['settings'] = ['siteUrl' => "$base/", 'keywords.en' => 'site words'] + $t['site']['settings'];
    $ids = array_column($t['site']['entries'], 'id', 'slug');
    $cols = array_column($t['site']['columns'], 'id', 'slug');
    $en = fn (array $texts) => array_map(fn ($v) => ['en' => $v], $texts);
    $page = "{set title='T' description='D'}{page:title}|{page:description}|{page:keywords}|{page:image}";
    $photo = $base . '/upload/media/' . url_path($t['site']['entries'][$ids['mushroom-humidifier']]['fields']['photos'][0]);

    // Nothing filled in: what {set} gave, the site's keywords, the entry's first photo.
    same("T|D|site words|$photo", tag_render($t, $page, 'en', 'mushroom-humidifier'));
    // Keywords of a column above; then the column's own SEO, for its page; its keywords for the entries in it too.
    $t['site']['columns'][$cols['smart-appliances']]['seo'] = $en(['keywords' => 'appliance words']);
    same("T|D|appliance words|$photo", tag_render($t, $page, 'en', 'mushroom-humidifier'));
    $t['site']['columns'][$cols['humidifiers']]['seo'] = $en(['title' => 'Humidifiers & more', 'description' => 'Mist makers.', 'keywords' => 'humidifier words']);
    ok(str_starts_with(tag_render($t, $page, 'en', 'humidifiers'), 'Humidifiers &amp; more|Mist makers.|humidifier words|'), 'the column page has not its SEO');
    same("T|D|humidifier words|$photo", tag_render($t, $page, 'en', 'mushroom-humidifier'));
    // The entry's own, in its language only.
    $t['site']['entries'][$ids['mushroom-humidifier']]['seo'] = $en(['title' => 'Mushroom humidifier, quiet', 'description' => 'Quiet mist.', 'keywords' => 'mushroom words']);
    same("Mushroom humidifier, quiet|Quiet mist.|mushroom words|$photo", tag_render($t, $page, 'en', 'mushroom-humidifier'));
    ok(str_starts_with(tag_render($t, $page, 'zh', 'mushroom-humidifier'), 'T|D|'), 'the English SEO went into the Chinese page');
    // {set keywords=…} comes after the columns, before the site; {set image=…} before any photo.
    same('set words', tag_render($t, "{set keywords='set words'}{page:keywords}", 'en', 'about'));
    same('humidifier words', tag_render($t, "{set keywords='set words'}{page:keywords}", 'en', 'humidifiers'));
    same("$base/template/maisom/assets/img/x.png|https://cdn.example.com/a.png", tag_render($t, "{set image='/assets/img/x.png'}{page:image}|{set image='https://cdn.example.com/a.png'}{page:image}", 'en', 'mushroom-humidifier'));

    // A single page: the SEO of its column, the first photo of its content. A column: its cover. Else the share image.
    $t['site']['columns'][$cols['about']]['seo'] = $en(['title' => 'About us, SEO']);
    $about = $t['site']['columns'][$cols['about']]['page'];
    same("About us, SEO|D|site words|$base/upload/media/" . url_path($about['fields']['badge']), tag_render($t, $page, 'en', 'about'));
    $covered = current(array_filter($t['site']['columns'], fn ($c) => $c['cover'] !== null && $c['route'] !== null));
    same("$base/upload/media/" . url_path($covered['cover']), tag_render($t, '{page:image}', 'en', $covered['slug']));
    same('<head></head>', tag_render($t, '<head><meta property="og:image" content="{page:image}"></head>'), 'the home page has an image without a share image');
    $t['site']['settings']['image.share'] = 'share.webp';
    same("<meta property=\"og:image\" content=\"$base/upload/media/share.webp\">", tag_render($t, '<meta property="og:image" content="{page:image}">'));
    // Not a whole address without the site URL.
    foreach (['', '/', 'www.maisom-test.com'] as $url) {
        $t['site']['settings']['siteUrl'] = $url;
        same('', tag_render($t, '{page:image}', 'en', 'mushroom-humidifier'), "site URL '$url'");
    }
});

test('a theme written with cms tags builds; a wrong tag stops the build and publishes nothing; the names in its tags are protected', function () {
    $root = project_copy('tags-build');
    $p = site_paths($root);
    $home = "{$p['template']}/maisom/pages/home.twig";
    $source = file_get_contents($home);
    $line = substr_count(substr($source, 0, strpos($source, '{include header}')), "\n") + 1;
    write_file($home, preg_replace('/\{include header\}/', "\$0<p id=\"tags\">{nav}[nav:name];{/nav} {site:siteName}</p>", $source, 1));
    build_site(open_root($root), $p);
    ok(str_contains(file_get_contents("{$p['out']}/index.html"), '<p id="tags">Products;About Us;Our Service;Work With Us;Contact; MILICMS</p>'), 'the tags are not on the home page');
    // Another project: Twig keeps the template it compiled from a path. A tag of before stops the build.
    $root = project_copy('tags-build-error');
    $p = site_paths($root);
    write_file("{$p['template']}/maisom/pages/home.twig", preg_replace('/\{include header\}/', '$0{cms:nav}', $source, 1));
    throws(fn () => build_site(open_root($root), $p), "/^模板 pages\\/home\\.twig 第 $line 行：\\{cms:nav\\} 要改成 \\{nav\\}/u");
    ok(!is_dir($p['out']), 'files were published');

    $b = admin_browser('tags-refs');
    write_file("{$b->admin->paths['template']}/maisom/partials/zz.twig", "{list scode=fans,timers}[list:voltage] [list:title]{/list}{list model=product}{/list}\n{list cakes-pastries}[title] [material]{/list}{sort home-decor}[name]{/sort}\n"
        . "{pics field=photos}{/pics}{form ask}{/form}{nav smart-appliances}{/nav}{content:wattage} {label:nav.zz} {sort:name scode=humidifiers}");
    $refs = theme_refs($b->admin);
    foreach (['columns' => ['fans', 'timers', 'smart-appliances', 'humidifiers', 'cakes-pastries', 'home-decor'], 'models' => ['product'], 'fields' => ['voltage', 'photos', 'wattage', 'material'], 'forms' => ['ask']] as $kind => $names) {
        same([], array_values(array_diff($names, $refs[$kind])), $kind);
    }
    ok(!in_array('title', $refs['fields'], true), '[list:title] protects a field');
});

test('分页: {list num= page=1} splits the list of a column page into pages, with the tags of the page bar; each page is built', function () {
    $t = tag_site();
    $site = $t['site'];
    // A column page with at least three entries (its own and those of the columns below it), their titles in page order.
    foreach ($site['columns'] as $c) {
        $in = [$c['id'] => true];
        foreach ($site['columns'] as $x) if (isset($in[$x['parent'] ?? 0])) $in[$x['id']] = true;
        $titles = array_values(array_map(fn ($e) => $e['title']['en'], array_filter($site['entries'], fn ($e) => isset($in[$e['column']]))));
        if ($c['route'] !== null && count($titles) >= 5) break;
    }
    ok(count($titles) >= 3, 'the test needs a column with three entries');
    $pages = (int) ceil(count($titles) / 2);
    // The first render of a page finds the count when the list runs: the tags after it know it.
    $source = '{list num=2 page=1}[list:title];{/list}|{page:current}/{page:count}/{page:rows}|{page:pre}|{page:next}|{page:index}|{page:last}';
    $base = "/{$c['route']}";
    same("{$titles[0]};{$titles[1]};|1/$pages/" . count($titles) . "||{$base}page/2/|$base|{$base}page/$pages/", tag_render($t, $source, 'en', $c['slug']));
    // Page 2, as the build renders it: the second part, and the bar knows the count before the list.
    $site2 = (new Pages($t['theme'], $site));
    write_file("{$t['theme']}/pages/zz-paged.twig", "{page:numbar}\n$source");
    $vars = ['lang' => 'zh', 'language' => $site['languages'][array_search('zh', array_column($site['languages'], 'code'))], 'languages' => $site['languages'],
        'default_lang' => $site['default_lang'], 'base_url' => '', 'year' => 2026, 'column' => $c, 'trail' => [$c], 'route' => "{$c['route']}page/2/"];
    $html = $site2->render('pages/zz-paged.twig', $vars, ['current' => 2, 'base' => $c['route'], 'rows' => count($titles), 'num' => 2]);
    $zh = "/zh/{$c['route']}";
    ok(str_contains($html, "<a href=\"$zh\">1</a><span aria-current=\"page\">2</span>"), $html);
    ok(str_contains($html, ";|2/$pages/" . count($titles) . "|$zh|{$zh}page/3/|"), $html);
    same(['base' => $c['route'], 'rows' => count($titles), 'num' => 2], $site2->paged());
    // The whole bar: nothing for one page; arrows that are links only where there is a page to go to.
    same('', tag_render($t, '{list num=99 page=1}{/list}{page:bar}', 'en', $c['slug']));
    $bar = tag_render($t, '{list num=1 page=1}{/list}{page:bar}', 'en', $c['slug']);
    ok(str_starts_with($bar, '<nav class="pagebar"><span class="off">‹</span><span aria-current="page">1</span><a href="' . $base . 'page/2/">2</a>') && str_ends_with($bar, 'rel="next">›</a></nav>'), $bar);
    // A page without {list page=1} is one page of nothing; mistakes stop the build.
    same('1/1/0||', tag_render($t, '{page:current}/{page:count}/{page:rows}|{page:pre}|{page:bar}'));
    throws(fn () => tag_render($t, "{list scode={$c['slug']} num=2 page=1}{/list}"), '/只能用在栏目的页面上/u');
    // no num=: 每页条数 of the section or its model, else 12
    same(tag_render($t, '{list num=12 page=1}[list:i];{/list}', 'en', $c['slug']), tag_render($t, '{list page=1}[list:i];{/list}', 'en', $c['slug']));
    throws(fn () => tag_render($t, '{list num=2 page=1}{/list}{list num=3 page=1}{/list}', 'en', $c['slug']), '/只能有一个/u');
    // an element around it asks the same list for its items: no second list
    same('<ul><li>1</li></ul>', tag_render($t, '<ul>{list num=1 page=1}<li>[list:i]</li>{/list}</ul>', 'en', $c['slug']));
    tag_errors([["{set count=1}", 1, '{set count=…}：{page:count} 是分页条的标签'], ["\n{set bar}x{/set}", 2, '{set bar}：{page:bar} 是分页条的标签']]);

    // The build makes route/page/2/ … for each language, and the links between them work (no broken link).
    $root = project_copy('tags-paged');
    $p = site_paths($root);
    $db = open_root($root);
    write_file("{$p['template']}/maisom/pages/paged.twig", "<!doctype html><title>{sort:name}</title>{list num=2 page=1}<a href=\"[list:link]\">[list:title]</a>{/list}{page:bar}\n");
    $db->prepare("UPDATE columns SET list_template = 'paged' WHERE slug = ?")->execute([$c['slug']]);
    build_site($db, $p);
    for ($n = 2; $n <= $pages; $n++) ok(is_file("{$p['out']}/{$c['route']}page/$n/index.html") && is_file("{$p['out']}/zh/{$c['route']}page/$n/index.html"), "no page $n");
    ok(!is_file("{$p['out']}/{$c['route']}page/" . ($pages + 1) . '/index.html'), 'a page too many');
    $last = file_get_contents("{$p['out']}/{$c['route']}page/$pages/index.html");
    ok(str_contains($last, end($titles)) && !str_contains($last, $titles[0]), 'the last page does not show the last entries');
});

test('站内搜索: a theme with pages/search.twig gets the search page in each language, the pages to search and the script', function () {
    $root = project_copy('tags-search');
    $p = site_paths($root);
    $db = open_root($root);
    // A title that would end the script of the index if it went in as it is.
    $db->exec("UPDATE entry_values SET value = 'Fan </script><b>x' WHERE lang = 'en' AND entry_id = (SELECT id FROM entries WHERE slug = 'portable-mini-fan')
        AND field_id IN (SELECT id FROM model_fields WHERE key = 'title')");
    build_site($db, $p);
    $out = $p['out'];
    foreach (['search/index.html', 'zh/search/index.html', 'fr/search/index.html', 'search/en.js', 'search/zh.js', 'search/fr.js'] as $f) ok(is_file("$out/$f"), "no $f");
    same(file_get_contents(ROOT . '/mili/app/site/search.js'), file_get_contents("$out/search/search.js"));
    $page = file_get_contents("$out/zh/search/index.html");
    ok(str_contains($page, 'action="/zh/search/"') && str_contains($page, '<script src="/search/zh.js" defer></script>') && str_contains($page, '<script src="/search/search.js" defer></script>'), 'the zh search page');
    ok(str_contains(file_get_contents("$out/zh/index.html"), 'href="/zh/search/"'), 'no way to the search page');
    ok(!str_contains(file_get_contents("$out/sitemap.xml"), '/search/'), 'the search page is in the sitemap');

    // Each language: every published entry and single page, linked in that language, text without HTML.
    $site = load_site($db);
    foreach (['en' => '/', 'zh' => '/zh/'] as $lang => $prefix) {
        $index = file_get_contents("$out/search/$lang.js");
        ok(str_starts_with($index, 'window.cmsSearch = [') && str_ends_with($index, "];\n"), "the $lang index");
        $items = json_decode(substr($index, strlen('window.cmsSearch = '), -2), true, 512, JSON_THROW_ON_ERROR);
        same(count($site['entries']) + count(array_filter(array_column($site['columns'], 'page'))), count($items), $lang);
        foreach ($items as $i) {
            same(['t', 'u', 's', 'c', 'd', 'x'], array_keys($i));
            ok(str_starts_with($i['u'], $prefix) && !preg_match('#</?(p|b|br|a|strong|em|div|img|ul|li|h[1-6])[ >/]#i', $i['s'] . $i['x']), json_encode($i, JSON_UNESCAPED_UNICODE)); // the text of a richtext, not its HTML
        }
    }
    $en = file_get_contents("$out/search/en.js");
    ok(!str_contains($en, '</script>') && str_contains($en, '"t":' . json_encode('Fan </script><b>x', JSON_HEX_TAG | JSON_UNESCAPED_SLASHES)), 'a title can end the script');

    // The tags; a theme without the search page has no link to it, and a column cannot take its address.
    $t = tag_site();
    same('/zh/search/|/search/zh.js|/search/search.js', tag_render($t, '{search:link}|{search:index}|{search:script}', 'zh'));
    unlink("{$t['theme']}/pages/search.twig");
    same('', tag_render($t, '{search:link}'));
    throws(fn () => tag_render($t, '{search:page}'), '/没有 page 这一项/u');
    $db->exec("INSERT INTO columns (parent_id, model_id, slug, sort, in_nav) VALUES (NULL, (SELECT model_id FROM columns WHERE slug = 'products'), 'search', 99, 0)");
    $id = (int) $db->lastInsertId();
    $db->exec("INSERT INTO column_i18n (column_id, lang, name, intro) VALUES ($id, 'en', 'Search', ''), ($id, 'zh', '搜索', ''), ($id, 'fr', 'Recherche', '')");
    throws(fn () => build_site($db, $p), '/和模板的搜索页重复/u');
});

test('{milicms:version} and {milicms:changelog}: the version that runs and its log, in the language of the page, else in English', function () {
    $t = tag_site();
    $log = require ROOT . '/mili/app/admin/changelog.php';
    $v = $log[0];
    same($v['version'], tag_render($t, '{milicms:version}'));
    $fr = tag_render($t, '<section>{milicms:changelog}</section>', 'fr');
    ok(str_starts_with($fr, "<section><h3>v{$v['version']} · {$v['date']}</h3><ul><li>" . implode('</li><li>', array_column($v['items'], 'fr')) . '</li></ul>'), $fr);
    same(count($log), substr_count($fr, '<h3>'));
    same($v['items'][0]['en'], milicms_log('de')[0]['items'][0]); // a language the log lacks: English
});
