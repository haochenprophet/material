<?php
declare(strict_types=1);

/**
 * 售后工单仓储（M05 售后）：
 * - sc_after_sales_case：售后工单单头（case_no 唯一幂等，dedupe_key 客户端幂等，keyset 游标分页）；
 * - sc_after_sales_case_event：状态流转事件（dedupe_key 幂等，按 case_no 游标分页）。
 *
 * 约定：
 * - 非法参数一律抛 InvalidArgumentException，由 AfterSalesCaseService 转结构化错误；
 * - 仓储异常信息不携带 SQL，页面/API 只看到 code + message；
 * - 只新增行 / 更新状态，不删除数据：保留策略仅声明，清理需人工确认（docs/DATABASE-DELETE-POLICY.md）；
 * - 全部 SQL 使用参数绑定 + keyset 游标（禁止 LIMIT OFFSET 深分页）。
 */
final class PdoAfterSalesCaseRepository
{
    public const TABLE = 'sc_after_sales_case';
    public const EVENT_TABLE = 'sc_after_sales_case_event';
    public const MAX_LIMIT = 100;
    public const DEFAULT_LIMIT = 20;
    public const MAX_AMOUNT = 100000000000.0;
    public const CASE_NO_PATTERN = '/^AS-[A-Z0-9-]{6,36}$/';
    public const ORDER_NO_PATTERN = '/^SO-[A-Z0-9-]{6,36}$/';
    public const DEDUPE_PATTERN = '/^[A-Za-z0-9._:-]{4,80}$/';

    private const COLUMNS = 'id,case_no,order_no,buyer_id,seller_code,seller_name,type,reason_code,reason,status,priority,qty,'
        . 'amount,refund_amount,currency,dedupe_key,version,created_at,updated_at,reviewed_at,approved_at,rejected_at,'
        . 'refunded_at,closed_at,cancelled_at';
    private const EVENT_COLUMNS = 'id,case_no,event_type,from_status,to_status,message,actor,dedupe_key,occurred_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    private ?bool $plainReason = null;

    private function hasPlainReason(): bool
    {
        if ($this->plainReason !== null) { return $this->plainReason; }
        try { $this->pdo->query('SELECT reason_plain FROM sc_after_sales_case LIMIT 0'); $this->plainReason = true; }
        catch (Throwable) { $this->plainReason = false; }
        return $this->plainReason;
    }

