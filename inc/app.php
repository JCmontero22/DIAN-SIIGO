<?php
/**
 * Arranque común de todas las páginas: sesión, base de datos, utilidades y seguridad.
 */
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');
date_default_timezone_set('America/Bogota');
mb_internal_encoding('UTF-8');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/empresa.php';
require_once __DIR__ . '/motor.php';
require_once __DIR__ . '/terceros_siigo.php';

// Errores no controlados: mensaje claro en vez de una página "Error 500" en blanco
set_exception_handler(function (Throwable $e) {
    error_log('[dian-siigo] ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    $msg = $e->getMessage();
    $tablas = $e instanceof PDOException && preg_match('/(doesn.t exist|no such table|42S02)/i', $msg);
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $tablas ? 'Faltan las tablas de la base de datos. Abra install.php.' : $msg], JSON_UNESCAPED_UNICODE);
        return;
    }
    echo '<!DOCTYPE html><meta charset="utf-8"><div style="font-family:system-ui;max-width:640px;margin:3rem auto">';
    echo '<h1 style="font-size:1.4rem">Algo falló</h1>';
    echo $tablas
        ? '<p>La base de datos está vacía: faltan las tablas. Abra <a href="install.php">install.php</a> para crearlas o importe <code>database.sql</code> en phpMyAdmin.</p>'
        : '<p>' . htmlspecialchars($msg) . '</p><p>Abra <a href="diagnostico.php">diagnostico.php</a> para revisar la instalación.</p>';
    echo '</div>';
});

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_name('dian_siigo');
    session_start();
}

const APP_NOMBRE = 'DIAN → Siigo';
const APP_VERSION = '1.3';

function h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function pesos($n): string
{
    return '$' . number_format((float)$n, 0, ',', '.');
}

function usuario_actual(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

function requiere_login(): array
{
    $u = usuario_actual();
    if (!$u) {
        if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
            json_respuesta(['ok' => false, 'error' => 'La sesión terminó. Vuelva a iniciar sesión.'], 401);
        }
        header('Location: ' . url('login.php'));
        exit;
    }
    return $u;
}

function url(string $ruta): string
{
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (str_ends_with($base, '/api')) {
        $base = substr($base, 0, -4);
    }
    return $base . '/' . ltrim($ruta, '/');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_verificar(): void
{
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals(csrf_token(), (string)$t)) {
        if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
            json_respuesta(['ok' => false, 'error' => 'Token de seguridad inválido. Recargue la página.'], 403);
        }
        http_response_code(403);
        exit('Token de seguridad inválido. Recargue la página.');
    }
}

function json_respuesta(array $datos, int $codigo = 200): void
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_entrada(): array
{
    $raw = file_get_contents('php://input');
    $d = json_decode($raw ?: '[]', true);
    return is_array($d) ? $d : [];
}

function flash(string $msg, string $tipo = 'success'): void
{
    $_SESSION['flash'][] = [$tipo, $msg];
}

function redirigir(string $ruta): void
{
    header('Location: ' . url($ruta));
    exit;
}

function empresa_requerida(): array
{
    $id = (int)($_GET['empresa'] ?? $_POST['empresa'] ?? 0);
    $e = $id ? empresa_obtener($id) : null;
    if (!$e) {
        flash('Seleccione una empresa.', 'warning');
        redirigir('index.php');
    }
    return $e;
}
