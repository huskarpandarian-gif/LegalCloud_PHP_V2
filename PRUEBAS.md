# Registro de comprobaciones

Entorno de desarrollo Linux, PHP CLI 8.3.36 compilado desde la distribución oficial, Laravel 12.77.0, PostgreSQL 19 con datos ficticios, Node 24 para Vite y Chromium. La instalación del usuario utiliza PostgreSQL 16 y Windows. Las pruebas se realizaron sin acceso a sus datos.

- Los tres SQL de referencia coinciden byte por byte con los del proyecto Node. Se reutilizaron 16 tablas, sin ejecutar migraciones.
- Se comprobaron los permisos de conexión entre bases, el arranque conjunto, la compilación de React, la sintaxis PHP, la resolución de dependencias de Composer y la configuración de Compose.
- Se probaron el registro, el inicio y cierre de sesión, el listado de usuarios, la creación de usuario y el aislamiento de dos empresas en las lecturas de expedientes y documentos. La petición anónima devolvió 401 y la lectura de un recurso de otra empresa devolvió 404.
- En Chromium se recorrieron once secciones y se cargaron tres PDF en una sola selección. Se probaron por HTTP la extracción de texto, la búsqueda, la descarga idéntica al PDF enviado, la creación de categorías, un cambio de estado, avisos, un resumen periódico manual y las exportaciones PDF y XLSX. Se comprobó que la cuenta gratuita no podía usar conversaciones.
- Se probaron la entrada de superadministrador y sus vistas de resumen, listado, detalle y alta. Se verificaron respuestas SSE con un servidor simulado en una copia temporal de la API de IA y se recuperaron ambos mensajes y las citas desde PostgreSQL.
- El paquete apunta al proveedor real. No incluye el servidor de simulación ni credenciales privadas.

## Comprobaciones pendientes en destino

1. Probar en una copia de las bases de PostgreSQL 16 el inicio con una cuenta existente, volver a abrir documentos y conversaciones antiguos y confirmar las restricciones de cada rol.
2. Probar el arranque en Windows o construir las imágenes Docker. Aquí se validó la configuración de Compose y se ejecutaron los proyectos de forma local.
3. Comprobar Firebase, Gemini, OCR de escaneos y Stripe con credenciales de prueba. Revisar también las tareas programadas, cambios de plan, restauración de versiones y operaciones de administración antes de adoptar la versión.
4. Comparar los tamaños de pantalla y los resultados de búsqueda y auditoría habituales. La navegación verificada no constituye una comparación visual píxel a píxel ni una certificación completa de equivalencia.
