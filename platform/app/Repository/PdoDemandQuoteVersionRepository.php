<?php
declare(strict_types=1);

/**
 * 报价不可变版本：v1 为原始报价，议价接受后追加新版本并保留历史。
 */
final class PdoDemandQuoteVersionRepository
{
    public const TABLE = 'sc_demand_quote_version';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string,mixed> $quote @return array<string,mixed> */
    public function ensureInitial(array $quote): array
    {
        $quoteNo = (string) ($quote['quote_no'] ?? '');
        $existing = $this->active($quoteNo);
        if ($existing !== null) { return $existing; }
        $linesJson = array_key_exists('lines_json', $quote)
            ? (string) $quote['lines_json']
            : json_encode(is_array($quote['lines'] ?? null) ? $quote['lines'] : [], JSON_UNESCAPED_UNICODE);
        $this->pdo->prepare('INSERT INTO ' . self::TABLE . ' (rfq_no,quote_no,supplier_id,version_no,total_amount,lines_json,status,source,negotiation_id,created_at) VALUES (?,?,?,?,?,?,\'active\',\'quote\',NULL,?)')
            ->execute([(string) ($quote['rfq_no'] ?? ''), $quoteNo, (int) ($quote['supplier_id'] ?? 0), 1, (float) ($quote['total_amount'] ?? 0), $linesJson, date('Y-m-d H:i:s')]);
        return $this->active($quoteNo) ?? [];
    }

    /**
     * 追加版本；旧 active 置 superseded，原版本永久保留。
     * @return array<string,mixed>
     */
    public function addVersion(string $rfqNo, string $quoteNo, int $supplierId, float $totalAmount, string $linesJson, string $source = 'negotiation', ?int $negotiationId = null): array
    {
        if ($totalAmount < 0 || !is_finite($totalAmount)) { throw new InvalidArgumentException('版本金额非法'); }
        $this->pdo->beginTransaction();
        try {
            $next = $this->nextVersion($quoteNo);
            $this->pdo->prepare('UPDATE ' . self::TABLE . " SET status='superseded' WHERE quote_no=? AND status='active'")->execute([$quoteNo]);
            $this->pdo->prepare('INSERT INTO ' . self::TABLE . ' (rfq_no,quote_no,supplier_id,version_no,total_amount,lines_json,status,source,negotiation_id,created_at) VALUES (?,?,?,?,?,?,\'active\',?,?,?)')
                ->execute([$rfqNo, $quoteNo, $supplierId, $next, round($totalAmount, 2), $linesJson, $source, $negotiationId, date('Y-m-d H:i:s')]);
            $id = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return $this->find($id) ?? [];
    }

    /** @return array<string,mixed>|null */
    public function active(string $quoteNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::TABLE . " WHERE quote_no=? AND status='active' ORDER BY version_no DESC LIMIT 1");
        $stmt->execute([$quoteNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->cast($row) : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function versions(string $quoteNo): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE quote_no=? ORDER BY version_no ASC');
        $stmt->execute([$quoteNo]);
        return array_map([$this, 'cast'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    private function nextVersion(string $quoteNo): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(MAX(version_no),0) FROM ' . self::TABLE . ' WHERE quote_no=?');
        $stmt->execute([$quoteNo]);
        return (int) $stmt->fetchColumn() + 1;
    }

    /** @return array<string,mixed>|null */
    private function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE id=?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->cast($row) : null;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function cast(array $row): array
    {
        $lines = json_decode((string) ($row['lines_json'] ?? '[]'), true);
        return [
            'id' => (int) ($row['id'] ?? 0), 'rfq_no' => (string) ($row['rfq_no'] ?? ''),
            'quote_no' => (string) ($row['quote_no'] ?? ''), 'supplier_id' => (int) ($row['supplier_id'] ?? 0),
            'version_no' => (int) ($row['version_no'] ?? 0), 'total_amount' => (float) ($row['total_amount'] ?? 0),
            'lines' => is_array($lines) ? $lines : [], 'status' => (string) ($row['status'] ?? ''),
            'source' => (string) ($row['source'] ?? ''), 'negotiation_id' => $row['negotiation_id'] !== null ? (int) $row['negotiation_id'] : null,
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }
}
