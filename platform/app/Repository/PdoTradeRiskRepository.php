<?php
declare(strict_types=1);

/**
 * 交易风控仓储（M05/M06 交易风控）：
 * - sc_trade_risk_event：风控评估事件（event_no 唯一幂等，dedupe_key 客户端幂等，keyset 游标分页）；
 * - sc_trade_risk_rule：风控规则（rule_key 唯一，可启停，不删除）。
 *
 * 约定：
 * - 非法参数一律抛 InvalidArgumentException，由 TradeRiskService 转结构化错误；
 * - 仓储异常信息不携带 SQL，页面/API 只看到 code + message；
 * - 只新增行 / 更新状态与规则启停，不删除数据：保留策略仅声明，清理需人工确认；
 * - 全部 SQL 使用参数绑定 + keyset 游标（禁止 LIMIT OFFSET 深分页）。
 */
final class PdoTradeRiskRepository
{
    public const TABLE = 'sc_trade_risk_event';
    public const RULE_TABLE = 'sc_trade_risk_rule';
    public const MAX_LIMIT = 100;
    public const DEFAULT_LIMIT = 20;
    public const MAX_AMOUNT = 100000000000.0;
    public const EVENT_NO_PATTERN = '/^RK-[A-Z0-9-]{6,36}$/';
    public const ORDER_NO_PATTERN = '/^SO-[A-Z0-9-]{6,36}$/';
    public const RULE_KEY_PATTERN = '/^[a-z][a-z0-9._-]{2,40}$/';
    public const DEDUPE_PATTERN = '/^[A-Za-z0-9._:-]{4,80}$/';

