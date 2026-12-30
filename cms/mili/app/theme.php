<?php
// 模板: the themes in template/, the one the site is built with (the setting "theme"), and the starter a theme may bring
// in its theme.json: the languages, settings, models, sections and sample content its templates need, imported into a
// site that lacks them (doc/CMS建设方案.md §20). Used by the build and by the admin's 模板 page (admin/themes.php).
declare(strict_types=1);

// What every theme must have: the home page, the three generic pages every section can fall back on, and the icon the
// build copies to the site's root.
const THEME_FILES = ['pages/home.twig', 'pages/list.twig', 'pages/item.twig', 'pages/page.twig', 'assets/img/favicon.ico'];
const STARTER_PARTS = ['languages', 'settings', 'models', 'columns', 'entries', 'slides', 'forms'];

/** Whether the theme folder $dir has the page template $name (pages/$name.twig). */
function theme_has(string $dir, string $name): bool
{
    return preg_match('/^[a-z0-9_-]+\z/', $name) === 1 && is_file("$dir/pages/$name.twig");
}

/**
 * The folder of template/ the site is built with: the setting "theme" while it names a theme, else DEFAULT_THEME, else
 * the first theme there is. No theme is part of the system: deleting any of them leaves the site a theme to build with.
 */
function theme_name(array $settings, string $templateDir): string
{
    foreach ([(string) ($settings['theme'] ?? ''), DEFAULT_THEME] as $name) {
        if (preg_match('/^[a-z0-9_-]+$/', $name) && is_file("$templateDir/$name/theme.json")) return $name;
    }
    return array_key_first(theme_list($templateDir)) ?? DEFAULT_THEME;
}

/** The content of theme.json of the theme folder $dir; [] when it is no JSON object. */
function theme_json(string $dir): array
{
    $json = json_decode((string) @file_get_contents("$dir/theme.json"), true);
    return is_array($json) && !array_is_list($json) ? $json : [];
}

/** A text of theme.json, as a string or by the language of the admin ({"zh": "…", "en": "…"}), in $lang. */
function theme_text(mixed $v, string $lang = 'zh'): string
{
    if (is_array($v)) $v = $v[$lang] ?? $v['zh'] ?? $v['en'] ?? reset($v);
    return is_string($v) ? trim($v) : '';
}

/**
 * What the templates of a theme are called (theme.json 'pages'), for the lists they are chosen from: {"list": {file: name},
 * "item": {…}, "single": {…}}, by what each is for. Returns [kind => [file => name]].
 */
function theme_page_kinds(array $json, string $lang = 'zh'): array
{
    $own = is_array($json['pages'] ?? null) ? $json['pages'] : [];
    $out = ['list' => ['list' => '', 'newslist' => ''], 'item' => ['item' => '', 'news' => ''], 'single' => ['page' => '']];
    foreach ($out as $kind => $_) foreach (is_array($own[$kind] ?? null) ? $own[$kind] : [] as $file => $name) $out[$kind][(string) $file] = theme_text($name, $lang);
    return $out;
}

/** What theme.json of the theme folder $dir says: [name, version, description, starter (array or null), problems (list)]. */
function theme_info(string $dir): array
{
    $problems = [];
    $json = json_decode((string) @file_get_contents("$dir/theme.json"), true);
    if (!is_array($json) || array_is_list($json)) {
        $problems[] = 'theme.json 要写成一个 JSON 对象，例如 {"name": "名称"}';
        $json = [];
    }
    $name = $json['name'] ?? '';
    if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 40) {
        $problems[] = 'theme.json 的 name 要填 1 到 40 个字';
        $name = basename($dir);
    }
    foreach (['version', 'description'] as $k) {
        if (isset($json[$k]) && !is_string($json[$k])) $problems[] = "theme.json 里的 $k 要写成文字";
    }
    $starter = $json['starter'] ?? null;
    if ($starter !== null && (!is_array($starter) || array_is_list($starter))) $problems[] = 'theme.json 的 starter 要写成一个 JSON 对象';
    if (isset($json['pages']) && (!is_array($json['pages']) || array_diff_key($json['pages'], ['list' => 1, 'item' => 1, 'single' => 1]))) $problems[] = 'theme.json 的 pages 要写成 {"list": {"文件名": "名称"}, "item": {…}, "single": {…}}';
    foreach (THEME_FILES as $f) if (!is_file("$dir/$f") || is_link("$dir/$f")) $problems[] = "缺少 $f";
    return ['name' => $name, 'version' => is_string($json['version'] ?? null) ? $json['version'] : '', 'description' => is_string($json['description'] ?? null) ? $json['description'] : '',
        'starter' => is_array($starter) && !array_is_list($starter) ? $starter : null, 'problems' => $problems];
}

