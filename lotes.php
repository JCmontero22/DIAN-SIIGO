<?php
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
requiere_login();
$empresa = empresa_requerida();
$id = (int)$empresa['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    if (($_POST['accion'] ?? '') === 'anular') {
        $loteId = (int)$_POST['lote'];
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM lote_docs WHERE lote_id = ? AND empresa_id = ?')->execute([$loteId, $id]);
        $pdo->prepare('DELETE FROM lotes WHERE id = ? AND empresa_id = ?')->execute([$loteId, $id]);
        $pdo->commit();
        flash("Lote #$loteId anulado. Sus documentos y consecutivos quedan libres para volver a generarlos.");
    } elseif (($_POST['accion'] ?? '') === 'liberar') {
        // Libera un solo comprobante del lote (por ejemplo, uno que Siigo rechazó)
        $loteId = (int)$_POST['lote'];
        $tipo = (int)$_POST['tipo'];
        $consec = (int)$_POST['consecutivo'];
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM lote_docs WHERE lote_id = ? AND empresa_id = ? AND tipo_comprobante = ? AND consecutivo = ?')->execute([$loteId, $id, $tipo, $consec]);
        $st = $pdo->prepare('SELECT filas FROM lotes WHERE id = ? AND empresa_id = ?');
        $st->execute([$loteId, $id]);
        $filas = json_decode((string)$st->fetchColumn(), true) ?: [];
        $filas = array_values(array_filter($filas, fn($f) => !((int)$f[0] === $tipo && (int)$f[1] === $consec)));
        $pdo->prepare('UPDATE lotes SET filas = ? WHERE id = ? AND empresa_id = ?')->execute([json_encode($filas, JSON_UNESCAPED_UNICODE), $loteId, $id]);
        $pdo->commit();
        flash("Comprobante $tipo-$consec liberado del lote #$loteId. Sus documentos volverán a aparecer al procesar el reporte.");
        redirigir('lotes.php?empresa=' . $id . '&ver=' . $loteId);
    }
    redirigir('lotes.php?empresa=' . $id);
}

if (isset($_GET['descargar'])) {
    $st = $pdo->prepare('SELECT filas FROM lotes WHERE id = ? AND empresa_id = ?');
    $st->execute([(int)$_GET['descargar'], $id]);
    $filas = $st->fetchColumn();
    json_respuesta(['ok' => (bool)$filas, 'columnas' => SIIGO_COLUMNAS, 'filas' => $filas ? json_decode($filas, true) : []]);
}

if (isset($_GET['ver'])) {
    $loteId = (int)$_GET['ver'];
    $st = $pdo->prepare('SELECT filas FROM lotes WHERE id = ? AND empresa_id = ?');
    $st->execute([$loteId, $id]);
    $comp = [];
    foreach (json_decode((string)$st->fetchColumn(), true) ?: [] as $f) {
        $k = $f[0] . '-' . $f[1];
        $comp[$k] = $comp[$k] ?? ['tipo' => $f[0], 'consecutivo' => $f[1], 'fecha' => $f[2], 'tercero' => $f[6], 'descripcion' => $f[19], 'debitos' => 0];
        $comp[$k]['debitos'] += (float)$f[21];
    }
    $q = trim($_GET['q'] ?? '');
    if ($q !== '') {
        $comp = array_filter($comp, fn($c) => stripos($c['tercero'] . ' ' . $c['descripcion'], $q) !== false);
    }
    layout_inicio('Lote #' . $loteId, $empresa, 'lotes');
    ?>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
      <h1 class="h4 mb-0 me-auto">Comprobantes del lote #<?= $loteId ?></h1>
      <form class="d-flex gap-2"><input type="hidden" name="empresa" value="<?= $id ?>"><input type="hidden" name="ver" value="<?= $loteId ?>">
        <input name="q" value="<?= h($q) ?>" class="form-control form-control-sm" placeholder="Tercero o descripción (ej. 222222222222)"><button class="btn btn-sm btn-outline-secondary">Buscar</button></form>
      <a class="btn btn-sm btn-outline-secondary" href="<?= h(url('lotes.php?empresa=' . $id)) ?>">Volver</a>
    </div>
    <p class="text-muted small">Si Siigo rechazó un comprobante y el resto del archivo sí cargó, libere solo ese comprobante. Después vuelva a procesar el reporte: sus documentos entrarán en un archivo nuevo con la configuración corregida.</p>
    <div class="card shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead class="table-light"><tr><th>Comprobante</th><th>Fecha</th><th>Tercero</th><th>Descripción</th><th class="text-end">Débitos</th><th></th></tr></thead><tbody>
      <?php foreach ($comp as $c): ?>
        <tr><td class="fw-semibold"><?= (int)$c['tipo'] ?>-<?= (int)$c['consecutivo'] ?></td><td><?= h($c['fecha']) ?></td><td><?= h($c['tercero']) ?></td><td class="small"><?= h($c['descripcion']) ?></td><td class="text-end"><?= pesos($c['debitos']) ?></td>
          <td class="text-end"><form method="post" onsubmit="return confirm('¿Liberar el comprobante <?= (int)$c['tipo'] ?>-<?= (int)$c['consecutivo'] ?>? Hágalo solo si NO quedó cargado en Siigo.')">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="liberar"><input type="hidden" name="lote" value="<?= $loteId ?>"><input type="hidden" name="tipo" value="<?= (int)$c['tipo'] ?>"><input type="hidden" name="consecutivo" value="<?= (int)$c['consecutivo'] ?>">
            <button class="btn btn-sm btn-outline-warning">Liberar</button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$comp): ?><tr><td colspan="6" class="text-muted text-center py-4">No hay comprobantes con ese filtro.</td></tr><?php endif; ?>
      </tbody></table></div></div>
    <?php
    layout_fin();
    exit;
}

