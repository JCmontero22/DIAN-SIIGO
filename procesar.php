<?php
require __DIR__ . '/inc/app.php';
require __DIR__ . '/inc/layout.php';
requiere_login();
$empresa = empresa_requerida();
$id = (int)$empresa['id'];
$cuentas = array_map(fn($c) => ['codigo' => $c['codigo'], 'nombre' => $c['nombre']], empresa_cuentas($id, 'costo_gasto'));
layout_inicio('Procesar reporte', $empresa, 'procesar');
?>
<h1 class="h4">Procesar reporte de la DIAN</h1>
<p class="text-muted">Suba juntos el Excel de la DIAN y el ZIP con los XML de las facturas. El Excel sirve de lista completa del período y el XML aporta los datos exactos (vencimiento, IVA por tarifa, retenciones). También puede subir solo uno de los dos. El sistema separa ventas y compras por el NIT de la empresa, arma los asientos y genera el archivo de importación de comprobantes contables de Siigo.</p>

<div id="zona" class="zona-archivo card card-body text-center mb-4">
  <i class="bi bi-file-earmark-spreadsheet display-6 text-primary"></i>
  <p class="mb-1 mt-2 fw-semibold">Arrastre aquí el Excel de la DIAN y el ZIP de las facturas</p>
  <p class="small text-muted mb-0">Seleccione varios archivos a la vez: Excel (.xls, .xlsx) y facturas electrónicas (.xml, .zip). Los archivos se leen en su navegador; al servidor solo viajan los datos de los documentos.</p>
  <input type="file" id="archivo" accept=".xls,.xlsx,.csv,.xml,.zip" multiple class="d-none">
</div>

<div id="cargando" class="text-center py-5 d-none"><div class="spinner-border text-primary"></div><p class="mt-2 text-muted" id="cargando-txt">Leyendo archivo…</p></div>
<div id="error" class="alert alert-danger d-none"></div>

<div id="resultado" class="d-none">
  <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <div class="me-auto"><span class="text-muted small">Archivo:</span> <span id="nombre-archivo" class="fw-semibold"></span></div>
    <button class="btn btn-outline-secondary" id="otro"><i class="bi bi-arrow-repeat me-1"></i>Otro archivo</button>
    <button class="btn btn-success" id="generar"><i class="bi bi-download me-1"></i>Generar archivo para Siigo</button>
  </div>

  <div class="row g-3 mb-3" id="tarjetas"></div>
  <div id="advertencias"></div>

  <div id="bloque-pendientes" class="card shadow-sm border-warning mb-4 d-none">
    <div class="card-header bg-warning-subtle d-flex flex-wrap align-items-center gap-2">
      <div class="me-auto"><i class="bi bi-person-exclamation me-1"></i><strong>Proveedores por configurar</strong>
        <span class="small">— sus compras no se incluyen hasta guardarlos. Revise la cuenta sugerida, el régimen y la retención de cada uno.</span></div>
      <select id="cuenta-todos" class="form-select form-select-sm" style="max-width:260px"></select>
      <button class="btn btn-sm btn-outline-dark" id="aplicar-todos">Poner esta cuenta a todos</button>
      <button class="btn btn-sm btn-primary" id="guardar-pendientes"><i class="bi bi-check-lg me-1"></i>Guardar y volver a procesar</button>
    </div>
    <div id="tabla-pendientes"></div>
  </div>

  <ul class="nav nav-tabs" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-comp">Comprobantes <span class="badge text-bg-secondary" id="n-comp"></span></button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-excl">Excluidos <span class="badge text-bg-secondary" id="n-excl"></span></button></li>
  </ul>
  <div class="tab-content border border-top-0 bg-white p-3 mb-4">
    <div class="tab-pane fade show active" id="tab-comp">
      <div class="d-flex gap-2 mb-2">
        <select id="filtro-clase" class="form-select form-select-sm" style="max-width:180px"><option value="">Ventas y compras</option><option value="venta">Solo ventas</option><option value="compra">Solo compras</option></select>
        <input id="filtro-texto" class="form-control form-control-sm" style="max-width:260px" placeholder="Buscar tercero o documento">
      </div>
      <div id="tabla-comp"></div>
    </div>
    <div class="tab-pane fade" id="tab-excl"><div id="tabla-excl"></div></div>
  </div>
</div>

<div class="modal fade" id="modal-ok" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
  <div class="modal-header"><h2 class="h5 modal-title"><i class="bi bi-check-circle text-success me-1"></i>Archivo generado</h2><button class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body" id="modal-ok-cuerpo"></div>
  <div class="modal-footer"><a class="btn btn-outline-secondary" href="<?= h(url('lotes.php?empresa=' . $id)) ?>">Ver historial</a><button class="btn btn-primary" data-bs-dismiss="modal">Listo</button></div>
</div></div></div>
<?php
$maxFilas = (int)(empresa_config($id)['max_filas_archivo'] ?? 500) ?: 500;
$datos = json_encode(['empresa' => $id, 'nombre' => $empresa['nombre'], 'cuentas' => $cuentas, 'max_filas' => $maxFilas], JSON_UNESCAPED_UNICODE);
echo "<script>window.EMPRESA = $datos;</script>";
layout_fin(['assets/vendor/xlsx/xlsx.full.min.js', 'assets/js/lector-dian.js', 'assets/vendor/jszip.min.js', 'assets/js/lector-xml.js', 'assets/js/terceros.js', 'assets/js/siigo-excel.js', 'assets/js/procesar.js']);
