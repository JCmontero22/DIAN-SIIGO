<?php
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
requiere_login();
$empresa = empresa_requerida();
$id = (int)$empresa['id'];

$st = db()->prepare('SELECT nit, nombre, cuenta, regimen, declarante, concepto_ret, centro_costo, estado FROM terceros WHERE empresa_id = ? ORDER BY estado DESC, nombre');
$st->execute([$id]);
$terceros = $st->fetchAll();
$cuentas = array_map(fn($c) => ['codigo' => $c['codigo'], 'nombre' => $c['nombre']], empresa_cuentas($id, 'costo_gasto'));
$pendientes = count(array_filter($terceros, fn($t) => $t['estado'] !== 'listo'));

layout_inicio('Proveedores', $empresa, 'terceros');
?>
<div class="d-flex flex-wrap align-items-end gap-2 mb-3">
  <div class="me-auto">
    <h1 class="h4 mb-0">Proveedores</h1>
    <p class="text-muted small mb-0">Cuenta, régimen y retención de cada proveedor. Los proveedores nuevos aparecen aquí al procesar un reporte.
      <?= $pendientes ? "<strong>$pendientes pendientes</strong> sin cuenta." : '' ?></p>
  </div>
  <input type="search" id="buscar" class="form-control" style="max-width:260px" placeholder="Buscar por nombre o NIT">
  <button id="guardar" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Guardar cambios</button>
</div>
<div class="alert alert-light border small">
  <i class="bi bi-info-circle me-1"></i>A los proveedores del <strong>régimen simple</strong> no se les practica retención en la fuente (artículo 911 del Estatuto Tributario), ni a los <strong>autorretenedores</strong> de renta.
  La tarifa cambia si el proveedor <strong>no es declarante</strong> de renta. Las bases y tarifas se ajustan en <a href="<?= h(url('parametros.php')) ?>">Parámetros DIAN</a>.
</div>
<div class="card shadow-sm"><div id="tabla"></div></div>
<?php if (!$terceros): ?>
  <p class="text-muted text-center py-4">Aún no hay proveedores. Procese un reporte de la DIAN y aquí aparecerán los nuevos.</p>
<?php endif; ?>
<?php
$datos = json_encode(['terceros' => $terceros, 'cuentas' => $cuentas, 'empresa' => $id], JSON_UNESCAPED_UNICODE);
layout_fin(['assets/js/terceros.js'], <<<JS
var D = $datos;
TablaTerceros.render($('#tabla'), D.terceros, {cuentas: D.cuentas});
$('#buscar').on('input', function () {
  var q = this.value.toLowerCase();
  $('#tabla tbody tr').each(function () {
    var t = ($(this).data('nombre') + ' ' + $(this).data('nit')).toLowerCase();
    $(this).toggle(t.indexOf(q) >= 0);
  });
});
$('#guardar').on('click', function () {
  var cambios = TablaTerceros.recoger($('#tabla'), true), btn = $(this);
  if (!cambios.length) { alert('No hay cambios para guardar.'); return; }
  btn.prop('disabled', true);
  TablaTerceros.guardar(D.empresa, cambios).done(function (r) {
    location.reload();
  }).fail(function (x) { alert((x.responseJSON && x.responseJSON.error) || 'No se pudo guardar.'); btn.prop('disabled', false); });
});
JS);
