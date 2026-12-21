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
    }
    redirigir('lotes.php?empresa=' . $id);
}

if (isset($_GET['descargar'])) {
    $st = $pdo->prepare('SELECT filas FROM lotes WHERE id = ? AND empresa_id = ?');
    $st->execute([(int)$_GET['descargar'], $id]);
    $filas = $st->fetchColumn();
    json_respuesta(['ok' => (bool)$filas, 'columnas' => SIIGO_COLUMNAS, 'filas' => $filas ? json_decode($filas, true) : []]);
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
layout_fin(['assets/vendor/xlsx/xlsx.full.min.js'], <<<JS
$('.btn-bajar').on('click', function () {
  var id = $(this).data('id');
  $.getJSON(location.pathname + location.search + '&descargar=' + id, function (r) {
    var ws = XLSX.utils.aoa_to_sheet([r.columnas].concat(r.filas));
    var wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Datos');
    XLSX.writeFile(wb, 'Siigo_' + $nombre + '_lote' + id + '.xlsx');
  });
});
JS);
