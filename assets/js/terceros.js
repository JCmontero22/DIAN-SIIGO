/*
 * Tabla editable de proveedores (se usa en "Proveedores" y en los pendientes de "Procesar reporte").
 * TablaTerceros.render(contenedor, filas, opciones) y TablaTerceros.recoger(contenedor)
 */
(function ($) {
  'use strict';

  var CONCEPTOS = {ninguno: 'Sin retención', compras: 'Compras', servicios: 'Servicios', arrendamiento: 'Arrendamiento'};

  function esc(t) { return $('<span>').text(t == null ? '' : t).html(); }
  function pesos(n) { return '$' + Math.round(n || 0).toLocaleString('es-CO'); }

  function sugerirConcepto(cuenta) {
    if (!cuenta) return 'ninguno';
    return /^6135|^1435/.test(cuenta) ? 'compras' : 'servicios';
  }

  function render($cont, filas, op) {
    op = op || {};
    var cuentas = op.cuentas || [];
    var opcCuentas = '<option value="">— Elegir cuenta —</option>' + cuentas.map(function (c) {
      return '<option value="' + esc(c.codigo) + '">' + esc(c.codigo + ' · ' + c.nombre) + '</option>';
    }).join('');
    var html = '<div class="table-responsive"><table class="table table-sm align-middle mb-0 tabla-terceros">' +
      '<thead class="table-light"><tr><th style="min-width:220px">Proveedor</th>' +
      (op.conTotales ? '<th class="text-end">Docs</th><th class="text-end">Total</th>' : '') +
      '<th style="min-width:230px">Cuenta de costo o gasto</th><th>Régimen</th><th>Declarante</th><th>Retención</th><th style="width:110px">C. costo</th></tr></thead><tbody>';
    filas.forEach(function (f) {
      var concepto = f.concepto_ret || sugerirConcepto(f.cuenta);
      html += '<tr data-nit="' + esc(f.nit) + '" data-nombre="' + esc(f.nombre) + '">' +
        '<td><div class="fw-semibold small">' + esc(f.nombre) + '</div><div class="text-muted small">NIT ' + esc(f.nit) + '</div></td>' +
        (op.conTotales ? '<td class="text-end">' + (f.documentos || 0) + '</td><td class="text-end text-nowrap">' + pesos(f.total) + '</td>' : '') +
        '<td><select class="form-select form-select-sm t-cuenta">' + opcCuentas + '</select></td>' +
        '<td><select class="form-select form-select-sm t-regimen"><option value="ordinario">Ordinario</option><option value="simple">Simple</option><option value="autorretenedor">Autorretenedor</option></select></td>' +
        '<td><select class="form-select form-select-sm t-declarante"><option value="1">Sí</option><option value="0">No</option></select></td>' +
        '<td><select class="form-select form-select-sm t-concepto">' + Object.keys(CONCEPTOS).map(function (k) {
          return '<option value="' + k + '">' + CONCEPTOS[k] + '</option>'; }).join('') + '</select></td>' +
        '<td><input class="form-control form-control-sm t-centro" value="' + esc(f.centro_costo || '') + '"></td></tr>';
    });
    html += '</tbody></table></div>';
    $cont.html(html);
    $cont.find('tbody tr').each(function (i) {
      var f = filas[i], $tr = $(this);
      var $cta = $tr.find('.t-cuenta');
      if (f.cuenta && !$cta.find('option[value="' + f.cuenta + '"]').length) {
        $cta.append('<option value="' + esc(f.cuenta) + '">' + esc(f.cuenta + ' · (no está en el catálogo)') + '</option>');
      }
      $cta.val(f.cuenta || '');
      $tr.find('.t-regimen').val(f.regimen || 'ordinario');
      $tr.find('.t-declarante').val(String(f.declarante == null ? 1 : f.declarante));
      $tr.find('.t-concepto').val(f.concepto_ret || sugerirConcepto(f.cuenta));
      if ((f.regimen || 'ordinario') !== 'ordinario') $tr.find('.t-concepto').val('ninguno').prop('disabled', true);
    });
    $cont.off('.terceros')
      .on('change.terceros', '.t-regimen', function () {
        var simple = this.value !== 'ordinario';
        var $tr = $(this).closest('tr');
        $tr.find('.t-concepto').prop('disabled', simple).val(simple ? 'ninguno' : sugerirConcepto($tr.find('.t-cuenta').val()));
      })
      .on('change.terceros', '.t-cuenta', function () {
        var $tr = $(this).closest('tr');
        if ($tr.find('.t-regimen').val() !== 'simple') $tr.find('.t-concepto').val(sugerirConcepto(this.value));
        $tr.addClass('table-warning-subtle');
      })
      .on('change.terceros', 'select,input', function () { $(this).closest('tr').attr('data-cambio', '1'); });
  }

  function recoger($cont, soloCambios) {
    var out = [];
    $cont.find('tbody tr').each(function () {
      var $tr = $(this);
      if (soloCambios && $tr.attr('data-cambio') !== '1') return;
      out.push({
        nit: $tr.data('nit'), nombre: $tr.data('nombre'),
        cuenta: $tr.find('.t-cuenta').val(), regimen: $tr.find('.t-regimen').val(),
        declarante: $tr.find('.t-declarante').val(), concepto_ret: $tr.find('.t-concepto').val(),
        centro_costo: $tr.find('.t-centro').val()
      });
    });
    return out;
  }

  // Pone la misma cuenta en todas las filas visibles
  function aplicarATodos($cont, cuenta) {
    $cont.find('tbody tr:visible .t-cuenta').val(cuenta).trigger('change');
  }

  function guardar(empresaId, terceros) {
    return $.ajax({
      url: APP.base + '/api/terceros.php', method: 'POST', contentType: 'application/json',
      data: JSON.stringify({empresa: empresaId, terceros: terceros})
    });
  }

  window.TablaTerceros = {render: render, recoger: recoger, guardar: guardar, aplicarATodos: aplicarATodos};
})(jQuery);
