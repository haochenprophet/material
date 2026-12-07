<?php
declare(strict_types=1);
/**
 * 全球笔记本 NPI 平台 · 知识库（GET /laptop-npi/knowledge）。
 *
 * 静态渲染行业调研结论：8 家公司公开证据画像、跨公司共性流程、生命周期/门禁/标准、
 * 全球适配维度与 SOP 最佳实践。数据来源 docs/LAPTOP-NPI-INDUSTRY-RESEARCH.md 等仓库文档；
 * 不发起任何外部网络请求，也不依赖数据库。
 */

require_once PLATFORM_PATH . '/app/Data/LaptopNpiTemplates.php';

$profiles = LaptopNpiTemplates::PROFILES;
$lifecycleModels = LaptopNpiTemplates::LIFECYCLE_MODELS;
$workstreams = LaptopNpiTemplates::WORKSTREAMS;
$stages = LaptopNpiTemplates::STAGES;

// 8 家公司公开证据画像（来源：docs/LAPTOP-NPI-INDUSTRY-RESEARCH.md §2）。
$companyKnowledge = [
    [
        'company' => 'Lenovo 联想',
        'evidence' => 'Services NPI Readiness（PR-07301）；NPI Product Line Manager JD；IBM ThinkPad IPD 公开访谈',
        'process' => '全球产品企划 + IPD 概念/计划门 + 研发 NPI（EVT/DVT/PVT/MP）+ 制造就绪 + 服务 NPI 就绪 + 上市后生命周期管理',
        'adaptation' => '服务就绪作为独立门禁工作流；全球/区域双循环审批；ODM/自有工厂混合制造模式',
    ],
    [
        'company' => 'ASUS 华硕',
        'evidence' => '官方 Prototype Engineer 博客（自有原型团队连接设计与制造）',
        'process' => 'ID/设计驱动 + 自有原型验证 + 多产品线并行 + 设计到制造桥接；强调快速迭代与样机保密',
        'adaptation' => 'ID/CMF 与原型阶段独立门禁；样机资产保密分级；多产品线共享原型资源按优先级调度',
    ],
    [
        'company' => 'Dell 戴尔',
        'evidence' => 'Principal Supplier Process Engineer JD（Supplier NPI management & phase gate review）',
        'process' => '供应商 NPI + 阶段门评审 + 平台 RTS；供应商质量工程深度介入；平台/机型/配置分层',
        'adaptation' => '供应商 NPI 就绪作为门禁工作流；平台/机型/配置三层结构；RTS 里程碑与供应商质量闭环',
    ],
    [
        'company' => 'HP 惠普',
        'evidence' => 'Stage-Gate 研究（MacCormack 等，HP 案例）；产品页公开多市场认证',
        'process' => '标准化阶段评审 + 成熟/新兴市场双模式；组合与区域合规驱动；消费/商用双产品线',
        'adaptation' => '门禁严格度按产品/市场配置；合规矩阵随销售市场自动生成；多品牌/多区域组合管理',
    ],
    [
        'company' => 'Apple 苹果（垂直整合参考）',
        'evidence' => '公开知识库整理的原型阶段：Prototype → EVT → DVT → PVT → MP（CPFM 00/01/03）',
        'process' => '高度垂直整合与保密；设计/硬件/软件/系统深度耦合；严格可靠性与体验验证',
        'adaptation' => '垂直整合参考模板；设计冻结与体验验证门；保密分级与最小知悉；关键器件联合开发',
    ],
    [
        'company' => 'Intel 英特尔（平台厂商参考）',
        'evidence' => 'Intel Newsroom AI PC OEM enabling；参考设计/平台方案公开信息',
        'process' => '平台/参考设计先行；OEM 早期 enabling（PDK/CRB/固件/驱动）；平台验证与生态认证',
        'adaptation' => '平台厂商模式（reference design → OEM adoption）；早期 enabling 门禁与联合问题库；Evo/WHCP 认证',
    ],
    [
        'company' => 'AMD 超威（平台厂商参考）',
        'evidence' => 'AMD AI-Ready Laptop Reference Design 公开报道；AMD Advantage 生态公开信息',
        'process' => '参考设计/平台方案 → OEM 定制 → 验证与上市；强调性能/能效与伙伴协同',
        'adaptation' => '平台组件参数化；参考设计版本与 OEM 采用审批；Advantage 作为可选合规项',
    ],
    [
        'company' => 'IBM（IPD 参考）',
        'evidence' => 'PC Watch 日本 IBM ThinkPad 产品企划公开访谈（IPD）',
        'process' => 'IPD 概念/计划/开发/验证/上市阶段门；产品企划贯穿全生命周期；跨区域矩阵组织',
        'adaptation' => 'IPD 生命周期模型；产品企划“从摇篮到坟墓”职责；概念/计划门与商业论证',
    ],
];

