<?php

use Illuminate\Support\Str;

global $org,$user,$me;
[$t,$id,$sub,$vid,$op] = pathx();
if ($t === 'health') {
    return healthx();
}
if ($t === 'internal' && $id !== 'context') {
    return require __DIR__.'/Admin.php';
}
initx();
$r = request();
$m = $r->method();
$who = $user['id'];
function itemx($table, $id)
{
    global $org;
    return need(one("select * from $table where organization_id=? and id=?", $org, $id));
}
function savex($table, $id, $fields)
{
    global $org;
    return editrow($table, $fields, 'organization_id=? and id=?', $org, $id);
}
function fieldsx($keys)
{
    $a = [];
    foreach (request()->only($keys) as $k => $v) {
        abort_if(is_array($v), 422);
        $a[Str::snake($k)] = $v;
    }
    if (isset($a['category_id'])) {
        itemx('categories', $a['category_id']);
    }
    return $a;
}
function casex($x)
{
    return outrow($x) + ['documentCount' => one('select count(*) n from documents where organization_id=? and case_id=? and archived_at is null', $x['organization_id'], $x['id'])['n']];
}
function docx($x)
{
    $v = one('select id,version_number,file_name,mime_type,size_bytes,checksum,change_note,uploaded_by,created_at from document_versions where organization_id=? and document_id=? and id=?', $x['organization_id'], $x['id'], $x['current_version_id']);
    return outrow($x) + ['currentVersion' => outrow($v)];
}
function notice($title, $body, $type, $id)
{
    global $org,$user;
    return addrow('notifications', ['id' => uid(), 'organization_id' => $org, 'user_id' => $user['id'], 'title' => $title, 'body' => $body, 'type' => $type, 'resource_type' => $type, 'resource_id' => $id]);
}
function listed($table, $fn)
{
    global $org;
    $where = ['organization_id=?'];
    $params = [$org];
    foreach (($table === 'cases' ? ['matter', 'subMatter', 'status', 'categoryId'] : ['status', 'caseId', 'categoryId']) as $f) {
        if (($v = request($f)) && $v !== 'all') {
            $where[] = Str::snake($f).'=?';
            $params[] = $v;
        }
    }
    if ($table === 'documents' && request('status') !== 'archived') {
        $where[] = 'archived_at is null';
    }
    if ($q = request('search')) {
        $where[] = "concat_ws(' ',title,description,".($table === 'cases' ? 'reference' : 'mime_type').") ilike ?";
        $params[] = "%$q%";
    }
    $list = paged(rows("select * from $table where ".implode(' and ', $where).' order by created_at desc', ...$params));
    $list['data'] = array_map($fn, $list['data']);
    return $list;
}
if ($t === 'dashboard') {
    $active = "status in ('open','in_review','draft')";
    $cases = outrow(one("select count(*) total,count(*) filter(where status='open') open,count(*) filter(where status='in_review') in_review,count(*) filter(where $active) active from cases where organization_id=?", $org));
    foreach (['matters' => 'matter', 'subMatters' => 'matter,sub_matter'] as $key => $by) {
        $cases[$key] = array_map('outrow', rows("select $by,count(*) total,count(*) filter(where $active) active from cases where organization_id=? group by $by", $org));
    }
    $documents = outrow(one("select count(*) total,count(*) filter(where status='indexed') indexed,count(*) filter(where status='processing') pending_ocr from documents where organization_id=? and archived_at is null", $org));
    $processing = one("select count(*) filter(where status='queued') queued,count(*) filter(where status='failed') failed from processing_jobs where organization_id=?", $org);
    $activity = rows("select d::date date,to_char(d,'Dy') label,(select count(*) from documents where organization_id=? and created_at::date=d::date) documents,(select count(*) from processing_jobs where organization_id=? and created_at::date=d::date) processing from generate_series(current_date-6,current_date,interval '1 day') d", $org, $org);
    return compact('cases', 'documents', 'processing', 'activity');
}
if ($t === 'categories') {
    permit($m === 'GET' ? 'categories.read' : 'categories.manage');
    if ($m === 'GET') {
        return datax(array_map('outrow', rows('select * from categories where organization_id=? and active order by name', $org)));
    }
    $a = fieldsx(['name', 'description', 'color']);
    if ($id && ($m === 'DELETE' || in_array($sub, ['desactivar', 'deactivate']))) {
        $a = ['active' => 'false'];
    }
    if (!$id) {
        abort_unless($m === 'POST' && !empty($a['name']), 422);
    }
    $x = $id ? savex('categories', $id, $a + ['updated_at' => nowdb()]) : addrow('categories', $a + ['organization_id' => $org, 'id' => uid()]);
    auditx($id ? 'categoria.actualizada' : 'categoria.creada', 'categoria', $x['id'], $x['name']);
    return datax(outrow($x), $id ? 200 : 201);
}
if ($t === 'cases' && $sub !== 'documents') {
    permit($m === 'GET' ? 'cases.read' : 'cases.write');
    if ($m === 'GET') {
        return $id ? datax(casex(itemx('cases', $id))) : listed('cases', 'casex');
    }
    if ($m === 'DELETE') {
        $x = itemx('cases', $id);
        abort_if(one('select id from documents where organization_id=? and case_id=?', $org, $id), 409);
        rows('delete from cases where organization_id=? and id=?', $org, $id);
        auditx('expediente.eliminado', 'expediente', $id, $x['title']);
        return response()->noContent();
    }
    $a = fieldsx(['title', 'description', 'reference', 'status', 'matter', 'subMatter', 'categoryId']);
    if (isset($a['status'])) {
        abort_unless(in_array($a['status'], ['open', 'draft', 'closed', 'in_review', 'archived', 'suspended']), 422);
    }
    if (!$id) {
        abort_unless($m === 'POST' && mb_strlen($a['title'] ?? '') >= 2, 422);
        $a['reference'] = $a['reference'] ?? 'EXP-'.date('Y').'-'.random_int(1000, 9999);
        $x = addrow('cases', $a + ['id' => uid(), 'organization_id' => $org, 'owner_id' => $who, 'status' => 'open']);
    } else {
        $x = savex('cases', $id, $a + ['updated_at' => nowdb()]);
    }
    auditx($id ? 'expediente.editado' : 'expediente.creado', 'expediente', $x['id'], $x['title'], ['caseId' => $x['id'], 'reference' => $x['reference']]);
    return datax(casex($x), $id ? 200 : 201);
}
if ($t === 'notifications') {
    permit('notifications.read');
    $scope = 'organization_id=? and user_id=?';
    if ($m === 'GET') {
        if ($id) {
            return ['count' => one("select count(*) n from notifications where $scope and read_at is null", $org, $who)['n']];
        }
        return paged(array_map('outrow', rows("select * from notifications where $scope".($r->boolean('unreadOnly') ? ' and read_at is null' : '').' order by created_at desc', $org, $who)));
    }
    if ($m === 'POST' && $id === 'read') {
        rows("update notifications set read_at=now() where $scope and read_at is null", $org, $who);
        return response()->noContent();
    }
    if ($m === 'POST' && $id === 'summary') {
        secure('auth');
        return datax(outrow(notice(request('title'), request('body'), 'audit', null)));
    }
    abort_unless($m === 'POST' && $sub === 'read', 405);
    return datax(outrow(editrow('notifications', ['read_at' => nowdb()], "$scope and id=?", $org, $who, $id)));
}
if (in_array($t, ['processing', 'processing-jobs'])) {
    permit('documents.read');
    return paged(array_map('outrow', rows('select * from processing_jobs where organization_id=? order by created_at desc', $org)));
}
if (in_array($t, ['queries', 'search', 'searches', 'internal'])) {
    return require __DIR__.'/Search.php';
}
if ($t === 'cases' && $sub === 'documents') {
    request()->merge(['caseId' => $id]);
    $t = 'documents';
    $id = '';
    $sub = '';
}
abort_unless($t === 'documents', 404);
permit($m === 'GET' ? 'documents.read' : 'documents.write');
if ($id === 'archivo' || $id === 'upload') {
    $id = '';
}
if (!$id && $m === 'GET') {
    return listed('documents', 'docx');
}
if ($id) {
    $doc = itemx('documents', $id);
}
if ($m === 'POST' && (!$id || ($sub === 'versions' && !$vid))) {
    return require __DIR__.'/Upload.php';
}
if ($m === 'GET' && !$sub) {
    return datax(docx($doc));
}
if ($m === 'PATCH' && !$sub) {
    $x = savex('documents', $id, fieldsx(['title', 'description', 'categoryId']) + ['updated_at' => nowdb()]);
    auditx('documento.editado', 'documento', $id, $x['title']);
    return datax(docx($x));
}
if ($m === 'DELETE' || ($m === 'POST' && $sub === 'archive')) {
    $x = savex('documents', $id, ['archived_at' => nowdb(), 'status' => 'archived']);
    auditx('documento.eliminado', 'documento', $id, $x['title']);
    return datax(docx($x));
}
abort_unless($sub === 'versions', 404);
if (!$vid) {
    return datax(array_map('outrow', rows('select id,version_number,file_name,mime_type,size_bytes,checksum,change_note,uploaded_by,created_at from document_versions where organization_id=? and document_id=? order by version_number desc', $org, $id)));
}
$v = itemx('document_versions', $vid);
abort_unless($v['document_id'] === $id, 404);
if ($op === 'download' && $m === 'GET') {
    auditx('documento.descargado', 'documento', $id, $doc['title']);
    return response(base64_decode($v['content_base64']), 200, ['Content-Type' => $v['mime_type'], 'Content-Disposition' => "attachment; filename*=UTF-8''".rawurlencode($v['file_name']), 'X-Content-Type-Options' => 'nosniff']);
}
if ($op === 'text') {
    require_once __DIR__.'/Ocr.php';
    if ($v['mime_type']==='application/pdf' && !readablePdf((string)$v['extracted_text']) && !$doc['archived_at']) {
        queueScan($org,$id,$vid);
    }
    $pendingOcr = $v['mime_type']==='application/pdf' && (bool)one("select 1 from processing_jobs where organization_id=? and document_id=? and version_id=? and type='ocr_local' and status='queued' limit 1",$org,$id,$vid);
    $data = ['ocrPending'=>$pendingOcr,'documentId' => $id, 'versionId' => $vid, 'text' => $v['extracted_text'], 'pages' => json_decode($v['pages'], true)];
    return $data + compact('data');
}
if ($op === 'restore' && $m === 'POST') {
    $x = savex('documents', $id, ['current_version_id' => $vid, 'size_bytes' => $v['size_bytes'], 'mime_type' => $v['mime_type'], 'status' => $v['extracted_text'] ? 'indexed' : 'stored', 'updated_at' => nowdb()]);
    auditx('documento.version_restaurada','documento',$id,$x['title']);
    return datax(docx($x));
}
if ($op === 'processing') {
    if ($m === 'GET') {
        return datax(array_map('outrow',rows('select * from processing_jobs where version_id=? and organization_id=? order by created_at desc',$vid,$org)));
    }
    permit('documents.process');
    return require __DIR__.'/Upload.php';
}
abort(404);
