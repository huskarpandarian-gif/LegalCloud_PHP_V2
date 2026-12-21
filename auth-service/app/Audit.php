<?php

permit('audit.read');
$admin = $user['role'] === 'administrator';
$period = in_array($id, ['resumen-periodico', 'periodic-summary']);
abort_unless($period ? $m === 'POST' : $m === 'GET', 405);
$types = ['expediente', 'documento', 'consulta_ia'];
if ($admin) {
    $types = array_merge($types, ['sesion', 'usuario', 'categoria', 'organizacion']);
}
$labels = json_decode(file_get_contents(__DIR__.'/actions.json'), true);
$where = ['workspace_id=?', "tipo_objeto in ('".implode("','", $types)."')"];
$args = [$org];
foreach (['accion' => 'accion', 'usuarioId' => 'usuario_id', 'tipoObjeto' => 'tipo_objeto'] as $f => $key) {
    if (($val = request($f)) && $val !== 'all') {
        $where[] = "$key=?";
        $args[] = $val;
    }
}
if (($v = request('expedienteId')) && $v !== 'all') {
    $where[] = "(objeto_id=? or detalle->>'caseId'=? or detalle->>'expedienteId'=?)";
    array_push($args, $v, $v, $v);
}
foreach (['from' => '>=', 'to' => '<='] as $f => $sign) {
    if ($d = request($f)) {
        $where[] = "(fecha_hora at time zone 'America/Lima')::date $sign ?";
        $args[] = $d;
    }
}
$weekly = request('periodo', request('period')) === 'weekly';
if ($period) {
    abort_unless($admin, 403);
    $where[] = "fecha_hora>=now()-interval '".($weekly ? 7 : 1)." days'";
}
$items = rows('select * from audit_log where '.implode(' and ', $where).' order by id desc', ...$args);
$events = array_map(function ($x) use ($labels) {
    $y = outrow($x);
    return $y + ['accionLabel' => $labels[$x['accion']] ?? $x['accion'], 'rolLabel' => ['administrator' => 'Administrador', 'records_manager' => 'Responsable documental', 'analyst' => 'Analista', 'consultant' => 'Consultor'][$x['rol']] ?? $x['rol'], 'tipoObjetoLabel' => ucfirst($x['tipo_objeto']), 'detalleResumen' => $y['detalle']['reference'] ?? $y['detalle']['expedienteReferencia'] ?? ''];
}, $items);
if ($period) {
    $n = array_count_values(array_column($items, 'accion'));
    $people = array_count_values(array_column($items, 'usuario_nombre'));
    arsort($people);
    $top = [];
    foreach (array_slice($people, 0, 5, true) as $person => $count) {
        $top[] = ['usuarioNombre' => $person, 'total' => $count];
    }
    $counts = fn ($keys) => array_sum(array_intersect_key($n, array_flip($keys)));
    $fail = $n['sesion.inicio_fallido'] ?? 0;
    $remove = ['documento.eliminado', 'document.archived', 'expediente.eliminado', 'case.deleted'];
    $del = $counts($remove);
    $alerts = [];
    $warn = function ($kind, $num, $limit, $desc) use (&$alerts) {
        if ($num >= $limit) {
            $alerts[] = ['tipo' => $kind, 'severidad' => $num >= 2 * $limit ? 'alta' : 'media', 'descripcion' => $desc, 'cantidad' => $num];
        }
    };
    $threshold = $weekly ? 8 : 3;
    foreach ($people as $person => $count) {
        $itemsByUser = array_filter($items, fn ($x) => $x['usuario_nombre'] === $person);
        $actions = array_column($itemsByUser, 'accion');
        $removed = count(array_intersect($actions, $remove));
        $downloaded = count(array_keys($actions, 'documento.descargado'));
        $warn('eliminaciones_masivas', $removed, $threshold, "$person eliminó o archivó $removed elementos.");
        $warn('descargas_masivas', $downloaded, $weekly ? 25 : 8, "$person descargó $downloaded archivos.");
    }
    if (!in_array('eliminaciones_masivas', array_column($alerts, 'tipo'))) {
        $warn('eliminaciones_masivas', $del, $threshold + 2, "$del eliminaciones en el espacio.");
    }
    $warn('accesos_fallidos', $fail, $weekly ? 6 : 3, "$fail accesos fallidos.");
    $summary = ['periodo' => $weekly ? 'weekly' : 'daily', 'totalAcciones' => count($items), 'usuariosMasActivos' => $top, 'documentosSubidos' => $counts(['documento.creado', 'documento.nueva_version', 'document.uploaded', 'document.version_uploaded']), 'documentosEliminados' => $del, 'documentosDescargados' => $n['documento.descargado'] ?? 0, 'consultasIa' => $counts(['consulta_ia.realizada', 'assistant.query']), 'accesosFallidos' => $fail, 'eventosInusuales' => $alerts];
    $ids = array_column(rows("select id from users where organization_id=? and role='administrator' and status='active'", $org), 'id');
    rpc('documents', '/internal/notify', compact('org', 'ids') + ['period' => $weekly ? 'weekly' : 'daily', 'title' => 'Resumen '.($weekly ? 'semanal' : 'diario').' de actividad del espacio', 'body' => 'Total de acciones: '.count($items).'. Consultas IA: '.$summary['consultasIa']]);
    return response()->json(['data' => $summary, 'notifiedAdmins' => count($ids)], 201);
}
if (in_array($id, ['export', 'exportar'])) {
    return require __DIR__.'/Export.php';
}
$actions = [];
foreach (array_unique(array_column($items, 'accion')) as $value) {
    $actions[] = ['value' => $value, 'label' => $labels[$value] ?? $value];
}
$users = rows('select id,name,role from users where organization_id=?', $org);
try {
    $cases = rpc('documents', '/internal/catalog', compact('org'))['cases'];
} catch (Throwable) {
    $cases = [];
}
return paged($events) + ['scope' => ['role' => $user['role'], 'allowedTypes' => $types], 'filtersMeta' => compact('actions','users','cases')];
