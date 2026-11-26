<?php
declare(strict_types=1);

/**
 * 库存预占守卫：预占键、可用量、过期与续期规则。
 * 只做计算与判定；落库（stock_reservation）由仓储执行。
 */
final class InventoryReservationGuard
{
    public const DEFAULT_TTL_MINUTES = 30;
    public const MAX_TTL_MINUTES = 24 * 60;

    /** 预占键：material + warehouse + lot（批次可空） */
    public static function key(int $materialId, int $warehouseId, ?int $lotId = null): string
    {
        if ($materialId < 1 || $warehouseId < 1) {
            throw new InvalidArgumentException('material_id/warehouse_id 必须为正整数');
        }
        if ($lotId !== null && $lotId < 0) {
            throw new InvalidArgumentException('lot_id 不能为负');
        }
        return 'r:' . $materialId . ':' . $warehouseId . ':' . ($lotId ?? 0);
    }

    /** 可用量 = 在手 - 已预占（不允许负数） */
    public static function available(float $onHand, float $reserved): float
    {
        if ($onHand < 0 || $reserved < 0) {
            throw new InvalidArgumentException('在手/预占数量不能为负');
        }
        return max(0.0, round($onHand - $reserved, 4));
    }

    /** 能否预占：数量 > 0 且不超过可用 */
    public static function canReserve(float $available, float $qty): array
    {
        if ($qty <= 0) {
            throw new InvalidArgumentException('预占数量必须 > 0');
        }
        $ok = $qty <= $available;
        return ['allowed' => $ok, 'reason' => $ok ? 'ok' : 'insufficient_available', 'shortage' => $ok ? 0.0 : round($qty - $available, 4)];
    }

    public static function expiresAt(int $ttlMinutes = self::DEFAULT_TTL_MINUTES, ?int $now = null): string
    {
        if ($ttlMinutes < 1 || $ttlMinutes > self::MAX_TTL_MINUTES) {
            throw new InvalidArgumentException('预占有效期必须在 1–1440 分钟');
        }
        $now = $now ?? time();
        return date('Y-m-d H:i:s', $now + $ttlMinutes * 60);
    }

    public static function isExpired(string $expiresAt, ?int $now = null): bool
    {
        $ts = strtotime($expiresAt);
        if ($ts === false) {
            throw new InvalidArgumentException('过期时间格式非法：' . $expiresAt);
        }
        return $ts <= ($now ?? time());
    }

    /** 续期：原过期时间基础上延长，但以 max(原过期, now) 为基准 */
    public static function extend(string $expiresAt, int $minutes, ?int $now = null): string
    {
        if ($minutes < 1) {
            throw new InvalidArgumentException('续期分钟必须 ≥ 1');
        }
        $base = max(strtotime($expiresAt) ?: time(), $now ?? time());
        return date('Y-m-d H:i:s', $base + $minutes * 60);
    }

    public static function rules(): array
    {
        return [
            '预占键 = material + warehouse + lot，唯一约束防重复占用',
            '可用量不足直接拒绝，不生成负库存',
            '默认 30 分钟过期，最长 1440 分钟；过期释放由定时任务处理',
            '释放/取消只改状态，不删除预占记录（审计可查）',
        ];
    }
}
