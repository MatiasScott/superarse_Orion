<?php
declare(strict_types=1);
namespace App\Services;

final class IndividualResultsReport
{
    // Consultation only: never changes official grades or academic status.
    private static function summaryRow(array $s): array
    {
        $num=static fn($v)=>$v===null?null:(float)$v;
        $o=[$num($s['nota_final_ordinaria']),$num($s['nota_supletorio']),$num($s['nota_final_definitiva'])];
        $source=$s['oficial']===null?'Sin resultado Orion':((int)$s['oficial']===1?'Oficial Orion':'No oficial Orion');
        $q=$s['q10'];
        $abs=null;
        if (count($q)>1) {
            $source.=' / Q10 múltiple: revisar';
        } elseif (count($q)===1) {
            $v=$q[0];
            $h=[$num($v['nota_ordinaria']),$num($v['nota_supletorio']),$num($v['nota_final'])];
            $abs=$v['inasistencias_acumuladas']===null?null:(int)$v['inasistencias_acumuladas'];
            $ref='Q10 / '.$v['source_grade_id'];
            if ($s['oficial']===null) {
                $o=$h;
                $source=$ref.' (documental)';
            } elseif ((int)$s['oficial']===1 && $h[2]!==null && $o[2]!==null) {
                $same=true;
                foreach ($o as $i=>$n) {
                    if (($n===null)!==($h[$i]===null) || ($n!==null && abs($n-round($h[$i],2,PHP_ROUND_HALF_UP))>0.000001)) $same=false;
                }
                if ($same) {
                    $o=$h;
                    $source=$ref.' (precisión original; Orion coincide a 2 dec.)';
                } else $source.=' / '.$ref.': revisar diferencia';
            } else $source.=' / '.$ref.': revisar';
        }
        return array_merge([$s['nivel'],$s['asignatura'],(int)$s['numero_intento'],$s['estado']],$o,[$s['resultado'],$source,$abs]);
    }
    public static function matrix(array $report): array
    {
        $headers=['Nivel','Asignatura','Intento','Estado matrícula','Ordinaria','Supletorio','Definitiva','Resultado','Fuente','Inasistencias Q10'];
        $rows=[];
        foreach ($report['subjects'] as $s) {
            if (!empty($report['integral']) && empty($report['audit'])) {
                $rows[]=self::summaryRow($s);
                continue;
            }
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
                for ($j=0;$j<(!empty($report['audit'])?1+count($s['q10']):1);$j++) array_unshift($rows[$i++],$s['periodo']);
            }
        }
        $metadata=['Estudiante'=>$report['person']['nombre'],'Identificación'=>(string)$report['person']['numero_identificacion'],
            'Carrera'=>$report['trajectory']['carrera'],'Malla'=>$report['trajectory']['malla'],
            'Período'=>$report['selected']['periodo'],'Matrícula'=>$report['selected']['numero_matricula']];
        if (!empty($report['integral'])) $metadata['Vista']=empty($report['audit'])?'Resumen histórico de consulta':'Auditoría de fuentes';
        $formats=!empty($report['integral'])?[5=>'0.000#',6=>'0.000#',7=>'0.000#']:[4=>'0.000#',5=>'0.000#',6=>'0.000#'];
        // Append load columns without changing existing grade indices.
        if ($report['subjects'] && isset($report['subjects'][0]['malla_asignatura_id'])) {
            array_push($headers,'Código','Créditos','Horas semanales','Horas totales');
            $i=0;
            foreach ($report['subjects'] as $s) {
                $count=!empty($report['integral']) && empty($report['audit'])?1:1+count($s['q10']);
                for ($j=0;$j<$count;$j++) {
                    array_push($rows[$i++],$s['asignatura_codigo'],
                        $j===0?(float)$s['creditos']:null,
                        $j===0 && $s['ih_semanal']!==null?(float)$s['ih_semanal']:null,
                        $j===0 && $s['ih_total']!==null?(float)$s['ih_total']:null);
                }
            }
            $metadata['Sede']=$report['trajectory']['sede']??'No registrada';
            $metadata['Modalidad']=$report['trajectory']['modalidad']??'No registrada';
            $fmt=static fn($v)=>$v===null?'N/D':number_format($v,3,'.','');
            $metadata['Criterio de indicadores']='Consulta: carga única por asignatura de malla; promedios por intento evaluable, fuentes separadas. Excluye anulaciones y retiros. No certifica.';
            foreach (AcademicLoadSummary::calculate($report['subjects']) as $k=>$s) {
                $metadata['Carga '.($k+1).' · '.$s['periodo']]='Asignaturas: '.$s['asignaturas'].'; intentos: '.$s['intentos'].'; créditos: '.$fmt($s['creditos']).'; horas: '.$fmt($s['horas']).'; créditos aprobados oficiales: '.$fmt($s['creditos_aprobados']).'; horas aprobadas oficiales: '.$fmt($s['horas_aprobadas']);
                foreach (['oficial'=>'Orion oficial','documental'=>'Q10 documental'] as $key=>$label) {
                    $a=$s[$key];
                    $metadata[$label.' '.($k+1)]='n='.$a['n'].'; promedio simple: '.$fmt($a['simple']).'; ponderado por créditos: '.$fmt($a['ponderado']);
                }
            }
        }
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
        $body='<p>Consulta institucional. No constituye certificación. La precisión original Q10 se muestra en el resumen solo si coincide con Orion al redondear a dos decimales, o si no existe resultado Orion. No modifica notas oficiales.</p><table style="font-size:8pt"><thead><tr>';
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
