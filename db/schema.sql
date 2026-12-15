-- DEUX COFFEE — base de datos del sitio (MySQL / MariaDB)
-- Importar en phpMyAdmin con la base ya seleccionada.
-- Todas las fechas están en hora de Paraguay (UTC-3).

CREATE TABLE IF NOT EXISTS visitantes (
  visitante_id    CHAR(36)     NOT NULL PRIMARY KEY,
  primera_visita  DATETIME     NOT NULL,
  ultima_visita   DATETIME     NOT NULL,
  visitas         INT UNSIGNED NOT NULL DEFAULT 0,
  formulario_visto DATETIME    NULL,
  idioma          VARCHAR(2)   NOT NULL DEFAULT 'es',
  pagina_entrada  VARCHAR(100) NOT NULL DEFAULT '',
  KEY idx_ultima (ultima_visita)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registros (
  visitante_id     CHAR(36)     NOT NULL PRIMARY KEY,
  nombre           VARCHAR(80)  NOT NULL,
  apellido         VARCHAR(80)  NOT NULL,
  telefono         VARCHAR(40)  NOT NULL,
  whatsapp         VARCHAR(15)  NOT NULL,
  acepta_mensajes  TINYINT(1)   NOT NULL DEFAULT 0,
  acepta_texto     VARCHAR(400) NULL,
  acepta_fecha     DATETIME     NULL,
  idioma           VARCHAR(2)   NOT NULL DEFAULT 'es',
  pagina           VARCHAR(100) NOT NULL DEFAULT '',
  creado           DATETIME     NOT NULL,
  KEY idx_whatsapp (whatsapp),
  KEY idx_creado (creado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- estado: abierto (armó carrito) | enviado (tocó "Enviar pedido por WhatsApp") | vaciado
CREATE TABLE IF NOT EXISTS carritos (
  carrito_id    CHAR(36)     NOT NULL PRIMARY KEY,
  visitante_id  CHAR(36)     NOT NULL,
  estado        VARCHAR(10)  NOT NULL DEFAULT 'abierto',
  detalle       TEXT         NOT NULL,
  total         INT UNSIGNED NULL,
  entrega       VARCHAR(60)  NULL,
  creado        DATETIME     NOT NULL,
  actualizado   DATETIME     NOT NULL,
  enviado       DATETIME     NULL,
  aviso_enviado DATETIME     NULL,
  KEY idx_visitante (visitante_id),
  KEY idx_estado (estado, actualizado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Freno anti-abuso (no guarda la IP, solo un código irreversible)
CREATE TABLE IF NOT EXISTS limites (
  clave     CHAR(64)     NOT NULL PRIMARY KEY,
  minuto    INT UNSIGNED NOT NULL,
  cantidad  INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quién entró, quién completó el formulario y quién no
CREATE OR REPLACE VIEW vista_visitantes AS
SELECT v.primera_visita, v.ultima_visita, v.visitas,
       CASE WHEN r.visitante_id IS NOT NULL THEN 'completó'
            WHEN v.formulario_visto IS NOT NULL THEN 'lo vio y no completó'
            ELSE 'se fue antes de verlo' END AS formulario,
       r.nombre, r.apellido, r.whatsapp, r.acepta_mensajes,
       v.idioma, v.pagina_entrada
FROM visitantes v
LEFT JOIN registros r ON r.visitante_id = v.visitante_id;

-- Carritos con 3 horas o más sin actividad y sin pedido enviado
-- (UTC - 3 h = hora de Paraguay; menos otras 3 h de espera = 6)
CREATE OR REPLACE VIEW vista_carritos_abandonados AS
SELECT c.carrito_id, c.actualizado, r.nombre, r.apellido, r.whatsapp,
       r.acepta_mensajes, c.detalle, c.total, c.aviso_enviado
FROM carritos c
JOIN registros r ON r.visitante_id = c.visitante_id
WHERE c.estado = 'abierto'
  AND c.actualizado < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 6 HOUR);
