<?php
declare(strict_types=1);

/**
 * 平台盈利模型：只计算，不伪造经营数据。
 * 所有费率/服务费是规划假设；实际数据来自 sales_order / commission_rule。
 */
final class PlatformProfitability
{
    /** @return array<int,array{key:string,name:string,value:string,pricing:string,priority:string}> */
    public static function revenueEngines(): array
    {
        return [
            ['key' => 'commission', 'name' => '交易技术服务费', 'value' => '买家找到合格供给，卖家获得真实需求', 'pricing' => 'GMV 1.5%–2.5%，单笔封顶', 'priority' => 'P0'],
            ['key' => 'quality', 'name' => '质检/验货', 'value' => '降低来料风险与质量纠纷', 'pricing' => '80–100 元/批（规划）', 'priority' => 'P0'],
            ['key' => 'fulfilment', 'name' => '仓储/履约', 'value' => '降低交付不确定性', 'pricing' => '仓储 1.5 元/件/日；履约 5–15 元/单', 'priority' => 'P1'],
            ['key' => 'data', 'name' => '规格书/数据/API', 'value' => '选型、比价、替代料与合规', 'pricing' => 'SaaS 1,980–9,800 元/年；API 包', 'priority' => 'P1'],
            ['key' => 'finance', 'name' => '账期/结算/金融', 'value' => '缓解买卖双方现金流', 'pricing' => '0.5%–1.5% 服务分润', 'priority' => 'P2'],
        ];
    }

    /**
     * 单笔贡献毛利模型；参数为规划假设。
     * @return array<string,float|string>
     */
    public static function unitEconomics(
        float $gmv,
        float $takeRate = 0.02,
        float $qualityRevenue = 80,
        float $qualityCost = 50,
        float $fulfilmentRevenue = 10,
        float $fulfilmentCost = 6,
        float $paymentRate = 0.006,
        float $cac = 0,
        float $opsCost = 0
    ): array {
        if ($gmv <= 0) { throw new InvalidArgumentException('GMV 必须大于 0'); }
        if ($takeRate < 0 || $takeRate > 0.2) { throw new InvalidArgumentException('佣金率必须在 0–20% 之间'); }
        $commission = round($gmv * $takeRate, 2);
        $payment = round($gmv * $paymentRate, 2);
        $qualityMargin = round($qualityRevenue - $qualityCost, 2);
        $fulfilmentMargin = round($fulfilmentRevenue - $fulfilmentCost, 2);
        $contribution = round($commission + $qualityMargin + $fulfilmentMargin - $payment - $cac - $opsCost, 2);
        return [
            'gmv' => round($gmv, 2),
            'take_rate' => $takeRate,
            'commission' => $commission,
            'quality_margin' => $qualityMargin,
            'fulfilment_margin' => $fulfilmentMargin,
            'payment_cost' => $payment,
            'contribution' => $contribution,
            'contribution_rate' => round($contribution / $gmv * 100, 2),
        ];
    }

    /** @return array<string,mixed> */
    public static function snapshot(PDO $pdo): array
    {
        $out = [
            'orders' => 0,
            'gmv' => 0.0,
            'paid_amount' => 0.0,
            'refund_amount' => 0.0,
            'active_rules' => 0,
            'avg_rate' => 0.0,
            'estimated_commission' => 0.0,
            'source' => 'default',
            'notice' => '尚未接入真实成交数据，以下为基线。',
        ];
        try {
            $stmt = $pdo->query("SELECT COUNT(*) AS c, COALESCE(SUM(total),0) AS gmv, COALESCE(SUM(paid_amount),0) AS paid, COALESCE(SUM(refund_amount),0) AS refunded FROM sales_order");
            $r = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $out['orders'] = (int) ($r['c'] ?? 0);
            $out['gmv'] = (float) ($r['gmv'] ?? 0);
            $out['paid_amount'] = (float) ($r['paid'] ?? 0);
            $out['refund_amount'] = (float) ($r['refunded'] ?? 0);
        } catch (Throwable) { }
        try {
            $r = $pdo->query("SELECT COUNT(*) AS c, COALESCE(AVG(rate),0) AS rate FROM commission_rule WHERE status='active'")->fetch(PDO::FETCH_ASSOC) ?: [];
            $out['active_rules'] = (int) ($r['c'] ?? 0);
            $out['avg_rate'] = round((float) ($r['rate'] ?? 0), 4);
            $out['estimated_commission'] = round($out['gmv'] * (float) $out['avg_rate'], 2);
        } catch (Throwable) { }
        $out['source'] = $out['orders'] > 0 ? 'orders' : 'baseline';
        $out['notice'] = $out['orders'] > 0
            ? '按当前 sales_order 汇总；服务收入需接入质检/履约/订阅账单后补全。'
            : '当前没有真实订单；页面展示模型假设与 0 基线，不代表收入。';
        return $out;
    }
}
