<?php
declare(strict_types=1);

/**
 * 库存与履约服务：可用量/预占/释放计划/补货建议/履约时效组合，只读计算与计划。
 */
final class InventoryFulfilmentService
{
    public function __construct(private readonly InventoryReservationGuard $guard = new InventoryReservationGuard())
    {
    }

    /** 可用量（在手-预占，不为负） */
    public function available(float $onHand, float $reserved): float
    {
        return InventoryReservationGuard::available($onHand, $reserved);
    }

    /** 预占决策 + 过期时间 */
    public function reserve(float $available, float $qty, int $ttlMinutes = InventoryReservationGuard::DEFAULT_TTL_MINUTES): array
    {
        $decision = InventoryReservationGuard::canReserve($available, $qty);
        if ($decision['allowed'] !== true) {
            return $decision + ['expires_at' => null];
        }
        return $decision + ['expires_at' => InventoryReservationGuard::expiresAt($ttlMinutes)];
    }

    /**
     * 释放计划：过期 active 预占 + 回收量。
     * @param array<int,array{id:int,expires_at:string,qty:float,status?:string}> $reservations
     */
    public function releasePlan(array $reservations, ?int $now = null): array
    {
        return ReservationBatchPlanner::plan($reservations, $now);
    }

    /**
     * 补货建议：低库存按安全库存/再订货点分级。
     * @param array<int,array<string,mixed>> $rows
     */
    public function replenishPlan(array $rows): array
    {
        return InventoryAlertBatch::plan($rows);
    }

    /** 履约时效分级：预计交付 vs 承诺 SLA */
    public function deliverySla(int $etaHours, int $slaHours = 48): array
    {
        if ($etaHours < 0 || $slaHours < 1) {
            throw new InvalidArgumentException('时效参数非法');
        }
        $delta = $slaHours - $etaHours;
        $level = $delta >= 24 ? 'ok' : ($delta >= 0 ? 'tight' : 'late');
        return ['eta_hours' => $etaHours, 'sla_hours' => $slaHours, 'delta_hours' => $delta, 'level' => $level, 'breach' => $level === 'late'];
    }

    public static function rules(): array
    {
        return [
            '预占不产生负库存；不足直接拒绝并给出缺口',
            '只释放已过期 active 预占，置 expired 不删除',
            '补货仅建议，不自动下单',
            'SLA 判定：提前 ≥24h ok，0–24h tight，逾期 late',
        ];
    }
}
