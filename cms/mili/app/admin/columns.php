<?php
// 栏目: the tree of every column, and the edit page of one. A column has a model (what its entries are made of), a
// slug, optionally a page of its own, the templates of its page and of its entries' pages, a name and an intro in
// every language, and a cover. Its entries are listed on the page of its model, such as 产品 (entries.php). A
// column whose model is a single page (About us) is itself the page: its content is the one entry in it, made when
// the column is saved, and listed on the page 单页 (page_pages below).
declare(strict_types=1);

/**
 * Every column in site order, each with kind (its model's: list, or single for a single page), depth (0 at the top),
 * name (in the default language, else the slug), route (its own page; null when it only groups) and base (the route
 * its entries' pages go below).
 */
function column_tree(Admin $a): array
{
    $names = $a->names('SELECT column_id, lang, name FROM column_i18n');
    $byParent = [];
    foreach ($a->all('SELECT c.*, m.kind FROM columns c JOIN models m ON m.id = c.model_id ORDER BY c.sort, c.id') as $c) $byParent[$c['parent_id'] ?? 0][] = $c;
    $out = [];
    $walk = function (int $parent, int $depth, string $base) use (&$walk, &$out, $byParent, $names) {
        foreach ($byParent[$parent] ?? [] as $c) {
            $route = $c['is_page'] ? "$base{$c['slug']}/" : null;
            $out[] = $c + ['depth' => $depth, 'name' => $names[$c['id']] ?? $c['slug'], 'route' => $route, 'base' => $route ?? $base];
            $walk($c['id'], $depth + 1, $route ?? $base);
        }
    };
    $walk(0, 0, '');
    return $out;
}

/** The ids of column $id and of every column below it; [] when it is not in the tree. */
function subtree(array $tree, int $id): array
{
    $ids = [];
    $depth = null;
    foreach ($tree as $c) {
        if ($depth !== null && $c['depth'] <= $depth) break;
        if ($c['id'] === $id) $depth = $c['depth'];
        if ($depth !== null) $ids[] = $c['id'];
    }
    return $ids;
}

/**
 * The templates of the theme a model or a column can choose for its pages: pages/*.twig, except home (the home page's).
 * list, item and page are the generic ones; a column that chooses none ('') follows its model.
 */
function theme_pages(Admin $a): array
{
    $names = array_map(fn ($f) => basename($f, '.twig'), glob("{$a->paths['template']}/" . $a->theme() . '/pages/*.twig') ?: []);
    return array_values(array_filter($names, fn ($n) => $n !== 'home' && preg_match('/^[a-z0-9_-]+$/', $n)));
}

/**
 * The same with what each is called (theme.json 'pages'), for the lists they are chosen from: by what they are for,
 * [kind => [file => name]], kind being list, item, single, and '' for those the theme gives no name.
 */
function theme_page_names(Admin $a): array
{
    $left = array_flip(theme_pages($a));
    $out = [];
    foreach (theme_page_kinds(theme_json("{$a->paths['template']}/" . $a->theme()), $a->uiLang()) as $kind => $pages) {
        $out[$kind] = array_intersect_key($pages, $left);
        $left = array_diff_key($left, $pages);
    }
    unset($left['search']); // the search page: nothing a column or an entry would choose
    return $out + ['' => array_fill_keys(array_keys($left), '')];
}

/**
 * What the theme finds by name, which renamed or deleted would stop the build: the slugs of columns
 * (column('products'), scode=products, parent=products), the codes of models (entries('product'), model=product) and
 * of fields (fields.photos, [list:price], field=photos) and the codes of forms (form('feedback'), {form feedback}). Labels
 * are not here: one the theme shows may be deleted, and the page then shows its key (Pages::t()).
 * The cms tags are read as the Twig they become (tags.php).
 */
function theme_refs(Admin $a): array
{
    $dir = "{$a->paths['template']}/" . $a->theme();
    $fields = array_column($a->all('SELECT DISTINCT key FROM model_fields ORDER BY key'), 'key'); // [price] in a {list} is one of them
    $files = [];
    foreach (list_files($dir) as $f) if (str_ends_with($f, '.twig')) $files[$f] = (string) file_get_contents("$dir/$f");
    // Reading the tags takes far longer than the files: once for the same files, not on every click (cache.php).
    return cache_remember($a, 'theme-refs', hash('xxh128', json_encode([milicms_version(), $fields, array_map(fn ($s) => hash('xxh128', $s), $files)])),
        fn () => theme_refs_read($files, $fields));
}

/** What theme_refs() gives, read from the files of the theme: [name => text]. */
function theme_refs_read(array $files, array $fields): array
{
    $refs = ['columns' => [], 'models' => [], 'fields' => [], 'forms' => []];
    foreach ($files as $src) {
        try {
            $src = cms_tags($src, $fields);
        } catch (Throwable) {
            // a file with a wrong tag fails the build anyway; its Twig is still read
        }
        foreach (['columns' => '/\bcolumn\(\s*[\'"]([a-z0-9-]+)[\'"]/', 'models' => '/\b(?:entries|fields)\(\s*[\'"]([a-z][a-z0-9_]*)[\'"]|\bmodel: \'([a-z][a-z0-9_]*)\'/',
            'fields' => '/\bfields(?:\.|\[\s*[\'"])([a-z][a-z0-9_]*)|\bfield: \'([a-z][a-z0-9_]*)\'/',
            // {form code=x}, or code=x given to a file it includes: {include custom-form code=x}
            'forms' => '/\bform\(\s*[\'"]([a-z][a-z0-9_-]*)[\'"]|\bcode: \'([a-z][a-z0-9_-]*)\'/'] as $kind => $re) {
            preg_match_all($re, $src, $m);
            foreach (array_slice($m, 1) as $group) array_push($refs[$kind], ...array_filter($group, 'strlen'));
        }
        preg_match_all('/\b(?:scode|parent): \'([a-z0-9,-]+)\'/', $src, $m); // scode=a,b names two columns
        foreach ($m[1] as $list) array_push($refs['columns'], ...array_filter(explode(',', $list), 'strlen'));
        // [list:price], {content:price}: a field, unless it is a name every entry has, such as [list:title]
        preg_match_all('/\bcms_(?:item\(\'(?:list|content)\', [^,]+|page\(\'content\'), \'([a-z][a-z0-9_]*)\'/', $src, $m);
        array_push($refs['fields'], ...array_diff($m[1], CMS_ENTRY_FIELDS, ['i', 'n']));
    }
    return array_map(fn ($v) => array_values(array_unique($v)), $refs);
}

