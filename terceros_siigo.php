<?php
/*
 * Terceros para Siigo: lista de clientes y proveedores de la empresa, cuáles faltan por crear en Siigo
 * y descarga de la plantilla "Subir terceros desde Excel" de Siigo Nube.
 */
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
requiere_login();
$empresa = empresa_requerida();
$id = (int)$empresa['id'];
$pdo = db();
$estados = ['pendiente' => 'Falta crear en Siigo', 'exportado' => 'Descargado, falta confirmar', 'en_siigo' => 'Creado en Siigo'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $in = json_entrada();
    $nits = array_values(array_filter(array_map(fn($n) => preg_replace('/\D/', '', (string)$n), $in['nits'] ?? [])));
    $accion = $in['accion'] ?? '';

    if ($accion === 'descargar') {
        // Devuelve las filas de la plantilla de Siigo y marca los terceros como descargados
        $cfg = empresa_config($id);
        $filas = [];
        $avisos = [];
        foreach (array_chunk($nits, 400) as $grupo) {
            $in2 = implode(',', array_fill(0, count($grupo), '?'));
            $st = $pdo->prepare("SELECT * FROM terceros_siigo WHERE empresa_id = ? AND nit IN ($in2) ORDER BY nit");
            $st->execute(array_merge([$id], $grupo));
            foreach ($st as $t) {
                $filas[] = ts_fila_siigo($t, $cfg);
                foreach (ts_problemas($t) as $p) {
                    $avisos[] = $t['nit'] . ': ' . $p;
                }
            }
        }
        $upd = $pdo->prepare("UPDATE terceros_siigo SET estado = 'exportado', exportado = ? WHERE empresa_id = ? AND nit = ? AND estado = 'pendiente'");
        foreach ($nits as $n) {
            $upd->execute([ahora(), $id, $n]);
        }
        json_respuesta(['ok' => true, 'columnas' => SIIGO_TERCEROS_COLUMNAS, 'filas' => $filas, 'avisos' => $avisos]);
    }

    if ($accion === 'estado') {
        $nuevo = $in['estado'] ?? '';
        if (!isset($estados[$nuevo])) {
            json_respuesta(['ok' => false, 'error' => 'Estado no válido'], 400);
        }
        $upd = $pdo->prepare('UPDATE terceros_siigo SET estado = ? WHERE empresa_id = ? AND nit = ?');
        foreach ($nits as $n) {
            $upd->execute([$nuevo, $id, $n]);
        }
        json_respuesta(['ok' => true, 'n' => count($nits)]);
    }

    if ($accion === 'ya_en_siigo') {
        // Terceros que ya existen en Siigo (archivo exportado de Siigo): se marcan para no volver a crearlos
        $marcados = 0;
        $nuevos = 0;
        $sel = $pdo->prepare('SELECT id FROM terceros_siigo WHERE empresa_id = ? AND nit = ?');
        $upd = $pdo->prepare("UPDATE terceros_siigo SET estado = 'en_siigo' WHERE id = ?");
        $ins = $pdo->prepare("INSERT INTO terceros_siigo (empresa_id, nit, tipo_id, tipo_persona, razon_social, nombres, apellidos, fuente, estado, actualizado)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'siigo', 'en_siigo', ?)");
        $pdo->beginTransaction();
        foreach ($in['terceros'] ?? [] as $t) {
            $nit = preg_replace('/\D/', '', (string)($t['nit'] ?? ''));
            if ($nit === '') {
                continue;
            }
            $sel->execute([$id, $nit]);
            $fila = $sel->fetchColumn();
            if ($fila) {
                $upd->execute([$fila]);
                $marcados++;
            } else {
                $persona = ($t['tipo'] ?? '') === 'Es persona';
                $ins->execute([$id, $nit, preg_replace('/\D/', '', (string)($t['tipo_id'] ?? '')) ?: '31', $persona ? 'Es persona' : 'Empresa',
                    $persona ? null : mb_substr((string)($t['razon_social'] ?? ''), 0, 200),
                    $persona ? mb_substr((string)($t['nombres'] ?? ''), 0, 100) : null,
                    $persona ? mb_substr((string)($t['apellidos'] ?? ''), 0, 100) : null, ahora()]);
                $nuevos++;
            }
        }
        $pdo->commit();
        json_respuesta(['ok' => true, 'marcados' => $marcados, 'nuevos' => $nuevos]);
    }
    json_respuesta(['ok' => false, 'error' => 'Acción no válida'], 400);
}

$st = $pdo->prepare('SELECT * FROM terceros_siigo WHERE empresa_id = ? ORDER BY estado = \'en_siigo\', estado, COALESCE(razon_social, nombres)');
$st->execute([$id]);
$terceros = [];
$conteo = array_fill_keys(array_keys($estados), 0);
foreach ($st as $t) {
    $conteo[$t['estado']] = ($conteo[$t['estado']] ?? 0) + 1;
    $nombre = $t['tipo_persona'] === 'Empresa' ? $t['razon_social'] : trim($t['nombres'] . ' ' . $t['apellidos']);
    $terceros[] = ['nit' => $t['nit'], 'nombre' => $nombre, 'tipo' => $t['tipo_persona'], 'tipo_id' => $t['tipo_id'],
        'ciudad' => $t['ciudad'], 'correo' => $t['correo'], 'fuente' => $t['fuente'], 'estado' => $t['estado'],
        'cliente' => (int)$t['es_cliente'], 'proveedor' => (int)$t['es_proveedor'], 'problemas' => ts_problemas($t)];
}
$maxFilas = (int)(empresa_config($id)['max_filas_archivo'] ?? 500) ?: 500;

