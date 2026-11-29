<?php
declare(strict_types=1);

/** 需求报价授标建议：最低价/最快交期/综合最优/风险提示，仅建议，不自动授标。 */
final class DemandAwardAdvisorService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string,mixed> $demand findDemand() 结果
     * @return array{items:array<int,array<string,mixed>>,summary:array<string,mixed>}
     */
    public function recommend(array $demand): array
    {
        $lines = is_array($demand['lines'] ?? null) ? $demand['lines'] : [];
        $quotes = is_array($demand['quotes'] ?? null) ? $demand['quotes'] : [];
        $targetTotal = array_sum(array_map(static fn (array $line): float => (float) ($line['quantity'] ?? 0) * (float) ($line['target_price'] ?? 0), $lines));
        $items = [];
        foreach ($quotes as $quote) {
            $total = (float) ($quote['effective_total'] ?? $quote['total_amount'] ?? 0);
            if ($total <= 0) { continue; }
            $lead = max(0, (int) ($quote['lead_days_max'] ?? 0));
            $supplierId = (int) ($quote['supplier_id'] ?? 0);
            $rating = 0.0;
            if ($supplierId > 0) {
                try {
                    $stmt = $this->pdo->prepare('SELECT rating FROM sc_supplier WHERE id=? LIMIT 1');
                    $stmt->execute([$supplierId]);
                    $rating = (float) ($stmt->fetchColumn() ?: 0);
                } catch (Throwable) { $rating = 0.0; }
            }
            $savingsPct = $targetTotal > 0 ? round((1 - $total / $targetTotal) * 100, 2) : 0.0;
            $priceScore = $targetTotal > 0 ? max(0.0, min(1.0, $targetTotal / $total)) : 0.5;
            $leadScore = $lead <= 0 ? 0.5 : max(0.0, 1.0 - min(1.0, $lead / 30));
            $ratingScore = min(1.0, max(0.0, $rating / 5));
            $validityScore = !empty($quote['valid']) ? 1.0 : 0.0;
            $score = round(($priceScore * 0.50 + $leadScore * 0.20 + $ratingScore * 0.20 + $validityScore * 0.10) * 100, 1);
            $items[] = [
                'quote_no' => (string) ($quote['quote_no'] ?? ''), 'supplier_id' => $supplierId,
                'supplier_name' => (string) ($quote['supplier_name'] ?? $quote['supplier_code'] ?? ''),
                'total' => $total, 'lead_days' => $lead, 'rating' => $rating,
                'savings_pct' => $savingsPct, 'score' => $score,
                'valid' => !empty($quote['valid']), 'labels' => [],
                'score_breakdown' => ['price' => round($priceScore * 100, 1), 'lead' => round($leadScore * 100, 1), 'rating' => round($ratingScore * 100, 1), 'validity' => round($validityScore * 100, 1)],
            ];
        }
        if ($items === []) { return ['items' => [], 'summary' => ['target_total' => round($targetTotal, 2), 'quote_count' => 0]]; }
        $bestPrice = null; $fastest = null; $bestValue = null;
        foreach ($items as $item) {
            if ($item['valid'] && ($bestPrice === null || $item['total'] < $bestPrice['total'])) { $bestPrice = $item; }
            if ($item['valid'] && ($fastest === null || $item['lead_days'] < $fastest['lead_days'])) { $fastest = $item; }
            if ($item['valid'] && ($bestValue === null || $item['score'] > $bestValue['score'])) { $bestValue = $item; }
        }
        foreach ($items as &$item) {
            if ($bestPrice !== null && $item['quote_no'] === $bestPrice['quote_no']) { $item['labels'][] = '最低价'; }
            if ($fastest !== null && $item['quote_no'] === $fastest['quote_no']) { $item['labels'][] = '最快交期'; }
            if ($bestValue !== null && $item['quote_no'] === $bestValue['quote_no']) { $item['labels'][] = '综合最优'; }
            if (!$item['valid']) { $item['labels'][] = '报价无效/需复核'; }
            elseif ($item['rating'] > 0 && $item['rating'] < 3.5) { $item['labels'][] = '评分偏低'; }
        }
        unset($item);
        usort($items, static fn (array $a, array $b): int => ($b['score'] <=> $a['score']) ?: ((int) $a['total'] <=> (int) $b['total']));
        return [
            'items' => $items,
            'summary' => [
                'target_total' => round($targetTotal, 2), 'quote_count' => count($items),
                'best_price_quote' => $bestPrice['quote_no'] ?? '', 'best_price_total' => $bestPrice['total'] ?? 0,
                'fastest_quote' => $fastest['quote_no'] ?? '', 'fastest_lead_days' => $fastest['lead_days'] ?? 0,
                'best_value_quote' => $bestValue['quote_no'] ?? '', 'best_value_score' => $bestValue['score'] ?? 0,
            ],
        ];
    }
}