// 调研结论（来源：调研报告 §5）。
$researchConclusions = [
    '不能只做“研发项目看板”：必须覆盖研发、供应链、制造、质量、合规、商务、服务七条工作流，并在每个阶段门汇总就绪度。',
    '必须以“公司画像 + 流程模板 + 可配置门禁”适配不同公司，而不是硬编码单一流程。',
    '必须提供指导能力：每个阶段/工作流/门禁给出下一步、阻断项、证据要求、推荐决策、最佳实践与风险提示。',
    '必须支持任务/风险/变更/决策四条过程主线，并与 BOM/物料/项目/问题系统融合。',
    '必须保留全球合规矩阵与服务 NPI，否则无法指导供应链、制造、业务和客服。',
    '门禁不应只看文档是否提交，还要看证据、跨职能就绪度与阻断风险。',
    '模板基于公开信息与行业标准，不复制任何公司内部机密流程。',
];

// 跨公司共性生命周期（来源：调研报告 §3.1）。
$commonLifecycle = [
    '战略与组合：市场细分、产品线规划、平台选择、销量/利润目标',
    '机会与需求（RFI/RFQ/Quote）：客户需求、报价、成本/BOM 估算、MOQ/交期',
    '概念（Concept）：ID/CMF、产品定义、平台架构、可行性、商业案例、合规初判',
    '计划（Plan）：项目计划、预算、资源、供应链策略、NPI 构建计划、风险/质量计划',
    '设计/开发：ME/EE/Power/Layout/EC/BIOS/Driver/OS 设计冻结、EBOM、DFM/DFT、原型',
    'EVT：工程样机功能/热/电/稳定性验证，暴露并关闭设计问题',
    'DVT：接近量产样机可靠性、安规、合规、无线、跌落/hinge/键盘/端口、电池验证',
    'PVT：试产验证制造过程——治具、线平衡、SOP、测试覆盖、良率、PPAP',
    'MP/Ramp：量产爬坡、产能/良率/库存/交付、上市',
    'Sustaining：质量/成本/供应/变更（ECO/ECN）、客户反馈、服务',
    'EOL：最后采购、备件、服务期限、停产切换、数据归档',
];

// 标准与认证清单（来源：调研报告 §1/§3.5）。
$standardGroups = [
    '流程框架' => ['Stage-Gate', 'IPD（TR1–TR6）', 'APQP（AIAG 五阶段）', 'NPI / EVT / DVT / PVT / MP', 'ODM/JDM/OEM 商业模型'],
    '安规 / EMC' => ['IEC 62368-1', 'FCC Part 15', 'CE（EMC/LVD/RED）', 'CCC', 'SRRC', 'PSE', 'VCCI', 'KC', 'BIS', 'RCM', 'UL 62368-1'],
    '能效 / 环保' => ['Energy Star', 'EPEAT', 'RoHS', 'REACH', 'WEEE', 'EU Energy Label', 'MEPS', 'BEE', '中国能效标识'],
    '无线 / 接口' => ['Wi-Fi / Bluetooth', 'USB-IF', 'PCI-SIG', 'Thunderbolt', 'JATE', 'WPC', 'ANATEL', 'INMETRO'],
    '平台 / OS 生态' => ['Microsoft WHCP', 'Intel Evo', 'AMD Advantage', 'AI PC 生态计划'],
];