    private const COLUMNS = 'id,event_no,order_no,buyer_id,buyer_name,channel,amount,score,risk_level,decision,status,rule_hits,'
        . 'reason,dedupe_key,version,created_at,updated_at,reviewed_at,released_at,blocked_at,closed_at';
    private const RULE_COLUMNS = 'id,rule_key,name,threshold,weight,status,description,created_at,updated_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 幂等写入风控事件：event_no 或 dedupe_key 命中时返回既有行（created=false）。
     *
     * @param array<string,mixed> $input
     * @return array{id:int,event_no:string,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function createEvent(array $input): array
    {
        $normalized = $this->validateEvent($input);
        $existing = $this->findEventByNo($normalized['event_no']);
        if ($existing === null && $normalized['dedupe_key'] !== null) {
            $existing = $this->findByDedupeKey((string) $normalized['dedupe_key']);
        }
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'event_no' => (string) $existing['event_no'], 'created' => false, 'duplicate' => true, 'row' => $existing];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::TABLE . ' (event_no,order_no,buyer_id,buyer_name,channel,amount,score,risk_level,decision,'
                . 'status,rule_hits,reason,dedupe_key,version,created_at,updated_at,reviewed_at,released_at,blocked_at,closed_at)'
                . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?,NULL,NULL,NULL,NULL)'
            );
            $stmt->execute([
                $normalized['event_no'],
                $normalized['order_no'],
                $normalized['buyer_id'],
                $normalized['buyer_name'],
                $normalized['channel'],
                $normalized['amount'],
                $normalized['score'],
                $normalized['risk_level'],
                $normalized['decision'],
                $normalized['status'],
                $normalized['rule_hits'],
                $normalized['reason'],
                $normalized['dedupe_key'],
                $normalized['created_at'],
                $normalized['updated_at'],
            ]);
        } catch (PDOException) {
            $again = $this->findEventByNo($normalized['event_no']);
            if ($again === null && $normalized['dedupe_key'] !== null) {
                $again = $this->findByDedupeKey((string) $normalized['dedupe_key']);
            }
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'event_no' => (string) $again['event_no'], 'created' => false, 'duplicate' => true, 'row' => $again];
            }
            throw new RuntimeException('风控事件写入失败');
        }
        $row = $this->findEventByNo($normalized['event_no']);
        if ($row === null) {
            throw new RuntimeException('风控事件写入后读取失败');
        }
        return ['id' => (int) $row['id'], 'event_no' => (string) $row['event_no'], 'created' => true, 'duplicate' => false, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function findEventByNo(string $eventNo): ?array
    {
        $eventNo = $this->validateEventNo($eventNo);
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE event_no=? LIMIT 1');
        $stmt->execute([$eventNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castEvent($row) : null;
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
        return is_array($row) ? $this->castEvent($row) : null;
    }

    /**
     * 风控事件列表（keyset 游标 + status/decision/risk_level/order_no/关键词过滤）。
     *
     * @param array{status?:string,decision?:string,risk_level?:string,order_no?:string,q?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listEvents(array $filters = [], ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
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
            if (!in_array($status, TradeRiskService::STATUSES, true)) {
                throw new InvalidArgumentException('风控状态非法');
            }
            $clause .= ' AND status=?';
            $args[] = $status;
        }
        $decision = strtolower(trim((string) ($filters['decision'] ?? '')));
        if ($decision !== '') {
            if (!in_array($decision, TradeRiskService::DECISIONS, true)) {
                throw new InvalidArgumentException('风控决策非法');
            }
            $clause .= ' AND decision=?';
            $args[] = $decision;
        }
        $risk = strtolower(trim((string) ($filters['risk_level'] ?? '')));
        if ($risk !== '') {
            if (!in_array($risk, TradeRiskService::RISK_LEVELS, true)) {
                throw new InvalidArgumentException('风险等级非法');
            }
            $clause .= ' AND risk_level=?';
            $args[] = $risk;
        }
        $orderNo = strtoupper(trim((string) ($filters['order_no'] ?? '')));
        if ($orderNo !== '') {
            if (preg_match(self::ORDER_NO_PATTERN, $orderNo) !== 1) {
                throw new InvalidArgumentException('订单编号格式非法');
            }
            $clause .= ' AND order_no=?';
            $args[] = $orderNo;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            if (mb_strlen($q) > 60) {
                throw new InvalidArgumentException('查询词最长 60 字符');
            }
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $clause .= " AND (event_no LIKE ? ESCAPE '!' OR order_no LIKE ? ESCAPE '!' OR buyer_name LIKE ? ESCAPE '!' OR reason LIKE ? ESCAPE '!')";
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
            $rows[] = $this->castEvent($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 更新风控状态（乐观锁：version 必须匹配；不删除任何行）。
     *
     * @param array{from_status?:string,to_status:string,stamp?:string} $change
     * @return array<string,mixed> 更新后的整行
     */
    public function updateStatus(string $eventNo, array $change): array
    {
        $current = $this->findEventByNo($eventNo);
        if ($current === null) {
            throw new InvalidArgumentException('风控事件不存在');
        }
        $toStatus = strtolower(trim((string) ($change['to_status'] ?? '')));
        $fromStatus = strtolower(trim((string) ($change['from_status'] ?? ($current['status'] ?? ''))));
        if (!in_array($toStatus, TradeRiskService::STATUSES, true)) {
            throw new InvalidArgumentException('目标状态非法');
        }
        if ($fromStatus !== (string) $current['status']) {
            throw new RuntimeException('风控状态已变化，请刷新后重试');
        }
        $stamp = strtolower(trim((string) ($change['stamp'] ?? '')));
        $now = date('Y-m-d H:i:s');
        $stamps = ['reviewed_at', 'released_at', 'blocked_at', 'closed_at'];
        $values = [];
        foreach ($stamps as $column) {
            $values[$column] = $stamp === str_replace('_at', '', $column) ? $now : ($current[$column] ?? null);
        }
        $stmt = $this->pdo->prepare(
            'UPDATE ' . self::TABLE . ' SET status=?,version=version+1,updated_at=?,reviewed_at=?,'
            . 'released_at=?,blocked_at=?,closed_at=? WHERE event_no=? AND version=?'
        );
        $stmt->execute([
            $toStatus,
            $now,
            $values['reviewed_at'],
            $values['released_at'],
            $values['blocked_at'],
            $values['closed_at'],
            $eventNo,
            (int) $current['version'],
        ]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('风控状态更新冲突（乐观锁），请刷新后重试');
        }
        $fresh = $this->findEventByNo($eventNo);
        if ($fresh === null) {
            throw new RuntimeException('风控状态更新后读取失败');
        }
        return $fresh;
    }

    /**
     * 风控事件统计（按状态/决策/等级计数 + 金额合计）。
     *
     * @return array{total:int,by_status:array<string,int>,by_decision:array<string,int>,by_risk:array<string,int>,amount_total:float,blocked_amount:float,review_amount:float}
     */
    public function summary(): array
    {
        $stmt = $this->pdo->query('SELECT status,decision,risk_level,COUNT(*) AS cnt,COALESCE(SUM(amount),0) AS amount '
            . 'FROM ' . self::TABLE . ' GROUP BY status,decision,risk_level');
        $byStatus = array_fill_keys(TradeRiskService::STATUSES, 0);
        $byDecision = array_fill_keys(TradeRiskService::DECISIONS, 0);
        $byRisk = array_fill_keys(TradeRiskService::RISK_LEVELS, 0);
        $total = 0;
        $amountTotal = 0.0;
        $blockedAmount = 0.0;
        $reviewAmount = 0.0;
        foreach (($stmt === false ? [] : ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [])) as $row) {
            $cnt = (int) ($row['cnt'] ?? 0);
            $status = (string) ($row['status'] ?? '');
            $decision = (string) ($row['decision'] ?? '');
            $risk = (string) ($row['risk_level'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status] += $cnt;
            }
            if (array_key_exists($decision, $byDecision)) {
                $byDecision[$decision] += $cnt;
            }
            if (array_key_exists($risk, $byRisk)) {
                $byRisk[$risk] += $cnt;
            }
            $amount = (float) ($row['amount'] ?? 0);
            $total += $cnt;
            $amountTotal += $amount;
            if ($decision === 'block') {
                $blockedAmount += $amount;
            }
            if ($decision === 'review') {
                $reviewAmount += $amount;
            }
        }
        return [
            'total' => $total,
            'by_status' => $byStatus,
            'by_decision' => $byDecision,
            'by_risk' => $byRisk,
            'amount_total' => round($amountTotal, 2),
            'blocked_amount' => round($blockedAmount, 2),
            'review_amount' => round($reviewAmount, 2),
        ];
    }

    public function countEvents(): int
    {
        $stmt = $this->pdo->query('SELECT COUNT(*) FROM ' . self::TABLE);
        return (int) ($stmt === false ? 0 : $stmt->fetchColumn());
    }

    /**
     * 规则列表（表为空或不可用时返回 TradeRiskService::defaultRules()）。
     *
     * @return array<int,array<string,mixed>>
     */
    public function listRules(): array
    {
        try {
            $stmt = $this->pdo->query('SELECT ' . self::RULE_COLUMNS . ' FROM ' . self::RULE_TABLE . ' ORDER BY weight DESC,id ASC');
            $rows = $stmt === false ? [] : ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $out[] = $this->castRule($row);
        }
        return $out;
    }

    /**
     * 启用/停用规则（只更新状态，不删除规则）。
     *
     * @return array<string,mixed>
     */
    public function setRuleStatus(string $ruleKey, string $status): array
    {
        if (preg_match(self::RULE_KEY_PATTERN, $ruleKey) !== 1) {
            throw new InvalidArgumentException('规则键格式非法');
        }
        $status = strtolower(trim($status));
        if (!in_array($status, ['active', 'disabled'], true)) {
            throw new InvalidArgumentException('规则状态非法（active/disabled）');
        }
        $stmt = $this->pdo->prepare('UPDATE ' . self::RULE_TABLE . ' SET status=?,updated_at=? WHERE rule_key=?');
        $stmt->execute([$status, date('Y-m-d H:i:s'), $ruleKey]);
        if ($stmt->rowCount() < 1) {
            // MySQL 同状态更新 rowCount=0，不能据此判定规则不存在。
            if ($this->findRule($ruleKey) === null) {
                throw new InvalidArgumentException('规则不存在');
            }
        }
        $row = $this->findRule($ruleKey);
        if ($row === null) {
            throw new RuntimeException('规则更新后读取失败');
        }
        return $row;
    }

    /** @return array<string,mixed>|null */
    public function findRule(string $ruleKey): ?array
    {
        if (preg_match(self::RULE_KEY_PATTERN, $ruleKey) !== 1) {
            throw new InvalidArgumentException('规则键格式非法');
        }
        try {
            $stmt = $this->pdo->prepare('SELECT ' . self::RULE_COLUMNS . ' FROM ' . self::RULE_TABLE . ' WHERE rule_key=? LIMIT 1');
            $stmt->execute([$ruleKey]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return null;
        }
        return is_array($row) ? $this->castRule($row) : null;
    }

    /**
     * 确保默认规则存在（仅插入缺失规则；不更新、不删除）。
     *
     * @param array<int,array<string,mixed>> $rules
     */
    public function seedRules(array $rules): int
    {
        $inserted = 0;
        $insert = $this->pdo->prepare(
            'INSERT INTO ' . self::RULE_TABLE . ' (rule_key,name,threshold,weight,status,description,created_at,updated_at)'
            . ' VALUES (?,?,?,?,?,?,?,?)'
        );
        foreach ($rules as $rule) {
            $ruleKey = (string) ($rule['rule_key'] ?? '');
            if (preg_match(self::RULE_KEY_PATTERN, $ruleKey) !== 1) {
                continue;
            }
            if ($this->findRule($ruleKey) !== null) {
                continue;
            }
            $now = date('Y-m-d H:i:s');
            $insert->execute([
                $ruleKey,
                (string) ($rule['name'] ?? $ruleKey),
                (float) ($rule['threshold'] ?? 0),
                (int) ($rule['weight'] ?? 10),
                'active',
                (string) ($rule['description'] ?? ''),
                $now,
                $now,
            ]);
            $inserted++;
        }
        return $inserted;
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
            'note' => '风控事件与规则保留 5 年（审计与申诉）；任何 DELETE 需人工确认（docs/DATABASE-DELETE-POLICY.md）',
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castEvent(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'event_no' => (string) ($row['event_no'] ?? ''),
            'order_no' => (string) ($row['order_no'] ?? ''),
            'buyer_id' => (int) ($row['buyer_id'] ?? 0),
            'buyer_name' => (string) ($row['buyer_name'] ?? ''),
            'channel' => (string) ($row['channel'] ?? 'web'),
            'amount' => round((float) ($row['amount'] ?? 0), 2),
            'score' => (int) ($row['score'] ?? 0),
            'risk_level' => (string) ($row['risk_level'] ?? 'low'),
            'decision' => (string) ($row['decision'] ?? 'allow'),
            'status' => (string) ($row['status'] ?? 'open'),
            'rule_hits' => (string) ($row['rule_hits'] ?? ''),
            'reason' => (string) ($row['reason'] ?? ''),
            'dedupe_key' => $row['dedupe_key'] === null ? null : (string) $row['dedupe_key'],
            'version' => (int) ($row['version'] ?? 1),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'reviewed_at' => $row['reviewed_at'] === null ? null : (string) $row['reviewed_at'],
            'released_at' => $row['released_at'] === null ? null : (string) $row['released_at'],
            'blocked_at' => $row['blocked_at'] === null ? null : (string) $row['blocked_at'],
            'closed_at' => $row['closed_at'] === null ? null : (string) $row['closed_at'],
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castRule(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'rule_key' => (string) ($row['rule_key'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'threshold' => round((float) ($row['threshold'] ?? 0), 2),
            'weight' => (int) ($row['weight'] ?? 10),
            'status' => (string) ($row['status'] ?? 'active'),
            'description' => (string) ($row['description'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function validateEvent(array $input): array
    {
        $eventNo = strtoupper(trim((string) ($input['event_no'] ?? '')));
        if ($eventNo === '') {
            throw new InvalidArgumentException('风控事件编号不能为空');
        }
        if (preg_match(self::EVENT_NO_PATTERN, $eventNo) !== 1) {
            throw new InvalidArgumentException('风控事件编号格式非法（示例 RK-20261126-0001）');
        }
        $amount = (float) ($input['amount'] ?? 0);
        if (!is_finite($amount) || $amount < 0.0 || $amount > self::MAX_AMOUNT) {
            throw new InvalidArgumentException('交易金额必须为非负数且不超过 ' . self::MAX_AMOUNT);
        }
        $score = (int) ($input['score'] ?? 0);
        if ($score < 0 || $score > 100) {
            throw new InvalidArgumentException('风险分必须在 0-100 之间');
        }
        $risk = strtolower(trim((string) ($input['risk_level'] ?? 'low')));
        if (!in_array($risk, TradeRiskService::RISK_LEVELS, true)) {
            throw new InvalidArgumentException('风险等级非法（low/medium/high）');
        }
        $decision = strtolower(trim((string) ($input['decision'] ?? 'allow')));
        if (!in_array($decision, TradeRiskService::DECISIONS, true)) {
            throw new InvalidArgumentException('风控决策非法（allow/review/block）');
        }
        $status = strtolower(trim((string) ($input['status'] ?? 'open')));
        if (!in_array($status, TradeRiskService::STATUSES, true)) {
            throw new InvalidArgumentException('风控状态非法');
        }
        $channel = strtolower(trim((string) ($input['channel'] ?? 'web')));
        if (!in_array($channel, TradeRiskService::CHANNELS, true)) {
            throw new InvalidArgumentException('交易渠道非法（web/app/api/offline）');
        }
        $orderNo = strtoupper(trim((string) ($input['order_no'] ?? '')));
        if ($orderNo !== '' && preg_match(self::ORDER_NO_PATTERN, $orderNo) !== 1) {
            throw new InvalidArgumentException('订单编号格式非法');
        }
        $buyerName = trim((string) ($input['buyer_name'] ?? ''));
        if (mb_strlen($buyerName) > 120) {
            throw new InvalidArgumentException('买家名称最长 120 字符');
        }
        $ruleHits = trim((string) ($input['rule_hits'] ?? ''));
        if (mb_strlen($ruleHits) > 255) {
            throw new InvalidArgumentException('命中规则最长 255 字符');
        }
        $reason = trim((string) ($input['reason'] ?? ''));
        if (mb_strlen($reason) > 255) {
            throw new InvalidArgumentException('原因摘要最长 255 字符');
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
            'event_no' => $eventNo,
            'order_no' => $orderNo,
            'buyer_id' => $buyerId,
            'buyer_name' => $buyerName,
            'channel' => $channel,
            'amount' => round($amount, 2),
            'score' => $score,
            'risk_level' => $risk,
            'decision' => $decision,
            'status' => $status,
            'rule_hits' => $ruleHits,
            'reason' => $reason,
            'dedupe_key' => $dedupeKey,
            'created_at' => (string) ($input['created_at'] ?? $now),
            'updated_at' => $now,
        ];
    }

    private function validateEventNo(string $eventNo): string
    {
        $eventNo = strtoupper(trim($eventNo));
        if ($eventNo === '') {
            throw new InvalidArgumentException('风控事件编号不能为空');
        }
        if (preg_match(self::EVENT_NO_PATTERN, $eventNo) !== 1) {
            throw new InvalidArgumentException('风控事件编号格式非法');
        }
        return $eventNo;
    }
}
