<?php
declare(strict_types=1);

/**
 * 任务中心 · 任务详情 / Trace 追踪。
 * 支持编辑任务状态、等级、进展、归属、截止时间，并以时间线记录文字/图片/视频/文件证据。
 */
$viewer = Auth::user() ?? [];
$taskId = trim((string) ($_GET['id'] ?? ''));
$returnPath = trim((string) ($_GET['return'] ?? ''));
$backHref = $returnPath !== '' ? Cui::safeInternalPath($returnPath, '/task-center') : '/task-center';
$centerHref = str_starts_with($backHref, '/issues/tasks') ? '/issues/tasks' : '/task-center';
$notice = Cui::flash('task_notice');
$error = Cui::flash('task_error');

$service = null;
$task = null;
$traces = [];
try {
    $pdo = Database::configured() ? Database::pdo() : new PDO('sqlite::memory:');
    $service = new TaskCenterService($pdo, $viewer);
    $task = $service->find($taskId);
    if ($task !== null) { $traces = $service->traces($taskId); }
} catch (Throwable $e) {
    AppLog::warning(__FILE__, $e);
    $error = $error ?: '任务数据暂不可用，请稍后重试。';
}

$statusLabels = TaskCenterService::STATUS_LABELS;
$priorityLabels = TaskCenterService::PRIORITY_LABELS;
$statusKey = (string) ($task['status'] ?? 'todo');
$priorityKey = (string) ($task['priority'] ?? 'normal');
$isOverdue = !empty($task['overdue']);

