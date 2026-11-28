<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function pf_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Platform profitability tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$engines = PlatformProfitability::revenueEngines();
pf_check('收入引擎 ≥5', count($engines) >= 5 && in_array('commission', array_column($engines, 'key'), true));
$e = PlatformProfitability::unitEconomics(10000, 0.02);
pf_check('佣金计算', $e['commission'] === 200.0);
pf_check('质检毛利', $e['quality_margin'] === 30.0);
pf_check('履约毛利', $e['fulfilment_margin'] === 4.0);
pf_check('支付成本', $e['payment_cost'] === 60.0);
pf_check('单笔贡献', $e['contribution'] === 174.0 && $e['contribution_rate'] === 1.74);
$bad = false; try { PlatformProfitability::unitEconomics(0, 0.02); } catch (Throwable) { $bad = true; }
pf_check('GMV 校验', $bad);
$bad = false; try { PlatformProfitability::unitEconomics(100, 0.5); } catch (Throwable) { $bad = true; }
pf_check('费率校验', $bad);
$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY, status TEXT, total REAL, paid_amount REAL, refund_amount REAL)');
$pdo->exec('CREATE TABLE commission_rule (id INTEGER PRIMARY KEY, rate REAL, status TEXT)');
$pdo->exec('CREATE TABLE settlement (id INTEGER PRIMARY KEY, status TEXT, gross_amount REAL, commission REAL, service_fee REAL, refund_amount REAL, net_amount REAL)');
$pdo->exec('CREATE TABLE invoice (id INTEGER PRIMARY KEY, status TEXT, amount REAL)');
$pdo->exec("INSERT INTO sales_order (status,total,paid_amount,refund_amount) VALUES ('completed',10000,10000,0)");
$pdo->exec("INSERT INTO commission_rule (rate,status) VALUES (0.02,'active')");
$pdo->exec("INSERT INTO settlement (status,gross_amount,commission,service_fee,refund_amount,net_amount) VALUES ('paid',10000,200,50,0,9750)");
$pdo->exec("INSERT INTO invoice (status,amount) VALUES ('issued',10000)");
$s = PlatformProfitability::snapshot($pdo);
pf_check('真实订单快照', $s['orders'] === 1 && $s['gmv'] === 10000.0 && $s['estimated_commission'] === 200.0);
pf_check('实际佣金/服务费', $s['actual_commission'] === 200.0 && $s['service_fee'] === 50.0 && $s['net_settled'] === 9750.0);
pf_check('实际 take rate/发票', $s['actual_take_rate'] === 0.02 && $s['invoiced'] === 10000.0);
$pdo->exec("INSERT INTO sales_order (status,total,paid_amount,refund_amount) VALUES ('cancelled',999,0,0)");
$sc = PlatformProfitability::snapshot($pdo);
pf_check('取消订单不计入盈利 GMV', $sc['orders'] === 1 && $sc['gmv'] === 10000.0);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
