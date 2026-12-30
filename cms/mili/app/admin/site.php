<?php
// 标签 (the interface texts), languages and the site settings (addresses, contact details, social links, home page images).
declare(strict_types=1);

// The labels are grouped by the first part of their key, as the owner named them; a new label goes into one of those
// groups or into this one.
const TEXT_GROUPS = ['custom' => '自定义'];
const SOCIAL = ['facebook' => 'Facebook', 'linkedin' => 'LinkedIn', 'x' => 'X (Twitter)', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'tiktok' => 'TikTok'];
// Settings key => [label, width, height]: uploads are cropped from the middle to this size.
const HOME_IMAGES = ['image.hero' => ['首页大图', 624, 912]];
const COMPANY_IMAGES = ['image.wechat' => ['微信二维码', 430, 430]];
const LOGO_IMAGE = ['image.logo' => ['网站 logo', 0, 0]]; // 0×0: kept in its own proportions, not cropped
const SHARE_IMAGE = ['image.share' => ['分享图片', 1200, 630]]; // og:image of a page without a photo of its own ({page:image})
// 搜索引擎验证: settings key => [label, the name of the <meta> the search engine looks for]. The theme writes the tag
// (<meta name="google-site-verification" content="{site:verify.google}">); empty, it is left out.
const VERIFY = ['verify.google' => ['Google', 'google-site-verification'], 'verify.bing' => ['必应', 'msvalidate.01'], 'verify.baidu' => ['百度', 'baidu-site-verification']];

/** The code of a 搜索引擎验证 field: what is in content="…" when the whole <meta> tag a search engine gives is pasted. */
function verify_code(string $v): string
{
    $v = one_line($v);
    return preg_match('/\bcontent\s*=\s*(["\']?)([^"\'\s>]*)\1/i', $v, $m) ? $m[2] : $v;
}

/**
 * [group => [key => [lang => text]]]: the imported labels in the order of the pages, then those added in 新增标签 in
 * the order they were added. A label of one value for every language (时间, 开关, 图片, 附件) has no texts.
 */
function text_groups(Admin $a): array
{
    $groups = [];
    foreach ($a->all('SELECT key, lang, value FROM ui_strings ORDER BY rowid') as $r) {
        $groups[explode('.', $r['key'])[0]][$r['key']][$r['lang']] = $r['value'];
    }
    foreach ($a->all('SELECT key FROM labels ORDER BY rowid') as $r) {
        $group = explode('.', $r['key'])[0];
        $texts = $groups[$group][$r['key']] ?? [];
        unset($groups[$group][$r['key']]);
        $groups[$group][$r['key']] = $texts;
    }
    return $groups;
}

/** The labels given a type (新增标签), by key: {key, type, description, value, media_id, file}. */
function label_info(Admin $a): array
{
    return array_column($a->all('SELECT l.*, m.file FROM labels l LEFT JOIN media m ON m.id = l.media_id'), null, 'key');
}

/**
 * 标签: the labels of a group, side by side in every language, each edited as its type wants. $new is the dialog of
 * 新增标签 sent back with something to correct: [group, name, type, description, text => [lang => text], errors].
 */