echo '<style>
.task-detail-page{display:flex;flex-direction:column;gap:14px}
.task-detail-card{background:#fff;border:1px solid #e5e5ea;border-radius:18px;padding:20px 22px;box-shadow:0 1px 2px rgba(15,23,42,.03)}
.task-detail-hero{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;margin:0 0 14px}
.task-detail-meta{display:flex;align-items:center;gap:7px;flex-wrap:wrap;color:#6e6e73;font-size:12px}
.task-detail-what{margin:0 0 16px;padding:11px 13px;border:1px solid #e7edf5;border-radius:12px;background:#f8fbff;color:#334155;font-size:12.5px;line-height:1.7}
.task-detail-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px 18px;border-top:1px dashed #e2e8f0;padding-top:16px}
.task-detail-field{min-width:0}
.task-detail-field dt{margin:0 0 3px;color:#94a3b8;font-size:10px;font-weight:700;letter-spacing:.05em;text-transform:uppercase}
.task-detail-field dd{margin:0;color:#1d1d1f;font-size:12.5px;line-height:1.6;overflow-wrap:anywhere}
.task-detail-field dd .task-sub{display:block;color:#94a3b8;font-size:10.5px;margin-top:2px}
.task-detail-footer{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-top:18px;padding-top:14px;border-top:1px solid #f0f2f5}
.task-detail-footer .hint{margin:0;color:#94a3b8;font-size:11px}
.task-detail-alert{padding:10px 13px;border-radius:12px;font-size:12px;font-weight:650}
.task-detail-alert.is-overdue{background:#fff1f2;color:#be123c;border:1px solid #fecdd3}
.task-detail-alert.is-ok{background:#ecfdf5;color:#047857;border:1px solid #a7f3d0}
.task-detail-alert.is-error{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca}
.task-detail-alert.is-notice{background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe}
.task-detail-progress{display:flex;align-items:center;gap:10px;margin-top:12px}
.task-detail-progress .bar{height:8px;border-radius:999px;background:#eff2f7;flex:1;overflow:hidden}
.task-detail-progress .bar i{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#0071e3,#42a5f5)}
.task-detail-progress b{min-width:36px;text-align:right;font-size:12px;color:#334155}
.task-edit-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-top:4px}
.task-edit-grid label{display:flex;flex-direction:column;gap:5px;min-width:0;color:#64748b;font-size:11px;font-weight:700}
.task-edit-grid label.is-wide{grid-column:span 2}
.task-edit-grid .input{width:100%;box-sizing:border-box}
.task-edit-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:14px}
.task-trace-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.task-trace-head h2{margin:0;font-size:16px}
.task-trace-head p{margin:3px 0 0;color:#94a3b8;font-size:11px}
.task-trace-timeline{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:0}
.task-trace-item{position:relative;display:flex;gap:12px;padding:0 0 18px 0}
.task-trace-item:before{content:"";position:absolute;left:16px;top:32px;bottom:0;width:1px;background:#e2e8f0}
.task-trace-item:last-child{padding-bottom:0}
.task-trace-item:last-child:before{display:none}
.task-trace-avatar{position:relative;z-index:1;flex:0 0 33px;width:33px;height:33px;border-radius:50%;display:grid;place-items:center;background:#eef5ff;color:#0066cc;font-weight:800;font-size:12px;border:1px solid #dbeafe}
.task-trace-body{min-width:0;flex:1;background:#fbfdff;border:1px solid #e8eef7;border-radius:12px;padding:10px 12px}
.task-trace-meta{display:flex;align-items:center;gap:7px;flex-wrap:wrap;color:#94a3b8;font-size:10.5px;margin-bottom:5px}
.task-trace-meta b{color:#334155;font-size:11.5px}
.task-trace-type{display:inline-flex;padding:2px 7px;border-radius:999px;background:#eef2ff;color:#4338ca;font-size:9.5px;font-weight:700}
.task-trace-text{margin:0;color:#334155;font-size:12.5px;line-height:1.75;white-space:pre-wrap;overflow-wrap:anywhere}
.task-trace-transition{display:flex;gap:6px;flex-wrap:wrap;margin-top:6px}
.task-trace-media{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:8px;margin-top:10px}
.task-trace-media a,.task-trace-media video{display:block;border-radius:9px;overflow:hidden;border:1px solid #e2e8f0;background:#fff}
.task-trace-media img{display:block;width:100%;height:110px;object-fit:cover}
.task-trace-media video{width:100%;max-height:180px;background:#0f172a}
.task-trace-media .file{display:flex;align-items:center;justify-content:center;min-height:64px;padding:8px;color:#0066cc;font-size:11px;text-align:center;overflow-wrap:anywhere}
.task-trace-form{display:flex;flex-direction:column;gap:8px;margin-top:14px;padding-top:14px;border-top:1px solid #eef2f7}
.task-trace-form textarea{width:100%;box-sizing:border-box;min-height:74px;resize:vertical}
.task-trace-form-row{display:flex;align-items:center;gap:9px;flex-wrap:wrap}
.task-trace-form-row .input[type=file]{max-width:100%;font-size:11px}
.task-trace-empty{padding:20px;text-align:center;border:1px dashed #cbd5e1;border-radius:12px;background:#f8fafc;color:#64748b;font-size:12px}
.task-overdue{color:#dc2626 !important;font-weight:800}
.task-center-status-overdue{display:inline-flex;margin-left:5px;padding:1px 6px;border-radius:999px;background:#fee2e2;color:#b91c1c;font-size:9.5px;font-weight:800}
@media(max-width:900px){.task-detail-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.task-edit-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:600px){.task-detail-card{padding:16px}.task-detail-grid{grid-template-columns:1fr}.task-detail-hero{display:block}.task-edit-grid{grid-template-columns:1fr}.task-edit-grid label.is-wide{grid-column:auto}}
</style>';

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '任务中心', 'href' => $centerHref],
    ['label' => '任务详情'],
]);

if ($task === null) {
    echo CuiPageHeader::render([
        'title' => '任务详情',
        'actions' => [CuiButton::render(['label' => '返回任务中心', 'icon' => 'back', 'href' => $backHref])],
    ]);
    echo '<div class="task-detail-page"><div class="task-detail-card">'
        . CuiEmpty::render('任务不存在或已不可见', '任务可能已关闭、被删除，或当前账号无权查看。', '<a class="btn" href="' . CuiHtml::e($backHref) . '">返回任务中心</a>')
        . '</div></div>';
    return;
}

$title = trim((string) ($task['title'] ?? '')) ?: '未命名任务';
$what = trim((string) ($task['what'] ?? ''));
$source = (string) ($task['source_label'] ?? $task['source'] ?? '');
$role = (string) ($task['role_label'] ?? $task['role'] ?? '');
$function = (string) ($task['function'] ?? '');
$person = trim((string) ($task['person'] ?? ''));
$project = (string) ($task['project'] ?? '');
$where = (string) ($task['where'] ?? '');
$status = (string) ($task['status_label'] ?? $statusKey);
$priorityLabel = $priorityLabels[$priorityKey] ?? $priorityKey;
$due = (string) ($task['due'] ?? '');
$start = (string) ($task['start'] ?? '');
$progress = max(0, min(100, (int) ($task['progress'] ?? 0)));
$sourceUrl = trim((string) ($task['url'] ?? ''));
$isDemo = !empty($task['demo']);
$overdueDays = '';
if ($isOverdue && $due !== '') {
    $days = (int) floor((strtotime(date('Y-m-d')) - strtotime($due)) / 86400);
    $overdueDays = $days > 0 ? ('已逾期 ' . $days . ' 天') : '已超截止时间';
}

$statusTone = $isOverdue ? 'fail' : 'warn';
if (str_contains($status, '完成') || str_contains($status, '关闭') || str_contains($status, '已解决')) { $statusTone = 'ok'; }

echo CuiPageHeader::render([
    'title' => $title,
    'subtitle' => trim(implode(' · ', array_unique(array_values(array_filter([$source, $role, $function, $person], static fn (string $v): bool => $v !== ''))))),
    'actions' => [
        CuiButton::render(['label' => '返回任务中心', 'icon' => 'back', 'href' => $backHref]),
        $sourceUrl !== '' ? CuiButton::render(['label' => '打开来源页面', 'icon' => 'chevron', 'href' => $sourceUrl]) : '',
    ],
]);

echo '<div class="task-detail-page">';
if ($notice !== null) { echo '<div class="task-detail-alert is-notice" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="task-detail-alert is-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
if ($isOverdue) {
    echo '<div class="task-detail-alert is-overdue" role="alert"><b>截止日期已过：' . CuiHtml::e($due) . '</b> · ' . CuiHtml::e($overdueDays) . '，请优先处理或在 Trace 中说明延期原因。</div>';
}

echo '<section class="task-detail-card" aria-label="任务详情">';
echo '<div class="task-detail-hero"><div class="task-detail-meta">' . CuiBadge::render($status, $statusTone);
if ($priorityLabel !== '') { echo ' ' . CuiBadge::render($priorityLabel, 'blue'); }
if ($isDemo) { echo ' <span class="chip">演示任务</span>'; }
echo '</div></div>';
if ($what !== '' && $what !== $title) {
    echo '<p class="task-detail-what"><b>任务内容：</b>' . CuiHtml::e(mb_substr($what, 0, 600)) . '</p>';
}
echo '<div class="task-detail-progress"><span class="hint">进展</span><div class="bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $progress . '"><i style="width:' . $progress . '%"></i></div><b>' . $progress . '%</b></div>';
echo '<dl class="task-detail-grid">';
$fields = [
    '来源' => $source,
    '角色' => $role,
    '职能' => $function,
    '人员' => $person !== '' ? $person : '未指派',
    '项目 / 场景' => trim($project . ($where !== '' ? ' / ' . $where : '')),
    '状态' => $status,
    '等级' => $priorityLabel,
    '截止日期' => $due !== '' ? ($due . ($isOverdue ? '（已逾期）' : '')) : '',
    '开始日期' => $start,
    '任务编号' => (string) ($task['id'] ?? ''),
];
foreach ($fields as $label => $value) {
    if (trim((string) $value) === '') { continue; }
    echo '<div class="task-detail-field"><dt>' . CuiHtml::e($label) . '</dt><dd' . (($label === '截止日期' && $isOverdue) ? ' class="task-overdue"' : '') . '>' . CuiHtml::e((string) $value) . '</dd></div>';
}
echo '</dl>';
echo '<div class="task-detail-footer"><p class="hint">任务中心明细页 · 返回后会保留进入前的筛选条件。</p>'
    . '<div class="filter-actions"><a class="btn" href="' . CuiHtml::e($backHref) . '">返回任务中心</a>'
    . ($sourceUrl !== '' ? '<a class="btn" href="' . CuiHtml::e($sourceUrl) . '">打开来源页面</a>' : '')
    . '</div></div>';
echo '</section>';

// ---- 编辑任务：状态 / 等级 / 进展 / 归属 / 截止时间 / 标题 ----
echo '<section class="task-detail-card" aria-label="编辑任务"><div class="section-head"><h2>编辑任务</h2><span>状态、等级、进展、归属、截止时间</span></div>';
echo '<form method="post" action="' . Cui::url('/task-center/task') . '">';
echo Cui::csrfField();
echo '<input type="hidden" name="action" value="update"><input type="hidden" name="id" value="' . CuiHtml::e($taskId) . '"><input type="hidden" name="return" value="' . CuiHtml::e($backHref) . '">';
echo '<div class="task-edit-grid">';
echo '<label class="is-wide">任务标题<input class="input" name="title" maxlength="300" required value="' . CuiHtml::e($title) . '"></label>';
echo '<label>状态<select class="input" name="status">';
foreach ($statusLabels as $key => $label) { echo '<option value="' . CuiHtml::e($key) . '"' . ($key === $statusKey ? ' selected' : '') . '>' . CuiHtml::e($label) . '</option>'; }
if (!isset($statusLabels[$statusKey])) { echo '<option value="' . CuiHtml::e($statusKey) . '" selected>' . CuiHtml::e($status) . '</option>'; }
echo '</select></label>';
echo '<label>等级<select class="input" name="priority">';
foreach ($priorityLabels as $key => $label) { echo '<option value="' . CuiHtml::e($key) . '"' . ($key === $priorityKey ? ' selected' : '') . '>' . CuiHtml::e($label) . '</option>'; }
if (!isset($priorityLabels[$priorityKey])) { echo '<option value="' . CuiHtml::e($priorityKey) . '" selected>' . CuiHtml::e($priorityKey) . '</option>'; }
echo '</select></label>';
echo '<label>进展 %<input class="input" type="number" name="progress" min="0" max="100" step="1" value="' . $progress . '"></label>';
echo '<label>归属<input class="input" name="owner" maxlength="160" value="' . CuiHtml::e($person) . '" placeholder="负责人 / 处理人"></label>';
echo '<label>截止日期<input class="input" type="date" name="due_date" value="' . CuiHtml::e($due) . '"></label>';
echo '</div>';
echo '<div class="task-edit-actions">' . CuiButton::render(['label' => '保存修改', 'variant' => 'primary', 'type' => 'submit'])
    . '<span class="hint">修改会写入任务中心覆盖层，并自动生成一条 Trace 更新记录。</span></div>';
echo '</form></section>';

// ---- Trace 时间线 ----
echo '<section class="task-detail-card" aria-label="任务 Trace"><div class="task-trace-head"><div><h2>任务 Trace</h2><p>按时间线记录任务进展、决策、阻塞、证据与多媒体附件。</p></div><span class="chip">' . count($traces) . ' 条记录</span></div>';
if ($traces === []) {
    echo '<div class="task-trace-empty">还没有进展记录。在下方记录第一条 Trace，支持文字、图片、视频和文件。</div>';
} else {
    echo '<ol class="task-trace-timeline">';
    $typeLabels = ['note' => '进展', 'update' => '任务更新', 'status' => '状态变更', 'progress' => '进展更新', 'assignment' => '归属变更', 'evidence' => '证据'];
    foreach ($traces as $trace) {
        $actor = trim((string) ($trace['actor_name'] ?? ''));
        $type = (string) ($trace['entry_type'] ?? 'note');
        $created = (string) ($trace['created_at'] ?? '');
        $time = $created !== '' && strtotime($created) !== false ? date('Y-m-d H:i', strtotime($created)) : '';
        echo '<li class="task-trace-item"><span class="task-trace-avatar" aria-hidden="true">' . CuiHtml::e($actor !== '' ? Cui::initials($actor) : '•') . '</span><div class="task-trace-body">';
        echo '<div class="task-trace-meta"><b>' . CuiHtml::e($actor !== '' ? $actor : '系统') . '</b><span>' . CuiHtml::e($time) . '</span><span class="task-trace-type">' . CuiHtml::e($typeLabels[$type] ?? $type) . '</span></div>';
        $body = trim((string) ($trace['body'] ?? ''));
        if ($body !== '') { echo '<p class="task-trace-text">' . nl2br(CuiHtml::e($body)) . '</p>'; }
        $from = (string) ($trace['status_from'] ?? '');
        $to = (string) ($trace['status_to'] ?? '');
        $pf = $trace['progress_from'] ?? null;
        $pt = $trace['progress_to'] ?? null;
        if ($from !== '' || $to !== '') {
            echo '<div class="task-trace-transition"><span class="chip">' . CuiHtml::e(($statusLabels[$from] ?? $from) . ' → ' . ($statusLabels[$to] ?? $to)) . '</span></div>';
        }
        if ($pf !== null || $pt !== null) {
            echo '<div class="task-trace-transition"><span class="chip">进展 ' . (int) $pf . '% → ' . (int) $pt . '%</span></div>';
        }
        $media = is_array($trace['media'] ?? null) ? $trace['media'] : [];
        if ($media !== []) {
            echo '<div class="task-trace-media">';
            foreach ($media as $m) {
                $kind = (string) ($m['kind'] ?? 'file');
                $url = (string) ($m['url'] ?? '');
                $name = (string) ($m['original_name'] ?? '附件');
                if ($url === '') { continue; }
                if ($kind === 'image') {
                    echo '<a href="' . CuiHtml::e($url) . '" target="_blank" rel="noopener"><img src="' . CuiHtml::e($url) . '" alt="' . CuiHtml::e($name) . '" loading="lazy"></a>';
                } elseif ($kind === 'video') {
                    echo '<video controls preload="metadata" src="' . CuiHtml::e($url) . '"></video>';
                } else {
                    echo '<a class="file" href="' . CuiHtml::e($url) . '" target="_blank" rel="noopener">' . CuiHtml::e($name) . '</a>';
                }
            }
            echo '</div>';
        }
        echo '</div></li>';
    }
    echo '</ol>';
}
echo '<form class="task-trace-form" method="post" action="' . Cui::url('/task-center/task') . '" enctype="multipart/form-data">';
echo Cui::csrfField();
echo '<input type="hidden" name="action" value="add_trace"><input type="hidden" name="id" value="' . CuiHtml::e($taskId) . '"><input type="hidden" name="return" value="' . CuiHtml::e($backHref) . '">';
echo '<label for="task-trace-body" style="font-size:11px;font-weight:700;color:#64748b">记录进展</label>';
echo '<textarea class="input" id="task-trace-body" name="body" maxlength="12000" placeholder="记录本次进展、阻塞、决策或需要同步的事项…"></textarea>';
echo '<div class="task-trace-form-row"><input class="input" type="file" name="media[]" multiple accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,application/pdf,application/zip,.docx,.xlsx,.txt,.csv"><button class="btn btn-primary" type="submit">添加 Trace</button><span class="hint">支持图片、视频、PDF、文档；最多 9 个附件。</span></div>';
echo '</form></section></div>';
