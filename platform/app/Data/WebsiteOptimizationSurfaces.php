<?php
declare(strict_types=1);

/**
 * 网站全面优化的 100 个落点：60 个页面 + 40 个组件/跨切面。
 * 每个落点提供路由/组件、受众、旅程阶段、优先级与责任方。
 * 纯数据，不访问数据库。
 */
final class WebsiteOptimizationSurfaces
{
    /** @return array<int,array<string,string>> */
    public static function data(): array
    {
        return [
            // 发现与评估：公开页面
            self::s('home', '首页', 'page', '/', 'public', 'discovery', 'P0', 'frontend'),
            self::s('search', '搜索页', 'page', '/search', 'public', 'discovery', 'P0', 'frontend'),
            self::s('category', '品类页', 'page', '/category/{slug}', 'public', 'discovery', 'P0', 'frontend'),
            self::s('material-detail', '物料详情页', 'page', '/p/{id}', 'public', 'evaluation', 'P0', 'frontend'),
            self::s('shops', '商城列表', 'page', '/shops', 'public', 'discovery', 'P1', 'frontend'),
            self::s('shop', '店铺主页', 'page', '/shop/{slug}', 'public', 'evaluation', 'P0', 'frontend'),
            self::s('enterprise', '企业采购介绍', 'page', '/enterprise', 'public', 'discovery', 'P1', 'frontend'),
            self::s('enterprises', '企业名录', 'page', '/enterprises', 'public', 'discovery', 'P1', 'frontend'),
            self::s('enterprise-detail', '企业详情', 'page', '/enterprises/{id}', 'public', 'evaluation', 'P1', 'frontend'),
            self::s('service', '服务与支持', 'page', '/service', 'public', 'service', 'P1', 'content'),
            self::s('developers', '技术资源', 'page', '/developers', 'public', 'service', 'P2', 'content'),
            self::s('merchant', '商家入驻', 'page', '/merchant', 'seller', 'discovery', 'P1', 'frontend'),
            self::s('accessibility', '无障碍声明', 'page', '/accessibility', 'all', 'service', 'P2', 'frontend'),
            // 交易与履约
            self::s('bom', 'BOM 配单', 'page', '/bom', 'buyer', 'evaluation', 'P0', 'frontend'),
            self::s('quote', '报价页', 'page', '/bom/{id}', 'buyer', 'transaction', 'P0', 'backend'),
            self::s('order', '订单详情', 'page', '/orders/{id}', 'buyer', 'transaction', 'P0', 'frontend'),
            self::s('checkout', '下单/结算', 'page', '/checkout', 'buyer', 'transaction', 'P0', 'backend'),
            self::s('settlement', '结算/账单', 'page', '/seller/settlements', 'seller', 'transaction', 'P1', 'backend'),
            self::s('invoice', '发票/对账', 'page', '/finance/statements', 'finance', 'transaction', 'P1', 'backend'),
            self::s('pda', 'PDA 拣货', 'page', '/pda', 'ops', 'service', 'P1', 'frontend'),
            self::s('qc', '质检任务', 'page', '/qc/{id}', 'ops', 'service', 'P1', 'frontend'),
            // 买家账户与互动
            self::s('account', '买家中心', 'page', '/account', 'buyer', 'retention', 'P0', 'frontend'),
            self::s('favorites', '收藏/清单', 'page', '/account/favorites', 'buyer', 'retention', 'P1', 'frontend'),
            self::s('comments', '评论/问答', 'page', '/comments', 'buyer', 'evaluation', 'P1', 'frontend'),
            self::s('messages', '消息中心', 'page', '/messages', 'all', 'retention', 'P1', 'frontend'),
            self::s('support', '客户服务', 'page', '/support', 'all', 'service', 'P1', 'frontend'),
            self::s('tasks', '任务计划', 'page', '/tasks', 'internal', 'service', 'P2', 'frontend'),
            self::s('files', '文件管理', 'page', '/files', 'buyer', 'service', 'P2', 'frontend'),
            self::s('trace', '版本与回溯', 'page', '/trace', 'internal', 'ops', 'P2', 'frontend'),
            self::s('ui-kit', '组件库', 'page', '/ui', 'internal', 'ops', 'P2', 'frontend'),
            self::s('analytics', '运营数据', 'page', '/analytics', 'admin', 'ops', 'P1', 'frontend'),
            // 卖家工作台
            self::s('seller-workbench', '卖家工作台', 'page', '/seller', 'seller', 'retention', 'P0', 'frontend'),
            self::s('seller-listings', '我的提报', 'page', '/seller/listings', 'seller', 'transaction', 'P1', 'frontend'),
            self::s('seller-new', '提报物料', 'page', '/seller/listings/new', 'seller', 'transaction', 'P1', 'frontend'),
            self::s('seller-kyc', '商家认证', 'page', '/seller/kyc', 'seller', 'service', 'P0', 'frontend'),
            self::s('seller-images', '物料图片', 'page', '/seller/images', 'seller', 'transaction', 'P1', 'frontend'),
            // 企业/供应链/项目
            self::s('enterprise-materials', '企业物料流程', 'page', '/enterprise/materials', 'enterprise', 'transaction', 'P0', 'backend'),
            self::s('enterprise-followup', '供应链跟单', 'page', '/enterprise/followup', 'enterprise', 'service', 'P1', 'backend'),
            self::s('projects', '项目中心', 'page', '/projects', 'enterprise', 'transaction', 'P1', 'frontend'),
            self::s('project-detail', '项目详情', 'page', '/projects/{id}', 'enterprise', 'transaction', 'P0', 'frontend'),
            self::s('supply-chain', '供应链控制台', 'page', '/supply-chain', 'enterprise', 'service', 'P1', 'backend'),
            self::s('inventory', '库存管理', 'page', '/inventory', 'internal', 'ops', 'P1', 'backend'),
            self::s('suppliers', '供应商管理', 'page', '/suppliers', 'enterprise', 'evaluation', 'P1', 'frontend'),
            self::s('customers', '客户与商机', 'page', '/customers', 'seller', 'retention', 'P1', 'frontend'),
            self::s('leads', '线索与广告', 'page', '/leads', 'admin', 'ops', 'P2', 'frontend'),
            // 后台
            self::s('admin-overview', '运营总览', 'page', '/admin', 'admin', 'ops', 'P0', 'frontend'),
            self::s('admin-dashboard', '运营后台', 'page', '/admin/orders', 'admin', 'ops', 'P0', 'frontend'),
            self::s('admin-listings', '提报审核', 'page', '/admin/listings', 'admin', 'ops', 'P0', 'frontend'),
            self::s('admin-categories', '品类管理', 'page', '/admin/categories', 'admin', 'ops', 'P1', 'frontend'),
            self::s('admin-category-quality', '品类质量', 'page', '/admin/category-quality', 'admin', 'ops', 'P1', 'frontend'),
            self::s('admin-credits', '信用与商家', 'page', '/admin/credits', 'admin', 'ops', 'P1', 'frontend'),
            self::s('admin-kyc', '商家认证审核', 'page', '/admin/kyc', 'admin', 'ops', 'P1', 'frontend'),
            self::s('admin-payments', '支付管理', 'page', '/admin/payments', 'admin', 'ops', 'P1', 'backend'),
            self::s('admin-commission', '佣金规则', 'page', '/admin/commission', 'admin', 'ops', 'P1', 'backend'),
            self::s('admin-api-tokens', 'API Token', 'page', '/admin/api-tokens', 'admin', 'ops', 'P2', 'backend'),
            // 认证/错误
            self::s('login', '登录页', 'page', '/login', 'public', 'discovery', 'P0', 'frontend'),
            self::s('register', '注册页', 'page', '/register', 'public', 'discovery', 'P0', 'frontend'),
            self::s('logout', '退出', 'page', '/logout', 'all', 'service', 'P2', 'frontend'),
            self::s('error-404', '404 页', 'page', '/404', 'public', 'service', 'P1', 'frontend'),
            self::s('error-500', '500 错误页', 'page', '/500', 'public', 'service', 'P1', 'frontend'),
            // 组件/跨切面
            self::s('header', '顶部导航', 'component', 'CuiHeader', 'all', 'discovery', 'P0', 'frontend'),
            self::s('sidebar', '侧栏', 'component', 'CuiSidebar', 'all', 'discovery', 'P0', 'frontend'),
            self::s('bottom-nav', '底部导航', 'component', 'CuiBottomNav', 'all', 'discovery', 'P1', 'frontend'),
            self::s('breadcrumb', '面包屑', 'component', 'CuiBreadcrumb', 'all', 'evaluation', 'P1', 'frontend'),
            self::s('footer', '页脚', 'component', 'CuiLayout', 'all', 'service', 'P1', 'frontend'),
            self::s('search-box', '搜索框', 'component', 'header/search', 'all', 'discovery', 'P0', 'frontend'),
            self::s('filter-chips', '筛选 chips', 'component', 'CuiChips', 'buyer', 'evaluation', 'P1', 'frontend'),
            self::s('product-card', '商品卡', 'component', 'CuiProductCard', 'buyer', 'evaluation', 'P0', 'frontend'),
            self::s('material-card', '物料卡', 'component', 'material-card', 'buyer', 'evaluation', 'P0', 'frontend'),
            self::s('match-card', '匹配卡', 'component', 'CuiMatchCard', 'buyer', 'evaluation', 'P1', 'frontend'),
            self::s('price-block', '价格块', 'component', 'price-block', 'buyer', 'evaluation', 'P0', 'frontend'),
            self::s('moq-leadtime', 'MOQ/交期块', 'component', 'moq-leadtime', 'buyer', 'evaluation', 'P0', 'frontend'),
            self::s('cta-button', '主 CTA 按钮', 'component', 'CuiButton', 'all', 'transaction', 'P0', 'frontend'),
            self::s('form-field', '表单字段', 'component', 'CuiField', 'all', 'transaction', 'P0', 'frontend'),
            self::s('data-table', '数据表格', 'component', 'CuiTable', 'all', 'ops', 'P0', 'frontend'),
            self::s('pagination', '分页/加载更多', 'component', 'pagination', 'all', 'evaluation', 'P1', 'frontend'),
            self::s('empty-state', '空状态', 'component', 'CuiEmpty', 'all', 'service', 'P1', 'frontend'),
            self::s('modal', '弹窗', 'component', 'modal', 'all', 'transaction', 'P1', 'frontend'),
            self::s('toast', 'Toast', 'component', 'toast', 'all', 'service', 'P2', 'frontend'),
            self::s('comment-composer', '评论输入', 'component', 'reply-composer', 'buyer', 'evaluation', 'P1', 'frontend'),
            self::s('interaction-bar', '互动条', 'component', 'interaction-bar', 'buyer', 'retention', 'P1', 'frontend'),
            self::s('share-sheet', '分享面板', 'component', 'share-sheet', 'all', 'retention', 'P2', 'frontend'),
            self::s('uploader', '上传组件', 'component', 'CuiUploader', 'seller', 'transaction', 'P1', 'frontend'),
            self::s('stepper', '步骤条', 'component', 'CuiStepper', 'all', 'transaction', 'P1', 'frontend'),
            self::s('kpi', 'KPI 卡片', 'component', 'CuiKpi', 'admin', 'ops', 'P1', 'frontend'),
            self::s('trust-badge', '认证/质检徽章', 'component', 'trust-badge', 'buyer', 'evaluation', 'P0', 'frontend'),
            self::s('rating-stars', '评分星级', 'component', 'rating-stars', 'buyer', 'evaluation', 'P1', 'frontend'),
            self::s('review-list', '评价列表', 'component', 'review-list', 'buyer', 'evaluation', 'P1', 'frontend'),
            self::s('category-tree', '品类树', 'component', 'category-tree', 'buyer', 'discovery', 'P0', 'frontend'),
            self::s('bom-table', 'BOM 表', 'component', 'bom-table', 'buyer', 'transaction', 'P0', 'frontend'),
            self::s('order-timeline', '订单时间线', 'component', 'order-flow', 'buyer', 'transaction', 'P1', 'frontend'),
            self::s('checkout-summary', '结算摘要', 'component', 'checkout-summary', 'buyer', 'transaction', 'P0', 'frontend'),
            self::s('payment-methods', '支付方式', 'component', 'payment-methods', 'buyer', 'transaction', 'P0', 'frontend'),
            self::s('invoice-block', '发票块', 'component', 'invoice-block', 'finance', 'transaction', 'P1', 'backend'),
            self::s('message-list', '消息列表', 'component', 'message-list', 'all', 'retention', 'P1', 'frontend'),
            self::s('notification-center', '通知中心', 'component', 'notification-center', 'all', 'retention', 'P1', 'frontend'),
            self::s('user-menu', '用户菜单', 'component', 'user-menu', 'all', 'retention', 'P1', 'frontend'),
            self::s('skip-link', '跳转主内容', 'cross', 'CuiLayout', 'all', 'service', 'P0', 'frontend'),
            self::s('skeleton-loader', '骨架屏', 'component', 'skeleton', 'all', 'evaluation', 'P1', 'frontend'),
            self::s('pwa-manifest', 'PWA 清单', 'cross', 'manifest.webmanifest', 'all', 'retention', 'P2', 'frontend'),
        ];
    }

    public static function count(): int
    {
        return count(self::data());
    }

    /** @return array<string,array<string,string>> */
    public static function byCode(): array
    {
        $out = [];
        foreach (self::data() as $surface) {
            $out[$surface['code']] = $surface;
        }
        return $out;
    }

    private static function s(string $code, string $label, string $kind, string $route, string $audience, string $stage, string $priority, string $owner): array
    {
        return [
            'code' => $code,
            'label' => $label,
            'kind' => $kind,
            'route' => $route,
            'audience' => $audience,
            'stage' => $stage,
            'priority' => $priority,
            'owner' => $owner,
        ];
    }
}
