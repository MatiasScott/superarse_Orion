<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Container,Csrf,Database,Request,Response,Session,View};
use App\Repositories\EvaluationRepository;
use App\Services\AccessService;

/** Diagnóstico de esquemas de evaluación, sin operaciones de escritura. */
final class EvaluationController
{
    private function repo(): EvaluationRepository
    {
        return new EvaluationRepository(Container::get(Database::class)->connection());
    }

    public function sections(Request $r): void
    {
        AccessService::require('academico.oferta.ver');
        $repo=$this->repo();
        View::render('admin/academico/evaluacion/sections', [
            'title'=>'Esquemas por sección',
            'sections'=>$repo->sectionAssignments(),
            'versions'=>$repo->assignableVersions(),
            'canReassign'=>array_reduce((array)Session::get('roles',[]),static fn(bool $ok,array $role):bool=>$ok || in_array(strtoupper((string)($role['codigo']??'')),['TIC','TICS','COORD_TICS','COORDINADOR_TICS','COORDINADOR_TIC','ADMIN_TICS','ADMIN_TIC','SOPORTE_TICS','SOPORTE_TIC'],true),false),
        ]);
    }

    public function batchForm(Request $r): void
    {
        AccessService::require('academico.oferta.gestionar');
        $repo=$this->repo();
        View::render('admin/academico/evaluacion/batch', $repo->batchOptions()+['title'=>'Asignación masiva','versions'=>$repo->assignableVersions(),'rows'=>null,'rules'=>$repo->rules(),'sections'=>$repo->sectionAssignments()]);
    }

    public function batchSave(Request $r): void
    {
        AccessService::require('academico.oferta.gestionar');
        if (!Csrf::validate((string)$r->input('_csrf'))) Response::abort(419,'CSRF inválido.');
        $repo=$this->repo();$data=$repo->batchOptions()+['title'=>'Asignación masiva','versions'=>$repo->assignableVersions(),'rows'=>null,'rules'=>$repo->rules(),'sections'=>$repo->sectionAssignments()];
        try {
            $op=$r->input('operacion');
            $actor=(int)(Session::get('auth_user')['id']??0);
            if($op==='regla'){$repo->saveRule((string)$r->input('alcance'),(int)$r->input('objetivo'),(int)$r->input('esquema'),$actor,$r->input('activo')==='1');$data['rules']=$repo->rules();}
            elseif($op==='tipo'){$repo->classifySubject((int)$r->input('asignatura'),(string)$r->input('tipo'),$actor);}
            elseif($op==='confirmar'){
                $plan=Session::get('eval_batch_plan');Session::set('eval_batch_plan',null);
                $actor=(int)(Session::get('auth_user')['id']??0);
                if(!$plan || $actor!==$plan['actor'] || !hash_equals($plan['token'],(string)$r->input('plan')) || time()>$plan['expires'])throw new \RuntimeException('Vista previa vencida. Genere otra.');
                $reason=$plan['reason']??'';if($reason!=='')$this->requireTics();
                $fresh=$repo->batchPreview(...$plan['filters']);$eligible=[];foreach($fresh as $row)if($row['motivo']==='')$eligible[(int)$row['id']]=$row;
                $results=[];foreach(array_intersect(array_keys($plan['ids']),array_map('intval',(array)$r->input('ids',[]))) as $id){try{if(!isset($eligible[$id]))throw new \RuntimeException('Ya no cumple las condiciones de la vista previa.');if($eligible[$id]['version']!==$plan['ids'][$id]['version'] || $eligible[$id]['origin']!==$plan['ids'][$id]['origin'])throw new \RuntimeException('Regla cambió; genere otra vista previa.');$repo->assignVersionToSection($id,$eligible[$id]['version'],$actor,$eligible[$id]['origin'],$reason);$results[]=['id'=>$id,'resultado'=>'Asignada'];}catch(\RuntimeException|\InvalidArgumentException $e){$results[]=['id'=>$id,'resultado'=>$e instanceof \PDOException?'Error de base de datos; revisar registro.':$e->getMessage()];}}
                $data['results']=$results;
            }else{
                Session::set('eval_batch_plan',null);$filters=[(int)$r->input('periodo'),(int)$r->input('carrera'),(int)$r->input('asignatura'),(int)$r->input('version')];
                $reason=trim((string)$r->input('motivo'));if($reason!==''){$this->requireTics();if(mb_strlen($reason)<15 || mb_strlen($reason)>1000)throw new \InvalidArgumentException('Motivo: 15 a 1000 caracteres.');}$filters[]=$reason!=='';$data['rows']=$repo->batchPreview(...$filters);$data['selected']=$filters;$data['plan']=bin2hex(random_bytes(24));
                Session::set('eval_batch_plan',['token'=>$data['plan'],'filters'=>$filters,'reason'=>$reason,'ids'=>array_column(array_filter($data['rows'],static fn($x)=>$x['motivo']===''),null,'id'),'actor'=>(int)(Session::get('auth_user')['id']??0),'expires'=>time()+900]);
            }
        }catch(\RuntimeException|\InvalidArgumentException $e){$data['error']=$e instanceof \PDOException?'Error de base de datos. No continúe sin revisar.':$e->getMessage();}
        View::render('admin/academico/evaluacion/batch',$data);
    }

