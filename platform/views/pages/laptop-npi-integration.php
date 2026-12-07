<?php
declare(strict_types=1);
/**
 * 全球笔记本 NPI 平台 · 系统集成（GET /laptop-npi/integration）。
 *
 * 展示 NPI 平台与既有物料/BOM/项目/任务/问题/合同/文件/客服系统的只读映射、数据流、
 * 深链与集成边界；计数优先使用 RndIntegrationService 只读聚合（数据库可用时），
 * 无库时使用演示计数。页面不写任何业务表、不发起外部网络请求。
 */

$integration = [
    'materials' => 0, 'boms' => 0, 'demands' => 0, 'contracts' => 0, 'projects' => 0,
    'tasks' => 0, 'tasks_open' => 0, 'issues' => 0, 'issues_open' => 0,
];
$integrationFromDb = false;
if (Database::configured()) {
    try {
        $overview = (new RndIntegrationService(Database::pdo()))->overview();
        foreach ($integration as $key => $zero) {
            $integration[$key] = (int) ($overview[$key] ?? 0);
        }
        $integrationFromDb = true;
    } catch (Throwable) {
        AppLog::warning(__FILE__, new RuntimeException('NPI 集成页只读聚合失败'));
    }
}
// 无库时复用 v2 演示集成计数（其内部同样走 RndIntegrationService 口径），保证离线可读。
if (!$integrationFromDb && class_exists('RndProgramPageData')) {
    try {
        $v2Loaded = RndProgramPageData::engine();
        $demoIntegration = is_array($v2Loaded['integration'] ?? null) ? $v2Loaded['integration'] : [];
        foreach ($integration as $key => $zero) {
            $integration[$key] = (int) ($demoIntegration[$key] ?? 0);
        }
    } catch (Throwable) {
        // 保持全 0，页面仍可渲染。
    }
}
$loaded = [
    'demo' => !$integrationFromDb,
    'source' => $integrationFromDb ? 'database' : 'demo_not_configured',
];
$notice = Cui::flash('npi_notice');
$error = Cui::flash('npi_error');

$intCount = static function (string $key) use ($integration): int {
    return (int) ($integration[$key] ?? 0);
};

// 只读映射：既有平台系统 ↔ NPI 对应对象。
$systemMappings = [
    [
        'system' => '物料主数据',
        'table' => 'sc_material',
        'npi_object' => '关键器件 / AVL / 替代料',
        'direction' => '只读聚合',
        'description' => '供应链检查项（AVL、双源、关键器件可获得性）引用物料主数据；NPI 不写物料表。',
        'href' => '/materials',
        'label' => '物料主数据',
        'icon' => 'resistor',
    ],
    [
        'system' => 'BOM 配单',
        'table' => 'sc_bom / sc_bom_line',
        'npi_object' => 'RFQ 成本 BOM / EBOM / MBOM / MP BOM',
        'direction' => '只读聚合',
        'description' => 'RFQ、设计冻结与 DVT/MBOM 检查项以 BOM 版本为证据；BOM 齐套率进入供应链就绪。',
        'href' => '/bom',
        'label' => 'BOM 配单',
        'icon' => 'box',
    ],
    [
        'system' => '项目中心',
        'table' => 'sc_project',
        'npi_object' => 'NPI 程序（program.project_id）',
        'direction' => '关联只读',
        'description' => 'NPI 程序可关联既有供应链项目，复用项目预算、交付与任务体系；关联关系由 NPI 域字段保存。',
        'href' => '/projects',
        'label' => '项目中心',
        'icon' => 'list',
    ],
    [
        'system' => '任务计划',
        'table' => 'sc_task',
        'npi_object' => 'NPI 阶段任务 / 逾期任务',
        'direction' => '只读映射',
        'description' => 'NPI 任务模板生成领域任务；跨系统任务可通过 project_id 关联既有任务计划（只读展示与深链）。',
        'href' => '/tasks',
        'label' => '任务计划',
        'icon' => 'card',
    ],
    [
        'system' => '问题中心',
        'table' => 'sc_issue',
        'npi_object' => 'NPI 风险 / 问题（linked_issue_id）',
        'direction' => '只读关联',
        'description' => '风险/问题可关联既有问题单；未关闭严重问题通过只读 signals 影响门禁就绪度，不改问题表。',
        'href' => '/issues',
        'label' => '问题中心',
        'icon' => 'alert',
    ],
    [
        'system' => '合同管理',
        'table' => 'sc_contract',
        'npi_object' => 'RFQ 报价 / 商务合同',
        'direction' => '只读聚合',
        'description' => 'RFQ 与商务检查项引用合同/报价信息；合同数据维持既有模块为唯一写入方。',
        'href' => '/projects',
        'label' => '项目内合同',
        'icon' => 'file',
    ],
    [
        'system' => '文件与版本',
        'table' => 'sc_file',
        'npi_object' => '检查项证据 / 图档 / 证书 / 测试报告',
        'direction' => '只读关联',
        'description' => 'NPI 检查项证据、认证证书、测试报告以文件/版本号登记；仅存引用，不复制文件内容。',
        'href' => '/files',
        'label' => '文件管理',
        'icon' => 'share',
    ],
    [
        'system' => '客服 / 售后',
        'table' => '服务域',
        'npi_object' => '服务 NPI（备件 / 工具 / 文档 / 培训 / RMA）',
        'direction' => '只读视图',
        'description' => '服务就绪检查项引用服务域信息；服务发布与备件计划由服务模块维护，NPI 只做就绪判断。',
        'href' => '/support',
        'label' => '客户服务',
        'icon' => 'user',
    ],
];

