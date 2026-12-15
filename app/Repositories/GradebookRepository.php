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
        $q=$this->db->prepare("SELECT p.id,p.nombre,p.ponderacion_parcial,pa.nombre AS parcial,r.id AS recurso_id,r.nombre AS recurso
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
        $q=$this->db->prepare("SELECT ma.id AS matricula_asignatura_id,m.numero_matricula,m.estudiante_carrera_id
            FROM matricula_asignaturas ma JOIN matriculas m ON m.id=ma.matricula_id
            JOIN estados_matricula em ON em.id=m.estado_matricula_id
            JOIN estados_matricula_asignatura ema ON ema.id=ma.estado_matricula_asignatura_id
            WHERE ma.seccion_id=? AND ma.activo=1 AND m.activo=1 AND em.permite_cursar=1
            AND ema.codigo IN ('MATRICULADA','EN_CURSO') ORDER BY m.numero_matricula");
        $q->execute([$section]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function gradeRows(int $section): array
    {
        $q=$this->db->prepare("SELECT c.recurso_id,c.matricula_asignatura_id,c.nota_obtenida,c.nota_maxima,
            e.codigo AS estado,c.protegida_correccion_oficial
            FROM calificaciones_recursos c JOIN recursos_evaluables r ON r.id=c.recurso_id
            JOIN matricula_asignaturas ma ON ma.id=c.matricula_asignatura_id
            JOIN estados_calificacion_recurso e ON e.id=c.estado_calificacion_id
            WHERE r.seccion_id=? AND ma.seccion_id=?");
        $q->execute([$section,$section]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
}
