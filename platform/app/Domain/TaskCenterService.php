<?php
declare(strict_types=1);

/**
 * 全站任务中心聚合服务。
 *
 * 数据源：
 * - 平台任务计划 sc_task（角色/负责人/项目/截止/状态）
 * - 研发管理：sc_rnd_final_item / sc_rnd_requirement / sc_rnd_defect / sc_rnd_deliverable
 * - 问题中心：sc_issue（指派/处理人）
 * - legacy task.sql：tasks / sequence / schedule（同库或 TASK_DB_DSN 指定库）
 *
 * 统一规范为：who（人员）/ role（角色）/ function（职能）/ what / when / where / status。
 * 任一源表缺失只跳过该源，不影响其它任务渲染。无数据时提供演示快照，
 * 页面会明确标记“演示数据”。
 */
final class TaskCenterService
{
    public const ROLE_LABELS = [
        'buyer' => '买家', 'seller' => '卖家', 'merchant' => '商家',
        'enterprise' => '企业', 'platform' => '平台', 'rd' => '研发',
        'npi' => 'NPI', 'qc' => '质检', 'finance' => '财务', 'admin' => '管理员',
        'legacy' => '历史任务', 'issue' => '问题中心',
    ];

    public const STATUS_LABELS = [
        'todo' => '待办', 'doing' => '进行中', 'blocked' => '阻塞',
        'review' => '待验收', 'done' => '完成', 'cancelled' => '取消',
        'open' => '待处理', 'triage' => '待分诊', 'in_progress' => '处理中',
        'waiting' => '等待中', 'verifying' => '待验证', 'closed' => '已关闭',
        'draft' => '草稿', 'approved' => '已批准', 'in_dev' => '开发中',
        'verified' => '已验证', 'released' => '已发布', 'rejected' => '已拒绝',
        'active' => '进行中', 'planned' => '已计划', 'create' => '创建',
        'begin' => '开始', 'process' => '处理中', 'error' => '异常',
        'finish' => '完成', 'not_started' => '未开始',
    ];

    private const OPEN = ['todo', 'doing', 'blocked', 'review', 'open', 'triage', 'in_progress', 'waiting', 'verifying', 'draft', 'approved', 'in_dev', 'active', 'planned', 'create', 'begin', 'process', 'error', 'not_started'];

    public function __construct(private readonly PDO $pdo, private readonly ?array $viewer = null)
    {
    }

