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
            $groups[] = ['label'=>$name.' (#'.$id.')','indices'=>range($start,$start+3)];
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
                foreach (['nota_final_ordinaria','nota_supletorio','nota_final_definitiva'] as $key) {
                    $formats[count($row)] = '0.000#';
                    $row[] = $cell[$key] === null ? null : (float)$cell[$key];
                }
                $row[] = $cell['oficial'] === null ? 'Sin resultado' :
                    ((int)$cell['oficial']===1 ? 'Oficial' : 'No oficial').' / '.($cell['resultado'] ?? 'Sin estado');
            }
            $rows[] = $row;
        }
        return compact('headers','rows','groups','formats','students','subjects');
    }

    public static function xlsx(array $records,array $metadata): string
    {
        $m = self::matrix($records);
        return DocumentExport::xlsx($m['headers'],$m['rows'],'CONSOLIDADO DE CALIFICACIONES',
            $metadata,$m['formats'],['widths'=>[0=>18,1=>38,2=>16],
                'freezeColumn'=>'D','groups'=>$m['groups']]);
    }
}
