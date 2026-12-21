<?php
use Symfony\Component\Process\Process;

function readablePdf(string $s): bool {
    return preg_match('/[\pL\pN]/u', $s) === 1;
}

// Compare complete passes rather than joining duplicates or guessing missing digits.
function cardPass(callable $run, string $pixels, int $mode): array {
    $tsv=$run(['tesseract','stdin','stdout','-l','spa','--dpi','300','--psm',(string)$mode,
        '-c','tessedit_create_tsv=1'],$pixels);
    $score=0;
    $lines=[];
    foreach (explode("\n",$tsv) as $row) {
        $cells=explode("\t",$row,12);
        if (count($cells)!==12 || $cells[0]!=='5' || (float)$cells[10]<30) continue;
        $word=trim(mb_scrub($cells[11]));
        $count=preg_match_all('/[\pL\pN]/u',$word);
        if (!$count) continue;
        $key=implode(':',array_slice($cells,1,4));
        $lines[$key][]=$word;
        $score+=min(20,$count)*(float)$cells[10];
    }
    return [$score,implode("\n",array_map(fn($words)=>implode(' ',$words),$lines))];
}

function sparseScan(callable $run,string $bytes,string $n,string $original): string {
    $best=$original;
    $score=preg_match_all('/[\pL\pN]/u',$original)*55;
    $rgb=$run(['pdftoppm','-f',$n,'-l',$n,'-singlefile','-scale-to','2200','-'],$bytes);
    foreach (['color'=>11,'adaptive'=>6] as $filter=>$mode) {
        $pgm=$run(['python3','-I',__DIR__.'/ocr_card.py',$filter],$rgb);
        [$quality,$candidate]=cardPass($run,$pgm,$mode);
        if ($quality>max(100,$score)) {
            $best=$candidate;
            $score=$quality;
        }
        if ($score>5000 && $best!==$original) break;
    }
    return $best;
}

// No shared filenames. Only send the PDF or pixels through local pipes.
function pdfPages(string $bytes, int $seconds): array {
    $until = microtime(true) + $seconds;
    $run = static function(array $args, string $input) use ($until) {
        $left = $until - microtime(true);
        if ($left < .1) throw new RuntimeException('OCR timeout');
        $p = new Process($args, null, ['OMP_THREAD_LIMIT'=>'1']);
        return $p->setInput($input)->setTimeout(min(45, $left))->mustRun()->getOutput();
    };
    $raw = $run([env('PDFTOTEXT_BIN','pdftotext'),'-layout','-enc','UTF-8','-','-'], $bytes);
    $pages = explode("\f",preg_replace('/\f\z/', '', $raw));
    if(count($pages)>3000) throw new RuntimeException('PDF demasiado largo');
    foreach ($pages as $i => &$page) {
        $page = trim(str_replace("\0",'',mb_scrub($page)));
        if (preg_match_all('/[\pL\pN]/u',$page) >= 80) continue;
        $n = (string)($i+1);
        // Keep short digital pages intact unless they contain a substantial scan.
        if (readablePdf($page)) {
            $list = $run(['pdfimages','-f',$n,'-l',$n,'-list','-'],$bytes);
            if (!preg_match('/^\s*\d+\s+\d+\s+image\s+\d{3,}\s+\d{3,}\s/m',$list)) continue;
        }
        $pixels = $run(['pdftoppm','-f',$n,'-l',$n,'-singlefile','-scale-to','3200','-gray','-'],$bytes);
        $ocr = trim(mb_scrub($run(['tesseract','stdin','stdout','-l','spa','--dpi','300'],$pixels)));
        if (preg_match_all('/[\pL\pN]/u',$ocr)<65) {
            try {
                $ocr=sparseScan($run,$bytes,$n,$ocr);
            } catch (Throwable $e) {
                if (!readablePdf($ocr) && !readablePdf($page)) throw $e;
            }
        }
        if (readablePdf($ocr) && mb_strlen($ocr)>mb_strlen($page)) $page=$ocr;
        if (!readablePdf($page)) $page='';
    }
    return $pages;
}

function queueScan($org,$doc,$vid) {
    global $user;
    if (!in_array('documents.process',$user['permissions'],true)) return;
    one("insert into processing_jobs(id,organization_id,document_id,version_id,type,message)
        select ?,?,?,?,'ocr_local','OCR en cola' where not exists
        (select 1 from processing_jobs where organization_id=? and document_id=? and version_id=? and type='ocr_local' and (status<>'failed' or error_code='OCR_ADV_EMPTY')) returning id",
        uid(),$org,$doc,$vid,$org,$doc,$vid);
}
