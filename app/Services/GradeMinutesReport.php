<?php
declare(strict_types=1);
namespace App\Services;

final class GradeMinutesReport
{
    public static function matrix(array $report): array
    {
        $headers=['Identificación','Estudiante','Matrícula','Ordinaria','Supletorio','Definitiva','Resultado'];
        $rows=[]; $pending=0; $excluded=0;
        foreach ($report['students'] as $s) {
            if (in_array($s['estado_asignatura'],['ANULADA','RETIRADA'],true) || $s['estado_matricula']==='ANULADA') { $excluded++; continue; }
            $f=$report['finals'][$s['matricula_asignatura_id']]??[];
            $official=(int)($f['oficial']??0)===1;
            $complete=$official && isset($f['nota_final_definitiva']) && in_array($f['estado']??'', ['APROBADO','REPROBADO_SIN_SUPLETORIO','REPROBADO_SUPLETORIO'],true);
            if (!$complete) $pending++;
            $n=static fn($k)=>$official && isset($f[$k])?(float)$f[$k]:null;
            $rows[]=[(string)$s['identificacion'],$s['estudiante'],(string)$s['numero_matricula'],$n('nota_final_ordinaria'),$n('nota_supletorio'),$n('nota_final_definitiva'),$complete?$f['estado']:'Pendiente de validación'];
        }
        $s=$report['section'];
        $metadata=['Período'=>$s['periodo'],'Oferta'=>$s['oferta'],'Curso'=>$s['nombre'],'Código'=>$s['codigo'],'Estado'=>'BORRADOR — sin validez oficial','Estudiantes'=>count($rows),'Pendientes'=>$pending,'Excluidos por retiro o anulación'=>$excluded];
        $formats=[3=>'0.000',4=>'0.000',5=>'0.000'];
        return compact('headers','rows','metadata','formats');
    }
    public static function xlsx(array $report): string
    {
        $m=self::matrix($report);
        return DocumentExport::xlsx($m['headers'],$m['rows'],'BORRADOR DE ACTA',$m['metadata'],$m['formats']);
    }
    public static function pdf(array $report): string
    {
        $m=self::matrix($report);
        $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $body='<p>BORRADOR — No constituye acta emitida ni certificación. No incluye notas documentales Q10.</p><table><thead><tr>';
        foreach ($m['headers'] as $v) $body.='<th>'.$h($v).'</th>';
        $body.='</tr></thead><tbody>';
        foreach ($m['rows'] as $row) {
            $body.='<tr>';
            foreach ($row as $i=>$v) $body.='<td>'.$h($v!==null && isset($m['formats'][$i])?number_format($v,3,'.',''):($v??'')).'</td>';
            $body.='</tr>';
        }
        return DocumentExport::pdf(InstitutionalDocument::render('BORRADOR DE ACTA DE CALIFICACIONES',$body.'</tbody></table>',$m['metadata'],[],true),true);
    }
}
