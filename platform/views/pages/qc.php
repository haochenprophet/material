<?php
declare(strict_types=1);
/** 质检任务：真实 sc_inspection 数据；无记录显示空态，不展示演示报告。 */
$id = (string) ($id ?? '');
$record = null;
$error = null;
if (Database::configured()) {
    try {
        $numeric = ctype_digit($id) ? (int) $id : (int) preg_replace('/\D+/', '', $id);
        $record = $numeric > 0 ? (new QualityPageData(Database::pdo()))->inspection($numeric) : null;
    } catch (Throwable $e) { $error = UserError::message($e, '数据读取失败'); }
}
if (!Database::configured()) {
    $qc = DemoData::qc();
    echo CuiBreadcrumb::render([['label' => '质检工作台', 'href' => '/qc/' . $qc['id']], ['label' => $qc['id']]]);
    echo CuiPageHeader::render(['title' => $qc['id'], 'subtitle' => '演示模式；数据库未配置时只展示演示任务。']);
    echo '<div class="service-panel"><p class="hint">接入 DB 后将读取 sc_inspection 真实质检记录。</p></div>';
    return;
}
if ($record === null) {
    echo CuiBreadcrumb::render([['label' => '质检工作台', 'href' => '/quality/analytics'], ['label' => '未找到']]);
    echo CuiEmpty::render('未找到质检任务', '当前没有 ID 为 ' . $id . ' 的真实质检记录；请从供应链批次进入或创建检验。', CuiButton::render(['label' => '质检分析', 'href' => '/quality/analytics']));
    return;
}
$result = strtolower((string) ($record['result'] ?? ''));
$resultLabel = in_array($result, ['pass', 'passed', 'ok', 'qualified'], true) ? '合格' : (in_array($result, ['concession', 'conditional'], true) ? '让步接收' : (in_array($result, ['fail', 'failed', 'reject', 'rejected'], true) ? '不合格' : '待判定'));
$kind = in_array($result, ['pass', 'passed', 'ok', 'qualified'], true) ? 'ok' : (in_array($result, ['fail', 'failed', 'reject', 'rejected'], true) ? 'danger' : 'warn');
$specVerification = null;
$specFileKey = '';
try {
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT id FROM material WHERE part_number=? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([(string) ($record['material_part'] ?? '')]);
    $materialId = (int) $stmt->fetchColumn();
    if ($materialId > 0) {
        $uid = (int) (Auth::id() ?? 0);
        $fileRepo = new PdoFileRepository($pdo);
        $files = $fileRepo->filesForObject('material', (string) $materialId, $uid > 0 ? $uid : null, $uid > 0 ? $fileRepo->enterpriseIdForUser($uid) : null, 20, Auth::role() === 'admin');
        $specFile = null;
        foreach ($files as $f) {
            if ((string) ($f['link_role'] ?? '') === 'datasheet') { $specFile = $f; break; }
        }
        $specVerification = (new SpecVerificationService())->verify($specFile);
        $specFileKey = (string) ($specFile['file_key'] ?? '');
    }
} catch (Throwable) { $specVerification = (new SpecVerificationService())->verify(null); }
if ($specVerification === null) { $specVerification = (new SpecVerificationService())->verify(null); }
echo CuiBreadcrumb::render([['label' => '质检任务', 'href' => '/quality/analytics'], ['label' => '检验 #' . (int) $record['id']]]);
echo CuiPageHeader::render([
    'title' => '检验 #' . (int) $record['id'],
    'subtitle' => (string) ($record['material_name'] ?? $record['material_part'] ?? '物料') . ' · 批次 ' . (string) ($record['lot_no'] ?? '未关联') . ' · 数量 ' . (int) ($record['quantity'] ?? 0),
    'meta' => CuiBadge::render($resultLabel, $kind),
    'actions' => [CuiButton::render(['label' => '问题反馈', 'href' => '/issues/new?source_channel=qc&source_ref_type=qc&source_ref_id=' . rawurlencode((string) $record['id']) . '&title=' . rawurlencode('质检 #' . (int) $record['id'] . ' 问题')]), CuiButton::render(['label' => '质量分析', 'href' => '/quality/analytics'])],
]);
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }
echo '<div class="kpis">';
echo '<div class="kpi"><b>' . CuiHtml::e($resultLabel) . '</b><span>检验结论</span><em>' . CuiHtml::e((string) ($record['inspection_type'] ?? '')) . '</em></div>';
echo '<div class="kpi"><b>' . (int) ($record['quantity'] ?? 0) . '</b><span>检验数量</span></div>';
echo '<div class="kpi"><b>' . ($record['sample_size'] !== null ? (int) $record['sample_size'] : 'N/A') . '</b><span>样本量</span><em>' . ($record['aql'] !== null ? 'AQL ' . CuiHtml::e((string) $record['aql']) : '未记录 AQL') . '</em></div>';
echo '<div class="kpi"><b>' . ($record['defect_qty'] !== null ? (int) $record['defect_qty'] : 'N/A') . '</b><span>不良数</span><em>' . CuiHtml::e((string) ($record['disposition'] ?? '未判定')) . '</em></div>';
echo '<div class="kpi"><b>' . CuiHtml::e((string) ($record['inspector'] ?? '未指定')) . '</b><span>检验人</span></div>';
echo '<div class="kpi"><b>' . CuiHtml::e((string) ($record['defect_code'] ?? '无')) . '</b><span>缺陷码</span></div>';
echo '</div>';
$qcTimeline = [];
if ((string) ($record['created_at'] ?? '') !== '') {
    $qcTimeline[] = ['at' => (string) $record['created_at'], 'title' => '质检记录创建', 'type' => '质检', 'tone' => 'info', 'meta' => [(string) ($record['inspection_type'] ?? ''), '批次 ' . (string) ($record['lot_no'] ?? '未关联')]];
}
if ((string) ($record['spec_verified_at'] ?? '') !== '') {
    $qcTimeline[] = ['at' => (string) $record['spec_verified_at'], 'title' => '规格书校验 · ' . (string) ($record['spec_verified_status'] ?? ''), 'type' => '质检', 'tone' => (string) ($record['spec_verified_status'] ?? '') === 'verified' ? 'ok' : 'warn'];
}
$qcFinalAt = (string) ($record['updated_at'] ?? $record['created_at'] ?? '');
if ($qcFinalAt !== '' && $resultLabel !== '待判定') {
    $qcTimeline[] = ['at' => $qcFinalAt, 'title' => '检验结论 · ' . $resultLabel, 'type' => '质检', 'tone' => $kind, 'description' => (string) ($record['notes'] ?? ''), 'meta' => [(string) ($record['disposition'] ?? '未判定')]];
}
if ($qcTimeline !== []) {
    echo '<section class="service-panel"><div class="section-head"><h2>质检里程碑</h2><span>' . count($qcTimeline) . ' 个节点</span></div>'
        . CuiTimeline::render($qcTimeline, ['label' => '质检里程碑时间线', 'order' => 'asc', 'density' => 'compact'])
        . '</section>';
}
$specKind = $specVerification['ok'] ? 'ok' : ($specVerification['status'] === 'missing' ? 'warn' : 'danger');
echo '<section class="service-panel"><div class="section-head"><h2>规格书验真</h2><span>' . CuiBadge::render((string) $specVerification['label'], $specKind) . '</span></div>';
echo '<div class="kv"><b>状态</b><span>' . CuiHtml::e((string) $specVerification['status']) . '</span><b>SHA-256</b><span><code>' . CuiHtml::e($specVerification['sha256'] !== '' ? substr($specVerification['sha256'], 0, 16) . '…' : '—') . '</code></span><b>版本</b><span>' . (int) $specVerification['version'] . '</span><b>说明</b><span>' . CuiHtml::e((string) $specVerification['reason']) . '</span></div>';
if ($specFileKey !== '') {
    $qcReturn = Cui::safeInternalPath((string) ($_SERVER['REQUEST_URI'] ?? '/pda'), '/pda');
    echo '<p><a class="btn btn-sm" href="' . Cui::url('/files/view?key=' . rawurlencode($specFileKey) . '&return=' . rawurlencode($qcReturn)) . '">查看规格书文件 →</a></p>';
}
echo '<p class="hint">仅对比文件中心 datasheet 的 SHA-256 与版本；不读取外部证书、不做 OCR/签章验证。</p></section>';
echo '<div class="dev-columns"><section class="service-panel"><div class="section-head"><h2>批次信息</h2><span>只读</span></div><div class="kv">';
foreach (['物料' => (string) ($record['material_name'] ?? $record['material_part'] ?? '未提供'), '供应商' => (string) ($record['supplier_name'] ?? '未关联'), '批次号' => (string) ($record['lot_no'] ?? '未关联'), '项目' => (string) ($record['project_name'] ?? '未关联'), '批次状态' => (string) ($record['lot_status'] ?? '未知'), '检验时间' => (string) ($record['created_at'] ?? '')] as $k => $v) {
    echo '<b>' . CuiHtml::e($k) . '</b><span>' . CuiHtml::e($v !== '' ? $v : '未提供') . '</span>';
}
echo '</div><p class="hint">检测项、照片和抽样方案（AQL）仍待接入；规格书验真只校验文件 SHA/版本，不生成演示结论。</p></section>';
echo '<section class="service-panel"><div class="section-head"><h2>备注</h2><span>检验记录</span></div><p>' . CuiHtml::e((string) ($record['notes'] ?? '无备注')) . '</p></section></div>';
?>
<script src="<?= CuiHtml::e(Cui::asset('js/file-preview.js')) ?>" defer></script>
