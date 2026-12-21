<header class="sa-page-head">
  <div>
    <p class="sa-kicker">Organizaciones</p>
    <h1>Espacios registrados</h1>
    <p class="sa-muted">Gestiona planes, estado de acceso y administradores de cada organización.</p>
  </div>
  <div class="sa-actions">
    <a class="sa-btn sa-btn-primary" href="/superadmin/tenants/create">Nueva organización</a>
  </div>
</header>

<section class="sa-card">
  <div class="sa-table-wrap">
    <table class="sa-table">
      <thead>
        <tr>
          <th>Organización</th>
          <th>Slug</th>
          <th>Plan</th>
          <th>Estado</th>
          <th>Usuarios</th>
          <th>Creada</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($tenants) === 0) { ?>
          <tr>
            <td colspan="7" class="sa-muted">No hay organizaciones creadas todavía.</td>
          </tr>
        <?php } else { ?>
          <?php foreach($tenants as $tenant){ ?>
            <tr>
              <td><strong><?=e( $tenant['name'])?></strong></td>
              <td><code><?=e( $tenant['slug'])?></code></td>
              <td><span class="sa-badge sa-badge-plan-<?=e( $tenant['plan'])?>"><?=e( $tenant['plan'])?></span></td>
              <td><span class="sa-badge sa-badge-<?=e( $tenant['status'])?>"><?=e( $tenant['status'])?></span></td>
              <td><?=e( $tenant['userCount'])?></td>
              <td><?=e( substr($tenant['createdAt'],0,10))?></td>
              <td><a href="/superadmin/tenants/<?=e( $tenant['id'])?>">Administrar</a></td>
            </tr>
          <?php } ?>
        <?php } ?>
      </tbody>
    </table>
  </div>
  <?php if ($meta['lastPage'] > 1) { ?>
    <div class="sa-pagination sa-actions">
      <?php if ($meta['currentPage'] > 1) { ?>
        <a class="sa-btn sa-btn-quiet" href="/superadmin/tenants?page=<?=e( $meta['currentPage'] - 1)?>">Anterior</a>
      <?php } ?>
      <span class="sa-muted">Página <?=e( $meta['currentPage'])?> de <?=e( $meta['lastPage'])?> (<?=e( $meta['total'])?> en total)</span>
      <?php if ($meta['currentPage'] < $meta['lastPage']) { ?>
        <a class="sa-btn sa-btn-quiet" href="/superadmin/tenants?page=<?=e( $meta['currentPage'] + 1)?>">Siguiente</a>
      <?php } ?>
    </div>
  <?php } ?>
</section>
