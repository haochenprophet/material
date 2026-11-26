<?php
declare(strict_types=1);

/**
 * 库存预警策略：阈值配置（按类目/仓库覆盖）+ 推送映射（level→通知渠道）。
 */
final class InventoryAlertPolicy
{
    /** @var array<string,array{safety_stock:float,reorder_point:float}> */
    private array $overrides;

    /** @param array<string,array{safety_stock:float,reorder_point:float}> $overrides 类目/仓库覆盖值 */
    public function __construct(array $overrides = [])
    {
        foreach ($overrides as $k => $v) {
            if (!isset($v['safety_stock'], $v['reorder_point'])) {
                throw new InvalidArgumentException('覆盖配置缺少参数：' . $k);
            }
            if ($v['safety_stock'] < 0 || $v['reorder_point'] < $v['safety_stock']) {
                throw new InvalidArgumentException('覆盖配置不合法：' . $k);
            }
            $this->overrides[$k] = ['safety_stock' => (float) $v['safety_stock'], 'reorder_point' => (float) $v['reorder_point']];
        }
    }

    /** @return array{safety_stock:float,reorder_point:float} */
    public function thresholds(string $key = 'default'): array
    {
        return $this->overrides[$key] ?? ['safety_stock' => 10.0, 'reorder_point' => 20.0];
    }

    /** 预警级别 → 通知渠道与接收人 */
    public static function pushRouting(string $level): array
    {
        return match ($level) {
            'critical' => ['channels' => ['inapp', 'email'], 'recipient' => 'ops'],
            'warn' => ['channels' => ['inapp'], 'recipient' => 'ops'],
            default => ['channels' => [], 'recipient' => ''],
        };
    }

    /** 应用到库存行，补齐阈值后交给 InventoryAlertBatch */
    public function apply(array $rows, string $key = 'default'): array
    {
        $t = $this->thresholds($key);
        foreach ($rows as $i => $r) {
            $rows[$i]['safety_stock'] = (float) ($r['safety_stock'] ?? $t['safety_stock']);
            $rows[$i]['reorder_point'] = (float) ($r['reorder_point'] ?? $t['reorder_point']);
        }
        return $rows;
    }

    public static function rules(): array
    {
        return [
            '默认安全库存 10、再订货点 20，可按类目/仓库覆盖',
            'critical 走站内+邮件，warn 只走站内',
            '阈值只在预警任务内生效，不改库存表',
            '预警只建议补货，不自动下单',
        ];
    }
}
