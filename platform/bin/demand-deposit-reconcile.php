<?php
declare(strict_types=1);
/**
 * 保证金对账巡检：只读，不自动改数据。
 *   php platform/bin/demand-deposit-reconcile.php
 *   php platform/bin/demand-deposit-reconcile.php --json
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) { fwrite(STDERR, "数据库未配置\n"); exit(2); }
$json = in_array('--json', $argv, true);
$result = (new DemandDepositReconciliationService(Database::pdo()))->run();
if ($json) { echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL; }
else {
    echo '保证金对账 · checked=' . $result['checked'] . ' · findings=' . count($result['findings']) . PHP_EOL;
    foreach ($result['findings'] as $finding) {
        echo '  [' . $finding['code'] . '] ' . $finding['rfq_no'] . ' / supplier ' . $finding['supplier_id'] . ' · ' . $finding['message'] . PHP_EOL;
    }
    echo $result['clean'] ? 'RESULT: CLEAN' . PHP_EOL : 'RESULT: FINDINGS' . PHP_EOL;
}
exit($result['clean'] ? 0 : 1);
