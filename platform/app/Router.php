<?php
declare(strict_types=1);

/**
 * 极简路由。文件即路由的旧方式保留在 material/ 旧目录；
 * 新平台统一走 public/index.php，路由表集中在这里，便于回溯。
 */
final class CuiRouter
{
    /** @var array<string, array<string, mixed>> */
    private array $routes;
    private string $base;

    public function __construct()
    {
        $this->base = APP_BASE_URL;
        $this->routes = [
            '/' => ['view' => 'home', 'layout' => ['title' => '首页', 'active' => 'home']],
            '/search' => ['view' => 'search', 'layout' => ['title' => '寻料 / 搜索', 'active' => 'search']],
            '/search/all' => ['view' => 'search-all', 'layout' => ['title' => '全站搜索', 'active' => 'search']],
            '/search/suggest' => ['view' => 'search-suggest', 'layout' => ['title' => '搜索建议', 'active' => 'search']],
            '/category/{slug}' => ['view' => 'category', 'layout' => ['title' => '物料品类', 'active' => 'search']],
            '/category/{slug}/parts' => ['view' => 'legacy-parts', 'layout' => ['title' => '旧库样本', 'active' => 'search']],
            '/p/{id}' => ['view' => 'detail', 'layout' => ['title' => '物料详情', 'active' => 'search']],
            '/bom' => ['view' => 'bom', 'layout' => ['title' => 'BOM 配单', 'active' => 'bom']],
            '/bom/{id}' => ['view' => 'quote', 'layout' => ['title' => '匹配与报价', 'active' => 'bom']],
            '/shops' => ['view' => 'shops', 'layout' => ['title' => '物料商城', 'active' => 'shops']],
            '/shop/{slug}' => ['view' => 'shop', 'layout' => ['title' => '商家商城', 'active' => 'shops']],
            '/orders/{id}' => ['view' => 'order', 'permission' => 'order.view', 'layout' => ['title' => '订单详情', 'active' => 'orders']],
            '/trade/closed-loop' => ['view' => 'trade-closed-loop', 'permission' => 'order.view', 'layout' => ['title' => '交易闭环', 'active' => 'orders']],
            '/sources' => ['view' => 'sources', 'permission' => 'listing.view', 'layout' => ['title' => '源头工厂', 'active' => 'sources']],
            '/active-buyers' => ['view' => 'active-buyers', 'permission' => 'trade.insight.view', 'layout' => ['title' => '活跃买家', 'active' => 'admin']],
            '/trade/insights' => ['view' => 'trade-insights', 'permission' => 'trade.insight.view', 'layout' => ['title' => '交易洞察', 'active' => 'admin']],
            '/seller' => ['view' => 'seller-workbench', 'permission' => 'listing.view', 'layout' => ['title' => '卖家工作台', 'active' => 'seller', 'variant' => 'seller']],
            '/seller/store' => ['view' => 'store-management', 'permission' => 'listing.view', 'layout' => ['title' => '店铺管理', 'active' => 'seller-store', 'variant' => 'seller']],
            '/seller/store/orders' => ['view' => 'store-orders', 'permission' => 'listing.view', 'layout' => ['title' => '店铺订单', 'active' => 'seller-store', 'variant' => 'seller']],
            '/seller/store/fulfillment' => ['view' => 'store-fulfillment', 'permission' => 'listing.view', 'layout' => ['title' => '店铺履约', 'active' => 'seller-store', 'variant' => 'seller']],
            '/seller/store/after-sales' => ['view' => 'store-after-sales', 'permission' => 'listing.view', 'layout' => ['title' => '店铺售后', 'active' => 'seller-store', 'variant' => 'seller']],
            '/seller/store/inventory' => ['view' => 'store-inventory', 'permission' => 'listing.view', 'layout' => ['title' => '店铺库存', 'active' => 'seller-store', 'variant' => 'seller']],
            '/seller/store/listings' => ['view' => 'store-listings', 'permission' => 'listing.view', 'layout' => ['title' => '店铺物料', 'active' => 'seller-store', 'variant' => 'seller']],
            '/seller/store/announcement/edit' => ['view' => 'store-announcement-edit', 'permission' => 'listing.view', 'layout' => ['title' => '编辑公告', 'active' => 'seller-store', 'variant' => 'seller']],
            '/seller/store/exports' => ['view' => 'store-exports', 'permission' => 'listing.view', 'layout' => ['title' => '数据导出', 'active' => 'seller-store', 'variant' => 'seller']],
            '/merchant/store' => ['view' => 'store-management', 'permission' => 'listing.view', 'layout' => ['title' => '店铺管理', 'active' => 'merchant-store', 'variant' => 'seller']],
            '/seller/listings' => ['view' => 'seller-listings', 'permission' => 'listing.create', 'layout' => ['title' => '我的提报', 'active' => 'seller-listings', 'variant' => 'seller']],
            '/seller/orders' => ['view' => 'seller-orders', 'permission' => 'listing.view', 'layout' => ['title' => '卖家订单', 'active' => 'seller-orders', 'variant' => 'seller']],
            '/seller/listings/new' => ['view' => 'seller', 'permission' => 'listing.create', 'layout' => ['title' => '提报物料', 'active' => 'seller-new', 'variant' => 'seller']],
            '/seller/kyc' => ['view' => 'seller-kyc', 'permission' => 'listing.create', 'layout' => ['title' => '商家认证', 'active' => 'seller-kyc', 'variant' => 'seller']],
            '/seller/images' => ['view' => 'seller-images', 'permission' => 'listing.create', 'layout' => ['title' => '物料图片', 'active' => 'seller-images', 'variant' => 'seller']],
            '/seller/settlements' => ['view' => 'settlement', 'permission' => 'settlement.view', 'layout' => ['title' => '结算/发票', 'active' => 'seller-settle', 'variant' => 'seller']],
            '/qc/{id}' => ['view' => 'qc', 'permission' => 'qc.report', 'layout' => ['title' => '质检任务', 'active' => 'qc', 'variant' => 'ops']],
            '/quality/analytics' => ['view' => 'quality-analytics', 'permission' => 'qc.report', 'layout' => ['title' => '质量分析', 'active' => 'qc', 'variant' => 'ops']],
            '/ops/pick/{id}' => ['view' => 'pda', 'permission' => 'qc.report', 'layout' => ['title' => '拣货', 'layout' => 'pda']],
            '/pda' => ['view' => 'pda', 'permission' => 'qc.report', 'layout' => ['layout' => 'pda', 'title' => 'PDA 拣货']],
            '/admin/orders' => ['view' => 'admin', 'permission' => 'admin.view', 'layout' => ['title' => '运营后台', 'active' => 'admin', 'variant' => 'admin']],
            '/admin/listings' => ['view' => 'admin-listings', 'permission' => 'admin.view', 'layout' => ['title' => '提报审核', 'active' => 'admin-review', 'variant' => 'admin']],
            '/admin/credits' => ['view' => 'admin-credits', 'permission' => 'admin.view', 'layout' => ['title' => '信用与商家', 'active' => 'admin-credits', 'variant' => 'admin']],
            '/admin/kyc' => ['view' => 'admin-kyc', 'permission' => 'admin.view', 'layout' => ['title' => '商家认证', 'active' => 'admin-kyc', 'variant' => 'admin']],
            '/admin/kyc-review' => ['view' => 'admin-kyc-review', 'permission' => 'admin.view', 'layout' => ['title' => '企业实名审核', 'active' => 'admin-kyc', 'variant' => 'admin']],
            '/admin/dedup' => ['view' => 'admin-dedup', 'permission' => 'admin.view', 'layout' => ['title' => '物料去重复核', 'active' => 'admin-review', 'variant' => 'admin']],
            '/ops/capacity' => ['view' => 'ops-capacity', 'permission' => 'admin.view', 'layout' => ['title' => '容量水位', 'active' => 'admin', 'variant' => 'admin']],
            '/ops/stock' => ['view' => 'ops-stock', 'permission' => 'admin.view', 'layout' => ['title' => '库存账本', 'active' => 'admin', 'variant' => 'admin']],
            '/quotes/compare' => ['view' => 'quote-compare', 'layout' => ['title' => '询价比价', 'active' => 'buyer']],
            '/buyer/requirements' => ['view' => 'buyer-purchase-requirements', 'permission' => 'quote.create', 'layout' => ['title' => '采购需求', 'active' => 'buyer']],
            '/buyer/rfqs' => ['view' => 'buyer-rfq-quotes', 'permission' => 'quote.create', 'layout' => ['title' => 'RFQ 与报价', 'active' => 'buyer']],
            '/demands' => ['view' => 'demand-center', 'layout' => ['title' => '需求中心', 'active' => 'demands']],
            '/demands/notifications' => ['view' => 'demand-notifications', 'layout' => ['title' => '需求通知', 'active' => 'demands']],
            '/demands/finance' => ['view' => 'demand-finance', 'layout' => ['title' => '需求财务', 'active' => 'demands']],
            '/demands/import/jobs' => ['view' => 'demand-import-jobs', 'layout' => ['title' => '需求导入任务', 'active' => 'demands']],
            '/demands/import/guide' => ['view' => 'demand-import-guide', 'layout' => ['title' => '需求文档导入指南', 'active' => 'demands']],
            '/demands/dashboard' => ['view' => 'demand-dashboard', 'layout' => ['title' => '需求经营驾驶舱', 'active' => 'demands']],
            '/buyer/comparisons' => ['view' => 'buyer-comparisons', 'permission' => 'quote.create', 'layout' => ['title' => '比价与选择', 'active' => 'buyer']],
            '/buyer/contracts' => ['view' => 'buyer-contracts', 'permission' => 'quote.create', 'layout' => ['title' => '合同', 'active' => 'buyer']],
            '/buyer/orders' => ['view' => 'buyer-orders', 'permission' => 'quote.create', 'layout' => ['title' => '订单', 'active' => 'buyer']],
            '/buyer/payments' => ['view' => 'buyer-payments', 'permission' => 'quote.create', 'layout' => ['title' => '支付', 'active' => 'buyer']],
            '/buyer/after-sales' => ['view' => 'buyer-after-sales', 'permission' => 'quote.create', 'layout' => ['title' => '售后', 'active' => 'buyer']],
            '/finance/settlements' => ['view' => 'finance-settlements', 'permission' => 'settlement.approve', 'layout' => ['title' => '结算分账', 'active' => 'account']],
            '/finance/credit' => ['view' => 'finance-credit', 'permission' => 'settlement.approve', 'layout' => ['title' => '信用与账期', 'active' => 'account']],
            '/admin/risk-control' => ['view' => 'admin-risk-control', 'permission' => 'admin.view', 'layout' => ['title' => '交易风控', 'active' => 'admin', 'variant' => 'admin']],
            '/admin/payments' => ['view' => 'admin-payments', 'permission' => 'admin.view', 'layout' => ['title' => '沙箱支付', 'active' => 'admin-payments', 'variant' => 'admin']],
            '/admin/commission' => ['view' => 'admin-commission', 'permission' => 'admin.view', 'layout' => ['title' => '佣金规则', 'active' => 'admin-commission', 'variant' => 'admin']],
            '/admin/profitability' => ['view' => 'admin-profitability', 'permission' => 'admin.view', 'layout' => ['title' => '盈利驾驶舱', 'active' => 'admin', 'variant' => 'admin']],
            '/admin/service-charges' => ['view' => 'admin-service-charges', 'permission' => 'admin.view', 'layout' => ['title' => '服务收入', 'active' => 'admin', 'variant' => 'admin']],
            '/admin/notifications' => ['view' => 'admin-notifications', 'permission' => 'admin.view', 'layout' => ['title' => '通知队列', 'active' => 'admin', 'variant' => 'admin']],
            '/admin/category-quality' => ['view' => 'admin-category-quality', 'permission' => 'admin.view', 'layout' => ['title' => '品类数据质量', 'active' => 'admin-category-quality', 'variant' => 'admin']],
            '/admin/legacy-alternatives' => ['view' => 'admin-legacy-alternatives', 'permission' => 'admin.view', 'layout' => ['title' => '旧库替代反馈', 'active' => 'admin', 'variant' => 'admin']],
            '/admin/categories' => ['view' => 'admin-categories', 'permission' => 'admin.view', 'layout' => ['title' => '品类管理', 'active' => 'admin-categories', 'variant' => 'admin']],
            '/admin/api-tokens' => ['view' => 'admin-api-tokens', 'permission' => 'admin.view', 'layout' => ['title' => 'API Token', 'active' => 'admin-api-tokens', 'variant' => 'admin']],
            '/admin/search-coverage' => ['view' => 'search-coverage', 'permission' => 'admin.view', 'layout' => ['title' => '搜索覆盖矩阵', 'active' => 'admin-search', 'variant' => 'admin']],
            '/admin/search-insights' => ['view' => 'search-insights', 'permission' => 'admin.view', 'layout' => ['title' => '搜索洞察', 'active' => 'admin-search', 'variant' => 'admin']],
            '/admin/demand-import' => ['view' => 'admin-demand-import', 'permission' => 'admin.view', 'layout' => ['title' => '需求导入质量', 'active' => 'admin-demand-import', 'variant' => 'admin']],
            '/admin/search-analytics' => ['view' => 'admin-search-analytics', 'permission' => 'admin.view', 'layout' => ['title' => '搜索埋点看板', 'active' => 'admin', 'variant' => 'admin']],
            '/admin/search-degradation' => ['view' => 'admin-search-degradation', 'permission' => 'admin.view', 'layout' => ['title' => '降级与兜底', 'active' => 'admin', 'variant' => 'admin']],
            '/admin/search-cache' => ['view' => 'admin-search-cache', 'permission' => 'admin.view', 'layout' => ['title' => '搜索缓存', 'active' => 'admin', 'variant' => 'admin']],
            '/admin/release-pipeline' => ['view' => 'admin-release-pipeline', 'permission' => 'admin.view', 'layout' => ['title' => '发布流水线', 'active' => 'admin', 'variant' => 'admin']],
            '/admin/rollback-drill' => ['view' => 'admin-rollback-drill', 'permission' => 'admin.view', 'layout' => ['title' => '回滚演练', 'active' => 'admin', 'variant' => 'admin']],
            '/ui' => ['view' => 'ui', 'layout' => ['title' => 'UI 组件库', 'active' => 'account']],
            '/trace' => ['view' => 'trace', 'layout' => ['title' => '版本与回溯', 'active' => 'account']],
            '/service' => ['view' => 'service', 'layout' => ['title' => '服务与支持', 'active' => 'service']],
            '/account' => ['view' => 'account', 'permission' => 'order.view', 'layout' => ['title' => '买家中心', 'active' => 'buyer']],
            '/account/avatar' => ['view' => 'avatar-settings', 'permission' => 'order.view', 'layout' => ['title' => '更换头像', 'active' => 'buyer']],
            '/buyer/stores' => ['view' => 'buyer-stores', 'permission' => 'order.view', 'layout' => ['title' => '关注', 'active' => 'buyer']],
            '/developers' => ['view' => 'developers', 'layout' => ['title' => '技术资源', 'active' => 'developers']],
            '/enterprise' => ['view' => 'enterprise', 'layout' => ['title' => '企业采购', 'active' => 'enterprise']],
            '/merchant' => ['view' => 'merchant', 'layout' => ['title' => '商家入驻', 'active' => 'merchant']],
            '/projects' => ['view' => 'projects', 'layout' => ['title' => '项目中心', 'active' => 'projects']],
            '/customers' => ['view' => 'customers', 'permission' => 'quote.create', 'layout' => ['title' => '客户与商机', 'active' => 'buyer']],
            '/suppliers' => ['view' => 'suppliers', 'permission' => 'listing.view', 'layout' => ['title' => '供应商', 'active' => 'seller']],
            '/materials' => ['view' => 'materials', 'permission' => 'listing.create', 'layout' => ['title' => '物料主数据', 'active' => 'catalog']],
            '/enterprises' => ['view' => 'enterprises', 'layout' => ['title' => '企业名录', 'active' => 'enterprise']],
            '/scale' => ['view' => 'scale', 'permission' => 'admin.view', 'layout' => ['title' => '规模架构与容量', 'active' => 'developers']],
            '/workbench' => ['view' => 'workbench', 'layout' => ['title' => '角色工作台', 'active' => 'account']],
            '/enterprises/{id}' => ['view' => 'enterprise-detail', 'layout' => ['title' => '企业详情', 'active' => 'enterprise']],
            '/finance' => ['view' => 'finance', 'layout' => ['title' => '运营财务', 'active' => 'account']],
            '/finance/statements' => ['view' => 'finance-statements', 'permission' => 'settlement.approve', 'layout' => ['title' => '财务报表', 'active' => 'account']],
            '/finance/reconciliation' => ['view' => 'finance-reconciliation', 'permission' => 'settlement.approve', 'layout' => ['title' => '对账中心', 'active' => 'account']],
            '/finance/invoices' => ['view' => 'finance-invoices', 'permission' => 'settlement.approve', 'layout' => ['title' => '发票税务', 'active' => 'account']],
            '/leads' => ['view' => 'leads', 'permission' => 'quote.create', 'layout' => ['title' => '线索与广告', 'active' => 'buyer']],
            '/analytics' => ['view' => 'analytics', 'permission' => 'settlement.view', 'layout' => ['title' => '运营数据快照', 'active' => 'account']],
            '/enterprise/materials' => ['view' => 'enterprise-materials', 'permission' => 'quote.create', 'layout' => ['title' => '企业物料流程', 'active' => 'enterprise']],
            '/enterprise/followup' => ['view' => 'enterprise-followup', 'permission' => 'quote.create', 'layout' => ['title' => '供应链跟单', 'active' => 'enterprise']],
            '/inventory' => ['view' => 'inventory', 'permission' => 'listing.view', 'layout' => ['title' => '库存管理', 'active' => 'supply']],
            '/support' => ['view' => 'support', 'layout' => ['title' => '客户服务', 'active' => 'account']],
            '/comments' => ['view' => 'comments', 'layout' => ['title' => '评论社区', 'active' => 'catalog']],
            '/issues' => ['view' => 'issues', 'permission' => 'issue.view', 'layout' => ['title' => '问题中心', 'active' => 'issues']],
            '/issues/new' => ['view' => 'issue-new', 'permission' => 'issue.view', 'layout' => ['title' => '提报问题', 'active' => 'issues']],
            '/issues/board' => ['view' => 'issue-board', 'permission' => 'issue.view', 'layout' => ['title' => '问题看板', 'active' => 'issues']],
            '/issues/overview' => ['view' => 'issue-overview', 'permission' => 'issue.view', 'layout' => ['title' => '全部问题一览', 'active' => 'issues']],
            '/issues/trace' => ['view' => 'issue-trace-global', 'permission' => 'issue.view', 'layout' => ['title' => '问题追踪', 'active' => 'issues']],
            '/issues/report' => ['view' => 'issue-report', 'permission' => 'issue.view', 'layout' => ['title' => '问题报告', 'active' => 'issues']],
            '/issues/tasks' => ['view' => 'issue-tasks', 'permission' => 'issue.view', 'layout' => ['title' => '任务中心', 'active' => 'tasks']],
            '/task-center' => ['view' => 'issue-tasks', 'permission' => 'issue.view', 'layout' => ['title' => '任务中心', 'active' => 'tasks']],
            '/task-center/task/edit' => ['view' => 'task-center-edit', 'permission' => 'issue.view', 'layout' => ['title' => '编辑任务', 'active' => 'tasks']],
            '/task-center/task' => ['view' => 'task-center-detail', 'permission' => 'issue.view', 'layout' => ['title' => '任务详情', 'active' => 'tasks']],
            '/issues/csat' => ['view' => 'issue-csat', 'layout' => ['title' => '满意度评价', 'active' => '', 'layout' => 'auth']],
            '/issues/{id}/track' => ['view' => 'issue-track', 'permission' => 'issue.view', 'layout' => ['title' => '追踪与闭环', 'active' => 'issues']],
            '/issues/{id}/trace' => ['view' => 'issue-trace', 'permission' => 'issue.view', 'layout' => ['title' => '问题 Trace', 'active' => 'issues']],
            '/issues/{id}' => ['view' => 'issue-detail', 'permission' => 'issue.view', 'layout' => ['title' => '问题详情', 'active' => 'issues']],
            '/admin/issues' => ['view' => 'issues', 'permission' => 'issue.view', 'layout' => ['title' => '问题中心', 'active' => 'issues', 'variant' => 'admin']],
            '/files' => ['view' => 'files', 'layout' => ['title' => '文件管理', 'active' => 'account']],
            '/tasks' => ['view' => 'tasks', 'permission' => 'task.view', 'layout' => ['title' => '任务计划', 'active' => 'projects']],
            '/rnd' => ['view' => 'rnd', 'permission' => 'rnd.view', 'layout' => ['title' => '研发管理', 'active' => 'rnd', 'variant' => 'admin']],
            '/rnd/programs' => ['view' => 'rnd-programs', 'permission' => 'rnd.view', 'layout' => ['title' => '研发程序', 'active' => 'rnd-programs', 'variant' => 'admin']],
            '/rnd/programs/{id}' => ['view' => 'rnd-program-detail', 'permission' => 'rnd.view', 'layout' => ['title' => '研发程序详情', 'active' => 'rnd-programs', 'variant' => 'admin']],
            '/rnd/projects' => ['view' => 'rnd-projects', 'permission' => 'rnd.view', 'layout' => ['title' => '研发项目', 'active' => 'rnd-projects', 'variant' => 'admin']],
            '/rnd/projects/{id}' => ['view' => 'rnd-project-detail', 'permission' => 'rnd.view', 'layout' => ['title' => '研发项目详情', 'active' => 'rnd-projects', 'variant' => 'admin']],
            '/rnd/requirements' => ['view' => 'rnd-requirements', 'permission' => 'rnd.view', 'layout' => ['title' => '需求池', 'active' => 'rnd-requirements', 'variant' => 'admin']],
            '/rnd/defects' => ['view' => 'rnd-defects', 'permission' => 'rnd.view', 'layout' => ['title' => '缺陷管理', 'active' => 'rnd-defects', 'variant' => 'admin']],
            '/rnd/iterations' => ['view' => 'rnd-iterations', 'permission' => 'rnd.view', 'layout' => ['title' => '迭代管理', 'active' => 'rnd-iterations', 'variant' => 'admin']],
            '/rnd/releases' => ['view' => 'rnd-releases', 'permission' => 'rnd.view', 'layout' => ['title' => '发布管理', 'active' => 'rnd-releases', 'variant' => 'admin']],
            '/rnd/metrics' => ['view' => 'rnd-metrics', 'permission' => 'rnd.view', 'layout' => ['title' => '研发度量', 'active' => 'rnd-metrics', 'variant' => 'admin']],
            '/rnd/disciplines' => ['view' => 'rnd-disciplines', 'permission' => 'rnd.view', 'layout' => ['title' => '职能矩阵', 'active' => 'rnd-disciplines', 'variant' => 'admin']],
            '/rnd/finance' => ['view' => 'rnd-finance', 'permission' => 'rnd.finance.view', 'layout' => ['title' => '研发财务只读', 'active' => 'rnd-finance', 'variant' => 'admin']],
            '/rnd/integration' => ['view' => 'rnd-integration', 'permission' => 'rnd.view', 'layout' => ['title' => '系统集成', 'active' => 'rnd-integration', 'variant' => 'admin']],
            '/rnd/final-items' => ['view' => 'rnd-final-items', 'permission' => 'rnd.view', 'layout' => ['title' => 'ODM Final Items', 'active' => 'rnd-final-items', 'variant' => 'admin']],
            '/rnd/excellence' => ['view' => 'rnd-excellence', 'permission' => 'rnd.view', 'layout' => ['title' => '产品卓越', 'active' => 'rnd-excellence', 'variant' => 'admin']],
            '/laptop-npi' => ['view' => 'laptop-npi', 'permission' => 'npi.view', 'layout' => ['title' => '全球笔记本 NPI', 'active' => 'laptop-npi', 'variant' => 'admin']],
            '/laptop-npi/programs' => ['view' => 'laptop-npi-programs', 'permission' => 'npi.view', 'layout' => ['title' => 'NPI 项目', 'active' => 'laptop-npi-programs', 'variant' => 'admin']],
            '/laptop-npi/programs/{id}' => ['view' => 'laptop-npi-program-detail', 'permission' => 'npi.view', 'layout' => ['title' => 'NPI 项目工作台', 'active' => 'laptop-npi-programs', 'variant' => 'admin']],
            '/laptop-npi/templates' => ['view' => 'laptop-npi-templates', 'permission' => 'npi.view', 'layout' => ['title' => 'NPI 模板中心', 'active' => 'laptop-npi-templates', 'variant' => 'admin']],
            '/laptop-npi/readiness' => ['view' => 'laptop-npi-readiness', 'permission' => 'npi.view', 'layout' => ['title' => 'NPI 就绪总览', 'active' => 'laptop-npi-readiness', 'variant' => 'admin']],
            '/laptop-npi/knowledge' => ['view' => 'laptop-npi-knowledge', 'permission' => 'npi.view', 'layout' => ['title' => 'NPI 知识库', 'active' => 'laptop-npi-knowledge', 'variant' => 'admin']],
            '/laptop-npi/integration' => ['view' => 'laptop-npi-integration', 'permission' => 'npi.view', 'layout' => ['title' => 'NPI 系统集成', 'active' => 'laptop-npi-integration', 'variant' => 'admin']],
            '/accessibility' => ['view' => 'accessibility', 'layout' => ['title' => '无障碍声明', 'active' => 'service']],
            '/messages' => ['view' => 'messages', 'layout' => ['title' => '消息中心', 'active' => 'account']],
            '/projects/{id}' => ['view' => 'project-detail', 'layout' => ['title' => '项目详情', 'active' => 'projects']],
            '/supply-chain' => ['view' => 'supply-chain', 'permission' => 'admin.view', 'layout' => ['title' => '供应链控制台', 'active' => 'supply']],
            '/login' => ['view' => 'login', 'layout' => ['title' => '登录', 'layout' => 'auth']],
            '/register' => ['view' => 'register', 'layout' => ['title' => '注册账号', 'layout' => 'auth']],
            '/health' => ['json' => true],
        ];
    }

    public static function dispatch(): void
    {
        $router = new self();
        $router->run($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
    }

    private function run(string $method, string $uri): void
    {
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
        if ($this->base !== '' && str_starts_with($path, $this->base)) {
            $path = substr($path, strlen($this->base)) ?: '/';
        }
        $path = '/' . trim($path, '/');
        if ($path === '//') {
            $path = '/';
        }

        // ---- 店铺只读概况 API（必须在通用 API 分发之前） ----
        if ($path === '/api/v1/store/overview' && $method === 'GET') {
            if (!Auth::can('listing.view')) { Cui::json(['ok' => false, 'error' => 'forbidden'], 403); return; }
            $storeId = MerchantContext::storeId();
            if ($storeId === null || !Database::configured()) { Cui::json(['ok' => false, 'error' => 'store_not_bound'], 403); return; }
            try {
                $service = new StoreManagementService(Database::pdo());
                $store = $service->find($storeId);
                if ($store === null) { Cui::json(['ok' => false, 'error' => 'store_not_found'], 404); return; }
                Cui::json([
                    'ok' => true,
                    'generated_at' => date('c'),
                    'store' => [
                        'id' => (int) $store['id'],
                        'name' => (string) $store['name'],
                        'slug' => (string) $store['slug'],
                        'status' => (string) $store['status'],
                        'grade' => (string) ($store['grade'] ?? 'NA'),
                        'score' => (int) ($store['score'] ?? 0),
                        'review_count' => (int) ($store['review_count'] ?? 0),
                        'response_hours' => (int) ($store['response_hours'] ?? 24),
                        'min_order_qty' => (int) ($store['min_order_qty'] ?? 1),
                        'service_tags' => $service->serviceTags($store),
                        'shipping_policy' => (string) ($store['shipping_policy'] ?? ''),
                        'after_sales_policy' => (string) ($store['after_sales_policy'] ?? ''),
                        'tagline' => (string) ($store['tagline'] ?? ''),
                        'announcement' => (string) ($store['announcement'] ?? ''),
                        'vacation_mode' => (int) ($store['vacation_mode'] ?? 0),
                        'vacation_note' => (string) ($store['vacation_note'] ?? ''),
                        'vacation_until' => (string) ($store['vacation_until'] ?? ''),
                        'low_stock_threshold' => (int) ($store['low_stock_threshold'] ?? 10),
                        'service_hours' => (string) ($store['service_hours'] ?? ''),
                        'service_phone' => (string) ($store['service_phone'] ?? ''),
                    ],
                    'dashboard' => $service->dashboard($storeId),
                    'finance' => $service->financeSummary($storeId),
                    'kyc' => $service->kycStatus($storeId),
                    'review_summary' => $service->reviewSummary($storeId),
                    'inventory_value' => $service->inventoryValue($storeId),
                    'top_materials' => $service->topMaterials($storeId, 8),
                    'orders' => $service->orderSummary($storeId),
                    'after_sales' => $service->afterSalesSummary($storeId),
                    'fulfillment' => $service->fulfillmentSummary($storeId),
                    'trend' => $service->orderTrend($storeId, 14),
                    'promotions' => $service->promotions($storeId, true, 10),
                    'announcements' => $service->announcements($storeId, 5),
                    'featured' => $service->featured($storeId, 8),
                ]);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::json(['ok' => false, 'error' => 'internal_error'], 500);
                return;
            }
        }

        // ---- 统一时间线只读 API（问题 / 任务） ----
        if (preg_match('#^/api/v1/timeline/issue/(\d+)$#', $path, $tm) === 1 && $method === 'GET') {
            if (!Auth::can('issue.view')) { Cui::json(['ok' => false, 'error' => 'forbidden'], 403); return; }
            if (!Database::configured()) { Cui::json(['ok' => false, 'error' => 'database_not_configured'], 503); return; }
            try {
                $repo = new PdoIssueRepository(Database::pdo());
                $issue = $repo->find((int) $tm[1]);
                if ($issue === null || !$repo->canView($issue, (int) (Auth::id() ?? 0), Auth::role())) {
                    Cui::json(['ok' => false, 'error' => 'not_found'], 404);
                    return;
                }
                $events = array_map([TimelineEvent::class, 'fromIssueTrace'], $repo->traces((int) $tm[1], true, 'asc'));
                Cui::json(['ok' => true, 'generated_at' => date('c'), 'entity' => 'issue', 'entity_id' => (int) $tm[1], 'count' => count($events), 'events' => $events]);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::json(['ok' => false, 'error' => 'internal_error'], 500);
                return;
            }
        }
        if (preg_match('#^/api/v1/timeline/project/(\d+)$#', $path, $pm) === 1 && $method === 'GET') {
            if (!Auth::can('admin.view')) { Cui::json(['ok' => false, 'error' => 'forbidden'], 403); return; }
            if (!Database::configured()) { Cui::json(['ok' => false, 'error' => 'database_not_configured'], 503); return; }
            try {
                $projectId = (int) $pm[1];
                $repo = new PdoSupplyChainRepository(Database::pdo());
                $events = array_map([TimelineEvent::class, 'fromProjectEvent'], $repo->timeline($projectId));
                $txns = array_map([TimelineEvent::class, 'fromInventoryTransaction'], $repo->recentTransactions($projectId, 20));
                Cui::json(['ok' => true, 'generated_at' => date('c'), 'entity' => 'project', 'entity_id' => $projectId, 'count' => count($events) + count($txns), 'events' => $events, 'inventory' => $txns]);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::json(['ok' => false, 'error' => 'internal_error'], 500);
                return;
            }
        }

        if ($method === 'GET' && $path === '/api/v1/timeline/buyer') {
            if (!Auth::check()) { Cui::json(['ok' => false, 'error' => 'unauthorized'], 401); return; }
            if (!Database::configured()) { Cui::json(['ok' => false, 'error' => 'database_not_configured'], 503); return; }
            try {
                $userId = (int) (Auth::id() ?? 0);
                $events = (new BuyerActivityTimelineService(Database::pdo()))->timeline($userId, null, 30);
                Cui::json(['ok' => true, 'generated_at' => date('c'), 'entity' => 'buyer', 'entity_id' => $userId, 'count' => count($events), 'events' => $events]);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::json(['ok' => false, 'error' => 'internal_error'], 500);
                return;
            }
        }

        if ($method === 'GET' && $path === '/api/v1/timeline/merchant') {
            if (!Auth::can('listing.view')) { Cui::json(['ok' => false, 'error' => 'forbidden'], 403); return; }
            $storeId = MerchantContext::storeId();
            if ($storeId === null || !Database::configured()) { Cui::json(['ok' => false, 'error' => 'store_not_bound'], 403); return; }
            try {
                $events = (new MerchantOnboardingTimelineService(Database::pdo()))->timeline($storeId);
                Cui::json(['ok' => true, 'generated_at' => date('c'), 'entity' => 'merchant', 'entity_id' => $storeId, 'count' => count($events), 'events' => $events]);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::json(['ok' => false, 'error' => 'internal_error'], 500);
                return;
            }
        }

        if ($method === 'GET' && $path === '/api/v1/timeline/store') {
            if (!Auth::can('listing.view')) { Cui::json(['ok' => false, 'error' => 'forbidden'], 403); return; }
            $storeId = MerchantContext::storeId();
            if ($storeId === null || !Database::configured()) { Cui::json(['ok' => false, 'error' => 'store_not_bound'], 403); return; }
            try {
                $events = (new StoreManagementService(Database::pdo()))->activityTimeline($storeId, 30);
                Cui::json(['ok' => true, 'generated_at' => date('c'), 'entity' => 'store', 'entity_id' => $storeId, 'count' => count($events), 'events' => $events]);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::json(['ok' => false, 'error' => 'internal_error'], 500);
                return;
            }
        }

        if ($method === 'GET' && ($path === '/api/v1/timeline/task' || preg_match('#^/api/v1/timeline/task/(.+)$#', $path, $tm) === 1)) {
            if (!Auth::can('issue.view')) { Cui::json(['ok' => false, 'error' => 'forbidden'], 403); return; }
            if (!Database::configured()) { Cui::json(['ok' => false, 'error' => 'database_not_configured'], 503); return; }
            $taskKey = isset($tm[1]) ? rawurldecode((string) $tm[1]) : trim((string) ($_GET['key'] ?? ''));
            if ($taskKey === '') { Cui::json(['ok' => false, 'error' => 'task_key_required'], 400); return; }
            try {
                $service = new TaskCenterService(Database::pdo(), Auth::user());
                if ($service->find($taskKey) === null) { Cui::json(['ok' => false, 'error' => 'not_found'], 404); return; }
                $events = array_map([TimelineEvent::class, 'fromTaskTrace'], $service->traces($taskKey));
                Cui::json(['ok' => true, 'generated_at' => date('c'), 'entity' => 'task', 'entity_id' => $taskKey, 'count' => count($events), 'events' => $events]);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::json(['ok' => false, 'error' => 'internal_error'], 500);
                return;
            }
        }

        if (str_starts_with($path, '/api/v1/')) {
            Api::dispatch($method, $path);
            return;
        }

        // 店铺写操作统一角色门禁：viewer 只读；owner/manager/operator 可写。
        if ($method === 'POST' && str_starts_with($path, '/seller/store/') && $path !== '/seller/store/switch' && !MerchantContext::canWriteStore()) {
            http_response_code(403);
            return;
        }

        if ($path === '/health') {            $manifest = $this->manifestSummary();
            $dbStatus = Database::configured() ? 'configured' : 'not_configured';
            if (Database::configured()) {
                try { Database::pdo()->query('SELECT 1'); $dbStatus = 'ok'; } catch (Throwable) { $dbStatus = 'error'; }
            }
            $paymentMode = 'mock'; $paymentReady = 0;
            try { $paymentMode = (new PaymentProviderFactory())->mode(); } catch (Throwable) {}
            try {
                $readiness = (new PaymentLiveReadinessService())->readiness();
                foreach ((array) ($readiness['providers'] ?? []) as $provider) { if (!empty($provider['ready'])) { $paymentReady++; } }
            } catch (Throwable) {}
            header('Cache-Control: no-store');
            Cui::json([
                'status' => $dbStatus === 'error' ? 'degraded' : 'ok',
                'app' => APP_NAME,
                'version' => APP_VERSION,
                'release' => APP_RELEASE_ID,
                'request_id' => APP_REQUEST_ID,
                'php' => PHP_VERSION,
                'time' => date('c'),
                'checks' => ['database' => $dbStatus, 'payment_mode' => $paymentMode, 'payment_ready' => $paymentReady],
                'manifest' => $manifest,
            ]);
            return;
        }

        if ($path === '/webhooks/logistics' && $method === 'POST') {
            $secret = trim((string) (getenv('LOGISTICS_WEBHOOK_SECRET') ?: ''));
            if ($secret === '') { Cui::json(['ok' => false, 'error' => 'webhook_not_configured'], 503); return; }
            $raw = (string) file_get_contents('php://input');
            $sig = (string) ($_SERVER['HTTP_X_LOGISTICS_SIGNATURE'] ?? '');
            $sigV2 = (string) ($_SERVER['HTTP_X_LOGISTICS_SIGNATURE_V2'] ?? '');
            $ts = (int) ($_SERVER['HTTP_X_LOGISTICS_TIMESTAMP'] ?? 0);
            $nonce = trim((string) ($_SERVER['HTTP_X_LOGISTICS_NONCE'] ?? ''));
            $sigOk = $sigV2 !== ''
                ? LogisticsWebhookVerifier::verifyV2($raw, $ts, $nonce, $sigV2, $secret)
                : LogisticsWebhookVerifier::verify($raw, $sig, $secret);
            if (!$sigOk) { Cui::json(['ok' => false, 'error' => 'invalid_signature'], 401); return; }
            if (!LogisticsWebhookVerifier::timestampValid($ts, time(), 300)) { Cui::json(['ok' => false, 'error' => 'stale_timestamp'], 401); return; }
            if (!Database::configured()) { Cui::json(['ok' => false, 'error' => 'db_not_configured'], 503); return; }
            if (!(new PdoWebhookReplayGuard(Database::pdo()))->claim('logistics', $nonce)) { Cui::json(['ok' => false, 'error' => 'replay_detected'], 409); return; }
            $data = json_decode($raw, true);
            if (!is_array($data)) { Cui::json(['ok' => false, 'error' => 'invalid_json'], 422); return; }
            try {
                if (!Database::configured()) { throw new RuntimeException('数据库未配置'); }
                $r = (new ShipmentTrackingService(Database::pdo()))->append((string) ($data['order_no'] ?? ''), (string) ($data['status'] ?? ''), (string) ($data['note'] ?? ''), 'carrier');
                AppLog::info('logistics.webhook', ['order_no' => (string) ($data['order_no'] ?? ''), 'status' => $r['status'] ?? '', 'event_id' => $r['event_id'] ?? 0, 'nonce' => substr($nonce, 0, 12)]);
                Cui::json(['ok' => true] + $r);
            } catch (InvalidArgumentException $e) { Cui::json(['ok' => false, 'error' => UserError::message($e, '操作失败')], 422); }
            catch (RuntimeException $e) { Cui::json(['ok' => false, 'error' => UserError::message($e, '操作失败')], 404); }
            return;
        }

        if ($path === '/search/click' && $method === 'GET') {
            $target = (string) ($_GET['target'] ?? '');
            if ($target === '' || $target[0] !== '/' || str_starts_with($target, '//') || str_contains($target, "\n") || str_contains($target, "\r")) {
                http_response_code(400);
                echo 'invalid target';
                return;
            }
            if (Database::configured()) {
                try {
                    (new UniversalSearchEventLogger(Database::pdo()))->logClick((string) ($_GET['q'] ?? ''), (string) ($_GET['scope'] ?? 'all'), (string) ($_GET['id'] ?? ''), Auth::user());
                } catch (Throwable) {}
            }
            header('Location: ' . Cui::url($target), true, 302);
            return;
        }

        if ($path === '/interactions/state' && $method === 'GET') {
            if (!Database::configured()) { Cui::json(['ok' => false, 'error' => '数据库未配置'], 503); return; }
            try {
                $state = (new EntityInteractionService(Database::pdo()))->state(
                    (string) ($_GET['entity_type'] ?? ''),
                    (string) ($_GET['entity_id'] ?? ''),
                    Auth::check() ? (int) (Auth::id() ?? 0) : 0
                );
                Cui::json(['ok' => true] + $state);
            } catch (InvalidArgumentException $e) { Cui::json(['ok' => false, 'error' => UserError::message($e, '操作失败')], 422); }
            catch (RuntimeException $e) { Cui::json(['ok' => false, 'error' => UserError::message($e, '操作失败')], 404); }
            return;
        }

        if (($path === '/interactions/toggle' || $path === '/interactions/share') && $method === 'POST') {
            $accept = str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                if ($accept) { Cui::json(['ok' => false, 'error' => 'CSRF 校验失败'], 403); } else { http_response_code(403); }
                return;
            }
            $return = Cui::safeInternalPath((string) ($_POST['return'] ?? '/'));
            if (!str_starts_with($return, '/') || str_starts_with($return, '//')) { $return = '/'; }
            if (!Auth::check()) {
                if ($accept) { Cui::json(['ok' => false, 'error' => '请先登录', 'login' => Cui::url('/login?next=' . rawurlencode($return))], 401); }
                else { header('Location: ' . Cui::url('/login?next=' . rawurlencode($return))); }
                return;
            }
            if (!Database::configured()) {
                if ($accept) { Cui::json(['ok' => false, 'error' => '数据库未配置'], 503); } else { http_response_code(503); }
                return;
            }
            try {
                $service = new EntityInteractionService(Database::pdo());
                $uid = (int) (Auth::id() ?? 0);
                $type = (string) ($_POST['entity_type'] ?? '');
                $id = (string) ($_POST['entity_id'] ?? '');
                if ($path === '/interactions/share') {
                    $result = $service->share($type, $id, $uid, (string) ($_POST['channel'] ?? 'link'));
                    $shareUrl = Cui::url($return) . (str_contains($return, '?') ? '&' : '?') . 'share=' . $result['token'];
                    if ($accept) { Cui::json(['ok' => true] + $result + ['url' => $shareUrl]); return; }
                    Cui::flash('interaction_share', $shareUrl);
                    Cui::flash('interaction_notice', '转发链接已生成');
                } else {
                    $desired = array_key_exists('active', $_POST) ? (bool) filter_var($_POST['active'], FILTER_VALIDATE_BOOLEAN) : null;
                    $result = $desired === null
                        ? $service->toggle($type, $id, $uid, (string) ($_POST['action'] ?? ''))
                        : $service->set($type, $id, $uid, (string) ($_POST['action'] ?? ''), $desired);
                    if ($accept) { Cui::json(['ok' => true] + $result); return; }
                    Cui::flash('interaction_notice', $result['active'] ? '已' . ($result['action'] === 'like' ? '点赞' : '收藏') : '已取消');
                }
            } catch (Throwable $e) {
                if ($accept) { Cui::json(['ok' => false, 'error' => UserError::message($e, '操作失败')], 422); return; }
                Cui::flash('interaction_error', UserError::message($e, '操作失败'));
            }
            header('Location: ' . Cui::url($return));
            return;
        }

        if ($path === '/comments/older' && $method === 'GET') {
            if (!Database::configured()) { http_response_code(503); echo '数据库未配置'; return; }
            try {
                $entityType = (string) ($_GET['entity_type'] ?? '');
                $entityId = (string) ($_GET['entity_id'] ?? '');
                $before = max(0, (int) ($_GET['before'] ?? 0));
                $service = new EntityInteractionService(Database::pdo());
                [$entityType, $entityId] = $service->normalize($entityType, $entityId);
                $comments = $service->commentsThread($entityType, $entityId, $before, 20, Auth::check() ? (int) (Auth::id() ?? 0) : 0);
                header('Content-Type: text/html; charset=UTF-8');
                header('X-Comment-Next: ' . (int) $comments['next']);
                header('X-Comment-Total: ' . (int) $comments['total']);
                $uid = Auth::check() ? (int) (Auth::id() ?? 0) : 0;
                require PLATFORM_PATH . '/views/components/comment-items.php';
            } catch (Throwable $e) { http_response_code(404); echo '评论对象不存在'; }
            return;
        }

        // ---- 需求中心保证金渠道回调：HMAC 验签，不走登录/CSRF ----
        if ($path === '/demands/deposit/callback' && $method === 'POST') {
            $raw = (string) file_get_contents('php://input');
            $payload = json_decode($raw, true);
            if (!is_array($payload)) { Cui::json(['ok' => false, 'error' => 'callback_payload_invalid'], 400); return; }
            $signature = (string) ($_SERVER['HTTP_X_DEMAND_SIGNATURE'] ?? $_SERVER['HTTP_X_PAYMENT_SIGNATURE'] ?? '');
            try {
                $result = DemandDepositCallbackService::fromEnvironment(Database::pdo())->handle($payload, $signature);
                Cui::json(['ok' => true, 'data' => $result]);
            } catch (InvalidArgumentException $e) {
                Cui::json(['ok' => false, 'error' => UserError::message($e, '回调参数非法')], 422);
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::json(['ok' => false, 'error' => UserError::message($e, '回调处理失败')], 400);
            }
            return;
        }

        // ---- 需求导入标准 XLSX 模板 ----
        if ($path === '/demands/import/template' && $method === 'GET') {
            if (!Auth::check()) { http_response_code(403); echo 'Forbidden'; return; }
            try {
                if ((string) ($_GET['format'] ?? '') === 'csv') {
                    $headers = ['需求标题', '物料类别', '技术规格', '品质要求', '报价截止日', '打包价格', '币种', '料号', '物料名称', '品牌', '封装', '参数', '数量', '单位', '目标单价', '到货日期', '备注'];
                    $example = ['示例需求', 'connector', '工业级，-40~85℃', '符合 RoHS', '2026-12-31', '', 'CNY', 'PART-001', '4Pin 连接器', 'TE', '0603', '10K/1%', '1000', 'pcs', '1.85', '2026-12-20', '可替代型号请备注'];
                    header('Content-Type: text/csv; charset=UTF-8');
                    header('Content-Disposition: attachment; filename="demand-import-template.csv"');
                    echo "\xEF\xBB\xBF";
                    $out = fopen('php://output', 'w');
                    if ($out !== false) { fputcsv($out, $headers, ',', '"', ''); fputcsv($out, $example, ',', '"', ''); fclose($out); }
                    return;
                }
                $data = XlsxTemplateBuilder::xlsx();
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment; filename="demand-import-template.xlsx"');
                header('Content-Length: ' . strlen($data));
                echo $data;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(500);
                echo 'template failed';
            }
            return;
        }

        // ---- 需求驾驶舱 CSV 导出（admin） ----
        if ($path === '/demands/import/chunk/status' && $method === 'GET') {
            if (!Auth::check()) { Cui::json(['ok' => false, 'error' => '请先登录'], 401); return; }
            try {
                $status = (new DemandChunkUploadService(Database::pdo(), new DemandCenterService(new PdoDemandCenterRepository(Database::pdo())), PLATFORM_PATH . '/storage/import-uploads'))->status((string) ($_GET['upload_id'] ?? ''));
                Cui::json(['ok' => true] + $status);
            } catch (Throwable $e) { Cui::json(['ok' => false, 'error' => UserError::message($e, '读取失败')], 422); }
            return;
        }

        if ($path === '/demands/import/chunk' && $method === 'POST') {
            if (!Auth::check()) { Cui::json(['ok' => false, 'error' => '请先登录'], 401); return; }
            $token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
            if (!hash_equals(Cui::csrf(), $token)) { Cui::json(['ok' => false, 'error' => 'CSRF 校验失败'], 419); return; }
            $uploadId = (string) ($_GET['upload_id'] ?? '');
            $index = (int) ($_GET['index'] ?? 0);
            $total = (int) ($_GET['total'] ?? 0);
            $filename = mb_substr(basename((string) ($_GET['filename'] ?? '')), 0, 160);
            $draft = (string) ($_GET['draft'] ?? '') === '1';
            $data = (string) file_get_contents('php://input');
            $now = time();
            $bucket = $_SESSION['demand_chunk_rate'] ?? ['window' => $now, 'count' => 0];
            if (!is_array($bucket) || ($now - (int) ($bucket['window'] ?? 0)) >= 60) { $bucket = ['window' => $now, 'count' => 0]; }
            $bucket['count'] = (int) ($bucket['count'] ?? 0) + 1;
            $_SESSION['demand_chunk_rate'] = $bucket;
            if ($bucket['count'] > 120) { Cui::json(['ok' => false, 'error' => '分片上传过于频繁，请稍后重试'], 429); return; }
            try {
                $service = new DemandChunkUploadService(Database::pdo(), new DemandCenterService(new PdoDemandCenterRepository(Database::pdo())), PLATFORM_PATH . '/storage/import-uploads');
                $state = $service->append($uploadId, $index, $total, $data);
                if (!$state['complete']) { Cui::json(['ok' => true, 'received' => $state['received'], 'total' => $state['total'], 'complete' => false]); return; }
                $ids = $service->complete($uploadId, $filename, Auth::user(), $draft);
                AppLog::info('demand.chunk.complete', ['filename' => $filename, 'jobs' => count($ids), 'owner_id' => (int) (Auth::id() ?? 0)]);
                Cui::json(['ok' => true, 'complete' => true, 'job_ids' => $ids, 'redirect' => '/demands?tab=mine&job_id=' . (int) ($ids[0] ?? 0) . '#import-job']);
            } catch (InvalidArgumentException $e) { Cui::json(['ok' => false, 'error' => UserError::message($e, '上传失败')], 422); }
            catch (Throwable $e) { Cui::json(['ok' => false, 'error' => UserError::message($e, '上传失败')], 500); }
            return;
        }

        if ($path === '/admin/search-insights/export' && $method === 'GET') {
            if (!Auth::can('admin.view')) { http_response_code(403); echo 'Forbidden'; return; }
            if (!Database::configured()) { http_response_code(503); echo 'DB not configured'; return; }
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="search-zero-results.csv"');
            echo (new UniversalSearchEventLogger(Database::pdo()))->exportZeroCsv(30);
            return;
        }

        if ($path === '/demands/dashboard/export' && $method === 'GET') {
            if (!Auth::can('admin.view')) { http_response_code(403); echo 'Forbidden'; return; }
            try {
                $rows = (new DemandDashboardService(Database::pdo()))->exportRows($_GET);
                if (!self::exportGuardOrFail(['rfq_no', 'title', 'buyer_name', 'category_key', 'review_status', 'status', 'estimated_total', 'package_price', 'deadline', 'created_at'], count($rows), 'demand_dashboard')) { return; }
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="demand-dashboard-' . date('Ymd-His') . '.csv"');
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['需求编号', '标题', '发布方', '品类', '审核状态', '需求状态', '需求预算', '打包价', '截止日', '创建时间'], ',', '"', '\\');
                foreach ($rows as $row) {
                    fputcsv($out, CsvSafe::row([$row['rfq_no'] ?? '', $row['title'] ?? '', $row['buyer_name'] ?? '', $row['category_key'] ?? '', $row['review_status'] ?? '', $row['status'] ?? '', $row['estimated_total'] ?? 0, $row['package_price'] ?? 0, $row['deadline'] ?? '', $row['created_at'] ?? '']), ',', '"', '\\');
                }
                fclose($out);
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(500);
                echo 'export failed';
            }
            return;
        }

        // ---- 支付渠道异步通知：公开回调，必须验签，不能依赖登录态 ----
        if (preg_match('#^/demands/pay/notify/([a-z]+)$#', $path, $m) === 1 && $method === 'POST') {
            if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 1048576) {
                http_response_code(413);
                header('Content-Type: text/plain; charset=utf-8');
                echo 'payload too large';
                return;
            }
            $headers = [];
            foreach ($_SERVER as $key => $value) {
                if (str_starts_with((string) $key, 'HTTP_')) { $headers[strtolower(str_replace('_', '-', substr((string) $key, 5)))] = (string) $value; }
            }
            $raw = (string) file_get_contents('php://input');
            $payload = $_POST;
            if ($payload === [] && $raw !== '') { $decoded = json_decode($raw, true); if (is_array($decoded)) { $payload = $decoded; } }
            try {
                (new MockPaymentGatewayService(Database::pdo()))->handleNotify(strtolower($m[1]), $headers, $payload, $raw);
                header('Content-Type: text/plain; charset=utf-8');
                echo ($m[1] === 'wechat' ? '{"code":"SUCCESS","message":"成功"}' : 'success');
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(400);
                header('Content-Type: text/plain; charset=utf-8');
                echo 'fail';
            }
            return;
        }

        // ---- 店铺只读概况 API 在 API 分发前处理，见上方 ----

        // ---- 店铺售后 CSV（只读，当前店铺） ----
        if ($path === '/seller/store/after-sales.csv' && $method === 'GET') {
            if (!Auth::can('listing.view')) { http_response_code(403); return; }
            $storeId = MerchantContext::storeId();
            if ($storeId === null || !Database::configured()) { http_response_code(403); return; }
            try {
                $service = new StoreManagementService(Database::pdo());
                if ($service->find($storeId) === null) { http_response_code(404); return; }
                $status = trim((string) ($_GET['status'] ?? ''));
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="store-after-sales-' . $storeId . '-' . date('Ymd') . '.csv"');
                header('Cache-Control: no-store');
                echo "\xEF\xBB\xBF";
                $out = fopen('php://output', 'w');
                $write = static function (array $row) use ($out): void { fputcsv($out, $row, ',', '"', ''); };
                $write(['售后单', '订单号', '类型', '状态', '优先级', '申请金额', '已退金额', '申请原因', '创建时间']);
                foreach ($service->afterSales($storeId, $status, 100) as $case) {
                    $write([
                        (string) ($case['case_no'] ?? ''),
                        (string) ($case['order_no'] ?? ''),
                        (string) ($case['type'] ?? ''),
                        (string) ($case['status'] ?? ''),
                        (string) ($case['priority'] ?? ''),
                        number_format((float) ($case['amount'] ?? 0), 2, '.', ''),
                        number_format((float) ($case['refund_amount'] ?? 0), 2, '.', ''),
                        RichText::plainText((string) ($case['reason'] ?? '')),
                        (string) ($case['created_at'] ?? ''),
                    ]);
                }
                fclose($out);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(500);
                echo '售后导出失败';
                return;
            }
        }

        // ---- 店铺评价 CSV（只读，当前店铺） ----
        if ($path === '/seller/store/reviews.csv' && $method === 'GET') {
            if (!Auth::can('listing.view')) { http_response_code(403); return; }
            $storeId = MerchantContext::storeId();
            if ($storeId === null || !Database::configured()) { http_response_code(403); return; }
            try {
                $service = new StoreManagementService(Database::pdo());
                if ($service->find($storeId) === null) { http_response_code(404); return; }
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="store-reviews-' . $storeId . '-' . date('Ymd') . '.csv"');
                header('Cache-Control: no-store');
                echo "\xEF\xBB\xBF";
                $out = fopen('php://output', 'w');
                $write = static function (array $row) use ($out): void { fputcsv($out, $row, ',', '"', ''); };
                $write(['评分', '买家', 'MPN', '物料', '评价内容', '时间']);
                foreach ($service->reviews($storeId, 200) as $review) {
                    $write([
                        (int) ($review['rating'] ?? 0),
                        (string) ($review['author_name'] ?? ''),
                        (string) ($review['part_number'] ?? ''),
                        (string) ($review['material_name'] ?? ''),
                        (string) ($review['content'] ?? ''),
                        (string) ($review['created_at'] ?? ''),
                    ]);
                }
                fclose($out);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(500);
                echo '评价导出失败';
                return;
            }
        }

        // ---- 店铺订单 CSV（只读，当前店铺） ----
        if ($path === '/seller/store/orders.csv' && $method === 'GET') {
            if (!Auth::can('listing.view')) { http_response_code(403); return; }
            $storeId = MerchantContext::storeId();
            if ($storeId === null || !Database::configured()) { http_response_code(403); return; }
            try {
                $service = new StoreManagementService(Database::pdo());
                $store = $service->find($storeId);
                if ($store === null) { http_response_code(404); return; }
                $status = trim((string) ($_GET['status'] ?? ''));
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="store-orders-' . $storeId . '-' . date('Ymd') . '.csv"');
                header('Cache-Control: no-store');
                echo "\xEF\xBB\xBF";
                $out = fopen('php://output', 'w');
                $write = static function (array $row) use ($out): void { fputcsv($out, $row, ',', '"', ''); };
                $write(['订单号', '状态', '订单金额', '已付金额', '币种', '创建时间', '完成时间']);
                foreach ($service->orders($storeId, $status, 100) as $order) {
                    $write([
                        (string) ($order['order_no'] ?? ''),
                        (string) ($order['status'] ?? ''),
                        number_format((float) ($order['total'] ?? 0), 2, '.', ''),
                        number_format((float) ($order['paid_amount'] ?? 0), 2, '.', ''),
                        (string) ($order['currency'] ?? 'CNY'),
                        (string) ($order['created_at'] ?? ''),
                        (string) ($order['completed_at'] ?? ''),
                    ]);
                }
                fclose($out);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(500);
                echo '订单导出失败';
                return;
            }
        }

        // ---- 店铺库存 CSV（只读，当前店铺） ----
        if ($path === '/seller/store/inventory.csv' && $method === 'GET') {
            if (!Auth::can('listing.view')) { http_response_code(403); return; }
            $storeId = MerchantContext::storeId();
            if ($storeId === null || !Database::configured()) { http_response_code(403); return; }
            try {
                $service = new StoreManagementService(Database::pdo());
                $store = $service->find($storeId);
                if ($store === null) { http_response_code(404); return; }
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="store-inventory-' . $storeId . '-' . date('Ymd') . '.csv"');
                header('Cache-Control: no-store');
                echo "\xEF\xBB\xBF";
                $out = fopen('php://output', 'w');
                $write = static function (array $row) use ($out): void { fputcsv($out, $row, ',', '"', ''); };
                $write(['MPN', '物料', '价格', '库存', '状态', '库存健康']);
                foreach ($service->inventory($storeId, 200) as $item) {
                    $qty = (int) ($item['quantity'] ?? 0);
                    $write([
                        (string) ($item['part_number'] ?? ''),
                        (string) ($item['title'] ?? ''),
                        number_format((float) ($item['price'] ?? 0), 2, '.', ''),
                        $qty,
                        (string) ($item['status'] ?? ''),
                        $qty <= 0 ? '售罄' : ($qty < 10 ? '低库存' : '正常'),
                    ]);
                }
                fclose($out);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(500);
                echo '库存导出失败';
                return;
            }
        }

        // ---- 消息富文本内联资源 ----
        if ($path === '/messages/media/upload' && $method === 'POST') {
            if (!Auth::check() || !Database::configured()) { Cui::json(['ok' => false, 'error' => 'forbidden'], 403); return; }
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { Cui::json(['ok' => false, 'error' => 'csrf_failed'], 403); return; }
            $conversationId = (int) ($_POST['owner_id'] ?? 0);
            $ownerType = (string) ($_POST['owner_type'] ?? '');
            if ($ownerType !== 'conversation' || $conversationId < 1 || !isset($_FILES['file']) || !is_array($_FILES['file'])) {
                Cui::json(['ok' => false, 'error' => 'invalid_request'], 422);
                return;
            }
            try {
                $uid = (int) (Auth::id() ?? 0);
                $repo = new PdoMessagingRepository(Database::pdo());
                if (!$repo->isActiveMember($conversationId, $uid)) { Cui::json(['ok' => false, 'error' => 'not_found'], 404); return; }
                $stored = (new IssueMediaStorage(PLATFORM_PATH . '/storage/rich-resource'))->store($_FILES['file']);
                $rid = (new PdoRichResourceRepository(Database::pdo()))->add('conversation', (string) $conversationId, $uid, $stored);
                Cui::json(['ok' => true, 'data' => [
                    'id' => $rid,
                    'url' => Cui::url('/resources/' . $rid),
                    'media_type' => (string) $stored['media_type'],
                    'title' => (string) $stored['title'],
                ]]);
            } catch (Throwable $e) {
                Cui::json(['ok' => false, 'error' => UserError::message($e, '上传失败')], 422);
            }
            return;
        }

        // ---- 任务 Trace 富文本内联资源（原有 media[] 附件之外的快捷上传） ----
        if ($path === '/task-center/media/upload' && $method === 'POST') {
            if (!Auth::check() || !Auth::can('issue.view') || !Database::configured()) {
                Cui::json(['ok' => false, 'error' => 'forbidden'], 403);
                return;
            }
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                Cui::json(['ok' => false, 'error' => 'csrf_failed'], 403);
                return;
            }
            $taskKey = trim((string) ($_POST['task_key'] ?? ''));
            if ($taskKey === '' || !isset($_FILES['file']) || !is_array($_FILES['file'])) {
                Cui::json(['ok' => false, 'error' => 'invalid_request'], 422);
                return;
            }
            try {
                $service = new TaskCenterService(Database::pdo(), Auth::user());
                if ($service->find($taskKey) === null) { Cui::json(['ok' => false, 'error' => 'not_found'], 404); return; }
                $uid = (int) (Auth::id() ?? 0);
                $stored = (new IssueMediaStorage(PLATFORM_PATH . '/storage/rich-resource'))->store($_FILES['file']);
                $rid = (new PdoRichResourceRepository(Database::pdo()))->add('task', $taskKey, $uid, $stored);
                Cui::json(['ok' => true, 'data' => [
                    'id' => $rid,
                    'url' => Cui::url('/resources/' . $rid),
                    'media_type' => (string) $stored['media_type'],
                    'title' => (string) $stored['title'],
                ]]);
            } catch (Throwable $e) {
                Cui::json(['ok' => false, 'error' => UserError::message($e, '上传失败')], 422);
            }
            return;
        }

        // ---- 富文本字段资源上传（问题跟踪内联图片/视频/声音/文件） ----
        if ($path === '/issues/media/upload' && $method === 'POST') {
            if (!Auth::check() || !Auth::can('issue.view') || !Database::configured()) {
                Cui::json(['ok' => false, 'error' => 'forbidden'], 403);
                return;
            }
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                Cui::json(['ok' => false, 'error' => 'csrf_failed'], 403);
                return;
            }
            $issueId = (int) ($_POST['issue_id'] ?? 0);
            $fieldKey = trim((string) ($_POST['field_key'] ?? ''));
            $uid = (int) (Auth::id() ?? 0);
            $allowedFields = ['what_issue', 'why_reason', 'who_impact', 'how_repro', 'how_action', 'how_verify', 'root_cause', 'corrective_action', 'preventive_action', 'verify_note', 'closure_note', 'note_body', 'who_reporter', 'who_owner', 'where_scene', 'where_object_type', 'where_object_id', 'how_much_scope', 'trace_why_do', 'trace_how_do', 'trace_remark'];
            if ($issueId < 1 || !in_array($fieldKey, $allowedFields, true) || !isset($_FILES['file']) || !is_array($_FILES['file'])) {
                Cui::json(['ok' => false, 'error' => 'invalid_request'], 422);
                return;
            }
            try {
                $pdo = Database::pdo();
                $issueRepo = new PdoIssueRepository($pdo);
                $issue = $issueRepo->find($issueId);
                if ($issue === null || !$issueRepo->canView($issue, $uid, Auth::role())) {
                    Cui::json(['ok' => false, 'error' => 'not_found'], 404);
                    return;
                }
                $canEdit = Auth::role() === 'admin' || (int) ($issue['reporter_user_id'] ?? 0) === $uid || (int) ($issue['assignee_user_id'] ?? 0) === $uid || Auth::can('issue.create');
                if (!$canEdit || (string) ($issue['state'] ?? '') === 'closed') {
                    Cui::json(['ok' => false, 'error' => 'forbidden'], 403);
                    return;
                }
                $stored = (new IssueMediaStorage())->store($_FILES['file']);
                $mediaId = (new PdoIssueMediaRepository($pdo))->add($issueId, $uid, $stored, 'public', 0, 'field', $fieldKey);
                Cui::json(['ok' => true, 'data' => [
                    'id' => $mediaId,
                    'url' => Cui::url('/issues/media/' . $mediaId),
                    'media_type' => (string) $stored['media_type'],
                    'title' => (string) $stored['title'],
                ]]);
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::json(['ok' => false, 'error' => UserError::message($e, '上传失败')], 422);
            }
            return;
        }

        // ---- 旧版任务/消息公开上传的鉴权兼容垫片（存量 URL 不迁移也可受控） ----
        if (preg_match('#^/uploads/(tasks|messages)/([A-Za-z0-9/._-]+)$#', $path, $legacy) === 1 && in_array($method, ['GET', 'HEAD'], true)) {
            if (!Auth::check() || !Database::configured()) { http_response_code(404); return; }
            $bucket = (string) $legacy[1];
            $rel = (string) $legacy[2];
            $uid = (int) (Auth::id() ?? 0);
            try {
                $pdo = Database::pdo();
                if ($bucket === 'tasks') {
                    if (!Auth::can('issue.view')) { http_response_code(404); return; }
                    $stmt = $pdo->prepare('SELECT t.task_key FROM sc_task_center_trace_media m JOIN sc_task_center_trace t ON t.id=m.trace_id WHERE m.url=? LIMIT 1');
                    $stmt->execute(['/uploads/tasks/' . $rel]);
                    $taskKey = (string) ($stmt->fetchColumn() ?: '');
                    if ($taskKey === '') { http_response_code(404); return; }
                    $service = new TaskCenterService($pdo, Auth::user());
                    if ($service->find($taskKey) === null) { http_response_code(404); return; }
                } else {
                    $stmt = $pdo->prepare("SELECT conversation_id FROM sc_message WHERE body LIKE ? LIMIT 1");
                    $stmt->execute(['%' . '/uploads/messages/' . $rel . '%']);
                    $conversationId = (int) ($stmt->fetchColumn() ?: 0);
                    if ($conversationId < 1 || !(new PdoMessagingRepository($pdo))->isActiveMember($conversationId, $uid)) { http_response_code(404); return; }
                }
                $baseDir = realpath(PUBLIC_PATH . '/uploads/' . $bucket);
                $filePath = realpath(PUBLIC_PATH . '/uploads/' . $bucket . '/' . $rel);
                if ($baseDir === false || $filePath === false || !str_starts_with($filePath, $baseDir . DIRECTORY_SEPARATOR) || !is_file($filePath)) {
                    http_response_code(404);
                    return;
                }
                $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($filePath);
                $inline = str_starts_with($mime, 'image/') || str_starts_with($mime, 'video/') || str_starts_with($mime, 'audio/');
                $size = filesize($filePath) ?: 0;
                header('Content-Type: ' . $mime);
                header('Content-Length: ' . $size);
                header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . basename($filePath) . '"');
                header('Cache-Control: private, max-age=300');
                header('X-Content-Type-Options: nosniff');
                if ($method === 'HEAD') { return; }
                readfile($filePath);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(404);
                return;
            }
        }

        // ---- 通用水印资源鉴权下发（任务 / 会话富文本内联媒体） ----
        if (preg_match('#^/resources/(\d+)$#', $path, $rm) === 1 && in_array($method, ['GET', 'HEAD'], true)) {
            if (!Auth::check() || !Database::configured()) { http_response_code(404); return; }
            try {
                $pdo = Database::pdo();
                $resource = (new PdoRichResourceRepository($pdo))->find((int) $rm[1]);
                if ($resource === null) { http_response_code(404); return; }
                $uid = (int) (Auth::id() ?? 0);
                $ownerType = (string) ($resource['owner_type'] ?? '');
                $ownerId = (string) ($resource['owner_id'] ?? '');
                if ($ownerType === 'task') {
                    if (!Auth::can('issue.view')) { http_response_code(404); return; }
                    $service = new TaskCenterService($pdo, Auth::user());
                    if ($service->find($ownerId) === null) { http_response_code(404); return; }
                } elseif ($ownerType === 'conversation') {
                    $conversationId = (int) $ownerId;
                    if ($conversationId < 1 || !(new PdoMessagingRepository($pdo))->isActiveMember($conversationId, $uid)) { http_response_code(404); return; }
                } else {
                    http_response_code(404);
                    return;
                }
                $storageKey = (string) ($resource['storage_key'] ?? '');
                $filePath = (new IssueMediaStorage(PLATFORM_PATH . '/storage/rich-resource'))->pathFor($storageKey);
                if ($filePath === null) { http_response_code(404); return; }
                $type = (string) ($resource['media_type'] ?? 'file');
                $mime = (string) ($resource['mime'] ?? '');
                $inlineTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'video/mp4', 'video/webm', 'audio/mpeg', 'audio/mp4', 'audio/wav', 'audio/x-wav', 'audio/ogg', 'audio/aac', 'audio/webm'];
                $mime = in_array($mime, $inlineTypes, true) ? $mime : 'application/octet-stream';
                $size = filesize($filePath) ?: 0;
                $start = 0;
                $end = $size > 0 ? $size - 1 : 0;
                $partial = false;
                $range = (string) ($_SERVER['HTTP_RANGE'] ?? '');
                if ($size > 0 && preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $rm2) === 1) {
                    if ($rm2[1] === '' && $rm2[2] !== '') {
                        $suffix = (int) $rm2[2];
                        if ($suffix > 0) {
                            $start = max(0, $size - $suffix);
                            $end = $size - 1;
                            $partial = true;
                        }
                    } else {
                        if ($rm2[1] !== '') { $start = max(0, (int) $rm2[1]); }
                        if ($rm2[2] !== '') { $end = min($end, (int) $rm2[2]); }
                        if ($start <= $end) { $partial = true; }
                    }
                }
                if ($size > 0 && $start >= $size) {
                    http_response_code(416);
                    header('Content-Range: bytes */' . $size);
                    return;
                }
                $length = $end - $start + 1;
                $name = preg_replace('/[\r\n"]/', '', (string) ($resource['title'] ?? 'resource')) ?: 'resource';
                $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?: 'resource';
                header('Content-Type: ' . $mime);
                header('Content-Length: ' . $length);
                header('Accept-Ranges: bytes');
                header('Content-Disposition: ' . (in_array($type, ['image', 'video', 'audio'], true) ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
                header('Cache-Control: private, max-age=300');
                header('X-Content-Type-Options: nosniff');
                if ($partial) {
                    http_response_code(206);
                    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
                }
                if ($method === 'HEAD') { return; }
                $fp = fopen($filePath, 'rb');
                if ($fp === false) { http_response_code(500); return; }
                fseek($fp, $start);
                $remaining = $length;
                while ($remaining > 0 && !feof($fp)) {
                    $chunk = fread($fp, min(1048576, $remaining));
                    if ($chunk === false) { break; }
                    echo $chunk;
                    $remaining -= strlen($chunk);
                }
                fclose($fp);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(404);
                return;
            }
        }

        // ---- 问题多媒体描述：鉴权下发（storage 非 public；支持 Range） ----
        if (preg_match('#^/issues/media/(\d+)$#', $path, $m) === 1 && $method === 'GET') {
            if (!Auth::check() || !Auth::can('issue.view') || !Database::configured()) { http_response_code(404); return; }
            try {
                $pdo = Database::pdo();
                $mediaRepo = new PdoIssueMediaRepository($pdo);
                $media = $mediaRepo->find((int) $m[1]);
                if ($media === null) { http_response_code(404); return; }
                $issueRepo = new PdoIssueRepository($pdo);
                $issue = $issueRepo->find((int) $media['issue_id']);
                $uid = (int) (Auth::id() ?? 0);
                if ($issue === null || !$issueRepo->canView($issue, $uid, Auth::role())) { http_response_code(404); return; }
                if ((string) ($media['visibility'] ?? 'public') === 'internal'
                    && Auth::role() !== 'admin'
                    && (int) ($issue['reporter_user_id'] ?? 0) !== $uid
                    && (int) ($issue['assignee_user_id'] ?? 0) !== $uid) {
                    http_response_code(404);
                    return;
                }
                if ((string) ($media['external_url'] ?? '') !== '') {
                    header('Location: ' . (string) $media['external_url'], true, 302);
                    return;
                }
                $storageKey = (string) ($media['storage_key'] ?? '');
                $filePath = (new IssueMediaStorage())->pathFor($storageKey);
                if ($filePath === null) { http_response_code(404); return; }
                $type = (string) ($media['media_type'] ?? 'file');
                $mime = (string) ($media['mime'] ?? '');
                $inlineTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'video/mp4', 'video/webm', 'audio/mpeg', 'audio/mp4', 'audio/wav', 'audio/x-wav', 'audio/ogg', 'audio/aac', 'audio/webm'];
                $mime = in_array($mime, $inlineTypes, true) ? $mime : 'application/octet-stream';
                $size = filesize($filePath) ?: 0;
                $start = 0;
                $end = $size > 0 ? $size - 1 : 0;
                $partial = false;
                $range = (string) ($_SERVER['HTTP_RANGE'] ?? '');
                if ($size > 0 && preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $rm) === 1) {
                    if ($rm[1] !== '') { $start = max(0, (int) $rm[1]); }
                    if ($rm[2] !== '') { $end = min($end, (int) $rm[2]); }
                    if ($start <= $end) { $partial = true; }
                }
                $length = $end - $start + 1;
                $name = preg_replace('/[\r\n"]/', '', (string) ($media['title'] ?? 'media')) ?: 'media';
                $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?: 'media';
                header('Content-Type: ' . $mime);
                header('Content-Length: ' . $length);
                header('Accept-Ranges: bytes');
                header('Content-Disposition: ' . (in_array($type, ['image', 'video', 'audio'], true) ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
                header('Cache-Control: private, max-age=300');
                header('X-Content-Type-Options: nosniff');
                if ($partial) {
                    http_response_code(206);
                    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
                }
                if ($method === 'HEAD') { return; }
                $fp = fopen($filePath, 'rb');
                if ($fp === false) { http_response_code(500); return; }
                fseek($fp, $start);
                $remaining = $length;
                while ($remaining > 0 && !feof($fp)) {
                    $chunk = fread($fp, min(1048576, $remaining));
                    if ($chunk === false) { break; }
                    echo $chunk;
                    $remaining -= strlen($chunk);
                }
                fclose($fp);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(404);
                return;
            }
        }

        // ---- 问题 Trace CSV（只读，按可见问题范围） ----
        if (preg_match('#^/issues/(\d+)/trace\.csv$#', $path, $m) === 1 && $method === 'GET') {
            if (!Auth::can('issue.view')) { http_response_code(403); return; }
            if (!Database::configured()) { http_response_code(503); return; }
            try {
                $pdo = Database::pdo();
                $repo = new PdoIssueRepository($pdo);
                $issue = $repo->find((int) $m[1]);
                if ($issue === null || !$repo->canView($issue, (int) (Auth::id() ?? 0), Auth::role())) {
                    http_response_code(404);
                    return;
                }
                $traces = $repo->traces((int) $m[1], true, 'asc');
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="issue-trace-' . (int) $m[1] . '-' . date('Ymd') . '.csv"');
                header('Cache-Control: no-store');
                echo "\xEF\xBB\xBF";
                $out = fopen('php://output', 'w');
                $write = static function (array $row) use ($out): void { fputcsv($out, $row, ',', '"', ''); };
                $write(['时间', '状态', '类型', '追踪项', '为什么', '怎么做', '负责人', '目标时间', '阶段', '级别', '关键项', '备注', '作废时间']);
                foreach ($traces as $trace) {
                    $write([
                        (string) ($trace['timeline_at'] ?? ''),
                        (string) ($trace['status'] ?? ''),
                        (string) ($trace['item_type'] ?? ''),
                        (string) ($trace['what_item'] ?? ''),
                        RichText::plainText((string) ($trace['why_do'] ?? '')),
                        RichText::plainText((string) ($trace['how_do'] ?? '')),
                        (string) ($trace['who_leading'] ?? ''),
                        (string) ($trace['when_target'] ?? ''),
                        (string) ($trace['stage'] ?? ''),
                        (string) ($trace['trace_level'] ?? ''),
                        !empty($trace['is_key']) ? '1' : '0',
                        RichText::plainText((string) ($trace['remark'] ?? '')),
                        (string) ($trace['voided_at'] ?? ''),
                    ]);
                }
                fclose($out);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(500);
                echo 'Trace 导出失败';
                return;
            }
        }

        // ---- 任务 Trace CSV（只读，按任务可见范围） ----
        if ($path === '/task-center/task.csv' && $method === 'GET') {
            if (!Auth::can('issue.view')) { http_response_code(403); return; }
            if (!Database::configured()) { http_response_code(503); return; }
            $taskKey = trim((string) ($_GET['id'] ?? ''));
            if ($taskKey === '') { http_response_code(400); return; }
            try {
                $service = new TaskCenterService(Database::pdo(), Auth::user());
                if ($service->find($taskKey) === null) { http_response_code(404); return; }
                $traces = $service->traces($taskKey);
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="task-trace-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $taskKey) . '-' . date('Ymd') . '.csv"');
                header('Cache-Control: no-store');
                echo "\xEF\xBB\xBF";
                $out = fopen('php://output', 'w');
                $write = static function (array $row) use ($out): void { fputcsv($out, $row, ',', '"', ''); };
                $write(['时间', '类型', '内容', '状态从', '状态到', '进度从', '进度到', '操作人']);
                foreach ($traces as $trace) {
                    $write([
                        (string) ($trace['created_at'] ?? ''),
                        (string) ($trace['entry_type'] ?? ''),
                        RichText::plainText((string) ($trace['body'] ?? '')),
                        (string) ($trace['status_from'] ?? ''),
                        (string) ($trace['status_to'] ?? ''),
                        (string) ($trace['progress_from'] ?? ''),
                        (string) ($trace['progress_to'] ?? ''),
                        (string) ($trace['actor_name'] ?? ''),
                    ]);
                }
                fclose($out);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(500);
                echo 'Trace 导出失败';
                return;
            }
        }

        // ---- 店铺经营报表 CSV（只读，按当前店铺上下文） ----
        if ($path === '/seller/store/report.csv' && $method === 'GET') {
            if (!Auth::can('listing.view')) { http_response_code(403); return; }
            $storeId = MerchantContext::storeId();
            if ($storeId === null || !Database::configured()) { http_response_code(403); return; }
            try {
                $service = new StoreManagementService(Database::pdo());
                $store = $service->find($storeId);
                if ($store === null) { http_response_code(404); return; }
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="store-report-' . $storeId . '-' . date('Ymd') . '.csv"');
                header('Cache-Control: no-store');
                echo "\xEF\xBB\xBF";
                $out = fopen('php://output', 'w');
                $write = static function (array $row) use ($out): void { fputcsv($out, $row, ',', '"', ''); };
                $write(['店铺经营报表', (string) $store['name'], '店铺ID', $storeId, '生成时间', date('Y-m-d H:i:s')]);
                $write([]);
                $write(['指标', '数值']);
                $dash = $service->dashboard($storeId);
                $orders = $service->orderSummary($storeId);
                $after = $service->afterSalesSummary($storeId);
                $fulfill = $service->fulfillmentSummary($storeId);
                $write(['在售物料', $dash['listed']]);
                $write(['待审核物料', $dash['pending']]);
                $write(['订单总数', $orders['total']]);
                $write(['订单金额', number_format((float) $orders['gmv'], 2, '.', '')]);
                $write(['已付金额', number_format((float) $orders['paid'], 2, '.', '')]);
                $write(['售后工单', $after['total']]);
                $write(['售后处理中', $after['open']]);
                $write(['物流单', $fulfill['shipments']]);
                $write(['在途物流', $fulfill['in_transit']]);
                $write([]);
                $write(['日期', '订单数', '订单金额']);
                foreach ($service->orderTrend($storeId, 14) as $day) {
                    $write([$day['date'], $day['count'], number_format((float) $day['amount'], 2, '.', '')]);
                }
                fclose($out);
                return;
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(500);
                echo '报表生成失败';
                return;
            }
        }

        // ---- 需求发布中心：只读 CSV 导出（GET，不走 POST CSRF） ----
        if ($method === 'GET' && in_array($path, ['/demands/lines-export', '/demands/import/errors', '/demands/import/errors/preview'], true)) {
            DemandCenterAction::handle($path, 'GET');
            return;
        }

        // ---- 需求发布中心：发布 / 平台审核 / 供应商承接与报价 / 关闭 ----
        if (str_starts_with($path, '/demands') && $method === 'POST') {
            DemandCenterAction::handle($path, 'POST');
            return;
        }

        // ---- M05 F01/F02/F03 采购需求 / RFQ 报价 / 比价授标 JSON 与表单动作 ----
        if ((str_starts_with($path, '/buyer/requirements') || str_starts_with($path, '/buyer/rfqs'))) {
            if (str_ends_with($path, '.json') && $method === 'GET') {
                self::procurementJson($path);
                return;
            }
            if ($method === 'POST') {
                self::procurementAction($path);
                return;
            }
        }

        // ---- M05 比价与选择 / 合同 页面 JSON 与表单动作 ----
        if (str_starts_with($path, '/buyer/comparisons') || str_starts_with($path, '/buyer/contracts')) {
            if (str_ends_with($path, '.json') && $method === 'GET') {
                self::tradeJson($path);
                return;
            }
            if ($method === 'POST') {
                self::tradeAction($path);
                return;
            }
        }

        // ---- M05 订单 / 支付 页面 JSON 与表单动作 ----
        if (str_starts_with($path, '/buyer/orders') || str_starts_with($path, '/buyer/payments')) {
            if (str_ends_with($path, '.json') && $method === 'GET') {
                self::tradeLifecycleJson($path);
                return;
            }
            if ($method === 'POST') {
                self::tradeLifecycleAction($path);
                return;
            }
        }

        // ---- M05 售后 / 结算分账 页面 JSON 与表单动作 ----
        if (str_starts_with($path, '/buyer/after-sales') || str_starts_with($path, '/finance/settlements')) {
            if (str_ends_with($path, '.json') && $method === 'GET') {
                self::serviceDeskJson($path);
                return;
            }
            if ($method === 'POST') {
                self::serviceDeskAction($path);
                return;
            }
        }

        // ---- M05 信用与账期 / 交易风控 页面 JSON 与表单动作 ----
        if (str_starts_with($path, '/finance/credit') || str_starts_with($path, '/admin/risk-control')) {
            if (str_ends_with($path, '.json') && $method === 'GET') {
                self::financeRiskJson($path);
                return;
            }
            if ($method === 'POST') {
                self::financeRiskAction($path);
                return;
            }
        }

        // ---- M04 F09/F10/F08 搜索埋点 / 降级与兜底 / 搜索缓存 运维面板 JSON 与表单 ----
        if (str_starts_with($path, '/admin/search-') && str_ends_with($path, '.json') && $method === 'GET') {
            if (!Auth::can('admin.view')) {
                Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
                return;
            }
            if ($path === '/admin/search-analytics/events.json' || $path === '/admin/search-analytics/summary.json') {
                if (!Database::configured()) {
                    Cui::json(['ok' => true, 'data' => ['items' => [], 'count' => 0, 'next_cursor' => null, 'has_more' => false, 'source' => 'demo']]);
                    return;
                }
                try {
                    $service = new SearchAnalyticsService(new PdoSearchEventRepository(Database::pdo()));
                    $result = $path === '/admin/search-analytics/summary.json' ? $service->safeSummary($_GET) : $service->safeList($_GET);
                    if (!$result['ok']) {
                        Cui::json(['ok' => false, 'error' => $result['error']], (int) ($result['error']['status'] ?? 500));
                        return;
                    }
                    Cui::json(['ok' => true, 'data' => $result['data']]);
                } catch (Throwable) {
                    Cui::json(['ok' => false, 'error' => ['code' => 'analytics_error', 'message' => '搜索埋点服务异常']], 503);
                }
                return;
            }
            if ($path === '/admin/search-degradation/status.json' || $path === '/admin/search-degradation/history.json' || $path === '/admin/search-degradation/snapshots.json') {
                try {
                    $service = Database::configured()
                        ? new SearchFallbackService(new PdoSearchFallbackRepository(Database::pdo()))
                        : new SearchFallbackService();
                    if ($path === '/admin/search-degradation/status.json') {
                        $result = $service->safeStatus(self::degradationPreviewOverride((string) ($_GET['preview'] ?? '')));
                    } elseif ($path === '/admin/search-degradation/history.json') {
                        $result = $service->safeHistory($_GET);
                    } else {
                        $result = $service->safeSnapshots($_GET);
                    }
                    if (!$result['ok']) {
                        Cui::json(['ok' => false, 'error' => $result['error']], (int) ($result['error']['status'] ?? 500));
                        return;
                    }
                    Cui::json(['ok' => true, 'data' => $result['data']]);
                } catch (Throwable) {
                    Cui::json(['ok' => false, 'error' => ['code' => 'degradation_error', 'message' => '降级服务异常']], 503);
                }
                return;
            }
            if ($path === '/admin/search-cache/stats.json') {
                try {
                    $cache = FileSearchCache::default();
                    Cui::json(['ok' => true, 'data' => [
                        'stats' => $cache->stats(),
                        'entries' => $cache->entries(SearchCachePageData::ENTRY_LIMIT),
                        'generated_at' => date('c'),
                    ]]);
                } catch (Throwable) {
                    Cui::json(['ok' => false, 'error' => ['code' => 'cache_unavailable', 'message' => '缓存目录不可用']], 503);
                }
                return;
            }
            Cui::json(['ok' => false, 'error' => ['code' => 'not_found', 'message' => '接口不存在']], 404);
            return;
        }

        if (($path === '/admin/search-cache/prewarm' || $path === '/admin/search-cache/invalidate') && $method === 'POST') {
            $wantsJson = str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
            if (!Auth::can('admin.view')) {
                if ($wantsJson) {
                    Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
                } else {
                    http_response_code(403);
                }
                return;
            }
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                if ($wantsJson) {
                    Cui::json(['ok' => false, 'error' => ['code' => 'csrf', 'message' => 'CSRF 校验失败']], 403);
                } else {
                    http_response_code(403);
                }
                return;
            }
            try {
                $cache = FileSearchCache::default();
                if ($path === '/admin/search-cache/prewarm') {
                    $q = trim((string) ($_POST['q'] ?? ''));
                    if (mb_strlen($q) > 120) {
                        throw new InvalidArgumentException('查询词最长 120 字符');
                    }
                    $surface = (string) ($_POST['surface'] ?? 'search');
                    $role = (string) ($_POST['role'] ?? 'public');
                    $key = SearchCachePolicy::key(['q' => $q, 'surface' => $surface, 'role' => $role, 'filters' => []]);
                    $engine = new SearchRankingEngine();
                    $docs = [];
                    $byId = [];
                    foreach (CatalogRepositoryFactory::make()->all() as $product) {
                        $docs[] = [
                            'id' => (string) $product['id'],
                            'title' => (string) $product['title'],
                            'body' => (string) ($product['spec'] ?? ''),
                            'tags' => [(string) ($product['badge'] ?? '')],
                            'meta' => [],
                        ];
                        $byId[(string) $product['id']] = $product;
                    }
                    $engine->indexDocs('cache-prewarm', $docs);
                    $ranked = $q === '' ? [] : $engine->search('cache-prewarm', $q, [], 20);
                    $items = [];
                    foreach ($ranked as $row) {
                        $product = $byId[(string) $row['id']] ?? null;
                        if ($product === null) {
                            continue;
                        }
                        $items[] = [
                            'id' => (string) $product['id'],
                            'title' => (string) $product['title'],
                            'url' => '/p/' . (string) $product['id'],
                            'score' => (float) $row['score'],
                        ];
                    }
                    $ttl = SearchCachePolicy::ttlFor(['results' => count($items)]);
                    if (!$ttl['cacheable']) {
                        throw new InvalidArgumentException('该查询按缓存策略不可缓存');
                    }
                    $written = $cache->set($key, [
                        'query' => $q,
                        'surface' => $surface,
                        'role' => $role,
                        'items' => $items,
                        'mode' => 'prewarm',
                        'built_at' => date('c'),
                    ], $ttl['ttl'], ['surface' => $surface, 'role' => $role]);
                    $data = [
                        'key' => $key,
                        'ttl' => $written['ttl'],
                        'expires_at' => date('c', $written['expires_at']),
                        'result_count' => count($items),
                        'negative' => $ttl['negative'],
                        'message' => '已预热 ' . $key . '（' . count($items) . ' 条，TTL ' . $written['ttl'] . 's）',
                    ];
                    if ($wantsJson) {
                        Cui::json(['ok' => true, 'data' => $data]);
                        return;
                    }
                    Cui::flash('cache_notice', (string) $data['message']);
                } else {
                    $prefix = (string) ($_POST['prefix'] ?? '');
                    $result = $cache->invalidate($prefix);
                    $data = $result + ['message' => '已失效 ' . $result['prefix'] . '（影响 ' . $result['affected'] . ' 个条目，墓碑方式）'];
                    if ($wantsJson) {
                        Cui::json(['ok' => true, 'data' => $data]);
                        return;
                    }
                    Cui::flash('cache_notice', (string) $data['message']);
                }
            } catch (Throwable $e) {
                if ($wantsJson) {
                    AppLog::warning(__FILE__, $e);
                    Cui::json(['ok' => false, 'error' => ['code' => 'cache_operation_failed', 'message' => '缓存操作失败']], 422);
                    return;
                }
                AppLog::warning(__FILE__, $e);
                Cui::flash('cache_error', '缓存操作失败');
            }
            header('Location: ' . Cui::url('/admin/search-cache'));
            return;
        }

        // ---- M10 F07 发布流水线：会话鉴权 JSON + 表单动作（CSRF） ----
        if (str_starts_with($path, '/admin/release-pipeline/') && $method === 'GET' && str_ends_with($path, '.json')) {
            if (!Auth::can('admin.view')) {
                Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
                return;
            }
            try {
                $service = new ReleasePipelineService(Database::configured() ? new PdoReleasePipelineRepository(Database::pdo()) : null);
                if ($path === '/admin/release-pipeline/status.json') {
                    $result = $service->safeStatus();
                    if (!$result['ok']) {
                        Cui::json(['ok' => false, 'error' => $result['error']], (int) ($result['error']['status'] ?? 503));
                        return;
                    }
                    $data = (array) $result['data'];
                    $summary = (array) ($data['summary'] ?? []);
                    $byStatus = (array) ($summary['by_status'] ?? []);
                    $blocked = 0;
                    foreach ((array) ($data['gates'] ?? []) as $gate) {
                        if (($gate['status'] ?? '') === 'failed') {
                            $blocked++;
                        }
                    }
                    Cui::json(['ok' => true, 'data' => $data + ['kpis' => [
                        'runs_total' => (string) (int) ($summary['runs_total'] ?? 0),
                        'active_runs' => (string) ((int) ($byStatus['RUNNING'] ?? 0) + (int) ($byStatus['PLANNED'] ?? 0)),
                        'blocked_gates' => (string) $blocked,
                        'canary' => (int) ($data['latest_run']['canary_percent'] ?? 0) . '%',
                    ]]]);
                    return;
                }
                if ($path === '/admin/release-pipeline/runs.json') {
                    $result = $service->safeListRuns($_GET);
                    if (!$result['ok']) {
                        Cui::json(['ok' => false, 'error' => $result['error']], (int) ($result['error']['status'] ?? 503));
                        return;
                    }
                    Cui::json(['ok' => true, 'data' => $result['data']]);
                    return;
                }
                Cui::json(['ok' => false, 'error' => ['code' => 'not_found', 'message' => '接口不存在']], 404);
            } catch (Throwable) {
                Cui::json(['ok' => false, 'error' => ['code' => 'release_unavailable', 'message' => '发布流水线服务异常']], 503);
            }
            return;
        }

        if ($path === '/admin/release-pipeline/actions' && $method === 'POST') {
            $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
            $wantsJson = str_contains($accept, 'application/json');
            if (!Auth::can('admin.view')) {
                if ($wantsJson) {
                    Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
                } else {
                    http_response_code(403);
                }
                return;
            }
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                if ($wantsJson) {
                    Cui::json(['ok' => false, 'error' => ['code' => 'csrf', 'message' => 'CSRF 校验失败']], 403);
                } else {
                    http_response_code(403);
                }
                return;
            }
            $actor = (string) (Auth::user()['name'] ?? 'admin');
            $action = (string) ($_POST['action'] ?? '');
            $runKey = (string) ($_POST['run_key'] ?? '');
            try {
                if (!Database::configured()) {
                    throw new RuntimeException('数据库未配置，无法变更发布批次');
                }
                $service = new ReleasePipelineService(new PdoReleasePipelineRepository(Database::pdo()));
                if ($action === 'advance') {
                    $result = $service->safeAdvanceRun($runKey, ['actor' => $actor]);
                } elseif ($action === 'canary') {
                    $result = $service->safeSetCanary($runKey, (int) ($_POST['percent'] ?? 0), [
                        'error_rate' => (float) ($_POST['error_rate'] ?? 0),
                        'p95_latency_ms' => (float) ($_POST['p95_latency_ms'] ?? 0),
                        'samples' => (int) ($_POST['samples'] ?? 0),
                    ], $actor);
                } elseif ($action === 'rollback') {
                    $result = $service->safeRollbackRun($runKey, (string) ($_POST['reason'] ?? ''), $actor);
                } else {
                    throw new InvalidArgumentException('未知发布操作');
                }
                if ($wantsJson) {
                    if ($result['ok']) {
                        Cui::json(['ok' => true, 'data' => $result['data']]);
                    } else {
                        Cui::json(['ok' => false, 'error' => $result['error']], (int) ($result['error']['status'] ?? 503));
                    }
                    return;
                }
                if ($result['ok']) {
                    Cui::flash('release_notice', '发布操作已完成');
                } else {
                    Cui::flash('release_error', (string) ($result['error']['message'] ?? '发布操作失败'));
                }
            } catch (Throwable $e) {
                if ($wantsJson) {
                    Cui::json(['ok' => false, 'error' => ['code' => 'invalid_request', 'message' => UserError::message($e, '操作失败')]], 422);
                    return;
                }
                Cui::flash('release_error', '发布操作失败：' . UserError::message($e, '请稍后重试'));
            }
            header('Location: ' . Cui::url('/admin/release-pipeline'));
            return;
        }

        // ---- M10 F08 回滚演练：会话鉴权 JSON + 表单动作（CSRF） ----
        if (str_starts_with($path, '/admin/rollback-drill/') && $method === 'GET' && str_ends_with($path, '.json')) {
            if (!Auth::can('admin.view')) {
                Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
                return;
            }
            try {
                $service = new RollbackDrillService(Database::configured() ? new PdoRollbackDrillRepository(Database::pdo()) : null);
                if ($path === '/admin/rollback-drill/status.json') {
                    $result = $service->safeDashboard();
                    if (!$result['ok']) {
                        Cui::json(['ok' => false, 'error' => $result['error']], (int) ($result['error']['status'] ?? 503));
                        return;
                    }
                    $data = (array) $result['data'];
                    $latest = (array) ($data['latest'] ?? []);
                    $checks = (array) ($data['latest_checkpoints'] ?? []);
                    $failed = count(array_filter($checks, static fn (array $c): bool => ($c['ok'] ?? false) !== true));
                    $verdict = $checks === [] ? 'no_checkpoint' : ($failed === 0 ? 'pass' : 'fail');
                    $stepsDone = (int) ($latest['steps_done'] ?? 0);
                    $stepsTotal = (int) ($latest['steps_total'] ?? 0);
                    $data['latest']['status_label'] = $latest !== [] ? (RollbackDrillService::STATUS_LABELS[(string) ($latest['status'] ?? '')] ?? (string) ($latest['status'] ?? '')) : '';
                    $data['verdict'] = $verdict;
                    $data['verdict_label'] = match ($verdict) {
                        'pass' => '通过',
                        'fail' => '未通过',
                        default => '待校验',
                    };
                    $data['kpis'] = [
                        'drills_total' => (string) (int) ($data['summary']['drills_total'] ?? 0),
                        'steps_done' => $stepsDone . '/' . $stepsTotal,
                        'checks_failed' => (string) $failed,
                        'verdict' => $data['verdict_label'],
                    ];
                    Cui::json(['ok' => true, 'data' => $data]);
                    return;
                }
                if ($path === '/admin/rollback-drill/drills.json') {
                    $result = $service->safeListDrills($_GET);
                    if (!$result['ok']) {
                        Cui::json(['ok' => false, 'error' => $result['error']], (int) ($result['error']['status'] ?? 503));
                        return;
                    }
                    Cui::json(['ok' => true, 'data' => $result['data']]);
                    return;
                }
                Cui::json(['ok' => false, 'error' => ['code' => 'not_found', 'message' => '接口不存在']], 404);
            } catch (Throwable) {
                Cui::json(['ok' => false, 'error' => ['code' => 'drill_unavailable', 'message' => '回滚演练服务异常']], 503);
            }
            return;
        }

        if ($path === '/admin/rollback-drill/actions' && $method === 'POST') {
            $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
            $wantsJson = str_contains($accept, 'application/json');
            if (!Auth::can('admin.view')) {
                if ($wantsJson) {
                    Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
                } else {
                    http_response_code(403);
                }
                return;
            }
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                if ($wantsJson) {
                    Cui::json(['ok' => false, 'error' => ['code' => 'csrf', 'message' => 'CSRF 校验失败']], 403);
                } else {
                    http_response_code(403);
                }
                return;
            }
            $actor = (string) (Auth::user()['name'] ?? 'admin');
            $action = (string) ($_POST['action'] ?? '');
            $drillKey = (string) ($_POST['run_key'] ?? $_POST['drill_key'] ?? '');
            try {
                if (!Database::configured()) {
                    throw new RuntimeException('数据库未配置，无法变更回滚演练');
                }
                $service = new RollbackDrillService(new PdoRollbackDrillRepository(Database::pdo()));
                if ($action === 'start') {
                    $result = $service->safeStartDrill($drillKey, $actor);
                } elseif ($action === 'advance') {
                    $result = $service->safeAdvanceStep($drillKey, (int) ($_POST['step_no'] ?? 0), (string) ($_POST['detail'] ?? ''), $actor);
                } elseif ($action === 'checkpoint') {
                    $result = $service->safeRecordCheckpoint($drillKey, [
                        'metric' => (string) ($_POST['metric'] ?? ''),
                        'baseline' => (float) ($_POST['baseline'] ?? 0),
                        'observed' => (float) ($_POST['observed'] ?? 0),
                        'tolerance' => (float) ($_POST['tolerance'] ?? RollbackDrillService::DEFAULT_TOLERANCE),
                        'checkpoint_key' => (string) ($_POST['checkpoint_key'] ?? ''),
                    ], $actor);
                } elseif ($action === 'abort') {
                    $result = $service->safeAbortDrill($drillKey, (string) ($_POST['reason'] ?? ''), $actor);
                } elseif ($action === 'complete') {
                    $result = $service->safeCompleteDrill($drillKey, $actor);
                } else {
                    throw new InvalidArgumentException('未知演练操作');
                }
                if ($wantsJson) {
                    if ($result['ok']) {
                        Cui::json(['ok' => true, 'data' => $result['data']]);
                    } else {
                        Cui::json(['ok' => false, 'error' => $result['error']], (int) ($result['error']['status'] ?? 503));
                    }
                    return;
                }
                if ($result['ok']) {
                    Cui::flash('drill_notice', '演练操作已完成');
                } else {
                    Cui::flash('drill_error', (string) ($result['error']['message'] ?? '演练操作失败'));
                }
            } catch (Throwable $e) {
                if ($wantsJson) {
                    Cui::json(['ok' => false, 'error' => ['code' => 'invalid_request', 'message' => UserError::message($e, '操作失败')]], 422);
                    return;
                }
                Cui::flash('drill_error', '演练操作失败：' . UserError::message($e, '请稍后重试'));
            }
            header('Location: ' . Cui::url('/admin/rollback-drill'));
            return;
        }

        if (preg_match('#^/projects/(\d+)/demand$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                http_response_code(403);
                return;
            }
            if (!Auth::check()) {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode('/projects/' . (int) $m[1])));
                return;
            }
            if (Database::configured()) {
                try {
                    $part = trim((string) ($_POST['material_part'] ?? ''));
                    $name = trim((string) ($_POST['material_name'] ?? ''));
                    $qty = (float) ($_POST['quantity'] ?? 0);
                    if ($part === '' || $qty <= 0) { throw new InvalidArgumentException('物料与数量必填'); }
                    $repo = new PdoSupplyChainRepository(Database::pdo());
                    if ($repo->findProject((int) $m[1]) === null) { throw new RuntimeException('项目不存在'); }
                    $repo->addDemand((int) $m[1], $part, $name, $qty, ($_POST['need_date'] ?? null) ?: null);
                    Cui::flash('project_notice', '需求已创建：' . $part . ' × ' . $qty);
                } catch (Throwable $e) {
                    Cui::flash('project_error', UserError::message($e, '操作失败'));
                }
            }
            header('Location: ' . Cui::url('/projects/' . (int) $m[1]));
            return;
        }

        if ($path === '/materials' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/materials')); return; }
            if (Database::configured()) {
                try {
                    (new MaterialMasterService(new PdoMaterialMasterRepository(Database::pdo())))->upsert(
                        (string) ($_POST['part_no'] ?? ''), (string) ($_POST['name'] ?? ''),
                        (string) ($_POST['category'] ?? ''), (string) ($_POST['brand'] ?? ''),
                        (string) ($_POST['unit'] ?? 'pcs'), (string) ($_POST['specs'] ?? ''),
                        (string) ($_POST['lifecycle'] ?? 'active'), (float) ($_POST['moq'] ?? 1),
                        (float) ($_POST['reference_price'] ?? 0)
                    );
                    Cui::flash('material_notice', '物料已保存');
                } catch (Throwable $e) { Cui::flash('material_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/materials'));
            return;
        }

        if ($path === '/materials/canonical/create' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('listing.create')) { http_response_code(403); return; }
            try {
                if (!Database::configured()) { throw new RuntimeException('数据库未配置'); }
                $id = (new PdoCanonicalMaterialRepository(Database::pdo()))->create([
                    'part_number' => (string) ($_POST['part_number'] ?? ''),
                    'name' => (string) ($_POST['name'] ?? ''),
                    'category_key' => (string) ($_POST['category_key'] ?? ''),
                    'lifecycle_status' => (string) ($_POST['lifecycle_status'] ?? 'active'),
                    'description' => (string) ($_POST['description'] ?? ''),
                    'created_by' => (int) (Auth::id() ?? 0),
                ]);
                $listingId = 0;
                $price = (float) ($_POST['price'] ?? 0);
                $qty = (float) ($_POST['qty'] ?? 0);
                $storeId = (int) ($_POST['store_id'] ?? 0);
                if ($price > 0 && $qty > 0 && $storeId > 0) {
                    try {
                        $listingId = (new PdoCanonicalMaterialRepository(Database::pdo()))->createDraftListing($id, $storeId, $price, $qty, (string) ($_POST['name'] ?? ''), (int) ($_POST['warehouse_id'] ?? 1) ?: 1, (int) (Auth::id() ?? 0));
                    } catch (Throwable $e) { Cui::flash('material_error', '物料已创建，但 draft listing 失败：' . UserError::message($e, '请稍后重试')); }
                }
                AppLog::info('material.canonical.create', ['user_id' => Auth::id(), 'material_id' => $id, 'listing_id' => $listingId]);
                Cui::flash('material_notice', '真实物料已创建：#' . $id . ($listingId > 0 ? '，draft listing #' . $listingId : ''));
            } catch (Throwable $e) { Cui::flash('material_error', '物料创建失败：' . UserError::message($e, '请稍后重试')); }
            header('Location: ' . Cui::url('/materials'));
            return;
        }

        if ($path === '/suppliers' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/suppliers')); return; }
            if (Database::configured()) {
                try {
                    (new SupplierService(new PdoSupplierRepository(Database::pdo())))->supplier(
                        (string) ($_POST['code'] ?? ''), (string) ($_POST['name'] ?? ''),
                        (string) ($_POST['supplier_type'] ?? 'distributor'), (string) ($_POST['owner'] ?? ''),
                        (float) ($_POST['rating'] ?? 0), (int) ($_POST['lead_days'] ?? 0), (int) ($_POST['credit_days'] ?? 0),
                        '', '', (int) ($_POST['org_id'] ?? 0) ?: null, (int) ($_POST['store_id'] ?? 0) ?: null
                    );
                    Cui::flash('supplier_notice', '供应商已保存');
                } catch (Throwable $e) { Cui::flash('supplier_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/suppliers'));
            return;
        }
        if ($path === '/suppliers/qualification' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/suppliers')); return; }
            if (Database::configured()) {
                try {
                    (new SupplierService(new PdoSupplierRepository(Database::pdo())))->qualification(
                        (int) ($_POST['supplier_id'] ?? 0), (string) ($_POST['qualification_type'] ?? ''),
                        (string) ($_POST['certificate_no'] ?? ''), ($_POST['valid_until'] ?? null) ?: null
                    );
                    Cui::flash('supplier_notice', '资质已保存');
                } catch (Throwable $e) { Cui::flash('supplier_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/suppliers'));
            return;
        }

        if ($path === '/customers' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/customers')); return; }
            if (Database::configured()) {
                try {
                    (new BuyerCrmService(new PdoBuyerCrmRepository(Database::pdo())))->customer(
                        (string) ($_POST['code'] ?? ''), (string) ($_POST['name'] ?? ''),
                        (string) ($_POST['customer_type'] ?? 'buyer'), (string) ($_POST['owner'] ?? ''),
                        (string) ($_POST['email'] ?? ''), '', (float) ($_POST['credit_limit'] ?? 0)
                    );
                    Cui::flash('crm_notice', '客户已保存');
                } catch (Throwable $e) { Cui::flash('crm_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/customers'));
            return;
        }
        if ($path === '/customers/opportunity' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/customers')); return; }
            if (Database::configured()) {
                try {
                    (new BuyerCrmService(new PdoBuyerCrmRepository(Database::pdo())))->opportunity(
                        (int) ($_POST['customer_id'] ?? 0), null, (string) ($_POST['title'] ?? ''),
                        (string) ($_POST['stage'] ?? 'lead'), (float) ($_POST['amount'] ?? 0)
                    );
                    Cui::flash('crm_notice', '商机已保存');
                } catch (Throwable $e) { Cui::flash('crm_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/customers'));
            return;
        }

        if ($path === '/sitemap.xml') {
            header('Content-Type: application/xml; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
            echo SitemapBuilder::productSitemap(Database::configured() ? Database::pdo() : null);
            return;
        }

        if ($path === '/enterprises/sitemap.xml') {
            header('Content-Type: application/xml; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
            echo SitemapBuilder::enterpriseSitemap(Database::configured() ? Database::pdo() : null);
            return;
        }

        if ($path === '/sitemap-index.xml') {
            header('Content-Type: application/xml; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
            echo SitemapBuilder::sitemapIndex(Database::configured() ? Database::pdo() : null);
            return;
        }

        if ($path === '/sitemaps/pages.xml') {
            header('Content-Type: application/xml; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
            echo SitemapBuilder::pageSitemap();
            return;
        }

        if (preg_match('#^/sitemaps/products-(\d+)\.xml$#', $path, $m) === 1) {
            header('Content-Type: application/xml; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
            echo SitemapBuilder::productChunk(Database::configured() ? Database::pdo() : null, max(1, (int) $m[1]));
            return;
        }

        if (preg_match('#^/sitemaps/enterprises-(\d+)\.xml$#', $path, $m) === 1) {
            header('Content-Type: application/xml; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
            echo SitemapBuilder::enterpriseChunk(Database::configured() ? Database::pdo() : null, max(1, (int) $m[1]));
            return;
        }

        if ($path === '/leads' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/leads')); return; }
            if (Database::configured()) {
                try {
                    $customerId = (int) ($_POST['customer_id'] ?? 0);
                    (new PdoLeadRepository(Database::pdo()))->createLead(
                        $customerId > 0 ? $customerId : null,
                        (string) ($_POST['title'] ?? ''),
                        (string) ($_POST['source'] ?? 'organic'),
                        (string) ($_POST['campaign'] ?? ''),
                        (float) ($_POST['amount'] ?? 0),
                        (string) ($_POST['contact_name'] ?? ''),
                        (string) ($_POST['contact_phone'] ?? ''),
                        (string) (Auth::user()['name'] ?? ''),
                        (int) ($_POST['score'] ?? 0)
                    );
                    Cui::flash('lead_notice', '线索已保存');
                } catch (Throwable $e) { Cui::flash('lead_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/leads'));
            return;
        }

        if ($path === '/finance' && $method === 'GET') {
            // finance view 由 GET 路由处理
        }

        if ($path === '/api/presence/heartbeat' && $method === 'POST') {
            header('Content-Type: application/json; charset=utf-8');
            if (!Auth::check()) { http_response_code(401); echo json_encode(['ok' => false, 'error' => 'unauthorized']); return; }
            $u = Auth::user();
            try {
                (new PdoPresenceRepository(Database::pdo()))->heartbeat((int) ($u['id'] ?? 0), (string) ($u['role'] ?? 'buyer'));
                echo json_encode(['ok' => true]);
            } catch (Throwable) { http_response_code(400); echo json_encode(['ok' => false, 'error' => 'heartbeat failed']); }
            return;
        }

        if ($path === '/api/presence/online' && $method === 'GET') {
            header('Content-Type: application/json; charset=utf-8');
            try {
                $repo = new PdoPresenceRepository(Database::pdo());
                echo json_encode(['ok' => true, 'data' => ['total' => $repo->onlineTotal(), 'roles' => $repo->onlineCounts()]], JSON_UNESCAPED_UNICODE);
            } catch (Throwable) { http_response_code(400); echo json_encode(['ok' => false, 'error' => 'presence unavailable']); }
            return;
        }

        if ($path === '/api/messages/poll' && $method === 'GET') {
            header('Content-Type: application/json; charset=utf-8');
            if (!Auth::check()) { http_response_code(401); echo json_encode(['ok' => false, 'error' => 'unauthorized']); return; }
            $uid = (int) (Auth::user()['id'] ?? 0);
            $cid = (int) ($_GET['c'] ?? 0);
            $after = (int) ($_GET['after'] ?? 0);
            try {
                $repo = new PdoMessagingRepository(Database::pdo());
                $rows = $repo->messages($cid, $uid, $after);
                $repo->markRead($cid, $uid);
                $out = [];
                foreach ($rows as $m) {
                    $status = (string) ($m['status'] ?? 'sent');
                    $hidden = in_array($status, ['recalled', 'deleted'], true);
                    $out[] = [
                        'id' => (int) $m['id'],
                        'sender_user_id' => (int) $m['sender_user_id'],
                        'body' => $hidden ? '' : (string) $m['body'],
                        'body_html' => $hidden ? '' : RichText::html((string) $m['body']),
                        'status' => $status,
                        'created_at' => (string) $m['created_at'],
                        'mine' => (int) $m['sender_user_id'] === $uid,
                    ];
                }
                echo json_encode(['ok' => true, 'data' => $out], JSON_UNESCAPED_UNICODE);
            } catch (Throwable) { http_response_code(400); echo json_encode(['ok' => false, 'error' => 'bad conversation']); }
            return;
        }

        if ($path === '/messages' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/messages')); return; }
            if (Database::configured()) {
                try {
                    $repo = new PdoMessagingRepository(Database::pdo());
                    $uid = (int) (Auth::user()['id'] ?? 0);
                    $action = (string) ($_POST['action'] ?? '');
                    if ($action === 'send') {
                        $repo->send((int) ($_POST['conversation_id'] ?? 0), $uid, (string) ($_POST['body'] ?? ''));
                        $cid = (int) ($_POST['conversation_id'] ?? 0);
                        header('Location: ' . Cui::url('/messages?c=' . $cid));
                        return;
                    }
                    if ($action === 'recall') {
                        $repo->recall((int) ($_POST['message_id'] ?? 0), $uid);
                        Cui::flash('msg_notice', '消息已撤回');
                        header('Location: ' . Cui::url('/messages?c=' . (int) ($_POST['conversation_id'] ?? 0)));
                        return;
                    }
                    if ($action === 'delete') {
                        $repo->softDelete((int) ($_POST['message_id'] ?? 0), $uid);
                        Cui::flash('msg_notice', '消息已删除');
                        header('Location: ' . Cui::url('/messages?c=' . (int) ($_POST['conversation_id'] ?? 0)));
                        return;
                    }
                    if ($action === 'state') {
                        $flag = (string) ($_POST['flag'] ?? '');
                        $repo->setMemberState((int) ($_POST['conversation_id'] ?? 0), $uid, [$flag => 1]);
                        Cui::flash('msg_notice', '会话设置已更新');
                        header('Location: ' . Cui::url('/messages?c=' . (int) ($_POST['conversation_id'] ?? 0)));
                        return;
                    }
                    if ($action === 'leave') {
                        $repo->leave((int) ($_POST['conversation_id'] ?? 0), $uid);
                        Cui::flash('msg_notice', '已离开会话');
                        header('Location: ' . Cui::url('/messages'));
                        return;
                    }
                    if ($action === 'create') {
                        $type = (string) ($_POST['type'] ?? 'direct');
                        if ($type === 'group') {
                            $ids = array_map('intval', array_filter(array_map('trim', explode(',', (string) ($_POST['member_ids'] ?? ''))), fn($v) => $v !== ''));
                            $cid = $repo->createGroup((string) ($_POST['title'] ?? ''), $uid, $ids);
                        } else {
                            $cid = $repo->createDirect($uid, (int) ($_POST['to_user_id'] ?? 0), $uid);
                        }
                        Cui::flash('msg_notice', '对话已创建');
                        header('Location: ' . Cui::url('/messages?c=' . $cid));
                        return;
                    }
                } catch (Throwable $e) { Cui::flash('msg_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/messages'));
            return;
        }

        if ($path === '/tasks' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/tasks')); return; }
            if (!Auth::can('task.view')) { http_response_code(403); return; }
            $taskReturn = trim((string) ($_POST['return'] ?? '/tasks'));
            if (!str_starts_with($taskReturn, '/tasks')) { $taskReturn = '/tasks'; }
            try {
                $repo = new PdoTaskRepository(Database::pdo());
                $uid = (int) (Auth::user()['id'] ?? 0);
                $taskProjectId = max(0, (int) ($_POST['project_id'] ?? 0));
                if ((string) ($_POST['action'] ?? '') === 'create') {
                    if ($taskProjectId > 0) {
                        $project = (new PdoSupplyChainRepository(Database::pdo()))->findProject($taskProjectId);
                        if ($project === null) {
                            throw new InvalidArgumentException('关联项目不存在');
                        }
                    }
                    $repo->create((string) ($_POST['role'] ?? 'buyer'), $uid, null, $taskProjectId > 0 ? $taskProjectId : null, (string) ($_POST['title'] ?? ''), (string) ($_POST['description'] ?? ''), (string) ($_POST['priority'] ?? 'normal'), ($_POST['due_date'] ?? '') !== '' ? (string) $_POST['due_date'] : null, (float) ($_POST['estimate_hours'] ?? 0));
                    Cui::flash('task_notice', '任务已创建');
                } else {
                    $taskId = (int) ($_POST['task_id'] ?? 0);
                    $taskStatus = (string) ($_POST['status'] ?? 'todo');
                    if ($taskStatus === 'done') {
                        $blocking = $repo->incompleteDependencies($taskId);
                        if ($blocking !== []) {
                            $labels = array_map(static fn (array $row): string => '#' . $row['id'] . ' ' . $row['title'], array_slice($blocking, 0, 3));
                            throw new InvalidArgumentException('依赖未完成，不能标记完成：' . implode('；', $labels));
                        }
                    }
                    $repo->update($taskId, $taskStatus, (int) ($_POST['progress'] ?? 0), $uid, (string) ($_POST['note'] ?? ''));
                    Cui::flash('task_notice', '任务已更新');
                }
            } catch (Throwable $e) { Cui::flash('task_error', UserError::message($e, '操作失败')); }
            header('Location: ' . Cui::url($taskReturn));
            return;
        }

        if ($path === '/task-center/task' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=' . rawurlencode('/task-center'))); return; }
            if (!Auth::can('issue.view')) { http_response_code(403); return; }
            $taskKey = trim((string) ($_POST['id'] ?? ''));
            $taskReturn = Cui::safeInternalPath((string) ($_POST['return'] ?? '/task-center'), '/task-center');
            if (!str_starts_with($taskReturn, '/task-center') && !str_starts_with($taskReturn, '/issues/tasks')) { $taskReturn = '/task-center'; }
            $taskUrl = '/task-center/task?' . http_build_query(['id' => $taskKey, 'return' => $taskReturn]);
            $editUrl = '/task-center/task/edit?' . http_build_query(['id' => $taskKey, 'return' => $taskReturn]);
            $isEditPage = (string) ($_POST['page'] ?? '') === 'edit';
            $redirect = $taskUrl;
            try {
                if (!Database::configured()) { throw new RuntimeException('任务编辑需要配置数据库（当前为演示模式）'); }
                $user = Auth::user() ?? [];
                $uid = (int) ($user['id'] ?? 0);
                $actor = (string) ($user['name'] ?? $user['display_name'] ?? '');
                $service = new TaskCenterService(Database::pdo(), $user);
                $action = (string) ($_POST['action'] ?? '');
                if ($action === 'update') {
                    $taskChanges = [];
                    foreach (['title', 'status', 'priority', 'progress', 'owner', 'due_date', 'role', 'function', 'project', 'where'] as $field) {
                        if (array_key_exists($field, $_POST)) {
                            $taskChanges[$field] = $field === 'progress' ? (int) $_POST[$field] : (string) $_POST[$field];
                        }
                    }
                    $service->updateTask($taskKey, $taskChanges, $uid, $actor);
                    Cui::flash('task_notice', '任务已更新，并写入 Trace 时间线');
                    if ($isEditPage && (string) ($_POST['after'] ?? '') === 'close') {
                        $redirect = $taskReturn;
                    }
                } elseif ($action === 'add_trace') {
                    $files = self::commentFiles('media');
                    if (count($files) > 9) { throw new InvalidArgumentException('单次最多上传 9 个附件'); }
                    $total = 0;
                    foreach ($files as $file) { $total += (int) ($file['size'] ?? 0); }
                    if ($total > 62914560) { throw new InvalidArgumentException('单次附件总大小不得超过 60MB'); }
                    $media = [];
                    $storage = new IssueMediaStorage(PLATFORM_PATH . '/storage/rich-resource');
                    $resourceRepo = new PdoRichResourceRepository(Database::pdo());
                    foreach ($files as $file) {
                        $stored = $storage->store($file);
                        $rid = $resourceRepo->add('task', $taskKey, $uid, $stored);
                        $media[] = [
                            'type' => (string) $stored['media_type'],
                            'url' => Cui::url('/resources/' . $rid),
                            'name' => (string) $stored['title'],
                            'mime' => (string) $stored['mime'],
                            'size' => (int) $stored['size'],
                        ];
                    }
                    $service->addTrace($taskKey, $uid, $actor, (string) ($_POST['body'] ?? ''), $media !== [] ? 'evidence' : 'note', $media);
                } else {
                    throw new InvalidArgumentException('未知操作');
                }
            } catch (Throwable $e) {
                Cui::flash('task_error', UserError::message($e, '任务操作失败'));
                if ($isEditPage) { $redirect = $editUrl; }
            }
            header('Location: ' . Cui::url($redirect));
            return;
        }


        // ---- 全球笔记本 NPI 平台写入（/laptop-npi/*）：登录 + CSRF + npi.manage ----
        if (str_starts_with($path, '/laptop-npi/') && $method === 'POST') {
            if (!Auth::check()) {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode($path)));
                return;
            }
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                http_response_code(403);
                return;
            }
            if (!Auth::can('npi.manage')) {
                Cui::flash('npi_error', '当前账号没有 NPI 平台写入权限');
                header('Location: ' . Cui::url('/laptop-npi'));
                return;
            }
            $redirect = Cui::safeInternalPath((string) ($_POST['return'] ?? '/laptop-npi'), '/laptop-npi');
            if (!str_starts_with($redirect, '/laptop-npi')) {
                $redirect = '/laptop-npi';
            }
            try {
                if (!Database::configured()) {
                    throw new RuntimeException('NPI 数据写入需要配置数据库（当前为演示模式）');
                }
                $repo = new PdoLaptopNpiRepository(Database::pdo());
                switch ($path) {
                    case '/laptop-npi/programs':
                        $markets = $_POST['markets'] ?? [];
                        $markets = is_array($markets) ? implode(',', array_map('strval', $markets)) : (string) $markets;
                        $budget = (int) round((float) ($_POST['budget'] ?? 0) * 100);
                        $programId = $repo->createProgram([
                            'base_profile' => (string) ($_POST['base_profile'] ?? 'generic-global'),
                            'template_code' => (string) ($_POST['base_profile'] ?? 'generic-global'),
                            'lifecycle_model' => (string) ($_POST['lifecycle_model'] ?? ''),
                            'name' => (string) ($_POST['name'] ?? ''),
                            'product_line' => (string) ($_POST['product_line'] ?? ''),
                            'product_type' => (string) ($_POST['product_type'] ?? ''),
                            'customer' => (string) ($_POST['customer'] ?? ''),
                            'markets' => $markets,
                            'pm_owner' => (string) ($_POST['pm_owner'] ?? ''),
                            'start_date' => (string) ($_POST['start_date'] ?? ''),
                            'target_launch' => (string) ($_POST['target_launch'] ?? ''),
                            'budget_cents' => $budget,
                            'currency' => (string) ($_POST['currency'] ?? 'CNY'),
                            'demand_qty' => (int) ($_POST['demand_qty'] ?? 0),
                            'project_id' => (int) ($_POST['project_id'] ?? 0),
                        ]);
                        $redirect = '/laptop-npi/programs/' . $programId;
                        Cui::flash('npi_notice', 'NPI 项目已创建并生成阶段/检查项/任务');
                        break;
                    case '/laptop-npi/stage/submit':
                        $repo->submitStage(
                            (int) ($_POST['program_id'] ?? 0),
                            (string) ($_POST['stage'] ?? ''),
                            (string) (Auth::user()['name'] ?? '系统')
                        );
                        Cui::flash('npi_notice', '阶段已提交门禁评审');
                        break;
                    case '/laptop-npi/stage/decide':
                        $programId = (int) ($_POST['program_id'] ?? 0);
                        $stageCode = (string) ($_POST['stage'] ?? '');
                        $decision = strtolower(trim((string) ($_POST['decision'] ?? '')));
                        $decisionCode = LaptopNpiEngine::DECISION_ALIASES[$decision] ?? $decision;
                        if ($decisionCode === '') {
                            throw new InvalidArgumentException('请选择门禁决策');
                        }
                        $reviewer = trim((string) (Auth::user()['name'] ?? ''));
                        if ($reviewer === '') {
                            $reviewer = '评审组';
                        }
                        $reviewerUserId = (int) (Auth::id() ?? 0);
                        $note = (string) ($_POST['note'] ?? '');
                        $evidence = (string) ($_POST['evidence'] ?? '');
                        $context = LaptopNpiPageData::engine();
                        if (($context['source'] ?? '') !== 'database') {
                            throw new RuntimeException('NPI 数据不可用，无法校验门禁');
                        }
                        $npiGateReadiness = $context['engine']->gateReadiness((string) $programId, $stageCode);
                        $context['engine']->withGateDecision((string) $programId, $stageCode, $decisionCode, $reviewer, $note, $evidence);
                        // Jobs 产品卓越守卫：NPI 程序通过 project_id 映射到 R&D 程序后校验卓越阻断。
                        // 归一化后再判断，保证 UI 提交的 go 与别名 approved 走同一条守卫。
                        if ($decisionCode === 'go') {
                            $npiBlockedBy = '';
                            $npiFailedHardwareKeys = [];
                            try {
                                if (RndGateGuard::strictEnabled()) {
                                    $strictState = ['mapped' => false, 'mapping_duplicate' => false, 'excellence_assessed' => false, 'hardware_payload' => false, 'concept_features' => 0, 'not_evaluated' => false];
                                    try {
                                        $strictNpi = $repo->findProgram($programId);
                                        $strictProjectId = (int) ($strictNpi['project_id'] ?? 0);
                                        if ($strictProjectId > 0) {
                                            $strictStmt = Database::pdo()->prepare('SELECT id FROM sc_rnd_program WHERE project_id=? ORDER BY id DESC LIMIT 2');
                                            $strictStmt->execute([$strictProjectId]);
                                            $strictIds = array_map('intval', $strictStmt->fetchAll(PDO::FETCH_COLUMN));
                                            $strictState['mapped'] = count($strictIds) === 1;
                                            $strictState['mapping_duplicate'] = count($strictIds) > 1;
                                            if (count($strictIds) === 1) {
                                                $strictRndId = $strictIds[0];
                                                $strictRepo = new PdoRndExcellenceRepository(Database::pdo());
                                                $strictAssessment = $strictRepo->assessment($strictRndId);
                                                $strictState['excellence_assessed'] = $strictAssessment !== null;
                                                $strictState['hardware_payload'] = is_array($strictAssessment['hardware'] ?? null) && $strictAssessment['hardware'] !== [];
                                                $strictInput = (new PdoRndFunctionMatrixRepository(Database::pdo()))->engineInput($strictRndId);
                                                $strictState['concept_features'] = count((array) ($strictInput['features'] ?? []));
                                            }
                                        }
                                    } catch (Throwable $strictError) {
                                        AppLog::warning(__FILE__, $strictError);
                                        $strictState['not_evaluated'] = true;
                                    }
                                    $strictBlockers = RndGateGuard::npiBlockers($strictState);
                                    if (($strictBlockers['ok'] ?? false) !== true) {
                                        $npiBlockedBy = 'strict_gate';
                                        throw new RuntimeException(RndGateGuard::message((array) ($strictBlockers['blockers'] ?? [])));
                                    }
                                }
                                $npiProgram = $repo->findProgram($programId);
                                $linkedProjectId = (int) ($npiProgram['project_id'] ?? 0);
                                if ($linkedProjectId > 0) {
                                    $linkStmt = Database::pdo()->prepare('SELECT id FROM sc_rnd_program WHERE project_id=? ORDER BY id DESC LIMIT 2');
                                    $linkStmt->execute([$linkedProjectId]);
                                    $linkedRndIds = array_map('intval', $linkStmt->fetchAll(PDO::FETCH_COLUMN));
                                    if (count($linkedRndIds) > 1) {
                                        $npiBlockedBy = 'duplicate_mapping';
                                        throw new RuntimeException('NPI 项目映射到多个 R&D 程序（project_id=' . $linkedProjectId . '），请先治理唯一性，禁止批准');
                                    }
                                    $rndProgramId = $linkedRndIds[0] ?? 0;
                                    if ($rndProgramId > 0) {
                                        $excellenceRepo = new PdoRndExcellenceRepository(Database::pdo());
                                        if ($excellenceRepo->assessment($rndProgramId) !== null) {
                                            $excellenceContext = RndExcellencePageData::engine();
                                            if (($excellenceContext['source'] ?? '') === 'database'
                                                && ($excellenceContext['persisted'] ?? false) === true) {
                                                $excellenceBlockers = $excellenceContext['engine']->gateBlockers((string) $rndProgramId);
                                                if ($excellenceBlockers !== []) {
                                                    $npiBlockedBy = 'excellence';
                                                    throw new RuntimeException('产品卓越门禁未通过，禁止批准：' . implode('；', array_slice($excellenceBlockers, 0, 5)));
                                                }
                                                // 产品概念门禁：职能矩阵/概念特性/研发财务聚合。
                                                try {
                                                    $fmRepo = new PdoRndFunctionMatrixRepository(Database::pdo());
                                                    $fmConceptBlockers = (new RndFunctionMatrixEngine($fmRepo->engineInput($rndProgramId)))->conceptGateBlockers();
                                                    if ($fmConceptBlockers !== []) {
                                                        $npiBlockedBy = 'concept';
                                                        throw new RuntimeException('产品概念门禁未通过，禁止批准：' . implode('；', array_slice($fmConceptBlockers, 0, 5)));
                                                    }
                                                } catch (RuntimeException $e) {
                                                    throw $e;
                                                } catch (Throwable $e) {
                                                    // 134 表未建/旧库：不阻断既有流程，记录告警。
                                                    AppLog::warning(__FILE__, $e);
                                                }
                                                // 笔电硬件门禁：仅当已录入硬件 payload 时强制（旧库渐进）。
                                                $hardwareAssessment = $excellenceRepo->assessment($rndProgramId);
                                                $hardwarePayload = is_array($hardwareAssessment['hardware'] ?? null) ? $hardwareAssessment['hardware'] : [];
                                                if ($hardwarePayload !== []) {
                                                    $hardwareReadiness = $excellenceContext['engine']->hardwareReadiness($hardwarePayload);
                                                    $hardwareBlockers = $hardwareReadiness['blockers'];
                                                    if ($hardwareBlockers !== []) {
                                                        $npiBlockedBy = 'hardware';
                                                        $npiFailedHardwareKeys = array_values(array_map(
                                                            static fn (array $gate): string => (string) ($gate['key'] ?? ''),
                                                            array_filter($hardwareReadiness['gates'], static fn (array $gate): bool => ($gate['status'] ?? false) !== true)
                                                        ));
                                                        throw new RuntimeException('笔电硬件门禁未通过，禁止批准：' . implode('；', array_slice($hardwareBlockers, 0, 5)));
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                            } catch (RuntimeException $e) {
                                try {
                                    (new PdoRndExcellenceRepository(Database::pdo()))->appendEvent(
                                        0,
                                        'program',
                                        $programId,
                                        'npi_gate_blocked',
                                        (string) (Auth::user()['name'] ?? ''),
                                        ['npi_program_id' => $programId, 'stage' => $stageCode, 'decision' => $decisionCode, 'reason' => mb_substr($e->getMessage(), 0, 500), 'blocked_by' => $npiBlockedBy, 'hardware_failed_keys' => $npiFailedHardwareKeys]
                                    );
                                } catch (Throwable $auditError) {
                                    AppLog::warning(__FILE__, $auditError);
                                    Cui::flash('npi_warning', '门禁拦截已生效，但阻断审计写入失败，请人工补录');
                                }
                                throw $e;
                            } catch (Throwable $e) {
                                AppLog::warning(__FILE__, $e);
                            }
                        }
                        $auditOk = true;
                        $repo->decideStage($programId, $stageCode, $decisionCode, $reviewer, $note, $evidence, function (int $decisionId) use ($programId, $stageCode, $decisionCode, $reviewer, $reviewerUserId, $npiGateReadiness, &$auditOk): void {
                            try {
                                $gatePreview = RndGatePreview::forNpiProgram($programId);
                            } catch (Throwable) {
                                $gatePreview = [];
                            }
                            $auditOk = (new PdoRndExcellenceRepository(Database::pdo()))->appendEvent(
                                0,
                                'program',
                                $programId,
                                'npi_gate_decision',
                                (string) (Auth::user()['name'] ?? ''),
                                [
                                    'npi_program_id' => $programId,
                                    'decision_id' => $decisionId,
                                    'stage' => $stageCode,
                                    'decision' => $decisionCode,
                                    'reviewer' => $reviewer,
                                    'reviewer_user_id' => $reviewerUserId,
                                    'reviewer_account' => (string) (Auth::user()['account'] ?? ''),
                                    'basis' => [
                                        'policy_version' => 'npi-gate-v3.0',
                                        'stage' => $stageCode,
                                        'decision' => $decisionCode,
                                        'gate' => [
                                            'ready' => ($npiGateReadiness['ready'] ?? false) === true,
                                            'score' => (int) ($npiGateReadiness['score'] ?? 0),
                                            'blockers' => array_slice((array) ($npiGateReadiness['blockers'] ?? []), 0, 5),
                                            'warnings' => array_slice((array) ($npiGateReadiness['warnings'] ?? []), 0, 5),
                                        ],
                                    ],
                                    'rnd_program_ids' => (array) ($gatePreview['rnd_program_ids'] ?? []),
                                    'excellence_blockers' => (int) ($gatePreview['excellence_blockers'] ?? 0),
                                    'hardware_blockers' => (int) ($gatePreview['hardware_blockers'] ?? 0),
                                    'concept_blockers' => (int) ($gatePreview['concept_blockers'] ?? 0),
                                ],
                                RndGateGuard::strictEnabled()
                            );
                        });
                        if ($auditOk !== true && !RndGateGuard::strictEnabled()) {
                            Cui::flash('npi_warning', '门禁决策已记录，但审计事件写入失败，请人工补录');
                        }
                        Cui::flash('npi_notice', '阶段门决策已记录');
                        break;
                    case '/laptop-npi/check':
                        $programId = (int) ($_POST['program_id'] ?? 0);
                        $checkId = (int) ($_POST['check_id'] ?? 0);
                        $status = (string) ($_POST['status'] ?? '');
                        $owner = (string) ($_POST['owner'] ?? '');
                        $evidence = (string) ($_POST['evidence'] ?? '');
                        $note = (string) ($_POST['note'] ?? '');
                        $context = LaptopNpiPageData::engine();
                        if (($context['source'] ?? '') !== 'database') {
                            throw new RuntimeException('NPI 数据不可用，无法校验检查项');
                        }
                        $context['engine']->withCheckStatus((string) $programId, (string) $checkId, $status, $owner, $evidence, $note);
                        $repo->updateCheck($programId, $checkId, $status, $owner, $evidence, $note);
                        Cui::flash('npi_notice', '检查项已更新');
                        break;
                    case '/laptop-npi/task':
                        $action = (string) ($_POST['action'] ?? 'update');
                        if ($action === 'create') {
                            $repo->createTask((int) ($_POST['program_id'] ?? 0), [
                                'stage_code' => (string) ($_POST['stage'] ?? ''),
                                'workstream' => (string) ($_POST['workstream'] ?? ''),
                                'title' => (string) ($_POST['title'] ?? ''),
                                'owner_role' => (string) ($_POST['owner_role'] ?? ''),
                                'owner' => (string) ($_POST['owner'] ?? ''),
                                'priority' => (string) ($_POST['priority'] ?? 'normal'),
                                'due_date' => (string) ($_POST['due_date'] ?? ''),
                            ]);
                        } else {
                            $repo->updateTask(
                                (int) ($_POST['program_id'] ?? 0),
                                (int) ($_POST['task_id'] ?? 0),
                                (string) ($_POST['status'] ?? ''),
                                (string) ($_POST['owner'] ?? ''),
                                (string) ($_POST['note'] ?? '')
                            );
                        }
                        Cui::flash('npi_notice', '任务已更新');
                        break;
                    case '/laptop-npi/risk':
                        $action = (string) ($_POST['action'] ?? 'update');
                        if ($action === 'create') {
                            $repo->createRisk((int) ($_POST['program_id'] ?? 0), [
                                'stage_code' => (string) ($_POST['stage'] ?? ''),
                                'workstream' => (string) ($_POST['workstream'] ?? ''),
                                'kind' => (string) ($_POST['kind'] ?? 'risk'),
                                'title' => (string) ($_POST['title'] ?? ''),
                                'description' => (string) ($_POST['description'] ?? ''),
                                'probability' => (int) ($_POST['probability'] ?? 3),
                                'impact' => (int) ($_POST['impact'] ?? 3),
                                'owner' => (string) ($_POST['owner'] ?? ''),
                                'mitigation' => (string) ($_POST['mitigation'] ?? ''),
                                'due_date' => (string) ($_POST['due_date'] ?? ''),
                            ]);
                        } else {
                            $repo->updateRisk(
                                (int) ($_POST['program_id'] ?? 0),
                                (int) ($_POST['risk_id'] ?? 0),
                                (string) ($_POST['status'] ?? ''),
                                (string) ($_POST['mitigation'] ?? ''),
                                (string) ($_POST['owner'] ?? '')
                            );
                        }
                        Cui::flash('npi_notice', '风险/问题已更新');
                        break;
                    case '/laptop-npi/templates/copy':
                        if (!Auth::can('npi.admin')) {
                            throw new RuntimeException('复制公司模板需要 npi.admin 权限');
                        }
                        if (!method_exists($repo, 'copyTemplate')) {
                            throw new RuntimeException('当前仓储版本不支持模板复制');
                        }
                        $repo->copyTemplate(
                            (string) ($_POST['base_profile'] ?? 'generic-global'),
                            (string) ($_POST['name'] ?? '自定义 NPI 模板')
                        );
                        $redirect = '/laptop-npi/templates';
                        Cui::flash('npi_notice', '模板已复制（可在项目创建时选择）');
                        break;
                    default:
                        throw new RuntimeException('未知 NPI 操作');
                }
            } catch (Throwable $e) {
                if ($path === '/laptop-npi/stage/decide') {
                    Cui::flash('npi_old_input', json_encode([
                        'note' => mb_substr((string) ($_POST['note'] ?? ''), 0, 500),
                        'evidence' => mb_substr((string) ($_POST['evidence'] ?? ''), 0, 300),
                        'decision' => (string) ($_POST['decision'] ?? ''),
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                }
                Cui::flash('npi_error', UserError::message($e, 'NPI 操作失败'));
            }
            header('Location: ' . Cui::url($redirect));
            return;
        }

        // ---- 研发管理系统写入（/rnd/*）：登录 + CSRF + rnd.manage ----
        if (str_starts_with($path, '/rnd/') && $method === 'POST') {
            if (!Auth::check()) {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode($path)));
                return;
            }
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                http_response_code(403);
                return;
            }
            if (!Auth::can('rnd.manage')) {
                Cui::flash('rnd_error', '当前账号没有研发管理写入权限');
                header('Location: ' . Cui::url('/rnd'));
                return;
            }
            $redirect = Cui::safeInternalPath((string) ($_POST['return'] ?? '/rnd'), '/rnd');
            if (!str_starts_with($redirect, '/rnd')) {
                $redirect = '/rnd';
            }
            $dateOrNull = static function (string $value): ?string {
                $value = trim($value);
                return $value === '' ? null : $value;
            };
            try {
                if (!Database::configured()) {
                    throw new RuntimeException('研发数据写入需要配置数据库（当前为演示模式）');
                }
                $repo = new PdoRndRepository(Database::pdo());
                $uid = (int) (Auth::id() ?? 0);
                switch ($path) {
                    case '/rnd/projects':
                        $repo->createProject([
                            'name' => (string) ($_POST['name'] ?? ''),
                            'project_type' => (string) ($_POST['project_type'] ?? 'npi'),
                            'stage' => (string) ($_POST['stage'] ?? 'concept'),
                            'status' => 'active',
                            'owner' => (string) ($_POST['owner'] ?? ''),
                            'start_date' => $dateOrNull((string) ($_POST['start_date'] ?? '')),
                            'target_date' => $dateOrNull((string) ($_POST['target_date'] ?? '')),
                            'budget_cents' => (int) round(max(0.0, (float) ($_POST['budget_cents'] ?? 0)) * 100),
                            'spent_cents' => 0,
                        ]);
                        Cui::flash('rnd_notice', '研发项目已创建');
                        break;
                    case '/rnd/requirements':
                        $repo->createRequirement([
                            'project_id' => (int) ($_POST['project_id'] ?? 0),
                            'title' => (string) ($_POST['title'] ?? ''),
                            'description' => (string) ($_POST['description'] ?? ''),
                            'priority' => (string) ($_POST['priority'] ?? 'p2'),
                            'status' => 'draft',
                            'owner' => (string) ($_POST['owner'] ?? ''),
                            'acceptance_criteria' => (string) ($_POST['acceptance_criteria'] ?? ''),
                            'estimate_points' => (float) ($_POST['estimate_points'] ?? 0),
                            'iteration_id' => null,
                            'release_id' => null,
                            'due_date' => $dateOrNull((string) ($_POST['due_date'] ?? '')),
                        ]);
                        Cui::flash('rnd_notice', '需求已创建');
                        break;
                    case '/rnd/requirements/transition':
                        $repo->transitionRequirement((int) ($_POST['id'] ?? 0), (string) ($_POST['to'] ?? ''), $uid);
                        Cui::flash('rnd_notice', '需求状态已更新');
                        break;
                    case '/rnd/defects':
                        $repo->createDefect([
                            'project_id' => (int) ($_POST['project_id'] ?? 0),
                            'requirement_id' => null,
                            'title' => (string) ($_POST['title'] ?? ''),
                            'description' => (string) ($_POST['description'] ?? ''),
                            'severity' => (string) ($_POST['severity'] ?? 'major'),
                            'status' => 'open',
                            'owner' => (string) ($_POST['owner'] ?? ''),
                            'found_in_release' => (string) ($_POST['found_in_release'] ?? ''),
                            'root_cause' => '',
                        ]);
                        Cui::flash('rnd_notice', '缺陷已创建');
                        break;
                    case '/rnd/defects/transition':
                        $repo->transitionDefect((int) ($_POST['id'] ?? 0), (string) ($_POST['to'] ?? ''), $uid);
                        Cui::flash('rnd_notice', '缺陷状态已更新');
                        break;
                    case '/rnd/iterations':
                        $repo->createIteration([
                            'project_id' => (int) ($_POST['project_id'] ?? 0),
                            'name' => (string) ($_POST['name'] ?? ''),
                            'goal' => (string) ($_POST['goal'] ?? ''),
                            'status' => 'planned',
                            'capacity_points' => (float) ($_POST['capacity_points'] ?? 0),
                            'planned_points' => (float) ($_POST['planned_points'] ?? 0),
                            'start_date' => $dateOrNull((string) ($_POST['start_date'] ?? '')),
                            'end_date' => $dateOrNull((string) ($_POST['end_date'] ?? '')),
                        ]);
                        Cui::flash('rnd_notice', '迭代已创建');
                        break;
                    case '/rnd/iterations/transition':
                        $repo->transitionIteration((int) ($_POST['id'] ?? 0), (string) ($_POST['to'] ?? ''));
                        Cui::flash('rnd_notice', '迭代状态已更新');
                        break;
                    case '/rnd/releases':
                        $repo->createRelease([
                            'project_id' => (int) ($_POST['project_id'] ?? 0),
                            'version' => (string) ($_POST['version'] ?? ''),
                            'name' => (string) ($_POST['name'] ?? ''),
                            'status' => 'draft',
                            'gate' => (string) ($_POST['gate'] ?? 'validation'),
                            'planned_date' => $dateOrNull((string) ($_POST['planned_date'] ?? '')),
                            'notes' => (string) ($_POST['notes'] ?? ''),
                        ]);
                        Cui::flash('rnd_notice', '发布已创建');
                        break;
                    case '/rnd/releases/transition':
                        $repo->transitionRelease((int) ($_POST['id'] ?? 0), (string) ($_POST['to'] ?? ''));
                        Cui::flash('rnd_notice', '发布状态已更新');
                        break;
                    // ---- 企业级研发程序域（v2） ----
                    case '/rnd/programs':
                        $programRepo = new PdoRndProgramRepository(Database::pdo());
                        $linkedProjectId = (int) ($_POST['project_id'] ?? 0);
                        if ($linkedProjectId > 0) {
                            $dupStmt = Database::pdo()->prepare('SELECT COUNT(*) FROM sc_rnd_program WHERE project_id=?');
                            $dupStmt->execute([$linkedProjectId]);
                            if ((int) $dupStmt->fetchColumn() > 0) {
                                throw new InvalidArgumentException('该项目已关联研发程序，禁止重复创建（project_id=' . $linkedProjectId . '），请先治理映射');
                            }
                        }
                        $programId = $programRepo->createProgram([
                            'name' => (string) ($_POST['name'] ?? ''),
                            'industry' => (string) ($_POST['industry'] ?? ''),
                            'product_type' => (string) ($_POST['product_type'] ?? ''),
                            'customer' => (string) ($_POST['customer'] ?? ''),
                            'pm_owner' => (string) ($_POST['pm_owner'] ?? ''),
                            'status' => 'active',
                            'current_phase' => 'rfi',
                            'start_date' => $dateOrNull((string) ($_POST['start_date'] ?? '')),
                            'target_date' => $dateOrNull((string) ($_POST['target_date'] ?? '')),
                            'budget_cents' => (int) round(max(0.0, (float) ($_POST['budget_cents'] ?? 0)) * 100),
                            'spent_cents' => 0,
                            'project_id' => $linkedProjectId > 0 ? $linkedProjectId : null,
                            'description' => (string) ($_POST['description'] ?? ''),
                        ]);
                        $redirect = '/rnd/programs/' . $programId;
                        Cui::flash('rnd_notice', '研发程序已创建');
                        break;
                    case '/rnd/programs/member':
                        if (!Auth::can('rnd.member.manage')) {
                            throw new InvalidArgumentException('当前账号没有程序成员管理权限');
                        }
                        if (!RndF3Signoff::signed()) {
                            throw new InvalidArgumentException('F3 可见性决策未全部签字，成员管理暂不可用');
                        }
                        $programId = (int) ($_POST['program_id'] ?? 0);
                        $memberUserId = (int) ($_POST['user_id'] ?? 0);
                        if ($programId < 1 || $memberUserId < 1) {
                            throw new InvalidArgumentException('程序与用户 id 必须为正整数');
                        }
                        $memberRepo = new PdoRndProgramRepository(Database::pdo());
                        if ($memberRepo->findProgram($programId) === null) {
                            throw new InvalidArgumentException('程序不存在，禁止添加成员');
                        }
                        if (Auth::role() !== 'admin') {
                            $actorId = (int) (Auth::id() ?? 0);
                            if ($actorId < 1 || !$memberRepo->memberExists($programId, $actorId)) {
                                throw new InvalidArgumentException('仅程序成员或管理员可管理成员');
                            }
                        }
                        if (!$memberRepo->userIsActive($memberUserId)) {
                            throw new InvalidArgumentException('目标用户不存在或已停用');
                        }
                        $memberRole = (string) ($_POST['member_role'] ?? 'member');
                        if (!in_array($memberRole, ['member', 'observer'], true)) {
                            $memberRole = 'member';
                        }
                        $memberAdded = $memberRepo->addMember($programId, $memberUserId, $memberRole);
                        if (!$memberAdded) {
                            throw new RuntimeException('成员添加失败：成员表未就绪或用户已在程序中');
                        }
                        try {
                            (new PdoRndExcellenceRepository(Database::pdo()))->appendEvent(
                                $programId,
                                'member',
                                $memberUserId,
                                'member_added',
                                (string) (Auth::user()['name'] ?? ''),
                                ['role' => $memberRole]
                            );
                        } catch (Throwable $memberAuditError) {
                            AppLog::warning(__FILE__, $memberAuditError);
                        }
                        $redirect = '/rnd/programs/' . $programId;
                        Cui::flash('rnd_notice', '程序成员已添加');
                        break;
                    case '/rnd/programs/member/revoke':
                        if (!Auth::can('rnd.member.manage')) {
                            throw new InvalidArgumentException('当前账号没有程序成员管理权限');
                        }
                        if (!RndF3Signoff::signed()) {
                            throw new InvalidArgumentException('F3 可见性决策未全部签字，成员管理暂不可用');
                        }
                        $programId = (int) ($_POST['program_id'] ?? 0);
                        $memberUserId = (int) ($_POST['user_id'] ?? 0);
                        if ($programId < 1 || $memberUserId < 1) {
                            throw new InvalidArgumentException('程序与用户 id 必须为正整数');
                        }
                        $memberRepo = new PdoRndProgramRepository(Database::pdo());
                        if ($memberRepo->findProgram($programId) === null) {
                            throw new InvalidArgumentException('程序不存在，禁止撤销成员');
                        }
                        if (Auth::role() !== 'admin') {
                            $actorId = (int) (Auth::id() ?? 0);
                            if ($actorId < 1 || !$memberRepo->memberExists($programId, $actorId)) {
                                throw new InvalidArgumentException('仅程序成员或管理员可管理成员');
                            }
                        }
                        if (!$memberRepo->revokeMember($programId, $memberUserId)) {
                            throw new RuntimeException('成员撤销失败：成员不存在或已撤销');
                        }
                        try {
                            (new PdoRndExcellenceRepository(Database::pdo()))->appendEvent(
                                $programId,
                                'member',
                                $memberUserId,
                                'member_revoked',
                                (string) (Auth::user()['name'] ?? ''),
                                ['mode' => 'soft']
                            );
                        } catch (Throwable $memberAuditError) {
                            AppLog::warning(__FILE__, $memberAuditError);
                        }
                        $redirect = '/rnd/programs/' . $programId;
                        Cui::flash('rnd_notice', '程序成员已撤销（软撤销，不删除行）');
                        break;
                    case '/rnd/programs/submit':                        $programId = (int) ($_POST['program_id'] ?? 0);
                        (new PdoRndProgramRepository(Database::pdo()))->submitPhase(
                            $programId,
                            (string) ($_POST['phase'] ?? ''),
                            (string) (Auth::user()['name'] ?? '系统')
                        );
                        $redirect = '/rnd/programs/' . $programId;
                        Cui::flash('rnd_notice', '阶段门已提交评审');
                        break;
                    case '/rnd/programs/signoff':
                        $programId = (int) ($_POST['program_id'] ?? 0);
                        $signoffPhase = (string) ($_POST['phase'] ?? '');
                        $signoffRole = (string) ($_POST['role'] ?? '');
                        $signoffAccount = (string) (Auth::user()['account'] ?? '');
                        (new PdoRndProgramRepository(Database::pdo()))->recordSignoff($programId, $signoffPhase, $signoffRole, $signoffAccount);
                        $redirect = '/rnd/programs/' . $programId;
                        Cui::flash('rnd_notice', '签核已记录');
                        break;
                    case '/rnd/programs/decide':
                        $programId = (int) ($_POST['program_id'] ?? 0);
                        $decidePhase = (string) ($_POST['phase'] ?? '');
                        $decideDecision = (string) ($_POST['decision'] ?? '');
                        $decideSignoffs = [
                            'qa' => !empty($_POST['signoff_qa']),
                            'dqa' => !empty($_POST['signoff_dqa']),
                            'ca' => !empty($_POST['signoff_ca']),
                        ];
                        $decideReviewer = trim((string) (Auth::user()['name'] ?? ''));
                        if ($decideReviewer === '') {
                            $decideReviewer = '系统';
                        }
                        $decideReviewerUserId = (int) (Auth::id() ?? 0);
                        $decideReviewerAccount = (string) (Auth::user()['account'] ?? '');
                        $rndApprovalRepo = new PdoRndProgramRepository(Database::pdo());
                        $persistedSignoffs = $rndApprovalRepo->signoffAccounts($programId, $decidePhase);
                        $decideSignoffs = [
                            'qa' => isset($persistedSignoffs['qa']),
                            'dqa' => isset($persistedSignoffs['dqa']),
                            'ca' => isset($persistedSignoffs['ca']),
                        ];
                        $gateBasis = ['policy_version' => 'rnd-gate-v2.1', 'signoff_accounts' => $persistedSignoffs, 'decider_account' => $decideReviewerAccount];
                        if ($decideDecision === 'approved') {
                            $signoffPolicy = RndSignoffPolicy::evaluate($decidePhase, $persistedSignoffs, $decideReviewerAccount);
                            if (($signoffPolicy['ok'] ?? false) !== true) {
                                $issues = array_map(static fn (array $issue): string => (string) ($issue['code'] ?? '') . '(' . (string) ($issue['role'] ?? '') . ')', (array) ($signoffPolicy['issues'] ?? []));
                                throw new RuntimeException('签核未通过：' . implode(',', array_slice($issues, 0, 5)));
                            }
                            $gateContext = RndProgramPageData::engine();
                            if (($gateContext['source'] ?? '') !== 'database') {
                                throw new RuntimeException('程序数据不可用，无法校验阶段门就绪度');
                            }
                            $gateCheck = $gateContext['engine']->gateReadiness(
                                (string) $programId,
                                $decidePhase,
                                $decideSignoffs
                            );
                            if (($gateCheck['ready'] ?? false) !== true) {
                                $reasons = array_slice((array) ($gateCheck['blockers'] ?? []), 0, 5);
                                throw new RuntimeException('阶段门未就绪，禁止批准：' . implode('；', $reasons));
                            }
                            $gateBasis += [
                                'readiness_score' => (int) ($gateCheck['score'] ?? 0),
                                'blockers' => count((array) ($gateCheck['blockers'] ?? [])),
                            ];
                            // Jobs 产品卓越门禁：有持久化评估/未评估/组合/评审/Ship 阻断时，禁止批准。
                            try {
                                $excellenceRepo = new PdoRndExcellenceRepository(Database::pdo());
                                $excellenceRepo->summary(); // 确认迁移 131 已应用（表存在）
                                $excellenceContext = RndExcellencePageData::engine();
                                if (($excellenceContext['source'] ?? '') === 'database'
                                    && ($excellenceContext['persisted'] ?? false) === true) {
                                    $excellenceBlockers = $excellenceContext['engine']->gateBlockers((string) $programId);
                                    if ($excellenceBlockers !== []) {
                                        throw new RuntimeException('产品卓越门禁未通过，禁止批准：' . implode('；', array_slice($excellenceBlockers, 0, 6)));
                                    }
                                }
                            } catch (RuntimeException $e) {
                                throw $e;
                            } catch (Throwable $e) {
                                // 迁移 131 未应用时不影响既有 R&D 门禁。
                                AppLog::warning(__FILE__, $e);
                            }
                        } else {
                            try {
                                $gateContext = RndProgramPageData::engine();
                                if (($gateContext['source'] ?? '') === 'database') {
                                    $gateCheck = $gateContext['engine']->gateReadiness((string) $programId, $decidePhase, $decideSignoffs);
                                    $gateBasis['readiness'] = [
                                        'ready' => ($gateCheck['ready'] ?? false) === true,
                                        'score' => (int) ($gateCheck['score'] ?? 0),
                                        'blockers' => array_slice((array) ($gateCheck['blockers'] ?? []), 0, 5),
                                        'warnings' => array_slice((array) ($gateCheck['warnings'] ?? []), 0, 5),
                                    ];
                                }
                            } catch (Throwable $e) {
                                AppLog::warning(__FILE__, $e);
                            }
                        }
                        $auditOk = true;
                        $rndApprovalRepo->decideGate(
                            $programId,
                            $decidePhase,
                            $decideDecision,
                            $decideSignoffs,
                            $decideReviewer,
                            (string) ($_POST['note'] ?? ''),
                            function (int $reviewId) use ($programId, $decidePhase, $decideDecision, $decideReviewer, $decideReviewerUserId, $decideReviewerAccount, $decideSignoffs, $persistedSignoffs, $gateBasis, &$auditOk): void {
                                $auditOk = (new PdoRndExcellenceRepository(Database::pdo()))->appendEvent(
                                    $programId,
                                    'program',
                                    $programId,
                                    'rnd_gate_decision',
                                    $decideReviewer,
                                    [
                                        'program_id' => $programId,
                                        'review_id' => $reviewId,
                                        'phase' => $decidePhase,
                                        'decision' => $decideDecision,
                                        'reviewer' => $decideReviewer,
                                        'reviewer_user_id' => $decideReviewerUserId,
                                        'reviewer_account' => $decideReviewerAccount,
                                        'signoffs' => $decideSignoffs,
                                        'signoff_accounts' => $persistedSignoffs,
                                        'decider_account' => $decideReviewerAccount,
                                        'basis' => $gateBasis,
                                    ],
                                    RndGateGuard::strictEnabled()
                                );
                            }
                        );
                        if ($auditOk !== true && !RndGateGuard::strictEnabled()) {
                            Cui::flash('rnd_warning', '门禁决策已记录，但审计事件写入失败，请人工补录');
                        }
                        $redirect = '/rnd/programs/' . $programId;
                        Cui::flash('rnd_notice', '阶段门评审已记录');
                        break;
                    case '/rnd/programs/deliverable':
                        $programId = (int) ($_POST['program_id'] ?? 0);
                        (new PdoRndProgramRepository(Database::pdo()))->updateDeliverable(
                            $programId,
                            (int) ($_POST['deliverable_id'] ?? 0),
                            (string) ($_POST['status'] ?? ''),
                            (string) ($_POST['owner'] ?? ''),
                            (string) ($_POST['note'] ?? '')
                        );
                        $redirect = '/rnd/programs/' . $programId;
                        Cui::flash('rnd_notice', '交付物状态已更新');
                        break;
                    case '/rnd/programs/discipline':
                        $programId = (int) ($_POST['program_id'] ?? 0);
                        (new PdoRndProgramRepository(Database::pdo()))->updateDiscipline(
                            $programId,
                            (string) ($_POST['phase'] ?? ''),
                            (string) ($_POST['discipline'] ?? ''),
                            (string) ($_POST['status'] ?? ''),
                            (string) ($_POST['owner'] ?? '')
                        );
                        $redirect = '/rnd/programs/' . $programId;
                        Cui::flash('rnd_notice', '职能状态已更新');
                        break;
                    case '/rnd/programs/final-item':
                        $programId = (int) ($_POST['program_id'] ?? 0);
                        $finalItemId = (int) ($_POST['item_id'] ?? 0);
                        $finalItemStatus = (string) ($_POST['status'] ?? '');
                        $finalItemOwner = (string) ($_POST['owner'] ?? '');
                        $finalItemEvidence = (string) ($_POST['evidence'] ?? '');
                        $finalItemNote = (string) ($_POST['note'] ?? '');
                        // 状态机与证据/豁免校验由领域引擎统一裁决（HTTP 写路径不得绕过）。
                        $finalItemContext = RndProgramPageData::engine();
                        if (($finalItemContext['source'] ?? '') !== 'database') {
                            throw new RuntimeException('程序数据不可用，无法校验 Final Item 状态迁移');
                        }
                        $finalItemContext['engine']->withFinalItemStatus(
                            (string) $programId,
                            (string) $finalItemId,
                            $finalItemStatus,
                            $finalItemOwner,
                            $finalItemEvidence,
                            $finalItemNote
                        );
                        (new PdoRndProgramRepository(Database::pdo()))->updateFinalItem(
                            $programId,
                            $finalItemId,
                            $finalItemStatus,
                            $finalItemOwner,
                            $finalItemEvidence,
                            $finalItemNote
                        );
                        if (!str_starts_with($redirect, '/rnd/final-items')) {
                            $redirect = '/rnd/programs/' . $programId;
                        }
                        Cui::flash('rnd_notice', 'Final Design Item 状态已更新');
                        break;
                    case '/rnd/excellence/assessment':
                        $programId = (int) ($_POST['program_id'] ?? 0);
                        if ($programId < 1) {
                            throw new InvalidArgumentException('请选择研发程序');
                        }
                        // 防孤儿：评估必须挂在存在的 R&D 程序上。
                        (new PdoRndProgramRepository(Database::pdo()))->findProgram($programId);
                        $craft = [];
                        foreach (['simplicity', 'design', 'integration', 'quality', 'experience'] as $craftKey) {
                            $craft[$craftKey] = (int) ($_POST['craft_' . $craftKey] ?? 0);
                        }
                        $claims = [];
                        foreach (preg_split('/\r?\n/', (string) ($_POST['claims'] ?? '')) ?: [] as $claimLine) {
                            $claimLine = trim($claimLine);
                            if ($claimLine === '') {
                                continue;
                            }
                            $parts = array_map('trim', explode('|', $claimLine));
                            if ($parts[0] === '') {
                                continue;
                            }
                            $claims[] = [
                                'claim' => $parts[0],
                                'evidence' => $parts[1] ?? '',
                                'verified' => isset($parts[2]) ? in_array(strtolower($parts[2]), ['1', 'true', 'yes', 'y', '是'], true) : false,
                            ];
                        }
                        $excellenceRepo = new PdoRndExcellenceRepository(Database::pdo());
                        $loadedProgramId = trim((string) ($_POST['loaded_program_id'] ?? ''));
                        $sessionLoadedProgram = (string) ($_SESSION['rnd_excellence_loaded_program'] ?? '');
                        if ($loadedProgramId !== '' && ($loadedProgramId !== (string) $programId
                            || ($sessionLoadedProgram !== '' && $sessionLoadedProgram !== $loadedProgramId))) {
                            throw new InvalidArgumentException('程序已切换，请重新载入评估');
                        }
                        $loadedVersion = (string) ($_POST['loaded_version'] ?? '');
                        $currentVersion = RndExcellencePageData::assessmentVersion((string) $programId);
                        if ($loadedVersion !== '' && $currentVersion !== '' && !hash_equals($currentVersion, $loadedVersion)) {
                            throw new InvalidArgumentException('评估已被他人更新，请重新载入');
                        }
                        $currentAssessment = $excellenceRepo->assessment($programId);
                        if ($currentAssessment !== null) {
                            $currentSecrecy = strtolower((string) ($currentAssessment['secrecy'] ?? 'internal'));
                            if ($currentSecrecy !== '' && !RndExcellencePageData::canViewSecrecy($currentSecrecy)) {
                                throw new InvalidArgumentException('当前程序密级受限，禁止覆盖评估');
                            }
                        }
                        $secrecyLevel = strtolower(trim((string) ($_POST['secrecy'] ?? 'internal')));
                        if ($secrecyLevel === 'secret' && !Auth::can('rnd.excellence.secret')) {
                            throw new InvalidArgumentException('仅管理员可提交绝密（secret）评估');
                        }
                        $excellenceRepo->saveAssessment($programId, [
                            'vision' => [
                                'user' => (string) ($_POST['vision_user'] ?? ''),
                                'pain' => (string) ($_POST['vision_pain'] ?? ''),
                                'north_star' => (string) ($_POST['vision_north_star'] ?? ''),
                                'not_doing' => (string) ($_POST['vision_not_doing'] ?? ''),
                                'mission' => (string) ($_POST['vision_mission'] ?? ''),
                                'success_metric' => (string) ($_POST['vision_success_metric'] ?? ''),
                                'dri' => (string) ($_POST['vision_dri'] ?? ''),
                            ],
                            'team' => [
                                'size' => (int) ($_POST['team_size'] ?? 0),
                                'a_players' => (int) ($_POST['team_a_players'] ?? 0),
                                'key_roles' => array_values(array_filter(array_map('trim', explode(',', (string) ($_POST['team_key_roles'] ?? ''))), static fn (string $v): bool => $v !== '')),
                                'committee_risk' => !empty($_POST['team_committee_risk']),
                            ],
                            'craft' => $craft,
                            'demo' => [
                                'evidence_type' => (string) ($_POST['demo_evidence_type'] ?? ''),
                                'evidence_ref' => (string) ($_POST['demo_evidence_ref'] ?? ''),
                            ],
                            'ship' => [
                                'milestone_committed' => (string) ($_POST['ship_committed'] ?? ''),
                                'milestone_actual' => (string) ($_POST['ship_actual'] ?? ''),
                                'delay_reason' => (string) ($_POST['ship_delay_reason'] ?? ''),
                                'tradeoffs' => array_values(array_filter(array_map('trim', explode(',', (string) ($_POST['ship_tradeoffs'] ?? ''))), static fn (string $v): bool => $v !== '')),
                            ],
                            'review' => [
                                'cadence' => (string) ($_POST['review_cadence'] ?? ''),
                                'last_review' => (string) ($_POST['review_last'] ?? ''),
                                'next_review' => (string) ($_POST['review_next'] ?? ''),
                            ],
                            'secrecy' => $secrecyLevel,
                            'redlines' => array_values(array_filter(array_map('trim', explode(',', (string) ($_POST['redlines'] ?? ''))), static fn (string $v): bool => $v !== '')),
                            'claims' => $claims,
                            'dri_scopes' => [
                                'stage' => (string) ($_POST['dri_stage'] ?? ''),
                                'checks' => (string) ($_POST['dri_checks'] ?? ''),
                                'tasks' => (string) ($_POST['dri_tasks'] ?? ''),
                                'risks' => (string) ($_POST['dri_risks'] ?? ''),
                                'decisions' => (string) ($_POST['dri_decisions'] ?? ''),
                            ],
                        ], (string) (Auth::user()['name'] ?? '系统'));
                        $redirect = '/rnd/excellence?program_id=' . $programId;
                        Cui::flash('rnd_notice', '产品卓越评估已保存（迭代2 持久化）');
                        break;
                    case '/rnd/excellence/focus':
                        $focusProgramId = (int) ($_POST['program_id'] ?? 0);
                        if ($focusProgramId > 0) {
                            (new PdoRndProgramRepository(Database::pdo()))->findProgram($focusProgramId);
                        }
                        $excellenceRepo = new PdoRndExcellenceRepository(Database::pdo());
                        $excellenceRepo->addFocusItem([
                            'program_id' => $focusProgramId > 0 ? $focusProgramId : null,
                            'action' => (string) ($_POST['action'] ?? 'defer'),
                            'title' => (string) ($_POST['title'] ?? ''),
                            'reason' => (string) ($_POST['reason'] ?? ''),
                            'revisit_condition' => (string) ($_POST['revisit_condition'] ?? ''),
                        ], (string) (Auth::user()['name'] ?? '系统'));
                        $redirect = '/rnd/excellence';
                        Cui::flash('rnd_notice', 'Kill/Defer 决策已记录');
                        break;
                    case '/rnd/excellence/review':
                        $reviewProgramId = (int) ($_POST['program_id'] ?? 0);
                        if ($reviewProgramId < 1) {
                            throw new InvalidArgumentException('请选择研发程序');
                        }
                        (new PdoRndProgramRepository(Database::pdo()))->findProgram($reviewProgramId);
                        $excellenceRepo = new PdoRndExcellenceRepository(Database::pdo());
                        $excellenceRepo->addReview([
                            'program_id' => $reviewProgramId,
                            'stage_code' => (string) ($_POST['stage_code'] ?? ''),
                            'review_type' => (string) ($_POST['review_type'] ?? 'product_review'),
                            'scheduled_at' => (string) ($_POST['scheduled_at'] ?? ''),
                            'attendees' => array_values(array_filter(array_map('trim', explode(',', (string) ($_POST['attendees'] ?? ''))), static fn (string $v): bool => $v !== '')),
                            'note' => (string) ($_POST['note'] ?? ''),
                            'actor' => (string) (Auth::user()['name'] ?? '系统'),
                        ]);
                        $redirect = '/rnd/excellence';
                        Cui::flash('rnd_notice', '评审日程已创建');
                        break;
                    case '/rnd/excellence/review-status':
                        $excellenceRepo = new PdoRndExcellenceRepository(Database::pdo());
                        $excellenceRepo->updateReviewStatus(
                            (int) ($_POST['review_id'] ?? 0),
                            (string) ($_POST['status'] ?? ''),
                            (string) (Auth::user()['name'] ?? '系统')
                        );
                        $redirect = '/rnd/excellence';
                        Cui::flash('rnd_notice', '评审状态已更新');
                        break;
                    case '/rnd/disciplines/item':
                        $fmProgramId = (int) ($_POST['program_id'] ?? 0);
                        if ($fmProgramId < 1) {
                            throw new InvalidArgumentException('请选择研发程序');
                        }
                        (new PdoRndProgramRepository(Database::pdo()))->findProgram($fmProgramId);
                        $fmRepo = new PdoRndFunctionMatrixRepository(Database::pdo());
                        $fmItem = $fmRepo->addItem($fmProgramId, [
                            'function' => (string) ($_POST['function'] ?? ''),
                            'title' => (string) ($_POST['title'] ?? ''),
                            'status' => (string) ($_POST['status'] ?? 'planned'),
                            'critical' => !empty($_POST['critical']),
                            'deliverable' => (string) ($_POST['deliverable'] ?? ''),
                            'owner' => (string) ($_POST['owner'] ?? ''),
                            'evidence' => (string) ($_POST['evidence'] ?? ''),
                        ]);
                        (new PdoRndExcellenceRepository(Database::pdo()))->appendEvent(
                            $fmProgramId,
                            'function_item',
                            (int) ($fmItem['id'] ?? 0),
                            'item_added',
                            (string) (Auth::user()['name'] ?? ''),
                            ['function' => $fmItem['function'] ?? '', 'title' => $fmItem['title'] ?? '', 'status' => $fmItem['status'] ?? '']
                        );
                        $redirect = '/rnd/disciplines';
                        Cui::flash('rnd_notice', '职能工作事项已新增');
                        break;
                    case '/rnd/disciplines/item-status':
                        $fmItemId = (int) ($_POST['item_id'] ?? 0);
                        if ($fmItemId < 1) {
                            throw new InvalidArgumentException('请选择工作事项');
                        }
                        $fmRepo = new PdoRndFunctionMatrixRepository(Database::pdo());
                        $fmItemBefore = $fmRepo->findItem($fmItemId);
                        if ($fmItemBefore === null) {
                            throw new InvalidArgumentException('工作事项不存在');
                        }
                        $fmNewStatus = (string) ($_POST['status'] ?? '');
                        $fmImpact = RndFunctionMatrixPageData::changeImpact(
                            (int) ($fmItemBefore['program_id'] ?? 0),
                            'item',
                            $fmItemId,
                            $fmNewStatus
                        );
                        $fmChanged = $fmRepo->updateItemStatus($fmItemId, $fmNewStatus);
                        if ($fmChanged) {
                            (new PdoRndExcellenceRepository(Database::pdo()))->appendEvent(
                                (int) ($fmItemBefore['program_id'] ?? 0),
                                'function_item',
                                $fmItemId,
                                'item_status_changed',
                                (string) (Auth::user()['name'] ?? ''),
                                [
                                    'item_id' => $fmItemId,
                                    'from' => (string) ($fmItemBefore['status'] ?? ''),
                                    'to' => $fmNewStatus,
                                    'title' => (string) ($fmItemBefore['title'] ?? ''),
                                    'function' => (string) ($fmItemBefore['function'] ?? ''),
                                    'impact_allowed' => ($fmImpact['allowed'] ?? false) === true,
                                    'impact_delta' => (array) ($fmImpact['delta'] ?? []),
                                ]
                            );
                            Cui::flash('rnd_notice', '工作事项状态已更新');
                        } else {
                            Cui::flash('rnd_error', '状态未变化或更新冲突');
                        }
                        $redirect = '/rnd/disciplines';
                        break;
                    case '/rnd/disciplines/feature-status':
                        $fmFeatureId = (int) ($_POST['feature_id'] ?? 0);
                        if ($fmFeatureId < 1) {
                            throw new InvalidArgumentException('请选择概念特性');
                        }
                        $fmRepo = new PdoRndFunctionMatrixRepository(Database::pdo());
                        $fmFeatureBefore = $fmRepo->findFeature($fmFeatureId);
                        if ($fmFeatureBefore === null) {
                            throw new InvalidArgumentException('概念特性不存在');
                        }
                        $fmNewFeatureStatus = (string) ($_POST['status'] ?? '');
                        $fmFeatureImpact = RndFunctionMatrixPageData::changeImpact(
                            (int) ($fmFeatureBefore['program_id'] ?? 0),
                            'feature',
                            $fmFeatureId,
                            $fmNewFeatureStatus
                        );
                        $fmFeatureChanged = $fmRepo->updateFeatureStatus($fmFeatureId, $fmNewFeatureStatus);
                        if ($fmFeatureChanged) {
                            (new PdoRndExcellenceRepository(Database::pdo()))->appendEvent(
                                (int) ($fmFeatureBefore['program_id'] ?? 0),
                                'concept_feature',
                                $fmFeatureId,
                                'feature_status_changed',
                                (string) (Auth::user()['name'] ?? ''),
                                [
                                    'feature_id' => $fmFeatureId,
                                    'from' => (string) ($fmFeatureBefore['status'] ?? ''),
                                    'to' => $fmNewFeatureStatus,
                                    'name' => (string) ($fmFeatureBefore['name'] ?? ''),
                                    'function' => (string) ($fmFeatureBefore['function'] ?? ''),
                                    'impact_allowed' => ($fmFeatureImpact['allowed'] ?? false) === true,
                                    'impact_delta' => (array) ($fmFeatureImpact['delta'] ?? []),
                                ]
                            );
                            Cui::flash('rnd_notice', '概念特性状态已更新');
                        } else {
                            Cui::flash('rnd_error', '状态未变化或更新冲突');
                        }
                        $redirect = '/rnd/disciplines';
                        break;
                    case '/rnd/disciplines/feature':
                        $fmProgramId = (int) ($_POST['program_id'] ?? 0);
                        if ($fmProgramId < 1) {
                            throw new InvalidArgumentException('请选择研发程序');
                        }
                        (new PdoRndProgramRepository(Database::pdo()))->findProgram($fmProgramId);
                        $fmRepo = new PdoRndFunctionMatrixRepository(Database::pdo());
                        $fmFeature = $fmRepo->addFeature($fmProgramId, [
                            'name' => (string) ($_POST['name'] ?? ''),
                            'function' => (string) ($_POST['function'] ?? ''),
                            'status' => (string) ($_POST['status'] ?? 'defined'),
                            'critical' => !empty($_POST['critical']),
                            'evidence' => (string) ($_POST['evidence'] ?? ''),
                        ]);
                        (new PdoRndExcellenceRepository(Database::pdo()))->appendEvent(
                            $fmProgramId,
                            'concept_feature',
                            (int) ($fmFeature['id'] ?? 0),
                            'feature_added',
                            (string) (Auth::user()['name'] ?? ''),
                            ['name' => $fmFeature['name'] ?? '', 'function' => $fmFeature['function'] ?? '', 'status' => $fmFeature['status'] ?? '']
                        );
                        $redirect = '/rnd/disciplines';
                        Cui::flash('rnd_notice', '产品概念特性已新增');
                        break;
                    case '/rnd/disciplines/finance':
                        $fmProgramId = (int) ($_POST['program_id'] ?? 0);
                        if ($fmProgramId < 1) {
                            throw new InvalidArgumentException('请选择研发程序');
                        }
                        (new PdoRndProgramRepository(Database::pdo()))->findProgram($fmProgramId);
                        $fmRepo = new PdoRndFunctionMatrixRepository(Database::pdo());
                        $fmFinance = $fmRepo->addFinanceSnapshot($fmProgramId, [
                            'budget' => (float) ($_POST['budget'] ?? 0),
                            'committed' => (float) ($_POST['committed'] ?? 0),
                            'spent' => (float) ($_POST['spent'] ?? 0),
                            'forecast' => (float) ($_POST['forecast'] ?? 0),
                            'unit_cost' => (float) ($_POST['unit_cost'] ?? 0),
                            'price' => (float) ($_POST['price'] ?? 0),
                            'volume' => (int) ($_POST['volume'] ?? 0),
                            'note' => (string) ($_POST['note'] ?? ''),
                            'captured_by' => (string) (Auth::user()['name'] ?? ''),
                        ]);
                        (new PdoRndExcellenceRepository(Database::pdo()))->appendEvent(
                            $fmProgramId,
                            'finance_snapshot',
                            (int) ($fmFinance['id'] ?? 0),
                            'finance_snapshot_added',
                            (string) (Auth::user()['name'] ?? ''),
                            ['budget' => $fmFinance['budget'] ?? 0, 'forecast' => $fmFinance['forecast'] ?? 0]
                        );
                        $redirect = '/rnd/disciplines';
                        Cui::flash('rnd_notice', '研发财务快照已保存（append-only）');
                        break;
                    case '/rnd/disciplines/hardware':
                        $fmProgramId = (int) ($_POST['program_id'] ?? 0);
                        if ($fmProgramId < 1) {
                            throw new InvalidArgumentException('请选择研发程序');
                        }
                        (new PdoRndProgramRepository(Database::pdo()))->findProgram($fmProgramId);
                        $hardwareRepo = new PdoRndExcellenceRepository(Database::pdo());
                        $hardwareAssessment = $hardwareRepo->assessment($fmProgramId) ?? [];
                        if ($hardwareAssessment !== []) {
                            $existingSecrecy = strtolower((string) ($hardwareAssessment['secrecy'] ?? 'internal'));
                            if ($existingSecrecy !== '' && !RndExcellencePageData::canViewSecrecy($existingSecrecy)) {
                                throw new InvalidArgumentException('当前程序密级受限，禁止覆盖硬件评估');
                            }
                        }
                        $tradeoff = [];
                        $tradeoffDecision = trim((string) ($_POST['tradeoff_decision'] ?? ''));
                        if ($tradeoffDecision !== '') {
                            $tradeoff[] = [
                                'decision' => $tradeoffDecision,
                                'option_a' => (string) ($_POST['tradeoff_option_a'] ?? ''),
                                'option_b' => (string) ($_POST['tradeoff_option_b'] ?? ''),
                                'impact' => (string) ($_POST['tradeoff_impact'] ?? ''),
                                'dropped' => (string) ($_POST['tradeoff_dropped'] ?? ''),
                                'cost_delta' => (float) ($_POST['tradeoff_cost_delta'] ?? 0),
                                'modular' => !empty($_POST['tradeoff_modular']),
                                'thickness_delta_mm' => (float) ($_POST['tradeoff_thickness_delta_mm'] ?? 0),
                                'weight_delta_g' => (float) ($_POST['tradeoff_weight_delta_g'] ?? 0),
                                'connector_cycles' => (int) ($_POST['tradeoff_connector_cycles'] ?? 0),
                            ];
                        }
                        $existingHardware = is_array($hardwareAssessment['hardware'] ?? null) ? $hardwareAssessment['hardware'] : [];
                        $hardwareAssessment['hardware'] = array_replace($existingHardware, [
                            'tradeoffs' => $tradeoff !== [] ? $tradeoff : (array) ($existingHardware['tradeoffs'] ?? []),
                            'prototype_rounds' => (int) ($_POST['prototype_rounds'] ?? 0),
                            'thermal' => [
                                'validated' => !empty($_POST['thermal_validated']),
                                'max_surface_c' => (float) ($_POST['thermal_max_surface_c'] ?? 0),
                            ],
                            'battery' => [
                                'validated' => !empty($_POST['battery_validated']),
                                'wh' => (float) ($_POST['battery_wh'] ?? 0),
                                'hours' => (float) ($_POST['battery_hours'] ?? 0),
                            ],
                            'sustained_load' => [
                                'load_minutes' => (int) ($_POST['sustained_load_minutes'] ?? 0),
                                'max_surface_c' => (float) ($_POST['sustained_max_surface_c'] ?? 0),
                                'battery_hours' => (float) ($_POST['sustained_battery_hours'] ?? 0),
                                'throttled' => !empty($_POST['sustained_throttled']),
                            ],
                            'repair_evidence' => [
                                'disassembly_steps' => (int) ($_POST['repair_disassembly_steps'] ?? 0),
                                'key_parts_reachable' => !empty($_POST['repair_key_parts_reachable']),
                                'tools' => array_values(array_filter(array_map('trim', explode(',', (string) ($_POST['repair_tools'] ?? ''))), static fn (string $v): bool => $v !== '')),
                                'fasteners_standard' => !empty($_POST['repair_fasteners_standard']),
                            ],
                            'spare_parts_years' => (int) ($_POST['spare_parts_years'] ?? 0),
                            'manual_available' => !empty($_POST['manual_available']),
                            'key_modules_replaceable' => !empty($_POST['key_modules_replaceable']),
                            'service_kit' => [
                                'parts' => !empty($_POST['service_parts']),
                                'tools' => !empty($_POST['service_tools']),
                                'manual' => !empty($_POST['service_manual']),
                                'diagnostics' => !empty($_POST['service_diagnostics']),
                            ],
                            'battery_replace_time_min' => (int) ($_POST['battery_replace_time_min'] ?? 0),
                            'repair_evidence_meta' => [
                                'score' => trim((string) ($_POST['repair_score'] ?? '')) !== '' ? (float) ($_POST['repair_score'] ?? 0) : null,
                                'source' => (string) ($_POST['repair_score_source'] ?? ''),
                                'method' => (string) ($_POST['repair_score_method'] ?? ''),
                                'guarantee_years' => (int) ($_POST['guarantee_years'] ?? 0),
                                'spare_part_price_index' => trim((string) ($_POST['spare_part_price_index'] ?? '')) !== '' ? (float) ($_POST['spare_part_price_index'] ?? 0) : null,
                            ],
                            'ai_design' => [
                                'assisted' => !empty($_POST['ai_assisted']),
                                'tool' => (string) ($_POST['ai_tool'] ?? ''),
                                'reviewer' => (string) ($_POST['ai_reviewer'] ?? ''),
                                'evidence' => (string) ($_POST['ai_evidence'] ?? ''),
                                'iterations' => (int) ($_POST['ai_iterations'] ?? 0),
                            ],
                            'regulatory_scope' => [
                                'status' => (string) ($_POST['regulatory_scope_status'] ?? ''),
                                'note' => (string) ($_POST['regulatory_scope_note'] ?? ''),
                            ],
                            'new_sku' => !empty($_POST['new_sku']),
                            'sku_deletion' => (string) ($_POST['sku_deletion'] ?? ''),
                            'serviceability' => [
                                'decision' => (string) ($_POST['serviceability_decision'] ?? ''),
                                'reason' => (string) ($_POST['serviceability_reason'] ?? ''),
                            ],
                        ]);
                        $batteryChoice = (string) ($_POST['battery_replaceable'] ?? '');
                        if ($batteryChoice === 'yes' || $batteryChoice === 'no') {
                            $hardwareAssessment['hardware']['battery_replaceable_by_user'] = $batteryChoice === 'yes';
                        }
                        $batteryDate = trim((string) ($_POST['battery_applies_date'] ?? ''));
                        if ($batteryDate !== '') {
                            $hardwareAssessment['hardware']['battery_applies_date'] = $batteryDate;
                        }
                        $batteryException = trim((string) ($_POST['battery_exception_note'] ?? ''));
                        if ($batteryException !== '') {
                            $hardwareAssessment['hardware']['battery_exception_note'] = $batteryException;
                        }
                        $hardwareRepo->saveAssessment($fmProgramId, $hardwareAssessment, (string) (Auth::user()['name'] ?? ''));
                        $hardwareBlockers = (new RndExcellenceEngine([]))->hardwareGateBlockers($hardwareAssessment['hardware']);
                        $hardwareRepo->appendEvent(
                            $fmProgramId,
                            'assessment',
                            0,
                            'hardware_saved',
                            (string) (Auth::user()['name'] ?? ''),
                            [
                                'program_id' => $fmProgramId,
                                'gates_passed' => max(0, 6 - count($hardwareBlockers)),
                                'blockers' => count($hardwareBlockers),
                                'has_sustained_load' => !empty($hardwareAssessment['hardware']['sustained_load']),
                                'has_repair_evidence' => !empty($hardwareAssessment['hardware']['repair_evidence']),
                                'modular_rows' => count(array_filter((array) ($hardwareAssessment['hardware']['tradeoffs'] ?? []), static fn (array $row): bool => !empty($row['modular']))),
                            ]
                        );
                        $redirect = '/rnd/disciplines';
                        Cui::flash('rnd_notice', $hardwareBlockers === [] ? '笔电硬件门禁已保存（6/6 通过）' : '笔电硬件数据已保存；仍有 ' . count($hardwareBlockers) . ' 项未通过');
                        break;
                    default:
                        throw new RuntimeException('未知研发管理操作');
                }
            } catch (Throwable $e) {
                if ($path === '/rnd/programs/decide') {
                    Cui::flash('rnd_old_input', json_encode([
                        'note' => mb_substr((string) ($_POST['note'] ?? ''), 0, 200),
                        'decision' => (string) ($_POST['decision'] ?? ''),
                        'phase' => (string) ($_POST['phase'] ?? ''),
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                }
                Cui::flash('rnd_error', UserError::message($e, '操作失败'));
            }
            header('Location: ' . Cui::url($redirect));
            return;
        }

        if ($path === '/files' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/files')); return; }
            $uid = (int) (Auth::user()['id'] ?? 0);
            try {
                if (!Auth::hasDatabaseIdentity() || !Database::configured()) { throw new RuntimeException('文件管理需要数据库账号登录（演示账号无文件空间）'); }
                $repo = new PdoFileRepository(Database::pdo());
                $enterpriseId = $repo->enterpriseIdForUser($uid);
                $action = (string) ($_POST['action'] ?? '');
                $fileKey = (string) ($_POST['file_key'] ?? '');
                $redirect = '/files';
                if ($action === 'link_upload') {
                    $objectType = FileLinkPolicy::objectType((string) ($_POST['object_type'] ?? ''));
                    $objectId = trim((string) ($_POST['object_id'] ?? ''));
                    if ($objectId === '' || $objectId !== (string) (int) $objectId) { throw new InvalidArgumentException('关联对象非法'); }
                    if (!Auth::can('listing.create') && Auth::role() !== 'admin') { throw new RuntimeException('没有物料附件上传权限'); }
                    if (!FileLinkAccessPolicy::canAttach(Database::pdo(), $uid, Auth::role(), $objectType, $objectId)) {
                        AppLog::info('file.link_denied', ['user_id' => $uid, 'object_type' => $objectType, 'object_id' => $objectId, 'role' => Auth::role()]);
                        throw new RuntimeException('无权关联该对象');
                    }
                    $upload = $_FILES['file'] ?? null;
                    if (!is_array($upload)) { throw new RuntimeException('未选择文件'); }
                    $storage = new LocalFileStorage(FilePolicy::storageRoot());
                    $stored = $storage->store($upload, (string) ($upload['type'] ?? ''));
                    $res = $repo->create($uid, $enterpriseId, $stored, 'material', FilePolicy::normalizeVisibility((string) ($_POST['visibility'] ?? 'public')));
                    $fileId = (int) ($res['id'] ?? 0);
                    if ($fileId < 1) { $row = $repo->findOwned((string) $res['file_key'], $uid); $fileId = (int) ($row['id'] ?? 0); }
                    $rawReturn = (string) ($_POST['return'] ?? '/files');
                    $safeReturn = Cui::safeInternalPath($rawReturn, '/files');
                    $redirect = (str_starts_with($safeReturn, '/') && !str_starts_with($safeReturn, '//')) ? $safeReturn : '/files';
                    $repo->linkObject($fileId, $objectType, $objectId, (string) ($_POST['link_role'] ?? 'attachment'), !empty($_POST['is_primary']), 0, $uid, (string) ($_POST['object_label'] ?? ''), $safeReturn);
                    AppLog::info('file.link_upload', ['user_id' => $uid, 'file_key' => (string) $res['file_key'], 'object_type' => $objectType, 'object_id' => $objectId]);
                    Cui::flash('file_notice', '附件已上传并关联到' . FileLinkPolicy::objectLabel($objectType));
                } elseif ($action === 'upload') {
                    $upload = $_FILES['file'] ?? null;
                    if (!is_array($upload)) { throw new RuntimeException('未选择文件'); }
                    $storage = new LocalFileStorage(FilePolicy::storageRoot());
                    $stored = $storage->store($upload, (string) ($upload['type'] ?? ''));
                    $res = $repo->create(
                        $uid,
                        $enterpriseId,
                        $stored,
                        FilePolicy::normalizeCategory((string) ($_POST['category'] ?? 'general')),
                        FilePolicy::normalizeVisibility((string) ($_POST['visibility'] ?? 'private'))
                    );
                    AppLog::info('file.upload', [
                        'user_id' => $uid,
                        'file_key' => (string) $res['file_key'],
                        'size' => (int) $stored['size'],
                        'sha256' => (string) $stored['sha256'],
                        'dedup' => (bool) $res['dedup'],
                    ]);
                    Cui::flash('file_notice', $res['dedup'] ? '文件已存在，秒传完成（未重复占用配额）' : '文件上传成功');
                } elseif ($action === 'share') {
                    $share = $repo->share($fileKey, $uid, FilePolicy::SHARE_TTL_HOURS);
                    AppLog::info('file.share', ['user_id' => $uid, 'file_key' => $fileKey, 'ttl_hours' => FilePolicy::SHARE_TTL_HOURS]);
                    Cui::flash('file_notice', '分享链接（' . FilePolicy::SHARE_TTL_HOURS . ' 小时有效，仅所有者可创建）：' . Cui::url('/files/download?token=' . $share));
                } elseif ($action === 'unshare') {
                    $revoked = $repo->revokeSharesForFile($fileKey, $uid);
                    AppLog::info('file.unshare', ['user_id' => $uid, 'file_key' => $fileKey, 'revoked' => $revoked]);
                    Cui::flash('file_notice', $revoked > 0 ? '已撤销 ' . $revoked . ' 个分享链接' : '该文件当前没有有效分享链接');
                } elseif ($action === 'trash') {
                    $repo->trash($fileKey, $uid);
                    AppLog::info('file.trash', ['user_id' => $uid, 'file_key' => $fileKey]);
                    Cui::flash('file_notice', '已移入回收站（软删除，磁盘文件与记录均保留）');
                } elseif ($action === 'restore') {
                    $repo->restore($fileKey, $uid);
                    AppLog::info('file.restore', ['user_id' => $uid, 'file_key' => $fileKey]);
                    Cui::flash('file_notice', '已从回收站恢复');
                } else {
                    throw new RuntimeException('未知的文件操作');
                }
            } catch (Throwable $e) { Cui::flash('file_error', UserError::message($e, '操作失败')); }
            header('Location: ' . Cui::url($redirect));
            return;
        }

        if ($path === '/files/download' && $method === 'GET') {
            try {
                if (!Database::configured()) { http_response_code(404); return; }
                $repo = new PdoFileRepository(Database::pdo());
                $userId = self::fileUserId();
                $access = self::resolveFileAccess(
                    $repo,
                    (string) ($_GET['key'] ?? ''),
                    (string) ($_GET['token'] ?? ''),
                    $userId,
                    $userId !== null ? $repo->enterpriseIdForUser($userId) : null
                );
                if ($access === null && $userId === null && trim((string) ($_GET['token'] ?? '')) === '') {
                    // 物料规格书例外：已上架物料的 public datasheet 允许匿名只读下载。
                    $access = self::publicDatasheetAccess($repo, (string) ($_GET['key'] ?? ''));
                }
                if ($access === null) {
                    // 分享令牌无效 → 404（资源不存在）；无凭证访问 → 401 触发登录语义。
                    http_response_code(trim((string) ($_GET['token'] ?? '')) !== '' ? 404 : ($userId === null ? 401 : 404));
                    return;
                }
                $file = $access['file'];
                $storage = new LocalFileStorage(FilePolicy::storageRoot());
                $path = $storage->read((string) $file['stored_path']);
                $repo->logDownload((int) $file['id'], $userId, (string) ($_SERVER['REMOTE_ADDR'] ?? ''), $access['share_id']);
                AppLog::info('file.download', [
                    'user_id' => $userId,
                    'file_id' => (int) $file['id'],
                    'share_id' => $access['share_id'],
                ]);
                self::sendFileHeaders($file, $path, false);
                readfile($path);
            } catch (Throwable) { http_response_code(404); }
            return;
        }

        /* 原始内容：用于 <img>/<iframe> 内联预览；只对白名单类型 inline，其余强制下载。 */
        if ($path === '/files/raw' && $method === 'GET') {
            try {
                if (!Database::configured()) { http_response_code(404); return; }
                $repo = new PdoFileRepository(Database::pdo());
                $userId = self::fileUserId();
                $access = self::resolveFileAccess(
                    $repo,
                    (string) ($_GET['key'] ?? ''),
                    (string) ($_GET['token'] ?? ''),
                    $userId,
                    $userId !== null ? $repo->enterpriseIdForUser($userId) : null
                );
                if ($access === null && $userId === null && trim((string) ($_GET['token'] ?? '')) === '') {
                    // 物料规格书例外：已上架物料的 public datasheet 允许匿名只读内联。
                    $access = self::publicDatasheetAccess($repo, (string) ($_GET['key'] ?? ''));
                }
                if ($access === null) {
                    // 分享令牌无效 → 404（资源不存在）；无凭证访问 → 401 触发登录语义。
                    http_response_code(trim((string) ($_GET['token'] ?? '')) !== '' ? 404 : ($userId === null ? 401 : 404));
                    return;
                }
                $file = $access['file'];
                $storage = new LocalFileStorage(FilePolicy::storageRoot());
                $path = $storage->read((string) $file['stored_path']);
                $inline = FilePolicy::isInlineMime((string) $file['mime_type']);
                if (!$inline) {
                    try {
                        $repo->logDownload((int) ($file['id'] ?? 0), $userId, (string) ($_SERVER['REMOTE_ADDR'] ?? ''), isset($access['share_id']) ? (int) $access['share_id'] : null);
                    } catch (Throwable $archiveError) {
                        AppLog::warning(__FILE__, $archiveError);
                    }
                }
                AppLog::info('file.raw', [
                    'file_id' => (int) ($file['id'] ?? 0),
                    'user_id' => $userId,
                    'share_id' => isset($access['share_id']) ? (int) $access['share_id'] : null,
                    'inline' => $inline,
                ]);
                self::sendFileHeaders($file, $path, $inline);
                readfile($path);
            } catch (Throwable) { http_response_code(404); }
            return;
        }

        /* 文件预览页：文本/CSV 服务端渲染，图片/PDF 走 /files/raw 内联。 */
        if ($path === '/files/view' && $method === 'GET') {
            try {
                if (!Database::configured()) { CuiPage::notFound('文件功能未启用'); return; }
                $repo = new PdoFileRepository(Database::pdo());
                $userId = self::fileUserId();
                $key = trim((string) ($_GET['key'] ?? ''));
                $shareToken = trim((string) ($_GET['token'] ?? ''));
                $returnUrl = self::filePreviewReturnUrl();
                $access = null;
                if ($shareToken === '' && $userId === null) {
                    // 物料规格书例外：已上架物料的 public datasheet 允许匿名只读预览；
                    // 普通文件保持“未登录先登录”的原有边界。
                    $access = self::publicDatasheetAccess($repo, $key);
                    if ($access === null) {
                        $next = '/files/view?' . http_build_query(['key' => $key, 'return' => $returnUrl]);
                        header('Location: ' . Cui::url('/login?next=' . rawurlencode($next)));
                        return;
                    }
                } else {
                    $access = self::resolveFileAccess($repo, $key, $shareToken, $userId, $userId !== null ? $repo->enterpriseIdForUser($userId) : null, true);
                }
                if ($access === null) { CuiPage::notFound('文件不存在或无权访问'); return; }
                $file = $access['file'];
                $isOwner = (bool) $access['owner'];
                $links = $repo->objectsForFile((int) $file['id']);
                // 分享访客/匿名规格书没有文件管理权限：关闭预览默认回关联物料或首页，避免落到登录页。
                if ($returnUrl === '/files' && ((bool) $access['via_share'] || $userId === null)) {
                    $returnUrl = self::fileViewFallbackReturn($links) ?: '/';
                }
                $trashed = (string) $file['status'] === 'trashed';
                $kind = FilePolicy::previewKind((string) $file['original_name'], (string) $file['mime_type']);
                $textPreview = null;
                $csvPreview = null;
                $previewError = null;
                if ($kind === 'text' || $kind === 'csv') {
                    try {
                        if ((int) $file['size_bytes'] > FilePolicy::PREVIEW_MAX_BYTES) {
                            $previewError = '文件大于 ' . FilePolicy::formatBytes(FilePolicy::PREVIEW_MAX_BYTES) . '，不提供在线预览，请下载查看。';
                        } else {
                            $raw = (new LocalFileStorage(FilePolicy::storageRoot()))->readContents((string) $file['stored_path'], FilePolicy::PREVIEW_MAX_BYTES);
                            $parsed = FilePreview::text($raw);
                            if (!$parsed['ok']) {
                                $previewError = '文件编码无法解析（' . $parsed['reason'] . '），请下载查看。';
                            } else {
                                $textPreview = $parsed;
                                if ($kind === 'csv') { $csvPreview = FilePreview::csv($parsed['text']); }
                            }
                        }
                    } catch (Throwable $e) {
                        AppLog::warning(__FILE__, $e);
                        $previewError = '文件内容读取失败，请下载查看。';
                    }
                }
                $versions = $isOwner ? $repo->versionsForFile((string) $file['file_key'], (int) $userId) : [];
                CuiPage::render('file-view', [
                    'fileInfo' => $file,
                    'isOwner' => $isOwner,
                    'viaShare' => (bool) $access['via_share'],
                    'shareToken' => $shareToken,
                    'returnUrl' => $returnUrl,
                    'trashed' => $trashed,
                    'kind' => $kind,
                    'textPreview' => $textPreview,
                    'csvPreview' => $csvPreview,
                    'previewError' => $previewError,
                    'versions' => $versions,
                    'links' => $links,
                    'rawUrl' => self::fileUrl('/files/raw', $file, $shareToken),
                    'downloadUrl' => self::fileUrl('/files/download', $file, $shareToken),
                    'editUrl' => $isOwner ? self::fileUrl('/files/edit', $file, '') : '',
                ], ['title' => (string) $file['original_name'] . ' · 文件预览', 'active' => 'files', 'description' => '在线预览文件内容、版本与元数据。']);
            } catch (Throwable $e) {
                AppLog::error(__FILE__, $e);
                CuiPage::notFound('文件预览不可用');
            }
            return;
        }

        /* 在线编辑页：仅所有者、可编辑文本类型、active 文件。 */
        if ($path === '/files/edit' && $method === 'GET') {
            try {
                if (!Database::configured()) { CuiPage::notFound('文件功能未启用'); return; }
                $repo = new PdoFileRepository(Database::pdo());
                $userId = self::fileUserId();
                $key = trim((string) ($_GET['key'] ?? ''));
                if ($userId === null) {
                    header('Location: ' . Cui::url('/login?next=' . rawurlencode('/files/edit?key=' . rawurlencode($key))));
                    return;
                }
                $access = self::resolveFileAccess($repo, $key, '', $userId, $repo->enterpriseIdForUser($userId), true);
                if ($access === null) { CuiPage::notFound('文件不存在或无权访问'); return; }
                $file = $access['file'];
                $blocked = null;
                if (!(bool) $access['owner']) { $blocked = '只有文件所有者可以在线编辑。'; }
                elseif ((string) $file['status'] !== 'active') { $blocked = '回收站中的文件不可编辑，请先恢复。'; }
                elseif (!FilePolicy::isEditable((string) $file['original_name'], (string) $file['mime_type'])) { $blocked = '该文件类型不支持在线编辑（当前支持 TXT / CSV 纯文本）。'; }
                elseif ((int) $file['size_bytes'] > FilePolicy::EDIT_MAX_BYTES) { $blocked = '文件超过在线编辑上限 ' . FilePolicy::formatBytes(FilePolicy::EDIT_MAX_BYTES) . '。'; }
                $content = '';
                if ($blocked === null) {
                    try {
                        $raw = (new LocalFileStorage(FilePolicy::storageRoot()))->readContents((string) $file['stored_path'], FilePolicy::EDIT_MAX_BYTES);
                        $parsed = FilePreview::text($raw);
                        if (!$parsed['ok']) { $blocked = '文件编码无法解析（' . $parsed['reason'] . '），暂不支持编辑。'; }
                        else { $content = $parsed['text']; }
                    } catch (Throwable $e) {
                        AppLog::warning(__FILE__, $e);
                        $blocked = '文件内容读取失败，请下载查看。';
                    }
                }
                CuiPage::render('file-edit', [
                    'fileInfo' => $file,
                    'blocked' => $blocked,
                    'content' => $content,
                    'language' => FilePolicy::editorLanguage((string) $file['original_name']),
                    'baseSha' => (string) $file['sha256'],
                    'maxBytes' => FilePolicy::EDIT_MAX_BYTES,
                    'viewUrl' => self::fileUrl('/files/view', $file, ''),
                    'downloadUrl' => self::fileUrl('/files/download', $file, ''),
                    'notice' => Cui::flash('file_notice'),
                    'error' => Cui::flash('file_error'),
                ], ['title' => '编辑 · ' . (string) $file['original_name'], 'active' => 'files', 'description' => '在线文本编辑，保存后自动生成新版本。']);
            } catch (Throwable $e) {
                AppLog::error(__FILE__, $e);
                CuiPage::notFound('编辑页不可用');
            }
            return;
        }

        if ($path === '/files/edit' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/files')); return; }
            $key = trim((string) ($_POST['file_key'] ?? ''));
            $editUrl = '/files/edit?key=' . rawurlencode($key);
            $redirect = $editUrl;
            try {
                $uid = self::fileUserId();
                if (!Auth::hasDatabaseIdentity() || !Database::configured()) { throw new RuntimeException('文件管理需要数据库账号登录'); }
                $repo = new PdoFileRepository(Database::pdo());
                $file = $repo->findOwned($key, $uid);
                if ($file === null) { throw new RuntimeException('文件不存在或无权限'); }
                if (!FilePolicy::isEditable((string) $file['original_name'], (string) $file['mime_type'])) { throw new RuntimeException('该文件类型不支持在线编辑'); }
                $content = (string) ($_POST['content'] ?? '');
                $bytes = strlen($content);
                if ($bytes < 1) { throw new RuntimeException('内容不能为空'); }
                if ($bytes > FilePolicy::EDIT_MAX_BYTES) { throw new RuntimeException('内容超过在线编辑上限 ' . FilePolicy::formatBytes(FilePolicy::EDIT_MAX_BYTES)); }
                $storage = new LocalFileStorage(FilePolicy::storageRoot());
                $stored = $storage->storeContents($content, FilePolicy::extensionOf((string) $file['original_name']));
                $res = $repo->addVersion($key, $uid, $stored, (string) ($_POST['base_sha256'] ?? ''));
                AppLog::info('file.edit', [
                    'user_id' => $uid,
                    'file_key' => $key,
                    'version' => $res['version'],
                    'size' => (int) $stored['size'],
                    'sha256' => (string) $stored['sha256'],
                ]);
                Cui::flash('file_notice', '已保存为 v' . $res['version'] . '（历史版本保留，可回看下载）');
                $redirect = '/files/view?key=' . rawurlencode($key) . '&return=' . rawurlencode('/files');
            } catch (Throwable $e) {
                Cui::flash('file_error', UserError::message($e, '操作失败'));
            }
            header('Location: ' . Cui::url($redirect));
            return;
        }

        if ($path === '/files/unlink' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/files')); return; }
            $key = trim((string) ($_POST['file_key'] ?? ''));
            $objectType = FileLinkPolicy::objectType((string) ($_POST['object_type'] ?? ''));
            $objectId = trim((string) ($_POST['object_id'] ?? ''));
            $returnTarget = self::sanitizeFileReturnPath((string) ($_POST['return'] ?? ''));
            $redirect = '/files/view?key=' . rawurlencode($key) . ($returnTarget !== '' ? '&return=' . rawurlencode($returnTarget) : '');
            try {
                if ($key === '' || $objectId === '') { throw new RuntimeException('文件或关联对象非法'); }
                if (!Database::configured()) { throw new RuntimeException('数据库未配置'); }
                $repo = new PdoFileRepository(Database::pdo());
                $uid = (int) (Auth::id() ?? 0);
                $file = $repo->findOwned($key, $uid);
                if ($file === null) { throw new RuntimeException('文件不存在或无权限'); }
                $n = $repo->unlinkObject((int) $file['id'], $objectType, $objectId, $uid);
                AppLog::info('file.unlink', ['user_id' => $uid, 'file_key' => $key, 'object_type' => $objectType, 'object_id' => $objectId, 'removed' => $n]);
                Cui::flash($n > 0 ? 'file_notice' : 'file_error', $n > 0 ? '已撤销关联（软移除，文件与对象均保留）' : '关联不存在或已撤销');
            } catch (Throwable $e) { Cui::flash('file_error', UserError::message($e, '操作失败')); }
            header('Location: ' . Cui::url($redirect));
            return;
        }

        if ($path === '/comments' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/comments')); return; }
            $entityType = strtolower(trim((string) ($_GET['entity_type'] ?? '')));
            $entityId = trim((string) ($_GET['entity_id'] ?? ''));
            $commentPosted = true;
            try {
                if (!Database::configured()) { throw new RuntimeException('数据库未配置'); }
                $service = new EntityInteractionService(Database::pdo());
                [$entityType, $entityId] = $service->normalize($entityType, $entityId);
                $repo = new PdoCommentRepository(Database::pdo());
                $uid = (int) (Auth::user()['id'] ?? 0);
                $action = (string) ($_POST['action'] ?? 'add');
                if ($action === 'like') {
                    $commentId = (int) ($_POST['comment_id'] ?? 0);
                    $check = Database::pdo()->prepare("SELECT entity_type,entity_id FROM sc_comment WHERE id=? AND status='visible'");
                    $check->execute([$commentId]);
                    $row = $check->fetch(PDO::FETCH_ASSOC);
                    if (!is_array($row) || (string) $row['entity_type'] !== $entityType || (string) $row['entity_id'] !== $entityId) { throw new RuntimeException('评论不属于当前对象'); }
                    $repo->like($commentId, $uid);
                } elseif ($action === 'reply') {
                    $media = self::commentPostMedia();
                    $service->addComment($entityType, $entityId, $uid, (string) ($_POST['body'] ?? ''), 'text', $media, (int) ($_POST['parent_id'] ?? 0), ((string) ($_POST['client_token'] ?? '')) ?: null);
                } else {
                    $media = self::commentPostMedia();
                    $service->addComment($entityType, $entityId, $uid, (string) ($_POST['body'] ?? ''), 'text', $media, 0, ((string) ($_POST['client_token'] ?? '')) ?: null);
                    Cui::flash('comment_notice', '评论已发布');
                }
            } catch (Throwable $e) { $commentPosted = false; Cui::flash('comment_error', UserError::message($e, '操作失败')); }
            $rawReturn = trim((string) ($_POST['return'] ?? ''));
            $return = $rawReturn !== '' ? Cui::safeInternalPath($rawReturn) : '';
            $redirect = ($return !== '' && str_starts_with($return, '/') && !str_starts_with($return, '//'))
                ? $return
                : '/comments?entity_type=' . rawurlencode($entityType) . '&entity_id=' . rawurlencode($entityId) . ($commentPosted ? '#comment-thread' : '');
            header('Location: ' . Cui::url($redirect));
            return;
        }

        if ($path === '/issues/csat' && $method === 'POST') {
            $token = (string) ($_POST['token'] ?? '');
            $score = (int) ($_POST['score'] ?? 0);
            $comment = (string) ($_POST['comment'] ?? '');
            $repo = new PdoIssueRepository(Database::pdo());
            $error = null;
            try {
                if (!$repo->submitCsat($token, $score, $comment)) { $error = '该评价已提交或链接无效'; }
            } catch (Throwable $e) { $error = UserError::message($e, '操作失败'); }
            CuiPage::render('issue-csat', ['token' => $token, 'csat' => $repo->csatByToken($token), 'error' => $error], ['title' => '满意度评价', 'layout' => 'auth']);
            return;
        }

        if ($path === '/issues' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check() || !Auth::can('issue.view')) { header('Location: ' . Cui::url('/login?next=/issues')); return; }
            $uid = (int) (Auth::id() ?? 0);
            $role = Auth::role();
            $repo = new PdoIssueRepository(Database::pdo());
            $action = (string) ($_POST['action'] ?? 'create');
            try {
                if ($action === 'upload_attachment') {
                    $issueId = (int) ($_POST['issue_id'] ?? 0);
                    $issue = $repo->find($issueId);
                    if ($issue === null || !$repo->canView($issue, $uid, $role)) { throw new RuntimeException('问题不存在或无权访问'); }
                    if ($role !== 'admin' && (int) $issue['reporter_user_id'] !== $uid && (int) $issue['assignee_user_id'] !== $uid && !Auth::can('issue.create')) { throw new RuntimeException('没有上传附件的权限'); }
                    if ((string) $issue['state'] === 'closed' && $role !== 'admin') { throw new RuntimeException('问题已关闭，请管理员重新打开后再上传'); }
                    if (!isset($_FILES['attachment']) || !is_array($_FILES['attachment'])) { throw new InvalidArgumentException('请选择附件'); }
                    $storage = new CommentMediaStorage(PUBLIC_PATH . '/uploads/issues', '/uploads/issues');
                    $media = $storage->store($_FILES['attachment']);
                    $repo->addAttachment($issueId, $uid, $media, (string) ($_POST['visibility'] ?? 'public'));
                    Cui::flash('issue_notice', '附件已上传');
                    header('Location: ' . Cui::url('/issues/' . $issueId . '/track'));
                    return;
                }
                if ($action === 'bulk_update') {
                    if ($role !== 'admin') { throw new RuntimeException('只有管理员可以批量处理问题'); }
                    $ids = $_POST['bulk_ids'] ?? [];
                    if (!is_array($ids)) { throw new InvalidArgumentException('批量选择格式非法'); }
                    $status = (string) ($_POST['status_code'] ?? '');
                    if (!isset(PdoIssueRepository::STATUSES[$status])) { throw new InvalidArgumentException('请选择批量目标状态'); }
                    $note = mb_substr((string) ($_POST['note'] ?? ''), 0, 200);
                    $ok = 0;
                    $failed = 0;
                    foreach (array_slice(array_values(array_unique(array_map('intval', $ids))), 0, 100) as $bulkId) {
                        try {
                            $bulkIssue = $repo->find($bulkId);
                            if ($bulkIssue === null) { continue; }
                            $repo->transition($bulkId, $status, $uid, $note !== '' ? $note : '批量更新为 ' . $status);
                            $ok++;
                        } catch (Throwable) { $failed++; }
                    }
                    Cui::flash('issue_notice', '批量处理完成：成功 ' . $ok . ' / 跳过 ' . $failed);
                    header('Location: ' . Cui::url('/issues'));
                    return;
                }
                if ($action === 'save_view') {
                    $filters = json_decode((string) ($_POST['filters_json'] ?? '{}'), true);
                    if (!is_array($filters)) { $filters = []; }
                    $repo->saveView($uid, (string) ($_POST['name'] ?? ''), array_map('strval', $filters), 'platform', (string) ($_POST['visibility'] ?? 'private'));
                    Cui::flash('issue_notice', '筛选视图已保存');
                    header('Location: ' . Cui::url('/issues'));
                    return;
                }
                if ($action === 'create') {
                    if (!Auth::can('issue.create') && $role !== 'admin') { throw new RuntimeException('没有创建问题的权限'); }
                    $mediaVisibility = ($role === 'admin' && (string) ($_POST['media_visibility'] ?? 'public') === 'internal') ? 'internal' : 'public';
                    $mediaStorage = new IssueMediaStorage();
                    $mediaService = new IssueMediaService($mediaStorage);
                    $mediaItems = $mediaService->storeFiles(IssueMediaService::normalizeUploadFiles(is_array($_FILES['media_files'] ?? null) ? $_FILES['media_files'] : []));
                    $mediaLinks = $mediaService->links(
                        is_array($_POST['media_link_url'] ?? null) ? $_POST['media_link_url'] : [],
                        is_array($_POST['media_link_title'] ?? null) ? $_POST['media_link_title'] : []
                    );
                    $id = $repo->create([
                        'issue_type' => (string) ($_POST['issue_type'] ?? 'customer'),
                        'scope_type' => (string) ($_POST['scope_type'] ?? 'buyer'),
                        'title' => (string) ($_POST['title'] ?? ''),
                        'description' => (string) ($_POST['description'] ?? ''),
                        'source_channel' => (string) ($_POST['source_channel'] ?? 'web'),
                        'source_ref_type' => (string) ($_POST['source_ref_type'] ?? ''),
                        'source_ref_id' => (string) ($_POST['source_ref_id'] ?? ''),
                        'reporter_user_id' => $uid,
                        'reporter_role' => $role,
                        'reporter_contact' => (string) ($_POST['reporter_contact'] ?? ''),
                        'priority' => (string) ($_POST['priority'] ?? 'normal'),
                        'severity' => (string) ($_POST['severity'] ?? 'S3'),
                        'labels' => (string) ($_POST['labels'] ?? ''),
                        'idempotency_key' => ((string) ($_POST['client_token'] ?? '')) ?: null,
                    ], $uid);
                    $w5h2Input = self::issue5w2hPost();
                    $saved5w2h = false;
                    if ($repo->hasW5H2() && $w5h2Input !== []) {
                        $repo->save5W2H($id, $w5h2Input, $uid);
                        $saved5w2h = true;
                    }
                    $issueNo = (string) $repo->find($id)['issue_no'];
                    $hasTraceTable = $repo->hasTrace();
                    $mediaCount = 0;
                    $mediaWarning = '';
                    if ($mediaItems !== [] || $mediaLinks !== []) {
                        try {
                            $mediaRepo = new PdoIssueMediaRepository(Database::pdo());
                            $mediaCount = $mediaService->attach($mediaRepo, $id, $uid, array_merge($mediaItems, $mediaLinks), $mediaVisibility);
                        } catch (Throwable $e) {
                            AppLog::warning(__FILE__, $e);
                            $mediaWarning = '；多媒体保存失败，请在详情页补充';
                        }
                    }
                    $target = '/issues/' . $id;
                    $flash = '问题已提交' . ($hasTraceTable ? '并已自动加入问题追踪表' : '') . '：' . $issueNo . ($saved5w2h ? '（5W2H 已保存）' : '') . ($mediaCount > 0 ? '；多媒体 ' . $mediaCount . ' 项' : '') . $mediaWarning;
                    Cui::flash('issue_notice', $flash);
                    header('Location: ' . Cui::url($target));
                    return;
                }
                $issueId = (int) ($_POST['issue_id'] ?? 0);
                $issue = $repo->find($issueId);
                if ($issue === null || !$repo->canView($issue, $uid, $role)) { throw new RuntimeException('问题不存在或无权访问'); }
                if ($action === 'note') {
                    $type = $role === 'admin' && (string) ($_POST['note_type'] ?? 'public') === 'internal' ? 'internal' : 'public';
                    $repo->addNote($issueId, $uid, (string) ($_POST['body'] ?? ''), $type);
                    Cui::flash('issue_notice', '评论已发布');
                } elseif ($action === 'watch') {
                    $watched = $repo->toggleWatch($issueId, $uid);
                    Cui::flash('issue_notice', $watched ? '已关注该问题' : '已取消关注');
                } elseif ($action === 'todo_done') {
                    $repo->completeTodo((int) ($_POST['todo_id'] ?? 0), $uid);
                    Cui::flash('issue_notice', '待办已完成');
                } elseif ($action === 'save_5w2h') {
                    if ($role !== 'admin' && (int) $issue['reporter_user_id'] !== $uid && (int) $issue['assignee_user_id'] !== $uid && !Auth::can('issue.create')) {
                        throw new RuntimeException('没有编辑该问题 5W2H 的权限');
                    }
                    $repo->save5W2H($issueId, self::issue5w2hPost(), $uid);
                    Cui::flash('issue_notice', '5W2H 已保存，完整度 ' . (int) $repo->w5h2($issueId)['completeness'] . '%');
                } elseif ($action === 'save_trace') {
                    if ($role !== 'admin' && (int) $issue['reporter_user_id'] !== $uid && (int) $issue['assignee_user_id'] !== $uid && !Auth::can('issue.create')) {
                        throw new RuntimeException('没有编辑该问题 Trace 的权限');
                    }
                    if ((string) $issue['state'] === 'closed' && $role !== 'admin') {
                        throw new RuntimeException('问题已关闭，请管理员重新打开后再编辑 Trace');
                    }
                    $rows = $_POST['rows'] ?? [];
                    if (!is_array($rows)) { throw new InvalidArgumentException('Trace 数据格式非法'); }
                    $result = $repo->saveTraces($issueId, $rows, $uid);
                    Cui::flash('issue_notice', 'Trace 已保存：新增 ' . $result['inserted'] . ' 行 / 更新 ' . $result['updated'] . ' 行');                } elseif ($action === 'verify') {
                    if ($role !== 'admin') { throw new RuntimeException('只有平台管理员可以登记验证结果'); }
                    $repo->setVerify($issueId, (string) ($_POST['verify_result'] ?? 'pending'), (string) ($_POST['verify_note'] ?? ''), $uid);
                    Cui::flash('issue_notice', '验证结果已登记');
                } elseif ($action === 'close_5w2h') {
                    if ($role !== 'admin') { throw new RuntimeException('只有平台管理员可以闭环问题'); }
                    $repo->close5W2H($issueId, self::issue5w2hPost(), $uid, !empty($_POST['force']), (string) ($_POST['closure_note'] ?? ''));
                    Cui::flash('issue_notice', '问题已闭环并留痕');
                } elseif ($action === 'reopen') {
                    if ($role !== 'admin') { throw new RuntimeException('只有平台管理员可以重新打开问题'); }
                    $repo->transition($issueId, 'todo', $uid, (string) ($_POST['note'] ?? '重新打开'));
                    Cui::flash('issue_notice', '问题已重新打开，5W2H 验证结果需要重新登记');
                } else {
                    if ($role !== 'admin') { throw new RuntimeException('没有管理该问题的权限'); }
                    if ($action === 'participant_add' || $action === 'participant_remove') {
                        if ($role !== 'admin' && (int) $issue['reporter_user_id'] !== $uid && (int) $issue['assignee_user_id'] !== $uid) { throw new RuntimeException('没有管理参与方的权限'); }
                        $participantId = (int) ($_POST['participant_user_id'] ?? 0);
                        if ($participantId < 1) { throw new InvalidArgumentException('请选择参与方'); }
                        $repo->setParticipant($issueId, $participantId, (string) ($_POST['participant_role'] ?? 'follower'), $uid, $action === 'participant_add');
                        Cui::flash('issue_notice', $action === 'participant_add' ? '参与方已添加' : '参与方已暂停');
                    } elseif ($action === 'pause_sla') {
                        $ok = $repo->pauseSla($issueId, $uid, (string) ($_POST['reason'] ?? ''));
                        Cui::flash('issue_notice', $ok ? 'SLA 已暂停' : 'SLA 当前已暂停或表未初始化');
                    } elseif ($action === 'resume_sla') {
                        $ok = $repo->resumeSla($issueId, $uid, (string) ($_POST['reason'] ?? ''));
                        Cui::flash('issue_notice', $ok ? 'SLA 已恢复' : 'SLA 当前未暂停');
                    } elseif ($action === 'assign') {
                        $repo->assign($issueId, (int) ($_POST['assignee_user_id'] ?? 0), $uid);
                        Cui::flash('issue_notice', '已分派');
                    } elseif ($action === 'status') {
                        $repo->transition($issueId, (string) ($_POST['status_code'] ?? ''), $uid, (string) ($_POST['note'] ?? ''), !empty($_POST['force']));
                        Cui::flash('issue_notice', '状态已更新');
                    } elseif ($action === 'priority') {
                        $repo->setPriority($issueId, (string) ($_POST['priority'] ?? 'normal'), (string) ($_POST['severity'] ?? 'S3'), $uid);
                        Cui::flash('issue_notice', '优先级已调整');
                    } elseif ($action === 'link') {
                        $relation = (string) ($_POST['relation'] ?? 'related');
                        $target = (int) ($_POST['linked_issue_id'] ?? 0);
                        if ($relation === 'duplicate') { $repo->markDuplicate($issueId, $target, $uid); }
                        else { $repo->addLink($issueId, $target, $relation, $uid); }
                        Cui::flash('issue_notice', $relation === 'duplicate' ? '已标记为重复并关联' : '关联已添加');
                    }
                }
            } catch (Throwable $e) {
                Cui::flash('issue_error', UserError::message($e, '操作失败'));
            }
            $trackActions = ['save_5w2h', 'verify', 'close_5w2h', 'reopen', 'pause_sla', 'resume_sla', 'participant_add', 'participant_remove'];
            $issueId = (int) ($_POST['issue_id'] ?? 0);
            $back = $issueId > 0 && in_array($action, $trackActions, true) ? '/issues/' . $issueId . '/track' : ($issueId > 0 ? '/issues/' . $issueId : '/issues');
            if ($action === 'create' && $issueId < 1) { $back = '/issues/new'; }
            if ($action === 'save_trace' && $issueId > 0) { $back = '/issues/' . $issueId . '/trace'; }
            $traceFilter = (string) ($_POST['trace_filter'] ?? '');
            if ($action === 'save_trace' && in_array($traceFilter, ['open', 'done', 'blocked', 'key'], true)) {
                $back .= (str_contains($back, '?') ? '&' : '?') . 'trace=' . $traceFilter;
            }
            $traceOrder = (string) ($_POST['trace_order'] ?? 'desc');
            if ($action === 'save_trace' && $traceOrder === 'asc') {
                $back .= (str_contains($back, '?') ? '&' : '?') . 'trace_order=asc';
            }
            $rawReturn = trim((string) ($_POST['return'] ?? ''));
            if ($action === 'save_trace' && $rawReturn !== '') {
                $safeReturn = Cui::safeInternalPath($rawReturn);
                if ($safeReturn !== '' && str_starts_with($safeReturn, '/') && !str_starts_with($safeReturn, '//')) { $back = $safeReturn; }
            }
            header('Location: ' . Cui::url($back));
            return;
        }

        if ($path === '/support' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/support')); return; }
            if (Database::configured()) {
                try {
                    $repo = new PdoServiceTicketRepository(Database::pdo());
                    $uid = (int) (Auth::user()['id'] ?? 0);
                    $action = (string) ($_POST['action'] ?? '');
                    if ($action === 'create') {
                        $tid = $repo->create((string) ($_POST['account_type'] ?? ''), $uid, null, (string) ($_POST['category'] ?? ''), (string) ($_POST['subject'] ?? ''), (string) ($_POST['description'] ?? ''), (string) ($_POST['priority'] ?? 'normal'));
                        try {
                            $ticket = $repo->find($tid);
                            if ($ticket !== null) { (new PdoIssueRepository(Database::pdo()))->createFromTicket($ticket, $uid); }
                        } catch (Throwable $e) {
                            AppLog::warning(__FILE__, $e);
                        }
                        Cui::flash('sv_notice', '工单已提交，并同步进入问题中心');
                        header('Location: ' . Cui::url('/support?t=' . $tid));
                        return;
                    }
                    if ($action === 'reply') {
                        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
                        $replyBody = (string) ($_POST['body'] ?? '');
                        $repo->reply($ticketId, $uid, $replyBody);
                        try {
                            $issue = (new PdoIssueRepository(Database::pdo()))->findBySource('ticket', (string) $ticketId);
                            if ($issue !== null) {
                                (new PdoIssueRepository(Database::pdo()))->addNote((int) $issue['id'], $uid, $replyBody, 'public');
                            }
                        } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
                        Cui::flash('sv_notice', '回复已提交');
                        header('Location: ' . Cui::url('/support?t=' . $ticketId));
                        return;
                    }
                } catch (Throwable $e) { Cui::flash('sv_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/support'));
            return;
        }

        if ($path === '/inventory' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/inventory')); return; }
            if (Database::configured()) {
                try {
                    $repo = new PdoInventoryForecastRepository(Database::pdo());
                    $part = (string) ($_POST['part'] ?? '');
                    $warehouse = (string) ($_POST['warehouse'] ?? 'DEFAULT');
                    $lead = max(0, (int) ($_POST['lead_days'] ?? 30));
                    $safety = max(0, (int) ($_POST['safety_days'] ?? 14));
                    $repo->savePolicy($part, $warehouse, $lead, $safety);
                    $repo->generate($part, $warehouse, [7, 30, 90, 180, 365], $lead, $safety);
                    Cui::flash('inv_notice', '预测已生成');
                } catch (Throwable $e) { Cui::flash('inv_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/inventory?part=' . urlencode((string) ($_POST['part'] ?? '')) . '&warehouse=' . urlencode((string) ($_POST['warehouse'] ?? 'DEFAULT'))));
            return;
        }

        if ($path === '/enterprise/followup' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/enterprise/followup')); return; }
            if (Database::configured()) {
                try {
                    $repo = new PdoSupplyFollowupRepository(Database::pdo());
                    $action = (string) ($_POST['action'] ?? '');
                    $uid = (int) (Auth::user()['id'] ?? 0);
                    if ($action === 'create') {
                        $cid = $repo->createCase(null, null, (int) ($_POST['supplier_id'] ?? 0) ?: null, (string) ($_POST['material_part'] ?? ''), (string) ($_POST['material_name'] ?? ''), (string) ($_POST['po_ref'] ?? ''), $uid);
                        Cui::flash('fu_notice', '跟单已建立，已自动通知供应商/采购/平台');
                        header('Location: ' . Cui::url('/enterprise/followup?c=' . $cid));
                        return;
                    }
                    if ($action === 'advance') {
                        $repo->advance((int) ($_POST['case_id'] ?? 0), (string) ($_POST['stage'] ?? ''), $uid, (string) ($_POST['note'] ?? ''));
                        Cui::flash('fu_notice', '阶段已推进并自动通知相关方');
                        header('Location: ' . Cui::url('/enterprise/followup?c=' . (int) ($_POST['case_id'] ?? 0)));
                        return;
                    }
                } catch (Throwable $e) { Cui::flash('fu_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/enterprise/followup'));
            return;
        }

        if ($path === '/enterprise/materials' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/enterprise/materials')); return; }
            if (Database::configured()) {
                try {
                    $repo = new PdoEnterpriseMaterialRepository(Database::pdo());
                    $action = (string) ($_POST['action'] ?? '');
                    $uid = (int) (Auth::user()['id'] ?? 0);
                    $enterpriseId = null;
                    try { $enterpriseId = (new PdoEnterpriseRepository(Database::pdo()))->enterpriseIdForUser($uid); } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
                    if ($action === 'request') {
                        $repo->createRequest($enterpriseId, $uid, null, null, (string) ($_POST['part_no'] ?? ''), (string) ($_POST['name'] ?? ''), (float) ($_POST['qty'] ?? 0), ($_POST['need_date'] ?? '') !== '' ? (string) $_POST['need_date'] : null, (string) ($_POST['reason'] ?? ''));
                        Cui::flash('em_notice', '物料申请已提交，等待签核');
                    } elseif ($action === 'approve') {
                        $repo->approve((int) ($_POST['request_id'] ?? 0), $uid, (string) ($_POST['decision'] ?? ''), (string) ($_POST['comment'] ?? ''), $enterpriseId);
                        Cui::flash('em_notice', '签核已更新');
                    } elseif ($action === 'procure') {
                        $repo->procure((int) ($_POST['request_id'] ?? 0), null, (float) ($_POST['qty'] ?? 0), (float) ($_POST['unit_price'] ?? 0), ($_POST['expected_at'] ?? '') !== '' ? (string) $_POST['expected_at'] : null, $enterpriseId);
                        Cui::flash('em_notice', '采购单已生成');
                    }
                } catch (Throwable $e) { Cui::flash('em_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/enterprise/materials'));
            return;
        }

        if (preg_match('#^/projects/(\d+)/bom$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=' . rawurlencode('/projects/' . (int) $m[1]))); return; }
            if (Database::configured()) {
                try {
                    $code = trim((string) ($_POST['code'] ?? ''));
                    $version = trim((string) ($_POST['version'] ?? 'A')) ?: 'A';
                    $component = trim((string) ($_POST['component_part'] ?? ''));
                    $qty = (float) ($_POST['quantity_per'] ?? 0);
                    $service = new SupplyChainService(new PdoSupplyChainRepository(Database::pdo()));
                    $bomId = $service->bom((int) $m[1], $code, $version);
                    if ($component !== '' && $qty > 0) { $service->bomLine($bomId, $component, (string) ($_POST['component_name'] ?? ''), $qty); }
                    Cui::flash('project_notice', 'BOM 已保存：' . $code . ' v' . $version);
                } catch (Throwable $e) { Cui::flash('project_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/projects/' . (int) $m[1]));
            return;
        }

        if (preg_match('#^/projects/(\d+)/contract$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=' . rawurlencode('/projects/' . (int) $m[1]))); return; }
            if (Database::configured()) {
                try {
                    $no = trim((string) ($_POST['contract_no'] ?? ''));
                    $supplier = trim((string) ($_POST['supplier_name'] ?? ''));
                    $amount = (float) ($_POST['amount'] ?? 0);
                    (new SupplyChainService(new PdoSupplyChainRepository(Database::pdo())))->contract((int) $m[1], $no, $supplier, $amount, ($_POST['start_date'] ?? null) ?: null, ($_POST['end_date'] ?? null) ?: null, (string) ($_POST['terms'] ?? ''));
                    Cui::flash('project_notice', '合同已保存：' . $no);
                } catch (Throwable $e) { Cui::flash('project_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/projects/' . (int) $m[1]));
            return;
        }

        if (preg_match('#^/projects/(\d+)/allocate$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=' . rawurlencode('/projects/' . (int) $m[1]))); return; }
            if (Database::configured()) {
                try {
                    $result = (new SupplyChainService(new PdoSupplyChainRepository(Database::pdo())))->autoAllocate((int) $m[1]);
                    Cui::flash('project_notice', '自动分配 ' . $result['allocations'] . ' 条 / ' . $result['quantity']);
                } catch (Throwable $e) { Cui::flash('project_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/projects/' . (int) $m[1]));
            return;
        }

        if (preg_match('#^/projects/(\d+)/forecast$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=' . rawurlencode('/projects/' . (int) $m[1]))); return; }
            if (Database::configured()) {
                try {
                    $part = trim((string) ($_POST['material_part'] ?? ''));
                    $period = trim((string) ($_POST['period'] ?? ''));
                    $qty = (float) ($_POST['quantity'] ?? 0);
                    $confidence = (float) ($_POST['confidence'] ?? 60);
                    (new SupplyChainService(new PdoSupplyChainRepository(Database::pdo())))->forecast((int) $m[1], $part, $period, $qty, $confidence);
                    Cui::flash('project_notice', '预测已保存：' . $part . ' / ' . $period);
                } catch (Throwable $e) { Cui::flash('project_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/projects/' . (int) $m[1]));
            return;
        }

        if (preg_match('#^/projects/(\d+)/shortages/refresh$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=' . rawurlencode('/projects/' . (int) $m[1]))); return; }
            if (Database::configured()) {
                try {
                    (new SupplyChainService(new PdoSupplyChainRepository(Database::pdo())))->refreshShortages((int) $m[1]);
                    Cui::flash('project_notice', '缺口已刷新');
                } catch (Throwable $e) { Cui::flash('project_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/projects/' . (int) $m[1]));
            return;
        }

        if (preg_match('#^/projects/(\d+)/alternative$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=' . rawurlencode('/projects/' . (int) $m[1]))); return; }
            if (Database::configured()) {
                try {
                    $primary = trim((string) ($_POST['primary_part'] ?? ''));
                    $alt = trim((string) ($_POST['alternative_part'] ?? ''));
                    if ($primary === '' || $alt === '') { throw new InvalidArgumentException('主料/替代料必填'); }
                    (new SupplyChainService(new PdoSupplyChainRepository(Database::pdo())))->proposeAlternative((int) $m[1], $primary, $alt, (string) ($_POST['alternative_name'] ?? ''), (string) ($_POST['reason'] ?? ''));
                    Cui::flash('project_notice', '替代料已创建：' . $primary . ' → ' . $alt);
                } catch (Throwable $e) { Cui::flash('project_error', UserError::message($e, '操作失败')); }
            }
            header('Location: ' . Cui::url('/projects/' . (int) $m[1]));
            return;
        }

        if (preg_match('#^/projects/(\d+)/quote$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                http_response_code(403);
                return;
            }
            if (!Auth::check()) {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode('/projects/' . (int) $m[1])));
                return;
            }
            if (Database::configured()) {
                try {
                    $supplier = trim((string) ($_POST['supplier_name'] ?? ''));
                    $part = trim((string) ($_POST['material_part'] ?? ''));
                    $qty = (float) ($_POST['quantity'] ?? 0);
                    $price = (float) ($_POST['unit_price'] ?? 0);
                    $lead = (int) ($_POST['lead_days'] ?? 0);
                    if ($supplier === '' || $part === '' || $qty <= 0) { throw new InvalidArgumentException('供应商/物料/数量必填'); }
                    (new SupplyChainService(new PdoSupplyChainRepository(Database::pdo())))->createQuote((int) $m[1], $supplier, [[
                        'material_part' => $part, 'quantity' => $qty, 'unit_price' => $price, 'lead_days' => $lead,
                    ]], ($_POST['valid_until'] ?? null) ?: null, $lead);
                    Cui::flash('project_notice', '报价已创建：' . $supplier . ' / ' . $part);
                } catch (Throwable $e) {
                    Cui::flash('project_error', UserError::message($e, '操作失败'));
                }
            }
            header('Location: ' . Cui::url('/projects/' . (int) $m[1]));
            return;
        }

        if (preg_match('#^/reviews/(\d+)/reply$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                http_response_code(403);
                return;
            }
            if (!Auth::can('admin.view') && !Auth::can('listing.create')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                $pdo = Database::pdo();
                $stmt = $pdo->prepare('SELECT listing_id,store_id FROM material_review WHERE id=?');
                $stmt->execute([(int) $m[1]]);
                $reviewRow = $stmt->fetch(PDO::FETCH_ASSOC);
                $listingId = (int) ($reviewRow['listing_id'] ?? 0);
                $reviewStoreId = (int) ($reviewRow['store_id'] ?? 0);
                if ($reviewStoreId < 1 || !MerchantContext::canAccessStore($reviewStoreId)) {
                    http_response_code(403);
                    return;
                }
                try {
                    (new PdoReviewRepository($pdo))->reply((int) $m[1], Auth::user() ?? [], (string) ($_POST['content'] ?? ''));
                    Cui::flash('review_result', '商家回复已发布');
                } catch (Throwable $e) {
                    Cui::flash('review_error', '回复失败：' . UserError::message($e, '请稍后重试'));
                }
                if ($listingId > 0) {
                    header('Location: ' . Cui::url('/p/' . $listingId . '#reviews'));
                    return;
                }
            }
            header('Location: ' . Cui::url('/shops'));
            return;
        }

        /* 物料规格书：文件中心已上传优先；兼容历史附件/外链；否则服务端实时生成。 */
        if (preg_match('#^/p/([^/]+)/datasheet$#', $path, $m) === 1 && $method === 'GET') {
            $downloadFlag = (string) ($_GET['download'] ?? '');
            self::materialDatasheet((string) $m[1], $downloadFlag !== '' && $downloadFlag !== '0');
            return;
        }

        if (preg_match('#^/p/(\d+)/reviews$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                Cui::flash('review_error', 'CSRF 校验失败');
                header('Location: ' . Cui::url('/p/' . (int) $m[1] . '#reviews'));
                return;
            }
            if (!Auth::check()) {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode('/p/' . (int) $m[1] . '#reviews')));
                return;
            }
            if (!Database::configured()) {
                Cui::flash('review_error', '演示模式无数据库，不能点评');
                header('Location: ' . Cui::url('/p/' . (int) $m[1] . '#reviews'));
                return;
            }
            try {
                $pdo = Database::pdo();
                $stmt = $pdo->prepare("SELECT material_id,store_id FROM listing WHERE id=? AND status='listed' AND deleted_at IS NULL AND (expires_at IS NULL OR expires_at > ?)");
                $stmt->execute([(int) $m[1], date('Y-m-d H:i:s')]);
                $row = $stmt->fetch();
                if (!is_array($row)) {
                    throw new RuntimeException('物料不存在或未上架');
                }
                $u = Auth::user() ?? [];
                $reviewRepo = new PdoReviewRepository($pdo);
                $reviewerKey = $reviewRepo->reviewerKey(Auth::id(), (string) ($u['account'] ?? ''));
                if ($reviewRepo->hasReviewed($reviewerKey, (int) $m[1])) {
                    throw new RuntimeException('你已点评过该物料');
                }
                if ($reviewRepo->recentCount($reviewerKey, 60) >= ReviewPolicy::MAX_PER_HOUR) {
                    throw new RuntimeException('点评过于频繁，请稍后再试');
                }
                $id = $reviewRepo->create([
                    'material_id' => (int) $row['material_id'],
                    'store_id' => (int) $row['store_id'],
                    'listing_id' => (int) $m[1],
                    'user_id' => Auth::id(),
                    'reviewer_key' => $reviewerKey,
                    'author_name' => (string) ($u['name'] ?? '买家'),
                    'author_role' => (string) ($u['role'] ?? 'buyer'),
                    'rating' => (int) ($_POST['rating'] ?? 0),
                    'quality' => (int) ($_POST['quality'] ?? 0),
                    'price' => (int) ($_POST['price'] ?? 0),
                    'delivery' => (int) ($_POST['delivery'] ?? 0),
                    'service' => (int) ($_POST['service'] ?? 0),
                    'content' => (string) ($_POST['content'] ?? ''),
                    'verified_purchase' => (int) ($_POST['verified_purchase'] ?? 0),
                ]);
                $credit = new PdoCreditRepository($pdo);
                $credit->recalculateMaterial((int) $row['material_id']);
                $credit->recalculateMerchant((int) $row['store_id']);
                Cui::flash('review_result', '点评已发布 #' . $id);
            } catch (Throwable $e) {
                Cui::flash('review_error', '点评失败：' . (APP_DEBUG ? $e->getMessage() : '请检查内容'));
            }
            header('Location: ' . Cui::url('/p/' . (int) $m[1] . '#reviews'));
            return;
        }

        if (preg_match('#^/admin/merchants/(\d+)/status$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                try {
                    (new PdoStoreRepository(Database::pdo()))->setStatus((int) $m[1], (string) ($_POST['status'] ?? 'paused'));
                    Cui::flash('credit_result', '商家状态已更新');
                } catch (Throwable $e) {
                    Cui::flash('credit_error', '更新失败：' . UserError::message($e, '请稍后重试'));
                }
            }
            header('Location: ' . Cui::url('/admin/credits'));
            return;
        }

        if (preg_match('#^/admin/reviews/(\d+)/(approve|reject)$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                $pdo = Database::pdo();
                $stmt = $pdo->prepare('SELECT material_id,store_id FROM material_review WHERE id=?');
                $stmt->execute([(int) $m[1]]);
                $r = $stmt->fetch();
                $repo = new PdoReviewRepository($pdo);
                $ok = $m[2] === 'approve'
                    ? $repo->approve((int) $m[1], Auth::id(), (string) ($_POST['note'] ?? ''))
                    : $repo->reject((int) $m[1], Auth::id(), (string) ($_POST['note'] ?? ''));
                if (is_array($r)) {
                    $credit = new PdoCreditRepository($pdo);
                    $credit->recalculateMaterial((int) $r['material_id']);
                    if ((int) $r['store_id'] > 0) {
                        $credit->recalculateMerchant((int) $r['store_id']);
                    }
                }
                Cui::flash($ok ? 'credit_result' : 'credit_error', $ok ? '点评审核完成' : '状态已变化');
            }
            header('Location: ' . Cui::url('/admin/credits'));
            return;
        }

        if (preg_match('#^/reviews/(\d+)/appeal$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || (!Auth::can('admin.view') && !Auth::can('listing.create'))) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                try {
                    (new PdoReviewRepository(Database::pdo()))->appeal((int) $m[1], (string) ($_POST['reason'] ?? ''));
                    Cui::flash('credit_result', '申诉已提交');
                } catch (Throwable $e) {
                    Cui::flash('credit_error', '申诉失败：' . UserError::message($e, '请稍后重试'));
                }
            }
            header('Location: ' . Cui::url('/admin/credits'));
            return;
        }

        if (preg_match('#^/admin/appeals/(\d+)/resolve$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                try {
                    (new PdoReviewRepository(Database::pdo()))->resolveAppeal((int) $m[1], (string) ($_POST['status'] ?? ''), Auth::id());
                    Cui::flash('credit_result', '申诉已处理');
                } catch (Throwable $e) {
                    Cui::flash('credit_error', '申诉处理失败：' . UserError::message($e, '请稍后重试'));
                }
            }
            header('Location: ' . Cui::url('/admin/credits'));
            return;
        }

        if (preg_match('#^/admin/reviews/(\d+)/hide$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                $pdo = Database::pdo();
                $stmt = $pdo->prepare('SELECT material_id,store_id FROM material_review WHERE id=?');
                $stmt->execute([(int) $m[1]]);
                $r = $stmt->fetch();
                (new PdoReviewRepository($pdo))->hide((int) $m[1]);
                if (is_array($r)) {
                    $credit = new PdoCreditRepository($pdo);
                    $credit->recalculateMaterial((int) $r['material_id']);
                    if ((int) $r['store_id'] > 0) {
                        $credit->recalculateMerchant((int) $r['store_id']);
                    }
                }
                Cui::flash('credit_result', '点评已隐藏并重算信用');
            }
            header('Location: ' . Cui::url('/admin/credits'));
            return;
        }

        if ($path === '/admin/credits/recalculate' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                (new PdoCreditRepository(Database::pdo()))->recalculateAll();
                Cui::flash('credit_result', '信用已全量重算');
            }
            header('Location: ' . Cui::url('/admin/credits'));
            return;
        }

        if (preg_match('#^/p/(\d+)/comments$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::check()) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                try {
                    $pdo = Database::pdo();
                    $stmt = $pdo->prepare("SELECT material_id FROM listing WHERE id=? AND status='listed' AND deleted_at IS NULL AND (expires_at IS NULL OR expires_at > ?)");
                    $stmt->execute([(int) $m[1], date('Y-m-d H:i:s')]);
                    $materialId = (int) $stmt->fetchColumn();
                    if ($materialId <= 0) {
                        throw new RuntimeException('物料不存在');
                    }
                    (new EntityInteractionService($pdo))->addComment(
                        'material',
                        (string) $materialId,
                        (int) (Auth::id() ?? 0),
                        (string) ($_POST['content'] ?? $_POST['body'] ?? ''),
                        'text',
                        self::commentPostMedia(),
                        isset($_POST['parent_id']) && $_POST['parent_id'] !== '' ? (int) $_POST['parent_id'] : 0,
                        ((string) ($_POST['client_token'] ?? '')) ?: null
                    );
                    Cui::flash('comment_result', '评论已发布');
                } catch (Throwable $e) {
                    Cui::flash('comment_error', '评论失败：' . UserError::message($e, '请稍后重试'));
                }
            }
            header('Location: ' . Cui::url('/p/' . (int) $m[1] . '#comments'));
            return;
        }

        if (preg_match('#^/admin/listings/(\d+)/approve$#', $path, $m) === 1 && $method === 'POST') {            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                Cui::flash('review_error', 'CSRF 校验失败');
                header('Location: ' . Cui::url('/admin/listings'));
                return;
            }
            if (!Auth::can('admin.view')) {
                http_response_code(403);
                Cui::json(['error' => ['code' => 'FORBIDDEN', 'message' => '无审核权限']], 403);
                return;
            }
            if (!Database::configured()) {
                Cui::flash('review_error', '演示模式无数据库，不能审核');
                header('Location: ' . Cui::url('/admin/listings'));
                return;
            }
            $ok = (new PdoListingReview(Database::pdo()))->approve((int) $m[1], Auth::id());
            Cui::flash($ok ? 'review_result' : 'review_error', $ok ? 'listing 已上架' : '状态已变化，未上架');
            header('Location: ' . Cui::url('/admin/listings'));
            return;
        }

        if (preg_match('#^/admin/listings/(\d+)/reject$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                Cui::flash('review_error', 'CSRF 校验失败');
                header('Location: ' . Cui::url('/admin/listings'));
                return;
            }
            if (!Auth::can('admin.view')) {
                http_response_code(403);
                Cui::json(['error' => ['code' => 'FORBIDDEN', 'message' => '无审核权限']], 403);
                return;
            }
            if (!Database::configured()) {
                Cui::flash('review_error', '演示模式无数据库，不能驳回');
                header('Location: ' . Cui::url('/admin/listings'));
                return;
            }
            $reason = trim((string) ($_POST['reason'] ?? ''));
            $ok = (new PdoListingReview(Database::pdo()))->reject((int) $m[1], Auth::id(), $reason);
            Cui::flash($ok ? 'review_result' : 'review_error', $ok ? '已驳回并记录原因' : '状态已变化，未驳回');
            header('Location: ' . Cui::url('/admin/listings'));
            return;
        }

        if (preg_match('#^/seller/images/(\d+)/upload$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('listing.create')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                try {
                    $pdo = Database::pdo();
                    $imgRepo = new PdoMaterialImageRepository($pdo);
                    $storeId = $imgRepo->storeIdForMaterial((int) $m[1]);
                    if (!MerchantContext::canAccessStore((int) $storeId)) {
                        throw new RuntimeException('无权操作该物料图片');
                    }
                    $service = new ImageUploadService($pdo, new LocalImageStorage(), $imgRepo);
                    $service->handle((int) $m[1], $_FILES['image'] ?? [], isset($_POST['is_primary']));
                    Cui::flash('image_result', '图片已上传');
                } catch (Throwable $e) {
                    Cui::flash('image_error', '上传失败：' . UserError::message($e, '请稍后重试'));
                }
            }
            header('Location: ' . Cui::url('/seller/images?material_id=' . (int) $m[1]));
            return;
        }

        if (preg_match('#^/seller/images/(\d+)/(\d+)/(primary|delete)$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('listing.create')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                $repo = new PdoMaterialImageRepository(Database::pdo());
                $storeId = $repo->storeIdForMaterial((int) $m[1]);
                if (!MerchantContext::canAccessStore((int) $storeId)) {
                    http_response_code(403);
                    return;
                }
                $ok = $m[3] === 'primary' ? $repo->setPrimary((int) $m[1], (int) $m[2]) : $repo->softDelete((int) $m[1], (int) $m[2]);
                Cui::flash($ok ? 'image_result' : 'image_error', $ok ? '图片已更新' : '图片不存在');
            }
            header('Location: ' . Cui::url('/seller/images?material_id=' . (int) $m[1]));
            return;
        }

        if ($path === '/quality/inspection/create' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('qc.report')) {
                http_response_code(403);
                return;
            }
            try {
                if (!Database::configured()) { throw new RuntimeException('数据库未配置'); }
                $lotId = (int) ($_POST['lot_id'] ?? 0);
                $qty = (float) ($_POST['quantity'] ?? 0);
                $result = strtolower(trim((string) ($_POST['result'] ?? '')));
                $inspector = trim((string) ($_POST['inspector'] ?? ''));
                if ($lotId < 1 || $qty <= 0 || !in_array($result, ['pass', 'fail', 'concession'], true) || $inspector === '') {
                    throw new InvalidArgumentException('批次、数量、结论、检验人必须有效');
                }
                $repo = new PdoSupplyChainRepository(Database::pdo());
                $lot = $repo->findLot($lotId);
                if ($lot === null) { throw new RuntimeException('批次不存在'); }
                $aql = (float) ($_POST['aql'] ?? 1.0);
                $defectQty = max(0, (int) ($_POST['defect_qty'] ?? 0));
                $plan = (new AqlSamplingService())->plan(max(1, (int) ($lot['quantity'] ?? 1)), $aql);
                if ($defectQty > $plan['sample_size']) { throw new InvalidArgumentException('不良数不能超过建议样本量'); }
                $disposition = $result === 'pass' ? 'accept' : ($result === 'concession' ? 'concession' : 'reject');
                $id = $repo->inspect($lotId, (int) ($lot['project_id'] ?? 0), 'IQC', $qty, $result, $inspector, trim((string) ($_POST['defect_code'] ?? '')) ?: null, trim((string) ($_POST['notes'] ?? '')) ?: null);
                (new PdoQualityInspectionRepository(Database::pdo()))->attachMetrics($id, (int) $plan['sample_size'], $defectQty, $aql, (string) $plan['level'], $disposition);
                $supplierId = (int) ($_POST['supplier_id'] ?? 0);
                if ($supplierId > 0) { (new PdoQualityInspectionRepository(Database::pdo()))->attachSupplier($id, $supplierId); }
                try {
                    $pdo = Database::pdo();
                    $m = $pdo->prepare('SELECT id FROM material WHERE part_number=? AND deleted_at IS NULL LIMIT 1');
                    $m->execute([(string) ($lot['material_part'] ?? '')]);
                    $materialId = (int) $m->fetchColumn();
                    if ($materialId > 0) {
                        $uid = (int) (Auth::id() ?? 0);
                        $fr = new PdoFileRepository($pdo);
                        $files = $fr->filesForObject('material', (string) $materialId, $uid > 0 ? $uid : null, $uid > 0 ? $fr->enterpriseIdForUser($uid) : null, 20, Auth::role() === 'admin');
                        $specFile = null;
                        foreach ($files as $f) { if ((string) ($f['link_role'] ?? '') === 'datasheet') { $specFile = $f; break; } }
                        $sv = (new SpecVerificationService())->verify($specFile);
                        (new PdoQualityInspectionRepository($pdo))->attachSpecVerification($id, (string) $sv['status'], (string) ($specFile['file_key'] ?? ''), (int) $sv['version'], $uid > 0 ? $uid : null);
                    }
                } catch (Throwable) { }
                try {
                    $scId = (new ServiceChargeService(new PdoServiceChargeRepository(Database::pdo())))->qualityForInspection($id, (int) (Auth::id() ?? 0));
                    if ($scId !== null) { AppLog::info('service_charge.auto', ['inspection_id' => $id, 'service_charge_id' => $scId, 'amount' => ServiceChargeService::QUALITY_FEE]); }
                } catch (Throwable) { }
                AppLog::info('quality.inspection.create', ['user_id' => Auth::id(), 'inspection_id' => $id, 'lot_id' => $lotId, 'result' => $result, 'sample_size' => (int) $plan['sample_size'], 'defect_qty' => $defectQty, 'aql' => $aql, 'supplier_id' => $supplierId]);
                Cui::flash('quality_result', '质检记录已创建：#' . $id . '（' . $result . '）');
            } catch (Throwable $e) {
                Cui::flash('quality_error', '质检录入失败：' . UserError::message($e, '请稍后重试'));
            }
            header('Location: ' . Cui::url('/quality/analytics'));
            return;
        }

        if (preg_match('#^/finance/invoices/(?:(\d+)/)?(void|red)$#', $path, $im) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('settlement.approve')) { http_response_code(403); return; }
            $invoiceId = (int) ($im[1] ?? 0) ?: (int) ($_POST['invoice_id'] ?? 0);
            $action = (string) ($im[2] ?? '');
            try {
                if (!Database::configured()) { throw new RuntimeException('数据库未配置'); }
                $svc = new InvoiceActionService(Database::pdo());
                if ($action === 'void') {
                    $r = $svc->void($invoiceId, trim((string) ($_POST['reason'] ?? '')));
                    Cui::flash('invoice_notice', '发票已作废：' . (string) $r['invoice_no']);
                } else {
                    $r = $svc->red($invoiceId, (float) ($_POST['red_amount'] ?? 0), trim((string) ($_POST['reason'] ?? '')));
                    Cui::flash('invoice_notice', '红冲已登记：' . (string) $r['invoice_no'] . ' · 状态 ' . (string) $r['status']);
                }
                AppLog::info('invoice.action', ['user_id' => Auth::id(), 'invoice_id' => $invoiceId, 'action' => $action]);
            } catch (Throwable $e) { Cui::flash('invoice_error', '发票操作失败：' . UserError::message($e, '请稍后重试')); }
            header('Location: ' . Cui::url('/finance/invoices'));
            return;
        }

        if ($path === '/finance/invoices/create' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('settlement.approve')) { http_response_code(403); return; }
            try {
                if (!Database::configured()) { throw new RuntimeException('数据库未配置'); }
                $result = (new InvoiceIssueService(Database::pdo()))->issue(
                    (string) ($_POST['order_no'] ?? ''),
                    trim((string) ($_POST['title'] ?? '')),
                    trim((string) ($_POST['tax_no'] ?? '')),
                    (float) ($_POST['tax_rate'] ?? 13)
                );
                AppLog::info('invoice.issue', ['user_id' => Auth::id(), 'invoice_no' => $result['invoice_no'] ?? '', 'duplicate' => (bool) ($result['duplicate'] ?? false)]);
                Cui::flash('invoice_notice', ($result['duplicate'] ?? false) ? '该订单已开票：' . (string) $result['invoice_no'] : '发票已生成：' . (string) $result['invoice_no']);
            } catch (Throwable $e) { Cui::flash('invoice_error', '开票失败：' . UserError::message($e, '请稍后重试')); }
            header('Location: ' . Cui::url('/finance/invoices'));
            return;
        }

        if ($path === '/buyer/orders/create' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/buyer/orders')); return; }
            if (!Auth::can('quote.create')) { http_response_code(403); return; }
            $back = '/p/' . (int) ($_POST['listing_id'] ?? 0);
            try {
                if (!Database::configured()) { throw new RuntimeException('数据库未配置'); }
                $result = (new CommercialOrderService(Database::pdo()))->placeFromListing(
                    (int) ($_POST['listing_id'] ?? 0),
                    (float) ($_POST['qty'] ?? 1),
                    (int) (Auth::id() ?? 0),
                    (string) ($_POST['channel'] ?? 'sandbox'),
                    (string) ($_POST['idempotency_key'] ?? '')
                );
                AppLog::info('commerce.order.create', ['user_id' => Auth::id(), 'order_no' => $result['order_no'], 'payment_no' => $result['payment_no'], 'source' => 'listing']);
                Cui::flash('order_notice', '订单已创建：' . $result['order_no']);
                header('Location: ' . Cui::url('/orders/' . rawurlencode((string) $result['order_no'])));
                return;
            } catch (Throwable $e) {
                Cui::flash('order_error', '下单失败：' . UserError::message($e, '请稍后重试'));
            }
            header('Location: ' . Cui::url($back));
            return;
        }

        if (preg_match('#^/orders/([A-Za-z0-9-]{4,40})/(pay|settle|cancel|ship|receive|track)$#', $path, $om) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) { http_response_code(403); return; }
            if (!Auth::check()) { header('Location: ' . Cui::url('/login?next=/orders/' . rawurlencode($om[1]))); return; }
            $need = $om[2] === 'settle' ? 'settlement.approve' : (in_array($om[2], ['ship', 'track'], true) ? 'listing.create' : 'quote.create');
            if (!Auth::can($need)) { http_response_code(403); return; }
            try {
                if (!Database::configured()) { throw new RuntimeException('数据库未配置'); }
                if ($om[2] === 'ship') {
                    $r = (new OrderFulfillmentService(Database::pdo()))->ship($om[1], trim((string) ($_POST['carrier'] ?? '')), trim((string) ($_POST['tracking_no'] ?? '')));
                    AppLog::info('order.ship', ['user_id' => Auth::id(), 'order_no' => $om[1], 'shipment_no' => $r['shipment_no'] ?? '']);
                    Cui::flash('order_notice', '已发货：' . (string) ($r['shipment_no'] ?? ''));
                } elseif ($om[2] === 'track') {
                    $r = (new ShipmentTrackingService(Database::pdo()))->append($om[1], (string) ($_POST['status'] ?? ''), (string) ($_POST['note'] ?? ''));
                    AppLog::info('order.track', ['user_id' => Auth::id(), 'order_no' => $om[1], 'event_id' => $r['event_id'] ?? 0, 'status' => $r['status'] ?? '']);
                    Cui::flash('order_notice', '轨迹已追加：' . (string) ($r['status'] ?? ''));
                } elseif ($om[2] === 'receive') {
                    (new OrderFulfillmentService(Database::pdo()))->receive($om[1]);
                    AppLog::info('order.receive', ['user_id' => Auth::id(), 'order_no' => $om[1]]);
                    Cui::flash('order_notice', '已确认收货');
                } else {
                    $svc = new OrderSettlementActionService(Database::pdo());
                    if ($om[2] === 'pay') {
                        $r = $svc->payOrder($om[1]);
                        AppLog::info('order.sandbox_pay', ['user_id' => Auth::id(), 'order_no' => $om[1], 'payment_no' => $r['payment_no'] ?? '']);
                        Cui::flash('order_notice', '沙箱支付成功：' . (string) ($r['payment_no'] ?? ''));
                    } elseif ($om[2] === 'cancel') {
                        $svc->cancelOrder($om[1]);
                        AppLog::info('order.cancel', ['user_id' => Auth::id(), 'order_no' => $om[1]]);
                        Cui::flash('order_notice', '订单已取消');
                    } else {
                        $r = $svc->settleOrder($om[1]);
                        AppLog::info('order.settle', ['user_id' => Auth::id(), 'order_no' => $om[1], 'settlement_no' => $r['settlement_no'] ?? '']);
                        Cui::flash('order_notice', '结算已生成：' . (string) ($r['settlement_no'] ?? ''));
                    }
                }
            } catch (Throwable $e) { Cui::flash('order_error', '订单操作失败：' . UserError::message($e, '请稍后重试')); }
            header('Location: ' . Cui::url('/orders/' . rawurlencode($om[1])));
            return;
        }

        if ($path === '/admin/notifications/retry' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) { http_response_code(403); return; }
            try {
                if (!Database::configured()) { throw new RuntimeException('数据库未配置'); }
                $n = (new NotificationQueue(Database::pdo()))->retryFailed(100);
                Cui::flash('notification_notice', '已重投 ' . $n . ' 条失败通知');
            } catch (Throwable $e) { Cui::flash('notification_error', '重投失败：' . UserError::message($e, '请稍后重试')); }
            header('Location: ' . Cui::url('/admin/notifications'));
            return;
        }

        if ($path === '/admin/service-charges/create' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) { http_response_code(403); return; }
            try {
                if (!Database::configured()) { throw new RuntimeException('数据库未配置'); }
                $id = (new ServiceChargeService(new PdoServiceChargeRepository(Database::pdo())))->create(
                    (string) ($_POST['order_no'] ?? ''), (string) ($_POST['charge_type'] ?? 'quality'),
                    (float) ($_POST['amount'] ?? 0), (float) ($_POST['cost'] ?? 0), (string) ($_POST['note'] ?? ''), (int) (Auth::id() ?? 0)
                );
                AppLog::info('service_charge.create', ['user_id' => Auth::id(), 'id' => $id]);
                Cui::flash('service_charge_notice', '服务单已创建');
            } catch (Throwable $e) { Cui::flash('service_charge_error', '服务单创建失败：' . UserError::message($e, '请稍后重试')); }
            header('Location: ' . Cui::url('/admin/service-charges'));
            return;
        }

        if ($path === '/admin/legacy-lifecycle/import' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            try {
                $result = (new LegacyPartLifecycleService(Database::pdo()))->importCsv((string) ($_POST['csv'] ?? ''), (array) (Auth::user() ?? []));
                Cui::flash('legacy_lifecycle_notice', '生命周期导入：成功 ' . $result['imported'] . '，跳过 ' . $result['skipped']);
            } catch (Throwable $e) {
                Cui::flash('legacy_lifecycle_error', UserError::message($e, '导入失败'));
            }
            header('Location: ' . Cui::url('/category/' . rawurlencode((string) ($_POST['slug'] ?? 'resistor')) . '/parts'));
            return;
        }

        if ($path === '/legacy-alternative/feedback' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::check()) {
                http_response_code(403);
                return;
            }
            try {
                (new LegacyAlternativeFeedbackService(Database::pdo()))->record(
                    (string) ($_POST['source_part'] ?? ''), (string) ($_POST['candidate_part'] ?? ''),
                    (string) ($_POST['useful'] ?? '1') === '1', (array) (Auth::user() ?? [])
                );
                Cui::flash('legacy_lifecycle_notice', '替代反馈已记录');
            } catch (Throwable $e) {
                Cui::flash('legacy_lifecycle_error', UserError::message($e, '反馈失败'));
            }
            header('Location: ' . Cui::url('/category/' . rawurlencode((string) ($_POST['slug'] ?? 'resistor')) . '/parts?recommend=' . rawurlencode((string) ($_POST['source_part'] ?? ''))));
            return;
        }

        if ($path === '/admin/legacy-lifecycle/save' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            try {
                (new LegacyPartLifecycleService(Database::pdo()))->save(
                    (string) ($_POST['part_number'] ?? ''), (string) ($_POST['lifecycle_status'] ?? 'unknown'),
                    (string) ($_POST['replacement_part_no'] ?? ''), (string) ($_POST['note'] ?? ''), (array) (Auth::user() ?? [])
                );
                Cui::flash('legacy_lifecycle_notice', '生命周期已保存');
            } catch (Throwable $e) {
                Cui::flash('legacy_lifecycle_error', UserError::message($e, '保存失败'));
            }
            $back = (string) ($_SERVER['HTTP_REFERER'] ?? '/');
            header('Location: ' . ($back !== '' ? $back : Cui::url('/')));
            return;
        }

        if ($path === '/admin/payments/create' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                try {
                    (new PdoSandboxPaymentRepository(Database::pdo()))->create(
                        (string) ($_POST['order_no'] ?? ''),
                        (float) ($_POST['amount'] ?? 0),
                        (string) ($_POST['idempotency_key'] ?? ''),
                        (string) ($_POST['channel'] ?? 'wechat')
                    );
                    Cui::flash('pay_result', '沙箱支付已创建');
                } catch (Throwable $e) {
                    Cui::flash('pay_error', '创建失败：' . UserError::message($e, '请稍后重试'));
                }
            }
            header('Location: ' . Cui::url('/admin/payments'));
            return;
        }

        if ($path === '/admin/payments/certify' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            try {
                (new PaymentChannelCertificationService(Database::pdo()))->record(
                    (string) ($_POST['provider'] ?? ''), (string) ($_POST['status'] ?? 'pending'), (string) ($_POST['note'] ?? ''), (array) (Auth::user() ?? [])
                );
                Cui::flash('pay_result', '渠道联调结果已登记');
            } catch (Throwable $e) {
                Cui::flash('pay_error', '登记失败：' . UserError::message($e, '请稍后重试'));
            }
            header('Location: ' . Cui::url('/admin/payments'));
            return;
        }

        if (preg_match('#^/admin/payments/([^/]+)/(capture|refund)$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                try {
                    $repo = new PdoSandboxPaymentRepository(Database::pdo());
                    if ($m[2] === 'capture') {
                        $repo->capture(rawurldecode($m[1]));
                        Cui::flash('pay_result', '支付已捕获并分账');
                    } else {
                        $repo->refund(rawurldecode($m[1]), (float) ($_POST['amount'] ?? 0), (string) ($_POST['reason'] ?? ''));
                        Cui::flash('pay_result', '退款已记录');
                    }
                } catch (Throwable $e) {
                    Cui::flash('pay_error', '操作失败：' . UserError::message($e, '请稍后重试'));
                }
            }
            header('Location: ' . Cui::url('/admin/payments'));
            return;
        }

        if ($path === '/admin/categories/save' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            try {
                $enabled = array_values(array_filter((array) ($_POST['enabled'] ?? []), 'is_string'));
                $sort = is_array($_POST['sort'] ?? null) ? $_POST['sort'] : [];
                MaterialCategory::saveSettings($enabled, $sort);
                Cui::flash('category_admin_result', '品类设置已保存');
            } catch (Throwable $e) {
                Cui::flash('category_admin_error', '保存失败：' . UserError::message($e, '请稍后重试'));
            }
            header('Location: ' . Cui::url('/admin/categories'));
            return;
        }

        if ($path === '/admin/api-tokens/create' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                try {
                    $scopes = array_values(array_filter((array) ($_POST['scopes'] ?? []), 'is_string'));
                    $created = (new ApiTokenRepository(Database::pdo()))->create((string) ($_POST['client_name'] ?? ''), $scopes, (int) ($_POST['rate_limit'] ?? 60));
                    Cui::flash('api_token_plain', $created['token']);
                    Cui::flash('api_result', 'Token 已创建');
                } catch (Throwable $e) {
                    Cui::flash('api_error', '创建失败：' . UserError::message($e, '请稍后重试'));
                }
            }
            header('Location: ' . Cui::url('/admin/api-tokens'));
            return;
        }

        if (preg_match('#^/admin/api-tokens/(\d+)/revoke$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                (new ApiTokenRepository(Database::pdo()))->revoke((int) $m[1]);
                Cui::flash('api_result', 'Token 已吊销');
            }
            header('Location: ' . Cui::url('/admin/api-tokens'));
            return;
        }

        if ($path === '/admin/commission/create' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                try {
                    (new PdoCommissionRuleRepository(Database::pdo()))->create([
                        'rule_key' => (string) ($_POST['rule_key'] ?? ''),
                        'category_id' => ($_POST['category_id'] ?? '') !== '' ? (int) $_POST['category_id'] : null,
                        'seller_type' => (string) ($_POST['seller_type'] ?? 'any'),
                        'rate' => (float) ($_POST['rate'] ?? 0),
                        'min_fee' => (float) ($_POST['min_fee'] ?? 0),
                        'max_fee' => (string) ($_POST['max_fee'] ?? ''),
                        'effective_from' => (string) ($_POST['effective_from'] ?? date('Y-m-d')),
                        'effective_to' => (string) ($_POST['effective_to'] ?? ''),
                        'note' => 'admin created',
                    ]);
                    Cui::flash('commission_result', '规则版本已创建');
                } catch (Throwable $e) {
                    Cui::flash('commission_error', '创建失败：' . UserError::message($e, '请稍后重试'));
                }
            }
            header('Location: ' . Cui::url('/admin/commission'));
            return;
        }

        if (preg_match('#^/admin/commission/(\d+)/disable$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                (new PdoCommissionRuleRepository(Database::pdo()))->disable((int) $m[1]);
                Cui::flash('commission_result', '规则已停用');
            }
            header('Location: ' . Cui::url('/admin/commission'));
            return;
        }

        if (in_array($path, ['/seller/store/profile', '/seller/store/announcement', '/seller/store/featured', '/seller/store/featured/hide'], true) && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('listing.view')) {
                http_response_code(403);
                return;
            }
            $storeId = MerchantContext::storeId();
            if ($storeId === null) {
                Cui::flash('store_error', '当前账号未绑定店铺，请先完成商家认证');
                header('Location: ' . Cui::url('/seller/store'));
                return;
            }
            try {
                $service = new StoreManagementService(Database::pdo());
                if ($path === '/seller/store/profile') {
                    $service->saveProfile($storeId, $_POST, (int) (Auth::id() ?? 0));
                    AppLog::info('store.profile.save', ['user_id' => Auth::id(), 'store_id' => $storeId]);
                    Cui::flash('store_notice', '店铺资料已保存');
                } elseif ($path === '/seller/store/announcement') {
                    $service->addAnnouncement($storeId, (string) ($_POST['title'] ?? ''), (string) ($_POST['body'] ?? ''));
                    AppLog::info('store.announcement.add', ['user_id' => Auth::id(), 'store_id' => $storeId]);
                    Cui::flash('store_notice', '公告已发布');
                } elseif ($path === '/seller/store/featured') {
                    $service->setFeatured($storeId, (int) ($_POST['listing_id'] ?? 0), (int) ($_POST['sort'] ?? 0));
                    AppLog::info('store.featured.add', ['user_id' => Auth::id(), 'store_id' => $storeId, 'listing_id' => (int) ($_POST['listing_id'] ?? 0)]);
                    Cui::flash('store_notice', '已加入店铺精选');
                } else {
                    $service->hideFeatured($storeId, (int) ($_POST['listing_id'] ?? 0));
                    Cui::flash('store_notice', '已取消精选');
                }
            } catch (InvalidArgumentException $e) {
                Cui::flash('store_error', $e->getMessage());
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::flash('store_error', UserError::message($e, '店铺操作失败，请稍后重试'));
            }
            header('Location: ' . Cui::url('/seller/store'));
            return;
        }

        if ($path === '/seller/store/review-reply' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('listing.view')) {
                http_response_code(403);
                return;
            }
            $storeId = MerchantContext::storeId();
            $reviewId = (int) ($_POST['review_id'] ?? 0);
            if ($storeId === null || $reviewId < 1) {
                Cui::flash('store_error', '无权回复该评价');
                header('Location: ' . Cui::url('/seller/store'));
                return;
            }
            try {
                $pdo = Database::pdo();
                $stmt = $pdo->prepare('SELECT store_id FROM material_review WHERE id=? AND status=\'visible\' LIMIT 1');
                $stmt->execute([$reviewId]);
                $ownerStoreId = (int) ($stmt->fetchColumn() ?: 0);
                if ($ownerStoreId !== $storeId) { throw new InvalidArgumentException('只能回复本店评价'); }
                (new PdoReviewRepository($pdo))->reply($reviewId, Auth::user() ?? [], (string) ($_POST['content'] ?? ''));
                AppLog::info('store.review.reply', ['user_id' => Auth::id(), 'store_id' => $storeId, 'review_id' => $reviewId]);
                Cui::flash('store_notice', '已回复买家评价');
            } catch (InvalidArgumentException $e) {
                Cui::flash('store_error', $e->getMessage());
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::flash('store_error', UserError::message($e, '回复失败，请稍后重试'));
            }
            header('Location: ' . Cui::url('/seller/store'));
            return;
        }

        if (in_array($path, ['/seller/store/promotion', '/seller/store/promotion/pause'], true) && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('listing.view')) {
                http_response_code(403);
                return;
            }
            $storeId = MerchantContext::storeId();
            if ($storeId === null) {
                Cui::flash('store_error', '当前账号未绑定店铺');
                header('Location: ' . Cui::url('/seller/store'));
                return;
            }
            try {
                $service = new StoreManagementService(Database::pdo());
                if ($path === '/seller/store/promotion') {
                    $service->savePromotion($storeId, $_POST, (int) (Auth::id() ?? 0));
                    Cui::flash('store_notice', '采购活动已发布');
                } else {
                    $promotionId = (int) ($_POST['promotion_id'] ?? 0);
                    $stmt = Database::pdo()->prepare('SELECT status FROM sc_store_promotion WHERE id=? AND store_id=? LIMIT 1');
                    $stmt->execute([$promotionId, $storeId]);
                    $current = (string) ($stmt->fetchColumn() ?: '');
                    if ($current === '') { throw new InvalidArgumentException('活动不存在'); }
                    $service->setPromotionStatus($storeId, $promotionId, $current === 'active' ? 'paused' : 'active');
                    Cui::flash('store_notice', $current === 'active' ? '活动已暂停' : '活动已恢复');
                }
                AppLog::info('store.promotion.save', ['user_id' => Auth::id(), 'store_id' => $storeId]);
            } catch (InvalidArgumentException $e) {
                Cui::flash('store_error', $e->getMessage());
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::flash('store_error', UserError::message($e, '活动操作失败，请稍后重试'));
            }
            header('Location: ' . Cui::url('/seller/store'));
            return;
        }

        if ($path === '/seller/store/staff-role' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || Auth::role() !== 'seller') {
                http_response_code(403);
                return;
            }
            $storeId = MerchantContext::storeId();
            if ($storeId === null) {
                Cui::flash('store_error', '当前账号未绑定店铺');
                header('Location: ' . Cui::url('/seller/store'));
                return;
            }
            try {
                $service = new StoreManagementService(Database::pdo());
                $service->setStaffRole($storeId, (int) ($_POST['staff_id'] ?? 0), (string) ($_POST['role'] ?? ''));
                Cui::flash('store_notice', '成员角色已更新');
            } catch (InvalidArgumentException $e) {
                Cui::flash('store_error', $e->getMessage());
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::flash('store_error', UserError::message($e, '成员角色更新失败，请稍后重试'));
            }
            header('Location: ' . Cui::url('/seller/store'));
            return;
        }

        if ($path === '/seller/store/staff' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || Auth::role() !== 'seller') {
                http_response_code(403);
                return;
            }
            $storeId = MerchantContext::storeId();
            if ($storeId === null) {
                Cui::flash('store_error', '当前账号未绑定店铺');
                header('Location: ' . Cui::url('/seller/store'));
                return;
            }
            try {
                $service = new StoreManagementService(Database::pdo());
                if ((int) ($_POST['staff_id'] ?? 0) > 0) {
                    $service->setStaffStatus($storeId, (int) $_POST['staff_id'], (string) ($_POST['status'] ?? 'active'));
                    Cui::flash('store_notice', '成员状态已更新');
                } else {
                    $service->addStaff($storeId, (string) ($_POST['account'] ?? ''), (string) ($_POST['role'] ?? 'operator'));
                    Cui::flash('store_notice', '店铺成员已添加');
                }
                AppLog::info('store.staff.save', ['user_id' => Auth::id(), 'store_id' => $storeId]);
            } catch (InvalidArgumentException $e) {
                Cui::flash('store_error', $e->getMessage());
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::flash('store_error', UserError::message($e, '成员操作失败，请稍后重试'));
            }
            header('Location: ' . Cui::url('/seller/store'));
            return;
        }

        if (preg_match('#^/shop/([^/]+)/follow$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                http_response_code(403);
                return;
            }
            if (!Auth::check()) {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode('/shop/' . rawurldecode($m[1]))));
                return;
            }
            $slug = rawurldecode($m[1]);
            try {
                $pdo = Database::pdo();
                $stmt = $pdo->prepare("SELECT id FROM store WHERE slug=? AND status='active' LIMIT 1");
                $stmt->execute([$slug]);
                $storeId = (int) ($stmt->fetchColumn() ?: 0);
                if ($storeId < 1) { throw new InvalidArgumentException('店铺不存在'); }
                $service = new StoreManagementService($pdo);
                $state = $service->followState($storeId, (int) (Auth::id() ?? 0));
                $service->toggleFollow($storeId, (int) (Auth::id() ?? 0), !$state['following']);
                Cui::flash('shop_notice', $state['following'] ? '已取消关注' : '已关注店铺');
            } catch (Throwable $e) {
                Cui::flash('shop_error', UserError::message($e, '关注失败，请稍后重试'));
            }
            $return = (string) ($_POST['return'] ?? '');
            $target = ($return !== '' && str_starts_with($return, '/') && !str_starts_with($return, '//')) ? $return : ('/shop/' . rawurlencode($slug));
            header('Location: ' . Cui::url($target));
            return;
        }

        if ($path === '/seller/store/switch' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::check()) {
                http_response_code(403);
                return;
            }
            $targetStoreId = (int) ($_POST['store_id'] ?? 0);
            if (!in_array($targetStoreId, MerchantContext::accessibleStoreIds(), true)) {
                Cui::flash('store_error', '无权切换到该店铺');
            } else {
                $_SESSION['active_store_id'] = $targetStoreId;
                Cui::flash('store_notice', '已切换店铺');
            }
            header('Location: ' . Cui::url('/seller/store'));
            return;
        }

        if ($path === '/seller/store/inventory' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('listing.view')) {
                http_response_code(403);
                return;
            }
            $storeId = MerchantContext::storeId();
            if ($storeId === null) {
                Cui::flash('store_error', '当前账号未绑定店铺');
                header('Location: ' . Cui::url('/seller/store/inventory'));
                return;
            }
            try {
                $service = new StoreManagementService(Database::pdo());
                $service->updateStock($storeId, (int) ($_POST['listing_id'] ?? 0), (int) ($_POST['quantity'] ?? 0));
                AppLog::info('store.inventory.update', ['user_id' => Auth::id(), 'store_id' => $storeId, 'listing_id' => (int) ($_POST['listing_id'] ?? 0)]);
                Cui::flash('store_notice', '库存已更新');
            } catch (InvalidArgumentException $e) {
                Cui::flash('store_error', $e->getMessage());
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::flash('store_error', UserError::message($e, '库存更新失败，请稍后重试'));
            }
            header('Location: ' . Cui::url('/seller/store/inventory'));
            return;
        }

        if ($path === '/seller/store/listing-status' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('listing.view')) {
                http_response_code(403);
                return;
            }
            $storeId = MerchantContext::storeId();
            if ($storeId === null) {
                Cui::flash('store_error', '当前账号未绑定店铺');
                header('Location: ' . Cui::url('/seller/store/listings'));
                return;
            }
            try {
                $service = new StoreManagementService(Database::pdo());
                $service->setListingVisibility($storeId, (int) ($_POST['listing_id'] ?? 0), (string) ($_POST['status'] ?? ''));
                AppLog::info('store.listing.status', ['user_id' => Auth::id(), 'store_id' => $storeId, 'listing_id' => (int) ($_POST['listing_id'] ?? 0), 'status' => (string) ($_POST['status'] ?? '')]);
                Cui::flash('store_notice', '物料状态已更新');
            } catch (InvalidArgumentException $e) {
                Cui::flash('store_error', $e->getMessage());
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::flash('store_error', UserError::message($e, '物料状态更新失败，请稍后重试'));
            }
            header('Location: ' . Cui::url('/seller/store/listings'));
            return;
        }

        if ($path === '/seller/store/listing-price' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('listing.view')) {
                http_response_code(403);
                return;
            }
            $storeId = MerchantContext::storeId();
            if ($storeId === null) {
                Cui::flash('store_error', '当前账号未绑定店铺');
                header('Location: ' . Cui::url('/seller/store/listings'));
                return;
            }
            try {
                $service = new StoreManagementService(Database::pdo());
                $service->setListingPrice($storeId, (int) ($_POST['listing_id'] ?? 0), (float) ($_POST['price'] ?? 0));
                AppLog::info('store.listing.price', ['user_id' => Auth::id(), 'store_id' => $storeId, 'listing_id' => (int) ($_POST['listing_id'] ?? 0), 'price' => (float) ($_POST['price'] ?? 0)]);
                Cui::flash('store_notice', '物料价格已更新');
            } catch (InvalidArgumentException $e) {
                Cui::flash('store_error', $e->getMessage());
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::flash('store_error', UserError::message($e, '价格更新失败，请稍后重试'));
            }
            header('Location: ' . Cui::url('/seller/store/listings'));
            return;
        }

        if ($path === '/seller/store/listing-batch' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('listing.view')) {
                http_response_code(403);
                return;
            }
            $storeId = MerchantContext::storeId();
            if ($storeId === null) {
                Cui::flash('store_error', '当前账号未绑定店铺');
                header('Location: ' . Cui::url('/seller/store/listings'));
                return;
            }
            try {
                $service = new StoreManagementService(Database::pdo());
                $result = $service->setListingVisibilityBatch($storeId, is_array($_POST['listing_ids'] ?? null) ? $_POST['listing_ids'] : [], (string) ($_POST['status'] ?? ''));
                AppLog::info('store.listing.batch', ['user_id' => Auth::id(), 'store_id' => $storeId, 'updated' => $result['updated'], 'skipped' => count($result['skipped'])]);
                Cui::flash('store_notice', '批量处理完成：成功 ' . $result['updated'] . ' 个，跳过 ' . count($result['skipped']) . ' 个');
            } catch (InvalidArgumentException $e) {
                Cui::flash('store_error', $e->getMessage());
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::flash('store_error', UserError::message($e, '批量操作失败，请稍后重试'));
            }
            header('Location: ' . Cui::url('/seller/store/listings'));
            return;
        }

        if ($path === '/seller/store/announcement/update' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('listing.view')) {
                http_response_code(403);
                return;
            }
            $storeId = MerchantContext::storeId();
            if ($storeId === null) {
                Cui::flash('store_error', '当前账号未绑定店铺');
                header('Location: ' . Cui::url('/seller/store'));
                return;
            }
            try {
                $service = new StoreManagementService(Database::pdo());
                $service->updateAnnouncement($storeId, (int) ($_POST['announcement_id'] ?? 0), (string) ($_POST['title'] ?? ''), (string) ($_POST['body'] ?? ''));
                Cui::flash('store_notice', '公告已保存');
                header('Location: ' . Cui::url('/seller/store'));
                return;
            } catch (InvalidArgumentException $e) {
                Cui::flash('store_error', $e->getMessage());
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::flash('store_error', UserError::message($e, '公告保存失败，请稍后重试'));
            }
            header('Location: ' . Cui::url('/seller/store/announcement/edit?id=' . (int) ($_POST['announcement_id'] ?? 0)));
            return;
        }

        if ($path === '/seller/store/announcement/status' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('listing.view')) {
                http_response_code(403);
                return;
            }
            $storeId = MerchantContext::storeId();
            if ($storeId === null) {
                Cui::flash('store_error', '当前账号未绑定店铺');
                header('Location: ' . Cui::url('/seller/store'));
                return;
            }
            try {
                $service = new StoreManagementService(Database::pdo());
                $service->setAnnouncementStatus($storeId, (int) ($_POST['announcement_id'] ?? 0), (string) ($_POST['status'] ?? ''));
                Cui::flash('store_notice', '公告状态已更新');
            } catch (InvalidArgumentException $e) {
                Cui::flash('store_error', $e->getMessage());
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::flash('store_error', UserError::message($e, '公告操作失败，请稍后重试'));
            }
            header('Location: ' . Cui::url('/seller/store'));
            return;
        }

        if ($path === '/seller/kyc' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('listing.create')) {
                http_response_code(403);
                return;
            }
            if (!isset($_POST['agreement'])) {
                Cui::flash('kyc_error', '请先同意商家协议');
                header('Location: ' . Cui::url('/seller/kyc'));
                return;
            }
            if (Database::configured()) {
                try {
                    $storeId = MerchantContext::storeId();
                    if ($storeId === null) {
                        throw new RuntimeException('没有可用的商家店铺');
                    }
                    (new PdoMerchantKycRepository(Database::pdo()))->submit($storeId, [
                        'legal_name' => (string) ($_POST['legal_name'] ?? ''),
                        'license_no' => (string) ($_POST['license_no'] ?? ''),
                        'tax_no' => (string) ($_POST['tax_no'] ?? ''),
                        'legal_person' => (string) ($_POST['legal_person'] ?? ''),
                        'contact_name' => (string) ($_POST['contact_name'] ?? ''),
                        'contact_phone' => (string) ($_POST['contact_phone'] ?? ''),
                        'deposit_amount' => (float) ($_POST['deposit_amount'] ?? 0),
                        'agreement_version' => (string) ($_POST['agreement_version'] ?? 'v1'),
                        'agreement_signed_at' => date('Y-m-d H:i:s'),
                        'documents' => ['business_license' => 'pending_upload'],
                    ]);
                    Cui::flash('kyc_result', '认证资料已提交，等待审核');
                } catch (Throwable $e) {
                    Cui::flash('kyc_error', '提交失败：' . UserError::message($e, '请稍后重试'));
                }
            }
            header('Location: ' . Cui::url('/seller/kyc'));
            return;
        }

        if (preg_match('#^/admin/kyc/(\d+)/review$#', $path, $m) === 1 && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token) || !Auth::can('admin.view')) {
                http_response_code(403);
                return;
            }
            if (Database::configured()) {
                try {
                    (new PdoMerchantKycRepository(Database::pdo()))->review((int) $m[1], (string) ($_POST['status'] ?? ''), Auth::id(), (string) ($_POST['note'] ?? ''));
                    Cui::flash('kyc_result', '认证状态已更新');
                } catch (Throwable $e) {
                    Cui::flash('kyc_error', '更新失败：' . UserError::message($e, '请稍后重试'));
                }
            }
            header('Location: ' . Cui::url('/admin/kyc'));
            return;
        }

        if ($path === '/seller/listings' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                Cui::flash('seller_error', 'CSRF 校验失败');
                header('Location: ' . Cui::url('/seller/listings/new'));
                return;
            }
            if (!Auth::can('listing.create')) {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode('/seller/listings/new')));
                return;
            }
            if (!Database::configured()) {
                Cui::flash('seller_error', '演示模式不落库；配置 DB_USER 后再提交');
                header('Location: ' . Cui::url('/seller/listings/new'));
                return;
            }
            try {
                $storeId = MerchantContext::storeId();
                if ($storeId === null) {
                    throw new RuntimeException('没有可用的商家店铺');
                }
                $moq = max(1.0, (float) ($_POST['moq'] ?? 1));
                $basePrice = (float) ($_POST['price'] ?? 0);
                $tierAnchors = [];
                if ($basePrice > 0) {
                    $tierAnchors[] = ['min_qty' => 1, 'price' => $basePrice];
                }
                $tierRaw = $_POST['tier_price'] ?? [];
                if (is_array($tierRaw)) {
                    foreach ($tierRaw as $minQty => $tierPrice) {
                        if (!is_numeric($minQty) || !is_numeric($tierPrice)) {
                            continue;
                        }
                        $minQty = (float) $minQty;
                        $tierPrice = (float) $tierPrice;
                        if ($minQty <= 1 || $tierPrice <= 0) {
                            continue;
                        }
                        $tierAnchors[] = ['min_qty' => $minQty, 'price' => $tierPrice];
                    }
                }
                $tiers = [];
                if (count($tierAnchors) > 1) {
                    $ladder = PricingEngine::normalizeLadder(['rungs' => $tierAnchors, 'flat_after' => 10000]);
                    $tiers = $ladder['rungs'];
                    if ($basePrice <= 0) {
                        $basePrice = (float) $tiers[0]['price'];
                    }
                }
                // 规格书先做服务端校验与落盘：文件非法/超限则整个提报失败，不产生半成品 listing。
                $storedDatasheet = null;
                $datasheetFile = $_FILES['datasheet'] ?? null;
                if (is_array($datasheetFile) && (int) ($datasheetFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $storedDatasheet = (new LocalFileStorage(FilePolicy::storageRoot()))->store($datasheetFile, (string) ($datasheetFile['type'] ?? ''));
                }
                $writer = new PdoListingWriter(Database::pdo());
                $id = $writer->create([
                    'part_number' => (string) ($_POST['part_number'] ?? ''),
                    'title' => (string) ($_POST['title'] ?? ''),
                    'qty' => (float) ($_POST['qty'] ?? 0),
                    'price' => $basePrice,
                    'spec' => (string) ($_POST['spec'] ?? ''),
                    'moq' => $moq,
                    'tiers' => $tiers,
                    'store_id' => $storeId,
                ], (string) ($_POST['idempotency_key'] ?? ''));
                $datasheetNote = '';
                if ($storedDatasheet !== null) {
                    try {
                        $uid = (int) (Auth::id() ?? 0);
                        if (!Auth::hasDatabaseIdentity()) { throw new RuntimeException('规格书上传需要数据库用户'); }
                        $fileRepo = new PdoFileRepository(Database::pdo());
                        $res = $fileRepo->create($uid, $fileRepo->enterpriseIdForUser($uid), $storedDatasheet, 'material', 'public');
                        $fileId = (int) ($res['id'] ?? 0);
                        if ($fileId < 1) {
                            $row = $fileRepo->findOwned((string) $res['file_key'], $uid);
                            $fileId = (int) ($row['id'] ?? 0);
                        }
                        if ($fileId < 1) { throw new RuntimeException('规格书元数据写入失败'); }
                        $materialId = $writer->materialIdForListing($id);
                        if ($materialId > 0) {
                            $fileRepo->linkObject($fileId, 'material', (string) $materialId, 'datasheet', true, 0, $uid, '规格书', '/p/' . $id);
                        }
                        $fileRepo->linkObject($fileId, 'listing', (string) $id, 'datasheet', true, 0, $uid, '规格书', '/p/' . $id);
                        AppLog::info('material.datasheet_upload', [
                            'user_id' => $uid,
                            'listing_id' => $id,
                            'material_id' => $materialId,
                            'file_key' => (string) $res['file_key'],
                            'sha256' => (string) $storedDatasheet['sha256'],
                            'size' => (int) $storedDatasheet['size'],
                            'path' => 'seller_listing',
                        ]);
                        $datasheetNote = '；规格书已上传并关联';
                    } catch (Throwable $e) {
                        AppLog::error(__FILE__, $e);
                        $datasheetNote = '；规格书关联失败，请联系运营';
                    }
                }
                Cui::flash('seller_result', '已提交审核，listing id=' . $id . $datasheetNote);
            } catch (Throwable $e) {
                Cui::flash('seller_error', '提交失败：' . (APP_DEBUG ? $e->getMessage() : '请稍后重试'));
            }
            header('Location: ' . Cui::url('/seller/listings/new'));
            return;
        }

        if ($path === '/bom/upload' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                Cui::flash('bom_error', 'CSRF 校验失败，请刷新页面重试');
                header('Location: ' . Cui::url('/bom'));
                return;
            }
            if (!Auth::can('bom.upload')) {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode('/bom')));
                return;
            }
            $service = new BomUploadService(new LocalStorage());
            $result = $service->handle(is_array($_FILES['file'] ?? null) ? $_FILES['file'] : []);
            if ($result['ok']) {
                try {
                    if (Database::configured()) {
                        $bomId = (new BomPersistenceService(Database::pdo()))->persist($result, (string) (($_FILES['file']['name'] ?? '') ?: 'bom.csv'), (int) (Auth::id() ?? 0));
                        $_SESSION['bom_last_id'] = $bomId;
                    }
                } catch (Throwable $e) {
                    AppLog::warning(__FILE__, $e);
                }
                $_SESSION['bom_upload_result'] = ['count' => (int) $result['count'], 'key' => (string) $result['key'], 'lines' => (array) ($result['lines'] ?? []), 'at' => date('Y-m-d H:i:s')];
                Cui::flash('bom_result', '已解析 ' . (int) $result['count'] . ' 行，原件已存储：' . $result['key']);
            } else {
                $first = $result['errors'][0]['message'] ?? ($result['message'] ?? '上传失败');
                Cui::flash('bom_error', (string) $first);
            }
            header('Location: ' . Cui::url('/bom'));
            return;
        }

        if ($path === '/account/avatar' && $method === 'POST') {
            if (!Auth::check()) {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode('/account/avatar')));
                return;
            }
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                Cui::flash('avatar_error', 'CSRF 校验失败，请刷新页面重试');
                header('Location: ' . Cui::url('/account/avatar'));
                return;
            }
            try {
                $service = new AvatarService();
                $user = Auth::user();
                if ($user === null) { throw new RuntimeException('请先登录'); }
                if ((string) ($_POST['action'] ?? 'upload') === 'use_role') {
                    $service->useRoleAvatar($user);
                    Cui::flash('avatar_notice', '已恢复为平台身份头像');
                } else {
                    $service->saveUpload(is_array($_FILES['avatar'] ?? null) ? $_FILES['avatar'] : [], $user);
                    Cui::flash('avatar_notice', '头像已更新，新的头像会立即用于顶栏和账户页');
                }
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                Cui::flash('avatar_error', $e->getMessage());
            }
            header('Location: ' . Cui::url('/account/avatar'));
            return;
        }

        if ($path === '/logout') {
            Auth::logout();
            header('Location: ' . Cui::url('/login'));
            return;
        }

        if ($path === '/register' && $method === 'POST') {
            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                Cui::flash('register_error', 'CSRF 校验失败，请刷新页面重试');
                header('Location: ' . Cui::url('/register'));
                return;
            }
            if (!Database::configured()) {
                Cui::flash('register_error', '当前未配置数据库，注册暂不可用');
                header('Location: ' . Cui::url('/register'));
                return;
            }
            $name = trim((string) ($_POST['display_name'] ?? ''));
            $account = trim((string) ($_POST['account'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $confirm = (string) ($_POST['password_confirm'] ?? '');
            $next = Cui::safeInternalPath((string) ($_POST['next'] ?? '/account'), '/account');
            if (!str_starts_with($next, '/') || str_starts_with($next, '//')) { $next = '/account'; }
            if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
                Cui::flash('register_error', '请填写 2-80 个字符的姓名或联系人');
                header('Location: ' . Cui::url('/register'));
                return;
            }
            $isEmail = filter_var($account, FILTER_VALIDATE_EMAIL) !== false;
            $isPhone = preg_match('/^\+?[0-9]{6,20}$/', $account) === 1;
            if (!$isEmail && !$isPhone) {
                Cui::flash('register_error', '请输入有效的邮箱或手机号');
                header('Location: ' . Cui::url('/register'));
                return;
            }
            if (strlen($password) < 8 || strlen($password) > 72 || $password !== $confirm) {
                Cui::flash('register_error', '密码至少 8 位，且两次输入必须一致');
                header('Location: ' . Cui::url('/register'));
                return;
            }
            try {
                $pdo = Database::pdo();
                $stmt = $pdo->prepare('SELECT id FROM `user` WHERE (email=? AND email<>"") OR (phone=? AND phone<>"") LIMIT 1');
                $stmt->execute([$isEmail ? $account : '', $isPhone ? $account : '']);
                if ((int) ($stmt->fetchColumn() ?: 0) > 0) {
                    throw new InvalidArgumentException('该邮箱或手机号已注册，请直接登录');
                }
                $roleStmt = $pdo->prepare("SELECT id FROM role WHERE code='buyer' LIMIT 1");
                $roleStmt->execute();
                $roleId = (int) ($roleStmt->fetchColumn() ?: 0);
                if ($roleId < 1) { throw new RuntimeException('买家角色未初始化，请联系平台'); }
                $pdo->beginTransaction();
                $now = date('Y-m-d H:i:s');
                $uuid = RecordIdentity::v4();
                $stmt = $pdo->prepare('INSERT INTO `user` (uuid,email,phone,password_hash,display_name,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)');
                $stmt->execute([$uuid, $isEmail ? $account : null, $isPhone ? $account : null, password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]), $name, 'active', $now, $now]);
                $userId = (int) $pdo->lastInsertId();
                $orgUuid = RecordIdentity::v4();
                $stmt = $pdo->prepare('INSERT INTO org (uuid,name,type,status,created_at,updated_at) VALUES (?,?,?,?,?,?)');
                $stmt->execute([$orgUuid, mb_substr($name . ' 的交易组织', 0, 160), 'company', 'active', $now, $now]);
                $orgId = (int) $pdo->lastInsertId();
                $stmt = $pdo->prepare('INSERT INTO org_member (org_id,user_id,role_id,status,joined_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?)');
                $stmt->execute([$orgId, $userId, $roleId, 'active', $now, $now, $now]);
                $pdo->commit();
                if (Auth::attempt($account, $password)) {
                    Cui::flash('register', '注册成功，欢迎开始买卖');
                    header('Location: ' . Cui::url($next));
                    return;
                }
                Cui::flash('login', '注册成功，请登录');
                header('Location: ' . Cui::url('/login'));
                return;
            } catch (Throwable $e) {
                if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
                AppLog::warning(__FILE__, $e);
                Cui::flash('register_error', $e instanceof InvalidArgumentException ? $e->getMessage() : '注册失败，请稍后重试或联系平台');
                header('Location: ' . Cui::url('/register'));
                return;
            }
        }

        if ($path === '/login' && $method === 'POST') {            $token = $_POST['_csrf'] ?? '';
            if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
                Cui::flash('login_error', 'CSRF 校验失败，请刷新页面重试');
                header('Location: ' . Cui::url('/login'));
                return;
            }
            $account = trim((string) ($_POST['account'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            if (Auth::attempt($account, $password)) {
                $next = Cui::safeInternalPath((string) ($_POST['next'] ?? '/'));
                if (!str_starts_with($next, '/') || str_starts_with($next, '//')) {
                    $next = '/';
                }
                header('Location: ' . Cui::url($next));
                return;
            }
            $loginError = '账号或密码错误';
            if (Auth::source() === 'demo' && (getenv('DEMO_MODE') === '1' || (defined('APP_DEBUG') && APP_DEBUG))) {
                $loginError .= '（演示密码 demo123）';
            }
            Cui::flash('login_error', $loginError);
            header('Location: ' . Cui::url('/login'));
            return;
        }

        if (preg_match('#^/category/([^/]+)/parts\.csv$#', $path, $m) === 1 && $method === 'GET') {
            $key = rawurldecode($m[1]);
            $meta = MaterialCategory::find($key);
            if ($meta === null) { CuiPage::notFound('品类不存在'); return; }
            $sub = (string) ($_GET['sub'] ?? '');
            $q = (string) ($_GET['q'] ?? '');
            $rows = Database::configured() ? (new PdoLegacyPartRepository(Database::pdo()))->export($key, $sub, $q, 1000) : [];
            if (!self::exportGuardOrFail(['part_number', 'greatwall_number', 'component_name', 'description', 'value', 'package_type', 'subcategory_key'], count($rows), 'legacy_parts')) { return; }
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $key . '-legacy-parts.csv"');
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');
            fputcsv($out, ['part_number', 'greatwall_number', 'component_name', 'description', 'value', 'package_type', 'subcategory_key']);
            foreach ($rows as $r) { fputcsv($out, CsvSafe::row([(string) $r['part_number'], (string) $r['greatwall_number'], (string) $r['component_name'], (string) $r['description'], (string) $r['value'], (string) $r['package_type'], (string) $r['subcategory_key']])); }
            fclose($out);
            return;
        }

        if ($path === '/issues/export' && $method === 'GET') {
            if (!Auth::check() || !Auth::can('issue.view')) { header('Location: ' . Cui::url('/login?next=/issues/export')); return; }
            $uid = (int) (Auth::id() ?? 0);
            $role = Auth::role();
            $filters = [
                'q' => trim((string) ($_GET['q'] ?? '')),
                'status' => trim((string) ($_GET['status'] ?? '')),
                'priority' => trim((string) ($_GET['priority'] ?? '')),
                'scope' => trim((string) ($_GET['scope'] ?? '')),
                'type' => trim((string) ($_GET['type'] ?? '')),
                'assignee' => trim((string) ($_GET['assignee'] ?? '')),
                'sla' => trim((string) ($_GET['sla'] ?? '')),
                'completeness' => trim((string) ($_GET['completeness'] ?? '')),
            ];
            $rows = [];
            if (Database::configured()) {
                try {
                    $rows = (new PdoIssueRepository(Database::pdo()))->exportRows($uid, $role, $filters);
                } catch (Throwable $e) {
                    AppLog::warning(__FILE__, $e);
                }
            }
            if (!self::exportGuardOrFail(['issue', 'w5h2', 'trace'], count($rows), 'issues')) { return; }
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="issues-' . date('Ymd-His') . '.csv"');
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');
            fputcsv($out, Issue5W2H::exportHeader());
            foreach ($rows as $row) {
                fputcsv($out, CsvSafe::row(Issue5W2H::exportRow($row['issue'], $row['w5h2'], $row['trace'] ?? [])));
            }
            fclose($out);
            return;
        }

        if (preg_match('#^/laptop-npi/programs/(\d+)/preflight\.json$#', $path, $preflightMatch) === 1 && $method === 'GET') {
            if (!Auth::check() || !Auth::can('npi.view')) {
                http_response_code(401);
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['ok' => false, 'error' => 'unauthorized'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                return;
            }
            $preflight = RndGatePreview::forNpiProgram((int) $preflightMatch[1]);
            $preflight['generated_at'] = date('Y-m-d H:i:s');
            $preflight['offline_commands'] = [
                'hardware' => 'php platform/bin/rnd-hardware-validate.php --json <payload.json>',
                'finance' => 'php platform/bin/rnd-finance-validate.php --json <history.json>',
            ];
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
            echo json_encode(['ok' => true, 'data' => $preflight], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        if ($path === '/rnd/programs/export.csv' && $method === 'GET') {
            if (!Auth::check()) {
                header('Location: ' . Cui::url('/login?next=/rnd/programs/export.csv'));
                return;
            }
            if (!Auth::can('rnd.view')) {
                http_response_code(403);
                header('Content-Type: text/plain; charset=UTF-8');
                echo 'Forbidden';
                return;
            }
            if (!Database::configured()) {
                http_response_code(503);
                echo 'database_not_configured';
                return;
            }
            try {
                $programRows = (new PdoRndProgramRepository(Database::pdo()))->programs();
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                http_response_code(503);
                echo 'programs_unavailable';
                return;
            }
            if (!self::exportGuardOrFail(['program_no', 'name', 'industry', 'product_type', 'current_phase', 'status', 'pm_owner', 'target_date', 'budget_cents', 'spent_cents'], count($programRows), 'rnd_programs')) {
                return;
            }
            $canBudget = Auth::role() === 'admin';
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="rnd-programs-' . date('Ymd-His') . '.csv"');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['program_no', 'name', 'industry', 'product_type', 'current_phase', 'status', 'pm_owner', 'target_date', 'budget_cents', 'spent_cents', 'health_score']);
            foreach ($programRows as $programRow) {
                fputcsv($out, CsvSafe::row([
                    (string) ($programRow['program_no'] ?? ''),
                    (string) ($programRow['name'] ?? ''),
                    (string) ($programRow['industry'] ?? ''),
                    (string) ($programRow['product_type'] ?? ''),
                    (string) ($programRow['current_phase'] ?? ''),
                    (string) ($programRow['status'] ?? ''),
                    (string) ($programRow['pm_owner'] ?? ''),
                    (string) ($programRow['target_date'] ?? ''),
                    $canBudget ? (int) ($programRow['budget_cents'] ?? 0) : '',
                    $canBudget ? (int) ($programRow['spent_cents'] ?? 0) : '',
                    (int) ($programRow['health_score'] ?? 0),
                ]));
            }
            fclose($out);
            RndExportAudit::log('csv', count($programRows), 'rnd_programs');
            return;
        }

        if ($path === '/rnd/disciplines/report' && $method === 'GET') {
            if (!Auth::check()) {
                header('Location: ' . Cui::url('/login?next=/rnd/disciplines/report'));
                return;
            }
            if (!Auth::can('rnd.view')) {
                http_response_code(403);
                header('Content-Type: text/plain; charset=UTF-8');
                echo 'Forbidden';
                return;
            }
            if (!Auth::can('rnd.manage') || !RndVisibilityPolicy::canExportFinance(Auth::role())) {
                http_response_code(403);
                header('Content-Type: text/plain; charset=UTF-8');
                echo 'Forbidden';
                return;
            }
            if (!self::exportGuardOrFail(['report'], 1, 'rnd_weekly_report')) { return; }
            header('Content-Type: text/markdown; charset=UTF-8');
            header('Content-Disposition: attachment; filename="rnd-weekly-' . date('Ymd-His') . '.md"');
            RndExportAudit::log('md', 1, 'weekly');
            echo RndFunctionMatrixPageData::weeklyMarkdown(['finance' => true, 'enforce_secrecy' => true, 'audit' => false]);
            return;
        }
        if ($path === '/rnd/disciplines/report.json' && $method === 'GET') {
            if (!Auth::check() || !Auth::can('rnd.view')) {
                http_response_code(401);
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['ok' => false, 'error' => 'unauthorized'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                return;
            }
            if (!Auth::can('rnd.manage') || !RndVisibilityPolicy::canExportFinance(Auth::role())) {
                http_response_code(403);
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['ok' => false, 'error' => 'forbidden'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                return;
            }
            if (!self::exportGuardOrFail(['report'], 1, 'rnd_weekly_report')) { return; }
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
            RndExportAudit::log('json', 1, 'weekly');
            echo json_encode(['ok' => true, 'data' => RndFunctionMatrixPageData::weeklyReport(['finance' => true, 'enforce_secrecy' => true, 'audit' => false])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        if ($path === '/rnd/finance/report.csv' && $method === 'GET') {
            if (!Auth::check() || !Auth::can('rnd.finance.view')) {
                if (!Auth::check()) {
                    header('Location: ' . Cui::url('/login?next=/rnd/finance/report.csv'));
                } else {
                    http_response_code(403);
                    header('Content-Type: text/plain; charset=UTF-8');
                    echo 'Forbidden';
                }
                return;
            }
            $financeCsv = RndFunctionMatrixPageData::data(null, ['finance' => true, 'enforce_secrecy' => true, 'audit' => false]);
            $financeCsvRows = (array) ($financeCsv['finance_rows'] ?? []);
            $exportPurpose = trim((string) ($_GET['purpose'] ?? ''));
            if ($exportPurpose === '') {
                http_response_code(400);
                header('Content-Type: text/plain; charset=UTF-8');
                echo 'purpose_required';
                return;
            }
            $exportGuard = ExportGuard::plan([
                'rows' => max(1, count($financeCsvRows)),
                'columns' => ['program_id', 'budget', 'committed', 'spent', 'forecast', 'unit_cost', 'price', 'volume', 'captured_by', 'created_at'],
                'purpose' => $exportPurpose,
                'role' => Auth::role(),
                'tenant_scope' => Auth::role() === 'admin',
            ]);
            if ($exportGuard['allowed'] !== true) {
                http_response_code(422);
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['ok' => false, 'error' => 'export_guard_blocked', 'reasons' => $exportGuard['reasons']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                return;
            }
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="rnd-finance-' . date('Ymd-His') . '.csv"');
            $csv = fopen('php://output', 'w');
            fputcsv($csv, ['program_id', 'budget', 'committed', 'spent', 'forecast', 'unit_cost', 'price', 'volume', 'captured_by', 'created_at']);
            foreach ($financeCsvRows as $financeCsvRow) {
                fputcsv($csv, [
                    (int) ($financeCsvRow['program_id'] ?? 0),
                    (float) ($financeCsvRow['budget'] ?? 0),
                    (float) ($financeCsvRow['committed'] ?? 0),
                    (float) ($financeCsvRow['spent'] ?? 0),
                    (float) ($financeCsvRow['forecast'] ?? 0),
                    (float) ($financeCsvRow['unit_cost'] ?? 0),
                    (float) ($financeCsvRow['price'] ?? 0),
                    (int) ($financeCsvRow['volume'] ?? 0),
                    (string) CsvSafe::cell((string) ($financeCsvRow['captured_by'] ?? '')),
                    (string) CsvSafe::cell((string) ($financeCsvRow['created_at'] ?? '')),
                ]);
            }
            fclose($csv);
            RndExportAudit::log('csv', count($financeCsvRows), 'finance');
            return;
        }

        if ($method !== 'GET' && $method !== 'HEAD') {
            http_response_code(405);
            Cui::json(['error' => ['code' => 'METHOD_NOT_ALLOWED', 'message' => '仅支持 GET']], 405);
            return;
        }

        foreach ($this->routes as $pattern => $route) {
            $params = $this->match($pattern, $path);
            if ($params === null) {
                continue;
            }
            if (!empty($route['json'])) {
                Cui::json(['status' => 'ok']);
                return;
            }
            $permission = (string) ($route['permission'] ?? '');
            if ($permission !== '' && !Auth::can($permission)) {
                if (!Auth::check()) {
                    header('Location: ' . Cui::url('/login?next=' . rawurlencode($path)));
                } else {
                    http_response_code(403);
                    CuiPage::render('error', [
                        'code' => 403,
                        'title' => '没有权限',
                        'message' => '当前账号没有访问该页面的权限。',
                    ], ['title' => '没有权限', 'active' => '']);
                }
                return;
            }
            $data = array_merge($route['data'] ?? [], $params);
            if (($route['view'] ?? '') === 'search') {
                $data['q'] = (string) ($_GET['q'] ?? '');
            }
            if (in_array((string) ($route['view'] ?? ''), ['category', 'legacy-parts'], true)) {
                $category = MaterialCategory::find((string) ($params['slug'] ?? ''));
                if ($category === null) {
                    CuiPage::notFound('品类不存在');
                    return;
                }
                $data['meta'] = $category;
                $route['layout']['title'] = $category['name'] . ' · ' . $category['en'];
                $route['layout']['description'] = $category['name'] . '品类：' . $category['tagline'] . '。旧库约 ' . number_format((int) $category['count']) . ' 条样本，按商家、价格、交期、参数筛选。';
                $page = max(1, (int) ($_GET['page'] ?? 1));
                $hasFilters = (string) ($_GET['sub'] ?? '') !== ''
                    || (string) ($_GET['merchant'] ?? '') !== ''
                    || (string) ($_GET['min_price'] ?? '') !== ''
                    || (string) ($_GET['max_price'] ?? '') !== ''
                    || (string) ($_GET['lead'] ?? '') !== ''
                    || (string) ($_GET['sort'] ?? '') !== '';
                $canonicalPath = '/category/' . rawurlencode((string) ($params['slug'] ?? ''));
                if ($page > 1) {
                    $canonicalPath .= '?page=' . $page;
                }
                $route['layout']['canonical'] = Cui::absoluteUrl($canonicalPath);
                if ($hasFilters) {
                    $route['layout']['robots'] = 'noindex,follow';
                }
                if (($route['view'] ?? '') === 'legacy-parts') {
                    header('X-Robots-Tag: noindex, follow');
                }
                if (!headers_sent()) {
                    header('Cache-Control: public, max-age=60');
                }
            }
            if (($route['view'] ?? '') === 'demand-center') {
                $data['model'] = self::demandCenterModel();
                $route['layout']['description'] = '需求中心：发布采购需求 → 平台信用/内容审核 → 供应商承接报价 → 关闭与 Trace 留痕。';
            }
            if (($route['view'] ?? '') === 'demand-notifications') {
                $data['model'] = self::demandNotificationModel();
                $route['layout']['description'] = '需求中心通知：审核、承接、报价、保证金、合同与到期提醒。';
            }
            if (($route['view'] ?? '') === 'demand-finance') {
                $data['model'] = self::demandFinanceModel();
                $route['layout']['description'] = '需求财务：需求预算、合同金额、订单金额、保证金与财务系统对账桥。';
            }
            if (($route['view'] ?? '') === 'demand-dashboard') {
                $data['model'] = self::demandDashboardModel();
                $route['layout']['description'] = '需求经营驾驶舱：需求、核价、报价、承接、合同、订单与转化率。';
            }
            if (($route['view'] ?? '') === 'buyer-purchase-requirements') {
                $data['model'] = self::purchaseRequirementModel();
                $data['model']['layout'] = $data['model']['layout'] ?? [];
                $route['layout']['description'] = '采购需求：录入 → 提交审批 → 寻源 → 授标的状态机，游标分页与完整事件留痕。';
            }
            if (($route['view'] ?? '') === 'buyer-rfq-quotes') {
                $data['model'] = self::rfqQuoteModel();
                $route['layout']['description'] = 'RFQ 与报价：供应商报价经 RfqEngine 校验，横向比价并给出可审计授标建议。';
            }
            if (($route['view'] ?? '') === 'buyer-comparisons') {
                $data['model'] = self::comparisonModel();
                $route['layout']['description'] = '比价与选择：RFQ 报价横向比价快照、有效报价排名与自动/整单/拆单授标结果。';
            }
            if (($route['view'] ?? '') === 'buyer-contracts') {
                $data['model'] = self::contractModel();
                $route['layout']['description'] = '合同：起草 → 提交签署 → 签署 → 生效 → 完成/终止的状态机，金额与事件全程留痕。';
            }
            if (($route['view'] ?? '') === 'buyer-orders') {
                $data['model'] = self::orderModel();
                $route['layout']['description'] = '订单：下单 → 确认 → 支付 → 发货 → 完成的状态机，金额、合同来源与事件全程留痕。';
            }
            if (($route['view'] ?? '') === 'buyer-payments') {
                $data['model'] = self::paymentModel();
                $route['layout']['description'] = '支付：支付意图 → 预授权 → 扣款 → 退款/取消，渠道通知 dry-run，资金动作留痕。';
            }
            if (($route['view'] ?? '') === 'buyer-after-sales') {
                $data['model'] = self::afterSalesModel();
                $route['layout']['description'] = '售后：申请 → 受理审核 → 通过/拒绝 → 退款 → 关闭的状态机，退款金额与事件全程留痕，通知 dry-run。';
            }
            if (($route['view'] ?? '') === 'finance-settlements') {
                $data['model'] = self::settlementModel();
                $route['layout']['description'] = '结算分账：结算计划 → 提交复核 → 复核通过 → 放款/取消，金额公式与事件全程留痕。';
            }
            if (($route['view'] ?? '') === 'finance-credit') {
                $data['model'] = self::creditModel();
                $route['layout']['description'] = '信用与账期：开户 → 授信额度 → 账期 → 逾期/冻结 → 还款 → 关闭，额度与账龄全程留痕。';
            }
            if (($route['view'] ?? '') === 'admin-risk-control') {
                $data['model'] = self::riskModel();
                $route['layout']['description'] = '交易风控：评估 → 复核 → 放行/拦截 → 关闭，风险分与命中规则全程留痕，黑名单通知 dry-run。';
            }
            if (($route['view'] ?? '') === 'detail' && CatalogRepositoryFactory::source() === 'db') {
                $detailId = (string) ($data['id'] ?? $params['id'] ?? '');
                if ($detailId === '' || CatalogRepositoryFactory::make()->find($detailId) === null) {
                    CuiPage::notFound('物料不存在');
                    return;
                }
            }
            CuiPage::render((string) $route['view'], $data, (array) ($route['layout'] ?? []));
            return;
        }

        CuiPage::notFound();
    }

    /**
     * @return array<string, string>|null
     */
    /** @return list<array<string,mixed>> */
    /** @return array<string,mixed> */
    private static function issue5w2hPost(): array
    {
        $out = [];
        foreach (array_keys(Issue5W2H::empty()) as $key) {
            if (array_key_exists($key, $_POST)) {
                $out[$key] = $_POST[$key];
            }
        }
        return $out;
    }

    private static function commentPostMedia(): array
    {
        $media = [];
        $storage = new CommentMediaStorage();
        $files = self::commentFiles('attachments');
        if (count($files) > 9) { throw new InvalidArgumentException('单条评论最多上传 9 个附件'); }
        $total = 0;
        foreach ($files as $file) { $total += (int) ($file['size'] ?? 0); }
        if ($total > 62914560) { throw new InvalidArgumentException('单条评论附件总大小不得超过 60MB'); }
        foreach ($files as $file) {
            $media[] = $storage->store($file);
        }
        $type = (string) ($_POST['media_type'] ?? '');
        $url = trim((string) ($_POST['media_url'] ?? ''));
        if ($type !== '' && $url !== '') {
            $name = $type === 'link' ? (string) (parse_url($url, PHP_URL_HOST) ?: '链接') : basename((string) (parse_url($url, PHP_URL_PATH) ?: '附件'));
            $media[] = ['type' => $type, 'url' => $url, 'name' => $name];
        }
        if (count($media) > 9) { throw new InvalidArgumentException('媒体最多 9 个'); }
        return $media;
    }

    /** @return list<array{name:string,type:string,tmp_name:string,error:int,size:int}> */
    private static function commentFiles(string $field): array
    {
        $raw = $_FILES[$field] ?? null;
        if (!is_array($raw) || !isset($raw['name'])) { return []; }
        if (!is_array($raw['name'])) {
            return (int) ($raw['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$raw];
        }
        $out = [];
        foreach ($raw['name'] as $i => $name) {
            if ((int) ($raw['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { continue; }
            $out[] = [
                'name' => (string) $name,
                'type' => (string) ($raw['type'][$i] ?? ''),
                'tmp_name' => (string) ($raw['tmp_name'][$i] ?? ''),
                'error' => (int) ($raw['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                'size' => (int) ($raw['size'][$i] ?? 0),
            ];
        }
        return $out;
    }

    /** 当前文件用户的数据库 ID（演示会话 id=null 视为未登录文件空间）。 */
    private static function fileUserId(): ?int
    {
        if (!Auth::hasDatabaseIdentity()) { return null; }
        return Auth::id();
    }

    /**
     * 统一解析文件访问权限：分享令牌优先，其次登录用户按可见性查询。
     * @return array{file:array<string,mixed>,share_id:?int,owner:bool,via_share:bool}|null
     */
    private static function resolveFileAccess(PdoFileRepository $repo, string $key, string $shareToken, ?int $userId, ?int $enterpriseId, bool $ownerIncludeTrashed = false): ?array
    {
        $shareToken = trim($shareToken);
        if ($shareToken !== '') {
            $access = $repo->findShareAccess($shareToken);
            if ($access === null) { return null; }
            return ['file' => $access['file'], 'share_id' => (int) $access['share_id'], 'owner' => false, 'via_share' => true];
        }
        $key = trim($key);
        if ($key === '' || $userId === null) { return null; }
        $file = $repo->findForUser($key, $userId, $enterpriseId);
        if ($file !== null) {
            return ['file' => $file, 'share_id' => null, 'owner' => (int) $file['owner_user_id'] === $userId, 'via_share' => false];
        }
        if ($ownerIncludeTrashed) {
            $owned = $repo->findOwned($key, $userId, true);
            if ($owned !== null) {
                return ['file' => $owned, 'share_id' => null, 'owner' => true, 'via_share' => false];
            }
        }
        return null;
    }

    /**
     * 匿名只读访问「已上架物料的公开规格书」；其他文件仍返回 null 并走登录流程。
     *
     * @return array{file:array<string,mixed>,share_id:?int,owner:bool,via_share:bool}|null
     */
    private static function publicDatasheetAccess(PdoFileRepository $repo, string $key): ?array
    {
        try {
            $file = $repo->findPublicDatasheet($key);
        } catch (Throwable) {
            return null;
        }
        if ($file === null) {
            return null;
        }
        return ['file' => $file, 'share_id' => null, 'owner' => false, 'via_share' => false];
    }

    /**
     * 预览页关闭兜底：优先回到文件关联的物料页（/p/...），避免匿名/分享访客落到 /files 登录页。
     *
     * @param array<int,array<string,mixed>> $links
     */
    private static function fileViewFallbackReturn(array $links): string
    {
        foreach ($links as $link) {
            $url = self::sanitizeFileReturnPath((string) ($link['object_url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $path = (string) (parse_url($url, PHP_URL_PATH) ?: '');
            if (!str_starts_with($path, '/p/')) {
                continue;
            }
            return str_contains($url, '#') ? $url : $url . '#spec-sheet';
        }
        return '';
    }

    /** 文件内容响应头：MIME 白名单校验 + attachment/inline + 防嗅探/防索引。 */
    private static function sendFileHeaders(array $file, string $path, bool $inline): void
    {
        $mime = strtolower((string) ($file['mime_type'] ?? ''));
        if (preg_match('#^[a-z0-9][a-z0-9.+-]*/[a-z0-9][a-z0-9.+-]*$#', $mime) !== 1) { $mime = 'application/octet-stream'; }
        $name = basename(str_replace('\\', '/', (string) ($file['original_name'] ?? '')));
        if ($name === '' || $name === '.' || $name === '..') { $name = 'download'; }
        $asciiName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?: 'download';
        $size = @filesize($path);
        header('Content-Type: ' . $mime);
        if (is_int($size) && $size >= 0) { header('Content-Length: ' . $size); }
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
    }

    /** 文件子页面 URL：有分享令牌时用 token，否则用 file key。 */
    private static function fileUrl(string $base, array $file, string $shareToken): string
    {
        if (trim($shareToken) !== '') {
            return Cui::url($base . '?token=' . rawurlencode($shareToken));
        }
        return Cui::url($base . '?key=' . rawurlencode((string) ($file['file_key'] ?? '')));
    }

    /**
     * 校验“关闭预览后返回”的站内路径：必须是站内绝对路径，排除预览/登录/登出/下载等会循环或失效的目标。
     * 非法输入返回空串，调用方回退默认值。
     */
    private static function sanitizeFileReturnPath(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $safe = Cui::safeInternalPath($raw, '');
        if ($safe === '' || !str_starts_with($safe, '/') || str_starts_with($safe, '//')) {
            return '';
        }
        $pathOnly = (string) (parse_url($safe, PHP_URL_PATH) ?: '');
        foreach (['/files/view', '/files/raw', '/files/edit', '/files/download', '/login', '/logout'] as $blocked) {
            if ($pathOnly === $blocked || str_starts_with($pathOnly, $blocked . '/')) {
                return '';
            }
        }
        return $safe;
    }

    /** 同源 Referer 的站内路径（用于未显式传 return 的预览页关闭兜底）。 */
    private static function sameOriginReferrerPath(): string
    {
        $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        if ($referer === '' || preg_match('/[\x00-\x1F\x7F]/', $referer) === 1) {
            return '';
        }
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '' || preg_match('/^[A-Za-z0-9.-]+(?::[0-9]{1,5})?$/', $host) !== 1) {
            return '';
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $origin = $scheme . '://' . $host;
        if (stripos($referer, $origin) !== 0) {
            return '';
        }
        $rest = substr($referer, strlen($origin));
        if ($rest === '' || $rest[0] !== '/') {
            return '';
        }
        return self::sanitizeFileReturnPath($rest);
    }

    /** 预览页关闭/返回目标：显式 return 优先，其次同源 Referer，最后 /files。 */
    private static function filePreviewReturnUrl(): string
    {
        $returnUrl = self::sanitizeFileReturnPath((string) ($_GET['return'] ?? ''));
        if ($returnUrl !== '') {
            return $returnUrl;
        }
        $referrer = self::sameOriginReferrerPath();
        return $referrer !== '' ? $referrer : '/files';
    }

    /**
     * 物料规格书入口：文件中心上传优先 → 历史附件 → 历史外链 → 实时生成。
     * $download=true 时对生成版下发 attachment HTML；对上传文件跳文件中心 /files/download。
     */
    private static function materialDatasheet(string $rawId, bool $download): void
    {
        $rawId = trim($rawId);
        if ($rawId === '') {
            CuiPage::notFound('物料不存在');
            return;
        }
        try {
            if (!Database::configured()) {
                self::materialDatasheetDemo($rawId, $download);
                return;
            }
            $listingId = (int) ltrim($rawId, 'pP');
            if ($listingId < 1) {
                CuiPage::notFound('物料不存在');
                return;
            }
            $pdo = Database::pdo();
            $dsRepo = new MaterialDatasheetRepository($pdo);
            $found = $dsRepo->listing($listingId);
            if ($found === null) {
                CuiPage::notFound('物料不存在或已下架');
                return;
            }
            $listing = $found['listing'];
            $material = $found['material'] ?? [];
            $userId = self::fileUserId();
            $isAdmin = Auth::role() === 'admin';
            $listed = strtolower((string) ($listing['status'] ?? '')) === 'listed';
            if (!$listed) {
                $storeId = MerchantContext::storeId();
                $owns = $userId !== null && $storeId !== null && (int) ($listing['store_id'] ?? 0) === $storeId;
                if (!$owns && !$isAdmin) {
                    // 审核中 listing 的规格书仅店主/管理员可见；用 404 避免泄露待审对象存在性。
                    CuiPage::notFound('物料不存在或无权访问');
                    return;
                }
            }
            $materialId = (int) ($material['id'] ?? $listing['material_id'] ?? 0);
            $title = trim((string) ($listing['title'] ?? ''));
            if ($title === '') {
                $title = MaterialDatasheet::displayTitle($material);
            }
            $fileRepo = new PdoFileRepository($pdo);
            $enterpriseId = $userId !== null ? $fileRepo->enterpriseIdForUser($userId) : null;
            $materialFiles = $materialId > 0
                ? $fileRepo->filesForObject('material', (string) $materialId, $userId, $enterpriseId, FilePolicy::PAGE_LIMIT, $isAdmin, 'datasheet')
                : [];
            $listingFiles = $fileRepo->filesForObject('listing', (string) $listingId, $userId, $enterpriseId, FilePolicy::PAGE_LIMIT, $isAdmin, 'datasheet');
            $brandName = $dsRepo->brandName((int) ($material['brand_id'] ?? 0));
            $legacy = $materialId > 0 ? $dsRepo->legacyAttachments($materialId) : [];
            $panel = MaterialDatasheet::panelData($material, $materialId, $listingId, $materialFiles, $listingFiles, $legacy, $title, $brandName);
            $materialUrl = '/p/' . $listingId;
            $logBase = [
                'listing_id' => $listingId,
                'material_id' => $materialId,
                'user_id' => $userId,
                'download' => $download,
            ];

            // 0) 指定历史附件：支持逐份预览/下载，不再只能打开第一份。
            $attachmentId = (int) ($_GET['attachment'] ?? 0);
            if ($attachmentId > 0) {
                self::materialLegacyPreview($panel, $attachmentId, $download, $title, $materialUrl, $logBase);
                return;
            }

            // 1) 文件中心已上传规格书：优先打开 /files/view 与 /files/download。
            if ($panel['uploaded'] !== []) {
                $fileKey = (string) $panel['uploaded'][0]['file_key'];
                AppLog::info('material.datasheet.' . ($download ? 'download' : 'view'), $logBase + ['source' => 'file', 'file_key' => $fileKey]);
                if ($download) {
                    header('Location: ' . Cui::url('/files/download?key=' . rawurlencode($fileKey)));
                } else {
                    // 预览关闭后回到物料详情规格书面板，而不是再次跳到预览（避免“关不掉”循环）。
                    header('Location: ' . Cui::url('/files/view?key=' . rawurlencode($fileKey) . '&return=' . rawurlencode($materialUrl . '#spec-sheet')));
                }
                return;
            }
            // 2) 历史 material_attachment：仅在 public/uploads 内、经 realpath 校验后下发/内联。
            foreach ($panel['legacy'] as $attachment) {
                $path = (string) ($attachment['path'] ?? '');
                if (!empty($attachment['external'])) {
                    if (preg_match('#^https?://#i', $path) !== 1 || preg_match('/[\x00-\x1F\x7F\s]/', $path) === 1) {
                        continue;
                    }
                    AppLog::info('material.datasheet.' . ($download ? 'download' : 'view'), $logBase + ['source' => 'legacy-external']);
                    header('Location: ' . $path);
                    return;
                }
                $localPath = MaterialDatasheet::localLegacyPath($path);
                if ($localPath === null) {
                    continue;
                }
                AppLog::info('material.datasheet.' . ($download ? 'download' : 'view'), $logBase + ['source' => 'legacy']);
                self::sendLegacyDatasheet($localPath, $attachment, $download);
                return;
            }
            // 3) 历史 datasheet_url：只接受 http(s)，直接跳转。
            if ($panel['external'] !== '') {
                AppLog::info('material.datasheet.' . ($download ? 'download' : 'view'), $logBase + ['source' => 'external-url']);
                header('Location: ' . $panel['external']);
                return;
            }
            // 4) 实时生成：基于物料数据库已有字段，不推断、不补造。
            AppLog::info('material.datasheet.' . ($download ? 'download' : 'view'), $logBase + ['source' => 'generated']);
            $context = ['title' => $title, 'brand_name' => $brandName];
            if ($download) {
                self::sendGeneratedDatasheet($material, $context);
                return;
            }
            CuiPage::render('datasheet', [
                'material' => $material,
                'context' => $context,
                'fieldRows' => MaterialDatasheet::fields($material, $context),
                'title' => $title,
                'generatedAt' => date('Y-m-d H:i:s'),
                'downloadUrl' => $materialUrl . '/datasheet?download=1',
                'materialUrl' => $materialUrl,
                'hasUploaded' => false,
                'uploadedCount' => 0,
            ], ['title' => $title . ' · 规格书', 'active' => 'search', 'robots' => 'noindex,nofollow', 'description' => '物料规格书：文件中心优先，无上传时基于物料数据库字段实时生成。']);
        } catch (Throwable $e) {
            AppLog::error(__FILE__, $e);
            CuiPage::notFound('规格书暂不可用');
        }
    }

    /**
     * 历史规格书附件预览：按 material_attachment.id 精确打开单份资料，
     * 复用文件预览页的关闭/返回契约（data-preview-close + return，无内联脚本）。
     *
     * @param array<string,mixed> $panel MaterialDatasheet::panelData 结果
     * @param array<string,mixed> $logBase
     */
    private static function materialLegacyPreview(array $panel, int $attachmentId, bool $download, string $title, string $materialUrl, array $logBase): void
    {
        $attachment = null;
        foreach ((array) ($panel['legacy'] ?? []) as $row) {
            if (is_array($row) && (int) ($row['id'] ?? 0) === $attachmentId) {
                $attachment = $row;
                break;
            }
        }
        if ($attachment === null) {
            CuiPage::notFound('规格书附件不存在');
            return;
        }
        $path = (string) ($attachment['path'] ?? '');
        if (!empty($attachment['external'])) {
            if (preg_match('#^https?://#i', $path) !== 1 || preg_match('/[\x00-\x1F\x7F\s]/', $path) === 1) {
                CuiPage::notFound('规格书附件不可用');
                return;
            }
            AppLog::info('material.datasheet.' . ($download ? 'download' : 'view'), $logBase + ['source' => 'legacy-external', 'attachment_id' => $attachmentId]);
            header('Location: ' . $path);
            return;
        }
        $localPath = MaterialDatasheet::localLegacyPath($path);
        if ($localPath === null) {
            CuiPage::notFound('规格书附件不可用');
            return;
        }
        if ($download) {
            AppLog::info('material.datasheet.download', $logBase + ['source' => 'legacy', 'attachment_id' => $attachmentId]);
            self::sendLegacyDatasheet($localPath, $attachment, true);
            return;
        }
        if (!empty($_GET['raw'])) {
            // 供图片/PDF 预览页 iframe 内联读取；HTML/Office/ZIP 仍强制 attachment。
            self::sendLegacyDatasheet($localPath, $attachment, false);
            return;
        }
        $name = MaterialDatasheet::legacyFileName($attachment);
        $mime = (string) ($attachment['mime'] ?? '');
        $kind = FilePolicy::previewKind($name, $mime);
        $rawUrl = $materialUrl . '/datasheet?attachment=' . $attachmentId . '&raw=1';
        $downloadUrl = $materialUrl . '/datasheet?attachment=' . $attachmentId . '&download=1';
        $returnUrl = self::sanitizeFileReturnPath((string) ($_GET['return'] ?? ''));
        if ($returnUrl === '') {
            $returnUrl = $materialUrl . '#spec-sheet';
        }
        $textPreview = null;
        $csvPreview = null;
        $previewError = null;
        if (in_array($kind, ['text', 'csv', 'markup'], true)) {
            try {
                if ((int) ($attachment['size'] ?? 0) > FilePolicy::PREVIEW_MAX_BYTES) {
                    $previewError = '文件大于 ' . FilePolicy::formatBytes(FilePolicy::PREVIEW_MAX_BYTES) . '，不提供在线预览，请下载查看。';
                } else {
                    $raw = (string) file_get_contents($localPath, false, null, 0, FilePolicy::PREVIEW_MAX_BYTES);
                    $parsed = FilePreview::text($raw);
                    if (!$parsed['ok']) {
                        $previewError = '文件编码无法解析（' . $parsed['reason'] . '），请下载查看。';
                    } else {
                        $textPreview = $parsed;
                        if ($kind === 'csv') {
                            $csvPreview = FilePreview::csv($parsed['text']);
                        }
                    }
                }
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                $previewError = '文件内容读取失败，请下载查看。';
            }
        }
        AppLog::info('material.datasheet.view', $logBase + ['source' => 'legacy-preview', 'attachment_id' => $attachmentId]);
        CuiPage::render('file-view', [
            'fileInfo' => [
                'file_key' => '',
                'original_name' => $name,
                'size_bytes' => (int) ($attachment['size'] ?? 0),
                'mime_type' => $mime,
                'sha256' => (string) ($attachment['sha256'] ?? ''),
                'category' => 'material',
                'visibility' => 'public',
                'version' => 1,
                'download_count' => 0,
                'created_at' => '',
                'updated_at' => '',
            ],
            'isOwner' => false,
            'viaShare' => false,
            'shareToken' => '',
            'returnUrl' => $returnUrl,
            'trashed' => false,
            'kind' => $kind,
            'textPreview' => $textPreview,
            'csvPreview' => $csvPreview,
            'previewError' => $previewError,
            'versions' => [],
            'links' => [[
                'object_type' => 'material',
                'object_id' => (string) ($panel['material_id'] ?? ''),
                'object_label' => $title,
                'object_url' => $materialUrl,
                'link_role' => 'datasheet',
                'is_primary' => 1,
            ]],
            'rawUrl' => $rawUrl,
            'downloadUrl' => $downloadUrl,
            'editUrl' => '',
        ], ['title' => $name . ' · 规格书预览', 'active' => 'search', 'robots' => 'noindex,nofollow', 'description' => '物料历史规格书只读预览；关闭后返回物料详情。']);
    }

    /** 演示模式规格书：仅使用 DemoData 字段，明确标注演示数据。 */
    private static function materialDatasheetDemo(string $rawId, bool $download): void
    {
        $demoId = preg_match('/^p?(\d+)$/i', $rawId, $m) === 1 ? 'p' . $m[1] : $rawId;
        $product = DemoData::product($demoId) ?? DemoData::product($rawId);
        if ($product === null) {
            CuiPage::notFound('物料不存在');
            return;
        }
        $demo = MaterialDatasheet::demoData([
            'title' => (string) ($product['title'] ?? ''),
            'package' => (string) ($product['spec'] ?? ''),
            'price' => (string) ($product['price'] ?? ''),
            'stock' => (string) ($product['stock'] ?? ''),
            'specs' => [],
        ]);
        $title = (string) ($product['title'] ?? '演示物料');
        $materialUrl = '/p/' . rawurlencode($demoId);
        AppLog::info('material.datasheet.' . ($download ? 'download' : 'view'), ['source' => 'generated', 'demo' => true, 'listing_id' => $demoId, 'download' => $download]);
        if ($download) {
            self::sendGeneratedDatasheet($demo['material'], $demo['context']);
            return;
        }
        CuiPage::render('datasheet', [
            'material' => $demo['material'],
            'context' => $demo['context'],
            'fieldRows' => MaterialDatasheet::fields($demo['material'], $demo['context']),
            'title' => $title,
            'generatedAt' => date('Y-m-d H:i:s'),
            'downloadUrl' => $materialUrl . '/datasheet?download=1',
            'materialUrl' => $materialUrl,
            'hasUploaded' => false,
            'uploadedCount' => 0,
        ], ['title' => $title . ' · 规格书', 'active' => 'search', 'robots' => 'noindex,nofollow', 'description' => '演示模式物料规格书（基于 DemoData 字段实时生成）。']);
    }

    /** 生成版 HTML 下载：attachment + nosniff + no-store，文件名 ASCII/RFC5987 双写。 */
    private static function sendGeneratedDatasheet(array $material, array $context): void
    {
        $html = MaterialDatasheet::standaloneHtml($material, $context);
        $name = MaterialDatasheet::filename($material);
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?: 'datasheet.html';
        header('Content-Type: text/html; charset=UTF-8');
        header('Content-Length: ' . strlen($html));
        header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow');
        echo $html;
    }

    /** 历史附件下发：安全内联仅限 PDF/图片/纯文本；HTML/Office/ZIP 强制 attachment。 */
    private static function sendLegacyDatasheet(string $path, array $attachment, bool $download): void
    {
        $mime = strtolower(trim((string) ($attachment['mime'] ?? '')));
        if (preg_match('#^[a-z0-9][a-z0-9.+-]*/[a-z0-9][a-z0-9.+-]*$#', $mime) !== 1) {
            $mime = 'application/octet-stream';
        }
        $inline = !$download && !empty($attachment['inline']) && $mime !== 'text/html' && $mime !== 'application/xhtml+xml';
        $name = MaterialDatasheet::legacyFileName($attachment);
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?: 'datasheet';
        $size = @filesize($path);
        header('Content-Type: ' . $mime);
        if (is_int($size) && $size >= 0) {
            header('Content-Length: ' . $size);
        }
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow');
        readfile($path);
    }

    private function match(string $pattern, string $path): ?array
    {
        if ($pattern === $path) {
            return [];
        }
        $regex = preg_replace('#\{([a-z_]+)\}#', '(?P<$1>[^/]+)', $pattern);
        if ($regex === null || !preg_match('#^' . $regex . '$#', $path, $m)) {
            return null;
        }
        $params = [];
        foreach ($m as $k => $v) {
            if (is_string($k)) {
                $params[$k] = rawurldecode((string) $v);
            }
        }
        return $params;
    }

    /**
     * 降级模式预览（?preview=）→ 健康覆盖参数；仅影响展示，不写库。
     *
     * @return array<string,mixed>
     */
    private static function degradationPreviewOverride(string $preview): array
    {
        return match ($preview) {
            'normal' => ['search_ok' => true, 'cache_ok' => true, 'db_ok' => true],
            'cache_only' => ['search_ok' => false, 'cache_ok' => true, 'db_ok' => true],
            'db_fallback' => ['search_ok' => false, 'cache_ok' => false, 'db_ok' => true],
            'filters_only' => ['search_ok' => false, 'cache_ok' => false, 'db_ok' => false],
            default => [],
        };
    }

    /**
     * 采购需求页面模型（M05 F01）：有库走仓储，无库走演示数据；异常一律四态之一，不外泄异常文本。
     *
     * @return array<string,mixed>
     */
    private static function demandCenterModel(): array
    {
        $viewer = Auth::user();
        if (!Database::configured()) {
            return DemandCenterService::demoPageData($viewer);
        }
        try {
            $service = new DemandCenterService(new PdoDemandCenterRepository(Database::pdo()));
            return $service->pageData($viewer, $_GET);
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            $demo = DemandCenterService::demoPageData($viewer);
            $demo['error'] = '需求数据读取失败，已展示演示视图：' . UserError::message($e, '请稍后重试');
            return $demo;
        }
    }

    private static function demandNotificationModel(): array
    {        $viewer = Auth::user();
        $empty = ['notifications' => [], 'unread' => 0, 'preferences' => [], 'viewer' => $viewer];
        if (!Database::configured() || $viewer === null) { return $empty; }
        try {
            $service = new DemandCenterService(new PdoDemandCenterRepository(Database::pdo()));
            $userId = (int) ($viewer['id'] ?? 0);
            $role = (string) ($viewer['role'] ?? '');
            return [
                'notifications' => $service->notifications($userId, $role, 50),
                'unread' => $service->unreadNotifications($userId, $role),
                'preferences' => $service->notificationPreferences($userId),
                'viewer' => $viewer,
            ];
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return $empty;
        }
    }

    private static function demandFinanceModel(): array
    {
        $viewer = Auth::user();
        if ($viewer === null) { return ['summary' => ['count' => 0, 'demand_amount' => 0, 'package_amount' => 0, 'contract_amount' => 0, 'order_amount' => 0, 'deposit_amount' => 0, 'deposit_confirmed' => 0, 'deposit_refunded' => 0], 'items' => [], 'viewer' => null]; }
        $service = new DemandCenterService(new PdoDemandCenterRepository(Database::pdo()));
        try {
            $data = $service->financeDashboard((int) ($viewer['id'] ?? 0), (string) ($viewer['role'] ?? '') === 'admin');
            $data['viewer'] = $viewer;
            $payTxn = trim((string) ($_GET['pay_txn'] ?? ''));
            if ($payTxn !== '') { $data['mock_payment'] = (new MockPaymentGatewayService(Database::pdo()))->find($payTxn); }
            return $data;
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return ['summary' => ['count' => 0, 'demand_amount' => 0, 'package_amount' => 0, 'contract_amount' => 0, 'order_amount' => 0, 'deposit_amount' => 0, 'deposit_confirmed' => 0, 'deposit_refunded' => 0], 'items' => [], 'viewer' => $viewer, 'error' => UserError::message($e, '财务数据读取失败')];
        }
    }

    private static function demandDashboardModel(): array
    {
        $viewer = Auth::user();
        if ($viewer === null || (string) ($viewer['role'] ?? '') !== 'admin') {
            $data = DemandDashboardService::emptyData();
            $data['error'] = '只有平台运营可以查看需求经营驾驶舱';
            $data['viewer'] = $viewer;
            return $data;
        }
        if (!Database::configured()) {
            $data = DemandDashboardService::emptyData();
            $data['viewer'] = $viewer;
            return $data;
        }
        try {
            $data = (new DemandDashboardService(Database::pdo()))->dashboard($_GET);
            $data['viewer'] = $viewer;
            return $data;
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            $data = DemandDashboardService::emptyData();
            $data['error'] = UserError::message($e, '驾驶舱数据读取失败');
            $data['viewer'] = $viewer;
            return $data;
        }
    }

    private static function purchaseRequirementModel(): array    {
        $query = array_filter(array_map(
            static fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '',
            $_GET
        ), static fn (string $v): bool => $v !== '');
        $detail = null;
        if (!Database::configured()) {
            $dashboard = PurchaseRequirementPageData::demoDashboard();
            $reqNo = (string) ($query['req_no'] ?? '');
            if ($reqNo !== '') {
                foreach ((array) ($dashboard['items'] ?? []) as $item) {
                    if (is_array($item) && (string) ($item['req_no'] ?? '') === strtoupper($reqNo)) {
                        $detail = ['requirement' => $item, 'events' => self::demoRequirementEvents((string) $item['req_no'], (string) $item['status']), 'available_actions' => (array) ($item['available_actions'] ?? [])];
                        break;
                    }
                }
            }
            return PurchaseRequirementPageData::build($dashboard, $query, ['source' => 'demo', 'detail' => $detail]);
        }
        try {
            $service = new PurchaseRequirementService(new PdoPurchaseRequirementRepository(Database::pdo()));
            $limit = (int) ($query['limit'] ?? PurchaseRequirementPageData::PAGE_SIZE);
            $cursor = (string) ($query['cursor'] ?? '');
            $dashboard = $service->dashboard($query, $cursor === '' ? null : $cursor, max(1, min(100, $limit)));
            $reqNo = (string) ($query['req_no'] ?? '');
            if ($reqNo !== '') {
                $result = $service->safeDetail($reqNo);
                if ($result['ok']) {
                    $detail = (array) $result['data'];
                }
            }
            return PurchaseRequirementPageData::build($dashboard, $query, [
                'source' => (string) ($dashboard['source'] ?? 'repository'),
                'detail' => $detail,
                'state' => (string) ($detail === null && $dashboard['count'] === 0 && (string) ($query['q'] ?? '') !== '' ? PurchaseRequirementPageData::STATE_EMPTY : ''),
            ]);
        } catch (ProcurementException $e) {
            return PurchaseRequirementPageData::build(PurchaseRequirementPageData::emptyDashboard(), $query, [
                'state' => PurchaseRequirementPageData::STATE_ERROR,
                'error' => UserError::message($e, '操作失败'),
                'source' => 'error',
            ]);
        } catch (Throwable) {
            return PurchaseRequirementPageData::build(PurchaseRequirementPageData::emptyDashboard(), $query, [
                'state' => PurchaseRequirementPageData::STATE_ERROR,
                'error' => '采购需求服务暂时不可用，请稍后重试',
                'source' => 'error',
            ]);
        }
    }

    /**
     * RFQ 页面模型（M05 F02）：列表 + 详情 + 最近比价快照。
     *
     * @return array<string,mixed>
     */
    private static function rfqQuoteModel(): array
    {
        $query = array_filter(array_map(
            static fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '',
            $_GET
        ), static fn (string $v): bool => $v !== '');
        if (!Database::configured()) {
            $dashboard = RfqQuotePageData::demoDashboard();
            $list = RfqQuotePageData::demoDetail();
            $rfqNo = strtoupper((string) ($query['rfq_no'] ?? ''));
            $inList = false;
            foreach ((array) ($dashboard['items'] ?? []) as $item) {
                if (is_array($item) && (string) ($item['rfq_no'] ?? '') === $rfqNo) {
                    $inList = true;
                    break;
                }
            }
            if ($rfqNo === '' || $inList) {
                $list['rfq']['rfq_no'] = $rfqNo !== '' ? $rfqNo : (string) $list['rfq']['rfq_no'];
            }
            return RfqQuotePageData::build($dashboard, $query, ['source' => 'demo', 'detail' => $list]);
        }
        try {
            $pdo = Database::pdo();
            $rfqRepo = new PdoRfqQuoteRepository($pdo);
            $rfqService = new RfqQuoteService($rfqRepo);
            $comparisonService = new PriceComparisonService($rfqRepo, new PdoPriceComparisonRepository($pdo));
            $limit = (int) ($query['limit'] ?? RfqQuotePageData::PAGE_SIZE);
            $cursor = (string) ($query['cursor'] ?? '');
            $dashboard = $rfqService->dashboard($query, $cursor === '' ? null : $cursor, max(1, min(100, $limit)));
            $detail = null;
            $comparison = null;
            $latest = null;
            $rfqNo = strtoupper((string) ($query['rfq_no'] ?? ''));
            if ($rfqNo !== '') {
                $detailResult = $rfqService->safeDetail($rfqNo);
                if ($detailResult['ok']) {
                    $detail = (array) $detailResult['data'];
                }
                $latestResult = $comparisonService->safeLatest($rfqNo);
                if ($latestResult['ok']) {
                    $latest = (array) $latestResult['data'];
                }
            }
            return RfqQuotePageData::build($dashboard, $query, [
                'source' => (string) ($dashboard['source'] ?? 'repository'),
                'detail' => $detail,
                'comparison' => $comparison,
                'latest' => $latest,
            ]);
        } catch (ProcurementException $e) {
            return RfqQuotePageData::build(RfqQuotePageData::emptyDashboard(), $query, [
                'state' => RfqQuotePageData::STATE_ERROR,
                'error' => UserError::message($e, '操作失败'),
                'source' => 'error',
            ]);
        } catch (Throwable) {
            return RfqQuotePageData::build(RfqQuotePageData::emptyDashboard(), $query, [
                'state' => RfqQuotePageData::STATE_ERROR,
                'error' => 'RFQ 服务暂时不可用，请稍后重试',
                'source' => 'error',
            ]);
        }
    }

    /**
     * 采购相关 JSON 端点：GET /buyer/{requirements,rfqs}/(rows|summary).json
     */
    private static function procurementJson(string $path): void
    {
        if (!Auth::can('quote.create')) {
            Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
            return;
        }
        $isRequirements = str_starts_with($path, '/buyer/requirements');
        if (!Database::configured()) {
            if ($isRequirements) {
                $data = str_ends_with($path, 'summary.json')
                    ? (new PurchaseRequirementService())->summary()
                    : PurchaseRequirementPageData::demoDashboard();
            } else {
                $data = str_ends_with($path, 'summary.json')
                    ? (new RfqQuoteService())->summary()
                    : RfqQuotePageData::demoDashboard();
            }
            Cui::json(['ok' => true, 'data' => $data + ['source' => 'demo']]);
            return;
        }
        try {
            $pdo = Database::pdo();
            if ($isRequirements) {
                $service = new PurchaseRequirementService(new PdoPurchaseRequirementRepository($pdo));
                $result = str_ends_with($path, 'summary.json')
                    ? $service->safeSummary($_GET)
                    : $service->safeList($_GET, self::queryString($_GET, 'cursor'), self::queryInt($_GET, 'limit', 20));
            } else {
                $rfqRepo = new PdoRfqQuoteRepository($pdo);
                $service = new RfqQuoteService($rfqRepo);
                $result = str_ends_with($path, 'summary.json')
                    ? $service->safeSummary()
                    : $service->safeList($_GET, self::queryString($_GET, 'cursor'), self::queryInt($_GET, 'limit', 20));
            }
            if (!$result['ok']) {
                Cui::json(['ok' => false, 'error' => $result['error']], (int) ($result['error']['status'] ?? 503));
                return;
            }
            Cui::json(['ok' => true, 'data' => $result['data']]);
        } catch (Throwable) {
            Cui::json(['ok' => false, 'error' => ['code' => 'procurement_unavailable', 'message' => '采购服务异常']], 503);
        }
    }

    /**
     * 采购相关表单动作（POST + CSRF）：创建/流转/建单/报价/截止/比价/授标。
     * 全部 POST/Redirect/GET：成功写 flash 提示并跳回列表或详情，失败写错误提示（不泄漏 SQL）。
     */
    private static function procurementAction(string $path): void
    {
        $accept = str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
        $back = str_starts_with($path, '/buyer/rfqs') ? '/buyer/rfqs' : '/buyer/requirements';
        if (!Auth::can('quote.create')) {
            if ($accept) {
                Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
            } else {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode($path)));
            }
            return;
        }
        $token = $_POST['_csrf'] ?? '';
        if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
            if ($accept) {
                Cui::json(['ok' => false, 'error' => ['code' => 'csrf_failed', 'message' => 'CSRF 校验失败']], 403);
            } else {
                Cui::flash(str_starts_with($path, '/buyer/rfqs') ? 'rfq_error' : 'requirement_error', '表单已过期，请刷新后重试');
                header('Location: ' . Cui::url($back));
            }
            return;
        }
        $actor = (string) (Auth::user()['name'] ?? 'system');
        $buyerId = (int) (Auth::id() ?? 0);
        $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
        $reqNo = strtoupper(trim((string) ($_POST['req_no'] ?? '')));
        $message = '';
        $error = null;
        $redirect = $back;
        try {
            if (!Database::configured()) {
                throw ProcurementException::unavailable('数据库未配置，采购动作不可用');
            }
            $pdo = Database::pdo();
            if ($path === '/buyer/requirements/create') {
                $service = new PurchaseRequirementService(new PdoPurchaseRequirementRepository($pdo));
                $result = $service->create([
                    'buyer_id' => $buyerId,
                    'title' => (string) ($_POST['title'] ?? ''),
                    'category' => (string) ($_POST['category'] ?? ''),
                    'qty' => (string) ($_POST['qty'] ?? '0'),
                    'unit' => (string) ($_POST['unit'] ?? '件'),
                    'target_price' => (string) ($_POST['target_price'] ?? '0'),
                    'currency' => (string) ($_POST['currency'] ?? 'CNY'),
                    'priority' => (string) ($_POST['priority'] ?? 'normal'),
                    'deadline' => (string) ($_POST['deadline'] ?? ''),
                    'need_date' => (string) ($_POST['need_date'] ?? ''),
                    'owner' => (string) ($_POST['owner'] ?? $actor),
                    'note' => (string) ($_POST['note'] ?? ''),
                    'actor' => $actor,
                ]);
                $message = $result['created'] ? '需求已创建：' . $result['requirement']['req_no'] : '需求已存在（幂等）：' . $result['requirement']['req_no'];
                $redirect = '/buyer/requirements?req_no=' . rawurlencode((string) $result['requirement']['req_no']);
            } elseif ($path === '/buyer/requirements/transition') {
                $service = new PurchaseRequirementService(new PdoPurchaseRequirementRepository($pdo));
                $result = $service->transition($reqNo, (string) ($_POST['action'] ?? ''), $actor);
                $message = '需求 ' . $reqNo . '：' . $result['to_status'] . '（' . $result['from_status'] . ' → ' . $result['to_status'] . '）';
                $redirect = '/buyer/requirements?req_no=' . rawurlencode($reqNo);
            } elseif ($path === '/buyer/rfqs/create') {
                $rfqService = new RfqQuoteService(new PdoRfqQuoteRepository($pdo));
                $supplierCodes = array_values(array_filter(array_map('trim', explode(',', (string) ($_POST['supplier_codes'] ?? '')))));
                $lines = self::parseRfqLines((string) ($_POST['lines'] ?? ''));
                $result = $rfqService->createRfq([
                    'buyer_id' => $buyerId,
                    'title' => (string) ($_POST['title'] ?? ''),
                    'requirement_no' => (string) ($_POST['requirement_no'] ?? ''),
                    'currency' => (string) ($_POST['currency'] ?? 'CNY'),
                    'deadline' => (string) ($_POST['deadline'] ?? ''),
                    'supplier_codes' => $supplierCodes,
                    'lines' => $lines,
                ]);
                $message = $result['created'] ? 'RFQ 已创建：' . $result['rfq']['rfq_no'] . '（邀约 ' . (int) $result['invited_count'] . ' 家）' : 'RFQ 已存在（幂等）：' . $result['rfq']['rfq_no'];
                $redirect = '/buyer/rfqs?rfq_no=' . rawurlencode((string) $result['rfq']['rfq_no']);
            } elseif ($path === '/buyer/rfqs/quote') {
                $rfqService = new RfqQuoteService(new PdoRfqQuoteRepository($pdo));
                $result = $rfqService->submitQuote([
                    'rfq_no' => $rfqNo,
                    'quote_no' => (string) ($_POST['quote_no'] ?? ''),
                    'supplier_code' => (string) ($_POST['supplier_code'] ?? ''),
                    'supplier_name' => (string) ($_POST['supplier_name'] ?? ''),
                    'tax_rate' => (string) ($_POST['tax_rate'] ?? '0'),
                    'payment_days' => (string) ($_POST['payment_days'] ?? '0'),
                    'lines' => self::parseQuoteLines((string) ($_POST['lines'] ?? '')),
                ]);
                $message = '报价 ' . $result['quote']['quote_no'] . ' 已提交：' . ($result['validation']['valid'] ? '有效' : '无效') . '，含税合计 ¥' . number_format((float) $result['validation']['total'], 2);
                $redirect = '/buyer/rfqs?rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/buyer/rfqs/close') {
                $rfqService = new RfqQuoteService(new PdoRfqQuoteRepository($pdo));
                $result = $rfqService->closeRfq($rfqNo);
                $message = 'RFQ ' . $rfqNo . ' 已截止：按时 ' . count((array) $result['accepted_quote_codes']) . ' 份，越期 ' . count((array) $result['late_quote_codes']) . ' 份';
                $redirect = '/buyer/rfqs?rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/buyer/rfqs/compare') {
                $rfqRepo = new PdoRfqQuoteRepository($pdo);
                $comparisonService = new PriceComparisonService($rfqRepo, new PdoPriceComparisonRepository($pdo));
                $result = $comparisonService->compare($rfqNo, ['award_mode' => (string) ($_POST['award_mode'] ?? 'auto')]);
                $message = '比价完成：有效报价 ' . (int) $result['summary']['eligible_count'] . ' 份，综合最优 ' . (string) $result['summary']['best_overall'];
                $redirect = '/buyer/rfqs?rfq_no=' . rawurlencode($rfqNo);
            } elseif ($path === '/buyer/rfqs/award') {
                $rfqRepo = new PdoRfqQuoteRepository($pdo);
                $comparisonService = new PriceComparisonService($rfqRepo, new PdoPriceComparisonRepository($pdo));
                $result = $comparisonService->award($rfqNo, ['award_mode' => (string) ($_POST['award_mode'] ?? 'auto')]);
                $message = $result['awarded']
                    ? '授标完成（' . $result['mode'] . '）：合计 ¥' . number_format((float) ($result['totals']['total'] ?? 0), 2)
                    : '未授标：' . (string) ($result['award']['notice'] ?? '无有效报价');
                if (($result['awarded'] ?? false) === true) {
                    try { (new PdoDemandCenterRepository($pdo))->recordAward($rfqNo, $result, $buyerId); } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
                    try {
                        $orders = (new RfqOrderService($pdo))->convert($rfqNo, $result, $buyerId);
                        if ($orders !== []) {
                            $message .= '；订单 ' . implode('、', array_map(static fn (array $o): string => (string) $o['order_no'], $orders));
                            try { (new PdoDemandCenterRepository($pdo))->recordOrders($rfqNo, $orders, $buyerId); } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
                        }
                    } catch (Throwable $e) { $message .= '；订单转换失败：' . UserError::message($e, '请稍后重试'); }
                }
                $redirect = '/buyer/rfqs?rfq_no=' . rawurlencode($rfqNo);
            } else {
                throw ProcurementException::notFound('未知采购动作');
            }
        } catch (ProcurementException $e) {
            $error = UserError::message($e, '操作失败');
        } catch (Throwable) {
            $error = '采购动作执行失败，请稍后重试';
        }
        if ($accept) {
            if ($error !== null) {
                Cui::json(['ok' => false, 'error' => ['code' => 'procurement_action_failed', 'message' => $error]], 422);
            } else {
                Cui::json(['ok' => true, 'data' => ['message' => $message, 'redirect' => Cui::url($redirect)]]);
            }
            return;
        }
        if ($error !== null) {
            Cui::flash(str_starts_with($path, '/buyer/rfqs') ? 'rfq_error' : 'requirement_error', $error);
        } else {
            Cui::flash(str_starts_with($path, '/buyer/rfqs') ? 'rfq_notice' : 'requirement_notice', $message);
        }
        header('Location: ' . Cui::url($redirect));
    }

    /**
     * 解析 RFQ 需求行文本：每行「行号|物料编码|数量|目标单价[|名称|单位]」。
     *
     * @return array<int,array<string,mixed>>
     */
    public static function parseRfqLines(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            if (count($parts) < 4) {
                throw ProcurementException::invalid('需求行格式非法（需 行号|物料编码|数量|目标单价）：' . $line);
            }
            $out[] = [
                'line_no' => (int) $parts[0],
                'material_part' => (string) $parts[1],
                'quantity' => (float) $parts[2],
                'target_price' => (float) $parts[3],
                'material_name' => (string) ($parts[4] ?? ''),
                'unit' => (string) ($parts[5] ?? '个'),
            ];
        }
        if ($out === []) {
            throw ProcurementException::invalid('至少需要 1 行需求');
        }
        return $out;
    }

    /**
     * 解析报价行文本：每行「行号|物料编码|单价|交期天|MOQ」或「行号|物料编码|数量|单价|交期天|MOQ」。
     *
     * @return array<int,array<string,mixed>>
     */
    public static function parseQuoteLines(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $count = count($parts);
            if ($count >= 6) {
                $row = ['line_no' => (int) $parts[0], 'material_part' => (string) $parts[1], 'quantity' => (float) $parts[2], 'unit_price' => (float) $parts[3], 'lead_days' => (int) $parts[4], 'moq' => (float) $parts[5]];
            } elseif ($count >= 5) {
                $row = ['line_no' => (int) $parts[0], 'material_part' => (string) $parts[1], 'unit_price' => (float) $parts[2], 'lead_days' => (int) $parts[3], 'moq' => (float) $parts[4]];
            } else {
                throw ProcurementException::invalid('报价行格式非法（需 行号|物料编码|单价|交期|MOQ）：' . $line);
            }
            $out[] = $row;
        }
        if ($out === []) {
            throw ProcurementException::invalid('至少需要 1 行报价明细');
        }
        return $out;
    }

    /**
     * 比价与选择页面模型（M05 比价与选择）：快照列表 + 最近一次快照详情；异常一律四态之一。
     *
     * @return array<string,mixed>
     */
    private static function comparisonModel(): array
    {
        $query = self::cleanQuery();
        if (($query['status'] ?? '') === 'all') {
            unset($query['status']);
        }
        $rfqNo = strtoupper(trim((string) ($query['rfq_no'] ?? '')));
        if (!Database::configured()) {
            $dashboard = BuyerComparisonPageData::demoDashboard();
            $detail = null;
            if ($rfqNo !== '') {
                foreach ((array) ($dashboard['items'] ?? []) as $item) {
                    if (is_array($item) && (string) ($item['rfq_no'] ?? '') === $rfqNo) {
                        $detail = ['rfq_no' => $rfqNo, 'snapshot' => $item];
                        break;
                    }
                }
            }
            return BuyerComparisonPageData::build($dashboard, $query, ['source' => 'demo', 'detail' => $detail]);
        }
        try {
            $pdo = Database::pdo();
            $service = new PriceComparisonService(new PdoRfqQuoteRepository($pdo), new PdoPriceComparisonRepository($pdo));
            $limit = max(1, min(100, (int) ($query['limit'] ?? BuyerComparisonPageData::PAGE_SIZE)));
            $cursor = trim((string) ($query['cursor'] ?? ''));
            $dashboard = $service->list($query, $cursor === '' ? null : $cursor, $limit);
            $detail = null;
            if ($rfqNo !== '') {
                $latest = $service->latest($rfqNo);
                if (($latest['found'] ?? false) === true) {
                    $detail = ['rfq_no' => (string) ($latest['rfq_no'] ?? $rfqNo), 'snapshot' => $latest['snapshot']];
                }
            }
            return BuyerComparisonPageData::build($dashboard, $query, [
                'source' => (string) ($dashboard['source'] ?? 'repository'),
                'detail' => $detail,
            ]);
        } catch (ProcurementException $e) {
            return BuyerComparisonPageData::build(BuyerComparisonPageData::emptyDashboard(), $query, [
                'state' => BuyerComparisonPageData::STATE_ERROR,
                'error' => UserError::message($e, '操作失败'),
                'source' => 'error',
            ]);
        } catch (Throwable) {
            return BuyerComparisonPageData::build(BuyerComparisonPageData::emptyDashboard(), $query, [
                'state' => BuyerComparisonPageData::STATE_ERROR,
                'error' => '比价服务暂时不可用，请稍后重试',
                'source' => 'error',
            ]);
        }
    }

    /**
     * 合同页面模型（M05 合同）：列表 + 详情 + 事件；异常一律四态之一，不外泄异常文本。
     *
     * @return array<string,mixed>
     */
    private static function contractModel(): array
    {
        $query = self::cleanQuery();
        if (($query['status'] ?? '') === 'all') {
            unset($query['status']);
        }
        $contractNo = strtoupper(trim((string) ($query['contract_no'] ?? '')));
        if (!Database::configured()) {
            $dashboard = ContractPageData::demoDashboard();
            $detail = null;
            if ($contractNo !== '') {
                foreach ((array) ($dashboard['items'] ?? []) as $item) {
                    if (is_array($item) && (string) ($item['contract_no'] ?? '') === $contractNo) {
                        $service = new ContractService();
                        $detail = [
                            'contract' => $item,
                            'events' => [],
                            'event_count' => 0,
                            'available_actions' => ContractService::availableActions($item),
                            'source' => 'demo',
                        ];
                        $detail['contract'] = $service->decorate($item);
                        break;
                    }
                }
            }
            return ContractPageData::build($dashboard, $query, ['source' => 'demo', 'detail' => $detail]);
        }
        try {
            $service = new ContractService(new PdoContractRepository(Database::pdo()));
            $limit = max(1, min(100, (int) ($query['limit'] ?? ContractPageData::PAGE_SIZE)));
            $cursor = trim((string) ($query['cursor'] ?? ''));
            $dashboard = $service->dashboard($query, $cursor === '' ? null : $cursor, $limit);
            $detail = null;
            if ($contractNo !== '') {
                $result = $service->safeDetail($contractNo);
                if ($result['ok']) {
                    $detail = (array) $result['data'];
                }
            }
            return ContractPageData::build($dashboard, $query, [
                'source' => (string) ($dashboard['source'] ?? 'repository'),
                'detail' => $detail,
            ]);
        } catch (ProcurementException $e) {
            return ContractPageData::build(ContractPageData::emptyDashboard(), $query, [
                'state' => ContractPageData::STATE_ERROR,
                'error' => UserError::message($e, '操作失败'),
                'source' => 'error',
            ]);
        } catch (Throwable) {
            return ContractPageData::build(ContractPageData::emptyDashboard(), $query, [
                'state' => ContractPageData::STATE_ERROR,
                'error' => '合同服务暂时不可用，请稍后重试',
                'source' => 'error',
            ]);
        }
    }

    /**
     * 比价 / 合同页面 JSON 端点：GET /buyer/{comparisons,contracts}/(rows|summary).json。
     * 表未就绪或仓储异常时返回 200 空数据（页面降级而不是 503）。
     */
    private static function tradeJson(string $path): void
    {
        if (!Auth::can('quote.create')) {
            Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
            return;
        }
        $isContracts = str_starts_with($path, '/buyer/contracts');
        $isSummary = str_ends_with($path, 'summary.json');
        if (!Database::configured()) {
            if ($isContracts) {
                $service = new ContractService();
                $data = $isSummary ? $service->summary() : ContractPageData::demoDashboard();
            } else {
                $service = new PriceComparisonService();
                $data = $isSummary ? $service->summary() : BuyerComparisonPageData::demoDashboard();
            }
            Cui::json(['ok' => true, 'data' => $data + ['source' => 'demo']]);
            return;
        }
        try {
            $pdo = Database::pdo();
            if ($isContracts) {
                $service = new ContractService(new PdoContractRepository($pdo));
                $result = $isSummary ? $service->safeSummary() : $service->safeList($_GET, self::queryString($_GET, 'cursor'), self::queryInt($_GET, 'limit', 20));
            } else {
                $service = new PriceComparisonService(new PdoRfqQuoteRepository($pdo), new PdoPriceComparisonRepository($pdo));
                $result = $isSummary ? $service->safeSummary() : $service->safeList($_GET, self::queryString($_GET, 'cursor'), self::queryInt($_GET, 'limit', 20));
            }
            if (!$result['ok']) {
                $empty = $isContracts ? self::contractEmptyData() : self::comparisonEmptyData();
                Cui::json(['ok' => true, 'data' => $empty + ['notice' => '数据表尚未就绪，返回空数据']]);
                return;
            }
            Cui::json(['ok' => true, 'data' => $result['data']]);
        } catch (Throwable) {
            $empty = $isContracts ? self::contractEmptyData() : self::comparisonEmptyData();
            Cui::json(['ok' => true, 'data' => $empty + ['notice' => '数据表尚未就绪，返回空数据']]);
        }
    }

    /**
     * 比价 / 合同表单动作（POST + CSRF）：全部 POST/Redirect/GET，失败写错误提示（不泄漏 SQL）。
     */
    private static function tradeAction(string $path): void
    {
        $accept = str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
        $isContracts = str_starts_with($path, '/buyer/contracts');
        $back = $isContracts ? '/buyer/contracts' : '/buyer/comparisons';
        $flashPrefix = $isContracts ? 'contract' : 'comparison';
        if (!Auth::can('quote.create')) {
            if ($accept) {
                Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
            } else {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode($path)));
            }
            return;
        }
        $token = $_POST['_csrf'] ?? '';
        if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
            if ($accept) {
                Cui::json(['ok' => false, 'error' => ['code' => 'csrf_failed', 'message' => 'CSRF 校验失败']], 403);
            } else {
                Cui::flash($flashPrefix . '_error', '表单已过期，请刷新后重试');
                header('Location: ' . Cui::url($back));
            }
            return;
        }
        $actor = (string) (Auth::user()['name'] ?? 'system');
        $buyerId = (int) (Auth::id() ?? 0);
        $message = '';
        $error = null;
        $redirect = $back;
        try {
            if (!Database::configured()) {
                throw ProcurementException::unavailable('数据库未配置，动作不可用');
            }
            $pdo = Database::pdo();
            if ($isContracts) {
                $service = new ContractService(new PdoContractRepository($pdo));
                if ($path === '/buyer/contracts/create') {
                    $result = $service->create([
                        'buyer_id' => $buyerId,
                        'title' => (string) ($_POST['title'] ?? ''),
                        'seller_name' => (string) ($_POST['seller_name'] ?? ''),
                        'seller_code' => (string) ($_POST['seller_code'] ?? ''),
                        'category' => (string) ($_POST['category'] ?? ''),
                        'amount' => (string) ($_POST['amount'] ?? '0'),
                        'currency' => (string) ($_POST['currency'] ?? 'CNY'),
                        'sign_mode' => (string) ($_POST['sign_mode'] ?? 'online'),
                        'source_no' => (string) ($_POST['source_no'] ?? ''),
                        'start_date' => (string) ($_POST['start_date'] ?? ''),
                        'end_date' => (string) ($_POST['end_date'] ?? ''),
                        'owner' => (string) ($_POST['owner'] ?? $actor),
                        'note' => (string) ($_POST['note'] ?? ''),
                        'actor' => $actor,
                    ]);
                    $message = $result['created'] ? '合同已创建：' . $result['contract']['contract_no'] : '合同已存在（幂等）：' . $result['contract']['contract_no'];
                    $redirect = '/buyer/contracts?contract_no=' . rawurlencode((string) $result['contract']['contract_no']);
                } elseif ($path === '/buyer/contracts/action') {
                    $contractNo = strtoupper(trim((string) ($_POST['contract_no'] ?? '')));
                    $result = $service->transition($contractNo, (string) ($_POST['action'] ?? ''), $actor);
                    $message = '合同 ' . $contractNo . '：' . $result['from_status'] . ' → ' . $result['to_status'];
                    $redirect = '/buyer/contracts?contract_no=' . rawurlencode($contractNo);
                } else {
                    throw ProcurementException::notFound('未知合同动作');
                }
            } else {
                $service = new PriceComparisonService(new PdoRfqQuoteRepository($pdo), new PdoPriceComparisonRepository($pdo));
                $rfqNo = strtoupper(trim((string) ($_POST['rfq_no'] ?? '')));
                $awardMode = (string) ($_POST['award_mode'] ?? 'auto');
                if ($path === '/buyer/comparisons/recompare') {
                    $result = $service->compare($rfqNo, ['award_mode' => $awardMode]);
                    $message = '比价完成：有效报价 ' . (int) $result['summary']['eligible_count'] . ' 份，综合最优 ' . (string) $result['summary']['best_overall'];
                    $redirect = '/buyer/comparisons?rfq_no=' . rawurlencode($rfqNo);
                } elseif ($path === '/buyer/comparisons/award') {
                    $result = $service->award($rfqNo, ['award_mode' => $awardMode, 'actor' => $actor]);
                    $message = $result['awarded']
                        ? '授标完成（' . $result['mode'] . '）：合计 ¥' . number_format((float) ($result['totals']['total'] ?? 0), 2)
                        : '未授标：' . (string) ($result['award']['notice'] ?? '无有效报价');
                    if (($result['awarded'] ?? false) === true) {
                        try { (new PdoDemandCenterRepository($pdo))->recordAward($rfqNo, $result, $buyerId); } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
                        try {
                            $orders = (new RfqOrderService($pdo))->convert($rfqNo, $result, $buyerId);
                            if ($orders !== []) {
                                $message .= '；订单 ' . implode('、', array_map(static fn (array $o): string => (string) $o['order_no'], $orders));
                                try { (new PdoDemandCenterRepository($pdo))->recordOrders($rfqNo, $orders, $buyerId); } catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
                            }
                        } catch (Throwable $e) { $message .= '；订单转换失败：' . UserError::message($e, '请稍后重试'); }
                    }
                    $redirect = '/buyer/comparisons?rfq_no=' . rawurlencode($rfqNo);
                } else {
                    throw ProcurementException::notFound('未知比价动作');
                }
            }
        } catch (ProcurementException $e) {
            $error = UserError::message($e, '操作失败');
        } catch (Throwable) {
            $error = '动作执行失败，请稍后重试';
        }
        if ($accept) {
            if ($error !== null) {
                Cui::json(['ok' => false, 'error' => ['code' => 'trade_action_failed', 'message' => $error]], 422);
            } else {
                Cui::json(['ok' => true, 'data' => ['message' => $message, 'redirect' => Cui::url($redirect)]]);
            }
            return;
        }
        if ($error !== null) {
            Cui::flash($flashPrefix . '_error', $error);
        } else {
            Cui::flash($flashPrefix . '_notice', $message);
        }
        header('Location: ' . Cui::url($redirect));
    }

    /** @return array<string,mixed> */
    private static function comparisonEmptyData(): array
    {
        $summary = BuyerComparisonPageData::defaultSummary();
        return [
            'items' => [],
            'count' => 0,
            'next_cursor' => null,
            'has_more' => false,
            'limit' => BuyerComparisonPageData::PAGE_SIZE,
            'cursor_applied' => false,
            'summary' => $summary,
            'kpis' => PriceComparisonService::kpis($summary),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    private static function contractEmptyData(): array
    {
        $summary = ContractPageData::defaultSummary();
        return [
            'items' => [],
            'count' => 0,
            'next_cursor' => null,
            'has_more' => false,
            'limit' => ContractPageData::PAGE_SIZE,
            'cursor_applied' => false,
            'summary' => $summary,
            'kpis' => ContractService::kpis($summary),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /**
     * 过滤查询参数（只保留标量且非空）。
     *
     * @return array<string,string>
     */
    private static function cleanQuery(): array
    {
        return array_filter(array_map(
            static fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '',
            $_GET
        ), static fn (string $v): bool => $v !== '');
    }

    /**
     * 订单页面模型（M05 订单）：列表 + 详情 + 事件；异常一律四态之一。
     *
     * @return array<string,mixed>
     */
    private static function orderModel(): array
    {
        $query = self::cleanQuery();
        if (($query['status'] ?? '') === 'all') {
            unset($query['status']);
        }
        $orderNo = strtoupper(trim((string) ($query['order_no'] ?? '')));
        if (!Database::configured()) {
            $dashboard = BuyerOrderPageData::demoDashboard();
            $detail = null;
            if ($orderNo !== '') {
                foreach ((array) ($dashboard['items'] ?? []) as $item) {
                    if (is_array($item) && (string) ($item['order_no'] ?? '') === $orderNo) {
                        $detail = ['order' => $item, 'events' => [], 'event_count' => 0, 'available_actions' => TradeOrderLifecycleService::availableActions($item), 'source' => 'demo'];
                        break;
                    }
                }
            }
            return BuyerOrderPageData::build($dashboard, $query, ['source' => 'demo', 'detail' => $detail]);
        }
        try {
            $service = new TradeOrderLifecycleService(new PdoOrderLifecycleRepository(Database::pdo()));
            $limit = max(1, min(100, (int) ($query['limit'] ?? BuyerOrderPageData::PAGE_SIZE)));
            $cursor = trim((string) ($query['cursor'] ?? ''));
            $dashboard = $service->dashboard($query, $cursor === '' ? null : $cursor, $limit);
            $detail = null;
            if ($orderNo !== '') {
                $result = $service->safeDetail($orderNo);
                if ($result['ok']) {
                    $detail = (array) $result['data'];
                }
            }
            return BuyerOrderPageData::build($dashboard, $query, [
                'source' => (string) ($dashboard['source'] ?? 'repository'),
                'detail' => $detail,
            ]);
        } catch (ProcurementException $e) {
            return BuyerOrderPageData::build(BuyerOrderPageData::emptyDashboard(), $query, [
                'state' => BuyerOrderPageData::STATE_ERROR,
                'error' => UserError::message($e, '操作失败'),
                'source' => 'error',
            ]);
        } catch (Throwable) {
            return BuyerOrderPageData::build(BuyerOrderPageData::emptyDashboard(), $query, [
                'state' => BuyerOrderPageData::STATE_ERROR,
                'error' => '订单服务暂时不可用，请稍后重试',
                'source' => 'error',
            ]);
        }
    }

    /**
     * 支付页面模型（M05 支付）：列表 + 详情 + 事件；异常一律四态之一。
     *
     * @return array<string,mixed>
     */
    private static function paymentModel(): array
    {
        $query = self::cleanQuery();
        if (($query['status'] ?? '') === 'all') {
            unset($query['status']);
        }
        $paymentNo = strtoupper(trim((string) ($query['payment_no'] ?? '')));
        if (!Database::configured()) {
            $dashboard = PaymentPageData::demoDashboard();
            $detail = null;
            if ($paymentNo !== '') {
                foreach ((array) ($dashboard['items'] ?? []) as $item) {
                    if (is_array($item) && (string) ($item['payment_no'] ?? '') === $paymentNo) {
                        $detail = ['payment' => $item, 'events' => [], 'event_count' => 0, 'available_actions' => PaymentIntentService::availableActions($item), 'source' => 'demo'];
                        break;
                    }
                }
            }
            return PaymentPageData::build($dashboard, $query, ['source' => 'demo', 'detail' => $detail]);
        }
        try {
            $service = new PaymentIntentService(new PdoPaymentIntentRepository(Database::pdo()));
            $limit = max(1, min(100, (int) ($query['limit'] ?? PaymentPageData::PAGE_SIZE)));
            $cursor = trim((string) ($query['cursor'] ?? ''));
            $dashboard = $service->dashboard($query, $cursor === '' ? null : $cursor, $limit);
            $detail = null;
            if ($paymentNo !== '') {
                $result = $service->safeDetail($paymentNo);
                if ($result['ok']) {
                    $detail = (array) $result['data'];
                }
            }
            return PaymentPageData::build($dashboard, $query, [
                'source' => (string) ($dashboard['source'] ?? 'repository'),
                'detail' => $detail,
            ]);
        } catch (ProcurementException $e) {
            return PaymentPageData::build(PaymentPageData::emptyDashboard(), $query, [
                'state' => PaymentPageData::STATE_ERROR,
                'error' => UserError::message($e, '操作失败'),
                'source' => 'error',
            ]);
        } catch (Throwable) {
            return PaymentPageData::build(PaymentPageData::emptyDashboard(), $query, [
                'state' => PaymentPageData::STATE_ERROR,
                'error' => '支付服务暂时不可用，请稍后重试',
                'source' => 'error',
            ]);
        }
    }

    /**
     * 订单 / 支付页面 JSON 端点：GET /buyer/{orders,payments}/(rows|summary).json。
     * 表未就绪或仓储异常时返回 200 空数据（页面降级而不是 503）。
     */
    private static function tradeLifecycleJson(string $path): void
    {
        if (!Auth::can('quote.create')) {
            Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
            return;
        }
        $isOrders = str_starts_with($path, '/buyer/orders');
        $isSummary = str_ends_with($path, 'summary.json');
        $hasDbBuyer = Auth::role() === 'buyer' && Auth::hasDatabaseIdentity();
        $actorBuyerId = $hasDbBuyer ? (int) (Auth::id() ?? 0) : 0;
        if ($actorBuyerId > 0 && !$isSummary) {
            $_GET['buyer_id'] = $actorBuyerId;
        }
        if (!Database::configured()) {
            if ($isOrders) {
                $service = new TradeOrderLifecycleService();
                $data = $isSummary ? $service->summary($actorBuyerId > 0 ? $actorBuyerId : null) : BuyerOrderPageData::demoDashboard();
            } else {
                $service = new PaymentIntentService();
                $data = $isSummary ? $service->summary($actorBuyerId > 0 ? $actorBuyerId : null) : PaymentPageData::demoDashboard();
            }
            Cui::json(['ok' => true, 'data' => $data + ['source' => 'demo']]);
            return;
        }
        try {
            $pdo = Database::pdo();
            if ($isOrders) {
                $service = new TradeOrderLifecycleService(new PdoOrderLifecycleRepository($pdo));
                $result = $isSummary ? $service->safeSummary($actorBuyerId > 0 ? $actorBuyerId : null) : $service->safeList($_GET, self::queryString($_GET, 'cursor'), self::queryInt($_GET, 'limit', 20));
            } else {
                $service = new PaymentIntentService(new PdoPaymentIntentRepository($pdo));
                $result = $isSummary ? $service->safeSummary($actorBuyerId > 0 ? $actorBuyerId : null) : $service->safeList($_GET, self::queryString($_GET, 'cursor'), self::queryInt($_GET, 'limit', 20));
            }
            if (!$result['ok']) {
                $empty = $isOrders ? self::orderEmptyData() : self::paymentEmptyData();
                Cui::json(['ok' => true, 'data' => $empty + ['notice' => '数据表尚未就绪，返回空数据']]);
                return;
            }
            Cui::json(['ok' => true, 'data' => $result['data']]);
        } catch (Throwable) {
            $empty = $isOrders ? self::orderEmptyData() : self::paymentEmptyData();
            Cui::json(['ok' => true, 'data' => $empty + ['notice' => '数据表尚未就绪，返回空数据']]);
        }
    }

    /**
     * 订单 / 支付表单动作（POST + CSRF）：全部 POST/Redirect/GET，失败写错误提示（不泄漏 SQL）。
     */
    private static function tradeLifecycleAction(string $path): void
    {
        $accept = str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
        $isOrders = str_starts_with($path, '/buyer/orders');
        $back = $isOrders ? '/buyer/orders' : '/buyer/payments';
        $flashPrefix = $isOrders ? 'order' : 'payment';
        if (!Auth::can('quote.create')) {
            if ($accept) {
                Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
            } else {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode($path)));
            }
            return;
        }
        $token = $_POST['_csrf'] ?? '';
        if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
            if ($accept) {
                Cui::json(['ok' => false, 'error' => ['code' => 'csrf_failed', 'message' => 'CSRF 校验失败']], 403);
            } else {
                Cui::flash($flashPrefix . '_error', '表单已过期，请刷新后重试');
                header('Location: ' . Cui::url($back));
            }
            return;
        }
        $actor = (string) (Auth::user()['name'] ?? 'system');
        $buyerId = (int) (Auth::id() ?? 0);
        $message = '';
        $error = null;
        $redirect = $back;
        try {
            if (!Database::configured()) {
                throw ProcurementException::unavailable('数据库未配置，动作不可用');
            }
            $pdo = Database::pdo();
            if ($isOrders) {
                $service = new TradeOrderLifecycleService(new PdoOrderLifecycleRepository($pdo));
                if ($path === '/buyer/orders/create') {
                    $result = $service->create([
                        'buyer_id' => $buyerId,
                        'title' => (string) ($_POST['title'] ?? ''),
                        'seller_name' => (string) ($_POST['seller_name'] ?? ''),
                        'contract_no' => (string) ($_POST['contract_no'] ?? ''),
                        'qty' => (string) ($_POST['qty'] ?? '0'),
                        'unit' => (string) ($_POST['unit'] ?? '件'),
                        'unit_price' => (string) ($_POST['unit_price'] ?? '0'),
                        'amount' => (string) ($_POST['amount'] ?? '0'),
                        'source_type' => (string) ($_POST['contract_no'] ?? '') !== '' ? 'contract' : 'manual',
                        'source_no' => (string) ($_POST['contract_no'] ?? ''),
                        'note' => (string) ($_POST['note'] ?? ''),
                        'actor' => $actor,
                    ]);
                    $message = $result['created'] ? '订单已创建：' . $result['order']['order_no'] : '订单已存在（幂等）：' . $result['order']['order_no'];
                    $redirect = '/buyer/orders?order_no=' . rawurlencode((string) $result['order']['order_no']);
                } elseif ($path === '/buyer/orders/action') {
                    $orderNo = strtoupper(trim((string) ($_POST['order_no'] ?? '')));
                    $result = $service->transition($orderNo, (string) ($_POST['action'] ?? ''), $actor);
                    $message = '订单 ' . $orderNo . '：' . $result['from_status'] . ' → ' . $result['to_status'];
                    $redirect = '/buyer/orders?order_no=' . rawurlencode($orderNo);
                } else {
                    throw ProcurementException::notFound('未知订单动作');
                }
            } else {
                $service = new PaymentIntentService(new PdoPaymentIntentRepository($pdo));
                if ($path === '/buyer/payments/create') {
                    $result = $service->create([
                        'buyer_id' => $buyerId,
                        'order_no' => (string) ($_POST['order_no'] ?? ''),
                        'channel' => (string) ($_POST['channel'] ?? 'sandbox'),
                        'amount' => (string) ($_POST['amount'] ?? '0'),
                        'currency' => (string) ($_POST['currency'] ?? 'CNY'),
                        'note' => (string) ($_POST['note'] ?? ''),
                        'actor' => $actor,
                    ]);
                    $message = $result['created'] ? '支付单已创建：' . $result['payment']['payment_no'] : '支付单已存在（幂等）：' . $result['payment']['payment_no'];
                    $redirect = '/buyer/payments?payment_no=' . rawurlencode((string) $result['payment']['payment_no']);
                } elseif ($path === '/buyer/payments/action') {
                    $paymentNo = strtoupper(trim((string) ($_POST['payment_no'] ?? '')));
                    $result = $service->transition($paymentNo, (string) ($_POST['action'] ?? ''), [
                        'actor' => $actor,
                        'refund_amount' => (string) ($_POST['refund_amount'] ?? ''),
                    ]);
                    $message = '支付单 ' . $paymentNo . '：' . $result['from_status'] . ' → ' . $result['to_status'] . '（通知 dry-run）';
                    $redirect = '/buyer/payments?payment_no=' . rawurlencode($paymentNo);
                } else {
                    throw ProcurementException::notFound('未知支付动作');
                }
            }
        } catch (ProcurementException $e) {
            $error = UserError::message($e, '操作失败');
        } catch (Throwable) {
            $error = '动作执行失败，请稍后重试';
        }
        if ($accept) {
            if ($error !== null) {
                Cui::json(['ok' => false, 'error' => ['code' => 'trade_action_failed', 'message' => $error]], 422);
            } else {
                Cui::json(['ok' => true, 'data' => ['message' => $message, 'redirect' => Cui::url($redirect)]]);
            }
            return;
        }
        if ($error !== null) {
            Cui::flash($flashPrefix . '_error', $error);
        } else {
            Cui::flash($flashPrefix . '_notice', $message);
        }
        header('Location: ' . Cui::url($redirect));
    }

    /** @return array<string,mixed> */
    private static function orderEmptyData(): array
    {
        $summary = BuyerOrderPageData::defaultSummary();
        return [
            'items' => [],
            'count' => 0,
            'next_cursor' => null,
            'has_more' => false,
            'limit' => BuyerOrderPageData::PAGE_SIZE,
            'cursor_applied' => false,
            'summary' => $summary,
            'kpis' => TradeOrderLifecycleService::kpis($summary),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    private static function paymentEmptyData(): array
    {
        $summary = PaymentPageData::defaultSummary();
        return [
            'items' => [],
            'count' => 0,
            'next_cursor' => null,
            'has_more' => false,
            'limit' => PaymentPageData::PAGE_SIZE,
            'cursor_applied' => false,
            'summary' => $summary,
            'kpis' => PaymentIntentService::kpis($summary),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /**
     * 售后页面模型（M05 售后）：列表 + 详情 + 事件；异常一律四态之一。
     *
     * @return array<string,mixed>
     */
    private static function afterSalesModel(): array
    {
        $query = self::cleanQuery();
        if (($query['status'] ?? '') === 'all') {
            unset($query['status']);
        }
        $caseNo = strtoupper(trim((string) ($query['case_no'] ?? '')));
        if (!Database::configured()) {
            $dashboard = AfterSalesPageData::demoDashboard();
            $detail = null;
            if ($caseNo !== '') {
                foreach ((array) ($dashboard['items'] ?? []) as $item) {
                    if (is_array($item) && (string) ($item['case_no'] ?? '') === $caseNo) {
                        $detail = ['case' => $item, 'events' => [], 'event_count' => 0, 'available_actions' => AfterSalesCaseService::availableActions($item), 'source' => 'demo'];
                        break;
                    }
                }
            }
            return AfterSalesPageData::build($dashboard, $query, ['source' => 'demo', 'detail' => $detail]);
        }
        try {
            $service = new AfterSalesCaseService(new PdoAfterSalesCaseRepository(Database::pdo()));
            $limit = max(1, min(100, (int) ($query['limit'] ?? AfterSalesPageData::PAGE_SIZE)));
            $cursor = trim((string) ($query['cursor'] ?? ''));
            $dashboard = $service->list($query, $cursor === '' ? null : $cursor, $limit);
            $detail = null;
            if ($caseNo !== '') {
                $result = $service->safeDetail($caseNo);
                if ($result['ok']) {
                    $detail = (array) $result['data'];
                }
            }
            return AfterSalesPageData::build($dashboard, $query, [
                'source' => (string) ($dashboard['source'] ?? 'repository'),
                'detail' => $detail,
            ]);
        } catch (ProcurementException $e) {
            return AfterSalesPageData::build(AfterSalesPageData::emptyDashboard(), $query, [
                'state' => AfterSalesPageData::STATE_ERROR,
                'error' => UserError::message($e, '操作失败'),
                'source' => 'error',
            ]);
        } catch (Throwable) {
            return AfterSalesPageData::build(AfterSalesPageData::emptyDashboard(), $query, [
                'state' => AfterSalesPageData::STATE_ERROR,
                'error' => '售后服务暂时不可用，请稍后重试',
                'source' => 'error',
            ]);
        }
    }

    /**
     * 结算分账页面模型（M05 结算分账）：列表 + 详情 + 事件 + 对账；异常一律四态之一。
     *
     * @return array<string,mixed>
     */
    private static function settlementModel(): array
    {
        $query = self::cleanQuery();
        if (($query['status'] ?? '') === 'all') {
            unset($query['status']);
        }
        $planNo = strtoupper(trim((string) ($query['plan_no'] ?? '')));
        if (!Database::configured()) {
            $dashboard = SettlementPageData::demoDashboard();
            $detail = null;
            if ($planNo !== '') {
                foreach ((array) ($dashboard['items'] ?? []) as $item) {
                    if (is_array($item) && (string) ($item['plan_no'] ?? '') === $planNo) {
                        $detail = ['plan' => $item, 'events' => [], 'event_count' => 0, 'available_actions' => SettlementPlanService::availableActions($item), 'source' => 'demo'];
                        break;
                    }
                }
            }
            $demoService = new SettlementPlanService();
            return SettlementPageData::build($dashboard, $query, [
                'source' => 'demo',
                'detail' => $detail,
                'reconciliation' => $demoService->reconciliation(),
            ]);
        }
        try {
            $service = new SettlementPlanService(new PdoSettlementPlanRepository(Database::pdo()));
            $limit = max(1, min(100, (int) ($query['limit'] ?? SettlementPageData::PAGE_SIZE)));
            $cursor = trim((string) ($query['cursor'] ?? ''));
            $dashboard = $service->list($query, $cursor === '' ? null : $cursor, $limit);
            $detail = null;
            if ($planNo !== '') {
                $result = $service->safeDetail($planNo);
                if ($result['ok']) {
                    $detail = (array) $result['data'];
                }
            }
            $reconciliation = null;
            $reconcileResult = $service->safeReconciliation();
            if ($reconcileResult['ok']) {
                $reconciliation = (array) $reconcileResult['data'];
            }
            return SettlementPageData::build($dashboard, $query, [
                'source' => (string) ($dashboard['source'] ?? 'repository'),
                'detail' => $detail,
                'reconciliation' => $reconciliation,
            ]);
        } catch (ProcurementException $e) {
            return SettlementPageData::build(SettlementPageData::emptyDashboard(), $query, [
                'state' => SettlementPageData::STATE_ERROR,
                'error' => UserError::message($e, '操作失败'),
                'source' => 'error',
            ]);
        } catch (Throwable) {
            return SettlementPageData::build(SettlementPageData::emptyDashboard(), $query, [
                'state' => SettlementPageData::STATE_ERROR,
                'error' => '结算服务暂时不可用，请稍后重试',
                'source' => 'error',
            ]);
        }
    }

    /**
     * 售后 / 结算页面 JSON 端点：GET /buyer/after-sales/(rows|summary).json、
     * GET /finance/settlements/(rows|summary).json。
     * 表未就绪或仓储异常时返回 200 空数据（页面降级而不是 503）。
     */
    private static function serviceDeskJson(string $path): void
    {
        $isAfterSales = str_starts_with($path, '/buyer/after-sales');
        $isFinanceDesk = !$isAfterSales && str_starts_with($path, '/finance/settlements');
        if (!Auth::can($isFinanceDesk ? 'settlement.approve' : ($isAfterSales ? 'quote.create' : 'settlement.view'))) {
            Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
            return;
        }
        $isSummary = str_ends_with($path, 'summary.json');
        if (!Database::configured()) {
            if ($isAfterSales) {
                $service = new AfterSalesCaseService();
                $data = $isSummary ? $service->summary() : AfterSalesPageData::demoDashboard();
            } else {
                $service = new SettlementPlanService();
                $data = $isSummary ? $service->summary() : SettlementPageData::demoDashboard();
            }
            Cui::json(['ok' => true, 'data' => $data + ['source' => 'demo']]);
            return;
        }
        try {
            $pdo = Database::pdo();
            if ($isAfterSales) {
                $service = new AfterSalesCaseService(new PdoAfterSalesCaseRepository($pdo));
                $result = $isSummary ? $service->safeSummary() : $service->safeList($_GET, self::queryString($_GET, 'cursor'), self::queryInt($_GET, 'limit', 20));
                $empty = self::afterSalesEmptyData();
            } else {
                $service = new SettlementPlanService(new PdoSettlementPlanRepository($pdo));
                $result = $isSummary ? $service->safeSummary() : $service->safeList($_GET, self::queryString($_GET, 'cursor'), self::queryInt($_GET, 'limit', 20));
                $empty = self::settlementEmptyData();
            }
            if (!$result['ok']) {
                Cui::json(['ok' => true, 'data' => $empty + ['notice' => '数据表尚未就绪，返回空数据']]);
                return;
            }
            Cui::json(['ok' => true, 'data' => $result['data']]);
        } catch (Throwable) {
            $empty = $isAfterSales ? self::afterSalesEmptyData() : self::settlementEmptyData();
            Cui::json(['ok' => true, 'data' => $empty + ['notice' => '数据表尚未就绪，返回空数据']]);
        }
    }

    /**
     * 售后 / 结算表单动作（POST + CSRF）：全部 POST/Redirect/GET，失败写错误提示（不泄漏 SQL）。
     */
    /** 导出合规守卫：失败返回 422 JSON，不生成文件。 */
    private static function exportGuardOrFail(array $columns, int $rows, string $purpose): bool
    {
        $guard = ExportGuard::plan([
            'rows' => max(1, $rows),
            'columns' => $columns,
            'purpose' => $purpose,
            'role' => Auth::role(),
            'tenant_scope' => Auth::role() === 'admin',
        ]);
        if ($guard['allowed'] === true) {
            return true;
        }
        http_response_code(422);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => false, 'error' => 'export_guard_blocked', 'reasons' => $guard['reasons']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return false;
    }

    private static function serviceDeskAction(string $path): void
    {
        $accept = str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
        $isAfterSales = str_starts_with($path, '/buyer/after-sales');
        $back = $isAfterSales ? '/buyer/after-sales' : '/finance/settlements';
        $flashPrefix = $isAfterSales ? 'after_sales' : 'settlement';
        $permission = $isAfterSales ? 'quote.create' : 'settlement.approve';
        if (!Auth::can($permission)) {
            if ($accept) {
                Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
            } else {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode($path)));
            }
            return;
        }
        $token = $_POST['_csrf'] ?? '';
        if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
            if ($accept) {
                Cui::json(['ok' => false, 'error' => ['code' => 'csrf_failed', 'message' => 'CSRF 校验失败']], 403);
            } else {
                Cui::flash($flashPrefix . '_error', '表单已过期，请刷新后重试');
                header('Location: ' . Cui::url($back));
            }
            return;
        }
        $actor = (string) (Auth::user()['name'] ?? 'system');
        $buyerId = (int) (Auth::id() ?? 0);
        $message = '';
        $error = null;
        $redirect = $back;
        try {
            if (!Database::configured()) {
                throw ProcurementException::unavailable('数据库未配置，动作不可用');
            }
            $pdo = Database::pdo();
            if ($isAfterSales) {
                $service = new AfterSalesCaseService(new PdoAfterSalesCaseRepository($pdo));
                if ($path === '/buyer/after-sales/create') {
                    $result = $service->create([
                        'buyer_id' => $buyerId,
                        'order_no' => (string) ($_POST['order_no'] ?? ''),
                        'type' => (string) ($_POST['type'] ?? 'refund'),
                        'reason_code' => (string) ($_POST['reason_code'] ?? 'other'),
                        'reason' => (string) ($_POST['reason'] ?? ''),
                        'priority' => (string) ($_POST['priority'] ?? 'normal'),
                        'qty' => (string) ($_POST['qty'] ?? '1'),
                        'amount' => (string) ($_POST['amount'] ?? '0'),
                        'actor' => $actor,
                    ]);
                    $message = $result['created'] ? '售后工单已创建：' . $result['case']['case_no'] : '售后工单已存在（幂等）：' . $result['case']['case_no'];
                    $redirect = '/buyer/after-sales?case_no=' . rawurlencode((string) $result['case']['case_no']);
                } elseif ($path === '/buyer/after-sales/action') {
                    $caseNo = strtoupper(trim((string) ($_POST['case_no'] ?? '')));
                    $result = $service->transition($caseNo, (string) ($_POST['action'] ?? ''), $actor, [
                        'refund_amount' => (string) ($_POST['refund_amount'] ?? ''),
                    ]);
                    $message = '售后工单 ' . $caseNo . '：' . $result['from_status'] . ' → ' . $result['to_status'] . '（通知 dry-run）';
                    $redirect = '/buyer/after-sales?case_no=' . rawurlencode($caseNo);
                } else {
                    throw ProcurementException::notFound('未知售后动作');
                }
            } else {
                $service = new SettlementPlanService(new PdoSettlementPlanRepository($pdo));
                if ($path === '/finance/settlements/create') {
                    $result = $service->create([
                        'order_no' => (string) ($_POST['order_no'] ?? ''),
                        'seller_name' => (string) ($_POST['seller_name'] ?? ''),
                        'gross_amount' => (string) ($_POST['gross_amount'] ?? '0'),
                        'commission_amount' => (string) ($_POST['commission_amount'] ?? ''),
                        'cycle' => (string) ($_POST['cycle'] ?? 'T+1'),
                        'dedupe_key' => (string) ($_POST['dedupe_key'] ?? ''),
                        'actor' => $actor,
                    ]);
                    $message = $result['created'] ? '结算计划已创建：' . $result['plan']['plan_no'] : '结算计划已存在（幂等）：' . $result['plan']['plan_no'];
                    $redirect = '/finance/settlements?plan_no=' . rawurlencode((string) $result['plan']['plan_no']);
                } elseif ($path === '/finance/settlements/action') {
                    $planNo = strtoupper(trim((string) ($_POST['plan_no'] ?? '')));
                    $result = $service->transition($planNo, (string) ($_POST['action'] ?? ''), $actor);
                    $message = '结算计划 ' . $planNo . '：' . $result['from_status'] . ' → ' . $result['to_status'] . '（放款通知 dry-run）';
                    $redirect = '/finance/settlements?plan_no=' . rawurlencode($planNo);
                } else {
                    throw ProcurementException::notFound('未知结算动作');
                }
            }
        } catch (ProcurementException $e) {
            $error = UserError::message($e, '操作失败');
        } catch (Throwable) {
            $error = '动作执行失败，请稍后重试';
        }
        if ($accept) {
            if ($error !== null) {
                Cui::json(['ok' => false, 'error' => ['code' => 'service_desk_action_failed', 'message' => $error]], 422);
            } else {
                Cui::json(['ok' => true, 'data' => ['message' => $message, 'redirect' => Cui::url($redirect)]]);
            }
            return;
        }
        if ($error !== null) {
            Cui::flash($flashPrefix . '_error', $error);
        } else {
            Cui::flash($flashPrefix . '_notice', $message);
        }
        header('Location: ' . Cui::url($redirect));
    }

    /** @return array<string,mixed> */
    private static function afterSalesEmptyData(): array
    {
        $summary = AfterSalesPageData::defaultSummary();
        return [
            'items' => [],
            'count' => 0,
            'next_cursor' => null,
            'has_more' => false,
            'limit' => AfterSalesPageData::PAGE_SIZE,
            'cursor_applied' => false,
            'summary' => $summary,
            'kpis' => AfterSalesCaseService::kpis($summary),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    private static function settlementEmptyData(): array
    {
        $summary = SettlementPageData::defaultSummary();
        return [
            'items' => [],
            'count' => 0,
            'next_cursor' => null,
            'has_more' => false,
            'limit' => SettlementPageData::PAGE_SIZE,
            'cursor_applied' => false,
            'summary' => $summary,
            'kpis' => SettlementPlanService::kpis($summary),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /**
     * 信用与账期页面模型（M05 信用与账期）：列表 + 详情 + 账龄；异常一律四态之一。
     *
     * @return array<string,mixed>
     */
    private static function creditModel(): array
    {
        $query = self::cleanQuery();
        if (($query['status'] ?? '') === 'all') {
            unset($query['status']);
        }
        $accountNo = strtoupper(trim((string) ($query['account_no'] ?? '')));
        if (!Database::configured()) {
            $dashboard = CreditAccountPageData::demoDashboard();
            $detail = null;
            if ($accountNo !== '') {
                foreach ((array) ($dashboard['items'] ?? []) as $item) {
                    if (is_array($item) && (string) ($item['account_no'] ?? '') === $accountNo) {
                        $detail = ['account' => $item, 'events' => [], 'event_count' => 0, 'available_actions' => CreditAccountService::availableActions($item), 'source' => 'demo'];
                        break;
                    }
                }
            }
            $demoService = new CreditAccountService();
            return CreditAccountPageData::build($dashboard, $query, [
                'source' => 'demo',
                'detail' => $detail,
                'aging' => $demoService->aging(),
            ]);
        }
        try {
            $service = new CreditAccountService(new PdoCreditAccountRepository(Database::pdo()));
            $limit = max(1, min(100, (int) ($query['limit'] ?? CreditAccountPageData::PAGE_SIZE)));
            $cursor = trim((string) ($query['cursor'] ?? ''));
            $dashboard = $service->list($query, $cursor === '' ? null : $cursor, $limit);
            $detail = null;
            if ($accountNo !== '') {
                $result = $service->safeDetail($accountNo);
                if ($result['ok']) {
                    $detail = (array) $result['data'];
                }
            }
            $aging = null;
            $agingResult = $service->safeAging();
            if ($agingResult['ok']) {
                $aging = (array) $agingResult['data'];
            }
            return CreditAccountPageData::build($dashboard, $query, [
                'source' => (string) ($dashboard['source'] ?? 'repository'),
                'detail' => $detail,
                'aging' => $aging,
            ]);
        } catch (ProcurementException $e) {
            return CreditAccountPageData::build(CreditAccountPageData::emptyDashboard(), $query, [
                'state' => CreditAccountPageData::STATE_ERROR,
                'error' => UserError::message($e, '操作失败'),
                'source' => 'error',
            ]);
        } catch (Throwable) {
            return CreditAccountPageData::build(CreditAccountPageData::emptyDashboard(), $query, [
                'state' => CreditAccountPageData::STATE_ERROR,
                'error' => '信用服务暂时不可用，请稍后重试',
                'source' => 'error',
            ]);
        }
    }

    /**
     * 交易风控页面模型（M05/M06 交易风控）：列表 + 详情 + 规则；异常一律四态之一。
     *
     * @return array<string,mixed>
     */
    private static function riskModel(): array
    {
        $query = self::cleanQuery();
        if (($query['status'] ?? '') === 'all') {
            unset($query['status']);
        }
        $eventNo = strtoupper(trim((string) ($query['event_no'] ?? '')));
        if (!Database::configured()) {
            $dashboard = TradeRiskPageData::demoDashboard();
            $detail = null;
            if ($eventNo !== '') {
                foreach ((array) ($dashboard['items'] ?? []) as $item) {
                    if (is_array($item) && (string) ($item['event_no'] ?? '') === $eventNo) {
                        $detail = ['event' => $item, 'rule_hits' => array_values(array_filter(explode(',', (string) ($item['rule_hits'] ?? '')))), 'available_actions' => TradeRiskService::availableActions($item), 'source' => 'demo'];
                        break;
                    }
                }
            }
            $demoService = new TradeRiskService();
            return TradeRiskPageData::build($dashboard, $query, [
                'source' => 'demo',
                'detail' => $detail,
                'rules' => $demoService->ruleList(),
            ]);
        }
        try {
            $service = new TradeRiskService(new PdoTradeRiskRepository(Database::pdo()));
            $limit = max(1, min(100, (int) ($query['limit'] ?? TradeRiskPageData::PAGE_SIZE)));
            $cursor = trim((string) ($query['cursor'] ?? ''));
            $dashboard = $service->list($query, $cursor === '' ? null : $cursor, $limit);
            $detail = null;
            if ($eventNo !== '') {
                $result = $service->safeDetail($eventNo);
                if ($result['ok']) {
                    $detail = (array) $result['data'];
                }
            }
            $rules = null;
            $rulesResult = $service->safeRules();
            if ($rulesResult['ok']) {
                $rules = (array) $rulesResult['data'];
            }
            return TradeRiskPageData::build($dashboard, $query, [
                'source' => (string) ($dashboard['source'] ?? 'repository'),
                'detail' => $detail,
                'rules' => $rules,
            ]);
        } catch (ProcurementException $e) {
            return TradeRiskPageData::build(TradeRiskPageData::emptyDashboard(), $query, [
                'state' => TradeRiskPageData::STATE_ERROR,
                'error' => UserError::message($e, '操作失败'),
                'source' => 'error',
            ]);
        } catch (Throwable) {
            return TradeRiskPageData::build(TradeRiskPageData::emptyDashboard(), $query, [
                'state' => TradeRiskPageData::STATE_ERROR,
                'error' => '风控服务暂时不可用，请稍后重试',
                'source' => 'error',
            ]);
        }
    }

    /**
     * 信用 / 风控页面 JSON 端点：GET /finance/credit/(rows|summary).json、
     * GET /admin/risk-control/(rows|summary|rules).json。
     * 表未就绪或仓储异常时返回 200 空数据（页面降级而不是 503）。
     */
    private static function financeRiskJson(string $path): void
    {
        $isCredit = str_starts_with($path, '/finance/credit');
        if (!Auth::can($isCredit ? 'settlement.approve' : 'admin.view')) {
            Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
            return;
        }
        if (!Database::configured()) {
            if ($isCredit) {
                $service = new CreditAccountService();
                $data = str_ends_with($path, 'summary.json') ? $service->summary() : CreditAccountPageData::demoDashboard();
            } else {
                $service = new TradeRiskService();
                $data = str_ends_with($path, 'summary.json') ? $service->summary() : (str_ends_with($path, 'rules.json') ? $service->ruleList() : TradeRiskPageData::demoDashboard());
            }
            Cui::json(['ok' => true, 'data' => $data + ['source' => 'demo']]);
            return;
        }
        try {
            $pdo = Database::pdo();
            if ($isCredit) {
                $service = new CreditAccountService(new PdoCreditAccountRepository($pdo));
                if (str_ends_with($path, 'summary.json')) {
                    $result = $service->safeSummary();
                } elseif (str_ends_with($path, 'aging.json')) {
                    $result = $service->safeAging();
                } else {
                    $result = $service->safeList($_GET, self::queryString($_GET, 'cursor'), self::queryInt($_GET, 'limit', 20));
                }
                $empty = self::creditEmptyData();
            } else {
                $service = new TradeRiskService(new PdoTradeRiskRepository($pdo));
                if (str_ends_with($path, 'summary.json')) {
                    $result = $service->safeSummary();
                } elseif (str_ends_with($path, 'rules.json')) {
                    $result = $service->safeRules();
                } else {
                    $result = $service->safeList($_GET, self::queryString($_GET, 'cursor'), self::queryInt($_GET, 'limit', 20));
                }
                $empty = self::riskEmptyData();
            }
            if (!$result['ok']) {
                Cui::json(['ok' => true, 'data' => $empty + ['notice' => '数据表尚未就绪，返回空数据']]);
                return;
            }
            Cui::json(['ok' => true, 'data' => $result['data']]);
        } catch (Throwable) {
            $empty = $isCredit ? self::creditEmptyData() : self::riskEmptyData();
            Cui::json(['ok' => true, 'data' => $empty + ['notice' => '数据表尚未就绪，返回空数据']]);
        }
    }

    /**
     * 信用 / 风控表单动作（POST + CSRF）：全部 POST/Redirect/GET，失败写错误提示（不泄漏 SQL）。
     */
    private static function financeRiskAction(string $path): void
    {
        $accept = str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
        $isCredit = str_starts_with($path, '/finance/credit');
        $back = $isCredit ? '/finance/credit' : '/admin/risk-control';
        $flashPrefix = $isCredit ? 'credit' : 'risk';
        $permission = $isCredit ? 'settlement.view' : 'admin.view';
        if (!Auth::can($permission)) {
            if ($accept) {
                Cui::json(['ok' => false, 'error' => ['code' => 'forbidden', 'message' => '没有权限']], 403);
            } else {
                header('Location: ' . Cui::url('/login?next=' . rawurlencode($path)));
            }
            return;
        }
        $token = $_POST['_csrf'] ?? '';
        if (!is_string($token) || !hash_equals(Cui::csrf(), $token)) {
            if ($accept) {
                Cui::json(['ok' => false, 'error' => ['code' => 'csrf_failed', 'message' => 'CSRF 校验失败']], 403);
            } else {
                Cui::flash($flashPrefix . '_error', '表单已过期，请刷新后重试');
                header('Location: ' . Cui::url($back));
            }
            return;
        }
        $actor = (string) (Auth::user()['name'] ?? 'system');
        $message = '';
        $error = null;
        $redirect = $back;
        try {
            if (!Database::configured()) {
                throw ProcurementException::unavailable('数据库未配置，动作不可用');
            }
            $pdo = Database::pdo();
            if ($isCredit) {
                $service = new CreditAccountService(new PdoCreditAccountRepository($pdo));
                if ($path === '/finance/credit/create') {
                    $result = $service->open([
                        'buyer_name' => (string) ($_POST['buyer_name'] ?? ''),
                        'org_name' => (string) ($_POST['org_name'] ?? ''),
                        'credit_limit' => (string) ($_POST['credit_limit'] ?? '0'),
                        'used_amount' => (string) ($_POST['used_amount'] ?? '0'),
                        'due_days' => (string) ($_POST['due_days'] ?? '30'),
                        'risk_level' => (string) ($_POST['risk_level'] ?? 'low'),
                        'score' => (string) ($_POST['score'] ?? '700'),
                        'actor' => $actor,
                    ]);
                    $message = $result['created'] ? '信用账户已开通：' . $result['account']['account_no'] : '信用账户已存在（幂等）：' . $result['account']['account_no'];
                    $redirect = '/finance/credit?account_no=' . rawurlencode((string) $result['account']['account_no']);
                } elseif ($path === '/finance/credit/action') {
                    $accountNo = strtoupper(trim((string) ($_POST['account_no'] ?? '')));
                    $result = $service->transition($accountNo, (string) ($_POST['action'] ?? ''), $actor, [
                        'amount' => (string) ($_POST['amount'] ?? ''),
                    ]);
                    $message = '信用账户 ' . $accountNo . '：' . $result['from_status'] . ' → ' . $result['to_status'];
                    $redirect = '/finance/credit?account_no=' . rawurlencode($accountNo);
                } elseif ($path === '/finance/credit/adjust-limit') {
                    $accountNo = strtoupper(trim((string) ($_POST['account_no'] ?? '')));
                    $result = $service->adjustLimit($accountNo, ['credit_limit' => (string) ($_POST['credit_limit'] ?? '')], $actor);
                    $message = '信用账户 ' . $accountNo . ' 授信额度调整为 ' . $result['account']['limit_display'];
                    $redirect = '/finance/credit?account_no=' . rawurlencode($accountNo);
                } else {
                    throw ProcurementException::notFound('未知信用动作');
                }
            } else {
                $service = new TradeRiskService(new PdoTradeRiskRepository($pdo));
                if ($path === '/admin/risk-control/evaluate') {
                    $result = $service->evaluate([
                        'amount' => (string) ($_POST['amount'] ?? '0'),
                        'order_no' => (string) ($_POST['order_no'] ?? ''),
                        'buyer_name' => (string) ($_POST['buyer_name'] ?? ''),
                        'channel' => (string) ($_POST['channel'] ?? 'web'),
                        'dedupe_key' => (string) ($_POST['dedupe_key'] ?? ''),
                        'actor' => $actor,
                    ]);
                    $message = '风控评估完成：' . $result['event']['event_no'] . ' · ' . $result['decision_label'] . ' · 风险分 ' . $result['score'];
                    $redirect = '/admin/risk-control?event_no=' . rawurlencode((string) $result['event']['event_no']);
                } elseif ($path === '/admin/risk-control/action') {
                    $eventNo = strtoupper(trim((string) ($_POST['event_no'] ?? '')));
                    $result = $service->transition($eventNo, (string) ($_POST['action'] ?? ''), $actor);
                    $message = '风控事件 ' . $eventNo . '：' . $result['from_status'] . ' → ' . $result['to_status'] . '（黑名单通知 dry-run）';
                    $redirect = '/admin/risk-control?event_no=' . rawurlencode($eventNo);
                } elseif ($path === '/admin/risk-control/rule') {
                    $ruleKey = strtolower(trim((string) ($_POST['rule_key'] ?? '')));
                    $enabled = (string) ($_POST['enabled'] ?? '1') === '1';
                    $result = $service->toggleRule($ruleKey, $enabled, $actor);
                    $message = '规则 ' . $ruleKey . ' 已' . ($enabled ? '启用' : '停用');
                    $redirect = '/admin/risk-control#risk-rules-heading';
                } else {
                    throw ProcurementException::notFound('未知风控动作');
                }
            }
        } catch (ProcurementException $e) {
            $error = UserError::message($e, '操作失败');
        } catch (Throwable) {
            $error = '动作执行失败，请稍后重试';
        }
        if ($accept) {
            if ($error !== null) {
                Cui::json(['ok' => false, 'error' => ['code' => 'finance_risk_action_failed', 'message' => $error]], 422);
            } else {
                Cui::json(['ok' => true, 'data' => ['message' => $message, 'redirect' => Cui::url($redirect)]]);
            }
            return;
        }
        if ($error !== null) {
            Cui::flash($flashPrefix . '_error', $error);
        } else {
            Cui::flash($flashPrefix . '_notice', $message);
        }
        header('Location: ' . Cui::url($redirect));
    }

    /** @return array<string,mixed> */
    private static function creditEmptyData(): array
    {
        $summary = CreditAccountPageData::defaultSummary();
        return [
            'items' => [],
            'count' => 0,
            'next_cursor' => null,
            'has_more' => false,
            'limit' => CreditAccountPageData::PAGE_SIZE,
            'cursor_applied' => false,
            'summary' => $summary,
            'kpis' => CreditAccountService::kpis($summary),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    private static function riskEmptyData(): array
    {
        $summary = TradeRiskPageData::defaultSummary();
        return [
            'items' => [],
            'count' => 0,
            'next_cursor' => null,
            'has_more' => false,
            'limit' => TradeRiskPageData::PAGE_SIZE,
            'cursor_applied' => false,
            'summary' => $summary,
            'kpis' => TradeRiskService::kpis($summary),
            'source' => 'empty',
            'generated_at' => date('c'),
        ];
    }

    /** @param array<string,mixed> $query */
    private static function queryString(array $query, string $key): ?string
    {
        $value = trim((string) ($query[$key] ?? ''));
        return $value === '' ? null : $value;
    }

    /** @param array<string,mixed> $query */
    private static function queryInt(array $query, string $key, int $default): int
    {
        $value = (int) ($query[$key] ?? $default);
        return max(1, min(100, $value));
    }

    /**
     * 演示需求事件（无数据库时让详情页结构完整）。
     *
     * @return array<int,array<string,mixed>>
     */
    private static function demoRequirementEvents(string $reqNo, string $status): array
    {
        $now = time();
        $events = [
            ['id' => 2, 'event_type' => 'submitted', 'message' => '提交审批：草稿 → 待审批', 'actor' => '李采购', 'occurred_at' => date('Y-m-d H:i:s', $now - 3600)],
            ['id' => 1, 'event_type' => 'created', 'message' => '需求已创建', 'actor' => '李采购', 'occurred_at' => date('Y-m-d H:i:s', $now - 7200)],
        ];
        if (in_array($status, ['draft'], true)) {
            return [['id' => 1, 'event_type' => 'created', 'message' => '需求已创建', 'actor' => '李采购', 'occurred_at' => date('Y-m-d H:i:s', $now - 7200)]];
        }
        return $events;
    }

    /** @return array{files:int, generated_at:string|null} */
    private function manifestSummary(): array
    {
        $file = PLATFORM_PATH . '/manifest.json';
        if (!is_file($file)) {
            return ['files' => 0, 'generated_at' => null];
        }
        $json = json_decode((string) file_get_contents($file), true);
        return [
            'files' => is_array($json['files'] ?? null) ? count($json['files']) : 0,
            'generated_at' => $json['generated_at'] ?? null,
        ];
    }
}
