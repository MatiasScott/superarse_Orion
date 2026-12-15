<?php
$h=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$u=rtrim($_ENV['APP_URL']??'','/');
$notice=\App\Core\Session::get('gradebook_notice');
\App\Core\Session::set('gradebook_notice',null);
?>
<div class="page-head"><div><span class="eyebrow">ACADÉMICO · EVALUACIÓN</span><h1>Recursos evaluables</h1><p>Sección #<?=(int)$sectionId?> · Escala de 0 a 10</p></div><a href="<?=$h($u)?>/admin/academico/evaluacion/secciones">Volver a secciones</a></div>
<section class="card">
<?php if($notice): ?><p role="status"><?=$h($notice)?></p><?php endif; ?>
<div class="table-scroll"><table><thead><tr><th>Parcial</th><th>Parámetro</th><th>Peso</th><th>Recurso</th></tr></thead><tbody>
<?php foreach($parameters as $p): ?>
<tr><td><?=$h($p['parcial'])?></td><td><?=$h($p['nombre'])?></td><td><?=$h($p['ponderacion_parcial'])?>%</td><td>
<?php if($p['recurso_id']): ?><?=$h($p['recurso'])?>
<?php else: ?><form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/recursos/crear">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<input type="hidden" name="id" value="<?=(int)$sectionId?>">
<input type="hidden" name="parameter" value="<?=(int)$p['id']?>">
<input name="name" aria-label="Nombre del recurso" required maxlength="255" value="<?=$h($p['nombre'])?>">
<button class="btn btn-primary" type="submit">Crear recurso</button></form><?php endif; ?>
</td></tr><?php endforeach; ?>
<?php if(!$parameters): ?><tr><td colspan="4">No hay parámetros activos asignados a esta sección.</td></tr><?php endif; ?>
</tbody></table></div></section>
