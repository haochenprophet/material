<?php
declare(strict_types=1);
/**
 * 产品卓越工作台（GET /rnd/excellence）· Jobs 五透镜。
 *
 * 取数：RndExcellencePageData::engine()（R&D 程序快照 + 卓越持久化；无库/缺表降级演示）。
 * 展示：五透镜 KPI / 24 理念速览 / 组合专注（WIP/Kill/Defer/Vision Brief）/
 * DRI 矩阵 / 卓越评分卡 / Demo 与评审日历 / Ship 与 Claim-Evidence / 保密与学习 / 指导面板。
 * 迭代 2：仅 rnd.manage 显示「评估维护」「组合专注维护」表单（CSRF，POST assessment/focus）；
 * 其余区域保持只读展示；全部动态输出经 CuiHtml::e() 转义；无内联脚本。
 */

$exLoaded = RndExcellencePageData::engine();
$exEngine = $exLoaded['engine'];
$exPrinciples = (array) ($exLoaded['principles'] ?? []);
$exFocus = (array) ($exLoaded['focus'] ?? []);
$exSummary = (array) ($exLoaded['summary'] ?? []);
$exLensDefs = RndExcellencePageData::lensDefinitions();
$exNotice = Cui::flash('rnd_notice');
$exError = Cui::flash('rnd_error');
$loaded = $exLoaded;

/** 引擎调用兜底：单次判定异常不导致整页 500。 */
$exCall = static function (callable $callback, mixed $fallback = []) {
    try {
        return $callback();
    } catch (Throwable) {
        return $fallback;
    }
};
$exPrograms = (array) $exCall(static fn (): array => $exEngine->programs(), []);
$exProgramMap = [];
foreach ($exPrograms as $exProgramRow) {
    $exProgramMap[(string) ($exProgramRow['id'] ?? '')] = $exProgramRow;
}
$exProgramLabel = static function (string $programId) use ($exProgramMap): string {
    $program = $exProgramMap[$programId] ?? [];
    $programNo = (string) ($program['program_no'] ?? $programId);
    $programName = (string) ($program['name'] ?? '');
    return $programName !== '' ? $programNo . ' · ' . $programName : $programNo;
};

// ---- 迭代 5：DRI 深度五维（阶段门/检查项/任务/风险/决策）----
$exDriScopeDefs = RndExcellencePageData::driScopeDefinitions();
$exDriCoverage = static function (array $assessment) use ($exDriScopeDefs): array {
    $scopes = is_array($assessment['dri_scopes'] ?? null) ? $assessment['dri_scopes'] : [];
    $covered = 0;
    $missing = [];
    foreach ($exDriScopeDefs as $scopeKey => $scopeLabel) {
        if (trim((string) ($scopes[$scopeKey] ?? '')) !== '') {
            $covered++;
        } else {
            $missing[] = $scopeLabel;
        }
    }
    $total = count($exDriScopeDefs);
    return [
        'covered' => $covered,
        'total' => $total,
        'missing' => $missing,
        'percent' => $total > 0 ? (int) round($covered / $total * 100) : 0,
    ];
};

// ---- 迭代 2：评估维护 / 组合专注表单（只读展示不变；表单仅 rnd.manage 可见）----
$exCanManage = Auth::check() && Auth::can('rnd.manage');
$exProgramOptions = [];
$exFormProgramId = '';
$exFormAssessment = [];
if ($exCanManage) {
    $exProgramOptions = RndExcellencePageData::programOptions();
    $exGetProgramId = trim((string) ($_GET['program_id'] ?? ''));
    foreach ($exProgramOptions as $exProgramOption) {
        if ($exGetProgramId !== '' && (string) ($exProgramOption['id'] ?? '') === $exGetProgramId) {
            $exFormProgramId = (string) $exProgramOption['id'];
        }
    }
    if ($exFormProgramId === '' && $exProgramOptions !== []) {
        $exFormProgramId = (string) ($exProgramOptions[0]['id'] ?? '');
    }
    if ($exFormProgramId !== '') {
        $exFormAssessment = RndExcellencePageData::assessmentFor($exFormProgramId);
    }
}
$exFormSecrecy = strtolower((string) ($exFormAssessment['secrecy'] ?? 'internal'));
$exFormRestricted = $exFormSecrecy !== '' && !RndExcellencePageData::canViewSecrecy($exFormSecrecy);
if ($exFormRestricted) {
    $exFormAssessment = RndExcellencePageData::redactAssessment($exFormAssessment, $exFormSecrecy);
}
$exFormVision = is_array($exFormAssessment['vision'] ?? null) ? $exFormAssessment['vision'] : [];
$exFormTeam = is_array($exFormAssessment['team'] ?? null) ? $exFormAssessment['team'] : [];
$exFormCraft = is_array($exFormAssessment['craft'] ?? null) ? $exFormAssessment['craft'] : [];
$exFormDemo = is_array($exFormAssessment['demo'] ?? null) ? $exFormAssessment['demo'] : [];
$exFormShip = is_array($exFormAssessment['ship'] ?? null) ? $exFormAssessment['ship'] : [];
$exFormReview = is_array($exFormAssessment['review'] ?? null) ? $exFormAssessment['review'] : [];
$exFormDriScopes = is_array($exFormAssessment['dri_scopes'] ?? null) ? $exFormAssessment['dri_scopes'] : [];
$exFormClaims = is_array($exFormAssessment['claims'] ?? null) ? $exFormAssessment['claims'] : [];
$exFormCraftLabels = ['simplicity' => '简洁 Simplicity', 'design' => '设计 Design', 'integration' => '集成 Integration', 'quality' => '质量 Quality', 'experience' => '体验 Experience'];
$exFormClaimLines = [];
foreach ($exFormClaims as $exFormClaim) {
    if (!is_array($exFormClaim)) {
        continue;
    }
    $exFormClaimLines[] = (string) ($exFormClaim['claim'] ?? '') . '|' . (string) ($exFormClaim['evidence'] ?? '') . '|' . (!empty($exFormClaim['verified']) ? '1' : '0');
}
$exFormClaimsText = implode("\n", $exFormClaimLines);
$exFormTeamRolesText = implode(', ', array_map('strval', is_array($exFormTeam['key_roles'] ?? null) ? $exFormTeam['key_roles'] : []));
$exFormTradeoffsText = implode(', ', array_map('strval', is_array($exFormShip['tradeoffs'] ?? null) ? $exFormShip['tradeoffs'] : []));
$exFormRedlinesText = implode(', ', array_map('strval', is_array($exFormAssessment['redlines'] ?? null) ? $exFormAssessment['redlines'] : []));
$exEvidenceTypeOptions = ['prototype' => '工程原型', 'sample' => '样机', 'video' => '演示视频', 'data' => '实测数据', 'live_demo' => '现场演示', 'pilot' => '试点'];
$exFormDemoLabels = $exEvidenceTypeOptions;
$exFormCadenceLabels = ['weekly' => '每周', 'biweekly' => '双周', 'monthly' => '每月', 'quarterly' => '每季', 'ad_hoc' => '临时'];
if (defined('RndExcellenceEngine::DEMO_EVIDENCE_TYPES')) {
    $exEngineEvidenceTypes = constant('RndExcellenceEngine::DEMO_EVIDENCE_TYPES');
    if (is_array($exEngineEvidenceTypes) && $exEngineEvidenceTypes !== []) {
        $exEvidenceTypeOptions = [];
        foreach ($exEngineEvidenceTypes as $exEvidenceTypeValue) {
            $exEvidenceTypeOptions[(string) $exEvidenceTypeValue] = $exFormDemoLabels[(string) $exEvidenceTypeValue] ?? (string) $exEvidenceTypeValue;
        }
    }
}
$exCadenceOptions = $exFormCadenceLabels;
if (defined('RndExcellenceEngine::REVIEW_CADENCES')) {
    $exEngineCadences = constant('RndExcellenceEngine::REVIEW_CADENCES');
    if (is_array($exEngineCadences) && $exEngineCadences !== []) {
        $exCadenceOptions = [];
        foreach ($exEngineCadences as $exCadenceValue) {
            $exCadenceOptions[(string) $exCadenceValue] = $exFormCadenceLabels[(string) $exCadenceValue] ?? (string) $exCadenceValue;
        }
    }
}

$exLevelLabels = ['excellent' => '卓越', 'strong' => '优秀', 'watch' => '关注', 'risk' => '风险', 'unassessed' => '未评估'];
$exLevelKinds = ['excellent' => 'ok', 'strong' => 'blue', 'watch' => 'warn', 'risk' => 'fail', 'unassessed' => ''];
$exDecisionLabels = ['go' => 'GO', 'hold' => 'HOLD', 'kill' => 'KILL', 'recycle' => 'RECYCLE', 'approved' => 'GO', 'rejected' => '驳回', 'assess' => '补评估', 'redesign' => 'REDESIGN', 'conditional_go' => '条件 GO'];
$exSecrecyLabels = ['public' => '公开', 'internal' => '内部', 'confidential' => '机密', 'secret' => '绝密'];
$exSecrecyKinds = ['public' => '', 'internal' => 'blue', 'confidential' => 'warn', 'secret' => 'fail'];
$exCadenceLabels = ['weekly' => '每周', 'biweekly' => '双周', 'monthly' => '每月', 'quarterly' => '每季', 'ad_hoc' => '临时'];
$exReviewTypeLabels = ['product_review' => '产品评审', 'gate_review' => '门禁评审', 'deep_dive' => '深潜评审', 'planned_review' => '计划评审'];
$exReviewStatusLabels = ['scheduled' => '已排期', 'done' => '已完成', 'overdue' => '已逾期', 'planned' => '已计划', 'late' => '已逾期', 'cancelled' => '已取消'];
$exReviewStatusKinds = ['scheduled' => 'blue', 'done' => 'ok', 'overdue' => 'fail', 'planned' => 'blue', 'late' => 'fail', 'cancelled' => ''];
$exReviewStatusOptions = RndExcellencePageData::reviewStatusOptions();
$exDemoTypeLabels = ['prototype' => '工程原型', 'sample' => '样机', 'video' => '演示视频', 'data' => '实测数据', 'live_demo' => '现场演示', 'pilot' => '试点']; 

/** 0-1 比率 → 百分比字符串；已是百分数（>1）则原样保留。 */
$exPercent = static function (mixed $value): string {
    if (!is_numeric($value)) {
        return '—';
    }
    $number = (float) $value;
    if ($number <= 1.0) {
        return (string) (int) round($number * 100) . '%';
    }
    return (string) (int) round($number) . '%';
};
/** 分值展示。 */
$exScore = static function (mixed $value): string {
    return is_numeric($value) ? (string) (int) round((float) $value) : '—';
};
/** 数组/字符串列表归一为字符串。 */
$exList = static function (mixed $value): array {
    if (is_array($value)) {
        $out = [];
        foreach ($value as $item) {
            if (is_array($item)) {
                $out[] = (string) ($item['title'] ?? $item['name'] ?? $item['label'] ?? $item['code'] ?? json_encode($item, JSON_UNESCAPED_UNICODE));
            } else {
                $out[] = (string) $item;
            }
        }
        return $out;
    }
    if (is_string($value) && trim($value) !== '') {
        return [trim($value)];
    }
    return [];
};