/** The themes of $templateDir: [folder => theme_info()] for every folder that holds a theme.json. */
function theme_list(string $templateDir): array
{
    $out = [];
    foreach (glob("$templateDir/*", GLOB_ONLYDIR) ?: [] as $dir) {
        if (preg_match('/^[a-z0-9_-]+$/', basename($dir)) && is_file("$dir/theme.json")) $out[basename($dir)] = theme_info($dir);
    }
    ksort($out);
    return $out;
}

/**
 * Builds the site with the theme $name into a scratch folder, to see whether it works before the site changes over.
 * Returns the warnings of that build, or throws the reason it fails.
 */
function theme_trial(PDO $db, array $paths, string $name): array
{
    $tmp = $paths['staging'] . '-trial-' . bin2hex(random_bytes(4));
    try {
        return build_site($db, ['theme' => $name, 'out' => "$tmp/out", 'staging' => "$tmp/stage", 'manifest' => "$tmp/files.json", 'backups' => ''] + $paths)['warnings'];
    } finally {
        remove_tree($tmp);
    }
}

/**
 * Puts the starter of a theme into the site: what the site lacks. What the site has is never changed; only a name, a
 * text or a label it has left empty is filled in, and the page templates of a model that has no entries yet are those
 * the starter names (starter_model_templates). Afterwards the site is checked as a build checks it. The caller runs it
 * in a transaction (Admin::change) and keeps nothing when it throws. Returns what was made, one line each; throws
 * UserError (the message says what to change in theme.json or why the site would not build). $starter has the parts
 * STARTER_PARTS: the manual's part theme.json shows each. Pictures (the values of
 * image fields, a column's cover) are files of the theme folder $themeDir, saved into the photos of $mediaDir as an
 * upload is; they are deleted again when the import fails, or $then, which runs at its end, does.
 */
function starter_import(PDO $db, array $starter, string $now, string $themeDir = '', string $mediaDir = '', ?Closure $then = null): array
{
    $unknown = array_diff(array_keys($starter), STARTER_PARTS);
    if ($unknown) throw new UserError('starter 里没有这些部分：' . implode('、', $unknown) . '。可以写 ' . implode('、', STARTER_PARTS));
    $made = [];
    $images = new StarterImages($themeDir, $mediaDir, $now);
    try {
        starter_languages($db, (array) ($starter['languages'] ?? []), $made);
        starter_settings($db, (array) ($starter['settings'] ?? []), $made);
        starter_models($db, (array) ($starter['models'] ?? []), $made);
        starter_columns($db, (array) ($starter['columns'] ?? []), null, $now, $made, 'columns', $images);
        starter_entries($db, (array) ($starter['entries'] ?? []), $now, $made, $images);
        starter_slides($db, (array) ($starter['slides'] ?? []), $made, $images);
        starter_forms($db, (array) ($starter['forms'] ?? []), $made);
        $problems = check_site(load_site($db));
        if ($problems) throw new UserError("导入后网站还不能生成，什么都没有保存：\n" . implode("\n", array_slice($problems, 0, 12)));
        if ($then) $then();
    } catch (Throwable $e) {
        $images->forget();
        throw $e;
    }
    return $made;
}

/**
 * 轮播图片: group code => list of {image, link, title, subtitle}, the image a picture of the theme folder, the texts
 * by language. A slideshow the site has pictures in already stays as the owner made it.
 */
