<header class="sa-page-head">
  <div>
    <p class="sa-kicker">Plataforma</p>
    <h1>Resumen general</h1>
    <p class="sa-muted">Estado de las organizaciones, planes y cuentas registradas en LegalCloud AI.</p>
  </div>
  <div class="sa-actions">
    <a class="sa-btn sa-btn-primary" href="/superadmin/tenants/create">Nueva organización</a>
  </div>
</header>

<section class="sa-stats" aria-label="Métricas de la plataforma">
  <article>
    <span>Organizaciones</span>
    <strong><?=e( $stats['tenants'])?></strong>
  </article>
  <article>
    <span>Activas</span>
    <strong><?=e( $stats['active'])?></strong>
  </article>
  <article>
    <span>Suspendidas</span>
    <strong><?=e( $stats['suspended'])?></strong>
  </article>
  <article>
    <span>Usuarios totales</span>
    <strong><?=e( $stats['users'])?></strong>
  </article>
</section>

<section class="sa-card">
  <div class="sa-card-head">
    <h2>Organizaciones recientes</h2>
    <a href="/superadmin/tenants">Ver todas</a>
  </div>
  <div class="sa-table-wrap">
    <table class="sa-table">
      <thead>
        <tr>
          <th>Organización</th>
          <th>Slug</th>
          <th>Plan</th>
          <th>Estado</th>
          <th>Usuarios</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($recentTenants) === 0) { ?>
          <tr>
            <td colspan="6" class="sa-muted">Todavía no hay organizaciones registradas.</td>
          </tr>
        <?php } else { ?>
          <?php foreach($recentTenants as $tenant){ ?>
            <tr>
              <td><strong><?=e( $tenant['name'])?></strong></td>
              <td><code><?=e( $tenant['slug'])?></code></td>
              <td><span class="sa-badge sa-badge-plan-<?=e( $tenant['plan'])?>"><?=e( $tenant['plan'])?></span></td>
              <td><span class="sa-badge sa-badge-<?=e( $tenant['status'])?>"><?=e( $tenant['status'])?></span></td>
              <td><?=e( $tenant['userCount'])?></td>
              <td><a href="/superadmin/tenants/<?=e( $tenant['id'])?>">Administrar</a></td>
            </tr>
          <?php } ?>
        <?php } ?>
      </tbody>
    </table>
  </div>
</section>
