<?php
declare(strict_types=1);

/** 任务中心聚合测试：平台任务 / 研发 / 问题 / task.sql 历史表。 */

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
$pdo->exec('CREATE TABLE sc_task (id INTEGER PRIMARY KEY AUTOINCREMENT, task_no TEXT, title TEXT, description TEXT, role TEXT, owner_user_id INTEGER, enterprise_id INTEGER, project_id INTEGER, priority TEXT, status TEXT, progress INTEGER, start_date TEXT, due_date TEXT, estimate_hours REAL, actual_hours REAL)');
$pdo->exec('CREATE TABLE sc_project (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
$pdo->exec('CREATE TABLE user (id INTEGER PRIMARY KEY AUTOINCREMENT, display_name TEXT)');
$pdo->exec('CREATE TABLE sc_rnd_program (id INTEGER PRIMARY KEY AUTOINCREMENT, program_no TEXT, name TEXT)');
$pdo->exec('CREATE TABLE sc_rnd_final_item (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER, stage TEXT, item_no INTEGER, name TEXT, owner_discipline TEXT, status TEXT, owner TEXT, due_date TEXT, evidence_ref TEXT)');
$pdo->exec('CREATE TABLE sc_rnd_requirement (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER, req_no TEXT, title TEXT, description TEXT, priority TEXT, status TEXT, owner TEXT, due_date TEXT)');
$pdo->exec('CREATE TABLE sc_rnd_defect (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER, defect_no TEXT, title TEXT, description TEXT, severity TEXT, status TEXT, owner TEXT)');
$pdo->exec('CREATE TABLE sc_rnd_deliverable (id INTEGER PRIMARY KEY AUTOINCREMENT, program_id INTEGER, phase TEXT, discipline TEXT, name TEXT, status TEXT, owner TEXT, due_date TEXT)');
$pdo->exec('CREATE TABLE sc_issue (id INTEGER PRIMARY KEY AUTOINCREMENT, issue_no TEXT, title TEXT, description TEXT, assignee_user_id INTEGER, reporter_user_id INTEGER, reporter_role TEXT, priority TEXT, severity TEXT, state TEXT, status_code TEXT, sla_due_at TEXT, source_ref_type TEXT, source_ref_id TEXT)');
$pdo->exec('CREATE TABLE tasks (idtake INTEGER PRIMARY KEY, uuid TEXT, content TEXT, owner TEXT, sponsor TEXT, start TEXT, end TEXT, `where` TEXT, remark TEXT)');
$pdo->exec('CREATE TABLE sequence (idsequence INTEGER, uuid TEXT, name TEXT, owner TEXT, status TEXT, priority TEXT, start TEXT, end TEXT, region TEXT)');
$pdo->exec('CREATE TABLE schedule (idschedule INTEGER, taskid INTEGER, uuid TEXT, `when` TEXT, who TEXT, what TEXT, `where` TEXT, remark TEXT)');

$pdo->exec("INSERT INTO sc_project (name) VALUES ('连接器研发项目')");
$pdo->exec("INSERT INTO user (display_name) VALUES ('李采购'),('华强北01'),('陈工')");
$pdo->exec("INSERT INTO sc_rnd_program (program_no,name) VALUES ('RDP-1','智能网关 NPI')");
$pdo->exec("INSERT INTO sc_task (task_no,title,description,role,owner_user_id,project_id,priority,status,start_date,due_date) VALUES ('TK-1','采购评审','连接器年度采购','buyer',1,1,'high','todo','2026-11-01','2026-01-01'),('TK-2','报价确认','供应商报价','seller',2,1,'normal','doing','2026-11-02','2099-12-31')");
$pdo->exec("INSERT INTO sc_rnd_final_item (program_id,stage,item_no,name,owner_discipline,status,owner,due_date) VALUES (1,'evt',1,'EE 规格证据','EE','not_started','陈工','2026-01-02')");
$pdo->exec("INSERT INTO sc_rnd_requirement (project_id,req_no,title,description,priority,status,owner,due_date) VALUES (1,'REQ-1','OTA 升级','网关 OTA','p0','in_dev','陈工','2099-12-31')");
$pdo->exec("INSERT INTO sc_rnd_defect (project_id,defect_no,title,description,severity,status,owner) VALUES (1,'DEF-1','功耗异常','待分析','major','open','陈工')");
$pdo->exec("INSERT INTO sc_rnd_deliverable (program_id,phase,discipline,name,status,owner,due_date) VALUES (1,'evt','ME','结构件尺寸','draft','陈工','2099-12-31')");
$pdo->exec("INSERT INTO sc_issue (issue_no,title,description,assignee_user_id,reporter_user_id,reporter_role,priority,severity,state,status_code,sla_due_at,source_ref_type,source_ref_id) VALUES ('ISS-1','连接器异常','处理',3,1,'buyer','high','S2','open','open','2026-01-03','project','1')");
$pdo->exec("INSERT INTO tasks (idtake,uuid,content,owner,sponsor,start,end,`where`) VALUES (1,'TASK-LEGACY-1','历史任务：物料替代确认','外部工程师','项目组','2026-01-01','2026-01-04','深圳')");
$pdo->exec("INSERT INTO sequence (idsequence,uuid,name,owner,status,priority,start,end,region) VALUES (1,'SEQ-1','历史任务序列：样机验证','外部工程师','process','high','2026-01-01','2026-01-05','CN')");
$pdo->exec("INSERT INTO schedule (idschedule,taskid,uuid,`when`,who,what,`where`) VALUES (1,1,'SCH-1','2026-01-06','外部工程师','5W2H 排程：证据归档','深圳')");

$service = new TaskCenterService($pdo, ['id' => 1, 'role' => 'admin']);
$data = $service->collect();
$check('任务中心聚合多来源任务', $data['summary']['total'] >= 9 && $data['demo'] === false && count($data['sources']) >= 5);
$check('按角色梳理', isset($data['by_role']['buyer'], $data['by_role']['rd'], $data['by_role']['legacy']) && $data['by_role']['rd']['total'] >= 3);
$check('按职能梳理', isset($data['by_function']['EE'], $data['by_function']['ME'], $data['by_function']['问题处理']));
$check('按人员梳理', isset($data['by_person']['陈工'], $data['by_person']['李采购'], $data['by_person']['外部工程师']));
$check('逾期任务识别', ($data['summary']['overdue'] ?? 0) >= 1);
$check('来源统计完整', isset($data['sources']['task'], $data['sources']['rnd_final_item'], $data['sources']['rnd_requirement'], $data['sources']['issue'], $data['sources']['legacy_task']));
$onlyRnd = $service->collect(['role' => 'rd']);
$check('角色筛选', $onlyRnd['summary']['total'] >= 4 && $onlyRnd['summary']['total'] < $data['summary']['total']);
$onlyOverdue = $service->collect(['due' => 'overdue']);
$check('逾期筛选', $onlyOverdue['summary']['total'] >= 1 && $onlyOverdue['summary']['total'] < $data['summary']['total']);
$buyerView = (new TaskCenterService($pdo, ['id' => 1, 'role' => 'buyer']))->collect();
$check('非管理员只看自己角色/本人', $buyerView['summary']['total'] < $data['summary']['total'] && $buyerView['summary']['total'] >= 1);

$page = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-tasks.php');
$tabs = (string) file_get_contents(PLATFORM_PATH . '/views/components/issue-tabs.php');
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$header = CuiHeader::render('', 'tasks');
$sidebar = CuiSidebar::groups('buyer');
$sidebarLabels = [];
foreach ($sidebar as $group) { foreach ($group['items'] as $item) { $sidebarLabels[$item['key']] = $item['label']; } }
$check('任务中心页面存在聚合与筛选', str_contains($page, 'TaskCenterService') && str_contains($page, '按角色') && str_contains($page, '全站任务明细') && str_contains($page, '按职能') && str_contains($page, '按人员'));
$check('任务中心接入搜索引擎', str_contains($page, '任务搜索引擎') && str_contains($page, "CuiSectionSearch::render('tasks'"));
$searchPage = (string) file_get_contents(PLATFORM_PATH . '/views/pages/search-all.php');
$sectionSearch = CuiSectionSearch::render('tasks', '李工', '搜索任务 / 人员 / 职能 / 项目 / 来源', '/search/all', '/task-center');
$check('搜索页保留任务中心返回入口', str_contains($searchPage, '返回任务中心') && str_contains($searchPage, '$returnPath') && str_contains($searchPage, 'name="return"'));
$check('任务搜索框携带返回路径', str_contains($sectionSearch, 'name="return" value="/task-center"') && str_contains($sectionSearch, 'name="scope" value="tasks"'));
$emptySearch = (new TaskCenterService(new PDO('sqlite::memory:'), ['id' => 1, 'role' => 'admin']))->collect(['q' => '李工']);
$check('任务中心可搜索演示人员李工', ($emptySearch['summary']['total'] ?? 0) >= 1);
$check('主导航问题中心后加入任务中心', str_contains($header, '任务中心') && str_contains($header, '/task-center') && strpos($header, '问题中心') < strpos($header, '任务中心'));
$check('侧栏加入任务中心', ($sidebarLabels['tasks'] ?? '') === '任务中心');
$check('问题中心菜单加入任务中心', str_contains($tabs, '任务中心') && str_contains($tabs, '/issues/tasks') && str_contains($router, "'/issues/tasks'") && str_contains($router, "'/task-center'"));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
