<?php
// The edit page of an entry, made from the fields of its model: the texts of every language in tabs, the values for
// every language in a table, then the photos of each image field. The content of a single page (a column whose model
// is a single page, such as About us) is the one entry in its column, edited here too, without a column, address,
// status or date of its own. The entries of each model are listed on its page of the menu, such as 产品
// (entries.php), the single pages on 单页 (columns.php), the models and their fields on 模型 (models.php).
declare(strict_types=1);

const SLUG = '/^[a-z0-9-]+$/';
const PHOTO_TYPES = ['image', 'images']; // fields whose photos are uploaded one by one, not sent with the form

/** The fields of a model in their order, each with the choices of a select. */
function model_fields(Admin $a, int $model): array
{
    return array_map(fn ($f) => $f + ['choices' => field_choices($f['options'])],
        $a->all('SELECT * FROM model_fields WHERE model_id = ? ORDER BY sort, id', [$model]));
}

/** A value from the form, cleaned as its field needs: one line, a textarea's text, filtered rich text (editor.php), a switch as '1' or ''. */
function field_input(PDO $db, array $f, mixed $raw): string
{
    return match ($f['type']) {
        'textarea' => multi_line($raw),
        'richtext' => purify_details(multi_line($raw), $db),
        'switch' => $raw === '1' ? '1' : '',
        default => one_line($raw),
    };
}

// The longest SEO texts of a column's or an entry's page: a title and keywords for one line, a description of a few sentences.
const SEO_MAX = ['title' => 200, 'keywords' => 200, 'description' => 500];

/** The SEO texts of a column's or an entry's form, as sent (seo[title][zh]…), cleaned: [key => [lang => text]] in every language $langs. */
function seo_input(array $sent, array $langs): array
{
    $out = [];
    foreach (SEO_TEXTS as $k) foreach ($langs as $l) {
        $raw = is_array($sent[$k] ?? null) ? $sent[$k][$l] ?? '' : '';
        $out[$k][$l] = $k === 'description' ? multi_line($raw) : one_line($raw);
    }
    return $out;
}

/** The SEO texts that are too long, as [seo.key.lang => message]. */
function seo_problems(array $seo): array
{
    $errors = [];
    foreach ($seo as $k => $texts) foreach ($texts as $l => $v) {
        if (mb_strlen($v) > SEO_MAX[$k]) $errors["seo.$k.$l"] = '最多 ' . SEO_MAX[$k] . ' 个字，现在 ' . mb_strlen($v) . ' 个';
    }
    return $errors;
}

