<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\GradeMinutesEligibility as E;
function check(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
    echo "[OK] $label\n";
}
$s=['matricula_asignatura_id'=>1,'estado_asignatura'=>'APROBADA','estado_matricula'=>'FINALIZADA'];
$r=['section'=>['id'=>1],'students'=>[$s],'finals'=>[1=>['oficial'=>1,'nota_final_ordinaria'=>9.45,'nota_final_definitiva'=>9.45,'estado'=>'APROBADO']]];
$a=E::assess($r);
check($a['eligible'],'Oficial completo');
check(!E::assess(array_replace($r,['students'=>[]]))['eligible'],'Acta vacia bloqueada');
$q=$r; $q['historicalNotes']=[1=>[['nota_final'=>'9.447','source_grade_id'=>13207]]];
$b=E::assess($q);
check(!$b['eligible'] && $b['rows'][0]['estado']==='Q10_PRECISION_COMPATIBLE_PENDIENTE','Precision compatible requiere validacion');
check($a['hash']!==$b['hash'],'Huella cambia con evidencia');
$q['historicalNotes'][1][0]['nota_final']='8.447';
check(E::assess($q)['rows'][0]['estado']==='DISCREPANCIA_Q10','Discrepancia bloqueada');
$q['finals']=[];
check(E::assess($q)['rows'][0]['estado']==='Q10_PENDIENTE_VALIDACION','Q10 sin oficial bloqueado');
$q['historicalNotes'][1][]=['nota_final'=>8];
check(E::assess($q)['rows'][0]['estado']==='FUENTES_Q10_MULTIPLES','Fuentes multiples bloqueadas');
check(!E::assess(array_replace($r,['students'=>[$s,$s]]))['eligible'],'Duplicado bloqueado');
$r['finals'][1]['nota_final_definitiva']=null;
check(!E::assess($r)['eligible'],'Final ausente bloqueado');
echo "PRUEBA SINTETICA COMPLETADA\n";
