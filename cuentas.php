<?php
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
requiere_login();
$empresa = empresa_requerida();
$id = (int)$empresa['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $accion = $_POST['accion'] ?? '';
    $guardar = function (string $codigo, string $nombre, string $uso) use ($pdo, $id) {
        $codigo = preg_replace('/\D/', '', $codigo);
        if ($codigo === '') {
            return false;
        }
        $nombre = trim($nombre) ?: $codigo;
        $uso = $uso === 'costo_gasto' ? 'costo_gasto' : 'general';
        $st = $pdo->prepare('SELECT id FROM cuentas WHERE empresa_id = ? AND codigo = ?');
        $st->execute([$id, $codigo]);
        if ($fila = $st->fetch()) {
            $pdo->prepare('UPDATE cuentas SET nombre = ?, uso = ? WHERE id = ?')->execute([$nombre, $uso, $fila['id']]);
        } else {
            $pdo->prepare('INSERT INTO cuentas (empresa_id, codigo, nombre, uso) VALUES (?, ?, ?, ?)')->execute([$id, $codigo, $nombre, $uso]);
        }
        return true;
    };
    if ($accion === 'agregar') {
        $guardar($_POST['codigo'] ?? '', $_POST['nombre'] ?? '', $_POST['uso'] ?? 'general');
        flash('Cuenta guardada.');
    } elseif ($accion === 'pegar') {
        $n = 0;
        foreach (preg_split('/\r\n|\r|\n/', $_POST['lineas'] ?? '') as $linea) {
            $partes = preg_split('/\t|;/', trim($linea), 2);
            if (count($partes) >= 1 && preg_match('/\d/', $partes[0])) {
                $uso = $_POST['uso_pegar'] ?? 'auto';
                if ($uso === 'auto') {
                    $uso = preg_match('/^\s*[567]/', $partes[0]) ? 'costo_gasto' : 'general';
                }
                $n += $guardar($partes[0], $partes[1] ?? '', $uso) ? 1 : 0;
            }
        }
        flash("$n cuentas importadas.");
    } elseif ($accion === 'borrar') {
        $pdo->prepare('DELETE FROM cuentas WHERE id = ? AND empresa_id = ?')->execute([(int)$_POST['id'], $id]);
        flash('Cuenta eliminada.');
    } elseif ($accion === 'uso') {
        $pdo->prepare('UPDATE cuentas SET uso = ? WHERE id = ? AND empresa_id = ?')
            ->execute([$_POST['uso'] === 'costo_gasto' ? 'costo_gasto' : 'general', (int)$_POST['id'], $id]);
        exit('ok');
    }
    redirigir('cuentas.php?empresa=' . $id);
}

$cuentas = empresa_cuentas($id);
layout_inicio('Cuentas', $empresa, 'cuentas');
?>
<div class="row g-4">
  <div class="col-lg-8">
    <h1 class="h4">Catálogo de cuentas</h1>
    <p class="text-muted small">Las cuentas marcadas como <strong>costo o gasto</strong> aparecen como opciones al configurar cada proveedor. El sistema avisa si una cuenta usada no está aquí. Siigo exige la cuenta auxiliar (nivel transaccional), normalmente de 8 dígitos.</p>
    <div class="card shadow-sm">
      <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light"><tr><th>Código</th><th>Nombre</th><th>Uso</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($cuentas as $c): ?>
          <tr>
            <td class="font-monospace"><?= h($c['codigo']) ?><?= strlen($c['codigo']) < 8 ? ' <i class="bi bi-exclamation-triangle text-warning" title="Menos de 8 dígitos"></i>' : '' ?></td>
            <td><?= h($c['nombre']) ?></td>
            <td style="width:180px">
              <select class="form-select form-select-sm sel-uso" data-id="<?= $c['id'] ?>">
                <option value="costo_gasto" <?= $c['uso'] === 'costo_gasto' ? 'selected' : '' ?>>Costo o gasto</option>
                <option value="general" <?= $c['uso'] === 'general' ? 'selected' : '' ?>>General</option>
              </select>
            </td>
            <td class="text-end">
              <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar la cuenta <?= h($c['codigo']) ?>?')">
                <?= csrf_campo() ?><input type="hidden" name="accion" value="borrar"><input type="hidden" name="id" value="<?= $c['id'] ?>">
                <button class="btn btn-sm btn-link text-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-white fw-semibold">Agregar una cuenta</div>
      <form method="post" class="card-body">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="agregar">
        <div class="mb-2"><label class="form-label small">Código</label><input name="codigo" class="form-control font-monospace" required></div>
        <div class="mb-2"><label class="form-label small">Nombre</label><input name="nombre" class="form-control"></div>
        <div class="mb-3"><label class="form-label small">Uso</label>
          <select name="uso" class="form-select"><option value="costo_gasto">Costo o gasto</option><option value="general">General</option></select></div>
        <button class="btn btn-primary w-100">Guardar</button>
      </form>
    </div>
    <div class="card shadow-sm">
      <div class="card-header bg-white fw-semibold">Pegar desde Excel</div>
      <form method="post" class="card-body">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="pegar">
        <p class="small text-muted">Copie dos columnas (código y nombre) del plan de cuentas exportado de Siigo y péguelas aquí, una cuenta por línea.</p>
        <textarea name="lineas" rows="7" class="form-control font-monospace small mb-2" placeholder="61353505	Compras de mercancía"></textarea>
        <select name="uso_pegar" class="form-select form-select-sm mb-3">
          <option value="auto">Uso automático (5, 6 y 7 = costo o gasto)</option>
          <option value="costo_gasto">Todas como costo o gasto</option>
          <option value="general">Todas como generales</option>
        </select>
        <button class="btn btn-outline-primary w-100">Importar</button>
      </form>
    </div>
  </div>
</div>
<?php layout_fin([], <<<'JS'
$('.sel-uso').on('change', function () {
  $.post(location.pathname + location.search, {csrf: APP.csrf, accion: 'uso', id: $(this).data('id'), uso: this.value});
});
JS);