function page_texts(Admin $a, Request $req, array $new = []): Response
{
    $groups = text_groups($a);
    $group = isset($groups[$req->get('group')]) ? $req->get('group') : (string) array_key_first($groups);
    $labels = [];
    foreach (array_keys($groups) as $g) $labels[$g] = TEXT_GROUPS[$g] ?? $g;
    // Every box of a row as tall as its longest text, about 30 columns a line (a Chinese character takes 2).
    $heights = [];
    foreach ($groups[$group] ?? [] as $key => $values) {
        $heights[$key] = 1;
        foreach ($values as $v) {
            $lines = 0;
            foreach (explode("\n", $v) as $line) $lines += max(1, (int) ceil(mb_strwidth($line) / 30));
            $heights[$key] = min(10, max($heights[$key], $lines));
        }
    }
    [$rows, $pager] = page_rows($req, $groups[$group] ?? []);
    $info = label_info($a);
    return $a->view('texts', ['labels' => $labels, 'group' => $group, 'rows' => $rows, 'pager' => $pager, 'heights' => $heights, 'languages' => $a->languages(),
        'info' => $info, 'types' => LABEL_TYPES, 'text_types' => LABEL_TEXT_TYPES,
        'rich' => (bool) array_filter(array_keys($rows), fn ($k) => ($info[$k]['type'] ?? '') === 'richtext'), // loads the editor
        'choices' => $labels + ['custom' => TEXT_GROUPS['custom']], // the groups a new label can go into
        'new' => $new + ['open' => $req->int('new') === 1, 'group' => isset($groups[$group]) ? $group : 'custom', 'name' => '', 'type' => 'text',
            'description' => '', 'text' => [], 'errors' => []],
    ], $new ? 422 : 200);
}

/**
 * 新增标签: a label of the owner's, "分组.代号", of a type (LABEL_TYPES) and with a description. A text needs its text
 * in every language that is online, as any label; a 时间, 开关, 图片 or 附件 is set afterwards in the list. The theme
 * shows it with t('分组.代号').
 */
function do_text_add(Admin $a, Request $req): Response
{
    $type = $req->input('type');
    $new = ['open' => true, 'group' => $req->input('group'), 'name' => one_line($req->input('name')), 'type' => isset(LABEL_TYPES[$type]) ? $type : 'text',
        'description' => one_line($req->input('description')), 'text' => [], 'errors' => []];
    $texts = in_array($new['type'], LABEL_TEXT_TYPES, true);
    foreach ($a->languages() as $l) {
        $v = multi_line($req->list('text')[$l['code']] ?? '');
        // The dialog has a plain box: an 编辑器 label starts as that text, a paragraph, then is edited in the list.
        $new['text'][$l['code']] = match ($new['type']) {
            'text' => one_line($v),
            'richtext' => $v === '' ? '' : purify_details('<p>' . nl2br(esc($v), false) . '</p>'),
            default => $v,
        };
    }
    $key = "{$new['group']}.{$new['name']}";
    if (!isset(TEXT_GROUPS[$new['group']]) && !isset(text_groups($a)[$new['group']])) $new['errors'][] = '请从列表里选择分组。';
    // - too: {label:download.[list:slug]} finds the label of an entry by its URL name, as ad-self-service
    if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*(\.[a-zA-Z0-9_-]+)*$/', $new['name']) || strlen($key) > 64) {
        $new['errors'][] = '代号用英文字母开头，只能有字母、数字、_、- 和 .，例如 hotline。';
    } elseif ($a->value('SELECT 1 FROM ui_strings WHERE key = ? UNION SELECT 1 FROM labels WHERE key = ?', [$key, $key])) $new['errors'][] = "已经有标签 $key 了。";
    if (!isset(LABEL_TYPES[$type])) $new['errors'][] = '请选择标签类型。';
    if (mb_strlen($new['description']) > 100) $new['errors'][] = '标签描述最多 100 个字。';
    if ($texts) foreach ($a->languages() as $l) if ($l['enabled'] && $new['text'][$l['code']] === '') $new['errors'][] = "请填写{$l['name']}的文字。";
    if ($new['errors']) return page_texts($a, $req, $new);

    $a->change("新增标签 $key", function () use ($a, $key, $new, $texts) {
        $a->run('INSERT INTO labels (key, type, description) VALUES (?, ?, ?)', [$key, $new['type'], $new['description']]);
        if ($texts) foreach ($new['text'] as $l => $v) $a->run('INSERT INTO ui_strings (key, lang, value) VALUES (?, ?, ?)', [$key, $l, $v]);
    });
    $a->flash('ok', $texts ? "已新增标签 {$key}。在网站模板里写 {label:{$key}}，就显示它的文字。"
        : "已新增标签 {$key}，请在下面设置它的值。网站模板里写 {label:{$key}} 就得到这个值；图片和附件得到文件的网址。");
    return Response::redirect('?' . http_build_query(['r' => 'texts', 'group' => $new['group']]) . "#t-$key");
}

