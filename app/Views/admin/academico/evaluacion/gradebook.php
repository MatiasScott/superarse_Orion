<?php
$h=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$u=rtrim($_ENV['APP_URL']??'','/');
$notice=\App\Core\Session::get('gradebook_notice');
\App\Core\Session::set('gradebook_notice',null);
?>
<div class="page-head"><div><span class="eyebrow">ACADÉMICO · EVALUACIÓN</span><h1>Recursos evaluables</h1><p>Sección #<?=(int)$sectionId?> · Escala de 0 a 10</p></div><a href="<?=$h($u)?>/admin/academico/evaluacion/secciones">Volver a secciones</a></div>
<section class="card">
<?php if($canResources): ?><form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear" style="margin-bottom:1rem">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<input type="hidden" name="id" value="<?=(int)$sectionId?>">
<input type="hidden" name="generate_all" value="1">
<button class="btn btn-primary" type="submit">Generar recursos pendientes de esta sección</button>
</form><?php endif; ?>
<?php if($notice): ?><p role="status"><?=$h($notice)?></p><?php endif; ?>
<div class="table-scroll"><table><thead><tr><th>Parcial</th><th>Parámetro</th><th>Peso</th><th>Recurso</th></tr></thead><tbody>
<?php foreach($parameters as $p): ?>
<tr><td><?=$h($p['parcial'])?></td><td><?=$h($p['nombre'])?></td><td><?=$h($p['ponderacion_parcial'])?>%</td><td>
<?php if($p['recurso_id']): ?><?=$h($p['recurso'])?>
<?php elseif($canResources): ?><form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<input type="hidden" name="id" value="<?=(int)$sectionId?>">
<input type="hidden" name="parameter" value="<?=(int)$p['id']?>">
<input style="width:100%;min-width:220px;padding:8px;border:1px solid #aab7c4;border-radius:6px;box-sizing:border-box" name="name" aria-label="Nombre del recurso" required maxlength="255" value="<?=$h($p['nombre'])?>">
<button class="btn btn-primary" type="submit">Crear recurso</button></form><?php else: ?>Pendiente<?php endif; ?>
</td></tr><?php endforeach; ?>
<?php if(!$parameters): ?><tr><td colspan="4">No hay parámetros activos asignados a esta sección.</td></tr><?php endif; ?>
</tbody></table></div></section>

