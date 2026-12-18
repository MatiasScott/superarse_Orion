<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
$source=(new App\Core\Database(new App\Core\Config($_ENV)))->connection();
if($source->query('SELECT DATABASE()')->fetchColumn()!=='superarse_siga') throw new RuntimeException('Origen inesperado.');
// Temporary tables shadow real tables only on this connection. No persistent writes.
// The separate test database must be empty; no production connection is used for writes.
$dsn=getenv('ORION_EXAM_TEST_DSN');
if(!$dsn || !preg_match('/^mysql:host=(?:localhost|127\.0\.0\.1);(?:port=[0-9]+;)?dbname=orion_exam_test;charset=utf8mb4$/D',$dsn)) throw new RuntimeException('Configure ORION_EXAM_TEST_DSN para la base local orion_exam_test.');
$db=new PDO($dsn,getenv('ORION_EXAM_TEST_USER')?:'root',getenv('ORION_EXAM_TEST_PASSWORD')?:'', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='orion_exam_test' || (int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn()!==0) throw new RuntimeException('La base de pruebas debe estar vacía.');
$tables=['secciones','matricula_asignaturas','resultados_finales_asignatura','supletorios','estados_supletorio','resultados_academicos_catalogo','politica_resultado_versiones','politicas_resultado_academico','reglas_resultado_academico'];
foreach($tables as $t) $db->exec("CREATE TEMPORARY TABLE $t LIKE superarse_siga.$t");
foreach(['estados_supletorio','resultados_academicos_catalogo'] as $t) $db->exec("INSERT INTO $t SELECT * FROM superarse_siga.$t");
$db->exec("INSERT INTO politicas_resultado_academico SELECT * FROM superarse_siga.politicas_resultado_academico WHERE codigo='SUPERARSE_NOTAS_PILOTO'");
$db->exec("INSERT INTO politica_resultado_versiones SELECT v.* FROM superarse_siga.politica_resultado_versiones v JOIN superarse_siga.politicas_resultado_academico p ON p.id=v.politica_resultado_id WHERE p.codigo='SUPERARSE_NOTAS_PILOTO' AND v.numero_version=1");
$db->exec("INSERT INTO reglas_resultado_academico SELECT r.* FROM superarse_siga.reglas_resultado_academico r JOIN superarse_siga.politica_resultado_versiones v ON v.id=r.politica_version_id JOIN superarse_siga.politicas_resultado_academico p ON p.id=v.politica_resultado_id WHERE p.codigo='SUPERARSE_NOTAS_PILOTO' AND v.numero_version=1");
$db->exec("INSERT INTO secciones SELECT * FROM superarse_siga.secciones WHERE id=2257 AND codigo='ORION-TEST-NOTAS'");
$db->exec("INSERT INTO matricula_asignaturas SELECT * FROM superarse_siga.matricula_asignaturas WHERE id=16785 AND seccion_id=2257");
$v=$db->query("SELECT id FROM politica_resultado_versiones")->fetchColumn();
$cat=$db->query("SELECT id FROM resultados_academicos_catalogo WHERE codigo='HABILITADO_SUPLETORIO'")->fetchColumn();
$state=$db->query("SELECT id FROM estados_supletorio WHERE codigo='PENDIENTE'")->fetchColumn();
if(!$v||!$cat||!$state) throw new RuntimeException('Fixture incompleto.');
$repo=new App\Repositories\SupplementaryExamRepository($db);
foreach([['5.25','10.00','9.99'],['5.75','9.00','8.99'],['6.25','8.00','7.99'],['6.75','7.00','6.99']] as [$ordinary,$pass,$fail]) {
    foreach([[$pass,true],[$fail,false]] as [$exam,$approved]) {
        $db->exec("DELETE FROM supletorios");
        $db->exec("DELETE FROM resultados_finales_asignatura");
        $db->prepare("INSERT INTO resultados_finales_asignatura(matricula_asignatura_id,politica_version_id,resultado_academico_id,nota_final_ordinaria,oficial) VALUES (16785,?,?,?,0)")->execute([$v,$cat,$ordinary]);
        $db->prepare("INSERT INTO supletorios(matricula_asignatura_id,estado_supletorio_id,nota_habilitante) VALUES (16785,?,?)")->execute([$state,$ordinary]);
        $future=$db->query("SELECT DATE_FORMAT(NOW()+INTERVAL 1 DAY,'%Y-%m-%dT%H:%i')")->fetchColumn();
        $past=$db->query("SELECT DATE_FORMAT(NOW()-INTERVAL 1 DAY,'%Y-%m-%dT%H:%i')")->fetchColumn();
        foreach([$past,'2026-02-30T10:00'] as $invalid) {
            $blocked=false;
            try {$repo->schedule(2257,16785,1,$invalid);} catch(RuntimeException $e) {
                if(!in_array($e->getMessage(),['Fecha de examen inválida.','La fecha debe ser futura según el reloj de MySQL.'],true)) throw $e;
                $blocked=true;
            }
            if(!$blocked) throw new RuntimeException('Fecha inválida aceptada.');
        }
        $repo->schedule(2257,16785,1,$future);
        $scheduled=$db->query("SELECT s.fecha_programada,s.registrado_por_usuario_id,e.codigo FROM supletorios s JOIN estados_supletorio e ON e.id=s.estado_supletorio_id")->fetch(PDO::FETCH_ASSOC);
        if($scheduled['codigo']!=='PROGRAMADO' || $scheduled['fecha_programada']!==str_replace('T',' ',$future).':00' || (int)$scheduled['registrado_por_usuario_id']!==1) throw new RuntimeException('Programación incorrecta.');
        $blocked=false;
        try {$repo->schedule(2257,16785,1,$future);} catch(RuntimeException $e) {
            if($e->getMessage()!=='No existe examen pendiente de programación.') throw $e;
            $blocked=true;
        }
        if(!$blocked) throw new RuntimeException('Programación duplicada permitida.');
        echo "[OK] Programación, fecha pasada, fecha inválida y duplicado: $ordinary / $exam\n";
        $repo->record(2257,16785,1,$exam,'Prueba aislada');
        $f=$db->query("SELECT f.*,c.codigo FROM resultados_finales_asignatura f JOIN resultados_academicos_catalogo c ON c.id=f.resultado_academico_id")->fetch(PDO::FETCH_ASSOC);
        $s=$db->query("SELECT s.*,e.codigo FROM supletorios s JOIN estados_supletorio e ON e.id=s.estado_supletorio_id")->fetch(PDO::FETCH_ASSOC);
        if($f['nota_final_ordinaria']!==$ordinary || $f['nota_supletorio']!==$exam || $s['nota_supletorio']!==$exam || (bool)$f['oficial']!==$approved || $f['nota_final_definitiva']!==($approved?'7.00':null) || $f['codigo']!==($approved?'APROBADO':'REPROBADO_SUPLETORIO') || $s['codigo']!==($approved?'APROBADO':'REPROBADO')) throw new RuntimeException('Persistencia incorrecta.');
        $blocked=false;
        try {$repo->record(2257,16785,1,$exam,'Duplicado');} catch(RuntimeException $e){if($e->getMessage()!=='No existe supletorio pendiente válido.') throw $e; $blocked=true;}
        if(!$blocked) throw new RuntimeException('Duplicado permitido.');
        echo "[OK] $ordinary / $exam : ".$f['codigo']."; duplicado bloqueado\n";
    }
}
echo "[OK] 8 escenarios de persistencia y 8 duplicados bloqueados. Tablas temporales descartadas al cerrar la conexión.\n";
