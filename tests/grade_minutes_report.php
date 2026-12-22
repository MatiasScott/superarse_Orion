<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\GradeMinutesReport;
function check(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
    echo "[OK] $label\n";
}
$s=['matricula_asignatura_id'=>1,'identificacion'=>'00123','estudiante'=>'Estudiante ficticio','numero_matricula'=>'M1','estado_asignatura'=>'APROBADA','estado_matricula'=>'FINALIZADA'];
$r=['section'=>['periodo'=>'P1','oferta'=>'Oferta','nombre'=>'Curso','codigo'=>'C1'],'students'=>[$s,array_replace($s,['matricula_asignatura_id'=>2]),array_replace($s,['matricula_asignatura_id'=>3,'estado_asignatura'=>'RETIRADA'])],'finals'=>[1=>['oficial'=>1,'nota_final_ordinaria'=>8.12,'nota_final_definitiva'=>8.12,'estado'=>'APROBADO'],2=>['oficial'=>0,'nota_final_definitiva'=>9]],'historicalSources'=>[2=>['nota_final'=>10]]];
$m=GradeMinutesReport::matrix($r);
check(count($m['rows'])===2,'Retiro excluido');
check($m['rows'][0][0]==='00123','Identificacion conserva ceros');
check($m['rows'][0][5]===8.12,'Nota oficial intacta');
check($m['rows'][1][5]===null,'No oficial y Q10 excluidos');
check($m['metadata']['Pendientes']===1,'Pendiente identificado');
check(str_starts_with(GradeMinutesReport::xlsx($r),'PK'),'Excel generado');
check(str_starts_with(GradeMinutesReport::pdf($r),'%PDF-'),'PDF generado');
echo "PRUEBA SINTETICA COMPLETADA\n";
