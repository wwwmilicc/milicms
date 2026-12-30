<?php
// 回收站, 修改历史, 自动保存, 预览 and 定时发布 (mili/app/admin/history.php, jobs.php, entry.php). Uses Browser, admin_browser()
// and entry_form() of the other tests.

/** Everything of the entry $slug that its page shows, without the times of its rows. */
function entry_whole(Admin $a, string $slug): array
{
    return array_diff_key(entry_data($a, (int) $a->value('SELECT id FROM entries WHERE slug = ?', [$slug])), ['updated_at' => 1, 'sort' => 1]);
}

test('回收站: a deleted product comes back as it was, with its photos, SEO and versions; an address taken since gets another; emptying it deletes for good', function () {
    $b = admin_browser('trash');
    $a = $b->admin;
    same(303, $b->post('build')->status);
    $p = $a->one("SELECT e.id, e.slug FROM entries e WHERE status = 'published' AND EXISTS (SELECT 1 FROM entry_media WHERE entry_id = e.id) ORDER BY id LIMIT 1");
    $form = entry_form($a, (int) $p['id']);
    $form['f']['title']['en'] = 'Before the bin';
    $form['seo']['title']['en'] = 'SEO before the bin';
    same(303, $b->post('entry', ['id' => $p['id']], $form)->status, $b->flashes());
    $was = entry_whole($a, $p['slug']);
    ok($was['photos'] && ($was['seo']['en']['title'] ?? '') === 'SEO before the bin', 'nothing to compare');
    $page = $a->paths['out'] . '/' . product_pages($a->db, $p['slug'])[0];
    $versions = count(entry_versions($a, (int) $p['id']));
    same(1, $versions);

    same(303, $b->post('entry.delete', ['id' => $p['id']])->status);
    ok(str_contains($b->flashes(), '在回收站里保留 30 天'), 'no word about the bin');
    ok(!is_file($page) && !$a->value('SELECT 1 FROM entries WHERE slug = ?', [$p['slug']]), 'it is still there');
    ok(str_contains($b->get('entries', ['model' => 'product'])->body, '回收站 <span class="count">1</span>'), 'the list does not count the bin');
    $list = $b->get('trash', ['of' => 'entries', 'model' => 'product'])->body;
    ok(str_contains($list, 'Before the bin') || str_contains($list, $p['slug']), 'the bin does not show it');
    ok(str_contains($list, '30 天'), 'the bin does not say how long');

    // A new entry takes the id SQLite has free again: it has no history of the old one.
    $new = $form;
    $new['slug'] = 'takes-the-id';
    same(303, $b->post('entry', ['column' => $form['column']], $new)->status, $b->flashes());
    $id = (int) $a->value("SELECT id FROM entries WHERE slug = 'takes-the-id'");
    same([], entry_versions($a, $id), 'a new entry has the versions of a deleted one');

    $row = (int) $a->value("SELECT id FROM history WHERE kind = 'entry'");
    same(303, $b->post('trash', ['of' => 'entries', 'model' => 'product'], ['do' => 'restore', 'ids' => [$row]])->status);
    ok(str_contains($b->flashes(), "已还原 {$p['slug']}。"), 'no word that it is back');
    same($was, entry_whole($a, $p['slug']));
    ok(is_file($page), 'its page is not back');
    same($versions, count(entry_versions($a, (int) $a->value('SELECT id FROM entries WHERE slug = ?', [$p['slug']]))), 'its versions are lost');
    same(0, trash_count($a, 'entries', ['key' => 'product']));

    // Its address is taken meanwhile: it comes back beside.
    same(303, $b->post('entry.delete', ['id' => $a->value('SELECT id FROM entries WHERE slug = ?', [$p['slug']])])->status);
    $form['slug'] = $p['slug'];
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    $b->flashes();
    $row = (int) $a->value("SELECT id FROM history WHERE kind = 'entry'");
    same(303, $b->post('trash', ['of' => 'entries', 'model' => 'product', 'id' => $row], ['do' => 'restore'])->status);
    ok(str_contains($b->flashes(), "{$p['slug']}（网址名已经被用了，改成 {$p['slug']}-2）"), 'it does not say the new address');
    same($was['values'], entry_whole($a, "{$p['slug']}-2")['values']);

    // For good: its photos go when nothing else shows them. After 30 days that happens by itself.
    $b->buildsOnSave(false);
    foreach ([$p['slug'], "{$p['slug']}-2"] as $slug) same(303, $b->post('entry.delete', ['id' => $a->value('SELECT id FROM entries WHERE slug = ?', [$slug])])->status);
    $b->time += 31 * 86400;
    $b->login();
    ok(str_contains($b->get('trash', ['of' => 'entries', 'model' => 'product'])->body, '回收站是空的'), 'what is 31 days old is still in the bin');
    foreach (array_merge(...array_values($was['photos'])) as $f) ok(!is_file("{$a->paths['media']}/$f") || $a->value('SELECT 1 FROM entry_media em JOIN media m ON m.id = em.media_id WHERE m.file = ?', [$f]), "$f was kept");

    ok($b->post('trash', ['of' => 'entries', 'model' => 'product'], ['do' => 'empty'])->status === 303 && str_contains($b->flashes(), '回收站是空的'), 'emptying an empty bin');
});

