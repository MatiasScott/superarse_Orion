<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function reply(int $status,array $body): never {
    http_response_code($status);
    echo json_encode($body,JSON_UNESCAPED_UNICODE);
    exit;
}
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
    header('Allow: POST');
    reply(405,['ok'=>false]);
}
require dirname(__DIR__).'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
$secret=(string)($_ENV['ORION_N8N_TOKEN']??'');
if (strlen($secret)<32) reply(503,['ok'=>false,'estado'=>'NO_CONFIGURADO']);
if (!hash_equals('Bearer '.$secret,(string)($_SERVER['HTTP_AUTHORIZATION']??''))) reply(401,['ok'=>false]);
try {
    $db=(new App\Core\Database(new App\Core\Config($_ENV)))->connection();
    $lock="CONCAT('orion-worker-',SHA1(DATABASE()))";
    if ((int)$db->query("SELECT GET_LOCK($lock,0)")->fetchColumn()!==1) reply(409,['ok'=>false,'estado'=>'OCUPADO']);
    $result=['ok'=>true,'modo'=>'PRUEBA','estado'=>'DESHABILITADO'];
    try {
        $settings=$db->query("SELECT habilitado,intervalo_minutos FROM orion_moodle_grade_sync_settings WHERE id=1")->fetch(PDO::FETCH_ASSOC);
        if ($settings && (int)$settings['habilitado']) {
            $interval=(int)$settings['intervalo_minutos'];
            if (!in_array($interval,[1,5,10,15,30],true)) throw new RuntimeException('Intervalo inválido.');
            $elapsed=$db->query("SELECT TIMESTAMPDIFF(SECOND,MAX(iniciado_at),UTC_TIMESTAMP()) FROM orion_moodle_grade_sync_runs WHERE modo='PRUEBA'")->fetchColumn();
            $result['estado']='NO_CORRESPONDE';
            if ($elapsed===null || $elapsed===false || (int)$elapsed >= $interval*60) {
                // Ruta CLI fija; nunca aceptar comandos o argumentos de la petición.
                $php=(string)($_ENV['ORION_PHP_CLI']??'');
                if ($php==='' || !is_file($php) || !is_executable($php)) throw new RuntimeException('PHP CLI no configurado.');
                $result['estado']='COMPLETADO';
                foreach (['moodle-sync-corrections.php','moodle-sync-grades.php'] as $script) {
                    $cmd=[$php,dirname(__DIR__).'/bin/'.$script];
                    if ($script==='moodle-sync-grades.php') $cmd[]='--test';
                    $sink=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
                    $proc=proc_open($cmd,[0=>['file',$sink,'r'],1=>['file',$sink,'w'],2=>['file',$sink,'w']],$pipes,dirname(__DIR__));
                    if (!is_resource($proc) || proc_close($proc)!==0) {
                        $result['ok']=false; $result['estado']='ERROR';
                    }
                }
            }
        }
    } finally {
        $db->query("SELECT RELEASE_LOCK($lock)");
    }
    reply($result['ok']?200:500,$result);
} catch (Throwable $e) {
    reply(500,['ok'=>false,'estado'=>'ERROR']);
}
