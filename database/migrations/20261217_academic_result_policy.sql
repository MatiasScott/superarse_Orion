-- Ejecutar una sola vez. DDL MySQL realiza commit implícito.
ALTER TABLE reglas_resultado_academico
 ADD COLUMN nota_minima_supletorio DECIMAL(4,2) NULL,
 ADD COLUMN nota_definitiva_aprobacion DECIMAL(4,2) NULL,
 ADD CONSTRAINT chk_rra_supletorio CHECK (
 (nota_minima_supletorio IS NULL AND nota_definitiva_aprobacion IS NULL)
 OR (nota_minima_supletorio IS NOT NULL AND nota_definitiva_aprobacion IS NOT NULL
 AND nota_minima_supletorio BETWEEN 0 AND 10 AND nota_definitiva_aprobacion BETWEEN 0 AND 10));
ALTER TABLE politica_resultado_versiones
 ADD COLUMN asistencia_requerida BOOLEAN NOT NULL DEFAULT FALSE,
 ADD COLUMN asistencia_minima DECIMAL(5,2) NULL,
 ADD CONSTRAINT chk_prv_asistencia CHECK (asistencia_requerida=0 OR (asistencia_minima IS NOT NULL AND asistencia_minima BETWEEN 0 AND 100));
START TRANSACTION;
INSERT INTO politicas_resultado_academico(codigo,nombre,descripcion,activo)
VALUES ('SUPERARSE_NOTAS_PILOTO','Superarse - política piloto','Validación aislada; no asignar automáticamente a secciones reales',1);
INSERT INTO politica_resultado_versiones(politica_resultado_id,numero_version,vigente_desde,asistencia_requerida)
SELECT id,1,'2026-12-17',0 FROM politicas_resultado_academico WHERE codigo='SUPERARSE_NOTAS_PILOTO';
INSERT INTO reglas_resultado_academico(politica_version_id,resultado_academico_id,nota_minima,nota_maxima,orden_evaluacion,nota_minima_supletorio,nota_definitiva_aprobacion)
SELECT v.id,c.id,x.lo,x.hi,x.ord,x.exam,x.final_note
FROM politica_resultado_versiones v JOIN politicas_resultado_academico p ON p.id=v.politica_resultado_id
CROSS JOIN (
 SELECT 0.00 lo,4.99 hi,1 ord,'REPROBADO_SIN_SUPLETORIO' codigo,NULL exam,NULL final_note
 UNION ALL SELECT 5.00,5.49,2,'HABILITADO_SUPLETORIO',10.00,7.00
 UNION ALL SELECT 5.50,5.99,3,'HABILITADO_SUPLETORIO',9.00,7.00
 UNION ALL SELECT 6.00,6.49,4,'HABILITADO_SUPLETORIO',8.00,7.00
 UNION ALL SELECT 6.50,6.99,5,'HABILITADO_SUPLETORIO',7.00,7.00
 UNION ALL SELECT 7.00,10.00,6,'APROBADO',NULL,NULL
) x JOIN resultados_academicos_catalogo c ON c.codigo=x.codigo AND c.activo=1
WHERE p.codigo='SUPERARSE_NOTAS_PILOTO' AND v.numero_version=1;
COMMIT;