/**
 * Deletes a label in every language, with its photo or attachment. Every label is the owner's to delete: where the
 * theme still shows it, the page shows its key instead (Pages::t()), and the other pages are built as before.
 */
function do_text_delete(Admin $a, Request $req): Response
{
    $key = $req->get('key');
    $label = $a->one('SELECT media_id FROM labels WHERE key = ?', [$key]);
    if (!$label && !$a->value('SELECT 1 FROM ui_strings WHERE key = ?', [$key])) return $a->error(404, '没有这个标签，可能已经删除了。');
    $files = $a->change("删除标签 $key", function () use ($a, $key, $label) {
        $a->run('DELETE FROM ui_strings WHERE key = ?', [$key]);
        $a->run('DELETE FROM labels WHERE key = ?', [$key]);
        return $a->releaseMedia([$label['media_id'] ?? null]);
    });
    $a->deleteFiles($files);
    $a->flash('ok', "已删除标签 {$key}。");
    return Response::redirect('?' . http_build_query(['r' => 'texts', 'group' => explode('.', $key)[0]]));
}

/**
 * Saves the labels of a group as their types want: texts by language (an 编辑器 one filtered by purify_details()), the
 * date of a 时间, a 开关, and a new photo or attachment, which replaces the old one, or the old one taken away. What
 * cannot be saved, such as a file of the wrong kind, is named in a message; everything else is saved.
 */
function do_texts_save(Admin $a, Request $req): Response
{
    $group = $req->get('group');
    $rows = text_groups($a)[$group] ?? null;
    if ($rows === null) return $a->error(404, '没有这组文字。');
    $info = label_info($a);
    $in = $req->list('text');
    $changes = $sets = $saved = $problems = [];
    foreach ($rows as $key => $values) { // only keys the templates use; a key in the form that is not in the database is ignored
        $label = $info[$key] ?? ['type' => 'textarea'];
        if (in_array($label['type'], LABEL_TEXT_TYPES, true)) {
            foreach (array_column($a->languages(), 'code') as $l) {
                $v = $in[$key][$l] ?? null;
                if (!is_string($v)) continue;
                $v = match ($label['type']) { 'text' => one_line($v), 'richtext' => purify_details($v, $a->db), default => str_replace(["\r\n", "\r"], "\n", $v) };
                if (($values[$l] ?? null) !== $v) $changes[] = [$key, $l, $v];
            }
        } elseif (in_array($label['type'], LABEL_VALUE_TYPES, true)) {
            $v = $req->list('value')[$key] ?? null;
            if (!is_string($v)) continue;
            $v = trim($v);
            $problem = field_problem(['type' => $label['type']], $v);
            if ($problem !== '') $problems[] = "{$key}：$problem";
            elseif ($v !== $label['value']) $sets[$key] = [$v, null];
        } else { // 图片, 附件
            $upload = $req->files['upload'][$key] ?? null;
            if ($upload && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
                try {
                    $saved[$key] = $label['type'] === 'image' ? save_image($upload, $a->paths['media'], "label-$key") : save_file($upload, $a->paths['media'], $key);
                } catch (UserError $e) {
                    $problems[] = "{$key}：" . $e->getMessage();
                }
            } elseif (($req->list('drop')[$key] ?? '') === '1' && $label['media_id'] !== null) {
                $sets[$key] = ['', null];
            }
        }
    }
    if ($changes || $sets || $saved) {
        $keys = array_unique([...array_column($changes, 0), ...array_keys($sets), ...array_keys($saved)]);
        $files = $a->change('修改标签：' . implode('、', $keys), function () use ($a, $changes, $sets, $saved, $info) {
            foreach ($changes as [$key, $l, $value]) db_put($a->db, 'ui_strings', ['key' => $key, 'lang' => $l], ['value' => $value]);
            foreach ($saved as $key => $file) $sets[$key] = ['', $a->addMedia($file)];
            foreach ($sets as $key => [$value, $media]) $a->run('UPDATE labels SET value = ?, media_id = ? WHERE key = ?', [$value, $media, $key]);
            return $a->releaseMedia(array_map(fn ($key) => $info[$key]['media_id'], array_keys($sets))); // the replaced files
        });
        $a->deleteFiles($files);
        $a->flash('ok', '已保存 ' . (count($changes) + count($sets) + count($saved)) . ' 处修改。');
    } elseif (!$problems) {
        $a->flash('ok', '没有修改。');
    }
    if ($problems) $a->flash('error', '这些没有保存：' . implode('；', $problems));
    return Response::redirect('?' . http_build_query(['r' => 'texts', 'group' => $group] + ($req->int('page') > 1 ? ['page' => $req->int('page')] : [])));
}