function page_entry(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    $id = $req->int('id');
    $entry = $id ? entry($a, $id) : null;
    if ($id && !$entry) return $a->error(404, '没有这条内容，可能已经删除了。');
    $tree = column_tree($a);
    $home = array_column($tree, null, 'id')[$entry ? $entry['column_id'] : $req->int('column')] ?? null; // where it is, or goes
    // A new entry goes into a column of a list model, which decides its fields: that column is chosen first, among
    // those of the model asked for (新增案例), unless there is only one.
    if (!$entry && ($home === null || $home['kind'] !== 'list')) {
        $asked = array_column(list_models($a), null, 'key')[$req->get('model')] ?? null;
        $columns = model_columns($tree, $asked['id'] ?? 0);
        $open = array_values(array_filter($columns, fn ($c) => $c['open']));
        if (!$asked || count($open) !== 1) {
            return $a->view('entry', ['model' => null, 'entry' => null, 'single' => false, 'home' => null, 'route' => null, 'columns' => $columns, 'asked' => $asked, 'closed' => !$open]
                + ($asked ? ['section' => "entries.{$asked['key']}"] : []));
        }
        $home = $open[0];
    }
    $model = $a->one('SELECT * FROM models WHERE id = ?', [$home['model_id']]);
    $single = $model['kind'] === 'single';
    $fields = model_fields($a, (int) $model['id']);
    // 自动保存: what this account typed here and did not save. It is offered, and with draft=1 it is what the form shows.
    $draft = $form === null ? $a->one('SELECT data, saved_at FROM drafts WHERE user_id = ? AND entry_id = ? AND column_id = ?', [(int) $a->user['id'], $id, $id ? 0 : (int) $home['id']]) : null;
    if ($draft && $req->get('draft') === '1') {
        $form = json_decode($draft['data'], true);
        $form = is_array($form) && is_array($form['f'] ?? null) ? $form : null;
        // A field or a language made since has nothing there.
        foreach ($form === null ? [] : $fields as $f) $form['f'][$f['key']] = ($form['f'][$f['key']] ?? []) + ['mode' => $f['lang_mode'] === 'each' ? 'lang' : 'same'];
        $draft['open'] = $form !== null;
    }
    if ($form === null) {
        $form = ['column' => (int) $home['id'], 'slug' => $entry['slug'] ?? '', 'status' => ($entry['publish_at'] ?? '') !== '' ? 'timed' : ($entry['status'] ?? 'draft'), 'date' => $entry['date'] ?? '',
            'publish_at' => ($entry['publish_at'] ?? '') !== '' ? date('Y-m-d\TH:i', strtotime($entry['publish_at'])) : '',
            'pinned' => (bool) ($entry['pinned'] ?? 0), 'featured' => (bool) ($entry['featured'] ?? 0), 'template' => $entry['template'] ?? '', 'f' => []];
        $keys = array_column($fields, 'key', 'id');
        foreach ($a->all('SELECT field_id, lang, value FROM entry_values WHERE entry_id = ?', [$id]) as $v) {
            if (isset($keys[$v['field_id']])) $form['f'][$keys[$v['field_id']]][$v['lang'] === '' ? 'same' : $v['lang']] = $v['value'];
        }
        foreach ($fields as $f) {
            $v = $form['f'][$f['key']] ?? [];
            // Per language when the field always is, or when this entry filled it in per language.
            $perLang = $f['lang_mode'] === 'each' || ($f['lang_mode'] === 'either' && array_diff_key($v, ['same' => true]));
            $form['f'][$f['key']] = $v + ['mode' => $perLang ? 'lang' : 'same'];
        }
        $form['seo'] = [];
        foreach ($a->all('SELECT * FROM entry_seo WHERE entry_id = ?', [$id]) as $r) foreach (SEO_TEXTS as $k) $form['seo'][$k][$r['lang']] = $r[$k];
    }
    $photos = [];
    foreach ($a->all('SELECT em.field_id, m.* FROM entry_media em JOIN media m ON m.id = em.media_id WHERE em.entry_id = ? ORDER BY em.sort, m.id', [$id]) as $p) {
        $photos[$p['field_id']][] = $p;
    }
    // What stops the build because of this entry: the lines of the content check that name it.
    $problems = [];
    if ($entry && $entry['status'] === 'published') {
        $problems = array_values(array_filter(check_site(load_site($a->db)), fn ($e) => str_contains($e, "{$model['name']} {$entry['slug']} ")));
    }
    $route = $single ? $home['route'] : ($entry ? "{$home['base']}{$entry['slug']}/" : null);
    return $a->view('entry', [
        'entry' => $entry,
        'model' => $model,
        'single' => $single,
        'home' => $home,
        'fields' => $fields,
        'form' => $form,
        'errors' => $errors,
        'problems' => $problems,
        'route' => $route,
        'columns' => $single ? [] : model_columns($tree, (int) $model['id']),
        'languages' => $a->languages(),
        'photos' => $photos,
        'templates' => $single ? [] : theme_page_names($a),
        'template_auto' => $single ? '' : entry_auto_template($a, (int) $home['id'], $model, $entry['slug'] ?? ''),
        'section' => $single ? 'pages' : "entries.{$model['key']}",
        'versions' => entry_versions($a, $id), 'keep' => HISTORY_KEEP, 'trash_days' => TRASH_DAYS,
        'draft' => $draft ? ['time' => $draft['saved_at'], 'open' => $draft['open'] ?? false] : null,
        'auto_build' => $a->config('basic')['auto_build'],
    ], $errors ? 422 : 200);
}