// ---- 逐程序评分 / 评估（评分卡、DRI、Demo、Ship、Claim、密级共用） ----
$exScoreRows = [];
$exAssessmentMap = [];
$exRestrictedByProgram = [];
$exLensScoreSum = array_fill_keys(array_keys($exLensDefs), ['sum' => 0.0, 'count' => 0]);
foreach ($exPrograms as $exProgramRow) {
    $exProgramId = (string) ($exProgramRow['id'] ?? '');
    $exAssessmentRaw = (array) $exCall(static fn (): array => $exEngine->assessment($exProgramId), []);
    $exSecrecyLevel = strtolower(trim((string) ($exAssessmentRaw['secrecy'] ?? 'internal')));
    $exCanViewAssessment = $exAssessmentRaw === [] || RndExcellencePageData::canViewSecrecy($exSecrecyLevel);
    if ($exCanViewAssessment) {
        $exScoreData = (array) $exCall(static fn (): array => $exEngine->score($exProgramId), []);
        $exAssessment = $exAssessmentRaw;
    } else {
        // 迭代 9：不可见评估不取分数/详情，避免任何泄漏。
        $exScoreData = [];
        $exAssessment = RndExcellencePageData::redactAssessment($exAssessmentRaw, $exSecrecyLevel);
        $exRestrictedByProgram[$exProgramId] = $exSecrecyLevel;
    }
    $exAssessmentMap[$exProgramId] = $exAssessment;
    $exLenses = $exCanViewAssessment
        ? (is_array($exScoreData['lenses'] ?? null) ? $exScoreData['lenses'] : (is_array($exScoreData['lens_scores'] ?? null) ? $exScoreData['lens_scores'] : []))
        : [];
    foreach (array_keys($exLensDefs) as $exLensCode) {
        if (isset($exLenses[$exLensCode]) && is_numeric($exLenses[$exLensCode])) {
            $exLensScoreSum[$exLensCode]['sum'] += (float) $exLenses[$exLensCode];
            $exLensScoreSum[$exLensCode]['count']++;
        }
    }
    $exVision = is_array($exAssessment['vision'] ?? null) ? $exAssessment['vision'] : [];
    $exVisionFields = ['user', 'pain', 'north_star', 'not_doing', 'mission', 'success_metric', 'dri'];
    $exVisionFilled = 0;
    $exVisionMissing = [];
    foreach ($exVisionFields as $exVisionKey) {
        if (trim((string) ($exVision[$exVisionKey] ?? '')) !== '') {
            $exVisionFilled++;
        } else {
            $exVisionMissing[] = $exVisionKey;
        }
    }
    $exScoreRows[] = [
        'program_id' => $exProgramId,
        'score' => $exCanViewAssessment ? (int) ($exScoreData['score'] ?? $exScoreData['total'] ?? 0) : 0,
        'level' => $exCanViewAssessment ? (string) ($exScoreData['level'] ?? 'unassessed') : '',
        'unassessed' => $exCanViewAssessment && (!empty($exScoreData['unassessed']) || $exAssessmentRaw === []),
        'restricted' => !$exCanViewAssessment,
        'secrecy' => $exSecrecyLevel,
        'secrecy_label' => RndExcellencePageData::secrecyLabel($exSecrecyLevel),
        'lenses' => $exLenses,
        'blockers' => $exCanViewAssessment ? $exList($exScoreData['blockers'] ?? []) : [],
        'warnings' => $exCanViewAssessment ? $exList($exScoreData['warnings'] ?? []) : [],
        'assessment' => $exAssessment,
        'vision_filled' => $exVisionFilled,
        'vision_missing' => $exVisionMissing,
        'vision_percent' => (int) round($exVisionFilled / count($exVisionFields) * 100),
        'redlines' => $exCanViewAssessment ? $exList($exAssessment['redlines'] ?? []) : [],
    ];
}
$exScoreRowMap = [];
foreach ($exScoreRows as $exScoreRowForMap) {
    $exScoreRowMap[(string) $exScoreRowForMap['program_id']] = $exScoreRowForMap;
}
$exRestrictedRowOf = static function (string $programId) use ($exScoreRowMap): ?array {
    $row = $exScoreRowMap[$programId] ?? null;
    return is_array($row) && !empty($row['restricted']) ? $row : null;
};
$exRestrictedBadge = static function (array $row): string {
    return CuiBadge::render('密级受限（' . (string) ($row['secrecy_label'] ?? '') . '）', 'warn');
};

// ---- 五透镜 KPI（组合层；优先引擎 kpis，缺失时用程序五透镜均分兜底） ----
$exLensAverage = static function (string $lensCode) use ($exLensScoreSum): ?float {
    $bucket = $exLensScoreSum[$lensCode] ?? ['sum' => 0.0, 'count' => 0];
    return (int) $bucket['count'] > 0 ? round((float) $bucket['sum'] / (int) $bucket['count'], 1) : null;
};
$exKpiValue = static function (string $key, string $lensCode, bool $asPercent) use ($exSummary, $exLensAverage, $exPercent, $exScore): string {
    if (isset($exSummary[$key]) && $exSummary[$key] !== '') {
        return $asPercent ? $exPercent($exSummary[$key]) : $exScore($exSummary[$key]);
    }
    $average = $exLensAverage($lensCode);
    if ($average === null) {
        return '—';
    }
    return $asPercent ? (string) (int) round($average) . '%' : (string) (int) round($average);
};
$exFocusIndexValue = '—';
if (isset($exSummary['focus_index']) && is_numeric($exSummary['focus_index'])) {
    $exFocusIndexValue = (string) (int) round((float) $exSummary['focus_index'] * 100) . '%';
} else {
    $exFocusIndexValue = $exKpiValue('focus_index', 'focus', true);
}
$exFocusWipValue = (int) ($exFocus['wip'] ?? $exFocus['active'] ?? count(array_filter($exPrograms, static fn (array $program): bool => (string) ($program['status'] ?? 'active') === 'active')));
$exKpiLenses = [
    'focus' => ['value' => $exFocusIndexValue, 'label' => 'Focus 专注', 'trend' => 'WIP ' . $exFocusWipValue . ' / 上限 ' . (int) ($exFocus['wip_limit'] ?? $exFocus['limit'] ?? 3)],
    'craft' => ['value' => $exKpiValue('craft_avg', 'craft', false), 'label' => 'Craft 匠心', 'trend' => '五维均分 / 红线 0'],
    'ownership' => ['value' => $exKpiValue('demo_coverage', 'ownership', true), 'label' => 'Ownership 端到端', 'trend' => 'Demo 证据覆盖'],
    'accountability' => ['value' => $exKpiValue('dri_coverage', 'accountability', true), 'label' => 'Accountability 责任', 'trend' => 'DRI / 评审覆盖'],
    'ship' => ['value' => $exKpiValue('ship_adherence', 'ship', true), 'label' => 'Ship 交付', 'trend' => '按承诺里程碑'],
];

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '研发管理', 'href' => '/rnd'], ['label' => '产品卓越']]);
require PLATFORM_PATH . '/views/components/rnd-program-tabs.php';
echo CuiPageHeader::render([
    'title' => '产品卓越工作台',
    'subtitle' => '以产品卓越为第一性：Focus / Craft / Ownership / Accountability / Ship 五透镜，把乔布斯理念变成可计算、可阻断、可追溯的研发机制。',
    'actions' => [
        CuiButton::render(['label' => '研发驾驶舱', 'icon' => 'home', 'href' => '/rnd']),
        CuiButton::render(['label' => '研发程序', 'icon' => 'list', 'href' => '/rnd/programs']),
        CuiButton::render(['label' => 'ODM 清单', 'icon' => 'check', 'href' => '/rnd/final-items']),
        CuiButton::render(['label' => 'NPI 知识库', 'icon' => 'search', 'href' => '/laptop-npi/knowledge']),
        CuiButton::render(['label' => 'Function matrix', 'icon' => 'list', 'href' => '/rnd/disciplines']),
        CuiButton::render(['label' => 'Weekly report', 'icon' => 'download', 'href' => '/rnd/disciplines/report']),
    ],
]);
if ($exNotice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($exNotice) . '</div>';
}
if ($exError !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($exError) . '</div>';
}
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';
$exSourceLabels = [
    'database' => '数据库（R&D 程序快照）',
    'demo_not_configured' => '演示（数据库未配置）',
    'demo_empty' => '演示（数据库暂无程序）',
    'demo_error' => '演示（数据库查询失败回退）',
];
echo '<div class="account-tip">' . Cui::icon('alert')
    . ' 数据源：' . CuiHtml::e($exSourceLabels[(string) ($exLoaded['source'] ?? '')] ?? (string) ($exLoaded['source'] ?? ''))
    . ' · 评估持久化：' . (!empty($exLoaded['persisted']) ? '已接入（迁移 131）' : '未持久化（缺表/演示回退）')
    . '</div>';
$exVisibleSecrecyLabels = [];
foreach (['public', 'internal', 'confidential', 'secret'] as $exSecrecyLevelOption) {
    if (RndExcellencePageData::canViewSecrecy($exSecrecyLevelOption)) {
        $exVisibleSecrecyLabels[] = RndExcellencePageData::secrecyLabel($exSecrecyLevelOption);
    }
}
echo '<div class="account-tip">' . Cui::icon('alert')
    . ' 当前账号（' . CuiHtml::e(Auth::role()) . '）可见密级：' . CuiHtml::e($exVisibleSecrecyLabels !== [] ? implode(' / ', $exVisibleSecrecyLabels) : '无')
    . '；超出范围的评估仅显示「密级受限（级别）」徽标，页面级不渲染分数/责任人/claim 等详情。</div>';

// ---- 五透镜 KPI ----
echo '<div class="kpis">';
foreach ($exKpiLenses as $exLensValue) {
    echo CuiKpi::render((string) $exLensValue['value'], (string) $exLensValue['label'], (string) $exLensValue['trend']);
}
echo '</div>';
echo '<div class="account-tip">' . Cui::icon('alert')
    . ' 阻断 ' . (int) ($exSummary['blockers'] ?? 0) . ' 项 · 警告 ' . (int) ($exSummary['warnings'] ?? 0) . ' 项 · 评估程序 '
    . (int) ($exSummary['assessments'] ?? 0) . ' 个 · 未评估 ' . (int) ($exSummary['unassessed'] ?? 0) . ' 个 · 评分范围 0-100（阻断 -10 / 警告 -5）。</div>';

if ($exPrograms === []) {
    echo '<section class="service-panel">';
    echo CuiEmpty::render('暂无研发程序', '当前没有可评估的 R&D 程序；请先在研发程序页创建程序后再查看产品卓越。', CuiButton::render(['label' => '研发程序', 'icon' => 'list', 'href' => '/rnd/programs']));
    echo '</section>';
}