function starter_slides(PDO $db, array $groups, array &$made, StarterImages $images): void
{
    foreach ($groups as $grp => $slides) {
        $where = "slides.$grp";
        if (!preg_match('/^[a-z][a-z0-9_-]{0,29}\z/', (string) $grp)) throw new UserError("starter：slides 的代号 $grp 只能用小写字母、数字、_ 和 -，字母开头");
        if (!is_array($slides) || !array_is_list($slides)) throw new UserError("starter：{$where}要写成列表，例如 [{\"image\": \"assets/img/1.jpg\"}]");
        if ($db->query('SELECT 1 FROM slides WHERE grp = ' . $db->quote((string) $grp))->fetchColumn()) continue;
        foreach ($slides as $i => $sl) {
            $at = "{$where}[$i]";
            if (!is_array($sl)) throw new UserError("starter：{$at}要写成 {\"image\": \"assets/img/1.jpg\"}");
            $link = trim((string) ($sl['link'] ?? ''));
            if ($link !== '' && !preg_match(SAFE_URL, $link)) throw new UserError("starter：{$at}.link 只能写 http:// 或 https:// 开头的网址、mailto: 邮箱、tel: 电话，或者 / 开头的站内地址");
            $db->prepare('INSERT INTO slides (grp, media_id, link, sort) VALUES (?, ?, ?, ?)')->execute([$grp, $images->id($db, $sl['image'] ?? null, "$at.image"), $link, $i]);
            $id = (int) $db->lastInsertId();
            $title = starter_langs($sl['title'] ?? null, "$at.title", false);
            $sub = starter_langs($sl['subtitle'] ?? null, "$at.subtitle", false);
            foreach (array_unique([...array_keys($title), ...array_keys($sub)]) as $l) {
                $db->prepare('INSERT INTO slide_i18n (slide_id, lang, title, subtitle) VALUES (?, ?, ?, ?)')
                    ->execute([$id, $l, mb_substr(trim($title[$l] ?? ''), 0, 200), mb_substr(trim($sub[$l] ?? ''), 0, 200)]);
            }
        }
        if ($slides) $made[] = "新增轮播 {$grp}（" . count($slides) . ' 张图片）';
    }
}

/**
 * 自定义表单: code => {name, fields}, each field {key, type, required, label by language}, in order. A form the site has
 * already stays as the owner made it.
 */
function starter_forms(PDO $db, array $forms, array &$made): void
{
    foreach ($forms as $code => $f) {
        $where = "forms.$code";
        if (!preg_match(EXT_CODE, (string) $code)) throw new UserError("starter：forms 的代号 $code 只能用小写字母、数字、_ 和 -，字母开头");
        if ($db->query('SELECT 1 FROM forms WHERE code = ' . $db->quote((string) $code))->fetchColumn()) continue;
        $fields = is_array($f) ? $f['fields'] ?? null : null;
        if (!is_array($fields) || !array_is_list($fields) || !$fields) throw new UserError("starter：{$where}要写成 {\"name\": \"…\", \"fields\": [{\"key\": \"email\", \"type\": \"email\", \"label\": {\"en\": \"…\"}}]}");
        $db->prepare('INSERT INTO forms (code, name) VALUES (?, ?)')->execute([$code, starter_text($f['name'] ?? null, "$where.name", 40)]);
        $form = (int) $db->lastInsertId();
        $seen = [];
        foreach ($fields as $i => $field) {
            $at = "{$where}.fields[$i]";
            $key = is_array($field) ? (string) ($field['key'] ?? '') : '';
            if (!preg_match(FORM_FIELD_KEY, $key) || isset($seen[$key])) throw new UserError("starter：{$at}的 key 以小写字母开头，只能用小写字母、数字和 _，不能重复");
            $seen[$key] = true;
            $type = $field['type'] ?? 'text';
            if (!is_string($type) || !isset(FORM_FIELD_TYPES[$type])) throw new UserError("starter：{$at}的 type 要写 " . implode('、', array_keys(FORM_FIELD_TYPES)) . ' 之一');
            $db->prepare('INSERT INTO form_fields (form_id, key, type, required, sort) VALUES (?, ?, ?, ?, ?)')->execute([$form, $key, $type, (int) (($field['required'] ?? false) === true), $i]);
            $id = (int) $db->lastInsertId();
            foreach (starter_langs($field['label'] ?? null, "$at.label") as $l => $label) {
                if (!$db->query('SELECT 1 FROM languages WHERE code = ' . $db->quote($l))->fetchColumn()) continue; // a language the site does not have
                $db->prepare('INSERT INTO form_field_i18n (field_id, lang, label) VALUES (?, ?, ?)')->execute([$id, $l, starter_text($label, "$at.label.$l", 60)]);
            }
        }
        $made[] = "新增表单 {$code}（" . count($fields) . ' 个字段）';
    }
}

/** The pictures of a starter: files of the theme, each saved once into the site's photos (images.php), as uploads are. */
final class StarterImages
{
    /** theme path => media id */
    private array $saved = [];
    /** the files saved in the media folder, to delete when the import fails */
    private array $files = [];

    public function __construct(private readonly string $theme, private readonly string $media, private readonly string $now) {}

