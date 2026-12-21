<?php
$h=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$url=rtrim($_ENV['APP_URL']??'','/').'/admin/academico/reportes/historico';
$query=http_build_query(array_merge($filters,['archivadas'=>$archived?'1':'0']));
?>
<div class="page-head"><div><span class="eyebrow">ACADÉMICO · REPORTES</span><h1>Histórico de notas</h1><p>Consulta institucional. No constituye certificación académica.</p></div></div>
<section class="card">
<form method="get" action="<?=$h($url)?>">
<?php foreach (['periodo'=>'Período','carrera'=>'Carrera','sede'=>'Sede','modalidad'=>'Modalidad','asignatura'=>'Asignatura'] as $key=>$label): ?>
<label><?=$h($label)?> (ID) <input type="number" min="1" name="<?=$h($key)?>" value="<?=$h($filters[$key])?>"></label>
<?php endforeach; ?>
<label><input type="checkbox" name="archivadas" value="1" <?=$archived?'checked':''?>> Incluir secciones archivadas</label>
<button class="btn btn-primary">Buscar</button>
</form>
<form method="get" action="<?=$h($url)?>">
<?php foreach ($filters as $key=>$value): ?><input type="hidden" name="<?=$h($key)?>" value="<?=$h($value)?>"><?php endforeach; ?>
<input type="hidden" name="archivadas" value="<?=$archived?'1':'0'?>">
<label>Sección <select name="id" required><option value="">Seleccione</option>
<?php foreach ($sections as $s): ?><option value="<?=(int)$s['id']?>" <?=(int)$selected===(int)$s['id']?'selected':''?>><?=$h($s['periodo'].' · '.$s['oferta'].' · '.$s['nombre'].' · '.$s['codigo'])?></option><?php endforeach; ?>
</select></label><button class="btn btn-primary">Consultar</button>
</form>
<p><?=count($sections)?> secciones disponibles.</p>
</section>
<?php if ($matrix!==null): ?>
<section class="card">
<?php foreach ($matrix['metadata'] as $key=>$value): ?><p><strong><?=$h($key)?>:</strong> <?=$h($value)?></p><?php endforeach; ?>
<?php if ($canExcel): ?><a class="btn" href="<?=$h($url.'/excel?'.$query.'&id='.$selected)?>">Descargar Excel</a><?php endif; ?>
<?php if ($canPdf): ?><a class="btn" href="<?=$h($url.'/pdf?'.$query.'&id='.$selected)?>">Descargar PDF</a><?php endif; ?>
<p>Las fuentes documentales Q10 se muestran separadas de los resultados oficiales.</p>
<div class="table-scroll" style="overflow:auto"><table><thead><tr><?php foreach ($matrix['headers'] as $header): ?><th><?=$h($header)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($matrix['rows'] as $row): ?><tr><?php foreach ($row as $value): ?><td><?=$h($value??'')?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div>
</section>
<?php endif; ?>
