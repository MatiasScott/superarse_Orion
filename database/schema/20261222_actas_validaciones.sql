-- Apply explicitly after backup. No changes to existing grades or permissions.
CREATE TABLE IF NOT EXISTS actas_calificaciones_validaciones (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    seccion_id BIGINT UNSIGNED NOT NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    huella CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    evidencia JSON NOT NULL,
    observacion VARCHAR(1000) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_acta_revision (seccion_id, huella, usuario_id),
    CONSTRAINT fk_acta_revision_seccion FOREIGN KEY (seccion_id) REFERENCES secciones(id),
    CONSTRAINT fk_acta_revision_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB;
