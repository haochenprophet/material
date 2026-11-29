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
    public function weightsFor(int $viewerId): array
    {
        $variant = $this->activeVariant();
        return ['variant' => $variant, 'weights' => self::PROFILES[$variant]];
    }

    public function activeVariant(): string
    {
        try {
            $stmt = $this->pdo->prepare("SELECT config_value FROM sc_demand_match_config WHERE config_key='active_variant' LIMIT 1");
            $stmt->execute();
            $value = strtoupper((string) ($stmt->fetchColumn() ?: ''));
            if (isset(self::PROFILES[$value])) { return $value; }
        } catch (Throwable) {}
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
    public function stats(): array
    {
        $out = ['assignments' => 0, 'by_variant' => [], 'variants' => []];
        try {
            $out['assignments'] = (int) $this->pdo->query('SELECT COUNT(*) FROM sc_demand_match_assignment')->fetchColumn();
            foreach ($this->pdo->query('SELECT variant,COUNT(*) AS n FROM sc_demand_match_assignment GROUP BY variant')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out['by_variant'][(string) $row['variant']] = (int) $row['n'];
            }
            $stats = ['A' => ['exposure' => 0, 'click' => 0, 'claim' => 0, 'quote' => 0, 'award' => 0], 'B' => ['exposure' => 0, 'click' => 0, 'claim' => 0, 'quote' => 0, 'award' => 0]];
            $stmt = $this->pdo->query('SELECT a.variant,e.event_type,COUNT(*) AS n FROM sc_demand_recommendation_event e JOIN sc_demand_match_assignment a ON a.rfq_no=e.rfq_no GROUP BY a.variant,e.event_type');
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

    /** 样本达标后按承接/报价/授标表现自动选择更优 variant。 @return array<string,mixed> */
    public function autoTune(int $minExposure = 20, float $minLiftPct = 20.0): array
    {
        $stats = $this->stats();
        $variants = $stats['variants'] ?? [];
        $a = $variants['A'] ?? []; $b = $variants['B'] ?? [];
        if ((int) ($a['exposure'] ?? 0) < $minExposure || (int) ($b['exposure'] ?? 0) < $minExposure) {
            return ['changed' => false, 'reason' => '样本不足', 'stats' => $stats, 'active' => $this->activeVariant()];
        }
        $scoreA = (float) ($a['award_rate'] ?? 0) * 2 + (float) ($a['quote_rate'] ?? 0) + (float) ($a['claim_rate'] ?? 0) * 0.5;
        $scoreB = (float) ($b['award_rate'] ?? 0) * 2 + (float) ($b['quote_rate'] ?? 0) + (float) ($b['claim_rate'] ?? 0) * 0.5;
        $best = $scoreB > $scoreA ? 'B' : 'A';
        $lift = min($scoreA, $scoreB) > 0 ? abs($scoreA - $scoreB) / min($scoreA, $scoreB) * 100 : 100.0;
        $previous = $this->activeVariant();
        if ($lift < $minLiftPct || $best === $previous) {
            return ['changed' => false, 'reason' => '未达到切换阈值', 'stats' => $stats, 'active' => $previous, 'best' => $best, 'lift' => round($lift, 2)];
        }
        try {
            $existing = $this->pdo->prepare("SELECT config_key FROM sc_demand_match_config WHERE config_key='active_variant'");
            $existing->execute();
            if ($existing->fetchColumn() !== false) {
                $this->pdo->prepare("UPDATE sc_demand_match_config SET config_value=?,updated_at=? WHERE config_key='active_variant'")->execute([$best, date('Y-m-d H:i:s')]);
            } else {
                $this->pdo->prepare("INSERT INTO sc_demand_match_config (config_key,config_value,updated_at) VALUES ('active_variant',?,?)")->execute([$best, date('Y-m-d H:i:s')]);
            }
        } catch (Throwable $e) {
            return ['changed' => false, 'reason' => '配置写入失败', 'stats' => $stats, 'error' => $e->getMessage()];
        }
        return ['changed' => true, 'active' => $best, 'previous' => $previous, 'lift' => round($lift, 2), 'stats' => $stats];
    }
}