    /** The media id of the picture at $path in the theme folder (assets/img/photo.jpg), saved on first use. */
    public function id(PDO $db, mixed $path, string $where): int
    {
        if (!is_string($path) || !preg_match('#^(?![/\\\\])(?!.*(^|[/\\\\])\.\.([/\\\\]|$))[^:*?"<>|\x00-\x1f]+\.(?i:jpe?g|png|webp)$#', $path)) {
            throw new UserError("starter：{$where}要写主题文件夹里的 JPG、PNG 或 WebP 图片，例如 assets/img/photo.jpg");
        }
        if (isset($this->saved[$path])) return $this->saved[$path];
        $file = "{$this->theme}/$path";
        if ($this->theme === '' || $this->media === '' || !is_file($file)) throw new UserError("starter：{$where}的图片 $path 在模板文件夹里没有");
        $img = save_image(['name' => basename($path), 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => filesize($file)], $this->media, pathinfo($path, PATHINFO_FILENAME));
        $this->files[] = $img['file'];
        $db->prepare('INSERT INTO media (file, width, height, size, sha256, created_at) VALUES (?, ?, ?, ?, ?, ?)')->execute([$img['file'], $img['width'], $img['height'], $img['size'], $img['sha256'], $this->now]);
        return $this->saved[$path] = (int) $db->lastInsertId();
    }

    public function forget(): void
    {
        foreach ($this->files as $f) @unlink("{$this->media}/$f");
        $this->files = [];
    }
}

/** A starter value that must be a text of 1 to $max characters. */
function starter_text(mixed $v, string $where, int $max = 100, bool $empty = false): string
{
    if (!is_string($v) || (!$empty && trim($v) === '') || mb_strlen($v) > $max) throw new UserError("starter：{$where}要写成 1 到 $max 个字的文字");
    return $v;
}

/** A starter object of texts by language code, such as {"en": "News", "zh": "新闻"}. */
function starter_langs(mixed $v, string $where, bool $required = true): array
{
    if ($v === null && !$required) return [];
    if (!is_array($v) || array_is_list($v) || ($required && !$v)) throw new UserError("starter：{$where}要按语言写，例如 {\"en\": \"…\", \"zh\": \"…\"}");
    foreach ($v as $l => $text) {
        if (!preg_match(LANG_CODE, (string) $l) || !is_string($text)) throw new UserError("starter：{$where}的每一项要写成 \"语言代号\": \"文字\"");
    }
    return $v;
}

/** The page templates and the list settings a starter model or section names: file names of pages/, without .twig; per_page, list_order. */
function starter_template_names(array $item, string $where): void
{
    if (isset($item['per_page']) && (!is_int($item['per_page']) || $item['per_page'] < 0 || $item['per_page'] > PER_PAGE_MAX)) throw new UserError("starter：{$where}.per_page 要写 1 到 " . PER_PAGE_MAX . ' 的数字');
    if (($item['list_order'] ?? '') !== '' && (!is_string($item['list_order']) || !isset(LIST_ORDERS[$item['list_order']]))) throw new UserError("starter：{$where}.list_order 要写 " . implode('、', array_keys(LIST_ORDERS)) . ' 之一');
    if (isset($item['link']) && (!is_string($item['link']) || jump_problem($item['link']) !== '')) throw new UserError("starter：{$where}.link 不对：" . jump_problem((string) (is_string($item['link']) ? $item['link'] : '?')));
    foreach (['list_template', 'item_template'] as $k) {
        if (isset($item[$k]) && (!is_string($item[$k]) || !preg_match('/^[a-z0-9_-]*$/', $item[$k]))) throw new UserError("starter：{$where}.$k 要写成 pages/ 里的文件名，不带 .twig");
    }
}

/**
 * A model the site has keeps the page templates it chose: they are the pages of the theme the site was made with, and
 * changing them would stop that theme from building. Only a model that has no entries yet takes the templates the
 * starter names; a new site starts with a product model that chose pages no shipped theme may have (render_pages
 * falls back to the generic ones).
 */
function starter_model_templates(PDO $db, int $id, array $starter, array &$made): void
{
    if ($db->query("SELECT 1 FROM entries e JOIN columns c ON c.id = e.column_id WHERE c.model_id = $id")->fetchColumn()) return;
    foreach (['list_template' => '列表页模板', 'item_template' => '内容页模板'] as $k => $label) {
        $want = (string) ($starter[$k] ?? '');
        if ($want === '' || $want === (string) $db->query("SELECT $k FROM models WHERE id = $id")->fetchColumn()) continue;
        $db->prepare("UPDATE models SET $k = ? WHERE id = ?")->execute([$want, $id]);
        $made[] = "内容模型「{$starter['key']}」{$label}换成 $want";
    }
}

