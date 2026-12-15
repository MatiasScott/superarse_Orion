<?php
declare(strict_types=1);
namespace App\Integrations\Moodle;
use PDO;
use RuntimeException;

final class MoodleGradeCorrection
{
    public function __construct(private PDO $db) {}

    public function request(int $section,int $resource,int $enrollment,int $actor,string $expected,string $note,string $reason): int
    {
        $reason=trim($reason);
        if ($section!==2257 || $resource!==15502 || $enrollment!==16785 || $actor<1) throw new RuntimeException('Solo se permite el curso aislado de pruebas.');
        foreach ([$expected,$note] as $value) {
            if (!preg_match('/^(?:[0-9](?:\.[0-9]{1,4})?|10(?:\.0{1,4})?)$/D',$value)) throw new RuntimeException('Nota inválida.');
        }
        if ((float)$expected===(float)$note || $reason==='' || mb_strlen($reason)>500) throw new RuntimeException('Indique una nota diferente y un motivo válido.');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("SELECT id FROM secciones WHERE id=? AND codigo='ORION-TEST-NOTAS' AND activo=1 AND deleted_at IS NULL AND (fecha_cierre IS NULL OR fecha_cierre>NOW()) FOR UPDATE");
            $q->execute([$section]);
            if (!$q->fetchColumn()) throw new RuntimeException('Sección no disponible.');
            $q=$this->db->prepare("SELECT c.id FROM calificaciones_recursos c
                JOIN estados_calificacion_recurso e ON e.id=c.estado_calificacion_id
                JOIN origenes_calificacion o ON o.id=c.origen_calificacion_id
                JOIN recursos_evaluables r ON r.id=c.recurso_id AND r.seccion_id=?
                JOIN recurso_moodle_mapeos rm ON rm.recurso_evaluable_id=r.id AND rm.activo=1 AND rm.id=1
                JOIN curso_moodle_mapeos cm ON cm.id=rm.curso_moodle_mapeo_id AND cm.seccion_id=r.seccion_id AND cm.activo=1 AND cm.visible=0 AND cm.moodle_course_id=316
                JOIN calificacion_moodle_snapshots sn ON sn.calificacion_recurso_id=c.id AND sn.recurso_moodle_mapeo_id=rm.id AND sn.usuario_moodle_mapeo_id=2 AND sn.finalgrade=c.nota_obtenida
                JOIN matricula_asignaturas ma ON ma.id=c.matricula_asignatura_id AND ma.seccion_id=r.seccion_id AND ma.activo=1
                JOIN recurso_parametro_evaluacion rp ON rp.recurso_id=r.id AND rp.seccion_id=r.seccion_id
                JOIN parametros_evaluacion p ON p.id=rp.parametro_evaluacion_id AND p.activo=1
                JOIN parciales_evaluacion pa ON pa.id=p.parcial_id AND pa.activo=1
                JOIN seccion_esquema_evaluacion se ON se.seccion_id=r.seccion_id AND se.esquema_version_id=pa.esquema_version_id AND se.bloqueado=1
                WHERE c.recurso_id=? AND c.matricula_asignatura_id=? AND c.nota_obtenida=? AND c.nota_maxima=10 AND r.activo=1 AND r.deleted_at IS NULL
                AND e.codigo='REGISTRADA' AND e.es_oficial=0 AND c.protegida_correccion_oficial=0 AND o.codigo IN ('MOODLE','CORRECCION_SIGA')
                AND NOT EXISTS (SELECT 1 FROM cierres_parciales_seccion cp JOIN estados_cierre_parcial ec ON ec.id=cp.estado_cierre_id WHERE cp.seccion_id=r.seccion_id AND cp.parcial_id=p.parcial_id AND ec.permite_cambios_ordinarios=0) FOR UPDATE");
            $q->execute([$section,$resource,$enrollment,$expected]);
            $ids=$q->fetchAll(PDO::FETCH_COLUMN);
            if(count($ids)!==1) throw new RuntimeException('Nota, mapeo o estado académico incompatible.');
            $q=$this->db->prepare("INSERT INTO orion_moodle_grade_corrections (seccion_id,calificacion_id,actor_id,nota_anterior,nota_nueva,motivo,creado_at) VALUES (?,?,?,?,?,?,UTC_TIMESTAMP())");
            $q->execute([$section,$ids[0],$actor,$expected,$note,$reason]);
            $id=(int)$this->db->lastInsertId();
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }
}
