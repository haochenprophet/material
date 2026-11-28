<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function ia_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Invoice action tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE invoice (id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_no TEXT, order_id INTEGER, status TEXT, kind TEXT, direction TEXT, amount REAL, red_amount REAL, red_reason TEXT)');
$pdo->exec("INSERT INTO invoice (invoice_no,order_id,status,kind,direction,amount,red_amount) VALUES ('INV-1',1,'issued','blue','output',1000,0)");
$pdo->exec("INSERT INTO invoice (invoice_no,order_id,status,kind,direction,amount,red_amount) VALUES ('INV-2',2,'issued','blue','output',500,0)");
$svc = new InvoiceActionService($pdo);
$void = $svc->void(1, '开错抬头');
ia_check('发票作废', $void['status'] === 'void' && (string) $pdo->query('SELECT status FROM invoice WHERE id=1')->fetchColumn() === 'void');
$bad = false; try { $svc->void(1, '再次作废'); } catch (Throwable) { $bad = true; }
ia_check('重复作废拒绝', $bad);
$red = $svc->red(2, 200, '部分退货');
ia_check('部分红冲', $red['status'] === 'issued' && (float) $pdo->query('SELECT red_amount FROM invoice WHERE id=2')->fetchColumn() === 200.0);
$full = $svc->red(2, 300, '全红');
ia_check('全额红冲', $full['status'] === 'red');
$bad = false; try { $svc->red(2, 1, '超红'); } catch (Throwable) { $bad = true; }
ia_check('超红拒绝', $bad);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
