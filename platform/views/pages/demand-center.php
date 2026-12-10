<?php
declare(strict_types=1);
/** @var array<string,mixed> $model */
$model = $model ?? DemandCenterService::demoPageData(Auth::user());
$viewer = $model['viewer'] ?? Auth::user();
$detail = $model['detail'] ?? null;
$reviewLabels = $model['review_labels'] ?? DemandCenterService::REVIEW_LABELS;
$rfqLabels = RfqQuoteService::RFQ_STATUS_LABELS;
$tab = (string) ($model['tab'] ?? 'square');
$notice = Cui::flash('demand_notice');
$error = Cui::flash('demand_error');
$importResult = json_decode((string) (Cui::flash('demand_import_result') ?? ''), true);
$importResult = is_array($importResult) ? $importResult : null;
$importPreview = isset($_SESSION['demand_import_preview']) && is_array($_SESSION['demand_import_preview']) ? $_SESSION['demand_import_preview'] : null;
$importJob = null;
$jobId = (int) ($_GET['job_id'] ?? 0);
if ($jobId > 0 && Database::configured() && (int) ($viewer['id'] ?? 0) > 0) {
    try {
        $jobPdo = Database::pdo();
        $importJob = (new DemandImportJobService($jobPdo, new DemandCenterService(new PdoDemandCenterRepository($jobPdo))))->find($jobId, (int) $viewer['id']);
    } catch (Throwable) {}
}
$e = static fn (mixed $value): string => CuiHtml::e((string) $value);
$categoryName = static function (string $key): string {
    $meta = $key !== '' ? MaterialCategory::find($key) : null;
    return $meta !== null ? (string) ($meta['name'] ?? $key) : ($key !== '' ? $key : '未分类');
};
$reviewBadge = static function (string $status) use ($reviewLabels): string {
    $variant = $status === 'approved' ? 'ok' : ($status === 'rejected' ? 'danger' : 'warn');
    return CuiBadge::render((string) ($reviewLabels[$status] ?? $status), $variant);
};
$rfqBadge = static function (string $status) use ($rfqLabels): string {
    $variant = in_array($status, ['open'], true) ? 'ok' : (in_array($status, ['closed', 'cancelled'], true) ? 'danger' : 'warn');
    return CuiBadge::render((string) ($rfqLabels[$status] ?? $status), $variant);
};
$detailUrl = static fn (array $row): string => '/demands?tab=' . rawurlencode($tab) . '&rfq_no=' . rawurlencode((string) ($row['rfq']['rfq_no'] ?? ''));

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '需求中心']]);
echo CuiPageHeader::render([
    'title' => '需求中心 · 发布与承接',
    'subtitle' => '发布采购需求，平台审核后进入需求广场；供应商承接报价，从需求到成交全程留痕。',
    'actions' => [
        CuiButton::render(['label' => !empty($model['can_publish']) ? '发布需求' : '登录后发布', 'variant' => 'primary', 'icon' => 'plus', 'href' => !empty($model['can_publish']) ? '/demands#demand-publish' : '/login']),
        CuiButton::render(['label' => '我发布的', 'icon' => 'list', 'href' => '/demands?tab=mine']),
        CuiButton::render(['label' => '通知' . ((int) ($model['unread_notifications'] ?? 0) > 0 ? ' (' . (int) $model['unread_notifications'] . ')' : ''), 'icon' => 'alert', 'href' => '/demands/notifications']),
        CuiButton::render(['label' => '财务视图', 'icon' => 'card', 'href' => '/demands/finance']),
        CuiButton::render(['label' => '导入指南', 'icon' => 'file', 'href' => '/demands/import/guide']),
        !empty($model['can_review']) ? CuiButton::render(['label' => '经营驾驶舱', 'icon' => 'list', 'href' => '/demands/dashboard']) : '',
    ],
]);
echo CuiSectionSearch::render('demands', '', '搜索需求标题 / RFQ 编号 / 买家');
if ($notice !== null && $notice !== '') {
    echo '<div class="alert alert-ok" role="status">' . $e($notice) . '</div>';
}
if ($error !== null && $error !== '') {
    echo '<div class="alert alert-error" role="alert">' . $e($error) . '</div>';
}
if (($model['error'] ?? '') !== '') {
    echo '<div class="alert alert-warn" role="alert">' . $e($model['error']) . '</div>';
}
if ($importJob !== null) {
    $jobStatus = (string) ($importJob['status'] ?? 'queued');
    $jobLabels = ['queued' => '排队中', 'running' => '处理中', 'done' => '已完成', 'failed' => '失败'];
    echo '<div class="service-panel" id="import-job"><div class="section-head"><h2>后台导入任务 #' . (int) ($importJob['id'] ?? 0) . '</h2><span>' . $e($jobLabels[$jobStatus] ?? $jobStatus) . ' · <a class="link" href="' . Cui::url('/demands/import/jobs') . '">全部任务</a></span></div>';
    echo '<p class="hint">文件 ' . $e((string) ($importJob['filename'] ?? '')) . ' · 行数 ' . (int) ($importJob['total_rows'] ?? 0) . '</p>';
    $jobProgressTotal = (int) ($importJob['progress_total'] ?? 0);
    $jobProgress = (int) ($importJob['progress'] ?? 0);
    $jobPercent = $jobProgressTotal > 0 ? min(100, (int) round($jobProgress / $jobProgressTotal * 100)) : ($jobStatus === 'done' ? 100 : 0);
    echo '<div class="demand-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $jobPercent . '"><span style="width:' . $jobPercent . '%"></span></div><p class="hint">进度 ' . $jobPercent . '%（' . $jobProgress . ' / ' . $jobProgressTotal . ' 组）</p>';
    if (in_array($jobStatus, ['queued', 'running'], true)) {
        echo '<form method="post" action="' . Cui::url('/demands/import/job/run') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="job_id" value="' . (int) ($importJob['id'] ?? 0) . '">'
            . CuiButton::render(['label' => '立即处理', 'variant' => 'primary', 'type' => 'submit'])
            . '<span class="hint">也可由 cron 执行 php bin/demand-import-worker.php 消费队列。</span></form>';
    } elseif ($jobStatus === 'done') {
        $batchId = (int) ($importJob['batch_id'] ?? 0);
        echo '<div class="alert alert-ok">导入完成：批次 #' . $batchId . '，新增 ' . (int) ($importJob['result']['created'] ?? 0) . ' 条，失败 ' . (int) ($importJob['result']['failed'] ?? 0) . ' 条。</div>';
        if ($batchId > 0) { echo '<a class="link" href="' . Cui::url('/demands?tab=mine&batch_id=' . $batchId . '#import-batch') . '">查看/编辑本批次 →</a>'; }
    } else {
        echo '<div class="alert alert-error">' . $e((string) ($importJob['error_text'] ?? '导入失败')) . '</div>';
    }
    echo '</div>';
}
if ($importResult !== null) {
    echo '<div class="alert alert-warn" role="status"><b>导入结果：</b>总行数 ' . (int) ($importResult['rows'] ?? 0) . '，新增 ' . (int) ($importResult['created'] ?? 0) . '，重复 ' . (int) ($importResult['duplicates'] ?? 0) . '，合并 ' . (int) ($importResult['merged'] ?? 0) . '，失败 ' . (int) ($importResult['failed'] ?? 0);
    if (!empty($importResult['idempotent'])) { echo ' <b>（重复文档，已复用批次 #' . (int) ($importResult['batch_id'] ?? 0) . '）</b>'; }
    foreach (($importResult['errors'] ?? []) as $rowError) { echo '<br><small>' . $e($rowError) . '</small>'; }
    if ((int) ($importResult['batch_id'] ?? 0) > 0) {
        echo '<a class="link" href="/demands?tab=mine&batch_id=' . (int) $importResult['batch_id'] . '#import-batch">查看/批量编辑本批次 →</a>';
        if (($importResult['errors'] ?? []) !== []) {
            echo ' · <a class="link" href="' . Cui::url('/demands/import/errors?batch_id=' . (int) $importResult['batch_id']) . '">下载错误行 CSV</a>';
        }
        echo '<form method="post" action="' . Cui::url('/demands/import/rollback') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="batch_id" value="' . (int) $importResult['batch_id'] . '">'
            . CuiButton::render(['label' => '回滚本批次', 'type' => 'submit']) . '</form>';
    }
    echo '</div>';
}
if (($model['import_batch'] ?? null) !== null) {
    $batchModel = $model['import_batch'];
    echo '<div class="service-panel" id="import-batch"><div class="section-head"><h2>导入批次 #' . (int) ($batchModel['batch']['id'] ?? 0) . ' 逐条编辑</h2><span>' . count($batchModel['items'] ?? []) . ' 条需求</span></div>';
    $batchDraftCount = 0;
    foreach ((array) ($batchModel['items'] ?? []) as $batchItem) { if ((string) ($batchItem['review_status'] ?? '') === 'draft') { $batchDraftCount++; } }
    if ($batchDraftCount > 0) {
        echo '<div class="form-actions"><form method="post" action="' . Cui::url('/demands/draft/submit-batch') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="batch_id" value="' . (int) ($batchModel['batch']['id'] ?? 0) . '">'
            . CuiButton::render(['label' => '批量提交 ' . $batchDraftCount . ' 条草稿审核', 'variant' => 'primary', 'type' => 'submit']) . '</form></div>';
    }
    $batchPreview = isset($_SESSION['demand_import_batch_preview']) && (int) ($_SESSION['demand_import_batch_preview']['batch_id'] ?? 0) === (int) ($batchModel['batch']['id'] ?? 0) ? $_SESSION['demand_import_batch_preview'] : null;
    if ($batchPreview !== null) {
        echo '<div class="alert alert-warn"><b>差异预览：</b>确认后才写库。</div>';
        $diffRows = [];
        foreach (($batchPreview['preview']['diffs'] ?? []) as $diff) { $diffRows[] = [$e($diff['rfq_no']), $e($diff['field']), $e($diff['old'] ?: '—'), $e($diff['new'])]; }
        echo '<div class="table-wrap">' . CuiTable::render(['需求编号', '字段', '原值', '新值'], $diffRows) . '</div>';
        if (($batchPreview['preview']['errors'] ?? []) !== []) { echo '<div class="alert alert-error">' . implode('<br>', array_map($e, $batchPreview['preview']['errors'])) . '</div>'; }
        echo '<form method="post" action="' . Cui::url('/demands/import/batch/apply') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="batch_id" value="' . (int) ($batchModel['batch']['id'] ?? 0) . '">'
            . CuiButton::render(['label' => '确认写库', 'variant' => 'primary', 'type' => 'submit']) . '</form>';
    }
    echo '<form method="post" action="' . Cui::url('/demands/import/batch/preview') . '" class="demand-form">' . Cui::csrfField()
        . '<input type="hidden" name="batch_id" value="' . (int) ($batchModel['batch']['id'] ?? 0) . '">'
        . '<div class="table-wrap"><table class="trace-table"><thead><tr><th>需求编号</th><th>标题</th><th>品类</th><th>截止日</th><th>审核</th><th>状态</th></tr></thead><tbody>';
    foreach ($batchModel['items'] as $item) {
        $rfqNo = (string) $item['rfq_no'];
        $editable = in_array((string) ($item['review_status'] ?? ''), ['draft', 'pending', 'needs_changes'], true);
        echo '<tr><td>' . $e($rfqNo) . '</td>'
            . '<td><input class="input" name="title[' . $e($rfqNo) . ']" value="' . $e($item['title']) . '" maxlength="160"' . ($editable ? '' : ' disabled') . '></td>'
            . '<td><input class="input" name="category_key[' . $e($rfqNo) . ']" value="' . $e($item['category_key'] ?: '') . '" maxlength="60"' . ($editable ? '' : ' disabled') . '></td>'
            . '<td><input class="input" type="date" name="deadline[' . $e($rfqNo) . ']" value="' . $e($item['deadline'] ?: '') . '"' . ($editable ? '' : ' disabled') . '></td>'
            . '<td>' . CuiBadge::render((string) ($item['review_status'] ?? ''), 'warn') . '</td><td>' . $e($item['rfq_status'] ?: '—') . '</td></tr>';
    }
    echo '</tbody></table></div>';
    echo '<div class="form-actions">' . CuiButton::render(['label' => '预览修改', 'type' => 'submit']) . '<span class="hint">逐条修改，仅待审/待补充需求可编辑。</span></div></form>';
    $linePreview = isset($_SESSION['demand_import_line_preview']) && (int) ($_SESSION['demand_import_line_preview']['batch_id'] ?? 0) === (int) ($batchModel['batch']['id'] ?? 0) ? $_SESSION['demand_import_line_preview'] : null;
    if ($linePreview !== null) {
        echo '<div class="alert alert-warn"><b>物料行差异预览：</b>确认后写库并重算需求金额。</div>';
        $lineDiffRows = [];
        foreach (($linePreview['preview']['diffs'] ?? []) as $diff) { $lineDiffRows[] = [$e($diff['rfq_no']), (int) $diff['line_no'], $e($diff['field']), $e($diff['old'] ?: '—'), $e($diff['new'])]; }
        echo '<div class="table-wrap">' . CuiTable::render(['需求编号', '行号', '字段', '原值', '新值'], $lineDiffRows) . '</div>';
        echo '<form method="post" action="' . Cui::url('/demands/import/batch/lines/apply') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="batch_id" value="' . (int) ($batchModel['batch']['id'] ?? 0) . '">'
            . CuiButton::render(['label' => '确认物料行写库', 'variant' => 'primary', 'type' => 'submit']) . '</form>';
    }
    echo '<details class="demand-import"><summary>逐物料行编辑</summary><form method="post" action="' . Cui::url('/demands/import/batch/lines/preview') . '" class="demand-form">' . Cui::csrfField()
        . '<input type="hidden" name="batch_id" value="' . (int) ($batchModel['batch']['id'] ?? 0) . '">';
    $allBatchLines = [];
    foreach ($batchModel['items'] as $item) {
        $editable = in_array((string) ($item['review_status'] ?? ''), ['draft', 'pending', 'needs_changes'], true);
        foreach (($item['lines'] ?? []) as $line) {
            $allBatchLines[] = ['rfq_no' => (string) $item['rfq_no'], 'line' => $line, 'editable' => $editable];
        }
    }
    $batchLineTotal = count($allBatchLines);
    $batchLinePageSize = 100;
    $batchLinePage = max(1, (int) ($_GET['line_page'] ?? 1));
    $batchLinePages = max(1, (int) ceil($batchLineTotal / $batchLinePageSize));
    if ($batchLinePage > $batchLinePages) { $batchLinePage = $batchLinePages; }
    $batchLineOffset = ($batchLinePage - 1) * $batchLinePageSize;
    $batchLineSlice = array_slice($allBatchLines, $batchLineOffset, $batchLinePageSize);
    if ($batchLineTotal > $batchLinePageSize) {
        $batchLineUrl = static fn (int $page): string => '/demands?' . http_build_query(['tab' => $tab, 'batch_id' => (int) ($batchModel['batch']['id'] ?? 0), 'line_page' => $page]) . '#import-batch';
        echo '<div class="demand-line-pager"><span>物料行 ' . ($batchLineOffset + 1) . '–' . min($batchLineTotal, $batchLineOffset + $batchLinePageSize) . ' / ' . $batchLineTotal . '</span>';
        if ($batchLinePage > 1) { echo '<a class="link" href="' . Cui::url($batchLineUrl($batchLinePage - 1)) . '">上一页</a>'; }
        if ($batchLinePage < $batchLinePages) { echo '<a class="link" href="' . Cui::url($batchLineUrl($batchLinePage + 1)) . '">下一页</a>'; }
        echo '</div>';
    }
    echo '<div class="table-wrap"><table class="trace-table"><thead><tr><th>需求</th><th>行</th><th>料号</th><th>名称</th><th>数量</th><th>单位</th><th>目标单价</th><th>到货日</th></tr></thead><tbody>';
    foreach ($batchLineSlice as $entry) {
            $rfqNo = $entry['rfq_no'];
            $line = $entry['line'];
            $editable = $entry['editable'];
            $ln = (int) ($line['line_no'] ?? 0);
            $prefix = 'line_';
            echo '<tr><td>' . $e($rfqNo) . '</td><td>' . $ln . '</td>'
                . '<td><input class="input" name="' . $prefix . 'material_part[' . $e($rfqNo) . '][' . $ln . ']" value="' . $e($line['material_part'] ?? '') . '"' . ($editable ? '' : ' disabled') . '></td>'
                . '<td><input class="input" name="' . $prefix . 'material_name[' . $e($rfqNo) . '][' . $ln . ']" value="' . $e($line['material_name'] ?? '') . '"' . ($editable ? '' : ' disabled') . '></td>'
                . '<td><input class="input" type="number" min="0.0001" step="0.0001" name="' . $prefix . 'quantity[' . $e($rfqNo) . '][' . $ln . ']" value="' . $e((string) ($line['quantity'] ?? 0)) . '"' . ($editable ? '' : ' disabled') . '></td>'
                . '<td><input class="input" name="' . $prefix . 'unit[' . $e($rfqNo) . '][' . $ln . ']" value="' . $e($line['unit'] ?? '') . '"' . ($editable ? '' : ' disabled') . '></td>'
                . '<td><input class="input" type="number" min="0" step="0.0001" name="' . $prefix . 'target_price[' . $e($rfqNo) . '][' . $ln . ']" value="' . $e((string) ($line['target_price'] ?? 0)) . '"' . ($editable ? '' : ' disabled') . '></td>'
                . '<td><input class="input" type="date" name="' . $prefix . 'need_date[' . $e($rfqNo) . '][' . $ln . ']" value="' . $e($line['need_date'] ?: '') . '"' . ($editable ? '' : ' disabled') . '></td></tr>';
    }
    echo '</tbody></table></div><div class="form-actions">' . CuiButton::render(['label' => '预览当前页物料行修改', 'type' => 'submit']) . '<span class="hint">每次只提交当前 100 行；翻页修改后分别预览。</span></div></form></details>';
    echo '<div class="form-actions"><form method="post" action="' . Cui::url('/demands/import/batch/update') . '" class="demand-inline-form">' . Cui::csrfField()
        . '<input type="hidden" name="batch_id" value="' . (int) ($batchModel['batch']['id'] ?? 0) . '">'
        . '<input class="input" name="title" placeholder="统一标题（可选）"><input class="input" name="category_key" placeholder="统一品类（可选）"><input class="input" type="date" name="deadline">'
        . CuiButton::render(['label' => '统一批量更新', 'type' => 'submit']) . '</form></div></div>';
}
if ($importPreview !== null) {    echo '<div class="service-panel demand-import-preview" id="import-preview"><div class="section-head"><h2>导入预览</h2><span>' . count($importPreview['groups'] ?? []) . ' 条需求 · ' . (int) ($importPreview['rows'] ?? 0) . ' 行物料 · 合并 ' . (int) ($importPreview['merged'] ?? 0) . ' 行</span></div>';
    echo '<div class="alert alert-warn">确认后才写入数据库；可先取消返回修改。</div>';
    $savedMappings = [];
    try {
        if ((int) ($viewer['id'] ?? 0) > 0 && (array) ($importPreview['headers'] ?? []) !== []) {
            $savedMappings = (new DemandImportMappingService(Database::pdo()))->listFor((int) $viewer['id']);
        }
    } catch (Throwable) {}
    if ($savedMappings !== []) {
        echo '<div class="form-actions"><span class="hint">已保存的列映射：</span>';
        foreach ($savedMappings as $savedMapping) {
            echo '<form method="post" action="' . Cui::url('/demands/import/mapping/apply') . '" class="demand-inline-form">' . Cui::csrfField()
                . '<input type="hidden" name="mapping_id" value="' . (int) $savedMapping['id'] . '">'
                . CuiButton::render(['label' => '使用 ' . (string) $savedMapping['name'], 'type' => 'submit']) . '</form>';
        }
        echo '</div>';
    }
    $previewRows = [];
    foreach (($importPreview['groups'] ?? []) as $group) {
        $needsCompletion = str_contains((string) ($group['spec'] ?? ''), '待补充') || str_contains((string) ($group['quality_requirements'] ?? ''), '待补充');
        $previewRows[] = [$e($group['title']), $e($group['category_key'] ?: '未分类'), count($group['lines']), Cui::money(array_sum(array_map(static fn (array $line): float => (float) $line['quantity'] * (float) $line['target_price'], $group['lines']))), $needsCompletion ? '待补规格/品质' : '—'];
    }
    echo CuiTable::render(['需求标题', '品类', '物料行', '目标合计', '补充提示'], $previewRows);
    $sampleRows = [];
    foreach (($importPreview['groups'] ?? []) as $group) {
        foreach (($group['lines'] ?? []) as $line) {
            if (count($sampleRows) >= 20) { break 2; }
            $sampleRows[] = [$e($group['title']), $e($line['material_part'] ?? ''), $e($line['brand'] ?? ''), $e($line['package_type'] ?? ''), $e((string) ($line['quantity'] ?? 0)), Cui::money((float) ($line['target_price'] ?? 0)), $e((string) ($line['need_date'] ?? ''))];
        }
    }
    if ($sampleRows !== []) {
        echo '<h3>物料行样例（前 20 行）</h3>';
        echo CuiTable::render(['需求标题', '料号', '品牌', '封装', '数量', '目标单价', '到货日'], $sampleRows);
    }
    $previewErrors = array_values((array) ($importPreview['errors'] ?? []));
    if ($previewErrors !== []) {
        $shown = array_slice($previewErrors, 0, 20);
        echo '<div class="alert alert-error"><b>校验错误：</b>' . implode('<br>', array_map($e, $shown));
        if (count($previewErrors) > 20) { echo '<br>……另有 ' . (count($previewErrors) - 20) . ' 条错误，请修正文件后重新上传。'; }
        echo '</div>';
        echo '<div class="form-actions"><a class="btn" href="' . Cui::url('/demands/import/errors/preview') . '">下载全部错误行 CSV</a></div>';
    }
    $previewGroups = (array) ($importPreview['groups'] ?? []);
    $previewHeaders = array_values((array) ($importPreview['headers'] ?? []));
    if ($previewGroups === [] && $previewHeaders !== []) {
        $mappingFields = ['title' => '需求标题 *', 'material_part' => '料号 *', 'quantity' => '数量 *', 'target_price' => '目标单价', 'need_date' => '到货日期', 'brand' => '品牌', 'package_type' => '封装', 'params_text' => '参数', 'unit' => '单位', 'spec' => '技术规格', 'quality' => '品质要求', 'note' => '备注'];
        $currentMapping = (array) ($importPreview['mapping'] ?? []);
        echo '<div class="alert alert-warn"><b>未自动识别表头。</b>请把下列字段映射到文档列；带 * 为必填，确认后才写库。</div>';
        echo '<form method="post" action="' . Cui::url('/demands/import/mapping') . '" class="demand-form">' . Cui::csrfField();
        foreach ($mappingFields as $field => $label) {
            echo '<label class="filter-group"><span>' . $e($label) . '</span><select class="input" name="mapping[' . $e($field) . ']"><option value="">不导入</option>';
            foreach ($previewHeaders as $idx => $headerText) {
                $selected = isset($currentMapping[$field]) && (int) $currentMapping[$field] === $idx ? ' selected' : '';
                echo '<option value="' . $idx . '"' . $selected . '>' . $e(($idx + 1) . '. ' . $headerText) . '</option>';
            }
            echo '</select></label>';
        }
        echo '<label class="filter-group"><span>保存为我的映射（可选）</span><input class="input" name="mapping_name" maxlength="80" placeholder="如：华强北供应商表头"></label>';
        echo '<div class="form-actions">' . CuiButton::render(['label' => '应用列映射并预览', 'variant' => 'primary', 'type' => 'submit'])
            . CuiButton::render(['label' => '保存映射并预览', 'type' => 'submit', 'attrs' => ['formaction' => Cui::url('/demands/import/mapping/save')]])
            . '</div></form>';
    } else {
        echo '<form method="post" action="' . Cui::url('/demands/import') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="preview_token" value="1">'
            . CuiButton::render(['label' => '确认导入', 'variant' => 'primary', 'type' => 'submit'])
            . '<a class="link" href="/demands?tab=mine">取消</a></form>';
    }
    echo '</div>';
}
if (($model['reminders'] ?? []) !== []) {
    echo '<div class="alert alert-warn" role="status"><b>即将截止：</b>';
    $reminderParts = [];
    foreach ($model['reminders'] as $reminder) {
        $reminderParts[] = '<a class="link" href="/demands?tab=square&rfq_no=' . $e(rawurlencode((string) $reminder['rfq_no'])) . '">' . $e($reminder['title']) . '</a>（' . (int) $reminder['days_left'] . ' 天）';
    }
    echo implode('、', $reminderParts) . '</div>';
}

