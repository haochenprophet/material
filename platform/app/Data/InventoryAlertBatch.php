<?php
declare(strict_types=1);

/**
 * 库存预警批次：按安全库存/再订货点计算低库存清单与补货建议（只读计划）。
 */
final class InventoryAlertBatch
{
    /**
     * @param array<int,array{material_id:int,warehouse_id:int,on_hand:float,reserved:float,safety_stock:float,reorder_point:float}> $rows
     * @return array{items:array<int,array<string,mixed>>,stats:array<string,int>,batch:int}
     */
    public static function plan(array $rows, int $batch = 500): array
    {
        $batch = max(1, min(5000, $batch));
        $items = [];
        $stats = ['critical' => 0, 'warn' => 0, 'ok' => 0];
        foreach ($rows as $r) {
            $available = InventoryReservationGuard::available((float) ($r['on_hand'] ?? 0), (float) ($r['reserved'] ?? 0));
            $safety = (float) ($r['safety_stock'] ?? 0);
            $reorder = (float) ($r['reorder_point'] ?? 0);
            if ($available <= $safety && $safety > 0) {
                $level = 'critical';
            } elseif ($reorder > 0 && $available <= $reorder) {
                $level = 'warn';
            } else {
                $level = 'ok';
            }
            $stats[$level]++;
            if ($level === 'ok') {
                continue;
            }
            $target = max($reorder, $safety);
            $items[] = [
                'material_id' => (int) ($r['material_id'] ?? 0),
                'warehouse_id' => (int) ($r['warehouse_id'] ?? 0),
                'available' => $available,
                'safety_stock' => $safety,
                'reorder_point' => $reorder,
                'suggest_qty' => max(0.0, round($target * 2 - $available, 4)),
                'level' => $level,
            ];
        }
        usort($items, static fn (array $a, array $b): int => strcmp($a['level'], $b['level']) ?: $a['material_id'] <=> $b['material_id']);
        return ['items' => $items, 'stats' => $stats, 'batch' => (int) ceil(max(1, count($items)) / $batch)];
    }

    public static function rules(): array
    {
        return [
            '可用量 = 在手 - 预占，≤安全库存判 critical，≤再订货点判 warn',
            '建议补货量按目标 2 倍再订货点估算，仅建议不自动下单',
            '按 level/material_id 排序，分批推送',
            '只读计算，不修改库存与预占',
        ];
    }
}
