<?php
declare(strict_types=1);
$page = max(1, (int) ($_GET['page'] ?? 1));
$rows = [];
if (Database::configured()) {
    try {
        $st = Database::pdo()->query('SELECT enterprise_id, status, legal_name, registration_no, submitted_at, reject_reason FROM sc_enterprise_kyc ORDER BY submitted_at ASC');
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable) {
        $rows = [];
    }
}
$data = KycReviewPageData::build($rows, $page, 20);
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '运营后台', 'href' => '/admin/orders'], ['label' => 'KYC 审核']]);
echo CuiPageHeader::render([
    'title' => '企业实名审核',
    'subtitle' => '待审队列 → 通过/驳回（驳回必填原因）→ 写审计；通过后卖家/商家角色才可开通。',
    'actions' => [CuiButton::render(['label' => '返回后台', 'icon' => 'back', 'href' => '/admin/orders'])],
]);
echo '<div class="kpis">';
foreach (['submitted' => '待审', 'verified' => '已通过', 'rejected' => '已驳回', 'none' => '未提交'] as $k => $label) {
    echo '<div class="kpi"><b>' . (int) $data['stats'][$k] . '</b><span>' . CuiHtml::e($label) . '</span><em>' . CuiHtml::e($k) . '</em></div>';
}
echo '</div>';
echo '<section class="service-panel"><div class="section-head"><h3>待审列表</h3><span>' . (int) $data['total'] . ' 条</span></div>';
if ($data['empty']) {
    echo '<p class="hint">暂无实名材料；企业提交后会出现在这里。</p>';
} else {
    $tableRows = [];
    foreach ($data['items'] as $it) {
        $tableRows[] = [
            (int) $it['enterprise_id'],
            CuiHtml::e($it['legal_name']),
            CuiHtml::e($it['registration_no']),
            CuiBadge::render($it['status'], $it['status'] === 'verified' ? 'ok' : 'warn'),
            CuiHtml::e($it['submitted_at']),
            CuiHtml::e($it['reject_reason']),
        ];
    }
    echo CuiTable::render(['企业ID', '企业名称', '注册号(脱敏)', '状态', '提交时间', '驳回原因'], $tableRows);
    if ($data['next_page'] !== null) {
        echo '<p><a class="btn btn-sm" href="' . Cui::url('/admin/kyc-review?page=' . (int) $data['next_page']) . '">下一页 →</a></p>';
    }
}
echo '<p class="hint">审核动作：' . CuiHtml::e(implode(' / ', array_map(static fn (array $a): string => $a['label'] . ($a['require_reason'] ? '（必填原因）' : ''), KycReviewPageData::actions()))) . '</p>';
echo '</section>';
