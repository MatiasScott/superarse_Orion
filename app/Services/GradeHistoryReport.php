<?php
declare(strict_types=1);
namespace App\Services;

final class GradeHistoryReport
{
    public static function matrix(array $report): array
    {
        $headers = ['Identificación','Estudiante','Matrícula','Estado asignatura'];
        $columns = [];
        foreach ($report['partials'] as $partial) {
            foreach ($report['parameters'] as $parameter) {
                if ((int)$parameter['parcial_id'] !== (int)$partial['id']) continue;
                $headers[] = $partial['nombre'].' / '.$parameter['nombre'].' ('.$parameter['ponderacion_parcial'].'%)';
                $columns[] = ['grade',$parameter['recurso_id']];
            }
            $headers[] = $partial['nombre'].' oficial ('.$partial['ponderacion_nota_final'].'%)';
            $columns[] = ['partial',$partial['id']];
        }
        foreach (['nota_final_ordinaria'=>'Promedio ordinario','nota_supletorio'=>'Supletorio','nota_final_definitiva'=>'Nota definitiva'] as $key=>$label) {
            $headers[] = $label;
            $columns[] = ['final',$key];
        }
        $headers[] = 'Resultado';
        $headers[] = 'Oficialización';
        $formats = [];
        foreach ($columns as $i=>$column) $formats[$i+4] = '0.000#';
        $rows = [];
        foreach ($report['students'] as $student) {
            $id = $student['matricula_asignatura_id'];
            $final = $report['finals'][$id] ?? [];
            $row = [(string)$student['identificacion'], $student['estudiante'], (string)$student['numero_matricula'], $student['estado_asignatura']];
            foreach ($columns as [$type,$key]) {
                $value = match ($type) {
                    'grade' => $key === null ? null : ($report['grades'][$id][$key]['nota_obtenida'] ?? null),
                    'partial' => $report['officialPartials'][$id][$key]['nota_parcial'] ?? null,
                    'final' => $final[$key] ?? null,
                };
                $row[] = $value === null ? null : (float)$value;
            }
            $row[] = $final['estado'] ?? null;
            $row[] = !$final ? 'Sin resultado' : ((int)$final['oficial'] === 1 ? 'Oficial' : 'No oficial');
            $rows[] = $row;
        }
        $section = $report['section'];
        $metadata = ['Período'=>$section['periodo'],'Oferta'=>$section['oferta'],'Curso'=>$section['nombre'],'Código'=>$section['codigo'],'Apertura'=>$section['fecha_apertura'] ?? 'No registrada','Cierre'=>$section['fecha_cierre'] ?? 'No registrado'];
        return compact('headers','rows','formats','metadata');
    }

    public static function xlsx(array $report): string
    {
        $m = self::matrix($report);
        return DocumentExport::xlsx($m['headers'],$m['rows'],'HISTÓRICO DE NOTAS',$m['metadata'],$m['formats']);
    }

    public static function pdf(array $report): string
    {
        $m = self::matrix($report);
        $escape = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // Split wide reports into tables with repeated student identity columns.
        $body = '<p>Reporte de consulta. No constituye certificación académica.</p>';
        $indices = range(4,count($m['headers'])-1);
        foreach (array_chunk($indices,8) as $part=>$chunk) {
            if ($part > 0) $body .= '<div style="page-break-before:always"></div>';
            $cols = array_merge([0,1,2,3],$chunk);
            $body .= '<table style="font-size:8pt"><thead><tr>';
            foreach ($cols as $i) $body .= '<th>'.$escape($m['headers'][$i]).'</th>';
            $body .= '</tr></thead><tbody>';
            foreach ($m['rows'] as $row) {
                $body .= '<tr>';
                foreach ($cols as $i) {
                    $value = $row[$i];
                    if ($value !== null && isset($m['formats'][$i])) $value = rtrim(rtrim(number_format($value,4,'.',''),'0'),'.');
                    $body .= '<td>'.$escape($value ?? '').'</td>';
                }
                $body .= '</tr>';
            }
            $body .= '</tbody></table>';
        }
        return DocumentExport::pdf(InstitutionalDocument::render('HISTÓRICO DE NOTAS',$body,$m['metadata'],[],true),true);
    }
}
