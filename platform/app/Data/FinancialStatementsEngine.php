<?php
declare(strict_types=1);

/** Financial statements: AR aging, P&L, cash flow, trial balance and budget variance. */
final class FinancialStatementsEngine
{
    /** @param array<int,array{account:string,amount:float,due_days:int}> $receivables */
    public function aging(array $receivables): array
    {
        $buckets = ['current' => 0.0, '1_30' => 0.0, '31_60' => 0.0, '61_90' => 0.0, 'over_90' => 0.0];
        foreach ($receivables as $r) {
            $amount = (float) ($r['amount'] ?? -1); $days = (int) ($r['due_days'] ?? -1);
            if ($amount < 0 || $days < 0) { throw new InvalidArgumentException('应收数据非法'); }
            $key = $days <= 0 ? 'current' : ($days <= 30 ? '1_30' : ($days <= 60 ? '31_60' : ($days <= 90 ? '61_90' : 'over_90')));
            $buckets[$key] += $amount;
        }
        return array_map(static fn(float $v): float => round($v, 2), $buckets) + ['total' => round(array_sum($buckets), 2)];
    }

    public function income(float $revenue, float $cogs, float $opex, float $taxRate = 0.0): array
    {
        if ($revenue < 0 || $cogs < 0 || $opex < 0 || $taxRate < 0 || $taxRate > 1) { throw new InvalidArgumentException('利润表参数非法'); }
        $gross = $revenue - $cogs; $ebt = $gross - $opex; $tax = max(0, $ebt) * $taxRate; $net = $ebt - $tax;
        return ['revenue' => round($revenue, 2), 'gross_profit' => round($gross, 2), 'ebt' => round($ebt, 2), 'tax' => round($tax, 2), 'net_profit' => round($net, 2), 'gross_margin' => $revenue > 0 ? round($gross / $revenue, 4) : 0.0];
    }

    public function cashFlow(float $operating, float $investing, float $financing): array
    {
        $net = $operating + $investing + $financing;
        return ['operating' => round($operating, 2), 'investing' => round($investing, 2), 'financing' => round($financing, 2), 'net' => round($net, 2)];
    }

    /** @param array<int,array{account:string,debit:float,credit:float}> $entries */
    public function trialBalance(array $entries): array
    {
        $debit = 0.0; $credit = 0.0;
        foreach ($entries as $e) {
            $d = (float) ($e['debit'] ?? 0); $c = (float) ($e['credit'] ?? 0);
            if ($d < 0 || $c < 0) { throw new InvalidArgumentException('借贷金额非法'); }
            $debit += $d; $credit += $c;
        }
        $debit = round($debit, 2); $credit = round($credit, 2);
        return ['debit' => $debit, 'credit' => $credit, 'balanced' => abs($debit - $credit) < 0.005];
    }

    public function budgetVariance(float $actual, float $budget): array
    {
        if ($actual < 0 || $budget <= 0) { throw new InvalidArgumentException('预算数据非法'); }
        $variance = $actual - $budget;
        return ['actual' => round($actual, 2), 'budget' => round($budget, 2), 'variance' => round($variance, 2), 'variance_pct' => round($variance / $budget, 4), 'over_budget' => $variance > 0];
    }
}
