$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
foreach ($cmd in @('php','composer','node','npm.cmd','pdftotext')) {
    if (-not (Get-Command $cmd -ErrorAction SilentlyContinue)) { throw "Falta $cmd. Consulta README.md o usa Docker Desktop." }
}
if ((php -r 'echo PHP_VERSION;') -ne '8.3.36') { throw 'Se necesita PHP 8.3.36 en PATH.' }
$mods = php -m
foreach ($ext in @('curl','pdo_pgsql','mbstring','openssl','fileinfo','dom','xml','Phar','iconv','tokenizer')) {
    if ($mods -notcontains $ext) { throw "Activa $ext en php.ini" }
}
foreach ($file in @('.env','.env.split')) {
    if (-not (Test-Path $file)) { Copy-Item "..\LegalCloud\$file" ".\$file" }
}
foreach ($dir in @('auth-service','documents-service','ai-service','api-gateway')) {
    composer install --working-dir=$dir --no-dev --prefer-dist --no-interaction
    if ($LASTEXITCODE -ne 0) { throw "Error en Composer para $dir" }
}
npm.cmd --prefix frontend ci
if ($LASTEXITCODE -ne 0) { throw 'Error instalando React' }
npm.cmd --prefix frontend run build
if ($LASTEXITCODE -ne 0) { throw 'Error compilando frontend' }
php legalcloud.php check
if ($LASTEXITCODE -ne 0) { throw 'Revisa PostgreSQL y los archivos de entorno' }
Write-Host 'Listo. Ejecuta php legalcloud.php' -ForegroundColor Green