if (!empty($model['can_publish'])) {
    $categories = MaterialCategory::all();
    $tpl = $model['selected_template'] ?? null;
    $tplData = is_array($tpl) ? $tpl : [];
    $tplLines = is_array($tplData['lines'] ?? null) ? $tplData['lines'] : [];
    $tplHasMoreLines = count($tplLines) > 1;
    $tplCurrency = (string) ($tplData['currency'] ?? 'CNY');
    $tplAdvanced = (float) ($tplData['package_price'] ?? 0) > 0
        || ($tplCurrency !== '' && $tplCurrency !== 'CNY')
        || trim((string) ($tplData['datasheet_file_key'] ?? '')) !== ''
        || trim((string) ($tplData['note'] ?? '')) !== '';
    $renderLine = static function (int $index, array $line) use ($e): string {
        $field = static function (string $label, string $name, string $value, string $placeholder, string $type = 'text', string $extra = '') use ($e): string {
            $ariaLabel = rtrim(str_replace('*', '', $label));
            return '<label class="publish-line-field"><span>' . $e($label) . '</span>'
                . '<input class="input" type="' . $type . '" name="' . $name . '[]" value="' . $e($value) . '"'
                . ' placeholder="' . $e($placeholder) . '" aria-label="' . $e($ariaLabel) . '"' . $extra . '></label>';
        };
        return '<div class="publish-line" data-line="' . ($index + 1) . '" role="group" aria-label="物料行 ' . ($index + 1) . '">'
            . $field('料号 *', 'material_part', (string) ($line['material_part'] ?? ''), '如 TE-170364-1')
            . $field('名称', 'material_name', (string) ($line['material_name'] ?? ''), '可选')
            . $field('数量', 'quantity', (string) ($line['quantity'] ?? ''), '0', 'number', ' min="0" step="0.0001"')
            . $field('单位', 'unit', (string) ($line['unit'] ?? 'pcs'), 'pcs')
            . $field('目标单价', 'target_price', (string) ($line['target_price'] ?? ''), '0.00', 'number', ' min="0" step="0.0001"')
            . $field('到货日', 'need_date', (string) ($line['need_date'] ?? ''), '', 'date')
            . $field('备注', 'line_note', (string) ($line['note'] ?? ''), '可选')
            . '</div>';
    };
    echo '<section class="service-panel demand-publish" id="demand-publish">';
    echo '<div class="publish-head"><div class="publish-head-main">'
        . '<span class="publish-kicker">发布采购需求</span>'
        . '<h2>把需求说清楚，供应商才能报准价</h2>'
        . '<p class="publish-sub">填写标题、规格与物料行，提交后由平台审核；审核通过进入需求广场，供应商承接并报价。</p>'
        . '</div><div class="publish-head-side">'
        . '<a class="publish-alt" href="#demand-ai">用 AI / 文档快速填充 →</a>'
        . '<ol class="publish-steps" aria-label="发布流程">'
        . '<li class="is-current"><span>1</span>填写</li><li><span>2</span>平台审核</li><li><span>3</span>供应商承接报价</li>'
        . '</ol></div></div>';
    if (($model['templates'] ?? []) !== []) {
        echo '<div class="publish-templates"><span>我的模板</span>';
        foreach ($model['templates'] as $template) {
            echo '<a class="publish-template" href="/demands?template=' . (int) $template['id'] . '#demand-publish">' . $e($template['name']) . '</a>';
        }
        echo '</div>';
    }
    echo '<form method="post" action="' . Cui::url('/demands/publish') . '" class="publish-form">' . Cui::csrfField();
    echo '<div class="publish-block"><div class="publish-block-head"><h3>基本信息</h3><span>带 * 为必填</span></div>'
        . '<div class="publish-grid publish-grid-2">'
        . '<label class="publish-field publish-field-full"><span>需求标题 *</span><input class="input" name="title" required minlength="4" maxlength="160" value="' . $e((string) ($tplData['title'] ?? '')) . '" placeholder="如：2026Q4 连接器集中采购"></label>'
        . '<label class="publish-field"><span>物料类别</span><select class="input" name="category_key"><option value="">未分类</option>';
    foreach ($categories as $key => $category) {
        echo '<option value="' . $e($key) . '"' . ((string) ($tplData['category_key'] ?? '') === (string) $key ? ' selected' : '') . '>' . $e((string) ($category['name'] ?? $key)) . '</option>';
    }
    echo '</select></label>'
        . '<label class="publish-field"><span>报价截止日</span><input class="input" type="date" name="deadline"></label>'
        . '</div></div>';
    echo '<div class="publish-block"><div class="publish-block-head"><h3>需求内容</h3><span>描述越具体，报价越准确</span></div><div class="publish-grid">';
$richName='spec'; $richValue=(string) ($tplData['spec'] ?? ''); $richPlaceholder='型号 / 封装 / 参数 / 工作温度 / 镀层 / 认证等；关联规格书时请填写文件 key'; $richRows=3; $richIssueId=0; $richFieldKey=''; $richDisabled=false; $richNoUpload=true; require PLATFORM_PATH . '/views/components/rich-editor.php';
$richName='quality_requirements'; $richValue=(string) ($tplData['quality_requirements'] ?? ''); $richPlaceholder='原厂/授权、COC、批次追溯、AQL、包装、交期、质保'; $richRows=3; $richIssueId=0; $richFieldKey=''; $richDisabled=false; $richNoUpload=true; require PLATFORM_PATH . '/views/components/rich-editor.php';
echo '</div></div>';
    echo '<div class="publish-block"><div class="publish-block-head"><h3>物料明细</h3><span>第 1 行必填，第 2 / 3 行可选</span></div>'
        . '<div class="publish-lines">'
        . '<div class="publish-line-head" aria-hidden="true"><span>料号 *</span><span>名称</span><span>数量</span><span>单位</span><span>目标单价</span><span>到货日</span><span>备注</span></div>'
        . $renderLine(0, $tplLines[0] ?? [])
        . '<details class="publish-more-lines"' . ($tplHasMoreLines ? ' open' : '') . '><summary>添加第 2 / 3 行物料（可选）</summary>'
        . $renderLine(1, $tplLines[1] ?? [])
        . $renderLine(2, $tplLines[2] ?? [])
        . '</details></div>'
        . '<p class="publish-hint">料号必填；数量、目标单价与到货日建议填写，供应商报价会更准确。更多物料可提交后用「上传需求文档批量生成」。</p>'
        . '</div>';
    echo '<details class="publish-advanced"' . ($tplAdvanced ? ' open' : '') . '><summary>更多设置 <small>打包价、币种、规格书、补充说明（可选）</small></summary>'
        . '<div class="publish-grid publish-grid-2">'
        . '<label class="publish-field"><span>打包价格</span><input class="input" type="number" min="0" step="0.01" name="package_price" value="' . $e((string) ($tplData['package_price'] ?? 0)) . '"></label>'
        . '<label class="publish-field"><span>币种</span><input class="input" name="currency" value="' . $e($tplCurrency !== '' ? $tplCurrency : 'CNY') . '" maxlength="3"></label>'
        . '<label class="publish-field publish-field-full"><span>规格书文件 key</span><input class="input" name="datasheet_file_key" value="' . $e((string) ($tplData['datasheet_file_key'] ?? '')) . '" placeholder="已上传文件 key，可选"></label>'
        . '<label class="publish-field publish-field-full"><span>补充说明</span><input class="input" name="note" maxlength="500" value="' . $e((string) ($tplData['note'] ?? '')) . '" placeholder="验收地址、付款方式、包装等"></label>'
        . '</div></details>';
    echo '<div class="publish-submit"><div class="publish-submit-copy"><b>提交后进入平台审核</b><span>审核通过后展示到需求广场；可在「我发布的」查看进度与 Trace。</span></div>'
        . CuiButton::render(['label' => '提交平台审核', 'variant' => 'primary', 'type' => 'submit'])
        . '</div></form>';
    echo '<details class="demand-import publish-import" id="demand-import"><summary>上传需求文档批量生成（CSV / XLSX / DOCX / PDF / TXT，&#8804;2000 行）</summary>';
    echo '<form method="post" action="' . Cui::url('/demands/import') . '" enctype="multipart/form-data" class="demand-form">' . Cui::csrfField();
    echo '<div class="form-actions"><a class="btn" href="' . Cui::url('/demands/import/template') . '">下载标准 XLSX 模板</a><span class="hint">相同“需求标题”自动合并；自动识别常见表头别名与逗号/分号/制表符；可一次选多份同表头文档；Word 表格优先；PDF 仅支持文本层。</span></div>';
    echo '<label class="filter-group demand-wide"><span>需求文档（&#8804;8MB/份；CSV / XLSX / DOCX / PDF / TXT，可多选）</span><input class="input" type="file" name="csv_file[]" multiple accept=".csv,.xlsx,.docx,.pdf,.txt,text/csv,text/plain,application/pdf,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.openxmlformats-officedocument.wordprocessingml.document"></label>';
    echo '<label class="filter-group demand-wide"><span>或直接粘贴 CSV</span><textarea class="input" name="csv_text" rows="4" placeholder="需求标题,物料类别,技术规格,品质要求,报价截止日,打包价格,币种,料号,物料名称,数量,单位,目标单价,到货日期"></textarea></label>';
    echo '<label class="filter-group"><span><input type="checkbox" name="draft" value="1"> 仅保存草稿（不提交平台审核，可在「我发布的」稍后提交）</span></label>';
    echo '<div class="form-actions">' . CuiButton::render(['label' => '预览导入', 'type' => 'submit', 'attrs' => ['formaction' => Cui::url('/demands/import/preview')]]) . CuiButton::render(['label' => '直接导入', 'type' => 'submit']) . CuiButton::render(['label' => '后台导入', 'type' => 'submit', 'attrs' => ['formaction' => Cui::url('/demands/import/async')]]) . '</div></form>';
    echo '</details>';
    echo '<details class="demand-import"><summary>大文件分片上传（超过 8MB；自动拆分为 1MB 分片，完成后进入后台导入队列）</summary>'
        . '<div class="filter-group demand-wide"><span>选择文档（CSV / XLSX / DOCX / PDF / TXT，≤50MB）</span><input class="input" type="file" id="chunkFile" accept=".csv,.xlsx,.docx,.pdf,.txt"></div>'
        . '<div class="form-actions">' . CuiButton::render(['label' => '开始分片上传', 'type' => 'button', 'attrs' => ['id' => 'chunkUpload']]) . '<span class="hint" id="chunkProgress">未开始</span></div>'
        . '<p class="hint">分片仅写入私有目录，完成后拼装解析并入队；不建议在移动网络下上传超大文件。</p>'
        . '<div id="chunkUploadConfig" hidden data-csrf="' . CuiHtml::e(Cui::csrf()) . '" data-endpoint="' . CuiHtml::e(Cui::url('/demands/import/chunk')) . '" data-redirect="' . CuiHtml::e(Cui::url('/demands')) . '"></div>'
        . '</details>';
    echo '</section>';
} else {
    echo '<section class="service-panel demand-login-cta" id="demand-publish"><div>'
        . '<span class="publish-kicker">发布采购需求</span><h2>登录后发布需求</h2>'
        . '<p>发布后由平台审核，通过后进入需求广场，供应商承接并报价；也可先上传需求文档批量生成草稿。</p>'
        . '</div>' . CuiButton::render(['label' => '登录后发布', 'variant' => 'primary', 'icon' => 'plus', 'href' => '/login?next=' . rawurlencode('/demands#demand-publish')]) . '</section>';
}

