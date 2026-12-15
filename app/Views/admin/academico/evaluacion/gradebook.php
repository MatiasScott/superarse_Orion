<?php
$h=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$u=rtrim($_ENV['APP_URL']??'','/');
$notice=\App\Core\Session::get('gradebook_notice');
\App\Core\Session::set('gradebook_notice',null);
?>
<div class="page-head"><div><span class="eyebrow">ACADÉMICO · EVALUACIÓN</span><h1>Recursos evaluables</h1><p>Sección #<?=(int)$sectionId?> · Escala de 0 a 10</p></div><a href="<?=$h($u)?>/admin/academico/evaluacion/secciones">Volver a secciones</a></div>
<section class="card">
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear" style="margin-bottom:1rem">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<input type="hidden" name="id" value="<?=(int)$sectionId?>">
<input type="hidden" name="generate_all" value="1">
<button class="btn btn-primary" type="submit">Generar recursos pendientes de esta sección</button>
</form>
<?php if($notice): ?><p role="status"><?=$h($notice)?></p><?php endif; ?>
<div class="table-scroll"><table><thead><tr><th>Parcial</th><th>Parámetro</th><th>Peso</th><th>Recurso</th></tr></thead><tbody>
<?php foreach($parameters as $p): ?>
<tr><td><?=$h($p['parcial'])?></td><td><?=$h($p['nombre'])?></td><td><?=$h($p['ponderacion_parcial'])?>%</td><td>
<?php if($p['recurso_id']): ?><?=$h($p['recurso'])?>
<?php else: ?><form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<input type="hidden" name="id" value="<?=(int)$sectionId?>">
<input type="hidden" name="parameter" value="<?=(int)$p['id']?>">
<input style="width:100%;min-width:220px;padding:8px;border:1px solid #aab7c4;border-radius:6px;box-sizing:border-box" name="name" aria-label="Nombre del recurso" required maxlength="255" value="<?=$h($p['nombre'])?>">
<button class="btn btn-primary" type="submit">Crear recurso</button></form><?php endif; ?>
</td></tr><?php endforeach; ?>
<?php if(!$parameters): ?><tr><td colspan="4">No hay parámetros activos asignados a esta sección.</td></tr><?php endif; ?>
</tbody></table></div></section>

<section class="card" style="margin-top:1rem">
<h2>Matriz de calificaciones</h2>
<p>Ingrese notas de 0 a 10. Los campos vacíos no eliminan notas. La nota final del parcial se calcula con las notas guardadas cuando todos sus parámetros están completos; es un resultado provisional, no un cierre oficial.</p>
<?php
$gradeMap=[];
foreach($grades as $g) $gradeMap[$g['matricula_asignatura_id']][$g['recurso_id']]=$g;
$groups=[];
foreach($parameters as $p) $groups[$p['parcial']][]=$p;
?>
<?php if(!$enrollments): ?><p>No existen matrículas habilitadas para cursar esta sección.</p><?php endif; ?>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear" onsubmit="const entries=[]; for(const el of this.querySelectorAll('[data-resource]')){if(el.value!==el.defaultValue && el.value!=='') entries.push({resource:Number(el.dataset.resource),enrollment:Number(el.dataset.enrollment),note:el.value});} this.elements.entries.value=JSON.stringify(entries);">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<input type="hidden" name="id" value="<?=(int)$sectionId?>">
<input type="hidden" name="save_grades" value="1">
<input type="hidden" name="entries" value="[]">
<?php foreach($groups as $partial=>$columns): ?>
<h3><?=$h($partial)?></h3>
<div style="overflow-x:auto"><table><thead><tr><th style="min-width:210px">Estudiante</th>
<?php foreach($columns as $p): ?><th style="min-width:130px"><?=$h($p['nombre'])?> (<?=$h($p['ponderacion_parcial'])?>%)</th><?php endforeach; ?>
<th style="min-width:110px">Nota final del parcial</th></tr></thead><tbody>
<?php foreach($enrollments as $student): ?><tr><td><strong><?=$h($student['estudiante'])?></strong><div style="font-size:.78rem;color:#64748b;overflow-wrap:anywhere"><?=$h($student['numero_matricula'])?></div></td>
<?php foreach($columns as $p): $g=$gradeMap[$student['matricula_asignatura_id']][$p['recurso_id']]??null; ?>
<td><?php if(!$p['recurso_id']): ?>Sin recurso<?php elseif($g && ($g['estado']!=='REGISTRADA' || $g['origen']!=='ORION' || $g['protegida_correccion_oficial'])): ?><?=$h($g['nota_obtenida']??'Pendiente')?> (protegida)<?php else: ?><input type="number" min="0" max="10" step="0.0001" style="width:85px;padding:8px" aria-label="<?=$h($p['nombre'].' '.$student['numero_matricula'])?>" data-resource="<?=(int)$p['recurso_id']?>" data-enrollment="<?=(int)$student['matricula_asignatura_id']?>" value="<?=$h($g['nota_obtenida']??'')?>"><?php endif; ?></td>
<?php endforeach; ?>
<?php
$total=0.0; $weight=0.0; $complete=true;
foreach($columns as $p) {
    $g=$gradeMap[$student['matricula_asignatura_id']][$p['recurso_id']]??null;
    $w=(float)$p['ponderacion_parcial']; $weight+=$w;
    if(!$p['recurso_id'] || !$g || $g['nota_obtenida']===null || (float)$g['nota_maxima']<=0 || (float)$g['nota_obtenida']<0 || (float)$g['nota_obtenida']>(float)$g['nota_maxima']) { $complete=false; continue; }
    $total+=((float)$g['nota_obtenida']/(float)$g['nota_maxima'])*10*$w/100;
}
?>
<td><strong><?=$complete && abs($weight-100)<0.00001 ? $h(number_format($total,2,'.','')) : 'Pendiente'?></strong></td>
</tr><?php endforeach; ?>
</tbody></table></div>
<?php endforeach; ?>
<label>Motivo de modificación (obligatorio si cambia una nota existente)<input name="reason" maxlength="500" style="width:100%;padding:8px"></label>
<button class="btn btn-primary" type="submit">Guardar calificaciones</button>
</form>
</section>
