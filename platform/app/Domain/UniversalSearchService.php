<?php
declare(strict_types=1);

/**
 * 全站统一搜索注册表：物料 + 需求 + 供应商 + 企业 + 项目 + 文件 + 问题。
 * 每个 scope 独立查询、独立限额、独立错误；全局模式按 scope 合并。
 */
final class UniversalSearchService
{
    /** @return array<string,array{label:string,icon:string}> */
    public static function scopes(): array
    {
        return [
            'materials' => ['label' => '物料', 'icon' => 'search'],
            'demands' => ['label' => '需求', 'icon' => 'list'],
            'suppliers' => ['label' => '供应商', 'icon' => 'box'],
            'enterprises' => ['label' => '企业', 'icon' => 'user'],
            'projects' => ['label' => '项目', 'icon' => 'file'],
            'files' => ['label' => '文件', 'icon' => 'file'],
            'issues' => ['label' => '问题', 'icon' => 'alert'],
            'orders' => ['label' => '订单', 'icon' => 'list'],
            'contracts' => ['label' => '合同', 'icon' => 'file'],
            'invoices' => ['label' => '发票', 'icon' => 'card'],
            'settlements' => ['label' => '结算', 'icon' => 'card'],
            'inventory' => ['label' => '库存', 'icon' => 'box'],
            'quality' => ['label' => '质检', 'icon' => 'check'],
            'notifications' => ['label' => '通知', 'icon' => 'alert'],
            'tokens' => ['label' => 'API Token', 'icon' => 'scan'],
            'aftersales' => ['label' => '售后', 'icon' => 'check'],
            'messages' => ['label' => '消息', 'icon' => 'chat'],
            'commission' => ['label' => '佣金', 'icon' => 'card'],
            'charges' => ['label' => '服务费', 'icon' => 'card'],
            'kyc' => ['label' => '认证', 'icon' => 'user'],
            'audit' => ['label' => '审计', 'icon' => 'file'],
            'legacy' => ['label' => '旧库', 'icon' => 'file'],
            'payments' => ['label' => '支付', 'icon' => 'card'],
            'refunds' => ['label' => '退款', 'icon' => 'card'],
            'deposits' => ['label' => '保证金', 'icon' => 'card'],
            'reconciliation' => ['label' => '对账', 'icon' => 'card'],
            'buyers' => ['label' => '买家', 'icon' => 'user'],
            'sellers' => ['label' => '卖家', 'icon' => 'user'],
            'merchants' => ['label' => '商家', 'icon' => 'box'],
            'stores' => ['label' => '店铺', 'icon' => 'box'],
            'categories' => ['label' => '品类', 'icon' => 'box'],
            'customers' => ['label' => '客户', 'icon' => 'user'],
            'notification_queue' => ['label' => '通知队列', 'icon' => 'alert'],
            'help' => ['label' => '帮助', 'icon' => 'file'],
            'listings' => ['label' => '在售物料', 'icon' => 'box'],
            'seller_orders' => ['label' => '卖家订单', 'icon' => 'list'],
            'admin' => ['label' => '运营后台', 'icon' => 'settings'],
            'account' => ['label' => '我的账户', 'icon' => 'user'],
            'analytics' => ['label' => '运营数据', 'icon' => 'chart'],
            'supply_chain' => ['label' => '供应链', 'icon' => 'box'],
            'bom' => ['label' => 'BOM', 'icon' => 'file'],
            'rnd' => ['label' => '研发', 'icon' => 'chip'],
            'tasks' => ['label' => '任务', 'icon' => 'check'],
        ];
    }

    /** @return array<string,mixed> 搜索覆盖矩阵（供运营诊断）。 */
    public static function coverage(): array
    {
        $sections = [
            'materials' => ['/search', '/shops', '/category/*', '/p/*'],
            'demands' => ['/demands', '/demands/finance'],
            'suppliers' => ['/suppliers'],
            'enterprises' => ['/enterprises', '/enterprises/*'],
            'projects' => ['/projects', '/projects/*'],
            'files' => ['/files'],
            'issues' => ['/issues', '/issues/*'],
            'orders' => ['/buyer/orders', '/orders/*'],
            'contracts' => ['/buyer/contracts'],
            'invoices' => ['/finance/invoices'],
            'settlements' => ['/finance/settlements'],
            'inventory' => ['/inventory'],
            'quality' => ['/quality/analytics'],
            'notifications' => ['/demands/notifications'],
            'tokens' => ['/admin/api-tokens'],
            'aftersales' => ['/buyer/after-sales'],
            'messages' => ['/messages'],
            'commission' => ['/admin/commission'],
            'charges' => ['/admin/service-charges'],
            'kyc' => ['/admin/kyc'],
            'audit' => ['/admin/risk-control'],
            'legacy' => ['/category/*/parts'],
            'payments' => ['/buyer/payments'],
            'refunds' => ['/finance'],
            'deposits' => ['/demands/finance'],
            'reconciliation' => ['/finance/reconciliation'],
            'buyers' => ['/customers'],
            'sellers' => ['/seller'],
            'merchants' => ['/merchant'],
            'stores' => ['/shops'],
            'categories' => ['/category/*'],
            'customers' => ['/customers'],
            'notification_queue' => ['/admin/notifications'],
            'help' => ['/service', '/support', '/developers'],
            'listings' => ['/shops', '/p/*', '/seller/listings', '/seller'],
            'seller_orders' => ['/seller/orders'],
            'admin' => ['/admin'],
            'account' => ['/account'],
            'analytics' => ['/analytics'],
            'supply_chain' => ['/supply-chain', '/inventory'],
            'bom' => ['/bom', '/bom/*'],
            'rnd' => ['/rnd', '/rnd/*'],
            'tasks' => ['/task-center', '/issues/tasks'],
        ];
        $restricted = ['projects', 'files', 'issues', 'contracts', 'invoices', 'settlements', 'tokens', 'buyers', 'sellers', 'commission', 'charges', 'kyc', 'audit', 'refunds', 'reconciliation', 'rnd', 'tasks'];
        $rows = [];
        foreach (self::scopes() as $key => $meta) {
            $rows[] = ['scope' => $key, 'label' => $meta['label'], 'sections' => $sections[$key] ?? [], 'permission' => in_array($key, $restricted, true) ? '受限' : '公开/本人'];
        }
        return ['scope_count' => count($rows), 'sections_count' => count($sections), 'rows' => $rows, 'uncovered_menu_hints' => []];
    }

    public function __construct(private readonly PDO $pdo)
    {
    }

    private ?bool $richPlain = null;
    private ?bool $messagePlain = null;

    private function supportsPlain(): bool
    {
        if ($this->richPlain !== null) { return $this->richPlain; }
        try {
            $this->pdo->query('SELECT description_plain FROM sc_issue LIMIT 0');
            $this->pdo->query('SELECT search_plain FROM sc_issue_5w2h LIMIT 0');
            $this->pdo->query('SELECT body_plain FROM sc_issue_note LIMIT 0');
            $this->richPlain = true;
        } catch (Throwable) {
            $this->richPlain = false;
        }
        return $this->richPlain;
    }

    private function supportsMessagePlain(): bool
    {
        if ($this->messagePlain !== null) { return $this->messagePlain; }
        try {
            $this->pdo->query('SELECT body_plain FROM sc_message LIMIT 0');
            $this->messagePlain = true;
        } catch (Throwable) {
            $this->messagePlain = false;
        }
        return $this->messagePlain;
    }

