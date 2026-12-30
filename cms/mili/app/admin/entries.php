<?php
// 产品, 新闻, 案例 …: the entries of one model (?r=entries&model=news) in one list, in site order, with a
// column filter, a search and pages. Each row has the switches 状态, 置顶 and 推荐, its place in its column (排序) and how
// often its page was opened (访问量); the ticked rows can be published, set back to draft, copied or moved to a column of
// the model, or deleted together.
declare(strict_types=1);

const ENTRY_PAGE_SIZES = [20, 50, 100]; // the first is the default
// The switches of a row, each as the log says it: [turned on, turned off]. A single page has only the first (单页).
const ENTRY_SWITCHES = ['status' => ['发布', '设为草稿'], 'pinned' => ['置顶', '取消置顶'], 'featured' => ['推荐', '取消推荐']];
const CONTENT_ICONS = ['product' => 'bag', 'news' => 'news', 'case' => 'case']; // of the models a new site has; another's is file

/** The models whose columns hold entries, in the order of 模型: [{id, key, name}]. */
function list_models(Admin $a): array
{
    return $a->all("SELECT id, key, name FROM models WHERE kind = 'list' ORDER BY sort, id");
}

/** The items of 内容 in the menu after 单页: one per list model, so a model added in 模型 is there at once. */
function content_menu(Admin $a): array
{
    return array_map(fn ($m) => ['key' => "entries.{$m['key']}", 'r' => 'entries', 'q' => ['model' => $m['key']], 'icon' => CONTENT_ICONS[$m['key']] ?? 'file', 'model' => $m['name']], list_models($a));
}

/**
 * The columns of $tree to choose from for the entries of model $id (0: of any list model), each with open: whether it
 * takes them. A column that does not is there only when one below it does, so the tree still reads.
 */
function model_columns(array $tree, int $id): array
{
    $out = [];
    $depth = 0; // a column above the last one kept is kept while it is less deep than this
    foreach (array_reverse($tree) as $c) {
        $open = $id ? $c['model_id'] === $id : $c['kind'] === 'list';
        if (!$open && $c['depth'] >= $depth) continue;
        array_unshift($out, $c + ['open' => $open]);
        $depth = $c['depth'];
    }
    return $out;
}

/** $rows (each with id, column_id, pinned, sort) in site order: 置顶 first, by column in tree order, then as sorted in the column. */
function in_site_order(array $tree, array $rows): array
{
    $rank = array_flip(array_column($tree, 'id'));
    $key = fn ($r) => [-$r['pinned'], $rank[$r['column_id']] ?? PHP_INT_MAX, $r['sort'], $r['id']];
    usort($rows, fn ($x, $y) => $key($x) <=> $key($y));
    return $rows;
}

function page_entries(Admin $a, Request $req): Response
{
    $tree = column_tree($a);
    $models = list_models($a);
    $column = $req->int('column');
    $of = array_column($tree, 'model_id', 'id');
    // The model asked for, else that of the column asked for, else the first.
    $model = array_column($models, null, 'key')[$req->get('model')] ?? array_column($models, null, 'id')[$of[$column] ?? 0] ?? $models[0] ?? ['id' => 0, 'key' => '', 'name' => ''];
    $mine = array_keys($of, $model['id'], true);
    $in = $column ? array_intersect(subtree($tree, $column), $mine) : [];
    if (!$in) [$column, $in] = [0, $mine]; // no column, or one that is gone or holds other content: all of the model's
    $q = mb_substr(one_line($req->get('q')), 0, 100);
    $per = in_array($req->int('per'), ENTRY_PAGE_SIZES, true) ? $req->int('per') : ENTRY_PAGE_SIZES[0];

    $where = 'column_id IN (' . implode(', ', $in ?: [0]) . ')';
    $args = [];
    if ($q !== '') {
        $where .= " AND (slug LIKE ? ESCAPE '\\' OR id IN (SELECT v.entry_id FROM entry_values v JOIN model_fields f ON f.id = v.field_id WHERE f.key = 'title' AND v.value LIKE ? ESCAPE '\\'))";
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $args = [$like, $like];
    }
    $found = in_site_order($tree, $a->all("SELECT id, column_id, pinned, sort FROM entries WHERE $where", $args));
    [$shown, $pager] = page_rows($req, $found, $per);
    $ids = array_column($shown, 'id');

    $list = implode(', ', $ids ?: [0]);
    $titles = $a->names("SELECT v.entry_id, v.lang, v.value FROM entry_values v JOIN model_fields f ON f.id = v.field_id WHERE f.key = 'title' AND v.entry_id IN ($list)");
    $entries = array_column($a->all("SELECT id, column_id, slug, status, publish_at, date, pinned, featured, created_at, updated_at FROM entries WHERE id IN ($list)"), null, 'id');
    $photos = array_column($a->all("SELECT entry_id, count(*) AS n FROM entry_media WHERE entry_id IN ($list) GROUP BY entry_id"), 'n', 'entry_id');
    $columns = array_column($tree, null, 'id');
    $places = []; // 排序: the place of each entry in its column, from 1
    foreach (array_unique(array_column($entries, 'column_id')) as $c) $places += array_flip(column_order($a, $c));
    $rows = [];
    foreach ($ids as $id) {
        $e = $entries[$id];
        $c = $columns[$e['column_id']];
        $rows[] = $e + [
            'title' => $titles[$id] ?? $e['slug'],
            'column' => $c['name'],
            'route' => "{$c['base']}{$e['slug']}/",
            'photos' => $photos[$id] ?? 0,
            'place' => $places[$id] + 1,
        ];
    }
    $views = page_views($a, array_column($rows, 'route', 'id'));
    foreach ($rows as &$r) $r['views'] = $views[$r['id']];
    unset($r);
    return $a->view('entries', [
        'section' => "entries.{$model['key']}", 'model' => $model, 'columns' => model_columns($tree, $model['id']),
        'rows' => $rows, 'column' => $column, 'q' => $q, 'per' => $per, 'sizes' => ENTRY_PAGE_SIZES,
        'pager' => $pager, 'trash' => trash_count($a, 'entries', $model), 'trash_days' => TRASH_DAYS,
    ] + list_langs($a) + transfer_view($req));
}