function starter_languages(PDO $db, array $list, array &$made): void
{
    $hasDefault = (bool) $db->query('SELECT 1 FROM languages WHERE is_default = 1')->fetchColumn();
    // A site without a default language gets the one marked "default": true, else the first language made.
    $marked = null;
    foreach ($list as $l) if (is_array($l) && ($l['default'] ?? false) === true) $marked ??= $l['code'] ?? null;
    foreach ($list as $i => $l) {
        $where = "languages[$i]";
        if (!is_array($l) || !preg_match(LANG_CODE, (string) ($l['code'] ?? ''))) throw new UserError("starter：{$where}的 code 要用小写字母，例如 en、zh、pt-br");
        if ($db->query('SELECT 1 FROM languages WHERE code = ' . $db->quote($l['code']))->fetchColumn()) continue;
        $row = [$l['code']];
        foreach (['name', 'short'] as $k) $row[] = starter_text($l[$k] ?? null, "$where.$k", 30);
        foreach (['hreflang', 'html_lang'] as $k) {
            if (!is_string($l[$k] ?? null) || !preg_match('/^[a-zA-Z]{2,3}(-[a-zA-Z0-9]{2,8})*$/', $l[$k])) throw new UserError("starter：{$where}的 $k 格式例如 en、zh-Hans、pt-BR");
            $row[] = $l[$k];
        }
        if (!is_string($l['og_locale'] ?? null) || !preg_match('/^[a-z]{2,3}_[A-Z]{2}$/', $l['og_locale'])) throw new UserError("starter：{$where}的 og_locale 格式例如 en_US、zh_CN");
        $row[] = $l['og_locale'];
        $default = !$hasDefault && ($marked === null || $marked === $l['code']) ? 1 : 0;
        $hasDefault = $hasDefault || $default === 1;
        $db->prepare('INSERT INTO languages (code, name, short, hreflang, html_lang, og_locale, sort, enabled, is_default) VALUES (?, ?, ?, ?, ?, ?, (SELECT coalesce(max(sort), -1) + 1 FROM languages), 1, ?)')
            ->execute([...$row, $default]);
        $made[] = "新建语言 {$l['code']}" . ($default ? '（默认语言）' : '');
    }
}

function starter_settings(PDO $db, array $map, array &$made): void
{
    $has = $db->prepare("SELECT 1 FROM settings WHERE key = ? AND value <> ''");
    foreach ($map as $key => $value) {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9._-]{0,60}$/', (string) $key) || !is_string($value)) throw new UserError("starter：settings 里的 \"$key\" 要写成 \"设置代号\": \"文字\"");
        $has->execute([$key]);
        if ($has->fetchColumn()) continue;
        db_put($db, 'settings', ['key' => $key], ['value' => $value]);
        $made[] = "新增设置 $key";
    }
}

