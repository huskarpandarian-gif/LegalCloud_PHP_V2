# LegalCloud PHP v2

**Si ya usabas la versión con invitaciones, sigue [ACTUALIZAR-V2.md](ACTUALIZAR-V2.md) antes de arrancar.** Para cuentas y roles consulta [INVITACIONES.md](INVITACIONES.md).

Aplicación multiempresa para gestionar expedientes jurídicos, documentos y versiones, buscar contenido y consultar un asistente de IA. Cada organización administra sus miembros, roles e invitaciones.

**Guía de desarrollo local para Windows, PowerShell, Docker Desktop y PostgreSQL 16.** La aplicación se abre en [localhost:3000](http://localhost:3000). Para probar con correo y contraseña puedes empezar sin Gmail, Gemini ni Stripe. Usa datos ficticios.

[Instalación](#1-preparar-el-equipo) · [Bases de datos](#3-preparar-postgresql) · [Configuración](#4-crear-la-configuración-local) · [Arranque](#5-arrancar-y-comprobar) · [Integraciones](#7-integraciones) · [Problemas frecuentes](#9-problemas-frecuentes)

## 1. Preparar el equipo

- [Git para Windows](https://git-scm.com/download/win) y acceso al repositorio. En repositorios privados acepta la invitación de GitHub antes de clonar.
- [Docker Desktop](https://www.docker.com/products/docker-desktop/) con contenedores Linux y Compose v2 o posterior. Inícialo y espera a que el motor esté disponible.
- [PostgreSQL para Windows](https://www.postgresql.org/download/windows/) con pgAdmin 4. Conserva la contraseña del administrador local de PostgreSQL. Esta guía usa el puerto 5432.
- PowerShell y un navegador actualizado. La primera construcción necesita Internet. Docker instala PHP 8.3.36, Composer, Node.js para compilar React y las herramientas de PDF dentro de las imágenes.

Abre PowerShell en la carpeta donde quieras guardar el proyecto. Comprueba que Docker muestre Client y Server.

```powershell
git --version
docker version
docker compose version
Test-NetConnection localhost -Port 5432
```

## 2. Obtener el código

```powershell
git clone https://github.com/huskarpandarian-gif/LegalCloud_PHP.git
Set-Location .\LegalCloud_PHP
Test-Path .\docker-compose.yml
```

El último comando debe devolver `True`. Si ya tienes una copia, abre la terminal en la carpeta que contiene `docker-compose.yml`. Ejecuta todos los bloques de PowerShell desde esa raíz.

Git omite directorios vacíos. Crea los que Laravel necesita antes de construir las imágenes. Puedes repetir este paso después de clonar.

```powershell
foreach ($servicio in 'auth-service','documents-service','ai-service','api-gateway') {
    foreach ($dir in 'bootstrap/cache','storage/logs','storage/framework/cache/data','storage/framework/sessions','storage/framework/views') {
        New-Item -ItemType Directory -Force -Path "$servicio/$dir" | Out-Null
    }
}
```

## 3. Preparar PostgreSQL

Compose levanta cinco servicios. PostgreSQL corre en Windows, fuera de Compose. La clonación no incluye usuarios registrados, empresas, documentos ni una copia de los datos del equipo original.

### Instalación nueva con bases vacías

En pgAdmin conecta al servidor local como administrador. Para cada fila crea primero un rol en **Login/Group Roles → Create → Login/Group Role**. Activa **Can login**, asigna una contraseña distinta y conserva desactivados los permisos de superusuario y creación de roles. Luego usa **Databases → Create → Database** y selecciona el rol correspondiente como propietario.

| Base de datos | Rol propietario para desarrollo | Archivo inicial |
|---|---|---|
| legalcloud_auth | lc_auth | `auth-service/schema/001_init.sql` |
| legalcloud_documents | lc_documents | `documents-service/schema/001_init.sql` |
| legalcloud_ai | lc_ai | `ai-service/schema/001_init.sql` |

1. Abre **Query Tool** en cada base. Verifica la conexión con `SELECT current_database(), current_user;`.
2. Ejecuta los scripts con el rol propietario. Si estás conectado como administrador, ejecuta antes en esa pestaña `SET ROLE lc_auth;`, `SET ROLE lc_documents;` o `SET ROLE lc_ai;` según la fila. Confirma el cambio con `SELECT current_user;`. Así las tablas pertenecerán al usuario de la aplicación.
3. En esa misma sesión abre el archivo de la fila y ejecuta el contenido completo con F5. Revisa **Messages** antes de continuar. Repite para las tres bases. Cada esquema inicial se ejecuta una sola vez.
4. En **legalcloud_auth**, como `lc_auth`, ejecuta también `auth-service/invitations.sql` completo. Debe terminar con `COMMIT`. Este paso crea el historial de invitaciones y modifica los índices de usuarios para los perfiles por organización.
5. A continuación ejecuta `auth-service/accounts.sql` completo en legalcloud_auth como propietario. Se aplica una sola vez, después de invitations.sql.
6. Comprueba las tablas en cada base con la siguiente consulta SQL.

```sql
SELECT current_database() AS base, tablename AS tabla, tableowner AS propietario
FROM pg_tables
WHERE schemaname = 'public'
ORDER BY tablename;
```

Para el modo sin Docker restringe también CONNECT por base a su propio rol de servicio. El comando de comprobación rechaza roles con acceso a otras bases.

En una instalación limpia se esperan 11 tablas en auth, 7 en documents y 2 en ai. En auth debe aparecer `organization_invitations`. Cierra las pestañas de administración al terminar.

### Instalación con datos existentes

Haz un respaldo de las tres bases y verifica el esquema antes de actualizar. Omite los archivos `001_init.sql` en bases ya inicializadas. Si faltan las invitaciones, consulta [INVITACIONES.md](INVITACIONES.md) antes de aplicar la migración. Esta bloquea temporalmente `users`. Detén la actividad, usa el propietario de la tabla y, si falla la transacción, ejecuta `ROLLBACK;` e investiga el error. Conserva los archivos de entorno existentes.

## 4. Crear la configuración local

En una copia nueva, ejecuta una vez este bloque. Genera tres claves internas distintas con números aleatorios seguros. El bloque se detiene si ya existe cualquiera de los dos archivos. Si recibiste una configuración por un canal seguro, revisa los nombres y puertos en lugar de regenerarla.

```powershell
& {
    $ErrorActionPreference = 'Stop'
    if ((Test-Path .\.env) -or (Test-Path .\.env.split)) {
        throw 'Ya existe una configuracion. Revisa ambos archivos manualmente.'
    }
    function New-LegalCloudInternalKey {
        $bytes = New-Object byte[] 32
        $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
        try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
        [BitConverter]::ToString($bytes).Replace('-', '')
    }
    @"
APP_URL=http://localhost:3000
LC_GATEWAY_PORT=3000
LC_DOCKER_HOST=host.docker.internal
LC_DOCKER_PORT=5432
AUTH_INTERNAL_KEY=$(New-LegalCloudInternalKey)
DOCUMENTS_INTERNAL_KEY=$(New-LegalCloudInternalKey)
AI_INTERNAL_KEY=$(New-LegalCloudInternalKey)
LEGALCLOUD_LLM_ENABLED=false
GEMINI_API_KEY=
SUPERADMIN_NAME=Administrador
SUPERADMIN_EMAIL=
SUPERADMIN_PASSWORD=
STRIPE_SECRET_KEY=
"@ | Set-Content .\.env -Encoding ASCII
    @'
AUTH_SQL_DB_NAME=legalcloud_auth
AUTH_SQL_USER=lc_auth
AUTH_SQL_PASSWORD=CAMBIAR_AUTH
DOCUMENTS_SQL_DB_NAME=legalcloud_documents
DOCUMENTS_SQL_USER=lc_documents
DOCUMENTS_SQL_PASSWORD=CAMBIAR_DOCUMENTS
AI_SQL_DB_NAME=legalcloud_ai
AI_SQL_USER=lc_ai
AI_SQL_PASSWORD=CAMBIAR_AI
LC_GMAIL_USER=
LC_GMAIL_APP_PASSWORD=
LC_INVITE_URL=http://localhost:3000
'@ | Set-Content .\.env.split -Encoding ASCII
}
```

Abre el archivo de conexiones.

```powershell
notepad .\.env.split
```

Reemplaza los tres valores `CAMBIAR_...` con las contraseñas de los roles del paso 3. Para valores con `$`, espacios o `#`, usa comillas simples alrededor del valor en Compose. Guarda sin añadir la extensión .txt. Si PostgreSQL usa otro puerto, cambia `LC_DOCKER_PORT` en `.env`.

```powershell
git check-ignore -v .env .env.split
git ls-files -- .env .env.split
```

El primer comando debe mostrar ambas exclusiones y el segundo debe quedar vacío. Nunca subas estos archivos, claves privadas, respaldos de bases ni documentos de clientes. Evita compartir la salida completa de `docker compose config` porque puede revelar contraseñas.

## 5. Arrancar y comprobar

```powershell
docker compose --env-file .env --env-file .env.split config --quiet
```

Si termina sin errores, construye y levanta los servicios.

```powershell
docker compose --env-file .env --env-file .env.split up -d --build
docker compose --env-file .env --env-file .env.split ps
```

Espera unos segundos y consulta el gateway.

```powershell
Invoke-RestMethod http://localhost:3000/api/health | ConvertTo-Json -Depth 5
Start-Process 'http://localhost:3000'
```

Se espera `ok: true` y cinco valores `true` en `available`. Esta prueba comprueba disponibilidad. Para verificar escritura, permisos y lectura de datos completa también el paso 6. No se requiere un archivo comprobar.php.

| Servicio | Puerto | Función |
|---|---:|---|
| gateway (api-gateway) | 3000 | Entrada web y API, único puerto publicado en 127.0.0.1 |
| frontend | 5173 | Interfaz React y Tailwind compilada |
| auth-service | 4001 | Organizaciones, sesiones, usuarios, roles, invitaciones y auditoría |
| documents-service | 4002 | Expedientes, documentos, versiones, búsqueda y procesamiento |
| ai-service | 4003 | Conversaciones, mensajes y consultas al asistente |

## 6. Primera sesión y pruebas funcionales

1. Abre [LegalCloud](http://localhost:3000), selecciona **Crear cuenta gratis** y registra una organización de prueba con una dirección que controles. Para probar después el acceso con Google utiliza otra dirección.
2. Crea un expediente y carga un PDF de prueba con texto seleccionable. Actualiza la página y comprueba que puedes volver a abrirlo.
3. Como administrador entra en **Usuarios y roles**. El historial aparece debajo de la tabla de usuarios. Al navegar a Categorías o Procesamiento debe desaparecer.
4. En otro perfil del navegador registra una segunda organización. Comprueba que no muestra expedientes, documentos, conversaciones ni invitaciones de la primera.
5. Con Gmail y Firebase configurados, invita a una cuenta de prueba. Comprueba la aceptación y el rol asignado. Otro administrador solo debe ver las invitaciones que él envió en su organización. Un consultor no debe poder gestionarlas.
6. Sin sesión, las rutas `/api/v1/auth/me`, `/api/v1/expedientes` y `/api/v1/conversaciones` deben responder 401. El gateway debe responder 404 en `/api/v1/internal/context`.

## 7. Integraciones

### Google y Firebase Authentication

Para usar Google, verifica que los dos archivos de configuración web se refieran al mismo proyecto.

```powershell
(Get-Content .\frontend\firebase-applet-config.json -Raw | ConvertFrom-Json).projectId
(Get-Content .\auth-service\app\firebase.json -Raw | ConvertFrom-Json).projectId
```

En [Firebase Console](https://console.firebase.google.com/) registra una aplicación web si necesitas tu propio entorno. En **Authentication → Método de acceso** habilita Google y configura el correo de soporte. En **Configuración → Dominios autorizados** incluye `localhost` sin protocolo ni puerto.

Si cambias de proyecto, copia la configuración web en ambos JSON con las propiedades `apiKey`, `authDomain`, `projectId`, `storageBucket`, `messagingSenderId` y `appId`. Usa JSON válido, sin el código JavaScript del SDK. Nunca guardes una clave privada de cuenta de servicio en estos archivos. Reconstruye frontend y auth-service después del cambio.

### Invitaciones por Gmail SMTP

Activa la verificación en dos pasos en la cuenta remitente. Genera una [contraseña de aplicación](https://myaccount.google.com/apppasswords) si tu organización lo permite. Edita las líneas existentes de `.env.split`.

| Variable | Valor |
|---|---|
| LC_GMAIL_USER | Dirección Gmail del remitente |
| LC_GMAIL_APP_PASSWORD | Contraseña de aplicación de 16 caracteres sin espacios |
| LC_INVITE_URL | Origen de la web, por ejemplo http://localhost:3000 |

Se usa TLS en smtp.gmail.com, puerto 465. Recrea auth-service tras guardar. El destinatario acepta con sus credenciales de LegalCloud o con Google según los métodos vinculados. Consulta [INVITACIONES.md](INVITACIONES.md).

**Los enlaces con localhost solo funcionan en el equipo que ejecuta la aplicación.** Para invitar desde otros equipos se necesita un despliegue HTTPS accesible, configurar APP_URL y LC_INVITE_URL y autorizar el dominio en Firebase. Compartir el repositorio permite crear instalaciones independientes.

### Gemini, administración y pagos

- **Gemini**. Configura `GEMINI_API_KEY` y `LEGALCLOUD_LLM_ENABLED=true` en `.env`. Puedes definir `GEMINI_MODEL` con un modelo disponible en tu cuenta. Recrea documents-service y ai-service. La IA y el OCR de imágenes requieren configuración adicional al procesamiento básico de PDF. Revisa costes y privacidad antes de enviar contenido a servicios externos.
- **Superadministración**. Para administrar la plataforma configura `SUPERADMIN_EMAIL`, `SUPERADMIN_NAME` y una contraseña única de al menos 12 caracteres en `SUPERADMIN_PASSWORD`. Recrea auth-service e inicia sesión con esas credenciales. El primer acceso puede crear el registro en super_admins. Cambiar la variable no restablece una cuenta existente. El administrador de una empresa tiene permisos diferentes.
- **Stripe**. Deja `STRIPE_SECRET_KEY` vacía para la demostración. Utiliza únicamente datos de prueba durante el desarrollo.

## 8. Operación diaria

Ejecuta cada bloque según la tarea. Para volver a iniciar los servicios con la configuración local usa

```powershell
docker compose --env-file .env --env-file .env.split up -d
```

Para detenerlos sin eliminar los contenedores usa

```powershell
docker compose --env-file .env --env-file .env.split stop
```

Para revisar los últimos mensajes de los servicios usa

```powershell
docker compose --env-file .env --env-file .env.split logs --tail 80 gateway auth-service frontend
```

Para aplicar cambios de Gmail o superadministración usa

```powershell
docker compose --env-file .env --env-file .env.split up -d --force-recreate --no-deps auth-service
```

Para aplicar cambios de Gemini usa

```powershell
docker compose --env-file .env --env-file .env.split up -d --force-recreate --no-deps documents-service ai-service
```

Para reconstruir después de modificar Firebase, autenticación o interfaz usa

```powershell
docker compose --env-file .env --env-file .env.split up -d --build --no-deps auth-service frontend
```

Para obtener una actualización revisa primero `git status`, conserva tus cambios locales y respalda las bases antes de aplicar cambios de esquema. Comprueba las notas de la versión tras descargar el código.

```powershell
git pull --ff-only
docker compose --env-file .env --env-file .env.split up -d --build
```

## 9. Problemas frecuentes

| Síntoma | Qué revisar |
|---|---|
| dockerDesktopLinuxEngine o falta Server | Inicia Docker Desktop en modo Linux y espera a que responda docker version. |
| Falta .env.split o una clave interna | Ejecuta desde la raíz con ambos --env-file. Comprueba que existan las tres claves del paso 4, distintas y de 32 caracteres o más. |
| Error de construcción en storage o bootstrap/cache | Repite la creación de carpetas del paso 2 y reconstruye. |
| Connection refused o timeout de PostgreSQL | Comprueba el servicio, puerto, host.docker.internal, listen_addresses, pg_hba.conf y firewall. Autoriza únicamente las conexiones necesarias desde Docker con autenticación. |
| Password authentication failed | Verifica el rol y la contraseña de la base correspondiente en .env.split. Recrea el servicio. |
| Permission denied for table | Revisa tableowner en el paso 3. El propietario de la base y el creador de sus tablas pueden ser roles distintos. |
| relation organization_invitations does not exist | Revisa la migración de invitaciones en legalcloud_auth. |
| Puerto 3000 ocupado | Detén la instancia anterior o cambia LC_GATEWAY_PORT, APP_URL y LC_INVITE_URL al mismo puerto y vuelve a levantar Compose. |
| auth/unauthorized-domain | Verifica el dominio autorizado en el proyecto Firebase que usa la interfaz. Abre localhost si autorizaste localhost. |
| La invitación no llega | Comprueba la contraseña de aplicación, el puerto 465, spam, el estado de entrega y los registros de auth-service. |
| Sigue apareciendo la interfaz anterior | Reconstruye frontend y recarga con Ctrl + F5. |
| El repositorio no incluye .env | Es intencional. Genera ambos archivos en el paso 4. |

## 10. Alternativa sin Docker en Windows

Completa los pasos 2 a 4. Instala PHP CLI exactamente 8.3.36, Composer 2, Node.js 24 con npm y Poppler con pdftotext en PATH. Habilita curl, pdo_pgsql, mbstring, openssl, fileinfo, dom, xml, Phar, iconv, tokenizer y zip. Para la conexión local añade SQL_HOST=127.0.0.1 y SQL_PORT=5432 a .env según tu servidor. Detén antes la versión Docker para liberar el puerto.

```powershell
php --ini
php -v
php -m
.\instalar.ps1
php legalcloud.php check
php legalcloud.php
```

Crea ambos archivos de entorno antes de ejecutar instalar.ps1 para evitar que intente copiarlos desde una carpeta hermana. El lanzador transmite las variables de Gmail a auth-service. Usa Compose para reproducir la configuración SMTP de esta guía. Para recompilar la interfaz local ejecuta `npm.cmd --prefix frontend run build`. Detén el lanzador con Ctrl + C.

---

Esta configuración usa servidores de desarrollo y un gateway limitado a la máquina local. Antes de un despliegue real revisa HTTPS, control de acceso, gestión de secretos, copias de seguridad y tratamiento de información jurídica.