    /** @param array<string,string> $filters
     *  @return array{items:array<int,array<string,mixed>>,summary:array<string,int>,by_role:array<string,array<string,mixed>>,by_function:array<string,array<string,mixed>>,by_person:array<string,array<string,mixed>>,sources:array<string,int>,demo:bool} */
    public function collect(array $filters = []): array
    {
        $items = $this->rawItems();
        $demo = false;
        if ($items === []) {
            $items = $this->demoItems();
            $demo = true;
        } elseif (!array_filter($items, static fn (array $item): bool => (string) ($item['source'] ?? '') !== 'issue')) {
            // 只有问题数据、没有任务计划/研发/历史任务时，补充角色与职能样例，避免任务中心只剩一个问题列表。
            $items = array_merge($items, $this->demoItems());
            $demo = true;
        }
        $items = $this->visibleItems($items);
        $items = $this->applyFilters($items, $filters);

        $summary = ['total' => count($items), 'open' => 0, 'overdue' => 0, 'unassigned' => 0, 'people' => 0, 'roles' => 0, 'functions' => 0];
        $byRole = [];
        $byFunction = [];
        $byPerson = [];
        $sources = [];
        $today = date('Y-m-d');
        foreach ($items as $item) {
            $status = strtolower((string) ($item['status'] ?? ''));
            $open = in_array($status, self::OPEN, true);
            $due = (string) ($item['due'] ?? '');
            $overdue = $open && $due !== '' && $due < $today;
            if ($open) { $summary['open']++; }
            if ($overdue) { $summary['overdue']++; }
            if (trim((string) ($item['person'] ?? '')) === '') { $summary['unassigned']++; }
            $role = (string) ($item['role'] ?? 'unknown');
            $function = (string) ($item['function'] ?? '未分类');
            $person = trim((string) ($item['person'] ?? '未指派'));
            $source = (string) ($item['source'] ?? 'other');
            $sources[$source] = ($sources[$source] ?? 0) + 1;
            foreach ([['byRole', $role], ['byFunction', $function], ['byPerson', $person]] as [$bucketName, $key]) {
                $bucket =& ${$bucketName};
                $bucket[$key] ??= ['key' => $key, 'total' => 0, 'open' => 0, 'overdue' => 0, 'people' => [], 'roles' => []];
                $bucket[$key]['total']++;
                if ($open) { $bucket[$key]['open']++; }
                if ($overdue) { $bucket[$key]['overdue']++; }
                if ($bucketName === 'by_role') { $bucket[$key]['people'][$person] = true; }
                if ($bucketName === 'by_person') { $bucket[$key]['roles'][$role] = true; }
                unset($bucket);
            }
        }
        $summary['roles'] = count($byRole);
        $summary['functions'] = count($byFunction);
        $summary['people'] = count($byPerson);
        uasort($byRole, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);
        uasort($byFunction, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);
        uasort($byPerson, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);
        foreach ([&$byRole, &$byFunction, &$byPerson] as &$bucket) {
            foreach ($bucket as &$row) {
                $row['people_count'] = count($row['people']);
                $row['roles_count'] = count($row['roles']);
                unset($row['people'], $row['roles']);
            }
            unset($row);
        }
        unset($bucket);
        arsort($sources);

        // 稳定排序：逾期优先、截止日最近、优先级高。
        usort($items, static function (array $a, array $b) use ($today): int {
            $ao = in_array(strtolower((string) ($a['status'] ?? '')), self::OPEN, true) && (string) ($a['due'] ?? '') !== '' && (string) $a['due'] < $today;
            $bo = in_array(strtolower((string) ($b['status'] ?? '')), self::OPEN, true) && (string) ($b['due'] ?? '') !== '' && (string) $b['due'] < $today;
            if ($ao !== $bo) { return $ao ? -1 : 1; }
            $ad = (string) ($a['due'] ?? '9999-12-31');
            $bd = (string) ($b['due'] ?? '9999-12-31');
            if ($ad !== $bd) { return $ad <=> $bd; }
            $pri = ['urgent' => 4, 'p0' => 4, 'high' => 3, 'p1' => 3, 'normal' => 2, 'p2' => 2, 'low' => 1, 'p3' => 1];
            return ($pri[strtolower((string) ($b['priority'] ?? ''))] ?? 0) <=> ($pri[strtolower((string) ($a['priority'] ?? ''))] ?? 0);
        });

        return compact('items', 'summary', 'byRole', 'byFunction', 'byPerson', 'sources', 'demo') + [
            'by_role' => $byRole, 'by_function' => $byFunction, 'by_person' => $byPerson,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function rawItems(): array
    {
        $items = [];
        array_push($items, ...$this->platformTasks());
        array_push($items, ...$this->rndTasks());
        array_push($items, ...$this->issueTasks());
        array_push($items, ...$this->legacyTasks());
        return $items;
    }

    /** @return array<int,array<string,mixed>> */
    private function platformTasks(): array
    {
        $rows = $this->fetch("SELECT id,task_no,title,description,role,owner_user_id,enterprise_id,project_id,priority,status,progress,start_date,due_date,estimate_hours,actual_hours FROM sc_task ORDER BY id DESC LIMIT 500", []);
        $userNames = $this->userNames(array_map(static fn (array $r): int => (int) ($r['owner_user_id'] ?? 0), $rows));
        $projects = $this->projectNames(array_map(static fn (array $r): int => (int) ($r['project_id'] ?? 0), $rows));
        $items = [];
        foreach ($rows as $row) {
            $ownerId = (int) ($row['owner_user_id'] ?? 0);
            $projectId = (int) ($row['project_id'] ?? 0);
            $role = (string) ($row['role'] ?? 'platform');
            $person = $ownerId > 0 ? ($userNames[$ownerId] ?? ('#' . $ownerId)) : '';
            $items[] = $this->item([
                'id' => 'task:' . (int) $row['id'],
                'source' => 'task',
                'source_label' => '任务计划',
                'title' => (string) ($row['title'] ?? ''),
                'what' => trim((string) ($row['title'] ?? '') . ' ' . (string) ($row['description'] ?? '')),
                'role' => $role,
                'function' => '任务执行',
                'person' => $person,
                'person_id' => $ownerId,
                'project' => $projectId > 0 ? ($projects[$projectId] ?? ('项目 #' . $projectId)) : '',
                'status' => (string) ($row['status'] ?? 'todo'),
                'priority' => (string) ($row['priority'] ?? 'normal'),
                'due' => (string) ($row['due_date'] ?? ''),
                'start' => (string) ($row['start_date'] ?? ''),
                'where' => $projectId > 0 ? ($projects[$projectId] ?? ('项目 #' . $projectId)) : '',
                'url' => $projectId > 0 ? '/tasks?project_id=' . $projectId : '/tasks',
            ]);
        }
        return $items;
    }

    /** @return array<int,array<string,mixed>> */
    private function rndTasks(): array
    {
        $items = [];
        $programs = [];
        foreach ($this->fetch('SELECT id,program_no,name FROM sc_rnd_program', []) as $row) {
            $programs[(int) $row['id']] = (string) ($row['name'] ?? $row['program_no'] ?? '');
        }
        foreach ($this->fetch("SELECT id,program_id,stage,item_no,name,owner_discipline,status,owner,due_date,evidence_ref FROM sc_rnd_final_item ORDER BY id DESC LIMIT 300", []) as $row) {
            $programId = (int) ($row['program_id'] ?? 0);
            $discipline = strtoupper((string) ($row['owner_discipline'] ?? 'R&D'));
            $items[] = $this->item([
                'id' => 'rnd-final:' . (int) $row['id'], 'source' => 'rnd_final_item', 'source_label' => '研发 Final Item',
                'title' => (string) ($row['name'] ?? ''), 'what' => (string) ($row['name'] ?? ''),
                'role' => 'rd', 'function' => $discipline !== '' ? $discipline : '研发', 'person' => (string) ($row['owner'] ?? ''),
                'project' => $programs[$programId] ?? ('程序 #' . $programId), 'where' => (string) ($row['stage'] ?? ''),
                'status' => (string) ($row['status'] ?? 'not_started'), 'priority' => 'normal',
                'due' => (string) ($row['due_date'] ?? ''), 'url' => '/rnd/final-items?q=' . rawurlencode((string) ($row['name'] ?? '')),
            ]);
        }
        foreach ($this->fetch("SELECT id,project_id,req_no,title,description,priority,status,owner,due_date FROM sc_rnd_requirement ORDER BY id DESC LIMIT 300", []) as $row) {
            $projectId = (int) ($row['project_id'] ?? 0);
            $items[] = $this->item([
                'id' => 'rnd-requirement:' . (int) $row['id'], 'source' => 'rnd_requirement', 'source_label' => '研发需求',
                'title' => (string) ($row['title'] ?? ''), 'what' => trim((string) ($row['title'] ?? '') . ' ' . (string) ($row['description'] ?? '')),
                'role' => 'rd', 'function' => '需求', 'person' => (string) ($row['owner'] ?? ''),
                'project' => '项目 #' . $projectId, 'where' => '需求池',
                'status' => (string) ($row['status'] ?? 'draft'), 'priority' => (string) ($row['priority'] ?? 'p2'),
                'due' => (string) ($row['due_date'] ?? ''), 'url' => '/rnd/requirements?q=' . rawurlencode((string) ($row['req_no'] ?? '')),
            ]);
        }
        foreach ($this->fetch("SELECT id,project_id,defect_no,title,description,severity,status,owner FROM sc_rnd_defect ORDER BY id DESC LIMIT 300", []) as $row) {
            $projectId = (int) ($row['project_id'] ?? 0);
            $items[] = $this->item([
                'id' => 'rnd-defect:' . (int) $row['id'], 'source' => 'rnd_defect', 'source_label' => '研发缺陷',
                'title' => (string) ($row['title'] ?? ''), 'what' => trim((string) ($row['title'] ?? '') . ' ' . (string) ($row['description'] ?? '')),
                'role' => 'rd', 'function' => '缺陷', 'person' => (string) ($row['owner'] ?? ''),
                'project' => '项目 #' . $projectId, 'where' => '缺陷管理',
                'status' => (string) ($row['status'] ?? 'open'), 'priority' => (string) ($row['severity'] ?? 'major'),
                'due' => '', 'url' => '/rnd/defects?q=' . rawurlencode((string) ($row['defect_no'] ?? '')),
            ]);
        }
        foreach ($this->fetch("SELECT id,program_id,phase,discipline,name,status,owner,due_date FROM sc_rnd_deliverable ORDER BY id DESC LIMIT 300", []) as $row) {
            $programId = (int) ($row['program_id'] ?? 0);
            $discipline = strtoupper((string) ($row['discipline'] ?? 'R&D'));
            $items[] = $this->item([
                'id' => 'rnd-deliverable:' . (int) $row['id'], 'source' => 'rnd_deliverable', 'source_label' => '研发交付物',
                'title' => (string) ($row['name'] ?? ''), 'what' => (string) ($row['name'] ?? ''),
                'role' => 'rd', 'function' => $discipline, 'person' => (string) ($row['owner'] ?? ''),
                'project' => $programs[$programId] ?? ('程序 #' . $programId), 'where' => (string) ($row['phase'] ?? ''),
                'status' => (string) ($row['status'] ?? 'draft'), 'priority' => 'normal',
                'due' => (string) ($row['due_date'] ?? ''), 'url' => '/rnd/programs/' . $programId,
            ]);
        }
        return $items;
    }

    /** @return array<int,array<string,mixed>> */
    private function issueTasks(): array
    {
        $rows = $this->fetch("SELECT id,issue_no,title,description,assignee_user_id,reporter_user_id,reporter_role,priority,severity,state,status_code,sla_due_at,source_ref_type,source_ref_id FROM sc_issue ORDER BY id DESC LIMIT 300", []);
        $userNames = $this->userNames(array_merge(
            array_map(static fn (array $r): int => (int) ($r['assignee_user_id'] ?? 0), $rows),
            array_map(static fn (array $r): int => (int) ($r['reporter_user_id'] ?? 0), $rows)
        ));
        $items = [];
        foreach ($rows as $row) {
            $assignee = (int) ($row['assignee_user_id'] ?? 0);
            $reporter = (int) ($row['reporter_user_id'] ?? 0);
            $personId = $assignee > 0 ? $assignee : $reporter;
            $items[] = $this->item([
                'id' => 'issue:' . (int) $row['id'], 'source' => 'issue', 'source_label' => '问题中心',
                'title' => (string) ($row['issue_no'] ?? '') . ' ' . (string) ($row['title'] ?? ''),
                'what' => (string) ($row['title'] ?? ''), 'role' => 'issue', 'function' => '问题处理',
                'person' => $personId > 0 ? ($userNames[$personId] ?? ('#' . $personId)) : '', 'person_id' => $personId,
                'project' => trim((string) ($row['source_ref_type'] ?? '') . ' ' . (string) ($row['source_ref_id'] ?? '')),
                'where' => '问题中心', 'status' => (string) (($row['state'] ?? '') ?: ($row['status_code'] ?? 'open')),
                'priority' => (string) (($row['severity'] ?? '') ?: ($row['priority'] ?? 'normal')),
                'due' => substr((string) ($row['sla_due_at'] ?? ''), 0, 10),
                'url' => '/issues/' . (int) $row['id'],
            ]);
        }
        return $items;
    }

    /** @return array<int,array<string,mixed>> */
    private function legacyTasks(): array
    {
        $items = [];
        $sources = [$this->pdo];
        $dsn = trim((string) getenv('TASK_DB_DSN'));
        if ($dsn !== '') {
            try {
                $sources[] = new PDO($dsn, (string) getenv('TASK_DB_USER'), (string) getenv('TASK_DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            } catch (Throwable) {
                // 外部 task 库不可用时继续使用当前库。
            }
        }
        foreach ($sources as $pdo) {
            try {
                foreach ($pdo->query('SELECT idtake,uuid,content,owner,sponsor,start,end,remark FROM tasks ORDER BY idtake DESC LIMIT 300')?->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $items[] = $this->item([
                        'id' => 'legacy-task:' . (string) ($row['uuid'] ?? $row['idtake']), 'source' => 'legacy_task', 'source_label' => 'task.sql tasks',
                        'title' => (string) ($row['content'] ?? ''), 'what' => (string) ($row['content'] ?? ''),
                        'role' => 'legacy', 'function' => '任务', 'person' => (string) (($row['owner'] ?? '') ?: ($row['sponsor'] ?? '')),
                        'where' => (string) ($row['where'] ?? ''), 'status' => (string) (($row['end'] ?? '') !== '' && strtotime((string) $row['end']) < time() ? 'finish' : 'begin'),
                        'priority' => 'normal', 'start' => (string) ($row['start'] ?? ''), 'due' => substr((string) ($row['end'] ?? ''), 0, 10),
                        'url' => '/issues/tasks?source=legacy_task',
                    ]);
                }
            } catch (Throwable) { /* table absent */ }
            try {
                foreach ($pdo->query('SELECT uuid,name,depend,manpower,owner,money,time_cost,delay,priority,start,end,status,region,remark FROM sequence ORDER BY start DESC LIMIT 300')?->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $items[] = $this->item([
                        'id' => 'legacy-sequence:' . (string) ($row['uuid'] ?? ''), 'source' => 'legacy_sequence', 'source_label' => 'task.sql sequence',
                        'title' => (string) ($row['name'] ?? ''), 'what' => (string) ($row['name'] ?? ''),
                        'role' => 'legacy', 'function' => '任务序列', 'person' => (string) ($row['owner'] ?? ''),
                        'where' => (string) ($row['region'] ?? ''), 'status' => (string) ($row['status'] ?? 'create'),
                        'priority' => (string) ($row['priority'] ?? 'normal'), 'start' => (string) ($row['start'] ?? ''), 'due' => substr((string) ($row['end'] ?? ''), 0, 10),
                        'url' => '/issues/tasks?source=legacy_sequence',
                    ]);
                }
            } catch (Throwable) { /* table absent */ }
            try {
                foreach ($pdo->query('SELECT idschedule,taskid,uuid,`when`,who,what,`where`,remark FROM schedule ORDER BY `when` DESC LIMIT 300')?->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $items[] = $this->item([
                        'id' => 'legacy-schedule:' . (string) ($row['uuid'] ?? $row['idschedule']), 'source' => 'legacy_schedule', 'source_label' => 'task.sql schedule',
                        'title' => (string) ($row['what'] ?? ''), 'what' => (string) ($row['what'] ?? ''),
                        'role' => 'legacy', 'function' => '5W2H 排程', 'person' => (string) ($row['who'] ?? ''),
                        'where' => (string) ($row['where'] ?? ''), 'status' => 'begin', 'priority' => 'normal',
                        'start' => '', 'due' => substr((string) ($row['when'] ?? ''), 0, 10),
                        'url' => '/issues/tasks?source=legacy_schedule',
                    ]);
                }
            } catch (Throwable) { /* table absent */ }
            if ($items !== []) { break; }
        }
        return $items;
    }

    /** @return array<int,array<string,mixed>> */
    private function demoItems(): array
    {
        $defs = [
            ['buyer', '采购', '李采购', '连接器年度采购需求评审', 'todo', 'urgent', '2026-12-01', '/demands'],
            ['seller', '销售', '华强北01', '连接器报价与交期确认', 'doing', 'high', '2026-12-02', '/seller/orders'],
            ['merchant', '商家运营', '商户运营', '店铺资质与商品信息完善', 'review', 'normal', '2026-12-05', '/merchant'],
            ['enterprise', '企业采购', '企业采购', '企业采购订单审批', 'doing', 'high', '2026-12-03', '/enterprise'],
            ['rd', 'EE', '陈工', '研发 Final Item 技术规格证据', 'todo', 'high', '2026-12-06', '/rnd/final-items'],
            ['rd', 'ME', '李工', '结构件尺寸与公差确认', 'doing', 'normal', '2026-12-08', '/rnd/programs'],
            ['npi', '项目管理', '周工', 'NPI 样机阶段门评审', 'review', 'urgent', '2026-12-04', '/laptop-npi'],
            ['qc', '质量', '王质检', '批次外观与功能检验', 'open', 'high', '2026-12-02', '/quality/analytics'],
            ['finance', '财务', '陈财务', '研发费用与结算对账', 'todo', 'normal', '2026-12-10', '/finance'],
            ['platform', '平台运营', '平台运营', '全站任务与 SLA 巡检', 'doing', 'normal', '2026-12-07', '/issues'],
            ['issue', '问题处理', '客服组', 'P1 问题跟踪与闭环', 'in_progress', 'urgent', '2026-12-01', '/issues'],
        ];
        $items = [];
        foreach ($defs as $i => [$role, $function, $person, $title, $status, $priority, $due, $url]) {
            $items[] = $this->item([
                'id' => 'demo:' . ($i + 1), 'source' => 'demo', 'source_label' => '演示数据',
                'title' => $title, 'what' => $title, 'role' => $role, 'function' => $function, 'person' => $person,
                'project' => '任务中心演示项目', 'where' => '全站', 'status' => $status,
                'priority' => $priority, 'due' => $due, 'url' => $url, 'demo' => true,
            ]);
        }
        return $items;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function item(array $row): array
    {
        $role = (string) ($row['role'] ?? 'unknown');
        $status = (string) ($row['status'] ?? 'todo');
        $row['role_label'] = self::ROLE_LABELS[$role] ?? $role;
        $row['status_label'] = self::STATUS_LABELS[strtolower($status)] ?? $status;
        $row['person'] = trim((string) ($row['person'] ?? ''));
        $row['person_id'] = (int) ($row['person_id'] ?? 0);
        $row['function'] = trim((string) ($row['function'] ?? '')) ?: '未分类';
        $row['due'] = (string) ($row['due'] ?? '');
        $row['start'] = (string) ($row['start'] ?? '');
        $row['project'] = (string) ($row['project'] ?? '');
        $row['where'] = (string) ($row['where'] ?? '');
        $row['priority'] = (string) ($row['priority'] ?? 'normal');
        $row['demo'] = (bool) ($row['demo'] ?? false);
        return $row;
    }

    /** @param array<int,array<string,mixed>> $items @return array<int,array<string,mixed>> */
    private function visibleItems(array $items): array
    {
        $role = strtolower((string) ($this->viewer['role'] ?? ''));
        $uid = (int) ($this->viewer['id'] ?? 0);
        if ($role === 'admin' || $role === '') { return $items; }
        return array_values(array_filter($items, static function (array $item) use ($role, $uid): bool {
            if ((string) $item['role'] === $role) { return true; }
            if ($uid > 0 && (int) ($item['person_id'] ?? 0) === $uid) { return true; }
            return false;
        }));
    }

    /** @param array<int,array<string,mixed>> $items @param array<string,string> $filters @return array<int,array<string,mixed>> */
    private function applyFilters(array $items, array $filters): array
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $source = trim((string) ($filters['source'] ?? ''));
        $role = trim((string) ($filters['role'] ?? ''));
        $function = trim((string) ($filters['function'] ?? ''));
        $person = trim((string) ($filters['person'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $due = trim((string) ($filters['due'] ?? ''));
        $today = date('Y-m-d');
        $week = date('Y-m-d', strtotime('+7 days'));
        $open = static fn (array $item): bool => in_array(strtolower((string) ($item['status'] ?? '')), self::OPEN, true);
        return array_values(array_filter($items, static function (array $item) use ($q, $source, $role, $function, $person, $status, $due, $today, $week, $open): bool {
            if ($source !== '' && (string) ($item['source'] ?? '') !== $source) { return false; }
            if ($role !== '' && (string) ($item['role'] ?? '') !== $role) { return false; }
            if ($function !== '' && (string) ($item['function'] ?? '') !== $function) { return false; }
            if ($person !== '' && (string) ($item['person'] ?? '') !== $person) { return false; }
            if ($status !== '' && (string) ($item['status'] ?? '') !== $status) { return false; }
            if ($due === 'overdue') { return $open($item) && (string) ($item['due'] ?? '') !== '' && (string) $item['due'] < $today; }
            if ($due === 'today') { return (string) ($item['due'] ?? '') === $today; }
            if ($due === 'week') { return (string) ($item['due'] ?? '') !== '' && (string) $item['due'] <= $week; }
            if ($q !== '') {
                $needles = array_values(array_filter(preg_split('/\s+/u', mb_strtolower($q, 'UTF-8')) ?: [], static fn (string $part): bool => $part !== ''));
                $hay = mb_strtolower(implode(' ', [
                    (string) ($item['title'] ?? ''), (string) ($item['what'] ?? ''),
                    (string) ($item['person'] ?? ''), (string) ($item['project'] ?? ''),
                    (string) ($item['function'] ?? ''), (string) ($item['role'] ?? ''),
                    (string) ($item['role_label'] ?? ''), (string) ($item['status_label'] ?? ''),
                    (string) ($item['source'] ?? ''), (string) ($item['source_label'] ?? ''),
                    (string) ($item['where'] ?? ''), (string) ($item['priority'] ?? ''),
                    (string) ($item['due'] ?? ''),
                ]), 'UTF-8');
                foreach ($needles as $needle) {
                    if (!str_contains($hay, $needle)) { return false; }
                }
            }
            return true;
        }));
    }

    /** @return array<int,array<string,mixed>> */
    private function fetch(string $sql, array $params): array
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return [];
        }
    }

    /** @param array<int,int> $ids @return array<int,string> */
    private function userNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        if ($ids === []) { return []; }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $out = [];
        try {
            $stmt = $this->pdo->prepare('SELECT id,display_name FROM `user` WHERE id IN (' . $placeholders . ')');
            $stmt->execute($ids);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out[(int) $row['id']] = (string) ($row['display_name'] ?? ('#' . (int) $row['id']));
            }
        } catch (Throwable) { /* schema downgrade */ }
        return $out;
    }

    /** @param array<int,int> $ids @return array<int,string> */
    private function projectNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        if ($ids === []) { return []; }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $out = [];
        try {
            $stmt = $this->pdo->prepare('SELECT id,name FROM sc_project WHERE id IN (' . $placeholders . ')');
            $stmt->execute($ids);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out[(int) $row['id']] = (string) ($row['name'] ?? ('项目 #' . (int) $row['id']));
            }
        } catch (Throwable) { /* optional */ }
        return $out;
    }
}
