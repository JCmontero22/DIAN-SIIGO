<?php
/**
 * Motor contable: convierte los documentos del reporte de la DIAN en comprobantes
 * contables con el formato de importación de Siigo Nube.
 */

const SIIGO_COLUMNAS = [
    'Tipo de comprobante', 'Consecutivo comprobante', 'Fecha de elaboración ', 'Sigla moneda', 'Tasa de cambio',
    'Código cuenta contable', 'Identificación tercero', 'Sucursal', 'Código producto', 'Código de bodega', 'Acción',
    'Cantidad producto', 'Prefijo', 'Consecutivo', 'No. cuota', 'Fecha vencimiento', 'Código impuesto',
    'Código grupo activo fijo', 'Código activo fijo', 'Descripción', 'Código centro/subcentro de costos', 'Débito',
    'Crédito', 'Observaciones', 'Base gravable libro compras/ventas  ', 'Base exenta libro compras/ventas', 'Mes de cierre',
];

function motor_categoria(string $tipo): string
{
    $t = mb_strtolower($tipo);
    if (str_contains($t, 'nota') && (str_contains($t, 'crédito') || str_contains($t, 'credito') || str_contains($t, 'ajuste'))) {
        return 'nc';
    }
    if (str_contains($t, 'nota') && (str_contains($t, 'débito') || str_contains($t, 'debito'))) {
        return 'nd';
    }
    if (str_contains($t, 'soporte')) {
        return 'soporte';
    }
    if (str_contains($t, 'equivalente')) {
        return 'equivalente';
    }
    if (str_contains($t, 'factura')) {
        return 'factura';
    }
    return 'otro';
}

function motor_doc_key(array $d): string
{
    if (!empty($d['cufe'])) {
        return 'C:' . substr($d['cufe'], 0, 150);
    }
    if ($d['folio'] !== '') {
        return 'F:' . $d['nit_emisor'] . '|' . $d['prefijo'] . '|' . $d['folio'] . '|' . motor_categoria($d['tipo']);
    }
    return 'X:' . $d['nit_emisor'] . '|' . $d['nit_receptor'] . '|' . $d['fecha'] . '|' . $d['total'] . '|' . $d['tipo'];
}

function motor_empieza(string $cuenta, string $lista): bool
{
    foreach (explode(',', $lista) as $p) {
        $p = trim($p);
        if ($p !== '' && str_starts_with($cuenta, $p)) {
            return true;
        }
    }
    return false;
}

function motor_fecha_siigo(string $iso): string
{
    if (!$iso) {
        return '';
    }
    [$a, $m, $d] = explode('-', $iso);
    return "$d/$m/$a";
}

function r2($n): float
{
    return round((float)$n, 2);
}

/**
 * @param int    $empresaId
 * @param array  $docs     Documentos normalizados por lector-dian.js
 * @param bool   $guardar  true = registra el lote (asigna consecutivos definitivos)
 */
