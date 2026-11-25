<?php
declare(strict_types=1);

/**
 * 生成全功能物料管理平台的 10,000 功能目录 + 20,000 开发任务。
 * 输出：
 *   docs/FUNCTION-CATALOG-10000.md
 *   docs/DEV-TASK-QUEUE-20000.md
 * 用法：php platform/bin/build-supply-chain-program.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$modules = [
    ['供需与需求', 1000, 'P0', '采购/买家/计划', ['需求', '询价', '报价', '供需匹配', '替代料', '缺口', '预测', '分配', '合同', '交期']],
    ['买家与客户', 600, 'P1', '买家/客户经理', ['买家档案', '联系人', '商机', '报价单', '订单', '信用', '收货地址', '偏好', '投诉', '复购']],
    ['卖家与供应商', 700, 'P1', '卖家/采购/供应商管理员', ['供应商档案', '准入', '资质', '报价', '产能', '交付', '绩效', '结算', '协议', '风险']],
    ['物料主数据', 1000, 'P0', '物料工程师/研发', ['物料', '料号', '品牌', '封装', '参数', '替代料', '生命周期', '合规', '图片', '数据质量']],
    ['项目与 BOM', 900, 'P0', '项目经理/研发', ['项目', 'BOM', 'BOM 行', '版本', '变更', '借用料', '成本', '交付物', '里程碑', '归档']],
    ['NPI / IPD', 350, 'P1', '产品经理/研发/工程', ['NPI 阶段', 'IPD 门禁', '概念', '计划', '开发', '验证', '发布', '转产', '风险', '评审']],
    ['工程与研发物料', 450, 'P1', '研发/工程', ['选型', '打样', '样品', '工程变更', '验证', '封样', '承认书', '替代验证', '测试', '研发领料']],
    ['工厂与生产', 700, 'P2', '生产/计划/工程', ['生产订单', '工单', '工序', '排产', '上料', '下料', '报工', '在制', '返工', '完工']],
    ['品质与检验', 650, 'P2', '品质/IQC/FQC', ['IQC', 'IPQC', 'FQC', 'OQC', '抽样', '检验项', '不良', '让步', '追溯', '客诉']],
    ['仓储与库存', 700, 'P0', '仓库/计划', ['入库', '出库', '库位', '批次', '库存', '预留', '调拨', '盘点', '报废', '周转']],
    ['采购与供应链', 600, 'P1', '采购/供应链', ['请购', '采购单', '到货', '对账', '供应商交期', '安全库存', 'MRP', '补货', '委外', '物流']],
    ['成本与财务', 500, 'P2', '财务/成本会计', ['标准成本', '实际成本', '差异', '费用', '分摊', '毛利', '预算', '核销', '发票', '结算']],
    ['订单与履约', 450, 'P1', '销售/履约/财务', ['订单', '付款', '发货', '签收', '退换', '开票', '对账', '履约', '风控', '售后']],
    ['项目时间线与协同', 350, 'P1', '项目经理/跨部门', ['事件', '里程碑', '依赖', '审批', '任务', '提醒', '会议', '文档', '风险', '复盘']],
    ['数据 / BI / 运维', 400, 'P3', '数据/运维/管理员', ['指标', '看板', '报表', '数据质量', '权限', '审计', '备份', '监控', '告警', '发布']],
    ['权限 / 安全 / 合规', 300, 'P2', '安全/管理员', ['角色', '权限', '数据隔离', '审计', '脱敏', '签名', '风控', '合规', '密钥', '登录']],
    ['集成 / API / 多端', 200, 'P3', '集成/前端/运维', ['API', 'Webhook', '导入', '导出', 'ERP', 'MES', 'WMS', '移动端', '车机', '大屏']],
    ['服务与售后', 150, 'P3', '客服/售后/商家', ['工单', 'SLA', '知识库', '退换', '维修', '客诉', '回访', '服务报告', '培训', '满意度']],
];
$sum = array_sum(array_column($modules, 1));
if ($sum !== 10000) { fwrite(STDERR, "功能总数错误：{$sum}\n"); exit(1); }

$actions = [
    '创建', '编辑', '查询', '列表', '导入', '导出', '审批', '关联', '分配', '预留',
    '核销', '盘点', '追溯', '预警', '统计', '归档', '权限控制', '批量操作', '时间线', '验收',
];
$roles = ['采购', '买家', '卖家', '供应商', '项目经理', '研发', '工程', '生产', '品质', '仓库', '财务', '运营', '管理员'];
$phaseOrder = ['P0', 'P1', 'P2', 'P3'];

$functions = [];
$tasks = [];
$fnNo = 0;
$taskNo = 0;
foreach ($modules as [$module, $count, $phase, $role, $objects]) {
    for ($i = 0; $i < $count; $i++) {
        $obj = $objects[$i % count($objects)];
        $action = $actions[intdiv($i, count($objects)) % count($actions)];
        $fnNo++;
        $fid = 'FN-' . str_pad((string) $fnNo, 5, '0', STR_PAD_LEFT);
        $functions[] = [
            'id' => $fid,
            'module' => $module,
            'phase' => $phase,
            'role' => $role,
            'object' => $obj,
            'action' => $action,
            'title' => $obj . ' · ' . $action,
        ];
        $backendId = 'DEV-' . str_pad((string) ++$taskNo, 5, '0', STR_PAD_LEFT);
        $tasks[] = [
            'id' => $backendId,
            'fn' => $fid,
            'module' => $module,
            'phase' => $phase,
            'kind' => '后端/数据',
            'title' => $fid . ' ' . $obj . '·' . $action . '：领域服务/仓储/迁移/单测',
            'dep' => '',
        ];
        $uiId = 'DEV-' . str_pad((string) ++$taskNo, 5, '0', STR_PAD_LEFT);
        $tasks[] = [
            'id' => $uiId,
            'fn' => $fid,
            'module' => $module,
            'phase' => $phase,
            'kind' => '前端/验收',
            'title' => $fid . ' ' . $obj . '·' . $action . '：页面/接口/交互/验收',
            'dep' => $backendId,
        ];
    }
}
if ($fnNo !== 10000 || $taskNo !== 20000) { fwrite(STDERR, "数量错误 fn={$fnNo} task={$taskNo}\n"); exit(1); }

$doneBackend = [];
$doneUi = [];
foreach ($tasks as &$t) {
    $t['status'] = in_array($t['id'], array_merge($doneBackend, $doneUi), true) ? 'DONE' : 'PENDING';
}
unset($t);

$fnFile = PLATFORM_PATH . '/docs/FUNCTION-CATALOG-10000.md';
$md = "# 全功能物料管理平台 · 10,000 功能目录\n\n";
$md .= "> 以物料为主线：供需/需求 → 买家/卖家/供应商 → 项目/NPI/IPD → 研发/工程 → 采购 → IQC/仓储 → 生产上料/下料 → 品质 → 成本/核销 → 交付/售后。\n";
$md .= "> 生成时间：2026-11-25；功能总数：10,000；任务队列见 `DEV-TASK-QUEUE-20000.md`。\n\n";
$md .= "| ID | 模块 | 阶段 | 角色 | 功能 |\n|---|---|---|---|---|\n";
foreach ($functions as $f) {
    $md .= '| ' . $f['id'] . ' | ' . $f['module'] . ' | ' . $f['phase'] . ' | ' . $f['role'] . ' | ' . $f['title'] . " |\n";
}
file_put_contents($fnFile, $md);

$taskFile = PLATFORM_PATH . '/docs/DEV-TASK-QUEUE-20000.md';
$doneCount = count(array_filter($tasks, static fn (array $t): bool => $t['status'] === 'DONE'));
$md = "# 全功能物料管理平台 · 20,000 代码开发任务队列\n\n";
$md .= "> 排程规则：P0 主数据/项目/库存 → P1 供需/采购/订单/NPI → P2 生产/品质/成本 → P3 BI/集成/多端。\n";
$md .= "> 每个功能拆为 2 个任务：后端领域/数据、前端/验收；总任务 20,000。\n";
$md .= "> 初始 DONE：{$doneCount}（已启动的基础骨架任务）；其余 PENDING。\n\n";
$md .= "| ID | 功能 | 模块 | 阶段 | 类型 | 依赖 | 状态 | 任务 |\n|---|---|---|---|---|---|---|---|\n";
foreach ($tasks as $t) {
    $md .= '| ' . $t['id'] . ' | ' . $t['fn'] . ' | ' . $t['module'] . ' | ' . $t['phase'] . ' | ' . $t['kind'] . ' | ' . $t['dep'] . ' | ' . $t['status'] . ' | ' . $t['title'] . " |\n";
}
file_put_contents($taskFile, $md);

echo "functions: {$fnNo}" . PHP_EOL;
echo "tasks: {$taskNo} / DONE: {$doneCount} / PENDING: " . ($taskNo - $doneCount) . PHP_EOL;
echo 'catalog: ' . $fnFile . PHP_EOL;
echo 'queue: ' . $taskFile . PHP_EOL;