    /**
     * 幂等创建售后工单：case_no 或 dedupe_key 命中时返回既有行（created=false）。
     *
     * @param array<string,mixed> $input
     * @return array{id:int,case_no:string,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function createCase(array $input): array
    {
        $normalized = $this->validateCase($input);
        $existing = $this->findCase($normalized['case_no']);
        if ($existing === null && $normalized['dedupe_key'] !== null) {
            $existing = $this->findByDedupeKey((string) $normalized['dedupe_key']);
        }
        if ($existing !== null) {
            return [
                'id' => (int) $existing['id'],
                'case_no' => (string) $existing['case_no'],
                'created' => false,
                'duplicate' => true,
                'row' => $existing,
            ];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::TABLE . ' (case_no,order_no,buyer_id,seller_code,seller_name,type,reason_code,reason,'
                . 'status,priority,qty,amount,refund_amount,currency,dedupe_key,version,created_at,updated_at,'
                . 'reviewed_at,approved_at,rejected_at,refunded_at,closed_at,cancelled_at)'
                . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?,NULL,NULL,NULL,NULL,NULL,NULL)'
            );
            $stmt->execute([
                $normalized['case_no'],
                $normalized['order_no'],
                $normalized['buyer_id'],
                $normalized['seller_code'],
                $normalized['seller_name'],
                $normalized['type'],
                $normalized['reason_code'],
                $normalized['reason'],
                $normalized['status'],
                $normalized['priority'],
                $normalized['qty'],
                $normalized['amount'],
                $normalized['refund_amount'],
                $normalized['currency'],
                $normalized['dedupe_key'],
                $normalized['created_at'],
                $normalized['updated_at'],
            ]);
        } catch (PDOException) {
            $again = $this->findCase($normalized['case_no']);
            if ($again === null && $normalized['dedupe_key'] !== null) {
                $again = $this->findByDedupeKey((string) $normalized['dedupe_key']);
            }
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'case_no' => (string) $again['case_no'], 'created' => false, 'duplicate' => true, 'row' => $again];
            }
            throw new RuntimeException('售后工单写入失败');
        }
        $row = $this->findCase($normalized['case_no']);
        if ($row === null) {
            throw new RuntimeException('售后工单写入后读取失败');
        }
        return ['id' => (int) $row['id'], 'case_no' => (string) $row['case_no'], 'created' => true, 'duplicate' => false, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function findCase(string $caseNo): ?array
    {
        $caseNo = $this->validateCaseNo($caseNo);
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE case_no=? LIMIT 1');
        $stmt->execute([$caseNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castCase($row) : null;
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
        return is_array($row) ? $this->castCase($row) : null;
    }

    /**
     * 售后工单列表（keyset 游标 + status/type/priority/order_no/seller_code/关键词过滤）。
     *
     * @param array{status?:string,type?:string,priority?:string,order_no?:string,seller_code?:string,q?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listCases(array $filters = [], ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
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
            if (!in_array($status, AfterSalesCaseService::STATUSES, true)) {
                throw new InvalidArgumentException('售后状态非法');
            }
            $clause .= ' AND status=?';
            $args[] = $status;
        }
        $type = strtolower(trim((string) ($filters['type'] ?? '')));
        if ($type !== '') {
            if (!in_array($type, AfterSalesCaseService::TYPES, true)) {
                throw new InvalidArgumentException('售后类型非法');
            }
            $clause .= ' AND type=?';
            $args[] = $type;
        }
        $priority = strtolower(trim((string) ($filters['priority'] ?? '')));
        if ($priority !== '') {
            if (!in_array($priority, AfterSalesCaseService::PRIORITIES, true)) {
                throw new InvalidArgumentException('优先级非法');
            }
            $clause .= ' AND priority=?';
            $args[] = $priority;
        }
        $orderNo = strtoupper(trim((string) ($filters['order_no'] ?? '')));
        if ($orderNo !== '') {
            if (preg_match(self::ORDER_NO_PATTERN, $orderNo) !== 1) {
                throw new InvalidArgumentException('订单编号格式非法');
            }
            $clause .= ' AND order_no=?';
            $args[] = $orderNo;
        }
        $sellerCode = trim((string) ($filters['seller_code'] ?? ''));
        if ($sellerCode !== '') {
            if (mb_strlen($sellerCode) > 40) {
                throw new InvalidArgumentException('供应商编码最长 40 字符');
            }
            $clause .= ' AND seller_code=?';
            $args[] = $sellerCode;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            if (mb_strlen($q) > 60) {
                throw new InvalidArgumentException('查询词最长 60 字符');
            }
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $reasonExpr = $this->hasPlainReason() ? 'COALESCE(reason_plain,reason)' : 'reason';
            $clause .= " AND (case_no LIKE ? ESCAPE '!' OR order_no LIKE ? ESCAPE '!' OR seller_name LIKE ? ESCAPE '!' OR " . $reasonExpr . " LIKE ? ESCAPE '!')";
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
            $rows[] = $this->castCase($row);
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
     * 更新售后状态（乐观锁：version 必须匹配；不删除任何行）。
     *
     * @param array{from_status?:string,to_status:string,stamp?:string,refund_amount?:float|null} $change
     * @return array<string,mixed> 更新后的整行
     */
    public function updateStatus(string $caseNo, array $change): array
    {
        $current = $this->findCase($caseNo);
        if ($current === null) {
            throw new InvalidArgumentException('售后工单不存在');
        }
        $toStatus = strtolower(trim((string) ($change['to_status'] ?? '')));
        $fromStatus = strtolower(trim((string) ($change['from_status'] ?? ($current['status'] ?? ''))));
        if (!in_array($toStatus, AfterSalesCaseService::STATUSES, true)) {
            throw new InvalidArgumentException('目标状态非法');
        }
        if ($fromStatus !== (string) $current['status']) {
            throw new RuntimeException('售后状态已变化，请刷新后重试');
        }
        $stamp = strtolower(trim((string) ($change['stamp'] ?? '')));
        $now = date('Y-m-d H:i:s');
        $refundAmount = $current['refund_amount'];
        if (array_key_exists('refund_amount', $change) && $change['refund_amount'] !== null) {
            $refundAmount = round(max(0.0, (float) $change['refund_amount']), 2);
            if ($refundAmount > (float) $current['amount'] + 0.001) {
                throw new InvalidArgumentException('退款金额不能超过申请金额');
            }
        }
        $stamps = ['reviewed_at', 'approved_at', 'rejected_at', 'refunded_at', 'closed_at', 'cancelled_at'];
        $values = [];
        foreach ($stamps as $column) {
            $values[$column] = $stamp === str_replace('_at', '', $column) ? $now : ($current[$column] ?? null);
        }
        $stmt = $this->pdo->prepare(
            'UPDATE ' . self::TABLE . ' SET status=?,refund_amount=?,version=version+1,updated_at=?,'
            . 'reviewed_at=?,approved_at=?,rejected_at=?,refunded_at=?,closed_at=?,cancelled_at=? WHERE case_no=? AND version=?'
        );
        $stmt->execute([
            $toStatus,
            $refundAmount,
            $now,
            $values['reviewed_at'],
            $values['approved_at'],
            $values['rejected_at'],
            $values['refunded_at'],
            $values['closed_at'],
            $values['cancelled_at'],
            $caseNo,
            (int) $current['version'],
        ]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('售后状态更新冲突（乐观锁），请刷新后重试');
        }
        $fresh = $this->findCase($caseNo);
        if ($fresh === null) {
            throw new RuntimeException('售后状态更新后读取失败');
        }
        return $fresh;
    }

