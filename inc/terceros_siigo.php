<?php
/*
 * Terceros para Siigo: se guardan los datos de cada cliente y proveedor que aparece en los documentos
 * (completos si vienen del XML, solo NIT y nombre si vienen del Excel de la DIAN) y se genera
 * el archivo "Subir terceros desde Excel" de Siigo Nube con los que aún no están creados allá.
 */

const SIIGO_TERCEROS_COLUMNAS = [
    'Identificación (Obligatorio)', 'Dígito de verificación', 'Código Sucursal', 'Tipo identificación (Obligatorio)',
    'Tipo (Obligatorio)', 'Razón social (Obligatorio)', 'Nombres del tercero (Obligatorio)', 'Apellidos del tercero (Obligatorio)',
    'Nombre Comercial', 'Dirección', 'Código país', 'Código departamento/estado', 'Código ciudad',
    'Indicativo teléfono principal', 'Teléfono principal', 'Extensión teléfono principal', 'Tipo de régimen IVA',
    'Código Responsabilidad fiscal', 'Código Postal', 'Nombres contacto principal', 'Apellidos contacto principal',
    'Indicativo teléfono contacto principal', 'Teléfono contacto principal', 'Extensión teléfono contacto principal',
    'Correo electrónico contacto principal', 'Clientes', 'Estado',
];

// Responsabilidades fiscales que acepta la plantilla de Siigo (solo una por tercero)
const SIIGO_RESPONSABILIDADES = ['O-13', 'O-15', 'O-23', 'O-47', 'R-99-PN'];

/** Dígito de verificación del NIT (algoritmo de la DIAN). */
function ts_digito_verificacion(string $nit): string
{
    $nit = preg_replace('/\D/', '', $nit);
    if ($nit === '' || strlen($nit) > 15) {
        return '';
    }
    $pesos = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71];
    $suma = 0;
    $digitos = array_reverse(str_split($nit));
    foreach ($digitos as $i => $d) {
        $suma += (int)$d * $pesos[$i];
    }
    $r = $suma % 11;
    return (string)($r > 1 ? 11 - $r : $r);
}

function ts_es_empresa_por_nombre(string $nombre): bool
{
    return (bool)preg_match('/\b(S\.?\s?A\.?\s?S\.?|S\.?\s?A\.?|LTDA\.?|LIMITADA|S\.?\s?EN\s?C\.?|E\.?\s?U\.?|SAS|SOCIEDAD|CORPORACI[OÓ]N|FUNDACI[OÓ]N|ASOCIACI[OÓ]N|COOPERATIVA|UNIVERSIDAD|INSTITUTO|MUNICIPIO|DEPARTAMENTO|CONSORCIO|UNI[OÓ]N TEMPORAL|BANCO|COMPA[NÑ][IÍ]A|C[AÁ]MARA|EMPRESA|GRUPO|INVERSIONES|DISTRIBUIDORA|COMERCIALIZADORA)\b/iu', $nombre);
}

/** Divide un nombre completo de persona: las dos últimas palabras son apellidos (o la última si son 2). */
function ts_partir_nombre(string $completo): array
{
    $p = preg_split('/\s+/', trim($completo));
    $n = count($p);
    if ($n <= 1) {
        return [$completo, ''];
    }
    $corte = $n >= 3 ? $n - 2 : 1;
    return [implode(' ', array_slice($p, 0, $corte)), implode(' ', array_slice($p, $corte))];
}

