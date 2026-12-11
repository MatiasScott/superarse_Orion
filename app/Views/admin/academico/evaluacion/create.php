<?php
$u=rtrim($_ENV['APP_URL']??'','/');
$h=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$error=\App\Core\Session::get('evaluacion_create_error');
\App\Core\Session::set('evaluacion_create_error',null);
?>
<div class="page-head"><div><span class="eyebrow">ACADÉMICO · EVALUACIÓN</span><h1>Nuevo esquema independiente</h1><p>Crea una identidad propia y una versión inicial en borrador.</p></div><a href="<?=$h($u)?>/admin/academico/evaluacion">Volver a esquemas</a></div>
<section class="card">
<?php if($error): ?><p role="alert"><strong><?=$h($error)?></strong></p><?php endif; ?>
<p>El nuevo esquema comienza sin parciales. Podrás aplicar una plantilla o configurar sus parámetros. No se publicará ni se asignará a secciones automáticamente.</p>
<form method="post" action="<?=$h($u)?>/admin/academico/evaluacion/nuevo/save">
<input type="hidden" name="_csrf" value="<?=$h(\App\Core\Csrf::token())?>">
<div class="form-grid">
<label>Código único<input name="codigo" required maxlength="60" pattern="[A-Za-z0-9_]{2,60}" placeholder="EVAL_PRACTICAS"></label>
<label>Nombre<input name="nombre" required maxlength="180"></label>
<label>Descripción<textarea name="descripcion" maxlength="2000" rows="3"></textarea></label>
<label>Vigente desde<input type="date" name="vigente_desde" required value="<?=date('Y-m-d')?>"></label>
</div><button type="submit" class="btn btn-primary">Crear esquema y borrador</button>
</form></section>
