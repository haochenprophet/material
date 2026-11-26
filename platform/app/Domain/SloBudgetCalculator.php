<?php
declare(strict_types=1);

/**
 * SLO 错误预算计算：把可用性目标换算成"还剩多少分钟可失败"与 burn rate。
 * 用于容量水位页、告警策略与发布门禁；不依赖监控系统，只做确定性计算。
 */
final class SloBudgetCalculator
{
    /**
     * @param float $target 目标可用性（0–1，如 0.999 表示 99.9%）
     * @param int $windowDays 预算窗口天数（如 30）
     * @param float $observed 当前观测失败率（0–1）
     */
    public static function assess(float $target, int $windowDays = 30, float $observed = 0.0): array
    {
        if ($target <= 0 || $target >= 1) {
            throw new InvalidArgumentException('SLO 目标必须在 (0,1) 之间');
        }
        if ($windowDays < 1) {
            throw new InvalidArgumentException('窗口天数必须 ≥ 1');
        }
        if ($observed < 0 || $observed > 1) {
            throw new InvalidArgumentException('观测失败率必须在 [0,1]');
        }
        $totalMinutes = $windowDays * 24 * 60;
        $allowedFraction = 1 - $target;
        $allowedMinutes = $totalMinutes * $allowedFraction;
        $consumedMinutes = $totalMinutes * $observed;
        $remaining = max(0.0, $allowedMinutes - $consumedMinutes);
        $burnRate = $allowedMinutes > 0 ? round($consumedMinutes / $allowedMinutes, 3) : 0.0;
        $status = $burnRate >= 1.0 ? 'exhausted' : ($burnRate >= 0.75 ? 'at_risk' : 'healthy');
        return [
            'target' => $target,
            'window_days' => $windowDays,
            'total_minutes' => $totalMinutes,
            'allowed_minutes' => round($allowedMinutes, 2),
            'consumed_minutes' => round($consumedMinutes, 2),
            'remaining_minutes' => round($remaining, 2),
            'burn_rate' => $burnRate,
            'status' => $status,
            'gate_deny_release' => $burnRate >= 1.0,
        ];
    }

    /** 发布门禁：预算耗尽拒绝发布（返回原因列表，空表示放行） */
    public static function releaseGate(array $assess): array
    {
        $reasons = [];
        if (($assess['status'] ?? '') === 'exhausted') {
            $reasons[] = 'SLO 错误预算已耗尽，冻结发布直到预算恢复';
        }
        if (($assess['burn_rate'] ?? 0) >= 2.0) {
            $reasons[] = 'burn rate ≥ 2，需先排查故障根因';
        }
        return $reasons;
    }

    /** 多服务汇总：整体预算按最差服务展示 */
    public static function fleet(array $services): array
    {
        if ($services === []) {
            throw new InvalidArgumentException('服务列表不能为空');
        }
        $worst = null;
        foreach ($services as $name => $assess) {
            if ($worst === null || $assess['burn_rate'] > $worst['burn_rate']) {
                $worst = ['service' => (string) $name] + $assess;
            }
        }
        return [
            'services' => count($services),
            'worst' => $worst,
            'release_blocked' => $worst !== null && $worst['status'] === 'exhausted',
        ];
    }

    public static function rules(): array
    {
        return [
            'SLO 目标 ≥ 99.9%，窗口 30 天；预算按分钟计',
            'burn rate ≥ 1.0 视为预算耗尽，冻结发布',
            'burn rate ≥ 2.0 升级为故障响应',
            '多服务看最差服务，不取平均',
        ];
    }
}
