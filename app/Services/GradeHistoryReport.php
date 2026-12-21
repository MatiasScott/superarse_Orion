<?php
declare(strict_types=1);
namespace App\Services;

final class GradeHistoryReport
{
    private static function label(string $code): string
    {
        return match ($code) {
            'EN_CURSO'=>'En curso',
            'MATRICULADA'=>'Matriculada',
            'APROBADO'=>'Aprobado',
            'REPROBADO_SIN_SUPLETORIO'=>'Reprobado sin supletorio',
            'REPROBADO_SUPLETORIO'=>'Reprobado en supletorio',
            'HABILITADO_SUPLETORIO'=>'Habilitado para supletorio',
            default=>ucfirst(mb_strtolower(str_replace('_',' ',$code))),
        };
    }

    public static function matrix(array $report): array
    {
        $headers = ['Identificación','Estudiante','Matrícula','Estado asignatura'];
        $columns = [];
        $groups = [];
        foreach ($report['partials'] as $partial) {
            $start = count($headers);
            foreach ($report['parameters'] as $parameter) {
                if ((int)$parameter['parcial_id'] !== (int)$partial['id']) continue;
                $headers[] = $partial['nombre'].' / '.$parameter['nombre'].' ('.$parameter['ponderacion_parcial'].'%)';
                $columns[] = ['grade',$parameter['recurso_id']];
            }
            $headers[] = $partial['nombre'].' oficial ('.$partial['ponderacion_nota_final'].'%)';
            $columns[] = ['partial',$partial['id']];
            $groups[] = ['label'=>$partial['nombre'].' ('.$partial['ponderacion_nota_final'].'%)','indices'=>range($start,count($headers)-1)];
        }
        foreach (['nota_final_ordinaria'=>'Promedio ordinario','nota_supletorio'=>'Supletorio','nota_final_definitiva'=>'Nota definitiva'] as $key=>$label) {
            $headers[] = $label;
            $columns[] = ['final',$key];
        }
        $headers[] = 'Resultado';
        $headers[] = 'Oficialización';
        $groups[] = ['label'=>'Resultados finales','indices'=>range(count($headers)-5,count($headers)-1)];
        $formats = [];
        foreach ($columns as $i=>$column) $formats[$i+4] = '0.000#';
        $rows = [];
        foreach ($report['students'] as $student) {
            $id = $student['matricula_asignatura_id'];
            $final = $report['finals'][$id] ?? [];
            $row = [(string)$student['identificacion'], $student['estudiante'], (string)$student['numero_matricula'], self::label($student['estado_asignatura'])];
            foreach ($columns as [$type,$key]) {
                $value = match ($type) {
                    'grade' => $key === null ? null : ($report['grades'][$id][$key]['nota_obtenida'] ?? null),
                    'partial' => $report['officialPartials'][$id][$key]['nota_parcial'] ?? null,
                    'final' => $final[$key] ?? null,
                };
                $row[] = $value === null ? null : (float)$value;
            }
            $row[] = isset($final['estado']) ? self::label($final['estado']) : null;
            $row[] = !$final ? 'Sin resultado' : ((int)$final['oficial'] === 1 ? 'Oficial' : 'No oficial');
            $rows[] = $row;
        }
        // Keep source columns separate from official results, even when labels match.
        $sourceColumns = [];
        $sourceValues = [];
        foreach ($report['students'] as $student) {
            $id = $student['matricula_asignatura_id'];
            $source = $report['historicalSources'][$id] ?? null;
            if (!$source) continue;
            foreach ($source['valores'] as $cell) {
                $key = json_encode([$cell['columna'],$cell['titulo'],$cell['parcial'],$cell['ponderacion']], JSON_THROW_ON_ERROR);
                $sourceColumns[$key] = implode(' / ', array_filter([
                    $cell['columna'], $cell['parcial'], $cell['titulo'], $cell['ponderacion']
                ], static fn($v) => $v !== null && $v !== ''));
                $value = $cell['valor'];
                // Preserve original decimal representation as text; no rounding.
                $sourceValues[$id][$key] = $value === null ? null : (string)$value;
            }
        }
        if ($sourceColumns) {
            $start = count($headers);
            $headers[] = 'Fuente documental Q10';
            foreach ($sourceColumns as $label) $headers[] = $label;
            foreach ($report['students'] as $i=>$student) {
                $id = $student['matricula_asignatura_id'];
                $source = $report['historicalSources'][$id] ?? null;
                $rows[$i][] = $source ? $source['archivo'].' / '.$source['hoja'].' / fila '.$source['fila'] : null;
                foreach ($sourceColumns as $key=>$label) $rows[$i][] = $sourceValues[$id][$key] ?? null;
            }
            $groups[] = ['label'=>'Q10 histórico — fuente documental, no oficializada','indices'=>range($start,count($headers)-1)];
        }
        $section = $report['section'];
        $metadata = ['Período'=>$section['periodo'],'Oferta'=>$section['oferta'],'Curso'=>$section['nombre'],'Código'=>$section['codigo'],'Apertura'=>$section['fecha_apertura'] ?? 'No registrada','Cierre'=>$section['fecha_cierre'] ?? 'No registrado'];
        return compact('headers','rows','formats','metadata','groups');
    }

