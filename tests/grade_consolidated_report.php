<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\GradeConsolidatedReport;

function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "[OK] $label\n";
}
$base=['malla_asignatura_id'=>10,'asignatura'=>'Asignatura A','matricula_id'=>1,
    'identificacion'=>'0000000001','estudiante'=>'Estudiante ficticio',
    'nota_final_ordinaria'=>'0','nota_supletorio'=>null,'nota_final_definitiva'=>'0',
    'oficial'=>1,'resultado'=>'REPROBADO_SIN_SUPLETORIO'];
$records=[$base,array_replace($base,['malla_asignatura_id'=>20,'asignatura'=>'Asignatura B',
    'nota_final_ordinaria'=>null,'nota_final_definitiva'=>null,'oficial'=>null,'resultado'=>null]),
    array_replace($base,['malla_asignatura_id'=>30,'asignatura'=>'Asignatura C','matricula_id'=>null])];
$m=GradeConsolidatedReport::matrix($records);
check(count($m['headers'])===15,'Tres asignaturas dinamicas');
check(count($m['rows'])===1,'Una matricula');
check($m['rows'][0][0]==='0000000001','Identificacion conserva ceros');
check($m['rows'][0][3]===0.0 && $m['rows'][0][4]===null,'Cero distinto de ausencia');
check($m['rows'][0][7]===null && $m['rows'][0][10]==='Sin resultado','Resultado pendiente');
check($m['rows'][0][11]===null && $m['rows'][0][14]===null,'Asignatura sin matricula');
$duplicate=GradeConsolidatedReport::matrix(array_merge($records,[$base]));
check($duplicate['rows'][0][3]===null && str_starts_with($duplicate['rows'][0][6],'Múltiples'),'Duplicados no se resuelven arbitrariamente');
check(str_starts_with(GradeConsolidatedReport::xlsx($records,['Periodo'=>'Ficticio']),'PK'),'Excel generado');
check(str_starts_with(GradeConsolidatedReport::pdf($records,['Periodo'=>'Ficticio']),'%PDF-'),'PDF generado');
echo "PRUEBA SINTETICA COMPLETADA (sin acceso a base de datos)\n";
