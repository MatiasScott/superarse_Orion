<?php
declare(strict_types=1);
namespace App\Controllers\Admin;
use App\Core\{Container,Database,Request,Response,Session,View};
use App\Repositories\{AcademicHistoryRepository,IndividualResultsRepository};
use App\Services\{AccessService,IndividualResultsReport};

final class IndividualResultsController
{
    public static function allowed(): bool { return in_array('*',(array)Session::get('permissions',[]),true); }
    private function handle(Request $r,string $action): void
    {
        AccessService::requireAuth();
        if (!self::allowed()) Response::abort(403,'Sin autorización.');
        header('Cache-Control: no-store, private');
        $db=Container::get(Database::class)->connection();
        $repo=new IndividualResultsRepository($db);
        $history=new AcademicHistoryRepository($db);
        $term=$r->input('buscar','');
        if (!is_string($term)) Response::abort(400,'Búsqueda inválida.');
        $student=filter_var($r->input('estudiante',''),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $enrollment=filter_var($r->input('matricula',''),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $person=$student?$history->student($student):null;
        if ($student && !$person) Response::abort(404,'Estudiante no disponible.');
        $enrollments=$person?$history->enrollments($student):[];
        $trajectories=[];
        if ($person) foreach ($history->trajectories($student) as $t) $trajectories[(int)$t['id']]=$t;
        $trajectory=filter_var($r->input('trayectoria',''),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($trajectory && $enrollment) Response::abort(400,'Seleccione un solo alcance.');
        $report=null;
        if ($trajectory) {
            if (!$person) Response::abort(400,'Seleccione un estudiante.');
            try { $report=$repo->trajectoryReport($student,$trajectory); }
            catch (\DomainException $e) { Response::abort(404,$e->getMessage()); }
        }
        if ($enrollment) {
            if (!$person) Response::abort(400,'Seleccione un estudiante.');
            try { $report=$repo->report($student,$enrollment); }
            catch (\DomainException $e) { Response::abort(404,$e->getMessage()); }
        }
        if ($report) $report['audit']=$r->input('auditoria','')==='1';
        if ($action!=='ver') {
            if (!$report) Response::abort(400,'Seleccione una matrícula o trayectoria.');
            $ext=$action==='excel'?'xlsx':'pdf';
            $bytes=$action==='excel'?IndividualResultsReport::xlsx($report):IndividualResultsReport::pdf($report);
            header('Content-Type: '.($ext==='xlsx'?'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet':'application/pdf'));
            header('Content-Disposition: attachment; filename="resultados-'.($trajectory?'trayectoria-'.$trajectory:$enrollment).'.'.$ext.'"');
            header('X-Content-Type-Options: nosniff');
            echo $bytes;
            return;
        }
        View::render('admin/academico/reportes/individual',['title'=>'Resultados académicos individuales',
            'term'=>$term,'matches'=>$repo->search($term),'person'=>$person,'enrollments'=>$enrollments,
            'trajectories'=>$trajectories,'report'=>$report,'matrix'=>$report?IndividualResultsReport::matrix($report):null]);
    }
    public function index(Request $r): void { $this->handle($r,'ver'); }
    public function excel(Request $r): void { $this->handle($r,'excel'); }
    public function pdf(Request $r): void { $this->handle($r,'pdf'); }
}
