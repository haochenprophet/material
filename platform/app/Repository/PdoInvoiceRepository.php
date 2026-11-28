<?php
declare(strict_types=1);

/** 发票持久化：只做数据库读写，不接税控。 */
final class PdoInvoiceRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO invoice (invoice_no,order_id,settlement_id,type,direction,kind,title,tax_no,amount,tax_rate,tax_amount,currency,status,issued_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            (string) $data['invoice_no'], (int) $data['order_id'], $data['settlement_id'] ?? null,
            (string) ($data['type'] ?? 'output'), (string) ($data['direction'] ?? 'output'), (string) ($data['kind'] ?? 'blue'),
            (string) ($data['title'] ?? ''), (string) ($data['tax_no'] ?? ''),
            (float) $data['amount'], (float) $data['tax_rate'], (float) $data['tax_amount'],
            (string) ($data['currency'] ?? 'CNY'), (string) ($data['status'] ?? 'issued'), (string) ($data['issued_at'] ?? date('Y-m-d H:i:s')),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string,mixed>|null */
    public function findByOrder(int $orderId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM invoice WHERE order_id=? AND status='issued' ORDER BY id DESC LIMIT 1");
        $stmt->execute([$orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }
}
