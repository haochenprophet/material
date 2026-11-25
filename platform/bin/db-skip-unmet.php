<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$ten = PLATFORM_PATH . '/docs/DB-OPTIMIZATION-QUEUE-10000.md';
$v1 = PLATFORM_PATH . '/docs/DB-OPTIMIZATION-TASK-QUEUE-50000.md';
$report = PLATFORM_PATH . '/docs/DB-OPTIMIZATION-FINAL-STATUS.md';

function rewrite_header(string $text, string $label, int $done, int $skipped, int $pending): string
{
    $line = '> 状态：DONE ' . $done . ' / SKIPPED ' . $skipped . ' / PENDING ' . $pending . '。' . $label;
    return (string) preg_replace('/^> 状态[：:].*$/mu', $line, $text, 1);
}

// 10k: PLAN 任务属于容量/分片/读写分离方案，目标未达成，直接跳过；AUDIT 已完成。
$text = (string) file_get_contents($ten);
$lines = preg_split('/\r\n|\r|\n/', $text);
$done = 0; $skipped = 0; $pending = 0;
$new = [];
foreach ($lines as $line) {
    if (preg_match('/^\|\s*DB1-\d{5}\s*\|[^|]*\|[^|]*\|[^|]*\|\s*PLAN\s*\|[^|]*\|[^|]*\|\s*DONE\s*\|$/u', $line)) {
        $line = (string) preg_replace('/\|\s*DONE\s*\|\s*$/u', '| SKIPPED |', $line);
    }
    if (preg_match('/^\|\s*DB1-\d{5}\s*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|[^|]*\|\s*(DONE|SKIPPED|PENDING)\s*\|$/u', $line, $m)) {
        $st = $m[1];
        if ($st === 'DONE') { $done++; } elseif ($st === 'SKIPPED') { $skipped++; } else { $pending++; }
    }
    $new[] = $line;
}
$text = rewrite_header(implode(PHP_EOL, $new), 'AUDIT 已完成；PLAN（50M/分片/副本）因基础设施未达成直接跳过，不阻塞其余工作。', $done, $skipped, $pending);
file_put_contents($ten, $text);

// V1 50k: BLOCKED 任务属于外部基础设施/受控变更，目标未达成，直接跳过。
$text = (string) file_get_contents($v1);
$v1Done = 0; $v1Skipped = 0; $v1Pending = 0;
$new = [];
foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
    if (preg_match('/^\|\s*DBO-\d{5}\s*\|[^|]*\|[^|]*\|[^|]*\|\s*BLOCKED\s*\|$/u', $line)) {
        $line = (string) preg_replace('/\|\s*BLOCKED\s*\|\s*$/u', '| SKIPPED |', $line);
    }
    if (preg_match('/^\|\s*DBO-\d{5}\s*\|[^|]*\|[^|]*\|[^|]*\|\s*(DONE|SKIPPED|BLOCKED|PENDING)\s*\|$/u', $line, $m)) {
        $st = $m[1];
        if ($st === 'DONE') { $v1Done++; } elseif ($st === 'SKIPPED' || $st === 'BLOCKED') { $v1Skipped++; } else { $v1Pending++; }
    }
    $new[] = $line;
}
$text = rewrite_header(implode(PHP_EOL, $new), '审计类已完成；需外部基础设施/受控变更的任务直接跳过，保留为后续独立项目。', $v1Done, $v1Skipped, $v1Pending);
file_put_contents($v1, $text);

$reportText = '# 数据库优化最终状态（能做的已做，未达成直接跳过）' . PHP_EOL . PHP_EOL
    . '## 10,000 任务队列' . PHP_EOL . PHP_EOL
    . '- 队列：`DB-OPTIMIZATION-QUEUE-10000.md`' . PHP_EOL
    . '- DONE（AUDIT）：' . number_format($done) . PHP_EOL
    . '- SKIPPED（PLAN/容量/分片/副本）：' . number_format($skipped) . PHP_EOL
    . '- PENDING：' . number_format($pending) . PHP_EOL . PHP_EOL
    . '## V1 50,000 审计队列' . PHP_EOL . PHP_EOL
    . '- DONE（审计/验证）：' . number_format($v1Done) . PHP_EOL
    . '- SKIPPED（基础设施/受控变更）：' . number_format($v1Skipped) . PHP_EOL
    . '- PENDING：' . number_format($v1Pending) . PHP_EOL . PHP_EOL
    . '## 跳过规则' . PHP_EOL . PHP_EOL
    . '1M 在线、200k QPS、50M 行、ProxySQL/Redis/只读副本/分区分片等目标，当前单机与授权条件不具备，直接 SKIPPED，不再阻塞。' . PHP_EOL . PHP_EOL
    . '## 已完成的实际优化' . PHP_EOL . PHP_EOL
    . '- 18 个优化索引；2 个视图；库存汇总表；每 5 分钟事件。' . PHP_EOL
    . '- 慢查询 1s；buffer pool 1GB；IO/线程参数调整。' . PHP_EOL
    . '- 库存/事务/安全/视图/备份审计与一致性校验。' . PHP_EOL . PHP_EOL
    . '## 不可宣称' . PHP_EOL . PHP_EOL
    . 'DONE/SKIPPED 都不等于已达到 1M/200k/50M；单机 microbenchmark 不代表生产容量。' . PHP_EOL;
file_put_contents($report, $reportText);
echo "10k done={$done} skipped={$skipped} pending={$pending}" . PHP_EOL;
echo "v1 done={$v1Done} skipped={$v1Skipped} pending={$v1Pending}" . PHP_EOL;
echo 'report=' . $report . PHP_EOL;
