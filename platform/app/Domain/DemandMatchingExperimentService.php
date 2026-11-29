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
        $variant = $viewerId > 0 && $viewerId % 2 === 1 ? 'B' : 'A';
        return ['variant' => $variant, 'weights' => self::PROFILES[$variant]];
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
        $out = ['assignments' => 0, 'by_variant' => []];
        try {
            $out['assignments'] = (int) $this->pdo->query('SELECT COUNT(*) FROM sc_demand_match_assignment')->fetchColumn();
            foreach ($this->pdo->query('SELECT variant,COUNT(*) AS n FROM sc_demand_match_assignment GROUP BY variant')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out['by_variant'][(string) $row['variant']] = (int) $row['n'];
            }
        } catch (Throwable) {}
        return $out;
    }
}