function starter_models(PDO $db, array $models, array &$made): void
{
    $languages = $db->query('SELECT code FROM languages')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($models as $i => $m) {
        $where = "models[$i]";
        if (!is_array($m) || !preg_match(FIELD_KEY, (string) ($m['key'] ?? ''))) throw new UserError("starter：{$where}的 key 以小写字母开头，只能用小写字母、数字和 _，例如 news");
        $kind = $m['kind'] ?? 'list';
        if (!isset(MODEL_KINDS[$kind])) throw new UserError("starter：{$where}的 kind 要写 list 或 single");
        starter_template_names($m, $where);
        $id = $db->query('SELECT id FROM models WHERE key = ' . $db->quote($m['key']))->fetchColumn();
        if ($id) starter_model_templates($db, (int) $id, $m, $made);
        else {
            $name = starter_text($m['name'] ?? null, "$where.name", 20);
            if ($db->query('SELECT 1 FROM models WHERE name = ' . $db->quote($name))->fetchColumn()) throw new UserError("starter：已经有叫「{$name}」的模型了，请换一个 name");
            $list = $m['list_template'] ?? ($kind === 'single' ? 'page' : 'list');
            $item = $kind === 'single' ? '' : ($m['item_template'] ?? 'item');
            $db->prepare('INSERT INTO models (key, name, kind, list_template, item_template, per_page, list_order, sort) VALUES (?, ?, ?, ?, ?, ?, ?, (SELECT coalesce(max(sort), -1) + 1 FROM models))')->execute([$m['key'], $name, $kind, $list, $item, ...($kind === 'single' ? [0, ''] : [$m['per_page'] ?? 0, $m['list_order'] ?? ''])]);
            $id = (int) $db->lastInsertId();
            $db->prepare("INSERT INTO model_fields (model_id, key, name, type, lang_mode, required, sort) VALUES (?, 'title', '标题', 'text', 'each', 1, -1)")->execute([$id]);
            $made[] = "新建模型 {$m['key']}";
        }
        foreach ((array) ($m['fields'] ?? []) as $j => $f) {
            $at = "{$where}.fields[$j]";
            if (!is_array($f) || !preg_match(FIELD_KEY, (string) ($f['key'] ?? '')) || in_array($f['key'], FIELD_KEY_TAKEN, true)) throw new UserError("starter：{$at}的 key 以小写字母开头，只能用小写字母、数字和 _，不能是 " . implode('、', FIELD_KEY_TAKEN));
            if ($db->query("SELECT 1 FROM model_fields WHERE model_id = $id AND key = " . $db->quote($f['key']))->fetchColumn()) continue;
            $type = $f['type'] ?? '';
            if (!isset(FIELD_TYPES[$type])) throw new UserError("starter：{$at}的 type 要写 " . implode('、', array_keys(FIELD_TYPES)) . ' 之一');
            $mode = in_array($type, SHARED_TYPES, true) ? 'shared' : ($type === 'richtext' ? 'each' : ($f['lang_mode'] ?? 'each'));
            if (!isset(LANG_MODES[$mode])) throw new UserError("starter：{$at}的 lang_mode 要写 each、shared 或 either");
            $grp = $f['grp'] ?? '';
            if (!is_string($grp) || ($grp !== '' && !preg_match(FIELD_KEY, $grp))) throw new UserError("starter：{$at}的 grp 规则和 key 一样，例如 specs");
            $choices = array_values(array_filter(array_map('strval', (array) ($f['choices'] ?? [])), fn ($c) => $c !== ''));
            if ($type === 'select' && !$choices) throw new UserError("starter：{$at}是单选，choices 里要写出选项");
            $db->prepare('INSERT INTO model_fields (model_id, key, name, type, lang_mode, required, grp, help, options, sort) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, (SELECT coalesce(max(sort), -1) + 1 FROM model_fields WHERE model_id = ?))')
                ->execute([$id, $f['key'], starter_text($f['name'] ?? null, "$at.name", 20), $type, $mode, (int) (($f['required'] ?? false) === true), $grp,
                    starter_text($f['help'] ?? '', "$at.help", 200, true), $type === 'select' ? json_encode(['choices' => $choices], JSON_UNESCAPED_UNICODE) : '{}', $id]);
            $fid = (int) $db->lastInsertId();
            $label = starter_langs($f['label'] ?? null, "$at.label", false);
            foreach ($languages as $l) $db->prepare('INSERT INTO field_i18n (field_id, lang, label) VALUES (?, ?, ?)')->execute([$fid, $l, $label[$l] ?? '']);
            $made[] = "新增字段 {$m['key']}.{$f['key']}";
        }
    }
}

