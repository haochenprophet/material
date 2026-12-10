<?php
declare(strict_types=1);

/**
 * 支付意图仓储（M05 支付）：
 * - sc_trade_payment：支付单（payment_no 唯一幂等，idempotency_key 客户端幂等，keyset 游标分页）；
 * - sc_trade_payment_event：状态流转事件（dedupe_key 幂等，按 payment_no 游标分页）。
 *
 * 约定：
 * - 非法参数一律抛 InvalidArgumentException，由 PaymentIntentService 转结构化错误；
 * - 仓储异常信息不携带 SQL，页面/API 只看到 code + message；
 * - 只新增行 / 更新状态，不删除数据：保留策略仅声明，清理需人工确认（docs/DATABASE-DELETE-POLICY.md）；
 * - 全部 SQL 使用参数绑定 + keyset 游标（禁止 LIMIT OFFSET 深分页）。
 */
final class PdoPaymentIntentRepository
{
    public const TABLE = 'sc_trade_payment';
    public const EVENT_TABLE = 'sc_trade_payment_event';
    public const MAX_LIMIT = 100;
    public const DEFAULT_LIMIT = 20;
    public const MAX_AMOUNT = 100000000000.0;
    public const PAYMENT_NO_PATTERN = '/^PAY-[A-Z0-9-]{6,36}$/';
    public const IDEM_PATTERN = '/^[A-Za-z0-9._:-]{4,80}$/';
    public const ORDER_NO_PATTERN = '/^SO-[A-Z0-9-]{6,36}$/';
    public const CHANNELS = ['sandbox', 'wechat', 'alipay', 'unionpay'];

