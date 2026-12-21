<?php
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
requiere_login();
$empresa = empresa_requerida();
$id = (int)$empresa['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    empresa_guardar_config($id, $_POST['cfg'] ?? []);
    flash('Configuración guardada.');
    redirigir('empresa_config.php?empresa=' . $id);
}

$cfg = empresa_config($id);
$catalogo = array_column(empresa_cuentas($id), 'nombre', 'codigo');
layout_inicio('Configuración', $empresa, 'config');
?>
<div class="d-flex align-items-center mb-3">
  <div class="me-auto">
    <h1 class="h4 mb-0">Configuración de la empresa</h1>
    <p class="text-muted small mb-0">Estos valores se usan cada vez que se procesa un reporte. Los valores iniciales son los que definió el contador.</p>
  </div>
</div>
<form method="post">
  <?= csrf_campo() ?>
  <datalist id="lista-cuentas">
    <?php foreach ($catalogo as $codigo => $nombre): ?><option value="<?= h($codigo) ?>"><?= h($nombre) ?></option><?php endforeach; ?>
  </datalist>
  <div class="row g-4">
  <?php foreach (config_definicion() as $grupo => $campos): ?>
    <div class="col-lg-6">
      <div class="card shadow-sm h-100">
        <div class="card-header bg-white fw-semibold"><?= h($grupo) ?></div>
        <div class="card-body">
        <?php foreach ($campos as $clave => $def):
            $valor = $cfg[$clave] ?? '';
            $nombre = "cfg[$clave]"; ?>
          <div class="mb-3">
          <?php if ($def['tipo'] === 'bool'): ?>
            <input type="hidden" name="<?= h($nombre) ?>" value="0">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" role="switch" id="c-<?= h($clave) ?>" name="<?= h($nombre) ?>" value="1" <?= $valor === '1' ? 'checked' : '' ?>>
              <label class="form-check-label" for="c-<?= h($clave) ?>"><?= h($def['label']) ?></label>
            </div>
          <?php else: ?>
            <label class="form-label small fw-semibold" for="c-<?= h($clave) ?>"><?= h($def['label']) ?></label>
            <?php if ($def['tipo'] === 'lista'): ?>
              <select class="form-select" id="c-<?= h($clave) ?>" name="<?= h($nombre) ?>">
                <?php foreach ($def['opciones'] as $v => $t): ?><option value="<?= h($v) ?>" <?= (string)$v === $valor ? 'selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?>
              </select>
            <?php elseif ($def['tipo'] === 'cuenta'): ?>
              <input class="form-control font-monospace input-cuenta" list="lista-cuentas" id="c-<?= h($clave) ?>" name="<?= h($nombre) ?>" value="<?= h($valor) ?>" inputmode="numeric">
              <div class="form-text cuenta-nombre"><?php
                if ($valor === '') { echo '<span class="text-muted">Sin cuenta</span>'; }
                elseif (isset($catalogo[$valor])) { echo h($catalogo[$valor]); }
                else { echo '<span class="text-warning-emphasis">No está en el catálogo de cuentas</span>'; }
                if ($valor !== '' && strlen($valor) < 8) { echo ' · <span class="text-danger">Siigo exige la cuenta auxiliar (8 dígitos o más)</span>'; }
              ?></div>
            <?php else: ?>
              <input class="form-control" type="<?= $def['tipo'] === 'numero' ? 'number' : 'text' ?>" id="c-<?= h($clave) ?>" name="<?= h($nombre) ?>" value="<?= h($valor) ?>">
            <?php endif; ?>
          <?php endif; ?>
          <?php if (!empty($def['ayuda'])): ?><div class="form-text"><?= h($def['ayuda']) ?></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
  <div class="sticky-bottom bg-body py-3 mt-3 border-top">
    <button class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Guardar configuración</button>
  </div>
</form>
<?php
$cat = json_encode($catalogo, JSON_UNESCAPED_UNICODE);
layout_fin([], <<<JS
var catalogo = $cat;
$('.input-cuenta').on('input', function () {
  var v = this.value.trim(), t = $(this).siblings('.cuenta-nombre');
  if (!v) { t.html('<span class="text-muted">Sin cuenta</span>'); return; }
  var html = catalogo[v] ? $('<span>').text(catalogo[v]).html() : '<span class="text-warning-emphasis">No está en el catálogo de cuentas</span>';
  if (v.length < 8) html += ' · <span class="text-danger">Siigo exige la cuenta auxiliar (8 dígitos o más)</span>';
  t.html(html);
});
JS);
