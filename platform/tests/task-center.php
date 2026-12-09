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
$pdo->exec('CREATE TABLE sc_task_center_task (id INTEGER PRIMARY KEY AUTOINCREMENT, task_key TEXT UNIQUE, title TEXT, status TEXT, priority TEXT, progress INTEGER, owner TEXT, due_date TEXT, updated_by INTEGER, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_task_center_task_info (id INTEGER PRIMARY KEY AUTOINCREMENT, task_key TEXT UNIQUE, role TEXT, function_name TEXT, project TEXT, location TEXT, updated_by INTEGER, created_at TEXT, updated_at TEXT)');
$pdo->exec('CREATE TABLE sc_task_center_trace (id INTEGER PRIMARY KEY AUTOINCREMENT, task_key TEXT, entry_type TEXT, body TEXT, status_from TEXT, status_to TEXT, progress_from INTEGER, progress_to INTEGER, actor_user_id INTEGER, actor_name TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec('CREATE TABLE sc_task_center_trace_media (id INTEGER PRIMARY KEY AUTOINCREMENT, trace_id INTEGER, kind TEXT, url TEXT, original_name TEXT, mime TEXT, size_bytes INTEGER)');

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
$onlyOpen = $service->collect(['state' => 'open']);
$check('KPI 未完成筛选', $onlyOpen['summary']['total'] >= 1 && $onlyOpen['summary']['open'] === $onlyOpen['summary']['total']);
$onlyAssigned = $service->collect(['assigned' => '1']);
$check('KPI 已指派筛选', $onlyAssigned['summary']['total'] >= 1 && $onlyAssigned['summary']['unassigned'] === 0);
$buyerView = (new TaskCenterService($pdo, ['id' => 1, 'role' => 'buyer']))->collect();
$check('非管理员只看自己角色/本人', $buyerView['summary']['total'] < $data['summary']['total'] && $buyerView['summary']['total'] >= 1);

$updated = $service->updateTask('task:1', [
    'title' => '采购评审（已更新）',
    'status' => 'doing',
    'priority' => 'urgent',
    'progress' => 55,
    'owner' => '李采购',
    'due_date' => '2026-12-20',
], 1, '管理员');
$check('任务详情可修改状态/等级/进展/归属', ($updated['title'] ?? '') === '采购评审（已更新）' && ($updated['status'] ?? '') === 'doing' && ($updated['priority'] ?? '') === 'urgent' && (int) ($updated['progress'] ?? 0) === 55 && ($updated['person'] ?? '') === '李采购' && ($updated['due'] ?? '') === '2026-12-20');
$infoUpdated = $service->updateTask('task:1', [
    'role' => 'seller',
    'function' => '供应链协同',
    'project' => '连接器平台项目',
    'where' => '供应商现场',
], 1, '管理员');
$check('任务信息角色/职能/项目/场景可变更', ($infoUpdated['role'] ?? '') === 'seller' && ($infoUpdated['function'] ?? '') === '供应链协同' && ($infoUpdated['project'] ?? '') === '连接器平台项目' && ($infoUpdated['where'] ?? '') === '供应商现场');
$infoTrace = $service->traces('task:1');
$check('任务信息变更无缝写入 Trace', ($infoTrace[0]['body'] ?? '') !== '' && str_contains((string) ($infoTrace[0]['body'] ?? ''), '角色') && str_contains((string) ($infoTrace[0]['body'] ?? ''), '职能') && str_contains((string) ($infoTrace[0]['body'] ?? ''), '项目'));
$traceId = $service->addTrace('task:1', 1, '管理员', '已完成关键评审，等待供应商确认。', 'evidence', [
    ['type' => 'image', 'url' => '/uploads/tasks/demo.png', 'name' => '评审截图.png', 'mime' => 'image/png', 'size' => 1024],
    ['type' => 'video', 'url' => '/uploads/tasks/demo.mp4', 'name' => '现场视频.mp4', 'mime' => 'video/mp4', 'size' => 2048],
]);
$timeline = $service->traces('task:1');
$check('任务 Trace 时间线包含更新与多媒体证据', $traceId > 0 && count($timeline) >= 2 && ($timeline[0]['body'] ?? '') !== '' && count((array) ($timeline[0]['media'] ?? [])) === 2);
$check('Trace 多媒体类型识别', in_array('image', array_column((array) ($timeline[0]['media'] ?? []), 'kind'), true) && in_array('video', array_column((array) ($timeline[0]['media'] ?? []), 'kind'), true));
$invalidRejected = false;
try { $service->updateTask('task:1', ['status' => 'not-a-real-status'], 1, '管理员'); } catch (Throwable) { $invalidRejected = true; }
$check('非法任务状态被拒绝', $invalidRejected);

$page = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-tasks.php');
$tabs = (string) file_get_contents(PLATFORM_PATH . '/views/components/issue-tabs.php');
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$header = CuiHeader::render('', 'tasks');
$sidebar = CuiSidebar::groups('buyer');
$sidebarLabels = [];
foreach ($sidebar as $group) { foreach ($group['items'] as $item) { $sidebarLabels[$item['key']] = $item['label']; } }
$check('任务中心页面存在聚合与筛选', str_contains($page, 'TaskCenterService') && str_contains($page, '按角色') && str_contains($page, '全站任务明细') && str_contains($page, '按职能') && str_contains($page, '按人员'));
$searchbarPos = strpos($page, "echo '<div class=\"task-center-searchbar\">");
$check('任务中心搜索条紧跟页面标题且管理提示隐藏', str_contains($page, 'task-center-searchbar') && str_contains($page, "CuiSectionSearch::render('tasks'") && !str_contains($page, '任务搜索引擎') && !str_contains($page, 'task-center-demo') && !str_contains($page, 'task-center-intro') && !str_contains($page, '全站任务视图') && !str_contains($page, '演示快照') && $searchbarPos !== false);
$check('任务中心管理说明已隐藏', !str_contains($page, '一个人、一件事、一个来源都能找到') && !str_contains($page, "'subtitle' => '把全站任务计划"));
$check('任务中心搜索条与页面栅格对齐', !str_contains($page, 'max-width:820px') && str_contains($page, '.task-center-searchbar .section-search{width:100%') && str_contains($page, '.task-center .kpis{grid-template-columns:repeat(5'));
$check('KPI 卡片可点击筛选任务', str_contains($page, 'kpi-link') && str_contains($page, "state' => 'open") && str_contains($page, "due' => 'overdue") && str_contains($page, "assigned' => '1") && str_contains($page, 'id="task-groups"') && str_contains($page, 'aria-current="page"'));
$check('任务看板默认折叠且可展开/隐藏', str_contains($page, 'class="task-board"') && str_contains($page, 'id="taskBoard"') && str_contains($page, '$boardOpen') && str_contains($page, '#taskBoard') && str_contains($page, 'data-task-board-close') && str_contains($page, '任务看板'));
$check('任务中心逾期状态高亮', str_contains($page, 'task-center-status-overdue') && str_contains($page, 'task-overdue') && str_contains($page, "item['overdue']"));
$detail = (string) file_get_contents(PLATFORM_PATH . '/views/pages/task-center-detail.php');
$editPage = (string) file_get_contents(PLATFORM_PATH . '/views/pages/task-center-edit.php');
$check('任务详情页保留 Trace 与编辑入口', str_contains($detail, 'name="action" value="add_trace"') && str_contains($detail, '<video controls') && str_contains($detail, 'type="file" name="media[]"') && str_contains($detail, '/task-center/task/edit?'));
$check('任务详情页已移除两条编辑横条', !str_contains($detail, 'id="taskEdit"') && !str_contains($detail, 'id="taskInfo"') && !str_contains($detail, 'name="action" value="update"'));
$check('编辑任务独立页包含全部字段与返回/关闭', str_contains($editPage, 'name="action" value="update"') && str_contains($editPage, 'name="page" value="edit"') && str_contains($editPage, 'name="role"') && str_contains($editPage, 'name="function"') && str_contains($editPage, 'name="project"') && str_contains($editPage, 'name="where"') && str_contains($editPage, '保存并返回') && str_contains($editPage, '保存并关闭'));
$check('Trace 成功不弹提示、失败保留错误提示', !str_contains($router, 'Trace 已添加') && str_contains($router, "task_error") && str_contains($router, '任务操作失败'));
$traceTitlePos = strpos($detail, '任务 Trace');
$addTracePos = strpos($detail, '＋ 添加 Trace');
$check('添加 Trace 按钮移动到任务 Trace 标题后', $traceTitlePos !== false && $addTracePos !== false && $addTracePos > $traceTitlePos && str_contains($detail, 'id="traceComposer"'));
$searchPage = (string) file_get_contents(PLATFORM_PATH . '/views/pages/search-all.php');
$sectionSearch = CuiSectionSearch::render('tasks', '李工', '搜索任务 / 人员 / 职能 / 项目 / 来源', '/search/all', '/task-center');
$check('搜索页保留任务中心返回入口', str_contains($searchPage, '返回任务中心') && str_contains($searchPage, '$returnPath') && str_contains($searchPage, 'name="return"'));
$check('任务来源搜索隐藏其它范围标签', str_contains($searchPage, '$fromTaskCenter') && str_contains($searchPage, 'if (!$fromTaskCenter)') && str_contains($searchPage, '搜全站') && str_contains($searchPage, '没有找到匹配任务'));
$check('任务搜索框携带返回路径', str_contains($sectionSearch, 'name="return" value="/task-center"') && str_contains($sectionSearch, 'name="scope" value="tasks"'));
$emptySearch = (new TaskCenterService(new PDO('sqlite::memory:'), ['id' => 1, 'role' => 'admin']))->collect(['q' => '李工']);
$check('任务中心可搜索演示人员李工', ($emptySearch['summary']['total'] ?? 0) >= 1);

// 演示模式（未配置 DB）下，任务搜索引擎应回退到演示任务，而不是整页“搜索暂不可用”。
putenv('DB_USER');
putenv('DB_PASS');
putenv('DB_NAME');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/search/all?scope=tasks&q=李采购';
$_SERVER['HTTP_HOST'] = '127.0.0.1:8095';
$_GET = [];
parse_str('scope=tasks&q=李采购', $_GET);
$_SESSION['auth_user'] = ['id' => 1, 'account' => 'admin', 'name' => '管理员', 'role' => 'admin'];
ob_start();
CuiRouter::dispatch();
$demoSearchHtml = (string) ob_get_clean();
$check('演示模式任务搜索可检索人员', str_contains($demoSearchHtml, '任务结果') && str_contains($demoSearchHtml, '李采购'));

// 任务明细可点击进入详情，详情页可返回并保留筛选。
$check('任务明细标题可进入详情', str_contains($page, 'task-title-link') && str_contains($page, '/task-center/task?') && str_contains($page, 'task-row-clickable'));
$check('任务详情/编辑路由已注册', str_contains($router, "'/task-center/task'") && str_contains($router, "'/task-center/task/edit'"));
$_SERVER['REQUEST_URI'] = '/task-center/task?id=demo%3A1&return=%2Fissues%2Ftasks%3Fq%3D%25E6%259D%258E%25E9%2587%2587%25E8%25B4%25AD';
$_GET = [];
parse_str('id=demo:1&return=/issues/tasks?q=%E6%9D%8E%E9%87%87%E8%B4%AD', $_GET);
ob_start();
CuiRouter::dispatch();
$detailHtml = (string) ob_get_clean();
$check('任务详情页可打开演示任务', str_contains($detailHtml, '连接器年度采购需求评审') && str_contains($detailHtml, '返回任务中心') && str_contains($detailHtml, '打开来源页面'));
$check('任务详情返回保留筛选', str_contains($detailHtml, '/issues/tasks?q=李采购'));
$check('主导航问题中心后加入任务中心', str_contains($header, '任务中心') && str_contains($header, '/task-center') && strpos($header, '问题中心') < strpos($header, '任务中心'));
$check('侧栏加入任务中心', ($sidebarLabels['tasks'] ?? '') === '任务中心');
$check('问题中心菜单加入任务中心', str_contains($tabs, '任务中心') && str_contains($tabs, '/issues/tasks') && str_contains($router, "'/issues/tasks'") && str_contains($router, "'/task-center'"));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
