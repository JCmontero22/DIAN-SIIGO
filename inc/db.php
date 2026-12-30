<?php
// Compatibilidad con PHP 7.4: funciones que solo existen desde PHP 8.0
if (!function_exists('str_contains')) {
    function str_contains($haystack, $needle) { return $needle === '' || strpos((string)$haystack, (string)$needle) !== false; }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle) { return strncmp((string)$haystack, (string)$needle, strlen((string)$needle)) === 0; }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with($haystack, $needle) { $n = strlen((string)$needle); return $n === 0 || substr((string)$haystack, -$n) === (string)$needle; }
}

/**
 * Conexión a la base de datos y esquema.
 * Soporta MySQL/MariaDB (lo normal en un hosting) y SQLite (sin servidor de base de datos).
 */

function app_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $archivo = __DIR__ . '/../config.php';
        $cfg = is_file($archivo) ? require $archivo : [];
    }
    return $cfg;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $c = app_config();
    if (!$c) {
        header('Location: install.php');
        exit;
    }
    $pdo = db_conectar($c);
    db_migrar($pdo, $c['driver'] ?? 'mysql');
    return $pdo;
}

/**
 * Crea las tablas que se agregaron en versiones nuevas, en instalaciones que ya existían.
 * Solo corre si falta alguna; no toca datos.
 */
function db_migrar(PDO $pdo, string $driver): void
{
    try {
        $pdo->query('SELECT 1 FROM terceros_siigo LIMIT 1');
        return;
    } catch (Throwable $e) {
        // falta la tabla: se crea abajo
    }
    try {
        $pdo->query('SELECT 1 FROM empresas LIMIT 1');
    } catch (Throwable $e) {
        return; // base vacía: la crea install.php
    }
    foreach (db_esquema($driver) as $sql) {
        if (stripos($sql, 'terceros_siigo') !== false) {
            $pdo->exec($sql);
        }
    }
}

function db_conectar(array $c): PDO
{
    $opciones = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    if (($c['driver'] ?? 'mysql') === 'sqlite') {
        $pdo = new PDO('sqlite:' . $c['sqlite_path'], null, null, $opciones);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
    } else {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $c['host'], $c['port'] ?? 3306, $c['database']);
        $pdo = new PDO($dsn, $c['user'], $c['password'], $opciones);
    }
    return $pdo;
}

function db_driver(): string
{
    return db()->getAttribute(PDO::ATTR_DRIVER_NAME);
}

