<?php

// Orquestador local. No ejecuta migraciones ni crea tablas.
chdir(__DIR__);
if (PHP_VERSION !== '8.3.36') {
    fwrite(STDERR, "Requiere PHP 8.3.36. Versión activa: ".PHP_VERSION."\n");
    exit(1);
}
require 'api-gateway/vendor/autoload.php';
foreach (['.env', '.env.split'] as $file) {
    if (!is_file($file)) {
        throw new RuntimeException("Falta $file en la raíz.");
    }
}
$cfg = array_replace(Dotenv\Dotenv::parse(file_get_contents('.env')), Dotenv\Dotenv::parse(file_get_contents('.env.split')));
$common = array_intersect_key(getenv(), array_flip(['PATH', 'Path', 'HOME', 'USERPROFILE', 'SystemRoot', 'SYSTEMROOT', 'TEMP', 'TMP', 'TMPDIR', 'ComSpec', 'PATHEXT', 'PHP_INI_SCAN_DIR', 'PHPRC', 'SSL_CERT_FILE', 'CURL_CA_BUNDLE']));
$mode = $argv[1] ?? 'dev';
$services = ['auth-service' => 4001, 'documents-service' => 4002, 'ai-service' => 4003, 'frontend' => 5173, 'api-gateway' => (int)($cfg['LC_GATEWAY_PORT'] ?? 3000)];
$names = [];
$keys = [];
foreach (['AUTH', 'DOCUMENTS', 'AI'] as $s) {
    foreach (['SQL_DB_NAME', 'SQL_USER', 'SQL_PASSWORD', 'INTERNAL_KEY'] as $key) {
        if (empty($cfg[$s.'_'.$key])) {
            throw new Exception("Falta {$s}_$key");
        }
    }
    $keys[] = $cfg[$s.'_INTERNAL_KEY'];
    $names[] = $cfg[$s.'_SQL_DB_NAME'];
}
if (count(array_unique($names)) !== 3 || count(array_unique($keys)) !== 3 || min(array_map('strlen', $keys)) < 32) {
    throw new Exception('Comprueba las tres bases y las claves internas.');
}
if ($mode === 'check') {
    foreach (['AUTH' => 'users', 'DOCUMENTS' => 'cases', 'AI' => 'conversations'] as $s => $table) {
        $db = $cfg[$s.'_SQL_DB_NAME'];
        $pdo = new PDO('pgsql:host='.($cfg[$s.'_SQL_HOST'] ?? $cfg['SQL_HOST'] ?? '127.0.0.1').';port='.($cfg['SQL_PORT'] ?? 5432).';dbname='.$db, $cfg[$s.'_SQL_USER'], $cfg[$s.'_SQL_PASSWORD']);
        $pdo->query("select id from $table limit 0");
        foreach (array_diff($names, [$db]) as $other) {
            $q = $pdo->prepare("select has_database_privilege(current_user,?,'CONNECT')");
            $q->execute([$other]);
            if ($q->fetchColumn()) {
                throw new Exception("Revisar permisos de $db sobre $other.");
            }
        }
        echo "$db OK\n";
    }
    exit;
}
if (!is_file('frontend/dist/index.html')) {
    throw new Exception('Ejecuta npm run build en frontend.');
}
if ($mode !== 'dev' && !isset($services[$mode])) {
    throw new Exception('Proyecto no reconocido.');
}
$jobs = [];
register_shutdown_function(function () use (&$jobs) {foreach ($jobs as $job) {if (is_resource($job)) {proc_terminate($job); } }});
if (function_exists("sapi_windows_set_ctrl_handler")) {
    sapi_windows_set_ctrl_handler(function ($signal) {exit;});
}
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, fn () => exit);
    pcntl_signal(SIGINT, fn () => exit);
}
foreach ($services as $folder => $port) {
    if ($mode !== 'dev' && $mode !== $folder) {
        continue;
    }
    $socket = @stream_socket_server("tcp://127.0.0.1:$port");
    if (!$socket) {
        throw new Exception("Puerto $port ocupado. Detén el proyecto anterior.");
    }
    fclose($socket);
    $env = $common + ['APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32))];
    $s = strtoupper(explode('-', $folder)[0]);
    if (in_array($s, ['AUTH', 'DOCUMENTS', 'AI'])) {
        $env['SQL_HOST'] = $cfg[$s.'_SQL_HOST'] ?? $cfg['SQL_HOST'] ?? '127.0.0.1';
        $env['SQL_PORT'] = $cfg['SQL_PORT'] ?? '5432';
        foreach ($cfg as $k => $v) {
            if (str_starts_with($k, $s.'_SQL_') || ($k === $s.'_INTERNAL_KEY' || ($s !== 'AI' && str_ends_with($k, '_INTERNAL_KEY'))) || ($s === 'AUTH' && preg_match('/^(SUPERADMIN_|STRIPE_|APP_URL|LC_GMAIL_|LC_INVITE_URL|LC_SCHEDULER)/', $k)) || ($s !== 'AUTH' && preg_match('/^(GEMINI_|LEGALCLOUD_LLM_ENABLED|PDFTOTEXT_BIN)/', $k))) {
                $env[$k] = $v;
            }
        }
    }
    $cmd = [PHP_BINARY, '-d', 'memory_limit=512M', '-d', 'upload_max_filesize=26M', '-d', 'post_max_size=30M', '-d', 'max_execution_time=160', '-S', "127.0.0.1:$port", $folder === 'frontend' ? 'router.php' : 'public/index.php'];
    $jobs[] = proc_open($cmd, [STDIN, STDOUT, STDERR], $pipes, __DIR__.'/'.$folder, $env);
    if ($s === 'AUTH' && ($cfg['LC_SCHEDULER'] ?? 'true') !== 'false') {
        $jobs[] = proc_open([PHP_BINARY, 'schedule.php'], [STDIN, STDOUT, STDERR], $pipes, __DIR__.'/'.$folder, $env);
    }
    echo "$folder http://127.0.0.1:$port\n";
}
while (true) {
    sleep(1);
    foreach ($jobs as $j) {
        if (!proc_get_status($j)['running']) {
            throw new Exception('Proceso detenido, revisa los mensajes anteriores.');
        }
    }
}
