<?php
declare(strict_types=1);

/**
 * 问题中心 · 任务中心。
 *
 * 将全站任务计划、研发交付、问题处理、历史 task.sql 五 W 事务，
 * 按角色 / 职能 / 人员统一盘点；管理员看全站，其他用户看自己角色与本人。
 */
$viewer = Auth::user();
$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'source' => trim((string) ($_GET['source'] ?? '')),
    'role' => trim((string) ($_GET['role'] ?? '')),
    'function' => trim((string) ($_GET['function'] ?? '')),
    'person' => trim((string) ($_GET['person'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? '')),
    'due' => trim((string) ($_GET['due'] ?? '')),
    'state' => trim((string) ($_GET['state'] ?? '')),
    'assigned' => trim((string) ($_GET['assigned'] ?? '')),
];
$boardOpen = (string) ($_GET['board'] ?? '') === '1';
$data = [
    'items' => [], 'summary' => ['total' => 0, 'open' => 0, 'overdue' => 0, 'unassigned' => 0, 'people' => 0, 'roles' => 0, 'functions' => 0],
    'by_role' => [], 'by_function' => [], 'by_person' => [], 'sources' => [], 'demo' => false,
];
if (Database::configured()) {
    try {
        $data = (new TaskCenterService(Database::pdo(), $viewer))->collect($filters);
    } catch (Throwable $e) {
        AppLog::warning(__FILE__, $e);
    }
} else {
    try {
        $data = (new TaskCenterService(new PDO('sqlite::memory:'), $viewer))->collect($filters);
    } catch (Throwable) {
        // keep empty state
    }
}
$summary = $data['summary'];
$isAdmin = (string) (Auth::role()) === 'admin';
$roleOptions = TaskCenterService::ROLE_LABELS;
$statusOptions = TaskCenterService::STATUS_LABELS;

