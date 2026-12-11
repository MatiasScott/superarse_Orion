<?php
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$u=rtrim($_ENV['APP_URL']??'','/');$selected=$selected??[0,0,0,0];
?>
<div class="page-head"><div><span class="eyebrow">ACADÉMICO · EVALUACIÓN</span><h1>Asignación masiva</h1><p>Asignación inicial por período, carrera y asignatura. No reemplaza asignaciones existentes.</p></div><a href="<?=$h($u)?>/admin/academico/evaluacion/secciones">Volver a secciones</a></div>
<section class="card">
<?php if(!empty($error)):?><p role="alert"><?=$h($error)?></p><?php endif;?>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/masiva">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<?php foreach([['periodo','Período',$periods,0],['carrera','Carrera',$careers,1],['asignatura','Asignatura',$subjects,2],['version','Versión publicada',$versions,3]] as [$key,$label,$options,$i]):?>
<label><?=$h($label)?> <select name="<?=$h($key)?>" <?=in_array($i,[0,3])?'required':''?>><option value="<?=in_array($i,[0,3])?'':'0'?>"><?=in_array($i,[0,3])?'Seleccionar':'Todas'?></option><?php foreach($options as $o):?><option value="<?=(int)$o['id']?>" <?=(int)$o['id']===$selected[$i]?'selected':''?>><?=$h($i===3?$o['esquema_nombre'].' · v'.$o['numero_version']:$o['nombre'])?></option><?php endforeach;?></select></label>
<?php endforeach;?>
<button class="btn btn-primary" name="operacion" value="previsualizar">Previsualizar</button></form>
<p>Para excepciones, aplica primero las asignaciones individuales, luego las de asignatura, carrera y finalmente la global. No se guardan reglas automáticas para futuras secciones. Verifica especialmente prácticas y vinculación antes de aplicar un lote general.</p>
</section>
<?php if($rows!==null): $eligible=count(array_filter($rows,static fn($r)=>$r['motivo']===''));?>
<section class="card"><h2>Vista previa</h2><p><?=count($rows)?> encontradas · <?=$eligible?> elegibles · <?=count($rows)-$eligible?> omitidas. Versión ID <?=(int)$selected[3]?>.</p>
<div class="table-scroll"><table><thead><tr><th>ID</th><th>Carrera</th><th>Asignatura</th><th>Sección</th><th>Resultado previsto</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><?=(int)$r['id']?></td><td><?=$h($r['carrera'])?></td><td><?=$h($r['asignatura'])?></td><td><?=$h($r['codigo'])?></td><td><?=$h($r['motivo']?:'Elegible')?></td></tr><?php endforeach;?></tbody></table></div>
<?php if($eligible):?><form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/masiva" onsubmit="return confirm('¿Asignar las secciones elegibles y bloquear su versión?');"><input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>"><input type="hidden" name="plan" value="<?=$h($plan)?>"><button class="btn btn-primary" name="operacion" value="confirmar">Confirmar <?=$eligible?> asignaciones</button></form><?php endif;?></section><?php endif;?>
<?php if(isset($results)):?><section class="card"><h2>Resultado del lote</h2><p>Asignadas: <?=count(array_filter($results,static fn($r)=>$r['resultado']==='Asignada'))?> de <?=count($results)?>. Cada sección se procesa en una transacción independiente.</p><table><thead><tr><th>Sección ID</th><th>Resultado</th></tr></thead><tbody><?php foreach($results as $r):?><tr><td><?=(int)$r['id']?></td><td><?=$h($r['resultado'])?></td></tr><?php endforeach;?></tbody></table></section><?php endif;?>