$aiDraft = $_SESSION['demand_ai_parse'] ?? null;
$aiIsDocument = is_array($aiDraft) && (string) ($aiDraft['source'] ?? '') === 'document';
$aiGroupCount = is_array($aiDraft) ? max(1, (int) ($aiDraft['groups'] ?? 1)) : 0;
$aiRowCount = is_array($aiDraft) ? (int) ($aiDraft['rows'] ?? 0) : 0;
$aiMergedCount = is_array($aiDraft) ? (int) ($aiDraft['merged'] ?? 0) : 0;
$aiWarnings = is_array($aiDraft) ? array_values((array) ($aiDraft['warnings'] ?? [])) : [];
$aiStep = is_array($aiDraft) ? 3 : 1;
$aiSteps = [];
foreach (['填写或上传', '解析预览', '确认发布', '平台审核', '供应商承接报价'] as $aiStepIndex => $aiStepLabel) {
    $aiStepNo = $aiStepIndex + 1;
    $aiSteps[] = ['label' => $aiStepLabel, 'done' => $aiStepNo < $aiStep, 'current' => $aiStepNo === $aiStep];
}
echo '<section class="service-panel demand-ai" id="demand-ai">';
echo '<details class="ai-collapse"' . (is_array($aiDraft) ? ' open' : '') . '>';
echo '<summary class="ai-collapse-summary"><span class="ai-collapse-icon">' . Cui::icon('scan') . '</span>'
    . '<span class="ai-collapse-copy"><b>AI 需求解析</b><small>文字或需求文档一键生成结构化草稿（可选）</small></span>'
    . '<span class="ai-collapse-badge">' . (is_array($aiDraft) ? '已生成草稿' : '省时') . '</span></summary>';