test('回收站 of 单页 and 栏目: a single page comes back with its texts, a section with its names; a role sees only what it may edit', function () {
    $b = admin_browser('trash-pages');
    $a = $b->admin;
    $b->buildsOnSave(false);
    $page = $a->one("SELECT c.id, e.id AS entry FROM columns c JOIN models m ON m.id = c.model_id JOIN entries e ON e.column_id = c.id WHERE m.kind = 'single' ORDER BY c.id LIMIT 1");
    $page['slug'] = 'our-team'; // one the theme can do without
    $a->run('UPDATE columns SET slug = ? WHERE id = ?', [$page['slug'], $page['id']]);
    $a->run('UPDATE entries SET slug = ? WHERE id = ?', [$page['slug'], $page['entry']]);
    $problems = check_site(load_site($a->db));
    $was = entry_whole($a, $page['slug']);
    $names = $a->all('SELECT lang, name, intro, seo_title FROM column_i18n WHERE column_id = ? ORDER BY lang', [$page['id']]);
    ok($was['values'] && $names, 'nothing to compare');
    same(303, $b->post('column.delete', ['id' => $page['id']])->status);
    $said = $b->flashes();
    ok(str_contains($said, "已删除栏目 {$page['slug']}，在回收站里保留 30 天"), "no word about the bin: $said");
    ok(str_contains($b->get('trash', ['of' => 'pages'])->body, $page['slug']), 'the bin of 单页 does not show it');
    $row = (int) $a->value("SELECT id FROM history WHERE kind = 'column'");

    // An account that has 栏目 but not 单页 neither sees it nor can put it back.
    $a->run("INSERT INTO roles (name, menus, created_at) VALUES ('sections', 'site', '')");
    $a->run('INSERT INTO users (username, password_hash, role_id, created_at) VALUES (?, ?, (SELECT id FROM roles WHERE name = ?), ?)', ['sam', password_hash('correct horse battery', PASSWORD_DEFAULT), 'sections', 'x']);
    $s = new Browser($b->root);
    $s->login('sam');
    same(403, $s->get('trash', ['of' => 'pages'])->status);
    same(403, $s->get('trash', ['of' => 'entries', 'model' => 'product'])->status);
    ok($s->get('trash', ['of' => 'columns'])->status === 200 && !str_contains($s->get('trash', ['of' => 'columns'])->body, "<code>{$page['slug']}</code>"), 'the content of a single page is shown to a role without 单页');
    same(303, $s->post('trash', ['of' => 'columns', 'id' => $row], ['do' => 'restore'])->status);
    ok(!$a->value('SELECT 1 FROM columns WHERE slug = ?', [$page['slug']]), 'a role without 单页 put a single page back');

    same(303, $b->post('trash', ['of' => 'pages', 'id' => $row], ['do' => 'restore'])->status);
    ok(str_contains($b->flashes(), "已还原 {$page['slug']}。"), 'no word that it is back');
    $id = (int) $a->value('SELECT id FROM columns WHERE slug = ?', [$page['slug']]);
    same($names, $a->all('SELECT lang, name, intro, seo_title FROM column_i18n WHERE column_id = ? ORDER BY lang', [$id]));
    same(array_diff_key($was, ['column_id' => 1]), array_diff_key(entry_whole($a, $page['slug']), ['column_id' => 1]));
    same($problems, check_site(load_site($a->db)), 'the site cannot be built');
});

