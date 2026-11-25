<?php
declare(strict_types=1);

/** Public enterprise directory for 100k-enterprise scale (cursor pagination). */
final class PdoEnterpriseRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?int}
     */
    public function publicDirectory(string $q = '', string $type = '', string $industry = '', string $region = '', ?int $beforeId = null, int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));
        $where = ["status='active'"];
        $args = [];
        if ($q !== '') {
            $where[] = '(name LIKE ? OR public_summary LIKE ? OR industry LIKE ?)';
            $like = '%' . $q . '%';
            array_push($args, $like, $like, $like);
        }
        if (in_array($type, ['buyer', 'seller', 'both'], true)) { $where[] = 'enterprise_type=?'; $args[] = $type; }
        if ($industry !== '') { $where[] = 'industry=?'; $args[] = $industry; }
        if ($region !== '') { $where[] = 'region=?'; $args[] = $region; }
        if ($beforeId !== null) { $where[] = 'id<?'; $args[] = $beforeId; }
        $sql = 'SELECT id,code,name,enterprise_type,industry,region,scale,credit_level,public_summary,logo_path,created_at FROM sc_enterprise WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT ' . ($limit + 1);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $next = null;
        if (count($rows) > $limit) {
            $next = (int) $rows[$limit - 1]['id'];
            $rows = array_slice($rows, 0, $limit);
        }
        return ['items' => $rows, 'next_cursor' => $next];
    }

    /** @return array<string,mixed>|null */
    public function findPublic(int $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM sc_enterprise WHERE id=? AND status='active'");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array{active:int,buyers:int,sellers:int} */
    public function publicSummary(): array
    {
        return [
            'active' => (int) $this->pdo->query("SELECT COUNT(*) FROM sc_enterprise WHERE status='active'")->fetchColumn(),
            'buyers' => (int) $this->pdo->query("SELECT COUNT(*) FROM sc_enterprise WHERE status='active' AND enterprise_type='buyer'")->fetchColumn(),
            'sellers' => (int) $this->pdo->query("SELECT COUNT(*) FROM sc_enterprise WHERE status='active' AND enterprise_type='seller'")->fetchColumn(),
        ];
    }

    /** @return array<int, array<string,mixed>> */
    public function metrics(int $enterpriseId, int $days = 30): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_enterprise_metric WHERE enterprise_id=? ORDER BY metric_date DESC LIMIT ' . max(1, min(90, $days)));
        $stmt->execute([$enterpriseId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
