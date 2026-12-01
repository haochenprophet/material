<?php
declare(strict_types=1);

/** 全站问题反馈入口：所有业务页面统一进入问题提报，带来源上下文。 */
final class IssueFeedbackFab
{
    public static function render(): string
    {
        if (!Auth::check()) { return ''; }
        $path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
        if (preg_match('#^/(issues|login|logout|health|ui|accessibility)(?:/|$)#', $path) === 1) { return ''; }
        [$channel, $refType, $label] = self::context($path);
        $refId = mb_substr($path, 0, 80);
        // 预填标题/描述按当前语言生成：表单里的 value / textarea 不走正文翻译层，
        // 中文参数会原样显示在英文页面（见 IssuePrefill 说明）。
        $query = [
            'source_channel' => $channel,
            'source_ref_type' => $refType,
            'source_ref_id' => $refId,
            'title' => IssuePrefill::title($label),
            'description' => IssuePrefill::description($path),
        ];
        $href = '/issues/new?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        return '<a class="issue-feedback-fab" href="' . CuiHtml::e(Cui::url($href)) . '" aria-label="反馈当前页面问题" title="反馈当前页面问题"><span aria-hidden="true">⚠</span><b>问题反馈</b></a>';
    }

    /** @return array{0:string,1:string,2:string} channel, ref_type, label */
    private static function context(string $path): array
    {
        $rules = [
            '#^/orders/#i' => ['order', 'order', '订单详情'],
            '#^/buyer/orders#i' => ['order', 'order_list', '买家订单'],
            '#^/seller/orders#i' => ['order', 'seller_order', '卖家订单'],
            '#^/buyer/after-sales#i' => ['order', 'after_sales', '售后'],
            '#^/buyer/payments#i' => ['order', 'payment', '买家支付'],
            '#^/finance/settlements#i' => ['order', 'settlement', '结算'],
            '#^/finance#i' => ['order', 'finance', '财务'],
            '#^/inventory#i' => ['order', 'inventory', '库存'],
            '#^/supply-chain#i' => ['bom', 'supply_chain', '供应链'],
            '#^/suppliers#i' => ['customer', 'supplier', '供应商'],
            '#^/buyer/rfqs#i' => ['customer', 'rfq', 'RFQ'],
            '#^/quote-compare#i' => ['customer', 'quote_compare', '报价比价'],
            '#^/bom#i' => ['bom', 'bom', 'BOM 配单'],
            '#^/projects/#i' => ['bom', 'project', '项目'],
            '#^/qc/#i' => ['quality', 'qc', '质检'],
            '#^/admin/risk-control#i' => ['dispute', 'risk', '风控'],
            '#^/admin/kyc#i' => ['customer', 'kyc', 'KYC'],
            '#^/merchant#i' => ['customer', 'merchant', '商家入驻'],
            '#^/enterprise#i' => ['customer', 'enterprise', '企业采购'],
            '#^/messages#i' => ['message', 'message', '消息'],
            '#^/comments#i' => ['comment', 'comment', '评论'],
            '#^/support#i' => ['support', 'ticket', '客户服务'],
            '#^/tasks#i' => ['bom', 'task', '任务'],
            '#^/workbench#i' => ['customer', 'workbench', '工作台'],
            '#^/admin#i' => ['customer', 'admin', '运营后台'],
        ];
        foreach ($rules as $pattern => $meta) {
            if (preg_match($pattern, $path) === 1) { return $meta; }
        }
        return ['web', 'page', IssuePrefill::DEFAULT_LABEL];
    }
}