// ---- 迭代 6：PI 覆盖度（按程序展示 24 PI 度量与 covered/gap/manual）----
$exCoverageProgramId = trim((string) ($_GET['program'] ?? ''));
$exCoverageProgramIds = [];
foreach ($exPrograms as $exCoverageProgramOption) {
    $exCoverageProgramIds[] = (string) ($exCoverageProgramOption['id'] ?? '');
}
if (!in_array($exCoverageProgramId, $exCoverageProgramIds, true)) {
    $exCoverageProgramId = $exCoverageProgramIds[0] ?? '';
}
$exCoverageRaw = $exCoverageProgramId !== '' ? RndExcellencePageData::principleCoverage($exCoverageProgramId) : [];
$exCoverageRestrictedRow = $exCoverageProgramId !== '' ? $exRestrictedRowOf($exCoverageProgramId) : null;
if ($exCoverageRestrictedRow !== null) {
    // 迭代 9：所选程序密级超出账号可见范围时，不读取/不渲染覆盖详情。
    $exCoverageRaw = [];
}
$exCoverageStatusLabels = ['covered' => '已覆盖', 'gap' => '缺口', 'manual' => '人工', '' => '未接入'];
$exCoverageStatusKinds = ['covered' => 'ok', 'gap' => 'fail', 'manual' => 'warn', '' => ''];
$exCoverageNormalizeStatus = static function (mixed $value): string {
    $text = strtolower(trim((string) $value));
    if (in_array($text, ['covered', 'cover', 'auto', 'automatic', '已覆盖', '覆盖'], true)) {
        return 'covered';
    }
    if (in_array($text, ['gap', 'gaps', 'missing', 'fail', 'todo', '未覆盖', '缺口'], true)) {
        return 'gap';
    }
    if (in_array($text, ['manual', '人工', '手动', 'partial', 'warn'], true)) {
        return 'manual';
    }
    return '';
};
$exCoverageListSource = [];
if (is_array($exCoverageRaw)) {
    foreach (['principles', 'items', 'rows', 'coverage_list', 'details'] as $exCoverageKey) {
        if (isset($exCoverageRaw[$exCoverageKey]) && is_array($exCoverageRaw[$exCoverageKey])) {
            $exCoverageListSource = $exCoverageRaw[$exCoverageKey];
            break;
        }
    }
    if ($exCoverageListSource === [] && array_is_list($exCoverageRaw) && $exCoverageRaw !== []
        && is_array($exCoverageRaw[0] ?? null)
        && (isset($exCoverageRaw[0]['code']) || isset($exCoverageRaw[0]['pi']))) {
        $exCoverageListSource = $exCoverageRaw;
    }
    if ($exCoverageListSource === [] && !array_is_list($exCoverageRaw)) {
        foreach ($exCoverageRaw as $exCoverageKey => $exCoverageValue) {
            if (is_string($exCoverageKey) && preg_match('/^PI-\d+$/i', $exCoverageKey) === 1) {
                $exCoverageListSource[] = is_array($exCoverageValue)
                    ? $exCoverageValue + ['code' => $exCoverageKey]
                    : ['code' => $exCoverageKey, 'coverage' => (string) $exCoverageValue];
            } elseif (is_array($exCoverageValue) && isset($exCoverageValue['code'])) {
                $exCoverageListSource[] = $exCoverageValue;
            }
        }
    }
}
$exCoverageByCode = [];
foreach ($exCoverageListSource as $exCoverageRow) {
    if (!is_array($exCoverageRow)) {
        continue;
    }
    $exCoverageCode = strtoupper(trim((string) ($exCoverageRow['code'] ?? $exCoverageRow['pi'] ?? $exCoverageRow['principle'] ?? $exCoverageRow['id'] ?? '')));
    if ($exCoverageCode === '') {
        continue;
    }
    $exCoverageByCode[$exCoverageCode] = [
        'coverage' => $exCoverageNormalizeStatus($exCoverageRow['coverage'] ?? $exCoverageRow['status'] ?? $exCoverageRow['state'] ?? ''),
        'measure' => (string) ($exCoverageRow['measure'] ?? $exCoverageRow['metric'] ?? $exCoverageRow['description'] ?? ''),
        'evidence' => (string) ($exCoverageRow['evidence'] ?? $exCoverageRow['detail'] ?? ''),
    ];
}
$exCoverageCounts = ['covered' => 0, 'gap' => 0, 'manual' => 0];
if ($exCoverageByCode !== []) {
    foreach ($exCoverageByCode as $exCoverageEntry) {
        if (isset($exCoverageCounts[$exCoverageEntry['coverage']])) {
            $exCoverageCounts[$exCoverageEntry['coverage']]++;
        }
    }
} else {
    $exCoverageCountsSource = is_array($exCoverageRaw['counts'] ?? null) ? $exCoverageRaw['counts'] : $exCoverageRaw;
    foreach (['covered', 'gap', 'manual'] as $exCoverageCountKey) {
        if (isset($exCoverageCountsSource[$exCoverageCountKey]) && is_numeric($exCoverageCountsSource[$exCoverageCountKey])) {
            $exCoverageCounts[$exCoverageCountKey] = (int) $exCoverageCountsSource[$exCoverageCountKey];
        }
    }
}
$exCoverageTotal = $exCoverageByCode !== [] ? count($exCoverageByCode) : count($exPrinciples);
$exCoverageRate = $exCoverageTotal > 0 ? (int) round($exCoverageCounts['covered'] / $exCoverageTotal * 100) : 0;
$exCoverageHasData = $exCoverageByCode !== [] || $exCoverageRaw !== [];
echo '<section class="service-panel"><div class="section-head"><h3>PI 覆盖度</h3><span>按程序查看 24 PI 的度量与覆盖状态（covered / gap / manual）</span></div>';
echo '<form method="get" action="' . Cui::url('/rnd/excellence') . '" class="cat-filter">';
echo '<div class="filter-group"><span>覆盖程序</span><select class="input" name="program">';
foreach ($exPrograms as $exCoverageProgramOption) {
    $exCoverageOptionId = (string) ($exCoverageProgramOption['id'] ?? '');
    echo '<option value="' . CuiHtml::e($exCoverageOptionId) . '"' . ($exCoverageProgramId === $exCoverageOptionId ? ' selected' : '') . '>'
        . CuiHtml::e($exProgramLabel($exCoverageOptionId)) . '</option>';
}
echo '</select></div>';
echo '<div class="filter-actions">' . CuiButton::render(['label' => '查看覆盖', 'type' => 'submit']) . '</div>';
echo '</form>';
if ($exCoverageRestrictedRow !== null) {
    echo '<div class="alert alert-info" role="status">所选程序密级受限（' . CuiHtml::e((string) ($exCoverageRestrictedRow['secrecy_label'] ?? '')) . '），不展示 PI 覆盖详情；可切换其他程序查看。</div>';
} else {
    echo '<div class="stats">';
    echo CuiStat::render((string) $exCoverageCounts['covered'], '已覆盖 Covered');
    echo CuiStat::render((string) $exCoverageCounts['gap'], '缺口 Gap');
    echo CuiStat::render((string) $exCoverageCounts['manual'], '人工 Manual');
    echo CuiStat::render($exCoverageRate . '%', 'PI 覆盖率');
    echo '</div>';
    if (!$exCoverageHasData) {
        echo '<p class="hint">当前程序暂无 PI 覆盖数据（引擎 principleCoverage 契约未落盘或未计算）；已按降级视图展示 24 PI 度量与「未接入」徽标，不影响页面其他区块。</p>';
    } else {
        echo '<p class="hint">覆盖口径：covered=自动/已覆盖，gap=缺口需补齐，manual=需人工确认；数据源为引擎 principleCoverage(程序)。</p>';
    }
}
echo '</section>';

// ---- 24 理念速览（按五透镜分组） ----
echo '<section class="service-panel"><div class="section-head"><h3>24 理念速览</h3><span>' . count($exPrinciples) . ' 条 PI · 按五透镜分组</span></div>';
$exPrinciplesByLens = [];
foreach (array_keys($exLensDefs) as $exLensCode) {
    $exPrinciplesByLens[$exLensCode] = [];
}
$exPrincipleLensOf = static function (array $principle) use ($exLensDefs): string {
    $lens = (string) ($principle['lens'] ?? '');
    if (isset($exLensDefs[$lens])) {
        return $lens;
    }
    $code = (string) ($principle['code'] ?? '');
    foreach ($exLensDefs as $lensCode => $definition) {
        if (in_array($code, (array) ($definition['principles'] ?? []), true)) {
            return $lensCode;
        }
    }
    return 'focus';
};
foreach ($exPrinciples as $exPrinciple) {
    if (!is_array($exPrinciple)) {
        continue;
    }
    $exPrinciplesByLens[$exPrincipleLensOf($exPrinciple)][] = $exPrinciple;
}
foreach ($exLensDefs as $exLensCode => $exLens) {
    $exLensPrinciples = $exPrinciplesByLens[$exLensCode];
    if ($exLensPrinciples === []) {
        continue;
    }
    echo '<div class="section-head"><h3>' . CuiHtml::e((string) $exLens['label']) . '</h3><span>' . count($exLensPrinciples) . ' 条 · ' . CuiHtml::e(implode(' / ', (array) $exLens['principles'])) . '</span></div>';
    foreach ($exLensPrinciples as $exPrinciple) {
        $exCode = (string) ($exPrinciple['code'] ?? '');
        $exTitle = (string) ($exPrinciple['title'] ?? $exPrinciple['name'] ?? '');
        $exDesc = (string) ($exPrinciple['statement'] ?? $exPrinciple['summary'] ?? $exPrinciple['description'] ?? '');
        $exCoverageEntry = $exCoverageByCode[$exCode] ?? [];
        $exMeasure = (string) ($exCoverageEntry['measure'] ?? $exPrinciple['measure'] ?? $exPrinciple['metric'] ?? '');
        $exCoverageStatus = $exCoverageEntry !== [] ? (string) $exCoverageEntry['coverage'] : ($exCoverageHasData ? 'gap' : '');
        echo '<div class="bom-line"><span class="no">' . CuiHtml::e($exCode) . '</span><div class="grow"><b>' . CuiHtml::e($exTitle) . '</b>'
            . ($exDesc !== '' ? '<small>' . CuiHtml::e($exDesc) . '</small>' : '')
            . '<small>度量：' . CuiHtml::e($exMeasure !== '' ? $exMeasure : '待接入（引擎未提供 measure）') . '</small>'
            . (($exCoverageEntry['evidence'] ?? '') !== '' ? '<small>覆盖证据：' . CuiHtml::e((string) ($exCoverageEntry['evidence'] ?? '')) . '</small>' : '')
            . '</div>'
            . CuiBadge::render((string) $exLens['label'], 'blue')
            . CuiBadge::render($exCoverageStatusLabels[$exCoverageStatus] ?? '未接入', $exCoverageStatusKinds[$exCoverageStatus] ?? '')
            . '</div>';
    }
}
if (array_sum(array_map('count', $exPrinciplesByLens)) === 0) {
    echo '<p class="hint">暂无理念数据。</p>';
}
echo '</section>';

// ---- 组合专注 Focus Portfolio ----
$exWipLimit = (int) ($exFocus['wip_limit'] ?? $exFocus['limit'] ?? 3);
$exActiveCount = (int) ($exFocus['wip'] ?? $exFocus['active'] ?? $exFocus['active_programs'] ?? count(array_filter($exPrograms, static fn (array $program): bool => (string) ($program['status'] ?? 'active') === 'active')));
$exOverLimit = array_key_exists('over_limit', $exFocus) ? (bool) $exFocus['over_limit'] : $exActiveCount > $exWipLimit;
$exFocusItems = [];
foreach (['kill', 'defer', 'bet'] as $exFocusKind) {
    $exSource = $exFocus[$exFocusKind . '_items'] ?? $exFocus[$exFocusKind] ?? [];
    if (is_array($exSource)) {
        foreach ($exSource as $exFocusItem) {
            if (is_array($exFocusItem)) {
                $exFocusItems[$exFocusKind][] = $exFocusItem;
            }
        }
    }
}
$exVisionCompleteCount = 0;
foreach ($exScoreRows as $exScoreRow) {
    if ((int) $exScoreRow['vision_percent'] === 100) {
        $exVisionCompleteCount++;
    }
}
$exVisionRate = isset($exFocus['vision_completeness'])
    ? (int) $exFocus['vision_completeness']
    : ($exPrograms !== [] ? (int) round($exVisionCompleteCount / count($exPrograms) * 100) : 0);
