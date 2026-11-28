<?php
declare(strict_types=1);

/**
 * 结算分账仓储（M05 结算分账）：
 * - sc_trade_settlement：结算计划单头（plan_no 唯一幂等，dedupe_key 客户端幂等，keyset 游标分页）；
 * - sc_trade_settlement_event：状态流转事件（dedupe_key 幂等，按 plan_no 游标分页）。
 *
 * 约定：
 * - 非法参数一律抛 InvalidArgumentException，由 SettlementPlanService 转结构化错误；
 * - 仓储异常信息不携带 SQL，页面/API 只看到 code + message；
 * - 只新增行 / 更新状态，不删除数据：保留策略仅声明，清理需人工确认（docs/DATABASE-DELETE-POLICY.md）；
 * - 全部 SQL 使用参数绑定 + keyset 游标（禁止 LIMIT OFFSET 深分页）。
 */
final class PdoSettlementPlanRepository
{
    public const TABLE = 'sc_trade_settlement';
    public const EVENT_TABLE = 'sc_trade_settlement_event';
    public const MAX_LIMIT = 100;
    public const DEFAULT_LIMIT = 20;
    public const MAX_AMOUNT = 100000000000.0;
    public const PLAN_NO_PATTERN = '/^STL-[A-Z0-9-]{6,36}$/';
    public const DEDUPE_PATTERN = '/^[A-Za-z0-9._:-]{4,80}$/';
    public const ORDER_NO_PATTERN = '/^SO-[A-Z0-9-]{6,36}$/';
    public const CYCLES = ['T+1', 'T+7', 'T+30'];

