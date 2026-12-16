<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$test=in_array('--test', $argv, true);
if (!$test && !filter_var($_ENV['MOODLE_SYNC_ENABLED']??false,FILTER_VALIDATE_BOOL)) {
    fwrite(STDERR,"Sincronización deshabilitada.\n"); exit(0);
}
$actor=filter_var($_ENV['MOODLE_SYNC_ACTOR_ID']??($test?1:0),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if (!$actor) { fwrite(STDERR,"Configure MOODLE_SYNC_ACTOR_ID.\n"); exit(1); }
$db=(new App\Core\Database(new App\Core\Config($_ENV)))->connection();
$lock=$db->query("SELECT GET_LOCK(CONCAT('orion-grades-',SHA1(DATABASE())),0)");
if ((int)$lock->fetchColumn()!==1) { echo "Otra sincronización en ejecución.\n"; exit(0); }
$errors=0;
$run=0; $details=[]; $sections=[];
try {
    if (!$test) {
        $settings=$db->query("SELECT habilitado,intervalo_minutos FROM orion_moodle_grade_sync_settings WHERE id=1")->fetch(PDO::FETCH_ASSOC);
        if (!$settings || !(int)$settings['habilitado']) { echo "Servicio deshabilitado desde Orion.\n"; exit(0); }
        $interval=(int)$settings['intervalo_minutos'];
        if (!in_array($interval,[1,5,10,15,30],true)) throw new RuntimeException('Intervalo inválido.');
        $elapsed=$db->query("SELECT TIMESTAMPDIFF(SECOND,MAX(iniciado_at),UTC_TIMESTAMP()) FROM orion_moodle_grade_sync_runs WHERE modo='AUTOMATICO'")->fetchColumn();
        if ($elapsed!==null && $elapsed!==false && (int)$elapsed<$interval*60) { echo "Próxima ejecución aún no corresponde.\n"; exit(0); }
    }
    $q=$db->prepare("INSERT INTO orion_moodle_grade_sync_runs (modo,iniciado_at) VALUES (?,UTC_TIMESTAMP())");
    $q->execute([$test?'PRUEBA':'AUTOMATICO']);
    $run=(int)$db->lastInsertId();
    $q=$db->prepare("SELECT id FROM usuarios WHERE id=?");
    $q->execute([$actor]);
    if (!$q->fetchColumn()) throw new RuntimeException('Actor inexistente.');
    $sql="SELECT DISTINCT s.id FROM secciones s JOIN curso_moodle_mapeos cm ON cm.seccion_id=s.id AND cm.activo=1 AND cm.instancia_moodle_id=1 JOIN recurso_moodle_mapeos rm ON rm.curso_moodle_mapeo_id=cm.id AND rm.instancia_moodle_id=cm.instancia_moodle_id AND rm.activo=1 JOIN matricula_moodle_mapeos mm ON mm.curso_moodle_mapeo_id=cm.id AND mm.instancia_moodle_id=cm.instancia_moodle_id AND mm.activo=1 WHERE s.activo=1 AND s.deleted_at IS NULL AND (s.fecha_cierre IS NULL OR s.fecha_cierre>NOW())";
    if ($test) $sql.=" AND s.id=2257 AND s.codigo='ORION-TEST-NOTAS' AND cm.moodle_course_id=316 AND cm.visible=0";
    else {
        // Denegación por defecto. Lista explícita administrada en el entorno del servidor.
        $raw=trim((string)($_ENV['MOODLE_SYNC_SECTION_IDS']??''));
        if ($raw==='' || !preg_match('/^[1-9][0-9]*(,[1-9][0-9]*)*$/D',$raw)) {
            $sql.=" AND 1=0";
        } else {
            $ids=array_unique(array_map('intval',explode(',',$raw)));
            $sql.=" AND s.id IN (".implode(',',$ids).") AND s.id<>2257";
        }
    }
    $sections=$db->query($sql." ORDER BY s.id")->fetchAll(PDO::FETCH_COLUMN);
    $client=$sections ? new App\Integrations\Moodle\MoodleRestClient($_ENV) : null;
    $service=$client ? new App\Integrations\Moodle\MoodleGradeImport($db,$client) : null;
    foreach ($sections as $section) {
        try {
            $stats=$service->importSection((int)$section,(int)$actor);
            $details[]=['seccion'=>(int)$section,'resultado'=>$stats];
            echo json_encode(['fecha'=>gmdate(DATE_ATOM),'seccion'=>(int)$section,'resultado'=>$stats],JSON_THROW_ON_ERROR).PHP_EOL;
        } catch (Throwable $e) {
            $errors++;
            $details[]=['seccion'=>(int)$section,'error'=>get_class($e)];
            fwrite(STDERR,json_encode(['fecha'=>gmdate(DATE_ATOM),'seccion'=>(int)$section,'error'=>'Importación fallida','tipo'=>get_class($e)],JSON_THROW_ON_ERROR).PHP_EOL);
        }
    }
    echo json_encode(['secciones'=>count($sections),'errores'=>$errors],JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    $errors++;
    $details[]=['error'=>get_class($e)];
    fwrite(STDERR,"Error de ejecución: ".get_class($e).PHP_EOL);
} finally {
    try {
        if ($run) {
            $q=$db->prepare("UPDATE orion_moodle_grade_sync_runs SET finalizado_at=UTC_TIMESTAMP(),estado=?,secciones=?,errores=?,detalle_json=? WHERE id=?");
            $q->execute([$errors?'ERROR':'COMPLETADO',count($sections),$errors,json_encode($details,JSON_THROW_ON_ERROR),$run]);
        }
    } finally {
    $db->query("SELECT RELEASE_LOCK(CONCAT('orion-grades-',SHA1(DATABASE())))");
    }
}
exit($errors?1:0);
