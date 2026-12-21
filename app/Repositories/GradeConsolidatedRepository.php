<?php
declare(strict_types=1);
namespace App\Repositories;

use PDO;

final class GradeConsolidatedRepository
{
    public function __construct(private PDO $db) {}

    // Caller must authorize the offer and its sections before exposing this report.
    public function report(int $offer): array
    {
        if ($offer < 1) throw new \InvalidArgumentException('Oferta inválida.');
        $q = $this->db->prepare("SELECT s.id AS seccion_id,s.nombre AS seccion,
            s.malla_asignatura_id,a.nombre AS asignatura,
            m.id AS matricula_id,m.estudiante_carrera_id,ma.id AS matricula_asignatura_id,
            ma.numero_intento,pe.numero_identificacion AS identificacion,
            CONCAT_WS(' ',pe.primer_apellido,pe.segundo_apellido,pe.primer_nombre,pe.segundo_nombre) AS estudiante,
            f.nota_final_ordinaria,f.nota_supletorio,f.nota_final_definitiva,f.oficial,
            rc.codigo AS resultado,
            q10.cantidad AS q10_cantidad,q10.ordinaria AS q10_ordinaria,
            q10.supletorio AS q10_supletorio,q10.definitiva AS q10_definitiva
            FROM secciones s
            JOIN malla_asignaturas mas ON mas.id=s.malla_asignatura_id
            JOIN asignaturas a ON a.id=mas.asignatura_id
            LEFT JOIN matricula_asignaturas ma ON ma.seccion_id=s.id
            LEFT JOIN matriculas m ON m.id=ma.matricula_id
            LEFT JOIN estudiante_carreras ec ON ec.id=m.estudiante_carrera_id
            LEFT JOIN estudiantes e ON e.id=ec.estudiante_id
            LEFT JOIN personas pe ON pe.id=e.persona_id
            LEFT JOIN resultados_finales_asignatura f ON f.matricula_asignatura_id=ma.id
            LEFT JOIN resultados_academicos_catalogo rc ON rc.id=f.resultado_academico_id
            LEFT JOIN (
                SELECT matricula_asignatura_id,COUNT(*) AS cantidad,
                    MAX(nota_ordinaria) AS ordinaria,MAX(nota_supletorio) AS supletorio,
                    MAX(nota_final) AS definitiva
                FROM migracion_q10_historico_notas WHERE estado='IMPORTADO'
                GROUP BY matricula_asignatura_id
            ) q10 ON q10.matricula_asignatura_id=ma.id
            WHERE s.oferta_academica_id=? AND s.deleted_at IS NULL
            ORDER BY a.nombre,s.id,estudiante,ma.id");
        $q->execute([$offer]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
}