    private const COLUMNS = 'id,plan_no,order_no,seller_code,seller_name,gross_amount,commission_amount,qc_amount,logistics_amount,'
        . 'refund_amount,seller_net,currency,status,cycle,dedupe_key,version,created_at,updated_at,submitted_at,approved_at,released_at,cancelled_at';
    private const EVENT_COLUMNS = 'id,plan_no,event_type,from_status,to_status,message,actor,dedupe_key,occurred_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 幂等创建结算计划：plan_no 或 dedupe_key 命中时返回既有行（created=false）。
     *
     * @param array<string,mixed> $input
     * @return array{id:int,plan_no:string,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function createPlan(array $input): array
    {
        $normalized = $this->validatePlan($input);
        $existing = $this->findPlan($normalized['plan_no']);
        if ($existing === null && $normalized['dedupe_key'] !== null) {
            $existing = $this->findByDedupeKey((string) $normalized['dedupe_key']);
        }
        if ($existing !== null) {
            return [
                'id' => (int) $existing['id'],
                'plan_no' => (string) $existing['plan_no'],
                'created' => false,
                'duplicate' => true,
                'row' => $existing,
            ];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::TABLE . ' (plan_no,order_no,seller_code,seller_name,gross_amount,commission_amount,'
                . 'qc_amount,logistics_amount,refund_amount,seller_net,currency,status,cycle,dedupe_key,version,'
                . 'created_at,updated_at,submitted_at,approved_at,released_at,cancelled_at)'
                . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?,NULL,NULL,NULL,NULL)'
            );
            $stmt->execute([
                $normalized['plan_no'],
                $normalized['order_no'],
                $normalized['seller_code'],
                $normalized['seller_name'],
                $normalized['gross_amount'],
                $normalized['commission_amount'],
                $normalized['qc_amount'],
                $normalized['logistics_amount'],
                $normalized['refund_amount'],
                $normalized['seller_net'],
                $normalized['currency'],
                $normalized['status'],
                $normalized['cycle'],
                $normalized['dedupe_key'],
                $normalized['created_at'],
                $normalized['updated_at'],
            ]);
        } catch (PDOException) {
            $again = $this->findPlan($normalized['plan_no']);
            if ($again === null && $normalized['dedupe_key'] !== null) {
                $again = $this->findByDedupeKey((string) $normalized['dedupe_key']);
            }
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'plan_no' => (string) $again['plan_no'], 'created' => false, 'duplicate' => true, 'row' => $again];
            }
            throw new RuntimeException('结算计划写入失败');
        }
        $row = $this->findPlan($normalized['plan_no']);
        if ($row === null) {
            throw new RuntimeException('结算计划写入后读取失败');
        }
        return ['id' => (int) $row['id'], 'plan_no' => (string) $row['plan_no'], 'created' => true, 'duplicate' => false, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function findPlan(string $planNo): ?array
    {
        $planNo = $this->validatePlanNo($planNo);
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE plan_no=? LIMIT 1');
        $stmt->execute([$planNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castPlan($row) : null;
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
        return is_array($row) ? $this->castPlan($row) : null;
    }

    /**
     * 结算计划列表（keyset 游标 + status/cycle/order_no/seller_code/关键词过滤）。
     *
     * @param array{status?:string,cycle?:string,order_no?:string,seller_code?:string,q?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listPlans(array $filters = [], ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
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
            if (!in_array($status, SettlementPlanService::STATUSES, true)) {
                throw new InvalidArgumentException('结算状态非法');
            }
            $clause .= ' AND status=?';
            $args[] = $status;
        }
        $cycle = strtoupper(trim((string) ($filters['cycle'] ?? '')));
        if ($cycle !== '') {
            if (!in_array($cycle, self::CYCLES, true)) {
                throw new InvalidArgumentException('结算周期非法');
            }
            $clause .= ' AND cycle=?';
            $args[] = $cycle;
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
            $clause .= " AND (plan_no LIKE ? ESCAPE '!' OR order_no LIKE ? ESCAPE '!' OR seller_name LIKE ? ESCAPE '!')";
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE 1=1' . $clause
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castPlan($row);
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
     * 更新结算状态（乐观锁：version 必须匹配；不删除任何行）。
     *
     * @param array{from_status?:string,to_status:string,stamp?:string} $change
     * @return array<string,mixed> 更新后的整行
     */
    public function updateStatus(string $planNo, array $change): array
    {
        $current = $this->findPlan($planNo);
        if ($current === null) {
            throw new InvalidArgumentException('结算计划不存在');
        }
        $toStatus = strtolower(trim((string) ($change['to_status'] ?? '')));
        $fromStatus = strtolower(trim((string) ($change['from_status'] ?? ($current['status'] ?? ''))));
        if (!in_array($toStatus, SettlementPlanService::STATUSES, true)) {
            throw new InvalidArgumentException('目标状态非法');
        }
        if ($fromStatus !== (string) $current['status']) {
            throw new RuntimeException('结算状态已变化，请刷新后重试');
        }
        $stamp = strtolower(trim((string) ($change['stamp'] ?? '')));
        $now = date('Y-m-d H:i:s');
        $stamps = ['submitted_at', 'approved_at', 'released_at', 'cancelled_at'];
        $values = [];
        foreach ($stamps as $column) {
            $values[$column] = $stamp === str_replace('_at', '', $column) ? $now : ($current[$column] ?? null);
        }
        $stmt = $this->pdo->prepare(
            'UPDATE ' . self::TABLE . ' SET status=?,version=version+1,updated_at=?,'
            . 'submitted_at=?,approved_at=?,released_at=?,cancelled_at=? WHERE plan_no=? AND version=?'
        );
        $stmt->execute([
            $toStatus,
            $now,
            $values['submitted_at'],
            $values['approved_at'],
            $values['released_at'],
            $values['cancelled_at'],
            $planNo,
            (int) $current['version'],
        ]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('结算状态更新冲突（乐观锁），请刷新后重试');
        }
        $fresh = $this->findPlan($planNo);
        if ($fresh === null) {
            throw new RuntimeException('结算状态更新后读取失败');
        }
        return $fresh;
    }

    /**
     * 追加状态事件（dedupe_key 幂等：重复写入返回既有行）。
     *
     * @param array{plan_no:string,event_type:string,from_status?:string,to_status?:string,message?:string,actor?:string,dedupe_key?:string} $event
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
                'INSERT INTO ' . self::EVENT_TABLE . ' (plan_no,event_type,from_status,to_status,message,actor,dedupe_key,occurred_at)'
                . ' VALUES (?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $normalized['plan_no'],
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
            throw new RuntimeException('结算事件写入失败');
        }
        $row = $this->findEvent((string) $normalized['dedupe_key']);
        if ($row === null) {
            throw new RuntimeException('结算事件写入后读取失败');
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
     * 事件列表（按 plan_no，keyset 游标，id DESC）。
     *
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listEvents(string $planNo, ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
    {
        $planNo = $this->validatePlanNo($planNo);
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $args = [$planNo];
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
            . ' WHERE plan_no=?' . $clause . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castEvent($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 结算统计（按状态/周期计数 + 金额合计），供 API KPI 使用。
     *
     * @return array{total:int,by_status:array<string,int>,by_cycle:array<string,int>,gross_total:float,net_total:float,released_total:float}
     */
    public function summary(): array
    {
        $stmt = $this->pdo->query('SELECT status,cycle,COUNT(*) AS cnt,COALESCE(SUM(gross_amount),0) AS gross,'
            . 'COALESCE(SUM(seller_net),0) AS net FROM ' . self::TABLE . ' GROUP BY status,cycle');
        $byStatus = array_fill_keys(SettlementPlanService::STATUSES, 0);
        $byCycle = array_fill_keys(self::CYCLES, 0);
        $total = 0;
        $grossTotal = 0.0;
        $netTotal = 0.0;
        $releasedTotal = 0.0;
        foreach (($stmt === false ? [] : ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [])) as $row) {
            $cnt = (int) ($row['cnt'] ?? 0);
            $status = (string) ($row['status'] ?? '');
            $cycle = (string) ($row['cycle'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status] += $cnt;
            }
            if (array_key_exists($cycle, $byCycle)) {
                $byCycle[$cycle] += $cnt;
            }
            $total += $cnt;
            $grossTotal += (float) ($row['gross'] ?? 0);
            $netTotal += (float) ($row['net'] ?? 0);
            if ($status === 'released') {
                $releasedTotal += (float) ($row['net'] ?? 0);
            }
        }
        return [
            'total' => $total,
            'by_status' => $byStatus,
            'by_cycle' => $byCycle,
            'gross_total' => round($grossTotal, 2),
            'net_total' => round($netTotal, 2),
            'released_total' => round($releasedTotal, 2),
        ];
    }

    public function countPlans(): int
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
            'note' => '结算计划与事件保留 10 年（财务审计）；任何 DELETE 需人工确认（docs/DATABASE-DELETE-POLICY.md）',
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castPlan(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'plan_no' => (string) ($row['plan_no'] ?? ''),
            'order_no' => (string) ($row['order_no'] ?? ''),
            'seller_code' => (string) ($row['seller_code'] ?? ''),
            'seller_name' => (string) ($row['seller_name'] ?? ''),
            'gross_amount' => round((float) ($row['gross_amount'] ?? 0), 2),
            'commission_amount' => round((float) ($row['commission_amount'] ?? 0), 2),
            'qc_amount' => round((float) ($row['qc_amount'] ?? 0), 2),
            'logistics_amount' => round((float) ($row['logistics_amount'] ?? 0), 2),
            'refund_amount' => round((float) ($row['refund_amount'] ?? 0), 2),
            'seller_net' => round((float) ($row['seller_net'] ?? 0), 2),
            'currency' => (string) ($row['currency'] ?? 'CNY'),
            'status' => (string) ($row['status'] ?? 'draft'),
            'cycle' => (string) ($row['cycle'] ?? 'T+1'),
            'dedupe_key' => $row['dedupe_key'] === null ? null : (string) $row['dedupe_key'],
            'version' => (int) ($row['version'] ?? 1),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'submitted_at' => $row['submitted_at'] === null ? null : (string) $row['submitted_at'],
            'approved_at' => $row['approved_at'] === null ? null : (string) $row['approved_at'],
            'released_at' => $row['released_at'] === null ? null : (string) $row['released_at'],
            'cancelled_at' => $row['cancelled_at'] === null ? null : (string) $row['cancelled_at'],
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castEvent(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'plan_no' => (string) ($row['plan_no'] ?? ''),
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
    private function validatePlan(array $input): array
    {
        $planNo = strtoupper(trim((string) ($input['plan_no'] ?? '')));
        if ($planNo === '') {
            throw new InvalidArgumentException('结算计划编号不能为空');
        }
        if (preg_match(self::PLAN_NO_PATTERN, $planNo) !== 1) {
            throw new InvalidArgumentException('结算计划编号格式非法（示例 STL-20261126-0001）');
        }
        $gross = (float) ($input['gross_amount'] ?? 0);
        if (!is_finite($gross) || $gross <= 0.0 || $gross > self::MAX_AMOUNT) {
            throw new InvalidArgumentException('结算总额必须大于 0 且不超过 ' . self::MAX_AMOUNT);
        }
        $deductions = [];
        foreach (['commission_amount', 'qc_amount', 'logistics_amount', 'refund_amount'] as $field) {
            $value = (float) ($input[$field] ?? 0);
            if (!is_finite($value) || $value < 0.0) {
                throw new InvalidArgumentException($field . ' 必须为非负数');
            }
            $deductions[$field] = round($value, 2);
        }
        $net = round($gross - $deductions['commission_amount'] - $deductions['qc_amount'] - $deductions['logistics_amount'] - $deductions['refund_amount'], 2);
        if ($net < 0.0) {
            throw new InvalidArgumentException('扣减合计不能超过结算总额（卖家净额不能为负）');
        }
        $currency = strtoupper(trim((string) ($input['currency'] ?? 'CNY')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('币种必须是 3 位大写字母');
        }
        $status = strtolower(trim((string) ($input['status'] ?? 'draft')));
        if (!in_array($status, SettlementPlanService::STATUSES, true)) {
            throw new InvalidArgumentException('结算状态非法');
        }
        $cycle = strtoupper(trim((string) ($input['cycle'] ?? 'T+1')));
        if (!in_array($cycle, self::CYCLES, true)) {
            throw new InvalidArgumentException('结算周期非法（T+1/T+7/T+30）');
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
            'plan_no' => $planNo,
            'order_no' => $orderNo,
            'seller_code' => $sellerCode,
            'seller_name' => $sellerName,
            'gross_amount' => round($gross, 2),
            'commission_amount' => $deductions['commission_amount'],
            'qc_amount' => $deductions['qc_amount'],
            'logistics_amount' => $deductions['logistics_amount'],
            'refund_amount' => $deductions['refund_amount'],
            'seller_net' => $net,
            'currency' => $currency,
            'status' => $status,
            'cycle' => $cycle,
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
        $planNo = strtoupper(trim((string) ($event['plan_no'] ?? '')));
        if (preg_match(self::PLAN_NO_PATTERN, $planNo) !== 1) {
            throw new InvalidArgumentException('事件结算计划编号格式非法');
        }
        $type = strtolower(trim((string) ($event['event_type'] ?? '')));
        if (!in_array($type, SettlementPlanService::EVENT_TYPES, true)) {
            throw new InvalidArgumentException('事件类型非法');
        }
        $from = strtolower(trim((string) ($event['from_status'] ?? '')));
        $to = strtolower(trim((string) ($event['to_status'] ?? '')));
        foreach ([$from, $to] as $candidate) {
            if ($candidate !== '' && !in_array($candidate, SettlementPlanService::STATUSES, true)) {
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
            $dedupeKey = $planNo . ':' . $type . ':' . substr(sha1($from . '|' . $to . '|' . $message), 0, 12);
        }
        if (preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $dedupeKey) !== 1) {
            throw new InvalidArgumentException('事件 dedupe_key 格式非法');
        }
        return [
            'plan_no' => $planNo,
            'event_type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'message' => $message,
            'actor' => $actor,
            'dedupe_key' => $dedupeKey,
            'occurred_at' => (string) ($event['occurred_at'] ?? date('Y-m-d H:i:s')),
        ];
    }

    private function validatePlanNo(string $planNo): string
    {
        $planNo = strtoupper(trim($planNo));
        if ($planNo === '') {
            throw new InvalidArgumentException('结算计划编号不能为空');
        }
        if (preg_match(self::PLAN_NO_PATTERN, $planNo) !== 1) {
            throw new InvalidArgumentException('结算计划编号格式非法');
        }
        return $planNo;
    }
}