function motor_procesar(int $empresaId, array $docs, bool $guardar = false, string $archivo = '', string $usuario = ''): array
{
    $pdo = db();
    $empresa = empresa_obtener($empresaId);
    if (!$empresa) {
        throw new RuntimeException('Empresa no encontrada');
    }
    $cfg = empresa_config($empresaId);
    $nitEmpresa = preg_replace('/[^0-9A-Za-z]/', '', explode('-', $empresa['nit'])[0]);

    // Terceros configurados
    $terceros = [];
    $st = $pdo->prepare('SELECT * FROM terceros WHERE empresa_id = ?');
    $st->execute([$empresaId]);
    foreach ($st->fetchAll() as $t) {
        $terceros[$t['nit']] = $t;
    }

    // Documentos ya subidos en lotes anteriores
    $yaSubidos = [];
    $st = $pdo->prepare('SELECT doc_key, lote_id FROM lote_docs WHERE empresa_id = ?');
    $st->execute([$empresaId]);
    foreach ($st->fetchAll() as $r) {
        $yaSubidos[$r['doc_key']] = $r['lote_id'];
    }

    $reglas = $pdo->query('SELECT * FROM retencion_reglas ORDER BY desde')->fetchAll();
    $uvt = [];
    foreach ($pdo->query('SELECT anio, valor FROM uvt')->fetchAll() as $u) {
        $uvt[(int)$u['anio']] = (float)$u['valor'];
    }
    $catalogo = array_column(empresa_cuentas($empresaId), 'nombre', 'codigo');

    $excluidos = [];
    $pendientes = [];
    $advertencias = [];
    $comprobantes = [];
    $grupos = [];
    $vistos = [];
    $ocurrencias = [];

    $excluir = function (array $d, string $motivo) use (&$excluidos) {
        $excluidos[] = [
            'fila' => $d['fila'] ?? '', 'tipo' => $d['tipo'], 'fecha' => $d['fecha'],
            'documento' => trim(($d['prefijo'] ?? '') . '-' . ($d['folio'] ?? ''), '-'),
            'emisor' => $d['nombre_emisor'], 'receptor' => $d['nombre_receptor'], 'total' => $d['total'], 'motivo' => $motivo,
        ];
    };

    $cuentaContra = function (string $forma, string $clase) use ($cfg) {
        $forma = $forma !== '' ? $forma : $cfg['forma_pago_defecto'];
        $credito = $forma === '2';
        if ($clase === 'venta') {
            return $credito ? $cfg['cuenta_ventas_credito'] : $cfg['cuenta_ventas_contado'];
        }
        return $credito ? $cfg['cuenta_compras_credito'] : $cfg['cuenta_compras_contado'];
    };

    $buscarRegla = function (string $concepto, string $fecha) use ($reglas) {
        foreach ($reglas as $r) {
            if ($r['concepto'] === $concepto && $fecha >= $r['desde'] && ($r['hasta'] === null || $r['hasta'] === '' || $fecha <= $r['hasta'])) {
                return $r;
            }
        }
        return null;
    };

    // Línea de asiento
    $linea = function (string $cuenta, float $valor, bool $debito, string $tercero, string $desc, array $extra = []) {
        $valor = r2($valor);
        if ($valor < 0) { // un valor negativo se pasa al lado contrario
            $valor = -$valor;
            $debito = !$debito;
        }
        return array_merge([
            'cuenta' => $cuenta, 'debito' => $debito ? $valor : 0.0, 'credito' => $debito ? 0.0 : $valor,
            'tercero' => $tercero, 'descripcion' => $desc, 'prefijo' => '', 'doc_consecutivo' => '', 'cuota' => '',
            'vencimiento' => '', 'cod_impuesto' => '', 'base' => '', 'centro' => '', 'observaciones' => '',
        ], $extra);
    };

    $datosVencimiento = function (string $cuenta, array $d, ?string $prefijo = null, ?string $numero = null) use ($cfg) {
        if (!motor_empieza($cuenta, $cfg['prefijos_vencimiento'])) {
            return [];
        }
        $pref = substr(preg_replace('/[^A-Za-z0-9.\-]/', '', $prefijo ?? $d['prefijo']), 0, 6);
        $num = preg_replace('/\D/', '', $numero ?? $d['folio']);
        $venc = date('Y-m-d', strtotime($d['fecha'] . ' +' . (int)$cfg['dias_credito'] . ' days'));
        return ['prefijo' => $pref, 'doc_consecutivo' => $num, 'cuota' => '1', 'vencimiento' => $venc];
    };

    foreach ($docs as $d) {
        $d += ['cufe' => '', 'folio' => '', 'prefijo' => '', 'forma_pago' => '', 'estado' => '', 'otros_impuestos' => 0,
               'nombre_emisor' => '', 'nombre_receptor' => '', 'iva' => 0, 'total' => 0, 'subtotal' => 0, 'no_gravado' => 0];
        $cat = motor_categoria($d['tipo']);
        if (stripos($d['estado'], 'rechaz') !== false) {
            $excluir($d, 'Documento rechazado');
            continue;
        }
        if ($d['nit_emisor'] === $nitEmpresa) {
            $clase = 'venta';
        } elseif ($d['nit_receptor'] === $nitEmpresa) {
            $clase = 'compra';
        } else {
            $excluir($d, 'No es de esta empresa (NIT distinto)');
            continue;
        }
        if ($clase === 'venta' && $cfg['incluir_ventas'] !== '1') { $excluir($d, 'Ventas desactivadas en la configuración'); continue; }
        if ($clase === 'compra' && $cfg['incluir_compras'] !== '1') { $excluir($d, 'Compras desactivadas en la configuración'); continue; }
        if (in_array($cat, ['nc', 'nd'], true) && $cfg['incluir_notas'] !== '1') { $excluir($d, 'Nota crédito/débito (se registra a mano)'); continue; }
        if ($cat === 'soporte' && $cfg['incluir_soporte'] !== '1') { $excluir($d, 'Documento soporte desactivado'); continue; }
        if ($cat === 'equivalente' && $cfg['incluir_equivalentes'] !== '1') { $excluir($d, 'Documento equivalente desactivado'); continue; }
        if ($cat === 'otro') { $excluir($d, 'Tipo de documento no reconocido'); continue; }
        if (!$d['fecha']) { $excluir($d, 'Sin fecha'); continue; }
        if (abs((float)$d['total']) < 0.005) { $excluir($d, 'Documento en valor cero'); continue; }

        $key = motor_doc_key($d);
        if ($key[0] === 'X') {
            // Sin CUFE ni número: documentos iguales (mismo día y valor) pueden ser facturas distintas.
            // Se numeran por orden de aparición para no confundirlas y para detectar el mismo archivo subido otra vez.
            $ocurrencias[$key] = ($ocurrencias[$key] ?? 0) + 1;
            $key .= '#' . $ocurrencias[$key];
        }
        if (isset($yaSubidos[$key])) { $excluir($d, 'Ya se generó en el lote #' . $yaSubidos[$key]); continue; }
        if (isset($vistos[$key])) { $excluir($d, 'Repetido dentro del archivo'); continue; }
        $vistos[$key] = true;

        $signo = $cat === 'nc' ? -1 : 1;
        $iva = r2($d['iva']);
        $otros = r2($d['otros_impuestos']);
        $total = r2($d['total']);
        $docTxt = trim($d['prefijo'] . '-' . $d['folio'], '-');
        $abrev = ['factura' => 'FV', 'nc' => 'NC', 'nd' => 'ND', 'soporte' => 'DS', 'equivalente' => 'DE'][$cat];

        if ($clase === 'venta') {
            $ingreso = r2($total - $iva - $otros);
            $cf = $d['nit_receptor'] === $cfg['nit_consumidor_final'] && $cfg['agrupar_cf'] !== 'no' && $cat !== 'nc';
            if ($otros != 0 && $cfg['cuenta_imp_consumo_ventas'] === '') {
                $excluir($d, 'Tiene impuesto al consumo y falta la cuenta en la configuración');
                continue;
            }
            $contra = $cuentaContra($d['forma_pago'], 'venta');
            if ($cf) {
                $periodo = $cfg['agrupar_cf'] === 'dia' ? $d['fecha'] : substr($d['fecha'], 0, 7);
                $g = &$grupos[$periodo];
                if (!$g) {
                    $g = ['fecha' => $d['fecha'], 'ingreso' => 0, 'iva' => 0, 'otros' => 0, 'contra' => [], 'docs' => [], 'base_iva' => 0, 'base_exenta' => 0];
                }
                $g['fecha'] = max($g['fecha'], $d['fecha']);
                $g['ingreso'] += $ingreso;
                $g['iva'] += $iva;
                $g['otros'] += $otros;
                $g['contra'][$contra] = ($g['contra'][$contra] ?? 0) + $total;
                $g['docs'][] = $key;
                $g['base_iva'] += $iva > 0 ? $d['subtotal'] : 0;
                $g['base_exenta'] += $iva > 0 ? $d['no_gravado'] : $ingreso;
                unset($g);
                continue;
            }
            $desc = "Venta $abrev $docTxt";
            $ter = $d['nit_receptor'];
            $lin = [];
            $lin[] = $linea($cfg['cuenta_ingresos'], $signo * $ingreso, false, $ter, $desc);
            if ($iva != 0) {
                $ex = $cfg['cod_imp_iva_generado'] ? ['cod_impuesto' => $cfg['cod_imp_iva_generado'], 'base' => r2($d['subtotal'])] : [];
                $lin[] = $linea($cfg['cuenta_iva_generado'], $signo * $iva, false, $ter, $desc, $ex);
            }
            if ($otros != 0) {
                $lin[] = $linea($cfg['cuenta_imp_consumo_ventas'], $signo * $otros, false, $ter, $desc);
            }
            $lin[] = $linea($contra, $signo * $total, true, $ter, $desc, $datosVencimiento($contra, $d));
            $comprobantes[] = ['clase' => 'venta', 'tipo' => (int)$cfg['tipo_ventas'], 'fecha' => $d['fecha'],
                'tercero' => $ter, 'nombre' => $d['nombre_receptor'], 'descripcion' => $desc, 'docs' => [$key],
                'cufe' => $d['cufe'], 'lineas' => $lin];
            continue;
        }

        // ---- Compras ----
        $nit = $d['nit_emisor'];
        $t = $terceros[$nit] ?? null;
        if (!$t || $t['estado'] !== 'listo' || !$t['cuenta']) {
            if (!isset($pendientes[$nit])) {
                $pendientes[$nit] = ['nit' => $nit, 'nombre' => $d['nombre_emisor'], 'documentos' => 0, 'total' => 0,
                    'cuenta' => $t['cuenta'] ?? $cfg['cuenta_gasto_defecto'], 'regimen' => $t['regimen'] ?? 'ordinario',
                    'declarante' => $t['declarante'] ?? 1, 'concepto_ret' => $t['concepto_ret'] ?? '',
                    'centro_costo' => $t['centro_costo'] ?? ''];
            }
            $pendientes[$nit]['documentos']++;
            $pendientes[$nit]['total'] += $total;
            $excluir($d, 'Proveedor pendiente de configurar');
            continue;
        }
        $cuentaGasto = $t['cuenta'];
        $responsable = $cfg['responsable_iva'] === '1';
        $costo = $responsable ? r2($total - $iva) : $total;
        $baseRet = r2($total - $iva - $otros);
        $ret = 0.0;
        $cuentaRet = '';
        $codRet = '';
        if ($cfg['aplica_retenciones'] === '1' && $t['regimen'] === 'ordinario' && $t['concepto_ret'] !== 'ninguno' && $cat !== 'nc') {
            $regla = $buscarRegla($t['concepto_ret'], $d['fecha']);
            $anio = (int)substr($d['fecha'], 0, 4);
            if (!$regla || !isset($uvt[$anio])) {
                $advertencias['sinregla' . $t['concepto_ret'] . $anio] = "No hay regla de retención o UVT para {$t['concepto_ret']} en $anio. Revise Parámetros.";
            } else {
                $tope = (float)$regla['base_uvt'] * $uvt[$anio];
                if ($baseRet >= $tope) {
                    $tarifa = (int)$t['declarante'] === 1 ? (float)$regla['tarifa_declarante'] : (float)$regla['tarifa_no_declarante'];
                    $ret = round($baseRet * $tarifa / 100);
                    $cuentaRet = $cfg['cuenta_ret_' . $t['concepto_ret']] ?? '';
                    $codRet = $cfg['cod_imp_ret_' . $t['concepto_ret']] ?? '';
                    if ($cuentaRet === '') {
                        $advertencias['sincta' . $t['concepto_ret']] = "Falta la cuenta de retención por {$t['concepto_ret']} en la configuración.";
                        $ret = 0.0;
                    }
                }
            }
        }
        $desc = "Compra $abrev $docTxt";
        $centro = $t['centro_costo'] ?: $cfg['centro_costo'];
        $extraCentro = $centro !== '' ? ['centro' => $centro] : [];
        $lin = [];
        $lin[] = $linea($cuentaGasto, $signo * $costo, true, $nit, $desc, motor_empieza($cuentaGasto, '4,5,6,7') ? $extraCentro : []);
        if ($responsable && $iva != 0) {
            $ex = $cfg['cod_imp_iva_descontable'] ? ['cod_impuesto' => $cfg['cod_imp_iva_descontable'], 'base' => r2($d['subtotal'] ?: $iva / 0.19)] : [];
            $lin[] = $linea($cfg['cuenta_iva_descontable'], $signo * $iva, true, $nit, $desc, $ex);
        }
        if ($ret > 0) {
            $ex = $codRet ? ['cod_impuesto' => $codRet, 'base' => $baseRet] : ['base' => $baseRet];
            $lin[] = $linea($cuentaRet, $ret, false, $nit, "Retención {$t['concepto_ret']} $docTxt", $ex);
        }
        $contra = $cuentaContra($d['forma_pago'], 'compra');
        $sumDeb = 0;
        $sumCred = 0;
        foreach ($lin as $l) {
            $sumDeb += $l['debito'];
            $sumCred += $l['credito'];
        }
        $lin[] = $linea($contra, r2($sumDeb - $sumCred), false, $nit, $desc, $datosVencimiento($contra, $d));
        $tipo = motor_empieza($cuentaGasto, $cfg['prefijos_costo']) ? (int)$cfg['tipo_costos'] : (int)$cfg['tipo_gastos'];
        $comprobantes[] = ['clase' => 'compra', 'tipo' => $tipo, 'fecha' => $d['fecha'], 'tercero' => $nit,
            'nombre' => $d['nombre_emisor'], 'descripcion' => $desc, 'docs' => [$key], 'cufe' => $d['cufe'],
            'retencion' => $ret, 'lineas' => $lin];
    }

    // Comprobantes agrupados de Consumidor Final
    foreach ($grupos as $periodo => $g) {
        $n = count($g['docs']);
        $desc = "Ventas consumidor final $periodo ($n documentos)";
        $ter = $cfg['nit_consumidor_final'];
        $lin = [];
        $lin[] = $linea($cfg['cuenta_ingresos'], $g['ingreso'], false, $ter, $desc);
        if (abs($g['iva']) > 0.004) {
            $ex = $cfg['cod_imp_iva_generado'] ? ['cod_impuesto' => $cfg['cod_imp_iva_generado'], 'base' => r2($g['base_iva'])] : [];
            $lin[] = $linea($cfg['cuenta_iva_generado'], $g['iva'], false, $ter, $desc, $ex);
        }
        if (abs($g['otros']) > 0.004) {
            $lin[] = $linea($cfg['cuenta_imp_consumo_ventas'], $g['otros'], false, $ter, $desc);
        }
        $cred = 0;
        foreach ($lin as $l) {
            $cred += $l['credito'] - $l['debito'];
        }
        // contrapartidas: la última absorbe el redondeo para que el comprobante cuadre
        $cuentasContra = array_keys($g['contra']);
        $acum = 0;
        foreach ($cuentasContra as $i => $cta) {
            $valor = $i === count($cuentasContra) - 1 ? r2($cred - $acum) : r2($g['contra'][$cta]);
            $acum += $valor;
            $numero = str_replace('-', '', $periodo);
            $lin[] = $linea($cta, $valor, true, $ter, $desc, $datosVencimiento($cta, ['fecha' => $g['fecha'], 'prefijo' => 'CF', 'folio' => $numero]));
        }
        $comprobantes[] = ['clase' => 'venta', 'tipo' => (int)$cfg['tipo_ventas'], 'fecha' => $g['fecha'], 'tercero' => $ter,
            'nombre' => 'Consumidor Final', 'descripcion' => $desc, 'docs' => $g['docs'], 'cufe' => '', 'lineas' => $lin];
    }

    // Orden: por fecha, ventas primero
    usort($comprobantes, function ($a, $b) {
        return [$a['fecha'], $a['clase'] === 'venta' ? 0 : 1] <=> [$b['fecha'], $b['clase'] === 'venta' ? 0 : 1];
    });

    // Consecutivos: continúan desde el último usado en lotes anteriores o desde el inicial configurado
    $siguiente = [];
    $inicial = [];
    foreach (['ventas', 'costos', 'gastos'] as $k) {
        $tp = (int)$cfg['tipo_' . $k];
        $inicial[$tp] = max($inicial[$tp] ?? 1, (int)$cfg['consec_' . $k]);
    }
    $stMax = $pdo->prepare('SELECT MAX(consecutivo) FROM lote_docs WHERE empresa_id = ? AND tipo_comprobante = ?');
    foreach ($comprobantes as &$c) {
        if (!isset($siguiente[$c['tipo']])) {
            $stMax->execute([$empresaId, $c['tipo']]);
            $usado = (int)$stMax->fetchColumn();
            $siguiente[$c['tipo']] = max($inicial[$c['tipo']] ?? 1, $usado + 1);
        }
        $c['consecutivo'] = $siguiente[$c['tipo']]++;
    }
    unset($c);

    // Filas en el formato de Siigo y validaciones
    $filas = [];
    $cuentasUsadas = [];
    $totDeb = 0;
    $totCred = 0;
    $descuadres = 0;
    foreach ($comprobantes as &$c) {
        $c['lineas'] = array_values(array_filter($c['lineas'], fn($l) => $l['debito'] != 0 || $l['credito'] != 0));
        $deb = 0;
        $cred = 0;
        foreach ($c['lineas'] as $l) {
            $deb += $l['debito'];
            $cred += $l['credito'];
            $cuentasUsadas[$l['cuenta']] = true;
            $filas[] = [
                $c['tipo'], $c['consecutivo'], motor_fecha_siigo($c['fecha']), $cfg['sigla_moneda'], '',
                ctype_digit($l['cuenta']) ? (int)$l['cuenta'] : $l['cuenta'], (string)$l['tercero'], '', '', '', '', '',
                $l['prefijo'], $l['doc_consecutivo'] !== '' ? (int)$l['doc_consecutivo'] : '', $l['cuota'] !== '' ? (int)$l['cuota'] : '',
                motor_fecha_siigo($l['vencimiento']), $l['cod_impuesto'], '', '', mb_substr($l['descripcion'], 0, 100),
                $l['centro'], $l['debito'] ?: '', $l['credito'] ?: '', mb_substr($c['cufe'] ? 'CUFE ' . $c['cufe'] : $c['descripcion'], 0, 300),
                $l['base'], '', '',
            ];
        }
        $c['debitos'] = r2($deb);
        $c['creditos'] = r2($cred);
        if (abs($deb - $cred) > 0.009) {
            $descuadres++;
        }
        $totDeb += $deb;
        $totCred += $cred;
    }
    unset($c);
    if ($descuadres) {
        $advertencias[] = "$descuadres comprobantes no cuadran. Revise antes de subir a Siigo.";
    }
    foreach (array_keys($cuentasUsadas) as $cta) {
        $cta = (string)$cta;
        if ($cta === '') {
            $advertencias[] = 'Hay líneas sin cuenta contable. Revise la configuración.';
        } elseif (strlen($cta) < 8) {
            $advertencias['corta' . $cta] = "La cuenta $cta tiene menos de 8 dígitos. Siigo exige la cuenta a nivel transaccional (auxiliar).";
        } elseif (!isset($catalogo[$cta])) {
            $advertencias['nocat' . $cta] = "La cuenta $cta no está en el catálogo de cuentas de la empresa. Verifique que exista en Siigo.";
        }
    }

    // Resumen
    $porTipo = [];
    foreach ($comprobantes as $c) {
        $k = $c['tipo'];
        $porTipo[$k] = $porTipo[$k] ?? ['tipo' => $k, 'clase' => $c['clase'], 'comprobantes' => 0, 'desde' => $c['consecutivo'], 'hasta' => $c['consecutivo'], 'debitos' => 0];
        $porTipo[$k]['comprobantes']++;
        $porTipo[$k]['hasta'] = max($porTipo[$k]['hasta'], $c['consecutivo']);
        $porTipo[$k]['desde'] = min($porTipo[$k]['desde'], $c['consecutivo']);
        $porTipo[$k]['debitos'] += $c['debitos'];
    }
    $motivos = [];
    foreach ($excluidos as $e) {
        $motivos[$e['motivo']] = ($motivos[$e['motivo']] ?? 0) + 1;
    }
    $docsIncluidos = 0;
    foreach ($comprobantes as $c) {
        $docsIncluidos += count($c['docs']);
    }
    usort($pendientes, fn($a, $b) => $b['total'] <=> $a['total']);
    $resumen = [
        'documentos_leidos' => count($docs),
        'documentos_incluidos' => $docsIncluidos,
        'comprobantes' => count($comprobantes),
        'filas' => count($filas),
        'retenciones' => r2(array_sum(array_map(fn($c) => $c['retencion'] ?? 0, $comprobantes))),
        'total_debitos' => r2($totDeb),
        'total_creditos' => r2($totCred),
        'por_tipo' => array_values($porTipo),
        'excluidos_por_motivo' => $motivos,
        'pendientes' => count($pendientes),
    ];

    $loteId = null;
    if ($guardar && $comprobantes) {
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('INSERT INTO lotes (empresa_id, creado, usuario, archivo, resumen, filas) VALUES (?, ?, ?, ?, ?, ?)');
            $st->execute([$empresaId, ahora(), $usuario, $archivo, json_encode($resumen, JSON_UNESCAPED_UNICODE), json_encode($filas, JSON_UNESCAPED_UNICODE)]);
            $loteId = (int)$pdo->lastInsertId();
            $st = $pdo->prepare('INSERT INTO lote_docs (lote_id, empresa_id, doc_key, tipo_comprobante, consecutivo) VALUES (?, ?, ?, ?, ?)');
            foreach ($comprobantes as $c) {
                foreach ($c['docs'] as $k) {
                    $st->execute([$loteId, $empresaId, $k, $c['tipo'], $c['consecutivo']]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    // Vista previa reducida de los comprobantes (sin todas las líneas para no pesar)
    $vista = array_map(fn($c) => [
        'tipo' => $c['tipo'], 'consecutivo' => $c['consecutivo'], 'fecha' => $c['fecha'], 'clase' => $c['clase'],
        'tercero' => $c['tercero'], 'nombre' => $c['nombre'], 'descripcion' => $c['descripcion'],
        'debitos' => $c['debitos'], 'creditos' => $c['creditos'], 'retencion' => $c['retencion'] ?? 0,
        'lineas' => array_map(fn($l) => [$l['cuenta'], $l['debito'], $l['credito']], $c['lineas']),
    ], $comprobantes);

    return [
        'ok' => true,
        'lote_id' => $loteId,
        'resumen' => $resumen,
        'comprobantes' => $vista,
        'columnas' => SIIGO_COLUMNAS,
        'filas' => $filas,
        'pendientes' => array_values($pendientes),
        'excluidos' => array_slice($excluidos, 0, 3000),
        'advertencias' => array_values($advertencias),
    ];
}
