<?php
declare(strict_types=1);

/** 卖家订单读模型仓储：sc_seller_order_read 的 upsert/按卖家查询（幂等）。 */
final class PdoSellerOrderReadModelRepository
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /** @param array{seller_id:int,order_no:string,status:string,total:float,buyer_name?:string} $row */
    public function upsert(array $row): int
    {
        $seller = (int) ($row['seller_id'] ?? 0);
        $orderNo = trim((string) ($row['order_no'] ?? ''));
        if ($seller < 1 || $orderNo === '') {
            throw new InvalidArgumentException('读模型参数非法');
        }
        $st = $this->pdo->prepare('SELECT id FROM sc_seller_order_read WHERE seller_id = ? AND order_no = ? LIMIT 1');
        $st->execute([$seller, $orderNo]);
        $id = $st->fetchColumn();
        $now = date('Y-m-d H:i:s');
        if ($id !== false) {
            $this->pdo->prepare('UPDATE sc_seller_order_read SET status = ?, total = ?, buyer_name = ?, updated_at = ? WHERE id = ?')
                ->execute([(string) $row['status'], (float) $row['total'], (string) ($row['buyer_name'] ?? ''), $now, (int) $id]);
            return (int) $id;
        }
        $this->pdo->prepare('INSERT INTO sc_seller_order_read (seller_id, order_no, status, total, buyer_name, updated_at) VALUES (?,?,?,?,?,?)')
            ->execute([$seller, $orderNo, (string) $row['status'], (float) $row['total'], (string) ($row['buyer_name'] ?? ''), $now]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function ofSeller(int $sellerId, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $st = $this->pdo->prepare('SELECT * FROM sc_seller_order_read WHERE seller_id = ? ORDER BY id DESC LIMIT ' . $limit);
        $st->execute([$sellerId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array{orders:int,gmv:float} */
    public function totals(int $sellerId): array
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) c, COALESCE(SUM(total),0) s FROM sc_seller_order_read WHERE seller_id = ?');
        $st->execute([$sellerId]);
        $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['orders' => (int) ($r['c'] ?? 0), 'gmv' => round((float) ($r['s'] ?? 0), 2)];
    }

    public static function rules(): array
    {
        return ['seller_id+order_no 唯一 upsert', '只写读模型不写订单事实', '买家名称由调用方脱敏后写入'];
    }
}
