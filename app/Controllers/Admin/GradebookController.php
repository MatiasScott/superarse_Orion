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
    private function allowed(string $action): bool
    {
        $uid=(int)(Session::get('auth_user')['id']??0);
        $profile=(int)(Session::get('active_profile')['id']??0);
        if(!$uid || !$profile) return false;
        if(in_array('*',(array)Session::get('permissions',[]),true) && AccessService::can('academico.calificaciones.'.$action)) return true;
        $db=Container::get(Database::class)->connection();
        $q=$db->prepare("SELECT 1 FROM usuario_roles ur JOIN roles r ON r.id=ur.rol_id JOIN rol_permisos rp ON rp.rol_id=r.id AND rp.permitido=1 JOIN permisos p ON p.id=rp.permiso_id AND p.activo=1 WHERE ur.usuario_id=? AND ur.activo=1 AND r.activo=1 AND r.deleted_at IS NULL AND (ur.fecha_fin IS NULL OR ur.fecha_fin>NOW()) AND (r.perfil_id IS NULL OR r.perfil_id=?) AND p.codigo=? LIMIT 1");
        $q->execute([$uid,$profile,'academico.calificaciones.'.$action]);
        return (bool)$q->fetchColumn();
    }
    public function index(Request $r): void
    {
        AccessService::requireAuth();
        if(!$this->allowed('ver')) Response::abort(403,'No tienes permiso para consultar calificaciones.');
        $id=(int)$r->input('id');
        if($id<=0) Response::abort(404,'Sección inválida.');
        $runs=[]; $syncSettings=[];
        if($this->allowed('moodle.importar')) {
            $syncSettings=Container::get(Database::class)->connection()->query("SELECT habilitado,intervalo_minutos FROM orion_moodle_grade_sync_settings WHERE id=1")->fetch(\PDO::FETCH_ASSOC)?:[];
            $runs=Container::get(Database::class)->connection()->query("SELECT id,modo,iniciado_at,finalizado_at,estado,secciones,errores FROM orion_moodle_grade_sync_runs ORDER BY id DESC LIMIT 10")->fetchAll(\PDO::FETCH_ASSOC);
        }
        $corrections=[]; $pendingCorrections=[];
        if($id===2257 && $this->allowed('moodle.exportar')) {
            $corrections=Container::get(Database::class)->connection()->query("SELECT id,nota_anterior,nota_nueva,motivo,estado,creado_at,intentos,ultimo_error,ultimo_intento_at,resuelto_por,motivo_resolucion,resuelto_at FROM orion_moodle_grade_corrections WHERE seccion_id=2257 ORDER BY id DESC LIMIT 20")->fetchAll(\PDO::FETCH_ASSOC);
        }
        if($id===2257 && $this->allowed('moodle.exportar')) {
            $pendingCorrections=Container::get(Database::class)->connection()->query("SELECT c.id,c.estado,c.nota_nueva,g.recurso_id,g.matricula_asignatura_id FROM orion_moodle_grade_corrections c JOIN calificaciones_recursos g ON g.id=c.calificacion_id WHERE c.seccion_id=2257 AND c.estado IN ('PENDIENTE','VERIFICAR','CONFLICTO')")->fetchAll(\PDO::FETCH_ASSOC);
        }
        $q=Container::get(Database::class)->connection()->prepare("SELECT r.matricula_asignatura_id,r.nota_final_definitiva,r.oficial,c.codigo FROM resultados_finales_asignatura r JOIN matricula_asignaturas ma ON ma.id=r.matricula_asignatura_id LEFT JOIN resultados_academicos_catalogo c ON c.id=r.resultado_academico_id WHERE ma.seccion_id=?");
        $q->execute([$id]); $finalResults=$q->fetchAll(\PDO::FETCH_ASSOC);
        $q=Container::get(Database::class)->connection()->prepare("SELECT s.matricula_asignatura_id,s.nota_supletorio,s.fecha_programada,s.fecha_rendida,f.nota_final_ordinaria,f.nota_final_definitiva,f.oficial,es.codigo AS estado,r.nota_minima_supletorio FROM supletorios s JOIN matricula_asignaturas ma ON ma.id=s.matricula_asignatura_id JOIN resultados_finales_asignatura f ON f.matricula_asignatura_id=ma.id JOIN estados_supletorio es ON es.id=s.estado_supletorio_id LEFT JOIN reglas_resultado_academico r ON r.politica_version_id=f.politica_version_id AND r.activo=1 AND f.nota_final_ordinaria BETWEEN r.nota_minima AND r.nota_maxima WHERE ma.seccion_id=? ORDER BY ma.id");
        $q->execute([$id]); $supplementary=$q->fetchAll(\PDO::FETCH_ASSOC);
        View::render('admin/academico/evaluacion/gradebook',[ 
            'supplementary'=>$supplementary,'canRecordExam'=>$id===2257 && $this->allowed('cerrar') && $this->allowed('registrar'),'finalResults'=>$finalResults,'pendingCorrections'=>$pendingCorrections,'corrections'=>$corrections,'canCorrect'=>$id===2257 && $this->allowed('moodle.exportar'),'syncRuns'=>$runs,'syncSettings'=>$syncSettings,'canConfigure'=>$this->allowed('moodle.importar') && $this->allowed('moodle.exportar'),
            'closures'=>(new \App\Repositories\PartialClosureRepository(Container::get(Database::class)->connection()))->rows($id),'canClose'=>$id===2257 && $this->allowed('cerrar'),'canReopen'=>$id===2257 && $this->allowed('reabrir'),
            'title'=>'Recursos evaluables','sectionId'=>$id,'parameters'=>$this->repo()->parameters($id),
            'officialPartials'=>$this->repo()->officialPartials($id),'enrollments'=>$this->repo()->enrollmentRows($id),'grades'=>$this->repo()->gradeRows($id),
            'canImport'=>$this->allowed('moodle.importar'),'canResources'=>$this->allowed('recursos'),'canRegister'=>$this->allowed('registrar'),'canModify'=>$this->allowed('modificar'),'canAudit'=>$this->allowed('auditoria'),'history'=>$this->allowed('auditoria')?$this->repo()->historyRows($id):[]
        ]);
    }
    public function create(Request $r): never
    {
        AccessService::requireAuth();
        if(!$this->allowed('ver')) Response::abort(403,'No tienes permiso para consultar calificaciones.');
        if(!Csrf::validate((string)$r->input('_csrf'))) Response::abort(419,'CSRF inválido.');
        $id=(int)$r->input('id');
        try {
            if($r->input('schedule_exam')==='1') {
                if($id!==2257 || !$this->allowed('cerrar') || !$this->allowed('registrar')) Response::abort(403,'Sin autorización para programar supletorios.');
                (new \App\Repositories\SupplementaryExamRepository(Container::get(Database::class)->connection()))->schedule($id,(int)$r->input('enrollment'),(int)Session::get('auth_user')['id'],(string)$r->input('exam_date'));
                Session::set('gradebook_notice','Examen supletorio programado.');
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            if($r->input('record_exam')==='1') {
                if($id!==2257 || !$this->allowed('cerrar') || !$this->allowed('registrar')) Response::abort(403,'Sin autorización para registrar supletorios.');
                (new \App\Repositories\SupplementaryExamRepository(Container::get(Database::class)->connection()))->record($id,(int)$r->input('enrollment'),(int)Session::get('auth_user')['id'],(string)$r->input('exam_note'),(string)$r->input('exam_reason'));
                Session::set('gradebook_notice','Examen supletorio registrado.');
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            if($r->input('finalize_results')==='1') {
                if(!$this->allowed('cerrar') || $id!==2257) Response::abort(403,'Sin autorización de oficialización.');
                $count=(new \App\Repositories\FinalResultRepository(Container::get(Database::class)->connection()))->finalize($id,(int)Session::get('auth_user')['id']);
                Session::set('gradebook_notice','Resultados finales oficializados: '.$count);
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            if(in_array($r->input('partial_action'),['close','reopen'],true)) {
                $reopen=$r->input('partial_action')==='reopen';
                if(!$this->allowed($reopen?'reabrir':'cerrar')) Response::abort(403,'Sin autorización de cierre.');
                (new \App\Repositories\PartialClosureRepository(Container::get(Database::class)->connection()))->change($id,(int)$r->input('partial_id'),(int)Session::get('auth_user')['id'],$reopen,(string)$r->input('closure_reason'));
                Session::set('gradebook_notice',$reopen?'Parcial reabierto.':'Parcial cerrado.');
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            if($r->input('accept_remote')==='1') {
                if(!$this->allowed('moodle.exportar') || $id!==2257) Response::abort(403,'Sin autorización para resolver esta corrección.');
                $client=new \App\Integrations\Moodle\MoodleRestClient($_ENV);
                $service=new \App\Integrations\Moodle\MoodleGradeCorrection(Container::get(Database::class)->connection());
                $service->acceptRemoteTest((int)$r->input('correction_id'),(int)Session::get('auth_user')['id'],(string)$r->input('resolution_reason'),$client,(string)$r->input('confirmed_grade'));
                Session::set('gradebook_notice','Conflicto resuelto aceptando la nota Moodle.');
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            if($r->input('cancel_correction')==='1') {
                if(!$this->allowed('moodle.exportar') || $id!==2257) Response::abort(403,'Sin autorización para cancelar esta corrección.');
                $service=new \App\Integrations\Moodle\MoodleGradeCorrection(Container::get(Database::class)->connection());
                $service->cancelPending((int)$r->input('correction_id'),(int)Session::get('auth_user')['id'],(string)$r->input('cancel_reason'));
                Session::set('gradebook_notice','Solicitud cancelada correctamente.');
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            if($r->input('process_correction')==='1') {
                if(!$this->allowed('moodle.exportar') || $id!==2257) Response::abort(403,'Sin autorización para procesar esta corrección.');
                $client=new \App\Integrations\Moodle\MoodleRestClient($_ENV);
                $service=new \App\Integrations\Moodle\MoodleGradeCorrection(Container::get(Database::class)->connection());
                $service->processTest((int)$r->input('correction_id'),$client);
                Session::set('gradebook_notice','Corrección Moodle completada y conciliada.');
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            if($r->input('request_correction')==='1') {
                if(!$this->allowed('moodle.exportar')) Response::abort(403,'Sin permiso para corregir notas Moodle.');
                $service=new \App\Integrations\Moodle\MoodleGradeCorrection(Container::get(Database::class)->connection());
                $requestId=$service->request($id,(int)$r->input('resource'),(int)$r->input('enrollment'),(int)Session::get('auth_user')['id'],(string)$r->input('expected'),(string)$r->input('note'),(string)$r->input('reason'));
                Session::set('gradebook_notice','Solicitud #'.$requestId.' registrada. Pendiente de procesamiento Moodle.');
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            if($r->input('save_sync_settings')==='1') {
                if(!$this->allowed('moodle.importar') || !$this->allowed('moodle.exportar')) Response::abort(403,'Sin autorización para configurar.');
                $interval=(string)$r->input('intervalo');
                if(!in_array($interval,['1','5','10','15','30'],true)) throw new \InvalidArgumentException('Intervalo inválido.');
                $q=Container::get(Database::class)->connection()->prepare("UPDATE orion_moodle_grade_sync_settings SET habilitado=?,intervalo_minutos=?,actualizado_por_usuario_id=?,actualizado_at=UTC_TIMESTAMP() WHERE id=1");
                $q->execute([$r->input('habilitado')==='1'?1:0,(int)$interval,(int)Session::get('auth_user')['id']]);
                Session::set('gradebook_notice','Configuración guardada.');
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            if($r->input('import_moodle')==='1') {
                if(!$this->allowed('moodle.importar')) Response::abort(403,'No tienes permiso para importar calificaciones.');
                $client=new \App\Integrations\Moodle\MoodleRestClient($_ENV);
                $service=new \App\Integrations\Moodle\MoodleGradeImport(Container::get(Database::class)->connection(),$client);
                $stats=$service->importSection($id,(int)(Session::get('auth_user')['id']??0));
                Session::set('gradebook_notice','Moodle: '.implode(' · ',array_map(static fn($k,$v)=>$k.': '.$v,array_keys($stats),array_values($stats))));
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            if($r->input('save_grades')==='1') {
                $entries=json_decode((string)$r->input('entries'),true,512,JSON_THROW_ON_ERROR);
                if(!is_array($entries) || !array_is_list($entries)) throw new \InvalidArgumentException('Formato inválido.');
                $count=$this->repo()->saveGrades($id,$entries,(int)(Session::get('auth_user')['id']??0),(string)$r->input('reason',''),$this->allowed('registrar'),$this->allowed('modificar'));
                Session::set('gradebook_notice','Calificaciones guardadas: '.$count);
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            if(!$this->allowed('recursos')) throw new \RuntimeException('No tienes permiso para administrar recursos.');
            if($r->input('generate_all')==='1') {
                $count=$this->repo()->createPendingResources($id,(int)(Session::get('auth_user')['id']??0));
                Session::set('gradebook_notice',"Recursos creados: ".$count);
                Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
            }
            $this->repo()->createResource($id,(int)$r->input('parameter'),(string)$r->input('name'),(int)(Session::get('auth_user')['id']??0));
            Session::set('gradebook_notice','Recurso creado correctamente.');
        } catch (\RuntimeException|\InvalidArgumentException|\JsonException $e) {
            Session::set('gradebook_notice',$e instanceof \PDOException?'Error de base de datos en la operación de calificaciones.':$e->getMessage());
        }
        Response::redirect('/admin/academico/evaluacion/recursos?id='.$id);
    }
}
