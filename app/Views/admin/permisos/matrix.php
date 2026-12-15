<?php
use App\Core\Csrf;
$u=rtrim($_ENV['APP_URL']??'','/');
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$grouped=[];foreach($permissions as $p)if($p['activo'])$grouped[$p['modulo_nombre']][]=$p;
?>
<div class="page-head"><div><small>ADMINISTRACIÓN · ROLES</small><h1><?=$h($role['nombre'])?></h1><p><?=$h($role['descripcion']??'')?> · <?=$role['activo']?'Activo':'Inactivo'?></p></div><a href="<?=$h($u)?>/admin/roles">Volver</a></div>
<?php if($role['codigo']==='SUPER_ADMIN'): ?><p>Rol protegido con acceso global.</p><?php else: ?>
<div class="table-card" style="padding:20px">
<h2>Permisos asignados</h2>
<p>Seleccione los permisos necesarios para este rol.</p>
<form id="role-permissions" method="post" action="<?=$h($u)?>/admin/roles/permisos/save">
<input type="hidden" name="_csrf" value="<?=$h(Csrf::token())?>">
<input type="hidden" name="id" value="<?=(int)$role['id']?>">
<input type="hidden" name="matrix_present" value="1">
<label for="permission-search">Buscar permisos</label>
<input id="permission-search" type="search" placeholder="Nombre, código o descripción" style="width:100%;padding:10px;margin:8px 0">
<div id="permission-tabs" style="display:flex;gap:8px;flex-wrap:wrap;margin:12px 0">
<?php $i=0;foreach($grouped as $module=>$items):?><button type="button" class="btn" data-tab="<?=$i++?>"><?=$h($module)?> (<?=count($items)?>)</button><?php endforeach;?>
</div>
<?php $i=0;foreach($grouped as $module=>$items):?>
<section data-panel="<?=$i++?>"><h3><?=$h($module)?></h3>
<table><thead><tr><th>Categoría</th><th>Permiso</th><th><label><input type="checkbox" data-all> Seleccionar visibles</label></th></tr></thead><tbody>
<?php foreach($items as $p):?><tr data-permission><td><?=$h(explode('.',$p['codigo'])[1]??$module)?></td><td><strong><?=$h($p['nombre'])?></strong><div><small><?=$h($p['descripcion']??'')?> · <?=$h($p['codigo'])?></small></div></td><td><input type="checkbox" aria-label="<?=$h($p['nombre'])?>" name="permisos[]" value="<?=(int)$p['id']?>" <?=in_array((int)$p['id'],$selected,true)?'checked':''?>></td></tr><?php endforeach;?>
</tbody></table></section><?php endforeach;?>
<div class="actions" style="margin-top:20px"><strong id="permission-count"></strong> <a href="<?=$h($u)?>/admin/roles">Cancelar</a> <button class="btn" type="submit">Guardar permisos</button></div>
</form></div>
<script>
(()=>{const f=document.getElementById('role-permissions'),q=document.getElementById('permission-search'),panels=[...f.querySelectorAll('[data-panel]')],tabs=[...f.querySelectorAll('[data-tab]')];let active=0;
const refresh=()=>{const term=q.value.trim().toLowerCase();panels.forEach((p,i)=>{p.hidden=!term&&i!==active;const rows=[...p.querySelectorAll('[data-permission]')];rows.forEach(r=>r.hidden=!r.textContent.toLowerCase().includes(term));const visible=rows.filter(r=>!r.hidden).map(r=>r.querySelector('input'));const all=p.querySelector('[data-all]');all.checked=visible.length>0&&visible.every(c=>c.checked);all.indeterminate=visible.some(c=>c.checked)&&!all.checked;});tabs.forEach((t,i)=>t.setAttribute('aria-pressed',String(i===active)));document.getElementById('permission-count').textContent='Permisos seleccionados: '+f.querySelectorAll('input[name="permisos[]"]:checked').length;};
tabs.forEach((t,i)=>t.addEventListener('click',()=>{active=i;q.value='';refresh();}));q.addEventListener('input',refresh);f.addEventListener('change',e=>{if(e.target.matches('[data-all]'))e.target.closest('[data-panel]').querySelectorAll('[data-permission]').forEach(r=>{if(!r.hidden)r.querySelector('input').checked=e.target.checked;});refresh();});refresh();})();
</script>
<?php endif; ?>
