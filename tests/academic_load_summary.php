<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\AcademicLoadSummary;
function check(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
    echo "[OK] $label\n";
}
$a=['id'=>1,'malla_asignatura_id'=>10,'periodo_id'=>1,'periodo'=>'P1','creditos'=>2,'ih_total'=>96,'oficial'=>1,'resultado'=>'APROBADO','nota_final_definitiva'=>8,'q10'=>[['nota_final'=>8.001]]];
$b=array_replace($a,['id'=>2,'malla_asignatura_id'=>11,'creditos'=>4,'ih_total'=>192,'resultado'=>'REPROBADO','nota_final_definitiva'=>0,'q10'=>[]]);
$c=array_replace($a,['id'=>3,'periodo_id'=>2,'periodo'=>'P2','oficial'=>null,'resultado'=>null,'nota_final_definitiva'=>null,'q10'=>[['nota_final'=>9]]]);
$d=array_replace($a,['id'=>4,'estado_codigo'=>'ANULADA']);
$r=AcademicLoadSummary::calculate([$a,$a,$b,$c,$d]);
check(count($r)===3,'General y dos periodos');
check($r[0]['asignaturas']===2 && $r[0]['intentos']===3,'Carga unica e intentos distintos');
check($r[0]['creditos']===6.0 && $r[0]['horas']===288.0,'Carga curricular sin duplicados');
check($r[0]['creditos_aprobados']===2.0,'Aprobacion solo oficial');
check($r[0]['oficial']['n']===2 && $r[0]['oficial']['simple']===4.0,'Cero oficial incluido');
check(abs($r[0]['oficial']['ponderado']-16/6)<1e-9,'Ponderacion por creditos');
check($r[0]['documental']['n']===2 && abs($r[0]['documental']['simple']-8.5005)<1e-9,'Fuente documental independiente');
check($r[2]['oficial']['simple']===null,'Sin resultado no equivale a cero');
$c['ih_total']=null;
$c['q10'][]=['nota_final'=>7];
$r=AcademicLoadSummary::calculate([$c]);
check($r[0]['horas']===null && $r[0]['documental']['n']===0,'Horas desconocidas y fuentes ambiguas');
echo "PRUEBA SINTETICA COMPLETADA\n";
