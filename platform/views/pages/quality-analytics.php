<?php
declare(strict_types=1);
/** 质量分析：sc_inspection / sc_inventory_lot 只读聚合；空库显示 N/A。 */
$summary = ['total' => 0, 'pass' => 0, 'fail' => 0, 'concession' => 0, 'rate' => null, 'defects' => [], 'lots' => []];
$error = null;
$lots = [];
$suppliers = [];
if (Database::configured()) {
    try {
        $pdo = Database::pdo();
        $summary = (new QualityPageData($pdo))->summary(1000);
        $lots = $pdo->query('SELECT id, lot_no, material_part, material_name, quantity, status FROM sc_inventory_lot ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $suppliers = $pdo->query('SELECT id,code,name FROM sc_supplier ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { $error = UserError::message($e, '数据读取失败'); }
}
$qualityOk = Cui::flash('quality_result');
$qualityErr = Cui::flash('quality_error');
$aqlLot = max(1, (int) ($_GET['aql_lot'] ?? 100));
$aqlValue = (float) ($_GET['aql'] ?? 1.0);
if ($aqlValue <= 0 || $aqlValue > 10) { $aqlValue = 1.0; }
$aqlPlan = (new AqlSamplingService())->plan($aqlLot, $aqlValue);
echo CuiBreadcrumb::render([['label' => '质检', 'href' => '/quality/analytics'], ['label' => '质量分析']]);
echo CuiPageHeader::render([
    'title' => '质量分析',
    'subtitle' => 'IQC 合格率、缺陷码 Top 10、批次状态；只读真实数据，不生成演示质量指标。',
    'actions' => [CuiButton::render(['label' => '质检任务', 'href' => '/qc/1']), CuiButton::render(['label' => '供应商评分', 'href' => '/suppliers'])],
]);
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }
if ($qualityOk !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($qualityOk) . '</div>'; }
if ($qualityErr !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($qualityErr) . '</div>'; }
echo '<div class="kpis">';
echo '<div class="kpi"><b>' . (int) $summary['total'] . '</b><span>检验记录</span><em>sc_inspection</em></div>';
echo '<div class="kpi"><b>' . (int) $summary['pass'] . '</b><span>合格</span></div>';
echo '<div class="kpi"><b>' . (int) $summary['fail'] . '</b><span>不合格</span></div>';
echo '<div class="kpi"><b>' . ($summary['rate'] === null ? 'N/A' : number_format((float) $summary['rate'], 1) . '%') . '</b><span>合格率</span><em>样本为 0 时 N/A</em></div>';
echo '<div class="kpi"><b>' . (int) $summary['concession'] . '</b><span>让步接收</span></div>';
echo '</div>';
echo '<div class="service-panel"><div class="section-head"><h2>缺陷码 Top 10</h2><span>' . count($summary['defects']) . ' 类</span></div>';
if ($summary['defects'] === []) {
    echo '<p class="hint">暂无不合格记录；空库时这是 0 基线，不代表质量水平。</p>';
} else {
    $rows = [];
    foreach ($summary['defects'] as $d) {
        $defect = (string) $d['defect_code'];
        $rows[] = [CuiHtml::e($defect), (int) $d['c'], '<a class="link" href="' . Cui::url('/issues/new?source_channel=quality&source_ref_type=defect&title=' . rawurlencode('质量缺陷 ' . $defect)) . '">创建问题</a>'];
    }
    echo CuiTable::render(['缺陷码', '次数', '动作'], $rows);
}
echo '</div>';
echo '<div class="service-panel"><div class="section-head"><h2>批次状态</h2><span>sc_inventory_lot</span></div>';
if ($summary['lots'] === []) {
    echo '<p class="hint">暂无批次数据。</p>';
} else {
    $rows = [];
    foreach ($summary['lots'] as $l) { $rows[] = [CuiHtml::e((string) $l['status']), (int) $l['c']]; }
    echo CuiTable::render(['批次状态', '数量'], $rows);
}
echo '</div>';
echo '<div class="service-panel"><div class="section-head"><h2>供应商质量分布</h2><span>按 supplier_id 聚合</span></div>';
if (($summary['by_supplier'] ?? []) === []) {
    echo '<p class="hint">暂无按供应商归集的检验记录。</p>';
} else {
    $rows = [];
    foreach ($summary['by_supplier'] as $row) {
        $total = (int) $row['total'];
        $rate = $total > 0 ? round((int) $row['pass'] / $total * 100, 2) : null;
        $rows[] = [CuiHtml::e((string) $row['supplier']), $total, (int) $row['pass'], (int) $row['fail'], $rate === null ? 'N/A' : $rate . '%', '<a class="link" href="' . Cui::url('/suppliers?q=' . rawurlencode((string) $row['supplier'])) . '">查看供应商</a>'];
    }
    echo CuiTable::render(['供应商', '检验数', '合格', '不合格', '合格率', '动作'], $rows);
}
echo '</div>';
echo '<div class="service-panel"><div class="section-head"><h2>录入 IQC 检验</h2><span>写入 sc_inspection，并联动批次状态</span></div>';
if ($lots === []) {
    echo '<p class="hint">暂无批次可检验；请先在供应链收货生成 sc_inventory_lot。</p>';
} else {
    echo '<form method="post" action="' . Cui::url('/quality/inspection/create') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><label for="qc-lot">批次</label><select class="input" id="qc-lot" name="lot_id" required>';
    foreach ($lots as $l) {
        echo '<option value="' . (int) $l['id'] . '">' . CuiHtml::e((string) $l['lot_no'] . ' · ' . (string) ($l['material_part'] ?? '') . ' · ' . (string) $l['status']) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-group"><label for="qc-qty">检验数量</label><input class="input" id="qc-qty" type="number" name="quantity" min="0.01" step="0.01" required></div>';
    echo '<div class="filter-group"><label for="qc-result">结论</label><select class="input" id="qc-result" name="result"><option value="pass">合格</option><option value="concession">让步接收</option><option value="fail">不合格</option></select></div>';
    echo '<div class="filter-group"><label for="qc-supplier">供应商</label><select class="input" id="qc-supplier" name="supplier_id"><option value="0">未关联</option>';
    foreach ($suppliers as $sp) { echo '<option value="' . (int) $sp['id'] . '">' . CuiHtml::e((string) $sp['code'] . ' · ' . (string) $sp['name']) . '</option>'; }
    echo '</select></div>';
    echo '<div class="filter-group"><label for="qc-inspector">检验人</label><input class="input" id="qc-inspector" name="inspector" required></div>';
    echo '<div class="filter-group"><label for="qc-defect">缺陷码</label><input class="input" id="qc-defect" name="defect_code" placeholder="选填"></div>';
    echo '<div class="filter-group"><label for="qc-aql">AQL</label><input class="input" id="qc-aql" type="number" name="aql" min="0.01" max="10" step="0.01" value="1.0"></div>';
    echo '<div class="filter-group"><label for="qc-defect-qty">不良数</label><input class="input" id="qc-defect-qty" type="number" name="defect_qty" min="0" step="1" value="0"></div>';
    echo '<div class="filter-group"><label for="qc-notes">备注</label><input class="input" id="qc-notes" name="notes" placeholder="选填"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '保存检验', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
    echo '<p class="hint">结论 fail 会将批次置为 blocked；concession 置为 quarantine；pass 置为 available。</p>';
}
echo '</div>';

echo '<div class="service-panel"><div class="section-head"><h2>AQL 抽样建议</h2><span>内控参考，不是认证结论</span></div>';
echo '<form method="get" action="' . Cui::url('/quality/analytics') . '" class="cat-filter">';
echo '<div class="filter-group"><label for="aql-lot">批量</label><input class="input" id="aql-lot" type="number" min="1" name="aql_lot" value="' . (int) $aqlLot . '"></div>';
echo '<div class="filter-group"><label for="aql-value">AQL（%）</label><input class="input" id="aql-value" type="number" min="0.01" max="10" step="0.01" name="aql" value="' . CuiHtml::e((string) $aqlValue) . '"></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '计算', 'type' => 'submit']) . '</div></form>';
echo '<div class="kpis"><div class="kpi"><b>' . (int) $aqlPlan['sample_size'] . '</b><span>建议样本量</span><em>批量 ' . (int) $aqlPlan['lot_size'] . '</em></div>'
    . '<div class="kpi"><b>' . (int) $aqlPlan['accept'] . '</b><span>接收数 Ac</span></div>'
    . '<div class="kpi"><b>' . (int) $aqlPlan['reject'] . '</b><span>拒收数 Re</span></div>'
    . '<div class="kpi"><b>' . CuiHtml::e((string) $aqlPlan['level']) . '</b><span>检验水平</span><em>AQL ' . CuiHtml::e((string) $aqlPlan['aql']) . '</em></div></div>';
echo '<p class="hint">' . CuiHtml::e((string) $aqlPlan['note']) . '</p></div>';
