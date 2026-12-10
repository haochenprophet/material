<?php
declare(strict_types=1);

/**
 * 订单生命周期仓储（M05 订单）：
 * - sc_trade_order：订单单头（order_no 唯一幂等，dedupe_key 客户端幂等，keyset 游标分页）；
 * - sc_trade_order_event：状态流转事件（dedupe_key 幂等，按 order_no 游标分页）。
 *
 * 约定：
 * - 非法参数一律抛 InvalidArgumentException，由 TradeOrderLifecycleService 转结构化错误；
 * - 仓储异常信息不携带 SQL，页面/API 只看到 code + message；
 * - 只新增行 / 更新状态，不删除数据：保留策略仅声明，清理需人工确认（docs/DATABASE-DELETE-POLICY.md）；
 * - 全部 SQL 使用参数绑定 + keyset 游标（禁止 LIMIT OFFSET 深分页）。
 */
final class PdoOrderLifecycleRepository
{
    public const TABLE = 'sc_trade_order';
    public const EVENT_TABLE = 'sc_trade_order_event';
    public const MAX_LIMIT = 100;
    public const DEFAULT_LIMIT = 20;
    public const MAX_QTY = 1000000000.0;
    public const MAX_UNIT_PRICE = 10000000.0;
    public const ORDER_NO_PATTERN = '/^SO-[A-Z0-9-]{6,36}$/';
    public const DEDUPE_PATTERN = '/^[A-Za-z0-9._:-]{4,80}$/';
    public const SOURCE_TYPES = ['manual', 'contract', 'rfq'];

