<?php
// The content the pages are made from, read from the database, and the checks it must pass before a build.
declare(strict_types=1);

// A language's code, such as de or pt-br; also the folder of its pages.
const LANG_CODE = '/^[a-z]{2,3}(-[a-z0-9]{2,8})?\z/';
// What stands beside the pages at the top of the site; each language but the default one has its own folder there too (/en/).
// admin is the admin's folder (by its first name: columns.php refuses the name it has now too), on the same address as
// the site; mili and okmi are kept from URLs, template and upload are but for their pictures, styles and the like
// (PUBLIC_FILE), html is the site itself (.htaccess, mili/router.php); assets is what a template calls its own files.
const RESERVED_FOLDERS = ['mili', 'okmi', 'template', 'upload', 'html']; // no folder of the admin
const RESERVED_SLUGS = ['assets', 'admin', 'mili', 'okmi', 'template', 'upload', 'html'];
// A link a field may hold: a web address, an e-mail address, a phone number or an address on this site. No other
// scheme (javascript: runs script), and nothing that starts with // or /\, which browsers open as another site.
/** A link a value makes in href, src… (cms_attr): no scheme (a path, #, ?) or one that runs nothing. Read as a browser
 *  does: without the spaces and controls before it, nor the tabs and line breaks in it (java&#9;script:). */
function url_scheme_ok(string $url): bool
{
    $url = str_replace(["\t", "\n", "\r"], '', ltrim($url, "\x00..\x20"));
    return !preg_match('~^([^/?#]*):~', $url, $m) || in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel'], true);
}

const SAFE_URL ='#^(?:https?://[^\s/\\\\?\#]+(?:[/?\#][^\s\\\\]*)?|mailto:[^\s\\\\]+|tel:\+?[\d\s()-]+|/(?![/\\\\])[^\s\\\\]*)\z#i';
const FIELD_TEXT_MAX = 500; // characters in a one-line text
// Fields the generic pages show as a row of a table, with their name on the site: every language needs that name.
const LABELLED_TYPES = ['text', 'number', 'date', 'url', 'select'];
// The types of a label (标签): a text in every language, or one value for all of them (a date, a switch, a link, the
// file of a photo or of an attachment).
// 列表排序, of a model or a column, and order= of {list}: the order of the admin (排序), by date, or the last one added first.
const LIST_ORDERS = ['sorting' => '后台里的顺序', 'date' => '日期，新的在前', 'date-asc' => '日期，旧的在前', 'new' => '最近添加的在前'];
const PER_PAGE_MAX = 200; // 每页条数
const LABEL_TYPES = ['text' => '单行文本', 'textarea' => '多行文本', 'date' => '时间', 'image' => '图片', 'file' => '附件', 'richtext' => '编辑器', 'switch' => '开关', 'url' => '链接'];
const LABEL_TEXT_TYPES = ['text', 'textarea', 'richtext'];
const LABEL_VALUE_TYPES = ['date', 'switch', 'url']; // typed in, checked as a field of that type is (field_problem())
// The texts of the 站点信息 and 公司信息 pages that the pages show ({site:title}), by their name there: each filled in
// for every language, stored as the setting "<key>.<lang>".
const LANG_SETTINGS = [
    'settings' => ['title' => '首页标题', 'description' => '首页描述', 'tagline' => '页脚标语', 'copyright' => '版权文字'],
    'company' => ['company.name' => '公司名称', 'company.address' => '地址'],
];
// Of those, the texts a site may leave out, but then in every language: not every site has a company or a footer line.
const OPTIONAL_TEXTS = ['tagline', 'copyright', 'company.name', 'company.address'];
// The SEO of the page of a column or an entry, in each language (migration 017): its <title>, keywords and description.
const SEO_TEXTS = ['title', 'keywords', 'description'];
// A setting's tag drops the group of its key: {site:phone} is company.phone, {site:wechat} image.wechat, {site:facebook}
// social.facebook. The name of the company is {site:company}. The keys themselves ({site:company.phone}) work as well.
const SITE_GROUPS = ['company.', 'image.', 'social.', 'analytics.'];

/** The name of the setting $key in a {site:…} tag: phone for company.phone. */
function site_tag(string $key): string
{
    if ($key === 'company.name') return 'company';
    foreach (SITE_GROUPS as $group) if (str_starts_with($key, $group)) return substr($key, strlen($group));
    return $key;
}

