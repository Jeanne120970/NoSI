-- ============================================================
-- NoSIM · backend/database/init-db.sql
-- ------------------------------------------------------------
-- Crea las 3 tablas que usa el backend PHP, con las llaves foráneas
-- e índices necesarios. Pensado para MySQL/MariaDB, compatible con
-- hosting compartido (InfinityFree, XAMPP, etc.).
--
-- CÓMO EJECUTARLO
-- ----------------
-- XAMPP: abre phpMyAdmin (http://localhost/phpmyadmin), crea una base
--   de datos vacía (ej. "nosim_db"), entra a la pestaña "SQL" y pega
--   todo este archivo.
-- InfinityFree: Panel de control > MySQL Databases, crea la base de
--   datos, entra a phpMyAdmin desde ahí, y pega este archivo igual.
-- ============================================================

CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password VARCHAR(255) NULL COMMENT 'Hash bcrypt; NULL si el usuario entró solo con Google',
    proveedor ENUM('password', 'google') NOT NULL DEFAULT 'password',
    token_fcm VARCHAR(255) NULL COMMENT 'Token de dispositivo para notificaciones push',
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS conversaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(40) NOT NULL COMMENT 'IDs de los 2 usuarios ordenados, ej. "3::7"',
    usuario_a_id INT NOT NULL,
    usuario_b_id INT NOT NULL,
    ultimo_mensaje VARCHAR(500) NULL,
    ultima_actividad DATETIME NULL,
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_clave (clave),
    KEY idx_usuario_a (usuario_a_id),
    KEY idx_usuario_b (usuario_b_id),
    CONSTRAINT fk_conv_usuario_a FOREIGN KEY (usuario_a_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_conv_usuario_b FOREIGN KEY (usuario_b_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mensajes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversacion_id INT NOT NULL,
    remitente_id INT NOT NULL,
    destinatario_id INT NOT NULL,
    texto TEXT NULL COMMENT 'Ya sanitizado (sin HTML) antes de guardarse',
    archivo_url VARCHAR(500) NULL COMMENT 'URL pública de Cloudinary, si hay adjunto',
    enviado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    leido TINYINT(1) NOT NULL DEFAULT 0,
    KEY idx_conversacion_fecha (conversacion_id, enviado_en),
    KEY idx_destinatario_leido (destinatario_id, leido),
    CONSTRAINT fk_msg_conversacion FOREIGN KEY (conversacion_id) REFERENCES conversaciones(id) ON DELETE CASCADE,
    CONSTRAINT fk_msg_remitente FOREIGN KEY (remitente_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_msg_destinatario FOREIGN KEY (destinatario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
