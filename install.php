<?php
/**
 * Instalador: crea config.php, las tablas, los parámetros iniciales y el usuario administrador.
 * Después de instalar, borre este archivo del hosting o déjelo: no vuelve a ejecutarse si config.php existe.
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/db.php';

$cfgExistente = is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : null;
$yaInstalado = false;
$soloTablas = false;
if (is_array($cfgExistente)) {
    try {
        $pdoTmp = db_conectar($cfgExistente);
        $pdoTmp->query('SELECT 1 FROM usuarios LIMIT 1');
        $yaInstalado = true;
    } catch (Throwable $e) {
        $soloTablas = true; // config.php existe pero la base está vacía
    }
}
$error = '';
$configTexto = '';
$ok = false;

if (!$yaInstalado && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $driver = $soloTablas ? ($cfgExistente['driver'] ?? 'mysql') : ($_POST['driver'] === 'sqlite' ? 'sqlite' : 'mysql');
    $c = $soloTablas ? $cfgExistente : ['driver' => $driver];
    if ($soloTablas) {
        // usa la conexión de config.php
    } elseif ($driver === 'mysql') {
        $c += ['host' => trim($_POST['host']), 'port' => (int)($_POST['port'] ?: 3306), 'database' => trim($_POST['database']),
               'user' => trim($_POST['user']), 'password' => (string)$_POST['password']];
    } else {
        $c['sqlite_path'] = __DIR__ . '/datos/app.sqlite';
    }
    $usuario = trim($_POST['admin_usuario'] ?? '');
    $nombre = trim($_POST['admin_nombre'] ?? '');
    $clave = (string)($_POST['admin_clave'] ?? '');
    try {
        if ($usuario === '' || $nombre === '' || strlen($clave) < 8) {
            throw new RuntimeException('Complete el usuario administrador. La contraseña debe tener al menos 8 caracteres.');
        }
        $pdo = db_conectar($c);
        foreach (db_esquema($driver) as $sql) {
            try {
                $pdo->exec($sql);
            } catch (PDOException $e) {
                if (!str_contains($sql, 'CREATE INDEX')) {
                    throw $e;
                }
            }
        }
        if (!(int)$pdo->query('SELECT COUNT(*) FROM uvt')->fetchColumn()) {
            db_semilla($pdo);
        }
        $st = $pdo->prepare('INSERT INTO usuarios (usuario, nombre, clave_hash, creado) VALUES (?, ?, ?, ?)');
        $st->execute([$usuario, $nombre, password_hash($clave, PASSWORD_DEFAULT), ahora()]);

        if (!$soloTablas) {
            $configTexto = "<?php\n// Configuración generada por install.php\nreturn " . var_export($c, true) . ";\n";
            if (@file_put_contents(__DIR__ . '/config.php', $configTexto) !== false) {
                $configTexto = '';
            }
        }
        $ok = true;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalación · DIAN → Siigo</title>
<link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
<link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width:720px">
  <h1 class="h3 mb-4">Instalación de DIAN → Siigo</h1>
<?php if ($yaInstalado): ?>
  <div class="alert alert-info">La aplicación ya está instalada. <a href="login.php">Ir al inicio de sesión</a>.</div>
<?php elseif ($ok): ?>
  <div class="alert alert-success">Instalación completa. <a href="login.php">Iniciar sesión</a>.</div>
  <?php if ($configTexto): ?>
  <div class="alert alert-warning">No se pudo escribir <code>config.php</code> (permisos del hosting). Créelo a mano en la carpeta de la aplicación con este contenido:</div>
  <pre class="bg-white border p-3"><?= htmlspecialchars($configTexto) ?></pre>
  <?php endif; ?>
<?php else: ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <form method="post" class="card card-body shadow-sm">
    <?php if ($soloTablas): ?>
    <div class="alert alert-info">Ya existe <code>config.php</code> y la conexión funciona, pero la base de datos está vacía. Cree el usuario administrador y el instalador creará las tablas.</div>
    <?php else: ?>
    <h2 class="h5">1. Base de datos</h2>
    <div class="mb-3">
      <label class="form-label">Motor</label>
      <select name="driver" id="driver" class="form-select">
        <option value="mysql">MySQL / MariaDB (recomendado en hosting)</option>
        <option value="sqlite">SQLite (archivo local, sin servidor)</option>
      </select>
    </div>
    <div id="mysql" class="row g-3 mb-3">
      <div class="col-md-8"><label class="form-label">Servidor</label><input name="host" class="form-control" value="localhost"></div>
      <div class="col-md-4"><label class="form-label">Puerto</label><input name="port" class="form-control" value="3306"></div>
      <div class="col-md-4"><label class="form-label">Base de datos</label><input name="database" class="form-control"></div>
      <div class="col-md-4"><label class="form-label">Usuario</label><input name="user" class="form-control"></div>
      <div class="col-md-4"><label class="form-label">Contraseña</label><input name="password" type="password" class="form-control"></div>
      <div class="form-text">Cree antes la base de datos vacía desde el panel del hosting (cPanel → Bases de datos MySQL).</div>
    </div>
    <?php endif; ?>
    <h2 class="h5 mt-2">Usuario administrador</h2>
    <div class="row g-3 mb-4">
      <div class="col-md-4"><label class="form-label">Usuario</label><input name="admin_usuario" class="form-control" required></div>
      <div class="col-md-4"><label class="form-label">Nombre</label><input name="admin_nombre" class="form-control" required></div>
      <div class="col-md-4"><label class="form-label">Contraseña</label><input name="admin_clave" type="password" minlength="8" class="form-control" required></div>
    </div>
    <button class="btn btn-primary">Instalar</button>
  </form>
  <script>
    if (document.getElementById('driver')) document.getElementById('driver').addEventListener('change', function () {
      document.getElementById('mysql').style.display = this.value === 'mysql' ? '' : 'none';
    });
  </script>
<?php endif; ?>
</div>
</body>
</html>
