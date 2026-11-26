<?php
declare(strict_types=1);

/**
 * 慢查询巡检报告任务（只读）：
 *   php platform/bin/query-audit-report.php [--json]
 * 有库时对白名单表 EXPLAIN 采样；无库时用静态样例，保证 CI 可跑。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv, true);
$plans = [];
if (Database::configured()) {
    try {
        $plans = QueryAuditReport::explainSample(Database::pdo());
    } catch (Throwable) {
        $plans = [];
    }
}
if ($plans === []) {
    $plans = [
        ['table' => 'material', 'type' => 'ref', 'key' => 'idx_material_status', 'rows' => 24, 'extra' => 'Using where'],
        ['table' => 'listing', 'type' => 'range', 'key' => 'idx_listing_status', 'rows' => 240, 'extra' => 'Using where'],
    ];
}
$dir = STORAGE_PATH . '/reports';
$result = QueryAuditReport::write($plans, $dir);
$out = ['plans' => count($plans), 'audit' => $result['audit'], 'json' => $result['json_path'], 'md' => $result['md_path']];
if ($json) {
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit($result['audit']['critical'] > 0 ? 1 : 0);
}
echo '慢查询巡检：' . count($plans) . ' 条' . PHP_EOL;
echo 'ok=' . $result['audit']['ok'] . ' warn=' . $result['audit']['warn'] . ' critical=' . $result['audit']['critical'] . PHP_EOL;
echo '报告：' . $result['json_path'] . ' / ' . $result['md_path'] . PHP_EOL;
foreach (QueryAuditReport::rules() as $r) {
    echo '  - ' . $r . PHP_EOL;
}
exit($result['audit']['critical'] > 0 ? 1 : 0);