echo '<form method="post" action="' . Cui::url('/demands/ai/parse') . '" enctype="multipart/form-data" class="demand-form ai-form">' . Cui::csrfField();
echo '<div class="section-head ai-head"><div class="ai-head-main">'
    . '<h2>' . Cui::icon('scan') . 'AI 需求解析</h2>'
    . '<p class="ai-sub">文字或需求文档 → 结构化草稿；发布后经平台审核进入需求广场，由供应商承接报价。</p>'
    . '<div class="ai-tags"><span class="ai-tag">离线可用</span><span class="ai-tag">多需求一次发布</span><span class="ai-tag">批次可回滚</span></div>'
    . '</div><div class="ai-tools">'
    . '<label class="ai-file-pick" title="上传需求文档（CSV / XLSX / DOCX / PDF / TXT）">' . Cui::icon('upload')
    . '<input class="ai-file-input" type="file" name="ai_file" data-ai-file accept=".csv,.xlsx,.docx,.pdf,.txt,.md,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/pdf">'
    . '<span data-ai-file-label aria-live="polite">选择需求文档</span></label>'
    . CuiButton::render(['label' => 'AI 解析', 'variant' => 'primary', 'type' => 'submit', 'icon' => 'scan'])
    . '</div></div>';
echo '<div class="ai-flow">' . CuiStepper::render($aiSteps)
    . '<span class="ai-flow-note">草稿确认前不会创建需求' . (is_array($aiDraft) ? '；文档批次可在「我发布的」整批回滚' : '') . '</span></div>';
