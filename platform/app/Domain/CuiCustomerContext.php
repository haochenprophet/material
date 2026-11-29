<?php
declare(strict_types=1);

/**
 * 客户上下文条：所有后台/交易页面共享的“我是谁、我现在要处理什么、下一步去哪”。
 * 数据读取全部兜底，任何查询失败都不影响页面主流程。
 */
final class CuiCustomerContext
{
    private static ?array $cache = null;

    public static function render(string $variant = 'buyer', string $active = ''): string
    {
        $user = Auth::user();
        if ($user === null) { return ''; }
        $data = self::data((int) ($user['id'] ?? 0), (string) ($user['role'] ?? 'buyer'), $variant);
        $roleLabel = Rbac::label((string) ($user['role'] ?? ''));
        $name = (string) ($user['name'] ?? '客户');
        $html = '<section class="customer-context" aria-label="客户上下文">';
        $html .= '<div class="cc-identity"><span class="cc-avatar">' . CuiHtml::e(Cui::initials($name)) . '</span><div><b>' . CuiHtml::e($name) . '</b><span>' . CuiHtml::e($roleLabel) . ($data['org'] !== '' ? ' · ' . CuiHtml::e($data['org']) : '') . '</span></div></div>';
        $html .= '<div class="cc-metrics">';
        foreach ($data['metrics'] as $metric) {
            $html .= '<a class="cc-metric" href="' . CuiHtml::e(Cui::url((string) $metric['href'])) . '"><b>' . (int) $metric['value'] . '</b><span>' . CuiHtml::e((string) $metric['label']) . '</span></a>';
        }
        $html .= '</div>';
        $html .= '<div class="cc-next"><span class="cc-next-label">下一步</span><a class="cc-next-link" href="' . CuiHtml::e(Cui::url((string) $data['next']['href'])) . '">' . CuiHtml::e((string) $data['next']['label']) . ' ' . Cui::icon('arrow-right') . '</a></div>';
        $html .= '</section>';
        return $html;
    }

    /** @return array<string,mixed> */
    private static function data(int $userId, string $role, string $variant): array
    {
        $cacheKey = $userId . ':' . $role . ':' . $variant;
        if (self::$cache !== null && self::$cache['key'] === $cacheKey) { return self::$cache['data']; }
        $data = ['org' => '', 'metrics' => [], 'next' => ['label' => '打开工作台', 'href' => '/workbench']];
        if (!Database::configured() || $userId < 1) { self::$cache = ['key' => $cacheKey, 'data' => $data]; return $data; }
        try {
            $pdo = Database::pdo();
            if ($role === 'admin') {
                $pendingDemand = self::count($pdo, "SELECT COUNT(*) FROM sc_demand_profile WHERE review_status='pending'");
                $pendingListing = self::count($pdo, "SELECT COUNT(*) FROM listing WHERE status='pending'");
                $failedRuns = self::count($pdo, "SELECT COUNT(*) FROM sc_demand_automation_run WHERE status='failed'");
                $openIssues = self::count($pdo, "SELECT COUNT(*) FROM issue WHERE status NOT IN ('closed','resolved')");
                $staleBank = self::count($pdo, "SELECT COUNT(*) FROM sc_demand_bank_exception WHERE status<>'resolved' AND created_at<?", [date('Y-m-d H:i:s', time() - 86400)]);
                $data['org'] = '平台运营';
                $data['metrics'] = [
                    ['label' => '待审核需求', 'value' => $pendingDemand, 'href' => '/demands?tab=review'],
                    ['label' => '待审提报', 'value' => $pendingListing, 'href' => '/admin/listings'],
                    ['label' => '差异超时', 'value' => $staleBank, 'href' => '/demands/finance'],
                    ['label' => '自动化失败', 'value' => $failedRuns, 'href' => '/demands/finance'],
                    ['label' => '待处理问题', 'value' => $openIssues, 'href' => '/issues'],
                ];
                $data['next'] = $staleBank > 0 ? ['label' => '处理 ' . $staleBank . ' 条超时差异', 'href' => '/demands/finance'] : ($pendingDemand > 0 ? ['label' => '审核 ' . $pendingDemand . ' 条需求', 'href' => '/demands?tab=review'] : ['label' => '查看经营驾驶舱', 'href' => '/demands/dashboard']);
            } elseif ($role === 'seller') {
                $quotes = self::count($pdo, 'SELECT COUNT(*) FROM sc_rfq_quote WHERE supplier_id=?', [$userId]);
                $orders = self::count($pdo, "SELECT COUNT(*) FROM sc_trade_order WHERE seller_code=(SELECT code FROM sc_supplier WHERE id=? LIMIT 1) AND status IN ('pending_confirm','confirmed')", [$userId]);
                $settlements = self::count($pdo, "SELECT COUNT(*) FROM settlement WHERE seller_id=?", [$userId]);
                $data['org'] = '供应商';
                $data['metrics'] = [
                    ['label' => '待报价', 'value' => $quotes, 'href' => '/demands?tab=square'],
                    ['label' => '待交付订单', 'value' => $orders, 'href' => '/seller/orders'],
                    ['label' => '待结算', 'value' => $settlements, 'href' => '/seller/settlements'],
                ];
                $data['next'] = $quotes > 0 ? ['label' => '处理 ' . $quotes . ' 条待报价', 'href' => '/demands?tab=square'] : ['label' => '打开卖家工作台', 'href' => '/seller'];
            } else {
                $demands = self::count($pdo, "SELECT COUNT(*) FROM sc_demand_profile WHERE buyer_id=? AND review_status IN ('pending','needs_changes')", [$userId]);
                $quotes = self::count($pdo, "SELECT COUNT(*) FROM sc_rfq_quote q JOIN sc_rfq r ON r.rfq_no=q.rfq_no JOIN sc_demand_profile p ON p.rfq_no=r.rfq_no WHERE p.buyer_id=? AND q.status='submitted'", [$userId]);
                $orders = self::count($pdo, "SELECT COUNT(*) FROM sc_trade_order WHERE buyer_id=? AND status IN ('pending_confirm','confirmed','shipped')", [$userId]);
                $payments = self::count($pdo, "SELECT COUNT(*) FROM sc_trade_payment WHERE buyer_id=? AND status IN ('created','authorized')", [$userId]);
                $data['org'] = '采购方';
                $data['metrics'] = [
                    ['label' => '待报价需求', 'value' => $demands, 'href' => '/demands?tab=mine'],
                    ['label' => '待处理报价', 'value' => $quotes, 'href' => '/demands?tab=mine'],
                    ['label' => '进行中订单', 'value' => $orders, 'href' => '/buyer/orders'],
                    ['label' => '待支付', 'value' => $payments, 'href' => '/demands/finance'],
                ];
                if ($payments > 0) { $data['next'] = ['label' => '去支付 ' . $payments . ' 笔', 'href' => '/demands/finance']; }
                elseif ($quotes > 0) { $data['next'] = ['label' => '处理 ' . $quotes . ' 条报价', 'href' => '/demands?tab=mine']; }
                elseif ($demands > 0) { $data['next'] = ['label' => '完善 ' . $demands . ' 条需求', 'href' => '/demands?tab=mine']; }
                else { $data['next'] = ['label' => '发布采购需求', 'href' => '/demands?tab=publish']; }
            }
        } catch (Throwable) {}
        self::$cache = ['key' => $cacheKey, 'data' => $data];
        return $data;
    }

    private static function count(PDO $pdo, string $sql, array $params = []): int
    {
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }
}
