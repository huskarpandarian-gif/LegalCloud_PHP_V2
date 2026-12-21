<?php

require_once __DIR__.'/Ocr.php';
$queued = false;

$again = isset($v);
$new = !$id;
if (!$again) {
    $file = $r->file('file');
    abort_unless($file && $file->isValid() && $file->getSize() <= 25 * 1024 * 1024, 422, 'Archivo no válido o mayor a 25 MB.');
    $bytes = $file->get();
    $filename = basename($file->getClientOriginalName());
    $mime = str_starts_with($bytes, '%PDF-') ? 'application/pdf' : $file->getMimeType();
    abort_unless(in_array($mime, ['application/pdf', 'text/plain']), 422, 'Se requiere un PDF o TXT.');
    $size = strlen($bytes);
    $base64 = base64_encode($bytes);
    $cid = $new ? request('caseId') : $doc['case_id'];
    $case = itemx('cases', $cid);
} else {
    $base64 = $v['content_base64'];
    $bytes = base64_decode($base64);
    $mime = $v['mime_type'];
}
$text = '';
$pages = [];
$index = $again || in_array('documents.process', $user['permissions']);
if ($index) {
    if ($mime === 'text/plain') {
        $text = $bytes;
    } else {
        try {
            $pages = pdfPages($bytes, 15);
            $text = implode("\f", $pages);
            if (!readablePdf($text)) $text = '';
        } catch (Throwable) {
            $queued = true;
        }
    }
    if ($mime === 'text/plain') {
        $text = trim(str_replace("\0", '', mb_scrub($text)));
        $pages = array_map('trim',explode("\f", $text));
    }
}
dbx()->beginTransaction();
one('select pg_advisory_xact_lock(hashtext(?))', $org);
$status = $text !== '' ? 'indexed' : 'stored';
if (!$again) {
    $limit = ['free' => 1, 'pro' => 100][$me['organization']['plan']] ?? 0;
    if ($limit) {
        abort_if(one('select coalesce(sum(size_bytes),0) n from document_versions where organization_id=?', $org)['n'] + $size > $limit * 1073741824, 422, 'Límite de almacenamiento alcanzado.');
    }
    if ($new) {
        $id = uid();
        $doc = addrow('documents', fieldsx(['categoryId', 'description']) + ['id' => $id, 'organization_id' => $org, 'case_id' => $cid, 'title' => request('title') ?: pathinfo($filename, PATHINFO_FILENAME), 'mime_type' => $mime, 'size_bytes' => $size]);
    }
    $num = one('select coalesce(max(version_number),0)+1 n from document_versions where organization_id=? and document_id=?', $org, $id)['n'];
    $vid = uid();
    $v = addrow('document_versions', ['id' => $vid, 'organization_id' => $org, 'document_id' => $id, 'version_number' => $num, 'file_name' => $filename, 'mime_type' => $mime, 'size_bytes' => $size, 'checksum' => hash('sha256', $bytes), 'change_note' => request('changeNote') ?: "Versión $num", 'uploaded_by' => $who, 'content_base64' => $base64]);
}
if ($index && $queued) {
    $job = one("select * from processing_jobs where organization_id=? and document_id=? and version_id=? and type='ocr_local' and status='queued'", $org,$id,$vid)
        ?: addrow('processing_jobs', ['id'=>uid(),'organization_id'=>$org,'document_id'=>$id,'version_id'=>$vid,'type'=>'ocr_local','message'=>'OCR en cola']);
    notice('OCR en cola',$doc['title'],'document',$id);
} elseif ($index) {
    $v = savex('document_versions', $vid, ['extracted_text' => $text, 'pages' => json_encode($pages)]);
    $job = addrow('processing_jobs', ['id' => uid(), 'organization_id' => $org, 'document_id' => $id, 'version_id' => $vid, 'status' => $text ? 'completed' : 'failed', 'progress' => 100, 'result_text' => $text, 'completed_at' => nowdb(), 'message' => $text ? 'Texto extraído' : 'Sin texto extraíble']);
    notice($text ? 'Documento indexado' : 'No se pudo extraer el texto', $doc['title'], 'document', $id);
}
if (!$again || (!$queued && $doc['current_version_id'] === $vid)) {
    $doc = savex('documents', $id, ['current_version_id' => $vid, 'mime_type' => $mime, 'size_bytes' => strlen($bytes), 'status' => $status, 'updated_at' => nowdb()]);
}
dbx()->commit();
auditx($again ? 'documento.procesado' : ($new ? 'documento.creado' : 'documento.nueva_version'), 'documento', $id, $doc['title'], ['caseId' => $doc['case_id'], 'versionId' => $vid]);
return $again ? datax(outrow($job)) : datax($new ? docx($doc) : outrow($v),201);
