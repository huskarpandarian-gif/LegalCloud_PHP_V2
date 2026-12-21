<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?=e( $title)?> | SuperAdmin · LegalCloud AI</title>
  <link rel="preconnect" href="https://fonts.bunny.net">
  <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700|instrument-serif:400" rel="stylesheet">
  <link rel="stylesheet" href="/css/superadmin.css">
</head>
<body>
  <div class="sa-shell">
    <aside class="sa-sidebar">
      <a class="sa-brand" href="/superadmin">
        <span class="sa-brand-mark">lc.</span>
        <span>
          <strong>LegalCloud AI</strong>
          <small>Panel de plataforma</small>
        </span>
      </a>
      <nav class="sa-nav" aria-label="Navegación principal">
        <a href="/superadmin" class="<?=e( $activeNav === 'dashboard' ? 'is-active' : '')?>">Resumen</a>
        <a href="/superadmin/tenants" class="<?=e( $activeNav === 'tenants' ? 'is-active' : '')?>">Organizaciones</a>
        <a href="/superadmin/tenants/create" class="<?=e( $activeNav === 'create' ? 'is-active' : '')?>">Nueva organización</a>
      </nav>
      <div class="sa-sidebar-foot">
        <div class="sa-user">
          <strong><?=e( $superAdmin['name'])?></strong>
          <small><?=e( $superAdmin['email'])?></small>
        </div>
        <form method="POST" action="/superadmin/logout">
          <button type="submit" class="sa-link-btn">Cerrar sesión</button>
        <input type="hidden" name="_csrf" value="<?=e($csrf)?>"></form>
      </div>
    </aside>
    <main class="sa-main">
      <?php if ($flash) { ?>
        <div class="sa-flash" role="status"><?=e( $flash)?></div>
      <?php } ?>
      <?php if ($error) { ?>
        <div class="sa-error" role="alert"><?=e( $error)?></div>
      <?php } ?>
      <?=$body?>
    </main>
  </div>
</body>
</html>
