<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$modules = [
    'payment-reconciliation' => '支付对账',
    'shipment-tracker' => '物流轨迹',
    'project-task-board' => '项目/任务',
    'pricing-engine' => '价格',
    'warehouse-allocator' => '仓库分配',
    'credit-terms-engine' => '信用/账期',
    'after-sales-service' => '售后/RMA',
    'general-ledger' => '复式总账',
    'inventory-valuation' => '库存计价',
    'invoice-tax-engine' => '发票税务',
    'enterprise-search-indexer' => '搜索索引导出',
    'party-scale' => '规模底座（分片/角色/容量）',
    'enterprise-360' => '企业360/KYC/访问策略',
    'material-scale-ops' => '物料分区/导入/去重/质量',
    'search-sync' => '搜索文档与索引同步',
    'party-invitation' => '成员邀请/KYC服务',
    'material-quality' => '物料质量与导入会话',
    'search-scale' => '搜索分面/建议/bulk',
    'scale-infra' => '哈希环/游标/订单分片/脱敏/SLO',
    'party-activation' => '邀请→角色开通编排',
    'wave3-ops' => '分区计划/搜索同步/降级/RFQ/预占/工作台/导出/告警',
    'wave4-workbench' => '工作台KPI/视口预算/去重复核/导入流水线',
    'wave4-scale' => 'bulk发送/埋点/RFQ读模型/预占释放/慢查询/恢复演练',
];
$failed = 0;
$ran = 0;
foreach ($modules as $file => $label) {
    $test = PLATFORM_PATH . '/tests/' . $file . '.php';
    if (!is_file($test)) { echo 'SKIP  ' . $label . '（未交付）' . PHP_EOL; continue; }
    $ran++;
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($test) . ' 2>&1';
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    $last = '';
    foreach (array_reverse($out) as $line) { if (str_contains($line, '结果：')) { $last = trim($line); break; } }
    echo ($code === 0 ? 'PASS  ' : 'FAIL  ') . $label . ' · ' . ($last !== '' ? $last : 'no result') . PHP_EOL;
    if ($code !== 0) { $failed++; }
}
echo PHP_EOL . 'ran=' . $ran . ' failed=' . $failed . PHP_EOL;
exit($failed === 0 ? 0 : 1);
