<?php
declare(strict_types=1);
/**
 * 研发财务快照只读校验器。
 *
 * 用法：
 *   php platform/bin/rnd-finance-validate.php snapshot.json
 *   php platform/bin/rnd-finance-validate.php --json snapshot-or-history.json
 *   cat finance.json | php platform/bin/rnd-finance-validate.php -
 *
 * 输入：单个快照对象，或 {"history":[最新, ..., 最旧]}。
 * 退出码：0=无阻断且一致性 ok；1=有阻断或一致性 WARN；2=参数/JSON/结构错误。
 * 只读：不连数据库、不写文件、不删除数据。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$args = array_slice($argv, 1);
$jsonOut = false;
$source = '';
foreach ($args as $arg) {
    if ($arg === '--json') {
        $jsonOut = true;
        continue;
    }
    if ($source === '') {
        $source = $arg;
    }
}
if ($source === '') {
    fwrite(STDERR, "用法：php platform/bin/rnd-finance-validate.php [--json] <snapshot.json|->\n");
    exit(2);
}
$raw = $source === '-' ? (string) stream_get_contents(STDIN) : @file_get_contents($source);
if ($raw === false || trim($raw) === '') {
    fwrite(STDERR, "无法读取输入或内容为空。\n");
    exit(2);
}
$input = json_decode($raw, true);
if (!is_array($input)) {
    fwrite(STDERR, "输入不是合法 JSON 对象。\n");
    exit(2);
}
$history = [];
if (isset($input['history']) && is_array($input['history'])) {
    $history = array_values(array_filter($input['history'], static fn (mixed $row): bool => is_array($row)));
    if ($history === []) {
        fwrite(STDERR, "history 为空。\n");
        exit(2);
    }
} else {
    $history = [$input];
}
foreach ($history as $index => $row) {
    foreach (['budget', 'committed', 'spent', 'forecast', 'unit_cost', 'price'] as $numericKey) {
        if (isset($row[$numericKey]) && !is_numeric($row[$numericKey])) {
            fwrite(STDERR, 'history[' . $index . '].' . $numericKey . " 必须为数字。\n");
            exit(2);
        }
        if (isset($row[$numericKey]) && (float) $row[$numericKey] < 0) {
            fwrite(STDERR, 'history[' . $index . '].' . $numericKey . " 不能为负。\n");
            exit(2);
        }
    }
    if (isset($row['volume']) && ((int) $row['volume'] < 0)) {
        fwrite(STDERR, 'history[' . $index . "].volume 不能为负。\n");
        exit(2);
    }
}
$latest = $history[0];
$summary = (new RndFunctionMatrixEngine([]))->financeSummary($latest);
$consistency = RndFunctionMatrixPageData::financeConsistency($history);
$trend = RndFunctionMatrixPageData::financeTrendFromHistory($history);
$ok = $summary['blockers'] === [] && $consistency['ok'] === true;
if ($jsonOut) {
    echo json_encode([
        'ok' => $ok,
        'summary' => $summary,
        'consistency' => $consistency,
        'trend' => $trend,
        'snapshots' => count($history),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    echo 'Finance snapshots: ' . count($history) . '; status=' . $summary['status'] . '; ok=' . ($ok ? 'yes' : 'no') . PHP_EOL;
    echo '  budget=' . $summary['budget'] . ' spent=' . $summary['spent'] . ' forecast=' . $summary['forecast'] . ' margin=' . number_format($summary['margin_pct'], 1) . '%' . PHP_EOL;
    echo '  trend=' . $trend['direction'] . ' forecastΔ=' . $trend['forecast_delta'] . PHP_EOL;
    foreach ($summary['alerts'] as $alert) {
        echo '  [' . $alert['severity'] . '] ' . $alert['code'] . ': ' . $alert['message'] . PHP_EOL;
    }
    foreach ($consistency['warnings'] as $warning) {
        echo '  CONSISTENCY: ' . $warning . PHP_EOL;
    }
}
exit($ok ? 0 : 1);
