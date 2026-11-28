<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0; $fail = 0;
function ent_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
echo '企业名录/100k 规模 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE NOT NULL, name TEXT NOT NULL, enterprise_type TEXT DEFAULT \'both\', status TEXT DEFAULT \'pending\', industry TEXT, region TEXT, scale TEXT DEFAULT \'small\', employee_count INTEGER DEFAULT 0, credit_level TEXT DEFAULT \'new\', public_summary TEXT, logo_path TEXT, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_enterprise_metric (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER NOT NULL, metric_date TEXT NOT NULL, gmv REAL DEFAULT 0, order_count INTEGER DEFAULT 0, response_rate REAL DEFAULT 0, delivery_score REAL DEFAULT 0, quality_score REAL DEFAULT 0, created_at TEXT)');
$pdo->exec('CREATE TABLE sc_enterprise_member (id INTEGER PRIMARY KEY AUTOINCREMENT, enterprise_id INTEGER NOT NULL, user_id INTEGER NOT NULL, member_role TEXT DEFAULT \'buyer\', status TEXT DEFAULT \'invited\', joined_at TEXT, created_at TEXT, UNIQUE(enterprise_id,user_id))');
$pdo->exec("INSERT INTO sc_enterprise (code,name,enterprise_type,status,industry,region,scale,credit_level) VALUES ('E1','深圳智能终端','buyer','active','电子','深圳','medium','A')");
$pdo->exec("INSERT INTO sc_enterprise (code,name,enterprise_type,status,industry,region,scale,credit_level) VALUES ('E2','华东工业供应链','seller','active','工业','上海','large','B')");
$pdo->exec("INSERT INTO sc_enterprise (code,name,enterprise_type,status,industry,region,scale,credit_level) VALUES ('E3','待审企业','both','pending','电子','深圳','small','new')");
$pdo->exec("INSERT INTO sc_enterprise_metric (enterprise_id,metric_date,gmv,order_count,response_rate,delivery_score) VALUES (1,'2026-11-24',12345.67,12,98.5,4.8)");
$repo = new PdoEnterpriseRepository($pdo);
ent_check('企业搜索通配符不放大', count($repo->publicDirectory('%', '', '', '', null, 10)['items']) === 0);
$all = $repo->publicDirectory('', '', '', '', null, 10);
ent_check('公开列表仅 active', count($all['items']) === 2);
$buyers = $repo->publicDirectory('', 'buyer', '', '', null, 10);
ent_check('买家筛选', count($buyers['items']) === 1 && $buyers['items'][0]['code'] === 'E1');
$search = $repo->publicDirectory('华东', '', '', '', null, 10);
ent_check('关键词搜索', count($search['items']) === 1 && $search['items'][0]['code'] === 'E2');
$industry = $repo->publicDirectory('', '', '电子', '深圳', null, 10);
ent_check('行业+地区', count($industry['items']) === 1 && $industry['items'][0]['code'] === 'E1');
$page = $repo->publicDirectory('', '', '', '', null, 1);
ent_check('游标分页', count($page['items']) === 1 && $page['next_cursor'] !== null);
$find = $repo->findPublic(1);
ent_check('企业详情', is_array($find) && $find['name'] === '深圳智能终端');
ent_check('未公开不可见', $repo->findPublic(3) === null);
$summary = $repo->publicSummary();
ent_check('公开汇总', $summary['active'] === 2 && $summary['buyers'] === 1 && $summary['sellers'] === 1);
ent_check('指标读取', count($repo->metrics(1)) === 1);
$memberId = $repo->addMember(1, 101, 'admin');
$memberAgain = $repo->addMember(1, 101, 'admin');
ent_check('企业成员创建', $memberId > 0 && $memberAgain === $memberId && count($repo->members(1)) === 1);
$repo->setMemberStatus($memberId, 'active');
$member = $repo->members(1)[0];
ent_check('成员激活', (string) $member['status'] === 'active' && $member['joined_at'] !== null);
$metricId = $repo->upsertMetric(1, '2026-11-25', 20000, 20, 99.0, 4.9, 4.7);
$metricAgain = $repo->upsertMetric(1, '2026-11-25', 21000, 21, 99.2, 4.9, 4.8);
$metrics = $repo->metrics(1);
ent_check('指标 upsert', $metricId > 0 && $metricAgain === $metricId && count($metrics) === 2 && abs((float) $metrics[0]['gmv'] - 21000.0) < 0.001);
$badRole = false;
try { $repo->addMember(1, 102, 'root'); } catch (InvalidArgumentException) { $badRole = true; }
ent_check('非法角色拒绝', $badRole);

$newId = $repo->createPending('E4', '新入驻企业', 'seller', '工业', '苏州', 'medium', '新入驻');
$sameNew = $repo->createPending('E4', '新入驻企业', 'seller');
$new = $repo->findByCode('E4');
ent_check('入驻 pending', $newId > 0 && $sameNew === $newId && ($new['status'] ?? '') === 'pending');
$repo->setStatus($newId, 'active');
ent_check('审核激活', ($repo->findByCode('E4')['status'] ?? '') === 'active');
$missingStatus = false;
try { $repo->setStatus(99999, 'active'); } catch (RuntimeException) { $missingStatus = true; }
ent_check('不存在企业状态拒绝', $missingStatus);
$after = $repo->publicDirectory('', '', '', '', null, 10);
ent_check('激活后进入公开目录', count($after['items']) === 3);
$badType = false;
try { $repo->createPending('E5', '非法类型', 'admin'); } catch (InvalidArgumentException) { $badType = true; }
ent_check('非法企业类型拒绝', $badType);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
