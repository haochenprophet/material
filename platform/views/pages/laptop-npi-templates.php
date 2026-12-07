<?php
declare(strict_types=1);
/**
 * 全球笔记本 NPI 平台 · 模板中心（GET /laptop-npi/templates）。
 *
 * 展示 10 个公司画像、5 种生命周期模型、阶段 × 工作流检查项矩阵、按市场合规矩阵、
 * 平台认证清单，以及“基于画像复制自定义模板”的表单（POST /laptop-npi/templates/copy）。
 * 模板数据全部直接读取 LaptopNpiTemplates（模板单源），不依赖数据库，无库也可渲染。
 */

require_once PLATFORM_PATH . '/app/Data/LaptopNpiTemplates.php';

$notice = Cui::flash('npi_notice');
$error = Cui::flash('npi_error');

$profiles = LaptopNpiTemplates::PROFILES;
$lifecycleModels = LaptopNpiTemplates::LIFECYCLE_MODELS;
$workstreams = LaptopNpiTemplates::WORKSTREAMS;
$stages = LaptopNpiTemplates::STAGES;
$compliance = LaptopNpiTemplates::COMPLIANCE;
$platformCerts = LaptopNpiTemplates::PLATFORM_CERTS;

// 门禁严格度：1 宽松 / 2 标准 / 3 严格（阈值与引擎 gateReadiness 口径一致）。
$strictnessLabels = [
    1 => '宽松（70 分阈值）',
    2 => '标准（80 分阈值）',
    3 => '严格（90 分阈值）',
];
$strictnessKinds = [1 => 'blue', 2 => 'warn', 3 => 'fail'];

// 检查项统计：canonical stage × workstream，用于矩阵与汇总。
$canonicalStages = [];
$checkTotal = 0;
$requiredTotal = 0;
foreach (LaptopNpiTemplates::CHECKS as $canonicalStage => $workstreamChecks) {
    $canonicalStages[] = $canonicalStage;
    foreach ($workstreamChecks as $checks) {
        foreach ($checks as $check) {
            $checkTotal++;
            if (!empty($check['required'])) {
                $requiredTotal++;
            }
        }
    }
}
$matrixStages = $lifecycleModels['global_npi']['stages'] ?? $canonicalStages;
$complianceTotal = 0;
$blockingTotal = 0;
foreach ($compliance as $marketItems) {
    foreach ($marketItems as $complianceItem) {
        $complianceTotal++;
        if (!empty($complianceItem['blocking'])) {
            $blockingTotal++;
        }
    }
}

