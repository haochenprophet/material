<?php
declare(strict_types=1);

/**
 * 信用账户仓储（M05 信用与账期）：
 * - sc_trade_credit_account：信用账户单头（account_no 唯一幂等，dedupe_key 客户端幂等，keyset 游标分页）；
 * - sc_trade_credit_event：额度/状态/还款事件（dedupe_key 幂等，按 account_no 游标分页）。
 *
 * 约定：
 * - 非法参数一律抛 InvalidArgumentException，由 CreditAccountService 转结构化错误；
 * - 仓储异常信息不携带 SQL，页面/API 只看到 code + message；
 * - 只新增行 / 更新额度与状态，不删除数据：保留策略仅声明，清理需人工确认（docs/DATABASE-DELETE-POLICY.md）；
 * - 全部 SQL 使用参数绑定 + keyset 游标（禁止 LIMIT OFFSET 深分页）。
 */
final class PdoCreditAccountRepository
{
    public const TABLE = 'sc_trade_credit_account';
    public const EVENT_TABLE = 'sc_trade_credit_event';
    public const MAX_LIMIT = 100;
    public const DEFAULT_LIMIT = 20;
    public const MAX_AMOUNT = 100000000000.0;
    public const ACCOUNT_NO_PATTERN = '/^CR-[A-Z0-9-]{6,36}$/';
    public const DEDUPE_PATTERN = '/^[A-Za-z0-9._:-]{4,80}$/';

