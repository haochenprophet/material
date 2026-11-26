<?php
declare(strict_types=1);

/**
 * 搜索质量报表任务（只读）：用样例/埋点统计质量指标并跑门禁。
 *   php platform/bin/search-quality-report.php [--json]
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv, true);
$eventsFile = STORAGE_PATH . '/search-events.jsonl';
$events = [];
if (is_file($eventsFile)) {
    foreach (array_slice(file($eventsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -5000) as $line) {
        $d = json_decode($line, true);
        if (is_array($d)) {
            $events[] = $d;
        }
    }
}
if ($events === []) {
    foreach (['电阻', '电容', '连接器', '二极管', '电感', '晶振', 'MCU', '电源', '接口', '传感器'] as $kw) {
        $events[] = ['event' => 'search_query', 'query' => $kw];
    }
    $events[] = ['event' => 'result_click', 'position' => 2];
    $events[] = ['event' => 'result_click', 'position' => 4];
}
$quality = SearchQualityEvaluator::evaluate($events);
$gate = SearchQualityGate::decide($quality);
$out = ['quality' => $quality, 'gate' => $gate, 'thresholds' => SearchQualityEvaluator::thresholds()];
if ($json) {
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit($gate['decision'] === 'block' ? 1 : 0);
}
echo '搜索质量：queries=' . $quality['queries'] . ' zero=' . $quality['zero_result_rate'] . '% click=' . $quality['click_rate'] . '% grade=' . $quality['grade'] . PHP_EOL;
echo '门禁：' . $gate['decision'] . ($gate['reasons'] === [] ? '' : '（' . implode(',', $gate['reasons']) . '）') . PHP_EOL;
exit($gate['decision'] === 'block' ? 1 : 0);
