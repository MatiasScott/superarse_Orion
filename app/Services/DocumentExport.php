<?php
declare(strict_types=1);
namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class DocumentExport
{
    public static function pdf(string $html, bool $landscape = false): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', $landscape ? 'landscape' : 'portrait');
        $pdf->render();
        $pdf->getCanvas()->page_text(35, $pdf->getCanvas()->get_height()-25, 'Página {PAGE_NUM} de {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 8);
        return $pdf->output();
    }

    public static function xlsx(array $headers, iterable $rows): string
    {
        if (!$headers) throw new \InvalidArgumentException('Se requieren encabezados.');
        $book = new Spreadsheet();
        $file = tempnam(sys_get_temp_dir(), 'orion-xlsx-');
        try {
            if ($file === false) throw new \RuntimeException('No se pudo crear archivo temporal.');
            $sheet = $book->getActiveSheet();
            $sheet->setTitle('Reporte');
            $write = static function(array $values, int $row) use ($sheet): void {
                foreach (array_values($values) as $i => $value) {
                    $cell = [$i+1, $row];
                    if (is_int($value) || is_float($value)) {
                        $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_NUMERIC);
                    } elseif ($value !== null) {
                        $sheet->setCellValueExplicit($cell, (string)$value, DataType::TYPE_STRING);
                    }
                }
            };
            $write($headers, 1);
            $row = 2;
            foreach ($rows as $values) {
                if (count($values) !== count($headers)) throw new \InvalidArgumentException('Fila incompatible con encabezados.');
                $write($values, $row++);
            }
            $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
            $sheet->getStyle('A1:'.$last.'1')->getFont()->setBold(true);
            $sheet->freezePane('A2');
            $sheet->setAutoFilter('A1:'.$last.max(1,$row-1));
            (new Xlsx($book))->save($file);
            $bytes = file_get_contents($file);
            if ($bytes === false) throw new \RuntimeException('No se pudo leer el XLSX.');
            return $bytes;
        } finally {
            $book->disconnectWorksheets();
            if ($file !== false) unlink($file);
        }
    }
}