/** The template the page of an entry in column $column is made with while it chooses none (entry_template()). */
function entry_auto_template(Admin $a, int $column, array $model, string $slug): string
{
    $item = (string) $a->value('SELECT item_template FROM columns WHERE id = ?', [$column]) ?: ($model['item_template'] ?: 'item');
    $dir = "{$a->paths['template']}/" . $a->theme();
    return entry_template($dir, '', theme_has($dir, $item) ? $item : 'item', $slug);
}

/** Whose form a request sends: [the entry or null for a new one, its model, the fields of that], or the page that says it is gone. */
function entry_target(Admin $a, Request $req): array|Response
{
    $id = $req->int('id');
    $entry = $id ? entry($a, $id) : null;
    if ($id && !$entry) return $a->error(404, '没有这条内容，可能已经删除了。');
    // The model of the entry, or of the column a new entry's form was opened for: it decides the fields.
    $model = $a->one('SELECT m.* FROM models m JOIN columns c ON c.model_id = m.id WHERE c.id = ?', [$entry ? $entry['column_id'] : $req->int('column')]);
    if (!$model || (!$entry && $model['kind'] !== 'list')) return $a->error(400, '请先选择内容所在的栏目。');
    return [$entry, $model, model_fields($a, (int) $model['id'])];
}

/** The form of an entry as sent, cleaned: [form, errors by field]. Of a new one $entry is null. */
function entry_input(Admin $a, Request $req, ?array $entry, array $model, array $fields): array
{
    $id = (int) ($entry['id'] ?? 0);
    $single = $model['kind'] === 'single';
    $langs = array_column($a->languages(), 'code');
    // A single page stays in its column, at its column's address, on or off the site as 单页 has it (do_entry_set).
    $form = $single ? ['column' => (int) $entry['column_id'], 'slug' => $entry['slug'], 'status' => $entry['status'], 'date' => $entry['date']] : [
        'column' => (int) $req->input('column'),
        'slug' => one_line($req->input('slug')),
        'status' => in_array($req->input('status'), ['published', 'timed'], true) ? $req->input('status') : 'draft',
        'publish_at' => one_line($req->input('publish_at')), // 定时发布: the time at the site, as the box of a browser has it
        'date' => one_line($req->input('date')),
        'pinned' => $req->input('pinned') === '1',
        'featured' => $req->input('featured') === '1',
        'template' => $req->input('template'),
    ];
    $form['f'] = [];
    // A single page's SEO is its column's (栏目设置), as its address is.
    $form['seo'] = $single ? [] : seo_input($req->list('seo'), $langs);
    $errors = seo_problems($form['seo']);
    foreach ($fields as $f) {
        if (in_array($f['type'], PHOTO_TYPES, true)) continue;
        $in = $req->list('f')[$f['key']] ?? [];
        $in = is_array($in) ? $in : [];
        $mode = match ($f['lang_mode']) {
            'each' => 'lang',
            'shared' => 'same',
            default => ($in['mode'] ?? '') === 'lang' ? 'lang' : 'same',
        };
        $v = ['mode' => $mode, 'same' => field_input($a->db, $f, $in['same'] ?? '')];
        foreach ($langs as $l) $v[$l] = field_input($a->db, $f, $in[$l] ?? '');
        $form['f'][$f['key']] = $v;
        foreach ($mode === 'same' ? ['same'] : $langs as $k) {
            $problem = field_problem($f, $v[$k]);
            if ($problem !== '') $errors["f.{$f['key']}" . ($k === 'same' ? '' : ".$k")] = $problem;
        }
    }
    if (!$single) {
        if (!$a->value('SELECT count(*) FROM columns WHERE id = ? AND model_id = ?', [$form['column'], $model['id']])) {
            $errors['column'] = "请选择栏目：只能放在模型是{$model['name']}的栏目里。";
        }
        if (!preg_match(SLUG, $form['slug'])) $errors['slug'] = '网址名只能用小写字母、数字和 -，例如 portable-mini-fan。';
        elseif (slug_taken($a, $form['slug'], 'entries', $id)) $errors['slug'] = '这个网址名已经被别的栏目或内容用了。';
        $problem = field_problem(['type' => 'date'], $form['date']);
        if ($problem !== '') $errors['date'] = $problem;
        // The one it has stays allowed: after a change of theme it may be a page of the theme before.
        if (!in_array($form['template'], ['', $entry['template'] ?? '', ...theme_pages($a)], true)) $errors['template'] = '请从列表里选择页面模板。';
        if ($form['status'] === 'timed') {
            $due = local_time($form['publish_at']);
            if ($due === null) $errors['publish_at'] = '请选择发布的日期和时间。';
            elseif ($due <= $a->now()) $errors['publish_at'] = '发布的时间已经过了，请选以后的时间，或者直接选「发布」。';
        }
    }
    return [$form, $errors];
}

