<?php
declare(strict_types=1);

/**
 * RFQ / 报价仓储（M05 F02）：
 * - sc_rfq：RFQ 单头（rfq_no 唯一幂等，游标分页）；
 * - sc_rfq_line：需求行（(rfq_no,line_no) 唯一幂等）；
 * - sc_rfq_quote：供应商报价（quote_no 唯一幂等，lines_json 存行级报价，游标分页）。
 *
 * 约定：
 * - 非法参数抛 InvalidArgumentException，由 RfqQuoteService 转 ProcurementException；
 * - 只新增/更新状态，不删除数据；报价作废走状态（withdrawn/rejected），不物理删除；
 * - 全部 SQL 参数绑定 + keyset 游标，异常信息不携带 SQL。
 */
final class PdoRfqQuoteRepository
{
    public const RFQ_TABLE = 'sc_rfq';
    public const LINE_TABLE = 'sc_rfq_line';
    public const QUOTE_TABLE = 'sc_rfq_quote';
    public const MAX_LIMIT = 100;
    public const DEFAULT_LIMIT = 20;
    public const RFQ_NO_PATTERN = '/^RFQ-[A-Z0-9][A-Z0-9-]{4,36}$/';
    public const QUOTE_NO_PATTERN = '/^[A-Z0-9][A-Z0-9._-]{2,47}$/';
    public const SUPPLIER_CODE_PATTERN = '/^[A-Z0-9._-]{1,40}$/';
    public const QUOTE_STATUSES = ['draft', 'submitted', 'accepted', 'rejected', 'withdrawn', 'expired'];
    public const MAX_LINES = 2000;

