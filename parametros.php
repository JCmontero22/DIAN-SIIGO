<?php
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
requiere_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'uvt') {
        $anio = (int)$_POST['anio'];
        $valor = (float)str_replace(['.', ','], ['', '.'], $_POST['valor']);
        if ($anio > 2000 && $valor > 0) {
            $pdo->prepare('DELETE FROM uvt WHERE anio = ?')->execute([$anio]);
            $pdo->prepare('INSERT INTO uvt (anio, valor, fuente) VALUES (?, ?, ?)')->execute([$anio, $valor, trim($_POST['fuente'] ?? '')]);
            flash("UVT $anio guardada.");
        }
    } elseif ($accion === 'regla') {
        $datos = [trim($_POST['concepto']), $_POST['desde'], $_POST['hasta'] ?: null, (float)$_POST['base_uvt'],
                  (float)str_replace(',', '.', $_POST['tarifa_declarante']), (float)str_replace(',', '.', $_POST['tarifa_no_declarante']), trim($_POST['fuente'] ?? '')];
        if (!empty($_POST['id'])) {
            $datos[] = (int)$_POST['id'];
            $pdo->prepare('UPDATE retencion_reglas SET concepto=?, desde=?, hasta=?, base_uvt=?, tarifa_declarante=?, tarifa_no_declarante=?, fuente=? WHERE id=?')->execute($datos);
        } else {
            $pdo->prepare('INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute($datos);
        }
        flash('Regla de retención guardada.');
    } elseif ($accion === 'borrar_regla') {
        $pdo->prepare('DELETE FROM retencion_reglas WHERE id = ?')->execute([(int)$_POST['id']]);
        flash('Regla eliminada.');
    }
    redirigir('parametros.php');
}

$uvt = $pdo->query('SELECT * FROM uvt ORDER BY anio DESC')->fetchAll();
$reglas = $pdo->query('SELECT * FROM retencion_reglas ORDER BY concepto, desde DESC')->fetchAll();
$uvtMap = array_column($uvt, 'valor', 'anio');
$conceptos = conceptos_retencion();
unset($conceptos['ninguno']);
layout_inicio('Parámetros DIAN', null, 'parametros');
?>
<h1 class="h4">Parámetros normativos</h1>
<p class="text-muted">Valores comunes a todas las empresas. Se cargaron verificados en fuentes oficiales (DIAN y normograma); cuando cambie la norma, ajústelos aquí sin tocar el código.</p>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card shadow-sm">
      <div class="card-header bg-white fw-semibold">Unidad de Valor Tributario (UVT)</div>
      <table class="table table-sm mb-0">
        <thead class="table-light"><tr><th>Año</th><th class="text-end">Valor</th></tr></thead>
        <tbody><?php foreach ($uvt as $u): ?>
          <tr><td><?= (int)$u['anio'] ?></td><td class="text-end"><?= pesos($u['valor']) ?><div class="small text-muted"><?= h($u['fuente']) ?></div></td></tr>
        <?php endforeach; ?></tbody>
      </table>
      <form method="post" class="card-body border-top">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="uvt">
        <div class="row g-2">
          <div class="col-4"><input name="anio" type="number" class="form-control form-control-sm" placeholder="Año" value="<?= date('Y') + 1 ?>"></div>
          <div class="col-8"><input name="valor" class="form-control form-control-sm" placeholder="Valor en pesos"></div>
          <div class="col-12"><input name="fuente" class="form-control form-control-sm" placeholder="Resolución DIAN que la fija"></div>
          <div class="col-12"><button class="btn btn-sm btn-primary w-100">Agregar o actualizar UVT</button></div>
        </div>
      </form>
    </div>
    <div class="alert alert-light border small mt-3">
      <strong>Cómo se aplica la retención:</strong> se toma el valor antes de IVA (total − IVA − impuestos al consumo). Si es igual o mayor que la base mínima (base en UVT × UVT del año de la factura), se multiplica por la tarifa según si el proveedor es declarante o no. A proveedores del régimen simple no se les retiene (art. 911 E.T.). Se usa la regla vigente en la fecha de emisión de cada factura.
    </div>
  </div>
  <div class="col-lg-8">
    <div class="card shadow-sm">
      <div class="card-header bg-white d-flex align-items-center"><span class="fw-semibold me-auto">Retención en la fuente: bases mínimas y tarifas por vigencia</span>
        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalRegla" data-regla="{}"><i class="bi bi-plus-lg"></i> Nueva regla</button></div>
      <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light"><tr><th>Concepto y vigencia</th><th class="text-end">Base mínima</th><th class="text-end">% declarante</th><th class="text-end">% no declarante</th><th></th></tr></thead>
        <tbody><?php foreach ($reglas as $r):
            $anioRef = (int)substr($r['hasta'] ?: date('Y-m-d'), 0, 4); ?>
          <tr>
            <td><span class="fw-semibold"><?= h($conceptos[$r['concepto']] ?? $r['concepto']) ?></span>
              <span class="small text-nowrap ms-1"><?= $r['desde'] === '2000-01-01' ? 'hasta ' . h($r['hasta']) : h($r['desde']) . ' → ' . h($r['hasta'] ?: 'hoy') ?></span>
              <div class="small text-muted"><?= h($r['fuente']) ?></div></td>
            <td class="text-end text-nowrap"><?= (float)$r['base_uvt'] + 0 ?> UVT<?php if (isset($uvtMap[$anioRef])): ?><div class="small text-muted"><?= pesos($r['base_uvt'] * $uvtMap[$anioRef]) ?> en <?= $anioRef ?></div><?php endif; ?></td>
            <td class="text-end"><?= str_replace('.', ',', (string)((float)$r['tarifa_declarante'] + 0)) ?> %</td>
            <td class="text-end"><?= str_replace('.', ',', (string)((float)$r['tarifa_no_declarante'] + 0)) ?> %</td>
            <td class="text-nowrap">
              <button class="btn btn-sm btn-link" data-bs-toggle="modal" data-bs-target="#modalRegla" data-regla='<?= h(json_encode($r)) ?>'><i class="bi bi-pencil"></i></button>
              <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar esta regla?')"><?= csrf_campo() ?><input type="hidden" name="accion" value="borrar_regla"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-link text-danger"><i class="bi bi-trash"></i></button></form>
            </td>
          </tr>
        <?php endforeach; ?></tbody>
      </table>
      </div>
    </div>
    <p class="small text-muted mt-2">Fuentes: Resolución DIAN 000238 de 2025 (UVT 2026); Decreto 572 de 2025; Comunicado de Prensa DIAN 070 de 2026 (suspensión desde el 8 de mayo de 2026); auto del Consejo de Estado del 2 de junio de 2026, exp. 30229, y Oficio DIAN 15662 de 2026 (restablecimiento); Concepto DIAN 12329 de 2025 (arrendamiento de inmuebles: 10 UVT y 3,5 %).</p>
  </div>
