<?php
declare(strict_types=1);
namespace App\Repositories;
use PDO;
use RuntimeException;

final class PartialClosureRepository
{
    public function __construct(private PDO $db) {}
    public function rows(int $section): array
    {
        $q=$this->db->prepare("SELECT p.id,p.nombre,p.ponderacion_nota_final,COALESCE(e.codigo,'ABIERTO') AS estado,COALESCE(e.permite_cambios_ordinarios,1) AS editable,c.fecha_cierre,c.observacion FROM seccion_esquema_evaluacion se JOIN parciales_evaluacion p ON p.esquema_version_id=se.esquema_version_id AND p.activo=1 LEFT JOIN cierres_parciales_seccion c ON c.seccion_id=se.seccion_id AND c.parcial_id=p.id LEFT JOIN estados_cierre_parcial e ON e.id=c.estado_cierre_id WHERE se.seccion_id=? ORDER BY p.orden_visual");
        $q->execute([$section]); return $q->fetchAll(PDO::FETCH_ASSOC);
    }
    public function change(int $section,int $partial,int $actor,bool $reopen,string $reason): void
    {
        $reason=trim($reason);
        if ($section!==2257 || $partial<1 || $actor<1 || $reason==='' || mb_strlen($reason)>255) throw new RuntimeException('Cierre piloto: indique un motivo válido de hasta 255 caracteres.');
        $lock="CONCAT('orion-grades-',SHA1(DATABASE()))";
        if ((int)$this->db->query("SELECT GET_LOCK($lock,0)")->fetchColumn()!==1) throw new RuntimeException('Sincronización en curso. Intente nuevamente.');
        try {
            $this->db->beginTransaction();
            $q=$this->db->prepare("SELECT id FROM secciones WHERE id=? AND codigo='ORION-TEST-NOTAS' AND activo=1 AND deleted_at IS NULL FOR UPDATE");
            $q->execute([$section]); if(!$q->fetchColumn()) throw new RuntimeException('Sección piloto no disponible.');
            if($reopen) {
                $q=$this->db->prepare("SELECT 1 FROM resultados_finales_asignatura r JOIN matricula_asignaturas ma ON ma.id=r.matricula_asignatura_id WHERE ma.seccion_id=? LIMIT 1");
                $q->execute([$section]); if($q->fetchColumn()) throw new RuntimeException('Existe resultado final. Requiere procedimiento de rectificación oficial.');
            }
            $q=$this->db->prepare("SELECT p.ponderacion_nota_final FROM seccion_esquema_evaluacion se JOIN parciales_evaluacion p ON p.esquema_version_id=se.esquema_version_id AND p.activo=1 WHERE se.seccion_id=? AND se.bloqueado=1 AND p.id=? FOR UPDATE");
            $q->execute([$section,$partial]); $partialWeight=$q->fetchColumn(); if($partialWeight===false) throw new RuntimeException('Parcial ajeno al esquema bloqueado.');
            $q=$this->db->prepare("SELECT c.id,c.estado_cierre_id,e.codigo FROM cierres_parciales_seccion c JOIN estados_cierre_parcial e ON e.id=c.estado_cierre_id WHERE c.seccion_id=? AND c.parcial_id=? FOR UPDATE");
            $q->execute([$section,$partial]); $old=$q->fetch(PDO::FETCH_ASSOC);
            if ($reopen ? (!$old || $old['codigo']!=='CERRADO') : ($old && !in_array($old['codigo'],['ABIERTO','REABIERTO'],true))) throw new RuntimeException('Transición de cierre no permitida.');
            if (!$reopen) {
                $q=$this->db->prepare("SELECT COUNT(*) FROM orion_moodle_grade_corrections WHERE seccion_id=? AND estado IN ('PENDIENTE','VERIFICAR','CONFLICTO')");
                $q->execute([$section]); if((int)$q->fetchColumn()) throw new RuntimeException('Existen correcciones pendientes en la sección.');
                $q=$this->db->prepare("SELECT p.id,p.ponderacion_parcial,r.id AS recurso FROM parametros_evaluacion p LEFT JOIN recurso_parametro_evaluacion rp ON rp.parametro_evaluacion_id=p.id AND rp.seccion_id=? LEFT JOIN recursos_evaluables r ON r.id=rp.recurso_id AND r.seccion_id=rp.seccion_id AND r.activo=1 AND r.deleted_at IS NULL AND r.calificacion_maxima=10 AND EXISTS(SELECT 1 FROM estados_recurso_evaluable er WHERE er.id=r.estado_recurso_id AND er.codigo='ACTIVO') WHERE p.parcial_id=? AND p.activo=1");
                $q->execute([$section,$partial]); $params=$q->fetchAll(PDO::FETCH_ASSOC);
                $weight=0; $resources=[];
                foreach($params as $p) {
                    if(!$p['recurso']) throw new RuntimeException('Faltan recursos activos.');
                    $weight+=(int)round((float)$p['ponderacion_parcial']*100);
                    $resources[]=(int)$p['recurso'];
                }
                if(!$resources || $weight!==10000 || count(array_unique($resources))!==count($resources)) throw new RuntimeException('Ponderación o recursos inválidos.');
                $repo=new GradebookRepository($this->db);
                $students=$repo->enrollmentRows($section);
                if(!$students) throw new RuntimeException('No existen estudiantes habilitados.');
                $grades=[]; foreach($repo->gradeRows($section) as $g) $grades[$g['matricula_asignatura_id']][$g['recurso_id']]=$g;
                $missing=0;
                foreach($students as $s) foreach($resources as $r) {
                    $g=$grades[$s['matricula_asignatura_id']][$r]??null;
                    if(!$g || $g['nota_obtenida']===null || $g['estado']!=='REGISTRADA' || (float)$g['nota_maxima']!==10.0 || (float)$g['nota_obtenida']<0 || (float)$g['nota_obtenida']>10) $missing++;
                }
                if($missing) throw new RuntimeException('No se puede cerrar: '.$missing.' calificaciones faltantes o inválidas.');
                $save=$this->db->prepare("INSERT INTO resultados_parciales_estudiante(matricula_asignatura_id,parcial_id,nota_parcial,aporte_nota_final,completo,oficial,calculado_at,oficializado_at,oficializado_por_usuario_id) VALUES (?,?,?,?,1,1,NOW(),NOW(),?) ON DUPLICATE KEY UPDATE nota_parcial=VALUES(nota_parcial),aporte_nota_final=VALUES(aporte_nota_final),completo=1,oficial=1,calculado_at=NOW(),oficializado_at=NOW(),oficializado_por_usuario_id=VALUES(oficializado_por_usuario_id)");
                foreach($students as $s) {
                    $total=0;
                    foreach($params as $p) $total+=(float)$grades[$s['matricula_asignatura_id']][$p['recurso']]['nota_obtenida']*(float)$p['ponderacion_parcial']/100;
                    $note=round($total,2,PHP_ROUND_HALF_UP);
                    $save->execute([$s['matricula_asignatura_id'],$partial,$note,round($note*(float)$partialWeight/100,4,PHP_ROUND_HALF_UP),$actor]);
                }
            }
            $q=$this->db->prepare("SELECT id FROM estados_cierre_parcial WHERE codigo=? AND activo=1 AND permite_cambios_ordinarios=?");
            $q->execute([$reopen?'REABIERTO':'CERRADO',$reopen?1:0]); $state=$q->fetchColumn();
            if(!$state) throw new RuntimeException('Catálogo de cierre incompleto.');
            if($old) {
                $sql=$reopen?"UPDATE cierres_parciales_seccion SET estado_cierre_id=?,fecha_apertura=NOW(),reabierto_por_usuario_id=?,observacion=? WHERE id=?":"UPDATE cierres_parciales_seccion SET estado_cierre_id=?,fecha_cierre=NOW(),cerrado_por_usuario_id=?,observacion=? WHERE id=?";
                $this->db->prepare($sql)->execute([$state,$actor,$reason,$old['id']]); $id=$old['id'];
            } else {
                $this->db->prepare("INSERT INTO cierres_parciales_seccion(seccion_id,parcial_id,estado_cierre_id,fecha_cierre,cerrado_por_usuario_id,observacion) VALUES (?,?,?,NOW(),?,?)")->execute([$section,$partial,$state,$actor,$reason]); $id=$this->db->lastInsertId();
            }
            $this->db->prepare("INSERT INTO historial_cierre_parcial(cierre_parcial_seccion_id,estado_anterior_id,estado_nuevo_id,motivo,cambiado_por_usuario_id) VALUES (?,?,?,?,?)")->execute([$id,$old['estado_cierre_id']??null,$state,$reason,$actor]);
            if($reopen) {
                $this->db->prepare("UPDATE resultados_parciales_estudiante r JOIN matricula_asignaturas ma ON ma.id=r.matricula_asignatura_id SET r.oficial=0,r.completo=0,r.oficializado_at=NULL,r.oficializado_por_usuario_id=NULL WHERE ma.seccion_id=? AND r.parcial_id=?")->execute([$section,$partial]);
            }
            $this->db->commit();
        } finally {
            if($this->db->inTransaction()) $this->db->rollBack();
            $this->db->query("SELECT RELEASE_LOCK($lock)");
        }
    }
}
