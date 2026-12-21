<?php

secure('auth');
$org = request('org');
abort_unless($org, 422);
if ($id === 'counts') {
    return one('select (select count(*) from cases where organization_id=?) cases,(select count(*) from documents where organization_id=?) documents', $org, $org);
}
if ($id === 'catalog') {
    return ['cases' => rows('select id,title,reference from cases where organization_id=?', $org)];
}
if ($id === 'notify') {
    $weekly = request('period') === 'weekly';
    $type = 'audit.summary.'.($weekly ? 'weekly' : 'daily');
    $hours = $weekly ? 156 : 22;
    if (request('auto') && one("select id from notifications where organization_id=? and type=? and created_at>=now()-interval '$hours hours' limit 1", $org, $type)) {
        return ['skipped' => true];
    }
    foreach (request('ids') as $uid) {
        addrow('notifications', ['id' => uid(), 'organization_id' => $org, 'user_id' => $uid, 'type' => $type, 'title' => request('title'), 'body' => request('body'), 'resource_type' => 'audit']);
    }
    return ['ok' => true];
}
abort(404);
