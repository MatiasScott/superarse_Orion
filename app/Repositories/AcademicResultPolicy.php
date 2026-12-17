<?php
declare(strict_types=1);
namespace App\Repositories;

final class AcademicResultPolicy
{
    // Valores expresados en centésimas para evitar errores en los límites.
    public static function evaluate(int $ordinary, ?int $exam, array $rules): array
    {
        if ($ordinary < 0 || $ordinary > 1000 || ($exam !== null && ($exam < 0 || $exam > 1000))) {
            throw new \InvalidArgumentException('Calificación fuera de rango.');
        }
        $matches = array_values(array_filter($rules, static fn(array $r): bool =>
            $ordinary >= $r['min'] && $ordinary <= $r['max']));
        if (count($matches) !== 1) throw new \DomainException('Política sin rango único aplicable.');
        $rule = $matches[0];
        $required = $rule['exam_min'] ?? null;
        if ($required === null) {
            if (!in_array($rule['result'], ['APROBADO_DIRECTO','REPROBADO_DIRECTO'], true)) throw new \DomainException('Regla inválida.');
            if ($exam !== null) throw new \DomainException('No corresponde supletorio.');
            return ['estado'=>$rule['result'],'ordinaria'=>$ordinary,'supletorio'=>null,'minimo'=>null,'definitiva'=>$ordinary];
        }
        $pass = $rule['exam_pass_final'] ?? null;
        if (!is_int($required) || $required < 0 || $required > 1000 || !is_int($pass) || $pass < 0 || $pass > 1000) throw new \DomainException('Regla de supletorio inválida.');
        return [
            'estado'=>$exam===null?'PENDIENTE_SUPLETORIO':($exam >= $required?'APROBADO_SUPLETORIO':'REPROBADO_SUPLETORIO'),
            'ordinaria'=>$ordinary,'supletorio'=>$exam,'minimo'=>$required,
            'definitiva'=>$exam!==null && $exam >= $required ? $pass : null
        ];
    }
}
