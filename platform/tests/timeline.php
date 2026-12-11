<?php
declare(strict_types=1);

/** 统一时间线组件与适配器测试。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
};

$events = [
    ['at' => '2026-12-10 10:42:00', 'title' => '发现 500', 'description' => 'HTTP/HTTPS 都返回空白页', 'actor' => 'ops', 'tone' => 'danger', 'type' => 'incident'],
    ['at' => '2026-12-10 10:35:00', 'title' => '首次测试 22 端口', 'description' => 'TCP 超时', 'tone' => 'warn', 'type' => 'network'],
    ['at' => '2026-12-10 10:50:00', 'title' => '恢复 language.php', 'description' => 'php -l 通过', 'actor' => 'ops', 'tone' => 'ok', 'type' => 'fix'],
];
$html = CuiTimeline::render($events, ['label' => '事件时间线', 'order' => 'asc']);
$check('时间线渲染', str_contains($html, 'cui-timeline') && str_contains($html, '事件时间线'));
$check('按时间升序', strpos($html, '首次测试 22 端口') < strpos($html, '发现 500'));
$check('日期分组', substr_count($html, 'cui-timeline-day') >= 1);
$check('状态色调', str_contains($html, 'is-danger') && str_contains($html, 'is-ok') && str_contains($html, 'is-warn'));
$check('时间元素', str_contains($html, '<time datetime="'));
$check('空态', str_contains(CuiTimeline::render([], ['empty_text' => '暂无事件']), '暂无事件'));
$check('降序', strpos(CuiTimeline::render($events, ['order' => 'desc']), '恢复 language.php') < strpos(CuiTimeline::render($events, ['order' => 'desc']), '首次测试 22 端口'));
$check('HTML 转义', str_contains(CuiTimeline::render([['at' => '', 'title' => '<script>x</script>']]), '&lt;script&gt;'));
$searchable = CuiTimeline::render($events, ['searchable' => true]);
$check('时间线搜索/筛选', str_contains($searchable, 'data-cui-timeline-search') && str_contains($searchable, 'data-cui-timeline-tone') && str_contains($searchable, 'data-cui-timeline-item') && str_contains($searchable, 'cui-timeline-toolbar'));
$check('时间线搜索脚本', str_contains($searchable, 'data-cui-timeline-text') && str_contains($searchable, 'addEventListener("input"') && str_contains($searchable, 'nonce='));
$check('时间线无障碍状态', str_contains($searchable, 'aria-live="polite"') && str_contains($searchable, 'aria-pressed="true"') && str_contains($searchable, 'aria-atomic="true"'));
$check('时间线空筛选提示', str_contains($searchable, 'data-cui-timeline-no-results') && str_contains($searchable, 'e.hidden=shown!==0'));
$check('时间线筛选按钮文字化', str_contains($searchable, '>全部</button>') && str_contains($searchable, '>已完成</button>') && str_contains($searchable, '>待处理</button>') && str_contains($searchable, '>异常</button>') && str_contains($searchable, '>信息</button>') && str_contains($searchable, '>已取消</button>') && !str_contains($searchable, '>∗</button>'));
$check('时间线筛选按钮功能说明', str_contains($searchable, '显示全部时间线事件') && str_contains($searchable, '只看已完成或成功事件') && str_contains($searchable, '只看待处理、阻塞或风险事件') && str_contains($searchable, '只看失败、异常或紧急事件'));

$issue = TimelineEvent::fromIssueTrace([
    'id' => 7, 'timeline_at' => '2026-12-10 11:00:00', 'what_item' => '修复证书',
    'item_type' => 'action', 'status' => 'done', 'trace_level' => 'P1', 'is_key' => 1,
    'why_do' => '浏览器不信任旧证书', 'how_do' => '签发 Let\'s Encrypt', 'who_leading' => 'ops',
]);
$check('问题 Trace 适配', $issue['title'] === '修复证书' && $issue['tone'] === 'ok' && $issue['is_key'] === true);
$task = TimelineEvent::fromTaskTrace(['id' => 9, 'entry_type' => 'status', 'body' => '状态推进', 'actor_name' => '张三', 'created_at' => '2026-12-10 11:10:00', 'status_from' => 'todo', 'status_to' => 'doing']);
$check('任务 Trace 适配', $task['title'] === '状态变更' && $task['actor'] === '张三' && $task['tone'] === 'warn');
$life = TimelineEvent::fromLifecycle(['id' => 3, 'event_type' => 'shipped', 'message' => '订单已发货', 'occurred_at' => '2026-12-10 11:20:00', 'actor' => 'seller']);
$check('生命周期适配', $life['title'] === '订单已发货' && $life['tone'] === 'info');
$shipment = TimelineEvent::fromShipment(['id' => 4, 'status' => 'delivered', 'source' => 'carrier', 'note' => '已签收', 'occurred_at' => '2026-12-10 12:00:00']);
$check('物流轨迹适配', $shipment['title'] === '已签收' && $shipment['tone'] === 'ok' && $shipment['actor'] === 'carrier');
$comment = TimelineEvent::fromComment(['id' => 5, 'user_id' => 8, 'body' => '批次照片已上传', 'created_at' => '2026-12-10 12:10:00'], 1);
$check('评论/回复适配', $comment['title'] === '回复 · 用户 #8' && $comment['type'] === '回复' && $comment['href'] === '#comment-5');
$projectEvent = TimelineEvent::fromProjectEvent(['id' => 6, 'event_at' => '2026-12-10 12:20:00', 'title' => '收货 LOT-001', 'event_type' => 'inventory_receive', 'actor' => 'warehouse', 'status' => 'done']);
$check('项目/供应链事件适配', $projectEvent['title'] === '收货 LOT-001' && $projectEvent['tone'] === 'ok' && $projectEvent['actor'] === 'warehouse');
$check('买家/卖家动态服务', class_exists('BuyerActivityTimelineService') && method_exists('BuyerActivityTimelineService', 'timeline') && method_exists('StoreManagementService', 'activityTimeline') && method_exists('MerchantOnboardingTimelineService', 'timeline'));
$viewFiles = [
    'views/pages/account.php',
    'views/pages/seller-workbench.php',
    'views/pages/merchant.php',
    'views/pages/admin-risk-control.php',
    'views/pages/qc.php',
    'views/pages/project-detail.php',
    'views/pages/supply-chain.php',
    'views/pages/detail.php',
    'views/pages/issue-trace.php',
    'views/pages/issue-trace-global.php',
    'views/pages/issue-detail.php',
    'views/pages/task-center-detail.php',
    'views/pages/order.php',
    'views/pages/buyer-orders.php',
    'views/pages/buyer-payments.php',
    'views/pages/buyer-after-sales.php',
    'views/pages/buyer-contracts.php',
    'views/pages/finance-settlements.php',
    'views/pages/finance-credit.php',
    'views/pages/buyer-purchase-requirements.php',
    'views/pages/admin-release-pipeline.php',
    'views/pages/demand-center.php',
    'views/pages/store-management.php',
    'views/pages/rnd-excellence.php',
    'views/pages/rnd-program-detail.php',
    'views/pages/laptop-npi-program-detail.php',
];
$missing = [];
foreach ($viewFiles as $file) {
    $text = @file_get_contents(PLATFORM_PATH . '/' . $file);
    if ($text === false || !str_contains($text, 'CuiTimeline::render')) { $missing[] = $file; }
}
$check('已接入页面使用统一组件', $missing === [], implode(',', $missing));
$check('组件样式已发布', str_contains((string) @file_get_contents(PLATFORM_PATH . '/public/assets/css/app-extra.css'), '.cui-timeline-item'));
$check('适配器覆盖问题/任务/生命周期/审计', method_exists('TimelineEvent', 'fromIssueTrace') && method_exists('TimelineEvent', 'fromTaskTrace') && method_exists('TimelineEvent', 'fromLifecycle') && method_exists('TimelineEvent', 'fromAudit'));
$check('问题 Trace CSV 导出', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'trace\\.csv') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-trace.php'), '/trace.csv'));
$check('任务 Trace CSV 导出', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), 'task-center/task.csv'));
$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY AUTOINCREMENT,buyer_user_id INTEGER,buyer_org_id INTEGER,order_no TEXT,status TEXT,currency TEXT,total REAL,paid_amount REAL,created_at TEXT)');
$pdo->exec("INSERT INTO sales_order (buyer_user_id,order_no,status,total,paid_amount,created_at) VALUES (7,'SO-T1','paid',100,100,'2026-12-10 09:00:00')");
$pdo->exec('CREATE TABLE payment (id INTEGER PRIMARY KEY AUTOINCREMENT,payment_no TEXT,order_id INTEGER,channel TEXT,amount REAL,currency TEXT,status TEXT,created_at TEXT)');
$pdo->exec("INSERT INTO payment (payment_no,order_id,channel,amount,currency,status,created_at) VALUES ('PAY-T1',1,'alipay',100,'CNY','succeeded','2026-12-10 09:05:00')");
$buyer = new BuyerActivityTimelineService($pdo);
$buyerEvents = $buyer->timeline(7, null, 10);
$check('买家动态聚合 SQL', count($buyerEvents) === 2 && $buyerEvents[0]['type'] === '支付' && $buyerEvents[1]['type'] === '订单');
$pdo->exec('CREATE TABLE store (id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT,status TEXT,created_at TEXT)');
$pdo->exec("INSERT INTO store (name,status,created_at) VALUES ('测试店','active','2026-12-01 09:00:00')");
$pdo->exec('CREATE TABLE merchant_kyc (id INTEGER PRIMARY KEY AUTOINCREMENT,store_id INTEGER,status TEXT,created_at TEXT,reviewed_at TEXT)');
$pdo->exec("INSERT INTO merchant_kyc (store_id,status,created_at,reviewed_at) VALUES (1,'verified','2026-12-02 09:00:00','2026-12-03 09:00:00')");
$pdo->exec('CREATE TABLE listing (id INTEGER PRIMARY KEY AUTOINCREMENT,store_id INTEGER,status TEXT,created_at TEXT,published_at TEXT,deleted_at TEXT)');
$pdo->exec("INSERT INTO listing (store_id,status,created_at,published_at,deleted_at) VALUES (1,'listed','2026-12-04 09:00:00','2026-12-05 09:00:00',NULL)");
$merchant = new MerchantOnboardingTimelineService($pdo);
$merchantEvents = $merchant->timeline(1);
$check('入驻里程碑聚合 SQL', count($merchantEvents) === 5 && $merchantEvents[0]['title'] === '店铺创建 · 测试店' && $merchantEvents[4]['title'] === '首件物料上架');
$pdo->exec('CREATE TABLE sc_inventory_lot (id INTEGER PRIMARY KEY AUTOINCREMENT,material_part TEXT,material_name TEXT,warehouse TEXT,lot_no TEXT)');
$pdo->exec("INSERT INTO sc_inventory_lot (material_part,material_name,warehouse,lot_no) VALUES ('TE-170364-1','连接器','WH-A','LOT-001')");
$pdo->exec('CREATE TABLE sc_inventory_txn (id INTEGER PRIMARY KEY AUTOINCREMENT,lot_id INTEGER,project_id INTEGER,txn_type TEXT,quantity REAL,ref_type TEXT,ref_id TEXT,note TEXT,created_at TEXT)');
$pdo->exec("INSERT INTO sc_inventory_txn (lot_id,project_id,txn_type,quantity,ref_type,note,created_at) VALUES (1,1,'receive',100,'receipt','收货入库','2026-12-10 10:00:00')");
$supplyRepo = new PdoSupplyChainRepository($pdo);
$txns = $supplyRepo->recentTransactions(null, 10);
$txnEvent = TimelineEvent::fromInventoryTransaction($txns[0] ?? []);
$check('库存流水聚合 SQL', count($txns) === 1 && str_contains($txnEvent['title'], '收货入库') && $txnEvent['tone'] === 'ok');
$check('时间线 JSON API', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), '/api/v1/timeline/issue/') && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), '/api/v1/timeline/task') && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), '/api/v1/timeline/store') && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), '/api/v1/timeline/buyer') && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), '/api/v1/timeline/merchant') && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Router.php'), '/api/v1/timeline/project/'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
