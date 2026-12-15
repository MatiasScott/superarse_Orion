CREATE TABLE IF NOT EXISTS orion_moodle_grade_sync_settings (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 habilitado TINYINT(1) NOT NULL DEFAULT 0,
 intervalo_minutos SMALLINT UNSIGNED NOT NULL DEFAULT 5,
 actualizado_por_usuario_id BIGINT UNSIGNED NULL,
 actualizado_at DATETIME NULL,
 CHECK (id=1),
 CHECK (intervalo_minutos IN (1,5,10,15,30))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO orion_moodle_grade_sync_settings (id,habilitado,intervalo_minutos) VALUES (1,0,5);
