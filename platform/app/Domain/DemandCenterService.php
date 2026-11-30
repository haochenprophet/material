<?php
declare(strict_types=1);

/**
 * 需求发布中心应用服务：页面模型、发布、审核、承接、报价、关闭。
 */
final class DemandCenterService
{
    public const REVIEW_LABELS = [
        'draft' => '草稿',
        'pending' => '待平台审核',
        'approved' => '已公开',
        'rejected' => '已驳回',
        'needs_changes' => '待补充资料',
    ];

    public function __construct(private readonly PdoDemandCenterRepository $repository)
    {
        $this->notifications = new PdoDemandNotificationRepository($repository->connection());
        $this->templates = new PdoDemandTemplateRepository($repository->connection());
        $this->negotiations = new PdoDemandNegotiationRepository($repository->connection());
        $this->financeService = new DemandFinanceService($repository->connection());
        $this->recommendationEvents = new PdoDemandRecommendationEventRepository($repository->connection());
    }

    private readonly PdoDemandNotificationRepository $notifications;
    private readonly PdoDemandTemplateRepository $templates;
    private readonly PdoDemandNegotiationRepository $negotiations;
    private readonly DemandFinanceService $financeService;
    private readonly PdoDemandRecommendationEventRepository $recommendationEvents;

    /**
     * @param array{id?:int|null,account?:string,name?:string,role?:string}|null $viewer
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function pageData(?array $viewer, array $query): array
    {
        $role = (string) ($viewer['role'] ?? 'guest');
        $userId = (int) ($viewer['id'] ?? 0);
        $canReview = $role === 'admin';
        $tab = (string) ($query['tab'] ?? 'square');
        if (!in_array($tab, ['square', 'mine', 'review'], true)) { $tab = 'square'; }
        if ($tab === 'review' && !$canReview) { $tab = 'square'; }

        $square = $this->repository->listPublic(['status' => 'open'], 30);
        $mine = $userId > 0 ? $this->repository->listMine($userId, 30) : [];
        $review = $canReview ? $this->repository->listReviewQueue(50) : [];
        $items = $tab === 'mine' ? $mine : ($tab === 'review' ? $review : $square);

        $detail = null;
        $selected = strtoupper(trim((string) ($query['rfq_no'] ?? '')));
        if ($selected !== '') {
            $candidate = $this->repository->findDemand($selected);
            if ($candidate !== null) {
                $owner = $userId > 0 && (int) $candidate['profile']['buyer_id'] === $userId;
                $public = (string) $candidate['profile']['review_status'] === 'approved';
                if ($public || $owner || $canReview) { $detail = $candidate; }
            }
        }
        $matchingExperiment = new DemandMatchingExperimentService($this->repository->connection());
        $categoryForMatch = $detail !== null ? (string) ($detail['profile']['category_key'] ?? '') : '';
        $experiment = $matchingExperiment->weightsFor($userId, $categoryForMatch);
        $recommendations = $detail !== null ? $this->repository->recommendSuppliersV2((string) ($detail['rfq']['rfq_no'] ?? ''), 5, $experiment['weights']) : [];
        if ($detail !== null && $recommendations !== [] && ($userId > 0 || $canReview)) {
            $matchingExperiment->assign((string) $detail['rfq']['rfq_no'], $userId, $experiment['variant'], $experiment['weights']);
            foreach ($recommendations as $rank => $recommendation) {
                $this->recordRecommendationEvent((string) $detail['rfq']['rfq_no'], (int) ($recommendation['supplier_id'] ?? 0), 'exposure', $rank + 1, (float) ($recommendation['score'] ?? 0), $userId, 'rec:exposure:' . (string) $detail['rfq']['rfq_no'] . ':' . (int) ($recommendation['supplier_id'] ?? 0) . ':' . $userId . ':' . date('Ymd'), ['variant' => $experiment['variant']]);
            }
        }
        if ($detail !== null) {
            try { $detail['negotiations'] = $this->negotiations->listFor((string) $detail['rfq']['rfq_no'], 30); } catch (Throwable) { $detail['negotiations'] = []; }
        }
        $reminders = [];
        try { $reminders = $this->repository->dueReminders(3); } catch (Throwable) { $reminders = []; }
        $notifications = [];
        $unreadNotifications = 0;
        if ($userId > 0 || $role === 'admin') {
            try {
                $notifications = $this->notifications->listFor($userId, $role, 20);
                $unreadNotifications = $this->notifications->unreadCount($userId, $role);
            } catch (Throwable) {
                $notifications = [];
            }
        }
        $finance = null;
        if ($detail !== null) {
            try { $finance = $this->financeService->forDemand((string) $detail['rfq']['rfq_no']); } catch (Throwable) { $finance = null; }
        }
        $awardAdvice = null;
        if ($detail !== null && ($detail['quotes'] ?? []) !== []) {
            try { $awardAdvice = (new DemandAwardAdvisorService($this->repository->connection()))->recommend($detail); } catch (Throwable) { $awardAdvice = null; }
        }
        $templates = [];
        $selectedTemplate = null;
        if ($userId > 0) {
            try {
                $templates = $this->templates->listFor($userId, 20);
                $templateId = (int) ($query['template'] ?? 0);
                if ($templateId > 0) { $selectedTemplate = $this->templates->find($templateId, $userId); }
            } catch (Throwable) {
                $templates = [];
            }
        }
        $importBatch = null;
        $batchId = (int) ($query['batch_id'] ?? 0);
        if ($batchId > 0 && $userId > 0) {
            try { $importBatch = (new DemandImportService($this, $this->repository->connection()))->batch($batchId, $viewer); } catch (Throwable) { $importBatch = null; }
        }

        $tabs = [
            ['key' => 'square', 'label' => '需求广场', 'count' => count($square), 'href' => '/demands?tab=square', 'active' => $tab === 'square'],
            ['key' => 'mine', 'label' => '我发布的', 'count' => count($mine), 'href' => '/demands?tab=mine', 'active' => $tab === 'mine'],
        ];
        if ($canReview) {
            $tabs[] = ['key' => 'review', 'label' => '平台审核', 'count' => count($review), 'href' => '/demands?tab=review', 'active' => $tab === 'review'];
        }
        $summary = ['count' => count($items), 'estimated_total' => 0.0, 'package_total' => 0.0, 'avg_estimated' => 0.0];
        foreach ($items as $row) {
            $summary['estimated_total'] += (float) ($row['profile']['estimated_total'] ?? 0);
            $summary['package_total'] += (float) ($row['profile']['package_price'] ?? 0);
        }
        $summary['estimated_total'] = round($summary['estimated_total'], 2);
        $summary['package_total'] = round($summary['package_total'], 2);
        $summary['avg_estimated'] = $summary['count'] > 0 ? round($summary['estimated_total'] / $summary['count'], 2) : 0.0;

        return [
            'source' => 'database',
            'tab' => $tab,
            'tabs' => $tabs,
            'items' => $items,
            'summary' => $summary,
            'detail' => $detail,
            'finance' => $finance,
            'award_advice' => $awardAdvice,
            'recommendations' => $recommendations,
            'matching_variant' => $experiment['variant'],
            'reminders' => $reminders,
            'notifications' => $notifications,
            'unread_notifications' => $unreadNotifications,
            'templates' => $templates,
            'selected_template' => $selectedTemplate,
            'import_batch' => $importBatch,
            'viewer' => $viewer,
            'can_publish' => $userId > 0,
            'can_review' => $canReview,
            'kpis' => [
                ['key' => 'open', 'label' => '公开需求', 'value' => count($square), 'hint' => '审核通过且在承接中'],
                ['key' => 'mine', 'label' => '我发布的', 'value' => count($mine), 'hint' => '含待审/已关闭'],
                ['key' => 'review', 'label' => '待审核', 'value' => count($review), 'hint' => '平台风控队列'],
                ['key' => 'amount', 'label' => '需求合计金额', 'value' => '¥' . number_format($summary['estimated_total'], 2), 'hint' => '当前视图物料目标合计'],
            ],
            'review_labels' => self::REVIEW_LABELS,
            'error' => '',
        ];
    }

    /** @return array<string,mixed> */
    public static function demoPageData(?array $viewer = null): array
    {
        $now = date('Y-m-d H:i:s');
        $rfq = ['rfq_no' => 'RFQ-DEMO-0001', 'title' => '2026Q4 连接器与被动件集中采购', 'buyer_id' => 0, 'status' => 'open', 'currency' => 'CNY', 'deadline' => date('Y-m-d', time() + 86400 * 10), 'quote_count' => 3, 'created_at' => $now, 'closed_at' => null];
        $profile = [
            'rfq_no' => 'RFQ-DEMO-0001', 'buyer_id' => 0, 'buyer_name' => '演示买家', 'buyer_role' => 'buyer',
            'category_key' => 'connector', 'spec_text' => "TE 170364-1 / 4Pin\n工作温度 -40~105°C\n镀金厚度 ≥0.38μm",
            'quality_requirements' => '原厂或授权渠道；提供 COC、批次追溯与 8D 承诺。', 'package_price' => 128000, 'estimated_total' => 37600,
            'currency' => 'CNY', 'datasheet_file_key' => '', 'credit_score' => 720, 'credit_level' => 'B',
            'review_status' => 'approved', 'review_note' => '信用分与资质通过', 'reviewed_at' => $now,
            'published_at' => $now, 'close_reason' => '', 'closed_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ];
        $lines = [
            ['line_no' => 1, 'material_part' => 'TE 170364-1', 'material_name' => '4Pin 连接器', 'quantity' => 20000, 'unit' => 'pcs', 'target_price' => 1.85, 'need_date' => date('Y-m-d', time() + 86400 * 20), 'note' => '原厂包装'],
            ['line_no' => 2, 'material_part' => 'GRM188R71C104KA01D', 'material_name' => '0402 电容', 'quantity' => 50000, 'unit' => 'pcs', 'target_price' => 0.012, 'need_date' => date('Y-m-d', time() + 86400 * 25), 'note' => '品牌 Murata'],
        ];
        $items = [
            ['rfq' => $rfq, 'profile' => $profile],
            ['rfq' => ['rfq_no' => 'RFQ-DEMO-0002', 'title' => '工业电源模块年度框架', 'buyer_id' => 0, 'status' => 'open', 'currency' => 'CNY', 'deadline' => date('Y-m-d', time() + 86400 * 15), 'quote_count' => 1, 'created_at' => $now] + [], 'profile' => ['buyer_name' => '演示企业', 'category_key' => 'power', 'review_status' => 'pending', 'credit_score' => 640, 'created_at' => $now, 'buyer_id' => 0]],
        ];
        return [
            'source' => 'demo',
            'tab' => 'square',
            'tabs' => [
                ['key' => 'square', 'label' => '需求广场', 'count' => 1, 'href' => '/demands?tab=square', 'active' => true],
                ['key' => 'mine', 'label' => '我发布的', 'count' => 1, 'href' => '/demands?tab=mine', 'active' => false],
            ],
            'items' => $items,
            'summary' => ['count' => 1, 'estimated_total' => 37600.0, 'package_total' => 128000.0, 'avg_estimated' => 37600.0],
            'detail' => ['rfq' => $rfq, 'profile' => $profile, 'lines' => $lines, 'quotes' => [], 'claims' => [], 'deposits' => [], 'feedback' => [], 'comparison' => [], 'negotiations' => [], 'events' => [
                ['event_type' => 'submitted', 'message' => '需求已提交平台审核', 'actor_role' => 'buyer', 'created_at' => $now],
                ['event_type' => 'review_approved', 'message' => '审核通过，已公开到需求广场', 'actor_role' => 'admin', 'created_at' => $now],
                ['event_type' => 'quoted', 'message' => '供应商已提交报价 Q-DEMO-01', 'actor_role' => 'supplier', 'created_at' => $now],
            ]],
            'finance' => null,
            'award_advice' => null,
            'recommendations' => [],
            'matching_variant' => 'A',
            'reminders' => [],
            'notifications' => [],
            'unread_notifications' => 0,
            'templates' => [],
            'selected_template' => null,
            'import_batch' => null,
            'viewer' => $viewer,
            'can_publish' => false,
            'can_review' => false,
            'kpis' => [
                ['key' => 'open', 'label' => '公开需求', 'value' => 1, 'hint' => '演示数据'],
                ['key' => 'mine', 'label' => '我发布的', 'value' => 1, 'hint' => '演示数据'],
                ['key' => 'review', 'label' => '待审核', 'value' => 1, 'hint' => '演示数据'],
                ['key' => 'amount', 'label' => '需求合计金额', 'value' => '¥37,600.00', 'hint' => '演示数据'],
            ],
            'review_labels' => self::REVIEW_LABELS,
            'error' => '',
        ];
    }

    /** @param array<string,mixed> $input @param array<string,mixed> $viewer */
    public function publish(array $input, array $viewer, bool $submit = true): array
    {
        if ((int) ($viewer['id'] ?? 0) < 1) {
            throw new RuntimeException('请先使用平台账号登录后发布需求');
        }
        $input['buyer_id'] = (int) ($viewer['id'] ?? 0);
        $input['buyer_name'] = (string) ($viewer['name'] ?? '');
        $input['buyer_role'] = (string) ($viewer['role'] ?? 'buyer');
        $input['draft'] = !$submit;
        $creditAmount = 0.0;
        foreach ((array) ($input['lines'] ?? []) as $line) { $creditAmount += (float) ($line['quantity'] ?? 0) * (float) ($line['target_price'] ?? 0); }
        (new DemandCreditControlService($this->repository->connection()))->assertCanTransact((int) $input['buyer_id'], $creditAmount);
        $result = $this->repository->createDemand($input);
        $rfqNo = (string) $result['rfq_no'];
        $buyerId = (int) $result['profile']['buyer_id'];
        if (!$submit) {
            $this->notify($buyerId, '', $rfqNo, 'draft_saved', '需求草稿已保存', '可在「我发布的」中继续编辑并提交审核。', '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo), 'demand:draft:' . $rfqNo);
            return $result;
        }
        $this->notify($buyerId, '', $rfqNo, 'submitted', '需求已提交审核', '平台审核通过后会进入需求广场。', '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo), 'demand:submitted:' . $rfqNo);
        $this->notify(0, 'admin', $rfqNo, 'review_pending', '新需求待审核', (string) $result['profile']['buyer_name'] . ' 提交了需求：' . (string) $result['rfq']['title'], '/demands?tab=review&rfq_no=' . rawurlencode($rfqNo), 'demand:review_pending:' . $rfqNo);
        return $result;
    }

    public function submitDraft(string $rfqNo, array $viewer): array
    {
        $buyerId = (int) ($viewer['id'] ?? 0);
        if ($buyerId < 1) { throw new RuntimeException('请先登录'); }
        $profile = $this->repository->submitDraft($rfqNo, $buyerId);
        $this->notify($buyerId, '', $rfqNo, 'submitted', '需求已提交审核', '平台审核通过后会进入需求广场。', '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo), 'demand:submitted:' . $rfqNo);
        $this->notify(0, 'admin', $rfqNo, 'review_pending', '新需求待审核', (string) ($profile['buyer_name'] ?? '') . ' 提交了需求', '/demands?tab=review&rfq_no=' . rawurlencode($rfqNo), 'demand:review_pending:' . $rfqNo);
        return $profile;
    }

    /**
     * 批量提交草稿：逐条校验归属与状态，单条失败不阻断其它草稿。
     * @param array<int,string> $rfqNos
     * @return array{submitted:int,errors:array<int,string>}
     */
    public function submitDraftBatch(array $rfqNos, array $viewer): array
    {
        $submitted = 0;
        $errors = [];
        foreach (array_values(array_unique(array_map(static fn ($no): string => strtoupper(trim((string) $no)), $rfqNos))) as $rfqNo) {
            if ($rfqNo === '') { continue; }
            try {
                $this->submitDraft($rfqNo, $viewer);
                $submitted++;
            } catch (Throwable $e) {
                $errors[] = $rfqNo . '：' . UserError::message($e, '提交失败');
            }
        }
        return ['submitted' => $submitted, 'errors' => $errors];
    }

    public function review(string $rfqNo, string $decision, string $note, array $viewer, bool $override = false): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') {
            throw new RuntimeException('只有平台运营可以审核需求');
        }
        $result = $this->repository->review($rfqNo, $decision, $note, (int) ($viewer['id'] ?? 0), 'admin', $override);
        $demand = $this->repository->findDemand($rfqNo);
        if ($demand !== null) {
            $label = self::REVIEW_LABELS[$decision] ?? $decision;
            $this->notify((int) $demand['profile']['buyer_id'], '', $rfqNo, 'review_' . $decision, '需求审核结果：' . $label, (string) $note, '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo), 'demand:review_result:' . $rfqNo);
        }
        return $result;
    }

    public function claim(string $rfqNo, string $message, array $viewer): array
    {
        $supplierId = (int) ($viewer['id'] ?? 0);
        if ($supplierId < 1) { throw new RuntimeException('请先登录后承接需求'); }
        $result = $this->repository->claim($rfqNo, $supplierId, (string) ($viewer['name'] ?? ''), $message);
        $demand = $this->repository->findDemand($rfqNo);
        if ($demand !== null) {
            $this->recordRecommendationEvent($rfqNo, $supplierId, 'claim', 0, 0, $supplierId, 'rec:claim:' . $rfqNo . ':' . $supplierId);
            $this->notify((int) $demand['profile']['buyer_id'], '', $rfqNo, 'claimed', '供应商已承接需求', (string) ($viewer['name'] ?? '') . ' 已承接你的需求。', '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo), 'demand:claimed:' . $rfqNo . ':' . $supplierId);
        }
        return $result;
    }

    public function quote(string $rfqNo, array $input, array $viewer): array
    {
        $supplierId = (int) ($viewer['id'] ?? 0);
        if ($supplierId < 1) { throw new RuntimeException('请先登录后报价'); }
        $result = $this->repository->quote($rfqNo, $input, $supplierId, (string) ($viewer['name'] ?? ''));
        $demand = $this->repository->findDemand($rfqNo);
        if ($demand !== null) {
            $quoteNo = (string) ($result['quote']['quote_no'] ?? '');
            $this->recordRecommendationEvent($rfqNo, $supplierId, 'quote', 0, (float) ($result['quote']['total_amount'] ?? 0), $supplierId, 'rec:quote:' . $rfqNo . ':' . $supplierId);
            $this->notify((int) $demand['profile']['buyer_id'], '', $rfqNo, 'quoted', '收到新的供应商报价', (string) ($viewer['name'] ?? '') . ' 已提交报价 ' . $quoteNo . '。', '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo), 'demand:quoted:' . $rfqNo . ':' . $quoteNo);
        }
        try { $this->financeService->sync($rfqNo); } catch (Throwable) { /* 财务桥失败不阻断报价 */ }
        return $result;
    }

    public function close(string $rfqNo, string $reason, array $viewer): void
    {
        $demand = $this->repository->findDemand($rfqNo);
        $this->repository->close($rfqNo, (int) ($viewer['id'] ?? 0), (string) ($viewer['role'] ?? 'guest'), $reason);
        if ($demand !== null) {
            foreach ($demand['claims'] as $claim) {
                $this->notify((int) $claim['supplier_id'], '', $rfqNo, 'closed', '需求已关闭', $reason !== '' ? $reason : '发布方已关闭需求。', '/demands?tab=square&rfq_no=' . rawurlencode($rfqNo), 'demand:closed:' . $rfqNo . ':' . (int) $claim['supplier_id']);
            }
            try { $this->financeService->sync($rfqNo); } catch (Throwable) { /* 财务桥失败不阻断关闭 */ }
        }
    }

    public function confirmDeposit(string $rfqNo, int $supplierId, array $viewer, string $note = ''): bool
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { throw new RuntimeException('只有平台运营可以确认保证金'); }
        $ok = $this->repository->confirmDeposit($rfqNo, $supplierId, (int) ($viewer['id'] ?? 0), $note);
        if ($ok) {
            $this->notify($supplierId, '', $rfqNo, 'deposit_confirmed', '保证金已确认', '平台已确认你的承接保证金，可以提交报价了。', '/demands?tab=square&rfq_no=' . rawurlencode($rfqNo), 'demand:deposit_confirmed:' . $rfqNo . ':' . $supplierId);
            try { $this->financeService->sync($rfqNo); } catch (Throwable) { /* 财务桥失败不阻断 */ }
        }
        return $ok;
    }

    public function feedback(string $rfqNo, int $rating, string $comment, array $viewer): bool
    {
        $id = (int) ($viewer['id'] ?? 0);
        if ($id < 1) { throw new RuntimeException('请先登录后提交复盘评分'); }
        return $this->repository->submitFeedback($rfqNo, $id, (string) ($viewer['role'] ?? ''), $rating, $comment);
    }

    public function createContract(string $rfqNo, string $quoteNo, array $viewer): array
    {
        $result = $this->repository->createContract($rfqNo, $quoteNo, (int) ($viewer['id'] ?? 0), (string) ($viewer['role'] ?? 'guest'));
        $demand = $this->repository->findDemand($rfqNo);
        if ($demand !== null && !empty($result['created'])) {
            foreach ($demand['quotes'] as $quote) {
                if ((string) $quote['quote_no'] === $quoteNo) {
                    $this->notify((int) $quote['supplier_id'], '', $rfqNo, 'contracted', '合同草稿已生成', '买家已按你的报价生成合同：' . (string) ($result['contract']['contract_no'] ?? ''), '/demands?tab=square&rfq_no=' . rawurlencode($rfqNo), 'demand:contracted:' . $rfqNo . ':' . $quoteNo);
                }
            }
            try { $this->financeService->sync($rfqNo); } catch (Throwable) { /* 财务桥失败不阻断合同 */ }
        }
        return $result;
    }

    /** @return array<int,string> */
    public function expireDueDemands(?string $today = null): array
    {
        $closed = $this->repository->expireDueDemands($today);
        foreach ($closed as $rfqNo) {
            $demand = $this->repository->findDemand($rfqNo);
            if ($demand !== null) {
                $this->notify((int) $demand['profile']['buyer_id'], '', $rfqNo, 'expired', '需求已到期关闭', '需求已到报价截止日，已自动下架。', '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo), 'demand:expired:' . $rfqNo);
            }
        }
        return $closed;
    }

    /** @return array<int,array<string,mixed>> */
    public function notifications(int $userId, string $role, int $limit = 30, bool $unreadOnly = false): array
    {
        return $this->notifications->listFor($userId, $role, $limit, $unreadOnly);
    }

    public function unreadNotifications(int $userId, string $role): int
    {
        return $this->notifications->unreadCount($userId, $role);
    }

    public function markNotificationRead(int $id, int $userId, string $role): bool
    {
        return $this->notifications->markRead($id, $userId, $role);
    }

    public function markAllNotificationsRead(int $userId, string $role): int
    {
        return $this->notifications->markAllRead($userId, $role);
    }

    public function recordRecommendationClick(string $rfqNo, int $supplierId, array $viewer): void
    {
        $this->recordRecommendationEvent($rfqNo, $supplierId, 'click', 0, 0, (int) ($viewer['id'] ?? 0), 'rec:click:' . $rfqNo . ':' . $supplierId . ':' . (int) ($viewer['id'] ?? 0) . ':' . date('Ymd'));
    }

    /** @return array<string,mixed> */
    public function notificationPreferences(int $userId): array
    {
        return $this->notifications->preferences($userId);
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function saveNotificationPreferences(int $userId, array $input): array
    {
        return $this->notifications->savePreferences($userId, $input);
    }

    /** @return array<int,array<string,mixed>> */
    public function templates(int $userId, int $limit = 20): array
    {
        return $this->templates->listFor($userId, $limit);
    }

    /** @return array<string,mixed> */
    public function saveTemplateFromDemand(string $rfqNo, string $name, array $viewer): array
    {
        $demand = $this->repository->findDemand($rfqNo);
        if ($demand === null) { throw new RuntimeException('需求不存在'); }
        if ((int) $demand['profile']['buyer_id'] !== (int) ($viewer['id'] ?? 0)) { throw new RuntimeException('只有发布方可以保存需求模板'); }
        return $this->templates->save((int) ($viewer['id'] ?? 0), $name, [
            'title' => $demand['rfq']['title'], 'category_key' => $demand['profile']['category_key'],
            'spec' => $demand['profile']['spec_text'], 'quality_requirements' => $demand['profile']['quality_requirements'],
            'package_price' => $demand['profile']['package_price'], 'currency' => $demand['profile']['currency'],
        ], $demand['lines']);
    }

    /** @return array<string,mixed> */
    public function counterOffer(string $rfqNo, string $quoteNo, float $amount, string $message, array $viewer): array
    {
        $demand = $this->repository->findDemand($rfqNo);
        if ($demand === null) { throw new RuntimeException('需求不存在'); }
        $owner = (int) $demand['profile']['buyer_id'] === (int) ($viewer['id'] ?? 0) && (int) ($viewer['id'] ?? 0) > 0;
        if (!$owner && (string) ($viewer['role'] ?? '') !== 'admin') { throw new RuntimeException('只有发布方可以发起还价'); }
        $quote = null;
        foreach ($demand['quotes'] as $row) { if ((string) $row['quote_no'] === $quoteNo) { $quote = $row; break; } }
        if ($quote === null) { throw new RuntimeException('报价不存在'); }
        $record = $this->negotiations->counter($rfqNo, $quoteNo, (int) $quote['supplier_id'], (int) ($viewer['id'] ?? 0), $amount, $message);
        $this->repository->traceEvent($rfqNo, 'negotiation_counter', (int) ($viewer['id'] ?? 0), (string) ($viewer['role'] ?? 'buyer'), '买家发起第 ' . (int) $record['round_no'] . ' 轮还价 ¥' . number_format($amount, 2), ['quote_no' => $quoteNo]);
        $this->notify((int) $quote['supplier_id'], '', $rfqNo, 'negotiation', '买家发起还价', '目标总价 ¥' . number_format($amount, 2) . '，请响应。', '/demands?tab=square&rfq_no=' . rawurlencode($rfqNo), 'demand:negotiation:' . (int) $record['id']);
        return $record;
    }

    /** @return array<string,mixed> */
    public function respondOffer(string $rfqNo, string $quoteNo, string $action, float $amount, string $message, array $viewer): array
    {
        $supplierId = (int) ($viewer['id'] ?? 0);
        if ($supplierId < 1) { throw new RuntimeException('请先登录'); }
        $record = $this->negotiations->respond($rfqNo, $quoteNo, $supplierId, $supplierId, $action, $amount, $message);
        $demand = $this->repository->findDemand($rfqNo);
        if ($action === 'accept' && $demand !== null) {
            $quote = null;
            foreach ($demand['quotes'] as $row) { if ((string) $row['quote_no'] === $quoteNo) { $quote = $row; break; } }
            if ($quote !== null) {
                $original = (float) ($quote['total_amount'] ?? 0);
                $target = $amount > 0 ? $amount : $original;
                $factor = $original > 0 ? $target / $original : 1.0;
                $lines = [];
                foreach ((array) ($quote['effective_lines'] ?? []) as $line) {
                    if (is_array($line)) {
                        $line['unit_price'] = round((float) ($line['unit_price'] ?? 0) * $factor, 4);
                        $lines[] = $line;
                    }
                }
                (new PdoDemandQuoteVersionRepository($this->repository->connection()))->addVersion(
                    $rfqNo, $quoteNo, (int) $quote['supplier_id'], $target, json_encode($lines, JSON_UNESCAPED_UNICODE) ?: '[]', 'negotiation', (int) ($record['id'] ?? 0)
                );
            }
        }
        $this->repository->traceEvent($rfqNo, 'negotiation_' . $action, $supplierId, 'supplier', '供应商' . ($action === 'accept' ? '接受还价' : ($action === 'decline' ? '拒绝还价' : '反报价 ¥' . number_format($amount, 2))), ['quote_no' => $quoteNo]);
        if ($demand !== null) {
            $this->notify((int) $demand['profile']['buyer_id'], '', $rfqNo, 'negotiation_reply', '供应商已响应还价', '供应商动作：' . $action, '/demands?tab=mine&rfq_no=' . rawurlencode($rfqNo), 'demand:negotiation_reply:' . (int) $record['id']);
        }
        return $record;
    }

    /** @return array<string,mixed> */
    public function financeDashboard(int $buyerId, bool $isAdmin = false): array
    {
        return $this->financeService->dashboard($buyerId, $isAdmin);
    }

    /** @param array<string,mixed> $input @param array<string,mixed> $viewer */
    private function recordRecommendationEvent(string $rfqNo, int $supplierId, string $type, int $rank, float $score, int $actorId, string $dedupe, array $metadata = []): void
    {
        try { $this->recommendationEvents->record($rfqNo, $supplierId, $type, $rank, $score, $actorId, $metadata, $dedupe); } catch (Throwable) { /* 反馈事件失败不影响主链 */ }
    }

    /** @param array<string,mixed> $input @param array<string,mixed> $viewer */
    private function notify(int $userId, string $role, string $rfqNo, string $type, string $title, string $message, string $link, string $dedupe): void
    {
        try { $this->notifications->push($userId, $role, $rfqNo, $type, $title, $message, $link, $dedupe); } catch (Throwable) {
            // 通知失败不影响主交易动作。
        }
    }
}
