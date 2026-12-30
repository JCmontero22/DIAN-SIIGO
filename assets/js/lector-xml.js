/*
 * Lector de facturas electrónicas (XML UBL 2.1 de la DIAN).
 * Acepta el "contenedor" AttachedDocument (lo que envían los proveedores en el ZIP, con el XML y el PDF)
 * o el Invoice / CreditNote / DebitNote directo.
 * Devuelve un documento con los mismos campos que lector-dian.js, más datos exactos:
 * vencimiento, IVA por tarifa y retenciones informadas en la factura.
 * En el navegador usa DOMParser; en Node se le pasa un parser (pruebas).
 */
(function (raiz) {
  'use strict';

  function hijos(el, nombre) {
    var out = [];
    if (!el) return out;
    for (var n = el.firstChild; n; n = n.nextSibling) {
      if (n.nodeType === 1 && (n.localName || n.nodeName.split(':').pop()) === nombre) out.push(n);
    }
    return out;
  }
  function hijo(el, nombre) { return hijos(el, nombre)[0] || null; }
  function ruta(el, camino) {
    var partes = camino.split('/');
    for (var i = 0; i < partes.length && el; i++) el = hijo(el, partes[i]);
    return el;
  }
  function txt(el) { return el ? String(el.textContent || '').trim() : ''; }
  function num(el) { var n = parseFloat(txt(el)); return isNaN(n) ? 0 : n; }
  function profundo(el, nombre) {
    if (!el) return null;
    var lista = el.getElementsByTagName ? el.getElementsByTagName('*') : [];
    for (var i = 0; i < lista.length; i++) {
      if ((lista[i].localName || lista[i].nodeName.split(':').pop()) === nombre) return lista[i];
    }
    return null;
  }
  function r2(n) { return Math.round(n * 100) / 100; }

  function parsear(texto, parser) {
    texto = String(texto).replace(/^\uFEFF/, '');
    if (parser) return parser(texto);
    return new DOMParser().parseFromString(texto, 'application/xml');
  }

  /** Devuelve el documento o lanza un error con el motivo. */
  function leer(texto, parser, nombreArchivo) {
    var doc = parsear(texto, parser);
    var raizEl = doc.documentElement;
    if (!raizEl || raizEl.nodeName === 'parsererror') throw new Error('XML mal formado');
    var nombreRaiz = raizEl.localName || raizEl.nodeName.split(':').pop();
    var estado = '';

    if (nombreRaiz === 'AttachedDocument') {
      var desc = ruta(raizEl, 'Attachment/ExternalReference/Description');
      if (!desc) throw new Error('El contenedor no trae la factura adjunta');
      var resp = profundo(ruta(raizEl, 'ParentDocumentLineReference'), 'ResponseCode');
      var val = txt(profundo(ruta(raizEl, 'ParentDocumentLineReference'), 'ValidationResultCode'));
      estado = (txt(resp) === '02' || val === '02' || val === '002') ? 'Validado DIAN' : (txt(resp) === '04' ? 'Rechazado' : '');
      raizEl = parsear(txt(desc), parser).documentElement;
      nombreRaiz = raizEl.localName || raizEl.nodeName.split(':').pop();
    }
    if (['Invoice', 'CreditNote', 'DebitNote'].indexOf(nombreRaiz) < 0) {
      throw new Error('No es una factura ni una nota (' + nombreRaiz + ')');
    }

    // Tipo de documento con los mismos nombres del reporte de la DIAN
    var tipo;
    var perfil = txt(hijo(raizEl, 'ProfileID')).toLowerCase();
    var codTipo = txt(hijo(raizEl, 'InvoiceTypeCode'));
    if (nombreRaiz === 'CreditNote') tipo = perfil.indexOf('soporte') >= 0 ? 'Nota de ajuste del documento soporte' : 'Nota de crédito electrónica';
    else if (nombreRaiz === 'DebitNote') tipo = 'Nota de débito electrónica';
    else if (perfil.indexOf('soporte') >= 0 || codTipo === '05') tipo = 'Documento soporte con no obligados';
    else if (codTipo === '03' || codTipo === '04') tipo = 'Factura electrónica de contingencia';
    else if (codTipo === '02') tipo = 'Factura electrónica de exportación';
    else tipo = 'Factura electrónica';

    var id = txt(hijo(raizEl, 'ID'));
    var prefijo = txt(profundo(raizEl, 'Prefix'));
    if (!prefijo || id.indexOf(prefijo) !== 0) {
      var m = id.match(/^([A-Za-z]*\D*?)(\d+)$/);
      prefijo = m ? m[1].replace(/[^A-Za-z0-9]/g, '') : '';
    }
    var folio = id.indexOf(prefijo) === 0 ? id.slice(prefijo.length) : id;
    folio = folio.replace(/^[^0-9]+/, '');

    var prov = ruta(raizEl, 'AccountingSupplierParty/Party/PartyTaxScheme');
    var cli = ruta(raizEl, 'AccountingCustomerParty/Party/PartyTaxScheme');
    var cliId = cli ? hijo(cli, 'CompanyID') : ruta(raizEl, 'AccountingCustomerParty/Party/PartyIdentification/ID');

    // Impuestos: IVA por tarifa y otros impuestos (INC, bolsas, ultraprocesados...)
    var iva = 0, otros = 0, ivaDetalle = [], otrosDetalle = [];
    hijos(raizEl, 'TaxTotal').forEach(function (tt) {
      hijos(tt, 'TaxSubtotal').forEach(function (st) {
        var cat = hijo(st, 'TaxCategory');
        var esquema = txt(ruta(cat, 'TaxScheme/ID'));
        var item = {codigo: esquema, nombre: txt(ruta(cat, 'TaxScheme/Name')), tarifa: num(hijo(cat, 'Percent')),
          base: num(hijo(st, 'TaxableAmount')), valor: num(hijo(st, 'TaxAmount'))};
        if (esquema === '01') { iva += item.valor; ivaDetalle.push(item); }
        else { otros += item.valor; otrosDetalle.push(item); }
      });
    });
    // Retenciones informadas en la factura (06 renta, 05 IVA, 07 ICA)
    var retenciones = [];
    hijos(raizEl, 'WithholdingTaxTotal').forEach(function (wt) {
      hijos(wt, 'TaxSubtotal').forEach(function (st) {
        var cat = hijo(st, 'TaxCategory');
        retenciones.push({codigo: txt(ruta(cat, 'TaxScheme/ID')), nombre: txt(ruta(cat, 'TaxScheme/Name')),
          tarifa: num(hijo(cat, 'Percent')), base: num(hijo(st, 'TaxableAmount')), valor: r2(num(hijo(st, 'TaxAmount')))});
      });
    });

    var totales = hijo(raizEl, 'LegalMonetaryTotal') || hijo(raizEl, 'RequestedMonetaryTotal');
    var total = num(hijo(totales, 'PayableAmount')) + num(hijo(totales, 'PrepaidAmount'));
    var gravado = ivaDetalle.reduce(function (s, x) { return s + x.base; }, 0);
    var pago = hijo(raizEl, 'PaymentMeans');

    return {
      fila: nombreArchivo || id,
      origen: 'xml',
      tipo: tipo,
      cufe: txt(hijo(raizEl, 'UUID')),
      folio: folio,
      prefijo: prefijo,
      forma_pago: txt(hijo(pago, 'ID')),
      vencimiento: txt(hijo(pago, 'PaymentDueDate')),
      fecha: txt(hijo(raizEl, 'IssueDate')),
      nit_emisor: txt(hijo(prov, 'CompanyID')).replace(/[^0-9A-Za-z]/g, ''),
      nombre_emisor: txt(hijo(prov, 'RegistrationName')),
      nit_receptor: txt(cliId).replace(/[^0-9A-Za-z]/g, ''),
      nombre_receptor: txt(hijo(cli, 'RegistrationName')),
      iva: r2(iva),
      iva_detalle: ivaDetalle,
      otros_impuestos: r2(otros),
      otros_detalle: otrosDetalle,
      subtotal: r2(gravado),
      no_gravado: r2(total - iva - otros - gravado),
      total: r2(total),
      retenciones_xml: retenciones,
      estado: estado,
      referencia: txt(ruta(raizEl, 'BillingReference/InvoiceDocumentReference/ID'))
    };
  }

  var api = {leer: leer};
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  else raiz.LectorXml = api;
})(this);