/** Back to the list as it was: its model, filter, search, page size and page are in the query of every action from it. */
function back_to_entries(Request $req, string $anchor = ''): Response
{
    $keep = array_filter(['model' => $req->get('model'), 'column' => $req->int('column'), 'q' => $req->get('q'), 'per' => $req->int('per'), 'page' => $req->int('page')]);
    return Response::redirect('?' . http_build_query(['r' => 'entries'] + $keep) . $anchor);
}

/** The ids of the entries of a column in the order of the site. */
function column_order(Admin $a, int $column): array
{
    return array_map('intval', array_column($a->all('SELECT id FROM entries WHERE column_id = ? ORDER BY pinned DESC, sort, id', [$column]), 'id'));
}

/**
 * 保存排序: puts each entry whose number was changed (sort[id] is not was[id]) at that place of its column; the others
 * keep their order around it.
 */
function save_entry_order(Admin $a, Request $req): Response
{
    $was = $req->list('was');
    $to = [];
    foreach ($req->list('sort') as $id => $n) {
        if (!is_string($n) || $n === ($was[$id] ?? null)) continue;
        if (!preg_match('/^[1-9][0-9]{0,5}\z/', $n)) {
            $a->flash('error', '排序要填从 1 开始的数字。什么都没有改。');
            return back_to_entries($req);
        }
        $to[(int) $id] = (int) $n;
    }
    $in = implode(', ', array_keys($to) ?: [0]);
    $rows = $a->all("SELECT e.id, e.slug, e.column_id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.kind = 'list' AND e.id IN ($in)");
    if (!$rows) {
        $a->flash('ok', '顺序没有改动。');
        return back_to_entries($req);
    }
    $n = count($rows);
    $named = implode('、', array_slice(array_column($rows, 'slug'), 0, 10)) . ($n > 10 ? " 等 $n 条" : '');
    $a->change("调整内容的顺序：$named", function () use ($a, $rows, $to) {
        foreach (array_unique(array_column($rows, 'column_id')) as $column) {
            $ids = column_order($a, $column);
            $moved = array_intersect_key($to, array_flip($ids));
            asort($moved);
            $ids = array_values(array_diff($ids, array_keys($moved)));
            foreach ($moved as $id => $place) array_splice($ids, $place - 1, 0, [$id]);
            foreach ($ids as $k => $id) $a->run('UPDATE entries SET sort = ? WHERE id = ? AND sort <> ?', [$k, $id, $k]);
        }
    });
    $a->flash('ok', "已保存 $n 条内容的顺序。");
    return back_to_entries($req);
}