function page_languages(Admin $a, Request $req, array $form = [], array $errors = []): Response
{
    check_site(load_site($a->db, true), $progress);
    // In the site's order, which this page sets, not the admin's (Admin::languages()).
    [$languages, $pager] = page_rows($req, $a->all('SELECT * FROM languages ORDER BY sort, id'));
    return $a->view('languages', ['languages' => $languages, 'pager' => $pager, 'progress' => $progress, 'form' => $form, 'errors' => $errors], $errors ? 422 : 200);
}

/** Adds a language, disabled until its texts are filled in. */
function do_language_add(Admin $a, Request $req): Response
{
    $form = [];
    foreach (['code', 'name', 'short', 'hreflang', 'html_lang', 'og_locale'] as $k) $form[$k] = one_line($req->input($k));
    $errors = [];
    if (!preg_match(LANG_CODE, $form['code'])) $errors['code'] = '代号用小写字母，例如 de、es、pt-br；它也是这种语言在网址里的目录名。';
    elseif ($a->value('SELECT count(*) FROM languages WHERE code = ?', [$form['code']])) $errors['code'] = '已经有这种语言了。';
    foreach (['name' => '名称', 'short' => '按钮上的简称'] as $k => $label) {
        if ($form[$k] === '' || mb_strlen($form[$k]) > 30) $errors[$k] = "请填写{$label}，最多 30 个字。";
    }
    foreach (['hreflang', 'html_lang'] as $k) if (!preg_match('/^[a-zA-Z]{2,3}(-[a-zA-Z0-9]{2,8})*$/', $form[$k])) $errors[$k] = '格式例如 de、zh-Hans、pt-BR。';
    if (!preg_match('/^[a-z]{2,3}_[A-Z]{2}$/', $form['og_locale'])) $errors['og_locale'] = '格式例如 de_DE、pt_BR。';
    if ($errors) return page_languages($a, $req, $form, $errors);
    $a->change("新增语言 {$form['code']}（未启用）", fn () => $a->run(
        'INSERT INTO languages (code, name, short, hreflang, html_lang, og_locale, sort, enabled, is_default) VALUES (?, ?, ?, ?, ?, ?, (SELECT coalesce(max(sort), -1) + 1 FROM languages), 0, 0)',
        array_values($form)));
    $a->flash('ok', "已添加 {$form['name']}。先在各个编辑页里填好它的翻译，再启用。");
    return Response::redirect('?r=languages');
}

function do_language_toggle(Admin $a, Request $req): Response
{
    $l = $a->one('SELECT * FROM languages WHERE id = ?', [$req->int('id')]);
    if (!$l) return $a->error(404, '没有这种语言。');
    if ($l['is_default'] && $l['enabled']) {
        $a->flash('error', '默认语言不能停用。先把别的语言设为默认。');
        return Response::redirect('?r=languages');
    }
    $a->change(($l['enabled'] ? '停用' : '启用') . "语言 {$l['code']}", fn () => $a->run('UPDATE languages SET enabled = 1 - enabled WHERE id = ?', [$l['id']]));
    $a->flash('ok', $l['enabled'] ? "已停用 {$l['name']}。" : "已启用 {$l['name']}。");
    return Response::redirect('?r=languages');
}

