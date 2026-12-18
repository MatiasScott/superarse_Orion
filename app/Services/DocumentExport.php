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
        $pdf->getCanvas()->page_text(35, $pdf->getCanvas()->get_height()-14, 'Página {PAGE_NUM} de {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 8);
        return $pdf->output();
    }

    public static function xlsx(array $headers, iterable $rows, string $title = 'REPORTE INSTITUCIONAL', array $metadata = [], array $numberFormats = [], array $layout = []): string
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
            $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
            $sheet->setShowGridLines(false);
            $sheet->mergeCells('A1:'.$last.'1');
            $sheet->setCellValueExplicit('A1', $title, DataType::TYPE_STRING);
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
            $sheet->getStyle('A1')->getAlignment()->setHorizontal('center');
            $sheet->getRowDimension(1)->setRowHeight(30);
            $sheet->getRowDimension(2)->setRowHeight(48);
            $logo = imagecreatefromstring(InstitutionalDocument::logoPng());
            if ($logo === false) throw new \RuntimeException('Logo inválido.');
            $drawing = new \PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing();
            $drawing->setImageResource($logo);
            $drawing->setRenderingFunction(\PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing::RENDERING_PNG);
            $drawing->setMimeType(\PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing::MIMETYPE_PNG);
            $drawing->setHeight(55);
            $drawing->setCoordinates('A2');
            $drawing->setWorksheet($sheet);
            $sheet->getStyle('A3:'.$last.'3')->getFill()->setFillType('solid')->getStartColor()->setRGB('1882B9');
            $sheet->getRowDimension(3)->setRowHeight(4);
            $headerRow = 4;
            foreach ($metadata as $label => $value) {
                $sheet->mergeCells('A'.$headerRow.':'.$last.$headerRow);
                $sheet->setCellValueExplicit('A'.$headerRow, (string)$label.': '.(string)$value, DataType::TYPE_STRING);
                $headerRow++;
            }
            $groupRow = null;
            if (!empty($layout['groups'])) {
                $groupRow = $headerRow++;
                foreach ($layout['groups'] as $group) {
                    $indices = $group['indices'];
                    if (!$indices) continue;
                    $first = min($indices)+1;
                    $end = max($indices)+1;
                    if ($first < 1 || $end > count($headers) || count($indices) !== $end-$first+1) {
                        throw new \InvalidArgumentException('Grupo de columnas inválido.');
                    }
                    $left = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($first).$groupRow;
                    $right = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($end).$groupRow;
                    if ($left !== $right) $sheet->mergeCells($left.':'.$right);
                    $sheet->setCellValueExplicit($left,(string)$group['label'],DataType::TYPE_STRING);
                }
                $style = $sheet->getStyle('A'.$groupRow.':'.$last.$groupRow);
                $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
                $style->getFill()->setFillType('solid')->getStartColor()->setRGB('12516F');
                $style->getAlignment()->setHorizontal('center')->setWrapText(true);
                $sheet->getRowDimension($groupRow)->setRowHeight(28);
            }
            $write($headers, $headerRow);
            $row = $headerRow + 1;
            foreach ($rows as $values) {
                if (count($values) !== count($headers)) throw new \InvalidArgumentException('Fila incompatible con encabezados.');
                $write($values, $row++);
            }
            $headerRange = 'A'.$headerRow.':'.$last.$headerRow;
            $sheet->getStyle($headerRange)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $sheet->getStyle($headerRange)->getFill()->setFillType('solid')->getStartColor()->setRGB('176B94');
            $sheet->getStyle($headerRange)->getAlignment()->setWrapText(true);
            $sheet->getRowDimension($headerRow)->setRowHeight(30);
            for ($i=1; $i<=count($headers); $i++) {
                $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
                $width = $layout['widths'][$i-1] ?? (isset($numberFormats[$i-1]) ? ($layout['numericWidth'] ?? null) : null);
                $sheet->getColumnDimension($column)->setWidth($width ?? max(14,min(42,mb_strlen((string)array_values($headers)[$i-1])+4)));
                if (isset($numberFormats[$i-1]) && $row > $headerRow+1) {
                    $sheet->getStyle($column.($headerRow+1).':'.$column.($row-1))->getNumberFormat()->setFormatCode($numberFormats[$i-1]);
                }
            }
            $sheet->freezePane(($layout['freezeColumn'] ?? 'A').($headerRow+1));
            if (isset($layout['numericWidth'])) $sheet->getRowDimension($headerRow)->setRowHeight(60);
            $sheet->setAutoFilter('A'.$headerRow.':'.$last.max($headerRow,$row-1));
            $sheet->getPageSetup()->setOrientation('landscape')->setPaperSize(9)->setFitToWidth(1)->setFitToHeight(0);
            $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($groupRow ?? $headerRow,$headerRow);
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
