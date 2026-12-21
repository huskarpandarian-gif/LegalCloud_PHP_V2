<?php

use Illuminate\Support\Str;
use Illuminate\Support\Facades\Http;

function uid()
{
    return (string)Str::uuid();
}
function dbx()
{
    static $pdo;
    $k = strtoupper(explode('-', SERVICE)[0]).'_SQL_';
    $db = env($k.'DB_NAME');
    abort_unless($db, 503);
    return $pdo ??= new PDO('pgsql:host='.env('SQL_HOST', '127.0.0.1').';port='.env('SQL_PORT', 5432).';dbname='.$db, env($k.'USER'), env($k.'PASSWORD'), [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
function rows($q, ...$a)
{
    $s = dbx()->prepare($q);
    $s->execute($a);
    return $s->fetchAll();
}
function one($q, ...$a)
{
    return rows($q, ...$a)[0] ?? null;
}
function need($x)
{
    abort_unless($x, 404, 'Registro no encontrado.');
    return $x;
}
function addrow($t, $a)
{
    return one("insert into $t (".implode(',', array_keys($a)).') values ('.implode(',', array_fill(0, count($a), '?')).') returning *', ...array_values($a));
}
function editrow($t, $a, $where, ...$args)
{
    return need(one("update $t set ".implode(',', array_map(fn ($k) => "$k=?", array_keys($a)))." where $where returning *", ...array_merge(array_values($a), $args)));
}
function nowdb()
{
    return gmdate('c');
}
function outrow($a)
{
    if (!$a) {
        return null;
    }
    $b = [];
    foreach ($a as $k => $v) {
        if (in_array($k, ['account_id', 'password_hash', 'uid', 'organization_id', 'content_base64', 'extracted_text', 'pages', 'token_hash', 'session_hash'])) {
            continue;
        }
        $b[Str::camel($k)] = in_array($k, ['citations', 'detalle']) ? json_decode($v ?? '[]', true) : $v;
    }return $b;
}
function paged($items)
{
    $n = max(1, min(100, (int)request('perPage', 20)));
    $p = max(1, (int)request('page', 1));
    $t = count($items);
    return ['data' => array_slice(array_values($items), ($p - 1) * $n, $n), 'meta' => ['currentPage' => $p, 'perPage' => $n, 'total' => $t, 'lastPage' => max(1, ceil($t / $n))]];
}
function datax($x, $s = 200)
{
    return response()->json(['data' => $x], $s);
}
function hostx($k)
{
    return env(strtoupper($k).'_SERVICE_URL', 'http://127.0.0.1:'.['auth' => 4001, 'documents' => 4002, 'ai' => 4003, 'frontend' => 5173][$k]);
}
function rpc($k, $path, $body = null)
{
    $res = Http::timeout(30)->acceptJson()->withToken(request()->bearerToken() ?? '')->withHeaders(['X-Internal-Key' => env(strtoupper(explode('-', SERVICE)[0]).'_INTERNAL_KEY', '')])->send($body === null ? 'GET' : 'POST', hostx($k).$path, $body === null ? [] : ['json' => $body]);
    abort_unless($res->successful(), $res->status(), $res->json('message') ?? 'Error interno');
    return $res->json();
}
function secure(...$services)
{
    foreach ($services as $k) {
        $key = env(strtoupper($k).'_INTERNAL_KEY', '');
        if (strlen($key) >= 32 && hash_equals($key, request()->header('X-Internal-Key', ''))) {
            return;
        }
    }abort(403);
}
function permit($k)
{
    global $user;
    abort_unless(in_array($k, $user['permissions']), 403, 'Tu rol o plan no permite esta acción.');
}
function auditx($action, $type, $id, $name, $detail = [])
{
    global $user,$org;
    $event = ['accion' => $action, 'tipo_objeto' => $type, 'objeto_id' => $id, 'objeto_nombre' => mb_substr((string)$name, 0, 300), 'detalle' => $detail];
    if (SERVICE !== 'auth-service') {
        return rpc('auth', '/internal/log', $event);
    }
    $event['detalle'] = json_encode($detail);
    addrow('audit_log', $event + ['workspace_id' => $org, 'usuario_id' => $user['id'], 'usuario_nombre' => $user['name'], 'rol' => $user['role'], 'ip' => request()->header('X-Real-IP', request()->ip())]);
}
function initx()
{
    global $user,$org,$me;
    $me = rpc('auth', '/api/v1/auth/me');
    $org = $me['organization']['id'];
    $user = $me['user'];
}
function healthx()
{
    one('select 1');
    return ['ok' => true, 'service' => SERVICE, 'php' => PHP_VERSION, 'database' => 'postgresql'];
}
function modelx($prompt, $file = null)
{
    $key = env('GEMINI_API_KEY');
    abort_unless($key && env('LEGALCLOUD_LLM_ENABLED', true), 503, 'IA no disponible.');
    $parts = [['text' => $prompt]];
    if ($file) {
        $parts[] = ['inline_data' => ['mime_type' => 'application/pdf', 'data' => $file]];
    }
    $res = Http::timeout(100)->withHeaders(['x-goog-api-key' => $key])->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode(env('GEMINI_MODEL') ?: 'gemini-3.1-flash-lite').':generateContent', ['contents' => [['parts' => $parts]]]);
    return $res->json('candidates.0.content.parts.0.text') ?: abort(502, 'Gemini no devolvió una respuesta.');
}
function pathx()
{
    $p = preg_replace('#^api/v1/#', '', request()->path());
    return array_pad(explode('/', strtr($p, ['expedientes' => 'cases', 'documentos' => 'documents', 'categorias' => 'categories', 'versiones' => 'versions', 'procesamiento' => 'processing', 'descarga' => 'download', 'restaurar' => 'restore', 'archivar' => 'archive', 'transiciones' => 'transitions', 'texto' => 'text', 'busquedas' => 'searches', 'busqueda' => 'search', 'notificaciones' => 'notifications', 'lectura' => 'read', 'conversaciones' => 'conversations', 'mensajes' => 'messages', 'flujo' => 'stream', 'usuarios' => 'users', 'organizacion' => 'organization', 'auditoria' => 'audit', 'registrar' => 'register', 'iniciar-sesion' => 'login', 'cerrar-sesion' => 'logout', 'auth/yo' => 'auth/me'])), 7, '');
}