function do_language_default(Admin $a, Request $req): Response
{
    $l = $a->one('SELECT * FROM languages WHERE id = ?', [$req->int('id')]);
    if (!$l) return $a->error(404, '没有这种语言。');
    if (!$l['enabled']) {
        $a->flash('error', '只有启用的语言才能设为默认。');
        return Response::redirect('?r=languages');
    }
    $a->change("默认语言改为 {$l['code']}", function () use ($a, $l) {
        $a->run('UPDATE languages SET is_default = 0 WHERE is_default = 1');
        $a->run('UPDATE languages SET is_default = 1 WHERE id = ?', [$l['id']]);
    });
    $a->flash('ok', "默认语言改成了 {$l['name']}：它的页面放在网站根目录，其他语言放在各自的目录里。");
    return Response::redirect('?r=languages');
}

function do_language_move(Admin $a, Request $req): Response
{
    $l = $a->one('SELECT id, code FROM languages WHERE id = ?', [$req->int('id')]);
    if (!$l) return $a->error(404, '没有这种语言。');
    $a->change("调整语言 {$l['code']} 的顺序", fn () => $a->move('languages', 'id', '1 = 1', [], (int) $l['id'], $req->int('dir')));
    return Response::redirect('?r=languages');
}

/**
 * What the 站点信息 page (settings) or the 公司信息 page (company) edits:
 * - settings: one value for the whole site;
 * - texts: texts per language that every enabled language must have (LANG_SETTINGS; one of OPTIONAL_TEXTS may
 *   be left out in all of them), stored as the setting "<key>.<lang>";
 * - per_lang: optional texts per language, stored the same way and shown only where filled in;
 * - images: settings holding a photo, cropped from the middle on upload.
 */
function settings_fields(string $page): array
{
    return $page === 'company' ? [
        'settings' => ['company.person', 'company.mobile', 'company.phone', 'company.fax', 'email', 'whatsapp', 'company.qq', 'company.postcode', 'company.license'],
        'texts' => array_keys(LANG_SETTINGS['company']),
        'per_lang' => ['company.other'],
        'images' => COMPANY_IMAGES,
    ] : [
        'settings' => ['html', 'https', 'siteName', // https: '' by itself, or 'off' (https.php)
             'siteUrl', 'icp', 'formsubmitId', // html: HTML 目录, '' pages only or 'full' (build.php)
             'analytics.ga4', 'analytics.baidu', ...array_keys(VERIFY), ...array_map(fn ($k) => "social.$k", array_keys(SOCIAL))],
        'texts' => array_keys(LANG_SETTINGS['settings']),
        'per_lang' => ['keywords', 'closed'], // closed: 关站提示, the text of the closed page (closed.php)
        'images' => LOGO_IMAGE + SHARE_IMAGE + HOME_IMAGES,
    ];
}

function page_settings(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    return settings_page($a, 'settings', $form, $errors);
}

function page_company(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    return settings_page($a, 'company', $form, $errors);
}

/** 站点信息, and 网站状态 on it: the site closes or opens with the save, without a build (closed.php). */
function do_settings_save(Admin $a, Request $req): Response
{
    $say = fn () => $a->all("SELECT key, value FROM settings WHERE key LIKE 'closed.%' ORDER BY key");
    [$before, $was] = [$say(), site_is_closed($a->db)];
    $res = save_settings($a, $req, 'settings');
    if ($res->status !== 303) return $res;
    $close = $req->input('closed') === '' ? $was : $req->input('closed') === '1'; // not sent: as it is
    if ($close === $was && (!$close || $say() === $before)) return $res;
    try {
        $left = set_site_closed($a, $close);
    } catch (Throwable $e) {
        $a->logError($e);
        $a->flash('error', $close ? '没能关闭网站：html 或 mili/data 里的文件写不进去，请检查这两个目录的写权限。' : '没能开启网站：html 里的文件写不进去，请检查这个目录的写权限。');
        return $res;
    }
    if ($close !== $was) {
        $a->log('change', $close ? '关闭网站' : '开启网站');
        array_pop($a->session['flash']); // 已保存。: said with the rest
        $a->flash('ok', $close ? '已保存。网站已经关闭，访客现在看到的是关站页。' : '已保存。网站已经开启。');
    }
    if ($left) $a->flash('error', '有些页面要重新生成才能显示，请点「生成全站」。');
    return $res;
}