    public static function xlsx(array $report): string
    {
        $m = self::matrix($report);
        return DocumentExport::xlsx($m['headers'],$m['rows'],'HISTÓRICO DE NOTAS',$m['metadata'],$m['formats'], ['widths'=>[0=>18,1=>38,2=>18,3=>22], 'numericWidth'=>15,'freezeColumn'=>'C','groups'=>array_merge([['label'=>'Datos del estudiante','indices'=>[0,1,2,3]]],$m['groups'])]);
    }

    public static function pdf(array $report): string
    {
        $m = self::matrix($report);
        $escape = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // Split wide reports into tables with repeated student identity columns.
        $body = '<p>Reporte de consulta. No constituye certificación académica.</p>';
        $part = 0;
        $documentary = false;
        foreach ($m['groups'] as $group) {
            if (str_starts_with($group['label'], 'Q10 histórico')) $documentary = true;
        }
        foreach ($m['groups'] as $group) {
          $indices = $group['indices'];
          if ($documentary && $group['label'] === 'Resultados finales') {
              $hasResults = false;
              foreach ($m['rows'] as $row) {
                  foreach (array_slice($indices,0,4) as $i) {
                      if ($row[$i] !== null && $row[$i] !== '') $hasResults = true;
                  }
              }
              if (!$hasResults) continue;
          }
          foreach (array_chunk($indices,10) as $chunk) {
            if ($part++ > 0) $body .= '<div style="page-break-before:always"></div>';
            $body .= '<h3>'.$escape($group['label']).'</h3>';
            $cols = array_merge(str_starts_with($group['label'], 'Q10 histórico') ? [0,1] : [0,1,2,3],$chunk);
            $body .= '<table style="font-size:8pt"><thead><tr>';
            foreach ($cols as $i) $body .= '<th>'.$escape($m['headers'][$i]).'</th>';
            $body .= '</tr></thead><tbody>';
            foreach ($m['rows'] as $row) {
                $body .= '<tr>';
                foreach ($cols as $i) {
                    $value = $row[$i];
                    if ($value !== null && isset($m['formats'][$i])) $value = (abs($value-round($value,3))>0.0000001 ? number_format($value,4,'.','') : number_format($value,3,'.',''));
                    $body .= '<td>'.$escape($value ?? '').'</td>';
                }
                $body .= '</tr>';
            }
            $body .= '</tbody></table>';
          }
        }
        return DocumentExport::pdf(InstitutionalDocument::render('HISTÓRICO DE NOTAS',$body,$m['metadata'],[],true),true);
    }
}
