<?php
declare(strict_types=1);

namespace App\Integrations\Moodle;

use PDO;
use RuntimeException;

final class MoodleGradeMapping
{
    public function __construct(private PDO $db) {}

    public function resolve(int $gradeId): array
    {
        if ($gradeId<1) throw new RuntimeException('Calificación inválida.');
        $q=$this->db->prepare("SELECT cg.id calificacion_id, s.id seccion_id, r.id recurso, rm.id recurso_mapeo, um.id usuario_mapeo, ma.id enrollment, cm.moodle_course_id course, um.moodle_user_id userid, rm.moodle_grade_item_id item, rm.moodle_course_module_id cmid, rm.moodle_instance_id activity, rm.modulo_moodle module
                FROM recurso_moodle_mapeos rm
                JOIN recursos_evaluables r ON r.id=rm.recurso_evaluable_id
                JOIN curso_moodle_mapeos cm ON cm.id=rm.curso_moodle_mapeo_id AND cm.instancia_moodle_id=rm.instancia_moodle_id
                JOIN secciones s ON s.id=cm.seccion_id AND s.id=r.seccion_id
                JOIN matricula_moodle_mapeos mm ON mm.curso_moodle_mapeo_id=cm.id AND mm.instancia_moodle_id=cm.instancia_moodle_id
                JOIN usuario_moodle_mapeos um ON um.id=mm.usuario_moodle_mapeo_id AND um.instancia_moodle_id=mm.instancia_moodle_id
                JOIN matricula_asignaturas ma ON ma.id=mm.matricula_asignatura_id AND ma.seccion_id=s.id
                JOIN calificaciones_recursos cg ON cg.recurso_id=r.id AND cg.matricula_asignatura_id=ma.id
                JOIN estados_calificacion_recurso eg ON eg.id=cg.estado_calificacion_id
                JOIN origenes_calificacion og ON og.id=cg.origen_calificacion_id
                JOIN matriculas m ON m.id=ma.matricula_id
                JOIN estados_matricula em ON em.id=m.estado_matricula_id
                JOIN estados_matricula_asignatura ema ON ema.id=ma.estado_matricula_asignatura_id
                JOIN estudiante_carreras ec ON ec.id=m.estudiante_carrera_id
                JOIN estudiantes e ON e.id=ec.estudiante_id
                JOIN usuarios u ON u.id=um.usuario_id AND u.persona_id=e.persona_id
                
                JOIN recurso_parametro_evaluacion rp ON rp.recurso_id=r.id AND rp.seccion_id=s.id
                JOIN parametros_evaluacion p ON p.id=rp.parametro_evaluacion_id AND p.activo=1
                JOIN parciales_evaluacion pa ON pa.id=p.parcial_id AND pa.activo=1
                JOIN seccion_esquema_evaluacion se ON se.seccion_id=s.id AND se.esquema_version_id=pa.esquema_version_id AND se.bloqueado=1
                WHERE cg.id=? AND s.activo=1 AND s.deleted_at IS NULL AND (s.fecha_cierre IS NULL OR s.fecha_cierre>NOW()) AND eg.codigo='REGISTRADA' AND eg.activo=1 AND eg.es_oficial=0 AND cg.protegida_correccion_oficial=0 AND cg.nota_maxima=10 AND cg.nota_obtenida IS NOT NULL AND og.codigo IN ('MOODLE','CORRECCION_SIGA') AND og.activo=1 AND rm.modulo_moodle='assign' AND cm.instancia_moodle_id=1 AND cm.activo=1 AND rm.activo=1
                AND r.activo=1 AND r.deleted_at IS NULL AND r.calificacion_maxima=10
                AND ma.activo=1 AND m.activo=1 AND em.permite_cursar=1 AND ema.codigo IN ('MATRICULADA','EN_CURSO')
                AND mm.activo=1 AND mm.estado_matricula_moodle_id=2 AND mm.rol_moodle_id=1
                AND um.finalidad='ACADEMICA' AND um.activo=1 AND um.suspendido=0
                AND NOT EXISTS (SELECT 1 FROM cierres_parciales_seccion cp JOIN estados_cierre_parcial ec ON ec.id=cp.estado_cierre_id WHERE cp.seccion_id=s.id AND cp.parcial_id=pa.id AND ec.permite_cambios_ordinarios=0)");
        $q->execute([$gradeId]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new RuntimeException('No existe un mapeo académico único y habilitado.');
        $map=$rows[0];
        foreach (['calificacion_id','seccion_id','recurso','recurso_mapeo','usuario_mapeo','enrollment','course','userid','item','cmid','activity'] as $key) {
            $map[$key]=(int)$map[$key];
            if ($map[$key]<1) throw new RuntimeException('Mapeo Moodle incompleto.');
        }
        return $map;
    }
}