/** The closed page or the 404 page as it is now, to look at (kind): by itself in a sandbox, no part of the admin. */
function get_site_page(Admin $a, Request $req): Response
{
    $kind = $req->get('kind') === '404' ? '404' : 'closed';
    return new Response(200, system_page($kind, load_site($a->db)), ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY',
        'Content-Security-Policy' => "sandbox allow-scripts allow-popups; default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'"]);
}

function do_company_save(Admin $a, Request $req): Response
{
    return save_settings($a, $req, 'company');
}

/** The page's fields as saved: ['set' => [key => value], 'text' => [key => [lang => text]], 'lang' => [key => [lang => text]]]. */
function settings_form(Admin $a, array $fields): array
{
    $settings = array_column($a->all('SELECT key, value FROM settings'), 'value', 'key');
    $form = ['set' => [], 'text' => [], 'lang' => []];
    foreach ($fields['settings'] as $k) $form['set'][$k] = $settings[$k] ?? '';
    foreach ($a->languages() as $l) {
        foreach ($fields['texts'] as $k) $form['text'][$k][$l['code']] = $settings["$k.{$l['code']}"] ?? '';
        foreach ($fields['per_lang'] as $k) $form['lang'][$k][$l['code']] = $settings["$k.{$l['code']}"] ?? '';
    }
    return $form;
}

function settings_page(Admin $a, string $page, ?array $form, array $errors): Response
{
    $fields = settings_fields($page);
    $settings = array_column($a->all('SELECT key, value FROM settings'), 'value', 'key');
    $images = [];
    foreach ($fields['images'] as $key => [$label, $w, $h]) {
        $file = $settings[$key] ?? '';
        $images[$key] = ['label' => $label, 'width' => $w, 'height' => $h,
            'media' => $file === '' ? null : $a->value('SELECT id FROM media WHERE file = ?', [$file])];
    }
    return $a->view($page === 'company' ? 'company' : 'site-info', ['form' => $form ?? settings_form($a, $fields), 'errors' => $errors,
        'closed' => site_is_closed($a->db), 'closed_default' => array_map(fn ($l) => system_words($l['code'])['say'], array_column($a->languages(), null, 'code')),
        'languages' => $a->languages(), 'social' => SOCIAL, 'verify' => VERIFY, 'images' => $images, 'theme' => $a->theme()]
        + ($page === 'settings' ? ['https' => https_view($a)] : []), $errors ? 422 : 200);
}

