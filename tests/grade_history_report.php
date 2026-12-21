<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';

use App\Services\GradeHistoryReport;
use PhpOffice\PhpSpreadsheet\IOFactory;

function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "[OK] $label\n";
}
$report = [
    'section'=>['id'=>2257,'codigo'=>'ORION-TEST-HISTORICO','nombre'=>'Curso ficticio - NO OFICIAL','periodo'=>'PERIODO FICTICIO','oferta'=>'OFERTA FICTICIA','fecha_apertura'=>'2026-10-01','fecha_cierre'=>'2027-01-31'],
    'students'=>[], 'partials'=>[], 'parameters'=>[], 'grades'=>[], 'officialPartials'=>[], 'finals'=>[]
];
foreach ([1,2] as $p) {
    $report['partials'][]=['id'=>$p,'nombre'=>'Parcial '.$p,'ponderacion_nota_final'=>'50.00'];
    foreach ([10,8.75,8.75,10,8.75,8.75,10,17.5,17.5] as $i=>$weight) {
        $r=($p-1)*9+$i+1;
        $report['parameters'][]=['parcial_id'=>$p,'nombre'=>'Parametro '.($i+1),'ponderacion_parcial'=>$weight,'recurso_id'=>$r];
    }
}
$cases=[[9.13,null,9.13,'APROBADO',1],[7,null,7,'APROBADO',1],[6.75,7,7,'APROBADO',1],[6.25,8,7,'APROBADO',1],[5.75,9,7,'APROBADO',1],[5.25,10,7,'APROBADO',1],[4.5,null,4.5,'REPROBADO_SIN_SUPLETORIO',1],[6.25,7.99,null,'REPROBADO_SUPLETORIO',0],[5.75,null,null,'HABILITADO_SUPLETORIO',0],[null,null,null,null,0]];
foreach ($cases as $i=>$case) {
    $id=$i+1;
    $report['students'][]=['matricula_asignatura_id'=>$id,'identificacion'=>str_pad((string)$id,10,'0',STR_PAD_LEFT),'estudiante'=>sprintf('Estudiante Prueba %02d',$id),'numero_matricula'=>'TEST-'.$id,'estado_asignatura'=>'EN_CURSO'];
    if ($case[0]!==null) {
        foreach (range(1,18) as $r) $report['grades'][$id][$r]=['nota_obtenida'=>$case[0]];
        foreach ([1,2] as $p) $report['officialPartials'][$id][$p]=['nota_parcial'=>$case[0]];
        $report['finals'][$id]=array_combine(['nota_final_ordinaria','nota_supletorio','nota_final_definitiva','estado','oficial'],$case);
    }
}
$report['grades'][10][1]=['nota_obtenida'=>0];
$report['grades'][10][2]=['nota_obtenida'=>'9.125'];
$m=GradeHistoryReport::matrix($report);
check(count($m['rows'])===10,'Diez estudiantes ficticios');
check(count($m['headers'])===29,'Columnas dinamicas de dos parciales');
check($m['rows'][0][0]==='0000000001','Identificacion conserva ceros');
check($m['rows'][9][4]===0.0 && $m['rows'][9][6]===null,'Cero distinto de nota ausente');
check($m['rows'][9][5]===9.125,'Precision historica');
check($m['rows'][7][26]===null,'Definitiva de supletorio reprobado ausente');
$dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'orion-history-test-'.bin2hex(random_bytes(8));
if (!mkdir($dir,0700)) throw new RuntimeException('No se pudo crear directorio.');
$pdf=GradeHistoryReport::pdf($report);
check(str_starts_with($pdf,'%PDF-'),'PDF generado');
check(file_put_contents($dir.'/historico.pdf',$pdf)===strlen($pdf),'PDF guardado');
$xlsx=GradeHistoryReport::xlsx($report);
check(file_put_contents($dir.'/historico.xlsx',$xlsx)===strlen($xlsx),'Excel guardado');
$book=IOFactory::load($dir.'/historico.xlsx');
$sheet=$book->getActiveSheet();
$groupRow=4+count($m['metadata']);
$row=$groupRow+2;
check($sheet->getFreezePane()==='C'.$row,'Excel inmoviliza identificacion y estudiante');
check(in_array('E'.$groupRow.':N'.$groupRow,$sheet->getMergeCells(),true),'Excel agrupa primer parcial');
check(in_array('Y'.$groupRow.':AC'.$groupRow,$sheet->getMergeCells(),true),'Excel agrupa resultados finales');
check($sheet->getColumnDimension('B')->getWidth()===38.0,'Excel ancho de estudiante');
check($m['rows'][7][27]==='Reprobado en supletorio','Estado academico legible');
check($sheet->getCell('A'.$row)->getValue()==='0000000001','Excel conserva identificacion');
check((float)$sheet->getCell('E'.($row+9))->getValue()===0.0 && $sheet->getCell('E'.($row+9))->getValue()!==null && $sheet->getCell('G'.($row+9))->getValue()===null,'Excel conserva cero y ausencia');
check((float)$sheet->getCell('F'.($row+9))->getValue()===9.125,'Excel conserva tres decimales');
$book->disconnectWorksheets();

 // Documentary Q10 values must never overwrite operational grades.
$report['historicalSources'] = [
    1=>['archivo'=>'Q10.xlsx','hoja'=>'Notas','fila'=>12,'valores'=>[
        ['columna'=>'E','titulo'=>'Parámetro','parcial'=>'P1','ponderacion'=>'8.75%','valor'=>'0'],
        ['columna'=>'F','titulo'=>'Parcial','parcial'=>'P1','ponderacion'=>'50%','valor'=>'9.12345'],
        ['columna'=>'G','titulo'=>'Final','parcial'=>null,'ponderacion'=>null,'valor'=>null],
    ]],
    2=>['archivo'=>'Q10.xlsx','hoja'=>'Notas','fila'=>13,'valores'=>[
        ['columna'=>'E','titulo'=>'Parámetro','parcial'=>'P1','ponderacion'=>'8.75%','valor'=>'7.25'],
    ]],
];
$h=GradeHistoryReport::matrix($report);
check(count($h['headers'])===33,'Q10 agrega columnas documentales independientes');
check($h['rows'][0][4]===9.13,'Q10 no altera nota operativa');
check($h['rows'][0][29]==='Q10.xlsx / Notas / fila 12','Q10 conserva procedencia');
check($h['rows'][0][30]==='0' && $h['rows'][0][31]==='9.12345' && $h['rows'][0][32]===null,'Q10 conserva cero precision y ausencia');
check($h['rows'][1][30]==='7.25' && $h['rows'][1][31]===null && $h['rows'][2][29]===null,'Q10 no mezcla estudiantes');
check(file_put_contents($dir.'/historico-q10.xlsx',GradeHistoryReport::xlsx($report))>0,'Excel Q10 generado');
$historicalBook=IOFactory::load($dir.'/historico-q10.xlsx');
$historicalSheet=$historicalBook->getActiveSheet();
check($historicalSheet->getCell('AE'.$row)->getValue()==='0' && $historicalSheet->getCell('AF'.$row)->getValue()==='9.12345','Excel Q10 conserva valores documentales como texto');
$historicalBook->disconnectWorksheets();
check(str_starts_with(GradeHistoryReport::pdf($report),'%PDF-'),'PDF Q10 generado');

echo "Archivos de prueba: $dir\nPRUEBA SINTETICA COMPLETADA (sin acceso a base de datos)\n";
