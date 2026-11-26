<?php
declare(strict_types=1);

/**
 * 预警—SLO 联动：把容量/库存预警与 SLO 预算组合成发布信号，供 release-gate/看板使用。
 */
final class AlertGateLink
{
    /**
     * @param array<int,array{level:string,message:string}> $alerts CapacityAlertRules 输出
     * @param array<string,array{status:string}> $sloServices
     * @return array{signals:array<string,mixed>,notify:array{level:string,channels:array<int,string>},block:bool}
     */
    public static function link(array $alerts, array $sloServices = []): array
    {
        $critical = 0;
        $warn = 0;
        foreach ($alerts as $a) {
            if ((string) ($a['level'] ?? '') === 'critical') {
                $critical++;
            } elseif ((string) ($a['level'] ?? '') === 'warn') {
                $warn++;
            }
        }
        $sloExhausted = 0;
        foreach ($sloServices as $s) {
            if ((string) ($s['status'] ?? '') === 'exhausted') {
                $sloExhausted++;
            }
        }
        $block = $critical > 0 || $sloExhausted > 0;
        $level = $block ? 'critical' : ($warn > 0 ? 'warn' : 'none');
        return [
            'signals' => ['critical_alerts' => $critical, 'warn_alerts' => $warn, 'slo_exhausted' => $sloExhausted],
            'notify' => ['level' => $level, 'channels' => $level === 'critical' ? ['inapp', 'email'] : ($level === 'warn' ? ['inapp'] : [])],
            'block' => $block,
        ];
    }

    public static function rules(): array
    {
        return [
            '容量 critical 或任一 SLO 耗尽 → 阻断发布',
            'warn 只通知不阻断',
            '通知路由与 InventoryAlertPolicy::pushRouting 保持一致',
            '只读信号，不触发发送与发布',
        ];
    }
}
