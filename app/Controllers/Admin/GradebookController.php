<?php
declare(strict_types=1);
namespace App\Controllers\Admin;
use App\Core\{Container,Csrf,Database,Request,Response,Session,View};
use App\Repositories\GradebookRepository;
use App\Services\AccessService;

final class GradebookController
{
    private function repo(): GradebookRepository
    {
        return new GradebookRepository(Container::get(Database::class)->connection());
    }
    public function index(Request $r): void
    {
        AccessService::require('academico.oferta.gestionar');
        $id=(int)$r->input('id');
        if($id<=0) Response::abort(404,'Sección inválida.');
        View::render('admin/academico/evaluacion/gradebook',[
            'title'=>'Recursos evaluables','sectionId'=>$id,'parameters'=>$this->repo()->parameters($id),
            'enrollments'=>$this->repo()->enrollmentRows($id),'grades'=>$this->repo()->gradeRows($id)
        ]);
    }
    public function create(Request $r): never
    {
        AccessService::require('academico.oferta.gestionar');
        if(!Csrf::validate((string)$r->input('_csrf'))) Response::abort(419,'CSRF inválido.');
        $id=(int)$r->input('id');
        try {
            if($r->input('save_grades')==='1') {
                $entries=json_decode((string)$r->input('entries'),true,512,JSON_THROW_ON_ERROR);
                if(!is_array($entries) || !array_is_list($entries)) throw new \InvalidArgumentException('Formato inválido.');
                $count=$this->repo()->saveGrades($id,$entries,(int)(Session::get('auth_user')['id']??0),(string)$r->input('reason',''));
                Session::set('gradebook_notice','Calificaciones guardadas: '.$count);
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            if($r->input('generate_all')==='1') {
                $count=$this->repo()->createPendingResources($id,(int)(Session::get('auth_user')['id']??0));
                Session::set('gradebook_notice',"Recursos creados: ".$count);
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            $this->repo()->createResource($id,(int)$r->input('parameter'),(string)$r->input('name'),(int)(Session::get('auth_user')['id']??0));
            Session::set('gradebook_notice','Recurso creado correctamente.');
        } catch (\RuntimeException|\InvalidArgumentException|\JsonException $e) {
            Session::set('gradebook_notice',$e instanceof \PDOException?'Error de base de datos al crear recurso.':$e->getMessage());
        }
        Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
    }
}
