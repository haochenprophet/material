<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0; $fail = 0;
function crm_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '格物致知 buyer CRM tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_customer (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE NOT NULL, name TEXT NOT NULL, customer_type TEXT DEFAULT \'buyer\', owner TEXT, status TEXT DEFAULT \'active\', credit_limit REAL DEFAULT 0, email TEXT, phone TEXT, note TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_contact (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, name TEXT NOT NULL, role TEXT, email TEXT, phone TEXT, primary_flag INTEGER DEFAULT 0, created_at TEXT)');
$pdo->exec('CREATE TABLE sc_opportunity (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, project_id INTEGER, title TEXT NOT NULL, stage TEXT DEFAULT \'lead\', amount REAL DEFAULT 0, status TEXT DEFAULT \'open\', expected_date TEXT, note TEXT, created_at TEXT, updated_at TEXT)');

$repo = new PdoBuyerCrmRepository($pdo);
$service = new BuyerCrmService($repo);
$id = $service->customer('CUST-001', '深圳智能终端', 'enterprise', 'sales01', 'buyer@demo', '', 50000);
$same = $service->customer('CUST-001', '深圳智能终端有限公司', 'enterprise', 'sales01', '', '', 80000);
crm_check('客户创建', $id > 0);
crm_check('客户编码幂等', $same === $id && count($repo->customers()) === 1);
crm_check('客户更新', abs((float) $repo->findCustomer($id)['credit_limit'] - 80000.0) < 0.001);
$contact = $service->contact($id, '张工', '采购', 'zhang@demo', '13800000000', true);
crm_check('联系人', $contact > 0 && count($repo->contacts($id)) === 1);
$orphan=false;try{$repo->addContact(99999,'孤儿');}catch(RuntimeException){$orphan=true;}
crm_check('客户不存在拒绝联系人', $orphan);
$opp = $service->opportunity($id, null, '智能网关年度框架', 'quotation', 120000);
$summary = $repo->summary();
crm_check('商机创建', $opp > 0 && count($repo->opportunities($id)) === 1);
crm_check('商机管道', $summary['open_opportunities'] === 1 && abs($summary['pipeline'] - 120000.0) < 0.001);
crm_check('客户汇总', $summary['customers'] === 1 && $summary['contacts'] === 1);
$invalid = false;
try { $service->customer('', '非法客户'); } catch (InvalidArgumentException) { $invalid = true; }
crm_check('空编码拒绝', $invalid);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
