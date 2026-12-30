<?php
// 扩展: what a theme shows besides the columns and their entries. 轮播图片 and 友情链接 are rows in groups the theme
// asks for by name (slides('home'), links('footer')); a 自定义表单 is a form it puts on a page by its code
// (form('feedback'), partials/custom-form.twig in a theme), sent to 表单留言 (inbox.php) or through FormSubmit.
declare(strict_types=1);

const EXT_CODE = '/^[a-z][a-z0-9_-]{0,29}\z/';     // a group of slides or links, the code of a form
const FORM_FIELD_KEY = '/^[a-z][a-z0-9_]{0,29}\z/'; // the name of a value in the e-mail; FormSubmit's own start with _
const FORM_FIELD_TYPES = ['text' => '单行文本', 'textarea' => '多行文本', 'email' => '邮箱', 'tel' => '电话'];
const FORM_NEW_ROWS = 3; // empty rows under the fields of a form, to add that many at once

/** Why $grp cannot name a group, '' when it can. */
function group_problem(string $grp): string
{
    return preg_match(EXT_CODE, $grp) ? '' : '分组用小写英文字母开头，只能有小写字母、数字、_ 和 -，例如 home。';
}

/** The groups $table has now, for the list the group's box suggests. */
function ext_groups(Admin $a, string $table): array
{
    return array_column($a->all("SELECT DISTINCT grp FROM $table ORDER BY grp"), 'grp');
}

/** The rows of a list sorted by group, each told whether it comes first or last in its group (for ↑ and ↓). */
function group_ends(array $rows): array
{
    $n = count($rows);
    foreach ($rows as $i => $r) {
        $rows[$i]['first'] = $i === 0 || $rows[$i - 1]['grp'] !== $r['grp'];
        $rows[$i]['last'] = $i === $n - 1 || $rows[$i + 1]['grp'] !== $r['grp'];
    }
    return $rows;
}

/** The position a row added to group $grp of $table takes: the last. */
function next_sort(Admin $a, string $table, string $grp): int
{
    return (int) $a->value("SELECT coalesce(max(sort), -1) + 1 FROM $table WHERE grp = ?", [$grp]);
}

/**
 * The photo uploaded as $field, saved in the media folder; null without one. Sets $errors[$field] when the photo was
 * refused, when $required and none was chosen, or when something else must be corrected first: a browser does not
 * keep a chosen file when the page comes back.
 */
function ext_upload(Admin $a, Request $req, string $field, string $prefix, bool $required, array &$errors): ?array
{
    $upload = $req->files[$field][0] ?? null;
    if ($upload && $upload['error'] === UPLOAD_ERR_NO_FILE) $upload = null;
    if (!$upload) {
        if ($required) $errors[$field] = '请选择一张图片。';
        return null;
    }
    if ($errors) {
        $errors[$field] = '其他地方改好后，请重新选择图片。';
        return null;
    }
    try {
        return save_image($upload, $a->paths['media'], $prefix);
    } catch (UserError $e) {
        $errors[$field] = $e->getMessage();
        return null;
    }
}

/** Back to the page of the list that a row was changed from, at the element with id $anchor if one is given. */
function list_back(string $route, Request $req, string $anchor = ''): Response
{
    return Response::redirect("?r=$route" . ($req->int('page') > 1 ? '&page=' . $req->int('page') : '') . ($anchor !== '' ? "#$anchor" : ''));
}

// ---- 轮播图片 ----
// A slideshow (轮播) is the slides of one group, which the site shows one after another. The admin shows each as a
// card of its photos, where more are added; 新建轮播 starts a group with its first photos.

