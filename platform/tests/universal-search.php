<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE sc_rfq (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT, requirement_no TEXT, title TEXT, status TEXT, deadline TEXT)");
$pdo->exec("CREATE TABLE sc_demand_profile (id INTEGER PRIMARY KEY AUTOINCREMENT, rfq_no TEXT, buyer_id INTEGER, buyer_name TEXT, review_status TEXT)");
$pdo->exec("CREATE TABLE sc_supplier (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT, name TEXT, supplier_type TEXT, status TEXT, rating REAL, lead_days INTEGER, email TEXT, phone TEXT, note TEXT)");
$pdo->exec("CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT, name TEXT, industry TEXT, region TEXT, scale TEXT, status TEXT)");
$pdo->exec("CREATE TABLE sc_project (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT, name TEXT, project_type TEXT, stage TEXT, status TEXT, owner TEXT, target_date TEXT)");
$pdo->exec("CREATE TABLE sc_file (id INTEGER PRIMARY KEY AUTOINCREMENT, file_key TEXT, owner_user_id INTEGER, original_name TEXT, mime_type TEXT, category TEXT, status TEXT, download_count INTEGER)");
$pdo->exec("CREATE TABLE sc_issue (id INTEGER PRIMARY KEY AUTOINCREMENT, issue_no TEXT, title TEXT, description TEXT, status_code TEXT, priority TEXT, reporter_user_id INTEGER, assignee_user_id INTEGER)");
$pdo->exec("INSERT INTO sc_rfq (rfq_no,requirement_no,title,status,deadline) VALUES ('RFQ-A','REQ-A','连接器年度采购','open','2026-12-31'),('RFQ-B','REQ-B','连接器保密需求','draft','2026-12-31')");
$pdo->exec("INSERT INTO sc_demand_profile (rfq_no,buyer_id,buyer_name,review_status) VALUES ('RFQ-A',7,'采购张工','approved'),('RFQ-B',8,'其它买家','pending')");
$pdo->exec("INSERT INTO sc_supplier (code,name,supplier_type,status,rating,lead_days,email,phone,note) VALUES ('S1','华强北连接器','manufacturer','active',4.8,3,'s1@example.com','13800000001','连接器')");
$pdo->exec("INSERT INTO sc_enterprise (code,name,industry,region,scale,status) VALUES ('E1','深圳连接器科技','电子','深圳','中型','active')");
$pdo->exec("INSERT INTO sc_project (code,name,project_type,stage,status,owner,target_date) VALUES ('P1','连接器国产化','研发','执行','active','李工','2026-12-31')");
$pdo->exec("INSERT INTO sc_file (file_key,owner_user_id,original_name,mime_type,category,status,download_count) VALUES ('F1',7,'连接器规格书.pdf','application/pdf','datasheet','active',3)");
$pdo->exec("INSERT INTO sc_issue (issue_no,title,description,status_code,priority,reporter_user_id,assignee_user_id) VALUES ('ISS-1','连接器批次异常','连接器虚焊','open','high',7,8)");

$pass = 0;
$fail = 0;
function us_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
$service = new UniversalSearchService($pdo);
$buyer = ['id' => 7, 'name' => '采购张工', 'role' => 'buyer'];
$other = ['id' => 8, 'name' => '其它买家', 'role' => 'buyer'];
$admin = ['id' => 1, 'name' => '平台运营', 'role' => 'admin'];
echo '全站搜索 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
us_check('搜索范围注册', count(UniversalSearchService::scopes()) >= 7 && isset(UniversalSearchService::scopes()['materials'], UniversalSearchService::scopes()['demands'], UniversalSearchService::scopes()['issues']));
$demand = $service->search('连接器', 'demands', $buyer, 10);
us_check('需求搜索公开+本人可见', ($demand['total'] ?? 0) === 1 && str_contains((string) ($demand['items'][0]['title'] ?? ''), '年度采购'));
$otherDemand = $service->search('连接器', 'demands', $other, 10);
$otherTitles = array_map(static fn (array $row): string => (string) ($row['title'] ?? ''), (array) ($otherDemand['items'] ?? []));
us_check('买家可搜索公开需求与本人草稿', ($otherDemand['total'] ?? 0) === 2 && in_array('连接器保密需求', $otherTitles, true));
$adminDemand = $service->search('连接器', 'demands', $admin, 10);
us_check('管理员可搜索全部需求', ($adminDemand['total'] ?? 0) === 2);
$supplier = $service->search('华强北', 'suppliers', $buyer, 10);
us_check('供应商搜索', ($supplier['total'] ?? 0) === 1 && str_contains((string) ($supplier['items'][0]['url'] ?? ''), '/suppliers'));
$enterprise = $service->search('深圳', 'enterprises', $buyer, 10);
us_check('企业搜索', ($enterprise['total'] ?? 0) === 1 && str_contains((string) ($enterprise['items'][0]['url'] ?? ''), '/enterprises/'));
$file = $service->search('规格书', 'files', $buyer, 10);
us_check('文件仅本人可见', ($file['total'] ?? 0) === 1 && ($service->search('规格书', 'files', $other, 10)['total'] ?? 0) === 0);
$issue = $service->search('虚焊', 'issues', $buyer, 10);
us_check('问题搜索参与人可见', ($issue['total'] ?? 0) === 1 && str_contains((string) ($issue['items'][0]['title'] ?? ''), '批次异常'));
$project = $service->search('国产化', 'projects', $admin, 10);
us_check('项目搜索仅管理员', ($project['total'] ?? 0) === 1 && ($service->search('国产化', 'projects', $buyer, 10)['total'] ?? 0) === 0);
$all = $service->search('连接器', 'all', $buyer, 10);
us_check('全站合并多来源', ($all['total'] ?? 0) >= 4 && ($all['scope'] ?? '') === 'all');
us_check('空关键词不查询', ($service->search('', 'all', $buyer, 10)['total'] ?? -1) === 0);
$headerHtml = CuiHeader::render('', 'home');
us_check('主菜单已移除搜索物料入口', preg_match('/<a[^>]+class="app-menu-item[^"]*"[^>]+href="\/search"/', $headerHtml) !== 1 && str_contains($headerHtml, '/search/all'));
$bottomItems = CuiBottomNav::items('buyer');
us_check('底栏已移除寻料入口', !in_array('search', array_column($bottomItems, 'key'), true));
$sectionHtml = CuiSectionSearch::render('demands', '', '搜索需求');
us_check('子栏目搜索框限定范围', str_contains($sectionHtml, 'name="scope" value="demands"') && str_contains($sectionHtml, '/search/all'));
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