    private const RFQ_COLUMNS = 'id,rfq_no,requirement_no,buyer_id,title,currency,status,deadline,invited_count,quote_count,'
        . 'dedupe_key,note,created_at,updated_at,closed_at,awarded_at';
    private const LINE_COLUMNS = 'id,rfq_no,line_no,material_part,material_name,brand,package_type,params_text,quantity,unit,target_price,need_date,note,created_at';
    private const QUOTE_COLUMNS = 'id,quote_no,rfq_no,supplier_id,supplier_code,supplier_name,currency,status,tax_rate,'
        . 'payment_days,lead_days_max,subtotal,total_amount,valid_until,lines_json,reasons_json,valid,dedupe_key,submitted_at,updated_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 幂等创建 RFQ（含需求行）：rfq_no / dedupe_key 命中返回既有行。
     *
     * @param array<string,mixed> $input
     * @return array{id:int,rfq_no:string,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function createRfq(array $input): array
    {
        $normalized = $this->validateRfq($input);
        $existing = $this->findRfq($normalized['rfq_no']);
        if ($existing === null && $normalized['dedupe_key'] !== null) {
            $existing = $this->findByDedupeKey((string) $normalized['dedupe_key']);
        }
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'rfq_no' => (string) $existing['rfq_no'], 'created' => false, 'duplicate' => true, 'row' => $existing];
        }
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            try {
                $stmt = $this->pdo->prepare('INSERT INTO ' . self::RFQ_TABLE
                    . ' (rfq_no,requirement_no,buyer_id,title,currency,status,deadline,invited_count,quote_count,dedupe_key,note,created_at,updated_at,closed_at,awarded_at)'
                    . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute([
                    $normalized['rfq_no'],
                    $normalized['requirement_no'],
                    $normalized['buyer_id'],
                    $normalized['title'],
                    $normalized['currency'],
                    $normalized['status'],
                    $normalized['deadline'],
                    count($normalized['supplier_codes']),
                    0,
                    $normalized['dedupe_key'],
                    $normalized['note'],
                    $normalized['created_at'],
                    $normalized['updated_at'],
                    null,
                    null,
                ]);
            } catch (PDOException $e) {
                $again = $this->findRfq($normalized['rfq_no']);
                if ($again === null && $normalized['dedupe_key'] !== null) {
                    $again = $this->findByDedupeKey((string) $normalized['dedupe_key']);
                }
                if ($again !== null) {
                    if ($own) { $this->pdo->rollBack(); }
                    return ['id' => (int) $again['id'], 'rfq_no' => (string) $again['rfq_no'], 'created' => false, 'duplicate' => true, 'row' => $again];
                }
                throw new RuntimeException('RFQ 写入失败', 0, $e);
            }
            foreach ($normalized['lines'] as $line) {
                $this->insertLine($normalized['rfq_no'], $line);
            }
            $row = $this->findRfq($normalized['rfq_no']);
            if ($row === null) {
                throw new RuntimeException('RFQ 写入后读取失败');
            }
            if ($own) { $this->pdo->commit(); }
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return ['id' => (int) $row['id'], 'rfq_no' => (string) $row['rfq_no'], 'created' => true, 'duplicate' => false, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function findRfq(string $rfqNo): ?array
    {
        $rfqNo = $this->validateRfqNo($rfqNo);
        $stmt = $this->pdo->prepare('SELECT ' . self::RFQ_COLUMNS . ' FROM ' . self::RFQ_TABLE . ' WHERE rfq_no=? LIMIT 1');
        $stmt->execute([$rfqNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castRfq($row) : null;
    }

    /** @return array<string,mixed>|null */
    public function findByDedupeKey(string $dedupeKey): ?array
    {
        if (preg_match('/^[A-Za-z0-9._:-]{4,80}$/', $dedupeKey) !== 1) {
            throw new InvalidArgumentException('dedupe_key 格式非法');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::RFQ_COLUMNS . ' FROM ' . self::RFQ_TABLE . ' WHERE dedupe_key=? LIMIT 1');
        $stmt->execute([$dedupeKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castRfq($row) : null;
    }

    /**
     * RFQ 列表（keyset 游标 + status/requirement_no/q 过滤）。
     *
     * @param array{status?:string,q?:string,requirement_no?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listRfqs(array $filters = [], ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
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
            if (!in_array($status, RfqQuoteService::RFQ_STATUSES, true)) {
                throw new InvalidArgumentException('RFQ 状态非法');
            }
            $clause .= ' AND status=?';
            $args[] = $status;
        }
        $requirementNo = strtoupper(trim((string) ($filters['requirement_no'] ?? '')));
        if ($requirementNo !== '') {
            if (mb_strlen($requirementNo) > 40) {
                throw new InvalidArgumentException('需求编号最长 40 字符');
            }
            $clause .= ' AND requirement_no=?';
            $args[] = $requirementNo;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            if (mb_strlen($q) > 60) {
                throw new InvalidArgumentException('查询词最长 60 字符');
            }
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $clause .= " AND (rfq_no LIKE ? ESCAPE '!' OR title LIKE ? ESCAPE '!')";
            $args[] = $like;
            $args[] = $like;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::RFQ_COLUMNS . ' FROM ' . self::RFQ_TABLE . ' WHERE 1=1' . $clause
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castRfq($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /** @return array<int,array<string,mixed>> */
    public function linesOf(string $rfqNo): array
    {
        $rfqNo = $this->validateRfqNo($rfqNo);
        $stmt = $this->pdo->prepare('SELECT ' . self::LINE_COLUMNS . ' FROM ' . self::LINE_TABLE . ' WHERE rfq_no=? ORDER BY line_no ASC LIMIT ' . (self::MAX_LINES + 1));
        $stmt->execute([$rfqNo]);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castLine($row);
        }
        return $rows;
    }

    /**
     * 更新 RFQ 状态（不删除；quote_count 可同步）。
     *
     * @param array{status:string,quote_count?:int,closed?:bool,awarded?:bool} $change
     * @return array<string,mixed>
     */
    public function updateRfqStatus(string $rfqNo, array $change): array
    {
        $current = $this->findRfq($rfqNo);
        if ($current === null) {
            throw new InvalidArgumentException('RFQ 不存在');
        }
        $status = strtolower(trim((string) ($change['status'] ?? '')));
        if (!in_array($status, RfqQuoteService::RFQ_STATUSES, true)) {
            throw new InvalidArgumentException('RFQ 目标状态非法');
        }
        $now = date('Y-m-d H:i:s');
        $closedAt = (bool) ($change['closed'] ?? false) ? $now : ($current['closed_at'] ?? null);
        $awardedAt = (bool) ($change['awarded'] ?? false) ? $now : ($current['awarded_at'] ?? null);
        $quoteCount = array_key_exists('quote_count', $change) ? max(0, (int) $change['quote_count']) : (int) $current['quote_count'];
        $stmt = $this->pdo->prepare('UPDATE ' . self::RFQ_TABLE
            . ' SET status=?,quote_count=?,updated_at=?,closed_at=?,awarded_at=? WHERE rfq_no=?' . ($status !== (string) $current['status'] ? ' AND status=?' : ''));
        $args = [$status, $quoteCount, $now, $closedAt, $awardedAt, $rfqNo];
        if ($status !== (string) $current['status']) { $args[] = (string) $current['status']; }
        $stmt->execute($args);
        if ($status !== (string) $current['status'] && $stmt->rowCount() < 1) {
            throw new RuntimeException('RFQ 状态已变化，请刷新后重试');
        }
        $fresh = $this->findRfq($rfqNo);
        if ($fresh === null) {
            throw new RuntimeException('RFQ 状态更新后读取失败');
        }
        return $fresh;
    }

    /**
     * 幂等写入报价：quote_no / dedupe_key 命中返回既有行（同 RFQ 内幂等）。
     *
     * @param array<string,mixed> $input
     * @return array{id:int,quote_no:string,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function addQuote(array $input): array
    {
        $normalized = $this->validateQuote($input);
        $existing = $this->findQuote($normalized['quote_no']);
        if ($existing === null && $normalized['dedupe_key'] !== null) {
            $existing = $this->findQuoteByDedupeKey((string) $normalized['dedupe_key']);
        }
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'quote_no' => (string) $existing['quote_no'], 'created' => false, 'duplicate' => true, 'row' => $existing];
        }
        try {
            $stmt = $this->pdo->prepare('INSERT INTO ' . self::QUOTE_TABLE
                . ' (quote_no,rfq_no,supplier_id,supplier_code,supplier_name,currency,status,tax_rate,payment_days,lead_days_max,'
                . 'subtotal,total_amount,valid_until,lines_json,reasons_json,valid,dedupe_key,submitted_at,updated_at)'
                . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([
                $normalized['quote_no'],
                $normalized['rfq_no'],
                $normalized['supplier_id'],
                $normalized['supplier_code'],
                $normalized['supplier_name'],
                $normalized['currency'],
                $normalized['status'],
                $normalized['tax_rate'],
                $normalized['payment_days'],
                $normalized['lead_days_max'],
                $normalized['subtotal'],
                $normalized['total_amount'],
                $normalized['valid_until'],
                $normalized['lines_json'],
                $normalized['reasons_json'],
                $normalized['valid'] ? 1 : 0,
                $normalized['dedupe_key'],
                $normalized['submitted_at'],
                $normalized['updated_at'],
            ]);
        } catch (PDOException $e) {
            $again = $this->findQuote($normalized['quote_no']);
            if ($again === null && $normalized['dedupe_key'] !== null) {
                $again = $this->findQuoteByDedupeKey((string) $normalized['dedupe_key']);
            }
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'quote_no' => (string) $again['quote_no'], 'created' => false, 'duplicate' => true, 'row' => $again];
            }
            throw new RuntimeException('报价写入失败', 0, $e);
        }
        $row = $this->findQuote($normalized['quote_no']);
        if ($row === null) {
            throw new RuntimeException('报价写入后读取失败');
        }
        return ['id' => (int) $row['id'], 'quote_no' => (string) $row['quote_no'], 'created' => true, 'duplicate' => false, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function findQuote(string $quoteNo): ?array
    {
        $quoteNo = strtoupper(trim($quoteNo));
        if (preg_match(self::QUOTE_NO_PATTERN, $quoteNo) !== 1) {
            throw new InvalidArgumentException('报价编号格式非法');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::QUOTE_COLUMNS . ' FROM ' . self::QUOTE_TABLE . ' WHERE quote_no=? LIMIT 1');
        $stmt->execute([$quoteNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castQuote($row) : null;
    }

    /** @return array<string,mixed>|null */
    public function findQuoteByDedupeKey(string $dedupeKey): ?array
    {
        if (preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $dedupeKey) !== 1) {
            throw new InvalidArgumentException('报价 dedupe_key 格式非法');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::QUOTE_COLUMNS . ' FROM ' . self::QUOTE_TABLE . ' WHERE dedupe_key=? LIMIT 1');
        $stmt->execute([$dedupeKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castQuote($row) : null;
    }

    /**
     * 报价列表（按键在 RFQ 内游标分页）。
     *
     * @param array{status?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listQuotes(string $rfqNo, array $filters = [], ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
    {
        $rfqNo = $this->validateRfqNo($rfqNo);
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $clause = '';
        $args = [$rfqNo];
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
            if (!in_array($status, self::QUOTE_STATUSES, true)) {
                throw new InvalidArgumentException('报价状态非法');
            }
            $clause .= ' AND status=?';
            $args[] = $status;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::QUOTE_COLUMNS . ' FROM ' . self::QUOTE_TABLE
            . ' WHERE rfq_no=?' . $clause . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castQuote($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 更新报价状态（作废/接受/拒绝都走状态，不删除）。
     *
     * @return array<string,mixed>
     */
    public function updateQuoteStatus(string $quoteNo, string $status): array
    {
        $current = $this->findQuote($quoteNo);
        if ($current === null) {
            throw new InvalidArgumentException('报价不存在');
        }
        $status = strtolower(trim($status));
        if (!in_array($status, self::QUOTE_STATUSES, true)) {
            throw new InvalidArgumentException('报价目标状态非法');
        }
        $stmt = $this->pdo->prepare('UPDATE ' . self::QUOTE_TABLE . ' SET status=?,updated_at=? WHERE quote_no=?' . ($status !== (string) $current['status'] ? ' AND status=?' : ''));
        $args = [$status, date('Y-m-d H:i:s'), strtoupper(trim($quoteNo))];
        if ($status !== (string) $current['status']) { $args[] = (string) $current['status']; }
        $stmt->execute($args);
        if ($status !== (string) $current['status'] && $stmt->rowCount() < 1) {
            throw new RuntimeException('报价状态已变化，请刷新后重试');
        }
        $fresh = $this->findQuote($quoteNo);
        if ($fresh === null) {
            throw new RuntimeException('报价状态更新后读取失败');
        }
        return $fresh;
    }

    /**
     * RFQ 汇总（按状态计数 + 有效报价数 + 最低合计）。
     *
     * @return array{rfq_total:int,by_status:array<string,int>,quote_total:int,valid_quote_total:int,lowest_total:float}
     */
    public function summary(): array
    {
        $byStatus = array_fill_keys(RfqQuoteService::RFQ_STATUSES, 0);
        $rfqTotal = 0;
        $quoteTotal = 0;
        $validTotal = 0;
        $lowest = 0.0;
        $stmt = $this->pdo->query(
            'SELECT status,COUNT(*) AS cnt,NULL AS quote_total,NULL AS valid_cnt,NULL AS lowest FROM ' . self::RFQ_TABLE . ' GROUP BY status'
            . ' UNION ALL '
            . 'SELECT NULL AS status,0 AS cnt,COUNT(*) AS quote_total,COALESCE(SUM(valid),0) AS valid_cnt,MIN(CASE WHEN valid=1 THEN total_amount END) AS lowest FROM ' . self::QUOTE_TABLE
        );
        foreach (($stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC)) ?: [] as $row) {
            $status = $row['status'] ?? null;
            if ($status !== null) {
                $status = (string) $status;
                if (array_key_exists($status, $byStatus)) {
                    $byStatus[$status] += (int) ($row['cnt'] ?? 0);
                }
                $rfqTotal += (int) ($row['cnt'] ?? 0);
                continue;
            }
            $quoteTotal = (int) ($row['quote_total'] ?? 0);
            $validTotal = (int) ($row['valid_cnt'] ?? 0);
            $lowest = round((float) ($row['lowest'] ?? 0), 2);
        }
        return [
            'rfq_total' => $rfqTotal,
            'by_status' => $byStatus,
            'quote_total' => $quoteTotal,
            'valid_quote_total' => $validTotal,
            'lowest_total' => $lowest,
        ];
    }

    public function countRfqs(): int
    {
        $stmt = $this->pdo->query('SELECT COUNT(*) FROM ' . self::RFQ_TABLE);
        return (int) ($stmt === false ? 0 : $stmt->fetchColumn());
    }

    public function healthCheck(): bool
    {
        try {
            return $this->pdo->query('SELECT 1 FROM ' . self::RFQ_TABLE . ' LIMIT 1') !== false;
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
            'note' => 'RFQ/报价保留 730 天；报价作废只改状态，物理删除需人工确认',
        ];
    }

    /** @param array<string,mixed> $line */
    private function insertLine(string $rfqNo, array $line): void
    {
        try {
            $stmt = $this->pdo->prepare('INSERT INTO ' . self::LINE_TABLE
                . ' (rfq_no,line_no,material_part,material_name,brand,package_type,params_text,quantity,unit,target_price,need_date,note,created_at)'
                . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([
                $rfqNo,
                $line['line_no'],
                $line['material_part'],
                $line['material_name'],
                $line['brand'] ?? '',
                $line['package_type'] ?? '',
                $line['params_text'] ?? '',
                $line['quantity'],
                $line['unit'],
                $line['target_price'],
                $line['need_date'],
                $line['note'],
                date('Y-m-d H:i:s'),
            ]);
        } catch (PDOException) {
            // (rfq_no,line_no) 已存在：幂等跳过
        }
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castRfq(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'rfq_no' => (string) ($row['rfq_no'] ?? ''),
            'requirement_no' => (string) ($row['requirement_no'] ?? ''),
            'buyer_id' => (int) ($row['buyer_id'] ?? 0),
            'title' => (string) ($row['title'] ?? ''),
            'currency' => (string) ($row['currency'] ?? 'CNY'),
            'status' => (string) ($row['status'] ?? 'draft'),
            'deadline' => (string) ($row['deadline'] ?? ''),
            'invited_count' => (int) ($row['invited_count'] ?? 0),
            'quote_count' => (int) ($row['quote_count'] ?? 0),
            'dedupe_key' => $row['dedupe_key'] === null ? null : (string) $row['dedupe_key'],
            'note' => (string) ($row['note'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'closed_at' => $row['closed_at'] === null ? null : (string) $row['closed_at'],
            'awarded_at' => $row['awarded_at'] === null ? null : (string) $row['awarded_at'],
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castLine(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'rfq_no' => (string) ($row['rfq_no'] ?? ''),
            'line_no' => (int) ($row['line_no'] ?? 0),
            'material_part' => (string) ($row['material_part'] ?? ''),
            'material_name' => (string) ($row['material_name'] ?? ''),
            'brand' => (string) ($row['brand'] ?? ''),
            'package_type' => (string) ($row['package_type'] ?? ''),
            'params_text' => (string) ($row['params_text'] ?? ''),
            'quantity' => round((float) ($row['quantity'] ?? 0), 4),
            'unit' => (string) ($row['unit'] ?? 'pcs'),
            'target_price' => round((float) ($row['target_price'] ?? 0), 4),
            'need_date' => (string) ($row['need_date'] ?? ''),
            'note' => (string) ($row['note'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castQuote(array $row): array
    {
        $lines = json_decode((string) ($row['lines_json'] ?? '[]'), true);
        $reasons = json_decode((string) ($row['reasons_json'] ?? '[]'), true);
        return [
            'id' => (int) ($row['id'] ?? 0),
            'quote_no' => (string) ($row['quote_no'] ?? ''),
            'rfq_no' => (string) ($row['rfq_no'] ?? ''),
            'supplier_id' => (int) ($row['supplier_id'] ?? 0),
            'supplier_code' => (string) ($row['supplier_code'] ?? ''),
            'supplier_name' => (string) ($row['supplier_name'] ?? ''),
            'currency' => (string) ($row['currency'] ?? 'CNY'),
            'status' => (string) ($row['status'] ?? 'submitted'),
            'tax_rate' => round((float) ($row['tax_rate'] ?? 0), 4),
            'payment_days' => (int) ($row['payment_days'] ?? 0),
            'lead_days_max' => (int) ($row['lead_days_max'] ?? 0),
            'subtotal' => round((float) ($row['subtotal'] ?? 0), 4),
            'total_amount' => round((float) ($row['total_amount'] ?? 0), 4),
            'valid_until' => $row['valid_until'] === null ? null : (string) $row['valid_until'],
            'lines' => is_array($lines) ? array_values(array_filter($lines, 'is_array')) : [],
            'reasons' => is_array($reasons) ? array_values(array_filter($reasons, 'is_array')) : [],
            'valid' => (bool) ($row['valid'] ?? true),
            'dedupe_key' => $row['dedupe_key'] === null ? null : (string) $row['dedupe_key'],
            'submitted_at' => (string) ($row['submitted_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function validateRfq(array $input): array
    {
        $rfqNo = strtoupper(trim((string) ($input['rfq_no'] ?? '')));
        if ($rfqNo === '') {
            throw new InvalidArgumentException('RFQ 编号不能为空');
        }
        if (preg_match(self::RFQ_NO_PATTERN, $rfqNo) !== 1) {
            throw new InvalidArgumentException('RFQ 编号格式非法（示例 RFQ-20261126-0001）');
        }
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 160) {
            throw new InvalidArgumentException('RFQ 标题必填且最长 160 字符');
        }
        $currency = strtoupper(trim((string) ($input['currency'] ?? 'CNY')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('币种必须是 3 位大写字母');
        }
        $lines = $input['lines'] ?? [];
        if (!is_array($lines) || $lines === []) {
            throw new InvalidArgumentException('RFQ 至少需要 1 条需求行');
        }
        if (count($lines) > self::MAX_LINES) {
            throw new InvalidArgumentException('RFQ 需求行最多 ' . self::MAX_LINES . ' 条');
        }
        $normalizedLines = [];
        $seen = [];
        foreach ($lines as $index => $line) {
            if (!is_array($line)) {
                throw new InvalidArgumentException('需求行必须是数组');
            }
            $lineNo = (int) ($line['line_no'] ?? ($index + 1));
            if ($lineNo < 1 || $lineNo > self::MAX_LINES) {
                throw new InvalidArgumentException('需求行号必须在 1–' . self::MAX_LINES . ' 之间');
            }
            if (isset($seen[$lineNo])) {
                throw new InvalidArgumentException('需求行号重复：' . $lineNo);
            }
            $seen[$lineNo] = true;
            $part = trim((string) ($line['material_part'] ?? ''));
            if ($part === '' || mb_strlen($part) > 120) {
                throw new InvalidArgumentException('物料编码必填且最长 120 字符');
            }
            $qty = (float) ($line['quantity'] ?? 0);
            if (!is_finite($qty) || $qty <= 0.0 || $qty > PdoPurchaseRequirementRepository::MAX_QTY) {
                throw new InvalidArgumentException('需求行数量必须大于 0');
            }
            $targetPrice = (float) ($line['target_price'] ?? 0);
            if (!is_finite($targetPrice) || $targetPrice < 0.0) {
                throw new InvalidArgumentException('需求行目标单价不能为负');
            }
            $normalizedLines[] = [
                'line_no' => $lineNo,
                'material_part' => $part,
                'material_name' => mb_substr(trim((string) ($line['material_name'] ?? '')), 0, 160),
                'brand' => mb_substr(trim((string) ($line['brand'] ?? '')), 0, 80),
                'package_type' => mb_substr(trim((string) ($line['package_type'] ?? '')), 0, 64),
                'params_text' => mb_substr(trim((string) ($line['params_text'] ?? '')), 0, 500),
                'quantity' => $qty,
                'unit' => mb_substr(trim((string) ($line['unit'] ?? 'pcs')) ?: 'pcs', 0, 16),
                'target_price' => $targetPrice,
                'need_date' => $this->validateDate($line['need_date'] ?? null, '需求行到货日期'),
                'note' => mb_substr(trim((string) ($line['note'] ?? '')), 0, 500),
            ];
        }
        $supplierCodes = [];
        foreach ((array) ($input['supplier_codes'] ?? []) as $code) {
            $code = strtoupper(trim((string) $code));
            if ($code === '') {
                continue;
            }
            if (preg_match(self::SUPPLIER_CODE_PATTERN, $code) !== 1) {
                throw new InvalidArgumentException('供应商编码非法：' . $code);
            }
            $supplierCodes[$code] = $code;
        }
        $dedupeKey = $input['dedupe_key'] ?? null;
        if ($dedupeKey !== null && $dedupeKey !== '') {
            $dedupeKey = trim((string) $dedupeKey);
            if (preg_match('/^[A-Za-z0-9._:-]{4,80}$/', $dedupeKey) !== 1) {
                throw new InvalidArgumentException('dedupe_key 格式非法');
            }
        } else {
            $dedupeKey = null;
        }
        $status = strtolower(trim((string) ($input['status'] ?? 'draft')));
        if (!in_array($status, RfqQuoteService::RFQ_STATUSES, true)) {
            throw new InvalidArgumentException('RFQ 状态非法');
        }
        $now = date('Y-m-d H:i:s');
        return [
            'rfq_no' => $rfqNo,
            'status' => $status,
            'requirement_no' => mb_substr(strtoupper(trim((string) ($input['requirement_no'] ?? ''))), 0, 40),
            'buyer_id' => max(0, (int) ($input['buyer_id'] ?? 0)),
            'title' => $title,
            'currency' => $currency,
            'deadline' => $this->validateDate($input['deadline'] ?? null, '报价截止日期'),
            'note' => mb_substr(trim((string) ($input['note'] ?? '')), 0, 500),
            'dedupe_key' => $dedupeKey,
            'supplier_codes' => array_values($supplierCodes),
            'lines' => $normalizedLines,
            'created_at' => (string) ($input['created_at'] ?? $now),
            'updated_at' => $now,
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function validateQuote(array $input): array
    {
        $rfqNo = $this->validateRfqNo((string) ($input['rfq_no'] ?? ''));
        $quoteNo = strtoupper(trim((string) ($input['quote_no'] ?? '')));
        if ($quoteNo === '') {
            throw new InvalidArgumentException('报价编号不能为空');
        }
        if (preg_match(self::QUOTE_NO_PATTERN, $quoteNo) !== 1) {
            throw new InvalidArgumentException('报价编号格式非法（大写字母/数字/._-）');
        }
        $supplierCode = strtoupper(trim((string) ($input['supplier_code'] ?? '')));
        if ($supplierCode === '') {
            throw new InvalidArgumentException('供应商编码不能为空');
        }
        if (preg_match(self::SUPPLIER_CODE_PATTERN, $supplierCode) !== 1) {
            throw new InvalidArgumentException('供应商编码格式非法');
        }
        $currency = strtoupper(trim((string) ($input['currency'] ?? 'CNY')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('币种必须是 3 位大写字母');
        }
        $status = strtolower(trim((string) ($input['status'] ?? 'submitted')));
        if (!in_array($status, self::QUOTE_STATUSES, true)) {
            throw new InvalidArgumentException('报价状态非法');
        }
        $taxRate = (float) ($input['tax_rate'] ?? 0);
        if (!is_finite($taxRate) || $taxRate < 0.0 || $taxRate > 1.0) {
            throw new InvalidArgumentException('税率必须在 0–1 之间');
        }
        $paymentDays = (int) ($input['payment_days'] ?? 0);
        if ($paymentDays < 0 || $paymentDays > 365) {
            throw new InvalidArgumentException('账期天数必须在 0–365 之间');
        }
        $lines = $input['lines'] ?? [];
        if (!is_array($lines) || $lines === []) {
            throw new InvalidArgumentException('报价至少需要 1 行明细');
        }
        $normalizedLines = [];
        $maxLead = 0;
        $subtotal = 0.0;
        foreach ($lines as $index => $line) {
            if (!is_array($line)) {
                throw new InvalidArgumentException('报价行必须是数组');
            }
            $lineNo = (int) ($line['line_no'] ?? ($index + 1));
            if ($lineNo < 1 || $lineNo > self::MAX_LINES) {
                throw new InvalidArgumentException('报价行号必须在 1–' . self::MAX_LINES . ' 之间');
            }
            $part = trim((string) ($line['material_part'] ?? ''));
            if ($part === '') {
                throw new InvalidArgumentException('报价行物料编码不能为空');
            }
            $unitPrice = (float) ($line['unit_price'] ?? 0);
            if (!is_finite($unitPrice) || $unitPrice <= 0.0 || $unitPrice > PdoPurchaseRequirementRepository::MAX_TARGET_PRICE) {
                throw new InvalidArgumentException('单价必须大于 0');
            }
            $qty = (float) ($line['quantity'] ?? 0);
            if (!is_finite($qty) || $qty < 0.0) {
                throw new InvalidArgumentException('报价行数量不能为负');
            }
            $leadDays = (int) ($line['lead_days'] ?? 0);
            if ($leadDays < 0 || $leadDays > 365) {
                throw new InvalidArgumentException('交期天数必须在 0–365 之间');
            }
            $moq = (float) ($line['moq'] ?? 1);
            if (!is_finite($moq) || $moq < 0.0) {
                throw new InvalidArgumentException('MOQ 不能为负');
            }
            $maxLead = max($maxLead, $leadDays);
            $lineAmount = round($qty > 0.0 ? $qty * $unitPrice : 0.0, 4);
            $subtotal += $lineAmount;
            $normalizedLines[] = [
                'line_no' => $lineNo,
                'material_part' => $part,
                'unit_price' => round($unitPrice, 4),
                'lead_days' => $leadDays,
                'moq' => round($moq, 4),
                'quantity' => round($qty, 4),
                'line_amount' => $lineAmount,
            ];
        }
        $subtotal = round($subtotal, 4);
        $total = round($subtotal * (1.0 + $taxRate), 4);
        $submittedAt = (string) ($input['submitted_at'] ?? date('Y-m-d H:i:s'));
        $validUntil = $this->validateDate($input['valid_until'] ?? null, '报价有效期');
        $dedupeKey = $input['dedupe_key'] ?? null;
        if ($dedupeKey !== null && $dedupeKey !== '') {
            $dedupeKey = trim((string) $dedupeKey);
            if (preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $dedupeKey) !== 1) {
                throw new InvalidArgumentException('报价 dedupe_key 格式非法');
            }
        } else {
            $dedupeKey = null;
        }
        return [
            'quote_no' => $quoteNo,
            'rfq_no' => $rfqNo,
            'supplier_id' => max(0, (int) ($input['supplier_id'] ?? 0)),
            'supplier_code' => $supplierCode,
            'supplier_name' => mb_substr(trim((string) ($input['supplier_name'] ?? $supplierCode)), 0, 160),
            'currency' => $currency,
            'status' => $status,
            'tax_rate' => $taxRate,
            'payment_days' => $paymentDays,
            'lead_days_max' => $maxLead,
            'subtotal' => $subtotal,
            'total_amount' => $total,
            'valid_until' => $validUntil,
            'lines_json' => (string) json_encode($normalizedLines, JSON_UNESCAPED_UNICODE),
            'reasons_json' => (string) json_encode((array) ($input['reasons'] ?? []), JSON_UNESCAPED_UNICODE),
            'valid' => (bool) ($input['valid'] ?? true),
            'dedupe_key' => $dedupeKey,
            'submitted_at' => $submittedAt,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
    }

    private function validateRfqNo(string $rfqNo): string
    {
        $rfqNo = strtoupper(trim($rfqNo));
        if ($rfqNo === '') {
            throw new InvalidArgumentException('RFQ 编号不能为空');
        }
        if (preg_match(self::RFQ_NO_PATTERN, $rfqNo) !== 1) {
            throw new InvalidArgumentException('RFQ 编号格式非法');
        }
        return $rfqNo;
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