    public function assignSection(Request $r): never
    {
        if (!Csrf::validate((string)$r->input('_csrf'))) Response::abort(419,'CSRF inválido.');
        AccessService::require('academico.oferta.gestionar');
        $actor=(int)(Session::get('auth_user')['id'] ?? 0);
        try {
            $this->repo()->assignVersionToSection(
                (int)$r->input('seccion_id'),(int)$r->input('esquema_version_id'),$actor
            );
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            Response::abort(422,$e->getMessage());
        }
        Response::redirect('/admin/academico/evaluacion/secciones');
    }

    private function requireTics(): void
    {
        AccessService::requireAuth();
        $roles=(array)Session::get('roles', []);
        $allowed=false;
        foreach ($roles as $role) {
            $code=strtoupper((string)($role['codigo'] ?? ''));
            if (in_array($code, ['TIC','TICS','COORD_TICS','COORDINADOR_TICS','COORDINADOR_TIC','ADMIN_TICS','ADMIN_TIC','SOPORTE_TICS','SOPORTE_TIC'], true)) {
                $allowed=true;
                break;
            }
        }
        if (!$allowed) Response::abort(403, 'Solo el personal TICs puede reasignar esquemas.');
    }

    public function reassignSection(Request $r): never
    {
        if (!Csrf::validate((string)$r->input('_csrf'))) Response::abort(419,'CSRF inválido.');
        $this->requireTics();
        try {
            $this->repo()->reassignVersionToSection((int)$r->input('seccion_id'),(int)$r->input('esquema_version_id'),
                (int)(Session::get('auth_user')['id'] ?? 0),trim((string)$r->input('motivo')));
            Session::set('evaluacion_notice','Reasignación autorizada y registrada en el historial.');
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            Session::set('evaluacion_error',$e->getMessage());
        }
        Response::redirect('/admin/academico/evaluacion/secciones');
    }

    public function createForm(Request $r): void
    {
        AccessService::require('academico.oferta.gestionar');
        View::render('admin/academico/evaluacion/create', ['title'=>'Nuevo esquema independiente']);
    }

    public function createSave(Request $r): never
    {
        AccessService::require('academico.oferta.gestionar');
        if (!Csrf::validate((string)$r->input('_csrf'))) Response::abort(419,'CSRF inválido.');
        try {
            $id=$this->repo()->createSchema((string)$r->input('codigo'),(string)$r->input('nombre'),(string)$r->input('descripcion'),(string)$r->input('vigente_desde'),(int)(Session::get('auth_user')['id']??0));
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            Session::set('evaluacion_create_error',$e instanceof \PDOException?'No se pudo crear el esquema. Verifica la configuración de la base de datos.':$e->getMessage());
            Response::redirect('/admin/academico/evaluacion/nuevo');
        }
        Session::set('evaluacion_notice','Esquema independiente creado en borrador.');
        Response::redirect('/admin/academico/evaluacion/ver?id='.$id);
    }

