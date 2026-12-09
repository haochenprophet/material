<?php
declare(strict_types=1);

/**
 * 任务中心 · 编辑任务。
 * 将“快速编辑”和“任务信息”合并为独立修改页，保存后可返回详情或关闭回任务中心。
 */
$viewer = Auth::user() ?? [];
$taskId = trim((string) ($_GET['id'] ?? ''));
$returnPath = trim((string) ($_GET['return'] ?? ''));
$closeHref = $returnPath !== '' ? Cui::safeInternalPath($returnPath, '/task-center') : '/task-center';
$detailHref = '/task-center/task?' . http_build_query(['id' => $taskId, 'return' => $closeHref]);
$notice = Cui::flash('task_notice');
$error = Cui::flash('task_error');

$service = null;
$task = null;
try {
    $pdo = Database::configured() ? Database::pdo() : new PDO('sqlite::memory:');
    $service = new TaskCenterService($pdo, $viewer);
    $task = $service->find($taskId);
} catch (Throwable $e) {
    AppLog::warning(__FILE__, $e);
    $error = $error ?: '任务数据暂不可用，请稍后重试。';
}

$statusLabels = TaskCenterService::STATUS_LABELS;
$priorityLabels = TaskCenterService::PRIORITY_LABELS;
$roleLabels = TaskCenterService::ROLE_LABELS;
$statusKey = (string) ($task['status'] ?? 'todo');
$priorityKey = (string) ($task['priority'] ?? 'normal');

