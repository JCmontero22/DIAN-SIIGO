<?php
/** Guarda la configuración de uno o varios proveedores. */
require __DIR__ . '/../inc/app.php';
requiere_login();
csrf_verificar();

$in = json_entrada();
$empresaId = (int)($in['empresa'] ?? 0);
if (!empresa_obtener($empresaId)) {
    json_respuesta(['ok' => false, 'error' => 'Empresa no encontrada'], 404);
}
$pdo = db();
$conceptos = conceptos_retencion();
$sel = $pdo->prepare('SELECT id FROM terceros WHERE empresa_id = ? AND nit = ?');
$upd = $pdo->prepare('UPDATE terceros SET nombre = ?, cuenta = ?, regimen = ?, declarante = ?, concepto_ret = ?, centro_costo = ?, estado = ?, actualizado = ? WHERE id = ?');
$ins = $pdo->prepare('INSERT INTO terceros (empresa_id, nit, nombre, cuenta, regimen, declarante, concepto_ret, centro_costo, estado, actualizado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');

$n = 0;
$pdo->beginTransaction();
foreach ($in['terceros'] ?? [] as $t) {
    $nit = preg_replace('/[^0-9A-Za-z]/', '', (string)($t['nit'] ?? ''));
    if ($nit === '') {
        continue;
    }
    $cuenta = preg_replace('/\D/', '', (string)($t['cuenta'] ?? ''));
    $regimen = in_array($t['regimen'] ?? '', ['simple', 'autorretenedor'], true) ? $t['regimen'] : 'ordinario';
    $declarante = (int)($t['declarante'] ?? 1) === 0 ? 0 : 1;
    $concepto = array_key_exists($t['concepto_ret'] ?? '', $conceptos) ? $t['concepto_ret'] : 'ninguno';
    $centro = trim((string)($t['centro_costo'] ?? ''));
    $estado = $cuenta !== '' ? 'listo' : 'pendiente';
    $nombre = mb_substr(trim((string)($t['nombre'] ?? $nit)), 0, 200);
    $sel->execute([$empresaId, $nit]);
    if ($id = $sel->fetchColumn()) {
        $upd->execute([$nombre, $cuenta, $regimen, $declarante, $concepto, $centro, $estado, ahora(), $id]);
    } else {
        $ins->execute([$empresaId, $nit, $nombre, $cuenta, $regimen, $declarante, $concepto, $centro, $estado, ahora()]);
    }
    $n++;
}
$pdo->commit();
json_respuesta(['ok' => true, 'guardados' => $n]);