</div>

<div class="modal fade" id="modalRegla" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <?= csrf_campo() ?><input type="hidden" name="accion" value="regla"><input type="hidden" name="id">
  <div class="modal-header"><h2 class="h5 modal-title">Regla de retención</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-12"><label class="form-label small">Concepto</label><select name="concepto" class="form-select">
      <?php foreach ($conceptos as $k => $v): ?><option value="<?= $k ?>"><?= h($v) ?></option><?php endforeach; ?></select></div>
    <div class="col-6"><label class="form-label small">Desde</label><input type="date" name="desde" class="form-control" required></div>
    <div class="col-6"><label class="form-label small">Hasta (vacío = vigente)</label><input type="date" name="hasta" class="form-control"></div>
    <div class="col-4"><label class="form-label small">Base mínima (UVT)</label><input name="base_uvt" type="number" step="0.01" class="form-control" required></div>
    <div class="col-4"><label class="form-label small">% declarante</label><input name="tarifa_declarante" class="form-control" required></div>
    <div class="col-4"><label class="form-label small">% no declarante</label><input name="tarifa_no_declarante" class="form-control" required></div>
    <div class="col-12"><label class="form-label small">Fuente (norma)</label><input name="fuente" class="form-control"></div>
  </div>
  <div class="modal-footer"><button class="btn btn-primary">Guardar</button></div>
</form></div></div>
<?php layout_fin([], <<<'JS'
$('#modalRegla').on('show.bs.modal', function (e) {
  var r = $(e.relatedTarget).data('regla') || {}, f = $(this).find('form')[0];
  ['id', 'concepto', 'desde', 'hasta', 'base_uvt', 'tarifa_declarante', 'tarifa_no_declarante', 'fuente'].forEach(function (k) {
    if (f.elements[k]) f.elements[k].value = r[k] == null ? (k === 'concepto' ? 'compras' : '') : r[k];
  });
});
JS);