echo '<style>
.task-edit-page{display:flex;flex-direction:column;gap:11px;max-width:1120px}
.task-edit-card{background:#fff;border:1px solid #e6eaf0;border-radius:14px;padding:16px 18px;box-shadow:0 1px 2px rgba(15,23,42,.03)}
.task-edit-card-head{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:11px}
.task-edit-card-head h2{margin:0;font-size:14px;color:#1e293b}
.task-edit-card-head p{margin:3px 0 0;color:#94a3b8;font-size:10.5px}
.task-edit-context{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.task-edit-form-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
.task-edit-form-grid label{display:flex;flex-direction:column;gap:4px;color:#64748b;font-size:10.5px;font-weight:700;min-width:0}
.task-edit-form-grid label.is-wide{grid-column:span 2}
.task-edit-form-grid label.is-full{grid-column:1/-1}
.task-edit-form-grid .input{width:100%;box-sizing:border-box;height:34px;padding:6px 9px;font-size:12px;border-radius:7px}
.task-edit-form-grid textarea.input{height:auto;min-height:56px}
.task-edit-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:14px;padding-top:12px;border-top:1px solid #eef2f7}
.task-edit-actions .hint{margin:0;color:#94a3b8;font-size:10.5px}
.task-edit-summary{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.task-edit-summary .chip{font-size:9.5px}
.task-edit-nav{display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:10.5px;color:#94a3b8}
.task-edit-nav a{color:#0066cc;text-decoration:none;font-weight:700}
.task-edit-link{color:#0066cc;text-decoration:none;font-size:10.5px;font-weight:700}
.task-edit-link:hover{text-decoration:underline}
.task-detail-alert{padding:8px 11px;border-radius:9px;font-size:11.5px;font-weight:650}
.task-detail-alert.is-error{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca}
.task-detail-alert.is-notice{background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe}
@media(max-width:850px){.task-edit-form-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.task-edit-form-grid label.is-wide{grid-column:span 1}}
@media(max-width:600px){.task-edit-page{gap:9px}.task-edit-card{padding:13px;border-radius:12px}.task-edit-form-grid{grid-template-columns:1fr}.task-edit-form-grid label.is-wide{grid-column:auto}.task-edit-actions .btn{flex:1 1 auto}}
</style>';

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => '任务中心', 'href' => $closeHref],
    ['label' => '任务详情', 'href' => $detailHref],
    ['label' => '编辑任务'],
]);

if ($task === null) {
    echo CuiPageHeader::render([
        'title' => '编辑任务',
        'actions' => [CuiButton::render(['label' => '返回任务详情', 'icon' => 'back', 'href' => $detailHref])],
    ]);
    echo '<div class="task-edit-page"><div class="task-edit-card">'
        . CuiEmpty::render('任务不存在或已不可见', '任务可能已关闭、被删除，或当前账号无权查看。', '<a class="btn" href="' . CuiHtml::e($detailHref) . '">返回任务详情</a>')
        . '</div></div>';
    return;
}

$title = trim((string) ($task['title'] ?? '')) ?: '未命名任务';
$source = (string) ($task['source_label'] ?? $task['source'] ?? '');
$status = (string) ($task['status_label'] ?? $statusKey);
$role = (string) ($task['role'] ?? '');
$function = (string) ($task['function'] ?? '');
$person = trim((string) ($task['person'] ?? ''));
$project = (string) ($task['project'] ?? '');
$where = (string) ($task['where'] ?? '');
$due = (string) ($task['due'] ?? '');
$progress = max(0, min(100, (int) ($task['progress'] ?? 0)));
$priorityLabel = $priorityLabels[$priorityKey] ?? $priorityKey;

echo CuiPageHeader::render([
    'title' => '编辑任务',
    'subtitle' => $title . ' · ' . $source,
    'actions' => [
        CuiButton::render(['label' => '返回详情', 'icon' => 'back', 'href' => $detailHref]),
        CuiButton::render(['label' => '关闭', 'icon' => 'close', 'href' => $closeHref]),
    ],
]);

echo '<div class="task-edit-page">';
if ($notice !== null) { echo '<div class="task-detail-alert is-notice" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="task-detail-alert is-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
echo '<div class="task-edit-card"><div class="task-edit-card-head"><div><h2>编辑任务内容</h2><p>保存后自动写入 Trace；可返回详情继续跟进，或关闭回任务中心。</p></div><div class="task-edit-summary"><span class="chip">' . CuiHtml::e((string) ($task['id'] ?? '')) . '</span><span class="chip">' . CuiHtml::e($status) . '</span><span class="chip">' . CuiHtml::e($priorityLabel) . '</span></div></div>';
echo '<div class="task-edit-nav"><a href="#quickEdit">快速编辑</a><span>·</span><a href="#taskInfo">任务信息</a></div>';
echo '<form method="post" action="' . Cui::url('/task-center/task') . '" id="taskEditForm">';
echo Cui::csrfField();
echo '<input type="hidden" name="action" value="update"><input type="hidden" name="page" value="edit"><input type="hidden" name="id" value="' . CuiHtml::e($taskId) . '"><input type="hidden" name="return" value="' . CuiHtml::e($closeHref) . '">';

echo '<section id="quickEdit" style="scroll-margin-top:88px;margin-top:12px"><h3 style="margin:0 0 8px;font-size:12px;color:#475569">快速编辑</h3><div class="task-edit-form-grid">';
echo '<label class="is-full">任务标题<input class="input" name="title" maxlength="300" required value="' . CuiHtml::e($title) . '"></label>';
echo '<label>状态<select class="input" name="status">';
foreach ($statusLabels as $key => $label) { echo '<option value="' . CuiHtml::e($key) . '"' . ($key === $statusKey ? ' selected' : '') . '>' . CuiHtml::e($label) . '</option>'; }
if (!isset($statusLabels[$statusKey])) { echo '<option value="' . CuiHtml::e($statusKey) . '" selected>' . CuiHtml::e($status) . '</option>'; }
echo '</select></label>';
echo '<label>等级<select class="input" name="priority">';
foreach ($priorityLabels as $key => $label) { echo '<option value="' . CuiHtml::e($key) . '"' . ($key === $priorityKey ? ' selected' : '') . '>' . CuiHtml::e($label) . '</option>'; }
if (!isset($priorityLabels[$priorityKey])) { echo '<option value="' . CuiHtml::e($priorityKey) . '" selected>' . CuiHtml::e($priorityKey) . '</option>'; }
echo '</select></label>';
echo '<label>进展 %<input class="input" type="number" name="progress" min="0" max="100" step="1" value="' . $progress . '"></label>';
echo '<label>截止日期<input class="input" type="date" name="due_date" value="' . CuiHtml::e($due) . '"></label>';
echo '</div></section>';

echo '<section id="taskInfo" style="scroll-margin-top:88px;margin-top:16px;border-top:1px solid #eef2f7;padding-top:14px"><h3 style="margin:0 0 8px;font-size:12px;color:#475569">任务信息</h3><div class="task-edit-form-grid">';
echo '<label>角色<select class="input" name="role">';
foreach ($roleLabels as $key => $label) { echo '<option value="' . CuiHtml::e($key) . '"' . ($key === $role ? ' selected' : '') . '>' . CuiHtml::e($label) . '</option>'; }
if (!isset($roleLabels[$role])) { echo '<option value="' . CuiHtml::e($role) . '" selected>' . CuiHtml::e($role) . '</option>'; }
echo '</select></label>';
echo '<label>职能<input class="input" name="function" maxlength="120" value="' . CuiHtml::e($function) . '"></label>';
echo '<label>归属<input class="input" name="owner" maxlength="160" value="' . CuiHtml::e($person) . '" placeholder="负责人 / 处理人"></label>';
echo '<label>项目<input class="input" name="project" maxlength="300" value="' . CuiHtml::e($project) . '"></label>';
echo '<label>场景<input class="input" name="where" maxlength="300" value="' . CuiHtml::e($where) . '"></label>';
echo '</div></section>';

echo '<div class="task-edit-actions"><button class="btn btn-primary" type="submit" name="after" value="detail">保存并返回</button><button class="btn" type="submit" name="after" value="close">保存并关闭</button><a class="btn" href="' . CuiHtml::e($detailHref) . '">取消</a><span class="hint">状态、等级、进展、归属、项目、场景变更都会记录到 Trace</span></div>';
echo '</form></div></div>';