test('修改历史: a save keeps what was there, 20 of each entry at most; a version is compared and put back, and a forged one brings only what the form would take', function () {
    $b = admin_browser('versions');
    $a = $b->admin;
    $b->buildsOnSave(false);
    $id = (int) $a->value("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' AND EXISTS (SELECT 1 FROM entry_media WHERE entry_id = e.id) ORDER BY e.id LIMIT 1");
    $form = entry_form($a, $id);
    $first = $form['f']['title']['en'];
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    same([], entry_versions($a, $id), 'a save that changes nothing made a version');
    for ($i = 1; $i <= 22; $i++) {
        $form['f']['title']['en'] = "Title $i";
        same(303, $b->post('entry', ['id' => $id], $form)->status);
    }
    $versions = entry_versions($a, $id);
    same([20, 'owner', '修改'], [count($versions), $versions[0]['username'], $versions[0]['reason']]);
    same(['Title 21', 'Title 2'], array_map(fn ($v) => history_unpack($a->value('SELECT data FROM history WHERE id = ?', [$v['id']]))['values']['title']['en'], [$versions[0], $versions[19]]));

    // Compared, then put back; what it was until then is a version too.
    $old = $versions[5];
    $page = $b->get('entry.version', ['id' => $id, 'version' => $old['id']]);
    ok($page->status === 200 && str_contains($page->body, 'Title 16') && str_contains($page->body, 'Title 22'), 'the comparison lacks one of the two');
    $status = $a->value('SELECT status FROM entries WHERE id = ?', [$id]);
    same(303, $b->post('entry.version', ['id' => $id, 'version' => $old['id']])->status);
    same(['Title 16', $status], [entry_data($a, $id)['values']['title']['en'], $a->value('SELECT status FROM entries WHERE id = ?', [$id])]);
    same('Title 22', history_unpack($a->value("SELECT data FROM history WHERE ref = ? ORDER BY id DESC LIMIT 1", [$id]))['values']['title']['en']);
    // Not the version of another entry, nor what is in the bin.
    $other = (int) $a->value('SELECT id FROM entries WHERE id <> ? LIMIT 1', [$id]);
    foreach (['get', 'post'] as $how) same(404, $b->$how('entry.version', ['id' => $other, 'version' => $old['id']])->status);

    // Rows a restored backup may bring: a script in a text, a file outside the media folder, a language and a field there is not.
    $rich = $a->value("SELECT f.key FROM model_fields f JOIN models m ON m.id = f.model_id WHERE m.key = 'product' AND f.type = 'richtext' LIMIT 1");
    $evil = ['values' => ['title' => ['en' => "A\nB <script>", 'xx' => 'no', '' => ['x']], $rich => ['en' => '<p onclick="x()">ok</p><script>alert(1)</script>'], 'nofield' => ['en' => 'x']],
        'photos' => ['photos' => ['../../config.php', ['x'], 7]], 'seo' => ['en' => ['title' => ['x'], 'description' => "a\0b"], '../x' => ['title' => 'x']], 'date' => '31.12.', 'template' => '../../x', 'status' => 'root'];
    $a->run("UPDATE history SET data = ? WHERE id = ?", [history_pack($evil), $versions[3]['id']]);
    same(200, $b->get('entry.version', ['id' => $id, 'version' => $versions[3]['id']])->status);
    same(303, $b->post('entry.version', ['id' => $id, 'version' => $versions[3]['id']])->status);
    $now = entry_data($a, $id);
    ok(!str_contains(json_encode($now), 'alert(1)') && !str_contains(json_encode($now), 'onclick') && !isset($now['values']['nofield'], $now['values']['title']['xx']), json_encode($now));
    same([[], '', ''], [$now['photos'], $now['date'], $now['template']]);
    foreach (['not json', base64_encode('x'), base64_encode((string) gzdeflate(str_repeat('[', 9 << 20)))] as $bad) {
        $a->run("UPDATE history SET data = ? WHERE id = ?", [$bad, $versions[3]['id']]);
        same(200, $b->get('entry.version', ['id' => $id, 'version' => $versions[3]['id']])->status);
        same(400, $b->post('entry.version', ['id' => $id, 'version' => $versions[3]['id']])->status);
    }
});

