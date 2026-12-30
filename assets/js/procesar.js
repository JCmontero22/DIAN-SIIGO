/* Pantalla "Procesar reporte": lee el Excel de la DIAN, pide la vista previa y genera el archivo de Siigo. */
(function ($) {
  'use strict';

  var E = window.EMPRESA;
  var estado = {documentos: [], archivo: '', resultado: null};

  function esc(t) { return $('<span>').text(t == null ? '' : t).html(); }
  function pesos(n) { return '$' + Number(n || 0).toLocaleString('es-CO', {maximumFractionDigits: 0}); }
  function num(n) { return Number(n || 0).toLocaleString('es-CO', {maximumFractionDigits: 2}); }

  function cargando(txt) {
    $('#error').addClass('d-none');
    if (txt) { $('#cargando-txt').text(txt); $('#cargando').removeClass('d-none'); }
    else $('#cargando').addClass('d-none');
  }
  function error(msg) { cargando(false); $('#error').removeClass('d-none').text(msg); }

  // ---- Lectura del archivo ----
  var $zona = $('#zona'), $input = $('#archivo');
  $zona.on('click', function () { $input.trigger('click'); });
  $zona.on('dragover', function (e) { e.preventDefault(); $zona.addClass('activa'); });
  $zona.on('dragleave drop', function () { $zona.removeClass('activa'); });
  $zona.on('drop', function (e) {
    e.preventDefault();
    var fs = e.originalEvent.dataTransfer.files;
    if (fs.length) leerArchivos(fs);
  });
  $input.on('change', function () { if (this.files.length) leerArchivos(this.files); });
  $('#otro').on('click', function () {
    $('#resultado').addClass('d-none'); $zona.removeClass('d-none'); $input.val('');
  });

  // Cualquier combinación: Excel de la DIAN, XML sueltos o ZIP (con XML y PDF, incluso ZIP dentro de ZIP).
  // Si vienen el Excel y los XML juntos, el Excel es la lista completa y el XML aporta los datos exactos.
  function leerArchivos(lista) {
    var files = Array.prototype.slice.call(lista);
    cargando('Leyendo ' + files.length + ' archivo(s)…');
    $zona.addClass('d-none');
    var xmls = [], excel = [], avisos = [], pendientes = [], nombresExcel = [], nXmlZip = 0;
    function xmlTexto(nombre, texto) {
      try { xmls.push(LectorXml.leer(texto, null, nombre)); }
      catch (e) { avisos.push(nombre + ': ' + e.message); }
    }
    function abrirZip(nombre, datos) {
      return JSZip.loadAsync(datos).then(function (zip) {
        var tareas = [];
        zip.forEach(function (ruta, entrada) {
          if (entrada.dir) return;
          if (/\.xml$/i.test(ruta)) tareas.push(entrada.async('string').then(function (t) { xmlTexto(nombre + ' › ' + ruta, t); }));
          else if (/\.zip$/i.test(ruta)) tareas.push(entrada.async('uint8array').then(function (b) { return abrirZip(ruta, b); }));
          else if (/\.(xlsx?|csv)$/i.test(ruta)) tareas.push(entrada.async('uint8array').then(function (b) { leerExcel(ruta, b); }));
        });
        return Promise.all(tareas);
      }).catch(function (e) { avisos.push(nombre + ': no se pudo abrir el ZIP (' + e.message + ')'); });
    }
    function leerExcel(nombre, datos) {
      try {
        var wb = XLSX.read(datos, {type: 'array', cellDates: false});
        var filas = [];
        wb.SheetNames.forEach(function (n) {
          filas = filas.concat(XLSX.utils.sheet_to_json(wb.Sheets[n], {header: 1, raw: true, defval: ''}));
        });
        var r = LectorDian.leer(filas);
        if (!r.documentos.length) { avisos.push(nombre + ': no se encontraron documentos. ' + r.avisos.join(' ')); return; }
        excel = excel.concat(r.documentos);
        avisos = avisos.concat(r.avisos);
        nombresExcel.push(nombre);
      } catch (e) { avisos.push(nombre + ': no se pudo leer (' + e.message + ')'); }
    }
    files.forEach(function (f) {
      if (/\.zip$/i.test(f.name)) { nXmlZip++; pendientes.push(f.arrayBuffer().then(function (b) { return abrirZip(f.name, b); })); }
      else if (/\.xml$/i.test(f.name)) { nXmlZip++; pendientes.push(f.text().then(function (t) { xmlTexto(f.name, t); })); }
      else if (/\.(xlsx?|csv)$/i.test(f.name)) pendientes.push(f.arrayBuffer().then(function (b) { leerExcel(f.name, new Uint8Array(b)); }));
      else avisos.push(f.name + ': se ignoró (solo el Excel de la DIAN, XML o ZIP)');
    });
    Promise.all(pendientes).then(function () {
      var docs = cruzar(excel, xmls, avisos);
      if (!docs.length) { $zona.removeClass('d-none'); return error('No se encontró ningún documento. ' + avisos.join(' ')); }
      estado.documentos = docs.map(compactar);
      var partes = nombresExcel.slice();
      if (nXmlZip) partes.push(nXmlZip + ' archivo(s) XML/ZIP');
      estado.archivo = files.length === 1 ? files[0].name : partes.join(' + ');
      estado.avisosLectura = avisos;
      procesar();
    }).catch(function (e) { $zona.removeClass('d-none'); error('No se pudieron leer los archivos: ' + e.message); });
  }

  function claveCufe(d) { return (d.cufe || '').trim().toLowerCase(); }
  function claveNumero(d) { return [d.nit_emisor, String(d.prefijo || '').toUpperCase(), String(d.folio || '').replace(/^0+/, '')].join('|'); }

  // Une el Excel de la DIAN con los XML por CUFE (o por emisor + prefijo + número si falta el CUFE)
  function cruzar(excel, xmls, avisos) {
    // XML repetidos (suelto y dentro del ZIP, o dos veces en la descarga)
    var vistos = {}, unicos = [];
    xmls.forEach(function (d) { var k = claveCufe(d) || claveNumero(d); if (!vistos[k]) { vistos[k] = 1; unicos.push(d); } });
    if (!excel.length) return unicos;
    if (!unicos.length) return excel;
    var porCufe = {}, porNumero = {}, porValor = {}, usados = {};
    // Algunos reportes de la DIAN no traen CUFE ni número: se cruza por emisor, receptor, fecha y total
    function claveValor(d) { return [d.nit_emisor, d.nit_receptor, d.fecha, Math.round(d.total || 0)].join('|'); }
    unicos.forEach(function (d, i) {
      if (claveCufe(d)) porCufe[claveCufe(d)] = i;
      porNumero[claveNumero(d)] = i;
      (porValor[claveValor(d)] = porValor[claveValor(d)] || []).push(i);
    });
    var salida = [], conXml = 0;
    excel.forEach(function (e) {
      var i = null;
      if (claveCufe(e) && porCufe[claveCufe(e)] != null) i = porCufe[claveCufe(e)];
      else if (e.folio && porNumero[claveNumero(e)] != null) i = porNumero[claveNumero(e)];
      else if (!claveCufe(e)) (porValor[claveValor(e)] || []).some(function (j) { if (!usados[j]) { i = j; return true; } return false; });
      if (i == null || usados[i]) { e.cruce = 'sin_xml'; salida.push(e); return; }
      usados[i] = 1; conXml++;
      var x = $.extend({}, unicos[i]);
      // El Excel manda en lo que es de la DIAN: tipo de documento, estado y el CUFE con que se guardó antes
      x.tipo = e.tipo || x.tipo;
      if (e.estado) x.estado = e.estado;
      if (e.cufe) x.cufe = e.cufe;
      x.fila = e.fila;
      if (Math.abs((x.total || 0) - (e.total || 0)) > 1) x.dif_excel = e.total;
      x.cruce = 'ambos';
      salida.push(x);
    });
    unicos.forEach(function (d, i) { if (!usados[i]) { d.cruce = 'solo_xml'; salida.push(d); } });
    return salida;
  }

  // Envía solo los campos que usa el servidor
  function compactar(d) {
    return {fila: d.fila, tipo: d.tipo, cufe: d.cufe, folio: d.folio, prefijo: d.prefijo, forma_pago: d.forma_pago,
      fecha: d.fecha, nit_emisor: d.nit_emisor, nombre_emisor: d.nombre_emisor, nit_receptor: d.nit_receptor,
      nombre_receptor: d.nombre_receptor, iva: d.iva, otros_impuestos: d.otros_impuestos, subtotal: d.subtotal,
      no_gravado: d.no_gravado, total: d.total, estado: d.estado,
      origen: d.origen, vencimiento: d.vencimiento, iva_detalle: d.iva_detalle, retenciones_xml: d.retenciones_xml,
      cruce: d.cruce, dif_excel: d.dif_excel, emisor_datos: d.emisor_datos, receptor_datos: d.receptor_datos};
  }

  function llamar(guardar) {
    return $.ajax({
      url: APP.base + '/api/procesar.php', method: 'POST', contentType: 'application/json',
      data: JSON.stringify({empresa: E.empresa, documentos: estado.documentos, guardar: guardar, archivo: estado.archivo})
    });
  }

  function procesar() {
    cargando('Armando comprobantes de ' + estado.documentos.length.toLocaleString('es-CO') + ' documentos…');
    llamar(false).done(function (r) {
      cargando(false);
      estado.resultado = r;
      mostrar(r);
    }).fail(function (x) {
      $zona.removeClass('d-none');
      error((x.responseJSON && x.responseJSON.error) || 'Error del servidor (' + x.status + ').');
    });
  }

  // ---- Presentación ----
  function tarjeta(titulo, valor, detalle, color) {
    return '<div class="col-6 col-lg-3"><div class="card shadow-sm h-100 border-' + (color || 'light') + '"><div class="card-body py-3">' +
      '<div class="small text-muted">' + titulo + '</div><div class="fs-4 fw-semibold">' + valor + '</div>' +
      (detalle ? '<div class="small text-muted">' + detalle + '</div>' : '') + '</div></div></div>';
  }

  function mostrar(r) {
    var s = r.resumen;
    $('#resultado').removeClass('d-none');
    $('#nombre-archivo').text(estado.archivo);
    var cuadra = Math.abs(s.total_debitos - s.total_creditos) < 0.01;
    var tipos = s.por_tipo.map(function (t) {
      return 'Tipo ' + t.tipo + ': ' + t.comprobantes + ' (' + t.desde + '–' + t.hasta + ')';
    }).join('<br>');
    $('#tarjetas').html(
      tarjeta('Documentos leídos', s.documentos_leidos.toLocaleString('es-CO'), s.documentos_incluidos.toLocaleString('es-CO') + ' incluidos' +
        (s.cruce && (s.cruce.ambos || s.cruce.sin_xml) ? '<br>' + (s.cruce.ambos || 0) + ' con XML · ' + (s.cruce.sin_xml || 0) + ' sin XML' : '')) +
      tarjeta('Comprobantes', s.comprobantes.toLocaleString('es-CO'), tipos) +
      tarjeta('Retenciones calculadas', pesos(s.retenciones), 'Débitos ' + pesos(s.total_debitos)) +
      tarjeta('Cuadre', cuadra ? '<span class="text-success"><i class="bi bi-check-circle"></i> Cuadra</span>' : '<span class="text-danger">No cuadra</span>',
        'Créditos ' + pesos(s.total_creditos), cuadra ? 'success' : 'danger')
    );
    var adv = (estado.avisosLectura || []).concat(r.advertencias || []);
    $('#advertencias').html(adv.length ? '<div class="alert alert-warning small"><strong>Revise:</strong><ul class="mb-0">' +
      adv.map(function (a) { return '<li>' + esc(a) + '</li>'; }).join('') + '</ul></div>' : '');
    if (s.terceros_nuevos) {
      $('#advertencias').prepend('<div class="alert alert-info small d-flex flex-wrap align-items-center gap-2"><div class="me-auto"><i class="bi bi-person-vcard me-1"></i>' +
        '<strong>' + s.terceros_nuevos + ' terceros</strong> de estos documentos no se han creado en Siigo. Créelos antes de subir los comprobantes, o Siigo los rechazará.</div>' +
        '<a class="btn btn-sm btn-primary" href="' + APP.base + '/terceros_siigo.php?empresa=' + E.empresa + '"><i class="bi bi-download me-1"></i>Ir a Terceros Siigo</a></div>');
    }

    // Pendientes
    if (r.pendientes.length) {
      $('#bloque-pendientes').removeClass('d-none');
      TablaTerceros.render($('#tabla-pendientes'), r.pendientes, {cuentas: E.cuentas, conTotales: true});
      $('#cuenta-todos').html(E.cuentas.map(function (c) {
        return '<option value="' + esc(c.codigo) + '">' + esc(c.codigo + ' · ' + c.nombre) + '</option>';
      }).join(''));
    } else {
      $('#bloque-pendientes').addClass('d-none');
    }

    $('#n-comp').text(r.comprobantes.length);
    $('#n-excl').text(r.excluidos.length);
    pintarComprobantes();
    pintarExcluidos(r);
    $('#generar').prop('disabled', !r.comprobantes.length);
  }

  function pintarComprobantes() {
    var r = estado.resultado, clase = $('#filtro-clase').val(), q = $('#filtro-texto').val().toLowerCase();
    var lista = r.comprobantes.filter(function (c) {
      return (!clase || c.clase === clase) && (!q || (c.nombre + ' ' + c.tercero + ' ' + c.descripcion).toLowerCase().indexOf(q) >= 0);
    });
    var max = 300, html = '<div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0"><thead class="table-light"><tr>' +
      '<th>Tipo</th><th>Consec.</th><th>Fecha</th><th>Tercero</th><th>Descripción</th><th class="text-end">Retención</th><th class="text-end">Débitos</th><th class="text-end">Créditos</th></tr></thead><tbody>';
    lista.slice(0, max).forEach(function (c, i) {
      var ok = Math.abs(c.debitos - c.creditos) < 0.01;
      html += '<tr class="fila-comp" data-i="' + r.comprobantes.indexOf(c) + '" role="button">' +
        '<td><span class="badge ' + (c.clase === 'venta' ? 'text-bg-primary' : 'text-bg-secondary') + '">' + c.tipo + '</span></td>' +
        '<td>' + c.consecutivo + '</td><td class="text-nowrap">' + c.fecha + '</td>' +
        '<td><div class="small fw-semibold">' + esc(c.nombre) + '</div><div class="small text-muted">' + esc(c.tercero) + '</div></td>' +
        '<td class="small">' + esc(c.descripcion) + '</td>' +
        '<td class="text-end">' + (c.retencion ? pesos(c.retencion) : '') +
          (c.ret_xml != null && Math.abs(c.ret_xml - c.retencion) > 1 ? '<div class="small text-warning-emphasis" title="Retención informada en la factura">XML: ' + pesos(c.ret_xml) + '</div>' : '') + '</td>' +
        '<td class="text-end">' + num(c.debitos) + '</td><td class="text-end ' + (ok ? '' : 'text-danger fw-bold') + '">' + num(c.creditos) + '</td></tr>';
    });
    html += '</tbody></table></div>';
    if (lista.length > max) html += '<p class="small text-muted mt-2 mb-0">Se muestran ' + max + ' de ' + lista.length + '. El archivo de Siigo incluye todos.</p>';
    if (!lista.length) html = '<p class="text-muted mb-0">No hay comprobantes con este filtro.</p>';
    $('#tabla-comp').html(html);
  }

  $('#filtro-clase, #filtro-texto').on('input change', pintarComprobantes);
  $('#tabla-comp').on('click', '.fila-comp', function () {
    var $tr = $(this), c = estado.resultado.comprobantes[$tr.data('i')];
    if ($tr.next().hasClass('detalle')) { $tr.next().remove(); return; }
    var det = '<tr class="detalle"><td></td><td colspan="7"><table class="table table-sm table-borderless small mb-1 w-auto">' +
      '<tr class="text-muted"><td>Cuenta</td><td class="text-end">Débito</td><td class="text-end">Crédito</td></tr>' +
      c.lineas.map(function (l) {
        return '<tr><td class="font-monospace">' + esc(l[0]) + '</td><td class="text-end">' + (l[1] ? num(l[1]) : '') + '</td><td class="text-end">' + (l[2] ? num(l[2]) : '') + '</td></tr>';
      }).join('') + '</table></td></tr>';
    $tr.after(det);
  });

  function pintarExcluidos(r) {
    var motivos = r.resumen.excluidos_por_motivo, claves = Object.keys(motivos);
    if (!claves.length) { $('#tabla-excl').html('<p class="text-muted mb-0">No se excluyó ningún documento.</p>'); return; }
    var html = '<div class="d-flex flex-wrap gap-2 mb-3">' + claves.map(function (m) {
      return '<span class="badge rounded-pill text-bg-light border">' + esc(m) + ': ' + motivos[m] + '</span>';
    }).join('') + '</div>';
    html += '<div class="table-responsive"><table class="table table-sm mb-0"><thead class="table-light"><tr><th>Fila</th><th>Tipo</th><th>Fecha</th><th>Documento</th><th>Emisor</th><th class="text-end">Total</th><th>Motivo</th></tr></thead><tbody>' +
      r.excluidos.slice(0, 500).map(function (e) {
        return '<tr><td>' + e.fila + '</td><td class="small">' + esc(e.tipo) + '</td><td class="text-nowrap">' + e.fecha + '</td><td>' + esc(e.documento) +
          '</td><td class="small">' + esc(e.emisor) + '</td><td class="text-end">' + pesos(e.total) + '</td><td class="small">' + esc(e.motivo) + '</td></tr>';
      }).join('') + '</tbody></table></div>';
    if (r.excluidos.length > 500) html += '<p class="small text-muted mt-2 mb-0">Se muestran 500 de ' + r.excluidos.length + '.</p>';
    $('#tabla-excl').html(html);
  }

  // ---- Pendientes ----
  $('#aplicar-todos').on('click', function () { TablaTerceros.aplicarATodos($('#tabla-pendientes'), $('#cuenta-todos').val()); });
  $('#guardar-pendientes').on('click', function () {
    var filas = TablaTerceros.recoger($('#tabla-pendientes'), false).filter(function (t) { return t.cuenta; });
    if (!filas.length) { alert('Asigne una cuenta al menos a un proveedor.'); return; }
    var btn = $(this).prop('disabled', true);
    TablaTerceros.guardar(E.empresa, filas).done(function () {
      btn.prop('disabled', false);
      procesar();
    }).fail(function (x) { btn.prop('disabled', false); alert((x.responseJSON && x.responseJSON.error) || 'No se pudo guardar.'); });
  });

  // ---- Generar archivo ----
  $('#generar').on('click', function () {
    var r = estado.resultado;
    if (r.pendientes.length && !confirm(r.pendientes.length + ' proveedores siguen sin configurar y sus compras quedarán por fuera. ' +
      'Podrá incluirlas después volviendo a procesar el mismo archivo. ¿Generar de todos modos?')) return;
    if (r.advertencias.length && !confirm('Hay advertencias por revisar. ¿Generar de todos modos?')) return;
    var btn = $(this).prop('disabled', true);
    cargando('Generando archivo…');
    llamar(true).done(function (res) {
      cargando(false);
      var base = 'Siigo_' + E.nombre.replace(/[^A-Za-z0-9]+/g, '_').slice(0, 30) + '_lote' + res.lote_id;
      SiigoExcel.descargar(res.columnas, res.filas, base, E.max_filas).then(function (partes) {
        var detalle = partes.length > 1
          ? '<p>Como Siigo recibe máximo ' + E.max_filas + ' filas por archivo, se descargó <strong>' + base + '.zip</strong> con ' + partes.length +
            ' archivos. Súbalos a Siigo uno por uno, en orden:</p><ul class="small">' + partes.map(function (p) {
              return '<li>' + p.nombre + ': ' + p.comprobantes + ' comprobantes, ' + p.filas + ' filas</li>'; }).join('') +
            '</ul><p class="small text-muted">Ningún comprobante queda partido entre dos archivos.</p>'
          : '<p>El archivo se descargó en su equipo.</p>';
        $('#modal-ok-cuerpo').html('<p>Se generó el <strong>lote #' + res.lote_id + '</strong> con ' + res.resumen.comprobantes +
          ' comprobantes (' + res.resumen.filas + ' filas).</p>' + detalle +
          '<p class="small text-muted mb-0">En Siigo Nube súbalo en la opción de importación de comprobantes contables. ' +
          'Los documentos de este lote no se volverán a incluir si procesa otra vez el mismo reporte. Si Siigo rechaza un archivo, puede liberar los comprobantes rechazados desde el historial, corregir y volver a generar.</p>');
        new bootstrap.Modal('#modal-ok').show();
      });
      estado.resultado = res;
      procesar();
      btn.prop('disabled', false);
    }).fail(function (x) {
      btn.prop('disabled', false);
      error((x.responseJSON && x.responseJSON.error) || 'Error del servidor.');
    });
  });

})(jQuery);
