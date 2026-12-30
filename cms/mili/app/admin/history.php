<?php
// 回收站 and 修改历史. What is deleted in 内容, 单页 and 栏目 waits TRASH_DAYS days in the table history and can be put back as
// it was, with its texts, photos and SEO; and before an entry changes, what it was is kept there too, the last HISTORY_KEEP
// versions of each. The photos such a row shows stay in the media folder (Admin::releaseMedia()). What comes out of a row
// is checked as the form of an entry is: a restored backup may bring rows of anyone's making.
declare(strict_types=1);

const TRASH_DAYS = 30;
const HISTORY_KEEP = 20;
const HISTORY_MAX = 8 << 20; // a row unpacked: a forged backup may bring one that unpacks without end
const UTC_TIME = '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/'; // Admin::time()
// What of an entry a version holds and brings back. Its address, section and status stay as they are now.
const VERSION_KEYS = ['values', 'photos', 'seo', 'date', 'template'];

function history_pack(array $data): string
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    return function_exists('gzdeflate') ? base64_encode((string) gzdeflate($json, 9)) : $json;
}

/** What history_pack() was given; [] when it cannot be read. */
function history_unpack(string $data): array
{
    if (!str_starts_with($data, '{') && function_exists('gzinflate')) $data = (string) @gzinflate((string) base64_decode($data, true), HISTORY_MAX);
    $v = json_decode($data, true, 32);
    return is_array($v) ? $v : [];
}

/** Everything of the entry $id as history keeps it: values by the code of the field and the language ('' for every language), photos by the code of the field. */
function entry_data(Admin $a, int $id): array
{
    $e = $a->one('SELECT * FROM entries WHERE id = ?', [$id]);
    if (!$e) return [];
    $out = array_intersect_key($e, array_flip(['column_id', 'slug', 'status', 'sort', 'date', 'pinned', 'featured', 'template', 'publish_at', 'created_at', 'updated_at'])) + ['values' => [], 'photos' => [], 'seo' => []];
    foreach ($a->all('SELECT f.key, v.lang, v.value FROM entry_values v JOIN model_fields f ON f.id = v.field_id WHERE v.entry_id = ? ORDER BY f.key, v.lang', [$id]) as $v) $out['values'][$v['key']][$v['lang']] = $v['value'];
    foreach ($a->all('SELECT f.key, m.file FROM entry_media em JOIN model_fields f ON f.id = em.field_id JOIN media m ON m.id = em.media_id WHERE em.entry_id = ? ORDER BY f.key, em.sort, m.id', [$id]) as $p) $out['photos'][$p['key']][] = $p['file'];
    foreach ($a->all('SELECT * FROM entry_seo WHERE entry_id = ? ORDER BY lang', [$id]) as $r) $out['seo'][$r['lang']] = array_intersect_key($r, array_flip(SEO_TEXTS));
    return $out;
}

/** The files of the media folder that $data, of entry_data(), shows: its photos, and the pictures and attachments in its texts. */
function entry_data_files(array $data): array
{
    $files = [];
    foreach (is_array($data['photos'] ?? null) ? $data['photos'] : [] as $list) foreach ((array) $list as $f) if (is_string($f)) $files[$f] = true;
    array_walk_recursive($data['values'], function ($v) use (&$files): void {
        if (is_string($v) && str_contains($v, MEDIA_URL)) $files += array_fill_keys(text_media($v), true);
    });
    return array_map('strval', array_keys($files));
}

