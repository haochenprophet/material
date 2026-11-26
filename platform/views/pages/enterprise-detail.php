<?php
declare(strict_types=1);
/** @var string $id */
$id = (int) ($id ?? 0);
$enterprise = null;
$metrics = [];
$contactUserId = null;
$d360 = null;
if (Database::configured()) {
    try {
        $repo = new PdoEnterpriseRepository(Database::pdo());
        $enterprise = $repo->findPublic($id);
        if ($enterprise !== null) {
            $metrics = $repo->metrics($id, 30);
            $contactUserId = $repo->contactUserId($id);
            try {
                $d360 = (new PdoEnterprise360Repository(Database::pdo()))->summary($id);
            } catch (Throwable) {
                $d360 = null;
            }
        }
    } catch (Throwable) {
        $enterprise = null;
    }
}
if ($enterprise === null) {
    echo CuiEmpty::render('企业不存在或未公开', '仅展示审核通过的企业。', CuiButton::render(['label' => '返回企业名录', 'href' => '/enterprises']));
    return;
}
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '企业名录', 'href' => '/enterprises'], ['label' => $enterprise['name']]]);
$contactRole = (string) ($enterprise['enterprise_type'] ?? 'both');
$contactLabel = $contactRole === 'buyer' ? '联系买家' : ($contactRole === 'seller' ? '联系卖家' : '联系企业');
$contactHref = $contactUserId !== null ? '/messages?to=' . $contactUserId . '&role=' . $contactRole : '/messages?contact=' . $contactRole;
echo CuiPageHeader::render([
    'title' => (string) $enterprise['name'],
    'subtitle' => (string) $enterprise['code'] . ' · ' . strtoupper((string) $enterprise['enterprise_type']) . ' · ' . (string) ($enterprise['industry'] ?? ''),
    'meta' => CuiBadge::render((string) $enterprise['status'], 'ok'),
    'actions' => [CuiButton::render(['label' => $contactLabel, 'icon' => 'chat', 'href' => $contactHref, 'variant' => 'primary']), CuiButton::render(['label' => '返回名录', 'href' => '/enterprises'])],
]);
$interactionType = 'enterprise';
$interactionId = (string) $id;
$interactionReturn = '/enterprises/' . (int) $id;
require PLATFORM_PATH . '/views/components/interaction-bar.php';
echo '<div class="kpis"><div class="kpi"><b>' . CuiHtml::e((string) $enterprise['scale']) . '</b><span>企业规模</span><em>' . (int) $enterprise['employee_count'] . ' 人</em></div><div class="kpi"><b>' . CuiHtml::e((string) $enterprise['credit_level']) . '</b><span>信用等级</span><em>平台评级</em></div><div class="kpi"><b>' . CuiHtml::e((string) ($enterprise['region'] ?? '—')) . '</b><span>地区</span><em>公开</em></div><div class="kpi"><b>' . count($metrics) . '</b><span>指标快照</span><em>近30天</em></div></div>';
if ($d360 !== null) {
    $kycStatus = is_array($d360['kyc'] ?? null) ? (string) $d360['kyc']['status'] : 'none';
    echo '<section class="service-panel"><div class="section-head"><h3>企业 360</h3><span>角色 / 实名 / 成员</span></div>';
    echo '<div class="kpis">';
    echo '<div class="kpi"><b>' . (int) $d360['role_count'] . '</b><span>已开通角色</span><em>buyer/seller/merchant</em></div>';
    echo '<div class="kpi"><b>' . CuiHtml::e($kycStatus) . '</b><span>实名认证</span><em>KYC</em></div>';
    echo '<div class="kpi"><b>' . (int) $d360['member_count'] . '</b><span>企业成员</span><em>members</em></div>';
    echo '<div class="kpi"><b>' . ($d360['dual_role'] ? 'YES' : 'NO') . '</b><span>买卖双角色</span><em>dual</em></div>';
    echo '</div>';
    if (($d360['roles'] ?? []) !== []) {
        echo '<div class="chip-row">';
        foreach ($d360['roles'] as $role) {
            echo '<a class="chip" href="' . Cui::url('/enterprises?role=' . rawurlencode((string) $role['role'])) . '">'
                . CuiHtml::e((string) $role['label']) . ' · ' . CuiHtml::e((string) $role['status']) . '</a>';
        }
        echo '</div>';
    }
    echo '</section>';
}
echo '<section class="service-panel"><div class="section-head"><h3>企业简介</h3><span>公开资料</span></div><p>' . CuiHtml::e((string) ($enterprise['public_summary'] ?? '暂无简介')) . '</p></section>';
$jsonLd = [
    '@context' => 'https://schema.org',
    '@type' => 'Organization',
    'name' => (string) $enterprise['name'],
    'url' => Cui::absoluteUrl('/enterprises/' . $id),
    'description' => (string) ($enterprise['public_summary'] ?? ''),
    'address' => ['@type' => 'PostalAddress', 'addressRegion' => (string) ($enterprise['region'] ?? '')],
    'identifier' => (string) $enterprise['code'],
];
$logoPath = trim((string) ($enterprise['logo_path'] ?? ''));
if ($logoPath !== '') {
    $jsonLd['logo'] = Cui::absoluteUrl($logoPath);
}
echo '<script type="application/ld+json" nonce="' . CuiHtml::e(Cui::cspNonce()) . '">' . json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
if ($metrics !== []) {
    $rows = [];
    foreach ($metrics as $m) {
        $rows[] = [CuiHtml::e((string) $m['metric_date']), '¥' . number_format((float) $m['gmv'], 2), (int) $m['order_count'], number_format((float) $m['response_rate'], 1) . '%', number_format((float) $m['delivery_score'], 2)];
    }
    echo '<section class="service-panel"><div class="section-head"><h3>经营指标</h3><span>近30天</span></div>' . CuiTable::render(['日期', 'GMV', '订单', '响应率', '交付分'], $rows) . '</section>';
}