/** The names {site:…} knows before they are filled in: the keys of the 站点信息 and 公司信息 pages, and their tags. */
function site_names(): array
{
    $keys = ['formUrl', 'statsUrl']; // set on the pages of 表单留言 and 访客统计
    foreach (['settings', 'company'] as $page) foreach (settings_fields($page) as $list) array_push($keys, ...(array_is_list($list) ? $list : array_keys($list)));
    return [...array_map(site_tag(...), $keys), ...$keys];
}

/** The key of the setting that {site:$name} shows in $lang, of those in $settings: company.phone for phone. */
function site_key(array $settings, string $name, string $lang): string
{
    if ($name === 'company') return 'company.name';
    $has = fn (string $key) => isset($settings["$key.$lang"]) || isset($settings[$key]);
    if (!$has($name)) foreach (SITE_GROUPS as $group) if ($has($group . $name)) return $group . $name;
    return $name;
}

/**
 * Everything the templates need. A text in several languages is a map from language code to text. Only published
 * entries; only enabled languages unless $allLanguages (the admin's translation progress counts the languages that
 * are still being translated).
 *
 * - models: key => {id, key, name, kind, list_template, item_template, per_page, list_order, fields: key => {id, key, name, label{lang}, type,
 *   lang_mode, required, grp, choices}}; choices: the options of a select field.
 * - columns: id => {id, parent, slug, route, name{}, intro{}, seo, cover, is_page, in_nav, model, list_template,
 *   item_template, per_page, list_order, page, link, jump, link_new}, in tree order: every column before its children. route is null for a column that is no
 *   page. The templates and the list settings are the column's own, else its model's (per_page 0, list_order '': the template decides). page: the content of a column whose model is a single page (as an entry), else null.
 *   link: its 跳转链接 as typed, jump: where that leads, {lang => address}, or null (column_jumps()); link_new: links
 *   to it open a new page.
 *   seo: the SEO texts filled in for its page (SEO_TEXTS), each {lang => text}; an entry's are the same.
 * - entries: id => {id, column, slug, route, title{}, date, template, fields: key => value, seo}, in page order: by column in tree
 *   order, then as sorted in the admin. Every field of the model is there: a text, a map of texts by language (always
 *   for a field filled in per language), the file of an image field (or null), the list of files of an images field.
 *   The content of single pages is not among them.
 * - slides: group => list of {image, link, title{}, subtitle{}}; links: group => list of {name, url, logo}, logo the
 *   file or null; each group in the order the admin sets (扩展).
 * - forms: code => {code, name, fields: list of {key, type, required, label{}}}, the fields in order.
 * - labels: key => {type, value} of the labels given a type (标签); a text's text is in ui, value holds the date or
 *   the switch ('1' or ''), the file of a photo or an attachment ('' when none). A label not here is a 多行文本.
 * - lost: column id => why its 跳转链接 leads nowhere; short: the short addresses typed there (column_jumps()).
 */
