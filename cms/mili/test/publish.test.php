<?php
// 生成全站 (system.php: do_publish and what is around it): a save waits in the admin until the site is built, behind the
// page. Uses Browser, admin_browser() and entry_form() of admin.test.php and some_product() of config.test.php.

/** Sends publish as admin.js does and does its work, as front.php does after the session is closed: the state before and after. */
function send_publish(Browser $b, array $form = []): array
{
    $res = $b->post('publish', [], $form);
    same([200, 'application/json; charset=UTF-8'], [$res->status, $res->headers['Content-Type']]);
    return [json_decode($res->body, true), $res->work ? json_decode(($res->work)(), true) : null];
}

/** Reads the product's page on the site, in the default language: '' when it is not there. The address is that of now: a draft has none. */
function product_page(Admin $a, int $id): Closure
{
    $file = "{$a->paths['out']}/" . load_site($a->db)['entries'][$id]['route'] . 'index.html';
    return fn (): string => is_file($file) ? file_get_contents($file) : '';
}

test('生成全站: what is saved waits in the admin until the button; then every changed page goes online together', function () {
    $b = admin_browser('publish-button');
    $a = $b->admin;
    same(303, $b->post('build')->status);
    $b->flashes();
    $b->buildsOnSave(false);
    $a->setState('published_version', $a->state('content_version'));
    $pill = fn (): string => preg_match('#id="site-state"><i></i><span>([^<]+)<#', $b->get('columns')->body, $m) ? $m[1] : '';
    same('网站已是最新', $pill());
    same(['done', false], [($s = json_decode($b->get('publish')->body, true))['state'], $s['auto']]);

    $id = some_product($a);
    $other = (int) $a->value("SELECT e.id FROM entries e JOIN columns c ON c.id = e.column_id JOIN models m ON m.id = c.model_id WHERE m.key = 'product' AND e.status = 'published' AND e.id != ? ORDER BY e.id", [$id]);
    [$first, $second] = [product_page($a, $id), product_page($a, $other)];
    $page = $second();
    ok($page !== '', 'the other product has no page');
    $form = entry_form($a, $id);
    $form['f']['title']['en'] = 'A new name';
    same(303, $b->post('entry', ['id' => $id], $form)->status);
    same(303, $b->post('entry.set', ['id' => $other, 'set' => 'status', 'on' => 0])->status);
    ok(!str_contains($b->flashes(), '网站已经更新') && !str_contains($first(), 'A new name') && $second() === $page, 'the site changed before 生成全站');
    same('有修改还没有生成', $pill());
    ok(str_contains($b->get('columns')->body, 'class="build-now"'), 'no button beside it');

    // Without all, a save that does not go online by itself stays where it is.
    [$is, $then] = send_publish($b);
    same(['waiting', null], [$is['state'], $then]);
    ok(!str_contains($first(), 'A new name'), 'built without the button');

    $logs = (int) $a->value("SELECT count(*) FROM logs WHERE type = 'build'");
    [$is, $then] = send_publish($b, ['all' => 1]);
    same(['building', 'done', ''], [$is['state'], $then['state'], $a->state('building')]);
    ok(str_contains($first(), 'A new name') && $second() === '', 'the changes are not online');
    same($logs + 1, (int) $a->value("SELECT count(*) FROM logs WHERE type = 'build'"));
    same('owner', $a->value("SELECT username FROM logs WHERE type = 'build' ORDER BY id DESC LIMIT 1"));
    same('', $b->flashes(), 'a message for a build whose end the top bar shows');
    same('网站已是最新', $pill());
});

test('a switch in a list answers at once, without a message; the site follows behind the page, only when saves go online by themselves', function () {
    $b = admin_browser('publish-switch');
    $a = $b->admin;
    same(303, $b->post('build')->status);
    $b->flashes();
    $id = some_product($a);
    $set = fn (string $what, int $on) => $b->post('entry.set', ['id' => $id, 'set' => $what, 'on' => $on], ['defer_build' => '1']);
    $online = product_page($a, $id);
    $page = $online();
    $res = $set('status', 0);
    $said = json_decode($res->body, true);
    same([200, false, 'waiting', true, ''], [$res->status, $said['on'], $said['state'], $said['auto'], $b->flashes()]);
    same('draft', $a->value('SELECT status FROM entries WHERE id = ?', [$id]));
    ok($page !== '' && $online() === $page, 'the switch built the site itself');
    $logs = (int) $a->value("SELECT count(*) FROM logs WHERE type = 'build'");
    [$is, $then] = send_publish($b);
    same(['building', 'done', ''], [$is['state'], $then['state'], $online()]);
    same($logs, (int) $a->value("SELECT count(*) FROM logs WHERE type = 'build'"), 'a build after a save is in the log');
    same(['done', null], [send_publish($b)[0]['state'], send_publish($b)[1]]); // nothing left to do

    // Refused like any other form: no token, another account's page, a switch that is not there.
    same(403, $b->post('publish', [], ['all' => 1, 'csrf' => 'no'])->status);
    same(403, $b->post('entry.set', ['id' => $id, 'set' => 'status', 'on' => 1], ['defer_build' => '1', 'csrf' => 'no'])->status);
    same(400, $set('slug', 1)->status);
    same('?r=login', (new Browser($b->root))->get('publish')->headers['Location'] ?? '', 'the state is told without signing in');
    same('draft', $a->value('SELECT status FROM entries WHERE id = ?', [$id]));
});

test('a build behind the page that fails keeps the site, says why, and the state "building" ends even when the process died', function () {
    $b = admin_browser('publish-fail');
    $a = $b->admin;
    same(303, $b->post('build')->status);
    $b->flashes();
    $id = some_product($a);
    $online = product_page($a, $id);
    $page = $online();
    $a->run("UPDATE entry_values SET value = '' WHERE entry_id = ? AND field_id = (SELECT f.id FROM model_fields f JOIN models m ON m.id = f.model_id WHERE m.key = 'product' AND f.key = 'title') AND lang = 'en'", [$id]);
    same(200, $b->post('entry.set', ['id' => $id, 'set' => 'pinned', 'on' => 1], ['defer_build' => '1'])->status);
    foreach ([[], ['all' => 1]] as $form) {
        [$is, $then] = send_publish($b, $form);
        same('failed', $then['state']);
        ok(str_starts_with($then['error'], '网站没有更新：') && str_contains($then['error'], '仪表盘'), $then['error']);
        same($page, $online(), 'the site changed');
    }
    ok(str_contains($b->get('home')->body, '有修改还没有生成'), 'the dashboard does not say that changes wait');

    $a->setState('building', $b->time . ':0123abcd');
    same('building', json_decode($b->get('publish')->body, true)['state']);
    $b->time += 6; // nothing builds: the process is gone
    same('failed', json_decode($b->get('publish')->body, true)['state']);
});