// 全球适配维度（来源：调研报告 §4）。
$globalDimensions = [
    ['dimension' => '公司类型', 'mechanism' => '公司画像 + 流程模板', 'detail' => 'OEM / ODM / JDM / IDH / 平台厂商 / 垂直整合 / 混合模式'],
    ['dimension' => '产品类型', 'mechanism' => '产品线/配置模板', 'detail' => '消费/商用/教育/游戏/工作站/轻薄/二合一/信创'],
    ['dimension' => '生命周期模型', 'mechanism' => '生命周期模型可切换', 'detail' => '标准 NPI、IPD、APQP 五阶段、平台厂商、垂直整合'],
    ['dimension' => '市场与合规', 'mechanism' => '合规矩阵按市场求并集', 'detail' => '按销售国家/地区自动生成认证清单与准入条件'],
    ['dimension' => '组织与角色', 'mechanism' => '角色/RACI 配置', 'detail' => '全球/区域矩阵、跨时区评审、签核链、代理/供应商角色'],
    ['dimension' => '财务', 'mechanism' => '多币种/预算字段', 'detail' => '多币种、税率/关税、成本模型、汇率、预算'],
    ['dimension' => '语言/日历', 'mechanism' => 'i18n + 时区/日期格式', 'detail' => '多语言 UI、时区、假期、日期格式'],
    ['dimension' => '数据主权/安全', 'mechanism' => '保密分级与权限点', 'detail' => '保密等级、最小知悉、审计留痕、供应商隔离'],
    ['dimension' => '系统集成', 'mechanism' => '只读聚合 + 深链', 'detail' => 'PLM/ERP/MES/QMS/CRM/ITSM 预留 API；当前只读集成'],
    ['dimension' => '规模', 'mechanism' => '门禁严格度 1/2/3', 'detail' => '从小品牌到千万台全球品牌，模板与流程严格度可配置'],
];

// SOP 最佳实践：画像 SOP + 通用实践。
$profileSops = [];
foreach ($profiles as $profileCode => $profile) {
    $profileSops[] = [
        'label' => (string) ($profile['label'] ?? $profileCode),
        'sops' => is_array($profile['sops'] ?? null) ? $profile['sops'] : [],
    ];
}
$generalSops = [
    '阶段门只认证据：检查项、交付物、认证证书、测试报告与签核缺一不可。',
    '每个门禁决策记录 GO/HOLD/KILL/RECYCLE、决策人、依据与证据，追加不可覆盖。',
    '风险与问题关联到检查项与任务；严重未关闭风险阻断门禁。',
    'NPI 早期并行供应链/制造/合规/服务就绪，避免到 PVT 才发现长交期或认证问题。',
    '变更（ECR/ECO/ECN）必须评估对 BOM、认证、服务与成本的影响并重新评审受影响检查项。',
];

$docLinks = [
    ['name' => '行业调研', 'path' => 'docs/LAPTOP-NPI-INDUSTRY-RESEARCH.md', 'href' => '/laptop-npi/knowledge'],
    ['name' => '需求规格', 'path' => 'docs/LAPTOP-NPI-REQUIREMENTS.md', 'href' => '/laptop-npi/templates'],
    ['name' => '架构契约', 'path' => 'docs/LAPTOP-NPI-ARCHITECTURE.md', 'href' => '/laptop-npi/integration'],
    ['name' => '数据模型', 'path' => 'docs/LAPTOP-NPI-DATA-MODEL.md', 'href' => '/laptop-npi/integration'],
    ['name' => '全球适配', 'path' => 'docs/LAPTOP-NPI-GLOBAL-ADAPTATION.md', 'href' => '/laptop-npi/readiness'],
    ['name' => 'SOP 实践', 'path' => 'docs/LAPTOP-NPI-PLAYBOOKS.md', 'href' => '/laptop-npi/readiness'],
];

echo CuiBreadcrumb::render([
    ['label' => '首页', 'href' => '/'],
    ['label' => 'NPI 平台', 'href' => '/laptop-npi'],
    ['label' => '知识库'],
]);
require PLATFORM_PATH . '/views/components/laptop-npi-tabs.php';
echo CuiPageHeader::render([
    'title' => '知识库',
    'subtitle' => '全球笔记本 NPI 行业调研结论：8 家公司公开证据画像、跨公司共性流程、生命周期与门禁、全球适配维度与 SOP 最佳实践。',
    'actions' => [
        CuiButton::render(['label' => '模板中心', 'icon' => 'file', 'href' => '/laptop-npi/templates']),
        CuiButton::render(['label' => '就绪总览', 'icon' => 'scan', 'href' => '/laptop-npi/readiness']),
        CuiButton::render(['label' => 'NPI 驾驶舱', 'icon' => 'home', 'href' => '/laptop-npi']),
    ],
]);
// 演示模式横幅（知识库为静态内容，统一标注演示环境）。
$loaded = [
    'demo' => !Database::configured(),
    'source' => Database::configured() ? 'database' : 'demo_not_configured',
];
require PLATFORM_PATH . '/views/components/rnd-demo-banner.php';
echo '<p class="hint">静态知识库 · 不请求外部网络：内容来自仓库文档 docs/LAPTOP-NPI-INDUSTRY-RESEARCH.md 等，用于离线阅读与模板设计依据。</p>';

