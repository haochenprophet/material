<?php
declare(strict_types=1);
/**
 * 笔电硬件 payload 只读校验器。
 *
 * 用法：
 *   php platform/bin/rnd-hardware-validate.php path/to/payload.json
 *   php platform/bin/rnd-hardware-validate.php --json path/to/payload.json
 *   cat payload.json | php platform/bin/rnd-hardware-validate.php -
 *
 * 退出码：0=6 门禁全通过；1=有阻断；2=参数/JSON 错误。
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
    fwrite(STDERR, "用法：php platform/bin/rnd-hardware-validate.php [--json] <payload.json|->\n");
    exit(2);
}
$raw = $source === '-' ? (string) stream_get_contents(STDIN) : @file_get_contents($source);
if ($raw === false || trim($raw) === '') {
    fwrite(STDERR, "无法读取 payload 或内容为空。\n");
    exit(2);
}
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    fwrite(STDERR, "payload 不是合法 JSON 对象。\n");
    exit(2);
}
$result = (new RndExcellenceEngine([]))->hardwareReadiness($payload);
if ($jsonOut) {
    echo json_encode([
        'ready' => $result['ready'],
        'complete' => $result['complete'],
        'total' => $result['total'],
        'gates' => $result['gates'],
        'blockers' => $result['blockers'],
        'warnings' => $result['warnings'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    echo 'Hardware gates: ' . $result['complete'] . '/' . $result['total'] . ' passed; ready=' . ($result['ready'] ? 'yes' : 'no') . PHP_EOL;
    foreach ($result['gates'] as $gate) {
        echo '  [' . ($gate['status'] ? 'PASS' : 'FAIL') . '] ' . $gate['key'] . ' — ' . $gate['detail'] . PHP_EOL;
    }
    foreach ($result['blockers'] as $blocker) {
        echo '  BLOCKER: ' . $blocker . PHP_EOL;
    }
    foreach ($result['warnings'] as $warning) {
        echo '  WARN: ' . $warning . PHP_EOL;
    }
}
exit($result['ready'] ? 0 : 1);
