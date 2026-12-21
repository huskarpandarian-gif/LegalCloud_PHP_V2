<?php

$root = realpath(__DIR__.'/dist');
$path = realpath($root.rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)));
if (!$root) {
    http_response_code(503);
    exit;
}
if (!$path || !is_file($path) || !str_starts_with($path, $root.DIRECTORY_SEPARATOR)) {
    $path = $root.'/index.html';
}
$type = match (pathinfo($path, PATHINFO_EXTENSION)) {
    'js','mjs' => 'text/javascript','wasm' => 'application/wasm','css' => 'text/css','html' => 'text/html; charset=utf-8',default => mime_content_type($path)
};
header("Content-Type: $type");
readfile($path);
