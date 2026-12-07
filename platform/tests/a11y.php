<?php
declare(strict_types=1);

/**
 * 基础无障碍检查（服务端渲染 HTML，不依赖 axe）。
 * 用法：php platform/tests/a11y.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function check(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) { $pass++; echo "  PASS  {$name}" . PHP_EOL; }
    else { $fail++; echo "  FAIL  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL; }
}
function render(string $path, bool $authenticated = false): string
{
    Auth::logout();
    if ($authenticated) { $_SESSION['auth_user'] = ['id' => 1, 'account' => 'admin', 'name' => '管理员', 'role' => 'admin']; }
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_GET = [];
    ob_start();
    CuiRouter::dispatch();
    return (string) ob_get_clean();
}

echo '格物致知 a11y tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$home = render('/');
check('html lang', str_contains($home, '<html lang="zh-CN"'));
check('viewport', str_contains($home, 'name="viewport"'));
check('skip link', str_contains($home, 'skip-link'));
check('单一 h1', substr_count($home, '<h1') === 1);
check('按钮有 type', preg_match_all('/<button(?![^>]*type=)/', $home) === 0);
check('无正 tabindex', preg_match('/tabindex="[1-9]/', $home) === 0);
check('图片有 alt', preg_match('/<img(?![^>]*alt=)/', $home) === 0);
$login = render('/login');
check('登录 label', str_contains($login, '<label'));
check('登录 input 有 name', str_contains($login, 'name="account"') && str_contains($login, 'name="password"'));
check('登录无正 tabindex', preg_match('/tabindex="[1-9]/', $login) === 0);
$service = render('/service');
check('服务页单一 h1', substr_count($service, '<h1') === 1);
check('服务页 FAQ', str_contains($service, 'service-faq'));
$account = render('/account', true);
check('买家中心单一 h1', substr_count($account, '<h1') === 1);
check('买家中心快捷入口', str_contains($account, 'account-grid'));
$dev = render('/developers');
check('技术资源单一 h1', substr_count($dev, '<h1') === 1);
check('技术资源 API 卡片', str_contains($dev, 'dev-grid') && str_contains($dev, '/api/v1/categories'));
$ent = render('/enterprise');
check('企业采购单一 h1', substr_count($ent, '<h1') === 1);
check('企业采购流程', str_contains($ent, 'service-steps'));
$mer = render('/merchant');
check('商家入驻单一 h1', substr_count($mer, '<h1') === 1);
check('商家入驻流程', str_contains($mer, 'service-steps'));
$trace = render('/trace');
check('回溯页单一 h1', substr_count($trace, '<h1') === 1);
check('质量发布面板', str_contains($trace, '质量与发布面板'));
$projects = render('/projects');
check('项目中心单一 h1', substr_count($projects, '<h1') === 1);
check('项目阶段/时间线', str_contains($projects, 'service-steps') && str_contains($projects, '项目时间线'));
$supply = render('/supply-chain', true);
check('供应链单一 h1', substr_count($supply, '<h1') === 1);
check('供应链供需表', str_contains($supply, '供需对照') && str_contains($supply, '库存批次'));
$projectDetail = render('/projects/1');
$projectCount = 0;
if (Database::configured()) {
    try { $projectCount = (int) Database::pdo()->query('SELECT COUNT(*) FROM sc_project')->fetchColumn(); } catch (Throwable) { $projectCount = 0; }
}
if ($projectCount > 0) {
    check('项目详情单一 h1', substr_count($projectDetail, '<h1') === 1);
    check('项目详情需求/时间线', str_contains($projectDetail, '新增需求') && str_contains($projectDetail, '项目时间线'));
} else {
    check('项目详情空态可渲染', $projectDetail !== '');
    check('项目详情空态提示', str_contains($projectDetail, '项目不存在'));
}
$customers = render('/customers', true);
check('客户页单一 h1', substr_count($customers, '<h1') === 1);
check('客户/商机表单', str_contains($customers, '新建客户') && str_contains($customers, '新建商机'));
$suppliers = render('/suppliers', true);
check('供应商页单一 h1', substr_count($suppliers, '<h1') === 1);
check('供应商/资质表单', str_contains($suppliers, '新建供应商') && str_contains($suppliers, '新增资质'));
$materials = render('/materials', true);
check('物料页单一 h1', substr_count($materials, '<h1') === 1);
check('物料表单/生命周期', str_contains($materials, '新建/更新物料') && str_contains($materials, '生命周期'));
$enterprises = render('/enterprises');
check('企业名录单一 h1', substr_count($enterprises, '<h1') === 1);
check('企业名录搜索/空态', str_contains($enterprises, '搜索与筛选') && str_contains($enterprises, '企业列表'));
$finance = render('/finance?as=buyer');
check('财务总览单一 h1', substr_count($finance, '<h1') === 1);
check('财务总览付出/收获', str_contains($finance, '运营财务总览') && str_contains($finance, '付出/收获'));
$reconciliation = render('/finance/reconciliation', true);
check('对账中心单一 h1', substr_count($reconciliation, '<h1') === 1);
check('对账中心无正 tabindex', preg_match('/tabindex="[1-9]/', $reconciliation) === 0);
$invoices = render('/finance/invoices', true);
check('发票总览单一 h1', substr_count($invoices, '<h1') === 1);
$sellerWorkbench = render('/seller', true);
check('卖家工作台单一 h1', substr_count($sellerWorkbench, '<h1') === 1);
$leads = render('/leads', true);
check('线索页单一 h1', substr_count($leads, '<h1') === 1);
check('线索表单/线索池', str_contains($leads, '新建线索') && str_contains($leads, '线索池'));
$analytics = render('/analytics', true);
check('数据快照单一 h1', substr_count($analytics, '<h1') === 1);
check('数据快照 KPI', str_contains($analytics, '运营数据快照') && str_contains($analytics, 'GMV'));
$em = render('/enterprise/materials', true);
check('企业物料页单一 h1', substr_count($em, '<h1') === 1);
check('企业物料流程', str_contains($em, '物料申请') && str_contains($em, '待签核'));
$msg = render('/messages');
check('消息中心单一 h1', substr_count($msg, '<h1') === 1);
check('消息中心登录提示', str_contains($msg, '消息中心'));
$accountPage = render('/account', true);
check('买家中心联系卖家', str_contains($accountPage, '联系卖家') && str_contains($accountPage, '消息中心'));
$enterprisePage = render('/enterprise');
check('企业采购联系供应商', str_contains($enterprisePage, '联系供应商'));
$followup = render('/enterprise/followup', true);
check('供应链跟单页 h1', substr_count($followup, '<h1') === 1);
check('供应链跟单阶段', str_contains($followup, '供应链跟单跟料') && str_contains($followup, '自动通知'));
$inventory = render('/inventory', true);
check('库存管理页 h1', substr_count($inventory, '<h1') === 1);
check('库存管理方法', str_contains($inventory, '如何做库存管理') && str_contains($inventory, '预测周期'));
$support = render('/support');
check('客户服务页 h1', substr_count($support, '<h1') === 1);
check('客户服务身份', str_contains($support, '客户服务平台') && str_contains($support, '请先登录'));
$issues = render('/issues', true);
check('问题中心 h1', substr_count($issues, '<h1') === 1);
check('问题中心提报入口', !str_contains($issues, 'issue-create-form') && str_contains($issues, '/issues/new') && str_contains($issues, '提报问题'));
$issueNew = render('/issues/new', true);
check('提报问题页表单', str_contains($issueNew, 'issue-new-form') && str_contains($issueNew, 'name="description"') && str_contains($issueNew, 'name="what_issue"'));
$profitability = render('/admin/profitability', true);
check('盈利驾驶舱 h1', substr_count($profitability, '<h1') === 1);
check('问题中心无正 tabindex', preg_match('/tabindex="[1-9]/', $issues) === 0);
foreach (['/issues/new','/issues/board','/issues/overview','/issues/report','/issues/1/track'] as $issuePath) { $page = render($issuePath, true); check('问题子页 h1 ' . $issuePath, substr_count($page, '<h1') === 1); check('问题子页无正 tabindex ' . $issuePath, preg_match('/tabindex="[1-9]/', $page) === 0); }
check('盈利驾驶舱无正 tabindex', preg_match('/tabindex="[1-9]/', $profitability) === 0);
$comments = render('/comments?entity_type=material&entity_id=p1');
check('评论页 h1', substr_count($comments, '<h1') === 1);
$_SESSION['auth_user'] = ['id' => 1, 'account' => 'admin', 'name' => '管理员', 'role' => 'admin'];
ob_start();
$entityType = 'material';
$entityId = 'p1';
$commentEntityLabel = 'Demo';
$comments = ['count' => 0];
require PLATFORM_PATH . '/views/components/comment-composer.php';
$composer = (string) ob_get_clean();
check('评论多媒体入口', str_contains($composer, 'name="attachments[]"') && str_contains($composer, 'data-emoji-open'));
$files = render('/files');
check('文件管理页 h1', substr_count($files, '<h1') === 1);
check('文件管理登录提示', str_contains($files, '文件管理') && str_contains($files, '请先登录'));
$pdpDatasheet = render('/p/p1');
check('物料详情规格书面板', str_contains($pdpDatasheet, 'id="spec-sheet"') && str_contains($pdpDatasheet, '查看规格书') && str_contains($pdpDatasheet, '暂无已上传规格书'));
check('物料详情无正 tabindex', preg_match('/tabindex="[1-9]/', $pdpDatasheet) === 0);
$datasheetPage = render('/p/p1/datasheet');
check('规格书页 h1', substr_count($datasheetPage, '<h1') === 1);
check('规格书页生成说明', str_contains($datasheetPage, '未提供') && str_contains($datasheetPage, '不推断'));
check('规格书页按钮有 type', preg_match_all('/<button(?![^>]*type=)/', $datasheetPage) === 0);
check('规格书页无正 tabindex', preg_match('/tabindex="[1-9]/', $datasheetPage) === 0);
$tasks = render('/tasks', true);
check('任务中心页 h1', substr_count($tasks, '<h1') === 1);
check('任务计划能力', str_contains($tasks, '任务计划中心') && str_contains($tasks, '优先级'));
$a11yPage = render('/accessibility');
check('无障碍页 h1', substr_count($a11yPage, '<h1') === 1);
check('无障碍声明', str_contains($a11yPage, '无障碍声明') && str_contains($a11yPage, 'WCAG'));
$catH1 = true;
$catLabel = true;
$catLd = true;
foreach (array_keys(MaterialCategory::all()) as $slug) {
    $html = render('/category/' . rawurlencode($slug));
    $catH1 = $catH1 && str_contains($html, '<h1>');
    $catLabel = $catLabel && str_contains($html, 'aria-label="最低价格"') && str_contains($html, 'aria-label="最高价格"');
    $catLd = $catLd && str_contains($html, 'application/ld+json');
}
check('21 品类 h1', $catH1);
check('21 品类筛选 label', $catLabel);
check('21 品类 JSON-LD', $catLd);
check('品类页无正 tabindex', preg_match('/tabindex="[1-9]/', render('/category/resistor')) === 0);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
