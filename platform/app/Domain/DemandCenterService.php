<?php
declare(strict_types=1);

/**
 * 需求发布中心应用服务：页面模型、发布、审核、承接、报价、关闭。
 */
final class DemandCenterService
{
    public const REVIEW_LABELS = [
        'pending' => '待平台审核',
        'approved' => '已公开',
        'rejected' => '已驳回',
        'needs_changes' => '待补充资料',
    ];

    public function __construct(private readonly PdoDemandCenterRepository $repository)
    {
    }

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
        $recommendations = $detail !== null ? $this->repository->recommendSuppliers((string) ($detail['rfq']['rfq_no'] ?? ''), 5) : [];
        $reminders = [];
        try { $reminders = $this->repository->dueReminders(3); } catch (Throwable) { $reminders = []; }

        $tabs = [
            ['key' => 'square', 'label' => '需求广场', 'count' => count($square), 'href' => '/demands?tab=square', 'active' => $tab === 'square'],
            ['key' => 'mine', 'label' => '我发布的', 'count' => count($mine), 'href' => '/demands?tab=mine', 'active' => $tab === 'mine'],
        ];
        if ($canReview) {
            $tabs[] = ['key' => 'review', 'label' => '平台审核', 'count' => count($review), 'href' => '/demands?tab=review', 'active' => $tab === 'review'];
        }

        return [
            'source' => 'database',
            'tab' => $tab,
            'tabs' => $tabs,
            'items' => $items,
            'detail' => $detail,
            'recommendations' => $recommendations,
            'reminders' => $reminders,
            'viewer' => $viewer,
            'can_publish' => $userId > 0,
            'can_review' => $canReview,
            'kpis' => [
                ['key' => 'open', 'label' => '公开需求', 'value' => count($square), 'hint' => '审核通过且在承接中'],
                ['key' => 'mine', 'label' => '我发布的', 'value' => count($mine), 'hint' => '含待审/已关闭'],
                ['key' => 'review', 'label' => '待审核', 'value' => count($review), 'hint' => '平台风控队列'],
                ['key' => 'quotes', 'label' => '需求报价', 'value' => array_sum(array_map(static fn (array $row): int => (int) ($row['rfq']['quote_count'] ?? 0), $square)), 'hint' => '公开需求累计报价'],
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
            'quality_requirements' => '原厂或授权渠道；提供 COC、批次追溯与 8D 承诺。', 'package_price' => 128000,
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
            'detail' => ['rfq' => $rfq, 'profile' => $profile, 'lines' => $lines, 'quotes' => [], 'claims' => [], 'deposits' => [], 'feedback' => [], 'comparison' => [], 'events' => [
                ['event_type' => 'submitted', 'message' => '需求已提交平台审核', 'actor_role' => 'buyer', 'created_at' => $now],
                ['event_type' => 'review_approved', 'message' => '审核通过，已公开到需求广场', 'actor_role' => 'admin', 'created_at' => $now],
                ['event_type' => 'quoted', 'message' => '供应商已提交报价 Q-DEMO-01', 'actor_role' => 'supplier', 'created_at' => $now],
            ]],
            'recommendations' => [],
            'reminders' => [],
            'viewer' => $viewer,
            'can_publish' => false,
            'can_review' => false,
            'kpis' => [
                ['key' => 'open', 'label' => '公开需求', 'value' => 1, 'hint' => '演示数据'],
                ['key' => 'mine', 'label' => '我发布的', 'value' => 1, 'hint' => '演示数据'],
                ['key' => 'review', 'label' => '待审核', 'value' => 1, 'hint' => '演示数据'],
                ['key' => 'quotes', 'label' => '需求报价', 'value' => 3, 'hint' => '演示数据'],
            ],
            'review_labels' => self::REVIEW_LABELS,
            'error' => '',
        ];
    }

    /** @param array<string,mixed> $input @param array<string,mixed> $viewer */
    public function publish(array $input, array $viewer): array
    {
        if ((int) ($viewer['id'] ?? 0) < 1) {
            throw new RuntimeException('请先使用平台账号登录后发布需求');
        }
        $input['buyer_id'] = (int) ($viewer['id'] ?? 0);
        $input['buyer_name'] = (string) ($viewer['name'] ?? '');
        $input['buyer_role'] = (string) ($viewer['role'] ?? 'buyer');
        return $this->repository->createDemand($input);
    }

    public function review(string $rfqNo, string $decision, string $note, array $viewer, bool $override = false): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') {
            throw new RuntimeException('只有平台运营可以审核需求');
        }
        return $this->repository->review($rfqNo, $decision, $note, (int) ($viewer['id'] ?? 0), 'admin', $override);
    }

    public function claim(string $rfqNo, string $message, array $viewer): array
    {
        $supplierId = (int) ($viewer['id'] ?? 0);
        if ($supplierId < 1) { throw new RuntimeException('请先登录后承接需求'); }
        return $this->repository->claim($rfqNo, $supplierId, (string) ($viewer['name'] ?? ''), $message);
    }

    public function quote(string $rfqNo, array $input, array $viewer): array
    {
        $supplierId = (int) ($viewer['id'] ?? 0);
        if ($supplierId < 1) { throw new RuntimeException('请先登录后报价'); }
        return $this->repository->quote($rfqNo, $input, $supplierId, (string) ($viewer['name'] ?? ''));
    }

    public function close(string $rfqNo, string $reason, array $viewer): void
    {
        $this->repository->close($rfqNo, (int) ($viewer['id'] ?? 0), (string) ($viewer['role'] ?? 'guest'), $reason);
    }

    public function confirmDeposit(string $rfqNo, int $supplierId, array $viewer, string $note = ''): bool
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { throw new RuntimeException('只有平台运营可以确认保证金'); }
        return $this->repository->confirmDeposit($rfqNo, $supplierId, (int) ($viewer['id'] ?? 0), $note);
    }

    public function feedback(string $rfqNo, int $rating, string $comment, array $viewer): bool
    {
        $id = (int) ($viewer['id'] ?? 0);
        if ($id < 1) { throw new RuntimeException('请先登录后提交复盘评分'); }
        return $this->repository->submitFeedback($rfqNo, $id, (string) ($viewer['role'] ?? ''), $rating, $comment);
    }

    public function createContract(string $rfqNo, string $quoteNo, array $viewer): array
    {
        return $this->repository->createContract($rfqNo, $quoteNo, (int) ($viewer['id'] ?? 0), (string) ($viewer['role'] ?? 'guest'));
    }

    /** @return array<int,string> */
    public function expireDueDemands(?string $today = null): array
    {
        return $this->repository->expireDueDemands($today);
    }
}
