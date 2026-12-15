<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__).'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
if (!filter_var($_ENV['MOODLE_TEST_CORRECTIONS_ENABLED']??false,FILTER_VALIDATE_BOOL)) {
    echo "Correcciones de prueba deshabilitadas.\n"; exit(0);
}
$db=(new App\Core\Database(new App\Core\Config($_ENV)))->connection();
$client=new App\Integrations\Moodle\MoodleRestClient($_ENV);
$service=new App\Integrations\Moodle\MoodleGradeCorrection($db);
$ids=$db->query("SELECT id FROM orion_moodle_grade_corrections WHERE seccion_id=2257 AND calificacion_id=126593 AND estado IN ('PENDIENTE','VERIFICAR') ORDER BY id LIMIT 10")->fetchAll(PDO::FETCH_COLUMN);
$errors=0;
foreach ($ids as $id) {
    try {
        $service->processTest((int)$id,$client);
        echo "Solicitud #".$id.": COMPLETADO\n";
    } catch (Throwable $e) {
        $errors++;
        fwrite(STDERR,"Solicitud #".$id.": ".$e->getMessage().PHP_EOL);
    }
}
echo "Solicitudes: ".count($ids)." | Errores: ".$errors.PHP_EOL;
exit($errors ? 1 : 0);