echo '<section class="service-panel"><div class="section-head"><h3>组合专注 Focus Portfolio</h3><span>WIP 上限、Kill/Defer 与 Vision Brief 完整率</span></div>';
echo '<div class="stats">';
echo CuiStat::render((string) $exWipLimit, 'WIP 上限');
echo CuiStat::render((string) $exActiveCount, '在研项目');
echo CuiStat::render($exOverLimit ? '超限' : '正常', 'WIP 状态', $exOverLimit ? 'is-breach' : '');
echo CuiStat::render((string) count($exFocusItems['kill'] ?? []), 'Kill 记录');
echo CuiStat::render((string) count($exFocusItems['defer'] ?? []), 'Defer 记录');
echo CuiStat::render($exVisionRate . '%', 'Vision Brief 完整率');
echo '</div>';
if ($exOverLimit) {
    echo '<div class="alert alert-error" role="alert">WIP 超限：在研 ' . $exActiveCount . ' 个 > 上限 ' . $exWipLimit . ' 个，Focus 门禁阻断新项目进入。</div>';
}
$exFocusRows = [];
foreach ($exFocusItems as $exFocusKind => $exFocusList) {
    foreach ($exFocusList as $exFocusItem) {
        $exFocusProgramId = (string) ($exFocusItem['program_id'] ?? '');
        $exFocusRestrictedRow = $exFocusProgramId !== '' ? $exRestrictedRowOf($exFocusProgramId) : null;
        if ($exFocusRestrictedRow !== null) {
            $exFocusRows[] = [
                CuiBadge::render($exFocusKind === 'kill' ? 'KILL' : ($exFocusKind === 'defer' ? 'DEFER' : 'BET'), $exFocusKind === 'kill' ? 'fail' : ($exFocusKind === 'defer' ? 'warn' : 'blue')),
                CuiHtml::e($exProgramLabel($exFocusProgramId)),
                $exRestrictedBadge($exFocusRestrictedRow),
                '—',
                '—',
            ];
            continue;
        }
        $exFocusReason = (string) ($exFocusItem['reason'] ?? $exFocusItem['rationale'] ?? '');
        $exFocusRecommit = (string) ($exFocusItem['recommit_condition'] ?? $exFocusItem['revisit_condition'] ?? '');
        $exFocusOwner = (string) ($exFocusItem['decided_by'] ?? $exFocusItem['owner'] ?? '');
        $exFocusDisplay = (string) ($exFocusItem['display_name'] ?? $exFocusItem['name'] ?? '');
        $exFocusRows[] = [
            CuiBadge::render($exFocusKind === 'kill' ? 'KILL' : ($exFocusKind === 'defer' ? 'DEFER' : 'BET'), $exFocusKind === 'kill' ? 'fail' : ($exFocusKind === 'defer' ? 'warn' : 'blue')),
            CuiHtml::e($exFocusProgramId !== '' ? $exProgramLabel($exFocusProgramId) : ($exFocusDisplay !== '' ? $exFocusDisplay : '—')),
            RichText::html($exFocusReason !== '' ? $exFocusReason : '未记录理由'),
            CuiHtml::e($exFocusRecommit !== '' ? $exFocusRecommit : '—'),
            CuiHtml::e($exFocusOwner !== '' ? $exFocusOwner : '—'),
        ];
    }
}
echo CuiTable::render(['类型', '程序', '理由', '重提/复盘条件', '负责人'], $exFocusRows, ['empty' => '暂无 Kill/Defer/战略下注记录。']) . '</section>';

// ---- 迭代 2：组合专注维护（仅 rnd.manage）----
if ($exCanManage) {
    echo '<section class="service-panel"><div class="section-head"><h3>组合专注维护</h3><span>新增 Kill / Defer 决策 · POST /rnd/excellence/focus</span></div>';
    if (!empty($exLoaded['demo'])) {
        echo '<div class="alert alert-info" role="status">演示模式写保护：当前数据库未配置，提交将被后端拒绝并提示需要数据库。</div>';
    }
    echo '<form method="post" action="' . Cui::url('/rnd/excellence/focus') . '" class="cat-filter">' . Cui::csrfField();
    echo '<input type="hidden" name="return" value="' . CuiHtml::e('/rnd/excellence') . '">';
    echo '<div class="filter-group"><span>关联程序</span><select class="input" name="program_id"><option value="0">不关联程序（组合级）</option>';
    foreach ($exProgramOptions as $exProgramOption) {
        $exOptionId = (string) ($exProgramOption['id'] ?? '');
        echo '<option value="' . CuiHtml::e($exOptionId) . '"' . ($exFormProgramId === $exOptionId ? ' selected' : '') . '>'
            . CuiHtml::e((string) ($exProgramOption['program_no'] ?? $exOptionId) . ' · ' . (string) ($exProgramOption['name'] ?? '')) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-group"><span>动作</span><select class="input" name="action"><option value="defer">DEFER（延后/重提）</option><option value="kill">KILL（止损终止）</option></select></div>';
    echo '<div class="filter-group"><span>标题</span><input class="input" name="title" maxlength="160" required placeholder="如：平台认证窗口未确认，延后量产"></div>';
    echo '<div class="filter-group"><span>理由（必填）</span>';
$richName='reason'; $richValue=''; $richPlaceholder='为什么做这个决定'; $richRows=2; $richIssueId=0; $richFieldKey=''; $richDisabled=false; $richNoUpload=true; require PLATFORM_PATH . '/views/components/rich-editor.php';
echo '</div>';
    echo '<div class="filter-group"><span>重提条件</span><input class="input" name="revisit_condition" maxlength="300" placeholder="满足什么条件可以重提/复盘"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '记录 Kill/Defer', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
    echo '</form></section>';
}

// ---- DRI 矩阵 ----
$exDriRaw = (array) $exCall(static fn (): array => $exEngine->driMatrix(), []);
$exDriRows = [];
$exDriSource = $exDriRaw;
if ($exDriSource !== [] && array_is_list($exDriSource) === false) {
    $exDriSource = [];
    foreach ($exDriRaw as $exDriKey => $exDriValue) {
        if (is_array($exDriValue)) {
            $exDriSource[] = $exDriValue + ['program_id' => (string) $exDriKey];
        }
    }
}
foreach ($exDriSource as $exDriRow) {
    if (!is_array($exDriRow)) {
        continue;
    }
    $exDriProgramId = (string) ($exDriRow['program_id'] ?? '');
    $exDriRestrictedRow = $exDriProgramId !== '' ? $exRestrictedRowOf($exDriProgramId) : null;
    if ($exDriRestrictedRow !== null) {
        $exDriRows[] = [
            CuiHtml::e($exDriProgramId !== '' ? $exProgramLabel($exDriProgramId) : '—'),
            $exRestrictedBadge($exDriRestrictedRow),
            '—', '—', '—', '—', '—', '—',
        ];
        continue;
    }
    $exTeam = is_array($exAssessmentMap[$exDriProgramId]['team'] ?? null) ? $exAssessmentMap[$exDriProgramId]['team'] : [];
    $exDriValue = (string) ($exDriRow['dri'] ?? ($exAssessmentMap[$exDriProgramId]['vision']['dri'] ?? ''));
    $exCommitteeRisk = !empty($exDriRow['committee_risk']) || !empty($exTeam['committee_risk']);
    $exMissing = $exList($exDriRow['gaps'] ?? $exDriRow['missing'] ?? []);
    if ($exDriValue === '') {
        $exMissing[] = '未指派 DRI';
    }
    $exDriAssessment = is_array($exAssessmentMap[$exDriProgramId] ?? null) ? $exAssessmentMap[$exDriProgramId] : [];
    $exDriScopeData = $exDriCoverage($exDriAssessment);
    $exDriScopeCell = $exDriAssessment === []
        ? CuiBadge::render('未评估', 'warn')
        : ($exDriScopeData['covered'] === $exDriScopeData['total']
            ? CuiBadge::render($exDriScopeData['covered'] . '/' . $exDriScopeData['total'], 'ok')
            : CuiBadge::render($exDriScopeData['covered'] . '/' . $exDriScopeData['total'] . ' 缺失', 'warn'));
    $exDriRows[] = [
        CuiHtml::e($exDriProgramId !== '' ? $exProgramLabel($exDriProgramId) : '—'),
        CuiHtml::e($exDriValue !== '' ? $exDriValue : '未指派'),
        CuiHtml::e((string) (int) ($exDriRow['team_size'] ?? $exDriRow['size'] ?? ($exTeam['size'] ?? 0))),
        !empty($exDriRow['a_players']) || !empty($exTeam['a_players']) ? CuiBadge::render('A 级覆盖', 'ok') : CuiBadge::render('待补', 'warn'),
        CuiHtml::e(implode(' / ', $exList($exDriRow['key_roles'] ?? ($exTeam['key_roles'] ?? []))) ?: '—'),
        $exCommitteeRisk ? CuiBadge::render('委员会风险', 'warn') : CuiBadge::render('DRI 负责', 'ok'),
        $exDriScopeCell,
        $exMissing === [] ? '—' : CuiHtml::e(implode('；', $exMissing)),
    ];
}
if ($exDriRows === []) {
    foreach ($exScoreRows as $exScoreRow) {
        if (!empty($exScoreRow['restricted'])) {
            $exDriRows[] = [
                CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])),
                $exRestrictedBadge($exScoreRow),
                '—', '—', '—', '—', '—', '—',
            ];
            continue;
        }
        $exAssessment = $exScoreRow['assessment'];
        $exVision = is_array($exAssessment['vision'] ?? null) ? $exAssessment['vision'] : [];
        $exTeam = is_array($exAssessment['team'] ?? null) ? $exAssessment['team'] : [];
        $exDriValue = (string) ($exVision['dri'] ?? '');
        $exDriScopeData = $exDriCoverage($exAssessment);
        $exDriRows[] = [
            CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])),
            CuiHtml::e($exDriValue !== '' ? $exDriValue : '未指派'),
            CuiHtml::e((string) (int) ($exTeam['size'] ?? 0)),
            !empty($exTeam['a_players']) ? CuiBadge::render('A 级覆盖', 'ok') : CuiBadge::render('待补', 'warn'),
            CuiHtml::e(implode(' / ', $exList($exTeam['key_roles'] ?? [])) ?: '—'),
            !empty($exTeam['committee_risk']) ? CuiBadge::render('委员会风险', 'warn') : CuiBadge::render('DRI 负责', 'ok'),
            $exDriScopeData['covered'] === $exDriScopeData['total']
                ? CuiBadge::render($exDriScopeData['covered'] . '/' . $exDriScopeData['total'], 'ok')
                : CuiBadge::render($exDriScopeData['covered'] . '/' . $exDriScopeData['total'] . ' 缺失', 'warn'),
            $exDriValue === '' ? CuiHtml::e('未指派 DRI') : '—',
        ];
    }
}
echo '<section class="service-panel"><div class="section-head"><h3>DRI 矩阵</h3><span>唯一责任人、团队健康与委员会风险</span></div>';
echo CuiTable::render(['程序', 'DRI', '团队规模', 'A 级选手', '关键角色', '决策方式', 'DRI 深度覆盖', '缺口'], $exDriRows, ['empty' => '暂无 DRI 数据。']) . '</section>';

