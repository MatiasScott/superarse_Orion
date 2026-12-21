<?php
$h=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$url=rtrim($_ENV['APP_URL']??'','/').'/admin/academico/reportes/consolidado';
?>
<div class="page-head"><div><span class="eyebrow">ACADÉMICO · REPORTES</span><h1>Consolidado de calificaciones</h1><p>Consulta de resultados registrados. No constituye certificación.</p></div></div>
<style>
/* Prevent the grid item's intrinsic table width from expanding the shell. */
.shell > main {min-width:0;}
.orion-consolidado {width:100%;}
.orion-consolidado .table-scroll {width:100%;min-width:0;}
.orion-consolidado form {max-width:760px;}
.orion-consolidado form label {flex:1 1 280px;min-width:0;max-width:100%;}
.orion-consolidado form button {flex:0 0 auto;}
.orion-consolidado td:nth-child(4n+2):nth-child(n+6) {white-space:normal;min-width:180px;max-width:240px;overflow-wrap:anywhere;}

.orion-consolidado {min-width:0;max-width:100%;overflow:hidden;}
.orion-consolidado select {min-width:0;max-width:100%;}
.orion-consolidado .table-scroll {max-width:100%;max-height:70vh;overflow:auto;}
.orion-consolidado table {width:max-content;min-width:100%;border-collapse:separate;border-spacing:0;}
.orion-consolidado th,.orion-consolidado td {min-width:100px;white-space:nowrap;}
.orion-consolidado thead {position:sticky;top:0;z-index:4;background:#f8fafc;}
.orion-consolidado tbody td:nth-child(1),.orion-consolidado thead tr:nth-child(2) th:nth-child(1) {position:sticky;left:0;width:140px;min-width:140px;max-width:140px;background:#f8fafc;z-index:2;box-sizing:border-box;}
.orion-consolidado tbody td:nth-child(2),.orion-consolidado thead tr:nth-child(2) th:nth-child(2) {position:sticky;left:140px;width:280px;min-width:280px;max-width:280px;white-space:normal;background:#f8fafc;z-index:2;box-sizing:border-box;}
.orion-consolidado thead tr:nth-child(2) th:nth-child(-n+2) {z-index:5;}
.orion-consolidado thead tr:first-child th:first-child {position:sticky;left:0;z-index:6;background:#f8fafc;}
</style>
<section class="card orion-consolidado">
<form method="get" action="<?=$h($url)?>" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
<label >Oferta académica
<select name="oferta" required style="display:block;width:100%;padding:10px;border:1px solid #c4ced8;border-radius:7px">
<option value="">Seleccione una oferta</option>
<?php foreach ($offers as $o): ?><option value="<?=(int)$o['id']?>" <?=($selected && (int)$selected['id']===(int)$o['id'])?'selected':''?>><?=$h($o['periodo'].' · '.$o['nombre'])?></option><?php endforeach; ?>
</select></label><button class="btn btn-primary" type="submit">Consultar</button>
</form>
</section>
<?php if ($matrix!==null): ?>
<section class="card orion-consolidado">
<h2><?=$h($selected['nombre'])?></h2><p><?=$h($selected['periodo'])?> · <?=count($matrix['rows'])?> matrículas · <?=count($matrix['subjects'])?> asignaturas</p>
<div style="display:flex;gap:12px;flex-wrap:wrap"><a class="btn" href="<?=$h($url.'/excel?oferta='.$selected['id'])?>">Descargar Excel</a><a class="btn" href="<?=$h($url.'/pdf?oferta='.$selected['id'])?>">Descargar PDF</a></div>
<p>Los resultados no oficiales se identifican expresamente. Las celdas vacías no equivalen a cero. Los registros múltiples requieren revisión. Las notas históricas Q10 se muestran cuando no existe resultado Orion; si coexisten, se conserva el resultado Orion y se indica la fuente Q10 disponible. No constituye oficialización.</p>
<div class="table-scroll" style="overflow:auto"><table><thead><tr>
<?php foreach ($matrix['groups'] as $i=>$g): ?><th colspan="<?=$i===0?2:count($g['indices'])?>"><?=$h($g['label'])?></th><?php endforeach; ?>
</tr><tr><?php foreach ($matrix['headers'] as $i=>$v): if ($i===2) continue; ?><th><?=$h($v)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($matrix['rows'] as $row): ?><tr><?php foreach ($row as $i=>$v): if ($i===2) continue; ?><td><?=$h($v??'')?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div>
</section>
<?php endif; ?>
