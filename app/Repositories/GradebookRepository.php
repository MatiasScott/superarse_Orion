<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;
use RuntimeException;
use InvalidArgumentException;

final class GradebookRepository
{
    public function __construct(private PDO $db) {}

    public function parameters(int $section): array
    {
        $q=$this->db->prepare("SELECT p.id,p.nombre,p.ponderacion_parcial,pa.nombre AS parcial,pa.id AS parcial_id,r.id AS recurso_id,r.nombre AS recurso, EXISTS (SELECT 1 FROM recurso_moodle_mapeos rm WHERE rm.recurso_evaluable_id=r.id AND rm.activo=1) AS vinculado_moodle
            FROM seccion_esquema_evaluacion se
            JOIN parciales_evaluacion pa ON pa.esquema_version_id=se.esquema_version_id AND pa.activo=1
            JOIN parametros_evaluacion p ON p.parcial_id=pa.id AND p.activo=1
            LEFT JOIN recurso_parametro_evaluacion rp ON rp.seccion_id=se.seccion_id AND rp.parametro_evaluacion_id=p.id
            LEFT JOIN recursos_evaluables r ON r.id=rp.recurso_id
            WHERE se.seccion_id=? ORDER BY pa.orden_visual,p.orden_visual");
        $q->execute([$section]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createPendingResources(int $section,int $actor): int
    {
        $count=0;
        foreach($this->parameters($section) as $p) {
            if(!$p['recurso_id']) {
                $this->createResource($section,(int)$p['id'],(string)$p['nombre'],$actor);
                $count++;
            }
        }
        return $count;
    }

    public function createResource(int $section,int $parameter,string $name,int $actor): int
    {
        $name=trim($name);
        if($section<=0 || $parameter<=0 || $actor<=0 || $name==='' || mb_strlen($name)>255)
            throw new InvalidArgumentException('Datos del recurso inválidos.');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("SELECT s.id FROM secciones s JOIN estados_seccion es ON es.id=s.estado_seccion_id
                JOIN ofertas_academicas o ON o.id=s.oferta_academica_id
                WHERE s.id=? AND s.activo=1 AND s.deleted_at IS NULL AND o.activo=1
                AND es.codigo IN ('ABIERTA','EN_CURSO','BORRADOR')
                AND (s.fecha_cierre IS NULL OR s.fecha_cierre>NOW()) FOR UPDATE");
            $q->execute([$section]);
            if(!$q->fetchColumn()) throw new RuntimeException('Sección no disponible para evaluación.');
            $q=$this->db->prepare("SELECT pa.id FROM seccion_esquema_evaluacion se
                JOIN parciales_evaluacion pa ON pa.esquema_version_id=se.esquema_version_id AND pa.activo=1
                JOIN parametros_evaluacion p ON p.parcial_id=pa.id AND p.activo=1
                WHERE se.seccion_id=? AND p.id=? AND se.bloqueado=1 FOR UPDATE");
            $q->execute([$section,$parameter]);
            $partial=$q->fetchColumn();
            if(!$partial) throw new RuntimeException('Parámetro ajeno al esquema asignado.');
            $q=$this->db->prepare("SELECT c.id FROM cierres_parciales_seccion c JOIN estados_cierre_parcial e ON e.id=c.estado_cierre_id
                WHERE c.seccion_id=? AND c.parcial_id=? AND e.permite_cambios_ordinarios=0 FOR UPDATE");
            $q->execute([$section,$partial]);
            if($q->fetchColumn()) throw new RuntimeException('Parcial cerrado.');
            $q=$this->db->prepare("SELECT id FROM recurso_parametro_evaluacion WHERE seccion_id=? AND parametro_evaluacion_id=? FOR UPDATE");
            $q->execute([$section,$parameter]);
            if($q->fetchColumn()) throw new RuntimeException('El parámetro ya tiene un recurso.');
            $q=$this->db->prepare("INSERT INTO recursos_evaluables (seccion_id,tipo_recurso_id,origen_recurso_id,estado_recurso_id,nombre,calificacion_maxima)
                SELECT ?,t.id,o.id,e.id,?,10 FROM tipos_recurso_evaluable t
                CROSS JOIN origenes_recurso_evaluable o CROSS JOIN estados_recurso_evaluable e
                WHERE t.codigo='OTRO_EVALUABLE' AND o.codigo='SIGA' AND e.codigo='ACTIVO'");
            $q->execute([$section,$name]);
            if($q->rowCount()!==1) throw new RuntimeException('Catálogos de recursos incompletos.');
            $id=(int)$this->db->lastInsertId();
            $q=$this->db->prepare("INSERT INTO recurso_parametro_evaluacion (seccion_id,recurso_id,parametro_evaluacion_id,vinculado_por_usuario_id) VALUES (?,?,?,?)");
            $q->execute([$section,$id,$parameter,$actor]);
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function enrollmentRows(int $section): array
    {
        $q=$this->db->prepare("SELECT ma.id AS matricula_asignatura_id,m.numero_matricula,m.estudiante_carrera_id, CONCAT_WS(' ',pe.primer_apellido,pe.segundo_apellido,pe.primer_nombre,pe.segundo_nombre) AS estudiante
            FROM matricula_asignaturas ma JOIN matriculas m ON m.id=ma.matricula_id
            JOIN estudiante_carreras ec ON ec.id=m.estudiante_carrera_id
            JOIN estudiantes e ON e.id=ec.estudiante_id
            JOIN personas pe ON pe.id=e.persona_id
            JOIN estados_matricula em ON em.id=m.estado_matricula_id
            JOIN estados_matricula_asignatura ema ON ema.id=ma.estado_matricula_asignatura_id
            WHERE ma.seccion_id=? AND ma.activo=1 AND m.activo=1 AND em.permite_cursar=1
            AND ema.codigo IN ('MATRICULADA','EN_CURSO') ORDER BY estudiante,m.numero_matricula");
        $q->execute([$section]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function gradeRows(int $section): array
    {
        $q=$this->db->prepare("SELECT c.recurso_id,c.matricula_asignatura_id,c.nota_obtenida,c.nota_maxima,
            e.codigo AS estado,o.codigo AS origen,c.protegida_correccion_oficial
            FROM calificaciones_recursos c JOIN recursos_evaluables r ON r.id=c.recurso_id
            JOIN matricula_asignaturas ma ON ma.id=c.matricula_asignatura_id
            JOIN estados_calificacion_recurso e ON e.id=c.estado_calificacion_id
            JOIN origenes_calificacion o ON o.id=c.origen_calificacion_id
            WHERE r.seccion_id=? AND ma.seccion_id=?");
        $q->execute([$section,$section]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function officialPartials(int $section): array
    {
        $q=$this->db->prepare("SELECT r.matricula_asignatura_id,r.parcial_id,r.nota_parcial,r.aporte_nota_final FROM resultados_parciales_estudiante r JOIN matricula_asignaturas ma ON ma.id=r.matricula_asignatura_id JOIN seccion_esquema_evaluacion se ON se.seccion_id=ma.seccion_id AND se.bloqueado=1 JOIN parciales_evaluacion p ON p.id=r.parcial_id AND p.esquema_version_id=se.esquema_version_id AND p.activo=1 JOIN cierres_parciales_seccion c ON c.seccion_id=ma.seccion_id AND c.parcial_id=p.id JOIN estados_cierre_parcial e ON e.id=c.estado_cierre_id AND e.codigo='CERRADO' WHERE ma.seccion_id=? AND r.oficial=1 AND r.completo=1 AND r.nota_parcial IS NOT NULL AND r.aporte_nota_final IS NOT NULL");
        $q->execute([$section]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function historyRows(int $section): array
    {
        $q=$this->db->prepare("SELECT c.recurso_id,c.matricula_asignatura_id,h.version_numero,h.nota_anterior,h.nota_nueva,h.nota_maxima,h.motivo,h.changed_at,h.cambiado_por_usuario_id,o.nombre AS origen,CONCAT_WS(' ',p.primer_apellido,p.segundo_apellido,p.primer_nombre,p.segundo_nombre) AS usuario
            FROM historial_calificaciones_recursos h JOIN calificaciones_recursos c ON c.id=h.calificacion_recurso_id
            JOIN recursos_evaluables r ON r.id=c.recurso_id JOIN matricula_asignaturas ma ON ma.id=c.matricula_asignatura_id
            JOIN origenes_calificacion o ON o.id=h.origen_calificacion_id LEFT JOIN usuarios u ON u.id=h.cambiado_por_usuario_id LEFT JOIN personas p ON p.id=u.persona_id
            WHERE r.seccion_id=? AND ma.seccion_id=? ORDER BY h.version_numero DESC");
        $q->execute([$section,$section]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function saveGrades(int $section,array $entries,int $actor,string $reason, bool $canRegister=false, bool $canModify=false): int
    {
        if($section<=0 || $actor<=0 || count($entries)>2000 || mb_strlen($reason)>500)
            throw new InvalidArgumentException('Datos de calificación inválidos.');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("SELECT s.id FROM secciones s JOIN estados_seccion es ON es.id=s.estado_seccion_id JOIN ofertas_academicas o ON o.id=s.oferta_academica_id WHERE s.id=? AND s.activo=1 AND s.deleted_at IS NULL AND o.activo=1 AND es.codigo IN ('ABIERTA','EN_CURSO','BORRADOR') AND (s.fecha_cierre IS NULL OR s.fecha_cierre>NOW()) FOR UPDATE");
            $q->execute([$section]);
            if(!$q->fetchColumn()) throw new RuntimeException('Sección no disponible.');
            $catalog=$this->db->query("SELECT e.id AS estado,o.id AS origen FROM estados_calificacion_recurso e CROSS JOIN origenes_calificacion o WHERE e.codigo='REGISTRADA' AND e.activo=1 AND e.es_oficial=0 AND o.codigo='ORION' AND o.activo=1")->fetch(PDO::FETCH_ASSOC);
            if(!$catalog) throw new RuntimeException('Catálogos de calificación incompletos.');
            $valid=$this->db->prepare("SELECT r.id FROM recursos_evaluables r JOIN estados_recurso_evaluable er ON er.id=r.estado_recurso_id JOIN origenes_recurso_evaluable ore ON ore.id=r.origen_recurso_id JOIN recurso_parametro_evaluacion rp ON rp.recurso_id=r.id AND rp.seccion_id=r.seccion_id JOIN parametros_evaluacion p ON p.id=rp.parametro_evaluacion_id AND p.activo=1 JOIN parciales_evaluacion pa ON pa.id=p.parcial_id AND pa.activo=1 JOIN seccion_esquema_evaluacion se ON se.seccion_id=r.seccion_id AND se.esquema_version_id=pa.esquema_version_id AND se.bloqueado=1 JOIN matricula_asignaturas ma ON ma.seccion_id=r.seccion_id JOIN matriculas m ON m.id=ma.matricula_id JOIN estados_matricula em ON em.id=m.estado_matricula_id JOIN estados_matricula_asignatura ema ON ema.id=ma.estado_matricula_asignatura_id WHERE r.seccion_id=? AND r.id=? AND ma.id=? AND r.calificacion_maxima=10 AND er.codigo='ACTIVO' AND ore.codigo='SIGA' AND r.activo=1 AND r.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM recurso_moodle_mapeos rm WHERE rm.recurso_evaluable_id=r.id AND rm.activo=1) AND ma.activo=1 AND m.activo=1 AND em.permite_cursar=1 AND ema.codigo IN ('MATRICULADA','EN_CURSO') AND NOT EXISTS (SELECT 1 FROM cierres_parciales_seccion cp JOIN estados_cierre_parcial ec ON ec.id=cp.estado_cierre_id WHERE cp.seccion_id=r.seccion_id AND cp.parcial_id=pa.id AND ec.permite_cambios_ordinarios=0) FOR UPDATE");
            $read=$this->db->prepare("SELECT c.*,e.codigo,e.es_oficial,o.codigo AS origen FROM calificaciones_recursos c JOIN estados_calificacion_recurso e ON e.id=c.estado_calificacion_id JOIN origenes_calificacion o ON o.id=c.origen_calificacion_id WHERE c.recurso_id=? AND c.matricula_asignatura_id=? FOR UPDATE");
            $count=0;
            foreach($entries as $entry) {
                $resource=(int)($entry['resource']??0); $enrollment=(int)($entry['enrollment']??0);
                $raw=$entry['note']??null;
                if($raw===null || $raw==='') continue;
                if(!is_scalar($raw) || !preg_match('/^(?:[0-9](?:\.[0-9]{1,4})?|10(?:\.0{1,4})?)$/D',(string)$raw)) throw new InvalidArgumentException('Nota inválida: use 0 a 10.');
                $note=(float)$raw;
                $valid->execute([$section,$resource,$enrollment]);
                if(!$valid->fetchColumn()) throw new RuntimeException('Recurso o matrícula no habilitados, o parcial cerrado.');
                $read->execute([$resource,$enrollment]); $old=$read->fetch(PDO::FETCH_ASSOC);
                if($old && ($old['es_oficial'] || $old['protegida_correccion_oficial'] || $old['codigo']!=='REGISTRADA' || $old['origen']!=='ORION' || (float)$old['nota_maxima']!==10.0)) throw new RuntimeException('Calificación protegida o de otro origen.');
                if($old && $old['nota_obtenida']!==null && (float)$old['nota_obtenida']===$note) continue;
                if(($old && !$canModify) || (!$old && !$canRegister)) throw new RuntimeException('No tienes permiso para esta operación de calificación.');
                if($old && trim($reason)==='') throw new InvalidArgumentException('Indique el motivo de modificación.');
                if($old) {
                    $id=(int)$old['id'];
                    $q=$this->db->prepare("UPDATE calificaciones_recursos SET nota_obtenida=?,fecha_calificacion=NOW(),calificado_por_usuario_id=? WHERE id=?");
                    $q->execute([$note,$actor,$id]);
                } else {
                    $q=$this->db->prepare("INSERT INTO calificaciones_recursos (recurso_id,matricula_asignatura_id,estado_calificacion_id,origen_calificacion_id,nota_obtenida,nota_maxima,fecha_calificacion,calificado_por_usuario_id) VALUES (?,?,?,?,?,10,NOW(),?)");
                    $q->execute([$resource,$enrollment,$catalog['estado'],$catalog['origen'],$note,$actor]);
                    $id=(int)$this->db->lastInsertId();
                }
                $q=$this->db->prepare("SELECT COALESCE(MAX(version_numero),0)+1 FROM historial_calificaciones_recursos WHERE calificacion_recurso_id=?");
                $q->execute([$id]); $version=(int)$q->fetchColumn();
                $q=$this->db->prepare("INSERT INTO historial_calificaciones_recursos (calificacion_recurso_id,version_numero,nota_anterior,nota_nueva,nota_maxima,origen_calificacion_id,motivo,cambiado_por_usuario_id) VALUES (?,?,?,?,10,?,?,?)");
                $q->execute([$id,$version,$old?$old['nota_obtenida']:null,$note,$catalog['origen'],$old?trim($reason):'Registro inicial',$actor]);
                $count++;
            }
            $this->db->commit();
            return $count;
        } catch (\Throwable $e) {
            if($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }
}