    private const COLUMNS = 'id,order_no,buyer_id,seller_code,seller_name,contract_no,title,qty,unit,unit_price,amount,currency,status,'
        . 'source_type,source_no,note,dedupe_key,version,created_at,updated_at,confirmed_at,paid_at,shipped_at,completed_at,cancelled_at';
    private const EVENT_COLUMNS = 'id,order_no,event_type,from_status,to_status,message,actor,dedupe_key,occurred_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 幂等创建订单：order_no 或 dedupe_key 命中时返回既有行（created=false）。
     *
     * @param array<string,mixed> $input
     * @return array{id:int,order_no:string,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function createOrder(array $input): array
    {
        $normalized = $this->validateOrder($input);
        $existing = $this->findOrder($normalized['order_no']);
        if ($existing === null && $normalized['dedupe_key'] !== null) {
            $existing = $this->findByDedupeKey((string) $normalized['dedupe_key']);
        }
        if ($existing !== null) {
            return [
                'id' => (int) $existing['id'],
                'order_no' => (string) $existing['order_no'],
                'created' => false,
                'duplicate' => true,
                'row' => $existing,
            ];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::TABLE . ' (order_no,buyer_id,seller_code,seller_name,contract_no,title,qty,unit,unit_price,amount,'
                . 'currency,status,source_type,source_no,note,dedupe_key,version,created_at,updated_at,'
                . 'confirmed_at,paid_at,shipped_at,completed_at,cancelled_at)'
                . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?,NULL,NULL,NULL,NULL,NULL)'
            );
            $stmt->execute([
                $normalized['order_no'],
                $normalized['buyer_id'],
                $normalized['seller_code'],
                $normalized['seller_name'],
                $normalized['contract_no'],
                $normalized['title'],
                $normalized['qty'],
                $normalized['unit'],
                $normalized['unit_price'],
                $normalized['amount'],
                $normalized['currency'],
                $normalized['status'],
                $normalized['source_type'],
                $normalized['source_no'],
                $normalized['note'],
                $normalized['dedupe_key'],
                $normalized['created_at'],
                $normalized['updated_at'],
            ]);
        } catch (PDOException) {
            // 并发唯一键冲突：按幂等语义回读既有行
            $again = $this->findOrder($normalized['order_no']);
            if ($again === null && $normalized['dedupe_key'] !== null) {
                $again = $this->findByDedupeKey((string) $normalized['dedupe_key']);
            }
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'order_no' => (string) $again['order_no'], 'created' => false, 'duplicate' => true, 'row' => $again];
            }
            throw new RuntimeException('订单写入失败');
        }
        $row = $this->findOrder($normalized['order_no']);
        if ($row === null) {
            throw new RuntimeException('订单写入后读取失败');
        }
        return ['id' => (int) $row['id'], 'order_no' => (string) $row['order_no'], 'created' => true, 'duplicate' => false, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function findOrder(string $orderNo): ?array
    {
        $orderNo = $this->validateOrderNo($orderNo);
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE order_no=? LIMIT 1');
        $stmt->execute([$orderNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castOrder($row) : null;
    }

    /** @return array<string,mixed>|null */
    public function findByDedupeKey(string $dedupeKey): ?array
    {
        if (preg_match(self::DEDUPE_PATTERN, $dedupeKey) !== 1) {
            throw new InvalidArgumentException('dedupe_key 格式非法');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE dedupe_key=? LIMIT 1');
        $stmt->execute([$dedupeKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castOrder($row) : null;
    }

    /**
     * 订单列表（keyset 游标 + status/buyer_id/contract_no/关键词过滤）。
     *
     * @param array{status?:string,buyer_id?:int,contract_no?:string,q?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listOrders(array $filters = [], ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $clause = '';
        $args = [];
        $applied = false;
        if ($cursor !== null && $cursor !== '') {
            $decoded = CursorPaginator::decode($cursor);
            if ($decoded === null || !ctype_digit($decoded['id'])) {
                throw new InvalidArgumentException('游标非法');
            }
            $clause .= ' AND id < ?';
            $args[] = (int) $decoded['id'];
            $applied = true;
        }
        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($status !== '') {
            if (!in_array($status, TradeOrderLifecycleService::STATUSES, true)) {
                throw new InvalidArgumentException('订单状态非法');
            }
            $clause .= ' AND status=?';
            $args[] = $status;
        }
        if (array_key_exists('buyer_id', $filters) && $filters['buyer_id'] !== null && $filters['buyer_id'] !== '') {
            $buyerId = (int) $filters['buyer_id'];
            if ($buyerId < 0) {
                throw new InvalidArgumentException('buyer_id 必须为非负整数');
            }
            $clause .= ' AND buyer_id=?';
            $args[] = $buyerId;
        }
        $contractNo = strtoupper(trim((string) ($filters['contract_no'] ?? '')));
        if ($contractNo !== '') {
            if (preg_match('/^CT-[A-Z0-9-]{6,36}$/', $contractNo) !== 1) {
                throw new InvalidArgumentException('合同编号格式非法');
            }
            $clause .= ' AND contract_no=?';
            $args[] = $contractNo;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            if (mb_strlen($q) > 60) {
                throw new InvalidArgumentException('查询词最长 60 字符');
            }
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $clause .= " AND (order_no LIKE ? ESCAPE '!' OR title LIKE ? ESCAPE '!' OR seller_name LIKE ? ESCAPE '!' OR contract_no LIKE ? ESCAPE '!')";
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE 1=1' . $clause
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castOrder($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return [
            'items' => array_values($page['items']),
            'next_cursor' => $page['next_cursor'],
            'limit' => $limit,
            'cursor_applied' => $applied,
        ];
    }

    /**
     * 更新订单状态（乐观锁：version 必须匹配；不删除任何行）。
     *
     * @param array{from_status?:string,to_status:string,stamp?:string} $change stamp = confirmed/paid/shipped/completed/cancelled
     * @return array<string,mixed> 更新后的整行
     */
    public function updateStatus(string $orderNo, array $change): array
    {
        $current = $this->findOrder($orderNo);
        if ($current === null) {
            throw new InvalidArgumentException('订单不存在');
        }
        $toStatus = strtolower(trim((string) ($change['to_status'] ?? '')));
        $fromStatus = strtolower(trim((string) ($change['from_status'] ?? ($current['status'] ?? ''))));
        if (!in_array($toStatus, TradeOrderLifecycleService::STATUSES, true)) {
            throw new InvalidArgumentException('目标状态非法');
        }
        if ($fromStatus !== (string) $current['status']) {
            throw new RuntimeException('订单状态已变化，请刷新后重试');
        }
        $stamp = strtolower(trim((string) ($change['stamp'] ?? '')));
        $now = date('Y-m-d H:i:s');
        $stamps = ['confirmed_at', 'paid_at', 'shipped_at', 'completed_at', 'cancelled_at'];
        $values = [];
        foreach ($stamps as $column) {
            $values[$column] = $stamp === str_replace('_at', '', $column) ? $now : ($current[$column] ?? null);
        }
        $stmt = $this->pdo->prepare(
            'UPDATE ' . self::TABLE . ' SET status=?,version=version+1,updated_at=?,'
            . 'confirmed_at=?,paid_at=?,shipped_at=?,completed_at=?,cancelled_at=?'
            . ' WHERE order_no=? AND version=?'
        );
        $stmt->execute([
            $toStatus,
            $now,
            $values['confirmed_at'],
            $values['paid_at'],
            $values['shipped_at'],
            $values['completed_at'],
            $values['cancelled_at'],
            $orderNo,
            (int) $current['version'],
        ]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('订单状态更新冲突（乐观锁），请刷新后重试');
        }
        $fresh = $this->findOrder($orderNo);
        if ($fresh === null) {
            throw new RuntimeException('订单状态更新后读取失败');
        }
        return $fresh;
    }

    /**
     * 追加状态事件（dedupe_key 幂等：重复写入返回既有行）。
     *
     * @param array{order_no:string,event_type:string,from_status?:string,to_status?:string,message?:string,actor?:string,dedupe_key?:string} $event
     * @return array{id:int,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function appendEvent(array $event): array
    {
        $normalized = $this->validateEvent($event);
        $existing = $this->findEvent((string) $normalized['dedupe_key']);
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'created' => false, 'duplicate' => true, 'row' => $existing];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::EVENT_TABLE . ' (order_no,event_type,from_status,to_status,message,actor,dedupe_key,occurred_at)'
                . ' VALUES (?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $normalized['order_no'],
                $normalized['event_type'],
                $normalized['from_status'],
                $normalized['to_status'],
                $normalized['message'],
                $normalized['actor'],
                $normalized['dedupe_key'],
                $normalized['occurred_at'],
            ]);
        } catch (PDOException) {
            $again = $this->findEvent((string) $normalized['dedupe_key']);
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'created' => false, 'duplicate' => true, 'row' => $again];
            }
            throw new RuntimeException('订单事件写入失败');
        }
        $row = $this->findEvent((string) $normalized['dedupe_key']);
        if ($row === null) {
            throw new RuntimeException('订单事件写入后读取失败');
        }
        return ['id' => (int) $row['id'], 'created' => true, 'duplicate' => false, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function findEvent(string $dedupeKey): ?array
    {
        if (preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $dedupeKey) !== 1) {
            throw new InvalidArgumentException('事件 dedupe_key 格式非法');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::EVENT_COLUMNS . ' FROM ' . self::EVENT_TABLE . ' WHERE dedupe_key=? LIMIT 1');
        $stmt->execute([$dedupeKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castEvent($row) : null;
    }

    /**
     * 事件列表（按 order_no，keyset 游标，id DESC）。
     *
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listEvents(string $orderNo, ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
    {
        $orderNo = $this->validateOrderNo($orderNo);
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $args = [$orderNo];
        $clause = '';
        $applied = false;
        if ($cursor !== null && $cursor !== '') {
            $decoded = CursorPaginator::decode($cursor);
            if ($decoded === null || !ctype_digit($decoded['id'])) {
                throw new InvalidArgumentException('游标非法');
            }
            $clause = ' AND id < ?';
            $args[] = (int) $decoded['id'];
            $applied = true;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::EVENT_COLUMNS . ' FROM ' . self::EVENT_TABLE
            . ' WHERE order_no=?' . $clause . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castEvent($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 订单统计（按状态计数 + 金额合计），供看板 KPI 使用。
     *
     * @return array{total:int,by_status:array<string,int>,amount_total:float,paid_amount:float,open_amount:float}
     */
    public function summary(?int $buyerId = null): array
    {
        $sql = 'SELECT status,COUNT(*) AS cnt,COALESCE(SUM(amount),0) AS amount FROM ' . self::TABLE;
        if ($buyerId !== null && $buyerId > 0) {
            $stmt = $this->pdo->prepare($sql . ' WHERE buyer_id=? GROUP BY status');
            $stmt->execute([$buyerId]);
        } else {
            $stmt = $this->pdo->query($sql . ' GROUP BY status');
        }
        $byStatus = array_fill_keys(TradeOrderLifecycleService::STATUSES, 0);
        $total = 0;
        $amountTotal = 0.0;
        $paidAmount = 0.0;
        $openAmount = 0.0;
        foreach (($stmt === false ? [] : ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [])) as $row) {
            $cnt = (int) ($row['cnt'] ?? 0);
            $status = (string) ($row['status'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status] += $cnt;
            }
            $total += $cnt;
            $amount = (float) ($row['amount'] ?? 0);
            $amountTotal += $amount;
            if (in_array($status, ['paid', 'shipped', 'completed'], true)) {
                $paidAmount += $amount;
            }
            if (in_array($status, ['pending_confirm', 'confirmed'], true)) {
                $openAmount += $amount;
            }
        }
        return [
            'total' => $total,
            'by_status' => $byStatus,
            'amount_total' => round($amountTotal, 2),
            'paid_amount' => round($paidAmount, 2),
            'open_amount' => round($openAmount, 2),
        ];
    }

    public function countOrders(): int
    {
        $stmt = $this->pdo->query('SELECT COUNT(*) FROM ' . self::TABLE);
        return (int) ($stmt === false ? 0 : $stmt->fetchColumn());
    }

    public function healthCheck(): bool
    {
        try {
            $stmt = $this->pdo->query('SELECT 1 FROM ' . self::TABLE . ' LIMIT 1');
            return $stmt !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array{auto_delete:bool,retention_days:int,note:string} */
    public function retentionPolicy(): array
    {
        return [
            'auto_delete' => false,
            'retention_days' => 2555,
            'note' => '订单与事件保留 7 年；任何 DELETE 需人工确认（docs/DATABASE-DELETE-POLICY.md）',
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castOrder(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'order_no' => (string) ($row['order_no'] ?? ''),
            'buyer_id' => (int) ($row['buyer_id'] ?? 0),
            'seller_code' => (string) ($row['seller_code'] ?? ''),
            'seller_name' => (string) ($row['seller_name'] ?? ''),
            'contract_no' => (string) ($row['contract_no'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'qty' => round((float) ($row['qty'] ?? 0), 4),
            'unit' => (string) ($row['unit'] ?? '件'),
            'unit_price' => round((float) ($row['unit_price'] ?? 0), 4),
            'amount' => round((float) ($row['amount'] ?? 0), 2),
            'currency' => (string) ($row['currency'] ?? 'CNY'),
            'status' => (string) ($row['status'] ?? 'pending_confirm'),
            'source_type' => (string) ($row['source_type'] ?? 'manual'),
            'source_no' => (string) ($row['source_no'] ?? ''),
            'note' => RichText::plainText((string) ($row['note'] ?? '')),
            'dedupe_key' => $row['dedupe_key'] === null ? null : (string) $row['dedupe_key'],
            'version' => (int) ($row['version'] ?? 1),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'confirmed_at' => $row['confirmed_at'] === null ? null : (string) $row['confirmed_at'],
            'paid_at' => $row['paid_at'] === null ? null : (string) $row['paid_at'],
            'shipped_at' => $row['shipped_at'] === null ? null : (string) $row['shipped_at'],
            'completed_at' => $row['completed_at'] === null ? null : (string) $row['completed_at'],
            'cancelled_at' => $row['cancelled_at'] === null ? null : (string) $row['cancelled_at'],
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castEvent(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'order_no' => (string) ($row['order_no'] ?? ''),
            'event_type' => (string) ($row['event_type'] ?? ''),
            'from_status' => (string) ($row['from_status'] ?? ''),
            'to_status' => (string) ($row['to_status'] ?? ''),
            'message' => (string) ($row['message'] ?? ''),
            'actor' => (string) ($row['actor'] ?? ''),
            'dedupe_key' => (string) ($row['dedupe_key'] ?? ''),
            'occurred_at' => (string) ($row['occurred_at'] ?? ''),
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function validateOrder(array $input): array
    {
        $orderNo = strtoupper(trim((string) ($input['order_no'] ?? '')));
        if ($orderNo === '') {
            throw new InvalidArgumentException('订单编号不能为空');
        }
        if (preg_match(self::ORDER_NO_PATTERN, $orderNo) !== 1) {
            throw new InvalidArgumentException('订单编号格式非法（示例 SO-20261126-0001）');
        }
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            throw new InvalidArgumentException('订单标题不能为空');
        }
        if (mb_strlen($title) > 160) {
            throw new InvalidArgumentException('订单标题最长 160 字符');
        }
        $qty = (float) ($input['qty'] ?? 0);
        if (!is_finite($qty) || $qty < 0.0 || $qty > self::MAX_QTY) {
            throw new InvalidArgumentException('数量必须为非负数且不超过 ' . self::MAX_QTY);
        }
        $unitPrice = (float) ($input['unit_price'] ?? 0);
        if (!is_finite($unitPrice) || $unitPrice < 0.0 || $unitPrice > self::MAX_UNIT_PRICE) {
            throw new InvalidArgumentException('单价非法');
        }
        $amount = (float) ($input['amount'] ?? ($qty * $unitPrice));
        if (!is_finite($amount) || $amount <= 0.0) {
            throw new InvalidArgumentException('订单金额必须大于 0');
        }
        $currency = strtoupper(trim((string) ($input['currency'] ?? 'CNY')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('币种必须是 3 位大写字母');
        }
        $status = strtolower(trim((string) ($input['status'] ?? 'pending_confirm')));
        if (!in_array($status, TradeOrderLifecycleService::STATUSES, true)) {
            throw new InvalidArgumentException('订单状态非法');
        }
        $sourceType = strtolower(trim((string) ($input['source_type'] ?? 'manual')));
        if (!in_array($sourceType, self::SOURCE_TYPES, true)) {
            throw new InvalidArgumentException('订单来源类型非法');
        }
        $buyerId = (int) ($input['buyer_id'] ?? 0);
        if ($buyerId < 0) {
            throw new InvalidArgumentException('buyer_id 必须为非负整数');
        }
        $contractNo = strtoupper(trim((string) ($input['contract_no'] ?? '')));
        if ($contractNo !== '' && preg_match('/^CT-[A-Z0-9-]{6,36}$/', $contractNo) !== 1) {
            throw new InvalidArgumentException('合同编号格式非法');
        }
        $sellerCode = trim((string) ($input['seller_code'] ?? ''));
        if (mb_strlen($sellerCode) > 40) {
            throw new InvalidArgumentException('供应商编码最长 40 字符');
        }
        $sellerName = trim((string) ($input['seller_name'] ?? ''));
        if (mb_strlen($sellerName) > 120) {
            throw new InvalidArgumentException('供应商名称最长 120 字符');
        }
        $unit = trim((string) ($input['unit'] ?? '件'));
        if ($unit === '' || mb_strlen($unit) > 16) {
            throw new InvalidArgumentException('单位非法');
        }
        $sourceNo = trim((string) ($input['source_no'] ?? ''));
        if (mb_strlen($sourceNo) > 40) {
            throw new InvalidArgumentException('来源单号最长 40 字符');
        }
        $note = trim((string) ($input['note'] ?? ''));
        if (RichText::isRich($note)) {
            $note = RichText::sanitize($note, 500);
            if (mb_strlen($note) > 500) { $note = mb_substr(RichText::plainText($note), 0, 500); }
        }
        if (mb_strlen($note) > 500) {
            throw new InvalidArgumentException('备注最长 500 字符');
        }
        $dedupeKey = $input['dedupe_key'] ?? null;
        if ($dedupeKey !== null && $dedupeKey !== '') {
            $dedupeKey = trim((string) $dedupeKey);
            if (preg_match(self::DEDUPE_PATTERN, $dedupeKey) !== 1) {
                throw new InvalidArgumentException('dedupe_key 格式非法');
            }
        } else {
            $dedupeKey = null;
        }
        $now = date('Y-m-d H:i:s');
        return [
            'order_no' => $orderNo,
            'buyer_id' => $buyerId,
            'seller_code' => $sellerCode,
            'seller_name' => $sellerName,
            'contract_no' => $contractNo,
            'title' => $title,
            'qty' => $qty,
            'unit' => $unit,
            'unit_price' => $unitPrice,
            'amount' => round($amount, 2),
            'currency' => $currency,
            'status' => $status,
            'source_type' => $sourceType,
            'source_no' => $sourceNo,
            'note' => $note,
            'dedupe_key' => $dedupeKey,
            'created_at' => (string) ($input['created_at'] ?? $now),
            'updated_at' => $now,
        ];
    }

    /**
     * @param array<string,mixed> $event
     * @return array<string,mixed>
     */
    private function validateEvent(array $event): array
    {
        $orderNo = strtoupper(trim((string) ($event['order_no'] ?? '')));
        if (preg_match(self::ORDER_NO_PATTERN, $orderNo) !== 1) {
            throw new InvalidArgumentException('事件订单编号格式非法');
        }
        $type = strtolower(trim((string) ($event['event_type'] ?? '')));
        if (!in_array($type, TradeOrderLifecycleService::EVENT_TYPES, true)) {
            throw new InvalidArgumentException('事件类型非法');
        }
        $from = strtolower(trim((string) ($event['from_status'] ?? '')));
        $to = strtolower(trim((string) ($event['to_status'] ?? '')));
        foreach ([$from, $to] as $candidate) {
            if ($candidate !== '' && !in_array($candidate, TradeOrderLifecycleService::STATUSES, true)) {
                throw new InvalidArgumentException('事件状态非法');
            }
        }
        $message = trim((string) ($event['message'] ?? ''));
        if (mb_strlen($message) > 255) {
            throw new InvalidArgumentException('事件消息最长 255 字符');
        }
        $actor = trim((string) ($event['actor'] ?? ''));
        if (mb_strlen($actor) > 80) {
            throw new InvalidArgumentException('事件操作人最长 80 字符');
        }
        $dedupeKey = trim((string) ($event['dedupe_key'] ?? ''));
        if ($dedupeKey === '') {
            $dedupeKey = $orderNo . ':' . $type . ':' . substr(sha1($from . '|' . $to . '|' . $message), 0, 12);
        }
        if (preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $dedupeKey) !== 1) {
            throw new InvalidArgumentException('事件 dedupe_key 格式非法');
        }
        return [
            'order_no' => $orderNo,
            'event_type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'message' => $message,
            'actor' => $actor,
            'dedupe_key' => $dedupeKey,
            'occurred_at' => (string) ($event['occurred_at'] ?? date('Y-m-d H:i:s')),
        ];
    }

    private function validateOrderNo(string $orderNo): string
    {
        $orderNo = strtoupper(trim($orderNo));
        if ($orderNo === '') {
            throw new InvalidArgumentException('订单编号不能为空');
        }
        if (preg_match(self::ORDER_NO_PATTERN, $orderNo) !== 1) {
            throw new InvalidArgumentException('订单编号格式非法');
        }
        return $orderNo;
    }
}