test('自动保存 and 预览: what is typed is kept apart until it is saved, offered to that account only; a preview shows it as the page will be and keeps nothing', function () {
    $b = admin_browser('autosave');
    $a = $b->admin;
    $b->buildsOnSave(false);
    $e = $a->one("SELECT e.id, e.slug FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' AND e.status = 'published' ORDER BY e.id LIMIT 1");
    $id = (int) $e['id'];
    $form = entry_form($a, $id);
    $form['f']['title']['en'] = 'Typed, not saved';
    $form['slug'] = 'Not A Slug';
    $before = $a->all('SELECT * FROM entry_values');
    $res = $b->post('entry.autosave', ['id' => $id], $form);
    ok($res->status === 200 && preg_match('/^\{"saved":"\d\d:\d\d"\}/', $res->body) === 1, $res->body);
    same($before, $a->all('SELECT * FROM entry_values'));
    ok(!$a->unpublished(), 'a draft counts as a change of the site');
    ok(str_contains($b->get('entry', ['id' => $id])->body, '上次有内容没有点「保存」'), 'it is not offered');
    $shown = $b->get('entry', ['id' => $id, 'draft' => 1])->body;
    ok(str_contains($shown, 'Typed, not saved') && str_contains($shown, 'Not A Slug') && str_contains($shown, '自动保存的内容'), 'the form does not show it');
    // Another account is not offered it.
    $a->run('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)', ['second', password_hash('correct horse battery', PASSWORD_DEFAULT), 'x']);
    $s = new Browser($b->root);
    $s->login('second');
    ok(!str_contains($s->get('entry', ['id' => $id, 'draft' => 1])->body, 'Typed, not saved'), 'another account sees it');

    // The page as it will be, in the language asked for, alone in a sandbox. Nothing is kept.
    $dump = db_dump($a->db);
    $res = $b->post('entry.preview', ['id' => $id], $form + ['lang' => 'en']);
    ok($res->status === 200 && str_contains($res->body, 'Typed, not saved') && str_contains($res->body, '预览：只有你能看到'), "$res->status " . mb_substr(strip_tags($res->body), 0, 300));
    $csp = implode(' ', (array) ($res->headers['Content-Security-Policy'] ?? ''));
    ok(str_contains($csp, 'sandbox') && !str_contains($csp, 'allow-same-origin'), "a script of the theme reaches the admin: $csp");
    same($dump, db_dump($a->db));
    same(200, $b->post('entry.preview', ['column' => $form['column']], ['f' => ['title' => ['en' => 'New one']], 'column' => $form['column']] + ['lang' => 'zh'])->status);
    same($dump, db_dump($a->db));

    // Saved: the draft is done with. 丢掉 throws it away.
    $form['slug'] = $e['slug'];
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    same(0, (int) $a->value('SELECT count(*) FROM drafts'));
    same(200, $b->post('entry.autosave', ['id' => $id], $form)->status);
    same(303, $b->post('entry.autosave', ['id' => $id], ['do' => 'drop'])->status);
    same(0, (int) $a->value('SELECT count(*) FROM drafts'));
    // Only by a form of the admin, signed in.
    same(403, $b->post('entry.autosave', ['id' => $id], ['csrf' => 'x'] + $form)->status);
    same(403, $b->post('entry.preview', ['id' => $id], ['csrf' => 'x'] + $form)->status);
    $out = new Browser($b->root);
    foreach (['entry.autosave', 'entry.preview', 'entry.version', 'trash'] as $r) ok(in_array($out->post($r, ['id' => $id], $form)->status, [303, 403], true), "$r without a sign-in");
    same(0, (int) $a->value('SELECT count(*) FROM drafts'));
});

test('定时发布: a draft with a time stays off the site until then, and goes online at the next visit; a wrong time is refused', function () {
    $b = admin_browser('timed');
    $a = $b->admin;
    $b->time = strtotime('2026-12-30 08:00');
    $b->login();
    $e = $a->one("SELECT e.id, e.slug FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' AND e.status = 'published' ORDER BY e.id LIMIT 1");
    $id = (int) $e['id'];
    $page = $a->paths['out'] . '/' . product_pages($a->db, $e['slug'])[0];
    $form = ['status' => 'timed', 'publish_at' => '2026-12-31T09:30'] + entry_form($a, $id);
    foreach (['', '2026-12-30T07:59', '2026-02-31T09:00', 'tomorrow'] as $bad) same(422, $b->post('entry', ['id' => $id], ['publish_at' => $bad] + $form)->status, $bad);
    $b->flashes();
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    $said = $b->flashes();
    ok(str_contains($said, '2026-12-31 09:30 自动发布'), "it does not say when: $said");
    same(['draft', gmdate('Y-m-d\TH:i:s\Z', strtotime('2026-12-31 09:30'))], array_values($a->one('SELECT status, publish_at FROM entries WHERE id = ?', [$id])));
    ok(!is_file($page), 'it is on the site before its time');
    ok(str_contains($b->get('entries', ['model' => 'product'])->body, '定时 2026-12-31 09:30'), 'the list does not say when');

    $b->time = strtotime('2026-12-31 09:29');
    background_jobs($a, new Request());
    same('draft', $a->value('SELECT status FROM entries WHERE id = ?', [$id]));
    $b->time += 60;
    background_jobs($a, new Request());
    same(['published', ''], array_values($a->one('SELECT status, publish_at FROM entries WHERE id = ?', [$id])));
    ok(is_file($page), 'it is not on the site');
    same(0, publish_due($a), 'it is published twice');
    // The switch 状态 of the list ends the wait.
    $b->login();
    same(303, $b->post('entry', ['id' => $id], ['publish_at' => '2027-01-05T09:00'] + $form)->status, $b->flashes());
    same(303, $b->post('entries', [], ['do' => 'draft', 'ids' => [$id]])->status);
    same('', $a->value('SELECT publish_at FROM entries WHERE id = ?', [$id]));
});