/** Keeps a row, with the photos $files it shows; its id. */
function history_add(Admin $a, string $kind, int $ref, string $model, string $slug, array $data, array $files, string $reason): int
{
    $id = $a->run('INSERT INTO history (kind, ref, model, slug, data, reason, username, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$kind, $ref, $model, $slug, history_pack($data), $reason, (string) ($a->user['username'] ?? ''), $a->time()]);
    foreach ($files as $f) $a->run('INSERT OR IGNORE INTO history_media (history_id, media_id) SELECT ?, id FROM media WHERE file = ?', [$id, $f]);
    return $id;
}

/**
 * Runs $fn, which changes the entry $id, inside the transaction of the change, and keeps what the entry was when that is
 * something else than before. Returns what $fn does; the ids of photos no longer kept are added to $free, for releaseMedia().
 */
function with_version(Admin $a, int $id, string $reason, Closure $fn, array &$free = []): mixed
{
    $before = entry_data($a, $id);
    $result = $fn();
    if (!$before) return $result; // a new one
    $part = fn (array $d) => array_intersect_key($d, array_flip(VERSION_KEYS));
    if ($part($before) === $part(entry_data($a, $id))) return $result;
    history_add($a, 'version', $id, (string) $a->value('SELECT m.key FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE e.id = ?', [$id]),
        $before['slug'], $before, entry_data_files($before), $reason);
    $old = array_column($a->all("SELECT id FROM history WHERE kind = 'version' AND ref = ? ORDER BY id DESC LIMIT -1 OFFSET " . HISTORY_KEEP, [$id]), 'id');
    array_push($free, ...history_drop($a, $old));
    return $result;
}

/** Deletes rows of history; returns the ids of the photos they showed, for releaseMedia(). */
function history_drop(Admin $a, array $ids): array
{
    if (!$ids) return [];
    $media = [];
    foreach (array_chunk(array_map('intval', $ids), 500) as $some) {
        $in = implode(', ', $some);
        array_push($media, ...array_column($a->all("SELECT DISTINCT media_id FROM history_media WHERE history_id IN ($in)"), 'media_id'));
        $a->run("DELETE FROM history WHERE id IN ($in)"); // history_media goes with it
    }
    return $media;
}

/** Deletes rows of 回收站 for good, and the versions of the entries in them, with the photos nothing else shows. */
function history_purge(Admin $a, array $ids): void
{
    if (!$ids) return;
    $a->db->beginTransaction();
    try {
        $in = implode(', ', array_map(fn ($id) => -(int) $id, $ids));
        $versions = array_column($a->all("SELECT id FROM history WHERE kind = 'version' AND ref IN ($in)"), 'id');
        foreach ($ids as $id) $a->run('DELETE FROM addresses WHERE page = ? OR page LIKE ?', ['t' . (int) $id, 't' . (int) $id . '/%']);
        $files = $a->releaseMedia(history_drop($a, [...$ids, ...$versions]));
        $a->db->commit();
    } catch (Throwable $e) {
        $a->db->rollBack();
        throw $e;
    }
    $a->deleteFiles($files);
}

/**
 * SQLite gives the id of a deleted row to the next new one. So what belongs to an entry or a section by its id goes with
 * it into 回收站, to the row $trash there, and comes back with it: its versions, and the addresses it had (build.php).
 */
function trash_belongings(Admin $a, int $trash, string $page, int $entry): void
{
    mark_addresses($a, $page, "t$trash");
    $a->run("UPDATE history SET ref = ? WHERE kind = 'version' AND ref = ?", [-$trash, $entry]);
    $a->run('DELETE FROM drafts WHERE entry_id = ?', [$entry]);
}

/** Gives the addresses of a page (page_mark()), and of the further pages of its list, to another. */
function mark_addresses(Admin $a, string $from, string $to): void
{
    $a->run('UPDATE addresses SET page = ? || substr(page, ?), now = 0 WHERE page = ? OR page LIKE ?', [$to, strlen($from) + 1, $from, "$from/%"]);
}

function restore_belongings(Admin $a, int $trash, string $page, int $entry): void
{
    mark_addresses($a, "t$trash", $page);
    $a->run("UPDATE history SET ref = ? WHERE kind = 'version' AND ref = ?", [$entry, -$trash]);
}

/** What has been in 回收站 longer than TRASH_DAYS days goes for good, and what was typed and never saved that long ago (jobs.php, and when 回收站 opens). */
function history_expire(Admin $a): void
{
    $since = $a->time(-TRASH_DAYS * 86400);
    history_purge($a, array_column($a->all("SELECT id FROM history WHERE kind <> 'version' AND created_at < ?", [$since]), 'id'));
    $a->run('DELETE FROM drafts WHERE saved_at < ?', [$since]);
}

/** Puts the entry $id, with everything of it, into 回收站, in the transaction of the change that deletes it. */
function trash_entry(Admin $a, int $id, string $model): void
{
    $data = entry_data($a, $id);
    trash_belongings($a, history_add($a, 'entry', $id, $model, $data['slug'], $data, entry_data_files($data), '删除'), "e$id", $id);
    $a->run('DELETE FROM entries WHERE id = ?', [$id]); // its values, photo list and SEO go with it
}

/** Puts the section $id into 回收站, with the content of a single page. It has no other content and no sections below it. */
function trash_column(Admin $a, int $id): void
{
    $c = $a->one('SELECT c.*, m.key AS model, f.file AS cover FROM columns c JOIN models m ON m.id = c.model_id LEFT JOIN media f ON f.id = c.cover_media_id WHERE c.id = ?', [$id]);
    $data = array_diff_key($c, ['id' => 1, 'model_id' => 1, 'cover_media_id' => 1]) + ['i18n' => [], 'entry' => null];
    foreach ($a->all('SELECT * FROM column_i18n WHERE column_id = ? ORDER BY lang', [$id]) as $r) $data['i18n'][$r['lang']] = array_diff_key($r, ['column_id' => 1, 'lang' => 1]);
    $files = $c['cover'] === null ? [] : [$c['cover']];
    $entry = (int) $a->value('SELECT id FROM entries WHERE column_id = ? ORDER BY id LIMIT 1', [$id]); // 0: a list has none left
    if ($entry) {
        $data['entry'] = entry_data($a, $entry);
        array_push($files, ...entry_data_files($data['entry']));
    }
    trash_belongings($a, history_add($a, 'column', $id, $c['model'], $c['slug'], $data, $files, '删除'), "c$id", $entry ?: -1);
    $a->run('DELETE FROM drafts WHERE entry_id = 0 AND column_id = ?', [$id]);
    $a->run('DELETE FROM entries WHERE column_id = ?', [$id]);
    $a->run('DELETE FROM columns WHERE id = ?', [$id]);
}

/**
 * Writes the texts, photos, SEO, date and template of $data (entry_data(), or a forged one) into the entry $id of the model
 * $model: only what its fields take, only photos the media folder has. Returns the ids of the photos it had, for releaseMedia().
 */
function entry_put(Admin $a, int $id, int $model, array $data): array
{
    $langs = array_column($a->languages(), 'code');
    $old = array_column($a->all('SELECT media_id FROM entry_media WHERE entry_id = ?', [$id]), 'media_id');
    $list = fn (string $k) => is_array($data[$k] ?? null) ? $data[$k] : [];
    $date = text_at($data, 'date');
    $template = text_at($data, 'template');
    $a->run('UPDATE entries SET date = ?, template = ? WHERE id = ?', [field_problem(['type' => 'date'], $date) === '' ? $date : '', preg_match('/^[\w-]{0,100}\z/', $template) ? $template : '', $id]);
    foreach (['entry_values', 'entry_media', 'entry_seo'] as $t) $a->run("DELETE FROM $t WHERE entry_id = ?", [$id]);
    foreach (model_fields($a, $model) as $f) {
        if (in_array($f['type'], PHOTO_TYPES, true)) {
            $files = array_values(array_filter((array) ($list('photos')[$f['key']] ?? []), 'is_string'));
            foreach (array_slice($files, 0, $f['type'] === 'image' ? 1 : null) as $n => $file) {
                $media = $a->value('SELECT id FROM media WHERE file = ?', [$file]);
                // A backup may lack the file of a photo only 回收站 showed.
                if ($media && is_file("{$a->paths['media']}/$file")) $a->run('INSERT OR IGNORE INTO entry_media (entry_id, field_id, media_id, sort) VALUES (?, ?, ?, ?)', [$id, $f['id'], $media, $n]);
            }
            continue;
        }
        $values = $list('values')[$f['key']] ?? [];
        foreach (is_array($values) ? $values : [] as $l => $v) {
            if (!is_string($v) || ($l !== '' && !in_array($l, $langs, true))) continue;
            $v = field_input($a->db, $f, $v);
            if ($v !== '' && field_problem($f, $v) === '') $a->run('INSERT INTO entry_values (entry_id, field_id, lang, value) VALUES (?, ?, ?, ?)', [$id, $f['id'], (string) $l, $v]);
        }
    }
    foreach ($list('seo') as $l => $texts) {
        if (!in_array($l, $langs, true) || !is_array($texts)) continue;
        $a->run('INSERT INTO entry_seo (entry_id, lang, ' . implode(', ', SEO_TEXTS) . ') VALUES (?, ?, ?, ?, ?)', [$id, $l, ...seo_texts($texts)]);
    }
    return $old;
}

/** The SEO texts of a language from a file or a row of history, cleaned and cut to what the forms take. */
function seo_texts(array $given): array
{
    return array_map(fn ($k) => mb_substr($k === 'description' ? multi_line(text_at($given, $k)) : one_line(text_at($given, $k)), 0, SEO_MAX[$k]), SEO_TEXTS);
}

/** A free address like $slug, itself when nothing has it. */
function free_slug(Admin $a, string $slug): string
{
    if (!preg_match('/^[a-z0-9-]{1,200}\z/', $slug)) $slug = 'restored';
    return slug_taken($a, $slug, 'entries', 0) || in_array($slug, RESERVED_SLUGS, true) ? copy_slug($a, $slug) : $slug;
}

/** Makes the entry of $data anew in the section $column, last there: the others have closed up since; its id. */
function entry_revive(Admin $a, int $column, int $model, string $slug, array $data): int
{
    $made = text_at($data, 'created_at');
    $due = text_at($data, 'publish_at');
    $row = ['column_id' => $column, 'slug' => $slug,
        'status' => text_at($data, 'status') === 'published' ? 'published' : 'draft', 'pinned' => (int) !empty($data['pinned']), 'featured' => (int) !empty($data['featured']),
        'publish_at' => preg_match(UTC_TIME, $due) ? $due : '', 'created_at' => preg_match(UTC_TIME, $made) ? $made : $a->time(), 'updated_at' => $a->time()];
    $id = $a->run('INSERT INTO entries (' . implode(', ', array_keys($row)) . ', sort) VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ', (SELECT coalesce(max(sort), -1) + 1 FROM entries WHERE column_id = ?))', [...array_values($row), $column]);
    entry_put($a, $id, $model, $data);
    return $id;
}

/** Puts a row of 回收站 back; what to tell the owner about it. Throws UserError when it cannot. */
function trash_restore(Admin $a, array $row): string
{
    $data = history_unpack($row['data']);
    $model = $a->one('SELECT id, kind, name FROM models WHERE key = ?', [$row['model']]);
    if (!$data) throw new UserError("{$row['slug']}：回收站里的这一条已经损坏，还原不了。");
    if (!$model) throw new UserError("{$row['slug']}：它的模型 {$row['model']} 已经删除了，还原不了。");
    if ($row['kind'] === 'entry') {
        if ($model['kind'] !== 'list') throw new UserError("{$row['slug']}：它的模型 {$row['model']} 现在是单页，还原不了。");
        // Back into its section, else the first one that takes it.
        $column = $a->value('SELECT id FROM columns WHERE id = ? AND model_id = ?', [(int) ($data['column_id'] ?? 0), $model['id']])
            ?: (model_columns_open($a, (int) $model['id'])[0] ?? 0);
        if (!$column) throw new UserError("{$row['slug']}：还没有模型是「{$model['name']}」的栏目。请先在「栏目」里新增一个，再还原。");
        $slug = free_slug($a, $row['slug']);
        $id = entry_revive($a, (int) $column, (int) $model['id'], $slug, $data);
        restore_belongings($a, (int) $row['id'], "e$id", $id);
    } else {
        $slug = free_slug($a, $row['slug']);
        $parent = $a->value('SELECT id FROM columns WHERE id = ?', [(int) ($data['parent_id'] ?? 0)]) ?: null;
        $cover = $a->value('SELECT id FROM media WHERE file = ?', [text_at($data, 'cover')]) ?: null;
        $name = fn (string $k) => preg_match('/^[\w-]{0,100}\z/', text_at($data, $k)) ? text_at($data, $k) : '';
        $order = text_at($data, 'list_order');
        $link = jump_problem(text_at($data, 'link')) === '' ? text_at($data, 'link') : '';
        $id = $a->run('INSERT INTO columns (parent_id, model_id, slug, sort, is_page, in_nav, list_template, item_template, per_page, list_order, link, link_new, cover_media_id)
            VALUES (?, ?, ?, (SELECT coalesce(max(sort), -1) + 1 FROM columns WHERE parent_id IS ?), ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$parent, $model['id'], $slug, $parent, (int) !empty($data['is_page']), (int) !empty($data['in_nav']),
                $name('list_template'), $name('item_template'), min(PER_PAGE_MAX, max(0, (int) ($data['per_page'] ?? 0))), isset(LIST_ORDERS[$order]) ? $order : '',
                $link, (int) ($link !== '' && !empty($data['link_new'])), $cover]);
        foreach (array_column($a->languages(), 'code') as $l) {
            $t = is_array($data['i18n'][$l] ?? null) ? $data['i18n'][$l] : [];
            $seo = seo_texts(['title' => $t['seo_title'] ?? '', 'keywords' => $t['seo_keywords'] ?? '', 'description' => $t['seo_description'] ?? '']);
            $a->run('INSERT INTO column_i18n (column_id, lang, name, intro, seo_title, seo_keywords, seo_description) VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, $l, one_line(text_at($t, 'name')), multi_line(text_at($t, 'intro')), ...$seo]);
        }
        $entry = $model['kind'] === 'single' ? entry_revive($a, $id, (int) $model['id'], $slug, is_array($data['entry'] ?? null) ? $data['entry'] : []) : 0;
        restore_belongings($a, (int) $row['id'], "c$id", $entry);
    }
    history_drop($a, [$row['id']]); // its photos are shown again
    return $slug === $row['slug'] ? $slug : "{$row['slug']}（网址名已经被用了，改成 {$slug}）";
}

/** The ids of the sections that take entries of the model $model, in the order of the site. */
function model_columns_open(Admin $a, int $model): array
{
    return array_column(array_filter(column_tree($a), fn ($c) => $c['model_id'] === $model), 'id');
}

// ---- 回收站 ----

/** The parts of 回收站, each with the page of the menu a role needs for it: entries (of one model), pages, columns. */
const TRASH_OF = ['entries' => 'entries', 'pages' => 'pages', 'columns' => 'columns'];


/** The part asked for, and the model for entries: [of, model or null]. */
function trash_asked(Admin $a, Request $req): array
{
    $of = isset(TRASH_OF[$req->get('of')]) ? $req->get('of') : 'entries';
    $models = list_models($a);
    return [$of, $of === 'entries' ? (array_column($models, null, 'key')[$req->get('model')] ?? $models[0] ?? null) : null];
}

/** The rows of 回收站 of a part, the last deleted first. */
function trash_rows(Admin $a, string $of, ?array $model, string $columns = 'h.id'): array
{
    return match ($of) {
        'entries' => $a->all("SELECT $columns FROM history h WHERE h.kind = 'entry' AND h.model = ? ORDER BY h.id DESC", [$model['key'] ?? '']),
        'pages' => $a->all("SELECT $columns FROM history h JOIN models m ON m.key = h.model WHERE h.kind = 'column' AND m.kind = 'single' ORDER BY h.id DESC"),
        // The list 栏目 deletes both; the content of a single page is only for a role that has 单页.
        'columns' => $a->all("SELECT $columns FROM history h LEFT JOIN models m ON m.key = h.model WHERE h.kind = 'column'" . ($a->may('pages') ? '' : " AND coalesce(m.kind, 'list') = 'list'") . ' ORDER BY h.id DESC'),
    };
}

/** How many rows a part of 回收站 has, for the button that opens it. */
function trash_count(Admin $a, string $of, ?array $model = null): int
{
    return count(trash_rows($a, $of, $model));
}

function page_trash(Admin $a, Request $req): Response
{
    history_expire($a);
    [$of, $model] = trash_asked($a, $req);
    [$ids, $pager] = page_rows($req, array_column(trash_rows($a, $of, $model), 'id'));
    $rows = $ids ? $a->all('SELECT * FROM history WHERE id IN (' . implode(', ', $ids) . ') ORDER BY id DESC') : [];
    $order = array_unique([$a->listLang(), Admin::LANG, $a->defaultLang()]);
    foreach ($rows as &$r) {
        $data = history_unpack($r['data']);
        $titles = $r['kind'] === 'entry' ? ($data['values']['title'] ?? []) : array_map(fn ($t) => $t['name'] ?? '', array_filter($data['i18n'] ?? [], 'is_array'));
        $r['title'] = $r['slug'];
        foreach ([...$order, ...array_keys($titles)] as $l) {
            if (!is_string($titles[$l] ?? null) || js_trim($titles[$l]) === '') continue;
            $r['title'] = $titles[$l];
            break;
        }
        $r['left'] = max(0, (int) ceil((strtotime($r['created_at']) + TRASH_DAYS * 86400 - $a->now()) / 86400));
        unset($r['data']);
    }
    unset($r);
    return $a->view('trash', ['of' => $of, 'model' => $model, 'rows' => $rows, 'pager' => $pager, 'days' => TRASH_DAYS,
        'section' => $of === 'entries' && $model ? "entries.{$model['key']}" : $of]);
}

/** 还原 and 彻底删除 of the ticked rows or of one (id), and 清空回收站 (do=empty). */
function do_trash(Admin $a, Request $req): Response
{
    [$of, $model] = trash_asked($a, $req);
    $back = Response::redirect('?' . http_build_query(['r' => 'trash', 'of' => $of] + ($model ? ['model' => $model['key']] : [])));
    $mine = array_column(trash_rows($a, $of, $model), 'id'); // the part whose page the role was checked for, nothing else
    $do = $req->input('do');
    $asked = $do === 'empty' ? $mine : array_map(fn ($v) => is_string($v) ? (int) $v : 0, $req->list('ids') ?: [$req->get('id')]);
    $ids = array_values(array_intersect($mine, $asked));
    if (!$ids) {
        $a->flash('error', $do === 'empty' ? '回收站是空的。' : ($asked && $asked !== [0] ? '勾选的内容已经不在回收站里了。' : '没有勾选内容。先在左边勾选，再点按钮。'));
        return $back;
    }
    $rows = $a->all('SELECT * FROM history WHERE id IN (' . implode(', ', $ids) . ') ORDER BY id');
    $slugs = array_column($rows, 'slug');
    $named = implode('、', array_slice($slugs, 0, 10)) . (count($slugs) > 10 ? ' 等 ' . count($slugs) . ' 条' : '');
    if ($req->input('do') === 'restore') {
        try {
            $done = $a->change("从回收站还原：$named", fn () => array_map(fn ($r) => trash_restore($a, $r), $rows));
        } catch (UserError $e) {
            $a->flash('error', '没有还原。' . $e->getMessage());
            return $back;
        }
        $a->flash('ok', '已还原 ' . implode('、', array_slice($done, 0, 10)) . (count($done) > 10 ? ' 等 ' . count($done) . ' 条' : '') . '。');
        return $back;
    }
    if (!in_array($do, ['delete', 'empty'], true)) return $a->error(400, '没有这个操作。');
    history_purge($a, $ids);
    $a->log('change', "从回收站彻底删除：$named");
    $a->flash('ok', '已彻底删除 ' . count($ids) . ' 条。');
    return $back;
}

// ---- 修改历史 ----

/** The versions of the entry $id, the newest first, for its page. */
function entry_versions(Admin $a, int $id): array
{
    return $id ? $a->all("SELECT id, reason, username, created_at FROM history WHERE kind = 'version' AND ref = ? ORDER BY id DESC", [$id]) : [];
}

/** [the entry, the row of the version] of a request, or the page that says one is gone. */
function asked_version(Admin $a, Request $req): array|Response
{
    $e = entry($a, $req->int('id'));
    $v = $e ? $a->one("SELECT * FROM history WHERE id = ? AND ref = ? AND kind = 'version'", [$req->int('version'), $e['id']]) : null;
    return $v ? [$e, $v] : $a->error(404, '没有这个版本，可能已经删除了。');
}

/** A version beside what the entry is now: the fields that differ, as text. */
function page_entry_version(Admin $a, Request $req): Response
{
    $found = asked_version($a, $req);
    if ($found instanceof Response) return $found;
    [$e, $v] = $found;
    $then = history_unpack($v['data']);
    $now = entry_data($a, (int) $e['id']);
    $plain = fn (array $f, string $t) => $f['type'] === 'richtext' ? html_text($t) : ($f['type'] === 'switch' ? ($t === '1' ? '开' : '关') : $t);
    $names = array_column($a->languages(), 'name', 'code');
    $rows = $photos = [];
    foreach (model_fields($a, (int) $e['model_id']) as $f) {
        if (in_array($f['type'], PHOTO_TYPES, true)) {
            $pair = array_map(fn ($d) => array_values(array_filter((array) ($d['photos'][$f['key']] ?? []), 'is_string')), [$then, $now]);
            if ($pair[0] !== $pair[1]) $photos[] = ['name' => $f['name'], 'then' => $pair[0], 'now' => $pair[1]];
            continue;
        }
        $pair = array_map(fn ($d) => array_filter((array) ($d['values'][$f['key']] ?? []), 'is_string'), [$then, $now]);
        foreach (array_keys($pair[0] + $pair[1]) as $l) {
            [$x, $y] = [$pair[0][$l] ?? '', $pair[1][$l] ?? ''];
            if ($x !== $y) $rows[] = ['name' => $f['name'], 'lang' => $l === '' ? '' : ($names[$l] ?? $l), 'then' => $plain($f, $x), 'now' => $plain($f, $y)];
        }
    }
    $seo = array_filter(is_array($then['seo'] ?? null) ? $then['seo'] : [], 'is_array');
    foreach (['title' => 'SEO 标题', 'keywords' => 'SEO 关键词', 'description' => 'SEO 描述'] as $k => $name) {
        foreach (array_keys($seo + $now['seo']) as $l) {
            [$x, $y] = [text_at($seo[$l] ?? [], $k), $now['seo'][$l][$k] ?? ''];
            if ($x !== $y) $rows[] = ['name' => $name, 'lang' => $names[$l] ?? $l, 'then' => $x, 'now' => $y];
        }
    }
    foreach (['date' => '日期', 'template' => '页面模板'] as $k => $name) {
        if (text_at($then, $k) !== $now[$k]) $rows[] = ['name' => $name, 'lang' => '', 'then' => text_at($then, $k), 'now' => $now[$k]];
    }
    $single = $e['kind'] === 'single';
    return $a->view('entry-version', ['entry' => $e, 'kept' => array_diff_key($v, ['data' => 1]), 'rows' => $rows, 'photos' => $photos, 'single' => $single,
        'section' => $single ? 'pages' : "entries.{$e['model_key']}"]);
}

/** 还原成这一版: the entry as it was then; what it is now becomes a version of its own. */
function do_entry_version(Admin $a, Request $req): Response
{
    $found = asked_version($a, $req);
    if ($found instanceof Response) return $found;
    [$e, $v] = $found;
    $data = history_unpack($v['data']);
    if (!$data) return $a->error(400, '这个版本已经损坏，还原不了。');
    $free = [];
    $files = $a->change("把{$e['model']} {$e['slug']} 还原成以前的版本", function () use ($a, $e, $data, &$free) {
        with_version($a, (int) $e['id'], '还原', function () use ($a, $e, $data, &$free): void {
            array_push($free, ...entry_put($a, (int) $e['id'], (int) $e['model_id'], $data));
            $a->run('UPDATE entries SET updated_at = ? WHERE id = ?', [$a->time(), $e['id']]);
        }, $free);
        $a->run('DELETE FROM drafts WHERE entry_id = ?', [$e['id']]); // typed over what it was before
        return $a->releaseMedia($free);
    });
    $a->deleteFiles($files);
    $a->flash('ok', '已还原成 ' . date('Y-m-d H:i', strtotime($v['created_at'])) . ' 以前的样子。还原前的内容也留在修改历史里。');
    return Response::redirect("?r=entry&id={$e['id']}");
}

/** A rich text as plain text, a line for each paragraph, to compare. */
function html_text(string $html): string
{
    $html = (string) preg_replace(['~<(br|/p|/h\d|/li|/tr|/table|/blockquote|/pre)\b[^>]*>~i', '~<img\b[^>]*\bsrc="([^"]*)"[^>]*>~i', '~<iframe\b[^>]*\bsrc="([^"]*)"[^>]*>~i'], ["$0\n", '[$1]', '[$1]'], $html);
    return trim((string) preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}