    private const COLUMNS = 'id,account_no,buyer_id,buyer_name,org_name,credit_limit,used_amount,due_days,status,risk_level,'
        . 'score,currency,dedupe_key,version,created_at,updated_at,opened_at,frozen_at,overdue_at,closed_at,last_repay_at';
    private const EVENT_COLUMNS = 'id,account_no,event_type,amount,from_status,to_status,message,actor,dedupe_key,occurred_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 幂等开户：account_no 或 dedupe_key 命中时返回既有行（created=false）。
     *
     * @param array<string,mixed> $input
     * @return array{id:int,account_no:string,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function openAccount(array $input): array
    {
        $normalized = $this->validateAccount($input);
        $existing = $this->findAccount($normalized['account_no']);
        if ($existing === null && $normalized['dedupe_key'] !== null) {
            $existing = $this->findByDedupeKey((string) $normalized['dedupe_key']);
        }
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'account_no' => (string) $existing['account_no'], 'created' => false, 'duplicate' => true, 'row' => $existing];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::TABLE . ' (account_no,buyer_id,buyer_name,org_name,credit_limit,used_amount,due_days,'
                . 'status,risk_level,score,currency,dedupe_key,version,created_at,updated_at,opened_at,frozen_at,overdue_at,'
                . 'closed_at,last_repay_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1,?,?,?,NULL,NULL,NULL,NULL)'
            );
            $stmt->execute([
                $normalized['account_no'],
                $normalized['buyer_id'],
                $normalized['buyer_name'],
                $normalized['org_name'],
                $normalized['credit_limit'],
                $normalized['used_amount'],
                $normalized['due_days'],
                $normalized['status'],
                $normalized['risk_level'],
                $normalized['score'],
                $normalized['currency'],
                $normalized['dedupe_key'],
                $normalized['created_at'],
                $normalized['updated_at'],
                $normalized['opened_at'],
            ]);
        } catch (PDOException) {
            $again = $this->findAccount($normalized['account_no']);
            if ($again === null && $normalized['dedupe_key'] !== null) {
                $again = $this->findByDedupeKey((string) $normalized['dedupe_key']);
            }
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'account_no' => (string) $again['account_no'], 'created' => false, 'duplicate' => true, 'row' => $again];
            }
            throw new RuntimeException('信用账户写入失败');
        }
        $row = $this->findAccount($normalized['account_no']);
        if ($row === null) {
            throw new RuntimeException('信用账户写入后读取失败');
        }
        return ['id' => (int) $row['id'], 'account_no' => (string) $row['account_no'], 'created' => true, 'duplicate' => false, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function findAccount(string $accountNo): ?array
    {
        $accountNo = $this->validateAccountNo($accountNo);
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE account_no=? LIMIT 1');
        $stmt->execute([$accountNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castAccount($row) : null;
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
        return is_array($row) ? $this->castAccount($row) : null;
    }

    /**
     * 信用账户列表（keyset 游标 + status/risk_level/buyer_id/关键词过滤）。
     *
     * @param array{status?:string,risk_level?:string,buyer_id?:int|string,q?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listAccounts(array $filters = [], ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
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
            if (!in_array($status, CreditAccountService::STATUSES, true)) {
                throw new InvalidArgumentException('信用状态非法');
            }
            $clause .= ' AND status=?';
            $args[] = $status;
        }
        $risk = strtolower(trim((string) ($filters['risk_level'] ?? '')));
        if ($risk !== '') {
            if (!in_array($risk, CreditAccountService::RISK_LEVELS, true)) {
                throw new InvalidArgumentException('风险等级非法');
            }
            $clause .= ' AND risk_level=?';
            $args[] = $risk;
        }
        $buyerId = (int) ($filters['buyer_id'] ?? 0);
        if ($buyerId > 0) {
            $clause .= ' AND buyer_id=?';
            $args[] = $buyerId;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            if (mb_strlen($q) > 60) {
                throw new InvalidArgumentException('查询词最长 60 字符');
            }
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $clause .= " AND (account_no LIKE ? ESCAPE '!' OR buyer_name LIKE ? ESCAPE '!' OR org_name LIKE ? ESCAPE '!')";
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE 1=1' . $clause
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castAccount($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 更新信用状态（乐观锁：version 必须匹配；不删除任何行）。
     *
     * @param array{from_status?:string,to_status:string,stamp?:string} $change
     * @return array<string,mixed> 更新后的整行
     */
    public function updateStatus(string $accountNo, array $change): array
    {
        $current = $this->findAccount($accountNo);
        if ($current === null) {
            throw new InvalidArgumentException('信用账户不存在');
        }
        $toStatus = strtolower(trim((string) ($change['to_status'] ?? '')));
        $fromStatus = strtolower(trim((string) ($change['from_status'] ?? ($current['status'] ?? ''))));
        if (!in_array($toStatus, CreditAccountService::STATUSES, true)) {
            throw new InvalidArgumentException('目标状态非法');
        }
        if ($fromStatus !== (string) $current['status']) {
            throw new RuntimeException('信用状态已变化，请刷新后重试');
        }
        $stamp = strtolower(trim((string) ($change['stamp'] ?? '')));
        $now = date('Y-m-d H:i:s');
        $stamps = ['opened_at', 'frozen_at', 'overdue_at', 'closed_at', 'last_repay_at'];
        $values = [];
        foreach ($stamps as $column) {
            $values[$column] = $stamp === str_replace('_at', '', $column) ? $now : ($current[$column] ?? null);
        }
        $stmt = $this->pdo->prepare(
            'UPDATE ' . self::TABLE . ' SET status=?,version=version+1,updated_at=?,opened_at=?,frozen_at=?,'
            . 'overdue_at=?,closed_at=?,last_repay_at=? WHERE account_no=? AND version=?'
        );
        $stmt->execute([
            $toStatus,
            $now,
            $values['opened_at'],
            $values['frozen_at'],
            $values['overdue_at'],
            $values['closed_at'],
            $values['last_repay_at'],
            $accountNo,
            (int) $current['version'],
        ]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('信用状态更新冲突（乐观锁），请刷新后重试');
        }
        $fresh = $this->findAccount($accountNo);
        if ($fresh === null) {
            throw new RuntimeException('信用状态更新后读取失败');
        }
        try { (new PdoDemandCenterRepository($this->pdo))->freezePendingByCredit((int) ($fresh['buyer_id'] ?? 0)); } catch (Throwable) { /* 需求扩展表未就绪时不影响信用主链 */ }
        return $fresh;
    }

    /**
     * 调整授信额度（乐观锁；额度不得小于已用额度）。
     *
     * @return array<string,mixed> 更新后的整行
     */
    public function adjustLimit(string $accountNo, float $creditLimit): array
    {
        $current = $this->findAccount($accountNo);
        if ($current === null) {
            throw new InvalidArgumentException('信用账户不存在');
        }
        if (!is_finite($creditLimit) || $creditLimit < 0.0 || $creditLimit > self::MAX_AMOUNT) {
            throw new InvalidArgumentException('授信额度必须为非负数且不超过 ' . self::MAX_AMOUNT);
        }
        if ($creditLimit + 0.001 < (float) $current['used_amount']) {
            throw new InvalidArgumentException('授信额度不能低于已用额度');
        }
        $stmt = $this->pdo->prepare('UPDATE ' . self::TABLE . ' SET credit_limit=?,version=version+1,updated_at=? WHERE account_no=? AND version=?');
        $stmt->execute([round($creditLimit, 2), date('Y-m-d H:i:s'), $accountNo, (int) $current['version']]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('授信额度更新冲突（乐观锁），请刷新后重试');
        }
        $fresh = $this->findAccount($accountNo);
        if ($fresh === null) {
            throw new RuntimeException('授信额度更新后读取失败');
        }
        return $fresh;
    }

    /**
     * 记录还款（已用额度减少；逾期账户还清后自动恢复正常）。
     *
     * @return array<string,mixed> 更新后的整行
     */
    public function recordRepayment(string $accountNo, float $amount): array
    {
        $current = $this->findAccount($accountNo);
        if ($current === null) {
            throw new InvalidArgumentException('信用账户不存在');
        }
        if (!is_finite($amount) || $amount <= 0.0) {
            throw new InvalidArgumentException('还款金额必须大于 0');
        }
        if ($amount > (float) $current['used_amount'] + 0.001) {
            throw new InvalidArgumentException('还款金额不能超过已用额度');
        }
        $used = round(max(0.0, (float) $current['used_amount'] - $amount), 2);
        $status = (string) $current['status'];
        if ($status === 'overdue' && $used <= 0.0001) {
            $status = 'active';
        }
        $stmt = $this->pdo->prepare(
            'UPDATE ' . self::TABLE . ' SET used_amount=?,status=?,version=version+1,updated_at=?,last_repay_at=? WHERE account_no=? AND version=?'
        );
        $stmt->execute([$used, $status, date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $accountNo, (int) $current['version']]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('还款更新冲突（乐观锁），请刷新后重试');
        }
        $fresh = $this->findAccount($accountNo);
        if ($fresh === null) {
            throw new RuntimeException('还款更新后读取失败');
        }
        try { (new PdoDemandCenterRepository($this->pdo))->freezePendingByCredit((int) ($fresh['buyer_id'] ?? 0)); } catch (Throwable) { /* 需求扩展表未就绪时不影响信用主链 */ }
        return $fresh;
    }

    /**
     * 追加信用事件（dedupe_key 幂等：重复写入返回既有行）。
     *
     * @param array{account_no:string,event_type:string,amount?:float,from_status?:string,to_status?:string,message?:string,actor?:string,dedupe_key?:string} $event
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
                'INSERT INTO ' . self::EVENT_TABLE . ' (account_no,event_type,amount,from_status,to_status,message,actor,dedupe_key,occurred_at)'
                . ' VALUES (?,?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $normalized['account_no'],
                $normalized['event_type'],
                $normalized['amount'],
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
            throw new RuntimeException('信用事件写入失败');
        }
        $row = $this->findEvent((string) $normalized['dedupe_key']);
        if ($row === null) {
            throw new RuntimeException('信用事件写入后读取失败');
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
     * 事件列表（按 account_no，keyset 游标，id DESC）。
     *
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listEvents(string $accountNo, ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
    {
        $accountNo = $this->validateAccountNo($accountNo);
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $args = [$accountNo];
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
            . ' WHERE account_no=?' . $clause . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castEvent($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 信用统计（按状态/风险等级计数 + 额度合计），供 API KPI 使用。
     *
     * @return array{total:int,by_status:array<string,int>,by_risk:array<string,int>,limit_total:float,used_total:float,available_total:float,overdue_total:float}
     */
    public function summary(): array
    {
        $stmt = $this->pdo->query('SELECT status,risk_level,COUNT(*) AS cnt,COALESCE(SUM(credit_limit),0) AS lim,'
            . 'COALESCE(SUM(used_amount),0) AS used FROM ' . self::TABLE . ' GROUP BY status,risk_level');
        $byStatus = array_fill_keys(CreditAccountService::STATUSES, 0);
        $byRisk = array_fill_keys(CreditAccountService::RISK_LEVELS, 0);
        $total = 0;
        $limitTotal = 0.0;
        $usedTotal = 0.0;
        $overdueTotal = 0.0;
        foreach (($stmt === false ? [] : ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [])) as $row) {
            $cnt = (int) ($row['cnt'] ?? 0);
            $status = (string) ($row['status'] ?? '');
            $risk = (string) ($row['risk_level'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status] += $cnt;
            }
            if (array_key_exists($risk, $byRisk)) {
                $byRisk[$risk] += $cnt;
            }
            $total += $cnt;
            $limitTotal += (float) ($row['lim'] ?? 0);
            $usedTotal += (float) ($row['used'] ?? 0);
            if ($status === 'overdue') {
                $overdueTotal += (float) ($row['used'] ?? 0);
            }
        }
        return [
            'total' => $total,
            'by_status' => $byStatus,
            'by_risk' => $byRisk,
            'limit_total' => round($limitTotal, 2),
            'used_total' => round($usedTotal, 2),
            'available_total' => round($limitTotal - $usedTotal, 2),
            'overdue_total' => round($overdueTotal, 2),
        ];
    }

    /**
     * 账龄分析：按账期天数分桶统计账户数与已用额度。
     *
     * @return array{buckets:array<string,array{label:string,accounts:int,used:float}>,total_accounts:int,used_total:float}
     */
    public function aging(): array
    {
        $stmt = $this->pdo->query('SELECT due_days,COUNT(*) AS cnt,COALESCE(SUM(used_amount),0) AS used FROM ' . self::TABLE . ' GROUP BY due_days');
        $buckets = [
            '0-30' => ['label' => '0-30 天', 'accounts' => 0, 'used' => 0.0],
            '31-60' => ['label' => '31-60 天', 'accounts' => 0, 'used' => 0.0],
            '61-90' => ['label' => '61-90 天', 'accounts' => 0, 'used' => 0.0],
            '90+' => ['label' => '90 天以上', 'accounts' => 0, 'used' => 0.0],
        ];
        $total = 0;
        $usedTotal = 0.0;
        foreach (($stmt === false ? [] : ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [])) as $row) {
            $days = (int) ($row['due_days'] ?? 0);
            $cnt = (int) ($row['cnt'] ?? 0);
            $used = (float) ($row['used'] ?? 0);
            $key = $days <= 30 ? '0-30' : ($days <= 60 ? '31-60' : ($days <= 90 ? '61-90' : '90+'));
            $buckets[$key]['accounts'] += $cnt;
            $buckets[$key]['used'] = round($buckets[$key]['used'] + $used, 2);
            $total += $cnt;
            $usedTotal += $used;
        }
        return ['buckets' => $buckets, 'total_accounts' => $total, 'used_total' => round($usedTotal, 2)];
    }

    public function countAccounts(): int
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
            'note' => '信用账户与事件保留 10 年（金融审计）；任何 DELETE 需人工确认（docs/DATABASE-DELETE-POLICY.md）',
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castAccount(array $row): array
    {
        $limit = round((float) ($row['credit_limit'] ?? 0), 2);
        $used = round((float) ($row['used_amount'] ?? 0), 2);
        return [
            'id' => (int) ($row['id'] ?? 0),
            'account_no' => (string) ($row['account_no'] ?? ''),
            'buyer_id' => (int) ($row['buyer_id'] ?? 0),
            'buyer_name' => (string) ($row['buyer_name'] ?? ''),
            'org_name' => (string) ($row['org_name'] ?? ''),
            'credit_limit' => $limit,
            'used_amount' => $used,
            'available_amount' => round(max(0.0, $limit - $used), 2),
            'due_days' => (int) ($row['due_days'] ?? 30),
            'status' => (string) ($row['status'] ?? 'active'),
            'risk_level' => (string) ($row['risk_level'] ?? 'low'),
            'score' => (int) ($row['score'] ?? 600),
            'currency' => (string) ($row['currency'] ?? 'CNY'),
            'dedupe_key' => $row['dedupe_key'] === null ? null : (string) $row['dedupe_key'],
            'version' => (int) ($row['version'] ?? 1),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'opened_at' => $row['opened_at'] === null ? null : (string) $row['opened_at'],
            'frozen_at' => $row['frozen_at'] === null ? null : (string) $row['frozen_at'],
            'overdue_at' => $row['overdue_at'] === null ? null : (string) $row['overdue_at'],
            'closed_at' => $row['closed_at'] === null ? null : (string) $row['closed_at'],
            'last_repay_at' => $row['last_repay_at'] === null ? null : (string) $row['last_repay_at'],
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castEvent(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'account_no' => (string) ($row['account_no'] ?? ''),
            'event_type' => (string) ($row['event_type'] ?? ''),
            'amount' => round((float) ($row['amount'] ?? 0), 2),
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
    private function validateAccount(array $input): array
    {
        $accountNo = strtoupper(trim((string) ($input['account_no'] ?? '')));
        if ($accountNo === '') {
            throw new InvalidArgumentException('信用账户编号不能为空');
        }
        if (preg_match(self::ACCOUNT_NO_PATTERN, $accountNo) !== 1) {
            throw new InvalidArgumentException('信用账户编号格式非法（示例 CR-20261126-0001）');
        }
        $limit = (float) ($input['credit_limit'] ?? 0);
        if (!is_finite($limit) || $limit <= 0.0 || $limit > self::MAX_AMOUNT) {
            throw new InvalidArgumentException('授信额度必须大于 0 且不超过 ' . self::MAX_AMOUNT);
        }
        $used = (float) ($input['used_amount'] ?? 0);
        if (!is_finite($used) || $used < 0.0 || $used > $limit + 0.001) {
            throw new InvalidArgumentException('已用额度必须在 0 与授信额度之间');
        }
        $dueDays = (int) ($input['due_days'] ?? 30);
        if ($dueDays < 0 || $dueDays > 365) {
            throw new InvalidArgumentException('账期天数必须在 0-365 之间');
        }
        $status = strtolower(trim((string) ($input['status'] ?? 'active')));
        if (!in_array($status, CreditAccountService::STATUSES, true)) {
            throw new InvalidArgumentException('信用状态非法');
        }
        $risk = strtolower(trim((string) ($input['risk_level'] ?? 'low')));
        if (!in_array($risk, CreditAccountService::RISK_LEVELS, true)) {
            throw new InvalidArgumentException('风险等级非法（low/medium/high）');
        }
        $score = (int) ($input['score'] ?? 600);
        if ($score < 300 || $score > 950) {
            throw new InvalidArgumentException('信用分必须在 300-950 之间');
        }
        $currency = strtoupper(trim((string) ($input['currency'] ?? 'CNY')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('币种必须是 3 位大写字母');
        }
        $buyerId = (int) ($input['buyer_id'] ?? 0);
        if ($buyerId < 0) {
            throw new InvalidArgumentException('买家 ID 不能为负');
        }
        $buyerName = trim((string) ($input['buyer_name'] ?? ''));
        if (mb_strlen($buyerName) > 120) {
            throw new InvalidArgumentException('买家名称最长 120 字符');
        }
        $orgName = trim((string) ($input['org_name'] ?? ''));
        if (mb_strlen($orgName) > 160) {
            throw new InvalidArgumentException('企业名称最长 160 字符');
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
            'account_no' => $accountNo,
            'buyer_id' => $buyerId,
            'buyer_name' => $buyerName,
            'org_name' => $orgName,
            'credit_limit' => round($limit, 2),
            'used_amount' => round($used, 2),
            'due_days' => $dueDays,
            'status' => $status,
            'risk_level' => $risk,
            'score' => $score,
            'currency' => $currency,
            'dedupe_key' => $dedupeKey,
            'created_at' => (string) ($input['created_at'] ?? $now),
            'updated_at' => $now,
            'opened_at' => (string) ($input['opened_at'] ?? $now),
        ];
    }

    /**
     * @param array<string,mixed> $event
     * @return array<string,mixed>
     */
    private function validateEvent(array $event): array
    {
        $accountNo = strtoupper(trim((string) ($event['account_no'] ?? '')));
        if (preg_match(self::ACCOUNT_NO_PATTERN, $accountNo) !== 1) {
            throw new InvalidArgumentException('事件信用账户编号格式非法');
        }
        $type = strtolower(trim((string) ($event['event_type'] ?? '')));
        if (!in_array($type, CreditAccountService::EVENT_TYPES, true)) {
            throw new InvalidArgumentException('事件类型非法');
        }
        $amount = (float) ($event['amount'] ?? 0);
        if (!is_finite($amount) || $amount < 0.0) {
            throw new InvalidArgumentException('事件金额必须为非负数');
        }
        $from = strtolower(trim((string) ($event['from_status'] ?? '')));
        $to = strtolower(trim((string) ($event['to_status'] ?? '')));
        foreach ([$from, $to] as $candidate) {
            if ($candidate !== '' && !in_array($candidate, CreditAccountService::STATUSES, true)) {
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
            $dedupeKey = $accountNo . ':' . $type . ':' . substr(sha1($from . '|' . $to . '|' . $message . '|' . $amount), 0, 12);
        }
        if (preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $dedupeKey) !== 1) {
            throw new InvalidArgumentException('事件 dedupe_key 格式非法');
        }
        return [
            'account_no' => $accountNo,
            'event_type' => $type,
            'amount' => round($amount, 2),
            'from_status' => $from,
            'to_status' => $to,
            'message' => $message,
            'actor' => $actor,
            'dedupe_key' => $dedupeKey,
            'occurred_at' => (string) ($event['occurred_at'] ?? date('Y-m-d H:i:s')),
        ];
    }

    private function validateAccountNo(string $accountNo): string
    {
        $accountNo = strtoupper(trim($accountNo));
        if ($accountNo === '') {
            throw new InvalidArgumentException('信用账户编号不能为空');
        }
        if (preg_match(self::ACCOUNT_NO_PATTERN, $accountNo) !== 1) {
            throw new InvalidArgumentException('信用账户编号格式非法');
        }
        return $accountNo;
    }
}
