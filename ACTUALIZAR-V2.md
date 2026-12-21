# LegalCloud PHP v2 | Actualizar desde la versión con invitaciones

El código base es LegalCloud_PHP en GitHub, revisión cd46532. Este ZIP contiene el proyecto completo. Conserva tu carpeta anterior y tus archivos privados por separado. No subas credenciales al repositorio.

## 1. Preparar la actualización en Windows

Se presupone que el archivo se llama LegalCloud-V2.zip y que estás en la raíz de la versión anterior, junto a docker-compose.yml. Extrae en una carpeta nueva. Si ya existe el destino, elige otro antes de empezar.

```powershell
Expand-Archive -LiteralPath "$env:USERPROFILE\Downloads\LegalCloud-V2.zip" -DestinationPath ..\Version2 -ErrorAction Stop
$destino = '..\Version2\LegalCloud-PHP'
Copy-Item .\.env, .\.env.split -Destination $destino -ErrorAction Stop
Copy-Item .\frontend\firebase-applet-config.json "$destino\frontend\firebase-applet-config.json"
Copy-Item .\auth-service\app\firebase.json "$destino\auth-service\app\firebase.json"
docker compose --env-file .env --env-file .env.split stop
```

Mantén Docker Desktop y PostgreSQL activos. Cierra las pestañas de la versión anterior. Comprueba si hay modificaciones locales adicionales con git status. La carpeta nueva no incluye el historial de Git.

## 2. Respaldo y migración

Primero ensaya con copias de las bases y datos de prueba. Antes de actualizar la instalación principal detén la actividad y realiza copias de seguridad en pgAdmin (clic derecho sobre cada base, Backup, formato Custom). Verifica que se pueden restaurar. Conserva en especial el respaldo completo de legalcloud_auth. Protege estos archivos porque incluyen información privada.

En pgAdmin abre Query Tool sobre **legalcloud_auth**. Comprueba el estado previo.

```sql
SELECT current_database(), to_regclass('public.organization_invitations') AS invitaciones,
       to_regclass('public.accounts') AS cuentas;
SELECT count(*) AS membresias_antes FROM users;
```

Si invitaciones existe y cuentas es NULL, abre desde la carpeta nueva **auth-service/accounts.sql**. Ejecuta el archivo completo, una sola vez, como propietario de las tablas o postgres. Comprueba COMMIT. Si existe accounts, no lo repitas. Si faltan las invitaciones en una instalación antigua, revisa primero la migración invitations.sql. En una instalación vacía sigue el README. No vuelvas a aplicar invitations.sql después de accounts.sql.

La migración bloquea tablas de autenticación, conserva los ID de membresías y organizaciones, traslada hashes e identificadores de Google a accounts, vacía las antiguas columnas de credenciales de users y cierra las sesiones de usuarios. No toca los esquemas de documentos ni IA. Agrupa perfiles de Google con el mismo correo normalizado y UID. Detiene la operación ante conflictos. No fuerces la unión de cuentas.

Si falla, ejecuta ROLLBACK en la misma pestaña y revisa el primer error. No arranques la versión nueva hasta resolverlo. Si se confirmó la migración y necesitas regresar a v1, detén v2, restaura el respaldo previo en un entorno controlado y vuelve a configurar v1. Cambiar solo de carpeta no revierte la migración. Los cambios de datos posteriores al respaldo requieren reconciliación.

```sql
SELECT count(*) AS membresias_despues, count(DISTINCT account_id) AS cuentas,
       count(*) FILTER (WHERE account_id IS NULL) AS sin_cuenta
FROM users;
SELECT count(*) AS inconsistencias FROM users u
LEFT JOIN accounts a ON a.id=u.account_id
WHERE a.id IS NULL OR a.email<>lower(trim(u.email));
```

El número de membresías debe coincidir con el anterior. Los dos contadores de problemas deben ser cero. Revisa que el rol de auth-service tenga los permisos necesarios sobre las tablas nuevas. El SQL los concede a los roles con UPDATE directo sobre users.

## 3. Levantar v2

Desde la misma terminal del paso 1, tras confirmar la migración, ejecuta

```powershell
Set-Location $destino
docker compose --env-file .env --env-file .env.split config --quiet
docker compose --env-file .env --env-file .env.split up -d --build
docker compose --env-file .env --env-file .env.split ps
Invoke-RestMethod http://localhost:3000/api/health | ConvertTo-Json -Depth 5
Start-Process 'http://localhost:3000'
```

Comprueba los cinco servicios. Si tienes errores, revisa los registros con docker compose --env-file .env --env-file .env.split logs --tail 80 auth-service. Evita publicar credenciales, códigos o enlaces de invitación.

## 4. Prueba de aceptación

1. Desde el administrador B invita a la dirección de un administrador A como responsable documental. Para probar SMTP usa un buzón de prueba que controles.
2. Sigue el enlace. Si A tiene contraseña, introduce su contraseña de LegalCloud. Si el correo todavía no estaba verificado, elige también una nueva contraseña personal diferente. Al confirmar se invalidan las demás sesiones. La contraseña de Gmail nunca se introduce en LegalCloud.
3. Comprueba que entras como responsable en B. Pulsa la empresa en la barra lateral para volver a A como administrador. Verifica ambas listas de expedientes, documentos, conversaciones e invitaciones.
4. Cierra sesión e inicia de nuevo con la contraseña vigente. Si hay más de una membresía activa, debe aparecer el selector. Suspender una membresía solo debe afectar a esa organización.
5. Revisa las opciones de Google, verificación, contraseña y sesiones en Configuración → Contraseña → Seguridad. Usa correos distintos para la superadministración de plataforma y los usuarios de empresas.
