<?php
// 角色 (用户 › 角色, plan §21): which groups (一级) and pages (二级) of the menu at the left an account may open.
// Admin::route() checks every request against the role of the account (Admin::may), so a page left out of the menu is
// closed, not only hidden. A role keeps its menus as text (migration 016): groups and pages separated by commas, a group
// standing for every page in it, also one added later; * is everything.
declare(strict_types=1);

const ADMIN_ROLE = 1; // 管理员: everything, always; it cannot be changed or deleted, so someone can manage the accounts

/** The pages of the menu (the routes of Admin::MENU) the menus of a role allow. */
function role_pages(string $menus): array
{
    $tokens = explode(',', $menus);
    $pages = [];
    foreach (Admin::MENU as $group => $items) {
        foreach (array_keys($items) as $r) {
            if (array_intersect(['*', $group, $r], $tokens)) $pages[] = $r;
        }
    }
    return $pages;
}

/** The menus of a role from the boxes ticked on its page: a group ticked is kept as the group, else its pages ticked. */
function role_menus(array $ticked): string
{
    $out = [];
    foreach (Admin::MENU as $group => $items) {
        if (in_array($group, $ticked, true)) $out[] = $group;
        else array_push($out, ...array_values(array_intersect(array_keys($items), $ticked)));
    }
    return implode(',', $out);
}

function page_roles(Admin $a, Request $req): Response
{
    $roles = $a->all('SELECT r.id, r.name, r.menus, (SELECT count(*) FROM users WHERE role_id = r.id) AS users FROM roles r ORDER BY r.id');
    foreach ($roles as &$r) $r['pages'] = role_pages($r['menus']);
    return $a->view('roles', ['roles' => $roles, 'groups' => Admin::MENU, 'admin_role' => ADMIN_ROLE]);
}

/** A role to change, or none for a new one; 管理员 is refused. */
function editable_role(Admin $a, Request $req): array|Response|null
{
    $id = $req->int('id');
    if (!$id) return null;
    $role = $a->one('SELECT * FROM roles WHERE id = ?', [$id]);
    if (!$role) return $a->error(404, '没有这个角色。');
    if ((int) $role['id'] === ADMIN_ROLE) {
        $a->flash('error', '「管理员」可以打开全部菜单，不能修改，也不能删除。');
        return Response::redirect('?r=roles');
    }
    return $role;
}

function page_role(Admin $a, Request $req, ?array $form = null, array $errors = []): Response
{
    $role = editable_role($a, $req);
    if ($role instanceof Response) return $role;
    $form ??= ['name' => $role['name'] ?? '', 'menus' => $role['menus'] ?? ''];
    $tokens = explode(',', $form['menus']);
    return $a->view('role', ['role' => $role, 'form' => $form, 'errors' => $errors, 'groups' => Admin::MENU,
        'ticked' => array_merge(array_intersect(array_keys(Admin::MENU), $tokens), role_pages($form['menus']))], $errors ? 422 : 200);
}

function do_role_save(Admin $a, Request $req): Response
{
    $role = editable_role($a, $req);
    if ($role instanceof Response) return $role;
    $form = ['name' => one_line($req->input('name')), 'menus' => role_menus(array_filter($req->list('menus'), 'is_string'))];
    $errors = [];
    if ($form['name'] === '' || mb_strlen($form['name']) > 30) $errors['name'] = '请填写角色名，最多 30 个字。';
    elseif ($a->value('SELECT 1 FROM roles WHERE name = ? AND id != ?', [$form['name'], (int) ($role['id'] ?? 0)])) $errors['name'] = '已经有这个角色名了。';
    if ($role && (int) $role['id'] === (int) $a->user['role_id'] && !in_array('users', role_pages($form['menus']), true)) {
        $errors['menus'] = '这是你自己的账号的角色：去掉「用户」后，你就不能再管理账号和角色了。';
    }
    if ($errors) return page_role($a, $req, $form, $errors);
    if ($role) {
        $a->run('UPDATE roles SET name = ?, menus = ? WHERE id = ?', [$form['name'], $form['menus'], $role['id']]);
        $a->log('user', "修改角色 {$form['name']}：" . ($form['menus'] ?: '-'));
    } else {
        $a->run('INSERT INTO roles (name, menus, created_at) VALUES (?, ?, ?)', [$form['name'], $form['menus'], $a->time()]);
        $a->log('user', "新建角色 {$form['name']}：" . ($form['menus'] ?: '-'));
    }
    $a->flash('ok', "已保存角色「{$form['name']}」。");
    return Response::redirect('?r=roles');
}

function do_role_delete(Admin $a, Request $req): Response
{
    $role = editable_role($a, $req);
    if ($role instanceof Response) return $role;
    if ($role === null) return $a->error(404, '没有这个角色。');
    if ($a->value('SELECT 1 FROM users WHERE role_id = ?', [$role['id']])) {
        $a->flash('error', "还有账号是「{$role['name']}」这个角色，先在「用户」里给它们换个角色，再删除。");
        return Response::redirect('?r=roles');
    }
    $a->run('DELETE FROM roles WHERE id = ?', [$role['id']]);
    $a->log('user', "删除角色 {$role['name']}");
    $a->flash('ok', "已删除角色「{$role['name']}」。");
    return Response::redirect('?r=roles');
}

/** 用户: gives another account a role. Your own role stays (managed_user), so you cannot lock yourself out. */
function do_user_role(Admin $a, Request $req): Response
{
    $u = managed_user($a, $req);
    if ($u instanceof Response) return $u;
    $role = $a->one('SELECT id, name FROM roles WHERE id = ?', [(int) $req->input('role')]);
    if (!$role) {
        $a->flash('error', '没有这个角色。');
    } elseif ((int) $u['role_id'] !== (int) $role['id']) {
        $a->run('UPDATE users SET role_id = ? WHERE id = ?', [$role['id'], $u['id']]);
        $a->log('user', "账号 {$u['username']} 的角色改为 {$role['name']}");
        $a->flash('ok', "账号 {$u['username']} 的角色已改为「{$role['name']}」。");
    }
    return Response::redirect('?r=users');
}
