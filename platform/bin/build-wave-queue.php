<?php
declare(strict_types=1);

/**
 * 把剩余 PENDING 计划行改造成"按波次可执行的队列"：
 *   storage/wave-queue/remaining-waves.csv  （wave,id,module,feature,action,priority,type,acceptance,status）
 *   docs/SCALE-WAVE-QUEUE.md                （波次汇总 + 执行器用法）
 * 只读计划 CSV，不改任务状态。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$csv = STORAGE_PATH . '/scale-plan-10000.csv';
if (!is_file($csv)) {
    fwrite(STDERR, '缺少计划队列，先运行 build-scale-plan-10000.php' . PHP_EOL);
    exit(1);
}
$minWave = (int) (getenv('WAVE_FROM') ?: 15);
$dir = STORAGE_PATH . '/wave-queue';
if (!is_dir($dir)) {
    @mkdir($dir, 0777, true);
}
$outPath = $dir . '/remaining-waves.csv';
$fpIn = fopen($csv, 'rb');
$header = fgetcsv($fpIn, 0, ',', '"', '');
$fpOut = fopen($outPath, 'wb');
fputcsv($fpOut, ['wave', 'id', 'module', 'module_label', 'feature', 'action', 'action_key', 'priority', 'type', 'status', 'acceptance'], ',', '"', '');
$waves = [];
$rows = 0;
$actionKeys = ['设计' => 'spec', 'DDL' => 'ddl', '仓储' => 'repo', '服务' => 'service', 'API' => 'api', '页面' => 'page', '交互' => 'interaction', '测试' => 'test', '可观测' => 'observe', '文档' => 'doc'];
while (($r = fgetcsv($fpIn, 0, ',', '"', '')) !== false) {
    if ($r === [null] || count($r) < 16) {
        continue;
    }
    $row = array_combine($header, $r);
    if (($row['status'] ?? '') !== 'PENDING') {
        continue;
    }
    $wave = (int) $row['wave'];
    if ($wave < $minWave) {
        continue;
    }
    $rows++;
    $waves[$wave] = ($waves[$wave] ?? 0) + 1;
    fputcsv($fpOut, [$wave, $row['id'], $row['module'], $row['module_label'], $row['feature'], $row['action'], $actionKeys[$row['action']] ?? 'other', $row['priority'], $row['type'], 'PENDING', $row['acceptance']], ',', '"', '');
}
fclose($fpIn);
fclose($fpOut);
ksort($waves);

$md = ['# 剩余 Wave 执行队列', '', '- 生成：' . date('c'), '- 来源：`storage/scale-plan-10000.csv`（PENDING）', '- 机器可读：`storage/wave-queue/remaining-waves.csv`', '- 执行器：`php platform/bin/wave-execute.php`（默认从 Wave ' . $minWave . ' 起全部波次）', '', '## 波次汇总', '', '| 波次 | 待执行 |', '|---:|---:|'];
foreach ($waves as $w => $n) {
    $md[] = '| W' . $w . ' | ' . $n . ' |';
}
$md[] = '| **合计** | **' . $rows . '** |';
$md[] = '';
$md[] = '## 执行器语义';
$md[] = '';
$md[] = '```text';
$md[] = '1. 按波次顺序处理；每波执行自动化检查：全站 verify + CI 守卫 + 发布门禁 + 巡检报告';
$md[] = '2. 每波写 storage/wave-queue/wave-runs.jsonl（波次、检查结果、时间）';
$md[] = '3. 通过 → 波次状态 executed；任一检查失败 → blocked，后续波次继续但标记';
$md[] = '4. 自动化只能验证"门禁/整站健康"，不能替代每条任务的代码/DDL/页面实现；';
$md[] = '   因此队列中条目状态保持 PENDING，直到该条目的交付物落地并跑通对应测试。';
$md[] = '5. 全程只读/演练，不执行数据库写与删除。';
$md[] = '```';
$md[] = '';
$md[] = '## 一次性执行';
$md[] = '';
$md[] = '```powershell';
$md[] = 'php platform/bin/build-wave-queue.php';
$md[] = 'php platform/bin/wave-execute.php            # 全部剩余波次';
$md[] = 'php platform/bin/wave-execute.php --from=15 --to=20';
$md[] = '```';
file_put_contents(PLATFORM_PATH . '/docs/SCALE-WAVE-QUEUE.md', implode("\n", $md) . "\n");

echo 'queue rows: ' . $rows . PHP_EOL;
echo 'waves: ' . count($waves) . ' (W' . $minWave . '–W' . (count($waves) ? max(array_keys($waves)) : 0) . ')' . PHP_EOL;
echo 'csv: ' . $outPath . PHP_EOL;
echo 'doc: ' . PLATFORM_PATH . '/docs/SCALE-WAVE-QUEUE.md' . PHP_EOL;
exit(0);
