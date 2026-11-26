<?php
declare(strict_types=1);

/**
 * 库存预警推送：InventoryAlertBatch 计划 → 通知队列（critical/warn 路由）。
 */
final class InventoryAlertNotifier
{
    public function __construct(private readonly NotificationQueue $queue, private readonly string $opsRecipient = 'ops')
    {
    }

    /**
     * @param array{items:array<int,array<string,mixed>>} $plan
     * @param array<string,array{safety_stock:float,reorder_point:float}> $overrides
     * @return array{queued:int,deduped:int,skipped:int}
     */
    public function push(array $plan): array
    {
        $out = ['queued' => 0, 'deduped' => 0, 'skipped' => 0];
        foreach ((array) ($plan['items'] ?? []) as $item) {
            $level = (string) ($item['level'] ?? '');
            if (!in_array($level, ['critical', 'warn'], true)) {
                $out['skipped']++;
                continue;
            }
            $routing = InventoryAlertPolicy::pushRouting($level);
            foreach ($routing['channels'] as $channel) {
                $vars = [
                    'level' => strtoupper($level),
                    'message' => '物料 ' . (int) ($item['material_id'] ?? 0) . ' 可用 ' . $item['available'] . '，建议补货 ' . $item['suggest_qty'],
                    'at' => date('c'),
                ];
                $recipient = $channel === 'email' ? 'ops@local.invalid' : $this->opsRecipient;
                $r = $this->queue->enqueue('scale_alert', $channel, $recipient, $vars, ['kind' => 'inventory_alert', 'level' => $level], 'inv-alert:' . (int) ($item['material_id'] ?? 0) . ':' . $level);
                if ($r['ok'] !== true) {
                    $out['skipped']++;
                } elseif ($r['deduped']) {
                    $out['deduped']++;
                } else {
                    $out['queued']++;
                }
            }
        }
        return $out;
    }

    public static function rules(): array
    {
        return [
            'critical 走站内+邮件，warn 只走站内',
            '按 material_id+level 幂等，重复批次不重复打扰',
            '只入 outbox，不直接发外部消息',
            '库存预警不修改库存，仅建议补货',
        ];
    }
}
