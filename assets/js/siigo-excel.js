/*
 * Genera el Excel de importación de Siigo. Si hay más filas que el máximo permitido por archivo
 * (Siigo acepta hasta 500), reparte en varios archivos sin partir ningún comprobante
 * y los entrega juntos en un ZIP.
 */
(function (raiz) {
  'use strict';

  function partir(filas, max) {
    max = Math.max(1, parseInt(max, 10) || 500);
    // Agrupa por comprobante (tipo + consecutivo), en el orden en que vienen
    var grupos = [], clave = null;
    filas.forEach(function (f) {
      var k = f[0] + '-' + f[1];
      if (k !== clave) { grupos.push([]); clave = k; }
      grupos[grupos.length - 1].push(f);
    });
    var partes = [[]];
    grupos.forEach(function (g) {
      var actual = partes[partes.length - 1];
      if (actual.length && actual.length + g.length > max) { actual = []; partes.push(actual); }
      Array.prototype.push.apply(actual, g);
    });
    return partes.filter(function (p) { return p.length; });
  }

  function libro(columnas, filas, hoja) {
    var ws = XLSX.utils.aoa_to_sheet([columnas].concat(filas));
    ws['!cols'] = columnas.map(function (c, i) { return {wch: (i === 19 || i === 23) ? 40 : 14}; });
    var wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, hoja || 'Datos');
    return wb;
  }

  function descargarBlob(blob, nombre) {
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = nombre;
    document.body.appendChild(a);
    a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
  }

  /**
   * Descarga el archivo (o el ZIP con las partes). Devuelve una promesa con la lista de partes:
   * [{nombre, filas, comprobantes}]
   */
  function descargar(columnas, filas, base, max, hoja) {
    var partes = partir(filas, max);
    var info = partes.map(function (p, i) {
      var comps = {};
      p.forEach(function (f) { comps[f[0] + '-' + f[1]] = 1; });
      return {nombre: partes.length > 1 ? base + '_parte' + String(i + 1).padStart(String(partes.length).length, '0') + '_de_' + partes.length + '.xlsx' : base + '.xlsx',
        filas: p.length, comprobantes: Object.keys(comps).length, datos: p};
    });
    if (info.length === 1) {
      XLSX.writeFile(libro(columnas, info[0].datos, hoja), info[0].nombre);
      return Promise.resolve(info);
    }
    var zip = new JSZip();
    info.forEach(function (p) {
      zip.file(p.nombre, XLSX.write(libro(columnas, p.datos, hoja), {bookType: 'xlsx', type: 'array'}));
    });
    return zip.generateAsync({type: 'blob'}).then(function (blob) {
      descargarBlob(blob, base + '.zip');
      return info;
    });
  }

  raiz.SiigoExcel = {partir: partir, descargar: descargar};
})(typeof window !== "undefined" ? window : this);
