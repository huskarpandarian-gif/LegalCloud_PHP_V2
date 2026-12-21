$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
foreach ($path in '.env','.env.split','frontend/firebase-applet-config.json','auth-service/app/firebase.json') {
    if (Test-Path $path) { throw "Ya existe $path. Conserva tu configuracion y usa docker compose." }
}
function New-LocalSecret {
    $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $bytes = New-Object byte[] 32
        $rng.GetBytes($bytes)
        [BitConverter]::ToString($bytes).Replace('-','').ToLowerInvariant()
    } finally { $rng.Dispose() }
}
@"
LC_GATEWAY_PORT=3000
LC_DOCKER_HOST=db
LC_DOCKER_PORT=5432
APP_URL=http://localhost:3000
LC_INVITE_URL=http://localhost:3000
LEGALCLOUD_LLM_ENABLED=false
LC_GMAIL_USER=
LC_GMAIL_APP_PASSWORD=
GEMINI_API_KEY=
STRIPE_SECRET_KEY=
"@ | Set-Content .env -Encoding ascii
"POSTGRES_PASSWORD=$(New-LocalSecret)" | Set-Content .env.split -Encoding ascii
foreach ($name in 'auth','documents','ai') {
    $prefix = $name.ToUpperInvariant()
    @"
${prefix}_SQL_DB_NAME=legalcloud_${name}_v2
${prefix}_SQL_USER=lc_$name
${prefix}_SQL_PASSWORD=$(New-LocalSecret)
${prefix}_INTERNAL_KEY=$(New-LocalSecret)
"@ | Add-Content .env.split -Encoding ascii
}
$demo = '{"apiKey":"demo-local","authDomain":"demo-local.firebaseapp.com","projectId":"demo-local","appId":"1:123456789:web:demo"}'
$demo | Set-Content frontend/firebase-applet-config.json -Encoding ascii
$demo | Set-Content auth-service/app/firebase.json -Encoding ascii
Write-Output 'Configuracion local creada. Usa el registro con correo y contrasena.'
