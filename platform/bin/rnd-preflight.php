<?php
declare(strict_types=1);
/**
 * 研发预发离线校验统一入口。
 *
 * 用法：
 *   php platform/bin/rnd-preflight.php hardware [--json] payload.json
 *   php platform/bin/rnd-preflight.php finance  [--json] history-or-snapshot.json
 *   php platform/bin/rnd-preflight.php all      [--json] hardware.json finance.json
 *   cat payload.json | php platform/bin/rnd-preflight.php hardware -
 *
 * 退出码：0=通过；1=有阻断/WARN；2=参数或结构错误。
 * 只读：不连数据库、不写文件、不删除数据。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$args = array_slice($argv, 1);
$kind = '';
$jsonOut = false;
$humanOut = false;
$sources = [];
foreach ($args as $arg) {
    if ($arg === '--json') {
        $jsonOut = true;
        continue;
    }
    if ($arg === '--human') {
        $humanOut = true;
        continue;
    }
    if ($kind === '') {
        $kind = $arg;
        continue;
    }
    if ($arg === '-') {
        $sources[] = '-';
        continue;
    }
    $sources[] = $arg;
}
$needSources = $kind === 'all' ? 2 : 1;
if (!in_array($kind, ['hardware', 'finance', 'all'], true) || count($sources) !== $needSources) {
    fwrite(STDERR, "用法：php platform/bin/rnd-preflight.php <hardware|finance|all> [--json] <file|-> [finance-file]\n");
    exit(2);
}
$readJson = static function (string $path): array {
    $raw = $path === '-' ? (string) stream_get_contents(STDIN) : @file_get_contents($path);
    if ($raw === false || trim($raw) === '') {
        fwrite(STDERR, "无法读取输入或内容为空：" . $path . PHP_EOL);
        exit(2);
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        fwrite(STDERR, "输入不是合法 JSON 对象：" . $path . PHP_EOL);
        exit(2);
    }
    return $decoded;
};
$runHardware = static function (array $input): array {
    $result = (new RndExcellenceEngine([]))->hardwareReadiness($input);
    return [
        'ok' => $result['ready'] === true,
        'complete' => $result['complete'],
        'total' => $result['total'],
        'gates' => $result['gates'],
        'blockers' => $result['blockers'],
        'warnings' => $result['warnings'],
    ];
};
$runFinance = static function (array $input): array {
    $history = isset($input['history']) && is_array($input['history'])
        ? array_values(array_filter($input['history'], static fn (mixed $row): bool => is_array($row)))
        : [$input];
    if ($history === []) {
        fwrite(STDERR, "history 为空。\n");
        exit(2);
    }
    foreach ($history as $index => $row) {
        foreach (['budget', 'committed', 'spent', 'forecast', 'unit_cost', 'price'] as $numericKey) {
            if (array_key_exists($numericKey, $row) && (!is_numeric($row[$numericKey]) || (float) $row[$numericKey] < 0)) {
                fwrite(STDERR, 'history[' . $index . '].' . $numericKey . " 必须为非负数字。\n");
                exit(2);
            }
        }
        if (array_key_exists('volume', $row) && (!is_numeric($row['volume']) || (int) $row['volume'] < 0)) {
            fwrite(STDERR, 'history[' . $index . "].volume 必须为非负数字。\n");
            exit(2);
        }
    }
    $summary = (new RndFunctionMatrixEngine([]))->financeSummary($history[0]);
    $consistency = RndFunctionMatrixPageData::financeConsistency($history);
    $trend = RndFunctionMatrixPageData::financeTrendFromHistory($history);
    return [
        'ok' => $summary['blockers'] === [] && $consistency['ok'] === true,
        'snapshots' => count($history),
        'summary' => $summary,
        'consistency' => $consistency,
        'trend' => $trend,
    ];
};

$payloads = [];
if ($kind === 'hardware') {
    $payloads['hardware'] = $runHardware($readJson($sources[0]));
} elseif ($kind === 'finance') {
    $payloads['finance'] = $runFinance($readJson($sources[0]));
} else {
    $payloads['hardware'] = $runHardware($readJson($sources[0]));
    $payloads['finance'] = $runFinance($readJson($sources[1]));
}
$ok = true;
foreach ($payloads as $payload) {
    $ok = $ok && ($payload['ok'] ?? false) === true;
}
$output = array_merge(['kind' => $kind, 'ok' => $ok], $payloads);
if ($jsonOut) {
    echo json_encode($output, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} elseif ($humanOut) {
    $parts = ['preflight ' . $kind . ': ' . ($ok ? 'PASS' : 'FAIL')];
    if (isset($payloads['hardware'])) {
        $parts[] = 'hardware ' . $payloads['hardware']['complete'] . '/' . $payloads['hardware']['total']
            . ' blockers=' . count($payloads['hardware']['blockers']);
    }
    if (isset($payloads['finance'])) {
        $parts[] = 'finance ' . $payloads['finance']['summary']['status']
            . ' alerts=' . count($payloads['finance']['summary']['alerts'])
            . ' consistency=' . count($payloads['finance']['consistency']['warnings']);
    }
    echo implode(' | ', $parts) . PHP_EOL;
} else {
    echo 'preflight ' . $kind . ': ok=' . ($ok ? 'yes' : 'no') . PHP_EOL;
    if (isset($payloads['hardware'])) {
        echo '  hardware gates ' . $payloads['hardware']['complete'] . '/' . $payloads['hardware']['total'] . PHP_EOL;
        foreach ($payloads['hardware']['blockers'] as $blocker) {
            echo '  BLOCKER: ' . $blocker . PHP_EOL;
        }
    }
    if (isset($payloads['finance'])) {
        echo '  finance status=' . $payloads['finance']['summary']['status']
            . ' snapshots=' . $payloads['finance']['snapshots']
            . ' trend=' . $payloads['finance']['trend']['direction'] . PHP_EOL;
        foreach ($payloads['finance']['consistency']['warnings'] as $warning) {
            echo '  CONSISTENCY: ' . $warning . PHP_EOL;
        }
    }
}
exit($ok ? 0 : 1);
