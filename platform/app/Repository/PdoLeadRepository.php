<?php
declare(strict_types=1);

/** Advertising/lead pipeline over sc_opportunity. */
final class PdoLeadRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function createLead(?int $customerId, string $title, string $source = 'organic', string $campaign = '', float $amount = 0, string $contactName = '', string $contactPhone = '', string $owner = '', int $score = 0): int
    {
        if (trim($title) === '') { throw new InvalidArgumentException('线索标题不能为空'); }
        if ($amount < 0 || $score < 0) { throw new InvalidArgumentException('金额/评分不能为负'); }
        if ($customerId !== null) {
            if ($customerId < 1) { throw new InvalidArgumentException('客户 ID 非法'); }
            $exists = $this->pdo->prepare('SELECT 1 FROM sc_customer WHERE id=? LIMIT 1');
            $exists->execute([$customerId]);
            if ($exists->fetchColumn() === false) { throw new RuntimeException('客户不存在'); }
        }
        $stmt = $this->pdo->prepare("INSERT INTO sc_opportunity (customer_id,project_id,title,stage,amount,status,expected_date,note,source,campaign,score,contact_name,contact_phone,owner) VALUES (?,NULL,?,'lead',?,'open',NULL,NULL,?,?,?,?,?,?)");
        $stmt->execute([$customerId, trim($title), $amount, $source, $campaign, $score, $contactName, $contactPhone, $owner]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function leads(string $status = ''): array
    {
        if ($status !== '') {
            $stmt = $this->pdo->prepare('SELECT * FROM sc_opportunity WHERE status=? ORDER BY score DESC, id DESC LIMIT 200');
            $stmt->execute([$status]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        return $this->pdo->query('SELECT * FROM sc_opportunity ORDER BY score DESC, id DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function updateStage(int $id, string $stage, string $status = 'open'): void
    {
        if (!in_array($status, ['open', 'won', 'lost'], true)) { throw new InvalidArgumentException('线索状态非法'); }
        $stmt = $this->pdo->prepare('UPDATE sc_opportunity SET stage=?, status=? WHERE id=?');
        $stmt->execute([trim($stage), $status, $id]);
        if ($stmt->rowCount() < 1) {
            // MySQL 同值更新可能返回 0，用存在性区分“无变化”和“不存在”。
            $exists = $this->pdo->prepare('SELECT 1 FROM sc_opportunity WHERE id=? LIMIT 1');
            $exists->execute([$id]);
            if ($exists->fetchColumn() === false) {
                throw new RuntimeException('线索不存在');
            }
        }
    }

    /** @return array{total:int,open:int,won:int,lost:int,pipeline:float,conversion:float} */
    public function summary(): array
    {
        $row = $this->pdo->query("SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN status='open' THEN 1 ELSE 0 END),0) AS open_count, COALESCE(SUM(CASE WHEN status='won' THEN 1 ELSE 0 END),0) AS won_count, COALESCE(SUM(CASE WHEN status='lost' THEN 1 ELSE 0 END),0) AS lost_count, COALESCE(SUM(CASE WHEN status='open' THEN amount ELSE 0 END),0) AS pipeline FROM sc_opportunity")->fetch(PDO::FETCH_ASSOC) ?: [];
        $total = (int) ($row['total'] ?? 0);
        $won = (int) ($row['won_count'] ?? 0);
        return ['total' => $total, 'open' => (int) ($row['open_count'] ?? 0), 'won' => $won, 'lost' => (int) ($row['lost_count'] ?? 0), 'pipeline' => (float) ($row['pipeline'] ?? 0), 'conversion' => $total > 0 ? $won / $total : 0.0];
    }
}
