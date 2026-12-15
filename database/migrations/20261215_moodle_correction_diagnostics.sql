ALTER TABLE orion_moodle_grade_corrections
 ADD COLUMN intentos INT UNSIGNED NOT NULL DEFAULT 0,
 ADD COLUMN ultimo_error VARCHAR(500) NULL,
 ADD COLUMN ultimo_intento_at DATETIME NULL;
