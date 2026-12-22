<?php
$h=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$url=rtrim($_ENV['APP_URL']??'','/').'/admin/academico/reportes/individual';
?>
<style>
.shell > main{min-width:0}
.individual-report{min-width:0;max-width:100%;box-sizing:border-box}
.individual-report form{display:flex;gap:12px;align-items:end;flex-wrap:wrap;max-width:900px}
.individual-report label{flex:1 1 260px;min-width:0}
.individual-report input,.individual-report select{display:block;width:100%;box-sizing:border-box;padding:10px;border:1px solid #c4ced8;border-radius:7px}
.individual-report .table-scroll{max-width:100%;max-height:70vh;overflow:auto}
.individual-report table{min-width:1000px}
.individual-report thead{position:sticky;top:0;background:#f8fafc}
</style>
<div class="page-head"><div><span class="eyebrow">ACADÉMICO · REPORTES</span><h1>Resultados académicos individuales</h1><p>Consulta institucional. No constituye certificación.</p></div></div>
<section class="card individual-report">
<form method="get" action="<?=$h($url)?>"><label>Identificación, nombres o apellidos
<input name="buscar" minlength="3" maxlength="120" required value="<?=$h($term)?>"></label><button class="btn btn-primary">Buscar</button></form>
<?php if ($term!==''): ?><p><?=count($matches)?> coincidencias (máximo 50).</p>
<?php if ($matches): ?><form method="get" action="<?=$h($url)?>"><input type="hidden" name="buscar" value="<?=$h($term)?>"><label>Estudiante<select name="estudiante" required><option value="">Seleccione</option>
<?php foreach ($matches as $s): ?><option value="<?=(int)$s['id']?>" <?=($person && (int)$person['id']===(int)$s['id'])?'selected':''?>><?=$h($s['nombre'].' · '.$s['numero_identificacion'])?></option><?php endforeach; ?>
</select></label><button class="btn btn-primary">Seleccionar</button></form><?php endif; endif; ?>
<?php if ($person): ?><h2><?=$h($person['nombre'])?></h2><p><?=$h($person['numero_identificacion'])?></p>
<form method="get" action="<?=$h($url)?>"><input type="hidden" name="estudiante" value="<?=(int)$person['id']?>"><input type="hidden" name="buscar" value="<?=$h($term)?>">
<label>Carrera, trayectoria y período<select name="matricula" required><option value="">Seleccione una matrícula</option>
<?php foreach ($enrollments as $m): $t=$trajectories[(int)$m['estudiante_carrera_id']]??[]; ?><option value="<?=(int)$m['id']?>" <?=($report && empty($report['integral']) && (int)$report['selected']['id']===(int)$m['id'])?'selected':''?>><?=$h(($t['carrera']??'').' · '.($t['malla']??'').' · '.$m['periodo'].' · '.$m['estado'])?></option><?php endforeach; ?>
</select></label><button class="btn btn-primary">Consultar</button></form>
<form method="get" action="<?=$h($url)?>"><input type="hidden" name="estudiante" value="<?=(int)$person['id']?>"><input type="hidden" name="buscar" value="<?=$h($term)?>">
<label>Resultados completos de la carrera<select name="trayectoria" required><option value="">Seleccione una trayectoria</option>
<?php foreach ($trajectories as $t): ?><option value="<?=(int)$t['id']?>" <?=(!empty($report['integral']) && (int)$report['trajectory']['id']===(int)$t['id'])?'selected':''?>><?=$h($t['carrera'].' · '.$t['malla'].' · '.$t['fecha_inicio'])?></option><?php endforeach; ?>
</select></label><button class="btn btn-primary">Consultar historial completo</button></form><?php endif; ?>
</section>
<?php if ($matrix): $query=http_build_query(['estudiante'=>$person['id']]+(!empty($report['integral'])?['trayectoria'=>$report['trajectory']['id']]:['matricula'=>$report['selected']['id']])+(!empty($report['audit'])?['auditoria'=>1]:[])); ?>
<section class="card individual-report">
<?php foreach ($matrix['metadata'] as $k=>$v): ?><p><strong><?=$h($k)?>:</strong> <?=$h($v)?></p><?php endforeach; ?>
<a class="btn btn-primary" href="<?=$h($url.'/excel?'.$query)?>">Descargar Excel</a>
<a class="btn btn-primary" href="<?=$h($url.'/pdf?'.$query)?>">Descargar PDF</a>
<?php if (!empty($report['integral'])): ?>
<p><a class="btn btn-primary" href="<?=$h($url.'?'.http_build_query(['estudiante'=>$person['id'],'trayectoria'=>$report['trajectory']['id'],'buscar'=>$term,'auditoria'=>empty($report['audit'])?1:0]))?>"><?=empty($report['audit'])?'Ver auditoría de fuentes':'Ver resumen histórico'?></a></p>
<?php endif; ?>
<p>Consulta histórica: Q10 conserva su precisión original cuando coincide con Orion a dos decimales o no existe resultado Orion. Las discrepancias requieren revisión. No constituye oficialización. Las celdas vacías no equivalen a cero.</p>
<div class="table-scroll"><table><thead><tr><?php foreach ($matrix['headers'] as $v): ?><th><?=$h($v)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($matrix['rows'] as $row): ?><tr><?php foreach ($row as $i=>$v): ?><td><?=$h($v!==null && isset($matrix['formats'][$i])?number_format($v,abs($v-round($v,3))>0.0000001?4:3,'.',''):($v??''))?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div></section><?php endif; ?>
