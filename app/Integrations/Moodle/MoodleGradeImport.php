<?php
declare(strict_types=1);
namespace App\Integrations\Moodle;

use PDO;
use RuntimeException;

/** Primera prueba aislada: no escribe en Moodle ni modifica notas oficiales. */
final class MoodleGradeImport
{
    public function __construct(private PDO $db, private MoodleRestClient $client) {}

    /** Importación por sección, exclusivamente sobre mapeos explícitos de la instancia configurada. */
    public function importSection(int $section, int $actor): array
    {
        if ($section<1 || $actor<1) throw new RuntimeException('Sección o usuario inválido.');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("SELECT id FROM secciones WHERE id=? AND activo=1 AND deleted_at IS NULL AND (fecha_cierre IS NULL OR fecha_cierre>NOW()) FOR UPDATE");
            $q->execute([$section]);
            if (!$q->fetchColumn()) throw new RuntimeException('Sección no disponible.');
            $q=$this->db->prepare("SELECT r.id recurso, rm.id recurso_mapeo, um.id usuario_mapeo, ma.id enrollment, cm.moodle_course_id course, um.moodle_user_id userid, rm.moodle_grade_item_id item, rm.moodle_course_module_id cmid, rm.moodle_instance_id activity, rm.modulo_moodle module
                FROM recurso_moodle_mapeos rm
                JOIN recursos_evaluables r ON r.id=rm.recurso_evaluable_id
                JOIN curso_moodle_mapeos cm ON cm.id=rm.curso_moodle_mapeo_id AND cm.instancia_moodle_id=rm.instancia_moodle_id
                JOIN secciones s ON s.id=cm.seccion_id AND s.id=r.seccion_id
                JOIN matricula_moodle_mapeos mm ON mm.curso_moodle_mapeo_id=cm.id AND mm.instancia_moodle_id=cm.instancia_moodle_id
                JOIN usuario_moodle_mapeos um ON um.id=mm.usuario_moodle_mapeo_id AND um.instancia_moodle_id=mm.instancia_moodle_id
                JOIN matricula_asignaturas ma ON ma.id=mm.matricula_asignatura_id AND ma.seccion_id=s.id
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
                WHERE s.id=? AND cm.instancia_moodle_id=1 AND cm.activo=1 AND rm.activo=1
                AND r.activo=1 AND r.deleted_at IS NULL AND r.calificacion_maxima=10
                AND ma.activo=1 AND m.activo=1 AND em.permite_cursar=1 AND ema.codigo IN ('MATRICULADA','EN_CURSO')
                AND mm.activo=1 AND mm.estado_matricula_moodle_id=2 AND mm.rol_moodle_id=1
                AND um.finalidad='ACADEMICA' AND um.activo=1 AND um.suspendido=0
                AND NOT EXISTS (SELECT 1 FROM cierres_parciales_seccion cp JOIN estados_cierre_parcial ec ON ec.id=cp.estado_cierre_id WHERE cp.seccion_id=s.id AND cp.parcial_id=pa.id AND ec.permite_cambios_ordinarios=0) FOR UPDATE");
            $q->execute([$section]); $maps=$q->fetchAll(PDO::FETCH_ASSOC);
            if (!$maps) throw new RuntimeException('No hay mapeos académicos habilitados para importar.');
            if (count($maps)>2000) throw new RuntimeException('Sección excede el límite de importación interactiva.');
            $catalog=$this->db->query("SELECT e.id estado,o.id origen FROM estados_calificacion_recurso e CROSS JOIN origenes_calificacion o WHERE e.codigo='REGISTRADA' AND e.activo=1 AND e.es_oficial=0 AND o.codigo='MOODLE' AND o.activo=1")->fetch(PDO::FETCH_ASSOC);
            if (!$catalog) throw new RuntimeException('Catálogos incompletos.');
            $cache=[]; $seen=[]; $stats=['nuevas'=>0,'actualizadas'=>0,'sin_cambios'=>0,'omitidas'=>0,'conflictos'=>0];
            foreach ($maps as $map) {
                $key=$map['course'].':'.$map['userid'];
                $cell=$map['resource']??$map['recurso']; $pair=$cell.':'.$map['enrollment'];
                if (isset($seen[$pair])) throw new RuntimeException('Mapeo duplicado.');
                $seen[$pair]=true;
                if (!isset($cache[$key])) {
                    $response=$this->client->userGradeItems((int)$map['course'],(int)$map['userid']);
                    if (!empty($response['warnings'])) throw new RuntimeException('Advertencias Moodle; importación cancelada.');
                    $cache[$key]=$response['usergrades'];
                }
                $matches=[];
                foreach ($cache[$key] as $u) {
                    if ((int)$u['courseid']!==(int)$map['course'] || (int)$u['userid']!==(int)$map['userid']) continue;
                    foreach ($u['gradeitems'] as $g) {
                        if ((int)$g['id']===(int)$map['item'] && (int)($g['cmid']??0)===(int)$map['cmid'] && (int)($g['iteminstance']??0)===(int)$map['activity'] && ($g['itemtype']??'')==='mod' && ($g['itemmodule']??'')===$map['module']) $matches[]=$g;
                    }
                }
                if (count($matches)!==1) { $stats['conflictos']++; continue; }
                $g=$matches[0];
                if (!isset($g['graderaw'])) { $stats['omitidas']++; continue; }
                if (!is_numeric($g['graderaw']) || (float)$g['graderaw']<0 || (float)$g['graderaw']>10 || (float)$g['grademax']!==10.0 || (float)$g['grademin']!==0.0 || !empty($g['gradeneedsupdate'])) { $stats['conflictos']++; continue; }
                $note=number_format((float)$g['graderaw'],4,'.','');
                $q=$this->db->prepare("SELECT c.*,e.codigo estado,e.es_oficial,o.codigo origen FROM calificaciones_recursos c JOIN estados_calificacion_recurso e ON e.id=c.estado_calificacion_id JOIN origenes_calificacion o ON o.id=c.origen_calificacion_id WHERE c.recurso_id=? AND c.matricula_asignatura_id=? FOR UPDATE");
                $q->execute([$cell,$map['enrollment']]); $old=$q->fetch(PDO::FETCH_ASSOC);
                $q=$this->db->prepare("SELECT * FROM calificacion_moodle_snapshots WHERE instancia_moodle_id=1 AND recurso_moodle_mapeo_id=? AND usuario_moodle_mapeo_id=? FOR UPDATE");
                $q->execute([$map['recurso_mapeo'],$map['usuario_mapeo']]); $snap=$q->fetch(PDO::FETCH_ASSOC);
                if ($old && ($old['es_oficial'] || $old['protegida_correccion_oficial'] || $old['estado']!=='REGISTRADA' || !in_array($old['origen'],['MOODLE','CORRECCION_SIGA'],true) || (float)$old['nota_maxima']!==10.0 || $old['nota_obtenida']===null || !$snap || (int)$snap['calificacion_recurso_id']!==(int)$old['id'] || $snap['finalgrade']===null || (float)$snap['finalgrade']!==(float)$old['nota_obtenida'])) { $stats['conflictos']++; continue; }
                if ($old) {
                    $pending=$this->db->prepare("SELECT id FROM orion_moodle_grade_corrections WHERE pendiente_id=? FOR UPDATE");
                    $pending->execute([$old['id']]);
                    if ($pending->fetchColumn()) { $stats['omitidas']++; continue; }
                }
                if (!$old && $snap) { $stats['conflictos']++; continue; }
                $changed=!$old || (float)$old['nota_obtenida']!==(float)$note;
                if ($changed && $old && $old['origen']==='CORRECCION_SIGA') { $stats['conflictos']++; continue; }
                if (!$old) {
                    $q=$this->db->prepare("INSERT INTO calificaciones_recursos (recurso_id,matricula_asignatura_id,estado_calificacion_id,origen_calificacion_id,nota_obtenida,nota_maxima,fecha_calificacion,ultima_sincronizacion_at) VALUES (?,?,?,?,?,10,NOW(),NOW())");
                    $q->execute([$cell,$map['enrollment'],$catalog['estado'],$catalog['origen'],$note]); $id=(int)$this->db->lastInsertId(); $stats['nuevas']++;
                } else {
                    $id=(int)$old['id'];
                    if ($changed) {
                        $q=$this->db->prepare("UPDATE calificaciones_recursos SET nota_obtenida=?,origen_calificacion_id=?,calificado_por_usuario_id=NULL,fecha_calificacion=NOW(),ultima_sincronizacion_at=NOW() WHERE id=?");
                        $q->execute([$note,$catalog['origen'],$id]); $stats['actualizadas']++;
                    } else { $stats['sin_cambios']++; }
                }
                if ($changed) {
                    $q=$this->db->prepare("SELECT COALESCE(MAX(version_numero),0)+1 FROM historial_calificaciones_recursos WHERE calificacion_recurso_id=?"); $q->execute([$id]); $version=(int)$q->fetchColumn();
                    $q=$this->db->prepare("INSERT INTO historial_calificaciones_recursos (calificacion_recurso_id,version_numero,nota_anterior,nota_nueva,nota_maxima,origen_calificacion_id,motivo,cambiado_por_usuario_id) VALUES (?,?,?,?,10,?,?,?)");
                    $q->execute([$id,$version,$old?$old['nota_obtenida']:null,$note,$catalog['origen'],'Sincronización desde Moodle',$actor]);
                }
                $q=$this->db->prepare("INSERT INTO calificacion_moodle_snapshots (instancia_moodle_id,recurso_moodle_mapeo_id,usuario_moodle_mapeo_id,calificacion_recurso_id,finalgrade,grademax,feedback,hash_payload) VALUES (1,?,?,?,?,10,?,?) ON DUPLICATE KEY UPDATE finalgrade=VALUES(finalgrade),feedback=VALUES(feedback),hash_payload=VALUES(hash_payload),recibido_at=NOW()");
                $q->execute([$map['recurso_mapeo'],$map['usuario_mapeo'],$id,$note,$g['feedback']??null,hash('sha256',json_encode($g,JSON_THROW_ON_ERROR))]);
            }
            $this->db->commit(); return $stats;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function importTest(int $actor, bool $reconcile = false): string
    {
        if ($actor !== 1) throw new RuntimeException('Actor de prueba inválido.');
        $this->db->beginTransaction();
        try {
            $q = $this->db->query("SELECT r.id recurso, rm.id recurso_mapeo, um.id usuario_mapeo
                FROM recurso_moodle_mapeos rm
                JOIN recursos_evaluables r ON r.id=rm.recurso_evaluable_id
                JOIN curso_moodle_mapeos cm ON cm.id=rm.curso_moodle_mapeo_id AND cm.instancia_moodle_id=rm.instancia_moodle_id
                JOIN secciones s ON s.id=cm.seccion_id AND s.id=r.seccion_id
                JOIN matricula_moodle_mapeos mm ON mm.curso_moodle_mapeo_id=cm.id AND mm.instancia_moodle_id=cm.instancia_moodle_id
                JOIN usuario_moodle_mapeos um ON um.id=mm.usuario_moodle_mapeo_id AND um.instancia_moodle_id=mm.instancia_moodle_id
                JOIN matricula_asignaturas ma ON ma.id=mm.matricula_asignatura_id AND ma.seccion_id=s.id
                JOIN matriculas m ON m.id=ma.matricula_id
                JOIN estados_matricula em ON em.id=m.estado_matricula_id
                JOIN estados_matricula_asignatura ema ON ema.id=ma.estado_matricula_asignatura_id
                JOIN estudiante_carreras ec ON ec.id=m.estudiante_carrera_id
                JOIN estudiantes e ON e.id=ec.estudiante_id
                JOIN usuarios u ON u.id=um.usuario_id AND u.persona_id=e.persona_id
                WHERE s.id=2257 AND s.codigo='ORION-TEST-NOTAS' AND s.activo=1 AND s.deleted_at IS NULL
                AND cm.moodle_course_id=316 AND cm.visible=0 AND cm.activo=1 AND cm.instancia_moodle_id=1
                AND rm.moodle_grade_item_id=7826 AND rm.moodle_course_module_id=16749 AND rm.moodle_instance_id=3235
                AND rm.activo=1 AND r.id=15502 AND r.activo=1 AND r.deleted_at IS NULL AND r.calificacion_maxima=10
                AND ma.id=16785 AND ma.activo=1 AND m.activo=1 AND em.permite_cursar=1 AND ema.codigo IN ('MATRICULADA','EN_CURSO')
                AND mm.activo=1 AND mm.estado_matricula_moodle_id=2 AND mm.rol_moodle_id=1
                AND um.moodle_user_id=620 AND um.finalidad='ACADEMICA' AND um.activo=1 AND um.suspendido=0 FOR UPDATE");
            $map=$q->fetch(PDO::FETCH_ASSOC);
            if (!$map || $q->fetch()) throw new RuntimeException('Mapeo de prueba inválido.');
            $courses=$this->client->courses();
            $verified=false;
            foreach ($courses as $course) {
                if ((int)($course['id']??0)===316 && ($course['shortname']??'')==='ORION-TEST-NOTAS' && isset($course['visible']) && (int)$course['visible']===0) $verified=true;
            }
            if (!$verified) throw new RuntimeException('Curso oculto de prueba no verificado.');
            $response=$this->client->userGradeItems(316,620);
            if (!empty($response['warnings'])) throw new RuntimeException('Moodle devolvió advertencias.');
            $item=null;
            foreach ($response['usergrades'] as $user) {
                if ((int)$user['courseid']!==316 || (int)$user['userid']!==620) continue;
                foreach ($user['gradeitems'] as $g) {
                    if ((int)$g['id']===7826 && (int)($g['cmid']??0)===16749 && ($g['itemmodule']??'')==='assign' && (int)$g['iteminstance']===3235) $item=$g;
                }
            }
            if (!$item || !isset($item['graderaw']) || !is_numeric($item['graderaw']) || (float)$item['grademax']!==10.0 || (float)$item['grademin']!==0.0 || !empty($item['gradeneedsupdate'])) throw new RuntimeException('Nota ausente o escala incompatible.');
            $grade=(float)$item['graderaw'];
            if (!is_finite($grade) || $grade<0 || $grade>10) throw new RuntimeException('Nota fuera de rango.');
            $note=number_format($grade,4,'.','');
            $q=$this->db->prepare('SELECT * FROM calificaciones_recursos WHERE recurso_id=? AND matricula_asignatura_id=16785 FOR UPDATE');
            $q->execute([$map['recurso']]);
            $old=$q->fetch(PDO::FETCH_ASSOC);
            if ($reconcile) {
                $internal=$this->client->testAssignmentGrade();
                if ((int)($internal['id']??0)!==84 || (float)($internal['grade']??-1)!==9.0 || (float)$note!==9.0 || !$old || (int)$old['id']!==126593 || (int)$old['estado_calificacion_id']!==6 || (int)$old['protegida_correccion_oficial']!==0 || (float)$old['nota_maxima']!==10.0) throw new RuntimeException('Conciliación de prueba incompatible.');
                $q=$this->db->query("SELECT COUNT(*) FROM recurso_parametro_evaluacion rp JOIN parametros_evaluacion p ON p.id=rp.parametro_evaluacion_id JOIN cierres_parciales_seccion c ON c.seccion_id=rp.seccion_id AND c.parcial_id=p.parcial_id JOIN estados_cierre_parcial e ON e.id=c.estado_cierre_id WHERE rp.recurso_id=15502 AND e.permite_cambios_ordinarios=0");
                if ((int)$q->fetchColumn()>0) throw new RuntimeException('Parcial cerrado.');
                $q=$this->db->query('SELECT finalgrade FROM calificacion_moodle_snapshots WHERE instancia_moodle_id=1 AND recurso_moodle_mapeo_id=1 AND usuario_moodle_mapeo_id=2 AND calificacion_recurso_id=126593 FOR UPDATE');
                $snapshot=$q->fetchColumn();
                if ((int)$old['origen_calificacion_id']===1 && (float)$old['nota_obtenida']===8.0 && (float)$snapshot===8.0) {
                    $q=$this->db->prepare('UPDATE calificaciones_recursos SET nota_obtenida=9,origen_calificacion_id=2,calificado_por_usuario_id=?,fecha_calificacion=NOW(),ultima_sincronizacion_at=NOW() WHERE id=126593');
                    $q->execute([$actor]);
                    $q=$this->db->prepare('INSERT INTO historial_calificaciones_recursos (calificacion_recurso_id,version_numero,nota_anterior,nota_nueva,nota_maxima,origen_calificacion_id,motivo,cambiado_por_usuario_id) VALUES (126593,2,8,9,10,2,?,?)');
                    $q->execute(['Corrección de prueba Orion verificada en tarea y libro Moodle',$actor]);
                } elseif ((int)$old['origen_calificacion_id']!==2 || (float)$old['nota_obtenida']!==9.0 || (float)$snapshot!==9.0) throw new RuntimeException('Estado local inesperado.');
                $old['nota_obtenida']=9;
                $old['origen_calificacion_id']=1; // Solo para la validación común; no cambia el origen persistido.
            }
            // Primera prueba: nunca sobrescribir una nota existente diferente.
            if ($old && ((int)$old['origen_calificacion_id']!==1 || (int)$old['estado_calificacion_id']!==6 || (int)$old['protegida_correccion_oficial']!==0 || $old['nota_obtenida']===null || (float)$old['nota_obtenida']!==(float)$note || (float)$old['nota_maxima']!==10.0)) throw new RuntimeException('Nota existente incompatible; no se sobrescribe.');
            if (!$old) {
                $q=$this->db->prepare('INSERT INTO calificaciones_recursos (recurso_id,matricula_asignatura_id,estado_calificacion_id,origen_calificacion_id,nota_obtenida,nota_maxima,fecha_calificacion,calificado_por_usuario_id,ultima_sincronizacion_at) VALUES (?,16785,6,1,?,10,NOW(),NULL,NOW())');
                $q->execute([$map['recurso'],$note]);
                $id=(int)$this->db->lastInsertId();
                $q=$this->db->prepare('INSERT INTO historial_calificaciones_recursos (calificacion_recurso_id,version_numero,nota_anterior,nota_nueva,nota_maxima,origen_calificacion_id,motivo,cambiado_por_usuario_id) VALUES (?,1,NULL,?,10,1,?,?)');
                $q->execute([$id,$note,'Importación inicial Moodle: curso de prueba',$actor]);
            } else {
                $id=(int)$old['id'];
                $q=$this->db->prepare('UPDATE calificaciones_recursos SET ultima_sincronizacion_at=NOW() WHERE id=?');
                $q->execute([$id]);
            }
            $q=$this->db->prepare('INSERT INTO calificacion_moodle_snapshots (instancia_moodle_id,recurso_moodle_mapeo_id,usuario_moodle_mapeo_id,calificacion_recurso_id,finalgrade,grademax,feedback,hash_payload) VALUES (1,?,?,?,?,10,?,?) ON DUPLICATE KEY UPDATE calificacion_recurso_id=VALUES(calificacion_recurso_id),finalgrade=VALUES(finalgrade),grademax=VALUES(grademax),feedback=VALUES(feedback),hash_payload=VALUES(hash_payload),recibido_at=NOW()');
            $q->execute([$map['recurso_mapeo'],$map['usuario_mapeo'],$id,$note,$item['feedback']??null,hash('sha256',json_encode($item,JSON_THROW_ON_ERROR))]);
            $this->db->commit();
            return ($reconcile?'Conciliada: ':($old?'Sin cambios: ':'Importada: ')).$note.' (ID '.$id.')';
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }
}
