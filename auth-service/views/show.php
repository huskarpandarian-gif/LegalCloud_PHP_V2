<header class="sa-page-head">
  <div>
    <p class="sa-kicker">Organización · <code><?=e( $tenant['slug'])?></code></p>
    <h1><?=e( $tenant['name'])?></h1>
    <p class="sa-muted">
      Plan <span class="sa-badge sa-badge-plan-<?=e( $tenant['plan'])?>"><?=e( $tenant['plan'])?></span>
      &nbsp;·&nbsp;
      Estado <span class="sa-badge sa-badge-<?=e( $tenant['status'])?>"><?=e( $tenant['status'])?></span>
    </p>
  </div>
  <div class="sa-actions">
    <a class="sa-btn sa-btn-quiet" href="/superadmin/tenants">Volver</a>
    <?php if ($tenant['status'] === 'active') { ?>
      <form method="POST" action="/superadmin/tenants/<?=e( $tenant['id'])?>/suspend">
        <button type="submit" class="sa-btn sa-btn-danger">Suspender</button>
      <input type="hidden" name="_csrf" value="<?=e($csrf)?>"></form>
    <?php } else { ?>
      <form method="POST" action="/superadmin/tenants/<?=e( $tenant['id'])?>/activate">
        <button type="submit" class="sa-btn sa-btn-primary">Activar</button>
      <input type="hidden" name="_csrf" value="<?=e($csrf)?>"></form>
    <?php } ?>
  </div>
</header>

<section class="sa-stats" aria-label="Resumen de la organización">
  <article>
    <span>Usuarios</span>
    <strong><?=e( $counts['users'])?></strong>
  </article>
  <article>
    <span>Expedientes</span>
    <strong><?=e( $counts['cases'])?></strong>
  </article>
  <article>
    <span>Documentos</span>
    <strong><?=e( $counts['documents'])?></strong>
  </article>
  <article>
    <span>Plan vigente</span>
    <strong><?=e( ucfirst($tenant['plan']))?></strong>
  </article>
</section>

<div class="sa-grid-2">
  <section class="sa-card">
    <div class="sa-card-head">
      <h2>Usuarios del espacio</h2>
    </div>
    <div class="sa-table-wrap">
      <table class="sa-table">
        <thead>
          <tr>
            <th>Nombre</th>
            <th>Correo</th>
            <th>Rol</th>
            <th>Estado</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($users) === 0) { ?>
            <tr>
              <td colspan="4" class="sa-muted">Sin usuarios registrados.</td>
            </tr>
          <?php } else { ?>
            <?php foreach($users as $user){ ?>
              <tr>
                <td><strong><?=e( $user['name'])?></strong></td>
                <td><?=e( $user['email'])?></td>
                <td><?=e( $user['role'])?></td>
                <td><span class="sa-badge sa-badge-<?=e( $user['status'] === 'active' ? 'active' : 'suspended')?>"><?=e( $user['status'])?></span></td>
              </tr>
            <?php } ?>
          <?php } ?>
        </tbody>
      </table>
    </div>
  </section>

  <div class="sa-form">
    <section class="sa-card">
      <div class="sa-card-head">
        <h2>Cambiar plan</h2>
      </div>
      <form class="sa-form" method="POST" action="/superadmin/tenants/<?=e( $tenant['id'])?>/plan">
        <label>
          Plan asignado
          <select name="plan" required>
            <option value="free" <?=e( $tenant['plan'] === 'free' ? 'selected' : '')?>>Free (1 GB, 3 cuentas)</option>
            <option value="pro" <?=e( $tenant['plan'] === 'pro' ? 'selected' : '')?>>Pro (100 GB, todas las funciones)</option>
            <option value="enterprise" <?=e( $tenant['plan'] === 'enterprise' ? 'selected' : '')?>>Enterprise (ilimitado)</option>
          </select>
        </label>
        <div class="sa-form-actions">
          <button type="submit" class="sa-btn sa-btn-primary">Guardar plan</button>
        </div>
      <input type="hidden" name="_csrf" value="<?=e($csrf)?>"></form>
    </section>

    <section class="sa-card">
      <div class="sa-card-head">
        <h2>Agregar administrador</h2>
      </div>
      <form class="sa-form" method="POST" action="/superadmin/tenants/<?=e( $tenant['id'])?>/admins">
        <label>
          Nombre
          <input type="text" name="name" required minlength="2" maxlength="160">
        </label>
        <label>
          Correo
          <input type="email" name="email" required maxlength="255">
        </label>
        <label>
          Contraseña (mínimo 12 caracteres)
          <input type="password" name="password" required minlength="12">
        </label>
        <label>
          Confirmar contraseña
          <input type="password" name="password_confirmation" required minlength="12">
        </label>
        <div class="sa-form-actions">
          <button type="submit" class="sa-btn sa-btn-primary">Crear administrador</button>
        </div>
      <input type="hidden" name="_csrf" value="<?=e($csrf)?>"></form>
    </section>
  </div>
</div>