    private const COLUMNS = 'id,payment_no,order_no,buyer_id,channel,amount,currency,status,idempotency_key,external_ref,'
        . 'failure_reason,refunded_amount,note,version,created_at,updated_at,authorized_at,captured_at,failed_at,refunded_at,cancelled_at';
    private const EVENT_COLUMNS = 'id,payment_no,event_type,from_status,to_status,message,actor,dedupe_key,occurred_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 幂等创建支付意图：payment_no 或 idempotency_key 命中时返回既有行（created=false）。
     *
     * @param array<string,mixed> $input
     * @return array{id:int,payment_no:string,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function createPayment(array $input): array
    {
        $normalized = $this->validatePayment($input);
        $existing = $this->findPayment($normalized['payment_no']);
        if ($existing === null && $normalized['idempotency_key'] !== null) {
            $existing = $this->findByIdempotencyKey((string) $normalized['idempotency_key']);
        }
        if ($existing !== null) {
            return [
                'id' => (int) $existing['id'],
                'payment_no' => (string) $existing['payment_no'],
                'created' => false,
                'duplicate' => true,
                'row' => $existing,
            ];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::TABLE . ' (payment_no,order_no,buyer_id,channel,amount,currency,status,idempotency_key,'
                . 'external_ref,failure_reason,refunded_amount,note,version,created_at,updated_at,'
                . 'authorized_at,captured_at,failed_at,refunded_at,cancelled_at)'
                . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1,?,?,NULL,NULL,NULL,NULL,NULL)'
            );
            $stmt->execute([
                $normalized['payment_no'],
                $normalized['order_no'],
                $normalized['buyer_id'],
                $normalized['channel'],
                $normalized['amount'],
                $normalized['currency'],
                $normalized['status'],
                $normalized['idempotency_key'],
                $normalized['external_ref'],
                $normalized['failure_reason'],
                $normalized['refunded_amount'],
                $normalized['note'],
                $normalized['created_at'],
                $normalized['updated_at'],
            ]);
        } catch (PDOException) {
            $again = $this->findPayment($normalized['payment_no']);
            if ($again === null && $normalized['idempotency_key'] !== null) {
                $again = $this->findByIdempotencyKey((string) $normalized['idempotency_key']);
            }
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'payment_no' => (string) $again['payment_no'], 'created' => false, 'duplicate' => true, 'row' => $again];
            }
            throw new RuntimeException('支付单写入失败');
        }
        $row = $this->findPayment($normalized['payment_no']);
        if ($row === null) {
            throw new RuntimeException('支付单写入后读取失败');
        }
        return ['id' => (int) $row['id'], 'payment_no' => (string) $row['payment_no'], 'created' => true, 'duplicate' => false, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function findPayment(string $paymentNo): ?array
    {
        $paymentNo = $this->validatePaymentNo($paymentNo);
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE payment_no=? LIMIT 1');
        $stmt->execute([$paymentNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castPayment($row) : null;
    }

    /** @return array<string,mixed>|null */
    public function findByIdempotencyKey(string $idempotencyKey): ?array
    {
        if (preg_match(self::IDEM_PATTERN, $idempotencyKey) !== 1) {
            throw new InvalidArgumentException('idempotency_key 格式非法');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE idempotency_key=? LIMIT 1');
        $stmt->execute([$idempotencyKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castPayment($row) : null;
    }

    /**
     * 支付单列表（keyset 游标 + status/channel/order_no/buyer_id 过滤）。
     *
     * @param array{status?:string,channel?:string,order_no?:string,buyer_id?:int} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listPayments(array $filters = [], ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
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
            if (!in_array($status, PaymentIntentService::STATUSES, true)) {
                throw new InvalidArgumentException('支付状态非法');
            }
            $clause .= ' AND status=?';
            $args[] = $status;
        }
        $channel = strtolower(trim((string) ($filters['channel'] ?? '')));
        if ($channel !== '') {
            if (!in_array($channel, self::CHANNELS, true)) {
                throw new InvalidArgumentException('支付渠道非法');
            }
            $clause .= ' AND channel=?';
            $args[] = $channel;
        }
        $orderNo = strtoupper(trim((string) ($filters['order_no'] ?? '')));
        if ($orderNo !== '') {
            if (preg_match(self::ORDER_NO_PATTERN, $orderNo) !== 1) {
                throw new InvalidArgumentException('订单编号格式非法');
            }
            $clause .= ' AND order_no=?';
            $args[] = $orderNo;
        }
        if (array_key_exists('buyer_id', $filters) && $filters['buyer_id'] !== null && $filters['buyer_id'] !== '') {
            $buyerId = (int) $filters['buyer_id'];
            if ($buyerId < 0) {
                throw new InvalidArgumentException('buyer_id 必须为非负整数');
            }
            $clause .= ' AND buyer_id=?';
            $args[] = $buyerId;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE 1=1' . $clause
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castPayment($row);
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
     * 更新支付状态（乐观锁：version 必须匹配；不删除任何行）。
     *
     * @param array{from_status?:string,to_status:string,stamp?:string,external_ref?:string,failure_reason?:string,refunded_amount?:float} $change
     * @return array<string,mixed> 更新后的整行
     */
    public function updateStatus(string $paymentNo, array $change): array
    {
        $current = $this->findPayment($paymentNo);
        if ($current === null) {
            throw new InvalidArgumentException('支付单不存在');
        }
        $toStatus = strtolower(trim((string) ($change['to_status'] ?? '')));
        $fromStatus = strtolower(trim((string) ($change['from_status'] ?? ($current['status'] ?? ''))));
        if (!in_array($toStatus, PaymentIntentService::STATUSES, true)) {
            throw new InvalidArgumentException('目标状态非法');
        }
        if ($fromStatus !== (string) $current['status']) {
            throw new RuntimeException('支付状态已变化，请刷新后重试');
        }
        $stamp = strtolower(trim((string) ($change['stamp'] ?? '')));
        $now = date('Y-m-d H:i:s');
        $stamps = ['authorized_at', 'captured_at', 'failed_at', 'refunded_at', 'cancelled_at'];
        $values = [];
        foreach ($stamps as $column) {
            $values[$column] = $stamp === str_replace('_at', '', $column) ? $now : ($current[$column] ?? null);
        }
        $externalRef = trim((string) ($change['external_ref'] ?? ($current['external_ref'] ?? '')));
        $failureReason = trim((string) ($change['failure_reason'] ?? ($current['failure_reason'] ?? '')));
        $refunded = (float) ($change['refunded_amount'] ?? ($current['refunded_amount'] ?? 0));
        if (mb_strlen($externalRef) > 80) {
            throw new InvalidArgumentException('渠道流水号最长 80 字符');
        }
        if (mb_strlen($failureReason) > 255) {
            throw new InvalidArgumentException('失败原因最长 255 字符');
        }
        if (!is_finite($refunded) || $refunded < 0) {
            throw new InvalidArgumentException('退款金额必须为非负数');
        }
        $stmt = $this->pdo->prepare(
            'UPDATE ' . self::TABLE . ' SET status=?,version=version+1,updated_at=?,'
            . 'authorized_at=?,captured_at=?,failed_at=?,refunded_at=?,cancelled_at=?,external_ref=?,failure_reason=?,refunded_amount=?'
            . ' WHERE payment_no=? AND version=?'
        );
        $stmt->execute([
            $toStatus,
            $now,
            $values['authorized_at'],
            $values['captured_at'],
            $values['failed_at'],
            $values['refunded_at'],
            $values['cancelled_at'],
            $externalRef,
            $failureReason,
            round($refunded, 2),
            $paymentNo,
            (int) $current['version'],
        ]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('支付状态更新冲突（乐观锁），请刷新后重试');
        }
        $fresh = $this->findPayment($paymentNo);
        if ($fresh === null) {
            throw new RuntimeException('支付状态更新后读取失败');
        }
        return $fresh;
    }

    /**
     * 追加状态事件（dedupe_key 幂等：重复写入返回既有行）。
     *
     * @param array{payment_no:string,event_type:string,from_status?:string,to_status?:string,message?:string,actor?:string,dedupe_key?:string} $event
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
                'INSERT INTO ' . self::EVENT_TABLE . ' (payment_no,event_type,from_status,to_status,message,actor,dedupe_key,occurred_at)'
                . ' VALUES (?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $normalized['payment_no'],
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
            throw new RuntimeException('支付事件写入失败');
        }
        $row = $this->findEvent((string) $normalized['dedupe_key']);
        if ($row === null) {
            throw new RuntimeException('支付事件写入后读取失败');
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
     * 事件列表（按 payment_no，keyset 游标，id DESC）。
     *
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listEvents(string $paymentNo, ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
    {
        $paymentNo = $this->validatePaymentNo($paymentNo);
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $args = [$paymentNo];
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
            . ' WHERE payment_no=?' . $clause . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castEvent($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 支付统计（按状态/渠道计数 + 金额合计），供看板 KPI 使用。
     *
     * @return array{total:int,by_status:array<string,int>,by_channel:array<string,int>,amount_total:float,captured_amount:float,refunded_amount:float,open_amount:float}
     */
    public function summary(?int $buyerId = null): array
    {
        $sql = 'SELECT status,channel,COUNT(*) AS cnt,COALESCE(SUM(amount),0) AS amount,'
            . 'COALESCE(SUM(refunded_amount),0) AS refunded FROM ' . self::TABLE;
        if ($buyerId !== null && $buyerId > 0) {
            $stmt = $this->pdo->prepare($sql . ' WHERE buyer_id=? GROUP BY status,channel');
            $stmt->execute([$buyerId]);
        } else {
            $stmt = $this->pdo->query($sql . ' GROUP BY status,channel');
        }
        $byStatus = array_fill_keys(PaymentIntentService::STATUSES, 0);
        $byChannel = array_fill_keys(self::CHANNELS, 0);
        $total = 0;
        $amountTotal = 0.0;
        $capturedAmount = 0.0;
        $refundedAmount = 0.0;
        $openAmount = 0.0;
        foreach (($stmt === false ? [] : ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [])) as $row) {
            $cnt = (int) ($row['cnt'] ?? 0);
            $status = (string) ($row['status'] ?? '');
            $channel = (string) ($row['channel'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status] += $cnt;
            }
            if (array_key_exists($channel, $byChannel)) {
                $byChannel[$channel] += $cnt;
            }
            $total += $cnt;
            $amount = (float) ($row['amount'] ?? 0);
            $amountTotal += $amount;
            if (in_array($status, ['captured', 'refunded'], true)) {
                $capturedAmount += $amount;
            }
            $refundedAmount += (float) ($row['refunded'] ?? 0);
            if (in_array($status, ['created', 'authorized'], true)) {
                $openAmount += $amount;
            }
        }
        return [
            'total' => $total,
            'by_status' => $byStatus,
            'by_channel' => $byChannel,
            'amount_total' => round($amountTotal, 2),
            'captured_amount' => round($capturedAmount, 2),
            'refunded_amount' => round($refundedAmount, 2),
            'open_amount' => round($openAmount, 2),
        ];
    }

    public function countPayments(): int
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
            'retention_days' => 3650,
            'note' => '支付单与事件保留 10 年（资金审计）；任何 DELETE 需人工确认（docs/DATABASE-DELETE-POLICY.md）',
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castPayment(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'payment_no' => (string) ($row['payment_no'] ?? ''),
            'order_no' => (string) ($row['order_no'] ?? ''),
            'buyer_id' => (int) ($row['buyer_id'] ?? 0),
            'channel' => (string) ($row['channel'] ?? 'sandbox'),
            'amount' => round((float) ($row['amount'] ?? 0), 2),
            'currency' => (string) ($row['currency'] ?? 'CNY'),
            'status' => (string) ($row['status'] ?? 'created'),
            'idempotency_key' => $row['idempotency_key'] === null ? null : (string) $row['idempotency_key'],
            'external_ref' => (string) ($row['external_ref'] ?? ''),
            'failure_reason' => (string) ($row['failure_reason'] ?? ''),
            'refunded_amount' => round((float) ($row['refunded_amount'] ?? 0), 2),
            'note' => RichText::plainText((string) ($row['note'] ?? '')),
            'version' => (int) ($row['version'] ?? 1),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'authorized_at' => $row['authorized_at'] === null ? null : (string) $row['authorized_at'],
            'captured_at' => $row['captured_at'] === null ? null : (string) $row['captured_at'],
            'failed_at' => $row['failed_at'] === null ? null : (string) $row['failed_at'],
            'refunded_at' => $row['refunded_at'] === null ? null : (string) $row['refunded_at'],
            'cancelled_at' => $row['cancelled_at'] === null ? null : (string) $row['cancelled_at'],
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castEvent(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'payment_no' => (string) ($row['payment_no'] ?? ''),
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
    private function validatePayment(array $input): array
    {
        $paymentNo = strtoupper(trim((string) ($input['payment_no'] ?? '')));
        if ($paymentNo === '') {
            throw new InvalidArgumentException('支付单号不能为空');
        }
        if (preg_match(self::PAYMENT_NO_PATTERN, $paymentNo) !== 1) {
            throw new InvalidArgumentException('支付单号格式非法（示例 PAY-20261126-0001）');
        }
        $amount = (float) ($input['amount'] ?? 0);
        if (!is_finite($amount) || $amount <= 0.0 || $amount > self::MAX_AMOUNT) {
            throw new InvalidArgumentException('支付金额必须大于 0 且不超过 ' . self::MAX_AMOUNT);
        }
        $currency = strtoupper(trim((string) ($input['currency'] ?? 'CNY')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('币种必须是 3 位大写字母');
        }
        $status = strtolower(trim((string) ($input['status'] ?? 'created')));
        if (!in_array($status, PaymentIntentService::STATUSES, true)) {
            throw new InvalidArgumentException('支付状态非法');
        }
        $channel = strtolower(trim((string) ($input['channel'] ?? 'sandbox')));
        if (!in_array($channel, self::CHANNELS, true)) {
            throw new InvalidArgumentException('支付渠道非法');
        }
        $buyerId = (int) ($input['buyer_id'] ?? 0);
        if ($buyerId < 0) {
            throw new InvalidArgumentException('buyer_id 必须为非负整数');
        }
        $orderNo = strtoupper(trim((string) ($input['order_no'] ?? '')));
        if ($orderNo !== '' && preg_match(self::ORDER_NO_PATTERN, $orderNo) !== 1) {
            throw new InvalidArgumentException('订单编号格式非法');
        }
        $idem = $input['idempotency_key'] ?? null;
        if ($idem !== null && $idem !== '') {
            $idem = trim((string) $idem);
            if (preg_match(self::IDEM_PATTERN, $idem) !== 1) {
                throw new InvalidArgumentException('idempotency_key 格式非法');
            }
        } else {
            $idem = null;
        }
        $externalRef = trim((string) ($input['external_ref'] ?? ''));
        if (mb_strlen($externalRef) > 80) {
            throw new InvalidArgumentException('渠道流水号最长 80 字符');
        }
        $failureReason = trim((string) ($input['failure_reason'] ?? ''));
        if (mb_strlen($failureReason) > 255) {
            throw new InvalidArgumentException('失败原因最长 255 字符');
        }
        $refunded = (float) ($input['refunded_amount'] ?? 0);
        if (!is_finite($refunded) || $refunded < 0 || $refunded > $amount) {
            throw new InvalidArgumentException('退款金额必须在 0 与支付金额之间');
        }
        $note = trim((string) ($input['note'] ?? ''));
        if (RichText::isRich($note)) {
            $note = RichText::sanitize($note, 500);
            if (mb_strlen($note) > 500) { $note = mb_substr(RichText::plainText($note), 0, 500); }
        }
        if (mb_strlen($note) > 500) {
            throw new InvalidArgumentException('备注最长 500 字符');
        }
        $now = date('Y-m-d H:i:s');
        return [
            'payment_no' => $paymentNo,
            'order_no' => $orderNo,
            'buyer_id' => $buyerId,
            'channel' => $channel,
            'amount' => $amount,
            'currency' => $currency,
            'status' => $status,
            'idempotency_key' => $idem,
            'external_ref' => $externalRef,
            'failure_reason' => $failureReason,
            'refunded_amount' => round($refunded, 2),
            'note' => $note,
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
        $paymentNo = strtoupper(trim((string) ($event['payment_no'] ?? '')));
        if (preg_match(self::PAYMENT_NO_PATTERN, $paymentNo) !== 1) {
            throw new InvalidArgumentException('事件支付单号格式非法');
        }
        $type = strtolower(trim((string) ($event['event_type'] ?? '')));
        if (!in_array($type, PaymentIntentService::EVENT_TYPES, true)) {
            throw new InvalidArgumentException('事件类型非法');
        }
        $from = strtolower(trim((string) ($event['from_status'] ?? '')));
        $to = strtolower(trim((string) ($event['to_status'] ?? '')));
        foreach ([$from, $to] as $candidate) {
            if ($candidate !== '' && !in_array($candidate, PaymentIntentService::STATUSES, true)) {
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
            $dedupeKey = $paymentNo . ':' . $type . ':' . substr(sha1($from . '|' . $to . '|' . $message), 0, 12);
        }
        if (preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $dedupeKey) !== 1) {
            throw new InvalidArgumentException('事件 dedupe_key 格式非法');
        }
        return [
            'payment_no' => $paymentNo,
            'event_type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'message' => $message,
            'actor' => $actor,
            'dedupe_key' => $dedupeKey,
            'occurred_at' => (string) ($event['occurred_at'] ?? date('Y-m-d H:i:s')),
        ];
    }

    private function validatePaymentNo(string $paymentNo): string
    {
        $paymentNo = strtoupper(trim($paymentNo));
        if ($paymentNo === '') {
            throw new InvalidArgumentException('支付单号不能为空');
        }
        if (preg_match(self::PAYMENT_NO_PATTERN, $paymentNo) !== 1) {
            throw new InvalidArgumentException('支付单号格式非法');
        }
        return $paymentNo;
    }
}