function load_site(PDO $db, bool $allLanguages = false): array
{
    $languages = $db->query('SELECT code, name, short, hreflang, html_lang, og_locale, is_default FROM languages' . ($allLanguages ? '' : ' WHERE enabled = 1') . ' ORDER BY sort, id')->fetchAll();
    $default = '';
    foreach ($languages as $l) if ($l['is_default']) $default = $l['code'];
    $settings = $db->query('SELECT key, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);

    $ui = array_fill_keys(array_column($languages, 'code'), []);
    foreach ($db->query('SELECT key, lang, value FROM ui_strings ORDER BY key') as $r) {
        if (isset($ui[$r['lang']])) $ui[$r['lang']][$r['key']] = $r['value'];
    }

    $labels = i18n_rows($db, 'SELECT field_id, lang, label FROM field_i18n');
    $models = [];
    $modelKeys = [];
    foreach ($db->query('SELECT id, key, name, kind, list_template, item_template, per_page, list_order FROM models ORDER BY sort, id') as $m) {
        $models[$m['key']] = $m + ['fields' => []];
        $modelKeys[$m['id']] = $m['key'];
    }
    foreach ($db->query('SELECT id, model_id, key, name, type, lang_mode, required, grp, options FROM model_fields ORDER BY sort, id') as $f) {
        $choices = field_choices($f['options']);
        unset($f['options']);
        $models[$modelKeys[$f['model_id']]]['fields'][$f['key']] = $f + ['label' => $labels[$f['id']]['label'] ?? [], 'choices' => $choices];
    }

    // A single page switched off in 单页 (its content is a draft) is not on the site: its column has no page and is
    // not in the navigation. The columns below it keep their addresses.
    $off = array_flip($db->query("SELECT e.column_id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id
        WHERE m.kind = 'single' GROUP BY e.column_id HAVING max(e.status = 'published') = 0")->fetchAll(PDO::FETCH_COLUMN));

    // A column's route joins the slugs of the pages above it and its own; the pages of its entries are below the
    // route of the nearest of them. A column that is no page only groups entries.
    $text = i18n_rows($db, 'SELECT column_id, lang, name, intro, seo_title AS title, seo_keywords AS keywords, seo_description AS description FROM column_i18n');
    $byParent = [];
    foreach ($db->query('SELECT c.*, m.file AS cover FROM columns c LEFT JOIN media m ON m.id = c.cover_media_id ORDER BY c.sort, c.id') as $c) {
        $byParent[$c['parent_id'] ?? 0][] = $c;
    }
    $columns = [];
    $bases = [];
    $walk = function (int $parent, string $base) use (&$walk, &$columns, &$bases, $byParent, $text, $modelKeys, $models, $off) {
        foreach ($byParent[$parent] ?? [] as $c) {
            $route = $c['is_page'] ? "$base{$c['slug']}/" : null;
            $on = !isset($off[$c['id']]);
            $columns[$c['id']] = [
                'id' => $c['id'],
                'parent' => $c['parent_id'],
                'slug' => $c['slug'],
                'route' => $on ? $route : null,
                'name' => $text[$c['id']]['name'] ?? [],
                'intro' => $text[$c['id']]['intro'] ?? [],
                'seo' => array_intersect_key($text[$c['id']] ?? [], array_flip(SEO_TEXTS)),
                'cover' => $c['cover'],
                'off' => !$on,
                'is_page' => $on && $c['is_page'],
                'in_nav' => $on && $c['in_nav'],
                'model' => $modelKeys[$c['model_id']],
                // '' follows the model (模型).
                'list_template' => $c['list_template'] ?: $models[$modelKeys[$c['model_id']]]['list_template'],
                'item_template' => $c['item_template'] ?: $models[$modelKeys[$c['model_id']]]['item_template'],
                'per_page' => (int) ($c['per_page'] ?: $models[$modelKeys[$c['model_id']]]['per_page']),
                'list_order' => $c['list_order'] ?: $models[$modelKeys[$c['model_id']]]['list_order'],
                'page' => null,
                'link' => $c['link'],
                'jump' => null,
                'link_new' => (bool) $c['link_new'],
            ];
            $bases[$c['id']] = $route ?? $base;
            $walk($c['id'], $route ?? $base);
        }
    };
    $walk(0, '');

    // lang '' is one value for every language; a value per language wins over it.
    $values = [];
    foreach ($db->query("SELECT v.entry_id, v.field_id, v.lang, v.value FROM entry_values v JOIN entries e ON e.id = v.entry_id WHERE e.status = 'published'") as $r) {
        $values[$r['entry_id']][$r['field_id']][$r['lang']] = $r['value'];
    }
    $media = [];
    foreach ($db->query("SELECT em.entry_id, em.field_id, m.file FROM entry_media em JOIN media m ON m.id = em.media_id JOIN entries e ON e.id = em.entry_id WHERE e.status = 'published' ORDER BY em.sort, m.id") as $r) {
        $media[$r['entry_id']][$r['field_id']][] = $r['file'];
    }
    $seo = i18n_rows($db, 'SELECT entry_id, lang, ' . implode(', ', SEO_TEXTS) . ' FROM entry_seo');
    $byColumn = [];
    foreach ($db->query("SELECT id, column_id, slug, date, pinned, featured, template, updated_at FROM entries WHERE status = 'published' ORDER BY pinned DESC, sort, id") as $e) {
        $byColumn[$e['column_id']][] = $e;
    }
    $entries = [];
    foreach ($columns as $c) {
        $single = $models[$c['model']]['kind'] === 'single';
        foreach ($byColumn[$c['id']] ?? [] as $e) {
            $fields = [];
            foreach ($models[$c['model']]['fields'] as $key => $f) {
                $v = $values[$e['id']][$f['id']] ?? [];
                $perLang = array_diff_key($v, ['' => true]);
                $fields[$key] = match ($f['type']) {
                    'images' => $media[$e['id']][$f['id']] ?? [],
                    'image' => $media[$e['id']][$f['id']][0] ?? null,
                    default => $f['lang_mode'] === 'each' || $perLang ? $perLang : ($v[''] ?? ''),
                };
            }
            $entry = [
                'id' => $e['id'],
                'column' => $c['id'],
                'slug' => $e['slug'],
                'route' => $single ? $c['route'] : "{$bases[$c['id']]}{$e['slug']}/",
                'title' => $fields['title'] ?? [],
                'date' => $e['date'],
                'pinned' => (bool) $e['pinned'], // 置顶: first in its lists
                'featured' => (bool) $e['featured'], // 推荐: in {list featured}
                'template' => $e['template'], // 页面模板: its own choice, '' for none (entry_template)
                // the day of the last save: the sitemap's lastmod, the page's dateModified
                'updated' => preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $e['updated_at'], $day) ? $day[0] : '',
                'fields' => array_diff_key($fields, ['title' => true]),
                'seo' => $seo[$e['id']] ?? [],
            ];
            // A single page is its column: its content has no page of its own (the admin keeps one entry there).
            if ($single) $columns[$c['id']]['page'] ??= $entry;
            else $entries[$e['id']] = $entry;
        }
    }

    // 扩展: slides and links by group, forms by code.
    $slideText = i18n_rows($db, 'SELECT slide_id, lang, title, subtitle FROM slide_i18n');
    $slides = [];
    foreach ($db->query('SELECT s.id, s.grp, s.link, m.file FROM slides s JOIN media m ON m.id = s.media_id ORDER BY s.grp, s.sort, s.id') as $s) {
        $slides[$s['grp']][] = ['image' => $s['file'], 'link' => $s['link'], 'title' => $slideText[$s['id']]['title'] ?? [], 'subtitle' => $slideText[$s['id']]['subtitle'] ?? []];
    }
    $links = [];
    foreach ($db->query('SELECT l.grp, l.name, l.url, m.file AS logo FROM links l LEFT JOIN media m ON m.id = l.media_id ORDER BY l.grp, l.sort, l.id') as $l) {
        $links[$l['grp']][] = ['name' => $l['name'], 'url' => $l['url'], 'logo' => $l['logo']];
    }
    $fieldLabels = i18n_rows($db, 'SELECT field_id, lang, label FROM form_field_i18n');
    $forms = [];
    $formCodes = [];
    foreach ($db->query('SELECT id, code, name FROM forms ORDER BY id') as $f) {
        $forms[$f['code']] = ['code' => $f['code'], 'name' => $f['name'], 'fields' => []];
        $formCodes[$f['id']] = $f['code'];
    }
    foreach ($db->query('SELECT id, form_id, key, type, required FROM form_fields ORDER BY sort, id') as $f) {
        $forms[$formCodes[$f['form_id']]]['fields'][] = ['key' => $f['key'], 'type' => $f['type'], 'required' => (bool) $f['required'],
            'label' => $fieldLabels[$f['id']]['label'] ?? []];
    }

    $labels = [];
    foreach ($db->query('SELECT l.key, l.type, l.value, m.file FROM labels l LEFT JOIN media m ON m.id = l.media_id') as $l) {
        $labels[$l['key']] = ['type' => $l['type'], 'value' => in_array($l['type'], ['image', 'file'], true) ? (string) $l['file'] : $l['value']];
    }

    $site = [
        'languages' => $languages,
        'default_lang' => $default,
        'settings' => $settings,
        'ui' => $ui,
        'models' => $models,
        'columns' => $columns,
        'entries' => $entries,
        'slides' => $slides,
        'links' => $links,
        'forms' => $forms,
        'labels' => $labels,
    ];
    foreach (column_jumps($db, $site, $site['lost'], $site['short']) as $id => $to) $site['columns'][$id]['jump'] = $to;
    return $site;
}

/** The choices of a select field, from its options (JSON); [] when it has none. */
function field_choices(string $options): array
{
    $choices = json_decode($options, true)['choices'] ?? [];
    return is_array($choices) ? array_values(array_filter($choices, 'is_string')) : [];
}

/** Rows of (id, lang, text columns...) as [id][column][lang] = text. */
function i18n_rows(PDO $db, string $sql): array
{
    $out = [];
    foreach ($db->query($sql) as $row) {
        $id = array_shift($row);
        $lang = array_shift($row);
        foreach ($row as $column => $text) $out[$id][$column][$lang] = $text;
    }
    return $out;
}


/**
 * What would make a page wrong or half translated, one line each; empty when the site can be built.
 * $progress gets, per language, how many of the texts the pages need are filled in: ['done' => n, 'total' => n].
 */
function check_site(array $site, ?array &$progress = null): array
{
    $langs = array_column($site['languages'], 'code');
    $progress = array_fill_keys($langs, ['done' => 0, 'total' => 0]);
    if (!$langs) return ['语言：没有启用任何语言'];
    $errs = [];
    // Codes, slugs and photo names become folders and files of the build; a restored backup is checked the same way.
    foreach ($langs as $l) if (!preg_match(LANG_CODE, $l)) $errs[] = "语言：代号 \"$l\" 不合格";
    if ($site['default_lang'] === '') $errs[] = '语言：默认语言没有启用';
    $empty = fn ($v) => !is_string($v) || js_trim($v) === '';
    $count = function (string $lang, bool $done) use (&$progress) {
        $progress[$lang]['total']++;
        if ($done) $progress[$lang]['done']++;
    };

    // Every key that exists in any language counts in each language's progress (语言). A label missing or empty does
    // not stop the build: the page shows its key where it has none, and the build lists it (Pages::missing()).
    $keys = [];
    foreach ($langs as $l) $keys += $site['ui'][$l] ?? [];
    foreach ($langs as $l) {
        foreach (array_keys($keys) as $k) $count($l, !$empty($site['ui'][$l][$k] ?? null));
    }

    $seen = [];
    $slug = function (string $s) use (&$errs, &$seen) {
        if (!preg_match('/^[a-z0-9-]+\z/', $s)) $errs[] = "网址名 \"$s\" 不合格：只能用小写字母、数字和 -";
        if (isset($seen[$s])) $errs[] = "网址名 \"$s\" 重复";
        $seen[$s] = true;
    };
    // $optional: may be left out, but then in every language (a product's own intro, its details).
    $text = function (string $owner, string $what, array $value, bool $optional = false) use (&$errs, $langs, $empty, $count) {
        $missing = array_filter($langs, fn ($l) => $empty($value[$l] ?? null));
        if ($optional && count($missing) === count($langs)) return;
        foreach ($langs as $l) $count($l, !in_array($l, $missing, true));
        foreach ($missing as $l) $errs[] = "{$l}：{$owner}的{$what}没有填写";
    };
    // A template lists the fields of a group with their names, such as the rows of the specification table, and the
    // generic pages show every short value with its name.
    foreach ($site['models'] as $m) {
        foreach ($m['fields'] as $f) {
            if ($f['key'] !== 'title' && ($f['grp'] !== '' || in_array($f['type'], LABELLED_TYPES, true))) $text("{$m['name']}字段 {$f['key']} ", '名称', $f['label']);
        }
    }
    foreach ($site['columns'] as $c) {
        $slug($c['slug']);
        $text("栏目 {$c['slug']} ", '名称', $c['name']);
        $text("栏目 {$c['slug']} ", '简介', $c['intro'], true);
    }
    // A page at the top must not take the address of a language or of a folder of the build.
    $top = array_merge(RESERVED_SLUGS, $langs);
    foreach (array_filter(array_merge(array_column($site['columns'], 'route'), array_column($site['entries'], 'route'))) as $route) {
        $first = explode('/', $route)[0];
        if (in_array($first, $top, true)) $errs[] = "网址 /$route 不能用：/$first/ 是语言或网站文件夹的地址，请改网址名 $first";
    }
    // An entry, or the content of a single page: the title, every field filled in as the model asks, each value of its kind.
    $content = function (string $owner, array $m, array $e) use (&$errs, $text, $empty) {
        $text($owner, $m['fields']['title']['name'] ?? '标题', $e['title']);
        foreach ($m['fields'] as $key => $f) {
            if ($key === 'title') continue;
            $value = $e['fields'][$key];
            if ($f['type'] === 'image' || $f['type'] === 'images') {
                if ($f['required'] && !$value) $errs[] = "{$owner}的{$f['name']}还没有上传";
                continue;
            }
            // Filled in per language: in every language, or for an optional field of that kind, in none.
            if (is_array($value)) $text($owner, $f['name'], $value, !$f['required'] && $f['lang_mode'] === 'each');
            elseif ($f['required'] && $empty($value)) $errs[] = "{$owner}的{$f['name']}没有填写";
            foreach (is_array($value) ? $value : ['' => $value] as $l => $v) {
                $problem = field_problem($f, (string) $v);
                if ($problem !== '') $errs[] = ($l === '' ? '' : "{$l}：") . "{$owner}的{$f['name']}不对：$problem";
            }
        }
    };
    foreach ($site['entries'] as $e) {
        $slug($e['slug']);
        $m = $site['models'][$site['columns'][$e['column']]['model']];
        $content("{$m['name']} {$e['slug']} ", $m, $e);
    }
    foreach ($site['columns'] as $c) {
        if ($c['jump'] !== null) continue; // no page to fill in: it leads elsewhere
        $m = $site['models'][$c['model']];
        if ($c['page'] !== null) $content("{$m['name']} {$c['slug']} ", $m, $c['page']);
        elseif ($m['kind'] === 'single' && $c['route'] !== null) $errs[] = "{$m['name']} {$c['slug']} 还没有内容";
    }
    // 扩展: links a page may hold (no javascript:), and texts as the admin's forms ask for them.
    foreach ($site['slides'] as $grp => $slides) {
        foreach ($slides as $i => $s) {
            $owner = "轮播图片 $grp 第 " . ($i + 1) . ' 张';
            $problem = field_problem(['type' => 'url'], $s['link']);
            if ($problem !== '') $errs[] = "{$owner}的链接不对：$problem";
            $text($owner, '标题', $s['title'], true);
            $text($owner, '副标题', $s['subtitle'], true);
        }
    }
    foreach ($site['links'] as $links) {
        foreach ($links as $l) if (!preg_match(SAFE_URL, $l['url'])) $errs[] = "友情链接 {$l['name']} 的网址不对：{$l['url']}";
    }
    foreach ($site['forms'] as $f) foreach ($f['fields'] as $field) $text("表单 {$f['code']} 字段 {$field['key']} ", '名称', $field['label']);

    foreach (used_media($site) as $f) if (!preg_match(MEDIA_FILE, $f)) $errs[] = "图片：文件名 \"$f\" 不合格";
    foreach ($site['labels'] as $key => $l) {
        $problem = match (true) {
            !isset(LABEL_TYPES[$l['type']]) => "类型 {$l['type']} 不认识",
            $l['type'] === 'file' => $l['value'] === '' || preg_match(ATTACHMENT_FILE, $l['value']) ? '' : "附件的文件名 \"{$l['value']}\" 不合格",
            default => in_array($l['type'], LABEL_VALUE_TYPES, true) ? field_problem(['type' => $l['type']], $l['value']) : '',
        };
        if ($problem !== '') $errs[] = "标签 {$key}：$problem";
    }

    // A wrong setting fails the build with its name, instead of a dead link on the live site.
    foreach (check_settings($site['settings']) as $problem) $errs[] = "网站设置：$problem";
    foreach (array_merge(...array_values(LANG_SETTINGS)) as $key => $name) {
        $text('网站设置', $name, array_combine($langs, array_map(fn ($l) => $site['settings']["$key.$l"] ?? null, $langs)), in_array($key, OPTIONAL_TEXTS, true));
    }
    return $errs;
}

/**
 * Why a value does not fit its field, '' when it does. An empty value always fits: whether it must be filled in is
 * the field's "required". The admin checks every value before it is saved, the build checks them again (a value can
 * come from a restored backup, or from before the field got its type).
 */
function field_problem(array $f, string $value): string
{
    if ($value === '') return '';
    return match ($f['type']) {
        'text' => mb_strlen($value) > FIELD_TEXT_MAX ? '最多 ' . FIELD_TEXT_MAX . ' 个字' : '',
        'number' => preg_match('/^-?\d+(\.\d+)?\z/', $value) ? '' : '要填数字，例如 12 或 3.5',
        'date' => preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', $value, $d) && checkdate((int) $d[2], (int) $d[3], (int) $d[1]) ? '' : '要填日期，例如 2026-12-01',
        'url' => preg_match(SAFE_URL, $value) ? '' : '只能填 http:// 或 https:// 开头的网址、mailto: 邮箱、tel: 电话，或者 / 开头的站内地址',
        'select' => in_array($value, $f['choices'] ?? [], true) ? '' : '要从选项里选一个',
        'switch' => $value === '1' ? '' : '只能是开或关',
        default => '',
    };
}

/** The settings the pages need, as [setting key => problem]; the 站点信息 and 公司信息 pages show each next to its field. */
function check_settings(array $s): array
{
    $errs = [];
    $get = fn (string $key) => (string) ($s[$key] ?? '');
    // The admin's own name (migration 008 adds it): shown at its top left, where a long one is cut off.
    if (isset($s['siteName']) && js_trim($get('siteName')) === '') $errs['siteName'] = '网站名称没有填写';
    elseif (mb_strlen($get('siteName')) > 20) $errs['siteName'] = '网站名称最多 20 个字';
    if (!preg_match('#^https?://[^/\s]+/?$#', $get('siteUrl'))) $errs['siteUrl'] = '正式网址要填网站的地址，例如 https://www.your-domain.com';
    if (js_trim($get('email')) === '') $errs['email'] = '联系邮箱 没有填写';
    if (!isset($errs['email']) && !filter_var($get('email'), FILTER_VALIDATE_EMAIL)) $errs['email'] = '联系邮箱的格式不对';
    // Part of the form's address on formsubmit.co: an e-mail address or FormSubmit's random code, nothing that changes the URL.
    if ($get('formsubmitId') !== '' && !preg_match('/^[\w.+@-]+$/', $get('formsubmitId'))) $errs['formsubmitId'] = 'FormSubmit 只能填邮箱或 FormSubmit 给的随机代码';

    // Checked when filled in. The analytics codes go into a script, so nothing but the code itself can get there.
    $phone = ['/^\+?[\d\s()-]{4,30}\z/', '只能填号码：数字，可以带 +、空格、括号和 -'];
    $formats = ['whatsapp' => $phone, 'company.phone' => $phone, 'company.mobile' => $phone, 'company.fax' => $phone,
        'company.qq' => ['/^[1-9]\d{4,11}\z/', 'QQ 号是 5 到 12 位数字'],
        'analytics.ga4' => ['/^G-[A-Z0-9]{4,20}\z/', '要填 GA4 的衡量 ID，样子是 G-XXXXXXXXXX'],
        'analytics.baidu' => ['/^[0-9a-f]{32}\z/', '要填百度统计代码里 hm.js? 后面那 32 位数字和字母'],
        'formUrl' => [FORM_URL, '表单的接收地址填 /form.php，或者 http:// 或 https:// 开头的网址，例如 http://后台的域名/form.php']];
    // A 搜索引擎验证 code goes into an attribute of every page: letters, digits, - _ and . only (Google, Bing and Baidu use no more).
    foreach (VERIFY as $key => $_) $formats[$key] = ['/^[\w.-]{4,100}\z/', '验证代码只能有字母、数字和 - _ . ，可以把搜索引擎给的整个 <meta> 标记粘贴进来'];
    foreach ($formats as $key => [$pattern, $problem]) {
        if (!isset($errs[$key]) && $get($key) !== '' && !preg_match($pattern, $get($key))) $errs[$key] = $problem;
    }
    foreach ($s as $key => $value) {
        $key = (string) $key;
        $value = (string) $value;
        // facebook without social. (a backup from elsewhere) is what {site:facebook} shows when it is there: the same rule
        if ((str_starts_with($key, 'social.') || isset(SOCIAL[$key])) && $value !== '' && !str_starts_with($value, 'https://')) $errs[$key] = '社媒链接 ' . site_tag($key) . ' 要以 https:// 开头';
        // Free texts on every page: short enough for the footer and the head of the page.
        $max = match (true) {
            in_array($key, ['icp', 'company.person', 'company.postcode', 'company.license'], true) => 50,
            str_starts_with($key, 'keywords.') => 200,
            str_starts_with($key, 'company.other.'), str_starts_with($key, 'closed.') => 500,
            default => 0,
        };
        if ($max && mb_strlen($value) > $max) $errs[$key] = "最多 $max 个字，现在 " . mb_strlen($value) . ' 个';
    }
    return $errs;
}
