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
    private const MAX_LINES = 2000;
    public const MIN_CREDIT_SCORE = 550;

    private PdoRfqQuoteRepository $rfq;

    public function __construct(private readonly PDO $pdo)
    {
        $this->rfq = new PdoRfqQuoteRepository($pdo);
    }

    public function connection(): PDO
    {
        return $this->pdo;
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
        $draft = !empty($input['draft']);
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
                . ' (rfq_no,buyer_id,buyer_name,buyer_role,category_key,spec_json,quality_requirements,package_price,estimated_total,currency,datasheet_file_key,credit_score,credit_level,review_status,review_note,reviewed_by,reviewed_at,published_at,close_reason,closed_at,created_at,updated_at)'
                . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            )->execute([
                $normalized['rfq_no'], $normalized['buyer_id'], $normalized['buyer_name'], $normalized['buyer_role'],
                $normalized['category_key'], $normalized['spec_json'], $normalized['quality_requirements'],
                $normalized['package_price'], $normalized['estimated_total'], $normalized['currency'], $normalized['datasheet_file_key'] !== '' ? $normalized['datasheet_file_key'] : null,
                $credit['score'], $credit['level'], $draft ? 'draft' : 'pending', '', null, null, null, '', null,
                $normalized['now'], $normalized['now'],
            ]);
            $this->event($normalized['rfq_no'], $draft ? 'draft_saved' : 'submitted', $normalized['buyer_id'], $normalized['buyer_role'], $draft ? '需求草稿已保存' : '需求已提交平台审核', [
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

    /** 草稿提交审核：仅发布方本人、仅 draft 状态。 */
    public function submitDraft(string $rfqNo, int $buyerId): array
    {
        $rfqNo = strtoupper(trim($rfqNo));
        if ($rfqNo === '' || $buyerId < 1) { throw new InvalidArgumentException('需求编号或用户非法'); }
        $profile = $this->profile($rfqNo);
        if ($profile === null) { throw new RuntimeException('需求草稿不存在'); }
        if ((int) ($profile['buyer_id'] ?? 0) !== $buyerId) { throw new RuntimeException('只能提交自己创建的需求草稿'); }
        if ((string) ($profile['review_status'] ?? '') !== 'draft') { throw new RuntimeException('该需求不是草稿状态'); }
        $now = date('Y-m-d H:i:s');
        $this->pdo->prepare("UPDATE " . self::PROFILE_TABLE . " SET review_status='pending',updated_at=? WHERE rfq_no=?")->execute([$now, $rfqNo]);
        $this->event($rfqNo, 'submitted', $buyerId, (string) ($profile['buyer_role'] ?? 'buyer'), '需求草稿已提交平台审核', []);
        $fresh = $this->profile($rfqNo);
        if ($fresh === null) { throw new RuntimeException('提交后读取需求失败'); }
        return $fresh;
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
        $lineTotal = array_sum(array_map(static fn (array $line): float => (float) ($line['quantity'] ?? 0) * (float) ($line['target_price'] ?? 0), $lines));
        if ((float) $profile['estimated_total'] <= 0 && $lineTotal > 0) { $profile['estimated_total'] = round($lineTotal, 4); }
        $quotes = $this->rfq->listQuotes($rfqNo, [], null, 20);
        $quoteRows = (array) ($quotes['items'] ?? []);
        $versionRepo = new PdoDemandQuoteVersionRepository($this->pdo);
        foreach ($quoteRows as &$quoteRow) {
            $quoteRow['attachments'] = $this->quoteAttachments((string) ($quoteRow['quote_no'] ?? ''));
            try {
                $active = $versionRepo->ensureInitial($quoteRow);
                $quoteRow['versions'] = $versionRepo->versions((string) ($quoteRow['quote_no'] ?? ''));
                $quoteRow['effective_total'] = (float) ($active['total_amount'] ?? $quoteRow['total_amount']);
                $quoteRow['effective_lines'] = is_array($active['lines'] ?? null) ? $active['lines'] : [];
            } catch (Throwable) {
                $quoteRow['versions'] = [];
                $quoteRow['effective_total'] = (float) ($quoteRow['total_amount'] ?? 0);
                $quoteRow['effective_lines'] = [];
            }
        }
        unset($quoteRow);
        return [
            'rfq' => $rfq,
            'profile' => $profile,
            'lines' => $lines,
            'quotes' => $quoteRows,
            'claims' => $this->claims($rfqNo),
            'deposits' => $this->deposits($rfqNo),
            'feedback' => $this->feedback($rfqNo),
            'negotiations' => (new PdoDemandNegotiationRepository($this->pdo))->listFor($rfqNo),
            'comparison' => $this->quoteComparison($lines, $quoteRows),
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
        $sql = 'SELECT p.*, (SELECT COALESCE(SUM(l.quantity*l.target_price),0) FROM sc_rfq_line l WHERE l.rfq_no=p.rfq_no) AS calc_total, r.id AS r_id, r.rfq_no AS r_rfq_no, r.requirement_no AS r_requirement_no, r.buyer_id AS r_buyer_id,'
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
        $stmt = $this->pdo->prepare('SELECT p.*, (SELECT COALESCE(SUM(l.quantity*l.target_price),0) FROM sc_rfq_line l WHERE l.rfq_no=p.rfq_no) AS calc_total, r.id AS r_id, r.rfq_no AS r_rfq_no, r.requirement_no AS r_requirement_no, r.buyer_id AS r_buyer_id,'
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
        $stmt = $this->pdo->query('SELECT p.*, (SELECT COALESCE(SUM(l.quantity*l.target_price),0) FROM sc_rfq_line l WHERE l.rfq_no=p.rfq_no) AS calc_total, r.id AS r_id, r.rfq_no AS r_rfq_no, r.requirement_no AS r_requirement_no, r.buyer_id AS r_buyer_id,'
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
        $eligibility = $this->supplierEligibility($supplierId);
        if ($eligibility !== null && empty($eligibility['eligible'])) {
            throw new RuntimeException('供应商资格校验未通过：' . (string) ($eligibility['reason'] ?? '供应商状态或资质无效'));
        }
        $existing = $this->claimOf($rfqNo, $supplierId);
        if ($existing !== null) {
            return ['claim' => $existing, 'created' => false, 'duplicate' => true, 'deposit' => $this->depositFor($rfqNo, $supplierId)];
        }
        $now = date('Y-m-d H:i:s');
        try {
            $this->pdo->prepare('INSERT INTO ' . self::CLAIM_TABLE . ' (rfq_no,supplier_id,supplier_name,message,status,created_at,updated_at) VALUES (?,?,?,?,\'active\',?,?)')
                ->execute([$rfqNo, $supplierId, mb_substr(trim($supplierName), 0, 120), mb_substr(trim($message), 0, 500), $now, $now]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000') { throw $e; }
            $again = $this->claimOf($rfqNo, $supplierId);
            if ($again !== null) { return ['claim' => $again, 'created' => false, 'duplicate' => true, 'deposit' => $this->depositFor($rfqNo, $supplierId)]; }
            throw $e;
        }
        $package = (float) $demand['profile']['package_price'];
        $depositAmount = $package >= 50000 ? round($package * 0.05, 2) : 0.0;
        $this->pdo->prepare('INSERT INTO sc_demand_deposit (rfq_no,supplier_id,amount,status,note,created_at,updated_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([$rfqNo, $supplierId, $depositAmount, $depositAmount > 0 ? 'pending' : 'waived', $depositAmount > 0 ? '承接保证金 5%，待平台确认' : '未达保证金门槛', $now, $now]);
        $this->event($rfqNo, 'claimed', $supplierId, 'supplier', '供应商已承接需求', ['supplier_name' => $supplierName, 'deposit_amount' => $depositAmount]);
        $claim = $this->claimOf($rfqNo, $supplierId);
        if ($claim === null) { throw new RuntimeException('承接写入后读取失败'); }
        return ['claim' => $claim, 'created' => true, 'duplicate' => false, 'deposit' => $this->depositFor($rfqNo, $supplierId)];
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

    /** @param array<string,mixed> $meta */
    public function traceEvent(string $rfqNo, string $type, int $actorId, string $actorRole, string $message, array $meta = []): void
    {
        $this->event($rfqNo, $type, $actorId, $actorRole, $message, $meta);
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
        if ($this->claimOf($rfqNo, $supplierId) === null) {
            throw new RuntimeException('请先承接需求后再报价');
        }
        $deposit = $this->depositFor($rfqNo, $supplierId);
        if ($deposit !== null && (float) $deposit['amount'] > 0 && !in_array((string) $deposit['status'], ['confirmed', 'waived'], true)) {
            throw new RuntimeException('请先完成/确认承接保证金后再报价');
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
            'dedupe_key' => 'demand:' . $rfqNo . ':' . $supplierId,
        ]);
        try { (new PdoDemandQuoteVersionRepository($this->pdo))->ensureInitial($result['quote']); } catch (Throwable) { /* 版本表未就绪不影响首报价 */ }
        if (empty($result['duplicate'])) {
            $this->event($rfqNo, 'quoted', $supplierId, 'supplier', '供应商已提交报价 ' . (string) $result['quote']['quote_no'], [
                'total' => (float) $result['quote']['total_amount'],
                'valid' => (bool) $result['validation']['valid'],
            ]);
            $fileKey = trim((string) ($input['attachment_file_key'] ?? ''));
            if ($fileKey !== '') {
                $this->addQuoteAttachment($rfqNo, (string) $result['quote']['quote_no'], $fileKey, (string) ($input['attachment_label'] ?? '报价规格书'), (string) ($input['attachment_kind'] ?? 'datasheet'));
            }
        }
        return $result;
    }

    /**
     * 推荐供应商：先按需求料号匹配在售商品，再回退到高评分合格供应商。
     * @return array<int,array<string,mixed>>
     */
    public function recommendSuppliers(string $rfqNo, int $limit = 5): array
    {
        $demand = $this->findDemand($rfqNo);
        if ($demand === null) { return []; }
        $limit = max(1, min(10, $limit));
        $parts = [];
        foreach ($demand['lines'] as $line) {
            $part = trim((string) ($line['material_part'] ?? ''));
            if ($part !== '') { $parts[strtoupper($part)] = $part; }
        }
        if ($parts === []) { return $this->fallbackSuppliers($limit); }
        $placeholders = implode(',', array_fill(0, count($parts), '?'));
        try {
            $stmt = $this->pdo->prepare('SELECT store_id,store_name,part_no FROM sc_store_product_directory WHERE status=\'listed\' AND part_no IN (' . $placeholders . ') LIMIT 100');
            $stmt->execute(array_values($parts));
            $matched = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $sid = (int) ($row['store_id'] ?? 0);
                if ($sid < 1) { continue; }
                $matched[$sid]['name'] = (string) ($row['store_name'] ?? '');
                $matched[$sid]['parts'][strtoupper((string) $row['part_no'])] = (string) $row['part_no'];
            }
            if ($matched !== []) {
                $ids = array_keys($matched);
                $in = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $this->pdo->prepare('SELECT id,code,name,status,rating,lead_days FROM sc_supplier WHERE status IN (\'qualified\',\'active\') AND store_id IN (' . $in . ') ORDER BY rating DESC, id ASC LIMIT ' . $limit);
                $stmt->execute($ids);
                $out = [];
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $sid = (int) ($row['store_id'] ?? 0);
                    $out[] = [
                        'supplier_id' => (int) ($row['id'] ?? 0), 'supplier_code' => (string) ($row['code'] ?? ''),
                        'supplier_name' => (string) ($row['name'] ?? ''), 'rating' => (float) ($row['rating'] ?? 0),
                        'lead_days' => (int) ($row['lead_days'] ?? 0),
                        'matched_parts' => array_values($matched[$sid]['parts'] ?? []),
                        'reason' => '在售料号匹配：' . implode('、', array_values($matched[$sid]['parts'] ?? [])),
                    ];
                }
                if ($out !== []) { return $out; }
            }
        } catch (Throwable) {
            // 目录/供应商扩展字段未就绪时回退到供应商主数据。
        }
        return $this->fallbackSuppliers($limit);
    }

    /** @return array<int,array<string,mixed>> */
    private function fallbackSuppliers(int $limit): array
    {
        try {
            $stmt = $this->pdo->query('SELECT id,code,name,status,rating,lead_days FROM sc_supplier WHERE status IN (\'qualified\',\'active\') ORDER BY rating DESC, id ASC LIMIT ' . max(1, min(10, $limit)));
            return array_map(static fn (array $row): array => [
                'supplier_id' => (int) ($row['id'] ?? 0), 'supplier_code' => (string) ($row['code'] ?? ''),
                'supplier_name' => (string) ($row['name'] ?? ''), 'rating' => (float) ($row['rating'] ?? 0),
                'lead_days' => (int) ($row['lead_days'] ?? 0), 'matched_parts' => [],
                'reason' => '高评分合格供应商',
            ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * 供应商匹配 v2：料号覆盖 + 库存覆盖 + 价格竞争力 + 履约评分 + 交期，
     * 输出 0-100 匹配分与可解释原因。
     * @return array<int,array<string,mixed>>
     */
    public function recommendSuppliersV2(string $rfqNo, int $limit = 5, array $weights = []): array
    {
        $weights = array_merge(['coverage' => 0.35, 'stock' => 0.15, 'price' => 0.15, 'rating' => 0.10, 'lead' => 0.10, 'feedback' => 0.15], $weights);
        $demand = $this->findDemand($rfqNo);
        if ($demand === null) { return $this->fallbackSuppliers($limit); }
        $limit = max(1, min(10, $limit));
        $parts = [];
        foreach ($demand['lines'] as $line) {
            $part = trim((string) ($line['material_part'] ?? ''));
            if ($part === '') { continue; }
            $key = strtoupper($part);
            $parts[$key] = [
                'part' => $part, 'quantity' => (float) ($line['quantity'] ?? 0),
                'target_price' => (float) ($line['target_price'] ?? 0),
            ];
        }
        if ($parts === []) { return $this->fallbackSuppliers($limit); }
        $feedbackScores = [];
        try { $feedbackScores = (new PdoDemandRecommendationEventRepository($this->pdo))->supplierScores(); } catch (Throwable) { $feedbackScores = []; }
        $placeholders = implode(',', array_fill(0, count($parts), '?'));
        try {
            $stmt = $this->pdo->prepare('SELECT store_id,store_name,part_no,price,quantity FROM sc_store_product_directory WHERE status=\'listed\' AND part_no IN (' . $placeholders . ') LIMIT 200');
            $stmt->execute(array_values(array_map(static fn (array $v): string => $v['part'], $parts)));
            $matched = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $sid = (int) ($row['store_id'] ?? 0);
                $key = strtoupper((string) ($row['part_no'] ?? ''));
                if ($sid < 1 || !isset($parts[$key])) { continue; }
                $matched[$sid]['name'] = (string) ($row['store_name'] ?? '');
                $matched[$sid]['parts'][$key] = [
                    'part' => (string) $row['part_no'], 'price' => (float) ($row['price'] ?? 0),
                    'quantity' => (float) ($row['quantity'] ?? 0),
                ];
            }
            if ($matched !== []) {
                $ids = array_keys($matched);
                $in = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $this->pdo->prepare('SELECT id,code,name,status,rating,lead_days,store_id FROM sc_supplier WHERE status IN (\'qualified\',\'active\') AND store_id IN (' . $in . ')');
                $stmt->execute($ids);
                $out = [];
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $sid = (int) ($row['store_id'] ?? 0);
                    $matchedRows = $matched[$sid]['parts'] ?? [];
                    if ($matchedRows === []) { continue; }
                    $matchedCount = count($matchedRows);
                    $requiredQty = 0.0; $stockQty = 0.0;
                    foreach ($matchedRows as $key => $item) {
                        $requiredQty += (float) ($parts[$key]['quantity'] ?? 0);
                        $stockQty += max(0, (float) $item['quantity']);
                    }
                    $stockCover = $requiredQty > 0 ? min(1.0, $stockQty / $requiredQty) : 1.0;
                    $priceScore = 0.5; $priceSamples = 0; $priceGapSum = 0.0;
                    foreach ($matchedRows as $key => $item) {
                        $target = (float) ($parts[$key]['target_price'] ?? 0);
                        $price = (float) $item['price'];
                        if ($target > 0 && $price > 0) {
                            $gap = ($price - $target) / $target;
                            $priceGapSum += $gap; $priceSamples++;
                        }
                    }
                    if ($priceSamples > 0) {
                        $avgGap = $priceGapSum / $priceSamples;
                        $priceScore = $avgGap <= 0 ? 1.0 : max(0.0, 1.0 - min(1.0, $avgGap));
                    }
                    $rating = (float) ($row['rating'] ?? 0);
                    $ratingScore = min(1.0, max(0.0, $rating / 5.0));
                    $lead = (int) ($row['lead_days'] ?? 0);
                    $leadScore = $lead <= 0 ? 0.5 : max(0.0, 1.0 - min(1.0, $lead / 30.0));
                    $coverage = $matchedCount / max(1, count($parts));
                    $feedback = isset($feedbackScores[(int) ($row['id'] ?? 0)]) ? (int) $feedbackScores[(int) ($row['id'] ?? 0)] : 50;
                    $feedbackScore = $feedback / 100;
                    $score = round(($coverage * (float) $weights['coverage'] + $stockCover * (float) $weights['stock'] + $priceScore * (float) $weights['price'] + $ratingScore * (float) $weights['rating'] + $leadScore * (float) $weights['lead'] + $feedbackScore * (float) $weights['feedback']) * 100, 1);
                    $reasons = [
                        '料号覆盖 ' . $matchedCount . '/' . count($parts),
                        $stockCover >= 1 ? '库存可覆盖' : '库存覆盖 ' . round($stockCover * 100) . '%',
                        $priceSamples > 0 ? '报价偏差 ' . round(($priceGapSum / $priceSamples) * 100, 1) . '%' : '暂无报价基准',
                        '评分 ' . number_format($rating, 1),
                        '交期 ' . $lead . ' 天',
                        '历史反馈 ' . $feedback . ' 分',
                    ];
                    $out[] = [
                        'supplier_id' => (int) ($row['id'] ?? 0), 'supplier_code' => (string) ($row['code'] ?? ''),
                        'supplier_name' => (string) ($row['name'] ?? ''), 'rating' => $rating, 'lead_days' => $lead,
                        'score' => $score,
                        'score_breakdown' => ['coverage' => round($coverage * 100, 1), 'stock' => round($stockCover * 100, 1), 'price' => round($priceScore * 100, 1), 'rating' => round($ratingScore * 100, 1), 'lead' => round($leadScore * 100, 1), 'feedback' => round($feedbackScore * 100, 1)],
                        'matched_parts' => array_values(array_map(static fn (array $item): string => (string) $item['part'], $matchedRows)),
                        'in_stock_qty' => $stockQty,
                        'required_qty' => $requiredQty,
                        'reasons' => $reasons,
                        'reason' => implode('；', $reasons),
                    ];
                }
                if ($out !== []) {
                    usort($out, static fn (array $a, array $b): int => ($b['score'] <=> $a['score']) ?: ((int) $a['supplier_id'] <=> (int) $b['supplier_id']));
                    return array_slice($out, 0, $limit);
                }
            }
        } catch (Throwable) {
            // 旧库缺少 price/quantity/store_id 时走基础匹配。
        }
        $fallback = $this->recommendSuppliers($rfqNo, $limit);
        foreach ($fallback as &$row) {
            $row['score'] = round(min(100.0, max(0.0, (float) ($row['rating'] ?? 0) / 5 * 60 + 20)), 1);
            $row['score_breakdown'] = ['coverage' => 0, 'stock' => 0, 'price' => 0, 'rating' => (float) ($row['rating'] ?? 0) / 5 * 100, 'lead' => 0, 'feedback' => 50];
            $row['reasons'] = [$row['reason'] ?? '高评分合格供应商'];
        }
        unset($row);
        return $fallback;
    }

    /** @return array<string,mixed>|null */
    public function supplierEligibility(int $supplierId): ?array
    {
        if ($supplierId < 1) { return null; }
        try {
            $stmt = $this->pdo->prepare('SELECT id,code,name,status,rating,lead_days FROM sc_supplier WHERE id=? LIMIT 1');
            $stmt->execute([$supplierId]);
            $supplier = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($supplier)) { return null; }
            $qual = $this->pdo->prepare("SELECT COUNT(*) FROM sc_supplier_qualification WHERE supplier_id=? AND status='valid' AND (valid_until IS NULL OR valid_until>=?)");
            $qual->execute([$supplierId, date('Y-m-d')]);
            $valid = (int) $qual->fetchColumn();
            $status = (string) ($supplier['status'] ?? '');
            $ok = in_array($status, ['qualified', 'active'], true) && $valid > 0;
            return [
                'eligible' => $ok,
                'supplier_id' => (int) $supplier['id'],
                'supplier_code' => (string) ($supplier['code'] ?? ''),
                'supplier_name' => (string) ($supplier['name'] ?? ''),
                'status' => $status,
                'rating' => (float) ($supplier['rating'] ?? 0),
                'valid_qualifications' => $valid,
                'reason' => $ok ? '资格有效' : ($valid < 1 ? '缺少有效资质' : '供应商状态不是合格/合作中'),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string,mixed>|null */
    public function depositFor(string $rfqNo, int $supplierId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_deposit WHERE rfq_no=? AND supplier_id=? LIMIT 1');
        $stmt->execute([$rfqNo, $supplierId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castDeposit($row) : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function deposits(string $rfqNo): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_deposit WHERE rfq_no=? ORDER BY id ASC');
        $stmt->execute([$rfqNo]);
        return array_map([$this, 'castDeposit'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    public function confirmDeposit(string $rfqNo, int $supplierId, int $actorId, string $note = ''): bool
    {
        $stmt = $this->pdo->prepare('UPDATE sc_demand_deposit SET status=\'confirmed\',note=?,confirmed_by=?,confirmed_at=?,updated_at=? WHERE rfq_no=? AND supplier_id=? AND status<>\'confirmed\'');
        $stmt->execute([mb_substr(trim($note), 0, 500), $actorId, date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $rfqNo, $supplierId]);
        if ($stmt->rowCount() < 1) { return false; }
        $this->event($rfqNo, 'deposit_confirmed', $actorId, 'admin', '平台已确认供应商保证金', ['supplier_id' => $supplierId]);
        return true;
    }

    /** @return array<int,array<string,mixed>> */
    public function quoteAttachments(string $quoteNo): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_quote_attachment WHERE quote_no=? ORDER BY id ASC');
        $stmt->execute([$quoteNo]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,mixed> */
    public function addQuoteAttachment(string $rfqNo, string $quoteNo, string $fileKey, string $label = '', string $kind = 'datasheet'): array
    {
        $fileKey = trim($fileKey);
        if (preg_match('/^[A-Za-z0-9._-]{8,64}$/', $fileKey) !== 1) {
            throw new InvalidArgumentException('附件文件 key 非法');
        }
        if (!in_array($kind, ['datasheet', 'certificate', 'drawing', 'other'], true)) { $kind = 'other'; }
        $existing = $this->pdo->prepare('SELECT * FROM sc_demand_quote_attachment WHERE quote_no=? AND file_key=? LIMIT 1');
        $existing->execute([$quoteNo, $fileKey]);
        $row = $existing->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) { return $row; }
        $this->pdo->prepare('INSERT INTO sc_demand_quote_attachment (quote_no,rfq_no,file_key,label,kind,created_at) VALUES (?,?,?,?,?,?)')
            ->execute([$quoteNo, $rfqNo, $fileKey, mb_substr(trim($label), 0, 120), $kind, date('Y-m-d H:i:s')]);
        return [
            'quote_no' => $quoteNo, 'rfq_no' => $rfqNo, 'file_key' => $fileKey,
            'label' => mb_substr(trim($label), 0, 120), 'kind' => $kind, 'created_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * 报价横向对比：按需求行展示目标单价与各供应商单价。
     * @param array<int,array<string,mixed>> $lines
     * @param array<int,array<string,mixed>> $quotes
     * @return array<int,array<string,mixed>>
     */
    public function quoteComparison(array $lines, array $quotes): array
    {
        $parsed = [];
        foreach ($quotes as $quote) {
            $map = [];
            $raw = is_array($quote['effective_lines'] ?? null) && $quote['effective_lines'] !== []
                ? $quote['effective_lines']
                : (is_array($quote['lines'] ?? null) ? $quote['lines'] : json_decode((string) ($quote['lines_json'] ?? '[]'), true));
            foreach (is_array($raw) ? $raw : [] as $line) {
                if (is_array($line)) { $map[(int) ($line['line_no'] ?? 0)] = (float) ($line['unit_price'] ?? 0); }
            }
            $parsed[] = ['quote_no' => (string) ($quote['quote_no'] ?? ''), 'supplier_name' => (string) ($quote['supplier_name'] ?? ''), 'prices' => $map];
        }
        $out = [];
        foreach ($lines as $line) {
            $row = ['line_no' => (int) $line['line_no'], 'material_part' => (string) $line['material_part'], 'quantity' => (float) $line['quantity'], 'target_price' => (float) $line['target_price'], 'quotes' => []];
            foreach ($parsed as $quote) {
                $price = $quote['prices'][(int) $line['line_no']] ?? null;
                $row['quotes'][] = [
                    'quote_no' => $quote['quote_no'], 'supplier_name' => $quote['supplier_name'], 'unit_price' => $price,
                    'delta_pct' => $price !== null && (float) $line['target_price'] > 0 ? round(($price - (float) $line['target_price']) / (float) $line['target_price'] * 100, 2) : null,
                ];
            }
            $out[] = $row;
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public function feedback(string $rfqNo): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_feedback WHERE rfq_no=? ORDER BY id ASC');
        $stmt->execute([$rfqNo]);
        return array_map(static fn (array $row): array => [
            'actor_id' => (int) ($row['actor_id'] ?? 0), 'actor_role' => (string) ($row['actor_role'] ?? ''),
            'rating' => (int) ($row['rating'] ?? 0), 'comment' => (string) ($row['comment'] ?? ''), 'created_at' => (string) ($row['created_at'] ?? ''),
        ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    public function submitFeedback(string $rfqNo, int $actorId, string $actorRole, int $rating, string $comment = ''): bool
    {
        $demand = $this->findDemand($rfqNo);
        if ($demand === null) { throw new RuntimeException('需求不存在'); }
        if ((string) $demand['rfq']['status'] !== 'closed') { throw new RuntimeException('需求关闭后才能复盘评分'); }
        if ($rating < 1 || $rating > 5) { throw new InvalidArgumentException('评分必须为 1–5'); }
        $participant = (int) $demand['profile']['buyer_id'] === $actorId && $actorId > 0;
        foreach ($demand['claims'] as $claim) {
            if ((int) $claim['supplier_id'] === $actorId) { $participant = true; }
        }
        if (!$participant && $actorRole !== 'admin') { throw new RuntimeException('只有需求发布方/承接供应商可以复盘评分'); }
        $existing = $this->pdo->prepare('SELECT id FROM sc_demand_feedback WHERE rfq_no=? AND actor_id=? LIMIT 1');
        $existing->execute([$rfqNo, $actorId]);
        $now = date('Y-m-d H:i:s');
        if ($existing->fetchColumn() !== false) {
            $this->pdo->prepare('UPDATE sc_demand_feedback SET rating=?,comment=?,created_at=? WHERE rfq_no=? AND actor_id=?')
                ->execute([$rating, mb_substr(trim($comment), 0, 500), $now, $rfqNo, $actorId]);
        } else {
            $this->pdo->prepare('INSERT INTO sc_demand_feedback (rfq_no,actor_id,actor_role,rating,comment,created_at) VALUES (?,?,?,?,?,?)')
                ->execute([$rfqNo, $actorId, $actorRole, $rating, mb_substr(trim($comment), 0, 500), $now]);
        }
        $this->event($rfqNo, 'feedback', $actorId, $actorRole, '已提交复盘评分 ' . $rating . ' 星', ['rating' => $rating]);
        return true;
    }

    /** 信用分下降时自动冻结待审需求；返回冻结数量。 */
    public function freezePendingByCredit(int $buyerId): int
    {
        if ($buyerId < 1) { return 0; }
        $credit = $this->creditSnapshot($buyerId);
        if ($credit['score'] >= self::MIN_CREDIT_SCORE) { return 0; }
        try {
            $stmt = $this->pdo->prepare("SELECT rfq_no FROM " . self::PROFILE_TABLE . " WHERE buyer_id=? AND review_status='pending'");
            $stmt->execute([$buyerId]);
            $nos = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
            if ($nos === []) { return 0; }
            $upd = $this->pdo->prepare("UPDATE " . self::PROFILE_TABLE . " SET review_status='needs_changes',review_note=?,updated_at=? WHERE buyer_id=? AND review_status='pending'");
            $upd->execute(['信用分 ' . $credit['score'] . ' 低于公开门槛，已自动冻结待审需求', date('Y-m-d H:i:s'), $buyerId]);
            foreach ($nos as $no) {
                $this->event((string) $no, 'credit_frozen', 0, 'system', '信用分下降，需求已自动冻结待补充', ['credit_score' => $credit['score']]);
            }
            return count($nos);
        } catch (Throwable) {
            return 0;
        }
    }

    /** 到期未截止需求自动关闭；返回关闭的 rfq_no 列表。 @return array<int,string> */
    public function expireDueDemands(?string $today = null): array
    {
        $today = $today !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $today) === 1 ? $today : date('Y-m-d');
        try {
            $stmt = $this->pdo->prepare("SELECT r.rfq_no FROM " . self::PROFILE_TABLE . " p JOIN " . PdoRfqQuoteRepository::RFQ_TABLE . " r ON r.rfq_no=p.rfq_no WHERE p.review_status='approved' AND r.status='open' AND r.deadline IS NOT NULL AND r.deadline < ?");
            $stmt->execute([$today]);
            $nos = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
            if ($nos === []) { return []; }
            $now = date('Y-m-d H:i:s');
            $updP = $this->pdo->prepare('UPDATE ' . self::PROFILE_TABLE . ' SET close_reason=?,closed_at=?,updated_at=? WHERE rfq_no=?');
            $closed = [];
            foreach ($nos as $no) {
                $no = (string) $no;
                $updP->execute(['报价截止自动关闭', $now, $now, $no]);
                $this->rfq->updateRfqStatus($no, ['status' => 'closed', 'closed' => true, 'note' => '报价截止自动关闭']);
                $this->event($no, 'expired', 0, 'system', '需求已到报价截止日，自动下架关闭', ['deadline' => $today]);
                $closed[] = $no;
            }
            return $closed;
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> 即将截止提醒 */
    public function dueReminders(int $days = 3, ?string $today = null): array
    {
        $days = max(1, min(30, $days));
        $today = $today !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $today) === 1 ? $today : date('Y-m-d');
        $until = date('Y-m-d', strtotime($today . ' +' . $days . ' days'));
        $stmt = $this->pdo->prepare("SELECT p.rfq_no,r.title,p.buyer_id,p.buyer_name,r.deadline FROM " . self::PROFILE_TABLE . " p JOIN " . PdoRfqQuoteRepository::RFQ_TABLE . " r ON r.rfq_no=p.rfq_no WHERE p.review_status='approved' AND r.status='open' AND r.deadline IS NOT NULL AND r.deadline>=? AND r.deadline<=? ORDER BY r.deadline ASC, r.id ASC LIMIT 50");
        $stmt->execute([$today, $until]);
        return array_map(static fn (array $row): array => [
            'rfq_no' => (string) ($row['rfq_no'] ?? ''), 'title' => (string) ($row['title'] ?? ''),
            'buyer_id' => (int) ($row['buyer_id'] ?? 0), 'buyer_name' => (string) ($row['buyer_name'] ?? ''),
            'deadline' => (string) ($row['deadline'] ?? ''),
            'days_left' => max(0, (int) floor((strtotime((string) $row['deadline']) - strtotime($today)) / 86400)),
        ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** 一键生成合同草稿：从需求 + 供应商报价带入金额/来源。 */
    public function createContract(string $rfqNo, string $quoteNo, int $actorId, string $actorRole): array
    {
        $demand = $this->findDemand($rfqNo);
        if ($demand === null) { throw new RuntimeException('需求不存在'); }
        $owner = (int) $demand['profile']['buyer_id'] === $actorId && $actorId > 0;
        if (!$owner && $actorRole !== 'admin') { throw new RuntimeException('只有发布方或平台可以生成合同'); }
        $quote = null;
        foreach ($demand['quotes'] as $row) {
            if ((string) $row['quote_no'] === $quoteNo) { $quote = $row; break; }
        }
        if ($quote === null) { throw new RuntimeException('报价不存在'); }
        $amount = (float) $quote['total_amount'];
        foreach ((new PdoDemandNegotiationRepository($this->pdo))->listFor($rfqNo, 100) as $negotiation) {
            if ((string) $negotiation['quote_no'] === $quoteNo && (string) $negotiation['status'] === 'accepted') {
                $amount = (float) $negotiation['amount'];
                break;
            }
        }
        $service = new ContractService(new PdoContractRepository($this->pdo));
        $result = $service->create([
            'buyer_id' => (int) $demand['profile']['buyer_id'],
            'seller_code' => (string) $quote['supplier_code'],
            'seller_name' => (string) $quote['supplier_name'],
            'title' => (string) $demand['rfq']['title'],
            'category' => (string) $demand['profile']['category_key'],
            'amount' => $amount,
            'currency' => (string) $quote['currency'],
            'source_type' => 'rfq',
            'source_no' => $rfqNo,
            'sign_mode' => 'online',
            'start_date' => date('Y-m-d'),
            'note' => '由需求中心一键生成：' . $rfqNo . ' / 报价 ' . $quoteNo,
            'dedupe_key' => 'demand-contract:' . $rfqNo . ':' . $quoteNo,
            'actor' => 'user:' . $actorId,
        ]);
        if (!empty($result['created'])) {
            $this->event($rfqNo, 'contracted', $actorId, $actorRole, '已生成合同 ' . (string) ($result['contract']['contract_no'] ?? ''), ['quote_no' => $quoteNo]);
        }
        return $result;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castDeposit(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0), 'rfq_no' => (string) ($row['rfq_no'] ?? ''),
            'supplier_id' => (int) ($row['supplier_id'] ?? 0), 'amount' => (float) ($row['amount'] ?? 0),
            'status' => (string) ($row['status'] ?? 'pending'), 'note' => (string) ($row['note'] ?? ''),
            'confirmed_at' => $row['confirmed_at'] ?? null, 'created_at' => (string) ($row['created_at'] ?? ''),
        ];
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
        if (RichText::isRich($spec)) { $spec = RichText::sanitize($spec, 8000); }
        if (RichText::plainText($spec) === '') { throw new InvalidArgumentException('技术规格不能为空'); }
        $quality = trim((string) ($input['quality_requirements'] ?? ''));
        if (RichText::isRich($quality)) { $quality = RichText::sanitize($quality, 4000); }
        if (RichText::plainText($quality) === '') { throw new InvalidArgumentException('品质要求不能为空'); }
        $packagePrice = (float) ($input['package_price'] ?? 0);
        if (!is_finite($packagePrice) || $packagePrice < 0) { throw new InvalidArgumentException('打包价格非法'); }
        $currency = strtoupper(trim((string) ($input['currency'] ?? 'CNY')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) { throw new InvalidArgumentException('币种非法'); }
        $deadline = trim((string) ($input['deadline'] ?? ''));
        if ($deadline !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline) !== 1) {
            throw new InvalidArgumentException('截止日期格式必须为 YYYY-MM-DD');
        }
        $lines = $this->normalizeLines($input['lines'] ?? []);
        $dedupeBase = $buyerId . '|' . $title . '|' . RichText::plainText($spec) . '|' . RichText::plainText($quality) . '|' . json_encode($lines, JSON_UNESCAPED_UNICODE);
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
            'quality_requirements' => $quality,
            'package_price' => round($packagePrice, 4), 'estimated_total' => round(array_sum(array_map(static fn (array $line): float => (float) $line['quantity'] * (float) $line['target_price'], $lines)), 4),
            'currency' => $currency,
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
                'brand' => mb_substr(trim((string) ($line['brand'] ?? '')), 0, 80),
                'package_type' => mb_substr(trim((string) ($line['package_type'] ?? '')), 0, 64),
                'params_text' => mb_substr(trim((string) ($line['params_text'] ?? '')), 0, 500),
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
        $text = (string) ($rfq['title'] ?? '') . "\n" . RichText::plainText((string) ($profile['spec_text'] ?? '')) . "\n" . RichText::plainText((string) ($profile['quality_requirements'] ?? ''));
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
            'estimated_total' => (float) ($row['estimated_total'] ?? 0),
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
        if (array_key_exists('calc_total', $row)) { $profileRow['estimated_total'] = (float) $row['calc_total']; }
        unset($profileRow['calc_total'], $profileRow['r_id'], $profileRow['r_rfq_no'], $profileRow['r_requirement_no'], $profileRow['r_buyer_id'], $profileRow['r_title'], $profileRow['r_currency'], $profileRow['r_status'], $profileRow['r_deadline'], $profileRow['r_invited_count'], $profileRow['r_quote_count'], $profileRow['r_created_at'], $profileRow['r_updated_at'], $profileRow['r_closed_at'], $profileRow['r_awarded_at']);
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
