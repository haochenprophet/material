<?php
declare(strict_types=1);

/**
 * 合同仓储（M05 合同）：
 * - sc_trade_contract：合同单头（contract_no 唯一幂等，dedupe_key 客户端幂等，keyset 游标分页）；
 * - sc_trade_contract_event：状态流转事件（dedupe_key 幂等，按 contract_no 游标分页）。
 *
 * 约定：
 * - 非法参数一律抛 InvalidArgumentException，由 ContractService 转结构化错误；
 * - 仓储异常信息不携带 SQL，页面/API 只看到 code + message；
 * - 只新增行 / 更新状态，不删除数据：保留策略仅声明，清理需人工确认（docs/DATABASE-DELETE-POLICY.md）；
 * - 全部 SQL 使用参数绑定 + keyset 游标（禁止 LIMIT OFFSET 深分页）。
 */
final class PdoContractRepository
{
    public const TABLE = 'sc_trade_contract';
    public const EVENT_TABLE = 'sc_trade_contract_event';
    public const MAX_LIMIT = 100;
    public const DEFAULT_LIMIT = 20;
    public const MAX_AMOUNT = 100000000000.0;
    public const CONTRACT_NO_PATTERN = '/^CT-[A-Z0-9-]{6,36}$/';
    public const DEDUPE_PATTERN = '/^[A-Za-z0-9._:-]{4,80}$/';
    public const SIGN_MODES = ['online', 'seal'];
    public const SOURCE_TYPES = ['manual', 'rfq', 'requirement', 'order'];

