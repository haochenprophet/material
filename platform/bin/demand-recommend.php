<?php
declare(strict_types=1);
/**
 * 需求系统下一批开发建议：基于真实运营指标做三维评分。
 *   php platform/bin/demand-recommend.php
 *   php platform/bin/demand-recommend.php --json
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) { fwrite(STDERR, "数据库未配置\n"); exit(2); }
$result = (new DemandRecommendationService(Database::pdo()))->recommendations();
if (in_array('--json', $argv, true)) { echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL; exit(0); }
echo '需求系统推荐引擎 · ' . date('Y-m-d H:i') . PHP_EOL;
echo '指标：' . json_encode($result['metrics'], JSON_UNESCAPED_UNICODE) . PHP_EOL . PHP_EOL;
foreach ($result['recommendations'] as $i => $item) {
    echo ($i + 1) . '. [' . $item['priority'] . ' ' . $item['score'] . '] ' . $item['title'] . PHP_EOL;
    echo '   商业 ' . $item['commercial'] . ' / 技术 ' . $item['technical'] . ' / 体验 ' . $item['experience'] . ' / 工作量 ' . $item['effort'] . ' / 风险 ' . $item['risk'] . PHP_EOL;
    echo '   理由：' . $item['reason'] . PHP_EOL;
    echo '   依赖：' . implode('、', $item['deps']) . PHP_EOL;
}
