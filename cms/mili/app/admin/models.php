<?php
// 模型: what the entries of each column are made of. A model is a list (entries with a page each, such as products
// or news) or a single page (About us). Its fields are typed (text, rich text, number, date, link, choice, switch,
// photos) and filled in per language, once for every language, or as each entry chooses. The admin never changes the
// database's tables: an entry's values are rows of entry_values (mili/app/migrations/003-models.sql).
declare(strict_types=1);

// The code of a model or field, which templates use: a lowercase letter, then lowercase letters, digits or _.
const FIELD_KEY = '/^[a-z][a-z0-9_]{0,31}$/';
// What [list:…] gives of every entry, and a list's count: a field of that name would hide it. A model's own summary
// and cover may stand in for the built-in ones (render.php, entryField).
const FIELD_KEY_TAKEN = ['id', 'link', 'date', 'scode', 'sortname', 'sortlink', 'piccount', 'prelink', 'pretitle', 'nextlink', 'nexttitle', 'i', 'n'];
const MODEL_KINDS = ['list' => '列表', 'single' => '单页'];
const FIELD_TYPES = [
    'text' => '单行文本', 'textarea' => '多行文本', 'richtext' => '图文', 'number' => '数字', 'date' => '日期',
    'url' => '链接', 'select' => '单选', 'switch' => '开关', 'image' => '一张图片', 'images' => '多张图片',
];
const LANG_MODES = ['each' => '每种语言分别填写', 'shared' => '所有语言用同一个', 'either' => '每条内容自己选'];
// A choice, a switch and photos are the same in every language; rich text is written in each.
const SHARED_TYPES = ['select', 'switch', 'image', 'images'];

/** The codes of fields the theme finds by name (fields.photos) when it uses $model ({id, key}), else []. */
function theme_fields(Admin $a, array $model): array
{
    $refs = theme_refs($a);
    $slugs = array_column($a->all('SELECT slug FROM columns WHERE model_id = ?', [$model['id']]), 'slug');
    return in_array($model['key'], $refs['models'], true) || array_intersect($slugs, $refs['columns']) ? $refs['fields'] : [];
}

function page_models(Admin $a, Request $req): Response
{
    $count = fn (string $sql) => array_column($a->all($sql), 'n', 'model_id');
    $fields = $count('SELECT model_id, count(*) AS n FROM model_fields GROUP BY model_id');
    $columns = $count('SELECT model_id, count(*) AS n FROM columns GROUP BY model_id');
    $entries = $count('SELECT c.model_id, count(*) AS n FROM entries e JOIN columns c ON c.id = e.column_id GROUP BY c.model_id');
    $theme = theme_refs($a)['models'];
    $rows = array_map(fn ($m) => $m + [
        'fields' => $fields[$m['id']] ?? 0,
        'columns' => $columns[$m['id']] ?? 0,
        'entries' => $entries[$m['id']] ?? 0,
        'locked' => in_array($m['key'], $theme, true),
    ], $a->all('SELECT * FROM models ORDER BY sort, id'));
    [$rows, $pager] = page_rows($req, $rows);
    return $a->view('models', ['rows' => $rows, 'pager' => $pager, 'kinds' => MODEL_KINDS]);
}

