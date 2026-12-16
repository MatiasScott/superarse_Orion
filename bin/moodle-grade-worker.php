<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require dirname(__DIR__).'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

try {
    $db=(new App\Core\Database(new App\Core\Config($_ENV)))->connection();
    $lock="CONCAT('orion-worker-',SHA1(DATABASE()))";
    if ((int)$db->query("SELECT GET_LOCK($lock,0)")->fetchColumn()!==1) {
        echo "Ejecutor ocupado.\n"; exit(0);
    }
    $errors=0;
    try {
        $settings=$db->query("SELECT habilitado,intervalo_minutos FROM orion_moodle_grade_sync_settings WHERE id=1")->fetch(PDO::FETCH_ASSOC);
        if (!$settings || !(int)$settings['habilitado']) {
            echo "Servicio deshabilitado desde Orion.\n";
        } else {
            $interval=(int)$settings['intervalo_minutos'];
            if (!in_array($interval,[1,5,10,15,30],true)) throw new RuntimeException('Intervalo inválido.');
            $elapsed=$db->query("SELECT TIMESTAMPDIFF(SECOND,MAX(iniciado_at),UTC_TIMESTAMP()) FROM orion_moodle_grade_sync_runs WHERE modo='PRUEBA'")->fetchColumn();
            if ($elapsed!==null && $elapsed!==false && (int)$elapsed<$interval*60) {
                echo "Próxima ejecución aún no corresponde.\n";
            } else {
                // El piloto nunca selecciona secciones reales.
                foreach (['moodle-sync-corrections.php','moodle-sync-grades.php'] as $script) {
                    $command=[PHP_BINARY,__DIR__.'/'.$script];
                    if ($script==='moodle-sync-grades.php') $command[]='--test';
                    $process=proc_open($command,[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes,dirname(__DIR__));
                    if (!is_resource($process)) { $errors++; continue; }
                    if (proc_close($process)!==0) $errors++;
                }
            }
        }
    } finally {
        $db->query("SELECT RELEASE_LOCK($lock)");
    }
    exit($errors?1:0);
} catch (Throwable $e) {
    fwrite(STDERR,"Error del ejecutor: ".get_class($e).PHP_EOL);
    exit(1);
}
