<?php
declare(strict_types=1);
namespace App\Repositories;
use PDO;
use RuntimeException;

final class SupplementaryExamRepository
{
    public function __construct(private PDO $db) {}
    public function schedule(int $section,int $enrollment,int $actor,string $date): void
    {
        $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$date);
        if($section!==2257 || $actor<1 || $enrollment<1 || !$parsed || $parsed->format('Y-m-d\TH:i')!==$date) throw new RuntimeException('Fecha de examen inválida.');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("SELECT id FROM secciones WHERE id=? AND codigo='ORION-TEST-NOTAS' AND activo=1 AND deleted_at IS NULL FOR UPDATE");
            $q->execute([$section]); if(!$q->fetchColumn()) throw new RuntimeException('Sección piloto no disponible.');
            $q=$this->db->prepare("SELECT s.id FROM supletorios s JOIN matricula_asignaturas ma ON ma.id=s.matricula_asignatura_id JOIN resultados_finales_asignatura f ON f.matricula_asignatura_id=ma.id JOIN estados_supletorio e ON e.id=s.estado_supletorio_id JOIN resultados_academicos_catalogo c ON c.id=f.resultado_academico_id WHERE ma.id=? AND ma.seccion_id=? AND e.codigo='PENDIENTE' AND s.nota_supletorio IS NULL AND f.nota_supletorio IS NULL AND f.oficial=0 AND c.codigo='HABILITADO_SUPLETORIO' FOR UPDATE");
            $q->execute([$enrollment,$section]); $id=$q->fetchColumn();
            if(!$id) throw new RuntimeException('No existe examen pendiente de programación.');
            $q=$this->db->prepare("SELECT ? > NOW()");
            $q->execute([$parsed->format('Y-m-d H:i:s')]); if(!(int)$q->fetchColumn()) throw new RuntimeException('La fecha debe ser futura según el reloj de MySQL.');
            $state=$this->db->query("SELECT id FROM estados_supletorio WHERE codigo='PROGRAMADO' AND activo=1")->fetchColumn();
            if(!$state) throw new RuntimeException('Estado PROGRAMADO no disponible.');
            $this->db->prepare("UPDATE supletorios SET estado_supletorio_id=?,fecha_programada=?,registrado_por_usuario_id=? WHERE id=?")->execute([$state,$parsed->format('Y-m-d H:i:s'),$actor,$id]);
            $this->db->commit();
        } finally {if($this->db->inTransaction()) $this->db->rollBack();}
    }
    public function record(int $section,int $enrollment,int $actor,string $note,string $reason): void
    {
        $reason=trim($reason);
        if($section!==2257 || $actor<1 || $enrollment<1 || !preg_match('/^(?:[0-9](?:\.[0-9]{1,2})?|10(?:\.0{1,2})?)$/D',$note) || $reason==='' || mb_strlen($reason)>500) throw new RuntimeException('Datos de examen piloto inválidos.');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("SELECT id FROM secciones WHERE id=? AND codigo='ORION-TEST-NOTAS' AND activo=1 AND deleted_at IS NULL FOR UPDATE");
            $q->execute([$section]); if(!$q->fetchColumn()) throw new RuntimeException('Sección piloto no disponible.');
            $q=$this->db->prepare("SELECT f.id,f.nota_final_ordinaria,f.politica_version_id,s.id AS exam_id,s.nota_habilitante FROM resultados_finales_asignatura f JOIN matricula_asignaturas ma ON ma.id=f.matricula_asignatura_id JOIN supletorios s ON s.matricula_asignatura_id=ma.id JOIN estados_supletorio es ON es.id=s.estado_supletorio_id JOIN resultados_academicos_catalogo c ON c.id=f.resultado_academico_id JOIN politica_resultado_versiones v ON v.id=f.politica_version_id JOIN politicas_resultado_academico p ON p.id=v.politica_resultado_id WHERE ma.id=? AND ma.seccion_id=? AND f.oficial=0 AND f.nota_supletorio IS NULL AND s.nota_supletorio IS NULL AND es.codigo IN ('PENDIENTE','PROGRAMADO') AND c.codigo='HABILITADO_SUPLETORIO' AND p.codigo='SUPERARSE_NOTAS_PILOTO' AND v.numero_version=1 AND v.asistencia_requerida=0 FOR UPDATE");
            $q->execute([$enrollment,$section]); $f=$q->fetch(PDO::FETCH_ASSOC);
            if(!$f || $f['nota_final_ordinaria']===null || (float)$f['nota_habilitante']!==(float)$f['nota_final_ordinaria']) throw new RuntimeException('No existe supletorio pendiente válido.');
            $q=$this->db->prepare("SELECT r.nota_minima,r.nota_maxima,r.nota_minima_supletorio,r.nota_definitiva_aprobacion FROM reglas_resultado_academico r JOIN resultados_academicos_catalogo c ON c.id=r.resultado_academico_id WHERE r.politica_version_id=? AND r.activo=1 AND c.codigo='HABILITADO_SUPLETORIO' AND c.activo=1 AND ? BETWEEN r.nota_minima AND r.nota_maxima");
            $q->execute([$f['politica_version_id'],$f['nota_final_ordinaria']]); $rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)!==1 || $rows[0]['nota_minima_supletorio']===null || $rows[0]['nota_definitiva_aprobacion']===null) throw new RuntimeException('Regla de examen inválida.');
            $r=$rows[0]; $cents=static fn($x)=>(int)round((float)$x*100);
            $result=AcademicResultPolicy::evaluate($cents($f['nota_final_ordinaria']),$cents($note),[['min'=>$cents($r['nota_minima']),'max'=>$cents($r['nota_maxima']),'result'=>'PENDIENTE_SUPLETORIO','exam_min'=>$cents($r['nota_minima_supletorio']),'exam_pass_final'=>$cents($r['nota_definitiva_aprobacion'])]]);
            $pass=$result['estado']==='APROBADO_SUPLETORIO';
            $q=$this->db->prepare("SELECT id FROM estados_supletorio WHERE codigo=? AND activo=1");
            $q->execute([$pass?'APROBADO':'REPROBADO']); $state=$q->fetchColumn();
            $q=$this->db->prepare("SELECT id FROM resultados_academicos_catalogo WHERE codigo=? AND activo=1");
            $q->execute([$pass?'APROBADO':'REPROBADO_SUPLETORIO']); $catalog=$q->fetchColumn();
            if(!$state || !$catalog) throw new RuntimeException('Catálogo incompleto.');
            $this->db->prepare("UPDATE supletorios SET estado_supletorio_id=?,nota_supletorio=?,fecha_rendida=NOW(),registrado_por_usuario_id=?,observacion=? WHERE id=?")->execute([$state,$note,$actor,$reason,$f['exam_id']]);
            $this->db->prepare("UPDATE resultados_finales_asignatura SET resultado_academico_id=?,nota_supletorio=?,nota_final_definitiva=?,oficial=?,calculado_at=NOW(),oficializado_at=IF(?=1,NOW(),NULL),oficializado_por_usuario_id=? WHERE id=?")->execute([$catalog,$note,$pass?$result['definitiva']/100:null,$pass?1:0,$pass?1:0,$pass?$actor:null,$f['id']]);
            $this->db->commit();
        } finally {if($this->db->inTransaction()) $this->db->rollBack();}
    }
}