// ---- 卓越评分卡 ----
$exLensShortLabels = ['focus' => 'Focus', 'craft' => 'Craft', 'ownership' => 'Ownership', 'accountability' => 'Accountability', 'ship' => 'Ship'];
$exScorecardRows = [];
foreach ($exScoreRows as $exScoreRow) {
    if (!empty($exScoreRow['restricted'])) {
        $exScorecardRows[] = [
            '<a href="' . Cui::url('/rnd/programs/' . rawurlencode((string) $exScoreRow['program_id'])) . '"><b>' . CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])) . '</b></a>',
            '—',
            $exRestrictedBadge($exScoreRow),
            '—', '—', '—', '—', '—', '—', '—', '—', '—',
        ];
        continue;
    }
    $exUnassessedRow = !empty($exScoreRow['unassessed']);
    $exLevel = $exUnassessedRow ? 'unassessed' : ($exScoreRow['level'] !== '' ? $exScoreRow['level'] : 'unassessed');
    $exLensCells = [];
    foreach (array_keys($exLensDefs) as $exLensCode) {
        $exLensValue = $exUnassessedRow ? null : ($exScoreRow['lenses'][$exLensCode] ?? null);
        $exLensCells[] = $exLensValue === null ? '—' : $exScore($exLensValue);
    }
    $exScopeCoverage = $exDriCoverage(is_array($exScoreRow['assessment'] ?? null) ? $exScoreRow['assessment'] : []);
    $exScopeCell = $exUnassessedRow
        ? '—'
        : ($exScopeCoverage['covered'] === $exScopeCoverage['total']
            ? CuiBadge::render($exScopeCoverage['covered'] . '/' . $exScopeCoverage['total'], 'ok')
            : CuiBadge::render($exScopeCoverage['covered'] . '/' . $exScopeCoverage['total'] . ' 缺失', 'warn'));
    $exScorecardRows[] = [
        '<a href="' . Cui::url('/rnd/programs/' . rawurlencode((string) $exScoreRow['program_id'])) . '"><b>' . CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])) . '</b></a>'
            . ($exUnassessedRow ? '<br><small class="hint">未提交评估 · 可在下方「评估维护」提交</small>' : ''),
        $exUnassessedRow ? '—' : CuiHtml::e((string) $exScoreRow['score']),
        CuiBadge::render($exUnassessedRow ? '未评估' : ($exLevelLabels[$exLevel] ?? $exLevel), $exUnassessedRow ? 'warn' : ($exLevelKinds[$exLevel] ?? '')),
        $exScopeCell,
        ...$exLensCells,
        CuiHtml::e($exUnassessedRow ? '—' : (string) count($exScoreRow['redlines'])),
        CuiHtml::e($exUnassessedRow ? '—' : (string) count($exScoreRow['blockers'])),
        CuiHtml::e($exUnassessedRow ? '—' : (string) count($exScoreRow['warnings'])),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>卓越评分卡</h3><span>' . count($exScorecardRows) . ' 个程序 · 五透镜 / 红线 / 总分 / 等级 / DRI 深度</span></div>';
echo CuiTable::render(['程序', '总分', '等级', 'DRI 深度', 'Focus', 'Craft', 'Ownership', 'Accountability', 'Ship', '红线', '阻断', '警告'], $exScorecardRows, ['empty' => '暂无评估数据。']);

// 迭代 4：未评估程序卡片（DB 模式只合并持久化评估后，未评估不再显示默认占位分数）
$exUnassessedPrograms = array_values(array_filter($exScoreRows, static fn (array $row): bool => !empty($row['unassessed'])));
if ($exUnassessedPrograms !== []) {
    echo '<div class="section-head"><h3>未评估程序</h3><span>' . count($exUnassessedPrograms) . ' 个程序尚未提交产品卓越评估</span></div>';
    echo '<div class="account-grid">';
    foreach ($exUnassessedPrograms as $exUnassessedProgram) {
        $exUnassessedId = (string) $exUnassessedProgram['program_id'];
        $exAssessHref = $exCanManage
            ? '/rnd/excellence?program_id=' . rawurlencode($exUnassessedId) . '#assessment-maintenance'
            : '/rnd/excellence';
        echo '<div class="account-card"><div class="grow"><b>' . CuiHtml::e($exProgramLabel($exUnassessedId)) . '</b><small>未评估 · 缺少 Vision/DRI/Craft/Demo/Claim 评估</small></div>'
            . CuiBadge::render('未评估', 'warn')
            . CuiButton::render(['label' => '去维护', 'href' => $exAssessHref, 'size' => 'sm'])
            . '</div>';
    }
    echo '</div>';
}
echo '</section>';

