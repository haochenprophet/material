<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$path = PLATFORM_PATH . '/docs/AUTONOMOUS-TASK-BACKLOG.md';
$text = (string) file_get_contents($path);
if (str_contains($text, '| AUT-1000 |')) { echo "already_appended\n"; exit(0); }

$domains = [
    ['支付系统', ['支付网关','幂等回调','对账/差错','退款/部分退款','分账/结算','支付安全/PCI','沙箱/生产切换','Webhook 重试']],
    ['物流系统', ['运单/面单','承运商接口','轨迹/签收','时效/SLA','退换货物流','运费核算','多仓发货','物流异常']],
    ['财务系统', ['总账/凭证','AR/AP','发票/税务','利润表','现金流','结算对账','预算/费用','财务月结']],
    ['项目管理系统', ['NPI/IPD 阶段门','WBS/里程碑','资源/排期','风险/问题','变更管理','项目成本','项目盈利','项目复盘']],
    ['任务管理系统', ['任务拆解','指派/协作','依赖/阻塞','SLA/提醒','看板/视图','自动化规则','工时/绩效','通知中心']],
    ['价格管理系统', ['价格簿','客户/供应商价','阶梯价/MOQ','汇率/税','促销/返利','毛利/底线','审批/审计','价格同步']],
    ['分布式仓库管理系统', ['多仓/库位','批次/序列号','预留/分配','调拨/移库','盘点/差异','WMS 接口','仓储计费','分片/一致性']],
];
$types = ['开发','调研','学习'];
$rows = [];
$id = 300;
foreach ($domains as [$domain, $actions]) {
    for ($i = 1; $i <= 100; $i++) {
        $id++;
        $action = $actions[($i - 1) % count($actions)];
        $type = $types[($id - 1) % 3];
        $priority = $i <= 20 ? 'P0' : ($i <= 60 ? 'P1' : 'P2');
        $rows[] = sprintf('| AUT-%03d | %s | %s | %s | %s | 有验收/测试/文档 | PENDING |', $id, $domain, $type, $priority, $action);
    }
}
$text = (string) preg_replace('/# 自主优化任务 Backlog（\d+ 条）/u', '# 自主优化任务 Backlog（1,000 条）', $text, 1);
$text = (string) preg_replace('/^> 状态初始：.*$/mu', '> 状态初始：DONE 64 / PENDING 936。', $text, 1);
$text = rtrim($text) . PHP_EOL . implode(PHP_EOL, $rows) . PHP_EOL;
file_put_contents($path, $text);
echo "appended=" . count($rows) . " total=1000" . PHP_EOL;
