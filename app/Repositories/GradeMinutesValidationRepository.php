<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Services\GradeMinutesEligibility;
use PDO;

final class GradeMinutesValidationRepository
{
    public function __construct(private PDO $db) {}

    public function record(int $sectionId, int $userId, string $expectedHash, string $observation): int
    {
        $observation=trim($observation);
        if ($sectionId<=0 || $userId<=0 || !preg_match('/^[a-f0-9]{64}$/D',$expectedHash)
            || $observation==='' || mb_strlen($observation)>1000) {
            throw new \InvalidArgumentException('Datos de revisión inválidos.');
        }
        if ($this->db->inTransaction()) throw new \LogicException('Se requiere una transacción independiente.');
        $this->db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->db->beginTransaction();
        try {
            $report=(new GradeHistoryRepository($this->db))->sectionReport($sectionId,true);
            $assessment=GradeMinutesEligibility::assess($report);
            if (!$assessment['eligible'] || !hash_equals($assessment['hash'],$expectedHash)) {
                throw new \DomainException('Resultados pendientes o evidencia modificada.');
            }
            $evidence=json_encode(['section'=>$report['section'],'assessment'=>$assessment],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
            $stmt=$this->db->prepare('INSERT INTO actas_calificaciones_validaciones (seccion_id,usuario_id,huella,evidencia,observacion) VALUES (?,?,?,?,?)');
            $stmt->execute([$sectionId,$userId,$expectedHash,$evidence,$observation]);
            $id=(int)$this->db->lastInsertId();
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function reviews(int $sectionId): array
    {
        $stmt=$this->db->prepare('SELECT id,seccion_id,usuario_id,huella,observacion,created_at FROM actas_calificaciones_validaciones WHERE seccion_id=? ORDER BY id DESC');
        $stmt->execute([$sectionId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
