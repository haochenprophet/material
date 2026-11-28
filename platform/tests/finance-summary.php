<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0; $fail = 0;
function fin_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
echo '订单/财务累计 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY AUTOINCREMENT, order_no TEXT, buyer_user_id INTEGER, buyer_org_id INTEGER, seller_org_id INTEGER, status TEXT, total REAL, paid_amount REAL, refund_amount REAL, created_at TEXT)');
$pdo->exec('CREATE TABLE sales_order_line (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, qty REAL)');
$pdo->exec('CREATE TABLE settlement (id INTEGER PRIMARY KEY AUTOINCREMENT, settlement_no TEXT, seller_org_id INTEGER, status TEXT, gross_amount REAL, commission REAL, service_fee REAL, refund_amount REAL, net_amount REAL, period_start TEXT, period_end TEXT)');
$pdo->exec('CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY AUTOINCREMENT, org_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE sc_enterprise_member (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER, user_id INTEGER, status TEXT)');
$pdo->exec("INSERT INTO sales_order (order_no,buyer_user_id,buyer_org_id,seller_org_id,status,total,paid_amount,refund_amount,created_at) VALUES ('B1',101,0,201,'completed',1000,1000,0,'2026-11-01')");
$pdo->exec("INSERT INTO sales_order (order_no,buyer_user_id,buyer_org_id,seller_org_id,status,total,paid_amount,refund_amount,created_at) VALUES ('B2',101,0,201,'pending_payment',500,0,0,'2026-11-02')");
$pdo->exec("INSERT INTO sales_order (order_no,buyer_user_id,buyer_org_id,seller_org_id,status,total,paid_amount,refund_amount,created_at) VALUES ('B3',101,0,202,'after_sales',300,300,100,'2026-11-03')");
$pdo->exec("INSERT INTO sales_order_line (order_id,qty) VALUES (1,10),(2,2),(3,3)");
$pdo->exec("INSERT INTO settlement (settlement_no,seller_org_id,status,gross_amount,commission,service_fee,refund_amount,net_amount,period_start,period_end) VALUES ('S1',201,'paid',1500,75,15,0,1410,'2026-11-01','2026-11-30')");
$pdo->exec("INSERT INTO settlement (settlement_no,seller_org_id,status,gross_amount,commission,service_fee,refund_amount,net_amount,period_start,period_end) VALUES ('S2',201,'pending',300,15,3,0,282,'2026-11-01','2026-11-30')");
$pdo->exec("INSERT INTO sc_enterprise (org_id,status) VALUES (201,'active')");
$pdo->exec("INSERT INTO sc_enterprise_member (enterprise_id,user_id,status) VALUES (1,301,'active')");
$repo = new PdoFinanceRepository($pdo);

$b = $repo->buyerSummary(101);
fin_check('买家订单数', $b['orders'] === 3);
fin_check('买家累计金额', abs($b['order_total'] - 1800.0) < 0.001);
fin_check('买家已付/退款', abs($b['paid'] - 1300.0) < 0.001 && abs($b['refunds'] - 100.0) < 0.001);
fin_check('买家待付', abs($b['outstanding'] - 500.0) < 0.001);
fin_check('买家收获件数', abs($b['items'] - 15.0) < 0.001 && $b['completed'] === 1);
fin_check('买家平均单额', abs($b['avg_order'] - 600.0) < 0.001);
fin_check('买家最近订单', count($repo->recentBuyerOrders(101)) === 3);

$s = $repo->sellerSummary(201);
fin_check('卖家成交/订单', abs($s['gross'] - 1500.0) < 0.001 && $s['orders'] === 2);fin_check('卖家佣金/服务费/净额', abs($s['commission'] - 90.0) < 0.001 && abs($s['service_fee'] - 18.0) < 0.001 && abs($s['net'] - 1692.0) < 0.001);
fin_check('卖家已结算/待结算', abs($s['settled_paid'] - 1410.0) < 0.001 && abs($s['settle_pending'] - 282.0) < 0.001);
fin_check('卖家最近结算', count($repo->recentSettlements(201)) === 2);
fin_check('企业映射卖家 org', $repo->resolveSellerOrg(301) === 201);
fin_check('无身份零值', $repo->buyerSummary(null)['orders'] === 0);
fin_check('无 org 零值', $repo->sellerSummary(0)['orders'] === 0);
$pdo->exec("INSERT INTO sales_order (order_no,buyer_user_id,buyer_org_id,seller_org_id,status,total,paid_amount,refund_amount,created_at) VALUES ('B4',101,0,201,'cancelled',999,999,0,'2026-11-04')");
$bc = $repo->buyerSummary(101);
$sc = $repo->sellerSummary(201);
fin_check('取消订单不计入买家 GMV', $bc['orders'] === 3 && abs($bc['order_total'] - 1800.0) < 0.001 && abs($bc['paid'] - 1300.0) < 0.001);
fin_check('取消订单不计入卖家成交', $sc['orders'] === 2 && abs($sc['gross'] - 1500.0) < 0.001);
$pdo->exec("INSERT INTO settlement (settlement_no,seller_org_id,status,gross_amount,commission,service_fee,refund_amount,net_amount,period_start,period_end) VALUES ('S3',999,'paid',200,10,2,0,188,'2026-11-01','2026-11-30')");
$orphan=$repo->sellerSummary(999);
fin_check('无订单卖家仍显示结算', $orphan['orders'] === 0 && abs($orphan['settle_gross'] - 200.0) < 0.001 && abs($orphan['net'] - 188.0) < 0.001);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
