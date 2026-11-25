<?php
declare(strict_types=1);

/** Project portfolio: stage gates, earned value, risk and profitability. */
final class ProjectPortfolioEngine
{
    /** @param array<int,string> $required @param array<int,string> $completed */
    public function stageGate(string $stage, array $required, array $completed): array
    {
        if ($stage === '' || $required === []) { throw new InvalidArgumentException('阶段门参数非法'); }
        $missing = array_values(array_diff($required, $completed));
        return ['stage' => $stage, 'passed' => $missing === [], 'missing' => $missing];
    }

    public function earnedValue(float $pv, float $ev, float $ac): array
    {
        if ($pv <= 0 || $ev < 0 || $ac < 0) { throw new InvalidArgumentException('挣值参数非法'); }
        $spi = round($ev / $pv, 4); $cpi = $ac > 0 ? round($ev / $ac, 4) : 0.0;
        return ['pv' => round($pv, 2), 'ev' => round($ev, 2), 'ac' => round($ac, 2), 'spi' => $spi, 'cpi' => $cpi, 'health' => $spi >= 1 && $cpi >= 1 ? 'green' : (($spi >= 0.9 && $cpi >= 0.9) ? 'amber' : 'red')];
    }

    /** @param array<int,array{probability:float,impact:float}> $risks */
    public function riskScore(array $risks): array
    {
        $score = 0.0; $critical = 0;
        foreach ($risks as $r) {
            $p = (float) ($r['probability'] ?? -1); $i = (float) ($r['impact'] ?? -1);
            if ($p < 0 || $p > 1 || $i < 0 || $i > 1) { throw new InvalidArgumentException('风险参数非法'); }
            $score += $p * $i;
            if ($p * $i >= 0.5) { $critical++; }
        }
        $level = $score >= 2 ? 'critical' : ($score >= 1 ? 'high' : ($score >= 0.5 ? 'medium' : 'low'));
        return ['score' => round($score, 3), 'critical' => $critical, 'level' => $level];
    }

    public function profitability(float $revenue, float $cost, float $investment): array
    {
        if ($revenue < 0 || $cost < 0 || $investment < 0) { throw new InvalidArgumentException('项目财务参数非法'); }
        $profit = $revenue - $cost;
        $roi = $investment > 0 ? round($profit / $investment, 4) : 0.0;
        return ['profit' => round($profit, 2), 'margin' => $revenue > 0 ? round($profit / $revenue, 4) : 0.0, 'roi' => $roi, 'payback_ok' => $roi > 0];
    }

    public function changeImpact(string $scope, float $scheduleDays, float $costDelta): array
    {
        if (!in_array($scope, ['minor', 'major', 'critical'], true) || $scheduleDays < 0) { throw new InvalidArgumentException('变更参数非法'); }
        $approved = $scope === 'minor' && $scheduleDays <= 5 && abs($costDelta) <= 10000;
        return ['scope' => $scope, 'schedule_days' => $scheduleDays, 'cost_delta' => round($costDelta, 2), 'auto_approved' => $approved, 'requires_board' => !$approved];
    }
}
