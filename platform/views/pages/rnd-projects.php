<?php
declare(strict_types=1);
/**
 * 研发项目列表与立项（GET /rnd/projects）。
 *
 * 数据入口 RndPageData::engine()：有库读仓储，无库回退演示数据并提示。
 * 立项表单 POST /rnd/projects（字段：name / project_type / stage / owner /
 * start_date / target_date / budget_cents，单位元），由路由层校验登录、CSRF 与 rnd.manage。
 */

$rndLoaded = RndPageData::engine();
$rndEngine = $rndLoaded['engine'];
$rndProjects = $rndEngine->projects();
$rndMetrics = $rndEngine->metrics();

$rndTypeLabels = ['npi' => 'NPI 新产品导入', 'ipd' => 'IPD 集成产品开发', 'platform' => '平台建设', 'prestudy' => '预研'];
$rndStageLabels = RndDeliveryEngine::STAGE_LABELS;
$rndStatusLabels = ['active' => '进行中', 'paused' => '已暂停', 'closed' => '已关闭'];
$rndStatusKinds = ['active' => 'ok', 'paused' => 'warn', 'closed' => 'blue'];
$rndLevelLabels = ['healthy' => '健康', 'watch' => '关注', 'risk' => '风险'];
$rndLevelKinds = ['healthy' => 'ok', 'watch' => 'warn', 'risk' => 'fail'];

/** 项目类型中文标签。 */
$rndTypeLabel = static function (string $type) use ($rndTypeLabels): string {
    return $rndTypeLabels[$type] ?? ($type !== '' ? strtoupper($type) : '—');
};
/** 项目阶段中文标签（优先引擎给出的 stage_label）。 */
$rndStageLabel = static function (array $project) use ($rndStageLabels): string {
    if (!empty($project['stage_label'])) {
        return (string) $project['stage_label'];
    }
    $stage = (string) ($project['stage'] ?? '');
    return (string) ($rndStageLabels[$stage] ?? ($stage !== '' ? $stage : '—'));
};
/** 项目健康：project() 已附带 health；列表行缺失时回退 projectHealth()。 */
$rndHealthOf = static function (array $project) use ($rndEngine): array {
    $health = is_array($project['health'] ?? null) ? $project['health'] : [];
    if ($health === []) {
        try {
            $health = $rndEngine->projectHealth((string) ($project['id'] ?? ''));
        } catch (Throwable) {
            $health = [];
        }
    }
    return [
        'score' => (int) ($health['score'] ?? 0),
        'level' => (string) ($health['level'] ?? ''),
        'reasons' => is_array($health['reasons'] ?? null) ? $health['reasons'] : [],
    ];
};
/** 金额（分 → 元）。 */
$rndMoney = static function (int $cents): string {
    return '¥' . number_format($cents / 100, 2);
};
$rndCanViewFinance = RndVisibilityPolicy::canViewAllFinance(Auth::role());

$rndNotice = Cui::flash('rnd_notice');
$rndError = Cui::flash('rnd_error');

// 项目健康汇总（KPI 用）。
$rndHealthyCount = 0;
$rndRiskCount = 0;
foreach ($rndProjects as $rndProjectRow) {
    $rndLevel = $rndHealthOf($rndProjectRow)['level'];
    if ($rndLevel === 'healthy') {
        $rndHealthyCount++;
    } elseif ($rndLevel === 'watch' || $rndLevel === 'risk') {
        $rndRiskCount++;
    }
}

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '研发管理'], ['label' => '研发项目']]);
require PLATFORM_PATH . '/views/components/rnd-tabs.php';
echo CuiPageHeader::render([
    'title' => '研发项目',
    'subtitle' => '研发项目组合：立项、阶段推进、负责人目标日期与预算执行一眼可见。',
    'actions' => [
        CuiButton::render(['label' => '研发驾驶舱', 'icon' => 'home', 'href' => '/rnd']),
        CuiButton::render(['label' => '研发度量', 'icon' => 'scan', 'href' => '/rnd/metrics']),
    ],
]);
if ($rndNotice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($rndNotice) . '</div>';
}
if ($rndError !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($rndError) . '</div>';
}
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';

echo '<div class="kpis">';
echo CuiKpi::render((string) count($rndProjects), '研发项目数', '全部项目');
echo CuiKpi::render((string) (int) ($rndMetrics['active_projects'] ?? 0), '活跃项目', '进行中');
echo CuiKpi::render((string) $rndHealthyCount, '健康项目', '健康等级');
echo CuiKpi::render((string) $rndRiskCount, '需关注项目', '关注 / 风险');
echo '</div>';