/** Sentencias de creación de tablas para el motor indicado. */
function db_esquema(string $driver): array
{
    $mysql = $driver === 'mysql';
    $pk = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $fk = $mysql ? 'INT UNSIGNED' : 'INTEGER';
    $largo = $mysql ? 'LONGTEXT' : 'TEXT';
    $fin = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    return [
        "CREATE TABLE IF NOT EXISTS usuarios (
            id $pk,
            usuario VARCHAR(60) NOT NULL UNIQUE,
            nombre VARCHAR(120) NOT NULL,
            clave_hash VARCHAR(255) NOT NULL,
            creado DATETIME NOT NULL
        )$fin",
        "CREATE TABLE IF NOT EXISTS empresas (
            id $pk,
            nit VARCHAR(20) NOT NULL UNIQUE,
            nombre VARCHAR(200) NOT NULL,
            activa TINYINT NOT NULL DEFAULT 1,
            creado DATETIME NOT NULL
        )$fin",
        "CREATE TABLE IF NOT EXISTS empresa_config (
            empresa_id $fk NOT NULL,
            clave VARCHAR(60) NOT NULL,
            valor VARCHAR(255) NULL,
            PRIMARY KEY (empresa_id, clave),
            FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
        )$fin",
        "CREATE TABLE IF NOT EXISTS cuentas (
            id $pk,
            empresa_id $fk NOT NULL,
            codigo VARCHAR(20) NOT NULL,
            nombre VARCHAR(150) NOT NULL,
            uso VARCHAR(20) NOT NULL DEFAULT 'general',
            UNIQUE (empresa_id, codigo),
            FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
        )$fin",
        "CREATE TABLE IF NOT EXISTS terceros (
            id $pk,
            empresa_id $fk NOT NULL,
            nit VARCHAR(20) NOT NULL,
            nombre VARCHAR(200) NOT NULL,
            cuenta VARCHAR(20) NULL,
            regimen VARCHAR(20) NOT NULL DEFAULT 'ordinario',
            declarante TINYINT NOT NULL DEFAULT 1,
            concepto_ret VARCHAR(20) NOT NULL DEFAULT 'ninguno',
            centro_costo VARCHAR(20) NULL,
            estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
            actualizado DATETIME NOT NULL,
            UNIQUE (empresa_id, nit),
            FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
        )$fin",
        "CREATE TABLE IF NOT EXISTS uvt (
            anio INT NOT NULL PRIMARY KEY,
            valor DECIMAL(12,2) NOT NULL,
            fuente VARCHAR(255) NULL
        )$fin",
        "CREATE TABLE IF NOT EXISTS retencion_reglas (
            id $pk,
            concepto VARCHAR(20) NOT NULL,
            desde DATE NOT NULL,
            hasta DATE NULL,
            base_uvt DECIMAL(10,2) NOT NULL,
            tarifa_declarante DECIMAL(6,3) NOT NULL,
            tarifa_no_declarante DECIMAL(6,3) NOT NULL,
            fuente VARCHAR(255) NULL
        )$fin",
        "CREATE TABLE IF NOT EXISTS lotes (
            id $pk,
            empresa_id $fk NOT NULL,
            creado DATETIME NOT NULL,
            usuario VARCHAR(60) NOT NULL,
            archivo VARCHAR(255) NULL,
            resumen $largo NULL,
            filas $largo NULL,
            FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
        )$fin",
        "CREATE TABLE IF NOT EXISTS lote_docs (
            id $pk,
            lote_id $fk NOT NULL,
            empresa_id $fk NOT NULL,
            doc_key VARCHAR(160) NOT NULL,
            tipo_comprobante INT NOT NULL,
            consecutivo INT NOT NULL,
            FOREIGN KEY (lote_id) REFERENCES lotes(id) ON DELETE CASCADE
        )$fin",
        "CREATE TABLE IF NOT EXISTS terceros_siigo (
            id $pk,
            empresa_id $fk NOT NULL,
            nit VARCHAR(20) NOT NULL,
            tipo_id VARCHAR(4) NOT NULL DEFAULT '31',
            tipo_persona VARCHAR(12) NOT NULL DEFAULT 'Empresa',
            razon_social VARCHAR(200) NULL,
            nombres VARCHAR(100) NULL,
            apellidos VARCHAR(100) NULL,
            nombre_comercial VARCHAR(200) NULL,
            direccion VARCHAR(200) NULL,
            pais VARCHAR(10) NULL,
            departamento VARCHAR(10) NULL,
            ciudad VARCHAR(10) NULL,
            telefono VARCHAR(30) NULL,
            correo VARCHAR(150) NULL,
            regimen_iva VARCHAR(40) NULL,
            resp_fiscal VARCHAR(20) NULL,
            codigo_postal VARCHAR(10) NULL,
            es_cliente TINYINT NOT NULL DEFAULT 0,
            es_proveedor TINYINT NOT NULL DEFAULT 0,
            fuente VARCHAR(10) NOT NULL DEFAULT 'excel',
            estado VARCHAR(12) NOT NULL DEFAULT 'pendiente',
            exportado DATETIME NULL,
            actualizado DATETIME NOT NULL,
            UNIQUE (empresa_id, nit),
            FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
        )$fin",
        "CREATE INDEX idx_lote_docs_key ON lote_docs (empresa_id, doc_key)",
    ];
}

/** Parámetros normativos iniciales (verificados en fuentes oficiales, editables en Parámetros). */
function db_semilla(PDO $pdo): void
{
    $uvt = [
        [2024, 47065, 'Resolución DIAN 000187 de 2023'],
        [2025, 49799, 'Resolución DIAN 000193 de 2024'],
        [2026, 52374, 'Resolución DIAN 000238 de 2025 (normograma.dian.gov.co)'],
    ];
    $st = $pdo->prepare('INSERT INTO uvt (anio, valor, fuente) VALUES (?, ?, ?)');
    foreach ($uvt as $u) {
        $st->execute($u);
    }

    // Tramos de vigencia de las bases mínimas (Decreto 572 de 2025, su suspensión y su restablecimiento)
    $tramos = [
        ['2000-01-01', '2025-05-31', 'antes', 'Decreto 1625 de 2016 (texto anterior al Decreto 572 de 2025)'],
        ['2025-06-01', '2026-05-07', '572', 'Decreto 572 de 2025, vigente desde el 1 de junio de 2025'],
        ['2026-05-08', '2026-06-30', 'antes', 'Suspensión provisional del Decreto 572 (Comunicado DIAN 070 de 2026)'],
        ['2026-07-01', null, '572', 'Revocatoria de la suspensión, Consejo de Estado exp. 30229 (Oficio DIAN 15662 de 2026)'],
    ];
    // concepto => [base antes, base 572, tarifa declarante, tarifa no declarante]
    $conceptos = [
        'compras' => [27, 10, 2.5, 3.5],
        'servicios' => [4, 2, 4.0, 6.0],
        'arrendamiento' => [27, 10, 3.5, 3.5],
    ];
    $st = $pdo->prepare('INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ($conceptos as $concepto => $v) {
        foreach ($tramos as $t) {
            $base = $t[2] === '572' ? $v[1] : $v[0];
            $st->execute([$concepto, $t[0], $t[1], $base, $v[2], $v[3], $t[3]]);
        }
    }
}

function ahora(): string
{
    return date('Y-m-d H:i:s');
}
