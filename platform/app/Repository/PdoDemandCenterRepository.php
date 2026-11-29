<?php
declare(strict_types=1);

/**
 * 需求发布中心持久化：需求主档（RFQ 头 + 扩展规格）、平台审核、供应商承接、需求 Trace。
 *
 * 复用 sc_rfq / sc_rfq_line / sc_rfq_quote 作为交易主链，新增表只做扩展，不删除既有数据。
 */
final class PdoDemandCenterRepository
{
    public const PROFILE_TABLE = 'sc_demand_profile';
    public const CLAIM_TABLE = 'sc_demand_claim';
    public const EVENT_TABLE = 'sc_demand_event';

    public const REVIEW_STATUSES = ['pending', 'approved', 'rejected', 'needs_changes'];
    public const CLAIM_STATUSES = ['active', 'withdrawn', 'won', 'lost'];
    private const MAX_LINES = 50;
    public const MIN_CREDIT_SCORE = 550;

    private PdoRfqQuoteRepository $rfq;

    public function __construct(private readonly PDO $pdo)
    {
        $this->rfq = new PdoRfqQuoteRepository($pdo);
    }

    /**
     * 买家信用快照：优先取交易信用账户，缺失时给中性分，审核页明确展示来源。
     *
     * @return array{score:int,level:string,status:string,risk_level:string,source:string}
     */
    public function creditSnapshot(int $buyerId): array
    {
        $default = ['score' => 600, 'level' => 'C', 'status' => 'no_account', 'risk_level' => 'unknown', 'source' => 'default'];
        if ($buyerId < 1) {
            return $default;
        }
        try {
            $stmt = $this->pdo->prepare('SELECT score,status,risk_level FROM sc_trade_credit_account WHERE buyer_id=? ORDER BY score DESC,id DESC LIMIT 1');
            $stmt->execute([$buyerId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return $default;
        }
        if (!is_array($row)) {
            return $default;
        }
        $score = max(300, min(950, (int) ($row['score'] ?? 600)));
        $level = $score >= 800 ? 'A' : ($score >= 700 ? 'B' : ($score >= 600 ? 'C' : 'D'));
        return [
            'score' => $score,
            'level' => $level,
            'status' => (string) ($row['status'] ?? 'active'),
            'risk_level' => (string) ($row['risk_level'] ?? 'low'),
            'source' => 'credit_account',
        ];
    }

    /**
     * 发布需求：RFQ 头/行 + 需求扩展档 + 提交 Trace，同一事务。
     *
     * @param array<string,mixed> $input
     * @return array{rfq_no:string,created:bool,duplicate:bool,rfq:array<string,mixed>,profile:array<string,mixed>}
     */
    public function createDemand(array $input): array
    {
        $normalized = $this->normalizeDemand($input);
        $credit = $this->creditSnapshot($normalized['buyer_id']);

        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            $created = $this->rfq->createRfq([
                'rfq_no' => $normalized['rfq_no'],
                'requirement_no' => '',
                'buyer_id' => $normalized['buyer_id'],
                'title' => $normalized['title'],
                'currency' => $normalized['currency'],
                'status' => 'draft',
                'deadline' => $normalized['deadline'],
                'supplier_codes' => [],
                'lines' => $normalized['lines'],
                'dedupe_key' => $normalized['dedupe_key'],
                'note' => $normalized['note'],
            ]);

            $existing = $this->profile($normalized['rfq_no']);
            if ($existing !== null) {
                if ($own) { $this->pdo->commit(); }
                return ['rfq_no' => $normalized['rfq_no'], 'created' => false, 'duplicate' => true, 'rfq' => $created['row'], 'profile' => $existing];
            }

            $this->pdo->prepare(
                'INSERT INTO ' . self::PROFILE_TABLE
                . ' (rfq_no,buyer_id,buyer_name,buyer_role,category_key,spec_json,quality_requirements,package_price,currency,datasheet_file_key,credit_score,credit_level,review_status,review_note,reviewed_by,reviewed_at,published_at,close_reason,closed_at,created_at,updated_at)'
                . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            )->execute([
                $normalized['rfq_no'], $normalized['buyer_id'], $normalized['buyer_name'], $normalized['buyer_role'],
                $normalized['category_key'], $normalized['spec_json'], $normalized['quality_requirements'],
                $normalized['package_price'], $normalized['currency'], $normalized['datasheet_file_key'] !== '' ? $normalized['datasheet_file_key'] : null,
                $credit['score'], $credit['level'], 'pending', '', null, null, null, '', null,
                $normalized['now'], $normalized['now'],
            ]);
            $this->event($normalized['rfq_no'], 'submitted', $normalized['buyer_id'], $normalized['buyer_role'], '需求已提交平台审核', [
                'credit_score' => $credit['score'],
                'line_count' => count($normalized['lines']),
            ]);
            $profile = $this->profile($normalized['rfq_no']);
            if ($profile === null) {
                throw new RuntimeException('需求扩展档写入后读取失败');
            }
            if ($own) { $this->pdo->commit(); }
            return ['rfq_no' => $normalized['rfq_no'], 'created' => $created['created'], 'duplicate' => $created['duplicate'], 'rfq' => $created['row'], 'profile' => $profile];
        } catch (Throwable $e) {
            if ($own && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    /** @return array<string,mixed>|null */
    public function profile(string $rfqNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::PROFILE_TABLE . ' WHERE rfq_no=? LIMIT 1');
        $stmt->execute([$rfqNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castProfile($row) : null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findDemand(string $rfqNo): ?array
    {
        $rfqNo = strtoupper(trim($rfqNo));
        if ($rfqNo === '') { return null; }
        try {
            $rfq = $this->rfq->findRfq($rfqNo);
            $profile = $this->profile($rfqNo);
        } catch (Throwable) {
            return null;
        }
        if ($rfq === null || $profile === null) { return null; }
        $lines = $this->rfq->linesOf($rfqNo);
        $quotes = $this->rfq->listQuotes($rfqNo, [], null, 20);
        return [
            'rfq' => $rfq,
            'profile' => $profile,
            'lines' => $lines,
            'quotes' => (array) ($quotes['items'] ?? []),
            'claims' => $this->claims($rfqNo),
            'events' => $this->events($rfqNo),
        ];
    }

    /**
     * 需求广场：只展示平台审核通过且未关闭的需求。
     *
     * @param array{status?:string,q?:string,category?:string} $filters
     * @return array<int,array{rfq:array<string,mixed>,profile:array<string,mixed>}>
     */
    public function listPublic(array $filters = [], int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));
        $where = ["p.review_status='approved'", "r.status IN ('open','closed')"];
        $args = [];
        $status = (string) ($filters['status'] ?? '');
        if ($status === 'open' || $status === 'closed') {
            $where[] = 'r.status=?';
            $args[] = $status;
        }
        $category = trim((string) ($filters['category'] ?? ''));
        if ($category !== '') {
            $where[] = 'p.category_key=?';
            $args[] = $category;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $where[] = "(r.title LIKE ? ESCAPE '!' OR r.rfq_no LIKE ? ESCAPE '!' OR p.category_key LIKE ? ESCAPE '!')";
            array_push($args, $like, $like, $like);
        }
        $sql = 'SELECT p.*, r.id AS r_id, r.rfq_no AS r_rfq_no, r.requirement_no AS r_requirement_no, r.buyer_id AS r_buyer_id,'
            . ' r.title AS r_title, r.currency AS r_currency, r.status AS r_status, r.deadline AS r_deadline,'
            . ' r.invited_count AS r_invited_count, r.quote_count AS r_quote_count, r.created_at AS r_created_at,'
            . ' r.updated_at AS r_updated_at, r.closed_at AS r_closed_at, r.awarded_at AS r_awarded_at'
            . ' FROM ' . self::PROFILE_TABLE . ' p JOIN ' . PdoRfqQuoteRepository::RFQ_TABLE . ' r ON r.rfq_no=p.rfq_no'
            . ' WHERE ' . implode(' AND ', $where)
            . " ORDER BY CASE WHEN r.status='open' THEN 0 ELSE 1 END, r.created_at DESC, r.id DESC LIMIT " . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return array_map([$this, 'mapJoined'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return array<int,array{rfq:array<string,mixed>,profile:array<string,mixed>}> */
    public function listMine(int $buyerId, int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));
        if ($buyerId < 1) { return []; }
        $stmt = $this->pdo->prepare('SELECT p.*, r.id AS r_id, r.rfq_no AS r_rfq_no, r.requirement_no AS r_requirement_no, r.buyer_id AS r_buyer_id,'
            . ' r.title AS r_title, r.currency AS r_currency, r.status AS r_status, r.deadline AS r_deadline,'
            . ' r.invited_count AS r_invited_count, r.quote_count AS r_quote_count, r.created_at AS r_created_at,'
            . ' r.updated_at AS r_updated_at, r.closed_at AS r_closed_at, r.awarded_at AS r_awarded_at'
            . ' FROM ' . self::PROFILE_TABLE . ' p JOIN ' . PdoRfqQuoteRepository::RFQ_TABLE . ' r ON r.rfq_no=p.rfq_no'
            . ' WHERE p.buyer_id=? ORDER BY r.created_at DESC, r.id DESC LIMIT ' . $limit);
        $stmt->execute([$buyerId]);
        return array_map([$this, 'mapJoined'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return array<int,array{rfq:array<string,mixed>,profile:array<string,mixed>}> */
    public function listReviewQueue(int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));
        $stmt = $this->pdo->query('SELECT p.*, r.id AS r_id, r.rfq_no AS r_rfq_no, r.requirement_no AS r_requirement_no, r.buyer_id AS r_buyer_id,'
            . ' r.title AS r_title, r.currency AS r_currency, r.status AS r_status, r.deadline AS r_deadline,'
            . ' r.invited_count AS r_invited_count, r.quote_count AS r_quote_count, r.created_at AS r_created_at,'
            . ' r.updated_at AS r_updated_at, r.closed_at AS r_closed_at, r.awarded_at AS r_awarded_at'
            . ' FROM ' . self::PROFILE_TABLE . ' p JOIN ' . PdoRfqQuoteRepository::RFQ_TABLE . ' r ON r.rfq_no=p.rfq_no'
            . " WHERE p.review_status IN ('pending','needs_changes') ORDER BY p.created_at ASC, p.id ASC LIMIT " . $limit);
        return array_map([$this, 'mapJoined'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /**
     * 平台审核：信用分 + 内容风险双门槛；override 允许平台留痕放行。
     *
     * @return array<string,mixed>
     */
    public function review(string $rfqNo, string $decision, string $note, int $actorId, string $actorRole, bool $override = false): array
    {
        $demand = $this->findDemand($rfqNo);
        if ($demand === null) { throw new RuntimeException('需求不存在'); }
        $rfq = $demand['rfq'];
        $profile = $demand['profile'];
        if (!in_array($decision, ['approved', 'rejected', 'needs_changes'], true)) {
            throw new InvalidArgumentException('审核结论非法');
        }
        $credit = $this->creditSnapshot((int) $profile['buyer_id']);
        $flags = $this->contentFlags($rfq, $profile);
        if ($decision === 'approved') {
            if ($credit['score'] < self::MIN_CREDIT_SCORE && !$override) {
                throw new RuntimeException('买家信用分 ' . $credit['score'] . ' 低于公开门槛 ' . self::MIN_CREDIT_SCORE . '，需人工放行并留痕');
            }
            if ($flags !== [] && !$override) {
                throw new RuntimeException('需求命中风险：' . implode('、', $flags) . '；请要求修改或人工放行');
            }
        }
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $status = $decision;
            $this->pdo->prepare('UPDATE ' . self::PROFILE_TABLE . ' SET review_status=?,review_note=?,reviewed_by=?,reviewed_at=?,credit_score=?,credit_level=?,published_at=?,updated_at=? WHERE rfq_no=?')
                ->execute([$status, mb_substr(trim($note), 0, 500), $actorId, $now, $credit['score'], $credit['level'], $decision === 'approved' ? $now : null, $now, $rfq['rfq_no']]);
            $rfqStatus = $decision === 'approved' ? 'open' : ($decision === 'rejected' ? 'cancelled' : 'draft');
            $this->rfq->updateRfqStatus($rfq['rfq_no'], [
                'status' => $rfqStatus,
                'closed' => $decision === 'rejected',
                'note' => mb_substr(trim($note), 0, 500),
            ]);
            $label = ['approved' => '审核通过，已公开到需求广场', 'rejected' => '审核驳回，需求未公开', 'needs_changes' => '需补充资料后重新提交'][$decision];
            $this->event($rfq['rfq_no'], 'review_' . $decision, $actorId, $actorRole, $label . ($override ? '（人工放行）' : ''), [
                'credit_score' => $credit['score'],
                'flags' => $flags,
                'note' => mb_substr(trim($note), 0, 500),
            ]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return ['rfq_no' => $rfq['rfq_no'], 'review_status' => $status, 'credit' => $credit, 'flags' => $flags];
    }

    /**
     * 供应商承接需求：同一供应商重复承接返回既有记录。
     *
     * @return array{claim:array<string,mixed>,created:bool,duplicate:bool}
     */
    public function claim(string $rfqNo, int $supplierId, string $supplierName, string $message = ''): array
    {
        $demand = $this->findDemand($rfqNo);
        if ($demand === null) { throw new RuntimeException('需求不存在'); }
        if ((string) $demand['profile']['review_status'] !== 'approved') {
            throw new RuntimeException('需求尚未通过平台审核');
        }
        if ((string) $demand['rfq']['status'] !== 'open') {
            throw new RuntimeException('需求已停止承接');
        }
        if ($supplierId < 1) { throw new InvalidArgumentException('供应商身份非法'); }
        $existing = $this->claimOf($rfqNo, $supplierId);
        if ($existing !== null) {
            return ['claim' => $existing, 'created' => false, 'duplicate' => true];
        }
        $now = date('Y-m-d H:i:s');
        try {
            $this->pdo->prepare('INSERT INTO ' . self::CLAIM_TABLE . ' (rfq_no,supplier_id,supplier_name,message,status,created_at,updated_at) VALUES (?,?,?,?,\'active\',?,?)')
                ->execute([$rfqNo, $supplierId, mb_substr(trim($supplierName), 0, 120), mb_substr(trim($message), 0, 500), $now, $now]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') { throw $e; }
            $again = $this->claimOf($rfqNo, $supplierId);
            if ($again !== null) { return ['claim' => $again, 'created' => false, 'duplicate' => true]; }
            throw $e;
        }
        $this->event($rfqNo, 'claimed', $supplierId, 'supplier', '供应商已承接需求', ['supplier_name' => $supplierName]);
        $claim = $this->claimOf($rfqNo, $supplierId);
        if ($claim === null) { throw new RuntimeException('承接写入后读取失败'); }
        return ['claim' => $claim, 'created' => true, 'duplicate' => false];
    }

    /** @return array<int,array<string,mixed>> */
    public function claims(string $rfqNo): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::CLAIM_TABLE . ' WHERE rfq_no=? ORDER BY id ASC');
        $stmt->execute([$rfqNo]);
        return array_map([$this, 'castClaim'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return array<string,mixed>|null */
    private function claimOf(string $rfqNo, int $supplierId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::CLAIM_TABLE . ' WHERE rfq_no=? AND supplier_id=? LIMIT 1');
        $stmt->execute([$rfqNo, $supplierId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castClaim($row) : null;
    }

    public function close(string $rfqNo, int $actorId, string $actorRole, string $reason): void
    {
        $demand = $this->findDemand($rfqNo);
        if ($demand === null) { throw new RuntimeException('需求不存在'); }
        $isOwner = (int) $demand['profile']['buyer_id'] === $actorId && $actorId > 0;
        if (!$isOwner && $actorRole !== 'admin') {
            throw new RuntimeException('只有需求发布方或平台可以关闭需求');
        }
        if ((string) $demand['rfq']['status'] === 'closed') { return; }
        if ((string) $demand['rfq']['status'] === 'awarded') {
            throw new RuntimeException('需求已授标，请走合同/订单/售后流程，不能直接关闭');
        }
        $reason = mb_substr(trim($reason), 0, 500);
        if ($reason === '') { $reason = '发布方主动关闭'; }
        $now = date('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE ' . self::PROFILE_TABLE . ' SET close_reason=?,closed_at=?,updated_at=? WHERE rfq_no=?')
                ->execute([$reason, $now, $now, $rfqNo]);
            $this->rfq->updateRfqStatus($rfqNo, ['status' => 'closed', 'closed' => true, 'note' => $reason]);
            $this->event($rfqNo, 'closed', $actorId, $actorRole, '需求已关闭：' . $reason, []);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function events(string $rfqNo): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::EVENT_TABLE . ' WHERE rfq_no=? ORDER BY id ASC');
        $stmt->execute([$rfqNo]);
        return array_map(static fn (array $row): array => [
            'id' => (int) ($row['id'] ?? 0),
            'event_type' => (string) ($row['event_type'] ?? ''),
            'actor_id' => (int) ($row['actor_id'] ?? 0),
            'actor_role' => (string) ($row['actor_role'] ?? ''),
            'message' => (string) ($row['message'] ?? ''),
            'metadata' => json_decode((string) ($row['metadata_json'] ?? '{}'), true) ?: [],
            'created_at' => (string) ($row['created_at'] ?? ''),
        ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** 既有 RFQ 授标后补写需求 Trace；无扩展档的普通 RFQ 直接忽略。 */
    public function recordAward(string $rfqNo, array $result, int $actorId): void
    {
        if ($this->profile($rfqNo) === null) { return; }
        $total = (float) ($result['totals']['total'] ?? 0);
        $this->event($rfqNo, 'awarded', $actorId, 'buyer', '买家已完成授标' . ($total > 0 ? '：合计 ¥' . number_format($total, 2) : ''), [
            'award_mode' => (string) ($result['mode'] ?? ''),
            'awarded' => (bool) ($result['awarded'] ?? false),
        ]);
    }

    /** 授标转订单后补写需求 Trace；无扩展档直接忽略。 */
    public function recordOrders(string $rfqNo, array $orders, int $actorId): void
    {
        if ($orders === [] || $this->profile($rfqNo) === null) { return; }
        $nos = array_values(array_filter(array_map(static fn (array $row): string => (string) ($row['order_no'] ?? ''), $orders), static fn (string $v): bool => $v !== ''));
        if ($nos === []) { return; }
        $this->event($rfqNo, 'ordered', $actorId, 'buyer', '已生成成交订单：' . implode('、', $nos), ['order_nos' => $nos]);
    }

    /**
     * 供应商报价：基于需求行生成 RfqQuote，价格从提交的 price_{line_no} 读取。
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function quote(string $rfqNo, array $input, int $supplierId, string $supplierName): array
    {
        $demand = $this->findDemand($rfqNo);
        if ($demand === null) { throw new RuntimeException('需求不存在'); }
        if ((string) $demand['profile']['review_status'] !== 'approved' || (string) $demand['rfq']['status'] !== 'open') {
            throw new RuntimeException('需求当前不可报价');
        }
        $supplierCode = strtoupper(trim((string) ($input['supplier_code'] ?? '')));
        if ($supplierCode === '') {
            $supplierCode = 'SUP-' . max(1, $supplierId);
        }
        if (preg_match(PdoRfqQuoteRepository::SUPPLIER_CODE_PATTERN, $supplierCode) !== 1) {
            throw new InvalidArgumentException('供应商代码格式非法');
        }
        $lines = [];
        foreach ($demand['lines'] as $line) {
            $lineNo = (int) $line['line_no'];
            $price = (float) ($input['price_' . $lineNo] ?? 0);
            if (!is_finite($price) || $price <= 0) {
                throw new InvalidArgumentException('第 ' . $lineNo . ' 行报价必须大于 0');
            }
            $lines[] = [
                'line_no' => $lineNo,
                'material_part' => (string) $line['material_part'],
                'unit_price' => $price,
                'quantity' => (float) $line['quantity'],
                'lead_days' => max(0, (int) ($input['lead_days'] ?? 0)),
                'moq' => 1,
            ];
        }
        $service = new RfqQuoteService($this->rfq);
        $taxRate = (float) ($input['tax_rate'] ?? 0);
        if ($taxRate > 1 && $taxRate <= 100) { $taxRate = $taxRate / 100; }
        $result = $service->submitQuote([
            'rfq_no' => $rfqNo,
            'quote_no' => '',
            'supplier_id' => $supplierId,
            'supplier_code' => $supplierCode,
            'supplier_name' => $supplierName !== '' ? $supplierName : $supplierCode,
            'tax_rate' => (string) $taxRate,
            'payment_days' => (string) ($input['payment_days'] ?? '0'),
            'lines' => $lines,
            'dedupe_key' => 'demand:' . $supplierId,
        ]);
        if (empty($result['duplicate'])) {
            $this->event($rfqNo, 'quoted', $supplierId, 'supplier', '供应商已提交报价 ' . (string) $result['quote']['quote_no'], [
                'total' => (float) $result['quote']['total_amount'],
                'valid' => (bool) $result['validation']['valid'],
            ]);
        }
        return $result;
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function normalizeDemand(array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        if (mb_strlen($title) < 4 || mb_strlen($title) > 160) {
            throw new InvalidArgumentException('需求标题需 4–160 字');
        }
        $buyerId = max(0, (int) ($input['buyer_id'] ?? 0));
        $buyerName = mb_substr(trim((string) ($input['buyer_name'] ?? '')), 0, 120) ?: '未命名买家';
        $buyerRole = in_array((string) ($input['buyer_role'] ?? ''), ['buyer', 'seller', 'enterprise', 'merchant', 'admin'], true)
            ? (string) $input['buyer_role'] : 'buyer';
        $category = mb_substr(trim((string) ($input['category_key'] ?? '')), 0, 60);
        $spec = trim((string) ($input['spec'] ?? ''));
        if ($spec === '') { throw new InvalidArgumentException('技术规格不能为空'); }
        $quality = trim((string) ($input['quality_requirements'] ?? ''));
        if ($quality === '') { throw new InvalidArgumentException('品质要求不能为空'); }
        $packagePrice = (float) ($input['package_price'] ?? 0);
        if (!is_finite($packagePrice) || $packagePrice < 0) { throw new InvalidArgumentException('打包价格非法'); }
        $currency = strtoupper(trim((string) ($input['currency'] ?? 'CNY')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) { throw new InvalidArgumentException('币种非法'); }
        $deadline = trim((string) ($input['deadline'] ?? ''));
        if ($deadline !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline) !== 1) {
            throw new InvalidArgumentException('截止日期格式必须为 YYYY-MM-DD');
        }
        $lines = $this->normalizeLines($input['lines'] ?? []);
        $dedupeBase = $buyerId . '|' . $title . '|' . $spec . '|' . $quality . '|' . json_encode($lines, JSON_UNESCAPED_UNICODE);
        $dedupeKey = 'demand-' . substr(hash('sha256', $dedupeBase), 0, 24);
        $rfqNo = 'RFQ-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', $dedupeKey), 0, 6));
        $datasheet = trim((string) ($input['datasheet_file_key'] ?? ''));
        if ($datasheet !== '' && preg_match('/^[A-Za-z0-9._-]{8,64}$/', $datasheet) !== 1) {
            throw new InvalidArgumentException('规格书文件 key 格式非法');
        }
        return [
            'rfq_no' => $rfqNo, 'buyer_id' => $buyerId, 'buyer_name' => $buyerName, 'buyer_role' => $buyerRole,
            'title' => $title, 'category_key' => $category,
            'spec_json' => json_encode(['text' => $spec], JSON_UNESCAPED_UNICODE),
            'quality_requirements' => mb_substr($quality, 0, 4000),
            'package_price' => round($packagePrice, 4), 'currency' => $currency,
            'datasheet_file_key' => $datasheet, 'deadline' => $deadline !== '' ? $deadline : null,
            'note' => mb_substr(trim((string) ($input['note'] ?? '')), 0, 500),
            'lines' => $lines, 'dedupe_key' => $dedupeKey, 'now' => date('Y-m-d H:i:s'),
        ];
    }

    /** @param mixed $lines @return array<int,array<string,mixed>> */
    private function normalizeLines(mixed $lines): array
    {
        if (!is_array($lines) || $lines === []) { throw new InvalidArgumentException('至少需要 1 条需求物料'); }
        if (count($lines) > self::MAX_LINES) { throw new InvalidArgumentException('需求物料最多 ' . self::MAX_LINES . ' 条'); }
        $out = [];
        $seen = [];
        foreach (array_values($lines) as $index => $line) {
            if (!is_array($line)) { continue; }
            $part = trim((string) ($line['material_part'] ?? ''));
            if ($part === '') { continue; }
            $no = (int) ($line['line_no'] ?? ($index + 1));
            if ($no < 1 || isset($seen[$no])) { $no = $index + 1; }
            $seen[$no] = true;
            $qty = (float) ($line['quantity'] ?? 0);
            if (!is_finite($qty) || $qty <= 0) { throw new InvalidArgumentException('第 ' . $no . ' 行数量必须大于 0'); }
            $target = (float) ($line['target_price'] ?? 0);
            if (!is_finite($target) || $target < 0) { throw new InvalidArgumentException('第 ' . $no . ' 行目标单价非法'); }
            $needDate = trim((string) ($line['need_date'] ?? ''));
            if ($needDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $needDate) !== 1) {
                throw new InvalidArgumentException('第 ' . $no . ' 行到货日期格式非法');
            }
            $out[] = [
                'line_no' => $no,
                'material_part' => mb_substr($part, 0, 120),
                'material_name' => mb_substr(trim((string) ($line['material_name'] ?? '')), 0, 160),
                'quantity' => $qty,
                'unit' => mb_substr(trim((string) ($line['unit'] ?? 'pcs')) ?: 'pcs', 0, 16),
                'target_price' => $target,
                'need_date' => $needDate !== '' ? $needDate : null,
                'note' => mb_substr(trim((string) ($line['note'] ?? '')), 0, 500),
            ];
        }
        if ($out === []) { throw new InvalidArgumentException('至少需要 1 条有效需求物料'); }
        return $out;
    }

    /** @param array<string,mixed> $rfq @param array<string,mixed> $profile @return array<int,string> */
    private function contentFlags(array $rfq, array $profile): array
    {
        $text = (string) ($rfq['title'] ?? '') . "\n" . (string) ($profile['spec_text'] ?? '') . "\n" . (string) ($profile['quality_requirements'] ?? '');
        $flags = [];
        if (preg_match('/(?:\+?86[- ]?)?1[3-9]\d{9}/', $text) === 1) { $flags[] = '手机号'; }
        if (preg_match('/(微信|加v|vx|qq号|二维码)/iu', $text) === 1) { $flags[] = '站外联系方式'; }
        if (preg_match('/(刷单|返利|代购|推广|广告|引流)/u', $text) === 1) { $flags[] = '广告词'; }
        if (preg_match('#https?://#i', (string) ($rfq['title'] ?? '')) === 1) { $flags[] = '标题外链'; }
        return $flags;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castProfile(array $row): array
    {
        $spec = json_decode((string) ($row['spec_json'] ?? '{}'), true);
        return [
            'id' => (int) ($row['id'] ?? 0),
            'rfq_no' => (string) ($row['rfq_no'] ?? ''),
            'buyer_id' => (int) ($row['buyer_id'] ?? 0),
            'buyer_name' => (string) ($row['buyer_name'] ?? ''),
            'buyer_role' => (string) ($row['buyer_role'] ?? ''),
            'category_key' => (string) ($row['category_key'] ?? ''),
            'spec_json' => is_array($spec) ? $spec : [],
            'spec_text' => is_array($spec) ? (string) ($spec['text'] ?? '') : '',
            'quality_requirements' => (string) ($row['quality_requirements'] ?? ''),
            'package_price' => (float) ($row['package_price'] ?? 0),
            'currency' => (string) ($row['currency'] ?? 'CNY'),
            'datasheet_file_key' => $row['datasheet_file_key'] !== null ? (string) $row['datasheet_file_key'] : '',
            'credit_score' => (int) ($row['credit_score'] ?? 0),
            'credit_level' => (string) ($row['credit_level'] ?? 'C'),
            'review_status' => (string) ($row['review_status'] ?? 'pending'),
            'review_note' => (string) ($row['review_note'] ?? ''),
            'reviewed_at' => $row['reviewed_at'] ?? null,
            'published_at' => $row['published_at'] ?? null,
            'close_reason' => (string) ($row['close_reason'] ?? ''),
            'closed_at' => $row['closed_at'] ?? null,
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castClaim(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'rfq_no' => (string) ($row['rfq_no'] ?? ''),
            'supplier_id' => (int) ($row['supplier_id'] ?? 0),
            'supplier_name' => (string) ($row['supplier_name'] ?? ''),
            'message' => (string) ($row['message'] ?? ''),
            'status' => (string) ($row['status'] ?? 'active'),
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }

    /** @param array<string,mixed> $row @return array{rfq:array<string,mixed>,profile:array<string,mixed>} */
    private function mapJoined(array $row): array
    {
        $profileRow = $row;
        unset($profileRow['r_id'], $profileRow['r_rfq_no'], $profileRow['r_requirement_no'], $profileRow['r_buyer_id'], $profileRow['r_title'], $profileRow['r_currency'], $profileRow['r_status'], $profileRow['r_deadline'], $profileRow['r_invited_count'], $profileRow['r_quote_count'], $profileRow['r_created_at'], $profileRow['r_updated_at'], $profileRow['r_closed_at'], $profileRow['r_awarded_at']);
        return [
            'profile' => $this->castProfile($profileRow),
            'rfq' => [
                'id' => (int) ($row['r_id'] ?? 0),
                'rfq_no' => (string) ($row['r_rfq_no'] ?? ''),
                'requirement_no' => (string) ($row['r_requirement_no'] ?? ''),
                'buyer_id' => (int) ($row['r_buyer_id'] ?? 0),
                'title' => (string) ($row['r_title'] ?? ''),
                'currency' => (string) ($row['r_currency'] ?? 'CNY'),
                'status' => (string) ($row['r_status'] ?? 'draft'),
                'deadline' => (string) ($row['r_deadline'] ?? ''),
                'invited_count' => (int) ($row['r_invited_count'] ?? 0),
                'quote_count' => (int) ($row['r_quote_count'] ?? 0),
                'created_at' => (string) ($row['r_created_at'] ?? ''),
                'updated_at' => (string) ($row['r_updated_at'] ?? ''),
                'closed_at' => $row['r_closed_at'] ?? null,
                'awarded_at' => $row['r_awarded_at'] ?? null,
            ],
        ];
    }

    /** @param array<string,mixed> $meta */
    private function event(string $rfqNo, string $type, int $actorId, string $actorRole, string $message, array $meta = []): void
    {
        try {
            $this->pdo->prepare('INSERT INTO ' . self::EVENT_TABLE . ' (rfq_no,event_type,actor_id,actor_role,message,metadata_json,created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$rfqNo, $type, $actorId, $actorRole, mb_substr($message, 0, 255), json_encode($meta, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s')]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') { throw $e; }
        }
    }
}