$dataFlowSteps = [
    '模板与画像（LaptopNpiTemplates）定义生命周期、七工作流检查项、任务模板与合规矩阵。',
    '创建 NPI 程序：锁定画像与生命周期，按模板种入阶段、检查项与任务（NPI 域表）。',
    '项目执行：更新检查项状态/证据、任务状态、风险与门禁决策（均写入 NPI 域表并留痕）。',
    '只读聚合：RndIntegrationService 读取物料/BOM/项目/任务/问题/合同/文件/客服等既有表。',
    '就绪与门禁：引擎汇总七工作流就绪度、门禁阻断项与指导建议，供驾驶舱/工作台展示。',
    '深链回跳：从 NPI 页面跳转既有系统查看明细；既有系统不依赖 NPI 页面。',
];

$boundaries = [
    '只读集成：本平台不写 sc_material / sc_bom / sc_bom_line / sc_project / sc_task / sc_issue / sc_contract / sc_file 等既有业务表。',
    '无删除：NPI 域内无数据库删除操作；仅在自身域表创建/更新并追加审计事件。',
    '不替代原有系统：不做 PLM/ERP/MES/QMS/CRM 的替代，只做领域管理 + 只读聚合 + 深链，预留 API/Webhook 扩展。',
    '外部网络：页面不发起任何外部请求；行业调研内容静态渲染自行维护的文档。',
    '权限：只读页面要求 npi.view；写入要求 npi.manage；模板复制要求 npi.admin；与既有 RBAC 解耦。',
    '降级：数据库未配置或既有权表缺失时，集成计数展示演示值/0，页面不 500；NPI 功能仍可离线演示。',
    '数据主权：保密分级、最小知悉与审计由权限体系与事件表承载；供应商/ODM 协作按只读边界预留。',
];

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => 'NPI 平台', 'href' => '/laptop-npi'],
    ['label' => '系统集成'],
]);
require PLATFORM_PATH . '/views/components/laptop-npi-tabs.php';
echo CuiPageHeader::render([
    'title' => '系统集成',
    'subtitle' => '全球笔记本 NPI 平台与既有物料/BOM/项目/任务/问题/合同/文件/客服系统的只读映射、数据流、深链与集成边界。',
    'actions' => [
        CuiButton::render(['label' => 'NPI 驾驶舱', 'icon' => 'home', 'href' => '/laptop-npi']),
        CuiButton::render(['label' => '就绪总览', 'icon' => 'scan', 'href' => '/laptop-npi/readiness']),
        CuiButton::render(['label' => '模板中心', 'icon' => 'file', 'href' => '/laptop-npi/templates']),
    ],
]);
if ($notice !== null) {
    echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>';
}
if ($error !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>';
}
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';

// ---- 集成计数 KPI ----
echo '<div class="kpis">';
echo CuiKpi::render((string) $intCount('materials'), '物料主数据', 'AVL / 关键器件');
echo CuiKpi::render((string) $intCount('boms'), 'BOM 版本', 'EBOM / MBOM');
echo CuiKpi::render((string) $intCount('demands'), '物料需求', 'RFQ / 采购');
echo CuiKpi::render((string) $intCount('contracts'), '合同', '商务 / 报价');
echo CuiKpi::render((string) $intCount('projects'), '业务项目', 'program.project_id 关联');
echo CuiKpi::render((string) $intCount('tasks'), '任务', '未完成 ' . $intCount('tasks_open'));
echo CuiKpi::render((string) $intCount('issues'), '问题单', '未关闭 ' . $intCount('issues_open'));
echo CuiKpi::render((string) count($systemMappings), '集成系统', '只读聚合 / 深链');
echo '</div>';
if (!$integrationFromDb) {
    echo '<div class="alert alert-info" role="status">演示模式：集成计数来自演示快照（数据库未配置或只读聚合不可用），用于验证页面结构；接入数据库后自动切换为真实计数。</div>';
}