echo '<div class="ai-grid"><div class="ai-input">'
    . '<div class="ai-input-head"><label class="ai-label" for="ai-text">文字描述（可选）</label><span class="ai-counter" data-ai-counter>0 字</span></div>'
    . '<textarea class="input" id="ai-text" name="text" rows="3" data-ai-text placeholder="例：采购 TE 170364-1 连接器 5000 个，目标价 1.75 元，2026-12-15 到货；STM32F103C8T6 120 颗，目标价 9.8 元"></textarea>'
    . '<p class="ai-note">支持换行或分号分隔多条；自动识别标题、品类、料号、数量、单位、目标价、到货日；识别置信度与待补充项会在预览中标出。</p>'
    . '</div><aside class="ai-aside" data-ai-drop><div class="ai-aside-head"><b>上传需求文档</b><span>批量识别</span></div>'
    . '<ul class="ai-facts">'
    . '<li><b>格式</b>CSV / XLSX / DOCX / PDF / TXT</li>'
    . '<li><b>上限</b>单文件 ≤8MB，单次 ≤2000 行</li>'
    . '<li><b>自动</b>表头识别、重复物料行合并、缺规格/品质兜底为“待补充”</li>'
    . '<li><b>产出</b>按“需求标题”分组，可一次发布多条需求</li>'
    . '</ul>'
    . '<div class="ai-aside-foot"><a class="link" href="' . Cui::url('/demands/import/template') . '">下载标准 XLSX 模板</a>'
    . '<span>也可把文件拖到本卡片</span><span>当前解析方式：离线规则（可接入大模型）</span></div></aside></div>';
echo '</form>';
if (!is_array($aiDraft)) {
    echo '<p class="ai-empty">尚未解析：填写文字或选择文档后点「AI 解析」，草稿会显示在这里。</p>';
} else {
    $aiSourceText = $aiIsDocument
        ? '文档 ' . $e((string) ($aiDraft['filename'] ?? '')) . ' · ' . $aiGroupCount . ' 条需求 / ' . $aiRowCount . ' 行物料' . ($aiMergedCount > 0 ? ' · 自动合并 ' . $aiMergedCount . ' 行' : '')
        : '文字解析 · 品类 ' . $e((string) ($aiDraft['category_key'] ?? '未识别'));
    echo '<div class="ai-result"><div class="ai-result-head"><div class="ai-result-title">'
        . '<div class="ai-result-titleline"><b>' . $e((string) ($aiDraft['title'] ?? '')) . '</b><span class="ai-draft-badge">草稿</span></div>'
        . '<span class="ai-result-sub">' . $aiSourceText . ' · ' . $e((string) ($aiDraft['provider_label'] ?? '')) . ' · ' . $e((string) ($aiDraft['parsed_at'] ?? '')) . '</span></div>'
        . '<div class="ai-result-kpis">'
        . '<span><b>' . (int) ($aiDraft['confidence'] ?? 0) . '%</b>置信度</span>'
        . '<span><b>' . $aiGroupCount . '</b>需求</span>'
        . '<span><b>' . $aiRowCount . '</b>物料行</span>'
        . '<span><b>' . $aiMergedCount . '</b>合并行</span>'
        . ($aiWarnings !== [] ? '<span class="is-warn"><b>' . count($aiWarnings) . '</b>待修正</span>' : '<span class="is-ok"><b>0</b>待修正</span>')
        . '</div></div><div class="ai-result-body">';
    $aiShowGroup = $aiIsDocument && $aiGroupCount > 1;
    $aiHeaders = $aiShowGroup ? ['需求', '料号', '名称', '数量', '单位', '目标单价'] : ['料号', '名称', '数量', '单位', '目标单价'];
    $aiRows = [];
    foreach ((array) ($aiDraft['lines'] ?? []) as $line) {
        $aiRow = [$e((string) ($line['material_part'] ?? '')), $e((string) ($line['material_name'] ?? '')), $e((string) ($line['quantity'] ?? 0)), $e((string) ($line['unit'] ?? '个')), Cui::money((float) ($line['target_price'] ?? 0))];
        if ($aiShowGroup) { array_unshift($aiRow, $e((string) ($line['group_title'] ?? ''))); }
        $aiRows[] = $aiRow;
    }
    echo CuiTable::render($aiHeaders, array_slice($aiRows, 0, 20));
    if (count($aiRows) > 20) {
        echo '<p class="ai-more">仅预览前 20 行，共 ' . count($aiRows) . ' 行；发布后可在需求/批次详情中查看全部物料行。</p>';
    }
    if ($aiWarnings !== []) {
        echo '<div class="alert alert-warn">' . implode('<br>', array_map($e, array_slice($aiWarnings, 0, 10))) . (count($aiWarnings) > 10 ? '<br>……另有 ' . (count($aiWarnings) - 10) . ' 行有误，可改用「上传需求文档批量生成」查看逐行错误' : '') . '</div>';
    }
    echo '</div><div class="ai-result-foot"><div class="ai-actions">';
    if ($aiIsDocument) {
        echo '<form method="post" action="' . Cui::url('/demands/ai/publish-batch') . '" class="demand-inline-form">' . Cui::csrfField() . CuiButton::render(['label' => '批量发布 ' . $aiGroupCount . ' 条需求（可回滚）', 'variant' => 'primary', 'type' => 'submit']) . '</form>';
    } else {
        echo '<form method="post" action="' . Cui::url('/demands/ai/publish') . '" class="demand-inline-form">' . Cui::csrfField() . CuiButton::render(['label' => '确认发布需求', 'variant' => 'primary', 'type' => 'submit']) . '</form>';
    }
    echo '<form method="post" action="' . Cui::url('/demands/ai/discard') . '" class="demand-inline-form">' . Cui::csrfField() . CuiButton::render(['label' => '丢弃', 'type' => 'submit']) . '</form></div>'
        . '<p class="ai-after">确认发布后：平台审核（运营按信用评级复核）→ 通过后展示在需求广场 → 供应商承接并报价' . ($aiIsDocument ? '；本次文档批次可在「我发布的」整批回滚。' : '。') . '</p>'
        . '</div></div>';
}
echo '</details>';
echo '</section>';

echo '<div class="kpis demand-kpis">';
foreach (($model['kpis'] ?? []) as $kpi) {
    echo '<div class="kpi"><b>' . $e($kpi['value']) . '</b><span>' . $e($kpi['label']) . '</span><em>' . $e($kpi['hint']) . '</em></div>';
}
echo '</div>';

if (($model['detail'] ?? null) !== null) {
    $focusRfq = (array) $model['detail']['rfq'];
    $focusProfile = (array) ($model['detail']['profile'] ?? []);
    $focusStatus = (string) ($focusRfq['status'] ?? '');
    $focusQuotes = count((array) ($model['detail']['quotes'] ?? []));
    $focusRecs = count((array) ($model['recommendations'] ?? []));
    $focusRole = (string) ($model['viewer']['role'] ?? '');
    $focusPrimary = ['label' => '查看完整详情', 'href' => '#demand-detail'];
    if ($focusStatus === 'submitted' && $focusRole === 'admin') { $focusPrimary = ['label' => '去审核需求', 'href' => '#demand-detail']; }
    elseif ($focusQuotes > 0 && in_array($focusRole, ['buyer', 'admin'], true)) { $focusPrimary = ['label' => '对比 ' . $focusQuotes . ' 条报价并授标', 'href' => '#demand-detail']; }
    elseif ($focusStatus === 'open' && $focusRole !== 'buyer') { $focusPrimary = ['label' => '查看需求并报价', 'href' => '#demand-detail']; }
    elseif ($focusStatus === 'awarded') { $focusPrimary = ['label' => '查看订单与资金', 'href' => '/buyer/orders']; }
    echo '<div class="demand-action-bar"><div class="dab-main"><span class="cat-kicker">当前聚焦需求</span><b>' . $e((string) ($focusRfq['title'] ?? '')) . '</b><span>' . $e((string) ($focusRfq['rfq_no'] ?? '')) . ' · ' . $e((string) ($focusProfile['category_key'] ?? '')) . ' · 状态 ' . $e($focusStatus) . '</span></div>';
    echo '<div class="dab-metrics"><span>物料目标 <b>' . Cui::money((float) ($focusProfile['estimated_total'] ?? 0)) . '</b></span><span>报价 <b>' . $focusQuotes . '</b></span><span>推荐 <b>' . $focusRecs . '</b></span></div>';
    echo '<a class="btn btn-primary" href="' . $e(Cui::url($focusPrimary['href'])) . '">' . $e($focusPrimary['label']) . ' →</a></div>';
}

echo '<nav class="demand-tabs" aria-label="需求视图">';
foreach (($model['tabs'] ?? []) as $item) {
    echo '<a class="demand-tab' . (!empty($item['active']) ? ' is-active' : '') . '" href="' . $e($item['href']) . '"' . (!empty($item['active']) ? ' aria-current="page"' : '') . '>'
        . $e($item['label']) . '<span>' . (int) $item['count'] . '</span></a>';
}
echo '</nav>';

