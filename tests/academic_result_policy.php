<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
$db=(new App\Core\Database(new App\Core\Config($_ENV)))->connection();
$rows=$db->query("SELECT r.*,c.codigo FROM reglas_resultado_academico r JOIN resultados_academicos_catalogo c ON c.id=r.resultado_academico_id AND c.activo=1 JOIN politica_resultado_versiones v ON v.id=r.politica_version_id JOIN politicas_resultado_academico p ON p.id=v.politica_resultado_id WHERE p.codigo='SUPERARSE_NOTAS_PILOTO' AND p.activo=1 AND v.numero_version=1 AND v.asistencia_requerida=0")->fetchAll(PDO::FETCH_ASSOC);
$rules=[];
foreach($rows as $r) {
    $rules[]=['min'=>(int)round((float)$r['nota_minima']*100),'max'=>(int)round((float)$r['nota_maxima']*100),'result'=>match($r['codigo']) {'APROBADO'=>'APROBADO_DIRECTO','REPROBADO_SIN_SUPLETORIO'=>'REPROBADO_DIRECTO','HABILITADO_SUPLETORIO'=>'PENDIENTE_SUPLETORIO',default=>throw new RuntimeException('Catálogo inesperado')},'exam_min'=>$r['nota_minima_supletorio']===null?null:(int)round((float)$r['nota_minima_supletorio']*100),'exam_pass_final'=>$r['nota_definitiva_aprobacion']===null?null:(int)round((float)$r['nota_definitiva_aprobacion']*100)];
}
if(count($rules)!==6) throw new RuntimeException('Se esperaban seis reglas.');
$count=0;
$check=static function(int $n,?int $e,string $state,?int $min,?int $final) use($rules,&$count):void {
    $r=App\Repositories\AcademicResultPolicy::evaluate($n,$e,$rules);
    if($r['estado']!==$state || $r['minimo']!==$min || $r['definitiva']!==$final || $r['ordinaria']!==$n || $r['supletorio']!==$e) throw new RuntimeException('Resultado incorrecto: '.json_encode([$n,$e,$r]));
    $count++;
};
for($n=0;$n<=1000;$n++) {
    if($n<500) {$check($n,null,'REPROBADO_DIRECTO',null,$n);continue;}
    if($n>=700) {$check($n,null,'APROBADO_DIRECTO',null,$n);continue;}
    $min=$n<550?1000:($n<600?900:($n<650?800:700));
    $check($n,null,'PENDIENTE_SUPLETORIO',$min,null);
    $check($n,$min-1,'REPROBADO_SUPLETORIO',$min,null);
    $check($n,$min,'APROBADO_SUPLETORIO',$min,700);
    $check($n,1000,'APROBADO_SUPLETORIO',$min,700);
}
echo "[OK] $count casos de política académica. Sin escrituras en MySQL.".PHP_EOL;
