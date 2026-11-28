<?php
declare(strict_types=1);

/** 质检 AQL 字段持久化（只更新已存在的 sc_inspection 记录，不删除）。 */
final class PdoQualityInspectionRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function attachMetrics(int $inspectionId, ?int $sampleSize, ?int $defectQty, ?float $aql, ?string $level, ?string $disposition): bool
    {
        if ($inspectionId < 1) { throw new InvalidArgumentException('检验记录非法'); }
        if ($sampleSize !== null && $sampleSize < 0) { throw new InvalidArgumentException('样本量非法'); }
        if ($defectQty !== null && ($defectQty < 0 || ($sampleSize !== null && $defectQty > $sampleSize))) {
            throw new InvalidArgumentException('不良数不能超过样本量');
        }
        if ($aql !== null && ($aql <= 0 || $aql > 10)) { throw new InvalidArgumentException('AQL 非法'); }
        if ($disposition !== null && !in_array($disposition, ['accept', 'concession', 'reject'], true)) {
            throw new InvalidArgumentException('处置结论非法');
        }
        $stmt = $this->pdo->prepare('UPDATE sc_inspection SET sample_size=?, defect_qty=?, aql=?, inspection_level=?, disposition=? WHERE id=?');
        $stmt->execute([$sampleSize, $defectQty, $aql, $level, $disposition, $inspectionId]);
        if ($stmt->rowCount() > 0) { return true; }
        return $this->inspectionExists($inspectionId);
    }

    public function attachSupplier(int $inspectionId, ?int $supplierId): bool
    {
        if ($inspectionId < 1) { throw new InvalidArgumentException('检验记录非法'); }
        if ($supplierId !== null && $supplierId < 1) { throw new InvalidArgumentException('供应商非法'); }
        $stmt = $this->pdo->prepare('UPDATE sc_inspection SET supplier_id=? WHERE id=?');
        $stmt->execute([$supplierId, $inspectionId]);
        if ($stmt->rowCount() > 0) { return true; }
        return $this->inspectionExists($inspectionId);
    }

    public function attachSpecVerification(int $inspectionId, string $status, string $fileKey, int $revision, ?int $actorId = null): bool
    {
        if ($inspectionId < 1 || $status === '') { throw new InvalidArgumentException('规格书验真参数非法'); }
        $stmt = $this->pdo->prepare('UPDATE sc_inspection SET spec_verified_status=?,spec_file_key=?,spec_revision=?,spec_verified_by=?,spec_verified_at=CURRENT_TIMESTAMP WHERE id=?');
        $stmt->execute([$status, $fileKey !== '' ? $fileKey : null, $revision > 0 ? $revision : null, $actorId, $inspectionId]);
        if ($stmt->rowCount() > 0) { return true; }
        return $this->inspectionExists($inspectionId);
    }

    private function inspectionExists(int $inspectionId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM sc_inspection WHERE id=? LIMIT 1');
        $stmt->execute([$inspectionId]);
        return $stmt->fetchColumn() !== false;
    }
}
