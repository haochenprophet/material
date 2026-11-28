<?php
declare(strict_types=1);

/**
 * 采购需求仓储（M05 F01）：
 * - sc_purchase_requirement：需求单头（req_no 唯一幂等，dedupe_key 客户端幂等，游标分页）；
 * - sc_purchase_requirement_event：状态流转事件（dedupe_key 幂等，按 req_no 游标分页）。
 *
 * 约定：
 * - 非法参数一律抛 InvalidArgumentException，由领域服务（PurchaseRequirementService）转结构化错误；
 * - 仓储异常信息不携带 SQL，页面/API 只看到 code + message；
 * - 只新增行 / 更新状态，不删除数据：保留策略仅声明，清理需人工确认（docs/DATABASE-DELETE-POLICY.md）；
 * - 全部 SQL 使用参数绑定 + keyset 游标（禁止 LIMIT OFFSET 深分页）。
 */
final class PdoPurchaseRequirementRepository
{
    public const TABLE = 'sc_purchase_requirement';
    public const EVENT_TABLE = 'sc_purchase_requirement_event';
    public const MAX_LIMIT = 100;
    public const DEFAULT_LIMIT = 20;
    public const MAX_QTY = 1000000000.0;
    public const MAX_TARGET_PRICE = 10000000.0;
    public const REQ_NO_PATTERN = '/^[A-Z]{2,6}-[A-Z0-9-]{4,32}$/';
    public const DEDUPE_PATTERN = '/^[A-Za-z0-9._:-]{4,80}$/';
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    private const COLUMNS = 'id,req_no,buyer_id,title,category,qty,unit,target_price,currency,priority,status,'
        . 'deadline,need_date,owner,note,dedupe_key,version,created_at,updated_at,submitted_at,decided_at,closed_at';
    private const EVENT_COLUMNS = 'id,req_no,event_type,from_status,to_status,message,actor,dedupe_key,occurred_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 幂等创建采购需求：req_no 或 dedupe_key 命中时返回既有行（created=false）。
     *
     * @param array<string,mixed> $input
     * @return array{id:int,req_no:string,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function createRequirement(array $input): array
    {
        $normalized = $this->validateRequirement($input);
        $existing = $this->findRequirement($normalized['req_no']);
        if ($existing === null && $normalized['dedupe_key'] !== null) {
            $existing = $this->findByDedupeKey((string) $normalized['dedupe_key']);
        }
        if ($existing !== null) {
            return [
                'id' => (int) $existing['id'],
                'req_no' => (string) $existing['req_no'],
                'created' => false,
                'duplicate' => true,
                'row' => $existing,
            ];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::TABLE . ' (req_no,buyer_id,title,category,qty,unit,target_price,currency,priority,status,'
                . 'deadline,need_date,owner,note,dedupe_key,version,created_at,updated_at,submitted_at,decided_at,closed_at)'
                . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $normalized['req_no'],
                $normalized['buyer_id'],
                $normalized['title'],
                $normalized['category'],
                $normalized['qty'],
                $normalized['unit'],
                $normalized['target_price'],
                $normalized['currency'],
                $normalized['priority'],
                $normalized['status'],
                $normalized['deadline'],
                $normalized['need_date'],
                $normalized['owner'],
                $normalized['note'],
                $normalized['dedupe_key'],
                1,
                $normalized['created_at'],
                $normalized['updated_at'],
                null,
                null,
                null,
            ]);
        } catch (PDOException) {
            // 并发唯一键冲突：按幂等语义回读既有行
            $again = $this->findRequirement($normalized['req_no']);
            if ($again === null && $normalized['dedupe_key'] !== null) {
                $again = $this->findByDedupeKey((string) $normalized['dedupe_key']);
            }
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'req_no' => (string) $again['req_no'], 'created' => false, 'duplicate' => true, 'row' => $again];
            }
            throw new RuntimeException('采购需求写入失败');
        }
        $row = $this->findRequirement($normalized['req_no']);
        if ($row === null) {
            throw new RuntimeException('采购需求写入后读取失败');
        }
        return ['id' => (int) $row['id'], 'req_no' => (string) $row['req_no'], 'created' => true, 'duplicate' => false, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function findRequirement(string $reqNo): ?array
    {
        $reqNo = $this->validateReqNo($reqNo);
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE req_no=? LIMIT 1');
        $stmt->execute([$reqNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castRequirement($row) : null;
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
        return is_array($row) ? $this->castRequirement($row) : null;
    }

    /**
     * 需求列表（keyset 游标 + status/priority/buyer_id/关键词过滤）。
     *
     * @param array{status?:string,priority?:string,buyer_id?:int,q?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listRequirements(array $filters = [], ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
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
            if (!in_array($status, PurchaseRequirementService::STATUSES, true)) {
                throw new InvalidArgumentException('需求状态非法');
            }
            $clause .= ' AND status=?';
            $args[] = $status;
        }
        $priority = strtolower(trim((string) ($filters['priority'] ?? '')));
        if ($priority !== '') {
            if (!in_array($priority, self::PRIORITIES, true)) {
                throw new InvalidArgumentException('优先级非法');
            }
            $clause .= ' AND priority=?';
            $args[] = $priority;
        }
        if (array_key_exists('buyer_id', $filters) && $filters['buyer_id'] !== null && $filters['buyer_id'] !== '') {
            $buyerId = (int) $filters['buyer_id'];
            if ($buyerId < 0) {
                throw new InvalidArgumentException('buyer_id 必须为非负整数');
            }
            $clause .= ' AND buyer_id=?';
            $args[] = $buyerId;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            if (mb_strlen($q) > 60) {
                throw new InvalidArgumentException('查询词最长 60 字符');
            }
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $clause .= " AND (req_no LIKE ? ESCAPE '!' OR title LIKE ? ESCAPE '!' OR category LIKE ? ESCAPE '!')";
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE 1=1' . $clause
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castRequirement($row);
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
     * 更新需求状态（乐观锁：version 必须匹配；不删除任何行）。
     *
     * @param array{from_status?:string,to_status:string,submitted?:bool,decided?:bool,closed?:bool,actor?:string} $change
     * @return array<string,mixed> 更新后的整行
     */
    public function updateStatus(string $reqNo, array $change): array
    {
        $current = $this->findRequirement($reqNo);
        if ($current === null) {
            throw new InvalidArgumentException('采购需求不存在');
        }
        $toStatus = strtolower(trim((string) ($change['to_status'] ?? '')));
        $fromStatus = strtolower(trim((string) ($change['from_status'] ?? ($current['status'] ?? ''))));
        if (!in_array($toStatus, PurchaseRequirementService::STATUSES, true)) {
            throw new InvalidArgumentException('目标状态非法');
        }
        if ($fromStatus !== (string) $current['status']) {
            throw new RuntimeException('采购需求状态已变化，请刷新后重试');
        }
        $now = date('Y-m-d H:i:s');
        $submittedAt = (bool) ($change['submitted'] ?? false) ? $now : ($current['submitted_at'] ?? null);
        $decidedAt = (bool) ($change['decided'] ?? false) ? $now : ($current['decided_at'] ?? null);
        $closedAt = (bool) ($change['closed'] ?? false) ? $now : ($current['closed_at'] ?? null);
        $stmt = $this->pdo->prepare(
            'UPDATE ' . self::TABLE . ' SET status=?,version=version+1,updated_at=?,submitted_at=?,decided_at=?,closed_at=?'
            . ' WHERE req_no=? AND version=?'
        );
        $stmt->execute([$toStatus, $now, $submittedAt, $decidedAt, $closedAt, $reqNo, (int) $current['version']]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('采购需求状态更新冲突（乐观锁），请刷新后重试');
        }
        $fresh = $this->findRequirement($reqNo);
        if ($fresh === null) {
            throw new RuntimeException('采购需求状态更新后读取失败');
        }
        return $fresh;
    }

    /**
     * 追加状态事件（dedupe_key 幂等：重复写入返回既有行）。
     *
     * @param array{req_no:string,event_type:string,from_status?:string,to_status?:string,message?:string,actor?:string,dedupe_key?:string} $event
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
                'INSERT INTO ' . self::EVENT_TABLE . ' (req_no,event_type,from_status,to_status,message,actor,dedupe_key,occurred_at)'
                . ' VALUES (?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $normalized['req_no'],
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
            throw new RuntimeException('采购需求事件写入失败');
        }
        $row = $this->findEvent((string) $normalized['dedupe_key']);
        if ($row === null) {
            throw new RuntimeException('采购需求事件写入后读取失败');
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
     * 事件列表（按 req_no，keyset 游标，id DESC）。
     *
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listEvents(string $reqNo, ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
    {
        $reqNo = $this->validateReqNo($reqNo);
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $args = [$reqNo];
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
            . ' WHERE req_no=?' . $clause . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castEvent($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 需求统计（按状态/优先级计数 + 总额），供看板 KPI 使用。
     *
     * @param array{buyer_id?:int} $filters
     * @return array{total:int,by_status:array<string,int>,by_priority:array<string,int>,qty_total:float,budget_total:float,overdue:int}
     */
    public function summary(array $filters = []): array
    {
        $clause = '';
        $args = [];
        if (array_key_exists('buyer_id', $filters) && $filters['buyer_id'] !== null && $filters['buyer_id'] !== '') {
            $clause = ' WHERE buyer_id=?';
            $args[] = (int) $filters['buyer_id'];
        }
        $stmt = $this->pdo->prepare('SELECT status,priority,COUNT(*) AS cnt,COALESCE(SUM(qty),0) AS qty,'
            . 'COALESCE(SUM(qty*target_price),0) AS budget,deadline FROM ' . self::TABLE . $clause
            . ' GROUP BY status,priority,deadline');
        $stmt->execute($args);
        $byStatus = array_fill_keys(PurchaseRequirementService::STATUSES, 0);
        $byPriority = array_fill_keys(self::PRIORITIES, 0);
        $total = 0;
        $qtyTotal = 0.0;
        $budgetTotal = 0.0;
        $overdue = 0;
        $today = date('Y-m-d');
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $cnt = (int) ($row['cnt'] ?? 0);
            $status = (string) ($row['status'] ?? '');
            $priority = (string) ($row['priority'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status] += $cnt;
            }
            if (array_key_exists($priority, $byPriority)) {
                $byPriority[$priority] += $cnt;
            }
            $total += $cnt;
            $qtyTotal += (float) ($row['qty'] ?? 0);
            $budgetTotal += (float) ($row['budget'] ?? 0);
            $deadline = (string) ($row['deadline'] ?? '');
            $openStatus = !in_array($status, ['closed', 'cancelled'], true);
            if ($openStatus && $deadline !== '' && $deadline < $today) {
                $overdue += $cnt;
            }
        }
        return [
            'total' => $total,
            'by_status' => $byStatus,
            'by_priority' => $byPriority,
            'qty_total' => round($qtyTotal, 4),
            'budget_total' => round($budgetTotal, 2),
            'overdue' => $overdue,
        ];
    }

    public function countRequirements(): int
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
            'retention_days' => 730,
            'note' => '关闭的需求保留 730 天；任何 DELETE 需人工确认（docs/DATABASE-DELETE-POLICY.md）',
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castRequirement(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'req_no' => (string) ($row['req_no'] ?? ''),
            'buyer_id' => (int) ($row['buyer_id'] ?? 0),
            'title' => (string) ($row['title'] ?? ''),
            'category' => (string) ($row['category'] ?? ''),
            'qty' => round((float) ($row['qty'] ?? 0), 4),
            'unit' => (string) ($row['unit'] ?? '件'),
            'target_price' => round((float) ($row['target_price'] ?? 0), 4),
            'budget_amount' => round((float) ($row['qty'] ?? 0) * (float) ($row['target_price'] ?? 0), 2),
            'currency' => (string) ($row['currency'] ?? 'CNY'),
            'priority' => (string) ($row['priority'] ?? 'normal'),
            'status' => (string) ($row['status'] ?? 'draft'),
            'deadline' => (string) ($row['deadline'] ?? ''),
            'need_date' => (string) ($row['need_date'] ?? ''),
            'owner' => (string) ($row['owner'] ?? ''),
            'note' => (string) ($row['note'] ?? ''),
            'dedupe_key' => $row['dedupe_key'] === null ? null : (string) $row['dedupe_key'],
            'version' => (int) ($row['version'] ?? 1),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'submitted_at' => $row['submitted_at'] === null ? null : (string) $row['submitted_at'],
            'decided_at' => $row['decided_at'] === null ? null : (string) $row['decided_at'],
            'closed_at' => $row['closed_at'] === null ? null : (string) $row['closed_at'],
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castEvent(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'req_no' => (string) ($row['req_no'] ?? ''),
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
    private function validateRequirement(array $input): array
    {
        $reqNo = strtoupper(trim((string) ($input['req_no'] ?? '')));
        if ($reqNo === '') {
            throw new InvalidArgumentException('需求编号不能为空');
        }
        if (preg_match(self::REQ_NO_PATTERN, $reqNo) !== 1) {
            throw new InvalidArgumentException('需求编号格式非法（示例 PR-20261126-0001）');
        }
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            throw new InvalidArgumentException('需求标题不能为空');
        }
        if (mb_strlen($title) > 160) {
            throw new InvalidArgumentException('需求标题最长 160 字符');
        }
        $qty = (float) ($input['qty'] ?? 0);
        if (!is_finite($qty) || $qty <= 0.0 || $qty > self::MAX_QTY) {
            throw new InvalidArgumentException('数量必须大于 0 且不超过 ' . self::MAX_QTY);
        }
        $targetPrice = (float) ($input['target_price'] ?? 0);
        if (!is_finite($targetPrice) || $targetPrice < 0.0 || $targetPrice > self::MAX_TARGET_PRICE) {
            throw new InvalidArgumentException('目标单价非法');
        }
        $currency = strtoupper(trim((string) ($input['currency'] ?? 'CNY')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('币种必须是 3 位大写字母');
        }
        $priority = strtolower(trim((string) ($input['priority'] ?? 'normal')));
        if (!in_array($priority, self::PRIORITIES, true)) {
            throw new InvalidArgumentException('优先级非法');
        }
        $status = strtolower(trim((string) ($input['status'] ?? 'draft')));
        if (!in_array($status, PurchaseRequirementService::STATUSES, true)) {
            throw new InvalidArgumentException('需求状态非法');
        }
        $buyerId = (int) ($input['buyer_id'] ?? 0);
        if ($buyerId < 0) {
            throw new InvalidArgumentException('buyer_id 必须为非负整数');
        }
        $category = trim((string) ($input['category'] ?? ''));
        if (mb_strlen($category) > 60) {
            throw new InvalidArgumentException('类目最长 60 字符');
        }
        $unit = trim((string) ($input['unit'] ?? '件'));
        if ($unit === '' || mb_strlen($unit) > 16) {
            throw new InvalidArgumentException('单位非法');
        }
        $owner = trim((string) ($input['owner'] ?? ''));
        if (mb_strlen($owner) > 80) {
            throw new InvalidArgumentException('负责人最长 80 字符');
        }
        $note = trim((string) ($input['note'] ?? ''));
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
            'req_no' => $reqNo,
            'buyer_id' => $buyerId,
            'title' => $title,
            'category' => $category,
            'qty' => $qty,
            'unit' => $unit,
            'target_price' => $targetPrice,
            'currency' => $currency,
            'priority' => $priority,
            'status' => $status,
            'deadline' => $this->validateDate($input['deadline'] ?? null, '截止日期'),
            'need_date' => $this->validateDate($input['need_date'] ?? null, '期望到货日期'),
            'owner' => $owner,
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
        $reqNo = strtoupper(trim((string) ($event['req_no'] ?? '')));
        if (preg_match(self::REQ_NO_PATTERN, $reqNo) !== 1) {
            throw new InvalidArgumentException('事件需求编号格式非法');
        }
        $type = strtolower(trim((string) ($event['event_type'] ?? '')));
        if (!in_array($type, PurchaseRequirementService::EVENT_TYPES, true)) {
            throw new InvalidArgumentException('事件类型非法');
        }
        $from = strtolower(trim((string) ($event['from_status'] ?? '')));
        $to = strtolower(trim((string) ($event['to_status'] ?? '')));
        foreach ([$from, $to] as $candidate) {
            if ($candidate !== '' && !in_array($candidate, PurchaseRequirementService::STATUSES, true)) {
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
            $dedupeKey = $reqNo . ':' . $type . ':' . substr(sha1($from . '|' . $to . '|' . $message), 0, 12);
        }
        if (preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $dedupeKey) !== 1) {
            throw new InvalidArgumentException('事件 dedupe_key 格式非法');
        }
        return [
            'req_no' => $reqNo,
            'event_type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'message' => $message,
            'actor' => $actor,
            'dedupe_key' => $dedupeKey,
            'occurred_at' => (string) ($event['occurred_at'] ?? date('Y-m-d H:i:s')),
        ];
    }

    private function validateReqNo(string $reqNo): string
    {
        $reqNo = strtoupper(trim($reqNo));
        if ($reqNo === '') {
            throw new InvalidArgumentException('需求编号不能为空');
        }
        if (preg_match(self::REQ_NO_PATTERN, $reqNo) !== 1) {
            throw new InvalidArgumentException('需求编号格式非法');
        }
        return $reqNo;
    }

    private function validateDate(mixed $value, string $label): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $raw = trim((string) $value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) !== 1) {
            throw new InvalidArgumentException($label . '格式必须为 YYYY-MM-DD');
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new InvalidArgumentException($label . '不是合法日期');
        }
        return $raw;
    }
}