/** The content of each single page, by the id of its column: [column_id => {id, status, date, created_at, updated_at}]. */
function single_pages(Admin $a): array
{
    return array_column($a->all("SELECT e.column_id, e.id, e.status, e.date, e.created_at, e.updated_at FROM entries e JOIN columns c ON c.id = e.column_id
        JOIN models m ON m.id = c.model_id WHERE m.kind = 'single' ORDER BY e.id DESC"), null, 'column_id');
}

/**
 * 单页: the columns whose model is a single page, such as About us, each with its content, the switch that takes it
 * off the site (do_entry_set) and 访问量; q searches their names, titles and slugs.
 */
function page_pages(Admin $a, Request $req): Response
{
    $pages = single_pages($a);
    $q = mb_substr(one_line($req->get('q')), 0, 100);
    $list = implode(', ', array_column($pages, 'id') ?: [0]);
    $titles = $a->names("SELECT v.entry_id, v.lang, v.value FROM entry_values v JOIN model_fields f ON f.id = v.field_id WHERE f.key = 'title' AND v.entry_id IN ($list)");
    $rows = [];
    foreach (column_tree($a) as $c) {
        if ($c['kind'] !== 'single') continue;
        $page = $pages[$c['id']] ?? null;
        $title = $titles[$page['id'] ?? 0] ?? '';
        if ($q === '' || mb_stripos("{$c['name']}\n$title\n{$c['slug']}", $q) !== false) $rows[] = $c + ['page' => $page, 'title' => $title];
    }
    [$rows, $pager] = page_rows($req, $rows);
    $views = page_views($a, array_filter(array_column($rows, 'route', 'id'), fn ($r) => $r !== null));
    foreach ($rows as &$r) $r['views'] = $views[$r['id']] ?? null; // null: it has no page of its own
    unset($r);
    // 新增单页, the tab beside the list, opens a new column of the first single-page model.
    return $a->view('pages', list_langs($a) + transfer_view($req) + ['rows' => $rows, 'pager' => $pager, 'q' => $q, 'trash' => trash_count($a, 'pages'), 'model' => (int) $a->value("SELECT id FROM models WHERE kind = 'single' ORDER BY sort, id LIMIT 1")]);
}

/** 每页条数 and 列表排序 of a form of a model or a column, as sent, cleaned; '' is not set. */
function list_settings_input(Request $req): array
{
    return ['per_page' => preg_replace('/^0+(?=\d)|^0\z/', '', one_line($req->input('per_page'))), 'list_order' => $req->input('list_order')];
}

/** What is wrong with them, as [field => message]. */
function list_settings_problems(array $form): array
{
    $errors = [];
    if ($form['per_page'] !== '' && (!ctype_digit($form['per_page']) || (int) $form['per_page'] < 1 || (int) $form['per_page'] > PER_PAGE_MAX)) $errors['per_page'] = '请填 1 到 ' . PER_PAGE_MAX . ' 的数字，或者留空。';
    if ($form['list_order'] !== '' && !isset(LIST_ORDERS[$form['list_order']])) $errors['list_order'] = '请从列表里选择排序。';
    return $errors;
}

/** 显示语言 above a list (macro list_lang): the languages of the site, and the one the account's lists show. */
function list_langs(Admin $a): array
{
    return ['list_langs' => array_column($a->languages(), 'name', 'code'), 'list_lang' => $a->listLang()];
}

/**
 * 栏目: the tree, where the name (in 显示语言, Admin::listLang()), slug, model, templates and order of every column
 * can be changed in place and saved at once (do_columns_save); $in and $errors are a refused save's, $batch a refused
 * 批量新增's (do_columns_add).
 */
function page_columns(Admin $a, Request $req, array $in = [], array $errors = [], array $batch = []): Response
{
    $tree = column_tree($a);
    $direct = array_column($a->all("SELECT e.column_id, count(*) AS n FROM entries e JOIN columns c ON c.id = e.column_id
        JOIN models m ON m.id = c.model_id WHERE m.kind = 'list' GROUP BY e.column_id"), 'n', 'column_id');
    $of = array_column($tree, 'model_id', 'id');
    $fixed = array_column($a->all('SELECT DISTINCT column_id FROM entries'), 'column_id');
    $pages = single_pages($a);
    $locked = theme_refs($a)['columns'];
    $lang = $a->listLang();
    $names = array_column($a->all('SELECT column_id, name FROM column_i18n WHERE lang = ?', [$lang]), 'name', 'column_id');
    $position = [];
    $top = [];
    $rows = [];
    foreach ($tree as $c) {
        $ids = subtree($tree, $c['id']);
        $parent = $c['parent_id'] ?? 0;
        $top[$c['id']] = $c['parent_id'] === null ? $c['id'] : ($top[$c['parent_id']] ?? $c['id']);
        $position[$parent] = ($position[$parent] ?? 0) + 1;
        $rows[] = $c + [
            // its own and those below it, of the same model: what the list it links to shows (page_entries)
            'entries' => array_sum(array_map(fn ($id) => $of[$id] === $c['model_id'] ? $direct[$id] ?? 0 : 0, $ids)),
            'page' => $pages[$c['id']]['id'] ?? null, // a single page's content
            'off' => ($pages[$c['id']]['status'] ?? '') === 'draft', // switched off in 单页
            'children' => count($ids) - 1,
            'locked' => in_array($c['slug'], $locked, true),
            'fixed' => in_array($c['id'], $fixed, true), // it holds entries, which are made of its model
            'own_name' => $names[$c['id']] ?? '',
            'position' => $position[$parent], // 排序: from 1 among the columns beside it
            'top' => $top[$c['id']], // the top-level column it is in, which folds it away (admin.js)
        ];
    }
    // Every column on one page, not paged: the whole tree is managed in one place.
    return $a->view('columns', [
        'rows' => $rows,
        'parents' => $tree, // 批量新增 can put columns under any of them
        'in' => $in,
        'errors' => $errors,
        'models' => $a->all('SELECT id, name FROM models ORDER BY sort, id'),
        'templates' => theme_page_names($a),
        ...list_langs($a),
        // The dialog of 批量新增: open when asked for (?batch=1, without script) or with something to correct.
        'batch' => $batch + ['open' => $req->int('batch') === 1, 'parent' => 0, 'model' => 0, 'lines' => '', 'errors' => []],
        'import_open' => $req->int('import') === 1, // 导入, without script
        'trash' => trash_count($a, 'columns'), 'trash_days' => TRASH_DAYS,
    ], $errors || $batch ? 422 : 200);
}

function page_column(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    $id = $req->int('id');
    $col = $id ? $a->one('SELECT * FROM columns WHERE id = ?', [$id]) : null;
    if ($id && !$col) return $a->error(404, '没有这个栏目，可能已经删除了。');
    $tree = column_tree($a);
    if ($form === null && $col) $form = column_form($a, $col);
    $form ??= new_column_form($a, $req->int('parent'), $req->int('model')); // a model chosen already, as by 单页's 新增单页
    $own = $col ? subtree($tree, $id) : [];
    $models = $a->all('SELECT id, name, kind FROM models ORDER BY sort, id');
    $kinds = array_column($models, 'kind', 'id');
    $single = ($kinds[$form['model']] ?? '') === 'single';
    // 新增单页: a new column asked for with a single-page model, and only those to choose from.
    $newPage = !$id && $single && ($kinds[$req->int('model')] ?? '') === 'single';
    if ($newPage) $models = array_values(array_filter($models, fn ($m) => $m['kind'] === 'single'));
    return $a->view('column', [
        'new_page' => $newPage,
        'section' => $single ? 'pages' : 'columns',
        'col' => $col,
        'form' => $form,
        'errors' => $errors,
        'parents' => array_values(array_filter($tree, fn ($c) => !in_array($c['id'], $own, true))), // not itself or below it
        'jumps' => array_values(array_filter($tree, fn ($c) => $c['route'] !== null && $c['id'] !== $id)), // what 跳转链接 suggests
        'models' => $models,
        'single' => $single,
        'page' => $col ? (single_pages($a)[$id]['id'] ?? null) : null,
        'has_entries' => $col && $a->value('SELECT count(*) FROM entries WHERE column_id = ?', [$id]),
        'templates' => theme_page_names($a),
        'model_row' => $a->one('SELECT * FROM models WHERE id = ?', [$form['model']]) ?? ['list_template' => '', 'item_template' => '', 'per_page' => 0, 'list_order' => ''],
        'orders' => LIST_ORDERS,
        'locked' => $col && in_array($col['slug'], theme_refs($a)['columns'], true),
        'route' => $col ? (array_column($tree, 'route', 'id')[$id] ?? null) : null,
        'languages' => $a->languages(),
        'covers' => $col ? cover_choices($a, $col, $own) : [],
    ], $errors ? 422 : 200);
}

/**
 * The form of a new column under $parent (0: at the top) of model $model (0: not chosen). It starts like the last column
 * beside it, else with the model and entry template of the one above; with another model chosen, plain.
 */
function new_column_form(Admin $a, int $parent, int $model = 0): array
{
    $like = $a->one('SELECT * FROM columns WHERE parent_id IS ? ORDER BY sort DESC, id DESC LIMIT 1', [$parent ?: null])
        ?? ['is_page' => 1, 'list_template' => ''] + ($a->one('SELECT model_id, item_template FROM columns WHERE id = ?', [$parent]) ?? []);
    if ($model && $model !== (int) ($like['model_id'] ?? 0)) $like = ['model_id' => $model];
    $model = (int) ($like['model_id'] ?? $a->value('SELECT id FROM models ORDER BY sort, id LIMIT 1'));
    return [
        'parent' => $parent,
        'model' => $model,
        'slug' => '',
        // A single page without a page of its own needs a place the theme gives it: a new one has its own page.
        'is_page' => (bool) ($like['is_page'] ?? true) || $a->value('SELECT kind FROM models WHERE id = ?', [$model]) === 'single',
        'in_nav' => (bool) ($like['in_nav'] ?? true),
        'list_template' => $like['list_template'] ?? '',
        'item_template' => $like['item_template'] ?? '',
        'per_page' => (string) (($like['per_page'] ?? 0) ?: ''),
        'list_order' => $like['list_order'] ?? '',
        'link' => '', 'link_new' => false,
        'name' => [], 'intro' => [], 'seo' => [],
        'cover' => '',
    ];
}

/** The photos a column's cover can be: those of the entries in it and below it ($ids), and the cover it has now. */
function cover_choices(Admin $a, array $col, array $ids): array
{
    $rows = $ids ? $a->all('SELECT m.* FROM media m JOIN entry_media em ON em.media_id = m.id JOIN entries e ON e.id = em.entry_id
        WHERE e.column_id IN (' . implode(', ', array_map('intval', $ids)) . ') ORDER BY e.column_id, e.sort, e.id, em.sort') : [];
    if ($col['cover_media_id']) array_unshift($rows, $a->one('SELECT * FROM media WHERE id = ?', [$col['cover_media_id']]));
    return array_values(array_column(array_filter($rows), null, 'id'));
}

/** The edit form of saved column $col as the browser sends it back unchanged, with a name, intro and SEO in every language. */
function column_form(Admin $a, array $col): array
{
    $form = ['parent' => (int) $col['parent_id'], 'model' => (int) $col['model_id'], 'slug' => $col['slug'], 'is_page' => (bool) $col['is_page'],
        'in_nav' => (bool) $col['in_nav'], 'list_template' => $col['list_template'], 'item_template' => $col['item_template'],
        'per_page' => (string) ($col['per_page'] ?: ''), 'list_order' => $col['list_order'], 'link' => $col['link'], 'link_new' => (bool) $col['link_new'],
        'name' => [], 'intro' => [], 'seo' => [], 'cover' => (string) ($col['cover_media_id'] ?? '')];
    foreach ($a->languages() as $l) {
        $form['name'][$l['code']] = $form['intro'][$l['code']] = '';
        foreach (SEO_TEXTS as $k) $form['seo'][$k][$l['code']] = '';
    }
    foreach ($a->all('SELECT * FROM column_i18n WHERE column_id = ?', [$col['id']]) as $t) {
        $form['name'][$t['lang']] = $t['name'];
        $form['intro'][$t['lang']] = $t['intro'];
        foreach (SEO_TEXTS as $k) $form['seo'][$k][$t['lang']] = $t["seo_$k"];
    }
    return $form;
}

/**
 * What is wrong with the form of column $col (null: a new one) in $tree, as [field => message]; a single page's form
 * is first made what a single page is. Shared by the edit page and the list's 保存全部.
 */
function column_problems(Admin $a, ?array $col, array &$form, array $tree): array
{
    $errors = [];
    $id = (int) ($col['id'] ?? 0);
    if ($form['parent'] && (!in_array($form['parent'], array_column($tree, 'id'), true) || in_array($form['parent'], [$id, ...subtree($tree, $id)], true))) {
        $errors['parent'] = '请选择上级栏目。栏目不能放在它自己或它下面的栏目里。';
    }
    $kind = $a->value('SELECT kind FROM models WHERE id = ?', [$form['model']]);
    if (!$kind) $errors['model'] = '请选择模型。';
    // 保存全部 and 批量新增 need 栏目 only: a single page, as it is or becomes, needs 单页 too, as on its own page (menuPages()).
    $was = $id ? $a->value('SELECT m.kind FROM columns c JOIN models m ON m.id = c.model_id WHERE c.id = ?', [$id]) : null;
    if (in_array('single', [$was, $kind], true) && !$a->may('pages')) $errors['model'] = '你的账号不能管理单页，请让管理员来改。';
    // A single page has no entries with pages of their own. Without a page of its own, its content shows where the
    // theme puts it, such as a part of the home page.
    if ($kind === 'single') $form['item_template'] = $form['per_page'] = $form['list_order'] = '';
    // and the admin's folder, by the name it has now (renamed, the admin is at that address)
    $reserved = [...RESERVED_SLUGS, basename(dirname($a->req->script)), ...array_column($a->all('SELECT code FROM languages'), 'code')];
    if ($col && $form['slug'] !== $col['slug'] && in_array($col['slug'], theme_refs($a)['columns'], true)) {
        $errors['slug'] = "网站模板用网址名 {$col['slug']} 找这个栏目，改了网站就生成不了，所以不能改。";
    } elseif (!preg_match(SLUG, $form['slug'])) $errors['slug'] = '网址名只能用小写字母、数字和 -，例如 smart-appliances。';
    elseif (slug_taken($a, $form['slug'], 'columns', $id)) $errors['slug'] = '这个网址名已经被别的栏目或内容用了。';
    elseif (!$form['parent'] && in_array($form['slug'], $reserved, true)) $errors['slug'] = "顶级栏目不能用 {$form['slug']}：网站自己要用 /{$form['slug']}/ 这个地址。";
    // '' follows the model.
    $templates = theme_pages($a);
    if ($form['is_page'] && !in_array($form['list_template'], ['', ...$templates], true)) $errors['list_template'] = '请从列表里选择页面模板。';
    if (!in_array($form['item_template'], ['', ...$templates], true)) $errors['item_template'] = '请从列表里选择详情页模板。';
    if (($problem = jump_problem($form['link'])) !== '') $errors['link'] = $problem;
    return $errors + list_settings_problems($form) + seo_problems($form['seo']);
}

/**
 * Saves the checked form of column $col (null: a new one) with the cover $cover; returns [its id, the files of photos
 * no longer used, the content made for a new single page or null]. Runs inside $a->change().
 */
function write_column(Admin $a, ?array $col, array $form, ?int $cover): array
{
    $id = (int) ($col['id'] ?? 0);
    $parent = $form['parent'] ?: null;
    $row = [$parent, $form['model'], $form['slug'], (int) $form['is_page'], (int) $form['in_nav'], $form['is_page'] ? $form['list_template'] : '', $form['item_template'], (int) $form['per_page'], $form['list_order'], $form['link'], (int) ($form['link'] !== '' && $form['link_new']), $cover];
    // Moved under another column, or new: last there.
    $sort = $col && $col['parent_id'] === $parent ? (int) $col['sort']
        : (int) $a->value('SELECT coalesce(max(sort), -1) + 1 FROM columns WHERE parent_id IS ? AND id != ?', [$parent, $id]);
    if ($id) {
        $a->run('UPDATE columns SET parent_id = ?, model_id = ?, slug = ?, is_page = ?, in_nav = ?, list_template = ?, item_template = ?, per_page = ?, list_order = ?, link = ?, link_new = ?, cover_media_id = ?, sort = ? WHERE id = ?', [...$row, $sort, $id]);
    } else {
        $id = $a->run('INSERT INTO columns (parent_id, model_id, slug, is_page, in_nav, list_template, item_template, per_page, list_order, link, link_new, cover_media_id, sort) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$row, $sort]);
    }
    foreach ($form['name'] as $l => $name) {
        $seo = [];
        foreach (SEO_TEXTS as $k) $seo["seo_$k"] = $form['seo'][$k][$l] ?? '';
        db_put($a->db, 'column_i18n', ['column_id' => $id, 'lang' => $l], ['name' => $name, 'intro' => $form['intro'][$l] ?? ''] + $seo);
    }
    // A single page's content: one entry at the column's address, made with the column's names as its title.
    $made = null;
    if ($a->value('SELECT kind FROM models WHERE id = ?', [$form['model']]) === 'single') {
        $page = $a->value('SELECT id FROM entries WHERE column_id = ?', [$id]);
        if ($page) {
            $a->run('UPDATE entries SET slug = ? WHERE id = ?', [$form['slug'], $page]);
        } else {
            $made = $a->run("INSERT INTO entries (column_id, slug, status, created_at, updated_at) VALUES (?, ?, 'published', ?, ?)", [$id, $form['slug'], $a->time(), $a->time()]);
            $title = $a->value("SELECT id FROM model_fields WHERE model_id = ? AND key = 'title'", [$form['model']]);
            foreach ($form['name'] as $l => $name) {
                if ($title && $name !== '') $a->run('INSERT INTO entry_values (entry_id, field_id, lang, value) VALUES (?, ?, ?, ?)', [$made, $title, $l, $name]);
            }
        }
    }
    return [$id, $a->releaseMedia([$col['cover_media_id'] ?? null]), $made];
}

function do_column_save(Admin $a, Request $req): Response
{
    $id = $req->int('id');
    $col = $id ? $a->one('SELECT * FROM columns WHERE id = ?', [$id]) : null;
    if ($id && !$col) return $a->error(404, '没有这个栏目，可能已经删除了。');
    $tree = column_tree($a);
    $hasEntries = $col && $a->value('SELECT count(*) FROM entries WHERE column_id = ?', [$id]);
    $form = [
        'parent' => (int) $req->input('parent'),
        'model' => $hasEntries ? (int) $col['model_id'] : (int) $req->input('model'), // its entries are made of this one
        'slug' => one_line($req->input('slug')),
        'is_page' => $req->input('is_page') === '1',
        'in_nav' => $req->input('in_nav') === '1',
        'list_template' => $req->input('list_template'),
        'item_template' => $req->input('item_template'),
        ...list_settings_input($req),
        'link' => jump_input(one_line($req->input('link'))),
        'link_new' => $req->input('link_new') === '1',
        'name' => [], 'intro' => [],
        'cover' => $req->input('cover'),
    ];
    foreach (array_column($a->languages(), 'code') as $l) {
        $form['name'][$l] = one_line($req->list('name')[$l] ?? '');
        $form['intro'][$l] = multi_line($req->list('intro')[$l] ?? '');
    }
    $form['seo'] = seo_input($req->list('seo'), array_column($a->languages(), 'code'));
    $errors = column_problems($a, $col, $form, $tree);
    $cover = $col['cover_media_id'] ?? null;
    if ($col) {
        if ($form['cover'] === '') $cover = null;
        elseif (in_array((int) $form['cover'], array_column(cover_choices($a, $col, subtree($tree, $id)), 'id'), true)) $cover = (int) $form['cover'];
        else $errors['cover'] = '请从列表里选择封面图片。';
    }
    $upload = $req->files['cover_file'][0] ?? null;
    if ($upload && $upload['error'] === UPLOAD_ERR_NO_FILE) $upload = null;
    $img = null;
    if (!$errors && $upload) {
        try {
            $img = save_image($upload, $a->paths['media'], $form['slug']);
        } catch (UserError $e) {
            $errors['cover'] = $e->getMessage();
        }
    }
    if ($errors) return page_column($a, $req, $form, $errors);

    try {
        [$id, $files, $made] = $a->change(($id ? '修改' : '新增') . "栏目 {$form['slug']}",
            function () use ($a, $col, $form, $img, $cover) {
                $saved = write_column($a, $col, $form, $img ? $a->addMedia($img) : $cover);
                // Where it leads depends on every other column as well: asked of the site as it is now, or nothing is saved.
                if ($form['link'] !== '' && ($why = load_site($a->db)['lost'][$saved[0]] ?? '') !== '') throw new UserError($why);
                return $saved;
            });
    } catch (UserError $e) {
        if ($img) $a->deleteFiles([$img['file']]);
        return page_column($a, $req, $form, ['link' => $e->getMessage()]);
    } catch (Throwable $e) {
        if ($img) $a->deleteFiles([$img['file']]);
        throw $e;
    }
    $a->deleteFiles($files);
    if ($made && $form['link'] === '') {
        $a->flash('ok', '已保存。现在填写单页的内容。');
        return Response::redirect("?r=entry&id=$made");
    }
    $a->flash('ok', '已保存。');
    return Response::redirect("?r=column&id=$id");
}

/**
 * 保存全部 on the list: the names, slugs, models, templates and order changed there, each column checked as on its own
 * edit page; nothing is saved while anything is wrong.
 */
function do_columns_save(Admin $a, Request $req): Response
{
    $tree = column_tree($a);
    // The names are in the language the list was shown in, whatever 显示语言 is by now.
    $lang = in_array($req->input('names'), array_column($a->languages(), 'code'), true) ? $req->input('names') : $a->listLang();
    $fixed = array_column($a->all('SELECT DISTINCT column_id FROM entries'), 'column_id'); // their entries are made of their model
    $sent = $req->list('col');
    $in = $forms = $errors = $siblings = [];
    foreach ($tree as $c) {
        $siblings[$c['parent_id'] ?? 0][] = $c['id'];
        if (!is_array($sent[$c['id']] ?? null)) continue;
        // Only text, which is also what the list shows again when something is wrong.
        $v = $in[$c['id']] = array_filter($sent[$c['id']], fn ($x, $k) => is_string($x) && in_array($k, ['name', 'slug', 'model', 'list_template', 'item_template', 'sort'], true), ARRAY_FILTER_USE_BOTH);
        $form = $before = column_form($a, $c);
        if (isset($v['name'])) $form['name'][$lang] = one_line($v['name']);
        if (isset($v['slug'])) $form['slug'] = one_line($v['slug']);
        if (isset($v['model']) && !in_array($c['id'], $fixed, true)) $form['model'] = (int) $v['model'];
        foreach (['list_template', 'item_template'] as $k) if (isset($v[$k])) $form[$k] = $v[$k];
        if ($form === $before) continue;
        foreach (column_problems($a, $c, $form, $tree) as $k => $m) $errors["{$c['id']}.$k"] = $m;
        $forms[$c['id']] = [$c, $form];
    }
    // Two columns given the same new address: each is free in the database, but only one can have it.
    $count = array_count_values(array_map(fn ($f) => $f[1]['slug'], $forms));
    foreach ($forms as $id => [$c, $form]) {
        if ($form['slug'] !== $c['slug'] && $count[$form['slug']] > 1) $errors["$id.slug"] ??= '上面不止一个栏目填了这个网址名。';
    }
    // 排序: among the columns beside each other, by the numbers typed in. A column given a smaller number goes before the
    // one that has that number, one given a larger number after it: 1 2 3 with the first made 2 is 2 1 3.
    $sorts = [];
    foreach ($siblings as $ids) {
        $keyed = [];
        foreach ($ids as $pos => $id) {
            $n = trim($in[$id]['sort'] ?? (string) ($pos + 1));
            if (!preg_match('/^\d{1,6}$/', $n)) {
                $errors["$id.sort"] = '排序要填数字，例如 1。';
                $n = (string) ($pos + 1);
            }
            $keyed[] = [(int) $n, (int) $n <=> $pos + 1, $pos, $id];
        }
        sort($keyed);
        if (array_column($keyed, 3) !== $ids) $sorts[] = array_column($keyed, 3);
    }
    if ($errors) return page_columns($a, $req, $in, $errors);
    $back = '?r=columns';
    if (!$forms && !$sorts) {
        $a->flash('ok', '没有修改。');
        return Response::redirect($back);
    }

    $what = array_filter([$forms ? '修改栏目 ' . implode('、', array_map(fn ($f) => $f[1]['slug'], $forms)) : '', $sorts ? '调整栏目顺序' : '']);
    [$files, $made] = $a->change(implode('，', $what), function () use ($a, $forms, $sorts) {
        $files = $made = [];
        foreach ($forms as [$c, $form]) {
            [, $released, $page] = write_column($a, $c, $form, $c['cover_media_id']);
            array_push($files, ...$released);
            if ($page) $made[] = $page;
        }
        foreach ($sorts as $ids) foreach ($ids as $n => $id) $a->run('UPDATE columns SET sort = ? WHERE id = ?', [$n, $id]);
        return [$files, $made];
    });
    $a->deleteFiles($files);
    $a->flash('ok', '已保存。' . ($made ? '新的单页请在「单页」里填写内容。' : ''));
    return Response::redirect($back);
}

/**
 * 批量新增 on the list: one column a line, "名称" or "名称|网址名", all under one parent and of one model (0: like the
 * columns beside them), each otherwise as a column added there on its own page starts. The name goes into every
 * language, so the site still builds; a missing slug is made from an English name, else numbered. All, or none.
 */
function do_columns_add(Admin $a, Request $req): Response
{
    $batch = ['open' => true, 'parent' => (int) $req->input('parent'), 'model' => (int) $req->input('model'), 'lines' => multi_line($req->input('lines')), 'errors' => []];
    // Keyed by line, from 0, so a message names the line the owner sees.
    $lines = array_filter(array_map('js_trim', explode("\n", $batch['lines'])), fn ($l) => $l !== '');
    if (!$lines) $batch['errors'][] = '请填写要新增的栏目，每行一个。';
    elseif (count($lines) > 50) $batch['errors'][] = '一次最多新增 50 个栏目，现在有 ' . count($lines) . ' 行。';
    $tree = column_tree($a);
    $base = array_column($tree, 'slug', 'id')[$batch['parent']] ?? 'column';
    $langs = array_column($a->languages(), 'code');
    $forms = $numbered = $seen = [];
    foreach ($batch['errors'] ? [] : $lines as $i => $line) {
        [$name, $slug] = array_map('js_trim', preg_split('/[|｜]/u', $line, 2)) + [1 => ''];
        if ($slug === '') {
            $slug = preg_match('/^[\x20-\x7e]+$/', $name) ? trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-') : '';
            if ($slug === '') {
                $n = 0;
                do $slug = "$base-" . ++$n; while (isset($seen[$slug]) || slug_taken($a, $slug, 'columns', 0));
                $numbered[] = $slug;
            }
        }
        $form = ['slug' => $slug, 'name' => array_fill_keys($langs, $name), 'intro' => array_fill_keys($langs, '')] + new_column_form($a, $batch['parent'], $batch['model']);
        $problems = column_problems($a, null, $form, $tree);
        // The parent and the model are those of every line: said once.
        foreach (['parent', 'model'] as $k) if (isset($problems[$k])) $batch['errors'][$k] = $problems[$k];
        $problem = $name === '' ? '请写栏目名称。' : ($problems['slug'] ?? $problems['list_template'] ?? $problems['item_template']
            ?? (isset($seen[$slug]) ? "网址名 $slug 和第 {$seen[$slug]} 行重复。" : null));
        if ($problem !== null) $batch['errors'][] = '第 ' . ($i + 1) . " 行：$problem";
        $seen[$slug] ??= $i + 1;
        $forms[] = $form;
    }
    if ($batch['errors']) return page_columns($a, $req, [], [], $batch);

    $slugs = array_column($forms, 'slug');
    $pages = $a->change('批量新增栏目 ' . implode('、', $slugs), function () use ($a, $forms) {
        $pages = 0;
        foreach ($forms as $form) if (write_column($a, null, $form, null)[2]) $pages++;
        return $pages;
    });
    $a->flash('ok', '已新增 ' . count($forms) . ' 个栏目：' . implode('、', $slugs) . '。'
        . ($numbered ? '网址名 ' . implode('、', $numbered) . ' 是自动编的，请在表格里改成有意义的英文。' : '')
        . (count($langs) > 1 ? '各种语言的名称先都是同一个，翻译请点「修改」。' : '')
        . ($pages ? '新的单页请在「单页」里填写内容。' : ''));
    return Response::redirect('?r=columns');
}

/**
 * 导出: the columns as the CSV 导入 takes, on this site or another, as 栏目导入.csv of 生成模板 (app/maker) is. Each
 * row is a column: its slug, the slug above it, its model, names and intros in every language, whether it has a page
 * and is in the navigation, and its templates. Covers, entries and the fields of models stay: the file is the
 * navigation, not the content.
 */
function page_columns_export(Admin $a, Request $req): Response
{
    $data = columns_export_data($a);
    $name = '栏目导出-' . date('Ymd') . '.csv';
    return new Response(200, columns_csv($data['languages'], $data['columns']), ['Content-Type' => 'text/csv; charset=UTF-8',
        'Content-Disposition' => 'attachment; filename="columns-' . date('Ymd') . ".csv\"; filename*=UTF-8''" . rawurlencode($name)]);
}

/** What 导出 writes: the languages of the site and the tree of its columns. */
function columns_export_data(Admin $a): array
{
    $languages = $a->all('SELECT code, name FROM languages ORDER BY is_default DESC, sort, id');
    $texts = [];
    foreach ($a->all('SELECT column_id, lang, name, intro FROM column_i18n ORDER BY lang') as $t) {
        foreach (['name', 'intro'] as $k) if ($t[$k] !== '') $texts[$t['column_id']][$k][$t['lang']] = $t[$k];
    }
    $byParent = [];
    foreach ($a->all('SELECT c.id, c.parent_id, c.slug, c.is_page, c.in_nav, c.list_template, c.item_template, c.per_page, c.list_order, c.link, c.link_new, m.key AS model
        FROM columns c JOIN models m ON m.id = c.model_id ORDER BY c.sort, c.id') as $c) $byParent[$c['parent_id'] ?? 0][] = $c;
    $default = $a->defaultLang();
    $tree = function (int $parent) use (&$tree, $byParent, $texts, $default): array {
        $out = [];
        foreach ($byParent[$parent] ?? [] as $c) {
            $out[] = array_filter(['slug' => $c['slug'], 'model' => $c['model'],
                'name' => $texts[$c['id']]['name'] ?? [$default => $c['slug']], 'intro' => $texts[$c['id']]['intro'] ?? null,
                'is_page' => (bool) $c['is_page'], 'in_nav' => (bool) $c['in_nav'],
                'list_template' => $c['list_template'] ?: null, 'item_template' => $c['item_template'] ?: null,
                'per_page' => $c['per_page'] ?: null, 'list_order' => $c['list_order'] ?: null, 'link' => $c['link'] ?: null,
                'link_new' => $c['link'] === '' ? null : (bool) $c['link_new'], 'children' => $tree($c['id']) ?: null],
                fn ($v) => $v !== null);
        }
        return $out;
    };
    return ['languages' => $languages, 'columns' => $tree(0)];
}

/**
 * The columns of a CSV (导出 CSV): a label people read and, in brackets, the key 导入 reads; a name and an intro for
 * each language of the site.
 */
function columns_csv_head(array $languages): array
{
    $head = ['slug' => '网址名', 'parent' => '上级栏目', 'model' => '模型'];
    foreach (['name' => '名称', 'intro' => '简介'] as $k => $label) {
        foreach ($languages as $l) $head["$k.{$l['code']}"] = "{$label}-{$l['name']}";
    }
    return $head + ['is_page' => '有自己的页面', 'in_nav' => '在导航里', 'list_template' => '列表页模板', 'item_template' => '内容页模板', 'per_page' => '每页条数', 'list_order' => '列表排序', 'link' => '跳转链接', 'link_new' => '新页面打开'];
}

/**
 * 导出 CSV: one row a column, those below one after it with its slug as 上级栏目, for Excel: UTF-8 with the mark Excel
 * needs to read it so. A cell that starts as a formula does (= + - @) gets a ' first, so a spreadsheet shows it as
 * text instead of running it; 导入 takes that ' away again.
 */
function columns_csv(array $languages, array $columns): string
{
    $head = columns_csv_head($languages);
    $out = fopen('php://temp', 'r+');
    fwrite($out, "\xEF\xBB\xBF");
    $put = fn (array $cells) => fputcsv($out, array_map(fn (string $v) => preg_match('/^[=+\-@\t\r]/', $v) ? "'$v" : $v, $cells), ',', '"', '', "\r\n");
    $put(array_map(fn ($k, $label) => "$label($k)", array_keys($head), $head));
    $rows = function (array $columns, string $parent) use (&$rows, $put, $head): void {
        foreach ($columns as $c) {
            $cells = [];
            foreach (array_keys($head) as $key) {
                [$k, $lang] = explode('.', $key, 2) + [1 => null];
                $v = $k === 'parent' ? $parent : ($lang === null ? ($c[$k] ?? '') : ($c[$k][$lang] ?? ''));
                $cells[] = is_bool($v) ? ($v ? '是' : '否') : (string) $v;
            }
            $put($cells);
            $rows($c['children'] ?? [], $c['slug']);
        }
    };
    $rows($columns, '');
    rewind($out);
    return (string) stream_get_contents($out);
}

/**
 * The rows of a CSV of columns, as 导出 CSV writes it and Excel saves it again: UTF-8, or GBK as Excel saves
 * 「CSV（逗号分隔）」 on a Chinese Windows. Each row is a column as a theme's starter has one, without children, with
 * 'line' (its row in Excel) and 'parent' (a slug). The header is read by the keys in brackets, so a column can move or
 * go; it must have slug, model and a name. Returns the rows and the language of the first name in the header.
 */
function columns_csv_rows(string $text): array
{
    $text = (string) preg_replace('/^\xEF\xBB\xBF/', '', $text);
    if (!mb_check_encoding($text, 'UTF-8')) $text = (string) mb_convert_encoding($text, 'UTF-8', 'GB18030');
    $in = fopen('php://temp', 'r+');
    fwrite($in, $text);
    rewind($in);
    $known = ['slug', 'parent', 'model', 'is_page', 'in_nav', 'list_template', 'item_template', 'per_page', 'list_order', 'link', 'link_new'];
    $yes = ['是' => true, '否' => false, '1' => true, '0' => false, 'yes' => true, 'no' => false, 'true' => true, 'false' => false];
    $keys = $labels = $rows = [];
    $line = 0;
    while (($cells = fgetcsv($in, null, ',', '"', '')) !== false) {
        $line++;
        $cells = array_map(fn ($v) => trim((string) preg_replace('/^\'(?=[=+\-@\t\r])/', '', (string) $v)), $cells);
        if (!array_filter($cells, fn ($v) => $v !== '')) continue;
        if (!$keys) {
            foreach ($cells as $i => $cell) {
                if ($cell === '') continue;
                $key = preg_match('/[(（]([^()（）]*)[)）]\s*\z/u', $cell, $m) ? trim($m[1]) : $cell;
                [$k, $lang] = explode('.', $key, 2) + [1 => null];
                $ok = in_array($k, ['name', 'intro'], true) ? $lang !== null && preg_match(LANG_CODE, $lang) : $lang === null && in_array($k, $known, true);
                if (!$ok) throw new UserError("第 {$line} 行：表头「{$cell}」认不出来。表头要和「导出」的一样，括号里是代号，例如 网址名(slug)、名称-简体中文(name.zh)。");
                if (in_array($key, $keys, true)) throw new UserError("表头的 {$key} 写了两次。");
                $keys[$i] = $key;
                $labels[$i] = $cell;
            }
            foreach (['slug' => '网址名(slug)', 'model' => '模型(model)'] as $k => $show) {
                if (!in_array($k, $keys, true)) throw new UserError("表头里没有「{$show}」这一列。");
            }
            if (!preg_grep('/^name\./', $keys)) throw new UserError('表头里没有名称，例如 名称-简体中文(name.zh)。');
            continue;
        }
        $c = ['line' => $line];
        foreach ($keys as $i => $key) {
            $v = $cells[$i] ?? '';
            if ($v === '') continue;
            [$k, $lang] = explode('.', $key, 2) + [1 => null];
            if ($lang !== null) {
                $c[$k][$lang] = $v;
            } elseif (in_array($k, ['is_page', 'in_nav', 'link_new'], true)) {
                $c[$k] = $yes[strtolower($v)] ?? throw new UserError("第 {$line} 行：{$labels[$i]} 要写 是 或 否，现在是 {$v}。");
            } elseif ($k === 'per_page') {
                $c[$k] = ctype_digit($v) ? (int) $v : throw new UserError("第 {$line} 行：{$labels[$i]} 要写数字，现在是 {$v}。");
            } else {
                $c[$k] = $v;
            }
        }
        $rows[] = $c;
    }
    if (!$rows) throw new UserError('文件里没有栏目。');
    return [$rows, substr((string) current(preg_grep('/^name\./', $keys)), 5)];
}

/**
 * 导入 of a CSV: the rows of columns_csv_rows, those above first. A row's 上级栏目 is a row of the file or a column of
 * the site; a column the site has keeps its place. A model a new column needs that the site lacks is made, fields
 * and all, from the starter of a theme in template/ (theme_starter_models). Messages name the row as Excel numbers it.
 */
function import_csv_columns(Admin $a, array $rows, array &$made): void
{
    $file = [];
    foreach ($rows as $r) {
        $at = "第 {$r['line']} 行";
        $slug = (string) ($r['slug'] ?? '');
        if (!preg_match(SLUG, $slug)) throw new UserError("{$at}：网址名「{$slug}」只能用小写字母、数字和 -，例如 news。");
        if (isset($file[$slug])) throw new UserError("{$at}：网址名 {$slug} 和第 {$file[$slug]['line']} 行重复了。");
        if (!($r['name'] ?? null)) throw new UserError("{$at}：没有名称。");
        foreach (['list_template', 'item_template'] as $k) {
            if (!preg_match('/^[a-z0-9_-]*\z/', $r[$k] ?? '')) throw new UserError("{$at}：模板 {$r[$k]} 要写成 pages/ 里的文件名，不带 .twig。");
        }
        $file[$slug] = $r;
    }
    $site = array_column($a->all('SELECT slug FROM columns'), 'slug', 'slug');
    $models = array_column($a->all('SELECT key FROM models'), 'key', 'key');
    $missing = []; // model => the first row that needs it
    foreach ($file as $slug => $r) {
        $at = "第 {$r['line']} 行";
        $parent = $r['parent'] ?? '';
        if ($parent === $slug) throw new UserError("{$at}：上级栏目不能是它自己。");
        if ($parent !== '' && !isset($file[$parent]) && !isset($site[$parent])) throw new UserError("{$at}：上级栏目 {$parent} 文件里和网站里都没有。");
        if (!isset($site[$slug]) && !isset($models[$r['model'] ?? ''])) $missing[$r['model'] ?? ''] ??= $at;
    }
    if ($missing) {
        $starters = theme_starter_models($a);
        foreach ($missing as $key => $at) {
            if (!isset($starters[$key])) throw new UserError("{$at}：模型「{$key}」网站里没有，template 里模板的 starter 里也没有：要写「网站 › 模型」里的代号，或者先在那里新建这个模型。");
        }
        if (!$a->may('models')) throw new UserError('导入要新建模型 ' . implode('、', array_keys($missing)) . '，你的账号不能管理模型。请让管理员导入。');
        $langs = array_column($a->languages(), 'code');
        foreach (array_keys($missing) as $key) {
            [$model, $first] = $starters[$key];
            starter_models($a->db, import_fill_labels([$model], $langs, $first), $made);
        }
    }
    // A single page is of 单页 (column_problems); the change() around this undoes what was made.
    $singles = fn () => (int) $a->value("SELECT count(*) FROM columns c JOIN models m ON m.id = c.model_id WHERE m.kind = 'single'");
    $before = $singles();
    // Those above first: each pass takes the rows whose 上级栏目 is in place; a pass that takes none leaves a circle.
    while ($file) {
        $ready = array_filter($file, fn ($r) => !isset($file[$r['parent'] ?? '']));
        if (!$ready) throw new UserError('第 ' . implode('、', array_column($file, 'line')) . ' 行：上级栏目绕成了一个圈。');
        foreach ($ready as $slug => $r) {
            $at = "第 {$r['line']} 行";
            $parent = ($r['parent'] ?? '') === '' ? null : (int) $a->value('SELECT id FROM columns WHERE slug = ?', [$r['parent']]);
            try {
                starter_columns($a->db, [array_diff_key($r, ['line' => 0, 'parent' => 0])], $parent, $a->time(), $made, $at);
            } catch (UserError $e) {
                $msg = str_replace(["starter：{$at}[0]", 'starter：'], [$at, ''], $e->getMessage());
                throw new UserError(str_starts_with($msg, $at) ? $msg : "{$at}：{$msg}");
            }
            unset($file[$slug]);
        }
    }
    if ($singles() > $before && !$a->may('pages')) throw new UserError('导入的栏目里有单页，你的账号不能管理单页。请让管理员导入。');
}

/**
 * The models the themes of template/ define in their starter, by code, each with the first language of its starter:
 * the site's own theme first, then the others by folder. 导入 makes a model a new column needs from here, such as
 * news of a theme 生成模板 made.
 */
function theme_starter_models(Admin $a): array
{
    $themes = theme_list($a->paths['template']);
    $own = $a->theme();
    if (isset($themes[$own])) $themes = [$own => $themes[$own]] + $themes;
    $out = [];
    foreach ($themes as $t) {
        foreach ((array) ($t['starter']['models'] ?? []) as $m) {
            if (is_array($m) && is_string($m['key'] ?? null)) $out[$m['key']] ??= [$m, (string) ($t['starter']['languages'][0]['code'] ?? '')];
        }
    }
    return $out;
}

/**
 * 导入: the columns of a CSV of 导出 or 生成模板 (栏目导入.csv) that the site lacks, with the models they need; a column
 * the site has keeps what it has, only a name or intro it left empty is filled in (starter_columns). A name the file
 * has not got in a language of the site is the one of the file's first language, and the message says so. All or
 * nothing: the site is checked as a build checks it before anything is kept.
 */
function do_columns_import(Admin $a, Request $req): Response
{
    try {
        $upload = $req->files['file'][0] ?? ['error' => UPLOAD_ERR_NO_FILE];
        $error = (int) $upload['error'];
        if ($error !== UPLOAD_ERR_OK) throw new UserError($error === UPLOAD_ERR_NO_FILE ? '没有选择要导入的文件。' : "上传失败（错误代码 {$error}），请重试。");
        if ((int) $upload['size'] > 2 << 20) throw new UserError('文件太大了：栏目导入文件一般只有几十 KB，请选「导出」或「生成模板」做的 .csv 文件。');
        if (!preg_match('/\.csv\z/i', (string) ($upload['name'] ?? ''))) throw new UserError('这不是栏目导入文件：请选「导出」或「生成模板」做的 .csv 文件，例如 栏目导入.csv。');
        $filled = [];
        [$rows, $first] = columns_csv_rows((string) file_get_contents((string) $upload['tmp_name']));
        $rows = import_fill_names($rows, array_column($a->languages(), 'code'), $first, $filled);
        $made = $a->change('导入栏目', function () use ($a, $rows) {
            $made = [];
            import_csv_columns($a, $rows, $made);
            $site = load_site($a->db);
            $problems = check_site($site);
            foreach (array_intersect(array_column($site['columns'], 'slug', 'id'), array_column($rows, 'slug')) as $id => $slug) if (isset($site['lost'][$id])) $problems[] = "栏目 {$slug} 的跳转链接：{$site['lost'][$id]}";
            if ($problems) throw new UserError("导入后网站还不能生成，什么都没有导入：\n" . implode("\n", array_slice($problems, 0, 12)));
            return $made;
        });
        $a->flash('ok', $made ? '已导入 ' . count($made) . ' 项：' . implode('、', array_slice($made, 0, 12)) . (count($made) > 12 ? '……' : '。')
            . ($filled ? '文件里没有 ' . implode('、', array_keys($filled)) . ' 的名称，先用 ' . implode('、', array_unique($filled)) . ' 的名称代替，翻译请点「修改」。' : '')
            : '网站已经有文件里的全部栏目，没有导入什么。');
    } catch (UserError $e) {
        // The checks of starter_columns speak of the starter of a theme; here it is the file.
        $a->flash('error', one_paragraph(str_replace('starter：', '导入文件：', $e->getMessage())));
    }
    return Response::redirect('?r=columns');
}

/**
 * The columns of an import file, each with a name and intro in every language of the site ($langs): one it lacks
 * is that of the file's first language ($first, else the first it has). $filled gets the languages filled in, each
 * with the language it was filled from.
 */
function import_fill_names(array $columns, array $langs, string $first, array &$filled): array
{
    foreach ($columns as &$c) {
        if (!is_array($c)) continue;
        foreach (['name', 'intro'] as $k) {
            if (!is_array($c[$k] ?? null) || !$c[$k] || array_is_list($c[$k])) continue;
            $src = array_key_exists($first, $c[$k]) ? $first : array_key_first($c[$k]);
            $from = $c[$k][$src];
            if (!is_string($from) || $from === '') continue;
            foreach ($langs as $l) {
                if (($c[$k][$l] ?? '') !== '') continue;
                $c[$k][$l] = $from;
                if ($k === 'name') $filled[$l] = $src;
            }
        }
        if (is_array($c['children'] ?? null)) $c['children'] = import_fill_names($c['children'], $langs, $first, $filled);
    }
    return $columns;
}

/**
 * The models of an import file, each field labelled in every language of the site ($langs), so the site still
 * builds: a label it lacks is that of the file's first language ($first, else the first it has), else the field's name.
 */
function import_fill_labels(array $models, array $langs, string $first): array
{
    foreach ($models as &$m) {
        if (!is_array($m) || !is_array($m['fields'] ?? null)) continue;
        foreach ($m['fields'] as &$f) {
            if (!is_array($f)) continue;
            $label = is_array($f['label'] ?? null) && !array_is_list($f['label']) ? $f['label'] : [];
            $from = $label[$first] ?? reset($label) ?: ($f['name'] ?? '');
            if (!is_string($from) || $from === '') continue;
            foreach ($langs as $l) if (($label[$l] ?? '') === '') $label[$l] = $from;
            $f['label'] = $label;
        }
    }
    return $models;
}

function do_column_delete(Admin $a, Request $req): Response
{
    $c = $a->one('SELECT c.id, c.slug, c.cover_media_id, m.kind FROM columns c JOIN models m ON m.id = c.model_id WHERE c.id = ?', [$req->int('id')]);
    if (!$c) return $a->error(404, '没有这个栏目，可能已经删除了。');
    if (in_array($c['slug'], theme_refs($a)['columns'], true)) {
        $a->flash('error', "网站模板要用栏目 {$c['slug']}，不能删除。");
    } elseif ($a->value('SELECT count(*) FROM columns WHERE parent_id = ?', [$c['id']])
        || ($c['kind'] === 'list' && $a->value('SELECT count(*) FROM entries WHERE column_id = ?', [$c['id']]))) {
        $a->flash('error', "栏目 {$c['slug']} 里面还有子栏目或内容，先把它们移走或删除。");
    } else {
        $a->change("删除栏目 {$c['slug']}", fn () => trash_column($a, (int) $c['id'])); // a single page's content goes with it
        $a->flash('ok', "已删除栏目 {$c['slug']}，在回收站里保留 " . TRASH_DAYS . ' 天，可以还原。');
    }
    return Response::redirect('?r=columns');
}
