<?php
declare(strict_types=1);

/** Smart material selection: mandatory filters, weighted scoring, substitutes and rationale. */
final class SmartSelectionEngine
{
    /** @param array<string,mixed> $requirements @param array<int,array<string,mixed>> $candidates */
    public function select(array $requirements, array $candidates, array $weights = [], int $limit = 5): array
    {
        $mandatory = (array) ($requirements['mandatory'] ?? []);
        $weights = $weights + ['price' => 0.35, 'stock' => 0.25, 'lead_time' => 0.2, 'rating' => 0.2];
        $out = [];
        foreach ($candidates as $c) {
            if (!isset($c['part_no'])) { throw new InvalidArgumentException('候选缺少 part_no'); }
            foreach ($mandatory as $key => $value) {
                if (in_array((string) ($c[$key] ?? ''), (array) $value, true) === false) { continue 2; }
            }
            $price = (float) ($c['price'] ?? 0);
            $stock = (int) ($c['stock'] ?? 0);
            $lead = (int) ($c['lead_time_days'] ?? 30);
            $rating = (float) ($c['rating'] ?? 0);
            if ($price < 0 || $stock < 0 || $lead < 0 || $rating < 0 || $rating > 5) { throw new InvalidArgumentException('候选参数非法'); }
            $priceScore = 1 / (1 + $price / 100);
            $stockScore = min(1, $stock / 1000);
            $leadScore = 1 / (1 + $lead / 7);
            $ratingScore = $rating / 5;
            $total = $priceScore * $weights['price'] + $stockScore * $weights['stock'] + $leadScore * $weights['lead_time'] + $ratingScore * $weights['rating'];
            $out[] = ['part_no' => (string) $c['part_no'], 'score' => round($total * 100, 2), 'reasons' => ['price' => round($priceScore, 3), 'stock' => round($stockScore, 3), 'lead_time' => round($leadScore, 3), 'rating' => round($ratingScore, 3)]];
        }
        usort($out, static fn(array $a, array $b): int => $b['score'] <=> $a['score'] ?: strcmp($a['part_no'], $b['part_no']));
        return array_slice($out, 0, max(1, min(20, $limit)));
    }

    /** @param array<int,array<string,mixed>> $candidates @return array<int,array<string,mixed>> */
    public function substitutes(string $partNo, array $candidates): array
    {
        $target = null;
        foreach ($candidates as $c) { if ((string) ($c['part_no'] ?? '') === $partNo) { $target = $c; break; } }
        if ($target === null) { throw new InvalidArgumentException('目标物料不存在'); }
        $out = [];
        foreach ($candidates as $c) {
            if ((string) ($c['part_no'] ?? '') === $partNo) { continue; }
            $samePackage = ($c['package'] ?? '') === ($target['package'] ?? '') ? 1 : 0;
            $sameCategory = ($c['category'] ?? '') === ($target['category'] ?? '') ? 1 : 0;
            if ($samePackage + $sameCategory === 0) { continue; }
            $out[] = ['part_no' => (string) $c['part_no'], 'match' => $samePackage + $sameCategory];
        }
        usort($out, static fn(array $a, array $b): int => $b['match'] <=> $a['match']);
        return $out;
    }
}
