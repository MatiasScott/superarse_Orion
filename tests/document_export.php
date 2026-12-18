<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require dirname(__DIR__).'/vendor/autoload.php';

use App\Services\InstitutionalDocument;
use App\Services\DocumentExport;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

$dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'orion-document-test-'.bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('No se pudo crear directorio temporal.');
$check = static function(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "[OK] $label\n";
};
$headers = ['Identificación ficticia','Estudiante','Nota','Observación'];
$rows = [['0000000001','Estudiante de prueba',9.125,'=1+1'],['0000000002','Estudiante de prueba 2',null,'Sin nota'],['0000000003','Estudiante de prueba 3',0,'Nota cero']];
$html = InstitutionalDocument::render('REPORTE DE PRUEBA - NO OFICIAL','<table><thead><tr><th>Estudiante</th><th>Nota</th></tr></thead><tbody><tr><td>Estudiante ficticio</td><td>9.125</td></tr></tbody></table>',['Estado'=>'Prueba técnica'],['Firmante de prueba'=>'Nombre ficticio']);
$check(str_contains($html,'data:image/png;base64,'),'Logo PNG incorporado');
foreach ([false,true] as $landscape) {
    $pdf = DocumentExport::pdf($html,$landscape);
    $check(str_starts_with($pdf,'%PDF-') && str_contains(substr($pdf,-1024),'%%EOF'),'PDF '.($landscape?'horizontal':'vertical').' generado');
    // Match the HTML page orientation to the PDF paper setting.
    if ($landscape) {
        $pdf = DocumentExport::pdf(InstitutionalDocument::render('REPORTE DE PRUEBA - NO OFICIAL','<p>Estudiante ficticio: 9.125</p>',[],[],true),true);
    }
    $path = $dir.DIRECTORY_SEPARATOR.($landscape?'horizontal':'vertical').'.pdf';
    $check(file_put_contents($path,$pdf)===strlen($pdf),'PDF guardado');
}
$bytes = DocumentExport::xlsx($headers,$rows);
$path = $dir.DIRECTORY_SEPARATOR.'reporte.xlsx';
$check(file_put_contents($path,$bytes)===strlen($bytes),'XLSX guardado');
$book = IOFactory::load($path);
try {
    $sheet = $book->getActiveSheet();
    $check($sheet->getCell('A2')->getValue()==='0000000001','Identificación conserva ceros');
    $check($sheet->getCell('C2')->getDataType()===DataType::TYPE_NUMERIC && (float)$sheet->getCell('C2')->getValue()===9.125,'Precisión numérica de tres decimales');
    $check($sheet->getCell('D2')->getDataType()===DataType::TYPE_STRING && $sheet->getCell('D2')->getValue()==='=1+1','Texto no se convierte en fórmula');
    $check($sheet->getCell('C3')->getValue()===null,'Nota ausente conserva vacío');
    $check($sheet->getCell('C4')->getDataType()===DataType::TYPE_NUMERIC && (float)$sheet->getCell('C4')->getValue()===0.0,'Nota cero distinta de vacío');
} finally { $book->disconnectWorksheets(); }
echo "Archivos de prueba (eliminar después de revisar): $dir\n";
echo "PRUEBA FUNCIONAL COMPLETADA\n";
