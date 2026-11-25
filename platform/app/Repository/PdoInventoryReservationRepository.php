<?php
declare(strict_types=1);

/** Atomic stock reservation with lock-aware balance update, release and consume. */
final class PdoInventoryReservationRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function reserve(int $materialId, int $warehouseId, int $lotId, float $qty, string $refType, string $refId, int $lineNo = 1, ?int $ttlHours = 24): int
    {
        if ($materialId < 1 || $warehouseId < 1 || $qty <= 0 || $refType === '' || $refId === '') { throw new InvalidArgumentException('预占参数非法'); }
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $stmt = $this->pdo->prepare("SELECT on_hand,reserved FROM stock_balance WHERE material_id=? AND warehouse_id=? AND lot_id=?{$lock}");
            $stmt->execute([$materialId, $warehouseId, $lotId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) { throw new RuntimeException('库存记录不存在'); }
            $available = (float) $row['on_hand'] - (float) $row['reserved'];
            if ($qty > $available) { throw new RuntimeException('可用库存不足'); }
            $stmt = $this->pdo->prepare('UPDATE stock_balance SET reserved=reserved+? WHERE material_id=? AND warehouse_id=? AND lot_id=?');
            $stmt->execute([$qty, $materialId, $warehouseId, $lotId]);
            $expires = $ttlHours !== null ? date('Y-m-d H:i:s', time() + max(1, $ttlHours) * 3600) : null;
            $stmt = $this->pdo->prepare("INSERT INTO stock_reservation (material_id,warehouse_id,lot_id,qty,ref_type,ref_id,line_no,status,expires_at) VALUES (?,?,?,?,?,?,?,'active',?)");
            $stmt->execute([$materialId, $warehouseId, $lotId, $qty, $refType, $refId, $lineNo, $expires]);
            $id = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function release(int $reservationId): void
    {
        $this->transition($reservationId, 'released', false);
    }

    public function consume(int $reservationId): void
    {
        $this->transition($reservationId, 'consumed', true);
    }

    private function transition(int $reservationId, string $to, bool $consumeStock): void
    {
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $stmt = $this->pdo->prepare('SELECT * FROM stock_reservation WHERE id=? AND status=\'active\'' . $lock);
            $stmt->execute([$reservationId]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($r)) { throw new RuntimeException('预占不存在或已释放'); }
            $stmt = $this->pdo->prepare('UPDATE stock_balance SET reserved=reserved-? WHERE material_id=? AND warehouse_id=? AND lot_id=?');
            $stmt->execute([(float) $r['qty'], (int) $r['material_id'], (int) $r['warehouse_id'], (int) $r['lot_id']]);
            if ($consumeStock) {
                $stmt = $this->pdo->prepare('UPDATE stock_balance SET on_hand=on_hand-? WHERE material_id=? AND warehouse_id=? AND lot_id=?');
                $stmt->execute([(float) $r['qty'], (int) $r['material_id'], (int) $r['warehouse_id'], (int) $r['lot_id']]);
            }
            $stmt = $this->pdo->prepare('UPDATE stock_reservation SET status=? WHERE id=?');
            $stmt->execute([$to, $reservationId]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }
}