<section class="card" style="margin-top:1rem">
<h2>Matriz de calificaciones</h2>
<?php if($canImport??false): ?>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear" onsubmit="return confirm('¿Importar las notas Moodle de esta sección? Las discrepancias protegidas se omitirán.');">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<input type="hidden" name="id" value="<?=(int)$sectionId?>">
<input type="hidden" name="import_moodle" value="1">
<button class="btn btn-primary" type="submit">Sincronizar desde Moodle</button>
</form>
<?php endif; ?>
<style>.grade-history[hidden]{display:none!important}.grade-history{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;padding:3px;margin:2px 0 0 4px;vertical-align:middle;border:0;border-radius:5px;background:transparent;color:#0b365e;cursor:pointer}.grade-history:hover,.grade-history:focus-visible{background:#e1eaf4;outline:2px solid #7896b4}</style>
<?php if($canAudit): ?><label><input type="checkbox" id="audit-mode"> Modo auditoría</label><?php endif; ?>
<p>Ingrese notas de 0 a 10. Los campos vacíos no eliminan notas. Las notas de parciales abiertos son provisionales. Los resultados oficiales se muestran cuando el parcial está cerrado y consolidado.</p>
<?php
$pendingMap=[]; foreach($pendingCorrections??[] as $c) $pendingMap[$c['matricula_asignatura_id']][$c['recurso_id']]=$c;
$gradeMap=[];
foreach($grades as $g) $gradeMap[$g['matricula_asignatura_id']][$g['recurso_id']]=$g;
$historyMap=[]; foreach($history as $item) $historyMap[$item['matricula_asignatura_id']][$item['recurso_id']][]=$item;
$officialMap=[]; foreach($officialPartials??[] as $op) $officialMap[$op['matricula_asignatura_id']][$op['parcial_id']]=$op;
$closed=[]; foreach($closures??[] as $cl) $closed[$cl['id']]=!(int)$cl['editable'];
$groups=[];
foreach($parameters as $p) $groups[$p['parcial_id']][]=$p;
?>
<?php if(!$enrollments): ?><p>No existen matrículas habilitadas para cursar esta sección.</p><?php endif; ?>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear" onsubmit="const entries=[]; for(const el of this.querySelectorAll('[data-resource]')){if(el.value!==el.defaultValue && el.value!=='') entries.push({resource:Number(el.dataset.resource),enrollment:Number(el.dataset.enrollment),note:el.value});} this.elements.entries.value=JSON.stringify(entries);">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<input type="hidden" name="id" value="<?=(int)$sectionId?>">
<input type="hidden" name="save_grades" value="1">
<input type="hidden" name="entries" value="[]">
<?php foreach($groups as $partial=>$columns): ?>
<h3><?=$h($columns[0]['parcial'])?></h3>
<div style="overflow-x:auto"><table><thead><tr><th style="min-width:210px">Estudiante</th>
<?php foreach($columns as $p): ?><th style="min-width:130px"><?=$h($p['nombre'])?> (<?=$h($p['ponderacion_parcial'])?>%)</th><?php endforeach; ?>
<th style="min-width:110px">Nota final del parcial</th></tr></thead><tbody>
<?php foreach($enrollments as $student): ?><tr><td><strong><?=$h($student['estudiante'])?></strong><div style="font-size:.78rem;color:#64748b;overflow-wrap:anywhere"><?=$h($student['numero_matricula'])?></div></td>
<?php foreach($columns as $p): $g=$gradeMap[$student['matricula_asignatura_id']][$p['recurso_id']]??null; ?>
<td><?php if(!$p['recurso_id']): ?>Sin recurso<?php elseif($g && ($g['estado']!=='REGISTRADA' || $g['origen']!=='ORION' || $g['protegida_correccion_oficial'])): ?><?=$h($g['nota_obtenida']??'Pendiente')?> <small>(<?=$h($g['protegida_correccion_oficial']?'Protección oficial':$g['origen'])?>)</small><?php elseif(!empty($p['vinculado_moodle'])): ?><?=$h($g['nota_obtenida']??'Pendiente')?> <small>(Moodle)</small><?php elseif(!empty($closed[$p['parcial_id']])): ?><?=$h($g['nota_obtenida']??'Pendiente')?> <small>(Cerrado)</small><?php elseif(($g && !$canModify)||(!$g && !$canRegister)): ?><?=$h($g['nota_obtenida']??'Pendiente')?><?php else: ?><input type="number" min="0" max="10" step="0.0001" style="width:85px;padding:8px" aria-label="<?=$h($p['nombre'].' '.$student['numero_matricula'])?>" data-resource="<?=(int)$p['recurso_id']?>" data-enrollment="<?=(int)$student['matricula_asignatura_id']?>" value="<?=$h($g['nota_obtenida']??'')?>"><?php endif; ?>
<?php $pending=$pendingMap[$student['matricula_asignatura_id']][$p['recurso_id']]??null; ?>
<?php if($pending): ?><div style="font-size:.8rem;color:#92400e">Solicitud #<?=(int)$pending['id']?> · <?=$h($pending['estado'])?> · propuesta <?=$h($pending['nota_nueva'])?></div><?php endif; ?>
<?php if(empty($closed[$p['parcial_id']]) && !$pending && ($canCorrect??false) && !empty($p['vinculado_moodle']) && $g && $g['nota_obtenida']!==null && !$g['protegida_correccion_oficial'] && $g['estado']==='REGISTRADA' && in_array($g['origen'],['MOODLE','CORRECCION_SIGA'],true)): ?>
<button type="button" class="btn grade-correct" data-r="<?=(int)$p['recurso_id']?>" data-e="<?=(int)$student['matricula_asignatura_id']?>" data-note="<?=$h($g['nota_obtenida'])?>" data-label="<?=$h($student['estudiante'].' · '.$p['nombre'])?>">Corregir</button>
<?php endif; ?>
<?php if($canAudit && $g): ?><button type="button" hidden class="grade-history" title="Para ver el historial dar clic" aria-label="Para ver el historial dar clic" data-history="history-<?=(int)$student['matricula_asignatura_id']?>-<?=(int)$p['recurso_id']?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 12a9 9 0 1 0 2.7-6.4L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/></svg></button><template id="history-<?=(int)$student['matricula_asignatura_id']?>-<?=(int)$p['recurso_id']?>"><h3><?=$h($student['estudiante'])?> · <?=$h($p['nombre'])?></h3><?php foreach($historyMap[$student['matricula_asignatura_id']][$p['recurso_id']]??[] as $item): ?><article style="padding:12px;border-bottom:1px solid #ddd"><strong><?=$h($item['changed_at'])?></strong><p>Usuario: <?=$h(trim($item['usuario'])?:($item['cambiado_por_usuario_id']?'Usuario #'.$item['cambiado_por_usuario_id']:'No identificado'))?></p><p>Nota anterior: <?=$h($item['nota_anterior']??'Sin nota')?> → Nota nueva: <?=$h($item['nota_nueva']??'Sin nota')?></p><p>Origen: <?=$h($item['origen'])?> · Motivo: <?=$h($item['motivo'])?></p></article><?php endforeach; ?><?php if(empty($historyMap[$student['matricula_asignatura_id']][$p['recurso_id']])): ?><p>No hay historial registrado.</p><?php endif; ?></template><?php endif; ?></td>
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
<?php $op=$officialMap[$student['matricula_asignatura_id']][$partial]??null; ?>
<td><strong><?=$op ? $h($op['nota_parcial']) : ($complete && abs($weight-100)<0.00001 ? $h(number_format($total,2,'.','')) : 'Pendiente')?></strong><div><small><?=$op?'Oficial':'Provisional'?></small></div></td>
</tr><?php endforeach; ?>
</tbody></table></div>
<?php endforeach; ?>
<?php if($canRegister||$canModify): ?><label>Motivo de modificación (obligatorio si cambia una nota existente)<input name="reason" maxlength="500" style="width:100%;padding:8px"></label>
<button class="btn btn-primary" type="submit">Guardar calificaciones</button><?php endif; ?>
</form>
</section>

<section class="card" style="margin-top:1rem"><h2>Consolidado de calificaciones finales</h2>
<p>Resultados calculados desde parciales oficiales. La oficialización almacena el resultado definitivo; no genera todavía un acta.</p>
<?php $finalMap=[]; foreach($finalResults??[] as $fr) $finalMap[$fr['matricula_asignatura_id']]=$fr; ?>
<?php if(($canClose??false) && !$finalMap && !empty($closures) && !array_filter($closures,static fn($cl)=>$cl['estado']!=='CERRADO')): ?>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear" onsubmit="return confirm('¿Oficializar resultados? Se bloqueará la reapertura ordinaria.');">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>"><input type="hidden" name="id" value="<?=(int)$sectionId?>"><input type="hidden" name="finalize_results" value="1"><button class="btn btn-primary">Oficializar notas finales</button></form><?php endif; ?>
<div class="table-scroll"><table><thead><tr><th>Estudiante</th>
<?php foreach($closures??[] as $cl): ?><th><?=$h($cl['nombre'])?> (<?=$h($cl['ponderacion_nota_final'])?>%)</th><?php endforeach; ?>
<th>Nota final calculada</th><th>Nota definitiva</th><th>Estado</th></tr></thead><tbody>
<?php foreach($enrollments as $student): $sum=0; $weights=0; $ready=!empty($closures); ?>
<tr><td><?=$h($student['estudiante'])?></td>
<?php foreach($closures??[] as $cl): $op=$officialMap[$student['matricula_asignatura_id']][$cl['id']]??null; $weights+=(float)$cl['ponderacion_nota_final']; if(!$op || $cl['estado']!=='CERRADO') $ready=false; else $sum+=(float)$op['aporte_nota_final']; ?>
<td><?=$op?$h($op['nota_parcial']):'Pendiente'?></td><?php endforeach; ?>
<?php $ready=$ready && abs($weights-100)<0.00001 && $sum>=0 && $sum<=10; ?>
<td><strong><?=$ready?$h(number_format(round($sum,2,PHP_ROUND_HALF_UP),2,'.','')):'Pendiente'?></strong></td><?php $fr=$finalMap[$student['matricula_asignatura_id']]??null; ?><td><?=$fr && $fr['oficial']?$h($fr['nota_final_definitiva']??'Pendiente'):'Pendiente'?></td><td><?=$fr && $fr['oficial']?$h($fr['codigo']).' · Oficial':($fr?$h($fr['codigo']).' · Pendiente de oficialización':($ready?'Parciales consolidados':'Pendiente de consolidación'))?></td></tr>
<?php endforeach; ?></tbody></table></div></section>
<section class="card" style="margin-top:1rem"><h2>Exámenes supletorios</h2>
<p>La aprobación del examen se evalúa con la política original del estudiante. La nota definitiva al aprobar es 7.00 en la política piloto.</p>
<?php $examNames=[]; foreach($enrollments as $student) $examNames[$student['matricula_asignatura_id']]=$student['estudiante']; ?>
<?php if(empty($supplementary)): ?><p>No existen supletorios registrados en esta sección.</p><?php else: ?>
<div class="table-scroll"><table><thead><tr><th>Estudiante</th><th>Ordinaria</th><th>Mínimo requerido</th><th>Fecha programada</th><th>Examen</th><th>Estado</th><th>Definitiva</th><th>Registro</th></tr></thead><tbody>
<?php foreach($supplementary as $exam): $eid=(int)$exam['matricula_asignatura_id']; ?>
<tr><td><?=$h($examNames[$eid]??('Matrícula #'.$eid))?></td><td><?=$h($exam['nota_final_ordinaria'])?></td><td><?=$h($exam['nota_minima_supletorio']??'Sin regla')?></td><td><?=$h($exam['fecha_programada']??'Sin programar')?></td><td><?=$h($exam['nota_supletorio']??'Pendiente')?></td><td><?=$h($exam['estado'])?><?=$exam['oficial']?' · Oficial':''?></td><td><?=$h($exam['nota_final_definitiva']??'Pendiente')?></td><td>
<?php if(($canRecordExam??false) && isset($examNames[$eid]) && !$exam['oficial'] && $exam['nota_supletorio']===null && $exam['estado']==='PENDIENTE' && $exam['nota_minima_supletorio']!==null): ?>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear" onsubmit="return confirm('¿Confirmar fecha del examen?');">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>"><input type="hidden" name="id" value="<?=(int)$sectionId?>"><input type="hidden" name="schedule_exam" value="1"><input type="hidden" name="enrollment" value="<?=$eid?>">
<label>Fecha y hora (hora del servidor) <input type="datetime-local" name="exam_date" required></label><button class="btn btn-primary" type="submit">Programar examen</button></form>
<?php endif; ?>
<?php if(($canRecordExam??false) && isset($examNames[$eid]) && !$exam['oficial'] && $exam['nota_supletorio']===null && $exam['nota_minima_supletorio']!==null && in_array($exam['estado'],['PENDIENTE','PROGRAMADO'],true)): ?>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear" onsubmit="return confirm('¿Registrar examen? No podrá modificarse por esta vía.');">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>"><input type="hidden" name="id" value="<?=(int)$sectionId?>"><input type="hidden" name="record_exam" value="1"><input type="hidden" name="enrollment" value="<?=$eid?>">
<label>Nota <input type="number" name="exam_note" min="0" max="10" step="0.01" required></label>
<label>Observación <input name="exam_reason" maxlength="500" required></label><button class="btn btn-primary" type="submit">Registrar examen</button></form>
<?php else: ?><?=$h($exam['fecha_rendida']??'—')?><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<section class="card" style="margin-top:1rem"><h2>Cierre de parciales</h2><p>El cierre consolida el resultado oficial del parcial; la reapertura invalida su oficialidad.</p>
<?php foreach($closures??[] as $cl): ?><div style="padding:12px;border-bottom:1px solid #ddd"><strong><?=$h($cl['nombre'])?> · <?=$h($cl['estado'])?></strong>
<?php if(($cl['editable'] && $canClose)||(!$cl['editable'] && $canReopen && empty($finalMap))): ?>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear" onsubmit="return confirm('¿Confirmar cambio de estado del parcial?');">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>"><input type="hidden" name="id" value="<?=(int)$sectionId?>"><input type="hidden" name="partial_id" value="<?=(int)$cl['id']?>"><input type="hidden" name="partial_action" value="<?=$cl['editable']?'close':'reopen'?>">
<label>Motivo <input name="closure_reason" required maxlength="255"></label><button class="btn btn-primary" type="submit"><?=$cl['editable']?'Cerrar parcial':'Reabrir parcial'?></button></form>
<?php endif; ?></div><?php endforeach; ?></section>
<?php if($canAudit): ?><dialog id="grade-audit-dialog" style="width:min(760px,90vw);max-height:85vh;border:1px solid #aab7c4;border-radius:12px;padding:24px"><h2>Historial de calificación</h2><div id="grade-audit-content"></div><button type="button" class="btn btn-primary" id="grade-audit-close">Cerrar</button></dialog><script>(()=>{const d=document.getElementById('grade-audit-dialog');const mode=document.getElementById('audit-mode');mode.checked=false;const toggle=()=>document.querySelectorAll('.grade-history').forEach(b=>b.hidden=!mode.checked);mode.addEventListener('change',toggle);toggle();document.querySelectorAll('.grade-history').forEach(b=>b.addEventListener('click',()=>{document.getElementById('grade-audit-content').replaceChildren(document.getElementById(b.dataset.history).content.cloneNode(true));d.showModal();}));document.getElementById('grade-audit-close').addEventListener('click',()=>d.close());})();</script><?php endif; ?>

<?php if($canImport??false): ?>
<section class="card" style="margin-top:1rem">
<h2>Monitor de sincronización Moodle</h2>
<?php if($canConfigure??false): ?>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<input type="hidden" name="id" value="<?=(int)$sectionId?>">
<input type="hidden" name="save_sync_settings" value="1">
<label><input type="checkbox" name="habilitado" value="1" <?=!empty($syncSettings['habilitado'])?'checked':''?>> Habilitar sincronización automática</label>
<label>Frecuencia <select name="intervalo"><?php foreach([1,5,10,15,30] as $n): ?><option value="<?=$n?>" <?=$n===(int)($syncSettings['intervalo_minutos']??5)?'selected':''?>><?=$n?> minutos</option><?php endforeach; ?></select></label>
<button class="btn btn-primary" type="submit">Guardar configuración</button>
<p>Configuración global. Requiere ejecutor periódico en el VPS y habilitación de integración.</p>
</form>
<?php endif; ?>
<p>Últimas 10 ejecuciones del servicio centralizado. Fechas en UTC.</p>
<div class="table-scroll"><table><thead><tr><th>Ejecución</th><th>Modo</th><th>Inicio</th><th>Fin</th><th>Estado</th><th>Secciones</th><th>Errores</th></tr></thead><tbody>
<?php foreach($syncRuns??[] as $run): ?>
<tr><td><?=(int)$run['id']?></td><td><?=$h($run['modo'])?></td><td><?=$h($run['iniciado_at'])?></td><td><?=$h($run['finalizado_at']??'Pendiente')?></td><td><?=$h($run['estado'])?></td><td><?=(int)$run['secciones']?></td><td><?=(int)$run['errores']?></td></tr>
<?php endforeach; ?>
<?php if(empty($syncRuns)): ?><tr><td colspan="7">No hay ejecuciones registradas.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php endif; ?>

<?php if($canCorrect??false): ?>
<section class="card" style="margin-top:1rem">
<h2>Corrección Moodle · prueba aislada</h2>
<p>Seleccione «Corregir» en una nota Moodle de la matriz. Registrar una solicitud no cambia la nota. El ejecutor centralizado procesa las solicitudes cuando está habilitado. Mientras se desarrolla en local, puede utilizar el procesamiento manual de respaldo.</p>
<p id="correction-refresh-status" role="status"></p><button type="button" class="btn" onclick="if(confirm('¿Actualizar la página? Los cambios manuales sin guardar se perderán.')) location.reload()">Actualizar estados y notas</button>
<dialog id="grade-correction-dialog" style="width:min(560px,90vw);padding:24px;border:1px solid #aab7c4;border-radius:12px">
<h3>Solicitar corrección Moodle</h3><p id="correction-label"></p>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<input type="hidden" name="id" value="<?=(int)$sectionId?>">
<input type="hidden" name="request_correction" value="1">
<input type="hidden" name="resource"><input type="hidden" name="enrollment"><input type="hidden" name="expected">
<p>Nota actual: <strong id="correction-current"></strong></p>
<label>Nueva nota <input type="number" name="note" min="0" max="10" step="0.0001" required></label>
<p><label>Motivo <textarea name="reason" required maxlength="500" style="width:100%"></textarea></label></p>
<button type="submit" class="btn btn-primary">Registrar solicitud</button>
<button type="button" class="btn" id="correction-close">Cancelar</button>
</form></dialog>
<script>(()=>{const d=document.getElementById('grade-correction-dialog'),f=d.querySelector('form');document.querySelectorAll('.grade-correct').forEach(b=>b.addEventListener('click',()=>{f.reset();f.elements.resource.value=b.dataset.r;f.elements.enrollment.value=b.dataset.e;f.elements.expected.value=b.dataset.note;document.getElementById('correction-label').textContent=b.dataset.label;document.getElementById('correction-current').textContent=b.dataset.note;d.showModal();}));document.getElementById('correction-close').addEventListener('click',()=>d.close());})();</script>
<div class="table-scroll" id="correction-monitor"><table><thead><tr><th>Solicitud</th><th>Anterior</th><th>Nueva</th><th>Motivo</th><th>Estado</th><th>Fecha UTC</th><th>Intentos</th><th>Último intento UTC</th><th>Diagnóstico</th><th>Acción</th></tr></thead><tbody>
<?php foreach($corrections??[] as $c): ?>
<tr><td><?=(int)$c['id']?></td><td><?=$h($c['nota_anterior'])?></td><td><?=$h($c['nota_nueva'])?></td><td><?=$h($c['motivo'])?></td><td><?=$h($c['estado'])?></td><td><?=$h($c['creado_at'])?></td><td><?=(int)($c['intentos']??0)?></td><td><?=$h($c['ultimo_intento_at']??'—')?></td><td><?=$h($c['ultimo_error']??'—')?></td><td>
<?php if(in_array($c['estado'],['PENDIENTE','VERIFICAR'],true)): ?>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear" onsubmit="return confirm('¿Procesar esta corrección en el curso oculto de prueba?');">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<input type="hidden" name="id" value="2257">
<input type="hidden" name="process_correction" value="1">
<input type="hidden" name="correction_id" value="<?=(int)$c['id']?>">
<button class="btn btn-primary" type="submit">Procesar corrección</button>
</form>
<?php endif; ?>
<?php if($c['estado']==='PENDIENTE'): ?>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear" onsubmit="return confirm('¿Cancelar esta solicitud sin modificar la nota?');">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<input type="hidden" name="id" value="2257">
<input type="hidden" name="cancel_correction" value="1">
<input type="hidden" name="correction_id" value="<?=(int)$c['id']?>">
<label>Motivo de cancelación <input name="cancel_reason" required maxlength="500"></label>
<button type="submit" class="btn">Cancelar solicitud</button>
</form>
<?php elseif($c['estado']==='CONFLICTO'): ?>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear" onsubmit="return confirm('¿Aceptar la nota actual de Moodle y descartar la corrección solicitada?');">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<input type="hidden" name="id" value="2257">
<input type="hidden" name="accept_remote" value="1">
<input type="hidden" name="correction_id" value="<?=(int)$c['id']?>">
<label>Nota verificada en Moodle <input type="number" name="confirmed_grade" min="0" max="10" step="0.0001" required></label>
<label>Motivo de resolución <input name="resolution_reason" required maxlength="500"></label>
<button type="submit" class="btn">Aceptar nota Moodle</button>
</form>
<?php elseif(in_array($c['estado'],['CANCELADO','RESUELTO_MOODLE'],true)): ?>
<small><?=$h($c['motivo_resolucion']??'')?> · Usuario #<?=(int)($c['resuelto_por']??0)?> · <?=$h($c['resuelto_at']??'')?> UTC</small>
<?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></section>
<script>(()=>{const monitor=document.getElementById('correction-monitor'),status=document.getElementById('correction-refresh-status');let busy=false;const initial=()=>Array.from(monitor.querySelectorAll('tbody tr')).map(r=>Array.from(r.cells).slice(0,9).map(c=>c.textContent.trim()).join('|')).join('\n');const baseline=initial();setInterval(async()=>{if(busy||document.hidden)return;busy=true;try{const res=await fetch(location.href,{credentials:'same-origin',cache:'no-store'});if(!res.ok)return;const doc=new DOMParser().parseFromString(await res.text(),'text/html');const next=doc.getElementById('correction-monitor');if(!next)return;const signature=Array.from(next.querySelectorAll('tbody tr')).map(r=>Array.from(r.cells).slice(0,9).map(c=>c.textContent.trim()).join('|')).join('\n');if(signature!==baseline)status.textContent='Hay cambios en las solicitudes. Actualice estados y notas cuando termine de editar.';}catch(e){}finally{busy=false;}},15000);})();</script>
<?php endif; ?>