function page_model(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    $id = $req->int('id');
    $model = $id ? $a->one('SELECT * FROM models WHERE id = ?', [$id]) : null;
    if ($id && !$model) return $a->error(404, '没有这个模型，可能已经删除了。');
    $form ??= ['name' => $model['name'] ?? '', 'key' => $model['key'] ?? '', 'kind' => $model['kind'] ?? 'list',
        'per_page' => (string) (($model['per_page'] ?? 0) ?: ''), 'list_order' => $model['list_order'] ?? ''] + model_templates($model);
    $fields = [];
    if ($model) {
        $theme = theme_fields($a, $model);
        $used = array_column($a->all('SELECT field_id, count(DISTINCT entry_id) AS n FROM (SELECT field_id, entry_id FROM entry_values
            UNION ALL SELECT field_id, entry_id FROM entry_media) GROUP BY field_id'), 'n', 'field_id');
        $all = $a->all('SELECT * FROM model_fields WHERE model_id = ? ORDER BY sort, id', [$id]);
        $movable = array_column(array_filter($all, fn ($f) => $f['key'] !== 'title'), 'id'); // the title stays first
        foreach ($all as $f) {
            $fields[] = $f + [
                'used' => $used[$f['id']] ?? 0,
                'locked' => $f['key'] === 'title' || in_array($f['key'], $theme, true),
                'first' => ($movable[0] ?? null) === $f['id'],
                'last' => end($movable) === $f['id'],
            ];
        }
    }
    [$fields, $pager] = page_rows($req, $fields);
    return $a->view('model', [
        'model' => $model,
        'form' => $form,
        'errors' => $errors,
        'fields' => $fields,
        'pager' => $pager,
        'kinds' => MODEL_KINDS,
        'templates' => theme_page_names($a),
        'orders' => LIST_ORDERS,
        'types' => FIELD_TYPES,
        'modes' => LANG_MODES,
        'columns' => $model ? $a->value('SELECT count(*) FROM columns WHERE model_id = ?', [$id]) : 0,
        'locked' => $model && in_array($model['key'], theme_refs($a)['models'], true), // the theme finds it by code
    ], $errors ? 422 : 200);
}

/**
 * The templates in the form of $model (null: a new one), the theme's generic ones where it has none. Both kinds' are
 * there, so that a new model can change its kind; a single page has one, page_template, kept as its list template.
 */
function model_templates(?array $model): array
{
    $single = ($model['kind'] ?? '') === 'single';
    return [
        'list_template' => ($model && !$single ? $model['list_template'] : '') ?: 'list',
        'item_template' => ($model && !$single ? $model['item_template'] : '') ?: 'item',
        'page_template' => ($single ? $model['list_template'] : '') ?: 'page',
    ];
}

function do_model_save(Admin $a, Request $req): Response
{
    $id = $req->int('id');
    $model = $id ? $a->one('SELECT * FROM models WHERE id = ?', [$id]) : null;
    if ($id && !$model) return $a->error(404, '没有这个模型，可能已经删除了。');
    $columns = $model ? $a->value('SELECT count(*) FROM columns WHERE model_id = ?', [$id]) : 0;
    $form = [
        'name' => one_line($req->input('name')),
        'key' => $model ? $model['key'] : one_line($req->input('key')), // templates find it by this code
        'kind' => $columns ? $model['kind'] : ($req->input('kind') === 'single' ? 'single' : 'list'), // its columns are made for it
    ];
    foreach (model_templates($model) as $k => $now) $form[$k] = one_line($req->input($k)) ?: $now; // not sent: as it is
    [$list, $item] = $form['kind'] === 'single' ? [$form['page_template'], ''] : [$form['list_template'], $form['item_template']];
    $form += $form['kind'] === 'single' ? ['per_page' => '', 'list_order' => ''] : list_settings_input($req);
    $errors = list_settings_problems($form);
    if ($form['name'] === '' || mb_strlen($form['name']) > 20) $errors['name'] = '请填写名称，最多 20 个字，例如 新闻。';
    elseif ($a->value('SELECT count(*) FROM models WHERE name = ? AND id != ?', [$form['name'], $id])) $errors['name'] = '已经有叫这个名字的模型了。';
    if (!$model && !preg_match(FIELD_KEY, $form['key'])) $errors['key'] = '代号以小写字母开头，只能用小写字母、数字和 _，最多 32 个字符，例如 news。';
    elseif (!$model && $a->value('SELECT count(*) FROM models WHERE key = ?', [$form['key']])) $errors['key'] = '这个代号已经被别的模型用了。';
    $templates = theme_pages($a);
    if (!in_array($list, $templates, true)) $errors[$form['kind'] === 'single' ? 'page_template' : 'list_template'] = '请从列表里选择模板。';
    if ($form['kind'] === 'list' && !in_array($item, $templates, true)) $errors['item_template'] = '请从列表里选择模板。';
    if ($errors) return page_model($a, $req, $form, $errors);

    $id = $a->change(($id ? '修改' : '新增') . "模型 {$form['key']}", function () use ($a, $id, $form, $list, $item) {
        if ($id) {
            $a->run('UPDATE models SET name = ?, kind = ?, list_template = ?, item_template = ?, per_page = ?, list_order = ? WHERE id = ?', [$form['name'], $form['kind'], $list, $item, (int) $form['per_page'], $form['list_order'], $id]);
            return $id;
        }
        $id = $a->run('INSERT INTO models (key, name, kind, list_template, item_template, per_page, list_order, sort) VALUES (?, ?, ?, ?, ?, ?, ?, (SELECT coalesce(max(sort), -1) + 1 FROM models))',
            [$form['key'], $form['name'], $form['kind'], $list, $item, (int) $form['per_page'], $form['list_order']]);
        // Every model has a title in every language: the name of an entry in the admin and on the site.
        $a->run("INSERT INTO model_fields (model_id, key, name, type, lang_mode, required, sort) VALUES (?, 'title', '标题', 'text', 'each', 1, -1)", [$id]);
        return $id;
    });
    $a->flash('ok', $model ? '已保存。' : '已新增模型，它已经有标题。接着添加别的字段。');
    return Response::redirect("?r=model&id=$id");
}

function do_model_delete(Admin $a, Request $req): Response
{
    $m = $a->one('SELECT * FROM models WHERE id = ?', [$req->int('id')]);
    if (!$m) return $a->error(404, '没有这个模型，可能已经删除了。');
    if ($a->value('SELECT count(*) FROM columns WHERE model_id = ?', [$m['id']])) {
        $a->flash('error', "还有栏目在用模型 {$m['name']}，先删除这些栏目，或者给它们换模型。");
    } elseif (in_array($m['key'], theme_refs($a)['models'], true)) {
        $a->flash('error', "网站模板要用模型 {$m['key']}，不能删除。");
    } else {
        // No column uses it, so no entry is made of it: only its fields go with it.
        $a->change("删除模型 {$m['key']}", fn () => $a->run('DELETE FROM models WHERE id = ?', [$m['id']]));
        $a->flash('ok', "已删除模型 {$m['name']}。");
    }
    return Response::redirect('?r=models');
}

/** A field with the code and name of its model; null when it is gone. */
function model_field(Admin $a, int $id): ?array
{
    return $a->one('SELECT f.*, m.key AS model_key, m.name AS model_name FROM model_fields f JOIN models m ON m.id = f.model_id WHERE f.id = ?', [$id]);
}

/**
 * Why parts of a field cannot change: every model has the title, the theme finds some fields by code, and the
 * values entries already have would not fit another type or language setting.
 */
function field_locks(Admin $a, array $f): array
{
    return [
        'title' => $f['key'] === 'title',
        'theme' => in_array($f['key'], theme_fields($a, ['id' => $f['model_id'], 'key' => $f['model_key']]), true),
        'filled' => (bool) $a->value('SELECT (SELECT count(*) FROM entry_values WHERE field_id = ?) + (SELECT count(*) FROM entry_media WHERE field_id = ?)', [$f['id'], $f['id']]),
    ];
}

function page_field(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    $id = $req->int('id');
    $field = $id ? model_field($a, $id) : null;
    if ($id && !$field) return $a->error(404, '没有这个字段，可能已经删除了。');
    $model = $a->one('SELECT * FROM models WHERE id = ?', [$field ? $field['model_id'] : $req->int('model')]);
    if (!$model) return $a->error(404, '没有这个模型，可能已经删除了。');
    $form ??= [
        'name' => $field['name'] ?? '',
        'key' => $field['key'] ?? '',
        'type' => $field['type'] ?? 'text',
        'lang_mode' => $field['lang_mode'] ?? 'each',
        'required' => (bool) ($field['required'] ?? false),
        'grp' => $field['grp'] ?? '',
        'help' => $field['help'] ?? '',
        'choices' => implode("\n", field_choices($field['options'] ?? '{}')),
        'label' => array_column($a->all('SELECT lang, label FROM field_i18n WHERE field_id = ?', [$id]), 'label', 'lang'),
    ];
    return $a->view('field', [
        'field' => $field,
        'model' => $model,
        'form' => $form,
        'errors' => $errors,
        'locks' => $field ? field_locks($a, $field) : ['title' => false, 'theme' => false, 'filled' => false],
        'types' => FIELD_TYPES,
        'modes' => LANG_MODES,
        'languages' => $a->languages(),
    ], $errors ? 422 : 200);
}

function do_field_save(Admin $a, Request $req): Response
{
    $id = $req->int('id');
    $field = $id ? model_field($a, $id) : null;
    if ($id && !$field) return $a->error(404, '没有这个字段，可能已经删除了。');
    $model = $a->one('SELECT * FROM models WHERE id = ?', [$field ? $field['model_id'] : $req->int('model')]);
    if (!$model) return $a->error(404, '没有这个模型，可能已经删除了。');
    $langs = array_column($a->languages(), 'code');
    $form = [
        'name' => one_line($req->input('name')),
        'key' => one_line($req->input('key')),
        'type' => $req->input('type'),
        'lang_mode' => $req->input('lang_mode'),
        'required' => $req->input('required') === '1',
        'grp' => one_line($req->input('grp')),
        'help' => one_line($req->input('help')),
        'choices' => multi_line($req->input('choices')),
        'label' => [],
    ];
    foreach ($langs as $l) $form['label'][$l] = one_line($req->list('label')[$l] ?? '');
    // What cannot change keeps its value, whatever the form sends.
    $locks = $field ? field_locks($a, $field) : ['title' => false, 'theme' => false, 'filled' => false];
    if ($locks['title'] || $locks['theme']) $form['key'] = $field['key'];
    if ($locks['title'] || $locks['theme'] || $locks['filled']) [$form['type'], $form['lang_mode']] = [$field['type'], $field['lang_mode']];
    if ($locks['title']) $form['required'] = true;
    if (in_array($form['type'], SHARED_TYPES, true)) $form['lang_mode'] = 'shared';
    elseif ($form['type'] === 'richtext') $form['lang_mode'] = 'each';
    $choices = array_values(array_unique(array_filter(array_map('js_trim', explode("\n", $form['choices'])), fn ($c) => $c !== '')));

    $errors = [];
    if ($form['name'] === '' || mb_strlen($form['name']) > 20) $errors['name'] = '请填写名称，最多 20 个字，例如 发布日期。';
    if (!preg_match(FIELD_KEY, $form['key'])) $errors['key'] = '代号以小写字母开头，只能用小写字母、数字和 _，最多 32 个字符，例如 lead_time。';
    elseif ($form['key'] !== ($field['key'] ?? '') && in_array($form['key'], FIELD_KEY_TAKEN, true)) $errors['key'] = '代号不能用 id、link、date、scode、sortname、sortlink、piccount、prelink、pretitle、nextlink、nexttitle、i、n：模板里它们是每条内容自带的值。';
    elseif ($a->value('SELECT count(*) FROM model_fields WHERE model_id = ? AND key = ? AND id != ?', [$model['id'], $form['key'], $id])) $errors['key'] = '这个代号已经被这个模型的别的字段用了。';
    if (!isset(FIELD_TYPES[$form['type']])) $errors['type'] = '请选择类型。';
    if (!isset(LANG_MODES[$form['lang_mode']])) $errors['lang_mode'] = '请选择各种语言怎么填写。';
    if ($form['grp'] !== '' && !preg_match(FIELD_KEY, $form['grp'])) $errors['grp'] = '分组代号的规则和字段代号一样，例如 specs。不分组就留空。';
    if (mb_strlen($form['help']) > 200) $errors['help'] = '说明最多 200 个字。';
    if ($form['type'] === 'select' && !$choices) $errors['choices'] = '单选至少要有一个选项，每行一个。';
    elseif ($form['type'] === 'select' && (count($choices) > 100 || max(array_map('mb_strlen', $choices)) > 100)) $errors['choices'] = '最多 100 个选项，每个最多 100 个字。';
    foreach ($form['label'] as $l => $label) if (mb_strlen($label) > 100) $errors["label.$l"] = '最多 100 个字。';
    if ($errors) return page_field($a, $req, $form, $errors);

    $options = $form['type'] === 'select' ? json_encode(['choices' => $choices], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : '{}';
    $id = $a->change(($id ? '修改' : '新增') . "{$model['name']}字段 {$form['key']}", function () use ($a, $id, $model, $form, $options, $langs) {
        $row = [$form['key'], $form['name'], $form['type'], $form['lang_mode'], (int) $form['required'], $form['grp'], $form['help'], $options];
        if ($id) {
            $a->run('UPDATE model_fields SET key = ?, name = ?, type = ?, lang_mode = ?, required = ?, grp = ?, help = ?, options = ? WHERE id = ?', [...$row, $id]);
        } else {
            $id = $a->run('INSERT INTO model_fields (key, name, type, lang_mode, required, grp, help, options, model_id, sort)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, (SELECT coalesce(max(sort), -1) + 1 FROM model_fields WHERE model_id = ?))', [...$row, $model['id'], $model['id']]);
        }
        foreach ($langs as $l) {
            db_put($a->db, 'field_i18n', ['field_id' => $id, 'lang' => $l], ['label' => $form['label'][$l]]);
        }
        return $id;
    });
    $a->flash('ok', '已保存。');
    return Response::redirect("?r=model&id={$model['id']}#f$id");
}

function do_field_move(Admin $a, Request $req): Response
{
    $f = model_field($a, $req->int('id'));
    if (!$f) return $a->error(404, '没有这个字段，可能已经删除了。');
    if ($f['key'] !== 'title') {
        $a->change("调整{$f['model_name']}字段 {$f['key']} 的顺序", fn () => $a->move('model_fields', 'id', "model_id = ? AND key != 'title'", [$f['model_id']], (int) $f['id'], $req->int('dir')));
    }
    // Back to the page of the list the field is on now.
    $at = array_search($f['id'], array_column($a->all('SELECT id FROM model_fields WHERE model_id = ? ORDER BY sort, id', [$f['model_id']]), 'id'));
    $page = intdiv((int) $at, PAGE_SIZE) + 1;
    return Response::redirect("?r=model&id={$f['model_id']}" . ($page > 1 ? "&page=$page" : '') . "#f{$f['id']}");
}

function do_field_delete(Admin $a, Request $req): Response
{
    $f = model_field($a, $req->int('id'));
    if (!$f) return $a->error(404, '没有这个字段，可能已经删除了。');
    $locks = field_locks($a, $f);
    if ($locks['title'] || $locks['theme']) {
        $a->flash('error', $locks['title'] ? '标题是每个模型都有的字段，不能删除。' : "网站模板要用字段 {$f['key']}，不能删除。");
        return Response::redirect("?r=model&id={$f['model_id']}");
    }
    $files = $a->change("删除{$f['model_name']}字段 {$f['key']}", function () use ($a, $f) {
        $media = array_column($a->all('SELECT media_id FROM entry_media WHERE field_id = ?', [$f['id']]), 'media_id');
        $a->run('DELETE FROM model_fields WHERE id = ?', [$f['id']]); // and every entry's values and photos in it
        return $a->releaseMedia($media); // kept while it is a column's cover
    });
    $a->deleteFiles($files);
    $a->flash('ok', "已删除字段 {$f['name']}，所有内容里这一项的值也一起删除了。");
    return Response::redirect("?r=model&id={$f['model_id']}");
}
