<?php
declare(strict_types=1);

/** Recommendation telemetry: impressions, clicks, conversions, CTR and top entities. */
final class PdoRecommendationEventRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function record(int $userId, string $entityType, string $entityId, string $event, string $algorithm = 'hybrid', float $score = 0.0): int
    {
        if ($userId < 1 || $entityType === '' || $entityId === '' || !in_array($event, ['impression', 'click', 'convert'], true) || $algorithm === '' || $score < 0) { throw new InvalidArgumentException('埋点参数非法'); }
        $stmt = $this->pdo->prepare('INSERT INTO sc_recommendation_event (user_id,entity_type,entity_id,event,algorithm,score) VALUES (?,?,?,?,?,?)');
        $stmt->execute([$userId, $entityType, $entityId, $event, $algorithm, $score]);
        return (int) $this->pdo->lastInsertId();
    }

    public function stats(string $entityType = ''): array
    {
        $where = ''; $args = [];
        if ($entityType !== '') { $where = ' WHERE entity_type=?'; $args[] = $entityType; }
        $stmt = $this->pdo->prepare("SELECT event,COUNT(*) n FROM sc_recommendation_event{$where} GROUP BY event");
        $stmt->execute($args);
        $out = ['impression' => 0, 'click' => 0, 'convert' => 0];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) { $out[(string) $r['event']] = (int) $r['n']; }
        $out['ctr'] = $out['impression'] > 0 ? round($out['click'] / $out['impression'], 4) : 0.0;
        return $out;
    }

    public function topEntities(string $event = 'click', int $limit = 10): array
    {
        if (!in_array($event, ['impression', 'click', 'convert'], true)) { throw new InvalidArgumentException('事件非法'); }
        $stmt = $this->pdo->prepare('SELECT entity_type,entity_id,COUNT(*) n FROM sc_recommendation_event WHERE event=? GROUP BY entity_type,entity_id ORDER BY n DESC, entity_id ASC LIMIT ' . max(1, min(50, $limit)));
        $stmt->execute([$event]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function forUser(int $userId, int $limit = 50): array
    {
        if ($userId < 1) { throw new InvalidArgumentException('用户非法'); }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_recommendation_event WHERE user_id=? ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)));
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