$st = $pdo->prepare('SELECT id, creado, usuario, archivo, resumen FROM lotes WHERE empresa_id = ? ORDER BY id DESC');
$st->execute([$id]);
$lotes = $st->fetchAll();
layout_inicio('Historial', $empresa, 'lotes');
?>
<h1 class="h4">Historial de archivos generados</h1>
<p class="text-muted small">Cada vez que genera el archivo para Siigo se crea un lote. Si Siigo rechaza un archivo, anule el lote: sus documentos se podrán volver a generar.
Al anular, los consecutivos de ese lote quedan libres; anule primero el lote más reciente para no dejar huecos.</p>
<?php if (!$lotes): ?>
  <div class="card card-body text-center text-muted py-5">Todavía no se ha generado ningún archivo.</div>
<?php else: ?>
<div class="card shadow-sm"><div class="table-responsive">
<table class="table align-middle mb-0">
  <thead class="table-light"><tr><th>Lote</th><th>Fecha</th><th>Archivo DIAN</th><th>Comprobantes</th><th class="text-end">Débitos</th><th>Usuario</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($lotes as $i => $l):
      $r = json_decode($l['resumen'] ?? '{}', true) ?: [];
      $tipos = array_map(fn($t) => "Tipo {$t['tipo']}: {$t['desde']}–{$t['hasta']}", $r['por_tipo'] ?? []); ?>
    <tr>
      <td class="fw-semibold">#<?= $l['id'] ?></td>
      <td class="text-nowrap"><?= h(substr($l['creado'], 0, 16)) ?></td>
      <td class="small"><?= h($l['archivo']) ?></td>
      <td class="small"><?= (int)($r['comprobantes'] ?? 0) ?> <span class="text-muted">· <?= h(implode(' · ', $tipos)) ?></span></td>
      <td class="text-end"><?= pesos($r['total_debitos'] ?? 0) ?></td>
      <td class="small"><?= h($l['usuario']) ?></td>
      <td class="text-end text-nowrap">
        <a class="btn btn-sm btn-outline-secondary" href="<?= h(url('lotes.php?empresa=' . $id . '&ver=' . $l['id'])) ?>">Ver comprobantes</a>
        <button class="btn btn-sm btn-outline-primary btn-bajar" data-id="<?= $l['id'] ?>"><i class="bi bi-download me-1"></i>Descargar</button>
        <form method="post" class="d-inline" onsubmit="return confirm('¿Anular el lote #<?= $l['id'] ?>? Hágalo solo si no lo subió a Siigo o si Siigo lo rechazó.')">
          <?= csrf_campo() ?><input type="hidden" name="accion" value="anular"><input type="hidden" name="lote" value="<?= $l['id'] ?>">
          <button class="btn btn-sm btn-outline-danger" <?= $i > 0 ? 'title="Hay lotes más recientes"' : '' ?>>Anular</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div></div>
<?php endif; ?>
<?php
$nombre = json_encode(preg_replace('/[^A-Za-z0-9]+/', '_', substr($empresa['nombre'], 0, 30)));
$maxFilas = (int)(empresa_config($id)['max_filas_archivo'] ?? 500) ?: 500;
layout_fin(['assets/vendor/xlsx/xlsx.full.min.js', 'assets/vendor/jszip.min.js', 'assets/js/siigo-excel.js'], <<<JS
$('.btn-bajar').on('click', function () {
  var id = $(this).data('id');
  $.getJSON(location.pathname + location.search + '&descargar=' + id, function (r) {
    SiigoExcel.descargar(r.columnas, r.filas, 'Siigo_' + $nombre + '_lote' + id, $maxFilas).then(function (partes) {
      if (partes.length > 1) alert('Se descargó un ZIP con ' + partes.length + ' archivos de máximo $maxFilas filas. Súbalos a Siigo uno por uno, en orden.');
    });
  });
});
JS);
