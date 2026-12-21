<header class="sa-page-head">
  <div>
    <p class="sa-kicker">Organizaciones</p>
    <h1>Nueva organización</h1>
    <p class="sa-muted">Crea un nuevo espacio de trabajo y su administrador inicial.</p>
  </div>
  <div class="sa-actions">
    <a class="sa-btn sa-btn-quiet" href="/superadmin/tenants">Volver</a>
  </div>
</header>

<section class="sa-card">
  <form class="sa-form" method="POST" action="/superadmin/tenants">
    <fieldset>
      <legend>Datos de la organización</legend>
      <label>
        Nombre de la organización
        <input type="text" name="organization" required minlength="2" maxlength="180" value="<?=e( $form['organization'] ?: '')?>" placeholder="Ej. Estudio Jurídico Navarro">
      </label>
      <label>
        Plan
        <select name="plan" required>
          <option value="free" <?=e( ($form['plan'] ?: 'free') === 'free' ? 'selected' : '')?>>Free (1 GB, hasta 3 cuentas)</option>
          <option value="pro" <?=e( $form['plan'] === 'pro' ? 'selected' : '')?>>Pro (100 GB, OCR, búsqueda, asistente y auditoría)</option>
          <option value="enterprise" <?=e( $form['plan'] === 'enterprise' ? 'selected' : '')?>>Enterprise (sin límite de almacenamiento)</option>
        </select>
      </label>
      <label>
        Estado
        <select name="status" required>
          <option value="active" <?=e( ($form['status'] ?: 'active') === 'active' ? 'selected' : '')?>>Activa</option>
          <option value="suspended" <?=e( $form['status'] === 'suspended' ? 'selected' : '')?>>Suspendida</option>
        </select>
      </label>
    </fieldset>

    <fieldset>
      <legend>Administrador inicial</legend>
      <label>
        Nombre completo
        <input type="text" name="admin_name" required minlength="2" maxlength="160" value="<?=e( $form['admin_name'] ?: '')?>">
      </label>
      <label>
        Correo electrónico
        <input type="email" name="admin_email" required maxlength="255" value="<?=e( $form['admin_email'] ?: '')?>">
      </label>
      <label>
        Contraseña (mínimo 12 caracteres)
        <input type="password" name="admin_password" required minlength="12">
      </label>
      <label>
        Confirmar contraseña
        <input type="password" name="admin_password_confirmation" required minlength="12">
      </label>
    </fieldset>

    <div class="sa-form-actions">
      <a class="sa-btn sa-btn-quiet" href="/superadmin/tenants">Cancelar</a>
      <button type="submit" class="sa-btn sa-btn-primary">Crear organización</button>
    </div>
  <input type="hidden" name="_csrf" value="<?=e($csrf)?>"></form>
</section>
