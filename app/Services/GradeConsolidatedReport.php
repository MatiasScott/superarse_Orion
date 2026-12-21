<?php
declare(strict_types=1);
namespace App\Services;

final class GradeConsolidatedReport
{
    public static function matrix(array $records): array
    {
        $subjects = [];
        $students = [];
        foreach ($records as $record) {
            $subject = (int)$record['malla_asignatura_id'];
            $subjects[$subject] = $record['asignatura'];
            if ($record['matricula_id'] === null) continue;
            $id = (int)$record['matricula_id'];
            $students[$id] ??= ['identificacion'=>(string)$record['identificacion'],
                'estudiante'=>$record['estudiante'],'cells'=>[]];
            $students[$id]['cells'][$subject][] = $record;
        }
        uasort($students, static fn($a,$b)=>strnatcasecmp($a['estudiante'],$b['estudiante']));
        $headers = ['Identificación','Estudiante','Matrícula ID'];
        $groups = [['label'=>'Datos del estudiante','indices'=>[0,1,2]]];
        foreach ($subjects as $id=>$name) {
            $start = count($headers);
            array_push($headers,'Ordinaria','Supletorio','Definitiva','Estado');
            $groups[] = ['label'=>$name,'indices'=>range($start,$start+3)];
        }
        $rows = [];
        $formats = [];
        foreach ($students as $id=>$student) {
            $row = [$student['identificacion'],$student['estudiante'],(string)$id];
            foreach ($subjects as $subject=>$name) {
                $cells = $student['cells'][$subject] ?? [];
                if (count($cells)!==1) {
                    array_push($row,null,null,null,$cells ? 'Múltiples registros: revisar detalle' : null);
                    continue;
                }
                $cell = $cells[0];
                $q10Count = (int)($cell['q10_cantidad'] ?? 0);
                if ($q10Count > 1) {
                    array_push($row,null,null,null,'Múltiples fuentes Q10: revisar detalle');
                    continue;
                }
                if ($q10Count === 1 && $cell['oficial'] === null) {
                    foreach (['q10_ordinaria','q10_supletorio','q10_definitiva'] as $key) {
                        $formats[count($row)] = '0.000#';
                        $row[] = $cell[$key] === null ? null : (float)$cell[$key];
                    }
                    $row[] = 'Histórico Q10 / no certificado';
                    continue;
                }
                foreach (['nota_final_ordinaria','nota_supletorio','nota_final_definitiva'] as $key) {
                    $formats[count($row)] = '0.000#';
                    $row[] = $cell[$key] === null ? null : (float)$cell[$key];
                }
                $row[] = $cell['oficial'] === null ? 'Sin resultado' :
                    ((int)$cell['oficial']===1 ? 'Oficial' : 'No oficial').' / '.($cell['resultado'] ?? 'Sin estado');
                if ($q10Count === 1 && $cell['oficial'] !== null) {
                    $row[count($row)-1] .= ' / Q10 disponible: revisar detalle';
                }
            }
            $rows[] = $row;
        }
        return compact('headers','rows','groups','formats','students','subjects');
    }

    public static function pdf(array $records,array $metadata): string
    {
        $m = self::matrix($records);
        $h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $body = '<p>Consulta académica. No constituye certificación. Los resultados no oficiales y las fuentes históricas Q10 se identifican expresamente. Q10 no implica oficialización Orion.</p>';
        $groups = array_slice($m['groups'],1);
        foreach (array_chunk($groups,2) as $page=>$chunk) {
            if ($page) $body .= '<div style="page-break-before:always"></div>';
            $body .= '<table style="font-size:8pt"><thead><tr><th rowspan="2">Identificación</th><th rowspan="2">Estudiante</th>';
            $cols = [0,1];
            foreach ($chunk as $group) {
                $body .= '<th colspan="4">'.$h($group['label']).'</th>';
                $cols = array_merge($cols,$group['indices']);
            }
            $body .= '</tr><tr>';
            foreach (array_slice($cols,2) as $i) $body .= '<th>'.$h($m['headers'][$i]).'</th>';
            $body .= '</tr></thead><tbody>';
            foreach ($m['rows'] as $row) {
                $body .= '<tr>';
                foreach ($cols as $i) {
                    $value = $row[$i];
                    if ($value !== null && isset($m['formats'][$i])) {
                        $value = number_format((float)$value,abs($value-round($value,3))>0.0000001?4:3,'.','');
                    }
                    $body .= '<td>'.$h($value ?? '').'</td>';
                }
                $body .= '</tr>';
            }
            $body .= '</tbody></table>';
        }
        if (!$groups) $body .= '<p>No existen asignaturas para esta consulta.</p>';
        return DocumentExport::pdf(InstitutionalDocument::render('CONSOLIDADO DE CALIFICACIONES',$body,$metadata,[],true),true);
    }

    public static function xlsx(array $records,array $metadata): string
    {
        $m = self::matrix($records);
        return DocumentExport::xlsx($m['headers'],$m['rows'],'CONSOLIDADO DE CALIFICACIONES',
            $metadata,$m['formats'],['widths'=>[0=>18,1=>38,2=>16],
                'freezeColumn'=>'D','groups'=>$m['groups']]);
    }
}