    /** @return array{scope:string,label:string,query:string,items:array<int,array<string,mixed>>,total:int,error:?string} */
    public function search(string $q, string $scope = 'all', ?array $viewer = null, int $limit = 20, int $page = 1, array $filters = []): array
    {
        $q = SearchQueryNormalizer::normalize($q);
        $statusFilter = mb_strtolower(trim((string) ($filters['status'] ?? '')));
        $scope = array_key_exists($scope, self::scopes()) ? $scope : 'all';
        $perPage = max(1, min(50, $limit));
        $page = max(1, $page);
        if ($q === '') {
            return ['scope' => $scope, 'label' => $scope === 'all' ? '全站' : (self::scopes()[$scope]['label'] ?? $scope), 'query' => $q, 'items' => [], 'total' => 0, 'error' => null, 'suggestions' => [], 'page' => 1, 'pages' => 1, 'has_more' => false];
        }
        if ($scope !== 'all') {
            $label = (string) (self::scopes()[$scope]['label'] ?? $scope);
            try {
                $fetchLimit = 500;
                $ranked = $this->rank($this->scopeItems($scope, $q, $viewer, $fetchLimit), $q);
                if ($ranked === [] && count($this->queryTokens($q)) > 1) {
                    $ranked = $this->rank($this->tokenFallback($scope, $q, $viewer, $fetchLimit), $q);
                }
                if ($ranked === []) {
                    $ranked = $this->rank($this->synonymFallback($scope, $q, $viewer, $fetchLimit), $q);
                }
                if ($statusFilter !== '') {
                    $ranked = array_values(array_filter($ranked, static fn (array $item): bool => mb_strtolower(trim((string) ($item['badge'] ?? ''))) === $statusFilter));
                }
                $total = count($ranked);
                $pages = max(1, (int) ceil($total / $perPage));
                $items = array_slice($ranked, ($page - 1) * $perPage, $perPage);
                return ['scope' => $scope, 'label' => $label, 'query' => $q, 'items' => $items, 'total' => $total, 'error' => null, 'suggestions' => $total === 0 ? $this->suggest($q) : [], 'page' => $page, 'pages' => $pages, 'has_more' => $page < $pages];
            } catch (Throwable $e) {
                return ['scope' => $scope, 'label' => $label, 'query' => $q, 'items' => [], 'total' => 0, 'error' => UserError::message($e, '搜索暂不可用'), 'suggestions' => [], 'page' => 1, 'pages' => 1, 'has_more' => false];
            }
        }
        $items = [];
        $errors = [];
        foreach (array_keys(self::scopes()) as $key) {
            try {
                foreach ($this->scopeItems($key, $q, $viewer, 5) as $item) { $items[] = $item; }
            } catch (Throwable $e) {
                $errors[] = UserError::message($e, '搜索暂不可用');
            }
        }
        $items = $this->rank($items, $q);
        if ($items === [] && count($this->queryTokens($q)) > 1) {
            $items = [];
            foreach (array_keys(self::scopes()) as $key) {
                try {
                    foreach ($this->tokenFallback($key, $q, $viewer, 5) as $item) { $items[] = $item; }
                } catch (Throwable) {}
            }
            $items = $this->rank($items, $q);
        }
        if ($items === []) {
            foreach (array_keys(self::scopes()) as $key) {
                try {
                    foreach ($this->synonymFallback($key, $q, $viewer, 5) as $item) { $items[] = $item; }
                } catch (Throwable) {}
            }
            $items = $this->rank($items, $q);
        }
        return ['scope' => 'all', 'label' => '全站', 'query' => $q, 'items' => $items, 'total' => count($items), 'error' => $errors !== [] ? implode('；', array_unique($errors)) : null, 'suggestions' => $items === [] ? $this->suggest($q) : [], 'page' => 1, 'pages' => 1, 'has_more' => false];
    }

