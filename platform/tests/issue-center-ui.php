<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0;
$fail = 0;
function ui_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
echo 'Issue center UI tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$header = CuiHeader::render('', 'issues');
ui_check('顶部主导航包含问题中心', str_contains($header, '问题中心') && str_contains($header, '/issues'));
$posTech = mb_strpos($header, '技术资源');
$posIssue = mb_strpos($header, '问题中心');
ui_check('问题中心位于技术资源之后', $posTech !== false && $posIssue !== false && $posIssue > $posTech);
ui_check('问题页 header 高亮', str_contains($header, 'aria-current="page"'));
ui_check('未激活时不高亮问题中心', !str_contains(CuiHeader::render('', 'home'), 'href="' . Cui::url('/issues') . '" aria-current="page"'));

$keys = [];
foreach (CuiSidebar::groups('buyer') as $group) {
    foreach ($group['items'] as $item) { $keys[] = $item['key']; }
}
foreach (['issues', 'issue-new', 'issue-board', 'issue-report'] as $key) {
    ui_check('侧栏包含 ' . $key, in_array($key, $keys, true));
}

$tabs = (string) file_get_contents(PLATFORM_PATH . '/views/components/issue-tabs.php');
ui_check('共享 tabs 组件存在且可访问', str_contains($tabs, 'issue-tabs') && str_contains($tabs, 'aria-current="page"') && str_contains($tabs, '/issues/export'));
foreach (['issues.php', 'issue-new.php', 'issue-board.php', 'issue-report.php', 'issue-detail.php', 'issue-track.php'] as $page) {
    $body = (string) file_get_contents(PLATFORM_PATH . '/views/pages/' . $page);
    ui_check($page . ' 引入共享 tabs', str_contains($body, 'components/issue-tabs.php'));
}
$detail = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-detail.php');
ui_check('详情页含 5W2H 画像卡', str_contains($detail, '5W2H 画像') && str_contains($detail, 'issue-progress'));
$list = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issues.php');
ui_check('列表页含快捷筛选与进度条', str_contains($list, 'issue-quick-filters') && str_contains($list, 'issue-mini-bar'));
ui_check('问题中心内嵌提报表单已移除', !str_contains($list, 'issue-intake') && !str_contains($list, 'id="new-issue"') && !str_contains($list, 'name="client_token"') && str_contains($list, '/issues/new'));
ui_check('KPI 卡片动态筛选', str_contains($list, 'issueKpiDynamic') && str_contains($list, 'issueKpis') && str_contains($list, 'is-loading') && str_contains($list, 'pushState'));
ui_check('问题中心批量处理与筛选视图', str_contains($list, 'bulk_ids') && str_contains($list, 'save_view') && str_contains($list, '我的筛选视图'));
ui_check('问题筛选合并为弹窗菜单', str_contains($list, 'issueFilterDialog') && str_contains($list, 'data-issue-filter-open') && str_contains($list, 'issue-filter-dialog-foot') && str_contains($list, 'data-issue-filter-close') && str_contains($list, '取消') && str_contains($list, 'issue-filter-close'));
ui_check('问题筛选弹窗含保存视图与筛选表单', str_contains($list, 'issue-saved-views') && str_contains($list, 'issue-filter-panel') && str_contains($list, 'data-issue-filter-submit'));
ui_check('问题筛选执行后关闭并恢复焦点', str_contains($list, 'showModal') && str_contains($list, 'dialog.close') && str_contains($list, 'data-issue-filter-submit') && str_contains($list, 'trigger.focus'));
$issueTabs = (string) file_get_contents(PLATFORM_PATH . '/views/components/issue-tabs.php');
ui_check('问题中心菜单含问题筛选触发器', str_contains($issueTabs, 'data-issue-filter-open') && str_contains($issueTabs, '问题筛选') && str_contains($issueTabs, 'aria-haspopup="dialog"'));
$track = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-track.php');
ui_check('追踪页闭环后只读', str_contains($track, 'is-readonly') && str_contains($track, '只读留档'));

$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
ui_check('样式包含 tabs/进度条', str_contains($css, '.issue-tabs') && str_contains($css, '.issue-mini-bar') && str_contains($css, '.issue-quick-filters'));

