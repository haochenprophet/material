<?php
declare(strict_types=1);

/**
 * 跨分片 SQL 静态检查（只读 CI 守卫）：
 * 扫描 app/、views/、bin/ 下的 SQL 字面量，拦截跨库 JOIN 与 XA 事务。
 *
 * 用法：
 *   php platform/bin/check-cross-shard-sql.php            # 人类可读
 *   php platform/bin/check-cross-shard-sql.php --json     # CI 输出
 * 退出码：0 = 无违规；1 = 有违规。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv, true);
$dirs = [APP_PATH, VIEW_PATH, PLATFORM_PATH . '/bin'];
$violations = [];
$scanned = 0;
$plan = new CrossShardJoinPlan();
// 规则定义 / 能力检查样例 / 本守卫自身包含示例 SQL 与正则文本，跳过避免自证违规
$skipFiles = [
    'app/Data/CrossShardJoinPlan.php',
    'app/Data/DatabaseMetadata.php',
    'bin/db-capability-worker.php',
    'bin/check-cross-shard-sql.php',
];

foreach ($dirs as $dir) {
    if (!is_dir($dir)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $rel = str_replace('\\', '/', str_replace(PLATFORM_PATH . '/', '', $file->getPathname()));
        if (in_array($rel, $skipFiles, true)) {
            continue;
        }
        $scanned++;
        $code = (string) file_get_contents($file->getPathname());
        if (preg_match_all('/[\'"]([^\'"]*(?:SELECT|JOIN|XA\s+START|XA\s+COMMIT)[^\'"]*)[\'"]/i', $code, $m)) {
            foreach ($m[1] as $sql) {
                if ($sql !== '' && ($sql[0] === '/' || $sql[0] === '#' || str_contains($sql, '\\b') || str_contains($sql, '\\s'))) {
                    continue; // 正则/注释而非真实 SQL
                }
                $r = $plan->inspectSql($sql);
                if ($r['blocked']) {
                    $violations[] = [
                        'file' => $rel,
                        'sql' => mb_substr(preg_replace('/\s+/', ' ', $sql) ?? $sql, 0, 120),
                        'reasons' => $r['reasons'],
                    ];
                }
            }
        }
    }
}

if ($json) {
    echo json_encode(['scanned' => $scanned, 'violations' => count($violations), 'items' => $violations], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit($violations === [] ? 0 : 1);
}

echo 'cross-shard SQL guard' . PHP_EOL;
echo 'scanned=' . $scanned . '  violations=' . count($violations) . PHP_EOL;
foreach (array_slice($violations, 0, 20) as $v) {
    echo '  - ' . $v['file'] . ' :: ' . $v['sql'] . PHP_EOL;
    echo '    原因：' . implode('；', $v['reasons']) . PHP_EOL;
}
if ($violations === []) {
    echo 'OK: 未发现跨库 JOIN / XA 事务' . PHP_EOL;
}
exit($violations === [] ? 0 : 1);
