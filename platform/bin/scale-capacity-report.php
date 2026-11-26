<?php
declare(strict_types=1);

/**
 * 容量与 SLO 月度报表（只读）：
 *   php platform/bin/scale-capacity-report.php [--json]
 * 输出 storage/reports/scale-capacity-report.{json,md}，并同步 docs/SCALE-CAPACITY-REPORT.md。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv, true);
$plan = ['total' => 0, 'done' => 0, 'blocked' => 0, 'progress_pct' => 0.0];
$csv = STORAGE_PATH . '/scale-plan-10000.csv';
if (is_file($csv)) {
    $fp = fopen($csv, 'rb');
    fgetcsv($fp, 0, ',', '"', '');
    while (($r = fgetcsv($fp, 0, ',', '"', '')) !== false) {
        if ($r === [null] || count($r) < 13) {
            continue;
        }
        $plan['total']++;
        if (($r[12] ?? '') === 'DONE') { $plan['done']++; }
        if (($r[12] ?? '') === 'BLOCKED') { $plan['blocked']++; }
    }
    fclose($fp);
}
$plan['progress_pct'] = $plan['total'] > 0 ? round($plan['done'] * 100 / $plan['total'], 2) : 0.0;

$report = CapacityReportBuilder::build($plan, []);
$dir = STORAGE_PATH . '/reports';
if (!is_dir($dir)) {
    @mkdir($dir, 0777, true);
}
file_put_contents($dir . '/scale-capacity-report.json', json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
$md = CapacityReportBuilder::toMarkdown($report);
$docPath = PLATFORM_PATH . '/docs/SCALE-CAPACITY-REPORT.md';
if (is_file($docPath)) {
    $existing = (string) file_get_contents($docPath);
    if (preg_match('/^- 生成：(.+)$/m', $existing, $m) === 1) {
        $md = (string) preg_replace('/^- 生成：.*$/m', '- 生成：' . $m[1], $md, 1);
    }
}
file_put_contents($dir . '/scale-capacity-report.md', $md);
file_put_contents(PLATFORM_PATH . '/docs/SCALE-CAPACITY-REPORT.md', $md);
$archive = new CapacityReportArchive();
$archived = $archive->archive($report);

if ($json) {
    echo json_encode(['health' => $report['health'], 'plan' => $report['plan'], 'json' => $dir . '/scale-capacity-report.json', 'md' => $dir . '/scale-capacity-report.md'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit(0);
}
echo '容量与 SLO 报表 · health=' . $report['health'] . PHP_EOL;
echo 'plan: ' . $plan['done'] . '/' . $plan['total'] . ' (' . $plan['progress_pct'] . '%)' . PHP_EOL;
foreach (CapacityReportBuilder::rules() as $r) {
    echo '  - ' . $r . PHP_EOL;
}
echo '输出：storage/reports/scale-capacity-report.md · docs/SCALE-CAPACITY-REPORT.md' . PHP_EOL;
echo '归档：' . $archived['path'] . ' · months=' . count($archive->months()) . PHP_EOL;
exit(0);
