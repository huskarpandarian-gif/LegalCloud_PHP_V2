<?php
require __DIR__.'/vendor/autoload.php';
const SERVICE='documents-service';
require __DIR__.'/app/Common.php';
require __DIR__.'/app/Ocr.php';
while (true) {
    $j=one("select id,organization_id,document_id,version_id from processing_jobs
        where type='ocr_local' and status='queued' order by created_at limit 1");
    if (!$j) {sleep(3);continue;}
    $keys=[$j['organization_id'],$j['document_id'],$j['version_id']];
    $v=one("select content_base64 from document_versions where organization_id=? and document_id=? and id=? and mime_type='application/pdf'",...$keys);
    $text='';
    try {
        if ($v) {
            $pages=pdfPages(base64_decode($v['content_base64']),1800);
            $text=implode("\f",$pages);
        }
    } catch (Throwable) { error_log('OCR local incompleto'); }
    $ok=readablePdf($text);
    dbx()->beginTransaction();
    $job=one("update processing_jobs set status=?,progress=100,completed_at=now(),message=?,result_text=?,error_code=?
        where id=? and organization_id=? and document_id=? and version_id=? and status='queued' returning id",
        $ok?'completed':'failed',$ok?'Texto extraído':'No se pudo leer el PDF',$ok?$text:'',$ok?null:'OCR_ADV_EMPTY',$j['id'],...$keys);
    if ($job && $ok) {
        one('update document_versions set extracted_text=?,pages=? where organization_id=? and document_id=? and id=? returning id',
            $text,json_encode($pages,JSON_THROW_ON_ERROR),...$keys);
        one("update documents set status='indexed',updated_at=now() where organization_id=? and id=? and current_version_id=? and archived_at is null returning id",...$keys);
    }
    dbx()->commit();
    unset($v,$pages,$text);
}