    private const COLUMNS = 'id,contract_no,buyer_id,seller_code,seller_name,title,category,amount,currency,status,'
        . 'source_type,source_no,sign_mode,start_date,end_date,owner,note,dedupe_key,version,created_at,updated_at,signed_at,terminated_at';
    private const EVENT_COLUMNS = 'id,contract_no,event_type,from_status,to_status,message,actor,dedupe_key,occurred_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 幂等创建合同：contract_no 或 dedupe_key 命中时返回既有行（created=false）。
     *
     * @param array<string,mixed> $input
     * @return array{id:int,contract_no:string,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function createContract(array $input): array
    {
        $normalized = $this->validateContract($input);
        $existing = $this->findContract($normalized['contract_no']);
        if ($existing === null && $normalized['dedupe_key'] !== null) {
            $existing = $this->findByDedupeKey((string) $normalized['dedupe_key']);
        }
        if ($existing !== null) {
            return [
                'id' => (int) $existing['id'],
                'contract_no' => (string) $existing['contract_no'],
                'created' => false,
                'duplicate' => true,
                'row' => $existing,
            ];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::TABLE . ' (contract_no,buyer_id,seller_code,seller_name,title,category,amount,currency,'
                . 'status,source_type,source_no,sign_mode,start_date,end_date,owner,note,dedupe_key,version,created_at,updated_at,signed_at,terminated_at)'
                . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?,NULL,NULL)'
            );
            $stmt->execute([
                $normalized['contract_no'],
                $normalized['buyer_id'],
                $normalized['seller_code'],
                $normalized['seller_name'],
                $normalized['title'],
                $normalized['category'],
                $normalized['amount'],
                $normalized['currency'],
                $normalized['status'],
                $normalized['source_type'],
                $normalized['source_no'],
                $normalized['sign_mode'],
                $normalized['start_date'],
                $normalized['end_date'],
                $normalized['owner'],
                $normalized['note'],
                $normalized['dedupe_key'],
                $normalized['created_at'],
                $normalized['updated_at'],
            ]);
        } catch (PDOException) {
            // 并发唯一键冲突：按幂等语义回读既有行
            $again = $this->findContract($normalized['contract_no']);
            if ($again === null && $normalized['dedupe_key'] !== null) {
                $again = $this->findByDedupeKey((string) $normalized['dedupe_key']);
            }
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'contract_no' => (string) $again['contract_no'], 'created' => false, 'duplicate' => true, 'row' => $again];
            }
            throw new RuntimeException('合同写入失败');
        }
        $row = $this->findContract($normalized['contract_no']);
        if ($row === null) {
            throw new RuntimeException('合同写入后读取失败');
        }
        return ['id' => (int) $row['id'], 'contract_no' => (string) $row['contract_no'], 'created' => true, 'duplicate' => false, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function findContract(string $contractNo): ?array
    {
        $contractNo = $this->validateContractNo($contractNo);
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE contract_no=? LIMIT 1');
        $stmt->execute([$contractNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castContract($row) : null;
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
        return is_array($row) ? $this->castContract($row) : null;
    }

    /**
     * 合同列表（keyset 游标 + status/sign_mode/buyer_id/关键词过滤）。
     *
     * @param array{status?:string,sign_mode?:string,buyer_id?:int,q?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listContracts(array $filters = [], ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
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
            if (!in_array($status, ContractService::STATUSES, true)) {
                throw new InvalidArgumentException('合同状态非法');
            }
            $clause .= ' AND status=?';
            $args[] = $status;
        }
        $signMode = strtolower(trim((string) ($filters['sign_mode'] ?? '')));
        if ($signMode !== '') {
            if (!in_array($signMode, self::SIGN_MODES, true)) {
                throw new InvalidArgumentException('签署方式非法');
            }
            $clause .= ' AND sign_mode=?';
            $args[] = $signMode;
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
            $clause .= " AND (contract_no LIKE ? ESCAPE '!' OR title LIKE ? ESCAPE '!' OR seller_name LIKE ? ESCAPE '!' OR source_no LIKE ? ESCAPE '!')";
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
            $rows[] = $this->castContract($row);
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
     * 更新合同状态（乐观锁：version 必须匹配；不删除任何行）。
     *
     * @param array{from_status?:string,to_status:string,signed?:bool,terminated?:bool} $change
     * @return array<string,mixed> 更新后的整行
     */
    public function updateStatus(string $contractNo, array $change): array
    {
        $current = $this->findContract($contractNo);
        if ($current === null) {
            throw new InvalidArgumentException('合同不存在');
        }
        $toStatus = strtolower(trim((string) ($change['to_status'] ?? '')));
        $fromStatus = strtolower(trim((string) ($change['from_status'] ?? ($current['status'] ?? ''))));
        if (!in_array($toStatus, ContractService::STATUSES, true)) {
            throw new InvalidArgumentException('目标状态非法');
        }
        if ($fromStatus !== (string) $current['status']) {
            throw new RuntimeException('合同状态已变化，请刷新后重试');
        }
        $now = date('Y-m-d H:i:s');
        $signedAt = (bool) ($change['signed'] ?? false) ? $now : ($current['signed_at'] ?? null);
        $terminatedAt = (bool) ($change['terminated'] ?? false) ? $now : ($current['terminated_at'] ?? null);
        $stmt = $this->pdo->prepare(
            'UPDATE ' . self::TABLE . ' SET status=?,version=version+1,updated_at=?,signed_at=?,terminated_at=?'
            . ' WHERE contract_no=? AND version=?'
        );
        $stmt->execute([$toStatus, $now, $signedAt, $terminatedAt, $contractNo, (int) $current['version']]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('合同状态更新冲突（乐观锁），请刷新后重试');
        }
        $fresh = $this->findContract($contractNo);
        if ($fresh === null) {
            throw new RuntimeException('合同状态更新后读取失败');
        }
        return $fresh;
    }

    /**
     * 追加状态事件（dedupe_key 幂等：重复写入返回既有行）。
     *
     * @param array{contract_no:string,event_type:string,from_status?:string,to_status?:string,message?:string,actor?:string,dedupe_key?:string} $event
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
                'INSERT INTO ' . self::EVENT_TABLE . ' (contract_no,event_type,from_status,to_status,message,actor,dedupe_key,occurred_at)'
                . ' VALUES (?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $normalized['contract_no'],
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
            throw new RuntimeException('合同事件写入失败');
        }
        $row = $this->findEvent((string) $normalized['dedupe_key']);
        if ($row === null) {
            throw new RuntimeException('合同事件写入后读取失败');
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
     * 事件列表（按 contract_no，keyset 游标，id DESC）。
     *
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listEvents(string $contractNo, ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
    {
        $contractNo = $this->validateContractNo($contractNo);
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $args = [$contractNo];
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
            . ' WHERE contract_no=?' . $clause . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castEvent($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 合同统计（按状态/签署方式计数 + 金额合计），供看板 KPI 使用。
     *
     * @return array{total:int,by_status:array<string,int>,by_sign_mode:array<string,int>,amount_total:float,active_amount:float}
     */
    public function summary(): array
    {
        $stmt = $this->pdo->query('SELECT status,sign_mode,COUNT(*) AS cnt,COALESCE(SUM(amount),0) AS amount FROM ' . self::TABLE
            . ' GROUP BY status,sign_mode');
        $byStatus = array_fill_keys(ContractService::STATUSES, 0);
        $byMode = array_fill_keys(self::SIGN_MODES, 0);
        $total = 0;
        $amountTotal = 0.0;
        $activeAmount = 0.0;
        foreach (($stmt === false ? [] : ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [])) as $row) {
            $cnt = (int) ($row['cnt'] ?? 0);
            $status = (string) ($row['status'] ?? '');
            $mode = (string) ($row['sign_mode'] ?? '');
            if (array_key_exists($status, $byStatus)) {
                $byStatus[$status] += $cnt;
            }
            if (array_key_exists($mode, $byMode)) {
                $byMode[$mode] += $cnt;
            }
            $total += $cnt;
            $amount = (float) ($row['amount'] ?? 0);
            $amountTotal += $amount;
            if (in_array($status, ['signed', 'active'], true)) {
                $activeAmount += $amount;
            }
        }
        return [
            'total' => $total,
            'by_status' => $byStatus,
            'by_sign_mode' => $byMode,
            'amount_total' => round($amountTotal, 2),
            'active_amount' => round($activeAmount, 2),
        ];
    }

    public function countContracts(): int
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
            'note' => '合同与事件保留 10 年；任何 DELETE 需人工确认（docs/DATABASE-DELETE-POLICY.md）',
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castContract(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'contract_no' => (string) ($row['contract_no'] ?? ''),
            'buyer_id' => (int) ($row['buyer_id'] ?? 0),
            'seller_code' => (string) ($row['seller_code'] ?? ''),
            'seller_name' => (string) ($row['seller_name'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'category' => (string) ($row['category'] ?? ''),
            'amount' => round((float) ($row['amount'] ?? 0), 2),
            'currency' => (string) ($row['currency'] ?? 'CNY'),
            'status' => (string) ($row['status'] ?? 'draft'),
            'source_type' => (string) ($row['source_type'] ?? 'manual'),
            'source_no' => (string) ($row['source_no'] ?? ''),
            'sign_mode' => (string) ($row['sign_mode'] ?? 'online'),
            'start_date' => (string) ($row['start_date'] ?? ''),
            'end_date' => (string) ($row['end_date'] ?? ''),
            'owner' => (string) ($row['owner'] ?? ''),
            'note' => RichText::plainText((string) ($row['note'] ?? '')),
            'dedupe_key' => $row['dedupe_key'] === null ? null : (string) $row['dedupe_key'],
            'version' => (int) ($row['version'] ?? 1),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'signed_at' => $row['signed_at'] === null ? null : (string) $row['signed_at'],
            'terminated_at' => $row['terminated_at'] === null ? null : (string) $row['terminated_at'],
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castEvent(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'contract_no' => (string) ($row['contract_no'] ?? ''),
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
    private function validateContract(array $input): array
    {
        $contractNo = strtoupper(trim((string) ($input['contract_no'] ?? '')));
        if ($contractNo === '') {
            throw new InvalidArgumentException('合同编号不能为空');
        }
        if (preg_match(self::CONTRACT_NO_PATTERN, $contractNo) !== 1) {
            throw new InvalidArgumentException('合同编号格式非法（示例 CT-20261126-0001）');
        }
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            throw new InvalidArgumentException('合同标题不能为空');
        }
        if (mb_strlen($title) > 160) {
            throw new InvalidArgumentException('合同标题最长 160 字符');
        }
        $amount = (float) ($input['amount'] ?? 0);
        if (!is_finite($amount) || $amount <= 0.0 || $amount > self::MAX_AMOUNT) {
            throw new InvalidArgumentException('合同金额必须大于 0 且不超过 ' . self::MAX_AMOUNT);
        }
        $currency = strtoupper(trim((string) ($input['currency'] ?? 'CNY')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('币种必须是 3 位大写字母');
        }
        $status = strtolower(trim((string) ($input['status'] ?? 'draft')));
        if (!in_array($status, ContractService::STATUSES, true)) {
            throw new InvalidArgumentException('合同状态非法');
        }
        $signMode = strtolower(trim((string) ($input['sign_mode'] ?? 'online')));
        if (!in_array($signMode, self::SIGN_MODES, true)) {
            throw new InvalidArgumentException('签署方式非法');
        }
        $sourceType = strtolower(trim((string) ($input['source_type'] ?? 'manual')));
        if (!in_array($sourceType, self::SOURCE_TYPES, true)) {
            throw new InvalidArgumentException('合同来源类型非法');
        }
        $buyerId = (int) ($input['buyer_id'] ?? 0);
        if ($buyerId < 0) {
            throw new InvalidArgumentException('buyer_id 必须为非负整数');
        }
        $sellerCode = trim((string) ($input['seller_code'] ?? ''));
        if (mb_strlen($sellerCode) > 40) {
            throw new InvalidArgumentException('供应商编码最长 40 字符');
        }
        $sellerName = trim((string) ($input['seller_name'] ?? ''));
        if (mb_strlen($sellerName) > 120) {
            throw new InvalidArgumentException('供应商名称最长 120 字符');
        }
        $category = trim((string) ($input['category'] ?? ''));
        if (mb_strlen($category) > 60) {
            throw new InvalidArgumentException('类目最长 60 字符');
        }
        $sourceNo = trim((string) ($input['source_no'] ?? ''));
        if (mb_strlen($sourceNo) > 40) {
            throw new InvalidArgumentException('来源单号最长 40 字符');
        }
        $owner = trim((string) ($input['owner'] ?? ''));
        if (mb_strlen($owner) > 80) {
            throw new InvalidArgumentException('负责人最长 80 字符');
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
        $startDate = $this->validateDate($input['start_date'] ?? null, '开始日期');
        $endDate = $this->validateDate($input['end_date'] ?? null, '结束日期');
        if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
            throw new InvalidArgumentException('结束日期不能早于开始日期');
        }
        $now = date('Y-m-d H:i:s');
        return [
            'contract_no' => $contractNo,
            'buyer_id' => $buyerId,
            'seller_code' => $sellerCode,
            'seller_name' => $sellerName,
            'title' => $title,
            'category' => $category,
            'amount' => $amount,
            'currency' => $currency,
            'status' => $status,
            'source_type' => $sourceType,
            'source_no' => $sourceNo,
            'sign_mode' => $signMode,
            'start_date' => $startDate,
            'end_date' => $endDate,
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
        $contractNo = strtoupper(trim((string) ($event['contract_no'] ?? '')));
        if (preg_match(self::CONTRACT_NO_PATTERN, $contractNo) !== 1) {
            throw new InvalidArgumentException('事件合同编号格式非法');
        }
        $type = strtolower(trim((string) ($event['event_type'] ?? '')));
        if (!in_array($type, ContractService::EVENT_TYPES, true)) {
            throw new InvalidArgumentException('事件类型非法');
        }
        $from = strtolower(trim((string) ($event['from_status'] ?? '')));
        $to = strtolower(trim((string) ($event['to_status'] ?? '')));
        foreach ([$from, $to] as $candidate) {
            if ($candidate !== '' && !in_array($candidate, ContractService::STATUSES, true)) {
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
            $dedupeKey = $contractNo . ':' . $type . ':' . substr(sha1($from . '|' . $to . '|' . $message), 0, 12);
        }
        if (preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $dedupeKey) !== 1) {
            throw new InvalidArgumentException('事件 dedupe_key 格式非法');
        }
        return [
            'contract_no' => $contractNo,
            'event_type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'message' => $message,
            'actor' => $actor,
            'dedupe_key' => $dedupeKey,
            'occurred_at' => (string) ($event['occurred_at'] ?? date('Y-m-d H:i:s')),
        ];
    }

    private function validateContractNo(string $contractNo): string
    {
        $contractNo = strtoupper(trim($contractNo));
        if ($contractNo === '') {
            throw new InvalidArgumentException('合同编号不能为空');
        }
        if (preg_match(self::CONTRACT_NO_PATTERN, $contractNo) !== 1) {
            throw new InvalidArgumentException('合同编号格式非法');
        }
        return $contractNo;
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
