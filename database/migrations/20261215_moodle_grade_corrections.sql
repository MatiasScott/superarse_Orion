CREATE TABLE IF NOT EXISTS orion_moodle_grade_corrections (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 seccion_id BIGINT UNSIGNED NOT NULL,
 calificacion_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 nota_anterior DECIMAL(8,4) NOT NULL,
 nota_nueva DECIMAL(8,4) NOT NULL,
 motivo VARCHAR(500) NOT NULL,
 estado VARCHAR(24) NOT NULL DEFAULT 'PENDIENTE',
 creado_at DATETIME NOT NULL,
 actualizado_at DATETIME NULL,
 pendiente_id BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN estado IN ('PENDIENTE','EN_CURSO','VERIFICAR','CONFLICTO') THEN calificacion_id ELSE NULL END) STORED,
 UNIQUE KEY uq_correction_pending (pendiente_id),
 INDEX idx_correction_section (seccion_id,id),
 CHECK (nota_nueva BETWEEN 0 AND 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