    /**
     * 追加状态事件（dedupe_key 幂等：重复写入返回既有行）。
     *
     * @param array{case_no:string,event_type:string,from_status?:string,to_status?:string,message?:string,actor?:string,dedupe_key?:string} $event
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
                'INSERT INTO ' . self::EVENT_TABLE . ' (case_no,event_type,from_status,to_status,message,actor,dedupe_key,occurred_at)'
                . ' VALUES (?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $normalized['case_no'],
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
            throw new RuntimeException('售后事件写入失败');
        }
        $row = $this->findEvent((string) $normalized['dedupe_key']);
        if ($row === null) {
            throw new RuntimeException('售后事件写入后读取失败');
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
     * 事件列表（按 case_no，keyset 游标，id DESC）。
     *
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listEvents(string $caseNo, ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
    {
        $caseNo = $this->validateCaseNo($caseNo);
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $args = [$caseNo];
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
            . ' WHERE case_no=?' . $clause . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castEvent($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 售后统计（按状态/类型计数 + 金额合计），供 API KPI 使用。
     *
     * @return array{total:int,by_status:array<string,int>,by_type:array<string,int>,amount_total:float,refunded_total:float,open_total:float}
     */
    public function summary(): array
    {
        $stmt = $this->pdo->query('SELECT status,type,COUNT(*) AS cnt,COALESCE(SUM(amount),0) AS amount,'
            . 'COALESCE(SUM(refund_amount),0) AS refunded FROM ' . self::TABLE . ' GROUP BY status,type');
        $byStatus = array_fill_keys(AfterSalesCaseService::STATUSES, 0);
        $byType = array_fill_keys(AfterSalesCaseService::TYPES, 0);
        $total = 0;
        $amountTotal = 0.0;
        $refundedTotal = 0.0;
        $openTotal = 0.0;
        foreach (($stmt === false ? [] : ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [])) as $row) {
            $cnt = (int) ($row['cnt'] ?? 0);
            $status = (string) ($row['status'] ?? '');
            $type = (string) ($row['type'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status] += $cnt;
            }
            if (array_key_exists($type, $byType)) {
                $byType[$type] += $cnt;
            }
            $total += $cnt;
            $amountTotal += (float) ($row['amount'] ?? 0);
            $refundedTotal += (float) ($row['refunded'] ?? 0);
            if (in_array($status, ['pending', 'reviewing', 'approved'], true)) {
                $openTotal += (float) ($row['amount'] ?? 0);
            }
        }
        return [
            'total' => $total,
            'by_status' => $byStatus,
            'by_type' => $byType,
            'amount_total' => round($amountTotal, 2),
            'refunded_total' => round($refundedTotal, 2),
            'open_total' => round($openTotal, 2),
        ];
    }

    public function countCases(): int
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
            'retention_days' => 1825,
            'note' => '售后工单与事件保留 5 年（消费者权益举证）；任何 DELETE 需人工确认（docs/DATABASE-DELETE-POLICY.md）',
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castCase(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'case_no' => (string) ($row['case_no'] ?? ''),
            'order_no' => (string) ($row['order_no'] ?? ''),
            'buyer_id' => (int) ($row['buyer_id'] ?? 0),
            'seller_code' => (string) ($row['seller_code'] ?? ''),
            'seller_name' => (string) ($row['seller_name'] ?? ''),
            'type' => (string) ($row['type'] ?? 'refund'),
            'reason_code' => (string) ($row['reason_code'] ?? 'other'),
            'reason' => (string) ($row['reason'] ?? ''),
            'status' => (string) ($row['status'] ?? 'pending'),
            'priority' => (string) ($row['priority'] ?? 'normal'),
            'qty' => round((float) ($row['qty'] ?? 1), 4),
            'amount' => round((float) ($row['amount'] ?? 0), 2),
            'refund_amount' => round((float) ($row['refund_amount'] ?? 0), 2),
            'currency' => (string) ($row['currency'] ?? 'CNY'),
            'dedupe_key' => $row['dedupe_key'] === null ? null : (string) $row['dedupe_key'],
            'version' => (int) ($row['version'] ?? 1),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'reviewed_at' => $row['reviewed_at'] === null ? null : (string) $row['reviewed_at'],
            'approved_at' => $row['approved_at'] === null ? null : (string) $row['approved_at'],
            'rejected_at' => $row['rejected_at'] === null ? null : (string) $row['rejected_at'],
            'refunded_at' => $row['refunded_at'] === null ? null : (string) $row['refunded_at'],
            'closed_at' => $row['closed_at'] === null ? null : (string) $row['closed_at'],
            'cancelled_at' => $row['cancelled_at'] === null ? null : (string) $row['cancelled_at'],
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castEvent(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'case_no' => (string) ($row['case_no'] ?? ''),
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
    private function validateCase(array $input): array
    {
        $caseNo = strtoupper(trim((string) ($input['case_no'] ?? '')));
        if ($caseNo === '') {
            throw new InvalidArgumentException('售后工单编号不能为空');
        }
        if (preg_match(self::CASE_NO_PATTERN, $caseNo) !== 1) {
            throw new InvalidArgumentException('售后工单编号格式非法（示例 AS-20261126-0001）');
        }
        $type = strtolower(trim((string) ($input['type'] ?? 'refund')));
        if (!in_array($type, AfterSalesCaseService::TYPES, true)) {
            throw new InvalidArgumentException('售后类型非法（return/refund/exchange/repair）');
        }
        $reasonCode = strtolower(trim((string) ($input['reason_code'] ?? 'other')));
        if (!in_array($reasonCode, AfterSalesCaseService::REASONS, true)) {
            throw new InvalidArgumentException('售后原因码非法');
        }
        $reason = trim((string) ($input['reason'] ?? ''));
        if (RichText::isRich($reason)) { $reason = RichText::sanitize($reason, 2000); }
        if (mb_strlen(RichText::plainText($reason), 'UTF-8') > 2000) {
            throw new InvalidArgumentException('问题描述最长 2000 字符');
        }
        $priority = strtolower(trim((string) ($input['priority'] ?? 'normal')));
        if (!in_array($priority, AfterSalesCaseService::PRIORITIES, true)) {
            throw new InvalidArgumentException('优先级非法（normal/high/urgent）');
        }
        $qty = (float) ($input['qty'] ?? 1);
        if (!is_finite($qty) || $qty <= 0.0 || $qty > 100000.0) {
            throw new InvalidArgumentException('售后数量必须大于 0 且不超过 100000');
        }
        $amount = (float) ($input['amount'] ?? 0);
        if (!is_finite($amount) || $amount <= 0.0 || $amount > self::MAX_AMOUNT) {
            throw new InvalidArgumentException('申请金额必须大于 0 且不超过 ' . self::MAX_AMOUNT);
        }
        $refunded = (float) ($input['refund_amount'] ?? 0);
        if (!is_finite($refunded) || $refunded < 0.0 || $refunded > $amount) {
            throw new InvalidArgumentException('退款金额必须在 0 与申请金额之间');
        }
        $currency = strtoupper(trim((string) ($input['currency'] ?? 'CNY')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('币种必须是 3 位大写字母');
        }
        $status = strtolower(trim((string) ($input['status'] ?? 'pending')));
        if (!in_array($status, AfterSalesCaseService::STATUSES, true)) {
            throw new InvalidArgumentException('售后状态非法');
        }
        $orderNo = strtoupper(trim((string) ($input['order_no'] ?? '')));
        if ($orderNo !== '' && preg_match(self::ORDER_NO_PATTERN, $orderNo) !== 1) {
            throw new InvalidArgumentException('订单编号格式非法');
        }
        $sellerCode = trim((string) ($input['seller_code'] ?? ''));
        if (mb_strlen($sellerCode) > 40) {
            throw new InvalidArgumentException('供应商编码最长 40 字符');
        }
        $sellerName = trim((string) ($input['seller_name'] ?? ''));
        if (mb_strlen($sellerName) > 120) {
            throw new InvalidArgumentException('供应商名称最长 120 字符');
        }
        $buyerId = (int) ($input['buyer_id'] ?? 0);
        if ($buyerId < 0) {
            throw new InvalidArgumentException('买家 ID 不能为负');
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
            'case_no' => $caseNo,
            'order_no' => $orderNo,
            'buyer_id' => $buyerId,
            'seller_code' => $sellerCode,
            'seller_name' => $sellerName,
            'type' => $type,
            'reason_code' => $reasonCode,
            'reason' => $reason,
            'status' => $status,
            'priority' => $priority,
            'qty' => round($qty, 4),
            'amount' => round($amount, 2),
            'refund_amount' => round($refunded, 2),
            'currency' => $currency,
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
        $caseNo = strtoupper(trim((string) ($event['case_no'] ?? '')));
        if (preg_match(self::CASE_NO_PATTERN, $caseNo) !== 1) {
            throw new InvalidArgumentException('事件售后工单编号格式非法');
        }
        $type = strtolower(trim((string) ($event['event_type'] ?? '')));
        if (!in_array($type, AfterSalesCaseService::EVENT_TYPES, true)) {
            throw new InvalidArgumentException('事件类型非法');
        }
        $from = strtolower(trim((string) ($event['from_status'] ?? '')));
        $to = strtolower(trim((string) ($event['to_status'] ?? '')));
        foreach ([$from, $to] as $candidate) {
            if ($candidate !== '' && !in_array($candidate, AfterSalesCaseService::STATUSES, true)) {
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
            $dedupeKey = $caseNo . ':' . $type . ':' . substr(sha1($from . '|' . $to . '|' . $message), 0, 12);
        }
        if (preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $dedupeKey) !== 1) {
            throw new InvalidArgumentException('事件 dedupe_key 格式非法');
        }
        return [
            'case_no' => $caseNo,
            'event_type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'message' => $message,
            'actor' => $actor,
            'dedupe_key' => $dedupeKey,
            'occurred_at' => (string) ($event['occurred_at'] ?? date('Y-m-d H:i:s')),
        ];
    }

    private function validateCaseNo(string $caseNo): string
    {
        $caseNo = strtoupper(trim($caseNo));
        if ($caseNo === '') {
            throw new InvalidArgumentException('售后工单编号不能为空');
        }
        if (preg_match(self::CASE_NO_PATTERN, $caseNo) !== 1) {
            throw new InvalidArgumentException('售后工单编号格式非法');
        }
        return $caseNo;
    }
}
