<?php
declare(strict_types=1);

/**
 * 任务中心 · 任务详情 / Trace 追踪。
 * 布局：任务摘要 + 左侧 Trace 时间线 + 右侧快速编辑；添加 Trace 按钮位于 Trace 标题后。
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
.task-detail-page{display:flex;flex-direction:column;gap:12px;max-width:1440px}
.task-hero{display:grid;grid-template-columns:minmax(0,1fr) minmax(280px,.52fr);gap:22px;padding:20px 22px;background:#fff;border:1px solid #e6eaf0;border-radius:16px;box-shadow:0 1px 2px rgba(15,23,42,.035)}
.task-hero-main{min-width:0}
.task-hero-badges{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.task-hero-desc{margin:9px 0 0;color:#475569;font-size:13px;line-height:1.72;max-width:78ch}
.task-hero-meta{display:flex;flex-wrap:wrap;gap:6px;margin-top:12px}
.task-hero-chip{display:inline-flex;align-items:center;gap:4px;padding:4px 8px;border:1px solid #e6edf5;border-radius:7px;background:#f8fbff;color:#64748b;font-size:10.5px;white-space:nowrap}
.task-hero-chip b{color:#334155;font-weight:700}
.task-progress-row{display:flex;align-items:center;gap:9px;margin-top:14px;max-width:520px}
.task-progress-row span{color:#94a3b8;font-size:10.5px;white-space:nowrap}
.task-progress-row .bar{height:7px;border-radius:999px;background:#eef2f7;flex:1;overflow:hidden}
.task-progress-row .bar i{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#0071e3,#42a5f5)}
.task-progress-row b{min-width:34px;text-align:right;color:#334155;font-size:11.5px}
.task-hero-side{align-self:start;border-left:1px solid #edf1f6;padding-left:20px}
.task-hero-side dl{display:grid;grid-template-columns:1fr 1fr;gap:10px 14px;margin:0}
.task-hero-side dt{margin:0 0 2px;color:#94a3b8;font-size:9.5px;font-weight:700;letter-spacing:.05em;text-transform:uppercase}
.task-hero-side dd{margin:0;color:#1e293b;font-size:12px;line-height:1.45;overflow-wrap:anywhere}
.task-hero-side .overdue{color:#dc2626;font-weight:800}
.task-detail-alert{padding:9px 12px;border-radius:10px;font-size:12px;font-weight:650}
.task-detail-alert.is-overdue{background:#fff1f2;color:#be123c;border:1px solid #fecdd3}
.task-detail-alert.is-error{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca}
.task-detail-alert.is-notice{background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe}
.task-workspace{display:grid;grid-template-columns:minmax(0,1fr) 350px;gap:12px;align-items:start}
.task-panel{background:#fff;border:1px solid #e6eaf0;border-radius:16px;padding:18px;box-shadow:0 1px 2px rgba(15,23,42,.03);min-width:0}
.task-panel-head{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:12px}
.task-panel-head h2{margin:0;font-size:15px;color:#1e293b}
.task-panel-head p{margin:3px 0 0;color:#94a3b8;font-size:10.5px;line-height:1.55}
.task-panel-actions{display:flex;align-items:center;gap:7px;flex-wrap:wrap}
.task-count{display:inline-flex;padding:3px 8px;border-radius:999px;background:#f1f5f9;color:#64748b;font-size:10px;font-weight:700}
.task-trace-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column}
.task-trace-item{position:relative;display:flex;gap:10px;padding:0 0 14px 0}
.task-trace-item:before{content:"";position:absolute;left:14px;top:29px;bottom:0;width:1px;background:#e6edf5}
.task-trace-item:last-child{padding-bottom:0}
.task-trace-item:last-child:before{display:none}
.task-trace-avatar{position:relative;z-index:1;flex:0 0 29px;width:29px;height:29px;border-radius:50%;display:grid;place-items:center;background:#eef5ff;color:#0066cc;font-weight:800;font-size:11px;border:1px solid #dbeafe}
.task-trace-body{min-width:0;flex:1;border:1px solid #edf1f6;border-radius:10px;padding:9px 11px;background:#fcfdff}
.task-trace-meta{display:flex;align-items:center;gap:6px;flex-wrap:wrap;color:#94a3b8;font-size:10px;margin-bottom:4px}
.task-trace-meta b{color:#334155;font-size:11px}
.task-trace-type{display:inline-flex;padding:1px 6px;border-radius:999px;background:#eef2ff;color:#4338ca;font-size:9px;font-weight:700}
.task-trace-text{margin:0;color:#334155;font-size:12px;line-height:1.65;white-space:pre-wrap;overflow-wrap:anywhere}
.task-trace-transition{display:flex;gap:5px;flex-wrap:wrap;margin-top:5px}
.task-trace-transition .chip{font-size:9.5px;padding:2px 7px}
.task-trace-media{display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:6px;margin-top:8px}
.task-trace-media a,.task-trace-media video{display:block;border-radius:7px;overflow:hidden;border:1px solid #e2e8f0;background:#fff}
.task-trace-media img{display:block;width:100%;height:92px;object-fit:cover}
.task-trace-media video{width:100%;max-height:150px;background:#0f172a}
.task-trace-media .file{display:flex;align-items:center;justify-content:center;min-height:52px;padding:7px;color:#0066cc;font-size:10.5px;text-align:center;overflow-wrap:anywhere}
.task-trace-empty{padding:18px;text-align:center;border:1px dashed #cbd5e1;border-radius:10px;background:#f8fafc;color:#64748b;font-size:11.5px}
.trace-composer{margin-top:14px;border-top:1px solid #eef2f7;padding-top:12px}
.trace-composer summary{display:flex;align-items:center;justify-content:space-between;gap:8px;cursor:pointer;list-style:none;color:#334155;font-size:12px;font-weight:700;padding:7px 9px;border:1px solid #e6edf5;border-radius:8px;background:#f8fbff}
.trace-composer summary::-webkit-details-marker{display:none}
.trace-composer summary:after{content:"＋";color:#0066cc;font-size:15px;line-height:1}
.trace-composer[open] summary:after{content:"－"}
.trace-composer summary small{color:#94a3b8;font-size:10px;font-weight:500}
.trace-form{display:flex;flex-direction:column;gap:8px;margin-top:9px}
.trace-form textarea{width:100%;box-sizing:border-box;min-height:76px;resize:vertical}
.trace-form-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.trace-form-row .input[type=file]{max-width:100%;font-size:10.5px}
.trace-form-row .hint{font-size:10px;color:#94a3b8}
.task-edit-form{display:flex;flex-direction:column;gap:9px}
.task-edit-form label{display:flex;flex-direction:column;gap:4px;color:#64748b;font-size:10.5px;font-weight:700}
.task-edit-form .input{width:100%;box-sizing:border-box}
.task-edit-row{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.task-edit-actions{display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin-top:2px}
.task-edit-actions .hint{font-size:10px;color:#94a3b8}
.task-side-stack{display:flex;flex-direction:column;gap:12px;min-width:0}
.task-info-list{display:flex;flex-direction:column;gap:8px;margin:0}
.task-info-list div{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding-top:8px;border-top:1px solid #f0f4f8}
.task-info-list div:first-child{padding-top:0;border-top:0}
.task-info-list dt{color:#94a3b8;font-size:10.5px;white-space:nowrap}
.task-info-list dd{margin:0;color:#334155;font-size:11.5px;text-align:right;overflow-wrap:anywhere}
.task-overdue{color:#dc2626 !important;font-weight:800}
.task-center-status-overdue{display:inline-flex;margin-left:5px;padding:1px 6px;border-radius:999px;background:#fee2e2;color:#b91c1c;font-size:9.5px;font-weight:800}
.task-demo-note{display:inline-flex;padding:2px 7px;border-radius:999px;background:#fff7ed;color:#9a3412;font-size:9.5px;font-weight:700}
.task-panel .section-head{margin-bottom:0}
.task-panel .section-head h2{font-size:15px}
@media(max-width:1050px){.task-hero{grid-template-columns:1fr}.task-hero-side{border-left:0;border-top:1px solid #edf1f6;padding-left:0;padding-top:14px}.task-workspace{grid-template-columns:1fr}.task-side-stack{display:grid;grid-template-columns:1fr 1fr;align-items:start}}
@media(max-width:700px){.task-detail-page{gap:9px}.task-hero,.task-panel{padding:14px;border-radius:13px}.task-hero-side dl{grid-template-columns:1fr 1fr}.task-side-stack{grid-template-columns:1fr}.task-edit-row{grid-template-columns:1fr}.task-hero-desc{font-size:12px}.task-trace-media{grid-template-columns:repeat(auto-fill,minmax(90px,1fr))}}
#taskEdit,#traceComposer{scroll-margin-top:92px}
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
    echo '<div class="task-detail-page"><div class="task-panel">'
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
        CuiButton::render(['label' => '快速编辑', 'icon' => 'settings', 'href' => '#taskEdit']),
        $sourceUrl !== '' ? CuiButton::render(['label' => '打开来源页面', 'icon' => 'chevron', 'href' => $sourceUrl]) : '',
    ],
]);

echo '<div class="task-detail-page">';
if ($notice !== null) { echo '<div class="task-detail-alert is-notice" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="task-detail-alert is-error" role="alert">' . CuiHtml::e($error) . '</div>'; }
if ($isOverdue) {
    echo '<div class="task-detail-alert is-overdue" role="alert"><b>截止日期已过：' . CuiHtml::e($due) . '</b> · ' . CuiHtml::e($overdueDays) . '，请优先处理或在 Trace 中说明延期原因。</div>';
}

echo '<section class="task-hero" aria-label="任务摘要"><div class="task-hero-main">';
echo '<div class="task-hero-badges">' . CuiBadge::render($status, $statusTone);
if ($priorityLabel !== '') { echo ' ' . CuiBadge::render($priorityLabel, 'blue'); }
if ($isDemo) { echo ' <span class="task-demo-note">演示任务</span>'; }
if ($isOverdue) { echo ' <span class="task-center-status-overdue">逾期</span>'; }
echo '</div>';
$desc = $what !== '' && $what !== $title ? $what : '';
if ($desc !== '') { echo '<p class="task-hero-desc">' . CuiHtml::e(mb_substr($desc, 0, 600)) . '</p>'; }
echo '<div class="task-hero-meta">';
foreach (['来源' => $source, '角色' => $role, '职能' => $function, '人员' => $person !== '' ? $person : '未指派', '项目 / 场景' => trim($project . ($where !== '' ? ' / ' . $where : ''))] as $label => $value) {
    if (trim((string) $value) === '') { continue; }
    echo '<span class="task-hero-chip">' . CuiHtml::e($label) . ' <b>' . CuiHtml::e((string) $value) . '</b></span>';
}
echo '</div><div class="task-progress-row"><span>进展</span><div class="bar" role="progressbar" aria-label="任务进展" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $progress . '"><i style="width:' . $progress . '%"></i></div><b>' . $progress . '%</b></div>';
echo '</div><aside class="task-hero-side"><dl>';
echo '<div><dt>状态</dt><dd>' . CuiHtml::e($status) . '</dd></div>';
echo '<div><dt>等级</dt><dd>' . CuiHtml::e($priorityLabel) . '</dd></div>';
echo '<div><dt>截止日期</dt><dd' . ($isOverdue ? ' class="overdue"' : '') . '>' . CuiHtml::e($due !== '' ? $due : '—') . '</dd></div>';
echo '<div><dt>开始日期</dt><dd>' . CuiHtml::e($start !== '' ? $start : '—') . '</dd></div>';
echo '<div><dt>任务编号</dt><dd>' . CuiHtml::e((string) ($task['id'] ?? '')) . '</dd></div>';
echo '<div><dt>来源</dt><dd>' . CuiHtml::e($source !== '' ? $source : '—') . '</dd></div>';
echo '</dl></aside></section>';

echo '<div class="task-workspace">';

// ---- 主区域：Trace ----
echo '<section class="task-panel" aria-label="任务 Trace"><div class="task-panel-head"><div><h2>任务 Trace</h2><p>按时间线记录进展、决策、阻塞和证据。</p></div><div class="task-panel-actions"><span class="task-count">' . count($traces) . ' 条</span><a class="btn btn-primary btn-sm" href="#traceComposer" data-trace-open aria-controls="traceComposer" aria-expanded="false">＋ 添加 Trace</a></div></div>';
if ($traces === []) {
    echo '<div class="task-trace-empty">还没有进展记录。点击右上角“添加 Trace”，记录第一条进展。</div>';
} else {
    echo '<ol class="task-trace-list">';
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
echo '<details class="trace-composer" id="traceComposer"' . ($traces === [] ? ' open' : '') . '><summary><span>记录一条 Trace</span><small>文字 / 图片 / 视频 / 文件</small></summary>';
echo '<form class="trace-form" method="post" action="' . Cui::url('/task-center/task') . '" enctype="multipart/form-data">';
echo Cui::csrfField();
echo '<input type="hidden" name="action" value="add_trace"><input type="hidden" name="id" value="' . CuiHtml::e($taskId) . '"><input type="hidden" name="return" value="' . CuiHtml::e($backHref) . '">';
echo '<label for="task-trace-body" class="hint">记录本次进展、阻塞、决策或需要同步的事项</label>';
echo '<textarea class="input" id="task-trace-body" name="body" maxlength="12000" placeholder="例如：已完成规格核对，等待 DQA 签核…"></textarea>';
echo '<div class="trace-form-row"><input class="input" type="file" name="media[]" multiple accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,application/pdf,application/zip,.docx,.xlsx,.txt,.csv"><button class="btn btn-primary" type="submit">发布 Trace</button><span class="hint">最多 9 个附件</span></div>';
echo '</form></details>';
echo '</section>';

// ---- 右侧：快速编辑 + 任务信息 ----
echo '<aside class="task-side-stack"><section class="task-panel" id="taskEdit" aria-label="编辑任务"><div class="task-panel-head"><div><h2>快速编辑</h2><p>修改后自动写入 Trace。</p></div></div>';
echo '<form class="task-edit-form" method="post" action="' . Cui::url('/task-center/task') . '">';
echo Cui::csrfField();
echo '<input type="hidden" name="action" value="update"><input type="hidden" name="id" value="' . CuiHtml::e($taskId) . '"><input type="hidden" name="return" value="' . CuiHtml::e($backHref) . '">';
echo '<label>任务标题<input class="input" name="title" maxlength="300" required value="' . CuiHtml::e($title) . '"></label>';
echo '<div class="task-edit-row"><label>状态<select class="input" name="status">';
foreach ($statusLabels as $key => $label) { echo '<option value="' . CuiHtml::e($key) . '"' . ($key === $statusKey ? ' selected' : '') . '>' . CuiHtml::e($label) . '</option>'; }
if (!isset($statusLabels[$statusKey])) { echo '<option value="' . CuiHtml::e($statusKey) . '" selected>' . CuiHtml::e($status) . '</option>'; }
echo '</select></label><label>等级<select class="input" name="priority">';
foreach ($priorityLabels as $key => $label) { echo '<option value="' . CuiHtml::e($key) . '"' . ($key === $priorityKey ? ' selected' : '') . '>' . CuiHtml::e($label) . '</option>'; }
if (!isset($priorityLabels[$priorityKey])) { echo '<option value="' . CuiHtml::e($priorityKey) . '" selected>' . CuiHtml::e($priorityKey) . '</option>'; }
echo '</select></label></div>';
echo '<div class="task-edit-row"><label>进展 %<input class="input" type="number" name="progress" min="0" max="100" step="1" value="' . $progress . '"></label><label>截止日期<input class="input" type="date" name="due_date" value="' . CuiHtml::e($due) . '"></label></div>';
echo '<label>归属<input class="input" name="owner" maxlength="160" value="' . CuiHtml::e($person) . '" placeholder="负责人 / 处理人"></label>';
echo '<div class="task-edit-actions"><button class="btn btn-primary" type="submit">保存修改</button><span class="hint">状态 / 等级 / 进展 / 归属 / 截止</span></div>';
echo '</form></section>';

echo '<section class="task-panel" aria-label="任务信息"><div class="task-panel-head"><div><h2>任务信息</h2><p>来源与关联对象</p></div></div><dl class="task-info-list">';
foreach (['任务编号' => (string) ($task['id'] ?? ''), '来源' => $source, '角色' => $role, '职能' => $function, '人员' => $person !== '' ? $person : '未指派', '项目 / 场景' => trim($project . ($where !== '' ? ' / ' . $where : ''))] as $label => $value) {
    if (trim((string) $value) === '') { continue; }
    echo '<div><dt>' . CuiHtml::e($label) . '</dt><dd' . ($label === '人员' && $isOverdue ? '' : '') . '>' . CuiHtml::e((string) $value) . '</dd></div>';
}
echo '</dl>';
echo '<div class="task-edit-actions" style="margin-top:12px"><a class="btn btn-sm" href="' . CuiHtml::e($backHref) . '">返回任务中心</a>' . ($sourceUrl !== '' ? '<a class="btn btn-sm" href="' . CuiHtml::e($sourceUrl) . '">打开来源页面</a>' : '') . '</div></section></aside>';
echo '</div></div>';

echo '<script nonce="' . CuiHtml::e(Cui::cspNonce()) . '">'
    . '(function(){var d=document.getElementById("traceComposer");var a=document.querySelector("[data-trace-open]");if(!d||!a)return;'
    . 'a.addEventListener("click",function(e){e.preventDefault();d.open=true;d.scrollIntoView({behavior:"smooth",block:"start"});var t=d.querySelector("textarea");if(t){window.setTimeout(function(){t.focus();},220);}a.setAttribute("aria-expanded","true");});'
    . 'd.addEventListener("toggle",function(){a.setAttribute("aria-expanded",d.open?"true":"false");});'
    . '})();</script>';