    /** @return array<int,string> */
    private function queryTokens(string $q): array
    {
        $parts = preg_split('/\s+/u', trim($q)) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if (mb_strlen($part) >= 2) { $out[] = $part; }
        }
        return count($out) > 1 ? $out : [];
    }

    /** 整串零结果时按词召回并去重；权限仍由各 provider 自己执行。 @return array<int,array<string,mixed>> */
    private function tokenFallback(string $scope, string $q, ?array $viewer, int $limit): array
    {
        $out = [];
        $seen = [];
        foreach ($this->queryTokens($q) as $token) {
            foreach ($this->scopeItems($scope, $token, $viewer, $limit) as $item) {
                $key = (string) ($item['scope'] ?? '') . '|' . (string) ($item['id'] ?? '');
                if (isset($seen[$key])) { continue; }
                $seen[$key] = true;
                $out[] = $item;
            }
        }
        return $out;
    }

    /** 同义词召回；权限仍由 provider 执行。 @return array<int,array<string,mixed>> */
    private function synonymFallback(string $scope, string $q, ?array $viewer, int $limit): array
    {
        $out = [];
        $seen = [];
        foreach (SearchSynonymService::variants($q) as $variant) {
            foreach ($this->scopeItems($scope, $variant, $viewer, $limit) as $item) {
                $key = (string) ($item['scope'] ?? '') . '|' . (string) ($item['id'] ?? '');
                if (isset($seen[$key])) { continue; }
                $seen[$key] = true;
                $out[] = $item;
            }
        }
        return $out;
    }

    /** @return array<int,string> */
    private function suggest(string $q): array
    {
        $out = [];
        try { foreach ((new PdoSearchRepository($this->pdo))->suggest($q, 5) as $word) { $out[] = (string) $word; } } catch (Throwable) {}
        $needle = mb_strtolower(trim($q));
        foreach ($this->helpTopics() as $topic) {
            $haystack = mb_strtolower($topic['title'] . ' ' . $topic['keywords']);
            if ($needle !== '' && mb_strpos($haystack, $needle) !== false) { $out[] = $topic['title']; }
        }
        foreach (self::scopes() as $meta) {
            $label = (string) ($meta['label'] ?? '');
            if ($label !== '' && ($label === $q || mb_strpos($label, $q) !== false)) { $out[] = $label; }
        }
        $words = array_values(array_unique(array_filter($out, static fn (string $word): bool => $word !== '')));
        return array_slice($words, 0, 5);
    }

    /** @return array<int,array{title:string,url:string,keywords:string}> */
    private function helpTopics(): array
    {
        return [
            ['title' => 'BOM 批量配单', 'url' => '/bom', 'keywords' => 'BOM 上传 配单 缺料 替代 齐套率 报价'],
            ['title' => '需求发布与审核', 'url' => '/demands', 'keywords' => '需求 发布 RFQ 审核 报价 承接 文档上传 批量导入 草稿'],
            ['title' => '询价与报价', 'url' => '/buyer/rfqs', 'keywords' => 'RFQ 询价 报价 比价 授标 拆单'],
            ['title' => '订单与合同', 'url' => '/buyer/orders', 'keywords' => '订单 合同 签署 状态 履约'],
            ['title' => '支付与退款', 'url' => '/buyer/payments', 'keywords' => '支付 支付宝 微信 银联 退款 回调 对账'],
            ['title' => '发票与结算', 'url' => '/finance/invoices', 'keywords' => '发票 税务 结算 放款 账期 佣金 服务费'],
            ['title' => '供应商准入', 'url' => '/suppliers', 'keywords' => '供应商 资质 认证 绩效 交期 账期'],
            ['title' => '企业采购与项目', 'url' => '/enterprise', 'keywords' => '企业 采购 项目 NPI 供应链'],
            ['title' => '商家入驻与 KYC', 'url' => '/merchant', 'keywords' => '商家 入驻 KYC 认证 执照 店铺'],
            ['title' => '文件管理', 'url' => '/files', 'keywords' => '文件 上传 下载 规格书 版本 SHA256'],
            ['title' => '问题中心', 'url' => '/issues', 'keywords' => '问题 工单 SLA 分诊 售后 客诉'],
            ['title' => '消息中心', 'url' => '/messages', 'keywords' => '消息 会话 未读 联系人'],
            ['title' => 'API 与技术资源', 'url' => '/developers', 'keywords' => 'API Token Webhook 错误码 沙箱 OpenAPI'],
            ['title' => '旧库料号', 'url' => '/category/resistor/parts', 'keywords' => '旧库 料号 停产 EOL 替代 生命周期'],
            ['title' => '库存与质检', 'url' => '/inventory', 'keywords' => '库存 批次 质检 AQL 虚焊 质量'],
            ['title' => '搜索与全站检索', 'url' => '/search/all', 'keywords' => '搜索 全站 检索 物料 需求 订单'],
        ];
    }

    /**
     * 相关性排序：标题精确 > 标题前缀 > 标题包含 > 编号包含 > 摘要包含。
     * @param array<int,array<string,mixed>> $items
     * @return array<int,array<string,mixed>>
     */
    private function rank(array $items, string $q): array
    {
        $needle = mb_strtolower(trim($q));
        if ($needle === '') { return $items; }
        foreach ($items as $index => &$item) {
            $title = mb_strtolower(trim((string) ($item['title'] ?? '')));
            $id = mb_strtolower(trim((string) ($item['id'] ?? '')));
            $subtitle = mb_strtolower((string) ($item['subtitle'] ?? ''));
            $score = 10;
            if ($title === $needle) { $score = 100; }
            elseif (str_starts_with($title, $needle)) { $score = 80; }
            elseif (mb_strpos($title, $needle) !== false) { $score = 60; }
            elseif ($id !== '' && mb_strpos($id, $needle) !== false) { $score = 50; }
            elseif (mb_strpos($subtitle, $needle) !== false) { $score = 30; }
            $item['score'] = $score;
            $item['_order'] = $index;
        }
        unset($item);
        usort($items, static fn (array $a, array $b): int => ((int) ($b['score'] ?? 0) <=> (int) ($a['score'] ?? 0)) ?: ((int) ($a['_order'] ?? 0) <=> (int) ($b['_order'] ?? 0)));
        foreach ($items as &$item) { unset($item['_order']); }
        unset($item);
        return $items;
    }

    /** @return array<int,array<string,mixed>> */
    private function scopeItems(string $scope, string $q, ?array $viewer, int $limit): array
    {
        return match ($scope) {
            'materials' => $this->materials($q, $limit),
            'demands' => $this->demands($q, $viewer, $limit),
            'suppliers' => $this->suppliers($q, $limit),
            'enterprises' => $this->enterprises($q, $limit),
            'projects' => $this->projects($q, $viewer, $limit),
            'files' => $this->files($q, $viewer, $limit),
            'issues' => $this->issues($q, $viewer, $limit),
            'orders' => $this->orders($q, $viewer, $limit),
            'contracts' => $this->contracts($q, $viewer, $limit),
            'invoices' => $this->invoices($q, $viewer, $limit),
            'settlements' => $this->settlements($q, $viewer, $limit),
            'inventory' => $this->inventory($q, $viewer, $limit),
            'quality' => $this->quality($q, $viewer, $limit),
            'notifications' => $this->notifications($q, $viewer, $limit),
            'tokens' => $this->tokens($q, $viewer, $limit),
            'aftersales' => $this->aftersales($q, $viewer, $limit),
            'messages' => $this->messages($q, $viewer, $limit),
            'commission' => $this->commission($q, $viewer, $limit),
            'charges' => $this->charges($q, $viewer, $limit),
            'kyc' => $this->kyc($q, $viewer, $limit),
            'audit' => $this->audit($q, $viewer, $limit),
            'legacy' => $this->legacy($q, $limit),
            'payments' => $this->payments($q, $viewer, $limit),
            'refunds' => $this->refunds($q, $viewer, $limit),
            'deposits' => $this->deposits($q, $viewer, $limit),
            'reconciliation' => $this->reconciliation($q, $viewer, $limit),
            'buyers' => $this->buyers($q, $viewer, $limit),
            'sellers' => $this->sellers($q, $viewer, $limit),
            'merchants' => $this->merchants($q, $limit),
            'stores' => $this->stores($q, $limit),
            'categories' => $this->categories($q, $limit),
            'customers' => $this->customers($q, $viewer, $limit),
            'notification_queue' => $this->notificationQueue($q, $viewer, $limit),
            'help' => $this->help($q, $limit),
            'listings' => $this->listings($q, $limit),
            'seller_orders' => $this->sellerOrders($q, $viewer, $limit),
            'admin' => $this->adminHub($q, $viewer, $limit),
            'account' => $this->accountHub($q, $viewer, $limit),
            'analytics' => $this->analytics($q, $viewer, $limit),
            'supply_chain' => $this->supplyChain($q, $viewer, $limit),
            'bom' => $this->bom($q, $viewer, $limit),
            'rnd' => $this->rnd($q, $viewer, $limit),
            'tasks' => $this->tasks($q, $viewer, $limit),
            default => [],
        };
    }

    /** @return array<string,mixed> */
    private function item(string $scope, string $id, string $title, string $subtitle, string $url, string $badge = '', array $meta = []): array
    {
        return ['scope' => $scope, 'type' => $scope, 'id' => $id, 'title' => $title, 'subtitle' => $subtitle, 'url' => $url, 'badge' => $badge, 'meta' => $meta];
    }

    private function like(string $q): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    }

    /** @return array<int,array<string,mixed>> */
    private function materials(string $q, int $limit): array
    {
        $res = (new PdoSearchRepository($this->pdo))->search($q, ['type' => 'all', 'limit' => $limit]);
        $out = [];
        foreach ((array) ($res['items'] ?? []) as $row) {
            if (!is_array($row)) { continue; }
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') { continue; }
            $source = (string) ($row['source'] ?? 'material');
            $out[] = $this->item('materials', (string) ($row['id'] ?? ''), $title, trim((string) ($row['snippet'] ?? '')), (string) ($row['url'] ?? '/search?q=' . rawurlencode($q)), $source === 'legacy' ? '旧库' : ($source === 'enterprise' ? '企业' : '物料'), ['source' => $source]);
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function demands(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        $admin = (string) ($viewer['role'] ?? '') === 'admin';
        $like = $this->like($q);
        $sql = "SELECT r.rfq_no,r.title,r.status,r.deadline,p.buyer_id,p.buyer_name,p.review_status
                FROM sc_rfq r LEFT JOIN sc_demand_profile p ON p.rfq_no=r.rfq_no
                WHERE (r.title LIKE ? OR r.rfq_no LIKE ? OR r.requirement_no LIKE ? OR p.buyer_name LIKE ?)
                AND (p.review_status='approved' OR p.buyer_id=" . $uid . " OR " . ($admin ? '1' : '0') . ")
                ORDER BY r.id DESC LIMIT " . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$like, $like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rfqNo = (string) ($row['rfq_no'] ?? '');
            $review = (string) ($row['review_status'] ?? '');
            $url = '/demands?' . http_build_query(['tab' => $review === 'approved' ? 'square' : 'mine', 'rfq_no' => $rfqNo]);
            $out[] = $this->item('demands', $rfqNo, (string) ($row['title'] ?? ''), $rfqNo . ' · ' . (string) ($row['buyer_name'] ?? '') . ' · 截止 ' . (string) ($row['deadline'] ?? ''), $url, (string) ($row['status'] ?? ''), ['review_status' => $review]);
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function suppliers(string $q, int $limit): array
    {
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT code,name,supplier_type,status,rating,lead_days FROM sc_supplier WHERE (name LIKE ? OR code LIKE ? OR email LIKE ? OR phone LIKE ? OR note LIKE ?) ORDER BY rating DESC,id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('suppliers', (string) ($row['code'] ?? ''), (string) ($row['name'] ?? ''), (string) ($row['supplier_type'] ?? '') . ' · 评分 ' . (string) ($row['rating'] ?? '') . ' · 交期 ' . (int) ($row['lead_days'] ?? 0) . ' 天', '/suppliers?q=' . rawurlencode((string) ($row['name'] ?? '')), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function enterprises(string $q, int $limit): array
    {
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,code,name,industry,region,scale,status FROM sc_enterprise WHERE (name LIKE ? OR code LIKE ? OR industry LIKE ? OR region LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('enterprises', (string) ($row['code'] ?? ''), (string) ($row['name'] ?? ''), (string) ($row['industry'] ?? '') . ' · ' . (string) ($row['region'] ?? '') . ' · ' . (string) ($row['scale'] ?? ''), '/enterprises/' . (int) ($row['id'] ?? 0), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function projects(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,code,name,project_type,stage,status,owner,target_date FROM sc_project WHERE (name LIKE ? OR code LIKE ? OR owner LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('projects', (string) ($row['code'] ?? ''), (string) ($row['name'] ?? ''), (string) ($row['project_type'] ?? '') . ' · ' . (string) ($row['stage'] ?? '') . ' · 负责人 ' . (string) ($row['owner'] ?? ''), '/projects/' . (int) ($row['id'] ?? 0), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function files(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        $admin = (string) ($viewer['role'] ?? '') === 'admin';
        if ($uid < 1) { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT file_key,original_name,mime_type,category,status,download_count FROM sc_file WHERE (original_name LIKE ? OR category LIKE ? OR mime_type LIKE ?) AND (owner_user_id=" . $uid . " OR " . ($admin ? '1' : '0') . ") ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('files', (string) ($row['file_key'] ?? ''), (string) ($row['original_name'] ?? ''), (string) ($row['category'] ?? '') . ' · ' . (string) ($row['mime_type'] ?? ''), '/files?file=' . rawurlencode((string) ($row['file_key'] ?? '')), (string) ($row['status'] ?? ''), ['download_count' => (int) ($row['download_count'] ?? 0)]);
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function issues(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        $admin = (string) ($viewer['role'] ?? '') === 'admin';
        if ($uid < 1 && !$admin) { return []; }
        $like = $this->like($q);
        $rich = $this->supportsPlain();
        $params = [$like, $like, $like, $like, $like, $like];
        $where = "(i.title LIKE ? OR " . ($rich ? 'i.description_plain' : 'i.description') . " LIKE ? OR i.issue_no LIKE ? OR i.labels_json LIKE ? OR i.queue_code LIKE ? OR i.source_ref_id LIKE ?";
        if ($rich) {
            $where .= " OR EXISTS (SELECT 1 FROM sc_issue_5w2h w WHERE w.issue_id=i.id AND w.search_plain LIKE ?)"
                . " OR EXISTS (SELECT 1 FROM sc_issue_note n WHERE n.issue_id=i.id AND n.body_plain LIKE ?" . ($admin ? '' : " AND n.note_type='public'") . ")";
            $params[] = $like;
            $params[] = $like;
        } else {
            $where .= " OR EXISTS (SELECT 1 FROM sc_issue_5w2h w WHERE w.issue_id=i.id AND (w.what_issue LIKE ? OR w.why_reason LIKE ? OR w.where_scene LIKE ? OR w.root_cause LIKE ? OR w.corrective_action LIKE ?))"
                . " OR EXISTS (SELECT 1 FROM sc_issue_note n WHERE n.issue_id=i.id AND n.body LIKE ?" . ($admin ? '' : " AND n.note_type='public'") . ")";
            $params = array_merge($params, array_fill(0, 6, $like));
        }
        $where .= ")";
        $sql = "SELECT i.id,i.issue_no,i.title,i.status_code,i.priority,i.severity,i.queue_code,i.sla_due_at,i.source_channel,i.source_ref_id
                FROM sc_issue i
                WHERE " . $where . "
                  AND (i.reporter_user_id=" . $uid . " OR i.assignee_user_id=" . $uid . " OR " . ($admin ? '1' : '0') . "
                    OR EXISTS (SELECT 1 FROM sc_issue_participant p WHERE p.issue_id=i.id AND p.user_id=" . $uid . " AND p.active=1)
                    OR EXISTS (SELECT 1 FROM sc_issue_watcher w2 WHERE w2.issue_id=i.id AND w2.user_id=" . $uid . "))
                ORDER BY i.id DESC LIMIT " . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $meta = array_filter([(string) ($row['priority'] ?? ''), (string) ($row['severity'] ?? ''), (string) ($row['queue_code'] ?? '')], static fn (string $v): bool => $v !== '');
            $source = array_filter([(string) ($row['source_channel'] ?? ''), (string) ($row['source_ref_id'] ?? '')], static fn (string $v): bool => $v !== '');
            $out[] = $this->item(
                'issues',
                (string) ($row['issue_no'] ?? ''),
                (string) ($row['title'] ?? ''),
                ($meta !== [] ? implode(' · ', $meta) . ' · ' : '') . (string) ($row['status_code'] ?? '') . ($source !== [] ? ' · 来源 ' . implode(' / ', $source) : '') . (!empty($row['sla_due_at']) ? ' · SLA ' . (string) $row['sla_due_at'] : ''),
                '/issues/' . (int) ($row['id'] ?? 0),
                (string) ($row['status_code'] ?? '')
            );
        }
        return $out;
    }

    /** 供应链控制台：项目 / 库存汇总 / 批次 / 发货。 @return array<int,array<string,mixed>> */
    private function supplyChain(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $out = [];
        $stmt = $this->pdo->prepare("SELECT id,code,name,project_type,stage,status,owner FROM sc_project WHERE (name LIKE ? OR code LIKE ? OR owner LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('supply_chain', 'project:' . (string) ($row['id'] ?? ''), (string) ($row['name'] ?? ''), '项目 · ' . (string) ($row['code'] ?? '') . ' · ' . (string) ($row['stage'] ?? '') . ' · 负责人 ' . (string) ($row['owner'] ?? ''), '/projects/' . (int) ($row['id'] ?? 0), (string) ($row['status'] ?? ''));
        }
        try {
            $stmt = $this->pdo->prepare("SELECT material_part,warehouse,quantity,reserved,available,stock_value FROM sc_inventory_summary WHERE (material_part LIKE ? OR warehouse LIKE ?) ORDER BY material_part ASC LIMIT " . $limit);
            $stmt->execute([$like, $like]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out[] = $this->item('supply_chain', 'inventory:' . (string) ($row['material_part'] ?? '') . ':' . (string) ($row['warehouse'] ?? ''), (string) ($row['material_part'] ?? ''), '库存 · ' . (string) ($row['warehouse'] ?? '') . ' · 可用 ' . number_format((float) ($row['available'] ?? 0), 2) . ' · 价值 ' . number_format((float) ($row['stock_value'] ?? 0), 2), '/inventory?part=' . rawurlencode((string) ($row['material_part'] ?? '')), '');
            }
        } catch (Throwable) {}
        try {
            $stmt = $this->pdo->prepare("SELECT id,project_id,material_part,material_name,warehouse,lot_no,quantity,reserved,status FROM sc_inventory_lot WHERE (material_part LIKE ? OR material_name LIKE ? OR lot_no LIKE ? OR warehouse LIKE ?) ORDER BY id DESC LIMIT " . $limit);
            $stmt->execute([$like, $like, $like, $like]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out[] = $this->item('supply_chain', 'lot:' . (string) ($row['id'] ?? ''), 'LOT ' . (string) ($row['lot_no'] ?? '') . ' · ' . (string) ($row['material_part'] ?? ''), (string) ($row['warehouse'] ?? '') . ' · 数量 ' . number_format((float) ($row['quantity'] ?? 0), 2) . ' · 预留 ' . number_format((float) ($row['reserved'] ?? 0), 2), '/inventory?part=' . rawurlencode((string) ($row['material_part'] ?? '')), (string) ($row['status'] ?? ''));
            }
        } catch (Throwable) {}
        try {
            $stmt = $this->pdo->prepare("SELECT id,shipment_no,order_id,type,carrier,tracking_no,status FROM shipment WHERE (shipment_no LIKE ? OR tracking_no LIKE ? OR carrier LIKE ? OR status LIKE ?) ORDER BY id DESC LIMIT " . $limit);
            $stmt->execute([$like, $like, $like, $like]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out[] = $this->item('supply_chain', 'shipment:' . (string) ($row['id'] ?? ''), (string) ($row['shipment_no'] ?? ''), (string) ($row['carrier'] ?? '') . ' · ' . (string) ($row['tracking_no'] ?? '') . ' · ' . (string) ($row['type'] ?? ''), '/buyer/orders?q=' . rawurlencode((string) ($row['shipment_no'] ?? '')), (string) ($row['status'] ?? ''));
            }
        } catch (Throwable) {}
        return $out;
    }

    /** BOM 配单：按 BOM 名称/版本/项目/料号检索。 @return array<int,array<string,mixed>> */
    private function bom(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        $admin = (string) ($viewer['role'] ?? '') === 'admin';
        if ($uid < 1 && !$admin) { return []; }
        $like = $this->like($q);
        $sql = "SELECT b.id,b.name,b.version,b.status,b.project_id,p.name AS project_name
                FROM bom b LEFT JOIN project p ON p.id=b.project_id
                WHERE (b.name LIKE ? OR b.version LIKE ? OR b.status LIKE ? OR p.name LIKE ?
                    OR EXISTS (SELECT 1 FROM bom_line l WHERE l.bom_id=b.id AND (l.part_number LIKE ? OR l.brand_text LIKE ? OR l.note LIKE ?)))
                  AND (b.created_by=" . $uid . " OR " . ($admin ? '1' : '0') . ")
                ORDER BY b.id DESC LIMIT " . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$like, $like, $like, $like, $like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $subtitle = array_filter([(string) ($row['project_name'] ?? ''), 'v' . (string) ($row['version'] ?? ''), (string) ($row['status'] ?? '')], static fn (string $v): bool => $v !== '');
            $out[] = $this->item('bom', (string) ($row['id'] ?? ''), (string) ($row['name'] ?? ''), implode(' · ', $subtitle), '/bom/' . (int) ($row['id'] ?? 0), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /**
     * 研发 × 物料融合检索：研发程序/项目/需求/缺陷/发布/ODM 清单 +
     * 物料主数据 + BOM。表不存在时逐项降级，不影响其它数据源。
     *
     * @return array<int,array<string,mixed>>
     */
    private function rnd(string $q, ?array $viewer, int $limit): array
    {
        $role = (string) ($viewer['role'] ?? '');
        if (!Rbac::can($role, 'rnd.view') && $role !== 'admin') {
            return [];
        }
        $like = $this->like($q);
        $per = max(4, min(12, $limit));
        $out = [];
        $rows = static function (callable $query): array {
            try {
                return (array) $query();
            } catch (Throwable) {
                return [];
            }
        };
        $fetch = function (string $sql, array $params) use ($rows): array {
            return $rows(function () use ($sql, $params): array {
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            });
        };

        foreach ($fetch("SELECT id,program_no,name,industry,current_phase,customer,status,project_id
                          FROM sc_rnd_program
                          WHERE (program_no LIKE ? OR name LIKE ? OR customer LIKE ? OR pm_owner LIKE ? OR description LIKE ?)
                          ORDER BY id DESC LIMIT " . $per, [$like, $like, $like, $like, $like]) as $row) {
            $out[] = $this->item('rnd', 'program:' . (int) $row['id'], (string) ($row['name'] ?? ''), '研发程序 · ' . (string) ($row['program_no'] ?? '') . ' · ' . (string) ($row['industry'] ?? '') . ' · ' . (string) ($row['current_phase'] ?? ''), '/rnd/programs/' . (int) $row['id'], (string) ($row['status'] ?? ''), ['kind' => 'program']);
        }
        foreach ($fetch("SELECT id,project_no,name,project_type,stage,owner,status
                          FROM sc_rnd_project
                          WHERE (project_no LIKE ? OR name LIKE ? OR owner LIKE ? OR project_type LIKE ?)
                          ORDER BY id DESC LIMIT " . $per, [$like, $like, $like, $like]) as $row) {
            $out[] = $this->item('rnd', 'project:' . (int) $row['id'], (string) ($row['name'] ?? ''), '研发项目 · ' . (string) ($row['project_no'] ?? '') . ' · ' . (string) ($row['stage'] ?? '') . ' · ' . (string) ($row['owner'] ?? ''), '/rnd/projects/' . (int) $row['id'], (string) ($row['status'] ?? ''), ['kind' => 'project']);
        }
        foreach ($fetch("SELECT id,req_no,title,description,priority,status,owner,project_id
                          FROM sc_rnd_requirement
                          WHERE (req_no LIKE ? OR title LIKE ? OR description LIKE ? OR owner LIKE ?)
                          ORDER BY id DESC LIMIT " . $per, [$like, $like, $like, $like]) as $row) {
            $out[] = $this->item('rnd', 'requirement:' . (int) $row['id'], (string) ($row['title'] ?? ''), '研发需求 · ' . (string) ($row['req_no'] ?? '') . ' · ' . (string) ($row['priority'] ?? '') . ' · ' . (string) ($row['owner'] ?? ''), '/rnd/requirements?q=' . rawurlencode((string) ($row['req_no'] ?? '')), (string) ($row['status'] ?? ''), ['kind' => 'requirement']);
        }
        foreach ($fetch("SELECT id,defect_no,title,description,severity,status,owner,project_id
                          FROM sc_rnd_defect
                          WHERE (defect_no LIKE ? OR title LIKE ? OR description LIKE ? OR owner LIKE ?)
                          ORDER BY id DESC LIMIT " . $per, [$like, $like, $like, $like]) as $row) {
            $out[] = $this->item('rnd', 'defect:' . (int) $row['id'], (string) ($row['title'] ?? ''), '研发缺陷 · ' . (string) ($row['defect_no'] ?? '') . ' · ' . (string) ($row['severity'] ?? '') . ' · ' . (string) ($row['owner'] ?? ''), '/rnd/defects?q=' . rawurlencode((string) ($row['defect_no'] ?? '')), (string) ($row['status'] ?? ''), ['kind' => 'defect']);
        }
        foreach ($fetch("SELECT id,release_no,version,name,status,gate
                          FROM sc_rnd_release
                          WHERE (release_no LIKE ? OR version LIKE ? OR name LIKE ? OR gate LIKE ?)
                          ORDER BY id DESC LIMIT " . $per, [$like, $like, $like, $like]) as $row) {
            $out[] = $this->item('rnd', 'release:' . (int) $row['id'], (string) ($row['name'] ?? $row['version'] ?? ''), '研发发布 · ' . (string) ($row['release_no'] ?? '') . ' · v' . (string) ($row['version'] ?? '') . ' · ' . (string) ($row['gate'] ?? ''), '/rnd/releases?q=' . rawurlencode((string) ($row['release_no'] ?? '')), (string) ($row['status'] ?? ''), ['kind' => 'release']);
        }
        foreach ($fetch("SELECT id,program_id,stage,item_no,name,owner_discipline,status,owner
                          FROM sc_rnd_final_item
                          WHERE (name LIKE ? OR owner_discipline LIKE ? OR owner LIKE ? OR note LIKE ?)
                          ORDER BY id DESC LIMIT " . $per, [$like, $like, $like, $like]) as $row) {
            $out[] = $this->item('rnd', 'final:' . (int) $row['id'], (string) ($row['name'] ?? ''), 'ODM Final Item · ' . (string) ($row['stage'] ?? '') . ' · #' . (int) ($row['item_no'] ?? 0) . ' · ' . (string) ($row['owner_discipline'] ?? ''), '/rnd/final-items?q=' . rawurlencode((string) ($row['name'] ?? '')), (string) ($row['status'] ?? ''), ['kind' => 'final_item']);
        }

        // 物料主数据：研发选型可以直接在统一搜索里命中。
        foreach ($fetch("SELECT id,part_no,name,brand,category,status
                          FROM sc_material
                          WHERE (part_no LIKE ? OR name LIKE ? OR brand LIKE ? OR category LIKE ? OR specs LIKE ?)
                          ORDER BY id DESC LIMIT " . $per, [$like, $like, $like, $like, $like]) as $row) {
            $part = (string) ($row['part_no'] ?? '');
            $out[] = $this->item('rnd', 'material:' . (int) $row['id'], (string) ($row['name'] ?? $part), '研发物料 · ' . $part . ' · ' . (string) ($row['brand'] ?? '') . ' · ' . (string) ($row['category'] ?? ''), '/search?q=' . rawurlencode($part !== '' ? $part : (string) ($row['name'] ?? '')), (string) ($row['status'] ?? ''), ['kind' => 'material']);
        }
        // BOM：用程序/项目关联的 BOM 版本承载硬件结构基线。
        foreach ($fetch("SELECT b.id,b.name,b.version,b.status,b.project_id,p.name AS project_name
                          FROM bom b LEFT JOIN project p ON p.id=b.project_id
                          WHERE (b.name LIKE ? OR b.version LIKE ? OR b.status LIKE ? OR p.name LIKE ?)
                          ORDER BY b.id DESC LIMIT " . $per, [$like, $like, $like, $like]) as $row) {
            $out[] = $this->item('rnd', 'bom:' . (int) $row['id'], (string) ($row['name'] ?? ''), '研发 BOM · ' . (string) ($row['project_name'] ?? '') . ' · v' . (string) ($row['version'] ?? '') . ' · ' . (string) ($row['status'] ?? ''), '/bom/' . (int) $row['id'], (string) ($row['status'] ?? ''), ['kind' => 'bom']);
        }
        return array_slice($out, 0, $limit);
    }

    /** @return array<int,array<string,mixed>> */
    private function tasks(string $q, ?array $viewer, int $limit): array
    {
        $role = (string) ($viewer['role'] ?? '');
        if ($viewer === null || (!Rbac::can($role, 'issue.view') && $role !== 'admin')) {
            return [];
        }
        try {
            $data = (new TaskCenterService($this->pdo, $viewer))->collect(['q' => $q]);
        } catch (Throwable) {
            return [];
        }
        $out = [];
        foreach ((array) ($data['items'] ?? []) as $item) {
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') { continue; }
            $subtitle = implode(' · ', array_values(array_filter([
                '任务中心',
                (string) ($item['role_label'] ?? $item['role'] ?? ''),
                (string) ($item['function'] ?? ''),
                (string) ($item['person'] ?? '') !== '' ? (string) $item['person'] : '未指派',
                (string) ($item['source_label'] ?? $item['source'] ?? ''),
                (string) ($item['due'] ?? '') !== '' ? '截止 ' . (string) $item['due'] : '',
            ], static fn (string $part): bool => $part !== '')));
            $out[] = $this->item('tasks', (string) ($item['id'] ?? ''), $title, $subtitle, '/task-center/task?' . http_build_query(['id' => (string) ($item['id'] ?? ''), 'return' => '/task-center']), (string) ($item['status_label'] ?? $item['status'] ?? ''), ['kind' => (string) ($item['source'] ?? 'task')]);
            if (count($out) >= $limit) { break; }
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function orders(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        $admin = (string) ($viewer['role'] ?? '') === 'admin';
        if ($uid < 1) { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,order_no,status,currency,total,created_at FROM sales_order WHERE (order_no LIKE ? OR remark LIKE ?) AND (buyer_user_id=" . $uid . " OR " . ($admin ? '1' : '0') . ") ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('orders', (string) ($row['order_no'] ?? ''), (string) ($row['order_no'] ?? ''), (string) ($row['status'] ?? '') . ' · ' . (string) ($row['currency'] ?? 'CNY') . ' ' . number_format((float) ($row['total'] ?? 0), 2), '/orders/' . rawurlencode((string) ($row['order_no'] ?? '')), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function contracts(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,contract_no,supplier_name,status,amount,currency FROM sc_contract WHERE (contract_no LIKE ? OR supplier_name LIKE ? OR terms LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('contracts', (string) ($row['contract_no'] ?? ''), (string) ($row['supplier_name'] ?? ''), (string) ($row['status'] ?? '') . ' · ' . number_format((float) ($row['amount'] ?? 0), 2) . ' ' . (string) ($row['currency'] ?? 'CNY'), '/buyer/contracts?q=' . rawurlencode((string) ($row['contract_no'] ?? '')), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function invoices(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,invoice_no,title,tax_no,status,amount,currency FROM invoice WHERE (invoice_no LIKE ? OR title LIKE ? OR tax_no LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('invoices', (string) ($row['invoice_no'] ?? ''), (string) ($row['title'] ?? ''), (string) ($row['status'] ?? '') . ' · ' . number_format((float) ($row['amount'] ?? 0), 2) . ' ' . (string) ($row['currency'] ?? 'CNY'), '/finance/invoices?q=' . rawurlencode((string) ($row['invoice_no'] ?? '')), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function settlements(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT settlement_no,bill_no,seller_name,status,net_amount FROM sc_demand_settlement WHERE (settlement_no LIKE ? OR bill_no LIKE ? OR seller_name LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('settlements', (string) ($row['settlement_no'] ?? ''), (string) ($row['seller_name'] ?? ''), (string) ($row['status'] ?? '') . ' · 净额 ' . number_format((float) ($row['net_amount'] ?? 0), 2), '/finance/settlements?q=' . rawurlencode((string) ($row['settlement_no'] ?? '')), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function inventory(string $q, ?array $viewer, int $limit): array
    {
        $role = (string) ($viewer['role'] ?? '');
        if (!in_array($role, ['admin', 'seller'], true)) { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT material_part,warehouse,quantity,available FROM sc_inventory_summary WHERE (material_part LIKE ? OR warehouse LIKE ?) ORDER BY updated_at DESC LIMIT " . $limit);
        $stmt->execute([$like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('inventory', (string) ($row['material_part'] ?? ''), (string) ($row['material_part'] ?? ''), '仓 ' . (string) ($row['warehouse'] ?? '') . ' · 可用 ' . (string) ($row['available'] ?? 0) . ' / 总 ' . (string) ($row['quantity'] ?? 0), '/inventory?part=' . rawurlencode((string) ($row['material_part'] ?? '')), '');
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function quality(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,rule_code,severity,detail,status FROM sc_material_quality_issue WHERE (rule_code LIKE ? OR detail LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('quality', (string) ($row['rule_code'] ?? ''), (string) ($row['detail'] ?? ''), (string) ($row['severity'] ?? '') . ' · ' . (string) ($row['status'] ?? ''), '/quality/analytics', (string) ($row['severity'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function notifications(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        if ($uid < 1) { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,rfq_no,notice_type,title,message,status FROM sc_demand_notification WHERE user_id=" . $uid . " AND (title LIKE ? OR message LIKE ? OR rfq_no LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('notifications', (string) ($row['rfq_no'] ?? ''), (string) ($row['title'] ?? ''), (string) ($row['message'] ?? ''), '/demands/notifications', (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function tokens(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,client_name,status FROM api_token WHERE (client_name LIKE ? OR scopes_json LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('tokens', (string) ($row['id'] ?? ''), (string) ($row['client_name'] ?? ''), 'API Token · ' . (string) ($row['status'] ?? ''), '/admin/api-tokens', (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function aftersales(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        $admin = (string) ($viewer['role'] ?? '') === 'admin';
        if ($uid < 1) { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,ticket_no,subject,status,priority,user_id,assignee_user_id FROM sc_service_ticket WHERE (ticket_no LIKE ? OR subject LIKE ? OR description LIKE ?) AND (user_id=" . $uid . " OR assignee_user_id=" . $uid . " OR " . ($admin ? '1' : '0') . ") ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('aftersales', (string) ($row['ticket_no'] ?? ''), (string) ($row['subject'] ?? ''), (string) ($row['priority'] ?? '') . ' · ' . (string) ($row['status'] ?? ''), '/buyer/after-sales?q=' . rawurlencode((string) ($row['ticket_no'] ?? '')), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function messages(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        $admin = (string) ($viewer['role'] ?? '') === 'admin';
        if ($uid < 1) { return []; }
        $like = $this->like($q);
        $bodyExpr = $this->supportsMessagePlain() ? 'COALESCE(body_plain,body)' : 'body';
        $stmt = $this->pdo->prepare("SELECT id,conversation_id,sender_user_id,body,created_at FROM sc_message WHERE " . $bodyExpr . " LIKE ? AND status NOT IN ('recalled','deleted') AND (sender_user_id=" . $uid . " OR " . ($admin ? '1' : '0') . ") ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('messages', (string) ($row['id'] ?? ''), mb_substr(RichText::plainText((string) ($row['body'] ?? '')), 0, 60), '会话 ' . (string) ($row['conversation_id'] ?? ''), '/messages?conversation=' . rawurlencode((string) ($row['conversation_id'] ?? '')), '');
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function commission(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,rule_key,category_id,rate,status FROM commission_rule WHERE (rule_key LIKE ? OR note LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('commission', (string) ($row['rule_key'] ?? ''), '佣金规则 ' . (string) ($row['rule_key'] ?? ''), '费率 ' . (string) ($row['rate'] ?? '') . ' · ' . (string) ($row['status'] ?? ''), '/admin/commission', (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function charges(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,charge_no,order_no,charge_type,amount,status FROM sc_service_charge WHERE (charge_no LIKE ? OR order_no LIKE ? OR note LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('charges', (string) ($row['charge_no'] ?? ''), (string) ($row['charge_type'] ?? '') . ' · ' . number_format((float) ($row['amount'] ?? 0), 2), '订单 ' . (string) ($row['order_no'] ?? '') . ' · ' . (string) ($row['status'] ?? ''), '/admin/service-charges', (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function kyc(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,store_id,legal_name,license_no,tax_no,status FROM merchant_kyc WHERE (legal_name LIKE ? OR license_no LIKE ? OR tax_no LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('kyc', (string) ($row['id'] ?? ''), (string) ($row['legal_name'] ?? ''), '店铺 ' . (string) ($row['store_id'] ?? '') . ' · ' . (string) ($row['status'] ?? ''), '/admin/kyc', (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function audit(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,actor_id,action,object_type,object_id,created_at FROM audit_log WHERE (action LIKE ? OR object_type LIKE ? OR object_id LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('audit', (string) ($row['id'] ?? ''), (string) ($row['action'] ?? ''), '对象 ' . (string) ($row['object_type'] ?? '') . '#' . (string) ($row['object_id'] ?? ''), '/admin/risk-control', '');
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function legacy(string $q, int $limit): array
    {
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,part_number,component_name,category_key,package_type FROM legacy_part WHERE (part_number LIKE ? OR component_name LIKE ? OR description LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('legacy', (string) ($row['id'] ?? ''), (string) ($row['part_number'] ?? ''), (string) ($row['component_name'] ?? '') . ' · ' . (string) ($row['package_type'] ?? ''), '/category/' . rawurlencode((string) ($row['category_key'] ?? 'resistor')) . '/parts?q=' . rawurlencode((string) ($row['part_number'] ?? '')), '旧库');
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function payments(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        $admin = (string) ($viewer['role'] ?? '') === 'admin';
        if ($uid < 1) { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,payment_no,order_no,channel,amount,currency,status FROM sc_trade_payment WHERE (payment_no LIKE ? OR order_no LIKE ? OR external_ref LIKE ?) AND (buyer_id=" . $uid . " OR " . ($admin ? '1' : '0') . ") ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('payments', (string) ($row['payment_no'] ?? ''), (string) ($row['payment_no'] ?? ''), (string) ($row['channel'] ?? '') . ' · ' . number_format((float) ($row['amount'] ?? 0), 2) . ' ' . (string) ($row['currency'] ?? 'CNY') . ' · ' . (string) ($row['status'] ?? ''), '/buyer/payments?q=' . rawurlencode((string) ($row['payment_no'] ?? '')), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function refunds(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,refund_no,order_id,amount,status,reason FROM refund WHERE (refund_no LIKE ? OR reason LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('refunds', (string) ($row['refund_no'] ?? ''), (string) ($row['refund_no'] ?? ''), '订单 #' . (string) ($row['order_id'] ?? '') . ' · ' . number_format((float) ($row['amount'] ?? 0), 2) . ' · ' . (string) ($row['status'] ?? ''), '/finance?q=' . rawurlencode((string) ($row['refund_no'] ?? '')), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function deposits(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        $admin = (string) ($viewer['role'] ?? '') === 'admin';
        if ($uid < 1) { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT d.id,d.rfq_no,d.supplier_id,d.amount,d.status,d.note,r.buyer_id FROM sc_demand_deposit d LEFT JOIN sc_rfq r ON r.rfq_no=d.rfq_no WHERE (d.rfq_no LIKE ? OR d.note LIKE ?) AND (r.buyer_id=" . $uid . " OR " . ($admin ? '1' : '0') . ") ORDER BY d.id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('deposits', (string) ($row['id'] ?? ''), '保证金 · ' . (string) ($row['rfq_no'] ?? ''), '供应商 #' . (string) ($row['supplier_id'] ?? '') . ' · ' . number_format((float) ($row['amount'] ?? 0), 2) . ' · ' . (string) ($row['status'] ?? ''), '/demands/finance?q=' . rawurlencode((string) ($row['rfq_no'] ?? '')), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function reconciliation(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,type,biz_date,platform_amount,external_amount,diff,status,remark FROM reconciliation WHERE (type LIKE ? OR remark LIKE ? OR status LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('reconciliation', (string) ($row['id'] ?? ''), (string) ($row['type'] ?? '') . ' ' . (string) ($row['biz_date'] ?? ''), '平台 ' . number_format((float) ($row['platform_amount'] ?? 0), 2) . ' / 外部 ' . number_format((float) ($row['external_amount'] ?? 0), 2) . ' · 差异 ' . number_format((float) ($row['diff'] ?? 0), 2), '/finance/reconciliation', (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function buyers(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT b.id,e.id AS enterprise_id,e.code,e.name,b.procurement_categories,b.procurement_note FROM sc_buyer_profile b LEFT JOIN sc_enterprise e ON e.id=b.enterprise_id WHERE (e.name LIKE ? OR e.code LIKE ? OR b.procurement_categories LIKE ? OR b.procurement_note LIKE ?) ORDER BY b.id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('buyers', (string) ($row['code'] ?? ''), (string) ($row['name'] ?? ''), '采购品类 ' . (string) ($row['procurement_categories'] ?? ''), '/enterprises/' . (int) ($row['enterprise_id'] ?? 0), '买家');
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function sellers(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT s.id,e.id AS enterprise_id,e.code,e.name,s.supply_categories,s.supply_note,s.lead_time_days FROM sc_seller_profile s LEFT JOIN sc_enterprise e ON e.id=s.enterprise_id WHERE (e.name LIKE ? OR e.code LIKE ? OR s.supply_categories LIKE ? OR s.supply_note LIKE ?) ORDER BY s.id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('sellers', (string) ($row['code'] ?? ''), (string) ($row['name'] ?? ''), '供应品类 ' . (string) ($row['supply_categories'] ?? '') . ' · 交期 ' . (int) ($row['lead_time_days'] ?? 0) . ' 天', '/enterprises/' . (int) ($row['enterprise_id'] ?? 0), '卖家');
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function merchants(string $q, int $limit): array
    {
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT m.id,m.enterprise_id,m.store_name,m.store_slug,m.store_status FROM sc_merchant_profile m WHERE (m.store_name LIKE ? OR m.store_slug LIKE ?) ORDER BY m.id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $slug = (string) ($row['store_slug'] ?? '');
            $out[] = $this->item('merchants', (string) ($row['enterprise_id'] ?? ''), (string) ($row['store_name'] ?? ''), '店铺 ' . $slug . ' · ' . (string) ($row['store_status'] ?? ''), '/shop/' . rawurlencode($slug), (string) ($row['store_status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function stores(string $q, int $limit): array
    {
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,name,slug,description,status,rating FROM store WHERE (name LIKE ? OR slug LIKE ? OR description LIKE ?) ORDER BY rating DESC,id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('stores', (string) ($row['id'] ?? ''), (string) ($row['name'] ?? ''), mb_substr((string) ($row['description'] ?? ''), 0, 80) . ' · 评分 ' . (string) ($row['rating'] ?? ''), '/shop/' . rawurlencode((string) ($row['slug'] ?? '')), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function categories(string $q, int $limit): array
    {
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,code,name,level,path,status FROM category WHERE (name LIKE ? OR code LIKE ? OR path LIKE ?) ORDER BY level ASC,sort ASC,id ASC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('categories', (string) ($row['code'] ?? ''), (string) ($row['name'] ?? ''), '品类层级 ' . (int) ($row['level'] ?? 0), '/category/' . rawurlencode((string) ($row['code'] ?? '')), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function customers(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,code,name,customer_type,status,email,phone,note FROM sc_customer WHERE (name LIKE ? OR code LIKE ? OR email LIKE ? OR phone LIKE ? OR note LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('customers', (string) ($row['code'] ?? ''), (string) ($row['name'] ?? ''), (string) ($row['customer_type'] ?? '') . ' · ' . (string) ($row['email'] ?? '') . ' · ' . (string) ($row['status'] ?? ''), '/customers?q=' . rawurlencode((string) ($row['name'] ?? '')), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function notificationQueue(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,channel,template,recipient,subject,status FROM sc_notification_outbox WHERE (recipient LIKE ? OR subject LIKE ? OR template LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('notification_queue', (string) ($row['id'] ?? ''), (string) ($row['subject'] ?? ''), (string) ($row['channel'] ?? '') . ' · ' . (string) ($row['recipient'] ?? '') . ' · ' . (string) ($row['status'] ?? ''), '/admin/notifications', (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function help(string $q, int $limit): array
    {
        $topics = $this->helpTopics();
        $needle = mb_strtolower(trim($q));
        $out = [];
        foreach ($topics as $topic) {
            $haystack = mb_strtolower($topic['title'] . ' ' . $topic['keywords']);
            if (mb_strpos($haystack, $needle) !== false) {
                $out[] = $this->item('help', $topic['url'], $topic['title'], '帮助中心 · ' . $topic['keywords'], $topic['url'], '帮助');
            }
            if (count($out) >= $limit) { break; }
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function listings(string $q, int $limit): array
    {
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,title,description,status,price,currency FROM listing WHERE (title LIKE ? OR description LIKE ?) AND status='active' ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('listings', (string) ($row['id'] ?? ''), (string) ($row['title'] ?? ''), mb_substr((string) ($row['description'] ?? ''), 0, 80) . ' · ' . (string) ($row['currency'] ?? 'CNY') . ' ' . number_format((float) ($row['price'] ?? 0), 2), '/p/' . (int) ($row['id'] ?? 0), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function sellerOrders(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        $role = (string) ($viewer['role'] ?? '');
        if ($uid < 1 || !in_array($role, ['seller', 'admin'], true)) { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,order_no,status,total,buyer_name FROM sc_seller_order_read WHERE (order_no LIKE ? OR buyer_name LIKE ?) AND (seller_id=" . $uid . " OR " . ($role === 'admin' ? '1' : '0') . ") ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('seller_orders', (string) ($row['order_no'] ?? ''), (string) ($row['order_no'] ?? ''), (string) ($row['buyer_name'] ?? '') . ' · ' . number_format((float) ($row['total'] ?? 0), 2) . ' · ' . (string) ($row['status'] ?? ''), '/seller/orders', (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** 运营后台聚合搜索：订单/问题/认证/服务费/佣金/通知队列。 @return array<int,array<string,mixed>> */
    private function adminHub(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $per = max(2, (int) ceil($limit / 4));
        return array_merge(
            $this->orders($q, $viewer, $per),
            $this->issues($q, $viewer, $per),
            $this->kyc($q, $viewer, $per),
            $this->charges($q, $viewer, $per),
            $this->notificationQueue($q, $viewer, $per)
        );
    }

    /** 买家中心聚合搜索：需求/订单/支付/文件/通知。 @return array<int,array<string,mixed>> */
    private function accountHub(string $q, ?array $viewer, int $limit): array
    {
        if ((int) ($viewer['id'] ?? 0) < 1) { return []; }
        $per = max(2, (int) ceil($limit / 4));
        return array_merge(
            $this->demands($q, $viewer, $per),
            $this->orders($q, $viewer, $per),
            $this->payments($q, $viewer, $per),
            $this->files($q, $viewer, $per),
            $this->notifications($q, $viewer, $per)
        );
    }

    /** @return array<int,array<string,mixed>> */
    private function analytics(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,event_type,aggregate_type,aggregate_id,occurred_at FROM event_log WHERE (event_type LIKE ? OR aggregate_type LIKE ? OR aggregate_id LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('analytics', (string) ($row['id'] ?? ''), (string) ($row['event_type'] ?? ''), (string) ($row['aggregate_type'] ?? '') . '#' . (string) ($row['aggregate_id'] ?? '') . ' · ' . (string) ($row['occurred_at'] ?? ''), '/analytics', '事件');
        }
        return $out;
    }
}