/** Arma el registro del tercero a partir del documento (XML o Excel). */
function ts_desde_documento(array $d, string $lado): ?array
{
    $nit = $lado === 'emisor' ? ($d['nit_emisor'] ?? '') : ($d['nit_receptor'] ?? '');
    $nombre = trim($lado === 'emisor' ? ($d['nombre_emisor'] ?? '') : ($d['nombre_receptor'] ?? ''));
    if ($nit === '' || !preg_match('/^\d+$/', $nit)) {
        return null;
    }
    $x = $lado === 'emisor' ? ($d['emisor_datos'] ?? null) : ($d['receptor_datos'] ?? null);
    $t = ['nit' => $nit, 'fuente' => 'excel'];
    if (is_array($x) && ($x['nit'] ?? '') === $nit) {
        $t['fuente'] = 'xml';
        $nombre = trim($x['razon_social'] ?? '') ?: $nombre;
        $persona = ($x['naturaleza'] ?? '') === '2' || ($x['tipo_id'] ?? '') === '13';
        $t['tipo_id'] = in_array($x['tipo_id'] ?? '', ['11', '12', '13', '21', '22', '31', '41', '42', '47', '50', '91'], true) ? $x['tipo_id'] : '31';
        if ($persona) {
            $nombres = trim($x['nombres'] ?? '');
            $apellidos = trim($x['apellidos'] ?? '');
            if ($nombres === '' || $apellidos === '') {
                [$nombres, $apellidos] = ts_partir_nombre($nombre);
            }
            $t += ['tipo_persona' => 'Es persona', 'nombres' => $nombres, 'apellidos' => $apellidos];
        } else {
            $t += ['tipo_persona' => 'Empresa', 'razon_social' => $nombre];
        }
        $comercial = trim($x['nombre_comercial'] ?? '');
        if ($comercial !== '' && mb_strtoupper($comercial) !== mb_strtoupper($nombre)) {
            $t['nombre_comercial'] = $comercial;
        }
        $t['direccion'] = trim(preg_replace('/\s+/', ' ', $x['direccion'] ?? ''));
        $t['pais'] = strtoupper(trim($x['pais'] ?? ''));
        $t['departamento'] = trim($x['departamento'] ?? '');
        $t['ciudad'] = trim($x['ciudad'] ?? '');
        $t['codigo_postal'] = trim($x['codigo_postal'] ?? '');
        $t['telefono'] = substr(preg_replace('/\D/', '', $x['telefono'] ?? ''), -10);
        $t['correo'] = filter_var(trim($x['correo'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '';
        $resp = array_values(array_intersect(array_map('trim', explode(';', $x['responsabilidades'] ?? '')), SIIGO_RESPONSABILIDADES));
        $t['resp_fiscal'] = $resp[0] ?? '';
        $iva = $x['responsable_iva'] ?? '';
        $t['regimen_iva'] = $iva === '1' ? '2 - Responsable de IVA' : ($iva === '0' ? '0 - No responsable de IVA' : '');
    } else {
        if ($nombre === '') {
            return null;
        }
        // Solo NIT y nombre: NIT de 9 dígitos que empieza por 8 o 9, o nombre de sociedad → empresa
        $empresa = (strlen($nit) === 9 && in_array($nit[0], ['8', '9'], true)) || ts_es_empresa_por_nombre($nombre);
        if ($empresa) {
            $t += ['tipo_id' => '31', 'tipo_persona' => 'Empresa', 'razon_social' => $nombre];
        } else {
            [$nombres, $apellidos] = ts_partir_nombre($nombre);
            $t += ['tipo_id' => '13', 'tipo_persona' => 'Es persona', 'nombres' => $nombres, 'apellidos' => $apellidos];
        }
    }
    return $t;
}

/**
 * Guarda o completa los terceros de una carga. Nunca borra un dato que ya se tenía; los datos del XML
 * reemplazan a los que solo venían del Excel. Devuelve [nit => estado].
 */
function ts_guardar(int $empresaId, array $terceros): array
{
    if (!$terceros) {
        return [];
    }
    $pdo = db();
    $existentes = [];
    $nits = array_keys($terceros);
    foreach (array_chunk($nits, 400) as $grupo) {
        $in = implode(',', array_fill(0, count($grupo), '?'));
        $st = $pdo->prepare("SELECT * FROM terceros_siigo WHERE empresa_id = ? AND nit IN ($in)");
        $st->execute(array_merge([$empresaId], $grupo));
        foreach ($st as $r) {
            $existentes[$r['nit']] = $r;
        }
    }
    $campos = ['tipo_id', 'tipo_persona', 'razon_social', 'nombres', 'apellidos', 'nombre_comercial', 'direccion', 'pais',
        'departamento', 'ciudad', 'telefono', 'correo', 'regimen_iva', 'resp_fiscal', 'codigo_postal'];
    $ins = $pdo->prepare('INSERT INTO terceros_siigo (empresa_id, nit, ' . implode(', ', $campos) . ', es_cliente, es_proveedor, fuente, estado, actualizado)
        VALUES (?, ?, ' . implode(', ', array_fill(0, count($campos), '?')) . ', ?, ?, ?, ?, ?)');
    $estados = [];
    $pdo->beginTransaction();
    try {
        foreach ($terceros as $nit => $t) {
            $e = $existentes[$nit] ?? null;
            if (!$e) {
                $vals = [$empresaId, $nit];
                foreach ($campos as $c) {
                    $vals[] = ($t[$c] ?? '') !== '' ? $t[$c] : null;
                }
                array_push($vals, (int)!empty($t['es_cliente']), (int)!empty($t['es_proveedor']), $t['fuente'], 'pendiente', ahora());
                $ins->execute($vals);
                $estados[$nit] = 'pendiente';
                continue;
            }
            $estados[$nit] = $e['estado'];
            $cambios = [];
            $xmlNuevo = $t['fuente'] === 'xml' && $e['fuente'] !== 'xml';
            foreach ($campos as $c) {
                $v = $t[$c] ?? '';
                if ($v === '') {
                    continue;
                }
                // El XML manda sobre lo que se dedujo del Excel (tipo de persona, nombres)
                if ((string)$e[$c] === '' || $e[$c] === null || ($xmlNuevo && in_array($c, ['tipo_id', 'tipo_persona', 'razon_social', 'nombres', 'apellidos'], true))) {
                    if ((string)$e[$c] !== (string)$v) {
                        $cambios[$c] = $v;
                    }
                }
            }
            if ($xmlNuevo) {
                if (($cambios['tipo_persona'] ?? $e['tipo_persona']) === 'Empresa') {
                    $cambios['nombres'] = null;
                    $cambios['apellidos'] = null;
                } else {
                    $cambios['razon_social'] = null;
                }
                $cambios['fuente'] = 'xml';
            }
            if (!empty($t['es_cliente']) && !$e['es_cliente']) {
                $cambios['es_cliente'] = 1;
            }
            if (!empty($t['es_proveedor']) && !$e['es_proveedor']) {
                $cambios['es_proveedor'] = 1;
            }
            if ($cambios) {
                $cambios['actualizado'] = ahora();
                $sql = 'UPDATE terceros_siigo SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($cambios))) . ' WHERE id = ?';
                $pdo->prepare($sql)->execute(array_merge(array_values($cambios), [$e['id']]));
            }
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    return $estados;
}

/** Problemas que harían que Siigo rechace el tercero. */
function ts_problemas(array $t): array
{
    $p = [];
    if ($t['tipo_persona'] === 'Empresa' && trim((string)$t['razon_social']) === '') {
        $p[] = 'Falta la razón social';
    }
    if ($t['tipo_persona'] === 'Es persona' && (trim((string)$t['nombres']) === '' || trim((string)$t['apellidos']) === '')) {
        $p[] = 'Faltan nombres o apellidos';
    }
    if (!preg_match('/^\d+$/', $t['nit'])) {
        $p[] = 'La identificación debe ser solo números';
    }
    if (($t['ciudad'] ?? '') !== '' && ($t['departamento'] ?? '') !== '' && strpos((string)$t['ciudad'], (string)$t['departamento']) !== 0) {
        $p[] = 'La ciudad no corresponde al departamento';
    }
    return $p;
}

/** Fila de la plantilla "Subir terceros desde Excel" de Siigo Nube. */
function ts_fila_siigo(array $t, array $cfg): array
{
    $corta = fn($v, $n) => mb_substr(trim((string)$v), 0, $n);
    $empresa = $t['tipo_persona'] === 'Empresa';
    $tipoId = (int)$t['tipo_id'];
    $dv = in_array($tipoId, [31, 13], true) ? ts_digito_verificacion($t['nit']) : '';
    $pais = (string)($t['pais'] ?? '');
    $conUbicacion = $pais !== '' && ($t['ciudad'] ?? '') !== '';
    if ($pais === 'CO') {
        $pais = $cfg['terceros_codigo_pais'] ?? 'COL';
    }
    $telefono = preg_replace('/\D/', '', (string)($t['telefono'] ?? ''));
    return [
        (float)$t['nit'],
        $dv === '' ? '' : (int)$dv,
        '',
        $tipoId,
        $empresa ? 'Empresa' : 'Es persona',
        $empresa ? $corta($t['razon_social'], 100) : '',
        $empresa ? '' : $corta($t['nombres'], 50),
        $empresa ? '' : $corta($t['apellidos'], 50),
        $corta($t['nombre_comercial'] ?? '', 50),
        $corta($t['direccion'] ?? '', 50),
        $conUbicacion ? $pais : '',
        $conUbicacion ? (string)$t['departamento'] : '',
        $conUbicacion ? (string)$t['ciudad'] : '',
        '',
        $telefono === '' ? '' : (float)$telefono,
        '',
        (string)($t['regimen_iva'] ?? ''),
        (string)($t['resp_fiscal'] ?? ''),
        (string)($t['codigo_postal'] ?? ''),
        '', '', '', '', '',
        $corta($t['correo'] ?? '', 100),
        $t['es_cliente'] ? 'SI' : '',
        'Activo',
    ];
}
