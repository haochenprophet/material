<?php
declare(strict_types=1);
$supplierRows = [];
$qualifications = [];
$scorecards = [];
$q = trim((string) ($_GET['q'] ?? ''));
$summary = ['suppliers' => 0, 'qualified' => 0, 'valid_qualifications' => 0, 'avg_rating' => 0.0];
if (Database::configured()) {
    try {
        $repo = new PdoSupplierRepository(Database::pdo());
        $supplierRows = $repo->suppliers();
        $summary = $repo->summary();
        $scorecardService = new SupplierScorecardService();
        $scorecardRepo = new PdoSupplierScorecardRepository(Database::pdo());
        $supplierIds = array_map(static fn (array $s): int => (int) $s['id'], $supplierRows);
        $supplierCodes = array_map(static fn (array $s): string => (string) ($s['code'] ?? ''), $supplierRows);
        $qualifications = $repo->qualificationsBatch($supplierIds);
        $qualityStats = $scorecardRepo->qualityStatsBatch($supplierIds);
        $deliveryStats = $scorecardRepo->deliveryStatsBatch($supplierIds);
        $priceStats = $scorecardRepo->priceStatsBatch($supplierCodes);
        foreach ($supplierRows as $s) {
            $sid = (int) $s['id'];
            $scorecards[$sid] = $scorecardService->build($s, $qualifications[$sid] ?? [], [], null, $qualityStats[$sid] ?? [], $deliveryStats[$sid] ?? [], $priceStats[(string) ($s['code'] ?? '')] ?? []);
        }
    } catch (Throwable) {
        $supplierRows = [];
    }
}
if ($q !== '' && $supplierRows !== []) {
    $supplierRows = array_values(array_filter($supplierRows, static function (array $s) use ($q): bool {
        $haystack = (string) ($s['code'] ?? '') . ' ' . (string) ($s['name'] ?? '') . ' ' . (string) ($s['owner'] ?? '');
        return mb_stripos($haystack, $q) !== false;
    }));
}
$riskFilter = trim((string) ($_GET['risk'] ?? ''));
if ($riskFilter !== '' && $supplierRows !== []) {
    $supplierRows = array_values(array_filter($supplierRows, static function (array $s) use ($qualifications, $riskFilter): bool {
        foreach ($qualifications[(int) $s['id']] ?? [] as $qualification) {
            $until = strtotime((string) ($qualification['valid_until'] ?? ''));
            if ($until === false) { continue; }
            if ($riskFilter === 'expired' && $until < time()) { return true; }
            if ($riskFilter === 'near' && $until >= time() && $until < time() + 86400 * 30) { return true; }
        }
        return false;
    }));
}
$notice = Cui::flash('supplier_notice');
$error = Cui::flash('supplier_error');

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '供应商']]);
echo CuiPageHeader::render([
    'title' => '供应商准入与绩效',
    'subtitle' => '供应商档案、资质、交期、账期与绩效，一条链路支撑采购和项目。',
    'actions' => [CuiButton::render(['label' => '联系供应商', 'icon' => 'chat', 'href' => '/messages?contact=supplier', 'variant' => 'primary']), CuiButton::render(['label' => '商家中心', 'icon' => 'store', 'href' => '/merchant'])],
]);
echo CuiSectionSearch::render('suppliers', '', '搜索供应商名称 / 编码 / 类型');
if ($notice !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($error) . '</div>'; }

$expiredQualifications = 0; $nearExpiryQualifications = 0;
foreach ($qualifications as $qualificationRows) {
    foreach ($qualificationRows as $qualification) {
        $until = (string) ($qualification['valid_until'] ?? '');
        if ($until === '' || strtotime($until) === false) { continue; }
        if (strtotime($until) < time()) { $expiredQualifications++; }
        elseif (strtotime($until) < time() + 86400 * 30) { $nearExpiryQualifications++; }
    }
}
echo '<div class="kpis"><div class="kpi"><b>' . (int) $summary['suppliers'] . '</b><span>供应商</span><em>档案</em></div><div class="kpi"><b>' . (int) $summary['qualified'] . '</b><span>已准入</span><em>qualified/active</em></div><div class="kpi"><b>' . (int) $summary['valid_qualifications'] . '</b><span>有效资质</span><em>证书</em></div><div class="kpi"><b>' . $expiredQualifications . '</b><span>资质已过期</span><em>需更新</em></div><div class="kpi"><b>' . $nearExpiryQualifications . '</b><span>30 天内到期</span><em>提前续证</em></div><div class="kpi"><b>' . number_format((float) $summary['avg_rating'], 2) . '</b><span>平均评分</span><em>0–5</em></div></div>';
echo '<p class="hint"><a class="link" href="' . Cui::url('/suppliers?risk=expired') . '">只看资质已过期</a> · <a class="link" href="' . Cui::url('/suppliers?risk=near') . '">只看 30 天内到期</a>' . ($riskFilter !== '' ? ' · <a class="link" href="' . Cui::url('/suppliers') . '">清除风险筛选</a>' : '') . '</p>';