function save_settings(Admin $a, Request $req, string $page): Response
{
    $fields = settings_fields($page);
    // A field the request leaves out keeps its value, as on the 标签 page: a language added meanwhile loses nothing.
    $form = settings_form($a, $fields);
    $in = ['set' => $req->list('set'), 'text' => $req->list('text'), 'lang' => $req->list('lang')];
    foreach ($form['set'] as $k => $_) if (is_string($in['set'][$k] ?? null)) $form['set'][$k] = isset(VERIFY[$k]) ? verify_code($in['set'][$k]) : one_line($in['set'][$k]);
    foreach (['html' => 'full', 'https' => 'off'] as $k => $other) if (isset($form['set'][$k]) && $form['set'][$k] !== $other) $form['set'][$k] = '';
    foreach (['text', 'lang'] as $part) {
        foreach ($form[$part] as $k => $values) {
            foreach ($values as $l => $_) {
                $v = $in[$part][$k][$l] ?? null;
                if (is_string($v)) $form[$part][$k][$l] = $k === 'keywords' ? one_line($v) : multi_line($v);
            }
        }
    }

    if ($page === 'settings' && $req->input('closed') !== '') $form['closed'] = $req->input('closed') === '1'; // 网站状态, for do_settings_save

    // Checked as the whole set of settings will be after saving; only this page's problems are shown and stop it.
    $after = array_column($a->all('SELECT key, value FROM settings'), 'value', 'key');
    $mine = $form['set'];
    foreach ($form['text'] + $form['lang'] as $k => $values) foreach ($values as $l => $v) $mine["$k.$l"] = $v;
    $errors = array_intersect_key(check_settings($mine + $after), $mine);
    // The pages show these texts, so the build stops while one is empty in a language that is online; one of
    // OPTIONAL_TEXTS may be left out, but then in every language that is online.
    $online = array_column(array_filter($a->languages(), fn ($l) => $l['enabled']), 'name', 'code');
    foreach ($form['text'] as $k => $values) {
        $empty = array_filter($online, fn ($code) => js_trim($values[$code] ?? '') === '', ARRAY_FILTER_USE_KEY);
        if (in_array($k, OPTIONAL_TEXTS, true) && count($empty) === count($online)) continue;
        foreach ($empty as $code => $name) $errors["$k.$code"] = "$name 没有填写";
    }

    $images = [];
    foreach ($fields['images'] as $key => [, $w, $h]) {
        $field = str_replace('.', '_', $key);
        $upload = $req->files[$field][0] ?? null;
        if ($errors || !$upload || $upload['error'] === UPLOAD_ERR_NO_FILE) continue;
        try {
            $images[$key] = save_image($upload, $a->paths['media'], explode('.', $key)[1], $w ? [$w, $h] : null);
        } catch (UserError $e) {
            $errors[$field] = $e->getMessage();
        }
    }
    if ($errors) {
        $a->deleteFiles(array_column($images, 'file'));
        return settings_page($a, $page, $form, $errors);
    }
    try {
        $save = function () use ($a, $mine, $after, $images, $fields, $req) {
            $set = $a->setSetting(...);
            // Only what changed, so an empty field of a language adds no row.
            foreach ($mine as $k => $v) if ($v !== ($after[$k] ?? '')) $set($k, $v);
            $old = [];
            foreach (array_keys($fields['images']) as $key) {
                $current = (string) $a->value('SELECT value FROM settings WHERE key = ?', [$key]);
                if (isset($images[$key])) {
                    $a->addMedia($images[$key]);
                    $set($key, $images[$key]['file']);
                } elseif ($req->input('reset_' . str_replace('.', '_', $key)) === '1') {
                    $a->run('DELETE FROM settings WHERE key = ?', [$key]);
                } else {
                    continue;
                }
                if ($current !== '') $old[] = $a->value('SELECT id FROM media WHERE file = ?', [$current]);
            }
            return $a->releaseMedia($old);
        };
        // 关站提示 is on no page a build makes: with nothing else changed, there is nothing to build.
        $new = array_keys(array_filter($mine, fn ($v, $k) => $v !== ($after[$k] ?? ''), ARRAY_FILTER_USE_BOTH));
        $reset = array_filter(array_keys($fields['images']), fn ($k) => $req->input('reset_' . str_replace('.', '_', $k)) === '1');
        $quiet = !$images && !$reset && !array_filter($new, fn ($k) => !str_starts_with((string) $k, 'closed.'));
        $files = $a->change($page === 'company' ? '修改公司信息' : '修改站点信息', $save, !$quiet);
    } catch (Throwable $e) {
        $a->deleteFiles(array_column($images, 'file'));
        throw $e;
    }
    $a->deleteFiles($files);
    $a->flash('ok', '已保存。');
    return Response::redirect("?r=$page");
}
