<?php
/**
 * Recibe los documentos leídos del reporte de la DIAN y devuelve los comprobantes.
 * guardar = false: vista previa (no guarda nada).
 * guardar = true: registra el lote, fija los consecutivos y devuelve las filas para el Excel de Siigo.
 */
require __DIR__ . '/../inc/app.php';
$u = requiere_login();
csrf_verificar();
@set_time_limit(300);
@ini_set('memory_limit', '512M');

$in = json_entrada();
$empresaId = (int)($in['empresa'] ?? 0);
$docs = $in['documentos'] ?? null;
if (!is_array($docs)) {
    json_respuesta(['ok' => false, 'error' => 'No llegaron documentos. Si el archivo es muy grande, aumente post_max_size en el hosting.'], 400);
}
try {
    $r = motor_procesar($empresaId, $docs, !empty($in['guardar']), mb_substr((string)($in['archivo'] ?? ''), 0, 250), $u['usuario']);
    if (empty($in['guardar'])) {
        unset($r['filas']); // la vista previa no necesita las filas completas
    }
    json_respuesta($r);
} catch (Throwable $e) {
    json_respuesta(['ok' => false, 'error' => $e->getMessage()], 500);
}
