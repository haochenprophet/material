<?php
declare(strict_types=1);
/**
 * Build durable team registry + per-agent context capsules.
 * Run from repository root: php material/platform/bin/build-agent-team.php
 */
$agents = [
    ['name'=>'market-research','title'=>'电子物料市场与竞品调研','category'=>'research','status'=>'inactive','mission'=>'持续研究电子物料 B2B 市场、竞品与买家采购行为，为产品路线提供证据。','outputs'=>['material/platform/docs/'],'tests'=>[],'scope'=>'docs/market'],
    ['name'=>'compliance-research','title'=>'平台合规与交易结构调研','category'=>'research','status'=>'inactive','mission'=>'研究平台交易、支付、发票、数据合规边界，输出可执行合规清单。','outputs'=>['material/platform/docs/SECURITY-COMPLIANCE.md','material/platform/docs/RISK-REGISTER.md'],'tests'=>[],'scope'=>'docs/compliance'],
    ['name'=>'supply-auditor','title'=>'供应链缺口审计','category'=>'audit','status'=>'inactive','mission'=>'审计供应链、采购、库存、报价链路的功能缺口。','outputs'=>['material/platform/docs/ARCHITECTURE-AUDIT.md'],'tests'=>[],'scope'=>'audit/supply'],
    ['name'=>'test-architect','title'=>'供应链测试规划','category'=>'quality','status'=>'inactive','mission'=>'设计供应链域测试矩阵、验收标准与回归路径。','outputs'=>['material/platform/docs/TEST-MATRIX.md'],'tests'=>['material/platform/bin/verify.php'],'scope'=>'tests/supply'],
    ['name'=>'payment-dev','title'=>'支付系统支付/对账模块','category'=>'dev','status'=>'inactive','mission'=>'实现支付、结算、对账与资金语义的持久化能力。','outputs'=>['material/platform/docs/PAYMENT-SCHEME.md','material/platform/docs/PAYMENT-HARDENING.md'],'tests'=>['material/platform/tests/payment-callback.php','material/platform/tests/payment-refund-approval.php','material/platform/tests/payment-hardening.php'],'scope'=>'app/Data/Payment*,app/Repository/PdoPayment*,tests/payment-*'],
    ['name'=>'logistics-dev','title'=>'物流轨迹与 SLA 模块','category'=>'dev','status'=>'inactive','mission'=>'实现物流轨迹、承运商、签收与 SLA 能力。','outputs'=>[],'tests'=>[],'scope'=>'app/Data/*Logistics*,app/Repository/*Shipment*'],
    ['name'=>'project-task-dev','title'=>'项目与任务管理系统模块','category'=>'dev','status'=>'inactive','mission'=>'实现项目、任务、依赖、里程碑与任务日志。','outputs'=>[],'tests'=>['material/platform/tests/task-management.php'],'scope'=>'app/Data/*Task*,app/Repository/PdoTask*'],
    ['name'=>'pricing-dev','title'=>'价格管理系统模块','category'=>'dev','status'=>'running','mission'=>'维护量价阶梯、报价、折扣、毛利与价格实验。','outputs'=>['material/platform/docs/PRICING-SYSTEM.md'],'tests'=>['material/platform/tests/pricing-engine.php'],'scope'=>'app/Data/PricingEngine.php,docs/PRICING-SYSTEM.md'],
    ['name'=>'warehouse-dev','title'=>'分布式仓库分配模块','category'=>'dev','status'=>'inactive','mission'=>'实现多仓分配、库存预占、调拨与仓库优先级。','outputs'=>[],'tests'=>['material/platform/tests/warehouse-allocator.php'],'scope'=>'app/Data/*Warehouse*,app/Repository/*Inventory*'],
    ['name'=>'credit-dev','title'=>'信用账期与 AR 账龄引擎','category'=>'dev','status'=>'inactive','mission'=>'实现信用评分、账期、AR 账龄、逾期与额度冻结。','outputs'=>[],'tests'=>['material/platform/tests/credit-terms.php'],'scope'=>'app/Data/CreditTermsEngine.php,app/Repository/PdoCredit*'],
    ['name'=>'aftersales-dev','title'=>'履约售后 RMA 引擎','category'=>'dev','status'=>'inactive','mission'=>'实现 RMA、退款、换货、责任归属与售后状态机。','outputs'=>[],'tests'=>['material/platform/tests/refund-engine.php'],'scope'=>'app/Data/AfterSalesService.php,app/Data/RefundEngine.php'],
    ['name'=>'finance-dev','title'=>'复式总账与财务报表引擎','category'=>'dev','status'=>'inactive','mission'=>'实现复式记账、试算平衡、财务报表与关账。','outputs'=>['material/platform/docs/PAYMENT-SCHEME.md'],'tests'=>['material/platform/tests/financial-statements.php','material/platform/tests/ledger-posting.php'],'scope'=>'app/Data/GeneralLedger.php,app/Data/FinancialStatementsEngine.php,app/Repository/PdoLedgerRepository.php'],
    ['name'=>'inventory-cost-dev','title'=>'库存计价 FIFO/加权平均','category'=>'dev','status'=>'inactive','mission'=>'实现库存成本层、FIFO/加权平均、成本调整与结转。','outputs'=>[],'tests'=>[],'scope'=>'app/Data/InventoryValuation.php'],
    ['name'=>'invoice-tax-dev','title'=>'发票税务引擎','category'=>'dev','status'=>'inactive','mission'=>'实现发票、税额、红冲与税务合规校验。','outputs'=>[],'tests'=>[],'scope'=>'app/Data/InvoiceTaxEngine.php'],
    ['name'=>'search-export-dev','title'=>'企业搜索索引导出器','category'=>'dev','status'=>'inactive','mission'=>'实现搜索索引、导出、批量重建与检索质量评测。','outputs'=>['material/platform/docs/SEARCH-OPTIMIZATION-2000.md'],'tests'=>['material/platform/tests/search-index-persistence.php','material/platform/tests/search-optimization-2000.php'],'scope'=>'app/Data/Search*,app/Repository/PdoSearch*'],
    ['name'=>'rfq-dev','title'=>'采购 RFQ 询价引擎','category'=>'dev','status'=>'inactive','mission'=>'实现询价、比价、报价单、授标与合同衔接。','outputs'=>[],'tests'=>[],'scope'=>'app/Data/RfqEngine.php'],
    ['name'=>'tiering-dev','title'=>'买卖家分层权益引擎','category'=>'dev','status'=>'inactive','mission'=>'实现买家/卖家分层、权益、成长与差异化服务。','outputs'=>[],'tests'=>[],'scope'=>'app/Data/PartyTiering.php'],
    ['name'=>'supplier-dev','title'=>'供应商准入资格引擎','category'=>'dev','status'=>'inactive','mission'=>'实现供应商准入、资质、评分、风险与淘汰。','outputs'=>[],'tests'=>[],'scope'=>'app/Data/SupplierQualification.php'],
    ['name'=>'buyer-seller-research','title'=>'买家卖家服务市场调研','category'=>'research','status'=>'inactive','mission'=>'研究买家/卖家服务市场、需求分层与服务包设计。','outputs'=>[],'tests'=>[],'scope'=>'docs/research'],
    ['name'=>'merchant-enterprise-research','title'=>'商家企业服务市场调研','category'=>'research','status'=>'inactive','mission'=>'研究商家/企业采购数字化服务与商业模式。','outputs'=>[],'tests'=>[],'scope'=>'docs/research'],
    ['name'=>'arch-auditor','title'=>'代码架构全面审计','category'=>'audit','status'=>'inactive','mission'=>'审计分层、可达性、路由鉴权、可靠性与技术债。','outputs'=>['material/platform/docs/ARCHITECTURE-AUDIT.md'],'tests'=>[],'scope'=>'audit/architecture'],
    ['name'=>'db-auditor','title'=>'数据库结构全面审计','category'=>'audit','status'=>'inactive','mission'=>'审计表/索引/约束/迁移/删除风险与数据一致性。','outputs'=>['material/platform/docs/DATABASE-AUDIT.md'],'tests'=>['material/platform/tests/db-live.php'],'scope'=>'audit/database'],
    ['name'=>'biz-auditor','title'=>'商业模型全面审计','category'=>'audit','status'=>'inactive','mission'=>'审计交易、结算、收费、增长与商业闭环缺口。','outputs'=>['material/platform/docs/BUSINESS-MODEL-AUDIT.md'],'tests'=>[],'scope'=>'audit/business'],
    ['name'=>'payment-architect','title'=>'支付体系方案推演','category'=>'research','status'=>'inactive','mission'=>'推演支付方式、分账、结算、退款、对账与状态机。','outputs'=>['material/platform/docs/PAYMENT-SCHEME.md','material/platform/docs/PAYMENT-SECURITY-REVIEW.md'],'tests'=>[],'scope'=>'docs/payment'],
    ['name'=>'payment-security','title'=>'支付安全与对账审计','category'=>'audit','status'=>'inactive','mission'=>'审计支付回调、退款、清结算、对账与合规边界。','outputs'=>['material/platform/docs/PAYMENT-SECURITY-REVIEW.md'],'tests'=>['material/platform/tests/payment-callback.php'],'scope'=>'audit/payment'],
    ['name'=>'db-schema-agent','title'=>'Schema/约束域 Agent','category'=>'dev','status'=>'inactive','mission'=>'维护数据库 schema 发现台账、约束、索引与删除风险登记。','outputs'=>['material/platform/docs/DB-AGENT-SCHEMA.md','material/platform/database/059_schema_constraint_hardening.sql'],'tests'=>['material/platform/tests/db-capability.php','material/platform/tests/db-live.php'],'scope'=>'database/,app/Data/DatabaseMetadata.php'],
    ['name'=>'db-query-agent','title'=>'查询/索引/搜索 Agent','category'=>'dev','status'=>'inactive','mission'=>'优化查询、索引、分页、搜索召回与排序。','outputs'=>['material/platform/docs/DB-AGENT-QUERY.md','material/platform/docs/SEARCH-OPTIMIZATION-2000.md'],'tests'=>['material/platform/tests/search-query-parser.php','material/platform/tests/search-repository.php','material/platform/tests/comment-pagination-5000.php'],'scope'=>'app/Data/Search*,app/Repository/PdoSearch*,app/Repository/PdoCommentRepository.php'],
    ['name'=>'db-external-agent','title'=>'外部数据库目录/集成 Agent','category'=>'research','status'=>'inactive','mission'=>'盘点外部 SQL dump 并给出只读映射、影子库和导入门禁。','outputs'=>['material/platform/docs/DB-AGENT-EXTERNAL.md'],'tests'=>[],'scope'=>'docs/external-data'],
    ['name'=>'db-lifecycle-agent','title'=>'数据生命周期/租户安全 Agent','category'=>'audit','status'=>'inactive','mission'=>'审计租户隔离、软删、审计列、保留与归档。','outputs'=>['material/platform/docs/DB-AGENT-LIFECYCLE.md'],'tests'=>[],'scope'=>'audit/lifecycle'],
    ['name'=>'douyin-research','title'=>'抖音互动与网站优化研究 Agent','category'=>'research','status'=>'inactive','mission'=>'研究互动产品、网站全站优化，输出大规模优化矩阵与落地钩子。','outputs'=>['material/platform/docs/SOCIAL-INTERACTION-RESEARCH.md','material/platform/docs/WEBSITE-OPTIMIZATION-50000.md','material/platform/docs/SEARCH-OPTIMIZATION-2000.md'],'tests'=>['material/platform/tests/website-optimization-50000.php'],'scope'=>'docs/research'],
];
if (count($agents) !== 30) { fwrite(STDERR, 'expected 30 agents, got ' . count($agents) . PHP_EOL); exit(1); }
$root = dirname(__DIR__);
$repoRoot = dirname($root, 2);
$agentDir = $root . '/docs/agents';
if (!is_dir($agentDir) && !mkdir($agentDir, 0777, true)) { fwrite(STDERR, "cannot create {$agentDir}\n"); exit(1); }
$basePrompt = "你是 %s（%s），负责：%s。开始前读取 `material/platform/docs/agents/%s.md` 与 `material/platform/config/agent-team.json`；只修改你的 scope_hint，不执行任何数据库删除；以测试/代码/文档证据交付，完成后回传路径与验证结果。";
$launch = 0;
foreach ($agents as &$agent) {
    $agent['capsule'] = 'material/platform/docs/agents/' . $agent['name'] . '.md';
    $capsuleAbs = $root . '/docs/agents/' . $agent['name'] . '.md';
    $agent['model'] = ['provider' => 'deepseek-account', 'model' => 'deepseek-flash', 'reasoning_effort' => 'high'];
    $agent['auto_load'] = true;
    $agent['spawn_prompt'] = sprintf($basePrompt, $agent['name'], $agent['title'], $agent['mission'], $agent['name']);
    $launch++;
    $lines = [];
    $lines[] = '# Agent Context Capsule: ' . $agent['name'];
    $lines[] = '';
    $lines[] = '> 保存时间：' . date('c') . ' Asia/Shanghai';
    $lines[] = '> 类型：可执行上下文胶囊（不是原始隐藏推理记录）';
    $lines[] = '';
    $lines[] = '## 身份';
    $lines[] = '';
    $lines[] = '| 字段 | 值 |';
    $lines[] = '|---|---|';
    $lines[] = '| name | `' . $agent['name'] . '` |';
    $lines[] = '| title | ' . $agent['title'] . ' |';
    $lines[] = '| category | ' . $agent['category'] . ' |';
    $lines[] = '| last_known_status | ' . $agent['status'] . ' |';
    $lines[] = '| model | deepseek-account / deepseek-flash / high |';
    $lines[] = '| auto_load | true |';
    $lines[] = '';
    $lines[] = '## 使命';
    $lines[] = '';
    $lines[] = $agent['mission'];
    $lines[] = '';
    $lines[] = '## 持久产物';
    $lines[] = '';
    if ($agent['outputs'] === []) { $lines[] = '- 暂无已核验的独立产物；启动后先审计现状。'; }
    foreach ($agent['outputs'] as $o) { if (is_file($repoRoot . '/' . $o) || is_dir($repoRoot . '/' . $o)) { $lines[] = '- `' . $o . '`'; } }
    $lines[] = '';
    $lines[] = '## 验证入口';
    $lines[] = '';
    if ($agent['tests'] === []) { $lines[] = '- 启动后先运行相关现有测试；不得以未验证状态宣告完成。'; }
    foreach ($agent['tests'] as $t) { if (is_file($repoRoot . '/' . $t)) { $lines[] = '- `' . $t . '`'; } }
    $lines[] = '';
    $lines[] = '## 文件边界';
    $lines[] = '';
    $lines[] = '```text';
    $lines[] = $agent['scope'];
    $lines[] = '```';
    $lines[] = '';
    $lines[] = '## 启动提示词';
    $lines[] = '';
    $lines[] = '```text';
    $lines[] = $agent['spawn_prompt'];
    $lines[] = '```';
    $lines[] = '';
    $lines[] = '## 交接约束';
    $lines[] = '';
    $lines[] = '- 禁止 `DELETE / TRUNCATE / DROP / ALTER ... DROP`；删除必须人工确认。';
    $lines[] = '- 先读现状，后改代码；每个结论附文件或测试证据。';
    $lines[] = '- 不覆盖其他 Agent 声明的写范围；共享文件由 Lead 合并。';
    $lines[] = '- 完成后输出：修改文件、测试结果、未完成项、风险。';
    $lines[] = '';
    file_put_contents($capsuleAbs, implode(PHP_EOL, $lines) . PHP_EOL);
}
unset($agent);
$registry = [
    'schema' => 1,
    'saved_at' => date('c'),
    'timezone' => 'Asia/Shanghai',
    'workspace' => 'E:/patent-sys',
    'project' => '格物致知 material platform',
    'default_model' => ['provider' => 'deepseek-account', 'model' => 'deepseek-flash', 'reasoning_effort' => 'high'],
    'auto_load' => true,
    'functions' => ['read','write','edit','glob','grep','pwsh','subagent','subagent_fork','workflow','web_search','web_fetch','create_goal','schedule_create','team_task_create','plugin_manager','cordis_inspect_list','cordis_inspect_query'],
    'launch_policy' => [
        'trigger' => '每次新的开发/优化任务开始时，或用户说“启动所有智能体”',
        'root_only' => true,
        'child_must_not_spawn' => true,
        'waves' => 6,
        'wait_for_children' => true,
        'before_spawn' => '运行 php material/platform/bin/agent-team-boot.php --validate',
        'after_spawn' => '按 agent-team-boot 的计划分配任务，收集结果后统一验证',
    ],
    'safety' => [
        'database_delete_requires_human' => true,
        'no_destructive_sql' => true,
        'no_raw_secret_in_registry' => true,
    ],
    'agents' => $agents,
];
file_put_contents($root . '/config/agent-team.json', json_encode($registry, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
$md = ['# Agent Team Registry', '', '保存时间：' . date('c') . ' Asia/Shanghai', '', '## 自动加载策略', '', '根 Agent 在新开发任务开始时执行：', '', '```text', 'php material/platform/bin/agent-team-boot.php --validate', 'php material/platform/bin/agent-team-boot.php --plan', '```', '', '按 `launch_policy.waves` 分批 spawn；子 Agent 不得再次 spawn 整个团队。', '', '## 花名册', '', '| Agent | 领域 | 状态 | 胶囊 |', '|---|---|---|---|'];
foreach ($agents as $a) { $md[] = '| `' . $a['name'] . '` | ' . $a['title'] . ' | ' . $a['status'] . ' | `' . $a['capsule'] . '` |'; }
file_put_contents($root . '/docs/AGENT-TEAM-REGISTRY.md', implode(PHP_EOL, $md) . PHP_EOL);
echo json_encode(['agents' => count($agents), 'config' => 'material/platform/config/agent-team.json', 'registry_doc' => 'material/platform/docs/AGENT-TEAM-REGISTRY.md', 'capsules' => $agentDir], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