// ---- 迭代 2：评估维护（仅 rnd.manage）----
if ($exCanManage) {
    echo '<section class="service-panel" id="assessment-maintenance"><div class="section-head"><h3>评估维护</h3><span>POST /rnd/excellence/assessment · 选择程序后载入评估，保存即持久化（迁移 131）</span></div>';
    if (!empty($exLoaded['demo'])) {
        echo '<div class="alert alert-info" role="status">演示模式写保护：当前数据库未配置，保存将被后端拒绝并提示需要数据库。</div>';
    } elseif (empty($exLoaded['persisted'])) {
        echo '<div class="alert alert-info" role="status">评估持久化表暂不可用（缺表/仓储异常），当前显示默认评估；恢复后保存将写入数据库。</div>';
    }
    if ($exFormRestricted) {
        echo '<div class="alert alert-info" role="status">当前载入程序密级受限（' . CuiHtml::e(RndExcellencePageData::secrecyLabel($exFormSecrecy)) . '），不回填评估详情（页面级密级控制）；如需维护请使用具备相应密级的账号。</div>';
    }
    // 载入评估（GET，按 program_id 回填表单）
    echo '<form method="get" action="' . Cui::url('/rnd/excellence') . '" class="cat-filter">';
    echo '<div class="filter-group"><span>载入评估程序</span><select class="input" name="program_id">';
    foreach ($exProgramOptions as $exProgramOption) {
        $exOptionId = (string) ($exProgramOption['id'] ?? '');
        echo '<option value="' . CuiHtml::e($exOptionId) . '"' . ($exFormProgramId === $exOptionId ? ' selected' : '') . '>'
            . CuiHtml::e((string) ($exProgramOption['program_no'] ?? $exOptionId) . ' · ' . (string) ($exProgramOption['name'] ?? '')) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '载入评估', 'type' => 'submit']) . '</div>';
    echo '</form>';
    echo '<p class="hint">当前载入：' . CuiHtml::e($exFormProgramId !== '' ? $exProgramLabel($exFormProgramId) : '暂无程序') . '（切换程序后请先「载入评估」再编辑；保存以本表单程序为准）。</p>';

    echo '<form method="post" action="' . Cui::url('/rnd/excellence/assessment') . '" class="cat-filter">' . Cui::csrfField();
    echo '<input type="hidden" name="return" value="' . CuiHtml::e('/rnd/excellence') . '">';
    if ($exFormProgramId !== '') {
        $_SESSION['rnd_excellence_loaded_program'] = $exFormProgramId;
        echo '<input type="hidden" name="loaded_program_id" value="' . CuiHtml::e($exFormProgramId) . '">';
        echo '<input type="hidden" name="loaded_version" value="' . CuiHtml::e(RndExcellencePageData::assessmentVersion($exFormProgramId)) . '">';
        echo '<input type="hidden" name="program_id" value="' . CuiHtml::e($exFormProgramId) . '">';
        echo '<p class="hint">已载入程序：' . CuiHtml::e($exProgramLabel($exFormProgramId)) . '（已锁定；切换请先重新载入）</p>';
    } else {
        unset($_SESSION['rnd_excellence_loaded_program']);
        echo '<div class="filter-group"><span>评估程序</span><select class="input" name="program_id" required>';
        foreach ($exProgramOptions as $exProgramOption) {
            $exOptionId = (string) ($exProgramOption['id'] ?? '');
            echo '<option value="' . CuiHtml::e($exOptionId) . '">'
                . CuiHtml::e((string) ($exProgramOption['program_no'] ?? $exOptionId) . ' · ' . (string) ($exProgramOption['name'] ?? '')) . '</option>';
        }
        echo '</select></div>';
    }

    echo '<div class="section-head"><h3>Vision Brief（维护）</h3><span>7 字段 · 必填缺失将阻断门禁</span></div>';
    $exVisionFields = [
        'user' => '目标用户 user', 'pain' => '核心痛点 pain', 'north_star' => '北极星体验 north_star',
        'not_doing' => '不做什么 not_doing', 'mission' => '使命 mission',
        'success_metric' => '成功度量 success_metric', 'dri' => 'DRI（唯一责任人）',
    ];
    foreach ($exVisionFields as $exField => $exFieldLabel) {
        echo '<div class="filter-group"><span>' . CuiHtml::e($exFieldLabel) . '</span><input class="input" name="vision_' . CuiHtml::e($exField) . '" maxlength="300" value="' . CuiHtml::e((string) ($exFormVision[$exField] ?? '')) . '"></div>';
    }

    echo '<div class="section-head"><h3>Team（维护）</h3><span>团队规模 / A 级选手 / 关键角色 / 委员会风险</span></div>';
    echo '<div class="filter-group"><span>团队规模</span><input class="input" name="team_size" type="number" min="0" step="1" value="' . CuiHtml::e((string) (int) ($exFormTeam['size'] ?? 0)) . '"></div>';
    echo '<div class="filter-group"><span>A 级选手数</span><input class="input" name="team_a_players" type="number" min="0" step="1" value="' . CuiHtml::e((string) (int) ($exFormTeam['a_players'] ?? 0)) . '"></div>';
    echo '<div class="filter-group"><span>关键角色（逗号分隔）</span><input class="input" name="team_key_roles" maxlength="300" value="' . CuiHtml::e($exFormTeamRolesText) . '" placeholder="PM, EE, ME, QA, CA"></div>';
    echo '<label class="check-line"><input type="checkbox" name="team_committee_risk" value="1"' . (!empty($exFormTeam['committee_risk']) ? ' checked' : '') . '> 决策存在委员会风险</label>';

    echo '<div class="section-head"><h3>DRI 深度（维护）</h3><span>阶段门/检查项/任务/风险/决策各指定唯一 DRI（未指派阻断）</span></div>';
    foreach ($exDriScopeDefs as $exScopeKey => $exScopeLabel) {
        echo '<div class="filter-group"><span>' . CuiHtml::e($exScopeLabel) . ' DRI</span><input class="input" name="dri_' . CuiHtml::e($exScopeKey) . '" maxlength="80" value="' . CuiHtml::e((string) ($exFormDriScopes[$exScopeKey] ?? '')) . '" placeholder="唯一责任人"></div>';
    }

    echo '<div class="section-head"><h3>Craft 匠心（维护）</h3><span>5 维各 0-5 分（总分 &lt;80 或任一维 &lt;3 阻断）</span></div>';
    foreach ($exFormCraftLabels as $exCraftKey => $exCraftLabel) {
        $exCraftValue = (int) ($exFormCraft[$exCraftKey] ?? 0);
        echo '<div class="filter-group"><span>' . CuiHtml::e($exCraftLabel) . '</span><select class="input" name="craft_' . CuiHtml::e($exCraftKey) . '">';
        for ($exCraftOption = 0; $exCraftOption <= 5; $exCraftOption++) {
            echo '<option value="' . $exCraftOption . '"' . ($exCraftValue === $exCraftOption ? ' selected' : '') . '>' . $exCraftOption . '</option>';
        }
        echo '</select></div>';
    }

    echo '<div class="section-head"><h3>Demo 证据（维护）</h3><span>可体验证据必填（文档不算 demo）</span></div>';
    echo '<div class="filter-group"><span>证据类型</span><select class="input" name="demo_evidence_type"><option value="">（无）</option>';
    $exCurrentDemoType = (string) ($exFormDemo['evidence_type'] ?? '');
    if ($exCurrentDemoType !== '' && !isset($exEvidenceTypeOptions[$exCurrentDemoType])) {
        $exEvidenceTypeOptions[$exCurrentDemoType] = $exCurrentDemoType;
    }
    foreach ($exEvidenceTypeOptions as $exEvidenceTypeValue => $exEvidenceTypeLabel) {
        echo '<option value="' . CuiHtml::e((string) $exEvidenceTypeValue) . '"' . ($exCurrentDemoType === (string) $exEvidenceTypeValue ? ' selected' : '') . '>' . CuiHtml::e((string) $exEvidenceTypeLabel) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-group"><span>证据引用</span><input class="input" name="demo_evidence_ref" maxlength="300" value="' . CuiHtml::e((string) ($exFormDemo['evidence_ref'] ?? '')) . '" placeholder="原型/样机/视频/数据引用"></div>';

    echo '<div class="section-head"><h3>Ship 交付（维护）</h3><span>里程碑承诺/实际、延期理由与取舍</span></div>';
    echo '<div class="filter-group"><span>承诺里程碑</span><input class="input" name="ship_committed" type="date" value="' . CuiHtml::e((string) ($exFormShip['milestone_committed'] ?? '')) . '"></div>';
    echo '<div class="filter-group"><span>实际交付</span><input class="input" name="ship_actual" type="date" value="' . CuiHtml::e((string) ($exFormShip['milestone_actual'] ?? '')) . '"></div>';
    echo '<div class="filter-group"><span>延期理由</span><input class="input" name="ship_delay_reason" maxlength="300" value="' . CuiHtml::e((string) ($exFormShip['delay_reason'] ?? '')) . '"></div>';
    echo '<div class="filter-group"><span>取舍清单（逗号分隔）</span><input class="input" name="ship_tradeoffs" maxlength="500" value="' . CuiHtml::e($exFormTradeoffsText) . '"></div>';

    echo '<div class="section-head"><h3>评审节奏与保密（维护）</h3><span>Review cadence / 项目密级 / 质量红线</span></div>';
    echo '<div class="filter-group"><span>评审节奏</span><select class="input" name="review_cadence"><option value="">（未设置）</option>';
    $exCurrentCadence = (string) ($exFormReview['cadence'] ?? '');
    if ($exCurrentCadence !== '' && !isset($exCadenceOptions[$exCurrentCadence])) {
        $exCadenceOptions[$exCurrentCadence] = $exCurrentCadence;
    }
    foreach ($exCadenceOptions as $exCadenceValue => $exCadenceLabel) {
        echo '<option value="' . CuiHtml::e((string) $exCadenceValue) . '"' . ($exCurrentCadence === (string) $exCadenceValue ? ' selected' : '') . '>' . CuiHtml::e((string) $exCadenceLabel) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-group"><span>最近评审</span><input class="input" name="review_last" type="date" value="' . CuiHtml::e((string) ($exFormReview['last_review'] ?? '')) . '"></div>';
    echo '<div class="filter-group"><span>下次评审</span><input class="input" name="review_next" type="date" value="' . CuiHtml::e((string) ($exFormReview['next_review'] ?? '')) . '"></div>';
    echo '<div class="filter-group"><span>保密等级</span><select class="input" name="secrecy">';
    $exCurrentSecrecy = (string) ($exFormAssessment['secrecy'] ?? 'internal');
    foreach ($exSecrecyLabels as $exSecrecyValue => $exSecrecyLabel) {
        echo '<option value="' . CuiHtml::e($exSecrecyValue) . '"' . ($exCurrentSecrecy === $exSecrecyValue ? ' selected' : '') . '>' . CuiHtml::e($exSecrecyLabel) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-group"><span>质量红线（逗号分隔）</span><input class="input" name="redlines" maxlength="500" value="' . CuiHtml::e($exFormRedlinesText) . '" placeholder="如：包装缝隙超标, 能效缺失"></div>';

    echo '<div class="section-head"><h3>Claim-Evidence（维护）</h3><span>每行一条：claim|evidence|1（1=已验证）</span></div>';
    echo '<div class="filter-group"><span>上市声明</span><textarea class="input textarea" name="claims" rows="4" placeholder="整机续航 18 小时|BATT-18H 实测报告|1">' . CuiHtml::e($exFormClaimsText) . '</textarea></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '保存评估（持久化）', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
    echo '</form>';
    echo '<p class="hint">字段与后端契约对齐：Vision 7 字段、Team、Craft 5 维（0-5）、Demo、Ship、Review、secrecy、redlines、claims；保存成功后显示 flash 提示，失败原因由后端返回。</p>';
    echo '</section>';
}

// ---- Demo 与评审日历 ----
$exReviewRaw = (array) $exCall(static fn (): array => $exEngine->reviewCalendar(), []);
$exReviewRows = [];
foreach ($exReviewRaw as $exReviewRow) {
    if (!is_array($exReviewRow)) {
        continue;
    }
    $exReviewProgramId = (string) ($exReviewRow['program_id'] ?? '');
    $exReviewRestrictedRow = $exReviewProgramId !== '' ? $exRestrictedRowOf($exReviewProgramId) : null;
    if ($exReviewRestrictedRow !== null) {
        $exReviewRows[] = [
            CuiHtml::e($exReviewProgramId !== '' ? $exProgramLabel($exReviewProgramId) : '—'),
            $exRestrictedBadge($exReviewRestrictedRow),
            '—', '—', '—', '—', '—', '—', '—',
        ];
        continue;
    }
    $exReviewStatus = (string) ($exReviewRow['status'] ?? 'scheduled');
    $exReviewCadence = (string) ($exReviewRow['cadence'] ?? '');
    $exReviewAttendees = $exList($exReviewRow['attendees'] ?? []);
    $exReviewExecutives = $exList($exReviewRow['executives'] ?? []);
    $exReviewType = (string) ($exReviewRow['type'] ?? '');
    $exReviewTitle = (string) ($exReviewRow['title'] ?? ($exReviewTypeLabels[$exReviewType] ?? ($exReviewType !== '' ? $exReviewType : '产品评审')));
    $exReviewSource = (string) ($exReviewRow['source'] ?? '');
    $exReviewRowId = (string) ($exReviewRow['id'] ?? '');
    $exReviewEditable = $exCanManage && $exReviewSource === 'review' && $exReviewRowId !== '' && ctype_digit($exReviewRowId);
    $exReviewStatusForm = '<span class="hint">—</span>';
    if ($exReviewEditable) {
        $exReviewStatusForm = '<form method="post" action="' . Cui::url('/rnd/excellence/review-status') . '" class="review-status-form" aria-label="更新评审状态">'
            . Cui::csrfField()
            . '<input type="hidden" name="review_id" value="' . CuiHtml::e($exReviewRowId) . '">'
            . '<input type="hidden" name="return" value="' . CuiHtml::e('/rnd/excellence') . '">'
            . '<select class="input" name="status" aria-label="评审状态">';
        foreach ($exReviewStatusOptions as $exStatusValue => $exStatusLabel) {
            $exReviewStatusForm .= '<option value="' . CuiHtml::e($exStatusValue) . '"' . ($exReviewStatus === $exStatusValue ? ' selected' : '') . '>' . CuiHtml::e($exStatusLabel) . '</option>';
        }
        $exReviewStatusForm .= '</select> ' . CuiButton::render(['label' => '更新', 'type' => 'submit', 'size' => 'sm']) . '</form>';
    }
    $exReviewRows[] = [
        CuiHtml::e($exReviewProgramId !== '' ? $exProgramLabel($exReviewProgramId) : '—'),
        CuiHtml::e($exReviewTitle . ($exReviewCadence !== '' ? ' · ' . ($exCadenceLabels[$exReviewCadence] ?? $exReviewCadence) : '')),
        CuiBadge::render($exCadenceLabels[$exReviewCadence] ?? ($exReviewCadence !== '' ? $exReviewCadence : '历史'), 'blue'),
        CuiHtml::e((string) ($exReviewRow['scheduled_at'] ?? $exReviewRow['date'] ?? $exReviewRow['next_review'] ?? '—')),
        CuiBadge::render($exReviewStatusLabels[$exReviewStatus] ?? $exReviewStatus, $exReviewStatusKinds[$exReviewStatus] ?? ''),
        CuiHtml::e(count($exReviewAttendees) . ' 人' . ($exReviewExecutives !== [] ? ' · 高管 ' . count($exReviewExecutives) : ' · 无高管')),
        CuiBadge::render($exReviewSource === 'review' ? '持久化评审' : '计划评审', $exReviewSource === 'review' ? 'ok' : 'blue'),
        CuiHtml::e((string) ($exReviewRow['notes'] ?? $exReviewRow['topic'] ?? '—')),
        $exReviewStatusForm,
    ];
}
if ($exReviewRows === []) {
    foreach ($exScoreRows as $exScoreRow) {
        if (!empty($exScoreRow['restricted'])) {
            $exReviewRows[] = [
                CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])),
                $exRestrictedBadge($exScoreRow),
                '—', '—', '—', '—', '—', '—', '—',
            ];
            continue;
        }
        $exReview = is_array($exScoreRow['assessment']['review'] ?? null) ? $exScoreRow['assessment']['review'] : [];
        $exCadence = (string) ($exReview['cadence'] ?? '');
        $exNextReview = (string) ($exReview['next_review'] ?? '');
        $exLastReview = (string) ($exReview['last_review'] ?? '');
        in_array($exCadence, ['weekly', 'biweekly', 'monthly'], true) ?: $exCadence = '';
        if ($exCadence === '' && $exNextReview === '' && $exLastReview === '') {
            continue;
        }
        $exReviewDate = $exNextReview !== '' ? $exNextReview : $exLastReview;
        $exReviewStatus = $exLastReview === '' && $exNextReview !== '' && $exNextReview < RndExcellencePageData::DEMO_DATE ? 'overdue' : 'scheduled';
        $exReviewRows[] = [
            CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])),
            CuiHtml::e(($exCadenceLabels[$exCadence] ?? '周期') . ' 产品评审'),
            CuiBadge::render($exCadenceLabels[$exCadence] ?? '—', 'blue'),
            CuiHtml::e($exReviewDate !== '' ? $exReviewDate : '—'),
            CuiBadge::render($exReviewStatusLabels[$exReviewStatus] ?? $exReviewStatus, $exReviewStatusKinds[$exReviewStatus] ?? ''),
            CuiHtml::e(count($exList($exReview['attendees'] ?? [])) . ' 人 · 来自评估'),
            CuiBadge::render('计划评审', 'blue'),
            '—',
            '<span class="hint">—</span>',
        ];
    }
}
echo '<section class="service-panel"><div class="section-head"><h3>Demo 与评审日历</h3><span>每周/双周产品评审 · 高管参与 · 可体验证据</span></div>';
echo '<div class="section-head"><h3>评审日历</h3><span>' . count($exReviewRows) . ' 场</span></div>';
echo CuiTable::render(['程序', '评审', '节奏', '时间', '状态', '参与', '来源', '议题', '状态维护'], $exReviewRows, ['empty' => '暂无评审排期。']);
$exDemoRows = [];
foreach ($exScoreRows as $exScoreRow) {
    if (!empty($exScoreRow['restricted'])) {
        $exDemoRows[] = [
            CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])),
            $exRestrictedBadge($exScoreRow),
            '—', '—', '—',
        ];
        continue;
    }
    $exDemo = is_array($exScoreRow['assessment']['demo'] ?? null) ? $exScoreRow['assessment']['demo'] : [];
    $exDemoType = (string) ($exDemo['evidence_type'] ?? '');
    $exDemoRows[] = [
        CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])),
        $exDemoType !== '' ? CuiBadge::render('Demo 已就绪', 'ok') . ' ' . CuiHtml::e($exDemoTypeLabels[$exDemoType] ?? $exDemoType) : CuiBadge::render('缺 Demo 证据', 'fail'),
        CuiHtml::e((string) (($exDemo['evidence_ref'] ?? '') !== '' ? $exDemo['evidence_ref'] : '—')),
        CuiHtml::e((string) (($exDemo['reviewed_at'] ?? '') !== '' ? $exDemo['reviewed_at'] : '—')),
        CuiHtml::e(implode(' / ', $exList($exDemo['executives'] ?? [])) ?: '—'),
    ];
}
echo '<div class="section-head"><h3>Demo 证据</h3><span>文档不算 demo；无证据视为门禁阻断</span></div>';
echo CuiTable::render(['程序', '证据类型', '证据引用', '评审时间', '高管参与'], $exDemoRows, ['empty' => '暂无 Demo 证据数据。']) . '</section>';