$newPage = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-new.php');
ui_check('提报页为分区卡片布局', str_contains($newPage, 'issue-new-layout') && str_contains($newPage, 'issue-form-card') && str_contains($newPage, 'issue-new-side'));
ui_check('提报页含实时 5W2H 完整度', str_contains($newPage, 'issueNewProgress') && str_contains($newPage, 'aria-valuenow') && str_contains($newPage, 'Cui::cspNonce()'));
ui_check('提报页无内联事件（CSP 友好）', !str_contains($newPage, 'onclick=') && !str_contains($newPage, 'onchange='));
ui_check('提报页标注分诊必填维度', str_contains($newPage, '进入分诊必填') && str_contains($newPage, 'data-dim="what"'));
$newCss = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
ui_check('提报页 5W2H 七行大输入', str_contains($newPage, 'issue-new-dims') && str_contains($newCss, '.issue-new-dims{display:flex !important;flex-direction:column;gap:12px') && str_contains($newCss, '.issue-new-dims .issue-dim{display:block !important;width:100%') && str_contains($newCss, '.issue-new-dims .issue-dim .rich-canvas{min-height:132px !important'));

$tracePage = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-trace.php');
$traceTable = (string) file_get_contents(PLATFORM_PATH . '/views/components/issue-trace-table.php');
ui_check('Trace 页面含 15 列表格（含 ISS 列）', str_contains($traceTable, 'trace-table') && substr_count($traceTable, '<th') >= 15 && str_contains($traceTable, 'trace-col-iss') && str_contains($traceTable, 'save_trace') && str_contains($tracePage, 'issue-trace-table.php'));
ui_check('Trace KPI 可点击筛选列表', str_contains($traceTable, 'traceFilterUrl') && str_contains($traceTable, 'is-active') && str_contains($traceTable, 'trace_filter') && str_contains($traceTable, 'http_build_query'));
ui_check('问题追踪表标题与操作位', str_contains($traceTable, '问题追踪表') && str_contains($traceTable, '添加追踪项') && str_contains($traceTable, '保存追踪') && str_contains($traceTable, 'trace-head-actions') && !str_contains($traceTable, '保存 Trace'));
ui_check('新增追踪项置顶且默认倒序', str_contains($traceTable, 'insertBefore') && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoIssueRepository.php'), 'ORDER BY id '));
ui_check('问题追踪表支持正序/倒序切换', str_contains($traceTable, 'traceOrderUrl') && str_contains($traceTable, '切换为') && str_contains($traceTable, 'trace_order'));
ui_check('追踪表 ISS 列逐行链接详情', str_contains($traceTable, 'trace-iss-link') && str_contains($traceTable, 'from=trace') && str_contains($traceTable, 'return=') && !str_contains($traceTable, 'trace-issue-link"'));
ui_check('追踪表单元格可读性增强', str_contains($traceTable, 'data-autogrow') && str_contains($traceTable, 'trace-key-check') && str_contains($traceTable, 'data-status') && str_contains($traceTable, 'trace-col-timeline'));
ui_check('追踪表列设置与列筛选', str_contains($traceTable, 'trace-column-toolbar') && str_contains($traceTable, 'data-col=') && str_contains($traceTable, 'localStorage') && !str_contains($traceTable, 'NO. 按当前顺序自动编号'));
ui_check('追踪表行级分类筛选', str_contains($traceTable, 'trace-row-filters') && str_contains($traceTable, 'data-trace-filter="status"') && str_contains($traceTable, 'traceFilterCount') && str_contains($traceTable, 'traceFilterEmpty'));
$globalHtml = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-trace-global.php');
$detailHtml = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-detail.php');
$overviewHtml = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-overview.php');
ui_check('全部问题一览页含筛选与问题表格', str_contains($overviewHtml, 'issue-overview-filters') && str_contains($overviewHtml, 'overview-table') && str_contains($overviewHtml, 'from=overview') && str_contains($overviewHtml, 'trace_blocked'));
ui_check('全部问题一览页含 KPI 与 Trace 进度', str_contains($overviewHtml, 'overview-kpis') && str_contains($overviewHtml, 'overview-cell-trace') && str_contains($overviewHtml, 'trace_total'));
ui_check('追踪页移除概览表并链接概览', !str_contains($globalHtml, 'trace-overview') && str_contains($globalHtml, '/issues/overview'));
ui_check('详情页支持返回追踪表', str_contains($detailHtml, '返回追踪表') && str_contains($detailHtml, 'traceReturnHref') && str_contains($detailHtml, "'from'"));
ui_check('提报自动生成追踪项', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoIssueRepository.php'), 'ensureTraceSeed') && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), '自动加入问题追踪表'));
ui_check('详情页展示自动生成与最近更新', str_contains($detailHtml, 'trace_seeded') && str_contains($detailHtml, '首条追踪项由问题提报自动生成') && str_contains($detailHtml, 'last_updated_at'));
$detailBody = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-detail.php');
$trackBody = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-track.php');
$timelineCss = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css');
ui_check('追踪页紧凑编辑器布局', str_contains($trackBody, 'issue-track-page') && str_contains($trackBody, 'closure-four') && str_contains($trackBody, 'form="issue5w2hForm"') && str_contains($trackBody, '长文本字段占满整行并提供格式工具') && str_contains($trackBody, 'field-rich-short') && str_contains($trackBody, 'closure-step-no">1</span>') && str_contains($trackBody, 'closure-step-no">4</span>') && str_contains($timelineCss, '.issue-track-page .rich-toolbar{display:none}') && str_contains($timelineCss, '.issue-track-page .rich-editor:focus-within .rich-toolbar{display:flex}') && str_contains($timelineCss, '.issue-track-page .issue-5w2h-grid:not(.issue-5w2h-closure){display:flex !important;flex-direction:column') && str_contains($timelineCss, '.field.field-wide') && str_contains($timelineCss, '.field-rich-short .rich-editor:not(.is-compact) .rich-canvas{min-height:104px}'));
ui_check('验证与闭环上下堆叠且大输入', str_contains($trackBody, 'verify-close-stack') && substr_count($trackBody, 'verify-close-card') >= 2 && str_contains($trackBody, "renderTrackRich('verify_note'") && str_contains($trackBody, "renderTrackRich('closure_note'") && str_contains($timelineCss, '.verify-close-stack{display:flex;flex-direction:column') && str_contains($timelineCss, '.verify-close-card .rich-editor:not(.is-compact) .rich-canvas{min-height:132px}'));
ui_check('How much 三个数值框等宽占满整行', str_contains($trackBody, 'data-dim="<?= CuiHtml::e((string) $dimKey) ?>"') && str_contains($timelineCss, '.issue-dim[data-dim="how_much"]{grid-template-columns:repeat(3,minmax(0,1fr))}'));
ui_check('追踪摘要横向紧凑且状态菜单入页头', str_contains($trackBody, 'issue-track-summary') && str_contains($trackBody, '$statusMenuHtml') && str_contains($trackBody, 'page-action-menu') && !str_contains($trackBody, 'issue-track-side') && str_contains($timelineCss, '.issue-track-summary .issue-track-metrics b{font-size:16px') && str_contains($timelineCss, '.page-action-menu-panel{position:absolute'));
$w5h2View = (string) file_get_contents(PLATFORM_PATH . '/views/components/issue-5w2h-view.php');
ui_check('Trace 富文本工具栏默认隐藏且输入区更大', str_contains($traceTable, '$richCompact = false;') && str_contains($traceTable, '$richRows = 4;') && str_contains($timelineCss, '.trace-table .rich-toolbar{display:none}') && str_contains($timelineCss, '.trace-table .rich-editor .rich-canvas{min-height:120px !important'));
ui_check('详情页 5W2H 画像动作菜单与折叠完整视图', str_contains($detailBody, 'issue-w5h2-head-actions') && str_contains($detailBody, '>补齐</a>') && str_contains($detailBody, '>追踪</a>') && str_contains($detailBody, '>闭环</a>') && str_contains($detailBody, 'issue-w5h2-view') && str_contains($detailBody, 'issue-5w2h-view.php') && !str_contains($detailBody, '<details class="issue-w5h2-view" open') && str_contains($w5h2View, 'Issue5W2H::DIMENSIONS') && str_contains($w5h2View, 'RichText::html') && str_contains($trackBody, 'id="closure-four"') && str_contains($timelineCss, '.issue-w5h2-head-actions{margin-left:auto'));
ui_check('详情/追踪页含 Trace 入口', str_contains($detailBody, '/trace') && str_contains($trackBody, '/trace'));
ui_check('Trace 时间线默认折叠且位于追踪表右侧', str_contains($tracePage, 'trace-workspace') && str_contains($tracePage, 'trace-workspace-aside') && str_contains($tracePage, '<details class="trace-timeline-panel"') && !str_contains($tracePage, '<details class="trace-timeline-panel" open') && str_contains($timelineCss, '.trace-workspace{display:grid') && str_contains($timelineCss, '.trace-timeline-panel[open]'));
$traceSql = (string) file_get_contents(PLATFORM_PATH . '/database/090_issue_trace.sql');
ui_check('090 仅新增 Trace 表', str_contains($traceSql, 'CREATE TABLE IF NOT EXISTS sc_issue_trace') && preg_match('/\b(DROP|DELETE|TRUNCATE)\b/i', (string) preg_replace('/^\s*--.*$/m', '', $traceSql)) !== 1);

$subnav = (string) file_get_contents(PLATFORM_PATH . '/views/components/issue-subnav.php');
ui_check('问题工作台二级导航', str_contains($subnav, '5W2H 追踪') && str_contains($subnav, '问题追踪') && str_contains($subnav, 'issue-subnav'));
ui_check('详情页含 Trace 摘要与二级导航', str_contains($detailBody, 'issue-trace-summary') && str_contains($detailBody, 'issue-subnav.php'));
ui_check('追踪/Trace 页含二级导航', str_contains($trackBody, 'issue-subnav.php') && str_contains($tracePage, 'issue-subnav.php'));
ui_check('列表页含 Trace 徽标', str_contains($list, 'issue-trace-chip'));
$reportPage = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-report.php');
ui_check('问题报告 KPI 可点击并展示对应问题', str_contains($reportPage, 'issue-report-kpis') && str_contains($reportPage, 'metric-detail') && str_contains($reportPage, 'reportMetricMeta') && str_contains($reportPage, 'w5h2Map') && substr_count($reportPage, '$renderReportKpi(') >= 12 && str_contains($timelineCss, '.issue-report-kpis .kpi{position:relative;display:block;padding:7px 10px') && str_contains($timelineCss, '.issue-report-metric-table'));
ui_check('报告页含 Trace 指标', str_contains($reportPage, 'trace_done_rate') && str_contains($reportPage, 'Trace 执行'));

$tabs = (string) file_get_contents(PLATFORM_PATH . '/views/components/issue-tabs.php');
$posBoard = mb_strpos($tabs, "['key' => 'board'");
$posOverview = mb_strpos($tabs, "['key' => 'overview'");
$posTrace = mb_strpos($tabs, "['key' => 'trace'");
$posReport = mb_strpos($tabs, "['key' => 'report'");
ui_check('菜单：问题看板后新增全部问题一览', $posBoard !== false && $posOverview !== false && $posTrace !== false && $posReport !== false && $posBoard < $posOverview && $posOverview < $posTrace && $posTrace < $posReport);
$boardBody = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-board.php');
ui_check('看板筛选卡压缩高度', str_contains($boardBody, 'issue-board-filter-panel') && str_contains($timelineCss, '.issue-board-filter-panel{padding:16px 16px}') && str_contains($timelineCss, '.issue-board-filter-panel .section-head h2{margin:0;font-size:18px') && str_contains($timelineCss, '.issue-board-filter-panel .filter-group .input{min-height:34px'));
ui_check('看板 KPI 三等分铺满且压缩', str_contains($boardBody, 'issue-board-kpis') && str_contains($timelineCss, '.issue-board-kpis{grid-template-columns:repeat(3,minmax(0,1fr))') && str_contains($timelineCss, '.issue-board-kpis .kpi{display:flex;flex-direction:column;justify-content:center;min-height:0;padding:6px 12px}') && str_contains($timelineCss, '.issue-board-kpis .kpi b{font-size:18px'));
$sideKeys = [];
foreach (CuiSidebar::groups('buyer') as $group) { foreach ($group['items'] as $item) { $sideKeys[$item['key']] = true; } }
ui_check('侧栏含全部问题一览入口', isset($sideKeys['issue-overview']) && str_contains((string) file_get_contents(PLATFORM_PATH . '/framework/CuiSidebar.php'), '/issues/overview'));
$global = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-trace-global.php');
ui_check('全局问题追踪页可选问题并复用表格', str_contains($global, 'trace-issue-picker') && str_contains($global, 'issue-trace-table.php') && str_contains($global, '/issues/trace'));
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
ui_check('路由注册 /issues/overview 与 /issues/trace', str_contains($router, "'/issues/overview'") && str_contains($router, 'issue-overview') && str_contains($router, "'/issues/trace'") && str_contains($router, 'issue-trace-global'));

$sql = (string) file_get_contents(PLATFORM_PATH . '/database/089_issue_5w2h.sql');
ui_check('089 仅新增表', str_contains($sql, 'CREATE TABLE IF NOT EXISTS sc_issue_5w2h') && preg_match('/\b(DROP|DELETE|TRUNCATE)\b/i', (string) preg_replace('/^\s*--.*$/m', '', $sql)) !== 1);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
