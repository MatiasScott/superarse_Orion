<?php
declare(strict_types=1);
namespace App\Repositories;

use PDO;

final class GradeHistoryRepository
{
    public function __construct(private PDO $db) {}

    private function rows(string $sql, array $args): array
    {
        $q = $this->db->prepare($sql);
        $q->execute($args);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function filterOptions(): array
    {
        return [
            'periodo'=>$this->rows("SELECT DISTINCT p.id,p.nombre,p.fecha_inicio FROM periodos_academicos p JOIN ofertas_academicas o ON o.periodo_academico_id=p.id ORDER BY p.fecha_inicio DESC,p.nombre",[]),
            'carrera'=>$this->rows("SELECT DISTINCT c.id,c.nombre FROM carreras c JOIN ofertas_academicas o ON o.carrera_id=c.id ORDER BY c.nombre",[]),
            'sede'=>$this->rows("SELECT DISTINCT c.id,c.nombre FROM sedes c JOIN ofertas_academicas o ON o.sede_id=c.id ORDER BY c.nombre",[]),
            'modalidad'=>$this->rows("SELECT DISTINCT c.id,c.nombre FROM modalidades_academicas c JOIN ofertas_academicas o ON o.modalidad_academica_id=c.id ORDER BY c.nombre",[]),
            'asignatura'=>$this->rows("SELECT DISTINCT ma.id,o.carrera_id,CONCAT(a.nombre,' — ',c.nombre,' (malla ',ma.malla_id,')') AS nombre FROM malla_asignaturas ma JOIN asignaturas a ON a.id=ma.asignatura_id JOIN secciones s ON s.malla_asignatura_id=ma.id AND s.deleted_at IS NULL JOIN ofertas_academicas o ON o.id=s.oferta_academica_id JOIN carreras c ON c.id=o.carrera_id ORDER BY nombre",[]),
        ];
    }

    public function sections(array $filters, bool $includeArchived = false): array
    {
        $sql = "SELECT s.id,s.codigo,s.nombre,s.fecha_apertura,s.fecha_cierre,
            p.nombre AS periodo,o.nombre AS oferta,o.periodo_academico_id,
            o.carrera_id,o.sede_id,o.modalidad_academica_id,s.malla_asignatura_id,
            es.codigo AS estado
            FROM secciones s JOIN estados_seccion es ON es.id=s.estado_seccion_id
            JOIN ofertas_academicas o ON o.id=s.oferta_academica_id
            JOIN periodos_academicos p ON p.id=o.periodo_academico_id
            WHERE s.deleted_at IS NULL";
        $args = [];
        if (!$includeArchived) {
            $sql .= " AND s.activo=1 AND es.codigo IN ('ABIERTA','EN_CURSO','BORRADOR')
                AND (s.fecha_cierre IS NULL OR s.fecha_cierre>NOW())";
        }
        $columns = [
            'periodo'=>'o.periodo_academico_id','carrera'=>'o.carrera_id',
            'sede'=>'o.sede_id','modalidad'=>'o.modalidad_academica_id',
            'asignatura'=>'s.malla_asignatura_id'
        ];
        foreach ($columns as $key=>$column) {
            $value = $filters[$key] ?? null;
            if ($value === null || $value === '') continue;
            $id = filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($id === false) throw new \InvalidArgumentException('Filtro inválido: '.$key);
            $sql .= " AND ".$column."=?";
            $args[] = $id;
        }
        return $this->rows($sql." ORDER BY p.fecha_inicio DESC,o.nombre,s.nombre,s.id",$args);
    }

    // Authorization and section scope must be enforced by the calling controller.
    public function sectionReport(int $section, bool $includeArchived = false): array
    {
        if ($section <= 0) throw new \InvalidArgumentException('Sección inválida.');
        $sections = $this->rows("SELECT s.id,s.codigo,s.nombre,s.activo,s.fecha_apertura,s.fecha_cierre,es.codigo AS estado,
            o.periodo_academico_id,o.carrera_id,o.sede_id,o.modalidad_academica_id,s.malla_asignatura_id,
            p.nombre AS periodo,o.nombre AS oferta
            
            FROM secciones s JOIN estados_seccion es ON es.id=s.estado_seccion_id
            JOIN ofertas_academicas o ON o.id=s.oferta_academica_id
            JOIN periodos_academicos p ON p.id=o.periodo_academico_id
            WHERE s.id=? AND s.deleted_at IS NULL
            AND (?=1 OR (s.activo=1 AND es.codigo IN ('ABIERTA','EN_CURSO','BORRADOR') AND (s.fecha_cierre IS NULL OR s.fecha_cierre>NOW())))", [$section,(int)$includeArchived]);
        if (!$sections) throw new \DomainException('Sección no disponible para consulta.');

        $students = $this->rows("SELECT ma.id AS matricula_asignatura_id,m.numero_matricula,
            m.estudiante_carrera_id,pe.numero_identificacion AS identificacion,pe.tipo_identificacion_id,ma.activo AS asignatura_activa,m.activo AS matricula_activa,
            em.codigo AS estado_matricula,ema.codigo AS estado_asignatura,
            CONCAT_WS(' ',pe.primer_apellido,pe.segundo_apellido,pe.primer_nombre,pe.segundo_nombre) AS estudiante
            FROM matricula_asignaturas ma JOIN matriculas m ON m.id=ma.matricula_id
            JOIN estudiante_carreras ec ON ec.id=m.estudiante_carrera_id
            JOIN estudiantes e ON e.id=ec.estudiante_id JOIN personas pe ON pe.id=e.persona_id
            JOIN estados_matricula em ON em.id=m.estado_matricula_id
            JOIN estados_matricula_asignatura ema ON ema.id=ma.estado_matricula_asignatura_id
            WHERE ma.seccion_id=? ORDER BY estudiante,m.numero_matricula,ma.id", [$section]);

        $partials = $this->rows("SELECT p.id,p.nombre,p.ponderacion_nota_final
            FROM seccion_esquema_evaluacion se JOIN parciales_evaluacion p ON p.esquema_version_id=se.esquema_version_id
            WHERE se.seccion_id=? AND p.activo=1 ORDER BY p.orden_visual,p.id", [$section]);

        $gradebook = new GradebookRepository($this->db);
        $parameters = $gradebook->parameters($section);
        $grades = [];
        foreach ($gradebook->gradeRows($section) as $grade) {
            $grades[$grade['matricula_asignatura_id']][$grade['recurso_id']] = $grade;
        }
        $officialPartials = [];
        foreach ($gradebook->officialPartials($section) as $partial) {
            $officialPartials[$partial['matricula_asignatura_id']][$partial['parcial_id']] = $partial;
        }
        $finals = [];
        foreach ($this->rows("SELECT f.matricula_asignatura_id,f.nota_final_ordinaria,f.nota_supletorio,
            f.nota_final_definitiva,f.oficial,f.politica_version_id,c.codigo AS estado
            FROM resultados_finales_asignatura f
            JOIN matricula_asignaturas ma ON ma.id=f.matricula_asignatura_id
            LEFT JOIN resultados_academicos_catalogo c ON c.id=f.resultado_academico_id
            WHERE ma.seccion_id=?", [$section]) as $final) {
            $finals[$final['matricula_asignatura_id']] = $final;
        }
        // V6 sources are documentary evidence, never official gradebook values.
        $historicalSources = [];
        if ($includeArchived && $this->rows("SELECT 1 FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name='migracion_q10_v6_fuentes'", [])) {
            foreach ($this->rows("SELECT v.matricula_asignatura_id,v.registro_json
                FROM migracion_q10_v6_fuentes v
                JOIN matricula_asignaturas ma ON ma.id=v.matricula_asignatura_id
                JOIN migracion_q10_historico_notas n ON n.source_grade_id=v.source_grade_id
                    AND n.matricula_asignatura_id=ma.id AND n.estado='IMPORTADO'
                WHERE ma.seccion_id=?", [$section]) as $source) {
                $historicalSources[$source['matricula_asignatura_id']] =
                    json_decode($source['registro_json'], true, 512, JSON_THROW_ON_ERROR);
            }
        }
        $historicalNotes=[];
        if ($this->rows("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='migracion_q10_historico_notas'",[])) {
            foreach ($this->rows("SELECT n.source_grade_id,n.matricula_asignatura_id,n.nota_ordinaria,n.nota_supletorio,n.nota_final
                FROM migracion_q10_historico_notas n JOIN matricula_asignaturas ma ON ma.id=n.matricula_asignatura_id
                WHERE ma.seccion_id=? AND n.estado='IMPORTADO' ORDER BY n.source_grade_id",[$section]) as $note) {
                $historicalNotes[$note['matricula_asignatura_id']][]=$note;
            }
        }
        return [
            'historicalNotes'=>$historicalNotes,
            'historicalSources'=>$historicalSources,
            'section'=>$sections[0], 'students'=>$students, 'partials'=>$partials,
            'parameters'=>$parameters, 'grades'=>$grades,
            'officialPartials'=>$officialPartials, 'finals'=>$finals,
        ];
    }
}
