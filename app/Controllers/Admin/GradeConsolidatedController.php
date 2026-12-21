<?php
declare(strict_types=1);
namespace App\Controllers\Admin;
use App\Core\{Container,Database,Request,Response,Session,View};
use App\Repositories\GradeConsolidatedRepository;
use App\Services\{AccessService,GradeConsolidatedReport};

final class GradeConsolidatedController
{
    public static function allowed(): bool
    {
        return in_array('*',(array)Session::get('permissions',[]),true);
    }
    private function handle(Request $r,string $action): void
    {
        AccessService::requireAuth();
        if (!self::allowed()) Response::abort(403,'Sin autorización.');
        header('Cache-Control: no-store, private');
        $db=Container::get(Database::class)->connection();
        $offers=$db->query("SELECT o.id,o.nombre,p.nombre AS periodo FROM ofertas_academicas o JOIN periodos_academicos p ON p.id=o.periodo_academico_id ORDER BY p.fecha_inicio DESC,o.nombre,o.id")->fetchAll(\PDO::FETCH_ASSOC);
        $id=filter_var($r->input('oferta',''),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $selected=null;
        foreach ($offers as $offer) if ((int)$offer['id']===$id) $selected=$offer;
        if ($id && !$selected) Response::abort(404,'Oferta no disponible.');
        $records=$selected?(new GradeConsolidatedRepository($db))->report($id):[];
        $metadata=$selected?['Período'=>$selected['periodo'],'Oferta'=>$selected['nombre']]:[];
        if ($action!=='ver') {
            if (!$selected) Response::abort(400,'Seleccione una oferta.');
            $ext=$action==='excel'?'xlsx':'pdf';
            $bytes=$action==='excel'?GradeConsolidatedReport::xlsx($records,$metadata):GradeConsolidatedReport::pdf($records,$metadata);
            header('Content-Type: '.($ext==='xlsx'?'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet':'application/pdf'));
            header('Content-Disposition: attachment; filename="consolidado-'.$id.'.'.$ext.'"');
            header('X-Content-Type-Options: nosniff');
            echo $bytes;
            return;
        }
        View::render('admin/academico/reportes/consolidado',['title'=>'Consolidado de calificaciones','offers'=>$offers,'selected'=>$selected,'matrix'=>$selected?GradeConsolidatedReport::matrix($records):null]);
    }
    public function index(Request $r): void { $this->handle($r,'ver'); }
    public function excel(Request $r): void { $this->handle($r,'excel'); }
    public function pdf(Request $r): void { $this->handle($r,'pdf'); }
}
