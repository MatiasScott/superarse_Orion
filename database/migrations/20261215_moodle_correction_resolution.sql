ALTER TABLE orion_moodle_grade_corrections
 ADD COLUMN resuelto_por BIGINT UNSIGNED NULL,
 ADD COLUMN motivo_resolucion VARCHAR(500) NULL,
 ADD COLUMN resuelto_at DATETIME NULL;
