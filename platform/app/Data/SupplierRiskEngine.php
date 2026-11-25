<?php
declare(strict_types=1);

/** Supplier risk scoring: weighted dimensions, concentration HHI and mitigation actions. */
final class SupplierRiskEngine
{
    /** @param array<string,float> $weights @param array<string,float> $scores 0-100, higher is better */
    public function score(array $scores, array $weights = []): array
    {
        $weights = $weights + ['quality' => 0.3, 'delivery' => 0.25, 'price' => 0.15, 'compliance' => 0.15, 'financial' => 0.15];
        $sum = array_sum($weights);
        if ($sum <= 0) { throw new InvalidArgumentException('权重非法'); }
        $total = 0.0;
        foreach ($weights as $k => $w) {
            $v = (float) ($scores[$k] ?? 0);
            if ($v < 0 || $v > 100 || $w < 0) { throw new InvalidArgumentException('评分或权重越界'); }
            $total += $v * $w;
        }
        $total = $total / $sum;
        $level = $total >= 80 ? 'low' : ($total >= 65 ? 'medium' : ($total >= 45 ? 'high' : 'critical'));
        return ['score' => round($total, 2), 'level' => $level, 'dimensions' => $scores];
    }

    /** @param array<int,float> $shares 供应商采购占比 0-1 */
    public function concentration(array $shares): array
    {
        $sum = array_sum($shares);
        if ($shares === [] || $sum <= 0) { throw new InvalidArgumentException('占比非法'); }
        $hhi = 0.0;
        foreach ($shares as $s) { if ($s < 0) { throw new InvalidArgumentException('占比非法'); } $hhi += ($s / $sum) ** 2; }
        $hhi = round($hhi, 4);
        return ['hhi' => $hhi, 'level' => $hhi >= 0.5 ? 'critical' : ($hhi >= 0.25 ? 'high' : 'low'), 'suppliers' => count($shares)];
    }

    /** @return array<int,string> */
    public function actions(string $level): array
    {
        return match ($level) {
            'critical' => ['立即启动替代供应商验证', '冻结新增订单', '质量/合规现场审核', '准备安全库存'],
            'high' => ['开发第二供应源', '提高来料检验比例', '缩短付款账期复核'],
            'medium' => ['季度绩效复盘', '跟踪交付准时率'],
            default => ['年度复审'],
        };
    }
}
