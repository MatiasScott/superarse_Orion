<?php
declare(strict_types=1);
namespace App\Services;

final class IndividualResultsReport
{
    public static function matrix(array $report): array
    {
        $headers=['Nivel','Asignatura','Intento','Estado matrícula','Ordinaria','Supletorio','Definitiva','Resultado','Fuente','Inasistencias Q10'];
        $rows=[];
        foreach ($report['subjects'] as $s) {
            $base=[$s['nivel'],$s['asignatura'],(int)$s['numero_intento'],$s['estado']];
            $number=static fn($v)=>$v===null?null:(float)$v;
            $rows[]=array_merge($base,[$number($s['nota_final_ordinaria']),$number($s['nota_supletorio']),
                $number($s['nota_final_definitiva']),$s['resultado'],
                $s['oficial']===null?'Sin resultado Orion':((int)$s['oficial']===1?'Oficial Orion':'No oficial Orion'),null]);
            foreach ($s['q10'] as $q) {
                $rows[]=array_merge($base,[$number($q['nota_ordinaria']),$number($q['nota_supletorio']),
                    $number($q['nota_final']),null,'Q10 documental / '.$q['source_grade_id'],
                    $q['inasistencias_acumuladas']===null?null:(int)$q['inasistencias_acumuladas']]);
            }
        }
        if (!empty($report['integral'])) {
            array_unshift($headers,'Período');
            $i=0;
            foreach ($report['subjects'] as $s) {
                for ($j=0;$j<1+count($s['q10']);$j++) array_unshift($rows[$i++],$s['periodo']);
            }
        }
        $metadata=['Estudiante'=>$report['person']['nombre'],'Identificación'=>(string)$report['person']['numero_identificacion'],
            'Carrera'=>$report['trajectory']['carrera'],'Malla'=>$report['trajectory']['malla'],
            'Período'=>$report['selected']['periodo'],'Matrícula'=>$report['selected']['numero_matricula']];
        $formats=!empty($report['integral'])?[5=>'0.000#',6=>'0.000#',7=>'0.000#']:[4=>'0.000#',5=>'0.000#',6=>'0.000#'];
        return compact('headers','rows','metadata','formats');
    }
    public static function xlsx(array $report): string
    {
        $m=self::matrix($report);
        return DocumentExport::xlsx($m['headers'],$m['rows'],'RESULTADOS ACADÉMICOS INDIVIDUALES',
            $m['metadata'],$m['formats'],['widths'=>[0=>16,1=>42,3=>22,7=>28,8=>32],'freezeColumn'=>'C']);
    }
    public static function pdf(array $report): string
    {
        $m=self::matrix($report);
        $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $body='<p>Consulta institucional. No constituye certificación. Las fuentes Q10 son evidencia documental independiente.</p><table style="font-size:8pt"><thead><tr>';
        foreach ($m['headers'] as $v) $body.='<th>'.$h($v).'</th>';
        $body.='</tr></thead><tbody>';
        foreach ($m['rows'] as $row) {
            $body.='<tr>';
            foreach ($row as $i=>$v) {
                if ($v!==null && isset($m['formats'][$i])) $v=number_format($v,abs($v-round($v,3))>0.0000001?4:3,'.','');
                $body.='<td>'.$h($v??'').'</td>';
            }
            $body.='</tr>';
        }
        $body.='</tbody></table>';
        return DocumentExport::pdf(InstitutionalDocument::render('RESULTADOS ACADÉMICOS INDIVIDUALES',$body,$m['metadata'],[],true),true);
    }
}