/** 轮播图片: the slideshows, each with its slides in the order the site shows them. A page holds whole slideshows. */
function page_slides(Admin $a, Request $req): Response
{
    $shows = [];
    foreach ($a->all("SELECT s.*, coalesce(i.title, '') AS title FROM slides s LEFT JOIN slide_i18n i ON i.slide_id = s.id AND i.lang = ?
        ORDER BY s.grp, s.sort, s.id", [$a->defaultLang()]) as $s) $shows[$s['grp']][] = $s;
    [$shows, $pager] = page_blocks($req, $shows);
    return $a->view('slides', ['shows' => $shows, 'pager' => $pager]);
}

/** 新建轮播 without an id: its code and first photos. With one, a slide: its photo, slideshow, link and texts. */
function page_slide(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    $id = $req->int('id');
    $slide = $id ? $a->one('SELECT * FROM slides WHERE id = ?', [$id]) : null;
    if ($id && !$slide) return $a->error(404, '没有这张图片，可能已经删除了。');
    $groups = ext_groups($a, 'slides');
    if ($form === null) {
        $text = $slide ? $a->all('SELECT lang, title, subtitle FROM slide_i18n WHERE slide_id = ?', [$id]) : [];
        // Home pages usually show the slideshow home: the first one to make, while there is none.
        $form = ['grp' => $slide['grp'] ?? (in_array('home', $groups, true) ? '' : 'home'), 'link' => $slide['link'] ?? '',
            'title' => array_column($text, 'title', 'lang'), 'subtitle' => array_column($text, 'subtitle', 'lang')];
    }
    return $a->view('slide', ['slide' => $slide, 'form' => $form, 'errors' => $errors, 'languages' => $a->languages(),
        'groups' => $groups, 'max_files' => (int) ini_get('max_file_uploads')], $errors ? 422 : 200);
}

/**
 * Saves a slide, or the photos of 新建轮播, one slide each. A title and subtitle may be left out, but then in every
 * language that is online, as the build wants (check_site()).
 */
function do_slide_save(Admin $a, Request $req): Response
{
    $id = $req->int('id');
    $slide = $id ? $a->one('SELECT * FROM slides WHERE id = ?', [$id]) : null;
    if ($id && !$slide) return $a->error(404, '没有这张图片，可能已经删除了。');
    $langs = $a->languages();
    $form = ['grp' => one_line($req->input('grp')), 'link' => one_line($req->input('link')), 'title' => [], 'subtitle' => []];
    foreach (['title', 'subtitle'] as $k) foreach ($langs as $l) $form[$k][$l['code']] = one_line($req->list($k)[$l['code']] ?? '');
    $errors = array_filter(['grp' => group_problem($form['grp']), 'link' => field_problem(['type' => 'url'], $form['link'])]);
    $online = array_filter($langs, fn ($l) => $l['enabled']);
    foreach (['title' => '标题', 'subtitle' => '副标题'] as $k => $label) {
        $missing = array_filter($online, fn ($l) => $form[$k][$l['code']] === '');
        if ($missing && count($missing) < count($online)) $errors[$k] = "{$label}可以都不填；填了的话，" . implode('、', array_column($missing, 'name')) . ' 也要填。';
        if (max(array_map('mb_strlen', $form[$k])) > 200) $errors[$k] = "{$label}最多 200 个字。";
    }
    // New slides may come with several photos, one slide each, all or none; 换一张 takes one.
    $uploads = array_values(array_filter($req->files['image'] ?? [], fn ($u) => $u['error'] !== UPLOAD_ERR_NO_FILE));
    if (!$uploads && !$slide) $errors['image'] = '请选择一张图片。';
    elseif ($uploads && $errors) $errors['image'] = '其他地方改好后，请重新选择图片。'; // a browser does not keep chosen files
    $imgs = [];
    foreach ($errors ? [] : array_slice($uploads, 0, $slide ? 1 : null) as $upload) {
        try {
            $imgs[] = save_image($upload, $a->paths['media'], 'slide');
        } catch (UserError $e) {
            $errors['image'] = (count($uploads) > 1 ? "{$upload['name']}：" : '') . $e->getMessage();
            $a->deleteFiles(array_column($imgs, 'file'));
            break;
        }
    }
    if ($errors) return page_slide($a, $req, $form, $errors);

    try {
        $files = $a->change("轮播 {$form['grp']}：" . ($slide ? '修改一张图片' : '添加图片'), function () use ($a, $slide, $form, $imgs) {
            foreach ($slide ? [$imgs[0] ?? null] : $imgs as $img) {
                $media = $img ? $a->addMedia($img) : (int) $slide['media_id'];
                // A slide moved to another slideshow goes to its end, as new ones do, in the order chosen.
                $sort = $slide && $slide['grp'] === $form['grp'] ? (int) $slide['sort'] : next_sort($a, 'slides', $form['grp']);
                $row = [$form['grp'], $media, $form['link'], $sort];
                if ($slide) $a->run('UPDATE slides SET grp = ?, media_id = ?, link = ?, sort = ? WHERE id = ?', [...$row, $slide['id']]);
                $id = $slide ? (int) $slide['id'] : $a->run('INSERT INTO slides (grp, media_id, link, sort) VALUES (?, ?, ?, ?)', $row);
                $a->run('DELETE FROM slide_i18n WHERE slide_id = ?', [$id]);
                foreach ($form['title'] as $l => $title) {
                    $a->run('INSERT INTO slide_i18n (slide_id, lang, title, subtitle) VALUES (?, ?, ?, ?)', [$id, $l, $title, $form['subtitle'][$l]]);
                }
            }
            return $imgs && $slide ? $a->releaseMedia([$slide['media_id']]) : [];
        });
    } catch (Throwable $e) {
        $a->deleteFiles(array_column($imgs, 'file'));
        throw $e;
    }
    $a->deleteFiles($files);
    $a->flash('ok', $slide ? '已保存。' : '已添加 ' . count($imgs) . " 张图片到轮播 {$form['grp']}。");
    return Response::redirect("?r=slides#g-{$form['grp']}");
}

/**
 * 添加图片 on a slideshow's card: each photo becomes its last slide, with no text or link yet (修改 adds them). The
 * admin's script sends the photos one per request, so a refused photo is named and the others are kept.
 */
function do_slide_upload(Admin $a, Request $req): Response
{
    $grp = $req->get('grp');
    if (group_problem($grp) !== '') return $a->error(404, '没有这个轮播，可能已经删除了。');
    $uploads = array_values(array_filter($req->files['image'] ?? [], fn ($u) => $u['error'] !== UPLOAD_ERR_NO_FILE));
    $saved = 0;
    foreach ($uploads as $upload) {
        try {
            $img = save_image($upload, $a->paths['media'], 'slide');
        } catch (UserError $e) {
            $a->flash('error', "{$upload['name']}：{$e->getMessage()}");
            continue;
        }
        try {
            $a->change("轮播 {$grp}：添加图片", fn () => $a->run('INSERT INTO slides (grp, media_id, link, sort) VALUES (?, ?, ?, ?)',
                [$grp, $a->addMedia($img), '', next_sort($a, 'slides', $grp)]));
        } catch (Throwable $e) {
            $a->deleteFiles([$img['file']]);
            throw $e;
        }
        $saved++;
    }
    if (!$uploads) $a->flash('error', '没有选择图片。');
    // The script sends one photo per request, so name it rather than repeat "1 photo" for each.
    if ($saved) $a->flash('ok', count($uploads) === 1 ? "已上传 {$uploads[0]['name']}。" : "上传了 $saved 张图片。");
    return list_back('slides', $req, "g-$grp");
}

function do_slide_move(Admin $a, Request $req): Response
{
    $s = $a->one('SELECT id, grp FROM slides WHERE id = ?', [$req->int('id')]);
    if (!$s) return $a->error(404, '没有这张图片，可能已经删除了。');
    $a->change("轮播 {$s['grp']}：调整图片顺序", fn () => $a->move('slides', 'id', 'grp = ?', [$s['grp']], (int) $s['id'], $req->int('dir')));
    return list_back('slides', $req, "g-{$s['grp']}");
}

function do_slide_delete(Admin $a, Request $req): Response
{
    $s = $a->one('SELECT id, grp, media_id FROM slides WHERE id = ?', [$req->int('id')]);
    if (!$s) return $a->error(404, '没有这张图片，可能已经删除了。');
    $a->deleteFiles($a->change("轮播 {$s['grp']}：删除一张图片", function () use ($a, $s) {
        $a->run('DELETE FROM slides WHERE id = ?', [$s['id']]);
        return $a->releaseMedia([$s['media_id']]);
    }));
    $a->flash('ok', '图片已删除。');
    return list_back('slides', $req, "g-{$s['grp']}");
}

/** 删除轮播: every slide of the slideshow, and the photos nothing else uses. */
function do_slides_delete(Admin $a, Request $req): Response
{
    $grp = $req->get('grp');
    $media = array_column($a->all('SELECT media_id FROM slides WHERE grp = ?', [$grp]), 'media_id');
    if (!$media) return $a->error(404, '没有这个轮播，可能已经删除了。');
    $a->deleteFiles($a->change("删除轮播 $grp", function () use ($a, $grp, $media) {
        $a->run('DELETE FROM slides WHERE grp = ?', [$grp]);
        return $a->releaseMedia($media);
    }));
    $a->flash('ok', "已删除轮播 $grp 和它的 " . count($media) . ' 张图片。');
    return list_back('slides', $req);
}

// ---- 友情链接 ----

function page_links(Admin $a, Request $req): Response
{
    [$rows, $pager] = page_rows($req, group_ends($a->all('SELECT * FROM links ORDER BY grp, sort, id')));
    return $a->view('links', ['rows' => $rows, 'pager' => $pager]);
}

function page_link(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    $id = $req->int('id');
    $link = $id ? $a->one('SELECT * FROM links WHERE id = ?', [$id]) : null;
    if ($id && !$link) return $a->error(404, '没有这个友情链接，可能已经删除了。');
    $form ??= ['grp' => $link['grp'] ?? 'footer', 'name' => $link['name'] ?? '', 'url' => $link['url'] ?? ''];
    return $a->view('link', ['link' => $link, 'form' => $form, 'errors' => $errors, 'groups' => ext_groups($a, 'links')], $errors ? 422 : 200);
}

function do_link_save(Admin $a, Request $req): Response
{
    $id = $req->int('id');
    $link = $id ? $a->one('SELECT * FROM links WHERE id = ?', [$id]) : null;
    if ($id && !$link) return $a->error(404, '没有这个友情链接，可能已经删除了。');
    $form = ['grp' => one_line($req->input('grp')), 'name' => one_line($req->input('name')), 'url' => one_line($req->input('url'))];
    $errors = array_filter([
        'grp' => group_problem($form['grp']),
        'name' => $form['name'] === '' || mb_strlen($form['name']) > 60 ? '请填写名称，最多 60 个字。' : '',
        'url' => $form['url'] === '' ? '请填写网址。' : field_problem(['type' => 'url'], $form['url']),
    ]);
    $img = ext_upload($a, $req, 'logo', 'link', false, $errors);
    if ($errors) return page_link($a, $req, $form, $errors);

    $old = $link['media_id'] ?? null;
    $media = $img ? null : ($req->input('drop_logo') === '1' ? null : $old);
    try {
        $files = $a->change(($link ? '修改' : '新增') . "友情链接 {$form['name']}", function () use ($a, $link, $form, $img, $media, $old) {
            $media = $img ? $a->addMedia($img) : $media;
            $sort = $link && $link['grp'] === $form['grp'] ? (int) $link['sort'] : next_sort($a, 'links', $form['grp']);
            $row = [$form['grp'], $form['name'], $form['url'], $media, $sort];
            if ($link) $a->run('UPDATE links SET grp = ?, name = ?, url = ?, media_id = ?, sort = ? WHERE id = ?', [...$row, $link['id']]);
            else $a->run('INSERT INTO links (grp, name, url, media_id, sort) VALUES (?, ?, ?, ?, ?)', $row);
            return $old !== null && $old !== $media ? $a->releaseMedia([$old]) : [];
        });
    } catch (Throwable $e) {
        if ($img) $a->deleteFiles([$img['file']]);
        throw $e;
    }
    $a->deleteFiles($files);
    $a->flash('ok', '已保存。');
    return Response::redirect('?r=links');
}

function do_link_move(Admin $a, Request $req): Response
{
    $l = $a->one('SELECT id, grp, name FROM links WHERE id = ?', [$req->int('id')]);
    if (!$l) return $a->error(404, '没有这个友情链接，可能已经删除了。');
    $a->change("调整友情链接 {$l['name']} 的顺序", fn () => $a->move('links', 'id', 'grp = ?', [$l['grp']], (int) $l['id'], $req->int('dir')));
    return list_back('links', $req);
}

function do_link_delete(Admin $a, Request $req): Response
{
    $l = $a->one('SELECT id, name, media_id FROM links WHERE id = ?', [$req->int('id')]);
    if (!$l) return $a->error(404, '没有这个友情链接，可能已经删除了。');
    $a->deleteFiles($a->change("删除友情链接 {$l['name']}", function () use ($a, $l) {
        $a->run('DELETE FROM links WHERE id = ?', [$l['id']]);
        return $a->releaseMedia([$l['media_id']]);
    }));
    $a->flash('ok', "已删除友情链接 {$l['name']}。");
    return list_back('links', $req);
}

// ---- 自定义表单 ----

/** 自定义表单: every form, with how many fields and messages it has; one the theme shows cannot be deleted. */
function page_forms(Admin $a, Request $req): Response
{
    [$rows, $pager] = page_rows($req, $a->all('SELECT f.*, (SELECT count(*) FROM form_fields WHERE form_id = f.id) AS fields FROM forms f ORDER BY f.id'));
    return $a->view('forms', ['rows' => $rows, 'pager' => $pager, 'used' => theme_refs($a)['forms'], 'counts' => inbox_counts($a)]);
}

/** A form and its fields, edited in one table; FORM_NEW_ROWS empty rows under them add fields. */
function page_form(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    $id = $req->int('id');
    $row = $id ? $a->one('SELECT * FROM forms WHERE id = ?', [$id]) : null;
    if ($id && !$row) return $a->error(404, '没有这个表单，可能已经删除了。');
    if ($form === null) {
        $form = ['name' => $row['name'] ?? '', 'code' => $row['code'] ?? '', 'fields' => []];
        $labels = $row ? i18n_rows($a->db, "SELECT field_id, lang, label FROM form_field_i18n WHERE field_id IN (SELECT id FROM form_fields WHERE form_id = $id)") : [];
        foreach ($row ? $a->all('SELECT * FROM form_fields WHERE form_id = ? ORDER BY sort, id', [$id]) : [] as $n => $f) {
            $form['fields'][] = ['old' => true, 'key' => $f['key'], 'type' => $f['type'], 'required' => (bool) $f['required'],
                'sort' => $n + 1, 'label' => $labels[$f['id']]['label'] ?? [], 'delete' => false];
        }
    }
    $next = count($form['fields']) + 1;
    for ($i = 0; $i < FORM_NEW_ROWS; $i++) {
        $form['fields'][] = ['old' => false, 'key' => '', 'type' => 'text', 'required' => false, 'sort' => $next + $i, 'label' => [], 'delete' => false];
    }
    return $a->view('form', ['row' => $row, 'form' => $form, 'errors' => $errors, 'languages' => $a->languages(), 'types' => FORM_FIELD_TYPES,
        'locked' => $row && in_array($row['code'], theme_refs($a)['forms'], true)], $errors ? 422 : 200);
}

/**
 * Saves a form and its fields: the ticked ones are deleted, the others saved in the order of their numbers. Every
 * field needs its name in every language that is online, as the build wants (check_site()).
 */
function do_form_save(Admin $a, Request $req): Response
{
    $id = $req->int('id');
    $row = $id ? $a->one('SELECT * FROM forms WHERE id = ?', [$id]) : null;
    if ($id && !$row) return $a->error(404, '没有这个表单，可能已经删除了。');
    $langs = $a->languages();
    $form = ['name' => one_line($req->input('name')), 'code' => one_line($req->input('code')), 'fields' => []];
    if ($row && in_array($row['code'], theme_refs($a)['forms'], true)) $form['code'] = $row['code']; // the theme finds it by this code
    foreach ($req->list('fields') as $f) {
        if (!is_array($f)) continue;
        $type = one_line($f['type'] ?? '');
        $labels = is_array($f['label'] ?? null) ? $f['label'] : [];
        $field = ['old' => ($f['old'] ?? '') === '1', 'key' => one_line($f['key'] ?? ''), 'type' => isset(FORM_FIELD_TYPES[$type]) ? $type : 'text',
            'required' => ($f['required'] ?? '') === '1', 'sort' => (int) one_line($f['sort'] ?? ''), 'label' => [], 'delete' => ($f['delete'] ?? '') === '1'];
        foreach ($langs as $l) $field['label'][$l['code']] = one_line($labels[$l['code']] ?? '');
        if (!$field['old'] && $field['key'] === '' && !array_filter($field['label'])) continue; // an empty row, left so
        $form['fields'][] = $field;
    }

    $errors = [];
    if ($form['name'] === '' || mb_strlen($form['name']) > 40) $errors['name'] = '请填写名称，最多 40 个字。';
    if (!preg_match(EXT_CODE, $form['code'])) $errors['code'] = '代号用小写英文字母开头，只能有小写字母、数字、_ 和 -，例如 feedback。';
    elseif ($a->value('SELECT 1 FROM forms WHERE code = ? AND id <> ?', [$form['code'], $id])) $errors['code'] = "已经有代号是 {$form['code']} 的表单了。";
    $seen = [];
    foreach ($form['fields'] as $i => $f) {
        if ($f['delete']) continue;
        $why = [];
        if (!preg_match(FORM_FIELD_KEY, $f['key'])) $why[] = '代号用小写英文字母开头，只能有小写字母、数字和 _，例如 name';
        elseif (isset($seen[$f['key']])) $why[] = "代号 {$f['key']} 重复了";
        $seen[$f['key']] = true;
        foreach ($langs as $l) if ($l['enabled'] && $f['label'][$l['code']] === '') $why[] = "请填写{$l['name']}的名称";
        if (max(array_map('mb_strlen', $f['label'])) > 60) $why[] = '名称最多 60 个字';
        if ($why) $errors["row$i"] = implode('；', $why) . '。';
    }
    if ($errors) return page_form($a, $req, $form, $errors);

    // In the order of their numbers; rows with the same number stay in the order they had.
    $fields = array_filter($form['fields'], fn ($f) => !$f['delete']);
    uksort($fields, fn ($x, $y) => [$fields[$x]['sort'], $x] <=> [$fields[$y]['sort'], $y]);
    $id = $a->change(($row ? '修改' : '新增') . "表单 {$form['code']}", function () use ($a, $row, $form, $fields) {
        if ($row) $a->run('UPDATE forms SET code = ?, name = ? WHERE id = ?', [$form['code'], $form['name'], $row['id']]);
        $id = $row ? (int) $row['id'] : $a->run('INSERT INTO forms (code, name) VALUES (?, ?)', [$form['code'], $form['name']]);
        // Nothing else refers to a field: written again, two fields can swap their codes.
        $a->run('DELETE FROM form_fields WHERE form_id = ?', [$id]);
        foreach (array_values($fields) as $n => $f) {
            $field = $a->run('INSERT INTO form_fields (form_id, key, type, required, sort) VALUES (?, ?, ?, ?, ?)', [$id, $f['key'], $f['type'], (int) $f['required'], $n]);
            foreach ($f['label'] as $l => $label) $a->run('INSERT INTO form_field_i18n (field_id, lang, label) VALUES (?, ?, ?)', [$field, $l, $label]);
        }
        return $id;
    });
    // Its messages go with it to a new code: 表单留言 finds them by it.
    if ($row && $row['code'] !== $form['code'] && is_file(own_db($a, 'inbox'))) {
        inbox_query(inbox($a), 'UPDATE messages SET form = ? WHERE form = ?', [$form['code'], $row['code']]);
    }
    $a->flash('ok', '已保存。');
    return Response::redirect("?r=form&id=$id");
}

function do_form_delete(Admin $a, Request $req): Response
{
    $f = $a->one('SELECT id, code, name FROM forms WHERE id = ?', [$req->int('id')]);
    if (!$f) return $a->error(404, '没有这个表单，可能已经删除了。');
    if (in_array($f['code'], theme_refs($a)['forms'], true)) {
        $a->flash('error', "网站模板要用表单 {$f['code']}，不能删除。");
    } else {
        $a->change("删除表单 {$f['code']}", fn () => $a->run('DELETE FROM forms WHERE id = ?', [$f['id']]));
        $a->flash('ok', "已删除表单 {$f['name']}。");
    }
    return list_back('forms', $req);
}
