<?php
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
$u = requiere_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'crear') {
        $nit = preg_replace('/[^0-9]/', '', explode('-', $_POST['nit'] ?? '')[0]);
        $nombre = trim($_POST['nombre'] ?? '');
        if ($nit === '' || $nombre === '') {
            flash('Escriba el NIT (sin dígito de verificación) y el nombre.', 'danger');
        } else {
            $st = $pdo->prepare('SELECT id FROM empresas WHERE nit = ?');
            $st->execute([$nit]);
            if ($st->fetch()) {
                flash('Ya existe una empresa con ese NIT.', 'warning');
            } else {
                $pdo->prepare('INSERT INTO empresas (nit, nombre, activa, creado) VALUES (?, ?, 1, ?)')->execute([$nit, $nombre, ahora()]);
                $id = (int)$pdo->lastInsertId();
                empresa_cuentas_iniciales($id);
                flash('Empresa creada. Revise la configuración antes de procesar el primer reporte.');
                redirigir('empresa_config.php?empresa=' . $id);
            }
        }
    } elseif ($accion === 'editar') {
        $pdo->prepare('UPDATE empresas SET nombre = ?, activa = ? WHERE id = ?')
            ->execute([trim($_POST['nombre']), isset($_POST['activa']) ? 1 : 0, (int)$_POST['id']]);
        flash('Empresa actualizada.');
    }
    redirigir('index.php');
}

$empresas = $pdo->query('SELECT e.*,
    (SELECT COUNT(*) FROM terceros t WHERE t.empresa_id = e.id AND t.estado = \'listo\') AS proveedores,
    (SELECT MAX(l.creado) FROM lotes l WHERE l.empresa_id = e.id) AS ultimo_lote
    FROM empresas e ORDER BY e.activa DESC, e.nombre')->fetchAll();

layout_inicio('Empresas', null, 'empresas');
?>
<div class="d-flex align-items-center mb-3">
  <h1 class="h4 mb-0 me-auto">Empresas</h1>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalNueva"><i class="bi bi-plus-lg me-1"></i>Nueva empresa</button>
</div>

<?php if (!$empresas): ?>
  <div class="card card-body text-center py-5">
    <i class="bi bi-buildings display-6 text-muted"></i>
    <p class="mt-3 mb-1 fw-semibold">Todavía no hay empresas</p>
    <p class="text-muted">Cree la primera empresa con su NIT. El sistema le pondrá las cuentas que definió el contador y podrá ajustarlas.</p>
  </div>
<?php else: ?>
<div class="card shadow-sm">
  <div class="table-responsive">
  <table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr><th>Empresa</th><th>NIT</th><th class="text-end">Proveedores configurados</th><th>Último lote</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($empresas as $e): ?>
      <tr class="<?= $e['activa'] ? '' : 'text-muted' ?>">
        <td class="fw-semibold"><?= h($e['nombre']) ?><?= $e['activa'] ? '' : ' <span class="badge text-bg-secondary">Inactiva</span>' ?></td>
        <td><?= h($e['nit']) ?></td>
        <td class="text-end"><?= (int)$e['proveedores'] ?></td>
        <td><?= $e['ultimo_lote'] ? h(substr($e['ultimo_lote'], 0, 16)) : '<span class="text-muted">—</span>' ?></td>
        <td class="text-end text-nowrap">
          <a class="btn btn-sm btn-primary" href="<?= h(url('procesar.php?empresa=' . $e['id'])) ?>"><i class="bi bi-file-earmark-arrow-up me-1"></i>Procesar</a>
          <a class="btn btn-sm btn-outline-secondary" href="<?= h(url('empresa_config.php?empresa=' . $e['id'])) ?>" title="Configuración"><i class="bi bi-sliders"></i></a>
          <button class="btn btn-sm btn-outline-secondary btn-editar" data-id="<?= $e['id'] ?>" data-nombre="<?= h($e['nombre']) ?>" data-activa="<?= $e['activa'] ?>" title="Editar"><i class="bi bi-pencil"></i></button>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
<?php endif; ?>

<div class="modal fade" id="modalNueva" tabindex="-1">
  <div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="crear">
    <div class="modal-header"><h2 class="modal-title h5">Nueva empresa</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <div class="mb-3"><label class="form-label">NIT</label><input name="nit" class="form-control" placeholder="Sin dígito de verificación" required>
        <div class="form-text">Debe ser igual al NIT que aparece en el reporte de la DIAN.</div></div>
      <div class="mb-3"><label class="form-label">Nombre o razón social</label><input name="nombre" class="form-control" required></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Crear empresa</button></div>
  </form></div>
</div>

<div class="modal fade" id="modalEditar" tabindex="-1">
  <div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="editar"><input type="hidden" name="id" id="ed-id">
    <div class="modal-header"><h2 class="modal-title h5">Editar empresa</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <div class="mb-3"><label class="form-label">Nombre</label><input name="nombre" id="ed-nombre" class="form-control" required></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="activa" id="ed-activa"><label class="form-check-label" for="ed-activa">Activa</label></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Guardar</button></div>
  </form></div>
</div>
<?php layout_fin([], <<<'JS'
$('.btn-editar').on('click', function () {
  $('#ed-id').val($(this).data('id'));
  $('#ed-nombre').val($(this).data('nombre'));
  $('#ed-activa').prop('checked', $(this).data('activa') == 1);
  new bootstrap.Modal('#modalEditar').show();
});
JS);