    public function index(Request $r): void
    {
        AccessService::require('academico.oferta.ver');
        View::render('admin/academico/evaluacion/index', [
            'title'=>'Evaluación y calificaciones',
            'versions'=>$this->repo()->versions(),
        ]);
    }

    public function show(Request $r): void
    {
        AccessService::require('academico.oferta.ver');
        $id=(int)$r->input('id');
        if ($id<=0) Response::abort(404,'Versión de evaluación no encontrada.');
        $repo=$this->repo();
        $version=$repo->version($id);
        if (!$version) Response::abort(404,'Versión de evaluación no encontrada.');
        View::render('admin/academico/evaluacion/show', [
            'title'=>'Detalle del esquema de evaluación',
            'version'=>$version,
            'partials'=>$repo->partials($id),
            'parameters'=>$repo->parameters($id),
            'publicationMinimum'=>$repo->publicationMinimum((int)$version['esquema_evaluacion_id'],$id),
        ]);
    }

    public function cloneForm(Request $r): void
    {
        AccessService::require('academico.oferta.gestionar');
        $id=(int)$r->input('id');
        $version=$this->repo()->version($id);
        if (!$version) Response::abort(404,'Versión de origen no encontrada.');
        View::render('admin/academico/evaluacion/clone', [
            'title'=>'Crear borrador de evaluación','version'=>$version,
        ]);
    }

    public function cloneSave(Request $r): never
    {
        if (!Csrf::validate((string)$r->input('_csrf'))) Response::abort(419,'CSRF inválido.');
        AccessService::require('academico.oferta.gestionar');
        try {
            $id=$this->repo()->cloneDraft((int)$r->input('id'),(string)$r->input('nombre_version'),(string)$r->input('vigente_desde'));
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            Session::set('evaluacion_error',$e->getMessage());
        }
        Response::redirect('/admin/academico/evaluacion/ver?id='.$id);
    }

    public function weightsSave(Request $r): never
    {
        if (!Csrf::validate((string)$r->input('_csrf'))) Response::abort(419,'CSRF inválido.');
        AccessService::require('academico.oferta.gestionar');
        $id=(int)$r->input('id');
        try {
            $this->repo()->updateDraftWeights($id,(array)$r->input('parciales',[]),(array)$r->input('parametros',[]));
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            Session::set('evaluacion_error',$e->getMessage());
        }
        Response::redirect('/admin/academico/evaluacion/ver?id='.$id);
    }

    public function configureSave(Request $r): never
    {
        if (!Csrf::validate((string)$r->input('_csrf'))) Response::abort(419,'CSRF inválido.');
        AccessService::require('academico.oferta.gestionar');
        $id=(int)$r->input('id');
        try {
            $this->repo()->configureDraft($id,(string)$r->input('operacion'),[
                'tipo'=>$r->input('tipo'), 'parcial_id'=>$r->input('parcial_id'),
                'parametro_id'=>$r->input('parametro_id'), 'nombre'=>$r->input('nombre'),
                'codigo'=>$r->input('codigo'), 'ponderacion'=>$r->input('ponderacion'),
            ]);
            Session::set('evaluacion_notice','Configuración del borrador guardada.');
        } catch (\InvalidArgumentException|\RuntimeException|\PDOException $e) {
            Session::set('evaluacion_error',$e instanceof \PDOException?'No se pudo guardar: verifica que el código sea único y no existan dependencias.':$e->getMessage());
        }
        Response::redirect('/admin/academico/evaluacion/ver?id='.$id);
    }

    public function publishSave(Request $r): never
    {
        if (!Csrf::validate((string)$r->input('_csrf'))) Response::abort(419,'CSRF inválido.');
        AccessService::require('academico.oferta.gestionar');
        $id = (int)$r->input('id');
        $actor = (int)(Session::get('auth_user')['id'] ?? 0);
        try {
            $this->repo()->publishDraft($id, $actor);
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            Session::set('evaluacion_error',$e->getMessage());
            Response::redirect('/admin/academico/evaluacion/ver?id='.$id);
        }
        Session::set('evaluacion_notice','Versión publicada correctamente.');
        Response::redirect('/admin/academico/evaluacion/ver?id='.$id);
    }

}
