/*
 * Lector del reporte de documentos de la DIAN.
 * Recibe las filas de la hoja (matriz) y devuelve una lista de documentos normalizados.
 * Funciona con el formato original del portal y con variaciones (columnas en otro orden,
 * varios bloques con encabezado en la misma hoja, columnas faltantes).
 * Se usa en el navegador (window.LectorDian) y en Node (module.exports) para pruebas.
 */
(function (raiz) {
  'use strict';

  function normalizar(txt) {
    return String(txt == null ? '' : txt)
      .toLowerCase()
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .replace(/[^a-z0-9]/g, '');
  }

  // Nombre normalizado del encabezado -> campo interno
  var ALIAS = {
    tipodedocumento: 'tipo', tipodocumento: 'tipo',
    cufecude: 'cufe', cufe: 'cufe', cude: 'cufe',
    folio: 'folio', numero: 'folio',
    prefijo: 'prefijo',
    divisa: 'divisa',
    formadepago: 'forma_pago', formapago: 'forma_pago',
    mediodepago: 'medio_pago', mediopago: 'medio_pago',
    fechaemision: 'fecha', fechadeemision: 'fecha',
    fecharecepcion: 'fecha_recepcion',
    nitemisor: 'nit_emisor', nombreemisor: 'nombre_emisor',
    nitreceptor: 'nit_receptor', nombrereceptor: 'nombre_receptor',
    iva: 'iva',
    subtotal: 'subtotal',
    nogravado: 'no_gravado', nogravada: 'no_gravado',
    total: 'total',
    estado: 'estado', grupo: 'grupo'
  };

  // Impuestos distintos al IVA que pueden venir en el reporte (se suman como "otros impuestos")
  var OTROS_IMPUESTOS = ['ic', 'icl', 'ibua', 'icui', 'inc', 'incbolsas', 'inpp', 'icdatos',
    'incarbono', 'incombustibles', 'timbre', 'ica', 'impuestoalconsumo'];
  // Retenciones informadas en la factura (solo informativas)
  var RETENCIONES_INFO = ['reteiva', 'reterenta', 'reteica'];

  function numero(v) {
    if (v == null || v === '') return 0;
    if (typeof v === 'number') return isFinite(v) ? v : 0;
    var s = String(v).trim().replace(/\s|\$/g, '');
    if (s.indexOf(',') >= 0 && s.indexOf('.') >= 0) {
      // 1.234.567,89 -> 1234567.89
      if (s.lastIndexOf(',') > s.lastIndexOf('.')) s = s.replace(/\./g, '').replace(',', '.');
      else s = s.replace(/,/g, '');
    } else if (s.indexOf(',') >= 0) {
      s = s.replace(',', '.');
    }
    var n = parseFloat(s);
    return isNaN(n) ? 0 : n;
  }

  function pad(n) { return (n < 10 ? '0' : '') + n; }

  // Devuelve AAAA-MM-DD o '' si no se reconoce
  function fecha(v) {
    if (v == null || v === '') return '';
    if (typeof v === 'number') {
      // Serial de Excel
      var ms = Math.round((v - 25569) * 86400 * 1000);
      var d = new Date(ms);
      return d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate());
    }
    if (v instanceof Date) {
      return v.getFullYear() + '-' + pad(v.getMonth() + 1) + '-' + pad(v.getDate());
    }
    var s = String(v).trim();
    var m = s.match(/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})/);
    if (m) return m[1] + '-' + pad(+m[2]) + '-' + pad(+m[3]);
    m = s.match(/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})/);
    if (m) return m[3] + '-' + pad(+m[2]) + '-' + pad(+m[1]);
    return '';
  }

  function nit(v) {
    if (v == null) return '';
    var s = String(v).trim();
    if (/^\d+\.0+$/.test(s)) s = s.replace(/\.0+$/, '');
    s = s.split('-')[0];            // quita dígito de verificación si viene "900123456-7"
    return s.replace(/[^0-9A-Za-z]/g, '');
  }

  function texto(v) { return v == null ? '' : String(v).trim(); }

  function redondear(n) { return Math.round(n * 100) / 100; }

  /**
   * filas: matriz (array de arrays) con el contenido de la hoja.
   * Devuelve { documentos: [...], bloques: n, avisos: [...] }
   */
  function leer(filas) {
    var docs = [], avisos = [], mapa = null, bloques = 0, otrosIdx = [], retIdx = [];
    for (var i = 0; i < filas.length; i++) {
      var fila = filas[i] || [];
      var normas = fila.map(normalizar);
      if (normas.indexOf('tipodedocumento') >= 0 || normas.indexOf('tipodocumento') >= 0) {
        // Nueva fila de encabezados: empieza un bloque
        mapa = {}; otrosIdx = []; retIdx = []; bloques++;
        normas.forEach(function (n, idx) {
          if (!n) return;
          if (ALIAS[n] && mapa[ALIAS[n]] === undefined) mapa[ALIAS[n]] = idx;
          else if (OTROS_IMPUESTOS.indexOf(n) >= 0) otrosIdx.push(idx);
          else if (RETENCIONES_INFO.indexOf(n) >= 0) retIdx.push(idx);
        });
        ['tipo', 'fecha', 'nit_emisor', 'nit_receptor', 'total'].forEach(function (c) {
          if (mapa[c] === undefined) avisos.push('El bloque ' + bloques + ' no tiene la columna "' + c + '".');
        });
        continue;
      }
      if (!mapa) continue;
      var tipo = texto(fila[mapa.tipo]);
      if (!tipo) continue;
      var g = function (campo) { return mapa[campo] === undefined ? undefined : fila[mapa[campo]]; };
      var otros = 0;
      otrosIdx.forEach(function (idx) { otros += numero(fila[idx]); });
      var retInfo = 0;
      retIdx.forEach(function (idx) { retInfo += numero(fila[idx]); });
      var iva = numero(g('iva')), total = numero(g('total'));
      var doc = {
        fila: i + 1,
        tipo: tipo,
        cufe: texto(g('cufe')),
        folio: texto(g('folio')).replace(/\.0+$/, ''),
        prefijo: texto(g('prefijo')),
        divisa: texto(g('divisa')) || 'COP',
        forma_pago: texto(g('forma_pago')).replace(/\.0+$/, ''),
        medio_pago: texto(g('medio_pago')),
        fecha: fecha(g('fecha')),
        nit_emisor: nit(g('nit_emisor')),
        nombre_emisor: texto(g('nombre_emisor')),
        nit_receptor: nit(g('nit_receptor')),
        nombre_receptor: texto(g('nombre_receptor')),
        iva: redondear(iva),
        otros_impuestos: redondear(otros),
        subtotal: redondear(numero(g('subtotal'))),
        no_gravado: redondear(numero(g('no_gravado'))),
        total: redondear(total),
        retenciones_informadas: redondear(retInfo),
        estado: texto(g('estado'))
      };
      if (!doc.fecha) avisos.push('Fila ' + doc.fila + ': fecha no reconocida.');
      docs.push(doc);
    }
    if (!bloques) avisos.push('No se encontró la fila de encabezados ("Tipo de documento"). ¿Es el reporte de la DIAN?');
    return { documentos: docs, bloques: bloques, avisos: avisos };
  }

  var api = { leer: leer, normalizar: normalizar, numero: numero, fecha: fecha, nit: nit };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  else raiz.LectorDian = api;
})(this);
