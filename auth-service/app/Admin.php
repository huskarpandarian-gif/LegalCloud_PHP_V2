<?php

$cookie = $r->cookie('lc_admin', '');
$key = hash('sha256', $cookie);
$superAdmin = one("select a.id,a.name,a.email from super_admins a join super_admin_sessions s on a.id=s.super_admin_id where s.session_hash=? and expires_at>now() and a.status='active'", $key);
if (!$superAdmin) {
    return response('', 302, ['Location' => '/']);
}
$csrf = hash_hmac('sha256', 'admin', $cookie);
if ($m === 'POST') {
    abort_unless(hash_equals($csrf, (string)request('_csrf')), 403);
    if (in_array($id, ['logout', 'salir'])) {
        rows('delete from super_admin_sessions where session_hash=?', $key);
        return response('', 302, ['Location' => '/']);
    }
    abort_unless($id === 'tenants', 404);
    dbx()->beginTransaction();
    if (!$op) {
        $org = neworg(request('organization'), request('plan', 'free'))['id'];
        if (request('status') === 'suspended') {
            editrow('organizations', ['status' => 'suspended'], 'id=?', $org);
        }
        abort_unless(request('admin_password') === request('admin_password_confirmation'), 422);
        newuser($org, 'administrator', strtolower(request('admin_email')), request('admin_name'), request('admin_password'));
    } else {
        $org = need(one('select id from organizations where id=?', $op))['id'];
        $action = pathx()[3];
        if ($action === 'admins') {
            abort_unless(request('password') === request('password_confirmation'), 422);
            newuser($org, 'administrator', strtolower(request('email')), request('name'), request('password'));
        } elseif ($action === 'plan') {
            abort_unless(in_array(request('plan'), ['free', 'pro', 'enterprise']), 422);
            editrow('organizations', ['plan' => request('plan')], 'id=?', $org);
        } elseif (in_array($action, ['activate', 'suspend'])) {
            editrow('organizations', ['status' => $action === 'activate' ? 'active' : 'suspended'], 'id=?', $org);
        } else {
            abort(404);
        }
    }
    dbx()->commit();
    return response('', 303, ['Location' => '/superadmin/tenants/'.$org]);
}
$list = array_map('outrow', rows('select o.*,(select count(*) from users u where u.organization_id=o.id) user_count from organizations o order by created_at desc'));
$stats = ['tenants' => count($list), 'active' => count(array_filter($list, fn ($x) => $x['status'] === 'active')), 'users' => array_sum(array_column($list, 'userCount'))];
$stats['suspended'] = count($list) - $stats['active'];
$recentTenants = array_slice($list, 0, 8);
$page = paged($list);
$meta = $page['meta'];
$tenants = $page['data'];
$flash = $error = null;
$form = array_fill_keys(['organization', 'plan', 'status', 'admin_name', 'admin_email'], '');
$view = !$id ? 'dashboard' : (!$op ? 'index' : ($op === 'create' ? 'create' : 'show'));
if ($view === 'show') {
    $tenant = outrow(need(one('select * from organizations where id=?', $op)));
    $users = rows('select name,email,role,status from users where organization_id=?', $op);
    $counts = rpc('documents', '/internal/counts', ['org' => $op]) + ['users' => count($users)];
}
$title = 'LegalCloud';
$activeNav = in_array($view, ['index', 'show']) ? 'tenants' : $view;
ob_start();
require base_path("views/$view.php");
$body = ob_get_clean();
ob_start();
require base_path('views/layout.php');
return response(ob_get_clean());
