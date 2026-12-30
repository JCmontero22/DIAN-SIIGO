<?php
/**
 * Configuración por empresa. Cada opción se guarda como clave/valor en empresa_config,
 * así se pueden agregar opciones nuevas sin cambiar la base de datos.
 * Los valores por defecto son los que definió el contador.
 */

function config_definicion(): array
{
    return [
        'General' => [
            'responsable_iva' => ['tipo' => 'bool', 'def' => '1', 'label' => 'La empresa es responsable de IVA',
                'ayuda' => 'Si no lo es, el IVA de las compras se suma al costo o gasto en vez de ir a IVA descontable.'],
            'aplica_retenciones' => ['tipo' => 'bool', 'def' => '1', 'label' => 'La empresa practica retención en la fuente a sus proveedores',
                'ayuda' => 'Desactívelo si la empresa no es agente de retención (por ejemplo, si pertenece al régimen simple).'],
            'sigla_moneda' => ['tipo' => 'texto', 'def' => 'COP', 'label' => 'Sigla de moneda'],
            'centro_costo' => ['tipo' => 'texto', 'def' => '', 'label' => 'Centro de costo por defecto',
                'ayuda' => 'Código centro-subcentro de Siigo, por ejemplo 1-1. Déjelo vacío si no se usa.'],
        ],
        'Documentos a incluir' => [
            'incluir_ventas' => ['tipo' => 'bool', 'def' => '1', 'label' => 'Incluir ventas (facturas emitidas)'],
            'incluir_compras' => ['tipo' => 'bool', 'def' => '1', 'label' => 'Incluir compras (facturas recibidas)'],
            'incluir_notas' => ['tipo' => 'bool', 'def' => '0', 'label' => 'Incluir notas crédito y débito',
                'ayuda' => 'El contador definió registrarlas a mano. Si se activa, la nota crédito invierte el asiento.'],
            'incluir_soporte' => ['tipo' => 'bool', 'def' => '1', 'label' => 'Incluir documentos soporte (no obligados a facturar)'],
            'incluir_equivalentes' => ['tipo' => 'bool', 'def' => '1', 'label' => 'Incluir documentos equivalentes (POS, servicios públicos)'],
            'nit_consumidor_final' => ['tipo' => 'texto', 'def' => '222222222222', 'label' => 'NIT de Consumidor Final'],
            'agrupar_cf' => ['tipo' => 'lista', 'def' => 'mes', 'label' => 'Agrupar ventas a Consumidor Final',
                'opciones' => ['mes' => 'Un comprobante por mes', 'dia' => 'Un comprobante por día', 'no' => 'No agrupar (una por una)']],
        ],
        'Cuentas de ventas' => [
            'cuenta_ingresos' => ['tipo' => 'cuenta', 'def' => '41353505', 'label' => 'Ingresos por ventas',
                'ayuda' => '41353505 ventas de mercancía o 41800505 ventas de servicios, según la empresa.'],
            'cuenta_iva_generado' => ['tipo' => 'cuenta', 'def' => '24080505', 'label' => 'IVA generado'],
            'cuenta_imp_consumo_ventas' => ['tipo' => 'cuenta', 'def' => '', 'label' => 'Impuesto al consumo por pagar (ventas)',
                'ayuda' => 'Solo si la empresa factura impuesto al consumo u otros impuestos distintos al IVA.'],
            'cuenta_ventas_contado' => ['tipo' => 'cuenta', 'def' => '13050505', 'label' => 'Contrapartida ventas de contado'],
            'cuenta_ventas_credito' => ['tipo' => 'cuenta', 'def' => '13050505', 'label' => 'Contrapartida ventas a crédito'],
            'cuenta_ventas_cf' => ['tipo' => 'cuenta', 'def' => '', 'label' => 'Contrapartida ventas a Consumidor Final',
                'ayuda' => 'Opcional. Por ejemplo Caja (1105…) si esas ventas se reciben de contado. Vacío = se usa la de contado o crédito.'],
            'cod_imp_iva_generado' => ['tipo' => 'texto', 'def' => '', 'label' => 'Código de impuesto Siigo: IVA generado 19 %',
                'ayuda' => 'Si Siigo responde "El campo Código impuesto es obligatorio", copie aquí el código del impuesto (Siigo: Configuración → Impuestos).'],
            'cod_imp_iva_generado_5' => ['tipo' => 'texto', 'def' => '', 'label' => 'Código de impuesto Siigo: IVA generado 5 %',
                'ayuda' => 'Opcional. Se usa en facturas cuyo IVA corresponde al 5 %.'],
            'cod_imp_consumo_ventas' => ['tipo' => 'texto', 'def' => '', 'label' => 'Código de impuesto Siigo: impuesto al consumo (ventas)'],
        ],
        'Cuentas de compras' => [
            'cuenta_gasto_defecto' => ['tipo' => 'cuenta', 'def' => '61353505', 'label' => 'Cuenta sugerida para proveedores nuevos'],
            'cuenta_iva_descontable' => ['tipo' => 'cuenta', 'def' => '24080510', 'label' => 'IVA descontable (19 % y 5 %)'],
            'cuenta_compras_contado' => ['tipo' => 'cuenta', 'def' => '11100510', 'label' => 'Contrapartida compras de contado'],
            'cuenta_compras_credito' => ['tipo' => 'cuenta', 'def' => '11100510', 'label' => 'Contrapartida compras a crédito',
                'ayuda' => 'El contador usa Bancos. La práctica estándar es Proveedores (2205), si se paga después.'],
            'cod_imp_iva_descontable' => ['tipo' => 'texto', 'def' => '', 'label' => 'Código de impuesto Siigo: IVA descontable 19 %'],
            'cod_imp_iva_descontable_5' => ['tipo' => 'texto', 'def' => '', 'label' => 'Código de impuesto Siigo: IVA descontable 5 %'],
        ],
        'Retenciones' => [
            'cuenta_ret_compras' => ['tipo' => 'cuenta', 'def' => '236540', 'label' => 'Cuenta retención por compras'],
            'cod_imp_ret_compras' => ['tipo' => 'texto', 'def' => '', 'label' => 'Código impuesto Siigo (compras)'],
            'cuenta_ret_servicios' => ['tipo' => 'cuenta', 'def' => '236525', 'label' => 'Cuenta retención por servicios'],
            'cod_imp_ret_servicios' => ['tipo' => 'texto', 'def' => '', 'label' => 'Código impuesto Siigo (servicios)'],
            'cuenta_ret_arrendamiento' => ['tipo' => 'cuenta', 'def' => '236530', 'label' => 'Cuenta retención por arrendamientos'],
            'cod_imp_ret_arrendamiento' => ['tipo' => 'texto', 'def' => '', 'label' => 'Código impuesto Siigo (arrendamientos)'],
            'registrar_ret_ventas' => ['tipo' => 'bool', 'def' => '0', 'label' => 'Registrar en la venta las retenciones que le practican a la empresa (solo con XML)',
                'ayuda' => 'Toma la retefuente, ReteIVA y ReteICA que el cliente informa en la factura y las lleva a anticipos de impuestos (1355), restando de Clientes.'],
            'cuenta_ret_favor_renta' => ['tipo' => 'cuenta', 'def' => '', 'label' => 'Anticipo: retención en la fuente que le practicaron (1355…)'],
            'cuenta_ret_favor_iva' => ['tipo' => 'cuenta', 'def' => '', 'label' => 'Anticipo: ReteIVA que le practicaron (1355…)'],
            'cuenta_ret_favor_ica' => ['tipo' => 'cuenta', 'def' => '', 'label' => 'Anticipo: ReteICA que le practicaron (1355…)'],
        ],
        'Comprobantes de Siigo' => [
            'tipo_ventas' => ['tipo' => 'numero', 'def' => '12', 'label' => 'Tipo de comprobante de ventas'],
            'tipo_costos' => ['tipo' => 'numero', 'def' => '3', 'label' => 'Tipo de comprobante de costos'],
            'tipo_gastos' => ['tipo' => 'numero', 'def' => '10', 'label' => 'Tipo de comprobante de gastos'],
            'prefijos_costo' => ['tipo' => 'texto', 'def' => '6,7', 'label' => 'Cuentas que se registran como costo (empiezan por)',
                'ayuda' => 'Las compras cuya cuenta empieza por estos dígitos usan el comprobante de costos; las demás, el de gastos.'],
            'consec_ventas' => ['tipo' => 'numero', 'def' => '1', 'label' => 'Consecutivo inicial de ventas'],
            'consec_costos' => ['tipo' => 'numero', 'def' => '1', 'label' => 'Consecutivo inicial de costos'],
            'consec_gastos' => ['tipo' => 'numero', 'def' => '1', 'label' => 'Consecutivo inicial de gastos'],
            'max_filas_archivo' => ['tipo' => 'numero', 'def' => '500', 'label' => 'Máximo de filas por archivo de Siigo',
                'ayuda' => 'Siigo Nube recibe hasta 500 registros por archivo. Si el lote tiene más, se descarga un ZIP con varios Excel; un comprobante nunca queda partido entre dos archivos.'],
        ],
        'Cartera y proveedores' => [
            'prefijos_vencimiento' => ['tipo' => 'texto', 'def' => '13,22', 'label' => 'Cuentas que manejan vencimientos (empiezan por)',
                'ayuda' => 'En estas cuentas se llenan prefijo, número de factura, cuota y fecha de vencimiento.'],
            'modo_prefijo' => ['tipo' => 'lista', 'def' => 'dian', 'label' => 'Documento de cartera en cuentas con vencimiento',
                'opciones' => ['dian' => 'Prefijo y número de la factura DIAN', 'comprobante' => 'El mismo comprobante (prefijo CC-tipo y su consecutivo)', 'fijo' => 'Prefijo fijo + número de la factura DIAN'],
                'ayuda' => 'Lo que va en Prefijo y Consecutivo de las líneas de Clientes o Proveedores. Las ventas agrupadas de Consumidor Final siempre usan el mismo comprobante.'],
            'prefijo_fijo' => ['tipo' => 'texto', 'def' => 'FV', 'label' => 'Prefijo fijo (solo con la tercera opción)', 'ayuda' => 'Máximo 6 caracteres.'],
            'dias_credito' => ['tipo' => 'numero', 'def' => '30', 'label' => 'Días de crédito para la fecha de vencimiento'],
            'forma_pago_defecto' => ['tipo' => 'lista', 'def' => '1', 'label' => 'Forma de pago si el reporte no la trae',
                'opciones' => ['1' => 'Contado', '2' => 'Crédito']],
        ],
        'Terceros para Siigo' => [
            'terceros_codigo_pais' => ['tipo' => 'texto', 'def' => 'COL', 'label' => 'Código de Colombia en la plantilla de terceros',
                'ayuda' => 'Como aparece en Siigo, en Reportes → Clientes / proveedores → Países-Departamentos-Ciudades.'],
        ],
    ];
}