echo '<div class="dev-columns"><section class="service-panel"><div class="section-head"><h3>新建供应商</h3><span>编码唯一</span></div>';
if (!Auth::check()) { echo '<p class="hint">需要登录。</p>'; } else {
    echo '<form method="post" action="' . Cui::url('/suppliers') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><span>编码</span><input class="input" name="code" required placeholder="SUP-001"></div>';
    echo '<div class="filter-group"><span>名称</span><input class="input" name="name" required></div>';
    echo '<div class="filter-group"><span>类型</span><select class="input" name="supplier_type"><option value="distributor">渠道</option><option value="manufacturer">原厂</option><option value="broker">贸易</option><option value="service">服务</option></select></div>';
    echo '<div class="filter-group"><span>负责人</span><input class="input" name="owner"></div>';
    echo '<div class="filter-group"><span>评分</span><input class="input" name="rating" type="number" min="0" max="5" step="0.01" value="0"></div>';
    echo '<div class="filter-group"><span>交期(天)</span><input class="input" name="lead_days" type="number" min="0" value="0"></div>';
    echo '<div class="filter-group"><span>账期(天)</span><input class="input" name="credit_days" type="number" min="0" value="0"></div>';
    echo '<div class="filter-group"><span>组织 ID</span><input class="input" name="org_id" type="number" min="0" placeholder="org_id"></div>';
    echo '<div class="filter-group"><span>店铺 ID</span><input class="input" name="store_id" type="number" min="0" placeholder="store_id"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '保存供应商', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>新增资质</h3><span>准入证据</span></div>';
if (!Auth::check()) { echo '<p class="hint">需要登录。</p>'; } else {
    echo '<form method="post" action="' . Cui::url('/suppliers/qualification') . '" class="cat-filter">' . Cui::csrfField();
    echo '<div class="filter-group"><span>供应商</span><select class="input" name="supplier_id" required>';
    foreach ($supplierRows as $s) { echo '<option value="' . (int) $s['id'] . '">' . CuiHtml::e((string) $s['name']) . '</option>'; }
    echo '</select></div>';
    echo '<div class="filter-group"><span>资质</span><input class="input" name="qualification_type" required placeholder="ISO9001"></div>';
    echo '<div class="filter-group"><span>证书号</span><input class="input" name="certificate_no"></div>';
    echo '<div class="filter-group"><span>有效期</span><input class="input" name="valid_until" type="date"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '保存资质', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
}
echo '</section></div>';

echo '<section class="service-panel"><div class="section-head"><h3>供应商档案</h3><span>' . count($supplierRows) . ' 个（最近）</span></div>';
echo '<form class="filter-bar" method="get" action="' . Cui::url('/suppliers') . '" style="margin-bottom:10px"><input class="input" type="search" name="q" value="' . CuiHtml::e($q) . '" placeholder="搜索编码/名称/负责人"><button class="btn" type="submit">搜索</button>' . ($q !== '' ? ' <a class="link" href="' . Cui::url('/suppliers') . '">重置</a>' : '') . '</form>';
if ($supplierRows === []) { echo '<p class="hint">' . ($q !== '' ? '没有匹配供应商；换关键词或重置。' : '暂无供应商；通过上方表单创建。') . '</p>'; }
else {
    $rows = [];
    foreach ($supplierRows as $s) {
        $valid = 0; $expired = 0; $nearExpiry = 0;
        foreach ($qualifications[(int) $s['id']] ?? [] as $q) {
            if ((string) $q['status'] === 'valid') { $valid++; }
            $until = (string) ($q['valid_until'] ?? '');
            if ($until !== '' && strtotime($until) !== false) {
                if (strtotime($until) < time()) { $expired++; }
                elseif (strtotime($until) < time() + 86400 * 30) { $nearExpiry++; }
            }
        }
        $qualRisk = $expired > 0 ? '已过期 ' . $expired : ($nearExpiry > 0 ? '30 天内到期 ' . $nearExpiry : ($valid > 0 ? '正常' : '无资质'));
        $rows[] = [CuiHtml::e((string) $s['code']), CuiHtml::e((string) $s['name']), CuiHtml::e((string) $s['supplier_type']), number_format((float) $s['rating'], 2), (int) $s['lead_days'] . ' 天', $valid . ' 项', CuiHtml::e($qualRisk), CuiBadge::render((string) $s['status'], in_array((string) $s['status'], ['qualified', 'active'], true) ? 'ok' : 'warn')];
    }
    echo CuiTable::render(['编码', '名称', '类型', '评分', '交期', '有效资质', '资质风险', '状态'], $rows);
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>供应商评分卡</h3><span>合规/档案/质量/交期/价格真实计算</span></div>';
if ($scorecards === []) {
    echo '<p class="hint">暂无供应商；评分卡不生成演示数据。</p>';
} else {
    $scoreRows = [];
    foreach ($scorecards as $card) {
        $scoreRows[] = [
            '#' . (int) $card['supplier_id'],
            $card['score'] === null ? 'N/A' : number_format((float) $card['score'], 1),
            CuiBadge::render($card['grade'], $card['grade'] === 'A' ? 'ok' : ($card['grade'] === 'B' ? 'blue' : 'warn')),
            (int) $card['risk_score'] . ' / ' . CuiHtml::e((string) $card['risk_level']),
            (int) $card['certificate_expiring'] . ' 临期 / ' . (int) $card['certificate_expired'] . ' 过期',
            (int) $card['available_dimensions'] . ' / 5',
            CuiHtml::e(implode('、', (array) $card['actions'])),
        ];
    }
    echo CuiTable::render(['供应商', '合规/档案分', '等级', '风险分/等级', '证书', '数据完整度', '建议动作'], $scoreRows);
    echo '<p class="hint">评分只使用真实字段：合规=100-风险分，档案=完整度；人工 rating 不参与绩效评分。</p>';
}
echo '</section>';
