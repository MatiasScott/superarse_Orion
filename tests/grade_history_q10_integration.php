<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
$db=(new App\Core\Database(new App\Core\Config($_ENV)))->connection();
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec('SET TRANSACTION READ ONLY');
$db->beginTransaction();
try {
    $sections=$db->query("SELECT ma.seccion_id, COUNT(*) AS total
        FROM migracion_q10_v6_fuentes v
        JOIN matricula_asignaturas ma ON ma.id=v.matricula_asignatura_id
        JOIN secciones s ON s.id=ma.seccion_id AND s.deleted_at IS NULL
        JOIN migracion_q10_historico_notas n ON n.source_grade_id=v.source_grade_id
            AND n.matricula_asignatura_id=ma.id AND n.estado='IMPORTADO'
        GROUP BY ma.seccion_id ORDER BY total DESC,ma.seccion_id LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
    if (!$sections) throw new RuntimeException('No existen secciones Q10 verificables.');
    $repository=new App\Repositories\GradeHistoryRepository($db);
    $count=0;
    foreach ($sections as $section) {
        $report=$repository->sectionReport((int)$section['seccion_id'],true);
        if (count($report['historicalSources']) !== (int)$section['total']) throw new RuntimeException('Fuentes incompletas.');
        $matrix=App\Services\GradeHistoryReport::matrix($report);
        if (!in_array('Fuente documental Q10',$matrix['headers'],true)) throw new RuntimeException('Falta procedencia.');
        foreach ($matrix['rows'] as $row) {
            if (count($row)!==count($matrix['headers'])) throw new RuntimeException('Fila inconsistente.');
        }
        $xlsx=App\Services\GradeHistoryReport::xlsx($report);
        $pdf=App\Services\GradeHistoryReport::pdf($report);
        if (!str_starts_with($xlsx,"PK") || !str_starts_with($pdf,"%PDF-")) throw new RuntimeException('Exportacion invalida.');
        $count+=count($report['historicalSources']);
        echo '[OK] Seccion '.(int)$section['seccion_id'].' / fuentes '.(int)$section['total'].PHP_EOL;
    }
    echo json_encode(['modo'=>'SOLO_LECTURA','secciones'=>count($sections),'fuentes'=>$count,'exportaciones'=>count($sections)*2],JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    if ($db->inTransaction()) $db->rollBack();
}
