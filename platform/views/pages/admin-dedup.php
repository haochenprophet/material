<?php
declare(strict_types=1);
$page = max(1, (int) ($_GET['page'] ?? 1));
$rows = [];
if (Database::configured()) {
    try {
        $st = Database::pdo()->query('SELECT id, dedup_key, material_id, matched_material_id, score, status, created_at FROM sc_material_dedup_candidate ORDER BY id DESC LIMIT 500');
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable) {
        $rows = [];
    }
}
$data = DedupReviewPageData::build($rows, $page, 20);
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '运营后台', 'href' => '/admin/orders'], ['label' => '去重复核']]);
echo CuiPageHeader::render([
    'title' => '物料去重复核',
    'subtitle' => '候选对 → 确认同物（待人工合并）/ 误报；后台只记录结论，不自动合并、不删除物料。',
    'actions' => [CuiButton::render(['label' => '返回后台', 'icon' => 'back', 'href' => '/admin/orders'])],
]);
echo '<div class="kpis">';
foreach (['open' => '待复核', 'merged' => '确认同物', 'dismissed' => '误报'] as $k => $label) {
    echo '<div class="kpi"><b>' . (int) $data['stats'][$k] . '</b><span>' . CuiHtml::e($label) . '</span><em>' . CuiHtml::e($k) . '</em></div>';
}
echo '</div>';
echo '<section class="service-panel"><div class="section-head"><h3>候选列表</h3><span>' . (int) $data['total'] . ' 条</span></div>';
if ($data['empty']) {
    echo '<p class="hint">暂无待复核候选；导入物料后会按料号/品牌/封装生成候选。</p>';
} else {
    $tableRows = [];
    foreach ($data['items'] as $it) {
        $tableRows[] = [
            (int) $it['id'],
            '<code>' . CuiHtml::e($it['dedup_key']) . '</code>',
            (int) $it['material_id'] . ' ↔ ' . (int) $it['matched_material_id'],
            number_format((float) $it['score'], 1),
            CuiHtml::e($it['created_at']),
        ];
    }
    echo CuiTable::render(['候选ID', '去重键(前12位)', '物料对', '相似度', '生成时间'], $tableRows);
    if ($data['next_page'] !== null) {
        echo '<p><a class="btn btn-sm" href="' . Cui::url('/admin/dedup?page=' . (int) $data['next_page']) . '">下一页 →</a></p>';
    }
}
echo '<p class="hint">复核动作：' . CuiHtml::e(implode(' / ', array_map(static fn (array $a): string => $a['label'] . ($a['require_note'] ? '（必填依据）' : ''), DedupReviewPageData::actions()))) . '</p>';
echo '<p class="hint">边界：' . CuiHtml::e(implode('；', DedupReviewPageData::boundaries())) . '</p>';
echo '</section>';
