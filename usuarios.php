<?php
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
$yo = requiere_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'crear') {
        $usuario = trim($_POST['usuario'] ?? '');
        $clave = (string)($_POST['clave'] ?? '');
        if ($usuario === '' || strlen($clave) < 8) {
            flash('Escriba el usuario y una contraseña de al menos 8 caracteres.', 'danger');
        } else {
            try {
                $pdo->prepare('INSERT INTO usuarios (usuario, nombre, clave_hash, creado) VALUES (?, ?, ?, ?)')
                    ->execute([$usuario, trim($_POST['nombre'] ?? $usuario), password_hash($clave, PASSWORD_DEFAULT), ahora()]);
                flash('Usuario creado.');
            } catch (PDOException $e) {
                flash('Ese usuario ya existe.', 'warning');
            }
        }
    } elseif ($accion === 'clave') {
        $clave = (string)($_POST['clave'] ?? '');
        if (strlen($clave) < 8) {
            flash('La contraseña debe tener al menos 8 caracteres.', 'danger');
        } else {
            $pdo->prepare('UPDATE usuarios SET clave_hash = ? WHERE id = ?')->execute([password_hash($clave, PASSWORD_DEFAULT), (int)$_POST['id']]);
            flash('Contraseña actualizada.');
        }
    } elseif ($accion === 'borrar' && (int)$_POST['id'] !== (int)$yo['id']) {
        $pdo->prepare('DELETE FROM usuarios WHERE id = ?')->execute([(int)$_POST['id']]);
        flash('Usuario eliminado.');
    }
    redirigir('usuarios.php');
}
$usuarios = $pdo->query('SELECT id, usuario, nombre, creado FROM usuarios ORDER BY nombre')->fetchAll();
layout_inicio('Usuarios', null, 'usuarios');
?>
<div class="row g-4">
  <div class="col-lg-8">
    <h1 class="h4">Usuarios</h1>
    <div class="card shadow-sm"><table class="table align-middle mb-0">
      <thead class="table-light"><tr><th>Nombre</th><th>Usuario</th><th>Cambiar contraseña</th><th></th></tr></thead>
      <tbody><?php foreach ($usuarios as $u): ?>
        <tr><td><?= h($u['nombre']) ?></td><td><?= h($u['usuario']) ?></td>
          <td><form method="post" class="d-flex gap-1"><?= csrf_campo() ?><input type="hidden" name="accion" value="clave"><input type="hidden" name="id" value="<?= $u['id'] ?>">
            <input type="password" name="clave" minlength="8" class="form-control form-control-sm" placeholder="Nueva contraseña" required><button class="btn btn-sm btn-outline-primary">Cambiar</button></form></td>
          <td class="text-end"><?php if ((int)$u['id'] !== (int)$yo['id']): ?>
            <form method="post" onsubmit="return confirm('¿Eliminar este usuario?')"><?= csrf_campo() ?><input type="hidden" name="accion" value="borrar"><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn btn-sm btn-link text-danger"><i class="bi bi-trash"></i></button></form>
          <?php endif; ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </div>
  <div class="col-lg-4">
    <div class="card shadow-sm"><div class="card-header bg-white fw-semibold">Nuevo usuario</div>
      <form method="post" class="card-body"><?= csrf_campo() ?><input type="hidden" name="accion" value="crear">
        <div class="mb-2"><label class="form-label small">Nombre</label><input name="nombre" class="form-control" required></div>
        <div class="mb-2"><label class="form-label small">Usuario</label><input name="usuario" class="form-control" required></div>
        <div class="mb-3"><label class="form-label small">Contraseña</label><input name="clave" type="password" minlength="8" class="form-control" required></div>
        <button class="btn btn-primary w-100">Crear usuario</button>
      </form></div>
  </div>
</div>
<?php layout_fin();