echo '<div class="kpis">';
echo CuiKpi::render((string) count($companyKnowledge), '公司案例', 'Lenovo / ASUS / Dell / HP / Apple / Intel / AMD / IBM');
echo CuiKpi::render((string) count($lifecycleModels), '生命周期模型', '可切换流程骨架');
echo CuiKpi::render((string) count($workstreams), '跨职能工作流', '研发到服务全链路');
echo CuiKpi::render((string) count($stages), '阶段定义', 'canonical + 模型映射');
echo CuiKpi::render((string) count(LaptopNpiTemplates::COMPLIANCE), '目标市场', '合规矩阵按市场生成');
echo CuiKpi::render((string) count($standardGroups), '标准类别', '流程 / 安规 / 能效 / 无线 / 平台');
echo '</div>';

// ---- 调研结论 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>调研结论</h2><span>来自 8 家公司公开证据与行业通用框架的综合判断</span></div>';
echo '<ul class="timeline">';
foreach ($researchConclusions as $conclusion) {
    echo '<li class="done"><span>' . CuiHtml::e($conclusion) . '</span></li>';
}
echo '</ul>';
echo '</section>';

// ---- 8 家公司画像要点 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>8 家公司公开证据与流程画像</h2><span>只陈述公开可验证信息与行业公开模式，不虚构企业机密</span></div>';
$companyRows = [];
foreach ($companyKnowledge as $company) {
    $companyRows[] = [
        ['html' => '<b>' . CuiHtml::e($company['company']) . '</b>'],
        CuiHtml::e($company['evidence']),
        CuiHtml::e($company['process']),
        CuiHtml::e($company['adaptation']),
    ];
}
echo CuiTable::render(['公司', '公开证据', '流程画像', '平台适配要点'], $companyRows, ['empty' => '暂无公司画像要点。']);
echo '</section>';

// ---- 跨公司共性：生命周期 / 门禁 / 工作流 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>跨公司共性过程</h2><span>端到端生命周期 · 阶段门禁 · 七条工作流</span></div>';
echo '<div class="section-head"><h3>端到端生命周期（11 个环节）</h3><span>不同公司用不同模型裁剪，但核心环节一致</span></div>';
echo '<ul class="timeline">';
foreach ($commonLifecycle as $index => $lifecycleStep) {
    echo '<li class="' . ($index === 0 ? 'current' : 'done') . '"><span>' . CuiHtml::e($lifecycleStep) . '</span></li>';
}
echo '</ul>';
echo '<div class="section-head"><h3>门禁决策</h3><span>Stage-Gate / Phase Gate / TR 的通用决策语义</span></div>';
$gateRows = [
    [CuiBadge::render('GO', 'ok'), CuiHtml::e('通过阶段门，推进当前阶段到下一阶段；需全部必需检查项与证据、无严重未关闭风险、满足工作流阈值')],
    [CuiBadge::render('HOLD', 'warn'), CuiHtml::e('暂停决策：资料/证据不足或存在未关闭风险，保持当前阶段并明确补充计划')],
    [CuiBadge::render('KILL', 'fail'), CuiHtml::e('终止项目：商业或技术不可行，停止投入并留痕')],
    [CuiBadge::render('RECYCLE', 'blue'), CuiHtml::e('重新回收：退回当前/前序阶段修订后重新提交门禁')],
];
echo CuiTable::render(['决策', '含义与门禁要求'], $gateRows, ['empty' => '暂无门禁决策说明。']);
echo '<div class="section-head"><h3>七条工作流</h3><span>每条工作流有 owner、阶段检查项、KPI 与就绪阈值</span></div>';
$workstreamRows = [];
foreach ($workstreams as $workstreamCode => $workstream) {
    $workstreamRows[] = [
        ['html' => '<b>' . CuiHtml::e((string) $workstream['label']) . '</b><br><span class="hint">' . CuiHtml::e($workstreamCode) . '</span>'],
        CuiHtml::e(LaptopNpiTemplates::roleLabel((string) $workstream['owner_role'])),
        CuiHtml::e((string) $workstream['description']),
        CuiHtml::e((string) $workstream['kpi']),
    ];
}
echo CuiTable::render(['工作流', 'Owner', '范围', '关键 KPI'], $workstreamRows, ['empty' => '暂无工作流定义。']);
echo '</section>';

