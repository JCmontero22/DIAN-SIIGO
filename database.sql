-- Base de datos de DIAN -> Siigo (MySQL / MariaDB)
-- Importe este archivo en una base de datos vacía (phpMyAdmin > Importar).
-- Usuario inicial: admin / Cambiar2026  (cambie la contraseña en Usuarios después de entrar)

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario VARCHAR(60) NOT NULL UNIQUE,
  nombre VARCHAR(120) NOT NULL,
  clave_hash VARCHAR(255) NOT NULL,
  creado DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS empresas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nit VARCHAR(20) NOT NULL UNIQUE,
  nombre VARCHAR(200) NOT NULL,
  activa TINYINT NOT NULL DEFAULT 1,
  creado DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS empresa_config (
  empresa_id INT UNSIGNED NOT NULL,
  clave VARCHAR(60) NOT NULL,
  valor VARCHAR(255) NULL,
  PRIMARY KEY (empresa_id, clave),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cuentas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  codigo VARCHAR(20) NOT NULL,
  nombre VARCHAR(150) NOT NULL,
  uso VARCHAR(20) NOT NULL DEFAULT 'general',
  UNIQUE (empresa_id, codigo),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS terceros (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  nit VARCHAR(20) NOT NULL,
  nombre VARCHAR(200) NOT NULL,
  cuenta VARCHAR(20) NULL,
  regimen VARCHAR(20) NOT NULL DEFAULT 'ordinario',
  declarante TINYINT NOT NULL DEFAULT 1,
  concepto_ret VARCHAR(20) NOT NULL DEFAULT 'ninguno',
  centro_costo VARCHAR(20) NULL,
  estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
  actualizado DATETIME NOT NULL,
  UNIQUE (empresa_id, nit),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS terceros_siigo (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  nit VARCHAR(20) NOT NULL,
  tipo_id VARCHAR(4) NOT NULL DEFAULT '31',
  tipo_persona VARCHAR(12) NOT NULL DEFAULT 'Empresa',
  razon_social VARCHAR(200) NULL,
  nombres VARCHAR(100) NULL,
  apellidos VARCHAR(100) NULL,
  nombre_comercial VARCHAR(200) NULL,
  direccion VARCHAR(200) NULL,
  pais VARCHAR(10) NULL,
  departamento VARCHAR(10) NULL,
  ciudad VARCHAR(10) NULL,
  telefono VARCHAR(30) NULL,
  correo VARCHAR(150) NULL,
  regimen_iva VARCHAR(40) NULL,
  resp_fiscal VARCHAR(20) NULL,
  codigo_postal VARCHAR(10) NULL,
  es_cliente TINYINT NOT NULL DEFAULT 0,
  es_proveedor TINYINT NOT NULL DEFAULT 0,
  fuente VARCHAR(10) NOT NULL DEFAULT 'excel',
  estado VARCHAR(12) NOT NULL DEFAULT 'pendiente',
  exportado DATETIME NULL,
  actualizado DATETIME NOT NULL,
  UNIQUE (empresa_id, nit),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS uvt (
  anio INT NOT NULL PRIMARY KEY,
  valor DECIMAL(12,2) NOT NULL,
  fuente VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS retencion_reglas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  concepto VARCHAR(20) NOT NULL,
  desde DATE NOT NULL,
  hasta DATE NULL,
  base_uvt DECIMAL(10,2) NOT NULL,
  tarifa_declarante DECIMAL(6,3) NOT NULL,
  tarifa_no_declarante DECIMAL(6,3) NOT NULL,
  fuente VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lotes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  creado DATETIME NOT NULL,
  usuario VARCHAR(60) NOT NULL,
  archivo VARCHAR(255) NULL,
  resumen LONGTEXT NULL,
  filas LONGTEXT NULL,
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lote_docs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lote_id INT UNSIGNED NOT NULL,
  empresa_id INT UNSIGNED NOT NULL,
  doc_key VARCHAR(160) NOT NULL,
  tipo_comprobante INT NOT NULL,
  consecutivo INT NOT NULL,
  FOREIGN KEY (lote_id) REFERENCES lotes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_lote_docs_key ON lote_docs (empresa_id, doc_key);

-- UVT (verificada en fuentes oficiales)
INSERT INTO uvt (anio, valor, fuente) VALUES (2024, 47065, 'Resolución DIAN 000187 de 2023');
INSERT INTO uvt (anio, valor, fuente) VALUES (2025, 49799, 'Resolución DIAN 000193 de 2024');
INSERT INTO uvt (anio, valor, fuente) VALUES (2026, 52374, 'Resolución DIAN 000238 de 2025 (normograma.dian.gov.co)');

-- Bases mínimas y tarifas de retención en la fuente por vigencia
INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES ('arrendamiento', '2000-01-01', '2025-05-31', 27, 3.5, 3.5, 'Decreto 1625 de 2016 (texto anterior al Decreto 572 de 2025)');
INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES ('arrendamiento', '2025-06-01', '2026-05-07', 10, 3.5, 3.5, 'Decreto 572 de 2025, vigente desde el 1 de junio de 2025');
INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES ('arrendamiento', '2026-05-08', '2026-06-30', 27, 3.5, 3.5, 'Suspensión provisional del Decreto 572 (Comunicado DIAN 070 de 2026)');
INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES ('arrendamiento', '2026-07-01', NULL, 10, 3.5, 3.5, 'Revocatoria de la suspensión, Consejo de Estado exp. 30229 (Oficio DIAN 15662 de 2026)');
INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES ('compras', '2000-01-01', '2025-05-31', 27, 2.5, 3.5, 'Decreto 1625 de 2016 (texto anterior al Decreto 572 de 2025)');
INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES ('compras', '2025-06-01', '2026-05-07', 10, 2.5, 3.5, 'Decreto 572 de 2025, vigente desde el 1 de junio de 2025');
INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES ('compras', '2026-05-08', '2026-06-30', 27, 2.5, 3.5, 'Suspensión provisional del Decreto 572 (Comunicado DIAN 070 de 2026)');
INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES ('compras', '2026-07-01', NULL, 10, 2.5, 3.5, 'Revocatoria de la suspensión, Consejo de Estado exp. 30229 (Oficio DIAN 15662 de 2026)');
INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES ('servicios', '2000-01-01', '2025-05-31', 4, 4, 6, 'Decreto 1625 de 2016 (texto anterior al Decreto 572 de 2025)');
INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES ('servicios', '2025-06-01', '2026-05-07', 2, 4, 6, 'Decreto 572 de 2025, vigente desde el 1 de junio de 2025');
INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES ('servicios', '2026-05-08', '2026-06-30', 4, 4, 6, 'Suspensión provisional del Decreto 572 (Comunicado DIAN 070 de 2026)');
INSERT INTO retencion_reglas (concepto, desde, hasta, base_uvt, tarifa_declarante, tarifa_no_declarante, fuente) VALUES ('servicios', '2026-07-01', NULL, 2, 4, 6, 'Revocatoria de la suspensión, Consejo de Estado exp. 30229 (Oficio DIAN 15662 de 2026)');

-- Usuario administrador inicial
INSERT INTO usuarios (usuario, nombre, clave_hash, creado) VALUES ('admin', 'Administrador', '$2y$10$gps6r8wzYUNeO2E/dO0pj.PefXBCUMFyD6S6b9uVEW8JbCdIfp3FK', NOW());

SET FOREIGN_KEY_CHECKS = 1;