function config_defaults(): array
{
    $d = [];
    foreach (config_definicion() as $grupo) {
        foreach ($grupo as $clave => $def) {
            $d[$clave] = $def['def'];
        }
    }
    return $d;
}

function empresa_obtener(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM empresas WHERE id = ?');
    $st->execute([$id]);
    $e = $st->fetch();
    return $e ?: null;
}

function empresa_config(int $id): array
{
    $cfg = config_defaults();
    $st = db()->prepare('SELECT clave, valor FROM empresa_config WHERE empresa_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll() as $r) {
        $cfg[$r['clave']] = (string)$r['valor'];
    }
    return $cfg;
}

function empresa_guardar_config(int $id, array $valores): void
{
    $pdo = db();
    $del = $pdo->prepare('DELETE FROM empresa_config WHERE empresa_id = ? AND clave = ?');
    $ins = $pdo->prepare('INSERT INTO empresa_config (empresa_id, clave, valor) VALUES (?, ?, ?)');
    $validas = config_defaults();
    foreach ($valores as $clave => $valor) {
        if (!array_key_exists($clave, $validas)) {
            continue;
        }
        $del->execute([$id, $clave]);
        $ins->execute([$id, $clave, trim((string)$valor)]);
    }
}

/** Cuentas iniciales de una empresa nueva (las que indicó el contador). */
function empresa_cuentas_iniciales(int $id): void
{
    $cuentas = [
        ['61353505', 'Compras de mercancía', 'costo_gasto'],
        ['61800505', 'Costo de servicios', 'costo_gasto'],
        ['51350505', 'Gastos por servicios', 'costo_gasto'],
        ['51400505', 'Gastos legales', 'costo_gasto'],
        ['51550505', 'Gastos de mantenimiento', 'costo_gasto'],
        ['51950505', 'Gastos diversos', 'costo_gasto'],
        ['41353505', 'Ventas de mercancía', 'general'],
        ['41800505', 'Ventas de servicios', 'general'],
        ['24080505', 'IVA generado', 'general'],
        ['24080510', 'IVA descontable', 'general'],
        ['13050505', 'Clientes', 'general'],
        ['11100510', 'Bancos', 'general'],
        ['236540', 'Retención en la fuente por compras', 'general'],
        ['236525', 'Retención en la fuente por servicios', 'general'],
        ['236530', 'Retención en la fuente por arrendamientos', 'general'],
    ];
    $st = db()->prepare('INSERT INTO cuentas (empresa_id, codigo, nombre, uso) VALUES (?, ?, ?, ?)');
    foreach ($cuentas as $c) {
        $st->execute([$id, $c[0], $c[1], $c[2]]);
    }
}

function empresa_cuentas(int $id, ?string $uso = null): array
{
    $sql = 'SELECT * FROM cuentas WHERE empresa_id = ?' . ($uso ? ' AND uso = ?' : '') . ' ORDER BY codigo';
    $st = db()->prepare($sql);
    $st->execute($uso ? [$id, $uso] : [$id]);
    return $st->fetchAll();
}

function conceptos_retencion(): array
{
    return ['ninguno' => 'Sin retención', 'compras' => 'Compras', 'servicios' => 'Servicios', 'arrendamiento' => 'Arrendamiento'];
}
