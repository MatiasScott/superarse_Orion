<?php
declare(strict_types=1);
namespace App\Repositories;
use PDO;

final class IndividualResultsRepository
{
    public function __construct(private PDO $db) {}
    private function rows(string $sql,array $args): array
    {
        $q=$this->db->prepare($sql);
        $q->execute($args);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
    public function search(string $term): array
    {
        $term=trim($term);
        if (mb_strlen($term)<3 || mb_strlen($term)>120) return [];
        $like='%'.strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        return $this->rows("SELECT e.id,p.numero_identificacion,
            CONCAT_WS(' ',p.primer_apellido,p.segundo_apellido,p.primer_nombre,p.segundo_nombre) AS nombre
            FROM estudiantes e JOIN personas p ON p.id=e.persona_id
            WHERE e.deleted_at IS NULL AND (p.numero_identificacion LIKE ? ESCAPE '!'
            OR CONCAT_WS(' ',p.primer_apellido,p.segundo_apellido,p.primer_nombre,p.segundo_nombre) LIKE ? ESCAPE '!'
            OR CONCAT_WS(' ',p.primer_nombre,p.segundo_nombre,p.primer_apellido,p.segundo_apellido) LIKE ? ESCAPE '!')
            ORDER BY nombre,e.id LIMIT 50",[$like,$like,$like]);
    }
    public function trajectoryReport(int $student,int $trajectory): array
    {
        $history=new AcademicHistoryRepository($this->db);
        $report=null;
        $subjects=[];
        foreach ($history->enrollments($student) as $m) {
            if ((int)$m['estudiante_carrera_id']!==$trajectory) continue;
            $part=$this->report($student,(int)$m['id']);
            $report=$report??$part;
            foreach ($part['subjects'] as $s) {
                $s['periodo']=$m['periodo'];
                $subjects[]=$s;
            }
        }
        if (!$report) throw new \DomainException('Trayectoria sin matrículas disponibles.');
        $report['subjects']=$subjects;
        $report['selected']['periodo']='Todos los períodos';
        $report['selected']['numero_matricula']='Varias matrículas';
        $report['integral']=true;
        return $report;
    }
    public function report(int $student,int $enrollment): array
    {
        $history=new AcademicHistoryRepository($this->db);
        $person=$history->student($student);
        $enrollments=$history->enrollments($student);
        $selected=null;
        foreach ($enrollments as $m) if ((int)$m['id']===$enrollment) $selected=$m;
        if (!$person || !$selected) throw new \DomainException('Matrícula no disponible para este estudiante.');
        $trajectory=null;
        foreach ($history->trajectories($student) as $t) if ((int)$t['id']===(int)$selected['estudiante_carrera_id']) $trajectory=$t;
        if (!$trajectory) throw new \DomainException('Trayectoria no disponible.');
        $subjects=$this->rows("SELECT ma.id,ma.malla_asignatura_id,mas.creditos,mas.ih_semanal,mas.ih_total,mas.evaluable,
            ema.codigo AS estado_codigo,a.codigo AS asignatura_codigo,a.nombre AS asignatura,
            n.nombre AS nivel,ma.numero_intento,ema.nombre AS estado,
            f.nota_final_ordinaria,f.nota_supletorio,f.nota_final_definitiva,f.oficial,rc.codigo AS resultado
            FROM matricula_asignaturas ma JOIN malla_asignaturas mas ON mas.id=ma.malla_asignatura_id
            JOIN asignaturas a ON a.id=mas.asignatura_id
            JOIN niveles_academicos n ON n.id=mas.nivel_academico_id
            JOIN estados_matricula_asignatura ema ON ema.id=ma.estado_matricula_asignatura_id
            LEFT JOIN resultados_finales_asignatura f ON f.matricula_asignatura_id=ma.id
            LEFT JOIN resultados_academicos_catalogo rc ON rc.id=f.resultado_academico_id
            WHERE ma.matricula_id=? ORDER BY n.orden_nivel,mas.orden_en_nivel,a.nombre,ma.id",[$enrollment]);
        $sources=$this->rows("SELECT q.matricula_asignatura_id,q.source_grade_id,q.nota_ordinaria,q.nota_supletorio,
            q.nota_final,q.inasistencias_acumuladas,q.observaciones
            FROM migracion_q10_historico_notas q JOIN matricula_asignaturas ma ON ma.id=q.matricula_asignatura_id
            WHERE ma.matricula_id=? AND q.estado='IMPORTADO' ORDER BY q.source_grade_id",[$enrollment]);
        $bySubject=[];
        foreach ($sources as $source) $bySubject[(int)$source['matricula_asignatura_id']][]=$source;
        foreach ($subjects as &$subject) {
            $subject['q10']=$bySubject[(int)$subject['id']]??[];
            $subject['periodo']=$selected['periodo'];
            $subject['periodo_id']=$selected['periodo_academico_id'];
            $subject['matricula_estado']=$selected['estado_codigo'];
        }
        unset($subject);
        return compact('person','selected','trajectory','subjects');
    }
}