// ---- 项目列表 ----
$rndRows = [];
foreach ($rndProjects as $rndProjectRow) {
    $rndProjectId = (string) ($rndProjectRow['id'] ?? '');
    $rndHealth = $rndHealthOf($rndProjectRow);
    $rndLevel = $rndHealth['level'];
    $rndReasons = implode('；', array_map(static fn ($reason): string => (string) $reason, $rndHealth['reasons']));
    $rndBudget = (int) ($rndProjectRow['budget_cents'] ?? 0);
    $rndSpent = (int) ($rndProjectRow['spent_cents'] ?? 0);
    $rndPct = $rndBudget > 0 ? (int) round($rndSpent / $rndBudget * 100) : 0;
    $rndPctKind = $rndPct > 90 ? 'fail' : ($rndPct > 70 ? 'warn' : 'ok');
    $rndStatus = (string) ($rndProjectRow['status'] ?? '');
    $rndBudgetCell = $rndCanViewFinance
        ? CuiHtml::e($rndMoney($rndSpent) . ' / ' . $rndMoney($rndBudget)) . ' · ' . ($rndBudget > 0 ? CuiBadge::render($rndPct . '%', $rndPctKind) : CuiBadge::render('未设预算', 'warn'))
        : CuiBadge::render('Restricted', 'warn');
    $rndRows[] = [
        '<a href="' . Cui::url('/rnd/projects/' . rawurlencode($rndProjectId)) . '"><b>' . CuiHtml::e((string) ($rndProjectRow['project_no'] ?? $rndProjectId)) . '</b></a>',
        CuiHtml::e((string) ($rndProjectRow['name'] ?? '')),
        CuiHtml::e($rndTypeLabel((string) ($rndProjectRow['project_type'] ?? ''))),
        CuiHtml::e($rndStageLabel($rndProjectRow)),
        CuiBadge::render($rndStatusLabels[$rndStatus] ?? ($rndStatus !== '' ? $rndStatus : '—'), $rndStatusKinds[$rndStatus] ?? ''),
        CuiBadge::render(
            ($rndLevelLabels[$rndLevel] ?? ($rndLevel !== '' ? $rndLevel : '未知')) . ' ' . $rndHealth['score'] . ' 分',
            $rndLevelKinds[$rndLevel] ?? 'warn',
            $rndReasons !== '' ? ['title' => $rndReasons] : []
        ),
        CuiHtml::e((string) ($rndProjectRow['owner'] ?? '—')),
        CuiHtml::e((string) (($rndProjectRow['target_date'] ?? '') !== '' ? $rndProjectRow['target_date'] : '—')),
        $rndBudgetCell,
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>项目列表</h3><span>' . count($rndProjects) . ' 个项目 · 目标日期与预算使用率实时汇总</span></div>';
echo CuiTable::render(
    ['项目号', '名称', '类型', '阶段', '状态', '健康度', '负责人', '目标日期', '预算使用率'],
    $rndRows,
    ['empty' => '暂无研发项目；使用下方「研发项目立项」表单创建第一个项目。']
) . '</section>';

// ---- 立项表单 ----
echo '<section class="service-panel"><div class="section-head"><h3>研发项目立项</h3><span>POST /rnd/projects · 需登录并具备 rnd.manage 权限</span></div>';
if (!Auth::check()) {
    echo '<p class="hint">提交立项需要登录：<a href="' . Cui::url('/login?next=' . rawurlencode('/rnd/projects')) . '">去登录 →</a></p>';
}
echo '<form method="post" action="' . Cui::url('/rnd/projects') . '" class="cat-filter">' . Cui::csrfField();
echo '<input type="hidden" name="return" value="' . CuiHtml::e('/rnd/projects') . '">';
echo '<div class="filter-group"><span>项目名称</span><input class="input" name="name" maxlength="160" required placeholder="如：智能网关 NPI"></div>';
echo '<div class="filter-group"><span>项目类型</span><select class="input" name="project_type">';
foreach ($rndTypeLabels as $rndTypeValue => $rndTypeText) {
    echo '<option value="' . CuiHtml::e($rndTypeValue) . '">' . CuiHtml::e($rndTypeText) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>当前阶段</span><select class="input" name="stage">';
foreach ($rndStageLabels as $rndStageValue => $rndStageText) {
    echo '<option value="' . CuiHtml::e((string) $rndStageValue) . '">' . CuiHtml::e((string) $rndStageText) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-group"><span>项目负责人</span><input class="input" name="owner" maxlength="80" required placeholder="如：陈工"></div>';
echo '<div class="filter-group"><span>开始日期</span><input class="input" name="start_date" type="date"></div>';
echo '<div class="filter-group"><span>目标日期</span><input class="input" name="target_date" type="date"></div>';
echo '<div class="filter-group"><span>预算（元）</span><input class="input" name="budget_cents" type="number" min="0" step="0.01" value="0"></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '提交立项', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
echo '</form>';
echo '<p class="hint">预算按「元」填写，入库时换算为分；项目单号由后端按 RDP-YYYYMMDD-XXXXX 规则生成。</p>';
echo '</section>';
