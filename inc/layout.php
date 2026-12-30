<?php
/** Encabezado y pie comunes (Bootstrap 5). */

function layout_inicio(string $titulo, ?array $empresa = null, string $activo = ''): void
{
    $u = usuario_actual();
    $flash = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="<?= h(csrf_token()) ?>">
<title><?= h($titulo) ?> · <?= h(APP_NOMBRE) ?></title>
<link rel="stylesheet" href="<?= h(url('assets/vendor/bootstrap/bootstrap.min.css')) ?>">
<link rel="stylesheet" href="<?= h(url('assets/vendor/icons/bootstrap-icons.min.css')) ?>">
<link rel="stylesheet" href="<?= h(url('assets/css/app.css')) ?>">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-app">
  <div class="container-fluid">
    <a class="navbar-brand fw-semibold" href="<?= h(url('index.php')) ?>"><i class="bi bi-arrow-left-right me-2"></i><?= h(APP_NOMBRE) ?></a>
    <?php if ($u): ?>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link <?= $activo === 'empresas' ? 'active' : '' ?>" href="<?= h(url('index.php')) ?>">Empresas</a></li>
        <li class="nav-item"><a class="nav-link <?= $activo === 'parametros' ? 'active' : '' ?>" href="<?= h(url('parametros.php')) ?>">Parámetros DIAN</a></li>
        <li class="nav-item"><a class="nav-link <?= $activo === 'usuarios' ? 'active' : '' ?>" href="<?= h(url('usuarios.php')) ?>">Usuarios</a></li>
      </ul>
      <span class="navbar-text me-3 small"><i class="bi bi-person-circle me-1"></i><?= h($u['nombre']) ?></span>
      <a class="btn btn-sm btn-outline-light" href="<?= h(url('logout.php')) ?>">Salir</a>
    </div>
    <?php endif; ?>
  </div>
</nav>
<?php if ($empresa): ?>
<div class="bg-white border-bottom">
  <div class="container-xl py-2 d-flex flex-wrap align-items-center gap-2">
    <div class="me-auto">
      <div class="small text-muted">Empresa</div>
      <div class="fw-semibold"><?= h($empresa['nombre']) ?> <span class="text-muted fw-normal">· NIT <?= h($empresa['nit']) ?></span></div>
    </div>
    <ul class="nav nav-pills small">
      <?php
      $tabs = ['procesar' => ['procesar.php', 'bi-file-earmark-arrow-up', 'Procesar reporte'],
               'terceros' => ['terceros.php', 'bi-people', 'Proveedores'],
               'terceros_siigo' => ['terceros_siigo.php', 'bi-person-vcard', 'Terceros Siigo'],
               'config' => ['empresa_config.php', 'bi-sliders', 'Configuración'],
               'cuentas' => ['cuentas.php', 'bi-list-ol', 'Cuentas'],
               'lotes' => ['lotes.php', 'bi-clock-history', 'Historial']];
      foreach ($tabs as $k => [$archivo, $icono, $txt]): ?>
        <li class="nav-item"><a class="nav-link <?= $activo === $k ? 'active' : '' ?>" href="<?= h(url($archivo . '?empresa=' . $empresa['id'])) ?>"><i class="bi <?= $icono ?> me-1"></i><?= $txt ?></a></li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
<?php endif; ?>
<main class="container-xl py-4">
<?php foreach ($flash as [$tipo, $msg]): ?>
  <div class="alert alert-<?= h($tipo) ?> alert-dismissible fade show"><?= h($msg) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endforeach;
}

function layout_fin(array $scripts = [], string $inline = ''): void
{
    ?>
</main>
<footer class="container-xl pb-4 small text-muted">v<?= APP_VERSION ?> · Los parámetros normativos se pueden ajustar en "Parámetros DIAN".</footer>
<script src="<?= h(url('assets/vendor/jquery/jquery.min.js')) ?>"></script>
<script src="<?= h(url('assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script>window.APP = {csrf: document.querySelector('meta[name=csrf]').content, base: <?= json_encode(rtrim(url(''), '/')) ?>};
$.ajaxSetup({headers: {'X-CSRF-Token': window.APP.csrf}});</script>
<?php foreach ($scripts as $s): ?>
<script src="<?= h(url($s)) ?>?v=<?= APP_VERSION ?>"></script>
<?php endforeach; ?>
<?php if ($inline): ?><script><?= $inline ?></script><?php endif; ?>
</body>
</html>
<?php
}