/** $images: the pictures of the theme, for a column's cover; without it a cover is refused (栏目 › 导入 has none). */
function starter_columns(PDO $db, array $columns, ?int $parent, string $now, array &$made, string $path = 'columns', ?StarterImages $images = null): void
{
    $languages = $db->query('SELECT code FROM languages')->fetchAll(PDO::FETCH_COLUMN);
    $listed = [];
    $madeHere = false;
    $had = $db->prepare('SELECT count(*) FROM columns WHERE parent_id IS ?');
    $had->execute([$parent]);
    $menu = (int) $had->fetchColumn(); // the sections already there
    foreach ($columns as $i => $c) {
        $where = "{$path}[$i]";
        if (!is_array($c) || !preg_match(SLUG, (string) ($c['slug'] ?? ''))) throw new UserError("starter：{$where}的 slug 只能用小写字母、数字和 -，例如 news");
        $slug = $c['slug'];
        if (!$parent && in_array($slug, [...RESERVED_SLUGS, ...$languages], true)) throw new UserError("starter：顶级栏目不能用 {$slug}：它是语言或网站文件夹的地址");
        $names = starter_langs($c['name'] ?? null, "$where.name");
        $intro = starter_langs($c['intro'] ?? null, "$where.intro", false);
        starter_template_names($c, $where);
        $id = $db->query('SELECT id FROM columns WHERE slug = ' . $db->quote($slug))->fetchColumn();
        $old = (bool) $id;
        if (!$id) {
            $model = $db->query('SELECT id, kind FROM models WHERE key = ' . $db->quote((string) ($c['model'] ?? '')))->fetch();
            if (!$model) throw new UserError("starter：{$where}的 model 要写 models 里或网站里已有的模型代号");
            if ($db->query('SELECT 1 FROM entries WHERE slug = ' . $db->quote($slug))->fetchColumn()) throw new UserError("starter：网址名 $slug 已经被内容用了");
            $isPage = ($c['is_page'] ?? true) === true ? 1 : 0;
            $db->prepare('INSERT INTO columns (parent_id, model_id, slug, is_page, in_nav, list_template, item_template, per_page, list_order, link, link_new, sort) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, (SELECT coalesce(max(sort), -1) + 1 FROM columns WHERE parent_id IS ?))')
                ->execute([$parent, $model['id'], $slug, $isPage, (int) (($c['in_nav'] ?? true) === true), $isPage ? ($c['list_template'] ?? '') : '', $model['kind'] === 'single' ? '' : ($c['item_template'] ?? ''),
                    ...($model['kind'] === 'single' ? [0, ''] : [$c['per_page'] ?? 0, $c['list_order'] ?? '']), $link = jump_input($c['link'] ?? ''), (int) ($link !== '' && ($c['link_new'] ?? false) === true), $parent]);
            $id = (int) $db->lastInsertId();
            $made[] = "新建栏目 $slug";
            $madeHere = true;
            if ($model['kind'] === 'single') starter_single_page($db, $id, $slug, (int) $model['id'], $names, $now);
        }
        // A name or an intro the site has left empty; what it has stays.
        $has = $db->prepare('SELECT name, intro FROM column_i18n WHERE column_id = ? AND lang = ?');
        $filled = 0;
        foreach ($languages as $l) {
            $has->execute([$id, $l]);
            $was = $has->fetch(PDO::FETCH_ASSOC);
            $has->closeCursor();
            $texts = $was ?: ['name' => '', 'intro' => ''];
            if ($texts['name'] === '') $texts['name'] = $names[$l] ?? '';
            if ($texts['intro'] === '') $texts['intro'] = $intro[$l] ?? '';
            if ($texts === $was) continue;
            db_put($db, 'column_i18n', ['column_id' => $id, 'lang' => $l], $texts);
            $filled++;
        }
        if ($old && $filled) $made[] = "补全栏目 $slug 的名称或简介";
        // A cover the column has not got yet.
        if (isset($c['cover']) && !$db->query("SELECT cover_media_id FROM columns WHERE id = $id")->fetchColumn()) {
            if (!$images) throw new UserError("starter：{$where}.cover 不能在这里导入，封面要在后台上传");
            $db->prepare('UPDATE columns SET cover_media_id = ? WHERE id = ?')->execute([$images->id($db, $c['cover'], "$where.cover"), $id]);
        }
        starter_columns($db, (array) ($c['children'] ?? []), (int) $id, $now, $made, "{$where}.children", $images);
        $listed[] = (int) $id;
    }
    // On a new site the sections come in the order of the starter: the products column every site has, among the new ones.
    // A site with a menu of its own keeps its order, and the new ones come after it.
    if ($madeHere && count($listed) > 1 && $menu < 2) {
        $others = $db->prepare('SELECT id FROM columns WHERE parent_id IS ? AND id NOT IN (' . implode(',', $listed) . ') ORDER BY sort, id');
        $others->execute([$parent]);
        $sort = $db->prepare('UPDATE columns SET sort = ? WHERE id = ?');
        foreach ([...$listed, ...$others->fetchAll(PDO::FETCH_COLUMN)] as $k => $id) $sort->execute([$k, $id]);
    }
}

/** The content of a single page: one entry at the column's address, titled with the column's names (as the admin makes it). */
function starter_single_page(PDO $db, int $column, string $slug, int $model, array $names, string $now): void
{
    $db->prepare("INSERT INTO entries (column_id, slug, status, created_at, updated_at) VALUES (?, ?, 'published', ?, ?)")->execute([$column, $slug, $now, $now]);
    $entry = (int) $db->lastInsertId();
    $title = $db->query("SELECT id FROM model_fields WHERE model_id = $model AND key = 'title'")->fetchColumn();
    foreach ($names as $l => $name) {
        if ($title && $name !== '' && $db->query('SELECT 1 FROM languages WHERE code = ' . $db->quote($l))->fetchColumn()) {
            $db->prepare('INSERT INTO entry_values (entry_id, field_id, lang, value) VALUES (?, ?, ?, ?)')->execute([$entry, $title, $l, $name]);
        }
    }
}

