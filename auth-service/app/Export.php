<?php

$table = [['Fecha', 'Usuario', 'Rol', 'Acción', 'Objeto', 'Detalle', 'IP']];
foreach ($events as $e) {
    $table[] = [$e['fechaHora'], $e['usuarioNombre'], $e['rolLabel'], $e['accionLabel'], $e['objetoNombre'], $e['detalleResumen'], $e['ip']];
}
if (request('format') === 'pdf') {
    $lines = [];
    foreach ($table as $row) {
        $s = preg_replace('/[[:cntrl:]]/', ' ', implode('  |  ', $row));
        foreach (mb_str_split($s, 134) as $line) {
            $lines[] = strtr(mb_convert_encoding($line, 'Windows-1252', 'UTF-8'), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
        }
    }
    $objs = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>'];
    $kids = [];
    $i = 4;
    foreach (array_chunk($lines, 44) as $page) {
        $kids[] = "$i 0 R";
        $stream = "BT /F1 9 Tf 30 555 Td 12 TL\n";
        foreach ($page as $line) {
            $stream .= "($line) Tj T*\n";
        }
        $stream .= "ET\n";
        $objs[$i] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 3 0 R >> >> /Contents '.($i + 1).' 0 R >>';
        $objs[$i + 1] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
        $i += 2;
    }
    $objs[2] = '<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ', $kids).'] >>';
    ksort($objs);
    $bytes = "%PDF-1.4\n";
    $ref = "xref\n0 $i\n0000000000 65535 f \n";
    foreach ($objs as $k => $obj) {
        $ref .= sprintf("%010d 00000 n \n", strlen($bytes));
        $bytes .= "$k 0 obj\n$obj\nendobj\n";
    }
    $n = strlen($bytes);
    $bytes .= $ref."trailer\n<< /Size $i /Root 1 0 R >>\nstartxref\n$n\n%%EOF";
    $type = 'application/pdf';
    $ext = 'pdf';
} else {
    $ext = 'xlsx';
    $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    $base = 'http://schemas.openxmlformats.org/';
    $ns = $base.'spreadsheetml/2006/main';
    $rel = $base.'officeDocument/2006/relationships';
    $xml = '<worksheet xmlns="'.$ns.'"><sheetData>';
    foreach ($table as $row) {
        $xml .= '<row>';
        foreach ($row as $val) {
            $xml .= '<c t="inlineStr"><is><t>'.htmlspecialchars((string)$val, ENT_XML1 | ENT_DISALLOWED, 'UTF-8').'</t></is></c>';
        }$xml .= '</row>';
    }
    $rels = fn ($kind, $target) => '<Relationships xmlns="'.$base.'package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/'.$kind.'" Target="'.$target.'"/></Relationships>';
    $files = [
        '[Content_Types].xml' => '<Types xmlns="'.$base.'package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
        '_rels/.rels' => $rels('officeDocument', 'xl/workbook.xml'),
        'xl/workbook.xml' => '<workbook xmlns="'.$ns.'" xmlns:r="'.$rel.'"><sheets><sheet name="Auditoría" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => $rels('worksheet', 'worksheets/sheet1.xml'),
        'xl/worksheets/sheet1.xml' => $xml.'</sheetData></worksheet>'];
    $path = sys_get_temp_dir().'/'.uid().'.zip';
    try {
        $zip = new PharData($path);
        foreach ($files as $f => $v) {
            $zip[$f] = $v;
        }unset($zip);
        $bytes = file_get_contents($path);
    } finally {
        if (file_exists($path)) {
            unlink($path);
        }
    }
}
return response($bytes, 200, ['Content-Type' => $type, 'Content-Disposition' => "attachment; filename=audit.$ext"]);
