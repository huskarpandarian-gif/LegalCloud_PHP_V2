<?php

require_once __DIR__.'/Ocr.php';
$internal = $t === 'internal';
if ($internal) {
    secure('ai');
}
permit($internal ? 'assistant.use' : 'search.use');
if ($t === 'searches') {
    return datax(array_map('outrow', rows('select * from search_history where organization_id=? and user_id=? order by created_at desc limit 50', $org, $who)));
}
$q = trim(request('query', request('question', '')));
$mode = request('mode', 'hybrid');
$cid = request('caseId');
$ids = request('documentIds', []);
abort_unless(is_array($ids), 422);
$case = $cid ? itemx('cases', $cid) : null;
if ($internal && $r->boolean('checkOnly')) {
    return ['validCase' => outrow($case)];
}
function normalizeLegal($text)
{
    return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', strtr(mb_strtolower($text), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n'])));
}
$phrase = normalizeLegal($q);
$raw = array_unique(array_filter(explode(' ', $phrase), fn ($x) => mb_strlen($x) >= 2));
$terms = array_slice(array_diff($raw, explode(' ', 'el la los las un una unos unas de del al a en con por para que se su sus y o u e es son fue ser como mas pero si no le les lo me te nos mi tu cual cuales quien quienes donde cuando este esta estos estas ese esa esos esas aquel aquella entre sobre sin hasta desde hacia ante bajo segun hay tiene tienen puede pueden todo toda todos todas uno dos')) ?: $raw, 0, 24);
$rank = function ($txt) use ($terms, $phrase) {
    $hay = normalizeLegal($txt);
    $score = mb_strlen($phrase) >= 3 && str_contains($hay, $phrase) ? 8 : 0;
    $found = [];
    $pos = null;
    foreach ($terms as $term) {
        if (($i = mb_strpos($hay, $term)) !== false) {
            $found[] = $term;
            $pos ??= $i;
            $score += 2 + min(4, substr_count($hay, $term)) * 0.6;
        }
    }
    if ($terms && count($found) === count($terms)) {
        $score += 4;
    }
    return [$score, $found, $pos];
};
$sql = 'select d.*,v.extracted_text,v.pages from documents d join document_versions v on d.current_version_id=v.id and v.organization_id=d.organization_id and v.document_id=d.id where d.organization_id=? and d.archived_at is null';
$params = [$org];
if ($cid) {
    $sql .= ' and d.case_id=?';
    $params[] = $cid;
}
if ($category = request('categoryId')) {
    $sql .= ' and d.category_id=?';
    $params[] = $category;
}
if ($ids) {
    $sql .= ' and d.id in ('.implode(',', array_fill(0, count($ids), '?')).')';
    $params = array_merge($params, array_values($ids));
}
$st = dbx()->prepare($sql);
$st->execute($params);
$hits = [];
$sources = [];
$seen = [];
$pending = [];
while ($doc = $st->fetch()) {
    $seen[] = $doc['id'];
    $pages = json_decode($doc['pages'], true) ?: [['page' => 1, 'text' => $doc['extracted_text']]];
    if ($internal && !readablePdf((string)$doc['extracted_text'])) {
        $v = itemx('document_versions', $doc['current_version_id']);
        $bytes = base64_decode($v['content_base64']);
        if ($v['mime_type'] === 'text/plain') {
            $text = $bytes;
        } else {
            queueScan($org,$doc['id'],$v['id']);
            $text = '';
        }
        if (trim($text)) {
            $pages = [];
            foreach (explode("\f", trim($text)) as $j => $txt) {
                $pages[] = trim($txt);
            }
            savex('document_versions', $v['id'], ['extracted_text' => $text, 'pages' => json_encode($pages)]);
            savex('documents', $doc['id'], ['status' => 'indexed']);
        } else {
            $pending[] = $doc['id'];
        }
    }

    [$titleScore,$titleTerms] = $rank($doc['title'].' '.$doc['description']);
    $bestScore = -1;
    $best = null;
    $combined = '';
    foreach ($pages as $j => $p) {
        $txt = is_string($p) ? $p : ($p['text'] ?? '');
        $page = is_array($p) ? ($p['page'] ?? $j + 1) : $j + 1;
        if (!trim($txt)) {
            continue;
        }
        if ($ids && mb_strlen($combined) < 100000) {
            $combined .= "[Página $page]\n".$txt."\n";
        }
        $tokens = preg_split('/\s+/u', trim($txt));
        for ($start = 0;$start < count($tokens);$start += 200) {
            $part = implode(' ', array_slice($tokens, $start, 240));
            [$score,$matches,$pos] = $rank($part);
            $len = $internal ? 800 : 360;
            $excerpt = mb_substr($part, max(0, (int)$pos - (int)($len * 0.28)), $len);
            $entry = ['documentId' => $doc['id'], 'versionId' => $doc['current_version_id'], 'title' => $doc['title'], 'page' => $page, 'excerpt' => $excerpt, 'content' => $part, 'score' => $score, 'relevance' => min(1, round($score / 20, 2))];
            if ($internal && !$ids && $score > 0) {
                $sources[] = $entry;
            }
            if ($score > $bestScore) {
                $best = $entry;
                $bestScore = $score;
                $bestTerms = $matches;
            }
            if ($start + 240 >= count($tokens)) {
                break;
            }
        }
    }
    if ($internal && $ids && $best) {
        $best['content'] = mb_substr($combined, 0, 100000);
        if (!$bestScore) {
            $best['relevance'] = 0.75;
        }
        $sources[] = $best;
    }
    $total = round($titleScore * 1.35 + max(0, $bestScore), 2);
    if (!$internal && $total > 0) {
        $hits[] = ['document' => docx($doc), 'score' => $total, 'page' => $bestScore > 0 ? $best['page'] : null, 'excerpt' => $bestScore > 0 ? $best['excerpt'] : ($doc['description'] ?: $doc['title']), 'match' => 'exact', 'highlights' => array_values(array_unique(array_merge($titleTerms, $bestTerms ?? [])))];
    }
}
$sort = fn ($a, $b) => $b['score'] <=> $a['score'];
if ($internal) {
    abort_if(array_diff($ids, $seen), 404);
    if ($ids) {
        usort($sources, fn ($a, $b) => array_search($a['documentId'], $ids) <=> array_search($b['documentId'], $ids));
    } else {
        usort($sources, $sort);
    }
    return ['validCase' => outrow($case), 'pending' => $pending, 'sources' => $ids ? $sources : array_slice($sources, 0, 6)];
}
usort($hits,$sort);
addrow('search_history',['id' => uid(), 'organization_id' => $org, 'user_id' => $who, 'query' => $q, 'mode' => $mode, 'total_hits' => count($hits)]);
return paged($hits);