/** The time $text, as an <input type="datetime-local"> sends it (2026-12-30T09:00), of the time zone of the site; null when it is none. */
function local_time(string $text): ?int
{
    $t = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', substr($text, 0, 16));
    return $t && $t->format('Y-m-d\TH:i') === substr($text, 0, 16) ? $t->getTimestamp() : null; // not 31 February
}

/** Writes the form of an entry, of entry_input() without errors, inside a transaction; $id 0 makes a new one. Its id. */
function write_entry(Admin $a, int $id, array $model, array $form, array $fields): int
{
    $single = $model['kind'] === 'single';
    $langs = array_column($a->languages(), 'code');
    if ($single) {
        $a->run('UPDATE entries SET updated_at = ? WHERE id = ?', [$a->time(), $id]);
    } else {
        $old = $id ? $a->one('SELECT column_id, sort FROM entries WHERE id = ?', [$id]) : null;
        // Moved to another column, or new: last there.
        $sort = $old && (int) $old['column_id'] === $form['column'] ? (int) $old['sort']
            : (int) $a->value('SELECT coalesce(max(sort), -1) + 1 FROM entries WHERE column_id = ?', [$form['column']]);
        $due = $form['status'] === 'timed' ? gmdate('Y-m-d\TH:i:s\Z', (int) local_time($form['publish_at'])) : ''; // a draft until then
        $row = [$form['column'], $form['slug'], $form['status'] === 'published' ? 'published' : 'draft', $due, $form['date'], (int) $form['pinned'], (int) $form['featured'], $form['template'], $sort, $a->time()];
        if ($id) $a->run('UPDATE entries SET column_id = ?, slug = ?, status = ?, publish_at = ?, date = ?, pinned = ?, featured = ?, template = ?, sort = ?, updated_at = ? WHERE id = ?', [...$row, $id]);
        else $id = $a->run('INSERT INTO entries (column_id, slug, status, publish_at, date, pinned, featured, template, sort, updated_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$row, $a->time()]);
    }
    // The values of this form, one row per value filled in (lang '' for every language); an empty one has no row.
    $edited = [];
    $values = [];
    foreach ($fields as $f) {
        if (in_array($f['type'], PHOTO_TYPES, true)) continue;
        $edited[] = $f['id'];
        $v = $form['f'][$f['key']];
        foreach ($v['mode'] === 'same' ? ['' => $v['same']] : array_intersect_key($v, array_flip($langs)) as $l => $value) {
            if ($value !== '') $values[] = [$f['id'], (string) $l, $value];
        }
    }
    if ($edited) $a->run('DELETE FROM entry_values WHERE entry_id = ? AND field_id IN (' . implode(', ', array_fill(0, count($edited), '?')) . ')', [$id, ...$edited]);
    foreach ($values as [$field, $l, $value]) {
        $a->run('INSERT INTO entry_values (entry_id, field_id, lang, value) VALUES (?, ?, ?, ?)', [$id, $field, $l, $value]);
    }
    // The SEO of each language with something filled in.
    if (!$single) {
        $a->run('DELETE FROM entry_seo WHERE entry_id = ?', [$id]);
        foreach ($langs as $l) {
            $row = array_map(fn ($k) => $form['seo'][$k][$l], SEO_TEXTS);
            if (implode('', $row) !== '') $a->run('INSERT INTO entry_seo (entry_id, lang, ' . implode(', ', SEO_TEXTS) . ') VALUES (?, ?, ?, ?, ?)', [$id, $l, ...$row]);
        }
    }
    return $id;
}

function do_entry_save(Admin $a, Request $req): Response
{
    $target = entry_target($a, $req);
    if ($target instanceof Response) return $target;
    [$entry, $model, $fields] = $target;
    [$form, $errors] = entry_input($a, $req, $entry, $model, $fields);
    if ($errors) return page_entry($a, $req, $form, $errors);

    [$id, $files] = $a->change(($entry ? '修改' : '新增') . "{$model['name']} {$form['slug']}", function () use ($a, $req, $entry, $model, $form, $fields) {
        $free = [];
        $id = with_version($a, (int) ($entry['id'] ?? 0), '修改', fn () => write_entry($a, (int) ($entry['id'] ?? 0), $model, $form, $fields), $free);
        $a->run('DELETE FROM drafts WHERE user_id = ? AND entry_id = ? AND column_id = ?', draft_key($a, $req, $entry)); // 自动保存: it is saved now
        return [$id, $a->releaseMedia($free)];
    });
    $a->deleteFiles($files);
    $a->flash('ok', '已保存。' . match ($form['status']) {
        'draft' => $model['kind'] === 'single' ? '这个单页的状态是关，网站上不显示。' : '这是草稿，网站上不显示。',
        'timed' => str_replace('T', ' ', $form['publish_at']) . ' 自动发布，那以前网站上不显示。',
        default => '',
    });
    return Response::redirect("?r=entry&id=$id");
}

// ---- 自动保存 and 预览 ----

/** Whose draft a form is: the account, the entry (0: a new one) and, for a new one, the section it was begun in. */
function draft_key(Admin $a, Request $req, ?array $entry): array
{
    return [(int) $a->user['id'], (int) ($entry['id'] ?? 0), $entry ? 0 : $req->int('column')];
}

/** What admin.js sends while a form is being filled in, kept apart from the entry until 保存 (page_entry() offers it); do=drop throws it away. */
function do_entry_autosave(Admin $a, Request $req): Response
{
    $target = entry_target($a, $req);
    if ($target instanceof Response) return $target;
    [$entry, $model, $fields] = $target;
    $key = draft_key($a, $req, $entry);
    if ($req->input('do') === 'drop') {
        $a->run('DELETE FROM drafts WHERE user_id = ? AND entry_id = ? AND column_id = ?', $key);
        return Response::redirect($entry ? "?r=entry&id={$entry['id']}" : "?r=entry&column={$req->int('column')}");
    }
    [$form] = entry_input($a, $req, $entry, $model, $fields);
    db_put($a->db, 'drafts', array_combine(['user_id', 'entry_id', 'column_id'], $key), ['data' => json_encode($form, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 'saved_at' => $a->time()]);
    return Response::json(['saved' => date('H:i', $a->now())]);
}

/**
 * 预览: the page of the entry in one language as the form has it now, made as a build makes it. Nothing is kept: the form is
 * written in a transaction that is taken back. Alone in a sandbox, so a script of the theme reaches nothing of the admin.
 */
function do_entry_preview(Admin $a, Request $req): Response
{
    $target = entry_target($a, $req);
    if ($target instanceof Response) return $target;
    [$entry, $model, $fields] = $target;
    [$form, $errors] = entry_input($a, $req, $entry, $model, $fields);
    // What is not right yet is left out: a preview is for a text half written too.
    foreach (array_keys($errors) as $k) {
        if (preg_match('/^f\.([^.]+)(?:\.(.+))?\z/', $k, $m)) $form['f'][$m[1]][$m[2] ?? 'same'] = '';
    }
    if ($model['kind'] !== 'single') {
        $form = ['status' => 'published', 'pinned' => false] + $form;
        if (isset($errors['slug'])) $form['slug'] = 'preview-' . bin2hex(random_bytes(4));
        if (isset($errors['column'])) $form['column'] = $entry ? (int) $entry['column_id'] : $req->int('column');
        foreach (['date', 'template'] as $k) if (isset($errors[$k])) $form[$k] = '';
    }
    $langs = array_column($a->languages(), null, 'code');
    $lang = isset($langs[$req->input('lang')]) ? $req->input('lang') : $a->defaultLang();
    $title = &$form['f']['title'];
    $any = current(array_filter(array_intersect_key($title, $langs + ['same' => 1]), fn ($v) => $v !== '')) ?: $model['name'];
    foreach (array_keys($title) as $l) if ($l !== 'mode' && $title[$l] === '') $title[$l] = $any;
    unset($title);

    $a->db->beginTransaction();
    try {
        $id = write_entry($a, (int) ($entry['id'] ?? 0), $model, $form, $fields);
        $a->run("UPDATE entries SET status = 'published' WHERE id = ?", [$id]);
        $site = load_site($a->db, !$langs[$lang]['enabled']);
    } finally {
        $a->db->rollBack();
    }
    try {
        $html = render_entry($site, "{$a->paths['template']}/" . $a->theme(), $id, $lang);
    } catch (RuntimeException $e) {
        return $a->error(400, '这一页现在还做不出来：' . $e->getMessage());
    }
    // Its pictures and styles are at the site's address; the admin may be at another (a subdomain, the debugger).
    $site = $a->previewUrl();
    if ($site !== '' && (PHP_SAPI === 'cli-server' || in_array(dirname($req->script), ['/', '\\', '.'], true))) {
        $html = (string) preg_replace('~<head\b[^>]*>~i', '$0<base href="' . esc($site) . '">', $html, 1);
    }
    $note = '<div style="position:fixed;z-index:2147483647;left:50%;bottom:16px;transform:translateX(-50%);padding:8px 18px;border-radius:999px;background:#1d2b4f;color:#fff;font:14px/1.5 system-ui,sans-serif;white-space:nowrap;box-shadow:0 4px 18px rgba(0,0,0,.3);pointer-events:none">'
        . esc(Translator::for($a->uiLang())->message('预览：只有你能看到，还没有保存')) . '</div>';
    $html = stripos($html, '</body>') === false ? $html . $note : substr_replace($html, $note, (int) strripos($html, '</body>'), 0);
    return new Response(200, $html, ['Content-Security-Policy' => 'sandbox allow-scripts allow-popups allow-popups-to-escape-sandbox', 'X-Robots-Tag' => 'noindex']);
}

/** [entry, field] of a photo action: the entry, and an image field of its model; or the error page when one is missing. */
function photo_target(Admin $a, Request $req): array|Response
{
    $e = entry($a, $req->int('id'));
    if (!$e) return $a->error(404, '没有这条内容，可能已经删除了。');
    $f = $a->one("SELECT * FROM model_fields WHERE id = ? AND model_id = ? AND type IN ('image', 'images')", [$req->int('field'), $e['model_id']]);
    if (!$f) return $a->error(404, '没有这个图片项目，可能已经删除了。');
    return [$e, $f];
}

function do_photo_upload(Admin $a, Request $req): Response
{
    $target = photo_target($a, $req);
    if ($target instanceof Response) return $target;
    [$e, $f] = $target;
    $uploads = $req->files['photo'] ?? [];
    if ($f['type'] === 'image') $uploads = array_slice($uploads, 0, 1); // one photo, which a new one replaces
    $saved = 0;
    $watermark = watermark_options($a);
    foreach ($uploads as $upload) {
        try {
            $img = save_image($upload, $a->paths['media'], $e['slug'], null, $watermark);
        } catch (UserError $err) {
            $a->flash('error', "{$upload['name']}：{$err->getMessage()}");
            continue;
        }
        try {
            $files = $a->change("给{$e['model']} {$e['slug']} 上传图片 {$img['file']}", function () use ($a, $e, $f, $img) {
                $free = $f['type'] === 'image' ? array_column($a->all('SELECT media_id FROM entry_media WHERE entry_id = ? AND field_id = ?', [$e['id'], $f['id']]), 'media_id') : [];
                $add = function () use ($a, $e, $f, $img): void {
                    if ($f['type'] === 'image') $a->run('DELETE FROM entry_media WHERE entry_id = ? AND field_id = ?', [$e['id'], $f['id']]);
                    $sort = (int) $a->value('SELECT coalesce(max(sort), -1) + 1 FROM entry_media WHERE entry_id = ? AND field_id = ?', [$e['id'], $f['id']]);
                    $a->run('INSERT INTO entry_media (entry_id, field_id, media_id, sort) VALUES (?, ?, ?, ?)', [$e['id'], $f['id'], $a->addMedia($img), $sort]);
                };
                // One more photo loses nothing: only one that is replaced makes a version.
                $free ? with_version($a, (int) $e['id'], '换图片', $add, $free) : $add();
                return $a->releaseMedia($free); // kept while it is a column's cover
            });
        } catch (Throwable $err) {
            $a->deleteFiles([$img['file']]);
            throw $err;
        }
        $a->deleteFiles($files);
        $saved++;
    }
    if (!$uploads) $a->flash('error', '没有选择图片。');
    // The admin's script sends one photo per request, so name it rather than repeat "1 photo" for each.
    if ($saved) $a->flash('ok', count($uploads) === 1 ? "已上传 {$uploads[0]['name']}。" : "上传了 $saved 张图片。");
    return Response::redirect("?r=entry&id={$e['id']}#f-{$f['key']}");
}

function do_photo_move(Admin $a, Request $req): Response
{
    $target = photo_target($a, $req);
    if ($target instanceof Response) return $target;
    [$e, $f] = $target;
    $a->change("调整{$e['model']} {$e['slug']} 的图片顺序", fn () => $a->move('entry_media', 'media_id', 'entry_id = ? AND field_id = ?', [$e['id'], $f['id']], $req->int('media'), $req->int('dir')));
    return Response::redirect("?r=entry&id={$e['id']}#f-{$f['key']}");
}

function do_photo_delete(Admin $a, Request $req): Response
{
    $target = photo_target($a, $req);
    if ($target instanceof Response) return $target;
    [$e, $f] = $target;
    $media = $req->int('media');
    $files = $a->change("删除{$e['model']} {$e['slug']} 的一张图片", function () use ($a, $e, $f, $media) {
        $free = [$media];
        with_version($a, (int) $e['id'], '删除图片', fn () => $a->run('DELETE FROM entry_media WHERE entry_id = ? AND field_id = ? AND media_id = ?', [$e['id'], $f['id'], $media]), $free);
        return $a->releaseMedia($free); // kept while it is a column's cover
    });
    $a->deleteFiles($files);
    $a->flash('ok', '图片已删除。');
    return Response::redirect("?r=entry&id={$e['id']}#f-{$f['key']}");
}
