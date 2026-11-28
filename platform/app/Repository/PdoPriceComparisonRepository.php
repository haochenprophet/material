<?php
declare(strict_types=1);

/**
 * 比价与授标快照仓储（M05 F03）：
 * - sc_price_comparison：一次比价/授标计算的完整留痕（comparison_key 幂等 upsert，游标分页）；
 * - 同一 RFQ + 同一报价集指纹只保留一行，重算覆盖快照（created=false），不产生重复行；
 * - 只新增 / 覆盖快照，不删除历史（需要保留审计）；清理需人工确认。
 */
final class PdoPriceComparisonRepository
{
    public const TABLE = 'sc_price_comparison';
    public const MAX_LIMIT = 100;
    public const DEFAULT_LIMIT = 20;
    public const KEY_PATTERN = '/^[A-Za-z0-9._:-]{6,120}$/';
    public const AWARD_MODES = ['auto', 'single', 'split', 'partial', 'none'];
    public const STATUSES = ['computed', 'awarded', 'no_award'];

    private const COLUMNS = 'id,comparison_key,rfq_no,award_mode,status,eligible_count,quote_count,best_supplier_code,'
        . 'lowest_total,awarded_total,savings_amount,ranking_json,award_json,reasons_json,created_at,updated_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 幂等比价快照 upsert：comparison_key 已存在时覆盖内容并返回 created=false。
     *
     * @param array<string,mixed> $input
     * @return array{id:int,comparison_key:string,created:bool,row:array<string,mixed>}
     */
    public function upsert(array $input): array
    {
        $normalized = $this->validate($input);
        $existing = $this->find($normalized['comparison_key']);
        if ($existing !== null) {
            $stmt = $this->pdo->prepare('UPDATE ' . self::TABLE . ' SET rfq_no=?,award_mode=?,status=?,eligible_count=?,quote_count=?,'
                . 'best_supplier_code=?,lowest_total=?,awarded_total=?,savings_amount=?,ranking_json=?,award_json=?,reasons_json=?,updated_at=?'
                . ' WHERE comparison_key=?');
            $stmt->execute([
                $normalized['rfq_no'],
                $normalized['award_mode'],
                $normalized['status'],
                $normalized['eligible_count'],
                $normalized['quote_count'],
                $normalized['best_supplier_code'],
                $normalized['lowest_total'],
                $normalized['awarded_total'],
                $normalized['savings_amount'],
                $normalized['ranking_json'],
                $normalized['award_json'],
                $normalized['reasons_json'],
                $normalized['updated_at'],
                $normalized['comparison_key'],
            ]);
            $fresh = $this->find($normalized['comparison_key']);
            if ($fresh === null) {
                throw new RuntimeException('比价快照更新后读取失败');
            }
            return ['id' => (int) $fresh['id'], 'comparison_key' => $normalized['comparison_key'], 'created' => false, 'row' => $fresh];
        }
        try {
            $stmt = $this->pdo->prepare('INSERT INTO ' . self::TABLE
                . ' (comparison_key,rfq_no,award_mode,status,eligible_count,quote_count,best_supplier_code,lowest_total,'
                . 'awarded_total,savings_amount,ranking_json,award_json,reasons_json,created_at,updated_at)'
                . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([
                $normalized['comparison_key'],
                $normalized['rfq_no'],
                $normalized['award_mode'],
                $normalized['status'],
                $normalized['eligible_count'],
                $normalized['quote_count'],
                $normalized['best_supplier_code'],
                $normalized['lowest_total'],
                $normalized['awarded_total'],
                $normalized['savings_amount'],
                $normalized['ranking_json'],
                $normalized['award_json'],
                $normalized['reasons_json'],
                $normalized['created_at'],
                $normalized['updated_at'],
            ]);
        } catch (PDOException) {
            $again = $this->find($normalized['comparison_key']);
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'comparison_key' => $normalized['comparison_key'], 'created' => false, 'row' => $again];
            }
            throw new RuntimeException('比价快照写入失败');
        }
        $row = $this->find($normalized['comparison_key']);
        if ($row === null) {
            throw new RuntimeException('比价快照写入后读取失败');
        }
        return ['id' => (int) $row['id'], 'comparison_key' => $normalized['comparison_key'], 'created' => true, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function find(string $comparisonKey): ?array
    {
        $comparisonKey = trim($comparisonKey);
        if (preg_match(self::KEY_PATTERN, $comparisonKey) !== 1) {
            throw new InvalidArgumentException('comparison_key 格式非法');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE comparison_key=? LIMIT 1');
        $stmt->execute([$comparisonKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->cast($row) : null;
    }

    /** @return array<string,mixed>|null 某 RFQ 最近一次快照 */
    public function latestForRfq(string $rfqNo): ?array
    {
        $rfqNo = strtoupper(trim($rfqNo));
        if (preg_match(PdoRfqQuoteRepository::RFQ_NO_PATTERN, $rfqNo) !== 1) {
            throw new InvalidArgumentException('RFQ 编号格式非法');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE rfq_no=? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$rfqNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->cast($row) : null;
    }

    /**
     * 快照列表（keyset 游标 + rfq_no/award_mode/status 过滤）。
     *
     * @param array{rfq_no?:string,award_mode?:string,status?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listComparisons(array $filters = [], ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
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
        $rfqNo = strtoupper(trim((string) ($filters['rfq_no'] ?? '')));
        if ($rfqNo !== '') {
            if (preg_match(PdoRfqQuoteRepository::RFQ_NO_PATTERN, $rfqNo) !== 1) {
                throw new InvalidArgumentException('RFQ 编号格式非法');
            }
            $clause .= ' AND rfq_no=?';
            $args[] = $rfqNo;
        }
        $mode = strtolower(trim((string) ($filters['award_mode'] ?? '')));
        if ($mode !== '') {
            if (!in_array($mode, self::AWARD_MODES, true)) {
                throw new InvalidArgumentException('授标模式非法');
            }
            $clause .= ' AND award_mode=?';
            $args[] = $mode;
        }
        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($status !== '') {
            if (!in_array($status, self::STATUSES, true)) {
                throw new InvalidArgumentException('比价状态非法');
            }
            $clause .= ' AND status=?';
            $args[] = $status;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE 1=1' . $clause
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->cast($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 比价统计。
     *
     * @return array{total:int,awarded:int,no_award:int,avg_eligible:float,savings_total:float,by_mode:array<string,int>}
     */
    public function summary(): array
    {
        $byMode = array_fill_keys(self::AWARD_MODES, 0);
        $total = 0;
        $awarded = 0;
        $noAward = 0;
        $eligible = 0;
        $savings = 0.0;
        $stmt = $this->pdo->query('SELECT award_mode,status,COUNT(*) AS cnt,COALESCE(SUM(eligible_count),0) AS eligible,COALESCE(SUM(savings_amount),0) AS savings FROM ' . self::TABLE . ' GROUP BY award_mode,status');
        foreach (($stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC)) ?: [] as $row) {
            $cnt = (int) ($row['cnt'] ?? 0);
            $total += $cnt;
            $mode = (string) ($row['award_mode'] ?? 'auto');
            if (array_key_exists($mode, $byMode)) {
                $byMode[$mode] += $cnt;
            }
            $status = (string) ($row['status'] ?? 'computed');
            if ($status === 'awarded') {
                $awarded += $cnt;
            } elseif ($status === 'no_award') {
                $noAward += $cnt;
            }
            $eligible += (int) ($row['eligible'] ?? 0);
            $savings += (float) ($row['savings'] ?? 0);
        }
        return [
            'total' => $total,
            'awarded' => $awarded,
            'no_award' => $noAward,
            'avg_eligible' => $total > 0 ? round($eligible / $total, 2) : 0.0,
            'savings_total' => round($savings, 2),
            'by_mode' => $byMode,
        ];
    }

    public function countComparisons(): int
    {
        $stmt = $this->pdo->query('SELECT COUNT(*) FROM ' . self::TABLE);
        return (int) ($stmt === false ? 0 : $stmt->fetchColumn());
    }

    public function healthCheck(): bool
    {
        try {
            return $this->pdo->query('SELECT 1 FROM ' . self::TABLE . ' LIMIT 1') !== false;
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
            'note' => '比价快照保留 730 天供审计；清理需人工确认',
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function cast(array $row): array
    {
        $ranking = json_decode((string) ($row['ranking_json'] ?? '[]'), true);
        $award = json_decode((string) ($row['award_json'] ?? '[]'), true);
        $reasons = json_decode((string) ($row['reasons_json'] ?? '[]'), true);
        return [
            'id' => (int) ($row['id'] ?? 0),
            'comparison_key' => (string) ($row['comparison_key'] ?? ''),
            'rfq_no' => (string) ($row['rfq_no'] ?? ''),
            'award_mode' => (string) ($row['award_mode'] ?? 'auto'),
            'status' => (string) ($row['status'] ?? 'computed'),
            'eligible_count' => (int) ($row['eligible_count'] ?? 0),
            'quote_count' => (int) ($row['quote_count'] ?? 0),
            'best_supplier_code' => (string) ($row['best_supplier_code'] ?? ''),
            'lowest_total' => round((float) ($row['lowest_total'] ?? 0), 2),
            'awarded_total' => round((float) ($row['awarded_total'] ?? 0), 2),
            'savings_amount' => round((float) ($row['savings_amount'] ?? 0), 2),
            'ranking' => is_array($ranking) ? array_values(array_filter($ranking, 'is_array')) : [],
            'award' => is_array($award) ? $award : [],
            'reasons' => is_array($reasons) ? array_values(array_filter($reasons, 'is_array')) : [],
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function validate(array $input): array
    {
        $key = trim((string) ($input['comparison_key'] ?? ''));
        if ($key === '') {
            throw new InvalidArgumentException('comparison_key 不能为空');
        }
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new InvalidArgumentException('comparison_key 格式非法');
        }
        $rfqNo = strtoupper(trim((string) ($input['rfq_no'] ?? '')));
        if (preg_match(PdoRfqQuoteRepository::RFQ_NO_PATTERN, $rfqNo) !== 1) {
            throw new InvalidArgumentException('RFQ 编号格式非法');
        }
        $mode = strtolower(trim((string) ($input['award_mode'] ?? 'auto')));
        if (!in_array($mode, self::AWARD_MODES, true)) {
            throw new InvalidArgumentException('授标模式非法');
        }
        $status = strtolower(trim((string) ($input['status'] ?? 'computed')));
        if (!in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('比价状态非法');
        }
        $eligible = max(0, (int) ($input['eligible_count'] ?? 0));
        $quoteCount = max(0, (int) ($input['quote_count'] ?? 0));
        foreach (['lowest_total', 'awarded_total', 'savings_amount'] as $money) {
            $value = (float) ($input[$money] ?? 0);
            if (!is_finite($value) || $value < 0.0) {
                throw new InvalidArgumentException($money . ' 必须为非负数');
            }
        }
        $ranking = $input['ranking'] ?? [];
        $award = $input['award'] ?? [];
        $reasons = $input['reasons'] ?? [];
        if (!is_array($ranking) || !is_array($award) || !is_array($reasons)) {
            throw new InvalidArgumentException('ranking/award/reasons 必须是数组');
        }
        $now = date('Y-m-d H:i:s');
        return [
            'comparison_key' => $key,
            'rfq_no' => $rfqNo,
            'award_mode' => $mode,
            'status' => $status,
            'eligible_count' => $eligible,
            'quote_count' => $quoteCount,
            'best_supplier_code' => mb_substr(strtoupper(trim((string) ($input['best_supplier_code'] ?? ''))), 0, 40),
            'lowest_total' => round((float) ($input['lowest_total'] ?? 0), 4),
            'awarded_total' => round((float) ($input['awarded_total'] ?? 0), 4),
            'savings_amount' => round((float) ($input['savings_amount'] ?? 0), 4),
            'ranking_json' => (string) json_encode(array_values($ranking), JSON_UNESCAPED_UNICODE),
            'award_json' => (string) json_encode($award, JSON_UNESCAPED_UNICODE),
            'reasons_json' => (string) json_encode(array_values($reasons), JSON_UNESCAPED_UNICODE),
            'created_at' => (string) ($input['created_at'] ?? $now),
            'updated_at' => $now,
        ];
    }
}