echo '<style>
.task-center{display:flex;flex-direction:column;gap:13px}
.task-center-intro{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:14px 16px;border:1px solid #e5e5ea;border-radius:16px;background:linear-gradient(120deg,#fff,#f7fbff)}
.task-center-intro b{display:block;font-size:14px;color:#1d1d1f}
.task-center-intro p{margin:4px 0 0;color:#6e6e73;font-size:11.5px;line-height:1.65}
.task-center-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
.task-center-card{background:#fff;border:1px solid #e5e5ea;border-radius:15px;padding:14px;min-width:0}
.task-center-card h2{margin:0 0 3px;font-size:15px}
.task-center-card p{margin:0 0 10px;color:#6e6e73;font-size:11px}
.task-center-card table{width:100%;border-collapse:collapse;font-size:11.5px}
.task-center-card th,.task-center-card td{padding:7px 5px;border-top:1px solid #f0f2f5;text-align:left;vertical-align:middle}
.task-center-card th{color:#6e6e73;font-size:10px;text-transform:uppercase;letter-spacing:.04em;border-top:0}
.task-center-card td b{color:#1d1d1f}
.task-center-card td .muted{color:#94a3b8;font-size:10px}
.task-center-card tr:hover td{background:#f8fbff}
.task-center-card a{color:#0066cc;font-weight:700}
.task-center-sources{display:flex;gap:6px;flex-wrap:wrap}
.task-center-sources .chip{font-size:10.5px;padding:4px 9px}
.task-center-table .task-title{font-weight:700;color:#1d1d1f}
.task-center-table .task-title a{color:inherit;text-decoration:none;border-bottom:1px dashed transparent}
.task-center-table .task-title a:hover,.task-center-table .task-title a:focus-visible{color:#0066cc;border-bottom-color:currentColor;text-decoration:none}
.task-center-table .task-open{font-weight:700;white-space:nowrap}
.task-center-table tbody tr.task-row-clickable{cursor:pointer}
.task-center-table .task-sub{display:block;color:#94a3b8;font-size:10px;margin-top:2px;max-width:340px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.task-center-table .task-person{font-weight:700;color:#334155}
.task-center-table .task-role{display:inline-block;margin-top:3px;font-size:10px;color:#64748b}
.task-center-status-overdue{display:inline-flex;margin-left:5px;padding:1px 6px;border-radius:999px;background:#fee2e2;color:#b91c1c;font-size:9.5px;font-weight:800;vertical-align:middle}
.task-center-table .task-overdue{color:#dc2626;font-weight:800}
.task-progress-mini{display:flex;align-items:center;gap:5px;margin-top:5px;min-width:76px;color:#94a3b8;font-size:9.5px}
.task-progress-mini .bar{height:5px;border-radius:999px;background:#eef2f7;flex:1;overflow:hidden}
.task-progress-mini .bar i{display:block;height:100%;border-radius:999px;background:#0071e3}
.task-center-empty{padding:20px;text-align:center;border:1px dashed #cbd5e1;border-radius:12px;color:#6e6e73;background:#f8fafc}
.task-center .cat-filter{display:grid;grid-template-columns:minmax(220px,2fr) repeat(3,minmax(118px,1fr)) minmax(140px,1.3fr) repeat(2,minmax(126px,1fr)) auto;align-items:end;gap:8px;padding:10px 12px;margin:0;background:#fff;border:1px solid #e5e5ea;border-radius:12px}
.task-center .cat-filter .filter-group{display:flex;flex-direction:column;gap:4px;min-width:0}
.task-center .cat-filter .filter-group label{font-size:10px;color:#64748b;font-weight:700}
.task-center .cat-filter .filter-group:first-child{flex:none;min-width:0}
.task-center .cat-filter .input{min-height:34px;width:100%;box-sizing:border-box}
.task-center .cat-filter .filter-actions{display:flex;align-items:center;gap:6px;align-self:end;white-space:nowrap;padding-bottom:1px}
.task-center .kpis{grid-template-columns:repeat(5,minmax(0,1fr))}
.task-center .kpi-link{display:block;color:inherit;text-decoration:none;transition:border-color .15s,box-shadow .15s,transform .15s}
.task-center .kpi-link:hover{border-color:#93c5fd;box-shadow:0 5px 16px rgba(15,23,42,.07);transform:translateY(-1px);text-decoration:none}
.task-center .kpi-link.is-active{border-color:#0071e3;background:#f0f7ff;box-shadow:0 0 0 1px #0071e3 inset}
.task-center .kpi-link:focus-visible{outline:3px solid rgba(0,113,227,.35);outline-offset:2px}
.task-center .kpi-link .kpi-hint{display:block;font-size:9.5px;color:#94a3b8;margin-top:2px}
.task-center .kpi-link.is-active .kpi-hint{color:#0066cc}
#task-groups{scroll-margin-top:88px}
.task-board{background:#fff;border:1px solid #e5e5ea;border-radius:12px;overflow:hidden}
.task-board>summary{list-style:none;cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:11px 14px;background:#f8fbff;transition:background .15s}
.task-board>summary::-webkit-details-marker{display:none}
.task-board>summary:hover{background:#f0f7ff}
.task-board-toggle-copy{display:flex;align-items:center;gap:8px;min-width:0}
.task-board-toggle-copy b{font-size:13px;color:#1e293b}
.task-board-toggle-copy small{font-size:10px;color:#94a3b8}
.task-board-caret{display:inline-flex;align-items:center;gap:5px;color:#0066cc;font-size:10.5px;font-weight:700;white-space:nowrap}
.task-board-caret:after{content:"▾";font-size:13px;line-height:1;transition:transform .15s}
.task-board[open] .task-board-caret:after{transform:rotate(180deg)}
.task-board-body{padding:12px 14px 14px;border-top:1px solid #eef2f7}
.task-board-toolbar{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin:0 0 9px;color:#94a3b8;font-size:10.5px}
.task-board-toolbar .btn{min-height:28px;font-size:10.5px}
.task-board .task-center-grid{margin:0}
.task-center .task-center-demo{border:1px solid #fde68a;background:#fffbeb;color:#92400e;border-radius:10px;padding:9px 12px;font-size:11.5px}
.task-center-searchbar{width:100%;padding:0}
.task-center-searchbar .section-search{width:100%;max-width:none;box-sizing:border-box;margin:0;background:#fff;border:1px solid #e5e5ea;border-radius:10px;padding:7px 9px;box-shadow:0 1px 2px rgba(15,23,42,.025)}
.task-center-searchbar .section-search .input{min-height:36px}
.task-center-searchbar .section-search .btn{min-height:36px}
@media(max-width:1180px){.task-center .cat-filter{grid-template-columns:minmax(200px,1.6fr) repeat(2,minmax(130px,1fr))}.task-center .cat-filter .filter-actions{grid-column:1/-1;justify-content:flex-end}.task-center .kpis{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:980px){.task-center-grid{grid-template-columns:1fr}.task-center-table .table-wrap{overflow:auto}.task-center .cat-filter{grid-template-columns:repeat(2,minmax(0,1fr))}.task-center .cat-filter .filter-actions{grid-column:1/-1}.task-center .kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:520px){.task-center .cat-filter{grid-template-columns:1fr}.task-center .cat-filter .filter-actions{grid-column:auto}.task-center-searchbar .section-search{flex-wrap:wrap}.task-center-searchbar .section-search .input{flex:1 1 0;width:auto;min-width:0;order:0}.task-center-searchbar .section-search .btn{flex:1 1 100%;order:0;width:100%}}
</style>';

$taskCenterPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/issues/tasks', PHP_URL_PATH) ?: '/issues/tasks');
$taskCenterTopLevel = str_starts_with($taskCenterPath, '/task-center');
$taskCenterBase = $taskCenterTopLevel ? '/task-center' : '/issues/tasks';
$taskCenterReturn = $taskCenterBase;
$taskCenterQuery = trim((string) ($_SERVER['QUERY_STRING'] ?? ''));
if ($taskCenterQuery !== '') { $taskCenterReturn .= '?' . $taskCenterQuery; }
echo $taskCenterTopLevel
    ? CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '任务中心']])
    : CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '问题中心', 'href' => '/issues'], ['label' => '任务中心']]);
echo CuiPageHeader::render([
    'title' => '任务中心',
    'subtitle' => '把全站任务计划、研发交付、问题处理和历史 task.sql 五 W 事务，按角色、职能、人员统一梳理；一个人、一件事、一个来源都能找到。',
    'actions' => [
        CuiButton::render(['label' => '任务计划', 'icon' => 'list', 'href' => '/tasks']),
        CuiButton::render(['label' => '研发集成', 'icon' => 'settings', 'href' => '/rnd/integration']),
        CuiButton::render(['label' => '问题中心', 'icon' => 'alert', 'href' => '/issues']),
    ],
]);

echo '<div class="task-center">';
echo '<div class="task-center-searchbar">' . CuiSectionSearch::render('tasks', $filters['q'], '搜索任务 / 人员 / 职能 / 项目 / 来源', '/search/all', $taskCenterReturn) . '</div>';
if (!empty($data['demo'])) {
    echo '<div class="task-center-demo">当前任务计划 / 研发 / 历史任务源较少，页面已加入角色与职能演示快照；接入真实任务、研发或问题数据后会自动替换为实时任务。</div>';
}
echo '<div class="task-center-intro"><div><b>' . ($isAdmin ? '全站任务视图' : '我的任务视图') . '</b><p>' . ($isAdmin ? '管理员视角汇聚所有角色、职能和人员；可使用来源、角色、职能、人员、截止筛选聚焦。' : '仅展示与当前角色或本人相关的任务；管理员可查看全站。') . '</p></div><div class="task-center-sources">';
foreach ((array) $data['sources'] as $source => $count) {
    echo '<a class="chip" href="' . Cui::url($taskCenterBase . '?' . http_build_query(['source' => $source])) . '">' . CuiHtml::e((string) $source) . ' · ' . (int) $count . '</a>';
}
echo '</div></div>';

echo '<form method="get" action="' . Cui::url($taskCenterBase) . '" class="cat-filter">';
if ($filters['state'] !== '') { echo '<input type="hidden" name="state" value="' . CuiHtml::e($filters['state']) . '">'; }
if ($filters['assigned'] !== '') { echo '<input type="hidden" name="assigned" value="' . CuiHtml::e($filters['assigned']) . '">'; }
if ($boardOpen) { echo '<input type="hidden" name="board" value="1">'; }
echo '<div class="filter-group"><label for="task-center-q">搜索</label><input id="task-center-q" class="input" name="q" value="' . CuiHtml::e($filters['q']) . '" placeholder="任务 / 项目 / 人员 / 职能"></div>';
echo '<div class="filter-group"><label for="task-center-source">来源</label><select id="task-center-source" class="input" name="source"><option value="">全部来源</option>';
foreach ((array) $data['sources'] as $source => $count) { echo '<option value="' . CuiHtml::e((string) $source) . '"' . ($filters['source'] === (string) $source ? ' selected' : '') . '>' . CuiHtml::e((string) $source) . ' (' . (int) $count . ')</option>'; }
echo '</select></div>';
echo '<div class="filter-group"><label for="task-center-role">角色</label><select id="task-center-role" class="input" name="role"><option value="">全部角色</option>';
foreach ($roleOptions as $key => $label) { echo '<option value="' . CuiHtml::e($key) . '"' . ($filters['role'] === $key ? ' selected' : '') . '>' . CuiHtml::e($label) . '</option>'; }
echo '</select></div>';
echo '<div class="filter-group"><label for="task-center-function">职能</label><input id="task-center-function" class="input" name="function" value="' . CuiHtml::e($filters['function']) . '" placeholder="如 EE / 采购 / 财务"></div>';
echo '<div class="filter-group"><label for="task-center-person">人员</label><input id="task-center-person" class="input" name="person" value="' . CuiHtml::e($filters['person']) . '" placeholder="负责人"></div>';
echo '<div class="filter-group"><label for="task-center-due">截止</label><select id="task-center-due" class="input" name="due"><option value="">全部</option><option value="overdue"' . ($filters['due'] === 'overdue' ? ' selected' : '') . '>已逾期</option><option value="today"' . ($filters['due'] === 'today' ? ' selected' : '') . '>今天到期</option><option value="week"' . ($filters['due'] === 'week' ? ' selected' : '') . '>未来 7 天</option></select></div>';
echo '<div class="filter-group"><label for="task-center-status">状态</label><select id="task-center-status" class="input" name="status"><option value="">全部状态</option>';
foreach ($statusOptions as $key => $label) { echo '<option value="' . CuiHtml::e($key) . '"' . ($filters['status'] === $key ? ' selected' : '') . '>' . CuiHtml::e($label) . '</option>'; }
echo '</select></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '筛选', 'variant' => 'primary', 'type' => 'submit']) . '<a class="btn" href="' . Cui::url($taskCenterBase) . '">重置</a></div>';
echo '</form>';

$taskCenterFiltersActive = $filters['q'] === '' && $filters['source'] === '' && $filters['role'] === '' && $filters['function'] === '' && $filters['person'] === '' && $filters['status'] === '' && $filters['due'] === '' && $filters['state'] === '' && $filters['assigned'] === '';
$kpiHref = static function (array $extra) use ($taskCenterBase, $filters): string {
    $params = [];
    foreach (['q', 'source', 'role', 'function', 'person'] as $key) {
        if (($filters[$key] ?? '') !== '') { $params[$key] = $filters[$key]; }
    }
    foreach ($extra as $key => $value) {
        if ($value === '') { unset($params[$key]); } else { $params[$key] = $value; }
    }
    return $taskCenterBase . ($params === [] ? '' : '?' . http_build_query($params));
};
$kpiCard = static function (string $value, string $label, string $trend, string $href, bool $active, string $hint = ''): string {
    return '<a class="kpi kpi-link' . ($active ? ' is-active' : '') . '" href="' . Cui::url($href) . '"' . ($active ? ' aria-current="page"' : '') . '>'
        . '<b>' . CuiHtml::e($value) . '</b><span>' . CuiHtml::e($label) . '</span>'
        . ($trend !== '' ? '<em>' . CuiHtml::e($trend) . '</em>' : '')
        . ($hint !== '' ? '<small class="kpi-hint">' . CuiHtml::e($hint) . '</small>' : '')
        . '</a>';
};
$groupsParams = [];
foreach (['q', 'source', 'role', 'function', 'person'] as $key) {
    if (($filters[$key] ?? '') !== '') { $groupsParams[$key] = $filters[$key]; }
}
$groupsParams['board'] = '1';
$groupsHref = $taskCenterBase . ($groupsParams === [] ? '' : '?' . http_build_query($groupsParams)) . '#taskBoard';
echo '<div class="kpis">';
echo $kpiCard((string) $summary['total'], '任务总数', '全站事务', $taskCenterBase, $taskCenterFiltersActive, '点击查看全部');
echo $kpiCard((string) $summary['open'], '未完成', '待办 / 进行 / 验收', $kpiHref(['state' => 'open']), $filters['state'] === 'open', '点击筛选未完成');
echo $kpiCard((string) $summary['overdue'], '已逾期', '需要优先处理', $kpiHref(['due' => 'overdue']), $filters['due'] === 'overdue', '点击筛选逾期');
echo $kpiCard((string) $summary['people'], '涉及人员', '负责人 / 处理人', $kpiHref(['assigned' => '1']), $filters['assigned'] === '1', '点击筛选已指派');
echo $kpiCard((string) $summary['roles'] . ' / ' . $summary['functions'], '角色 / 职能', '整合维度', $groupsHref, false, '点击查看归类');
echo '</div>';

$renderBucket = static function (array $rows, string $label, string $filterKey) use ($taskCenterBase): string {
    if ($rows === []) { return '<p class="muted">暂无数据。</p>'; }
    $html = '<table><thead><tr><th>' . CuiHtml::e($label) . '</th><th>任务</th><th>未完成</th><th>逾期</th><th>人员</th></tr></thead><tbody>';
    foreach (array_slice($rows, 0, 30, true) as $key => $row) {
        $href = $taskCenterBase . '?' . http_build_query([$filterKey => (string) $key]);
        $html .= '<tr><td><a href="' . Cui::url($href) . '"><b>' . CuiHtml::e((string) $key) . '</b></a><span class="muted"> ' . CuiHtml::e((string) ($row['roles_count'] ?? '')) . '</span></td><td>' . (int) $row['total'] . '</td><td>' . (int) $row['open'] . '</td><td>' . (int) $row['overdue'] . '</td><td>' . (int) ($row['people_count'] ?? 0) . '</td></tr>';
    }
    return $html . '</tbody></table>';
};
echo '<details class="task-board" id="taskBoard"' . ($boardOpen ? ' open' : '') . '>';
echo '<summary><span class="task-board-toggle-copy"><b>任务看板</b><small>按角色 / 职能 / 人员归类统计</small></span><span class="task-board-caret">' . ($boardOpen ? '收起' : '展开') . '</span></summary>';
echo '<div class="task-board-body"><div class="task-board-toolbar"><span>点击下方归类行可继续筛选任务</span><button type="button" class="btn btn-sm" data-task-board-close>隐藏任务看板</button></div>';
echo '<div class="task-center-grid" id="task-groups">';
echo '<section class="task-center-card"><h2>按角色</h2><p>买家 / 卖家 / 商家 / 企业 / 研发 / 平台</p>' . $renderBucket((array) $data['by_role'], '角色', 'role') . '</section>';
echo '<section class="task-center-card"><h2>按职能</h2><p>EE / ME / 采购 / 质量 / 财务 / 项目管理</p>' . $renderBucket((array) $data['by_function'], '职能', 'function') . '</section>';
echo '<section class="task-center-card"><h2>按人员</h2><p>每个人的任务负载与逾期情况</p>' . $renderBucket((array) $data['by_person'], '人员', 'person') . '</section>';
echo '</div></div></details>';

echo '<section class="service-panel task-center-table"><div class="section-head"><h2>全站任务明细</h2><span>' . count($data['items']) . ' 条 · 按逾期 / 截止 / 优先级排序</span></div>';
if ($data['items'] === []) {
    echo '<div class="task-center-empty">当前筛选下没有任务。可清空筛选，或接入任务计划 / 研发 / 问题数据。</div>';
} else {
    $rows = [];
    foreach (array_slice($data['items'], 0, 200) as $item) {
        $taskDetailUrl = '/task-center/task?' . http_build_query([
            'id' => (string) ($item['id'] ?? ''),
            'return' => $taskCenterReturn,
        ]);
        $taskDetailHref = Cui::url($taskDetailUrl);
        $overdue = !empty($item['overdue']);
        $progress = max(0, min(100, (int) ($item['progress'] ?? 0)));
        $statusLabelText = (string) ($item['status_label'] ?? $item['status'] ?? '');
        $statusHtml = CuiBadge::render($statusLabelText, $overdue ? 'fail' : (str_contains($statusLabelText, '完成') || str_contains($statusLabelText, '关闭') ? 'ok' : 'warn'));
        if ($overdue) { $statusHtml .= '<span class="task-center-status-overdue" title="已超过截止日期">逾期</span>'; }
        $statusHtml .= '<div class="task-progress-mini" aria-label="进展 ' . $progress . '%"><span>进展</span><span class="bar"><i style="width:' . $progress . '%"></i></span><span>' . $progress . '%</span></div>';
        $rows[] = [
            '<div class="task-title"><a class="task-title-link" href="' . CuiHtml::e($taskDetailHref) . '">' . CuiHtml::e((string) ($item['title'] ?? '')) . '</a></div><span class="task-sub">' . CuiHtml::e(mb_substr((string) ($item['what'] ?? ''), 0, 100)) . '</span>',
            CuiHtml::e((string) ($item['source_label'] ?? $item['source'] ?? '')),
            '<span class="task-role">' . CuiHtml::e((string) ($item['role_label'] ?? $item['role'] ?? '')) . '</span>',
            CuiHtml::e((string) ($item['function'] ?? '')),
            '<span class="task-person">' . CuiHtml::e((string) ($item['person'] ?? '未指派')) . '</span>',
            CuiHtml::e((string) ($item['project'] ?? '')) . ($item['where'] !== '' ? '<span class="task-sub">' . CuiHtml::e((string) $item['where']) . '</span>' : ''),
            '<span' . ($overdue ? ' class="task-overdue"' : '') . '>' . CuiHtml::e((string) ($item['due'] ?? '')) . '</span>',
            $statusHtml,
            CuiBadge::render((string) ($item['priority'] ?? ''), 'blue'),
            '<a class="task-open" href="' . CuiHtml::e($taskDetailHref) . '">查看 →</a>',
        ];
    }
    echo CuiTable::render(['任务 / 五 W', '来源', '角色', '职能', '人员', '项目 / 场景', '截止', '状态', '优先级', '操作'], $rows);
}
echo '</section>';
echo '</div>';
// 整行可点击（标题已经是链接；这里补充鼠标/触屏的浏览体验，键盘仍走标题链接）。
echo '<script nonce="' . CuiHtml::e(Cui::cspNonce()) . '">'
    . 'document.querySelectorAll(".task-center-table tbody tr").forEach(function(tr){'
    . 'var a=tr.querySelector(".task-title a");if(!a)return;'
    . 'tr.classList.add("task-row-clickable");'
    . 'tr.addEventListener("click",function(e){if(e.target.closest("a,button,form,input,select,textarea"))return;window.location.href=a.href;});'
    . '});'
    . '(function(){var board=document.getElementById("taskBoard");if(!board)return;var summary=board.querySelector("summary");var caret=board.querySelector(".task-board-caret");'
    . 'board.addEventListener("toggle",function(){if(caret)caret.textContent=board.open?"收起":"展开";});'
    . 'board.querySelectorAll("[data-task-board-close]").forEach(function(btn){btn.addEventListener("click",function(){board.open=false;if(summary)summary.focus();});});'
    . '})();'
    . '</script>';