/** $images: the pictures of the theme, for the values of image fields (a path, or a list of paths for images). */
function starter_entries(PDO $db, array $entries, string $now, array &$made, ?StarterImages $images = null): void
{
    foreach ($entries as $i => $e) {
        $where = "entries[$i]";
        $col = is_array($e) ? $db->query('SELECT c.id, c.slug, m.id AS model, m.kind FROM columns c JOIN models m ON m.id = c.model_id WHERE c.slug = ' . $db->quote((string) ($e['column'] ?? '')))->fetch() : false;
        if (!$col) throw new UserError("starter：{$where}的 column 要写网站里已有的栏目网址名");
        if ($col['kind'] === 'single') {
            // A single page has one entry, at the address of its column.
            $entry = (int) $db->query("SELECT id FROM entries WHERE column_id = {$col['id']}")->fetchColumn();
            if (!$entry) throw new UserError("starter：栏目 {$col['slug']} 是单页，要先有它的内容");
        } else {
            $slug = (string) ($e['slug'] ?? '');
            if (!preg_match(SLUG, $slug)) throw new UserError("starter：{$where}的 slug 只能用小写字母、数字和 -");
            if ($db->query('SELECT 1 FROM entries WHERE slug = ' . $db->quote($slug))->fetchColumn()) continue; // made before: leave it as the owner has it
            if ($db->query('SELECT 1 FROM columns WHERE slug = ' . $db->quote($slug))->fetchColumn()) throw new UserError("starter：网址名 $slug 已经被栏目用了");
            $status = $e['status'] ?? 'published';
            if (!in_array($status, ['draft', 'published'], true)) throw new UserError("starter：{$where}的 status 要写 draft 或 published");
            $date = (string) ($e['date'] ?? '');
            $db->prepare('INSERT INTO entries (column_id, slug, status, date, sort, created_at, updated_at) VALUES (?, ?, ?, ?, (SELECT coalesce(max(sort), -1) + 1 FROM entries WHERE column_id = ?), ?, ?)')
                ->execute([$col['id'], $slug, $status, $date, $col['id'], $now, $now]);
            $entry = (int) $db->lastInsertId();
            $made[] = "新增内容 $slug";
        }
        foreach ((array) ($e['values'] ?? []) as $key => $value) {
            $f = $db->query("SELECT id, type, lang_mode FROM model_fields WHERE model_id = {$col['model']} AND key = " . $db->quote((string) $key))->fetch();
            if (!$f) throw new UserError("starter：{$where}的 values 里 \"$key\" 不是这个模型的字段");
            if ($f['type'] === 'image' || $f['type'] === 'images') {
                if (!$images) throw new UserError("starter：{$where}的 values 里 \"$key\" 是图片，不能在这里导入，要在后台上传");
                // The pictures of an entry that has none in this field yet: a path, or a list of paths for images.
                if ($db->query("SELECT 1 FROM entry_media WHERE entry_id = $entry AND field_id = {$f['id']}")->fetchColumn()) continue;
                $paths = $f['type'] === 'image' ? [$value] : (is_array($value) && array_is_list($value) ? $value : throw new UserError("starter：{$where}.values.$key 是多张图片，要写成列表，例如 [\"assets/img/1.jpg\"]"));
                $add = $db->prepare('INSERT OR IGNORE INTO entry_media (entry_id, field_id, media_id, sort) VALUES (?, ?, ?, ?)');
                foreach ($paths as $n => $path) $add->execute([$entry, $f['id'], $images->id($db, $path, "$where.values.$key"), $n]);
                continue;
            }
            $rows = is_array($value) && !array_is_list($value) ? starter_langs($value, "$where.values.$key") : ['' => starter_text($value, "$where.values.$key", 100000)];
            if (isset($rows['']) && $f['lang_mode'] === 'each') throw new UserError("starter：{$where}.values.$key 每种语言分别填写，要写成 {\"en\": \"…\", \"zh\": \"…\"}");
            foreach ($rows as $l => $text) {
                $text = $f['type'] === 'richtext' ? purify_details($text, $db) : trim($text);
                if ($text === '') continue;
                $db->prepare('INSERT OR IGNORE INTO entry_values (entry_id, field_id, lang, value) VALUES (?, ?, ?, ?)')->execute([$entry, $f['id'], (string) $l, $text]);
            }
        }
    }
}
