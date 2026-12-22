<?php
declare(strict_types=1);
namespace App\Controllers\Admin;
use App\Core\{Container,Csrf,Database,Request,Response,Session,View};
use App\Repositories\{GradeHistoryRepository,GradeMinutesValidationRepository};
use App\Services\{AccessService,GradeMinutesReport,GradeMinutesEligibility};

final class GradeMinutesController
{
    public static function allowed(string $action): bool
    {
        // Initial release: institutional administrators only, until scoped grants exist.
        return in_array('*',(array)Session::get('permissions',[]),true)
            && AccessService::can('academico.reportes.actas.'.$action);
    }

    private function handle(Request $r,string $action): void
    {
        AccessService::requireAuth();
        if (!self::allowed('ver') || !self::allowed($action)) Response::abort(403,'Sin autorización para actas de calificaciones.');
        header('Cache-Control: no-store, private');
        $repo=new GradeHistoryRepository(Container::get(Database::class)->connection());
        $filters=[];
        foreach (['periodo','carrera','sede','modalidad','asignatura'] as $key) {
            $filters[$key]=$r->input($key,'');
        }
        $archived=$r->input('archivadas')==='1';
        $id=filter_var($r->input('id',''),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        try {
            if ($action!=='ver' && !$id) Response::abort(400,'Seleccione una sección.');
            $report=$id ? $repo->sectionReport($id,$archived) : null;
            if ($action!=='ver') {
                $bytes=$action==='excel' ? GradeMinutesReport::xlsx($report) : GradeMinutesReport::pdf($report);
                $ext=$action==='excel'?'xlsx':'pdf';
                header('Content-Type: '.($ext==='xlsx'?'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet':'application/pdf'));
                header('Content-Disposition: attachment; filename="borrador-acta-'.$id.'.'.$ext.'"');
                header('X-Content-Type-Options: nosniff');
                echo $bytes;
                return;
            }
            $sections=$repo->sections($filters,$archived);
            View::render('admin/academico/reportes/actas',[
                'title'=>'Borrador de acta de calificaciones','sections'=>$sections,'filters'=>$filters,'options'=>$repo->filterOptions(),
                'archived'=>$archived,'selected'=>$id,'matrix'=>$report?GradeMinutesReport::matrix($report):null,
                'eligibility'=>$report?GradeMinutesEligibility::assess($report):null,
                'reviews'=>$report?(new GradeMinutesValidationRepository(Container::get(Database::class)->connection()))->reviews($id):[],
                'canValidate'=>self::allowed('validar'), 'csrf'=>Csrf::token(),
                'canExcel'=>self::allowed('excel'),'canPdf'=>self::allowed('pdf')
            ]);
        } catch (\InvalidArgumentException $e) {
            Response::abort(400,'Filtros inválidos.');
        } catch (\DomainException $e) {
            Response::abort(404,'Sección no disponible.');
        }
    }
    public function validateReview(Request $r): void
    {
        AccessService::requireAuth();
        if (!self::allowed('ver') || !self::allowed('validar')) Response::abort(403,'Sin autorización.');
        if ($r->method()!=='POST') Response::abort(405);
        $token=$_POST['_csrf']??null;
        if (!is_string($token) || !Csrf::validate($token)) Response::abort(419,'CSRF inválido.');
        $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $hash=$_POST['hash']??null; $reason=$_POST['observacion']??null;
        $uid=(int)(Session::get('auth_user')['id']??0);
        if (!$id || !$uid || !is_string($hash) || !is_string($reason)) Response::abort(400,'Datos inválidos.');
        try {
            (new GradeMinutesValidationRepository(Container::get(Database::class)->connection()))->record($id,$uid,$hash,$reason);
        } catch (\InvalidArgumentException $e) {
            Response::abort(400,'Datos de revisión inválidos.');
        } catch (\DomainException $e) {
            Response::abort(409,'La revisión no es elegible o cambió. Consulte nuevamente.');
        } catch (\PDOException $e) {
            if (($e->errorInfo[1]??null)===1062) Response::abort(409,'Esta revisión ya fue registrada.');
            throw $e;
        }
        Response::redirect('/admin/academico/reportes/actas?archivadas=1&id='.$id);
    }

    public function index(Request $r): void { $this->handle($r,'ver'); }
    public function excel(Request $r): void { $this->handle($r,'excel'); }
    public function pdf(Request $r): void { $this->handle($r,'pdf'); }
}
