<?php
declare(strict_types=1);

/** 匹配推荐反馈事件：曝光、点击、承接、报价、授标，以及供应商反馈分。 */
final class PdoDemandRecommendationEventRepository
{
    public const TABLE = 'sc_demand_recommendation_event';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function record(string $rfqNo, int $supplierId, string $eventType, int $rank = 0, float $score = 0.0, int $actorId = 0, array $metadata = [], string $dedupeKey = ''): bool
    {
        if (!in_array($eventType, ['exposure', 'click', 'claim', 'quote', 'award'], true)) { throw new InvalidArgumentException('推荐事件类型非法'); }
        $dedupeKey = $dedupeKey !== '' ? $dedupeKey : 'rec:' . $eventType . ':' . $rfqNo . ':' . $supplierId;
        if (preg_match('/^[A-Za-z0-9._:-]{4,160}$/', $dedupeKey) !== 1) { throw new InvalidArgumentException('推荐事件 dedupe_key 非法'); }
        try {
            $this->pdo->prepare('INSERT INTO ' . self::TABLE . ' (rfq_no,supplier_id,event_type,rank_no,score,actor_id,metadata_json,dedupe_key,created_at) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$rfqNo, $supplierId, $eventType, max(0, $rank), round($score, 2), $actorId, json_encode($metadata, JSON_UNESCAPED_UNICODE), $dedupeKey, date('Y-m-d H:i:s')]);
            return true;
        } catch (PDOException $e) {
            return (string) $e->getCode() === '23000' ? false : throw $e;
        }
    }

    /** @return array<string,mixed> */
    public function stats(): array
    {
        $stats = ['exposure' => 0, 'click' => 0, 'claim' => 0, 'quote' => 0, 'award' => 0, 'suppliers' => 0, 'claim_rate' => 0.0, 'quote_rate' => 0.0, 'award_rate' => 0.0];
        try {
            foreach ($this->pdo->query('SELECT event_type, COUNT(*) AS n, COUNT(DISTINCT supplier_id) AS suppliers FROM ' . self::TABLE . ' GROUP BY event_type')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $type = (string) $row['event_type'];
                if (array_key_exists($type, $stats)) { $stats[$type] = (int) $row['n']; }
            }
            $stats['suppliers'] = (int) ($this->pdo->query('SELECT COUNT(DISTINCT supplier_id) FROM ' . self::TABLE)->fetchColumn() ?: 0);
            $base = max(1, (int) $stats['exposure']);
            $stats['claim_rate'] = round((int) $stats['claim'] / $base * 100, 2);
            $stats['quote_rate'] = round((int) $stats['quote'] / $base * 100, 2);
            $stats['award_rate'] = round((int) $stats['award'] / $base * 100, 2);
        } catch (Throwable) { /* 表未就绪返回空指标 */ }
        return $stats;
    }

    /** @return array<int,int> supplier_id => feedback score 0-100 */
    public function supplierScores(): array
    {
        $out = [];
        try {
            $stmt = $this->pdo->query("SELECT supplier_id, SUM(CASE WHEN event_type='exposure' THEN 1 ELSE 0 END) AS exposures, SUM(CASE WHEN event_type='claim' THEN 1 ELSE 0 END) AS claims, SUM(CASE WHEN event_type='quote' THEN 1 ELSE 0 END) AS quotes, SUM(CASE WHEN event_type='award' THEN 1 ELSE 0 END) AS awards FROM " . self::TABLE . ' GROUP BY supplier_id');
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $sid = (int) ($row['supplier_id'] ?? 0);
                if ($sid < 1) { continue; }
                $exposure = (int) ($row['exposures'] ?? 0);
                $claims = (int) ($row['claims'] ?? 0);
                $quotes = (int) ($row['quotes'] ?? 0);
                $awards = (int) ($row['awards'] ?? 0);
                $base = max(1, $exposure);
                $score = 50.0 + min(20.0, $claims / $base * 20) + min(20.0, $quotes / $base * 20) + min(20.0, $awards / $base * 20) - min(10.0, max(0, $exposure - $claims * 3) * 0.5);
                $out[$sid] = (int) max(0, min(100, round($score)));
            }
        } catch (Throwable) { return []; }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public function recent(int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));
        try {
            $stmt = $this->pdo->query('SELECT * FROM ' . self::TABLE . ' ORDER BY id DESC LIMIT ' . $limit);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) { return []; }
    }
}