// ---- 只读映射表 ----
$mappingRows = [];
foreach ($systemMappings as $mapping) {
    $mappingRows[] = [
        ['html' => '<b>' . CuiHtml::e($mapping['system']) . '</b><br><span class="hint">' . CuiHtml::e($mapping['direction']) . '</span>'],
        ['html' => '<code>' . CuiHtml::e($mapping['table']) . '</code>'],
        CuiHtml::e($mapping['npi_object']),
        CuiHtml::e($mapping['description']),
        ['html' => CuiButton::render(['label' => $mapping['label'], 'size' => 'sm', 'href' => $mapping['href']])],
    ];
}
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>只读映射</h2><span>既有平台系统 ↔ NPI 对象：单向读取，不修改业务表</span></div>';
echo CuiTable::render(['平台系统', '承载表', 'NPI 对应对象', '融合说明', '深链'], $mappingRows, ['empty' => '暂无集成映射。']);
echo '<p class="hint">集成计数由 RndIntegrationService::overview() 只读聚合（固定表名白名单 + 全预处理查询）；异常时返回 0 并记录 AppLog warning，不向既有业务表写入。</p>';
echo '</section>';

// ---- 数据流 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>数据流</h2><span>模板 → NPI 域数据 → 只读聚合 → 门禁/就绪展示 → 深链回跳</span></div>';
echo '<ul class="timeline">';
foreach ($dataFlowSteps as $index => $flowStep) {
    echo '<li class="' . ($index === count($dataFlowSteps) - 1 ? 'current' : 'done') . '"><span>' . CuiHtml::e($flowStep) . '</span></li>';
}
echo '</ul>';
echo '</section>';

// ---- 深链清单 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>深链清单</h2><span>常用系统入口与 NPI 内部页面</span></div>';
$deepLinks = [
    ['label' => '物料主数据', 'href' => '/materials', 'desc' => '关键器件 / AVL / 替代料'],
    ['label' => 'BOM 配单', 'href' => '/bom', 'desc' => 'RFQ 成本 BOM / EBOM / MBOM'],
    ['label' => '项目中心', 'href' => '/projects', 'desc' => 'NPI 程序关联业务项目'],
    ['label' => '任务计划', 'href' => '/tasks', 'desc' => '跨系统任务与关键路径'],
    ['label' => '问题中心', 'href' => '/issues', 'desc' => '风险/问题关联与闭环'],
    ['label' => '文件管理', 'href' => '/files', 'desc' => '证据 / 证书 / 图档版本'],
    ['label' => '客户服务', 'href' => '/support', 'desc' => '服务 NPI / 备件 / RMA'],
    ['label' => 'NPI 项目', 'href' => '/laptop-npi/programs', 'desc' => 'NPI 程序列表与工作台'],
    ['label' => 'NPI 就绪', 'href' => '/laptop-npi/readiness', 'desc' => '七工作流就绪总览'],
    ['label' => 'NPI 模板', 'href' => '/laptop-npi/templates', 'desc' => '画像 / 生命周期 / 合规'],
];
$deepLinkRows = [];
foreach ($deepLinks as $deepLink) {
    $deepLinkRows[] = [
        ['html' => '<b>' . CuiHtml::e($deepLink['label']) . '</b>'],
        ['html' => '<code>' . CuiHtml::e($deepLink['href']) . '</code>'],
        CuiHtml::e($deepLink['desc']),
        ['html' => CuiButton::render(['label' => '打开', 'size' => 'sm', 'href' => $deepLink['href']])],
    ];
}
echo CuiTable::render(['入口', '路径', '说明', '打开'], $deepLinkRows, ['empty' => '暂无深链。']);
echo '</section>';

// ---- 集成边界 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>集成边界</h2><span>只做加法：不写既有业务表、不删除、不替代原有系统</span></div>';
echo '<ul class="timeline">';
foreach ($boundaries as $boundary) {
    echo '<li class="done"><span>' . CuiHtml::e($boundary) . '</span></li>';
}
echo '</ul>';
echo '</section>';
