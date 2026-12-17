<?php
declare(strict_types=1);
namespace App\Repositories;
use PDO;
use RuntimeException;

final class FinalResultRepository
{
    public function __construct(private PDO $db) {}
    public function finalize(int $section,int $actor): int
    {
        if($section!==2257 || $actor<1) throw new RuntimeException('Oficialización limitada al piloto.');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("SELECT id FROM secciones WHERE id=? AND codigo='ORION-TEST-NOTAS' AND activo=1 AND deleted_at IS NULL FOR UPDATE");
            $q->execute([$section]); if(!$q->fetchColumn()) throw new RuntimeException('Sección inválida.');
            $q=$this->db->prepare("SELECT 1 FROM seccion_esquema_evaluacion WHERE seccion_id=? AND bloqueado=1");
            $q->execute([$section]); if(!$q->fetchColumn()) throw new RuntimeException('Esquema no bloqueado.');
            $partials=(new PartialClosureRepository($this->db))->rows($section);
            $weights=0;
            foreach($partials as $p) {
                if($p['estado']!=='CERRADO') throw new RuntimeException('Todos los parciales deben estar cerrados.');
                $weights+=(int)round((float)$p['ponderacion_nota_final']*100);
            }
            if(!$partials || $weights!==10000) throw new RuntimeException('Ponderaciones inválidas.');
            $version=$this->db->query("SELECT v.id FROM politica_resultado_versiones v JOIN politicas_resultado_academico p ON p.id=v.politica_resultado_id WHERE p.codigo='SUPERARSE_NOTAS_PILOTO' AND p.activo=1 AND v.numero_version=1 AND v.asistencia_requerida=0 AND v.vigente_desde<=CURRENT_DATE AND (v.vigente_hasta IS NULL OR v.vigente_hasta>=CURRENT_DATE)")->fetchColumn();
            if(!$version) throw new RuntimeException('Política piloto no disponible.');
            $q=$this->db->prepare("SELECT r.*,c.codigo FROM reglas_resultado_academico r JOIN resultados_academicos_catalogo c ON c.id=r.resultado_academico_id AND c.activo=1 WHERE r.politica_version_id=?");
            $q->execute([$version]); $rules=[]; $catalog=[];
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $state=match($r['codigo']) {'APROBADO'=>'APROBADO_DIRECTO','REPROBADO_SIN_SUPLETORIO'=>'REPROBADO_DIRECTO','HABILITADO_SUPLETORIO'=>'PENDIENTE_SUPLETORIO',default=>throw new RuntimeException('Regla desconocida.')};
                $rules[]=['min'=>(int)round((float)$r['nota_minima']*100),'max'=>(int)round((float)$r['nota_maxima']*100),'result'=>$state,'exam_min'=>$r['nota_minima_supletorio']===null?null:(int)round((float)$r['nota_minima_supletorio']*100),'exam_pass_final'=>$r['nota_definitiva_aprobacion']===null?null:(int)round((float)$r['nota_definitiva_aprobacion']*100)];
                $catalog[$state]=$r['resultado_academico_id'];
            }
            $repo=new GradebookRepository($this->db);
            $students=$repo->enrollmentRows($section);
            if(!$students) throw new RuntimeException('Sin estudiantes.');
            $map=[]; foreach($repo->officialPartials($section) as $r) $map[$r['matricula_asignatura_id']][$r['parcial_id']]=$r;
            $existing=$this->db->prepare("SELECT 1 FROM resultados_finales_asignatura WHERE matricula_asignatura_id=?");
            $save=$this->db->prepare("INSERT INTO resultados_finales_asignatura(matricula_asignatura_id,politica_version_id,resultado_academico_id,nota_final_ordinaria,nota_final_definitiva,oficial,calculado_at,oficializado_at,oficializado_por_usuario_id) VALUES (?,?,?,?,?,?,NOW(),IF(?=1,NOW(),NULL),?)");
            foreach($students as $s) {
                $id=$s['matricula_asignatura_id']; $sum=0;
                $existing->execute([$id]); if($existing->fetchColumn()) throw new RuntimeException('Ya existe resultado final; no se sobrescribe.');
                foreach($partials as $p) {
                    $r=$map[$id][$p['id']]??null;
                    if(!$r) throw new RuntimeException('Falta resultado oficial de parcial.');
                    $sum+=(int)round((float)$r['aporte_nota_final']*10000);
                }
                $note=(int)round($sum/100,0,PHP_ROUND_HALF_UP);
                try {$result=AcademicResultPolicy::evaluate($note,null,$rules);} catch(\DomainException $e){throw new RuntimeException($e->getMessage());}
                $official=$result['definitiva']!==null?1:0;
                $save->execute([$id,$version,$catalog[$result['estado']],$note/100,$official?$result['definitiva']/100:null,$official,$official,$official?$actor:null]);
                if(!$official) {
                    $state=$this->db->query("SELECT id FROM estados_supletorio WHERE codigo='PENDIENTE'")->fetchColumn();
                    if(!$state) throw new RuntimeException('Catálogo de supletorios incompleto.');
                    $this->db->prepare("INSERT INTO supletorios(matricula_asignatura_id,estado_supletorio_id,nota_habilitante,registrado_por_usuario_id) VALUES (?,?,?,?)")->execute([$id,$state,$note/100,$actor]);
                }
            }
            $this->db->commit(); return count($students);
        } finally {if($this->db->inTransaction()) $this->db->rollBack();}
    }
}
