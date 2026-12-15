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

    public function processTest(int $id,MoodleRestClient $client): void
    {
        $lock="CONCAT('orion-grades-',SHA1(DATABASE()))";
        if ((int)$this->db->query("SELECT GET_LOCK($lock,0)")->fetchColumn()!==1) throw new RuntimeException('Existe otra sincronización en ejecución.');
        try {
            $q=$this->db->prepare("UPDATE orion_moodle_grade_corrections SET intentos=intentos+1,ultimo_intento_at=UTC_TIMESTAMP() WHERE id=? AND seccion_id=2257 AND calificacion_id=126593 AND estado IN ('PENDIENTE','VERIFICAR')");
            $q->execute([$id]);
            if (!$q->rowCount()) throw new RuntimeException('Solicitud no procesable.');
            try {
                $this->processLocked($id,$client);
                $q=$this->db->prepare("UPDATE orion_moodle_grade_corrections SET ultimo_error=NULL WHERE id=? AND estado='COMPLETADO'");
                $q->execute([$id]);
            } catch (\Throwable $e) {
                $q=$this->db->prepare("UPDATE orion_moodle_grade_corrections SET ultimo_error=? WHERE id=? AND seccion_id=2257 AND estado IN ('PENDIENTE','VERIFICAR','CONFLICTO')");
                $q->execute([get_class($e).' (código '.(int)$e->getCode().')',$id]);
                throw $e;
            }
        } finally {
            $this->db->query("SELECT RELEASE_LOCK($lock)");
        }
    }

    private function processLocked(int $id,MoodleRestClient $client): void
    {
        if (!filter_var($_ENV['MOODLE_SYNC_ENABLED']??false,FILTER_VALIDATE_BOOL) && !filter_var($_ENV['MOODLE_TEST_CORRECTIONS_ENABLED']??false,FILTER_VALIDATE_BOOL)) throw new RuntimeException('Escritura deshabilitada.');
        $this->db->beginTransaction();
        try {
            $q=$this->db->query("SELECT id FROM secciones WHERE id=2257 AND codigo='ORION-TEST-NOTAS' AND activo=1 AND deleted_at IS NULL AND (fecha_cierre IS NULL OR fecha_cierre>NOW()) FOR UPDATE");
            if (!$q->fetchColumn()) throw new RuntimeException('Sección no disponible.');
            $q=$this->db->prepare("SELECT * FROM orion_moodle_grade_corrections WHERE id=? AND seccion_id=2257 AND calificacion_id=126593 AND estado IN ('PENDIENTE','VERIFICAR') FOR UPDATE");
            $q->execute([$id]); $job=$q->fetch(PDO::FETCH_ASSOC);
            if (!$job) throw new RuntimeException('Solicitud no procesable.');
            $q=$this->db->prepare("SELECT c.id FROM calificaciones_recursos c JOIN estados_calificacion_recurso e ON e.id=c.estado_calificacion_id JOIN origenes_calificacion o ON o.id=c.origen_calificacion_id JOIN recursos_evaluables r ON r.id=c.recurso_id JOIN calificacion_moodle_snapshots sn ON sn.calificacion_recurso_id=c.id AND sn.recurso_moodle_mapeo_id=1 AND sn.usuario_moodle_mapeo_id=2 AND sn.finalgrade=c.nota_obtenida JOIN recurso_moodle_mapeos rm ON rm.id=1 AND rm.recurso_evaluable_id=r.id AND rm.activo=1 AND rm.moodle_grade_item_id=7826 AND rm.moodle_instance_id=3235 AND rm.moodle_course_module_id=16749 JOIN curso_moodle_mapeos cm ON cm.id=rm.curso_moodle_mapeo_id AND cm.seccion_id=2257 AND cm.moodle_course_id=316 AND cm.visible=0 AND cm.activo=1 WHERE c.id=126593 AND c.recurso_id=15502 AND c.matricula_asignatura_id=16785 AND r.seccion_id=2257 AND r.activo=1 AND r.deleted_at IS NULL AND c.nota_obtenida=? AND c.nota_maxima=10 AND e.codigo='REGISTRADA' AND e.es_oficial=0 AND c.protegida_correccion_oficial=0 AND o.codigo IN ('MOODLE','CORRECCION_SIGA') AND NOT EXISTS (SELECT 1 FROM recurso_parametro_evaluacion rp JOIN parametros_evaluacion p ON p.id=rp.parametro_evaluacion_id JOIN cierres_parciales_seccion cp ON cp.seccion_id=rp.seccion_id AND cp.parcial_id=p.parcial_id JOIN estados_cierre_parcial ec ON ec.id=cp.estado_cierre_id WHERE rp.recurso_id=r.id AND ec.permite_cambios_ordinarios=0) FOR UPDATE");
            $q->execute([$job['nota_anterior']]);
            if (count($q->fetchAll(PDO::FETCH_COLUMN))!==1) throw new RuntimeException('Estado local incompatible.');
            $map=(new MoodleGradeMapping($this->db))->resolve((int)$job['calificacion_id']);
            if ($map['seccion_id']!==2257 || $map['course']!==316 || $map['activity']!==3235 || $map['cmid']!==16749 || $map['item']!==7826 || $map['userid']!==620 || $map['recurso_mapeo']!==1 || $map['usuario_mapeo']!==2) throw new RuntimeException('Mapeo de prueba modificado.');
            $before=(float)$job['nota_anterior']; $after=(float)$job['nota_nueva'];
            $remote=$client->readMappedAssignment($map);
            $current=(float)$remote['assignment']['grade'];
            if ($current!==$before && !($job['estado']==='VERIFICAR' && $current===$after)) {
                $q=$this->db->prepare("UPDATE orion_moodle_grade_corrections SET estado='CONFLICTO',actualizado_at=UTC_TIMESTAMP() WHERE id=?"); $q->execute([$id]); $this->db->commit();
                throw new RuntimeException('Conflicto remoto; no se escribió ninguna nota.');
            }
            if ($current===$before && $job['estado']==='VERIFICAR') {
                throw new RuntimeException('Escritura anterior incierta. Se requiere revisión antes de reenviar.');
            }
            if ($current===$before) {
                // Persistir intención antes de cualquier escritura remota.
                $q=$this->db->prepare("UPDATE orion_moodle_grade_corrections SET estado='VERIFICAR',actualizado_at=UTC_TIMESTAMP() WHERE id=?"); $q->execute([$id]);
                $this->db->commit();
                // Esta primera ejecución es exclusivamente CLI y aislada.
                $client->writeMappedTestAssignment($map,$before,$after);
                $this->processLocked($id,$client);
                return;
            }
            $origin=$this->db->query("SELECT id FROM origenes_calificacion WHERE codigo='CORRECCION_SIGA' AND activo=1")->fetchColumn();
            if (!$origin) throw new RuntimeException('Origen de corrección ausente.');
            $q=$this->db->prepare("UPDATE calificaciones_recursos SET nota_obtenida=?,origen_calificacion_id=?,calificado_por_usuario_id=?,fecha_calificacion=NOW(),ultima_sincronizacion_at=NOW() WHERE id=?"); $q->execute([$after,$origin,$job['actor_id'],$map['calificacion_id']]);
            $q=$this->db->prepare("SELECT COALESCE(MAX(version_numero),0)+1 FROM historial_calificaciones_recursos WHERE calificacion_recurso_id=?"); $q->execute([$map['calificacion_id']]); $version=$q->fetchColumn();
            $q=$this->db->prepare("INSERT INTO historial_calificaciones_recursos (calificacion_recurso_id,version_numero,nota_anterior,nota_nueva,nota_maxima,origen_calificacion_id,motivo,cambiado_por_usuario_id) VALUES (?,?,?,?,10,?,?,?)"); $q->execute([$map['calificacion_id'],$version,$before,$after,$origin,$job['motivo'],$job['actor_id']]);
            $q=$this->db->prepare("UPDATE calificacion_moodle_snapshots SET finalgrade=?,feedback=?,hash_payload=?,recibido_at=NOW() WHERE calificacion_recurso_id=? AND recurso_moodle_mapeo_id=? AND usuario_moodle_mapeo_id=?"); $q->execute([$after,$remote['gradebook']['feedback']??null,hash('sha256',json_encode($remote['gradebook'],JSON_THROW_ON_ERROR)),$map['calificacion_id'],$map['recurso_mapeo'],$map['usuario_mapeo']]);
            $q=$this->db->prepare("UPDATE orion_moodle_grade_corrections SET estado='COMPLETADO',actualizado_at=UTC_TIMESTAMP() WHERE id=?"); $q->execute([$id]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function cancelPending(int $id,int $actor,string $reason): void
    {
        $reason=trim($reason);
        if ($actor<1 || $reason==='' || mb_strlen($reason)>500) throw new RuntimeException('Indique un motivo de cancelación válido.');
        $lock="CONCAT('orion-grades-',SHA1(DATABASE()))";
        if ((int)$this->db->query("SELECT GET_LOCK($lock,0)")->fetchColumn()!==1) throw new RuntimeException('Existe otra sincronización en ejecución.');
        try {
            $q=$this->db->prepare("UPDATE orion_moodle_grade_corrections SET estado='CANCELADO',resuelto_por=?,motivo_resolucion=?,resuelto_at=UTC_TIMESTAMP(),actualizado_at=UTC_TIMESTAMP() WHERE id=? AND seccion_id=2257 AND calificacion_id=126593 AND estado='PENDIENTE'");
            $q->execute([$actor,$reason,$id]);
            if ($q->rowCount()!==1) throw new RuntimeException('Solo se permite cancelar solicitudes pendientes sin escritura iniciada.');
        } finally {
            $this->db->query("SELECT RELEASE_LOCK($lock)");
        }
    }

    public function acceptRemoteTest(int $id,int $actor,string $reason,MoodleRestClient $client,?string $confirmed=null): void
    {
        $reason=trim($reason);
        if ($actor<1 || $reason==='' || mb_strlen($reason)>500) throw new RuntimeException('Indique un motivo válido.');
        $lock="CONCAT('orion-grades-',SHA1(DATABASE()))";
        if ((int)$this->db->query("SELECT GET_LOCK($lock,0)")->fetchColumn()!==1) throw new RuntimeException('Existe otra sincronización en ejecución.');
        try {
            $this->db->beginTransaction();
            if (!$this->db->query("SELECT id FROM secciones WHERE id=2257 AND codigo='ORION-TEST-NOTAS' AND activo=1 AND deleted_at IS NULL AND (fecha_cierre IS NULL OR fecha_cierre>NOW()) FOR UPDATE")->fetchColumn()) throw new RuntimeException('Sección no disponible.');
            $q=$this->db->prepare("SELECT * FROM orion_moodle_grade_corrections WHERE id=? AND seccion_id=2257 AND calificacion_id=126593 AND estado='CONFLICTO' FOR UPDATE");
            $q->execute([$id]); $job=$q->fetch(PDO::FETCH_ASSOC);
            if (!$job) throw new RuntimeException('Conflicto no disponible.');
            $q=$this->db->prepare("SELECT c.id FROM calificaciones_recursos c JOIN estados_calificacion_recurso e ON e.id=c.estado_calificacion_id JOIN origenes_calificacion o ON o.id=c.origen_calificacion_id JOIN recursos_evaluables r ON r.id=c.recurso_id JOIN calificacion_moodle_snapshots sn ON sn.calificacion_recurso_id=c.id AND sn.recurso_moodle_mapeo_id=1 AND sn.usuario_moodle_mapeo_id=2 AND sn.finalgrade=c.nota_obtenida JOIN recurso_moodle_mapeos rm ON rm.id=1 AND rm.recurso_evaluable_id=r.id AND rm.activo=1 AND rm.moodle_grade_item_id=7826 AND rm.moodle_instance_id=3235 AND rm.moodle_course_module_id=16749 JOIN curso_moodle_mapeos cm ON cm.id=rm.curso_moodle_mapeo_id AND cm.seccion_id=2257 AND cm.moodle_course_id=316 AND cm.visible=0 AND cm.activo=1 WHERE c.id=126593 AND c.recurso_id=15502 AND c.matricula_asignatura_id=16785 AND r.seccion_id=2257 AND r.activo=1 AND r.deleted_at IS NULL AND c.nota_obtenida=? AND c.nota_maxima=10 AND e.codigo='REGISTRADA' AND e.es_oficial=0 AND c.protegida_correccion_oficial=0 AND o.codigo IN ('MOODLE','CORRECCION_SIGA') AND NOT EXISTS (SELECT 1 FROM recurso_parametro_evaluacion rp JOIN parametros_evaluacion p ON p.id=rp.parametro_evaluacion_id JOIN cierres_parciales_seccion cp ON cp.seccion_id=rp.seccion_id AND cp.parcial_id=p.parcial_id JOIN estados_cierre_parcial ec ON ec.id=cp.estado_cierre_id WHERE rp.recurso_id=r.id AND ec.permite_cambios_ordinarios=0) FOR UPDATE");
            $q->execute([$job['nota_anterior']]);
            if (count($q->fetchAll(PDO::FETCH_COLUMN))!==1) throw new RuntimeException('Estado local incompatible.');

            $before=(float)$job['nota_anterior'];
            $remote=$client->correctTestAssignment($before,(float)$job['nota_nueva'],false);
            $after=(float)$remote['assignment']['grade'];
            if (!is_finite($after) || $after<0 || $after>10) throw new RuntimeException('Nota remota inválida.');
            if ($confirmed!==null && (!preg_match('/^(?:[0-9](?:\.[0-9]{1,4})?|10(?:\.0{1,4})?)$/D',$confirmed) || (float)$confirmed!==$after)) throw new RuntimeException('La nota Moodle no coincide con la confirmada. Revise la tarea.');
            $origin=$this->db->query("SELECT id FROM origenes_calificacion WHERE codigo='MOODLE' AND activo=1")->fetchColumn();
            if (!$origin) throw new RuntimeException('Origen Moodle ausente.');
            $q=$this->db->prepare("UPDATE calificaciones_recursos SET nota_obtenida=?,origen_calificacion_id=?,calificado_por_usuario_id=?,fecha_calificacion=NOW(),ultima_sincronizacion_at=NOW() WHERE id=126593");
            $q->execute([$after,$origin,$actor]);
            if ($before!==$after) {
                $version=$this->db->query("SELECT COALESCE(MAX(version_numero),0)+1 FROM historial_calificaciones_recursos WHERE calificacion_recurso_id=126593")->fetchColumn();
                $q=$this->db->prepare("INSERT INTO historial_calificaciones_recursos (calificacion_recurso_id,version_numero,nota_anterior,nota_nueva,nota_maxima,origen_calificacion_id,motivo,cambiado_por_usuario_id) VALUES (126593,?,?,?,10,?,?,?)");
                $q->execute([$version,$before,$after,$origin,$reason,$actor]);
            }
            $q=$this->db->prepare("UPDATE calificacion_moodle_snapshots SET finalgrade=?,feedback=?,hash_payload=?,recibido_at=NOW() WHERE calificacion_recurso_id=126593 AND recurso_moodle_mapeo_id=1 AND usuario_moodle_mapeo_id=2");
            $q->execute([$after,$remote['gradebook']['feedback']??null,hash('sha256',json_encode($remote['gradebook'],JSON_THROW_ON_ERROR))]);
            $q=$this->db->prepare("UPDATE orion_moodle_grade_corrections SET estado='RESUELTO_MOODLE',resuelto_por=?,motivo_resolucion=?,resuelto_at=UTC_TIMESTAMP(),actualizado_at=UTC_TIMESTAMP() WHERE id=?");
            $q->execute([$actor,$reason,$id]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        } finally {
            $this->db->query("SELECT RELEASE_LOCK($lock)");
        }
    }
}