layout_inicio('Terceros Siigo', $empresa, 'terceros_siigo');
?>
<div class="d-flex flex-wrap align-items-end gap-2 mb-3">
  <div class="me-auto">
    <h1 class="h4 mb-0">Terceros para Siigo</h1>
    <p class="text-muted small mb-0">Clientes y proveedores que aparecen en los documentos procesados. Cree en Siigo los que faltan <strong>antes</strong> de subir los comprobantes, para que Siigo no los rechace.</p>
  </div>
  <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#modal-siigo"><i class="bi bi-upload me-1"></i>Ya tengo terceros en Siigo</button>
  <button id="bajar-pendientes" class="btn btn-primary" <?= $conteo['pendiente'] ? '' : 'disabled' ?>><i class="bi bi-download me-1"></i>Descargar los <?= $conteo['pendiente'] ?> que faltan</button>
</div>

<div class="row g-3 mb-3">
  <?php foreach ([['pendiente', 'warning', 'bi-person-exclamation'], ['exportado', 'info', 'bi-hourglass-split'], ['en_siigo', 'success', 'bi-person-check']] as [$k, $color, $ic]): ?>
  <div class="col-md-4"><a href="#" class="card shadow-sm text-decoration-none filtro-estado" data-estado="<?= $k ?>"><div class="card-body py-3">
    <div class="small text-muted"><i class="bi <?= $ic ?> text-<?= $color ?> me-1"></i><?= h($estados[$k]) ?></div>
    <div class="fs-4 fw-semibold text-body"><?= number_format($conteo[$k], 0, ',', '.') ?></div>
  </div></a></div>
  <?php endforeach; ?>
</div>

<?php if ($conteo['exportado']): ?>
<div class="alert alert-info d-flex flex-wrap align-items-center gap-2">
  <div class="me-auto"><i class="bi bi-info-circle me-1"></i>Hay <strong><?= $conteo['exportado'] ?></strong> terceros descargados. Cuando Siigo los acepte, confírmelo para no volver a descargarlos. Si Siigo rechaza alguno, devuélvalo a "Falta crear".</div>
  <button id="confirmar-exportados" class="btn btn-sm btn-success"><i class="bi bi-check2-all me-1"></i>Siigo los aceptó</button>
</div>
<?php endif; ?>

<?php if (!$terceros): ?>
  <p class="text-muted text-center py-5">Aún no hay terceros. Procese el Excel de la DIAN o los ZIP de facturas y aquí aparecerán los clientes y proveedores.</p>
<?php else: ?>
<div class="card shadow-sm">
  <div class="card-body d-flex flex-wrap gap-2 align-items-center border-bottom">
    <select id="f-estado" class="form-select form-select-sm" style="max-width:230px">
      <option value="">Todos los estados</option>
      <?php foreach ($estados as $k => $txt): ?><option value="<?= $k ?>"><?= h($txt) ?></option><?php endforeach; ?>
    </select>
    <input type="search" id="f-buscar" class="form-control form-control-sm" style="max-width:260px" placeholder="Buscar por nombre o NIT">
    <span class="ms-auto small text-muted" id="n-sel">0 seleccionados</span>
    <button class="btn btn-sm btn-outline-primary accion-sel" data-accion="descargar"><i class="bi bi-download me-1"></i>Descargar</button>
    <button class="btn btn-sm btn-outline-success accion-sel" data-accion="en_siigo">Marcar creados</button>
    <button class="btn btn-sm btn-outline-secondary accion-sel" data-accion="pendiente">Volver a "Falta crear"</button>
  </div>
  <div class="table-responsive">
  <table class="table table-sm table-hover align-middle mb-0" id="tabla-ts">
    <thead class="table-light"><tr>
      <th style="width:32px"><input type="checkbox" class="form-check-input" id="sel-todos"></th>
      <th>Identificación</th><th>Nombre</th><th>Tipo</th><th>Ciudad</th><th>Correo</th><th>Datos</th><th>Estado</th>
    </tr></thead>
    <tbody></tbody>
  </table>
  </div>
</div>
<?php endif; ?>

<div class="modal fade" id="modal-siigo" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
  <div class="modal-header"><h2 class="h5 modal-title">Terceros que ya están en Siigo</h2><button class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <p class="small">Para no crear dos veces un tercero, suba la lista de terceros que ya tiene la empresa en Siigo Nube:</p>
    <ol class="small">
      <li>En Siigo Nube: <strong>Configuración → Clientes y proveedores → Importación → Clientes, proveedores u otros</strong>.</li>
      <li>Elija <strong>Crear plantilla con campos personalizados</strong> con la información actual de los terceros y descárguela.</li>
      <li>Súbala aquí. Los terceros de ese archivo quedan como "Creado en Siigo".</li>
    </ol>
    <input type="file" id="archivo-siigo" class="form-control" accept=".xlsx,.xls,.csv">
    <div id="res-siigo" class="small mt-2"></div>
  </div>
</div></div></div>
<?php
$datos = json_encode(['terceros' => $terceros, 'estados' => $estados, 'empresa' => $id, 'max' => $maxFilas,
    'nombre' => preg_replace('/[^A-Za-z0-9]+/', '_', substr($empresa['nombre'], 0, 30))], JSON_UNESCAPED_UNICODE);
layout_fin(['assets/vendor/xlsx/xlsx.full.min.js', 'assets/vendor/jszip.min.js', 'assets/js/siigo-excel.js', 'assets/js/terceros-siigo.js'], "TercerosSiigo.iniciar($datos);");