$summary = array_merge(
    ['count' => 0, 'estimated_total' => 0, 'package_total' => 0, 'avg_estimated' => 0],
    is_array($model['summary'] ?? null) ? $model['summary'] : []
);
echo '<div class="demand-amount-summary"><b>当前视图 ' . (int) $summary['count'] . ' 条需求</b>'
    . '<span>物料目标合计 <strong>' . Cui::money((float) $summary['estimated_total']) . '</strong></span>'
    . '<span>打包价合计 <strong>' . Cui::money((float) $summary['package_total']) . '</strong></span>'
    . '<span>单需求均值 <strong>' . Cui::money((float) $summary['avg_estimated']) . '</strong></span></div>';

echo '<div class="demand-layout">';
echo '<section class="service-panel demand-list"><div class="section-head"><h2>需求列表</h2><span>' . count(($model['items'] ?? [])) . ' 条</span></div>';
if (($model['items'] ?? []) === []) {
    echo CuiEmpty::render('暂无需求', $tab === 'square' ? '审核通过的需求会展示在这里。' : '发布需求后会出现在这里。');
} else {
    $amountRows = [];
    foreach ($model['items'] as $row) {
        $amountRows[] = [
            $e($row['rfq']['rfq_no']),
            $e($row['rfq']['title']),
            Cui::money((float) ($row['profile']['estimated_total'] ?? 0)),
            Cui::money((float) ($row['profile']['package_price'] ?? 0)),
            CuiBadge::render((string) ($row['profile']['review_status'] ?? ''), 'warn'),
        ];
    }
    $amountRows[] = ['<b>合计</b>', '<b>' . (int) $summary['count'] . ' 条</b>', '<b>' . Cui::money((float) $summary['estimated_total']) . '</b>', '<b>' . Cui::money((float) $summary['package_total']) . '</b>', ''];
    echo '<div class="table-wrap">' . CuiTable::render(['需求编号', '标题', '物料目标合计', '打包价', '审核状态'], $amountRows) . '</div>';
    foreach ($model['items'] as $row) {
        $rfq = $row['rfq'];
        $profile = $row['profile'];
        echo '<article class="demand-card">';
        echo '<div class="demand-card-head"><a href="' . $e($detailUrl($row)) . '">' . $e($rfq['title']) . '</a><div>' . $reviewBadge((string) $profile['review_status']) . ' ' . $rfqBadge((string) $rfq['status']) . '</div></div>';
        echo '<div class="demand-card-meta"><span>编号 ' . $e($rfq['rfq_no']) . '</span><span>发布方 ' . $e($profile['buyer_name']) . '</span><span>类别 ' . $e($categoryName((string) $profile['category_key'])) . '</span><span>截止 ' . $e($rfq['deadline'] ?: '未设置') . '</span><span>报价 ' . (int) $rfq['quote_count'] . '</span><span>物料合计 ' . Cui::money((float) ($profile['estimated_total'] ?? 0)) . '</span><span>打包价 ' . Cui::money((float) ($profile['package_price'] ?? 0)) . '</span></div>';
        $specText = (string) ($profile['spec_text'] ?? '');
        $specPlain = RichText::plainText($specText);
        $creditLevel = (string) ($profile['credit_level'] ?? '—');
        $creditScore = (int) ($profile['credit_score'] ?? 0);
        echo '<p class="demand-card-spec">' . $e(mb_substr($specPlain, 0, 140)) . (mb_strlen($specPlain) > 140 ? '…' : '') . '</p>';
        echo '<div class="demand-card-foot"><span>信用 ' . $e($creditLevel) . ' · ' . $creditScore . ' 分</span><a class="link" href="' . $e($detailUrl($row)) . '">查看 Trace →</a></div>';
        echo '</article>';
    }
}
echo '</section>';

