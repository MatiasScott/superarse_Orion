<?php
declare(strict_types=1);
namespace App\Services;

final class GradeMinutesEligibility
{
    public static function assess(array $report): array
    {
        $rows=[]; $excluded=0; $pending=0; $seen=[];
        foreach ($report['students'] as $s) {
            if (in_array($s['estado_asignatura'],['ANULADA','RETIRADA'],true) || $s['estado_matricula']==='ANULADA') { $excluded++; continue; }
            $id=(int)$s['matricula_asignatura_id'];
            $f=$report['finals'][$id]??[];
            $valid=static fn($v)=>is_numeric($v) && is_finite((float)$v) && (float)$v>=0 && (float)$v<=10;
            $complete=(int)($f['oficial']??0)===1
                && $valid($f['nota_final_ordinaria']??null)
                && $valid($f['nota_final_definitiva']??null)
                && in_array($f['estado']??'', ['APROBADO','REPROBADO_SIN_SUPLETORIO','REPROBADO_SUPLETORIO'],true)
                && (!isset($f['nota_supletorio']) || $valid($f['nota_supletorio']));
            $reason=$complete?'OFICIAL_COMPLETO':'RESULTADO_PENDIENTE';
            $notes=$report['historicalNotes'][$id]??[];
            if (count($notes)>1) $reason='FUENTES_Q10_MULTIPLES';
            elseif (count($notes)===1) {
                $q=$notes[0]['nota_final']??null;
                if (!$valid($q)) $reason='Q10_SIN_FINAL';
                elseif (!$complete) $reason='Q10_PENDIENTE_VALIDACION';
                elseif (abs(round((float)$q,2,PHP_ROUND_HALF_UP)-(float)$f['nota_final_definitiva'])>0.000001) $reason='DISCREPANCIA_Q10';
                else $reason='Q10_PRECISION_COMPATIBLE_PENDIENTE';
            } elseif (isset($report['historicalSources'][$id])) $reason='REQUIERE_CONCILIACION_Q10';
            if ($id<=0 || isset($seen[$id])) $reason='IDENTIDAD_AMBIGUA';
            $seen[$id]=true;
            if ($reason!=='OFICIAL_COMPLETO') $pending++;
            $rows[]=['id'=>$id,'estado'=>$reason,'estudiante'=>$s,'resultado'=>$f,
                'notas_q10'=>$notes,'fuente'=>$report['historicalSources'][$id]??null];
        }
        // This is a preliminary check, not authorization to issue or persist an act.
        $eligible=count($rows)>0 && $pending===0;
        $hash=hash('sha256',json_encode(['section'=>$report['section'],'rows'=>$rows],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION));
        return compact('rows','excluded','pending','eligible','hash');
    }
}
