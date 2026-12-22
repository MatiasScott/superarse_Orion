<?php
declare(strict_types=1);
namespace App\Services;

final class AcademicLoadSummary
{
    public static function calculate(array $subjects): array
    {
        $groups=['general'=>[]];
        foreach ($subjects as $s) {
            if (!isset($s['id'],$s['malla_asignatura_id'])) continue;
            if (in_array($s['estado_codigo']??'', ['ANULADA','RETIRADA'],true) || ($s['matricula_estado']??'')==='ANULADA') continue;
            $groups['general'][]=$s;
            $key='periodo:'.($s['periodo_id']??0);
            $groups[$key][]=$s;
        }
        $out=[];
        foreach ($groups as $key=>$items) {
            $unique=[]; $attempts=[]; $approved=[];
            $official=[]; $documentary=[];
            foreach ($items as $s) {
                $id=(int)$s['id'];
                if (isset($attempts[$id])) continue;
                $attempts[$id]=true;
                $mid=(int)$s['malla_asignatura_id'];
                $unique[$mid]=$s;
                $isOfficial=(int)($s['oficial']??0)===1;
                if ($isOfficial && ($s['resultado']??'')==='APROBADO') $approved[$mid]=$s;
                if (!(int)($s['evaluable']??1)) continue;
                if ($isOfficial && $s['nota_final_definitiva']!==null) $official[]=[$s['nota_final_definitiva'],$s['creditos']??null];
                $q=$s['q10']??[];
                if (count($q)===1 && $q[0]['nota_final']!==null) $documentary[]=[$q[0]['nota_final'],$s['creditos']??null];
            }
            $load=static function(array $rows,string $field): ?float {
                $sum=0.0;
                foreach ($rows as $s) {
                    if (!isset($s[$field])) return null;
                    $sum+=(float)$s[$field];
                }
                return $sum;
            };
            $out[]=['periodo'=>$key==='general'?'Total del alcance':($items[0]['periodo']??'Sin período'),
                'asignaturas'=>count($unique),'intentos'=>count($attempts),
                'creditos'=>$load($unique,'creditos'),'horas'=>$load($unique,'ih_total'),
                'creditos_aprobados'=>$load($approved,'creditos'),'horas_aprobadas'=>$load($approved,'ih_total'),
                'oficial'=>self::average($official),'documental'=>self::average($documentary)];
        }
        return $out;
    }
    private static function average(array $values): array
    {
        $sum=0.0; $weighted=0.0; $weights=0.0; $complete=true;
        foreach ($values as [$grade,$credits]) {
            $sum+=(float)$grade;
            if ($credits===null) { $complete=false; continue; }
            $weighted+=(float)$grade*(float)$credits;
            $weights+=(float)$credits;
        }
        return ['n'=>count($values),'simple'=>$values?$sum/count($values):null,
            'ponderado'=>$complete && $weights>0?$weighted/$weights:null];
    }
}