echo '<aside class="service-panel demand-detail" id="demand-detail">';
if ($detail === null) {
    echo CuiEmpty::render('选择一条需求', '点击左侧需求查看规格、报价、承接与完整 Trace。');
} else {
    $rfq = $detail['rfq'];
    $profile = $detail['profile'];
    $isOwner = ((int) ($viewer['id'] ?? 0)) > 0 && (int) $profile['buyer_id'] === (int) ($viewer['id'] ?? 0);
    echo '<div class="section-head"><h2>' . $e($rfq['title']) . '</h2><span>' . $rfqBadge((string) $rfq['status']) . '</span></div>';
    echo '<div class="demand-meta-grid">';
    echo '<div><span>需求编号</span><b>' . $e($rfq['rfq_no']) . '</b></div>';
    echo '<div><span>发布方</span><b>' . $e($profile['buyer_name']) . '</b></div>';
    echo '<div><span>信用评级</span><b>' . $e($profile['credit_level']) . ' · ' . (int) $profile['credit_score'] . ' 分</b></div>';
    echo '<div><span>打包价格</span><b>' . Cui::money((float) $profile['package_price']) . '</b></div>';
    echo '<div><span>物料目标合计</span><b>' . Cui::money((float) ($profile['estimated_total'] ?? 0)) . '</b></div>';
    echo '<div><span>报价截止</span><b>' . $e($rfq['deadline'] ?: '未设置') . '</b></div>';
    echo '<div><span>规格书</span><b>' . ($profile['datasheet_file_key'] !== '' ? '<a class="link" href="' . $e('/files/view?key=' . rawurlencode((string) $profile['datasheet_file_key'])) . '">查看规格书</a>' : '未关联') . '</b></div>';
    echo '</div>';
    if (($model['recommendations'] ?? []) !== []) {
        echo '<div class="demand-block"><h3>推荐供应商 v2</h3><ul class="demand-recommend">';
        foreach ($model['recommendations'] as $recommend) {
            echo '<li><b>' . $e($recommend['supplier_name']) . '</b><small>' . $e($recommend['reason'] ?? '') . '</small><span>匹配分 ' . number_format((float) ($recommend['score'] ?? 0), 1) . ' · 评分 ' . number_format((float) ($recommend['rating'] ?? 0), 1) . ' · 交期 ' . (int) ($recommend['lead_days'] ?? 0) . ' 天</span>';
            echo '<form method="post" action="' . Cui::url('/demands/recommend/click') . '" class="demand-inline-form">' . Cui::csrfField()
                . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
                . '<input type="hidden" name="supplier_id" value="' . (int) ($recommend['supplier_id'] ?? 0) . '">'
                . CuiButton::render(['label' => '关注该推荐', 'type' => 'submit']) . '</form></li>';
        }
        echo '</ul></div>';
    }
    echo '<div class="demand-block"><h3>技术规格与核心要素</h3><div class="demand-spec-rich">' . RichText::html((string) $profile['spec_text']) . '</div></div>';    echo '<div class="demand-block"><h3>品质与交付要求</h3><div class="demand-spec-rich">' . RichText::html((string) $profile['quality_requirements']) . '</div></div>';
    echo '<div class="demand-block" id="demand-lines"><div class="section-head"><h3>需求物料</h3><a class="link" href="' . Cui::url('/demands/lines-export?rfq_no=' . rawurlencode((string) ($detail['rfq']['rfq_no'] ?? ''))) . '">导出物料行 CSV</a></div>';
    $lineTotal = count((array) $detail['lines']);
    $linePageSize = 100;
    $linePage = max(1, (int) ($_GET['line_page'] ?? 1));
    $linePages = max(1, (int) ceil($lineTotal / $linePageSize));
    if ($linePage > $linePages) { $linePage = $linePages; }
    $lineOffset = ($linePage - 1) * $linePageSize;
    $lineSlice = array_slice((array) $detail['lines'], $lineOffset, $linePageSize);
    if ($lineTotal > $linePageSize) {
        $lineUrl = static fn (int $page): string => '/demands?' . http_build_query(['tab' => $tab, 'rfq_no' => (string) ($detail['rfq']['rfq_no'] ?? ''), 'line_page' => $page]) . '#demand-lines';
        echo '<div class="demand-line-pager"><span>物料行 ' . ($lineOffset + 1) . '–' . min($lineTotal, $lineOffset + $linePageSize) . ' / ' . $lineTotal . '</span>';
        if ($linePage > 1) { echo '<a class="link" href="' . Cui::url($lineUrl($linePage - 1)) . '">上一页</a>'; }
        if ($linePage < $linePages) { echo '<a class="link" href="' . Cui::url($lineUrl($linePage + 1)) . '">下一页</a>'; }
        echo '</div>';
    }
    $lineRows = [];
    foreach ($lineSlice as $line) {
        $lineRows[] = [$e($line['material_part']), $e($line['material_name']), $e($line['brand'] ?? ''), $e($line['package_type'] ?? ''), $e($line['params_text'] ?? ''), number_format((float) $line['quantity'], 2), $e($line['unit']), Cui::money((float) $line['target_price']), $e($line['need_date'] ?: '—'), $e($line['note'])];
    }
    echo CuiTable::render(['料号', '名称', '品牌', '封装', '参数', '数量', '单位', '目标单价', '到货日', '备注'], $lineRows);
    echo '</div>';
    echo '<div class="demand-block"><h3>供应商报价</h3>';
    if ($detail['quotes'] === []) {
        echo '<p class="hint">暂无报价。</p>';
    } else {
        $quoteRows = [];
        foreach ($detail['quotes'] as $quote) {
            $attachLinks = [];
            foreach (($quote['attachments'] ?? []) as $attachment) {
                $attachLinks[] = '<a class="link" href="' . $e('/files/view?key=' . rawurlencode((string) $attachment['file_key'])) . '">' . $e($attachment['label'] ?: '规格书') . '</a>';
            }
            $versions = $quote['versions'] ?? [];
            $versionNo = $versions !== [] ? (int) $versions[count($versions) - 1]['version_no'] : 1;
            $quoteRows[] = [$e($quote['supplier_name'] ?: $quote['supplier_code']), $e($quote['quote_no']), Cui::money((float) ($quote['effective_total'] ?? $quote['total_amount'])) . ' <small>v' . $versionNo . '</small>', $e($quote['lead_days_max'] . ' 天'), CuiBadge::render((string) $quote['status'], 'warn'), implode(' ', $attachLinks) ?: '—', $e($quote['submitted_at'])];
        }
        echo CuiTable::render(['供应商', '报价单', '有效总价', '交期', '状态', '报价附件', '提交时间'], $quoteRows);
        foreach ($detail['quotes'] as $quote) {
            if (($quote['versions'] ?? []) !== [] && count($quote['versions']) > 1) {
                echo '<p class="hint">' . $e($quote['supplier_name']) . ' 版本：';
                $vParts = [];
                foreach ($quote['versions'] as $version) {
                    $vParts[] = 'v' . (int) $version['version_no'] . ' ¥' . number_format((float) $version['total_amount'], 2) . '（' . $e($version['status']) . '）';
                }
                echo implode(' → ', $vParts) . '</p>';
            }
        }
    }
    echo '</div>';
    echo '<div class="demand-block"><h3>报价横向对比</h3>';
    if (($detail['comparison'] ?? []) !== []) {
        $compareHead = ['料号', '数量', '目标单价'];
        foreach ($detail['quotes'] as $quote) { $compareHead[] = (string) ($quote['supplier_name'] ?: $quote['supplier_code']); }
        $compareRows = [];
        foreach ($detail['comparison'] as $line) {
            $row = [$e($line['material_part']), number_format((float) $line['quantity'], 2), Cui::money((float) $line['target_price'])];
            foreach ($line['quotes'] as $quote) {
                $row[] = $quote['unit_price'] === null ? '未报价' : Cui::money((float) $quote['unit_price']) . ($quote['delta_pct'] !== null ? ' <small>(' . ($quote['delta_pct'] > 0 ? '+' : '') . $quote['delta_pct'] . '%)</small>' : '');
            }
            $compareRows[] = $row;
        }
        echo CuiTable::render($compareHead, $compareRows);
    } else {
        echo '<p class="hint">暂无报价可对比。</p>';
    }
    echo '</div>';
    echo '<div class="demand-block"><h3>多轮议价</h3>';
    if (($detail['negotiations'] ?? []) !== []) {
        $negRows = [];
        foreach ($detail['negotiations'] as $neg) {
            $negRows[] = ['第 ' . (int) $neg['round_no'] . ' 轮', $e($neg['actor_role']), $e($neg['action']), Cui::money((float) $neg['amount']), $e($neg['message'] ?: '—'), CuiBadge::render((string) $neg['status'], 'warn'), $e($neg['created_at'])];
        }
        echo CuiTable::render(['轮次', '角色', '动作', '金额', '说明', '状态', '时间'], $negRows);
    } else {
        echo '<p class="hint">暂无议价记录。</p>';
    }
    if ($isOwner && (string) $rfq['status'] === 'open' && ($detail['quotes'] ?? []) !== []) {
        foreach ($detail['quotes'] as $quote) {
            echo '<form method="post" action="' . Cui::url('/demands/negotiate/counter') . '" class="demand-inline-form">' . Cui::csrfField()
                . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
                . '<input type="hidden" name="quote_no" value="' . $e($quote['quote_no']) . '">'
                . '<span>' . $e($quote['supplier_name']) . '</span>'
                . '<input class="input" type="number" min="0.01" step="0.01" name="amount" value="' . $e((string) $quote['total_amount']) . '" placeholder="目标总价">'
                . '<input class="input" name="message" placeholder="还价说明">'
                . CuiButton::render(['label' => '发起还价', 'type' => 'submit']) . '</form>';
        }
    }
    $myOpenCounter = null;
    foreach (($detail['negotiations'] ?? []) as $neg) {
        if ((string) $neg['action'] === 'counter' && (string) $neg['status'] === 'open' && (int) $neg['supplier_id'] === (int) ($viewer['id'] ?? 0)) { $myOpenCounter = $neg; break; }
    }
    if ($myOpenCounter !== null && (string) $rfq['status'] === 'open') {
        echo '<form method="post" action="' . Cui::url('/demands/negotiate/respond') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
            . '<input type="hidden" name="quote_no" value="' . $e((string) $myOpenCounter['quote_no']) . '">'
            . '<select class="input" name="decision"><option value="accept">接受还价</option><option value="decline">拒绝</option><option value="counter">反报价</option></select>'
            . '<input class="input" type="number" min="0" step="0.01" name="amount" value="' . $e((string) $myOpenCounter['amount']) . '" placeholder="反报价总额">'
            . '<input class="input" name="message" placeholder="议价说明">'
            . CuiButton::render(['label' => '提交响应', 'type' => 'submit']) . '</form>';
    }
    echo '</div>';
    if ($detail['claims'] === []) {
        echo '<p class="hint">暂无承接。</p>';
    } else {
        $claimRows = [];
        foreach ($detail['claims'] as $claim) {
            $claimRows[] = [$e($claim['supplier_name']), $e($claim['message'] ?: '—'), CuiBadge::render((string) $claim['status'], 'ok'), $e($claim['created_at'])];
        }
        echo CuiTable::render(['供应商', '说明', '状态', '承接时间'], $claimRows);
    }
    echo '</div>';
    echo '<div class="demand-block"><h3>承接保证金</h3>';
    if (($detail['deposits'] ?? []) === []) {
        echo '<p class="hint">暂无保证金记录。</p>';
    } else {
        $depositRows = [];
        foreach ($detail['deposits'] as $deposit) {
            $depositRows[] = [$e((string) $deposit['supplier_id']), Cui::money((float) $deposit['amount']), CuiBadge::render((string) $deposit['status'], $deposit['status'] === 'confirmed' ? 'ok' : 'warn'), $e($deposit['note'] ?: '—'), $e($deposit['created_at'])];
        }
        echo CuiTable::render(['供应商 ID', '金额', '状态', '说明', '创建时间'], $depositRows);
        foreach ($detail['deposits'] as $deposit) {
            $sid = (int) $deposit['supplier_id'];
            if ((string) $deposit['status'] === 'pending' && $sid === (int) ($viewer['id'] ?? 0)) {
                echo '<form method="post" action="' . Cui::url('/demands/deposit/pay') . '" class="demand-inline-form">' . Cui::csrfField()
                    . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
                    . '<select class="input" name="channel"><option value="sandbox">沙箱支付</option><option value="wechat">微信支付</option><option value="alipay">支付宝</option></select>'
                    . CuiButton::render(['label' => '支付保证金', 'variant' => 'primary', 'type' => 'submit']) . '</form>';
            }
            if ((string) $deposit['status'] === 'confirmed' && (string) $rfq['status'] === 'closed' && ($isOwner || !empty($model['can_review']))) {
                echo '<form method="post" action="' . Cui::url('/demands/deposit/refund') . '" class="demand-inline-form">' . Cui::csrfField()
                    . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
                    . '<input type="hidden" name="supplier_id" value="' . $sid . '">'
                    . CuiButton::render(['label' => '退还保证金', 'type' => 'submit']) . '</form>';
            }
        }
        if (!empty($model['can_review'])) {
            foreach ($detail['deposits'] as $deposit) {
                if ((string) $deposit['status'] === 'pending') {
                    echo '<form method="post" action="' . Cui::url('/demands/deposit') . '" class="demand-inline-form">' . Cui::csrfField()
                        . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
                        . '<input type="hidden" name="supplier_id" value="' . (int) $deposit['supplier_id'] . '">'
                        . '<input class="input" name="note" placeholder="线下保证金确认备注">'
                        . CuiButton::render(['label' => '确认保证金', 'type' => 'submit']) . '</form>';
                }
            }
        }
    }
    echo '</div>';
    echo '<div class="demand-block"><h3>需求 Trace</h3>';
    echo CuiTimeline::render(array_map([TimelineEvent::class, 'fromLifecycle'], $detail['events']), ['label' => '需求事件时间线', 'order' => 'asc', 'density' => 'compact', 'searchable' => true, 'empty_text' => '暂无事件']);
    echo '</div>';
    if (($model['award_advice']['items'] ?? []) !== [] && ($isOwner || !empty($model['can_review']))) {
        $advice = $model['award_advice'];
        echo '<div class="demand-block"><h3>授标建议</h3>';
        echo '<p class="hint">综合评分 = 价格 50% + 交期 20% + 评分 20% + 有效性 10%；仅建议，不自动授标。</p>';
        $adviceRows = [];
        foreach ($advice['items'] as $item) {
            $adviceRows[] = [
                $e($item['supplier_name']) . ' ' . implode(' ', array_map(static fn (string $label): string => CuiBadge::render($label, 'warn'), $item['labels'])),
                Cui::money((float) $item['total']), (int) $item['lead_days'] . ' 天', number_format((float) $item['rating'], 1),
                ($item['savings_pct'] > 0 ? '省 ' : '超 ') . number_format(abs((float) $item['savings_pct']), 2) . '%',
                number_format((float) $item['score'], 1), $e($item['quote_no']),
            ];
        }
        echo CuiTable::render(['供应商/标签', '有效总价', '交期', '评分', '相对目标价', '综合分', '报价单'], $adviceRows);
        foreach ($advice['items'] as $item) {
            echo '<form method="post" action="' . Cui::url('/demands/award') . '" class="demand-inline-form">' . Cui::csrfField()
                . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
                . '<input type="hidden" name="quote_no" value="' . $e($item['quote_no']) . '">'
                . '<span>授标给 ' . $e($item['supplier_name']) . ' · ' . Cui::money((float) $item['total']) . '</span>'
                . CuiButton::render(['label' => '确认授标并生成合同/订单', 'variant' => 'primary', 'type' => 'submit']) . '</form>';
        }
        echo '<a class="link" href="' . $e('/buyer/rfqs?rfq_no=' . rawurlencode((string) $rfq['rfq_no'])) . '">先去 RFQ 页面人工复核 →</a>';
        echo '<details class="demand-import"><summary>按物料行拆单授标</summary><form method="post" action="' . Cui::url('/demands/award/split') . '" class="demand-form">' . Cui::csrfField()
            . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">';
        foreach ($detail['lines'] as $line) {
            $lineNo = (int) $line['line_no'];
            echo '<label class="filter-group demand-wide"><span>第 ' . $lineNo . ' 行 · ' . $e($line['material_part']) . ' × ' . number_format((float) $line['quantity'], 2) . $e($line['unit']) . '</span><select class="input" name="award[' . $lineNo . ']">';
            foreach ($detail['quotes'] as $quote) {
                $price = null;
                foreach ((array) ($quote['effective_lines'] ?? []) as $effective) {
                    if (is_array($effective) && (int) ($effective['line_no'] ?? 0) === $lineNo) { $price = (float) ($effective['unit_price'] ?? 0); break; }
                }
                if ($price !== null) {
                    echo '<option value="' . $e($quote['quote_no']) . '">' . $e($quote['supplier_name']) . ' · ¥' . number_format($price, 4) . '</option>';
                }
            }
            echo '</select></label>';
        }
        echo '<div class="form-actions">' . CuiButton::render(['label' => '确认拆单授标', 'variant' => 'primary', 'type' => 'submit']) . '<span class="hint">按行选择供应商，生成多合同/多订单，需人工确认。</span></div></form></details></div>';
    }
    if (($model['finance'] ?? null) !== null && ($isOwner || !empty($model['can_review']))) {
        $fin = $model['finance'];
        echo '<div class="demand-block"><h3>财务视图</h3><div class="demand-meta-grid">';
        echo '<div><span>需求预算</span><b>' . Cui::money((float) ($fin['demand_amount'] ?? 0)) . '</b></div>';
        echo '<div><span>合同金额</span><b>' . Cui::money((float) ($fin['contract_amount'] ?? 0)) . '</b></div>';
        echo '<div><span>订单金额</span><b>' . Cui::money((float) ($fin['order_amount'] ?? 0)) . '</b></div>';
        echo '<div><span>已确认保证金</span><b>' . Cui::money((float) ($fin['deposit_confirmed'] ?? 0)) . '</b></div>';
        echo '</div><a class="link" href="/demands/finance">打开需求财务桥 →</a></div>';
    }
    if (($detail['feedback'] ?? []) !== []) {
        echo '<div class="demand-block"><h3>复盘评分</h3>';
        $fbRows = [];
        foreach ($detail['feedback'] as $fb) {
            $fbRows[] = [$e($fb['actor_role']), str_repeat('★', (int) $fb['rating']), $e($fb['comment'] ?: '—'), $e($fb['created_at'])];
        }
        echo CuiTable::render(['角色', '评分', '复盘意见', '时间'], $fbRows);
        echo '</div>';
    }
    $isClaimSupplier = false;
    foreach (($detail['claims'] ?? []) as $claimRow) {
        if ((int) ($viewer['id'] ?? 0) > 0 && (int) $claimRow['supplier_id'] === (int) $viewer['id']) { $isClaimSupplier = true; }
    }
    if ((string) $rfq['status'] === 'closed' && ($isOwner || $isClaimSupplier || !empty($model['can_review']))) {
        echo '<div class="demand-block"><h3>关闭后复盘</h3><form method="post" action="' . Cui::url('/demands/feedback') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
            . '<select class="input" name="rating" aria-label="复盘评分"><option value="5">5 星 · 非常满意</option><option value="4">4 星 · 满意</option><option value="3">3 星 · 一般</option><option value="2">2 星 · 不满意</option><option value="1">1 星 · 很差</option></select>'
            . '<input class="input" name="comment" maxlength="500" placeholder="复盘意见：履约、质量、沟通">'
            . CuiButton::render(['label' => '提交复盘', 'type' => 'submit']) . '</form></div>';
    }
    if ($isOwner && ($detail['quotes'] ?? []) !== []) {
        echo '<div class="demand-block"><h3>合同模板</h3><p class="hint">选择一份报价，按需求标题、金额、来源与规格一键生成合同草稿。</p>';
        foreach ($detail['quotes'] as $quote) {
            echo '<form method="post" action="' . Cui::url('/demands/contract') . '" class="demand-inline-form">' . Cui::csrfField()
                . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
                . '<input type="hidden" name="quote_no" value="' . $e($quote['quote_no']) . '">'
                . '<span>' . $e($quote['supplier_name']) . ' · ' . Cui::money((float) $quote['total_amount']) . '</span>'
                . CuiButton::render(['label' => '生成合同', 'type' => 'submit']) . '</form>';
        }
        echo '</div>';
    }
    if ($isOwner) {
        echo '<div class="demand-block"><h3>需求模板</h3><form method="post" action="' . Cui::url('/demands/template') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
            . '<input class="input" name="name" value="' . $e(mb_substr((string) $rfq['title'], 0, 60)) . '" maxlength="120" placeholder="模板名称">'
            . CuiButton::render(['label' => '保存为模板', 'type' => 'submit']) . '</form></div>';
    }
    if ($isOwner && (string) $rfq['status'] === 'open') {
        echo '<div class="demand-block"><h3>成交推进</h3><p class="hint">供应商报价后，进入 RFQ 页面比价、授标；授标成功会自动生成订单并回写本需求 Trace。</p>'
            . '<a class="btn btn-primary" href="' . $e('/buyer/rfqs?rfq_no=' . rawurlencode((string) $rfq['rfq_no'])) . '">进入比价 / 授标</a></div>';
    }
    if ($isOwner && (string) ($profile['review_status'] ?? '') === 'draft') {
        echo '<div class="demand-block"><h3>需求草稿</h3><p class="hint">草稿尚未提交平台审核；提交后进入审核队列。</p>'
            . '<form method="post" action="' . Cui::url('/demands/draft/submit') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
            . CuiButton::render(['label' => '提交平台审核', 'variant' => 'primary', 'type' => 'submit']) . '</form></div>';
    }
    if (($isOwner || !empty($model['can_review'])) && (string) $rfq['status'] !== 'closed') {
        echo '<div class="demand-block"><h3>关闭需求</h3><form method="post" action="' . Cui::url('/demands/close') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
            . '<input class="input" name="reason" placeholder="关闭原因（可选）" maxlength="500">'
            . CuiButton::render(['label' => '关闭需求', 'variant' => 'danger', 'type' => 'submit']) . '</form></div>';
    }
    if (!empty($model['can_review'])) {
        echo '<div class="demand-block"><h3>平台审核</h3>';
        echo '<form method="post" action="' . Cui::url('/demands/review') . '" class="demand-form">' . Cui::csrfField()
            . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
            . '<div class="demand-form-grid"><label class="filter-group"><span>审核结论</span><select class="input" name="decision">'
            . '<option value="approved">通过并公开</option><option value="needs_changes">要求补充资料</option><option value="rejected">驳回</option></select></label>'
            . '<label class="filter-group"><span>审核备注</span><input class="input" name="note" maxlength="500" placeholder="信用/内容审核结论"></label></div>'
            . '<label class="demand-check"><input type="checkbox" name="override" value="1"> 人工放行（信用不足/内容风险时仍通过，留痕）</label>'
            . '<div class="form-actions">' . CuiButton::render(['label' => '提交审核', 'variant' => 'primary', 'type' => 'submit']) . '</div></form></div>';
    }
    if (!$isOwner && (string) $profile['review_status'] === 'approved' && (string) $rfq['status'] === 'open') {
        echo '<div class="demand-block"><h3>承接与报价</h3>';
        echo '<form method="post" action="' . Cui::url('/demands/claim') . '" class="demand-inline-form">' . Cui::csrfField()
            . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
            . '<input class="input" name="message" placeholder="给买家的承接说明">'
            . CuiButton::render(['label' => '承接需求', 'type' => 'submit']) . '</form>';
        echo '<form method="post" action="' . Cui::url('/demands/quote') . '" class="demand-form">' . Cui::csrfField()
            . '<input type="hidden" name="rfq_no" value="' . $e($rfq['rfq_no']) . '">'
            . '<div class="demand-form-grid"><label class="filter-group"><span>供应商代码</span><input class="input" name="supplier_code" maxlength="40" placeholder="可选，默认 SUP-ID"></label>'
            . '<label class="filter-group"><span>交期（天）</span><input class="input" type="number" min="0" name="lead_days" value="7"></label>'
            . '<label class="filter-group"><span>税率（0.13 = 13%）</span><input class="input" type="number" min="0" max="1" step="0.01" name="tax_rate" value="0.13"></label>'
            . '<label class="filter-group"><span>账期（天）</span><input class="input" type="number" min="0" name="payment_days" value="30"></label></div>'
            . '<div class="demand-form-grid"><label class="filter-group"><span>报价附件文件 key（可选）</span><input class="input" name="attachment_file_key" placeholder="已上传规格书/证书 key"></label>'
            . '<label class="filter-group"><span>附件名称</span><input class="input" name="attachment_label" placeholder="规格书 / COC"></label>'
            . '<label class="filter-group"><span>附件类型</span><select class="input" name="attachment_kind"><option value="datasheet">规格书</option><option value="certificate">证书</option><option value="drawing">图纸</option><option value="other">其他</option></select></label></div>';
        foreach ($detail['lines'] as $line) {
            echo '<label class="filter-group demand-wide"><span>第 ' . (int) $line['line_no'] . ' 行 · ' . $e($line['material_part']) . ' 单价（目标 ' . $e($line['target_price']) . '）</span><input class="input" type="number" min="0.0001" step="0.0001" name="price[' . (int) $line['line_no'] . ']" required></label>';
        }
        echo '<div class="form-actions">' . CuiButton::render(['label' => '提交报价', 'variant' => 'primary', 'type' => 'submit']) . '</div></form></div>';
    }
}
echo '</aside></div>';