// ---- 迭代 3：评审日历维护（仅 rnd.manage）----
if ($exCanManage) {
    $exReviewFormPrograms = RndExcellencePageData::reviewFormPrograms();
    $exReviewFormProgramId = $exFormProgramId;
    $exReviewStageOptions = [];
    foreach (RndIndustryTemplates::PHASES as $exStageCode) {
        $exReviewStageOptions[$exStageCode] = RndIndustryTemplates::phaseLabel($exStageCode);
    }
    // 表单展示 design/demo/gate/exec 语义；option value 使用仓储合法枚举（design→product_review、
    // demo/exec→deep_dive、gate→gate_review），Router 透传后可由仓储接受（Lead 已确认不映射）。
    $exReviewTypeOptions = [
        ['value' => 'product_review', 'kind' => 'design', 'label' => '设计评审（design）'],
        ['value' => 'deep_dive', 'kind' => 'demo', 'label' => 'Demo 深潜评审（demo）'],
        ['value' => 'gate_review', 'kind' => 'gate', 'label' => '门禁评审（gate）'],
        ['value' => 'deep_dive', 'kind' => 'exec', 'label' => '高管评审（exec）'],
    ];
    echo '<section class="service-panel"><div class="section-head"><h3>评审日历维护</h3><span>新增产品评审 · POST /rnd/excellence/review</span></div>';
    if (!empty($exLoaded['demo'])) {
        echo '<div class="alert alert-info" role="status">演示模式写保护：当前数据库未配置，提交评审日程将被后端拒绝并提示需要数据库。</div>';
    } elseif (empty($exLoaded['persisted'])) {
        echo '<div class="alert alert-info" role="status">卓越评审持久化表暂不可用（缺表/仓储异常）；恢复后可保存评审日程。</div>';
    }
    echo '<form method="post" action="' . Cui::url('/rnd/excellence/review') . '" class="cat-filter">' . Cui::csrfField();
    echo '<input type="hidden" name="return" value="' . CuiHtml::e('/rnd/excellence') . '">';
    echo '<div class="filter-group"><span>评审程序</span><select class="input" name="program_id" required>';
    foreach ($exReviewFormPrograms as $exReviewProgram) {
        $exReviewProgramId = (string) ($exReviewProgram['id'] ?? '');
        $exReviewProgramLabel = (string) ($exReviewProgram['program_no'] ?? $exReviewProgramId) . ' · ' . (string) ($exReviewProgram['name'] ?? '');
        echo '<option value="' . CuiHtml::e($exReviewProgramId) . '"' . ($exReviewFormProgramId === $exReviewProgramId ? ' selected' : '') . '>' . CuiHtml::e($exReviewProgramLabel) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-group"><span>阶段</span><select class="input" name="stage_code"><option value="">（不限阶段）</option>';
    foreach ($exReviewStageOptions as $exStageCode => $exStageLabel) {
        echo '<option value="' . CuiHtml::e((string) $exStageCode) . '">' . CuiHtml::e((string) $exStageLabel) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-group"><span>评审类型</span><select class="input" name="review_type">';
    foreach ($exReviewTypeOptions as $exReviewTypeOption) {
        echo '<option value="' . CuiHtml::e((string) $exReviewTypeOption['value']) . '" data-review-kind="' . CuiHtml::e((string) $exReviewTypeOption['kind']) . '">' . CuiHtml::e((string) $exReviewTypeOption['label']) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-group"><span>计划时间</span><input class="input" name="scheduled_at" type="datetime-local" required></div>';
    echo '<div class="filter-group"><span>参与人（逗号分隔）</span><input class="input" name="attendees" maxlength="500" placeholder="CTO, PM, QA"></div>';
    echo '<div class="filter-group"><span>备注</span><input class="input" name="note" maxlength="500" placeholder="评审议题/深潜主题"></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '创建评审日程', 'variant' => 'primary', 'type' => 'submit']) . '</div>';
    echo '</form>';
    echo '<p class="hint">review_type 显示 design/demo/gate/exec 语义，提交值按仓储枚举映射（product_review / deep_dive / gate_review）；计划评审同时展示于上方评审日历（来源=计划评审/持久化评审）。</p>';
    echo '</section>';
}

// ---- Ship 与 Claim-Evidence ----
$exShipRaw = (array) $exCall(static fn (): array => $exEngine->shipReadiness(), []);
$exShipRows = [];
$exShipSource = $exShipRaw;
if ($exShipSource !== [] && array_is_list($exShipSource) === false) {
    $exShipSource = [];
    foreach ($exShipRaw as $exShipKey => $exShipValue) {
        if (is_array($exShipValue)) {
            $exShipSource[] = $exShipValue + ['program_id' => (string) $exShipKey];
        }
    }
}
foreach ($exShipSource as $exShipRow) {
    if (!is_array($exShipRow)) {
        continue;
    }
    $exShipProgramId = (string) ($exShipRow['program_id'] ?? '');
    $exShipRestrictedRow = $exShipProgramId !== '' ? $exRestrictedRowOf($exShipProgramId) : null;
    if ($exShipRestrictedRow !== null) {
        $exShipRows[] = [
            CuiHtml::e($exShipProgramId !== '' ? $exProgramLabel($exShipProgramId) : '—'),
            $exRestrictedBadge($exShipRestrictedRow),
            '—', '—', '—', '—',
        ];
        continue;
    }
    $exShip = is_array($exAssessmentMap[$exShipProgramId]['ship'] ?? null) ? $exAssessmentMap[$exShipProgramId]['ship'] : [];
    $exCommitted = (string) ($exShipRow['milestone_committed'] ?? $exShip['milestone_committed'] ?? '');
    $exActual = (string) ($exShipRow['milestone_actual'] ?? $exShip['milestone_actual'] ?? '');
    $exDelayReason = (string) ($exShipRow['delay_reason'] ?? $exShip['delay_reason'] ?? '');
    $exDelayed = $exActual !== '' && $exCommitted !== '' && strtotime($exActual) > strtotime($exCommitted);
    $exShipRows[] = [
        CuiHtml::e($exShipProgramId !== '' ? $exProgramLabel($exShipProgramId) : '—'),
        CuiHtml::e($exCommitted !== '' ? $exCommitted : '—'),
        CuiHtml::e($exActual !== '' ? $exActual : '—'),
        $exDelayed ? CuiBadge::render('延期', 'fail') : CuiBadge::render('按承诺', 'ok'),
        CuiHtml::e($exDelayReason !== '' ? $exDelayReason : '—'),
        CuiHtml::e(implode('；', $exList($exShipRow['tradeoffs'] ?? $exShip['tradeoffs'] ?? [])) ?: '—'),
    ];
}
if ($exShipRows === []) {
    foreach ($exScoreRows as $exScoreRow) {
        if (!empty($exScoreRow['restricted'])) {
            $exShipRows[] = [
                CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])),
                $exRestrictedBadge($exScoreRow),
                '—', '—', '—', '—',
            ];
            continue;
        }
        $exShip = is_array($exScoreRow['assessment']['ship'] ?? null) ? $exScoreRow['assessment']['ship'] : [];
        $exCommitted = (string) ($exShip['milestone_committed'] ?? '');
        $exActual = (string) ($exShip['milestone_actual'] ?? '');
        $exDelayReason = (string) ($exShip['delay_reason'] ?? '');
        if ($exCommitted === '' && $exActual === '') {
            continue;
        }
        $exDelayed = $exActual !== '' && $exCommitted !== '' && strtotime($exActual) > strtotime($exCommitted);
        $exShipRows[] = [
            CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])),
            CuiHtml::e($exCommitted !== '' ? $exCommitted : '—'),
            CuiHtml::e($exActual !== '' ? $exActual : '—'),
            $exDelayed ? CuiBadge::render('延期', 'fail') : CuiBadge::render('按承诺', 'ok'),
            CuiHtml::e($exDelayReason !== '' ? $exDelayReason : '—'),
            CuiHtml::e(implode('；', $exList($exShip['tradeoffs'] ?? [])) ?: '—'),
        ];
    }
}
echo '<section class="service-panel"><div class="section-head"><h3>Ship 交付纪律</h3><span>承诺里程碑 / 实际交付 / 延期取舍</span></div>';
echo CuiTable::render(['程序', '承诺里程碑', '实际交付', '达成', '延期理由', '取舍'], $exShipRows, ['empty' => '暂无 Ship 数据。']) . '</section>';
$exClaimsRaw = (array) $exCall(static fn (): array => $exEngine->claims(), []);
$exClaimSource = $exClaimsRaw;
if ($exClaimSource !== [] && array_is_list($exClaimSource) === false) {
    $exClaimSource = [];
    foreach ($exClaimsRaw as $exClaimKey => $exClaimValue) {
        if (is_array($exClaimValue)) {
            $exClaimSource[] = $exClaimValue + ['program_id' => (string) $exClaimKey];
        }
    }
}
$exClaimRows = [];
foreach ($exClaimSource as $exClaimRow) {
    if (!is_array($exClaimRow)) {
        continue;
    }
    $exClaimProgramId = (string) ($exClaimRow['program_id'] ?? '');
    $exClaimRestrictedRow = $exClaimProgramId !== '' ? $exRestrictedRowOf($exClaimProgramId) : null;
    if ($exClaimRestrictedRow !== null) {
        $exClaimRows[] = [
            CuiHtml::e($exClaimProgramId !== '' ? $exProgramLabel($exClaimProgramId) : '—'),
            $exRestrictedBadge($exClaimRestrictedRow),
            '—', '—',
        ];
        continue;
    }
    $exClaimVerified = !empty($exClaimRow['verified']);
    $exClaimEvidence = (string) ($exClaimRow['evidence'] ?? '');
    $exClaimRows[] = [
        CuiHtml::e($exClaimProgramId !== '' ? $exProgramLabel($exClaimProgramId) : '—'),
        CuiHtml::e((string) ($exClaimRow['claim'] ?? '')),
        CuiHtml::e($exClaimEvidence !== '' ? $exClaimEvidence : '缺证据'),
        $exClaimVerified && $exClaimEvidence !== '' ? CuiBadge::render('证据一致', 'ok') : CuiBadge::render('阻断', 'fail'),
    ];
}
if ($exClaimRows === []) {
    foreach ($exScoreRows as $exScoreRow) {
        if (!empty($exScoreRow['restricted'])) {
            $exClaimRows[] = [
                CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])),
                $exRestrictedBadge($exScoreRow),
                '—', '—',
            ];
            continue;
        }
        $exClaims = is_array($exScoreRow['assessment']['claims'] ?? null) ? $exScoreRow['assessment']['claims'] : [];
        foreach ($exClaims as $exClaim) {
            if (!is_array($exClaim)) {
                continue;
            }
            $exClaimEvidence = (string) ($exClaim['evidence'] ?? '');
            $exClaimVerified = !empty($exClaim['verified']);
            $exClaimRows[] = [
                CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])),
                CuiHtml::e((string) ($exClaim['claim'] ?? '')),
                CuiHtml::e($exClaimEvidence !== '' ? $exClaimEvidence : '缺证据'),
                $exClaimVerified && $exClaimEvidence !== '' ? CuiBadge::render('证据一致', 'ok') : CuiBadge::render('阻断', 'fail'),
            ];
        }
    }
}
echo '<section class="service-panel"><div class="section-head"><h3>Claim-Evidence 一致性</h3><span>' . count($exClaimRows) . ' 条上市声明 · 无证据即阻断 GTM</span></div>';
echo CuiTable::render(['程序', '声明（Claim）', '证据（Evidence）', '一致性'], $exClaimRows, ['empty' => '暂无 Claim 记录。']) . '</section>';

