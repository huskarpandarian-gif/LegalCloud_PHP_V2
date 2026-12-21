# Miembros e invitaciones en LegalCloud v2

Solo el administrador de la empresa activa con permiso de gestión puede invitar desde Usuarios y roles. La creación directa de miembros mediante POST /usuarios está deshabilitada. Se mantiene el registro inicial de empresas con su administrador y la consola separada de plataforma.

- Introduce el correo y el rol. Cada administrador ve y gestiona únicamente sus envíos en la empresa activa. El panel se muestra bajo la tabla de usuarios. El límite de plazas del plan sigue vigente.
- Cada enlace tiene una validez de 48 horas. Reenviar lo sustituye y cancelar lo invalida. Si hay un envío pendiente, debe resolverlo el remitente original. Un envío fallido no concede acceso.
- Una persona nueva elige Google o crea su contraseña desde el enlace. Una cuenta existente utiliza su método habilitado. No se crea otra empresa al aceptar. La identidad y la contraseña se comparten entre empresas. El rol, estado y nombre visible del perfil son propios de cada membresía.
- La aceptación con contraseña de una identidad anterior sin correo verificado requiere la clave vigente y una nueva. Las cuentas de prueba con correos ajenos o ficticios no deben usarse con datos reales. No vincules identidades únicamente por coincidencia de correo.
- Google requiere el mismo correo verificado de Firebase. Un alias de Gmail con +etiqueta no siempre coincide con el correo devuelto por Google. Si ya usas una contraseña, puedes vincular Google desde Seguridad con confirmación de identidad.
- Desde Contraseña → Seguridad puedes verificar un correo local, vincular Google, establecer contraseña tras identificarte con Google, desvincular Google si ya tienes contraseña y cerrar las otras sesiones. Para cambiar la dirección de una cuenta local verificada confirma la contraseña y el enlace de la nueva dirección. Desvincula Google antes de cambiar de correo.
- ¿Olvidaste tu contraseña? envía enlaces de un solo uso, válidos 20 minutos, a cuentas locales verificadas. Un correo antiguo sin verificar debe verificarse mientras se conoce la contraseña. Si se perdió, requiere revisión manual de identidad. No se permite restablecer cuentas antiguas solo por conocer el correo.
- Consulta README.md para configurar Gmail SMTP y dominios de Firebase. Los enlaces generados con localhost deben abrirse en el equipo que ejecuta LegalCloud.