function do_entries_batch(Admin $a, Request $req): Response
{
    if ($req->input('do') === 'sort') return save_entry_order($a, $req);
    $ids = array_values(array_unique(array_filter(array_map(fn ($v) => is_string($v) ? (int) $v : 0, $req->list('ids')))));
    $rows = $ids ? in_site_order(column_tree($a), $a->all("SELECT e.id, e.slug, e.status, e.publish_at, e.date, e.column_id, e.pinned, e.sort, c.model_id FROM entries e
        JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.kind = 'list' AND e.id IN (" . implode(', ', $ids) . ')')) : [];
    if (!$rows) {
        $a->flash('error', $ids ? '勾选的内容已经不在了，可能已经删除了。' : '没有勾选内容。先在左边勾选，再点按钮。');
        return back_to_entries($req);
    }
    $n = count($rows);
    $in = implode(', ', array_column($rows, 'id'));
    $slugs = array_column($rows, 'slug');
    $named = implode('、', array_slice($slugs, 0, 10)) . ($n > 10 ? " 等 $n 条" : '');
    switch ($req->input('do')) {
        case 'published':
        case 'draft':
            $status = $req->input('do');
            $todo = array_filter($rows, fn ($r) => $r['status'] !== $status || $r['publish_at'] !== '');
            if ($todo) {
                $a->change(($status === 'published' ? '发布' : '设为草稿') . "：$named", fn () => $a->run(
                    "UPDATE entries SET status = ?, publish_at = '', updated_at = ? WHERE id IN ($in) AND (status != ? OR publish_at != '')", [$status, $a->time(), $status]));
            }
            $a->flash('ok', $status === 'published' ? "已发布 $n 条内容。" : "已把 $n 条内容设为草稿，生成后网站上不再显示。");
            break;
        case 'copy':
        case 'move':
            $copy = $req->input('do') === 'copy';
            $to = $a->one('SELECT id, slug, model_id FROM columns WHERE id = ?', [(int) $req->input('to')]);
            if (!$to && !$copy) {
                $a->flash('error', '请选择要移到哪个栏目。');
                break;
            }
            $other = $to ? count(array_filter($rows, fn ($r) => $r['model_id'] !== $to['model_id'])) : 0;
            if ($other) {
                $a->flash('error', $copy ? "有 $other 条内容的模型和栏目 {$to['slug']} 不同，不能复制过去。什么都没有改。" : "有 $other 条内容的模型和栏目 {$to['slug']} 不同，不能移过去。什么都没有改。");
                break;
            }
            if ($copy) { // each to the end of the column chosen, else of its own
                $a->change("复制内容：$named", function () use ($a, $rows, $to) {
                    foreach ($rows as $r) copy_entry($a, $r, $to['id'] ?? $r['column_id'], copy_slug($a, $r['slug']));
                });
                $a->flash('ok', "已复制 $n 条内容。副本是草稿，排在栏目最后，网站上不显示。");
                break;
            }
            $a->change("把内容移到栏目 {$to['slug']}：$named", function () use ($a, $rows, $to) {
                $sort = (int) $a->value('SELECT coalesce(max(sort), -1) FROM entries WHERE column_id = ?', [$to['id']]);
                foreach ($rows as $r) {
                    if ($r['column_id'] !== $to['id']) $a->run('UPDATE entries SET column_id = ?, sort = ?, updated_at = ? WHERE id = ?', [$to['id'], ++$sort, $a->time(), $r['id']]);
                }
            });
            $a->flash('ok', "已把 $n 条内容移到栏目 {$to['slug']}。");
            break;
        case 'delete':
            $models = array_column(list_models($a), 'key', 'id');
            $a->change("删除内容：$named", function () use ($a, $rows, $models) {
                foreach ($rows as $r) trash_entry($a, (int) $r['id'], $models[$r['model_id']]);
            });
            $a->flash('ok', "已删除 $n 条内容，在回收站里保留 " . TRASH_DAYS . ' 天，可以还原。');
            break;
        default:
            return $a->error(400, '没有这个操作。');
    }
    return back_to_entries($req);
}

/** An entry with the id, code, name (产品, which the messages about it use) and kind of its model. */
function entry(Admin $a, int $id): ?array
{
    return $a->one('SELECT e.*, m.id AS model_id, m.key AS model_key, m.name AS model, m.kind FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE e.id = ?', [$id]);
}

/** A switch of a row: 状态, 置顶 or 推荐 (set) of an entry turned on or off (on); of a single page only 状态. */
function do_entry_set(Admin $a, Request $req): Response
{
    $e = entry($a, $req->int('id'));
    if (!$e) return $a->error(404, '没有这条内容，可能已经删除了。');
    [$set, $on, $single] = [$req->get('set'), $req->int('on') === 1, $e['kind'] === 'single'];
    if (!isset(ENTRY_SWITCHES[$set]) || ($single && $set !== 'status')) return $a->error(400, '没有这个操作。');
    $is = $set === 'status' ? $e['status'] === 'published' : (bool) $e[$set];
    if ($is !== $on) {
        $a->change(ENTRY_SWITCHES[$set][$on ? 0 : 1] . "：{$e['slug']}", fn () => $set === 'status'
            ? $a->run("UPDATE entries SET status = ?, publish_at = '', updated_at = ? WHERE id = ?", [$on ? 'published' : 'draft', $a->time(), $e['id']])
            : $a->run("UPDATE entries SET $set = ? WHERE id = ?", [(int) $on, $e['id']]));
    }
    // admin.js, which has turned the switch already and has the site updated afterwards (do_publish): no message, no new page.
    if ($req->input('defer_build') !== '') return Response::json(['on' => $on] + publish_state($a));
    $a->flash('ok', match ($set) {
        'status' => $on ? "已发布 {$e['slug']}。" : ($single ? "已关闭单页 {$e['slug']}，它的页面和导航里的链接会从网站上去掉。" : "已把 {$e['slug']} 设为草稿，网站上不再显示。"),
        'pinned' => $on ? "已置顶 {$e['slug']}，它在列表里排在最前面。" : "已取消置顶 {$e['slug']}。",
        'featured' => $on ? "已推荐 {$e['slug']}。" : "已取消推荐 {$e['slug']}。",
    });
    if (!$single) return back_to_entries($req, "#e{$e['id']}");
    return Response::redirect('?' . http_build_query(['r' => 'pages'] + array_filter(['q' => $req->get('q'), 'page' => $req->int('page')])) . "#e{$e['id']}");
}

/** The next free address for a copy of an entry: slug-2, slug-3, … */
function copy_slug(Admin $a, string $slug): string
{
    for ($n = 2; slug_taken($a, "$slug-$n", 'entries', 0); $n++);
    return "$slug-$n";
}

/**
 * A draft copy of an entry ({id, date}), last in $column at the address $slug, with its values, 页面模板 and the same photos,
 * neither pinned nor featured; its id. A photo file is deleted only once nothing uses it, so deleting either one keeps
 * the other's.
 */
function copy_entry(Admin $a, array $e, int $column, string $slug): int
{
    $id = $a->run("INSERT INTO entries (column_id, slug, status, date, template, sort, created_at, updated_at)
        VALUES (?, ?, 'draft', ?, (SELECT template FROM entries WHERE id = ?), (SELECT coalesce(max(sort), -1) + 1 FROM entries WHERE column_id = ?), ?, ?)",
        [$column, $slug, $e['date'], $e['id'], $column, $a->time(), $a->time()]);
    $a->run('INSERT INTO entry_values (entry_id, field_id, lang, value) SELECT ?, field_id, lang, value FROM entry_values WHERE entry_id = ?', [$id, $e['id']]);
    $a->run('INSERT INTO entry_media (entry_id, field_id, media_id, sort) SELECT ?, field_id, media_id, sort FROM entry_media WHERE entry_id = ?', [$id, $e['id']]);
    $a->run('INSERT INTO entry_seo (entry_id, lang, title, keywords, description) SELECT ?, lang, title, keywords, description FROM entry_seo WHERE entry_id = ?', [$id, $e['id']]);
    return $id;
}

/** 复制一份, on the page of an entry: a copy in the same column, opened at once. */
function do_entry_copy(Admin $a, Request $req): Response
{
    $e = entry($a, $req->int('id'));
    if (!$e) return $a->error(404, '没有这条内容，可能已经删除了。');
    if ($e['kind'] === 'single') return $a->error(400, '单页不能复制。');
    $slug = copy_slug($a, $e['slug']);
    $id = $a->change("复制了{$e['model']} {$e['slug']}，副本是 $slug", fn () => copy_entry($a, $e, $e['column_id'], $slug));
    $a->flash('ok', "已复制为草稿 {$slug}，网站上不显示。改好网址名和内容，选“发布”再保存。");
    return Response::redirect("?r=entry&id=$id");
}

function do_entry_delete(Admin $a, Request $req): Response
{
    $e = entry($a, $req->int('id'));
    if (!$e) return $a->error(404, '没有这条内容，可能已经删除了。');
    if ($e['kind'] === 'single') return $a->error(400, '单页的内容不能单独删除。要删除单页，请在栏目里删除它。');
    $a->change("删除{$e['model']} {$e['slug']}", fn () => trash_entry($a, (int) $e['id'], $e['model_key']));
    $a->flash('ok', "已删除{$e['model']} {$e['slug']}，在回收站里保留 " . TRASH_DAYS . ' 天，可以还原。');
    return back_to_entries($req);
}
