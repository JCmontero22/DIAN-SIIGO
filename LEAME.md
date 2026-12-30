# DIAN → Siigo

Aplicativo web que convierte el reporte de documentos que se descarga del portal de facturación electrónica de la DIAN en el archivo de **importación de comprobantes contables de Siigo Nube**.

Tecnologías: PHP 8.0 o superior, MySQL/MariaDB (o SQLite), HTML, CSS, JavaScript, jQuery 3.7 y Bootstrap 5.3. Todas las librerías vienen incluidas en `assets/vendor`, así que no depende de internet ni de Composer.

## Instalación en un hosting

1. En el panel del hosting (cPanel), cree una base de datos MySQL vacía y un usuario con todos los permisos sobre ella.
2. Suba el contenido de esta carpeta por el administrador de archivos o por FTP, por ejemplo a `public_html/dian-siigo/`.
3. Abra `https://su-dominio/dian-siigo/install.php` y escriba los datos de la base de datos y del usuario administrador.
4. El instalador crea `config.php`. Si el hosting no le deja escribir, le muestra el contenido para que lo cree a mano.
5. Inicie sesión en `login.php`.

Recomendaciones:
- Use HTTPS.
- Si un archivo de la DIAN es muy grande (más de unos 15.000 documentos), suba `post_max_size` a 32M en la configuración de PHP del hosting.
- Los archivos `.htaccess` bloquean el acceso directo a `config.php`, `inc/` y `datos/`.

## Uso mensual

1. **Empresas**: cree la empresa con su NIT, sin dígito de verificación.
2. **Configuración**: revise las cuentas, los tipos de comprobante y los consecutivos iniciales. Los valores iniciales son los que definió el contador.
3. **Cuentas**: pegue el plan de cuentas exportado de Siigo (código y nombre). Así el sistema avisa si una cuenta no existe.
4. **Procesar reporte**: suba juntos el Excel de la DIAN y el ZIP con los XML de las facturas (varios archivos a la vez; los ZIP con XML y PDF sirven tal cual). El sistema cruza el Excel con los XML por CUFE (o por número, o por emisor + receptor + fecha + total si el Excel no trae CUFE): usa los datos exactos del XML y avisa qué documentos del Excel no tienen XML, qué XML no están en el Excel y qué totales no coinciden. También se puede subir solo el Excel o solo los XML.
5. **Terceros Siigo**: el sistema guarda cada cliente y proveedor de los documentos (datos completos si vienen del XML; solo NIT y nombre si vienen del Excel) y genera la plantilla "Subir terceros desde Excel" de Siigo Nube con los que faltan, de 500 en 500. Primero se crean los terceros en Siigo y luego se suben los comprobantes. Con "Ya tengo terceros en Siigo" se sube la plantilla exportada de Siigo para no duplicarlos.
   - Los proveedores nuevos aparecen como pendientes. Asigne su cuenta, régimen, si es declarante y el concepto de retención, y guarde. El sistema los recuerda para los meses siguientes.
   - Revise la vista previa (comprobantes, excluidos, advertencias) y pulse **Generar archivo para Siigo**.
5. Suba el Excel descargado en Siigo Nube, en la opción de importación de comprobantes contables.
6. **Historial**: cada archivo generado queda como un lote. Si Siigo lo rechaza, anule el lote, corrija y vuelva a generar. Un documento que ya está en un lote no se vuelve a incluir.

## Reglas contables

**Venta** (el emisor es la empresa):
- Crédito a ingresos: total − IVA − impuestos al consumo.
- Crédito a IVA generado.
- Débito a la contrapartida: contado o crédito según la columna "Forma de pago".
- Las ventas a Consumidor Final (222222222222) se agrupan en un comprobante por mes (configurable).

**Compra** (el receptor es la empresa):
- Débito a la cuenta del proveedor: total − IVA. Los impuestos al consumo (IC, ICUI, IBUA, ICL) se suman como mayor valor del costo.
- Débito a IVA descontable. Si la empresa no es responsable de IVA, el IVA también se suma al costo.
- Crédito a retención en la fuente, si aplica.
- Crédito a la contrapartida: total menos la retención.
- El tipo de comprobante es el de costos si la cuenta empieza por 6 o 7, y el de gastos en los demás casos.

**Retención en la fuente:**
- Se toma el valor antes de IVA. Si es igual o mayor que la base mínima vigente en la fecha de la factura, se aplica la tarifa del proveedor (declarante o no declarante).
- A los proveedores del régimen simple no se les practica retención (art. 911 E.T.).

**Notas crédito y débito**: se excluyen por defecto, porque el contador las registra a mano. Se pueden activar en la configuración.

## Parámetros normativos cargados (editables en "Parámetros DIAN")

**UVT:**
- 2024: $47.065
- 2025: $49.799
- 2026: $52.374 (Resolución DIAN 000238 de 2025)

**Bases mínimas por periodo:**

| Periodo | Compras | Servicios | Arrendamiento | Norma |
|---|---|---|---|---|
| Hasta el 31-may-2025 | 27 UVT | 4 UVT | 27 UVT | Decreto 1625 de 2016 |
| 1-jun-2025 a 7-may-2026 | 10 UVT | 2 UVT | 10 UVT | Decreto 572 de 2025 |
| 8-may-2026 a 30-jun-2026 | 27 UVT | 4 UVT | 27 UVT | Suspensión provisional (Comunicado DIAN 070 de 2026) |
| Desde el 1-jul-2026 | 10 UVT | 2 UVT | 10 UVT | Revocatoria de la suspensión (Consejo de Estado, exp. 30229; Oficio DIAN 15662 de 2026) |

**Tarifas:**
- Compras: 2,5 % a declarantes y 3,5 % a no declarantes.
- Servicios: 4 % y 6 %.
- Arrendamiento de inmuebles: 3,5 % (Concepto DIAN 12329 de 2025).

## Pendientes conocidos

- Las cuentas de retención que dio el contador (236540, 236525 y 236530) tienen 6 dígitos. Siigo exige la cuenta auxiliar; corríjalas en Configuración.
- Siigo rechaza el cargue si un tercero no existe. Los clientes y proveedores deben estar creados en Siigo antes de subir el archivo.
- Si Siigo exige "Código impuesto" en las cuentas de IVA o de retención, escríbalo en Configuración. Esas líneas llevarán además la base gravable.
- Con XML, las retenciones que le practican a la empresa en sus ventas se pueden registrar en la venta (Configuración → Retenciones, desactivado por defecto).
- Régimen "autorretenedor" en Proveedores: no se le practica retención en la fuente.
- No se calculan ReteIVA ni ReteICA en compras. Son las siguientes mejoras naturales del sistema.