// 画像卡片图标（复用 CuiIcon 既有图标）。
$profileIcons = [
    'generic-global' => 'box', 'lenovo' => 'display', 'asus' => 'display', 'dell' => 'display',
    'hp' => 'display', 'apple' => 'display', 'intel' => 'chip', 'amd' => 'cpu',
    'ibm' => 'file', 'odm' => 'mechanical',
];

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => 'NPI 平台', 'href' => '/laptop-npi'],
    ['label' => '模板中心'],
]);
require PLATFORM_PATH . '/views/components/laptop-npi-tabs.php';
echo CuiPageHeader::render([
    'title' => '模板中心',
    'subtitle' => '公司画像、生命周期模型、阶段门禁检查项、全球合规与平台认证的单一模板源；基于画像可复制生成企业自定义模板。',
    'actions' => [
        CuiButton::render(['label' => 'NPI 驾驶舱', 'icon' => 'home', 'href' => '/laptop-npi']),
        CuiButton::render(['label' => '就绪总览', 'icon' => 'scan', 'href' => '/laptop-npi/readiness']),
        CuiButton::render(['label' => '知识库', 'icon' => 'file', 'href' => '/laptop-npi/knowledge']),
    ],
]);
if ($notice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($error !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>';
}
// 演示模式横幅：模板为内置单源，不受数据库配置影响，但统一提示当前为离线演示环境。
$loaded = [
    'demo' => !Database::configured(),
    'source' => Database::configured() ? 'database' : 'demo_not_configured',
];
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';
echo '<p class="hint">模板为内置单源：数据来自 LaptopNpiTemplates，可在无库环境完整浏览；复制后的自定义模板才会写入数据库。</p>';

// ---- 模板资产 KPI ----
echo '<div class="kpis">';
echo CuiKpi::render((string) count($profiles), '公司画像', 'OEM / ODM / 平台厂商 / 垂直整合');
echo CuiKpi::render((string) count($lifecycleModels), '生命周期模型', '12 / 6 / 5 阶段');
echo CuiKpi::render((string) count($workstreams), '研发工作流', '研发 / 供应链 / 制造 / 质量 / 合规 / 商务 / 服务');
echo CuiKpi::render((string) $checkTotal, '门禁检查项', '必需 ' . $requiredTotal . ' 项');
echo CuiKpi::render((string) count($stages), '阶段定义', 'canonical + 行业模型映射');
echo CuiKpi::render((string) $complianceTotal, '合规认证项', '阻断 ' . $blockingTotal . ' 项');
echo CuiKpi::render((string) count($platformCerts), '平台认证', 'WHCP / Evo / Advantage 等');
echo CuiKpi::render((string) count($workstreams), '工作流覆盖', '每阶段至少 3 条工作流');
echo '</div>';

// ---- 10 公司画像卡片 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>公司画像（10 个）</h2><span>类型 / 区域 / 生命周期 / 门禁严格度 / 公开证据 / 说明；点击复制到下方表单</span></div>';
echo '<div class="account-grid">';
foreach ($profiles as $profileCode => $profile) {
    $lifecycleCode = (string) ($profile['lifecycle_model'] ?? '');
    $lifecycleLabel = (string) ($lifecycleModels[$lifecycleCode]['label'] ?? $lifecycleCode);
    $strictness = (int) ($profile['gate_strictness'] ?? 2);
    $markets = is_array($profile['markets'] ?? null) ? $profile['markets'] : [];
    echo '<a class="account-card" href="' . Cui::url('/laptop-npi/templates?base_profile=' . rawurlencode($profileCode) . '#template-copy') . '">'
        . '<span>' . Cui::icon($profileIcons[$profileCode] ?? 'box') . '</span>'
        . '<b>' . CuiHtml::e((string) ($profile['label'] ?? $profileCode)) . '</b>'
        . '<small>' . CuiHtml::e((string) ($profile['company_type'] ?? '—')) . ' · ' . CuiHtml::e((string) ($profile['region'] ?? '—')) . '</small>'
        . '<small>生命周期：' . CuiHtml::e($lifecycleLabel) . '</small>'
        . '<small>门禁严格度：' . CuiHtml::e($strictnessLabels[$strictness] ?? (string) $strictness) . ' · 市场 ' . count($markets) . ' 个</small>'
        . '<small>公开证据：' . CuiHtml::e((string) ($profile['evidence'] ?? '—')) . '</small>'
        . '<i>复制为自定义模板 →</i>'
        . '</a>';
}
echo '</div>';
echo '<p class="hint">画像差异通过配置表达，不代表任何公司内部机密流程；「公开证据」为行业公开资料摘要。</p>';
echo '</section>';

// ---- 生命周期模型对比 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>生命周期模型对比</h2><span>5 种模型 · 阶段顺序即门禁顺序</span></div>';
$lifecycleRows = [];
foreach ($lifecycleModels as $modelCode => $model) {
    $modelStages = is_array($model['stages'] ?? null) ? $model['stages'] : [];
    $stageLabels = [];
    foreach ($modelStages as $stageCode) {
        $stageLabels[] = (string) ($stages[$stageCode]['label'] ?? $stageCode);
    }
    $relatedProfiles = [];
    foreach ($profiles as $profileCode => $profile) {
        if ((string) ($profile['lifecycle_model'] ?? '') === $modelCode) {
            $relatedProfiles[] = (string) ($profile['label'] ?? $profileCode);
        }
    }
    $lifecycleRows[] = [
        ['html' => '<b>' . CuiHtml::e((string) ($model['label'] ?? $modelCode)) . '</b><br><span class="hint">' . CuiHtml::e($modelCode) . '</span>'],
        CuiHtml::e((string) count($modelStages)),
        CuiHtml::e(implode(' → ', $stageLabels)),
        CuiHtml::e($relatedProfiles === [] ? '—' : implode('、', $relatedProfiles)),
    ];
}
echo CuiTable::render(['生命周期模型', '阶段数', '阶段顺序', '适用画像'], $lifecycleRows, ['empty' => '暂无生命周期模型。']);
echo '</section>';

// ---- 阶段 × 工作流检查项矩阵 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>阶段 × 工作流检查项矩阵</h2><span>以 global_npi 12 阶段展示 canonical 检查项数量；替代生命周期按 canonical 映射复用</span></div>';
$matrixHeaders = ['阶段'];
foreach ($workstreams as $workstream) {
    $matrixHeaders[] = (string) $workstream['label'];
}
$matrixHeaders[] = '合计';
$matrixRows = [];
$workstreamTotals = array_fill_keys(array_keys($workstreams), 0);
foreach ($matrixStages as $stageCode) {
    $canonical = (string) ($stages[$stageCode]['canonical'] ?? $stageCode);
    $row = ['<b>' . CuiHtml::e((string) ($stages[$stageCode]['label'] ?? $stageCode)) . '</b><br><span class="hint">' . CuiHtml::e($stageCode) . '</span>'];
    $rowTotal = 0;
    foreach (array_keys($workstreams) as $workstreamCode) {
        $count = is_array(LaptopNpiTemplates::CHECKS[$canonical][$workstreamCode] ?? null)
            ? count(LaptopNpiTemplates::CHECKS[$canonical][$workstreamCode])
            : 0;
        $workstreamTotals[$workstreamCode] += $count;
        $rowTotal += $count;
        $row[] = CuiHtml::e((string) $count);
    }
    $row[] = CuiHtml::e((string) $rowTotal);
    $matrixRows[] = $row;
}
$totalRow = ['<b>合计</b>'];
foreach (array_keys($workstreams) as $workstreamCode) {
    $totalRow[] = CuiHtml::e((string) ($workstreamTotals[$workstreamCode] ?? 0));
}
$totalRow[] = CuiHtml::e((string) array_sum($workstreamTotals));
$matrixRows[] = $totalRow;
echo CuiTable::render($matrixHeaders, $matrixRows, ['empty' => '暂无检查项矩阵数据。']);
echo '<p class="hint">每阶段至少覆盖 3 条工作流；检查项含必需/可选、责任角色与证据要求，由引擎判定门禁就绪度。</p>';
echo '</section>';

// ---- 合规矩阵（按市场） ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>合规矩阵（按市场）</h2><span>按目标市场自动生成认证清单；阻断认证未通过时阻断 MP/上市门</span></div>';
$complianceRows = [];
foreach ($compliance as $market => $marketItems) {
    $blockingItems = [];
    $optionalItems = [];
    foreach ($marketItems as $complianceItem) {
        $label = (string) ($complianceItem['code'] ?? '') . ' · ' . (string) ($complianceItem['name'] ?? '');
        if (!empty($complianceItem['blocking'])) {
            $blockingItems[] = '<span class="badge badge-fail">' . CuiHtml::e($label) . '</span>';
        } else {
            $optionalItems[] = '<span class="badge badge-blue">' . CuiHtml::e($label) . '</span>';
        }
    }
    $complianceRows[] = [
        '<b>' . CuiHtml::e((string) $market) . '</b>',
        ['html' => (string) count($marketItems)],
        ['html' => $blockingItems === [] ? '<span class="hint">无</span>' : implode(' ', $blockingItems)],
        ['html' => $optionalItems === [] ? '<span class="hint">无</span>' : implode(' ', $optionalItems)],
    ];
}
echo CuiTable::render(['目标市场', '认证项', '阻断认证', '非阻断认证'], $complianceRows, ['empty' => '暂无合规矩阵。']);
echo '</section>';

// ---- 平台认证 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>平台认证（可选）</h2><span>生态/平台厂商认证，按项目目标平台与客户要求选择</span></div>';
$platformCertRows = [];
foreach ($platformCerts as $platformCert) {
    $platformCertRows[] = [
        CuiHtml::e((string) ($platformCert['code'] ?? '')),
        CuiHtml::e((string) ($platformCert['name'] ?? '')),
        CuiHtml::e((string) ($platformCert['vendor'] ?? '')),
        ['html' => CuiBadge::render(!empty($platformCert['blocking']) ? '阻断' : '可选', !empty($platformCert['blocking']) ? 'fail' : 'blue')],
    ];
}
echo CuiTable::render(['认证代码', '认证名称', '发证方', '默认属性'], $platformCertRows, ['empty' => '暂无平台认证清单。']);
echo '</section>';

// ---- 模板复制表单 ----
$selectedBaseProfile = trim((string) ($_GET['base_profile'] ?? ''));
if ($selectedBaseProfile !== '' && !isset($profiles[$selectedBaseProfile])) {
    $selectedBaseProfile = '';
}
echo '<section class="service-panel" id="template-copy">';
echo '<div class="section-head"><h2>复制为公司自定义模板</h2><span>基于画像复制模板，覆盖阶段/门禁/检查项/角色/合规/币种，不影响其他公司；写入需 npi.admin 权限</span></div>';
if (!Auth::can('npi.admin')) {
    echo '<p class="hint">当前账号可查看模板；复制为公司自定义模板需要 npi.admin 权限（管理员）。</p>';
} else {
    echo '<form method="post" action="' . Cui::url('/laptop-npi/templates/copy') . '" class="cat-filter">';
    echo Cui::csrfField();
    echo '<div class="filter-group"><span>基础画像</span><select class="input" name="base_profile" required>';
    foreach ($profiles as $profileCode => $profile) {
        echo '<option value="' . CuiHtml::e($profileCode) . '"' . ($selectedBaseProfile === $profileCode ? ' selected' : '') . '>'
            . CuiHtml::e((string) ($profile['label'] ?? $profileCode)) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-group"><span>模板名称</span><input class="input" name="name" required maxlength="120" placeholder="如：XX 公司全球 NPI 模板 v1"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '复制模板', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
    echo '</form>';
}
echo '<p class="hint">复制后的模板保存于 sc_laptop_npi_template（config_json 覆盖画像配置）；项目创建时锁定模板版本，后续模板升级不影响在研项目。</p>';
echo '</section>';
