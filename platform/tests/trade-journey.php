<?php
declare(strict_types=1);

/** 统一交易闭环查询服务测试（SQLite）。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
};
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_trade_order (id INTEGER PRIMARY KEY AUTOINCREMENT, order_no TEXT, title TEXT, status TEXT, amount REAL, currency TEXT, buyer_id INTEGER, seller_name TEXT, created_at TEXT, paid_at TEXT, shipped_at TEXT, completed_at TEXT)');
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY AUTOINCREMENT, order_no TEXT, status TEXT, total REAL, currency TEXT, buyer_user_id INTEGER, seller_org_id INTEGER, created_at TEXT, paid_at TEXT, completed_at TEXT)');
$pdo->exec('CREATE TABLE sales_order_line (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, material_id INTEGER, qty REAL)');
$pdo->exec('CREATE TABLE material_provenance (id INTEGER PRIMARY KEY AUTOINCREMENT, material_id INTEGER, trace_code TEXT)');
$pdo->exec('CREATE TABLE shipment (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE shipment_event (id INTEGER PRIMARY KEY AUTOINCREMENT, shipment_id INTEGER, status TEXT, source TEXT, note TEXT, occurred_at TEXT)');
$pdo->exec('CREATE TABLE sc_inspection (id INTEGER PRIMARY KEY AUTOINCREMENT, result TEXT)');
$pdo->exec("INSERT INTO sc_trade_order (order_no,title,status,amount,currency,buyer_id,seller_name,created_at) VALUES ('SO-20261124-0081','连接器交易','shipped',100,'CNY',1,'供应商',datetime('now'))");
$pdo->exec("INSERT INTO sales_order (order_no,status,total,currency,buyer_user_id,seller_org_id,created_at) VALUES ('SO-COMMERCE-1','received',88,'CNY',1,2,datetime('now'))");
$pdo->exec('INSERT INTO sales_order_line (order_id,material_id,qty) VALUES (1,10,2)');
$pdo->exec("INSERT INTO material_provenance (material_id,trace_code) VALUES (10,'TRACE-10')");
$pdo->exec("INSERT INTO shipment (order_id,status) VALUES (1,'delivered')");
$pdo->exec("INSERT INTO shipment_event (shipment_id,status,source,note,occurred_at) VALUES (1,'delivered','carrier','签收',datetime('now'))");

$service = new TradeJourneyService($pdo);
$trade = $service->find('SO-20261124-0081');
$check('统一查询 M05 交易订单', is_array($trade) && ($trade['source'] ?? '') === 'trade_order' && count((array) ($trade['stages'] ?? [])) === 6);
$commerce = $service->find('SO-COMMERCE-1');
$check('统一查询商城订单并聚合物料追溯', is_array($commerce) && ($commerce['source'] ?? '') === 'sales_order' && (int) ($commerce['material_provenance'] ?? 0) === 1 && count((array) ($commerce['shipment_events'] ?? [])) === 1);
$check('商城订单阶段事实', is_array($commerce) && (array_column((array) $commerce['stages'], 'state', 'key')['logistics'] ?? '') === 'done' && (array_column((array) $commerce['stages'], 'state', 'key')['close'] ?? '') === 'current');
$check('缺失订单返回 null', $service->find('SO-NOT-EXIST') === null);
$overview = $service->overview();
$check('交易闭环总览聚合', (int) $overview['trade_orders'] >= 1 && (int) $overview['commerce_orders'] >= 1 && (int) $overview['provenance'] >= 1);

$page = (string) file_get_contents(PLATFORM_PATH . '/views/pages/trade-closed-loop.php');
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$check('交易闭环页面与路由已接入', str_contains($router, "'/trade/closed-loop'") && str_contains($page, 'TradeJourneyService') && str_contains($page, '交易达成') && str_contains($page, '物料追溯') && str_contains($page, '物流追踪') && str_contains($page, '品质检验') && str_contains($page, '交易关闭') && str_contains($page, '售后服务'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
