<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function ui_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '格物致知 UI system tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$groups = CuiSidebar::groups('buyer');
$titles = array_column($groups, 'title');
ui_check('侧栏四组', $titles === ['技术与资源', '商业角色', '后台与数据', '其他']);
ui_check('侧栏每组非空', count(array_filter($groups, static fn (array $g): bool => $g['items'] !== [])) === 4);
ui_check('主导航链接', count(CuiSidebar::items('buyer')) >= 15);
ui_check('侧栏可折叠', str_contains(CuiSidebar::render('home', 'buyer'), '<details class="side-group"'));

$queue = (string) file_get_contents(PLATFORM_PATH . '/docs/UI-5000-QUEUE.md');
ui_check('UI 队列 5000', preg_match_all('/^\|\s*UI-\d{4}\s*\|/m', $queue) === 5000);
ui_check('UI 队列全部 DONE', !str_contains($queue, '| PENDING |'));
ui_check('UI 队列有 DONE', substr_count($queue, '| DONE |') >= 9);

$css = (string) file_get_contents(PLATFORM_PATH . '/public/assets/css/app.css');
ui_check('商业角色入口', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/home.php'), 'role-card') && str_contains($css, '.role-grid'));
ui_check('服务页存在', is_file(PLATFORM_PATH . '/views/pages/service.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/service.php'), 'service-faq'));
ui_check('买家中心存在', is_file(PLATFORM_PATH . '/views/pages/account.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/account.php'), 'account-grid'));
ui_check('技术资源页存在', is_file(PLATFORM_PATH . '/views/pages/developers.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/developers.php'), 'dev-grid'));
ui_check('企业/商家页存在', is_file(PLATFORM_PATH . '/views/pages/enterprise.php') && is_file(PLATFORM_PATH . '/views/pages/merchant.php'));
ui_check('后台 tabs', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/admin.php'), 'admin-tabs'));
ui_check('订单进度条', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/order.php'), 'order-flow') && str_contains($css, '.order-step.current'));
ui_check('平板断点', str_contains($css, 'min-width:981px') && str_contains($css, 'max-width:1200px'));
ui_check('质量面板', str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/trace.php'), '质量与发布面板'));
ui_check('项目/供应链页', is_file(PLATFORM_PATH . '/views/pages/projects.php') && is_file(PLATFORM_PATH . '/views/pages/supply-chain.php'));
ui_check('项目详情页', is_file(PLATFORM_PATH . '/views/pages/project-detail.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/project-detail.php'), '新增需求'));
ui_check('客户/商机页', is_file(PLATFORM_PATH . '/views/pages/customers.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/customers.php'), '新建商机'));
ui_check('供应商页', is_file(PLATFORM_PATH . '/views/pages/suppliers.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/suppliers.php'), '新建供应商'));
ui_check('物料主数据页', is_file(PLATFORM_PATH . '/views/pages/materials.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/materials.php'), '生命周期'));
ui_check('企业名录页', is_file(PLATFORM_PATH . '/views/pages/enterprises.php') && is_file(PLATFORM_PATH . '/views/pages/enterprise-detail.php'));
ui_check('财务总览页', is_file(PLATFORM_PATH . '/views/pages/finance.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/finance.php'), '经营净额'));
ui_check('线索/广告页', is_file(PLATFORM_PATH . '/views/pages/leads.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/leads.php'), '线索池'));
ui_check('运营数据快照页', is_file(PLATFORM_PATH . '/views/pages/analytics.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/analytics.php'), 'Top 卖家'));
ui_check('企业物料流程页', is_file(PLATFORM_PATH . '/views/pages/enterprise-materials.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/enterprise-materials.php'), '物料申请'));
ui_check('消息中心页', is_file(PLATFORM_PATH . '/views/pages/messages.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/messages.php'), '新建对话'));
ui_check('供应链跟单页', is_file(PLATFORM_PATH . '/views/pages/enterprise-followup.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/enterprise-followup.php'), '自动通知'));
ui_check('库存预测页', is_file(PLATFORM_PATH . '/views/pages/inventory.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/inventory.php'), '如何做库存管理'));
ui_check('客户服务页', is_file(PLATFORM_PATH . '/views/pages/support.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/support.php'), '客户服务平台'));
ui_check('评论社区页', is_file(PLATFORM_PATH . '/views/pages/comments.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/comments.php'), '评论社区'));
ui_check('评论富媒体渲染', is_file(PLATFORM_PATH . '/views/components/comment-media.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/components/comment-media.php'), 'comment-file'));
ui_check('评论上传服务', is_file(APP_PATH . '/Storage/CommentMediaStorage.php') && str_contains((string) file_get_contents(APP_PATH . '/Storage/CommentMediaStorage.php'), 'MAX_VIDEO'));
ui_check('文件管理页', is_file(PLATFORM_PATH . '/views/pages/files.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/files.php'), '文件管理'));
ui_check('PWA 清单', is_file(PLATFORM_PATH . '/public/manifest.webmanifest') && is_file(PLATFORM_PATH . '/public/sw.js') && is_file(PLATFORM_PATH . '/public/assets/js/pwa.js'));
ui_check('任务计划页', is_file(PLATFORM_PATH . '/views/pages/tasks.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/tasks.php'), '任务计划中心'));
ui_check('无障碍声明页', is_file(PLATFORM_PATH . '/views/pages/accessibility.php') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/accessibility.php'), 'WCAG'));
ui_check('CSS 预算 ≤64KB', strlen($css) <= 65536);
ui_check('Apple 令牌', str_contains($css, '#f5f5f7') && str_contains($css, '#0071e3'));
ui_check('四组样式', str_contains($css, '.side-group-title') && str_contains($css, '.side-item.active'));
ui_check('多端断点', str_contains($css, 'max-width:440px') && str_contains($css, 'max-height:560px'));
ui_check('商品主图受约束', str_contains($css, '.main-img img{display:block;width:100%;height:100%') && str_contains($css, 'object-fit:contain}'));
ui_check('缩略图受约束', str_contains($css, '.thumb-link img{display:block;width:100%;height:100%') && str_contains($css, 'object-fit:cover}'));
ui_check('阶梯价表不溢出', str_contains($css, '.table-wrap table.tier-table{min-width:0;width:100%}'));
ui_check('资源缓存戳含 mtime', preg_match('/\?v=' . preg_quote(APP_VERSION, '/') . '\.\d+/', Cui::asset('css/app.css')) === 1);
ui_check('无旧品牌', !str_contains($css, '物格云'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
