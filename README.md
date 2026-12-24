# LegalCloud PHP V2

Aplicación multiempresa para organizar expedientes jurídicos, almacenar versiones de documentos y consultar su contenido. Una persona puede pertenecer a varias empresas con un rol diferente en cada una.

Esta guía levanta un entorno **local de desarrollo** en Windows con PowerShell, Docker Desktop y bases vacías. El registro con contraseña funciona sin configurar Google, correo saliente ni servicios de IA. Usa datos ficticios.

## 1. Antes de empezar

Instala [Git para Windows](https://git-scm.com/download/win) y [Docker Desktop](https://docs.docker.com/desktop/setup/install/windows-install/). Activa el motor de contenedores Linux con WSL 2 y espera a que Docker esté en ejecución. Usa una versión reciente de Docker Compose v2 compatible con varios archivos de entorno. La primera compilación requiere internet para descargar imágenes y dependencias.

Abre PowerShell y comprueba las herramientas.

```powershell
git --version
docker version
docker compose version
```

La salida de Docker debe incluir cliente y servidor. El puerto local 3000 debe estar libre. Docker instala PHP 8.3.36, Composer, Node.js 24, PostgreSQL 16 y las herramientas OCR dentro de los contenedores.

## 2. Clonar y preparar la configuración

```powershell
git clone https://github.com/huskarpandarian-gif/LegalCloud_PHP_V2.git
Set-Location .\LegalCloud_PHP_V2
Get-Content .\preparar.ps1
```

Revisa el script y ejecútalo una sola vez desde la raíz del clon.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\preparar.ps1
git status --short
```

El permiso de ejecución se aplica a ese proceso. El script se detiene si encuentra archivos de configuración previos. Genera cuatro archivos locales que Git debe ignorar.

| Archivo | Finalidad |
|---|---|
| `.env` | Puerto, conexión a Docker y servicios opcionales |
| `.env.split` | Contraseñas aleatorias para PostgreSQL y claves internas independientes |
| `frontend/firebase-applet-config.json` | Configuración web de demostración para compilar la interfaz |
| `auth-service/app/firebase.json` | Configuración de demostración del servicio de autenticación |

Guarda las credenciales de forma privada. Si pierdes el archivo de contraseñas, generarlo otra vez no cambia las claves del volumen existente.

## 3. Iniciar LegalCloud

Desde la raíz del proyecto define estos argumentos. Repite la primera línea cada vez que abras otra terminal. PowerShell expande `@lc` al ejecutar cada comando.

```powershell
$lc = @('-p','legalcloud-v2-local','--env-file','.env','--env-file','.env.split','-f','docker-compose.yml','-f','compose.local.yml')
docker compose @lc config --quiet
docker compose @lc up -d --build
docker compose @lc ps
```

Si la validación falla, corrige el error antes de iniciar. Espera a que la base figure como saludable y los seis contenedores estén en ejecución. Comprueba los servicios.

```powershell
Invoke-RestMethod http://localhost:3000/api/health | ConvertTo-Json -Depth 5
Start-Process 'http://localhost:3000'
```

Busca `ok = true` y los cinco servicios disponibles en `available`. El indicador de salud no comprueba el envío de correo, las credenciales externas ni un ciclo de OCR completo.

## 4. Primera prueba

1. En [LegalCloud](http://localhost:3000) elige **Crear cuenta gratis**. Registra una empresa de prueba con tu correo, nombre y una contraseña exclusiva de al menos 12 caracteres. Si aparece el inicio de sesión, entra con esos datos.
2. Crea un expediente y carga un PDF pequeño con texto seleccionable. Comprueba que aparece en Documentos y que se conserva tras recargar.
3. Abre otra sesión en un perfil independiente y crea otra organización con otro correo. Confirma que sus expedientes están separados.
4. Para probar invitaciones, configura el correo saliente del apartado 6. Desde **Usuarios y roles** invita al segundo usuario a la primera empresa. Acepta el enlace con la cuenta invitada y comprueba el selector de empresas. Una persona que ya pertenece a esa misma empresa se administra desde su fila.
5. Suspende solo la membresía de prueba y comprueba que el usuario conserva acceso a su otra empresa. Reactívala y revisa que recupera su rol anterior.

El plan gratuito limita las funciones disponibles. Por ejemplo, no incluye el permiso `documents.process`. Para probar el procesamiento manual usa una cuenta con plan y rol habilitados. Usa únicamente datos simulados en el flujo de facturación de prueba.

## 5. Arquitectura y datos

| Servicio | Puerto interno | Función |
|---|---:|---|
| gateway | 3000 | Entrada HTTP en 127.0.0.1 y enrutamiento |
| frontend | 5173 | Interfaz React, TypeScript y Vite |
| auth-service | 4001 | Cuentas, sesiones, empresas, roles e invitaciones |
| documents-service | 4002 | Expedientes, documentos, versiones y OCR |
| ai-service | 4003 | Conversaciones y asistente |
| db | 5432 | PostgreSQL 16 privado en la red de Compose |

El archivo `compose.local.yml` añade PostgreSQL y el volumen persistente `pgdata`. Al crear el volumen por primera vez, `infra/init.sql` crea tres roles de aplicación y ejecuta los scripts en el orden indicado.

| Base | Rol | Scripts dentro del servicio |
|---|---|---|
| legalcloud_auth_v2 | lc_auth | auth-service/schema/001_init.sql → invitations.sql → accounts.sql → auth-p3.sql |
| legalcloud_documents_v2 | lc_documents | documents-service/schema/001_init.sql |
| legalcloud_ai_v2 | lc_ai | ai-service/schema/001_init.sql |

El último script de autenticación incorpora `accounts.password_origin`. Los registros anteriores pueden aparecer con origen `unknown`. Conserva una copia de seguridad antes de migrar bases existentes. El arranque automático inicializa únicamente volúmenes nuevos.

**Si ya tienes una V2 operativa con PostgreSQL en Windows**, conserva su configuración y respaldos. Para continuar con esas bases usa el archivo base con `LC_DOCKER_HOST=host.docker.internal`, el puerto de tu servidor y las credenciales existentes. Omite el archivo local de Compose y el script de preparación. Comprueba primero que el esquema esté actualizado y que ambos JSON de Firebase existan. No vuelvas a ejecutar la inicialización sobre datos en uso.

```powershell
docker compose --env-file .env --env-file .env.split -f docker-compose.yml config --quiet
docker compose --env-file .env --env-file .env.split -f docker-compose.yml up -d --build
```

Los siguientes apartados usan los argumentos `@lc` del entorno local del paso 3.

## 6. Integraciones opcionales

### Google y Firebase

Crea una aplicación web en [Firebase](https://console.firebase.google.com/), activa Google en Authentication y autoriza el dominio `localhost`. Sustituye el contenido de los dos JSON de demostración por la configuración web del mismo proyecto en JSON válido, con `apiKey`, `authDomain`, `projectId` y `appId`. Nunca uses una clave privada de cuenta de servicio en el frontend. Reconstruye ambos servicios.

```powershell
docker compose @lc up -d --build frontend auth-service
```

Quien ya tiene una cuenta solo con Google puede crear más adelante una contraseña de LegalCloud desde Seguridad. Quien se registra con contraseña puede vincular Google desde allí. La contraseña de Google se introduce exclusivamente en la página oficial de Google.

### Invitaciones por correo

Activa la verificación en dos pasos del remitente y genera una [contraseña de aplicación](https://myaccount.google.com/apppasswords) si tu organización lo permite. En `.env` completa `LC_GMAIL_USER` y `LC_GMAIL_APP_PASSWORD` sin espacios. El envío usa SMTP de Gmail por el puerto 465. Las invitaciones duran 48 horas. La dirección de `LC_INVITE_URL` debe ser accesible desde el navegador del destinatario. Un enlace a localhost funciona en el mismo equipo.

### OCR, asistente y pagos

- El contenedor de documentos instala Poppler, Tesseract con español y Pillow. El trabajador `documents-service/ocr-worker.php` atiende trabajos pendientes. Revisa la lógica en `documents-service/app/Ocr.php`. Para probar usa una página escaneada legible y contrasta nombres, fechas y números con el original.
- Para habilitar Gemini configura `GEMINI_API_KEY`, `LEGALCLOUD_LLM_ENABLED=true` y un `GEMINI_MODEL` disponible en tu cuenta. El contenido puede enviarse a un servicio externo. Verifica autorización, privacidad y costes antes de habilitarlo.
- Deja `STRIPE_SECRET_KEY` vacía para pruebas locales simuladas. Para integrar Stripe utiliza exclusivamente credenciales de prueba durante el desarrollo.

Aplica cambios de entorno recreando los servicios afectados.

```powershell
docker compose @lc up -d auth-service documents-service ai-service
```

## 7. Operación y diagnóstico

```powershell
# Consultar registros recientes
docker compose @lc logs --tail 80 db gateway auth-service documents-service
# Verificar los idiomas disponibles para OCR
docker compose @lc exec documents-service tesseract --list-langs
# Comprobar la estructura de cuentas
docker compose @lc exec db psql -U lc_auth -d legalcloud_auth_v2 -c '\d public.accounts'
# Detener y reanudar conservando los contenedores
docker compose @lc stop
docker compose @lc start
```

Para aplicar cambios de código usa `docker compose @lc up -d --build`. Para retirar los contenedores y conservar el volumen usa `docker compose @lc down`. **Añadir -v elimina el volumen y sus bases de datos.**

| Síntoma | Qué comprobar |
|---|---|
| Docker no responde | Inicia Docker Desktop y revisa el motor Linux y WSL 2. |
| Puerto 3000 ocupado | Cambia LC_GATEWAY_PORT a 3001 y ajusta APP_URL y LC_INVITE_URL en .env. Vuelve a ejecutar up y abre http://localhost:3001. |
| Falta una variable | Comprueba la carpeta actual, ambos archivos de entorno y la definición de $lc. Usa config --quiet para evitar imprimir secretos. |
| Error de autenticación SQL | Comprueba que .env.split corresponde al volumen original. Consulta los registros de db antes de modificar datos. |
| Falla el primer inicio SQL | Revisa el primer error de db. El inicializador no repite los scripts en un volumen parcialmente creado. Conserva el volumen y prueba con otro nombre de proyecto y puerto libre. |
| El navegador muestra una versión antigua | Reconstruye frontend y recarga con Ctrl+F5. |
| Google no abre o falla | Comprueba las ventanas emergentes, los dominios autorizados y ambos JSON. La configuración inicial solo permite probar el acceso con contraseña. |
| No llega la invitación | Verifica el remitente, la contraseña de aplicación, el puerto 465 y la carpeta de correo no deseado. |
| OCR pendiente | Revisa los registros de documents-service, el idioma spa y los permisos del usuario. |

## 8. Seguridad y alcance

El proyecto usa servidores de desarrollo y un puerto local. Antes de exponerlo a internet, revisa HTTPS, servidores de producción, aislamiento entre organizaciones, gestión de secretos, límites de acceso y restauración de copias. No publiques credenciales, documentos jurídicos, enlaces de invitación, registros con datos personales ni respaldos. Revisa los archivos preparados con `git diff --cached --stat` antes de cada publicación.
