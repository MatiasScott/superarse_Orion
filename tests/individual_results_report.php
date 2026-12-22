<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\IndividualResultsReport;
function check(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
    echo "[OK] $label\n";
}
$r=['person'=>['nombre'=>'Estudiante ficticio','numero_identificacion'=>'0000000001'],
'trajectory'=>['carrera'=>'Carrera ficticia','malla'=>'Malla ficticia'],
'selected'=>['periodo'=>'Periodo ficticio','numero_matricula'=>'TEST-1'],
'subjects'=>[['nivel'=>'Primero','asignatura'=>'Materia A','numero_intento'=>1,'estado'=>'Matriculada',
'nota_final_ordinaria'=>'0','nota_supletorio'=>null,'nota_final_definitiva'=>'0','resultado'=>'REPROBADO','oficial'=>1,
'q10'=>[['source_grade_id'=>1,'nota_ordinaria'=>'8.1234','nota_supletorio'=>null,'nota_final'=>'8.1234','inasistencias_acumuladas'=>0],
['source_grade_id'=>2,'nota_ordinaria'=>null,'nota_supletorio'=>null,'nota_final'=>'9.123','inasistencias_acumuladas'=>null]]]]];
$m=IndividualResultsReport::matrix($r);
check(count($m['rows'])===3,'Fuentes independientes');
check($m['metadata']['Identificación']==='0000000001','Identificacion conserva ceros');
check($m['rows'][0][4]===0.0 && $m['rows'][0][5]===null,'Cero distinto de ausencia');
check($m['rows'][0][8]==='Oficial Orion','Resultado oficial intacto');
check($m['rows'][1][6]===8.1234 && $m['rows'][2][6]===9.123,'Precision documental');
check($m['rows'][1][9]===0 && $m['rows'][2][9]===null,'Inasistencias cero y ausencia');
check(str_starts_with(IndividualResultsReport::xlsx($r),'PK'),'Excel generado');
check(str_starts_with(IndividualResultsReport::pdf($r),'%PDF-'),'PDF generado');
$r['integral']=true;
$r['subjects'][0]['periodo']='Periodo ficticio';
$m=IndividualResultsReport::matrix($r);
check(count($m['rows'])===1 && $m['rows'][0][7]===0.0,'Multiples fuentes no sustituyen oficial');
$r['subjects'][0]['q10']=[$r['subjects'][0]['q10'][0]];
$r['subjects'][0]['nota_final_ordinaria']='8.12';
$r['subjects'][0]['nota_final_definitiva']='8.12';
$m=IndividualResultsReport::matrix($r);
check($m['rows'][0][7]===8.1234,'Precision original compatible');
$r['subjects'][0]['nota_final_definitiva']='7.00';
check(IndividualResultsReport::matrix($r)['rows'][0][7]===7.0,'Discrepancia conserva oficial');
$r['subjects'][0]['oficial']=null;
check(IndividualResultsReport::matrix($r)['rows'][0][7]===8.1234,'Fuente documental sin oficial');
$r['audit']=true;
check(count(IndividualResultsReport::matrix($r)['rows'])===2,'Auditoria conserva fuentes');
echo "PRUEBA SINTETICA COMPLETADA\n";
