<?php
declare(strict_types=1);

/** 匹配权重 A/B 实验：按用户稳定分组，记录分配，便于后续对比承接/报价/授标率。 */
final class DemandMatchingExperimentService
{
    private const PROFILES = [
        'A' => ['coverage' => 0.35, 'stock' => 0.15, 'price' => 0.15, 'rating' => 0.10, 'lead' => 0.10, 'feedback' => 0.15],
        'B' => ['coverage' => 0.30, 'stock' => 0.20, 'price' => 0.10, 'rating' => 0.15, 'lead' => 0.10, 'feedback' => 0.15],
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{variant:string,weights:array<string,float>} */
    public function weightsFor(int $viewerId, ?string $category = null): array
    {
        $variant = $this->activeVariant($category);
        return ['variant' => $variant, 'weights' => self::PROFILES[$variant]];
    }

    public function activeVariant(?string $category = null): string
    {
        $keys = [];
        if ($category !== null && $category !== '') { $keys[] = 'active_variant:' . $category; }
        $keys[] = 'active_variant';
        foreach ($keys as $key) {
            try {
                $stmt = $this->pdo->prepare('SELECT config_value FROM sc_demand_match_config WHERE config_key=? LIMIT 1');
                $stmt->execute([$key]);
                $value = strtoupper((string) ($stmt->fetchColumn() ?: ''));
                if (isset(self::PROFILES[$value])) { return $value; }
            } catch (Throwable) {}
        }
        return 'A';
    }

    public function assign(string $rfqNo, int $viewerId, string $variant, array $weights): void
    {
        try {
            $this->pdo->prepare('INSERT INTO sc_demand_match_assignment (rfq_no,viewer_id,variant,weights_json,created_at) VALUES (?,?,?,?,?)')
                ->execute([$rfqNo, max(0, $viewerId), $variant, json_encode($weights, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s')]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') { throw $e; }
        }
    }

    /** @return array<string,mixed> */
    public function stats(?string $category = null): array
    {
        $out = ['assignments' => 0, 'by_variant' => [], 'variants' => []];
        try {
            $out['assignments'] = (int) $this->pdo->query('SELECT COUNT(*) FROM sc_demand_match_assignment')->fetchColumn();
            foreach ($this->pdo->query('SELECT variant,COUNT(*) AS n FROM sc_demand_match_assignment GROUP BY variant')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out['by_variant'][(string) $row['variant']] = (int) $row['n'];
            }
            $stats = ['A' => ['exposure' => 0, 'click' => 0, 'claim' => 0, 'quote' => 0, 'award' => 0], 'B' => ['exposure' => 0, 'click' => 0, 'claim' => 0, 'quote' => 0, 'award' => 0]];
            if ($category !== null && $category !== '') {
                $stmt = $this->pdo->prepare('SELECT a.variant,e.event_type,COUNT(*) AS n FROM sc_demand_recommendation_event e JOIN sc_demand_match_assignment a ON a.rfq_no=e.rfq_no JOIN sc_demand_profile p ON p.rfq_no=e.rfq_no WHERE p.category_key=? GROUP BY a.variant,e.event_type');
                $stmt->execute([$category]);
            } else {
                $stmt = $this->pdo->query('SELECT a.variant,e.event_type,COUNT(*) AS n FROM sc_demand_recommendation_event e JOIN sc_demand_match_assignment a ON a.rfq_no=e.rfq_no GROUP BY a.variant,e.event_type');
            }
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $variant = (string) $row['variant'];
                $type = (string) $row['event_type'];
                if (isset($stats[$variant][$type])) { $stats[$variant][$type] = (int) $row['n']; }
            }
            foreach ($stats as $variant => $values) {
                $base = max(1, $values['exposure']);
                $out['variants'][$variant] = $values + [
                    'claim_rate' => round($values['claim'] / $base * 100, 2),
                    'quote_rate' => round($values['quote'] / $base * 100, 2),
                    'award_rate' => round($values['award'] / $base * 100, 2),
                ];
            }
        } catch (Throwable) {}
        return $out;
    }

    /** 两比例 z 检验，返回 |z|。 */
    private function zScore(int $successA, int $nA, int $successB, int $nB): float
    {
        if ($nA < 1 || $nB < 1) { return 0.0; }
        $p = ($successA + $successB) / ($nA + $nB);
        $se = sqrt($p * (1 - $p) * (1 / $nA + 1 / $nB));
        return $se > 0 ? abs(($successB / $nB - $successA / $nA) / $se) : 0.0;
    }

    /** 样本达标且统计显著后切换 variant。 @return array<string,mixed> */
    public function autoTune(int $minExposure = 20, float $minLiftPct = 20.0, ?string $category = null): array
    {
        $stats = $this->stats($category);
        $variants = $stats['variants'] ?? [];
        $a = $variants['A'] ?? []; $b = $variants['B'] ?? [];
        if ((int) ($a['exposure'] ?? 0) < $minExposure || (int) ($b['exposure'] ?? 0) < $minExposure) {
            return ['changed' => false, 'reason' => '样本不足', 'stats' => $stats, 'active' => $this->activeVariant($category)];
        }
        $primary = ((int) ($a['award'] ?? 0) + (int) ($b['award'] ?? 0)) > 0
            ? ['award', (int) ($a['award'] ?? 0), (int) ($a['exposure'] ?? 0), (int) ($b['award'] ?? 0), (int) ($b['exposure'] ?? 0)]
            : ['quote', (int) ($a['quote'] ?? 0), (int) ($a['exposure'] ?? 0), (int) ($b['quote'] ?? 0), (int) ($b['exposure'] ?? 0)];
        $z = $this->zScore($primary[1], $primary[2], $primary[3], $primary[4]);
        $scoreA = (float) ($a['award_rate'] ?? 0) * 2 + (float) ($a['quote_rate'] ?? 0) + (float) ($a['claim_rate'] ?? 0) * 0.5;
        $scoreB = (float) ($b['award_rate'] ?? 0) * 2 + (float) ($b['quote_rate'] ?? 0) + (float) ($b['claim_rate'] ?? 0) * 0.5;
        $best = $scoreB > $scoreA ? 'B' : 'A';
        $current = $this->activeVariant($category);
        if ($z < 1.96) {
            return ['changed' => false, 'reason' => '统计不显著', 'z' => round($z, 3), 'stats' => $stats, 'active' => $current, 'best' => $best, 'primary' => $primary[0]];
        }
        $lift = min($scoreA, $scoreB) > 0 ? abs($scoreA - $scoreB) / min($scoreA, $scoreB) * 100 : 100.0;
        $previous = $current;
        if ($lift < $minLiftPct || $best === $previous) {
            return ['changed' => false, 'reason' => '未达到切换阈值', 'z' => round($z, 3), 'stats' => $stats, 'active' => $previous, 'best' => $best, 'lift' => round($lift, 2)];
        }
        $configKey = $category !== null && $category !== '' ? 'active_variant:' . $category : 'active_variant';
        try {
            $existing = $this->pdo->prepare('SELECT config_key FROM sc_demand_match_config WHERE config_key=?');
            $existing->execute([$configKey]);
            if ($existing->fetchColumn() !== false) {
                $this->pdo->prepare('UPDATE sc_demand_match_config SET config_value=?,updated_at=? WHERE config_key=?')->execute([$best, date('Y-m-d H:i:s'), $configKey]);
            } else {
                $this->pdo->prepare('INSERT INTO sc_demand_match_config (config_key,config_value,updated_at) VALUES (?,?,?)')->execute([$configKey, $best, date('Y-m-d H:i:s')]);
            }
        } catch (Throwable $e) {
            return ['changed' => false, 'reason' => '配置写入失败', 'stats' => $stats, 'error' => $e->getMessage()];
        }
        return ['changed' => true, 'active' => $best, 'previous' => $previous, 'lift' => round($lift, 2), 'z' => round($z, 3), 'primary' => $primary[0], 'category' => $category, 'stats' => $stats];
    }
}
