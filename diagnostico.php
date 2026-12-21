<?php
/**
 * Diagnóstico de instalación. Ábralo en el navegador si el sistema muestra "Error 500".
 * No muestra contraseñas. Bórrelo del hosting cuando todo funcione.
 */
ini_set('display_errors', '1');
error_reporting(E_ALL);
header('Content-Type: text/html; charset=utf-8');

$filas = [];
function fila($ok, $item, $detalle) { global $filas; $filas[] = [$ok, $item, $detalle]; }

fila(version_compare(PHP_VERSION, '7.4.0', '>='), 'Versión de PHP', PHP_VERSION . ' (mínimo 7.4; recomendado 8.1 o superior)');
foreach (['pdo' => 'PDO', 'pdo_mysql' => 'PDO MySQL', 'mbstring' => 'mbstring', 'json' => 'JSON', 'session' => 'Sesiones'] as $ext => $nombre) {
    fila(extension_loaded($ext), "Extensión $nombre", extension_loaded($ext) ? 'Activa' : "Falta: actívela en cPanel → Select PHP Version → Extensions ($ext)");
}
fila(extension_loaded('pdo_sqlite'), 'Extensión PDO SQLite (opcional)', extension_loaded('pdo_sqlite') ? 'Activa' : 'No activa (solo se necesita si usa SQLite)');
fila(is_writable(__DIR__), 'Permiso de escritura en la carpeta', is_writable(__DIR__) ? 'Sí (install.php puede crear config.php)' : 'No: cree config.php a mano desde config.ejemplo.php');
$ini = ['post_max_size', 'upload_max_filesize', 'memory_limit', 'max_execution_time'];
fila(true, 'Límites de PHP', implode(' · ', array_map(fn($k) => "$k = " . ini_get($k), $ini)));

$config = __DIR__ . '/config.php';
if (!is_file($config)) {
    fila(false, 'config.php', 'No existe. Abra install.php o cree config.php desde config.ejemplo.php.');
} else {
    try {
        $c = require $config;
        fila(is_array($c), 'config.php', is_array($c) ? 'Existe. Motor: ' . ($c['driver'] ?? '?') : 'Existe pero no devuelve la configuración');
        require_once __DIR__ . '/inc/db.php';
        $pdo = db_conectar($c);
        fila(true, 'Conexión a la base de datos', 'Correcta');
        $tablas = ['usuarios', 'empresas', 'empresa_config', 'cuentas', 'terceros', 'uvt', 'retencion_reglas', 'lotes', 'lote_docs'];
        $faltan = [];
        foreach ($tablas as $t) {
            try { $pdo->query("SELECT 1 FROM $t LIMIT 1"); } catch (Throwable $e) { $faltan[] = $t; }
        }
        fila(!$faltan, 'Tablas', $faltan ? 'Faltan: ' . implode(', ', $faltan) . '. Importe database.sql o ejecute install.php.' : 'Las 9 tablas existen');
        if (!$faltan) {
            $n = (int)$pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
            fila($n > 0, 'Usuarios', $n ? "$n usuario(s)" : 'No hay usuarios: importe database.sql o ejecute install.php');
        }
    } catch (Throwable $e) {
        fila(false, 'Base de datos', $e->getMessage());
    }
}
// Carga de la aplicación
try {
    ob_start();
    require_once __DIR__ . '/inc/app.php';
    ob_end_clean();
    fila(true, 'Carga de la aplicación', 'Correcta');
} catch (Throwable $e) {
    ob_end_clean();
    fila(false, 'Carga de la aplicación', $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
}
?>
<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>Diagnóstico</title>
<style>body{font-family:system-ui,sans-serif;max-width:860px;margin:2rem auto;padding:0 1rem}td{padding:.45rem .6rem;border-bottom:1px solid #ddd;vertical-align:top}.ok{color:#198754}.no{color:#dc3545;font-weight:600}</style></head>
<body><h1>Diagnóstico de DIAN → Siigo</h1><table>
<?php foreach ($filas as [$ok, $item, $det]): ?>
<tr><td class="<?= $ok ? 'ok' : 'no' ?>"><?= $ok ? '✔' : '✘' ?></td><td><strong><?= htmlspecialchars($item) ?></strong></td><td><?= htmlspecialchars($det) ?></td></tr>
<?php endforeach; ?>
</table><p>Cuando todo esté en verde, borre este archivo del hosting.</p></body></html>