// ---- 保密与学习 ----
$exSecrecyRows = [];
foreach ($exScoreRows as $exScoreRow) {
    $exAssessment = $exScoreRow['assessment'];
    $exSecrecy = (string) ($exAssessment['secrecy'] ?? 'internal');
    if (!empty($exScoreRow['restricted'])) {
        $exSecrecyRows[] = [
            CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])),
            $exRestrictedBadge($exScoreRow),
            '—',
            '—',
        ];
        continue;
    }
    $exTeam = is_array($exAssessment['team'] ?? null) ? $exAssessment['team'] : [];
    $exSecrecyRows[] = [
        CuiHtml::e($exProgramLabel((string) $exScoreRow['program_id'])),
        CuiBadge::render($exSecrecyLabels[$exSecrecy] ?? $exSecrecy, $exSecrecyKinds[$exSecrecy] ?? 'blue'),
        CuiHtml::e(implode(' / ', $exList($exTeam['key_roles'] ?? [])) ?: '—'),
        (string) $exScoreRow['vision_percent'] === '100' ? CuiBadge::render('Vision 完整', 'ok') : CuiBadge::render('待完善 Vision', 'warn'),
    ];
}
echo '<section class="service-panel"><div class="section-head"><h3>保密与学习</h3><span>项目密级、最小知悉与复盘机制</span></div>';
echo CuiTable::render(['程序', '保密等级', '最小知悉（关键角色）', '学习状态'], $exSecrecyRows, ['empty' => '暂无保密数据。']);
echo '<div class="account-tip">' . Cui::icon('alert') . ' 学习机制：阶段/项目结束执行复盘并沉淀设计模式与失败教训；跨项目/行业知识可检索复用（connect the dots）；建议入口：<a href="' . Cui::url('/laptop-npi/knowledge') . '">NPI 知识库</a> · <a href="' . Cui::url('/rnd/integration') . '">系统集成</a> · <a href="' . Cui::url('/rnd/final-items') . '">ODM 清单证据</a>。</div>';
echo '</section>';

// ---- 指导面板 ----
$exGuidanceRows = [];
foreach ($exPrograms as $exProgramRow) {
    $exProgramId = (string) ($exProgramRow['id'] ?? '');
    $exGuidanceRestrictedRow = $exProgramId !== '' ? $exRestrictedRowOf($exProgramId) : null;
    if ($exGuidanceRestrictedRow !== null) {
        $exGuidanceRows[] = [
            $exRestrictedBadge($exGuidanceRestrictedRow),
            CuiHtml::e('评估详情/差距/推荐决策不可见'),
            CuiHtml::e($exProgramLabel($exProgramId)),
        ];
        continue;
    }
    $exGuidance = (array) $exCall(static fn (): array => $exEngine->guidance($exProgramId), []);
    if ($exGuidance === []) {
        continue;
    }
    $exProgramTag = $exProgramLabel($exProgramId);
    $exGaps = $exList($exGuidance['gaps'] ?? $exGuidance['top_gaps'] ?? []);
    foreach ($exGaps as $exGap) {
        $exGuidanceRows[] = [CuiBadge::render('差距', 'fail'), CuiHtml::e($exGap), CuiHtml::e($exProgramTag)];
    }
    foreach ($exList($exGuidance['next_actions'] ?? []) as $exAction) {
        $exGuidanceRows[] = [CuiBadge::render('下一步', 'blue'), CuiHtml::e($exAction), CuiHtml::e($exProgramTag)];
    }
    $exRecommended = (string) ($exGuidance['recommended_decision'] ?? '');
    if ($exRecommended !== '') {
        $exGuidanceRows[] = [CuiBadge::render('推荐决策', 'ok'), CuiHtml::e($exDecisionLabels[$exRecommended] ?? $exRecommended), CuiHtml::e($exProgramTag)];
    }
    $exOwner = $exGuidance['owner'] ?? '';
    if (is_array($exOwner)) {
        $exOwner = implode(' / ', $exList($exOwner));
    }
    if ((string) $exOwner !== '') {
        $exGuidanceRows[] = [CuiBadge::render('DRI', 'warn'), CuiHtml::e((string) $exOwner), CuiHtml::e($exProgramTag)];
    }
}
$exGuidanceRows = array_slice($exGuidanceRows, 0, 14);
echo '<section class="service-panel"><div class="section-head"><h3>指导面板</h3><span>差距 / 下一步 / 推荐决策 / DRI</span></div>';
if ($exGuidanceRows === []) {
    echo '<p class="hint">暂无指导建议；请先补全评估（Vision / Craft / Demo / Claim）。</p>';
} else {
    foreach ($exGuidanceRows as $exGuidanceRow) {
        echo '<div class="bom-line"><span class="no">•</span><div class="grow"><b>' . $exGuidanceRow[1] . '</b><small>' . $exGuidanceRow[2] . '</small></div>' . $exGuidanceRow[0] . '</div>';
    }
}
echo '</section>';

// ---- 迭代 7：操作审计（仅 rnd.manage；只读列表，无写表单）----
if ($exCanManage) {
    $exAuditRaw = is_array($exLoaded['events'] ?? null) ? $exLoaded['events'] : [];
    $exAuditActionLabels = [
        'assessment_saved' => '评估保存', 'assessment_save' => '评估保存', 'assessment.save' => '评估保存',
        'focus_added' => '组合专注新增', 'focus_add' => '组合专注新增', 'focus.add' => '组合专注新增',
        'focus_archived' => '专注归档',
        'review_created' => '评审创建', 'review_add' => '评审创建', 'review.add' => '评审创建',
        'review_status_updated' => '评审状态更新', 'review_status' => '评审状态更新', 'review.status' => '评审状态更新',
        'event' => '审计事件',
    ];
    $exAuditRows = [];
    foreach ($exAuditRaw as $exAuditEvent) {
        if (!is_array($exAuditEvent) || $exAuditRows === 100) {
            continue;
        }
        $exAuditTime = (string) ($exAuditEvent['created_at'] ?? $exAuditEvent['occurred_at'] ?? $exAuditEvent['time'] ?? $exAuditEvent['at'] ?? '');
        $exAuditAction = (string) ($exAuditEvent['action'] ?? $exAuditEvent['event'] ?? $exAuditEvent['type'] ?? '');
        $exAuditProgramId = (string) ($exAuditEvent['program_id'] ?? '');
        if ($exAuditProgramId !== '' && $exAuditProgramId !== '0') {
            $exAuditProgram = $exProgramLabel($exAuditProgramId);
            $exAuditRestrictedRow = $exRestrictedRowOf($exAuditProgramId);
            if ($exAuditRestrictedRow !== null) {
                $exAuditRows[] = [
                    CuiHtml::e($exAuditTime !== '' ? $exAuditTime : '—'),
                    $exRestrictedBadge($exAuditRestrictedRow),
                    CuiHtml::e($exAuditProgram),
                    '—',
                    '—',
                ];
                continue;
            }
        } else {
            $exEntityType = (string) ($exAuditEvent['entity_type'] ?? '');
            $exEntityId = (string) ($exAuditEvent['entity_id'] ?? '');
            $exAuditProgram = (string) ($exAuditEvent['program_name'] ?? '');
            if ($exAuditProgram === '' && ($exEntityType !== '' || $exEntityId !== '')) {
                $exAuditProgram = trim($exEntityType . ($exEntityId !== '' ? ' #' . $exEntityId : ''));
            }
            if ($exAuditProgram === '') {
                $exAuditProgram = '—';
            }
        }
        $exAuditActor = (string) ($exAuditEvent['actor'] ?? $exAuditEvent['operator'] ?? $exAuditEvent['created_by'] ?? $exAuditEvent['user'] ?? '');
        $exAuditSummary = (string) ($exAuditEvent['summary'] ?? $exAuditEvent['message'] ?? $exAuditEvent['detail'] ?? $exAuditEvent['note'] ?? $exAuditEvent['description'] ?? '');
        if ($exAuditSummary === '' && isset($exAuditEvent['payload'])) {
            $exAuditPayload = $exAuditEvent['payload'];
            if (is_string($exAuditPayload)) {
                $exAuditPayloadDecoded = json_decode($exAuditPayload, true);
                $exAuditPayload = is_array($exAuditPayloadDecoded) ? $exAuditPayloadDecoded : $exAuditPayload;
            }
            $exAuditSummary = is_array($exAuditPayload) ? (string) json_encode($exAuditPayload, JSON_UNESCAPED_UNICODE) : (string) $exAuditPayload;
        }
        if (mb_strlen($exAuditSummary, 'UTF-8') > 160) {
            $exAuditSummary = mb_substr($exAuditSummary, 0, 160) . '…';
        }
        $exAuditRows[] = [
            CuiHtml::e($exAuditTime !== '' ? $exAuditTime : '—'),
            CuiBadge::render($exAuditActionLabels[$exAuditAction] ?? ($exAuditAction !== '' ? $exAuditAction : '操作'), 'blue'),
            CuiHtml::e($exAuditProgram),
            CuiHtml::e($exAuditActor !== '' ? $exAuditActor : '—'),
            CuiHtml::e($exAuditSummary !== '' ? $exAuditSummary : '—'),
        ];
    }
    echo '<section class="service-panel"><div class="section-head"><h3>操作审计</h3><span>卓越评估/专注/评审操作轨迹（只读） · ' . count($exAuditRows) . ' 条</span></div>';
    if ($exAuditRows === []) {
        echo '<p class="hint">暂无审计事件（迁移/仓储 events() 未接入或尚未产生操作）；本区只读，不提供新增/修改表单。</p>';
    } else {
        echo CuiTimeline::render(array_map([TimelineEvent::class, 'fromAudit'], $exAuditRaw), ['label' => '研发卓越操作审计时间线', 'order' => 'desc', 'density' => 'compact', 'limit' => 20]);
        echo CuiTable::render(['时间', '动作', '程序', '操作人', '摘要'], $exAuditRows, ['empty' => '暂无审计事件。']);
    }
    echo '</section>';
}
