<?php
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';

if (!app_config()) {
    redirigir('install.php');
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    // Freno simple a intentos repetidos
    $_SESSION['intentos'] = ($_SESSION['intentos'] ?? 0) + 1;
    if ($_SESSION['intentos'] > 5) {
        sleep(2);
    }
    $st = db()->prepare('SELECT * FROM usuarios WHERE usuario = ?');
    $st->execute([trim($_POST['usuario'] ?? '')]);
    $u = $st->fetch();
    if ($u && password_verify((string)($_POST['clave'] ?? ''), $u['clave_hash'])) {
        session_regenerate_id(true);
        $_SESSION['usuario'] = ['id' => $u['id'], 'usuario' => $u['usuario'], 'nombre' => $u['nombre']];
        $_SESSION['intentos'] = 0;
        redirigir('index.php');
    }
    $error = 'Usuario o contraseña incorrectos.';
}
layout_inicio('Iniciar sesión');
?>
<div class="row justify-content-center">
  <div class="col-sm-8 col-md-5 col-lg-4">
    <div class="card shadow-sm mt-4">
      <div class="card-body p-4">
        <h1 class="h4 mb-1">Iniciar sesión</h1>
        <p class="text-muted small mb-4">Convierte los reportes de la DIAN en comprobantes para Siigo.</p>
        <?php if ($error): ?><div class="alert alert-danger py-2"><?= h($error) ?></div><?php endif; ?>
        <form method="post">
          <?= csrf_campo() ?>
          <div class="mb-3"><label class="form-label">Usuario</label><input name="usuario" class="form-control" autofocus required></div>
          <div class="mb-4"><label class="form-label">Contraseña</label><input name="clave" type="password" class="form-control" required></div>
          <button class="btn btn-primary w-100">Entrar</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php layout_fin();