// ---- 生命周期/门禁/标准 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>生命周期、门禁与标准</h2><span>生命周期模型来自模板单源；认证标准来自行业公开清单</span></div>';
$lifecycleRows = [];
foreach ($lifecycleModels as $modelCode => $model) {
    $modelStages = is_array($model['stages'] ?? null) ? $model['stages'] : [];
    $labels = [];
    foreach ($modelStages as $stageCode) {
        $labels[] = (string) ($stages[$stageCode]['label'] ?? $stageCode);
    }
    $lifecycleRows[] = [
        ['html' => '<b>' . CuiHtml::e((string) ($model['label'] ?? $modelCode)) . '</b>'],
        CuiHtml::e((string) count($modelStages)),
        CuiHtml::e(implode(' → ', $labels)),
    ];
}
echo CuiTable::render(['生命周期模型', '阶段数', '阶段顺序'], $lifecycleRows, ['empty' => '暂无生命周期模型。']);
echo '<div class="section-head"><h3>行业标准与认证</h3><span>按类别归组，合规矩阵按目标市场求并集</span></div>';
$standardRows = [];
foreach ($standardGroups as $groupName => $standards) {
    $badges = [];
    foreach ($standards as $standard) {
        $badges[] = '<span class="badge badge-blue">' . CuiHtml::e($standard) . '</span>';
    }
    $standardRows[] = [
        ['html' => '<b>' . CuiHtml::e($groupName) . '</b>'],
        ['html' => implode(' ', $badges)],
    ];
}
echo CuiTable::render(['标准类别', '标准 / 认证'], $standardRows, ['empty' => '暂无标准清单。']);
echo '</section>';

// ---- 全球适配维度 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>全球适配维度</h2><span>10 个维度决定同一平台如何适配不同公司与市场</span></div>';
$globalRows = [];
foreach ($globalDimensions as $dimension) {
    $globalRows[] = [
        ['html' => '<b>' . CuiHtml::e($dimension['dimension']) . '</b>'],
        CuiHtml::e($dimension['mechanism']),
        CuiHtml::e($dimension['detail']),
    ];
}
echo CuiTable::render(['适配维度', '平台机制', '说明'], $globalRows, ['empty' => '暂无全球适配维度。']);
echo '</section>';

// ---- SOP 最佳实践 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>SOP 最佳实践</h2><span>画像 SOP（模板单源）与通用 NPI 实践</span></div>';
$sopRows = [];
foreach ($profileSops as $profileSop) {
    $sopRows[] = [
        ['html' => '<b>' . CuiHtml::e($profileSop['label']) . '</b>'],
        ['html' => $profileSop['sops'] === []
            ? '<span class="hint">—</span>'
            : CuiHtml::e(implode('；', array_map(static fn ($sop): string => (string) $sop, $profileSop['sops'])))],
    ];
}
echo CuiTable::render(['公司画像', 'SOP 要点'], $sopRows, ['empty' => '暂无画像 SOP。']);
echo '<div class="section-head"><h3>通用 NPI 实践</h3><span>与公司画像无关的基础原则</span></div>';
echo '<ul class="timeline">';
foreach ($generalSops as $generalSop) {
    echo '<li class="done"><span>' . CuiHtml::e($generalSop) . '</span></li>';
}
echo '</ul>';
echo '</section>';

// ---- 文档链接 ----
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>参考文档</h2><span>调研、需求、架构与数据模型文档（仓库内文档路径）</span></div>';
$docRows = [];
foreach ($docLinks as $docLink) {
    $docRows[] = [
        ['html' => '<b>' . CuiHtml::e($docLink['name']) . '</b>'],
        ['html' => '<code>' . CuiHtml::e($docLink['path']) . '</code>'],
        ['html' => CuiButton::render(['label' => '相关页面', 'size' => 'sm', 'href' => $docLink['href']])],
    ];
}
echo CuiTable::render(['文档', '路径', '相关页面'], $docRows, ['empty' => '暂无文档链接。']);
echo '</section>';
