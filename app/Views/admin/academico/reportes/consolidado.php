<?php
$h=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$url=rtrim($_ENV['APP_URL']??'','/').'/admin/academico/reportes/consolidado';
?>
<div class="page-head"><div><span class="eyebrow">ACADÉMICO · REPORTES</span><h1>Consolidado de calificaciones</h1><p>Consulta de resultados registrados. No constituye certificación.</p></div></div>
<section class="card">
<form method="get" action="<?=$h($url)?>" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
<label style="flex:1;min-width:220px">Oferta académica
<select name="oferta" required style="display:block;width:100%;padding:10px;border:1px solid #c4ced8;border-radius:7px">
<option value="">Seleccione una oferta</option>
<?php foreach ($offers as $o): ?><option value="<?=(int)$o['id']?>" <?=($selected && (int)$selected['id']===(int)$o['id'])?'selected':''?>><?=$h($o['periodo'].' · '.$o['nombre'])?></option><?php endforeach; ?>
</select></label><button class="btn btn-primary">Consultar</button>
</form>
</section>
<?php if ($matrix!==null): ?>
<section class="card">
<h2><?=$h($selected['nombre'])?></h2><p><?=$h($selected['periodo'])?> · <?=count($matrix['rows'])?> matrículas · <?=count($matrix['subjects'])?> asignaturas</p>
<div style="display:flex;gap:12px;flex-wrap:wrap"><a class="btn" href="<?=$h($url.'/excel?oferta='.$selected['id'])?>">Descargar Excel</a><a class="btn" href="<?=$h($url.'/pdf?oferta='.$selected['id'])?>">Descargar PDF</a></div>
<p>Los resultados no oficiales se identifican expresamente. Las celdas vacías no equivalen a cero. Los registros múltiples requieren revisión. Esta consulta no incorpora evidencia documental Q10.</p>
<div class="table-scroll" style="overflow:auto"><table><thead><tr>
<?php foreach ($matrix['groups'] as $i=>$g): ?><th colspan="<?=$i===0?2:count($g['indices'])?>"><?=$h($g['label'])?></th><?php endforeach; ?>
</tr><tr><?php foreach ($matrix['headers'] as $i=>$v): if ($i===2) continue; ?><th><?=$h($v)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($matrix['rows'] as $row): ?><tr><?php foreach ($row as $i=>$v): if ($i===2) continue; ?><td><?=$h($v??'')?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div>
</section>
<?php endif; ?>
