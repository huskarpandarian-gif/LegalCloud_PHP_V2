<?php

use Illuminate\Support\Facades\Http;

$r = request();
$path = '/'.$r->path();
$m = $r->method();
if ($path === '/up') {
    return ['ok' => true];
}
if ($path === '/api/health') {
    $a = ['gateway' => true];
    foreach (['auth', 'documents', 'ai', 'frontend'] as $name) {
        try {
            $ok = Http::timeout(3)->get(hostx($name).($name === 'frontend' ? '/' : '/health'))->ok();
        } catch (Throwable) {
            $ok = false;
        }
        $a[$name === 'frontend' ? $name : $name.'-service'] = $ok;
    }
    return ['ok' => !in_array(false, $a, true), 'architecture' => 'microservices', 'php' => PHP_VERSION, 'services' => array_keys($a), 'available' => $a];
}
if ($path === '/api/v1/openapi.yaml') {
    return response()->file(base_path('docs/openapi.yaml'));
}
abort_if(preg_match('~(^|/)(internal|\.\.?)(/|$)|[\\\\%]~i', rawurldecode($path)), 404);
[$first,$sub] = pathx();
$k = match (true) {
    str_starts_with($path, '/superadmin'),$first === 'settings' && !in_array($m, ['GET', 'HEAD']) => 'auth',
    !str_starts_with($path, '/api/v1/') => 'frontend',
    $first === 'conversations',$first === 'audit' && in_array($sub, ['resumen-ia', 'ai-summary']) => 'ai',
    in_array($first, ['auth', 'users', 'organization', 'billing', 'pagos', 'audit', 'audit-events']) => 'auth',
    default => 'documents'
};
$headers = ['X-Real-IP' => $r->ip()];
foreach (['Authorization', 'Accept', 'Content-Type', 'Cookie', 'Range'] as $h) {
    if ($r->header($h) && ($k !== 'frontend' || $h === 'Range')) {
        $headers[$h] = $r->header($h);
    }
}
$opts = ['allow_redirects' => false, 'http_errors' => false, 'timeout' => 125];
if ($r->allFiles()) {
    unset($headers['Content-Type']);
    foreach ($r->request->all() as $key => $v) {
        $opts['multipart'][] = ['name' => $key, 'contents' => $v];
    }
    foreach ($r->allFiles() as $key => $file) {
        abort_unless($file->isValid(), 422);
        $opts['multipart'][] = ['name' => $key, 'contents' => fopen($file->getPathname(), 'rb'), 'filename' => $file->getClientOriginalName(), 'headers' => ['Content-Type' => $file->getClientMimeType()]];
    }
} else {
    $opts['body'] = $r->getContent();
}
$opts['headers'] = $headers;
if ($k === 'ai' && preg_match('~/(stream|flujo)$~', $path)) {
    $opts['stream'] = true;
}
try {
    $up = (new GuzzleHttp\Client())->request($m, hostx($k).'/'.ltrim($r->getRequestUri(), '/'), $opts);
} catch (Throwable) {
    abort(502, "Servicio $k no disponible.");
}
if (str_starts_with($up->getHeaderLine('Content-Type'), 'text/event-stream')) {
    return response()->stream(function () use ($up) {
        $body = $up->getBody();
        while (!$body->eof()) {
            echo GuzzleHttp\Psr7\Utils::readLine($body);
            if (ob_get_level()) {
                ob_flush();
            }flush();
        }
    }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache', 'X-Accel-Buffering' => 'no']);
}
$res = response((string)$up->getBody(), $up->getStatusCode());
foreach (['Content-Type', 'Content-Disposition', 'Location', 'Cache-Control', 'Content-Range', 'Set-Cookie'] as $h) {
    if ($up->hasHeader($h)) {
        $res->headers->set($h,$up->getHeader($h));
    }
}
return $res;
