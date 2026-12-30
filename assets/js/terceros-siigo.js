/* Pantalla "Terceros Siigo": lista, filtros, descarga de la plantilla de Siigo y cambios de estado. */
(function ($) {
  'use strict';

  var D, $tb;
  var COLOR = {pendiente: 'warning', exportado: 'info', en_siigo: 'success'};

  function esc(t) { return $('<span>').text(t == null ? '' : t).html(); }

  function pintar() {
    var est = $('#f-estado').val(), q = ($('#f-buscar').val() || '').toLowerCase();
    var html = D.terceros.filter(function (t) {
      return (!est || t.estado === est) && (!q || (t.nombre + ' ' + t.nit).toLowerCase().indexOf(q) >= 0);
    }).map(function (t) {
      var rol = [t.cliente ? 'Cliente' : '', t.proveedor ? 'Proveedor' : ''].filter(Boolean).join(' · ');
      return '<tr data-nit="' + esc(t.nit) + '">' +
        '<td><input type="checkbox" class="form-check-input sel"></td>' +
        '<td class="text-nowrap">' + esc(t.nit) + '<div class="small text-muted">' + (t.tipo_id === '13' ? 'Cédula' : t.tipo_id === '31' ? 'NIT' : 'Tipo ' + esc(t.tipo_id)) + '</div></td>' +
        '<td>' + esc(t.nombre) + '<div class="small text-muted">' + esc(rol) + '</div>' +
          (t.problemas.length ? '<div class="small text-danger"><i class="bi bi-exclamation-triangle me-1"></i>' + esc(t.problemas.join('. ')) + '</div>' : '') + '</td>' +
        '<td class="small">' + esc(t.tipo) + '</td>' +
        '<td class="small">' + esc(t.ciudad || '') + '</td>' +
        '<td class="small text-break">' + esc(t.correo || '') + '</td>' +
        '<td class="small">' + (t.fuente === 'xml' ? '<span class="badge text-bg-light border">Completos (XML)</span>'
          : t.fuente === 'siigo' ? '<span class="badge text-bg-light border">De Siigo</span>'
          : '<span class="badge text-bg-light border" title="El Excel de la DIAN solo trae NIT y nombre">Básicos (Excel)</span>') + '</td>' +
        '<td><span class="badge text-bg-' + COLOR[t.estado] + '">' + esc(D.estados[t.estado]) + '</span></td></tr>';
    }).join('');
    $tb.html(html || '<tr><td colspan="8" class="text-center text-muted py-4">No hay terceros con ese filtro.</td></tr>');
    $('#sel-todos').prop('checked', false);
    contar();
  }

  function seleccionados() { return $tb.find('.sel:checked').closest('tr').map(function () { return String($(this).data('nit')); }).get(); }
  function contar() { $('#n-sel').text(seleccionados().length + ' seleccionados'); }

  function enviar(datos) {
    return $.ajax({url: location.pathname + location.search, method: 'POST', contentType: 'application/json', data: JSON.stringify(datos)});
  }

  function descargar(nits) {
    if (!nits.length) { alert('No hay terceros para descargar.'); return; }
    enviar({accion: 'descargar', nits: nits}).done(function (r) {
      var base = 'Siigo_Terceros_' + D.nombre;
      SiigoExcel.descargar(r.columnas, r.filas, base, D.max, 'Hoja 1').then(function (partes) {
        var msg = 'Se descargaron ' + r.filas.length + ' terceros' + (partes.length > 1 ? ' en ' + partes.length + ' archivos (ZIP). Súbalos a Siigo uno por uno.' : '.') +
          '\n\nEn Siigo Nube: Configuración → Clientes y proveedores → Importación → Clientes, proveedores u otros → Subir terceros.' +
          '\nCuando Siigo los acepte, vuelva aquí y pulse "Siigo los aceptó".';
        if (r.avisos.length) msg += '\n\nRevise antes de subir:\n- ' + r.avisos.slice(0, 10).join('\n- ');
        alert(msg);
        location.reload();
      });
    }).fail(function (x) { alert((x.responseJSON && x.responseJSON.error) || 'No se pudo descargar.'); });
  }

  function cambiarEstado(nits, estado) {
    if (!nits.length) { alert('Seleccione al menos un tercero.'); return; }
    enviar({accion: 'estado', estado: estado, nits: nits}).done(function () { location.reload(); })
      .fail(function (x) { alert((x.responseJSON && x.responseJSON.error) || 'No se pudo guardar.'); });
  }

  // Archivo de terceros exportado de Siigo (misma plantilla): columna de identificación y nombres
  function leerSiigo(file) {
    var $r = $('#res-siigo').removeClass('text-danger').text('Leyendo ' + file.name + '…');
    file.arrayBuffer().then(function (b) {
      var wb = XLSX.read(new Uint8Array(b), {type: 'array'});
      var filas = XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]], {header: 1, raw: true, defval: ''});
      var norm = function (s) { return String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
      var h = -1, cab = [];
      for (var i = 0; i < Math.min(filas.length, 15); i++) {
        if (filas[i].some(function (c) { return norm(c).indexOf('identificacion') === 0; })) { h = i; cab = filas[i].map(norm); break; }
      }
      if (h < 0) throw new Error('No se encontró la columna "Identificación".');
      function col(txt) { for (var k = 0; k < cab.length; k++) if (cab[k].indexOf(txt) === 0) return k; return -1; }
      var cId = col('identificacion'), cTipoId = col('tipo identificacion'), cTipo = col('tipo ('), cRs = col('razon social'),
        cNom = col('nombres del tercero'), cApe = col('apellidos del tercero');
      var terceros = filas.slice(h + 1).map(function (f) {
        return {nit: String(f[cId]).replace(/\D/g, ''), tipo_id: cTipoId >= 0 ? f[cTipoId] : '', tipo: cTipo >= 0 ? f[cTipo] : '',
          razon_social: cRs >= 0 ? f[cRs] : '', nombres: cNom >= 0 ? f[cNom] : '', apellidos: cApe >= 0 ? f[cApe] : ''};
      }).filter(function (t) { return t.nit; });
      if (!terceros.length) throw new Error('El archivo no tiene terceros.');
      return enviar({accion: 'ya_en_siigo', terceros: terceros}).then(function (r) {
        $r.text(terceros.length + ' terceros leídos: ' + r.marcados + ' ya estaban aquí y quedaron como creados en Siigo, ' + r.nuevos + ' se agregaron. Actualizando…');
        setTimeout(function () { location.reload(); }, 1500);
      });
    }).catch(function (e) { $r.addClass('text-danger').text('No se pudo leer el archivo: ' + (e.message || e.statusText || e)); });
  }

  window.TercerosSiigo = {
    iniciar: function (datos) {
      D = datos;
      $tb = $('#tabla-ts tbody');
      if ($tb.length) pintar();
      $('#f-estado, #f-buscar').on('input change', pintar);
      $('.filtro-estado').on('click', function (e) { e.preventDefault(); $('#f-estado').val($(this).data('estado')); pintar(); });
      $('#sel-todos').on('change', function () { $tb.find('.sel').prop('checked', this.checked); contar(); });
      $tb.on('change', '.sel', contar);
      $('#bajar-pendientes').on('click', function () {
        descargar(D.terceros.filter(function (t) { return t.estado === 'pendiente'; }).map(function (t) { return t.nit; }));
      });
      $('#confirmar-exportados').on('click', function () {
        cambiarEstado(D.terceros.filter(function (t) { return t.estado === 'exportado'; }).map(function (t) { return t.nit; }), 'en_siigo');
      });
      $('.accion-sel').on('click', function () {
        var a = $(this).data('accion'), nits = seleccionados();
        if (a === 'descargar') descargar(nits); else cambiarEstado(nits, a);
      });
      $('#archivo-siigo').on('change', function () { if (this.files.length) leerSiigo(this.files[0]); });
    }
  };
})(jQuery);
