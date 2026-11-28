<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function iv_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Invoice issue tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sales_order (id INTEGER PRIMARY KEY, order_no TEXT, total REAL, currency TEXT, status TEXT)');
$pdo->exec('CREATE TABLE settlement_line (id INTEGER PRIMARY KEY, settlement_id INTEGER, order_id INTEGER)');
$pdo->exec('CREATE TABLE invoice (id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_no TEXT, order_id INTEGER, settlement_id INTEGER, type TEXT, direction TEXT, kind TEXT, title TEXT, tax_no TEXT, amount REAL, tax_rate REAL, tax_amount REAL, currency TEXT, status TEXT, issued_at TEXT, file_url TEXT, red_reason TEXT, red_amount REAL, original_invoice_id INTEGER)');
$pdo->exec("INSERT INTO sales_order (id,order_no,total,currency,status) VALUES (1,'SO-T1',1130,'CNY','paid')");
$pdo->exec("INSERT INTO settlement_line (settlement_id,order_id) VALUES (9,1)");
$svc = new InvoiceIssueService($pdo);
$out = $svc->issue('SO-T1', '测试企业', '91310000TEST', 13);
iv_check('发票生成', $out['duplicate'] === false && $out['invoice_no'] !== '' && $out['amount'] === 1130.0);
iv_check('税额计算', $out['tax_amount'] === 130.0);
$again = $svc->issue('SO-T1', '测试企业', '91310000TEST', 13);
iv_check('幂等不开重复票', $again['duplicate'] === true && $again['invoice_no'] === $out['invoice_no']);
$bad = false; try { $svc->issue('SO-MISSING', 'X', 'Y'); } catch (Throwable) { $bad = true; }
iv_check('订单不存在拒绝', $bad);
$pdo->exec("UPDATE sales_order SET status='pending_payment' WHERE id=1");
$bad = false; try { $svc->issue('SO-T1', 'X', 'Y'); } catch (Throwable) { $bad = true; }
iv_check('未支付拒绝', $bad);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
