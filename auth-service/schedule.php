<?php

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!defined('SERVICE')) {
    define('SERVICE', 'auth-service');
    require_once __DIR__.'/app/Common.php';
}
sleep(30);
while (true) {
    try {
        foreach (rows("select id from organizations where status='active'") as $o) {
            $org = $o['id'];
            $ids = array_column(rows("select id from users where organization_id=? and role='administrator' and status='active'", $org), 'id');
            if (!$ids) {
                continue;
            }
            foreach (['daily' => 1, 'weekly' => 7] as $period => $days) {
                $n = one("select count(*) total,count(*) filter(where accion='consulta_ia.realizada') ia,count(*) filter(where accion in ('documento.creado','documento.nueva_version')) docs from audit_log where workspace_id=? and fecha_hora>=now()-interval '$days days'", $org);
                rpc('documents', '/internal/notify', compact('ids', 'org', 'period') + ['auto' => true, 'title' => 'Resumen '.($days === 1 ? 'diario' : 'semanal').' de actividad del espacio', 'body' => "Total de acciones: {$n['total']}. Documentos subidos: {$n['docs']}. Consultas IA: {$n['ia']}."]);
            }
        }
    } catch (Throwable $e) {
        fwrite(STDERR, "No se pudo completar el resumen periódico.\n");
    }
    sleep(3600);
}
