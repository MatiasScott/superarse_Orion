<?php
$h=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$url=rtrim($_ENV['APP_URL']??'','/').'/admin/academico/reportes/actas';
$query=http_build_query(array_merge($filters,['archivadas'=>$archived?'1':'0']));
?>
<div class="page-head"><div><span class="eyebrow">ACADÉMICO · REPORTES</span><h1>Borrador de acta de calificaciones</h1><p>Borrador de solo lectura. No constituye acta emitida.</p></div></div>
<style>
.history-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;align-items:end}
.history-field{display:flex;flex-direction:column;gap:6px;min-width:0;font-weight:600}
.history-field select{width:100%;min-width:0;padding:10px;border:1px solid #c4ced8;border-radius:7px;background:white;color:#172b43;font:inherit;font-weight:400}
.history-actions{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:16px 0}
.history-section{display:flex;gap:12px;align-items:end;flex-wrap:wrap}
.history-section .history-field{flex:1;min-width:220px}
</style>
<section class="card">
<form method="get" action="<?=$h($url)?>">
<div class="history-filters">
<?php foreach (['periodo'=>'Período','carrera'=>'Carrera','sede'=>'Sede','modalidad'=>'Modalidad','asignatura'=>'Asignatura'] as $key=>$label): ?>
<label class="history-field"><?=$h($label)?>
<select name="<?=$h($key)?>"><option value="">Todas las opciones</option>
<?php foreach ($options[$key] as $option): ?>
<option <?php if ($key==='asignatura'): ?>data-carrera="<?=(int)$option['carrera_id']?>"<?php endif; ?> value="<?=(int)$option['id']?>" <?=(string)$filters[$key]===(string)$option['id']?'selected':''?>><?=$h($option['nombre'])?></option>
<?php endforeach; ?>
</select></label>
<?php endforeach; ?>
</div><div class="history-actions">
<label><input type="checkbox" name="archivadas" value="1" <?=$archived?'checked':''?>> Incluir secciones archivadas o cerradas</label>
<button class="btn btn-primary">Buscar</button><a href="<?=$h($url)?>">Limpiar filtros</a></div>
</form>
<script>
(function(){
    const form=document.currentScript.previousElementSibling;
    const career=form.querySelector('select[name="carrera"]');
    const subject=form.querySelector('select[name="asignatura"]');
    const options=Array.from(subject.options).slice(1);
    function refresh(){
        const selected=subject.value;
        subject.replaceChildren(new Option('Todas las opciones',''));
        options.filter(o=>!career.value || o.dataset.carrera===career.value).forEach(o=>subject.append(o));
        subject.value=selected;
        if(subject.selectedIndex<0) subject.value='';
    }
    career.addEventListener('change',refresh);
    refresh();
})();
</script>
<form method="get" action="<?=$h($url)?>">
<?php foreach ($filters as $key=>$value): ?><input type="hidden" name="<?=$h($key)?>" value="<?=$h($value)?>"><?php endforeach; ?>
<input type="hidden" name="archivadas" value="<?=$archived?'1':'0'?>">
<div class="history-section"><label class="history-field">Sección <select name="id" required><option value="">Seleccione</option>
<?php foreach ($sections as $s): ?><option value="<?=(int)$s['id']?>" <?=(int)$selected===(int)$s['id']?'selected':''?>><?=$h($s['periodo'].' · '.$s['oferta'].' · '.$s['nombre'].' · '.$s['estado'])?></option><?php endforeach; ?>
</select></label><button class="btn btn-primary">Consultar</button></div>
</form>
<p><?=count($sections)?> secciones disponibles.</p>
<?php if (!$sections): ?><p role="status">No hay secciones con estos filtros. Para períodos históricos, incluya secciones archivadas y pruebe con todas las modalidades: algunas ofertas Q10 no tienen modalidad registrada.</p><?php endif; ?>
</section>
<?php if ($matrix!==null): ?>
<section class="card">
<?php foreach ($matrix['metadata'] as $key=>$value): ?><p><strong><?=$h($key)?>:</strong> <?=$h($value)?></p><?php endforeach; ?>
<?php if ($canExcel): ?><a class="btn" href="<?=$h($url.'/excel?'.$query.'&id='.$selected)?>">Descargar Excel</a><?php endif; ?>
<?php if ($canPdf): ?><a class="btn" href="<?=$h($url.'/pdf?'.$query.'&id='.$selected)?>">Descargar PDF</a><?php endif; ?>
<?php if ($eligibility!==null): ?>
<h2>Validación previa al cierre</h2>
<p><strong><?=$eligibility['eligible']?'Sin bloqueos preliminares':'Cierre bloqueado'?></strong> · Pendientes: <?=(int)$eligibility['pending']?>. Esta revisión no emite actas.</p>
<div class="table-scroll"><table><thead><tr><th>Estudiante</th><th>Definitiva Orion</th><th>Definitiva Q10 / fuente</th><th>Validación</th></tr></thead><tbody>
<?php foreach ($eligibility['rows'] as $item): ?>
<tr><td><?=$h($item['estudiante']['estudiante'])?></td><td><?=$h($item['resultado']['nota_final_definitiva']??'')?></td><td>
<?php foreach ($item['notas_q10'] as $note): ?><div><?=$h($note['nota_final']??'Sin nota')?> / <?=$h($note['source_grade_id'])?></div><?php endforeach; ?>
</td><td><?=$h(str_replace('_',' ',$item['estado']))?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<?php if ($canValidate && $eligibility['eligible']): ?>
<form method="post" action="<?=$h($url.'/validar')?>">
<input type="hidden" name="_csrf" value="<?=$h($csrf)?>">
<input type="hidden" name="id" value="<?=(int)$selected?>">
<input type="hidden" name="hash" value="<?=$h($eligibility['hash'])?>">
<label>Justificación de la revisión <textarea name="observacion" required maxlength="1000" rows="3"></textarea></label>
<button class="btn btn-primary" type="submit">Registrar revisión</button>
</form>
<?php endif; ?>
<h2>Historial de revisiones</h2>
<?php if (!$reviews): ?><p>No hay revisiones registradas.</p><?php endif; ?>
<?php foreach ($reviews as $review): ?>
<p>Usuario #<?=(int)$review['usuario_id']?> · <?=$h($review['created_at'])?> · <?=$h($review['observacion'])?> · <?=$eligibility['eligible'] && hash_equals($eligibility['hash'],$review['huella'])?'Coincide con evidencia actual':'No vigente'?></p>
<?php endforeach; ?>
<p>Solo resultados oficiales Orion. Los pendientes requieren validación antes de emitir un acta.</p>
<div class="table-scroll" style="overflow:auto"><table><thead><tr><?php foreach ($matrix['headers'] as $header): ?><th><?=$h($header)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($matrix['rows'] as $row): ?><tr><?php foreach ($row as $value): ?><td><?=$h($value??'')?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div>
</section>
<?php endif; ?>
