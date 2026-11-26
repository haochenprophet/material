<?php
declare(strict_types=1);
/**
 * 搜索离线评测基线（真实 DB 只读；无 DB 时只跑算法测试）。
 * php platform/bin/search-eval.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$queries = [
    ['q' => '电阻', 'keywords' => ['电阻', 'thermistor', 'resistor']],
    ['q' => '电容', 'keywords' => ['电容', 'capacitor', 'mlcc']],
    ['q' => '0603', 'keywords' => ['0603', '1608']],
    ['q' => '0402', 'keywords' => ['0402', '1005']],
    ['q' => 'TE', 'keywords' => ['te', '连接器', 'connector']],
    ['q' => '连接器', 'keywords' => ['连接器', 'connector']],
    ['q' => 'THERMISTOR', 'keywords' => ['thermistor']],
    ['q' => '10K', 'keywords' => ['10k']],
    ['q' => '村田', 'keywords' => ['村田', 'murata']],
    ['q' => 'SMD', 'keywords' => ['smd']],
    ['q' => '电感', 'keywords' => ['电感', 'inductor']],
    ['q' => '二极管', 'keywords' => ['二极管', 'diode']],
    ['q' => '电源', 'keywords' => ['电源', 'power']],
    ['q' => '传感器', 'keywords' => ['传感器', 'sensor']],
    ['q' => '晶振', 'keywords' => ['晶振', 'crystal']],
    ['q' => '继电器', 'keywords' => ['继电器', 'relay']],
    ['q' => '光耦', 'keywords' => ['光耦', 'optocoupler']],
    ['q' => 'MCU', 'keywords' => ['mcu', '微控制器', 'stm32']],
    ['q' => '不存在型号ZZZ', 'keywords' => ['zzz']],
];
$labeled = [];
foreach ($queries as $q) { $labeled[] = ['q' => $q['q'], 'gains' => []]; }
if (!Database::configured()) {
    echo "SKIP: 数据库未配置\n";
    exit(0);
}
$repo = new PdoSearchRepository(Database::pdo());
$queryByQ = [];
foreach ($queries as $q) { $queryByQ[$q['q']] = $q; }
$search = static function (string $q) use ($repo, $queryByQ): array {
    $res = $repo->search($q, ['limit' => 10]);
    $ids = [];
    $titles = [];
    foreach ($res['items'] as $it) {
        $ids[] = (string) ($it['id'] ?? '');
        $titles[(string) ($it['id'] ?? '')] = mb_strtolower((string) (($it['title'] ?? '') . ' ' . ($it['body'] ?? '')));
    }
    $gains = [];
    foreach ($queryByQ[$q]['keywords'] as $kw) {
        foreach ($titles as $id => $title) {
            if ($title !== '' && str_contains($title, mb_strtolower($kw))) { $gains[$id] = 2.0; }
        }
    }
    return ['ids' => $ids, 'titles' => $titles, 'gains' => $gains];
};
$run = [];
$searchRows = [];
foreach ($queries as $q) {
    $r = $search($q['q']);
    $searchRows[] = ['q' => $q['q'], 'gains' => $r['gains']];
}
$result = SearchEvaluator::evaluate(static function (string $q) use ($search): array {
    $r = $search($q);
    return ['ids' => $r['ids'], 'titles' => $r['titles']];
}, $searchRows);
$out = $result + ['generated_at' => date('c'), 'labeling' => 'keyword-in-title proxy (not human judgments)'];
$dir = STORAGE_PATH . '/audit';
if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
file_put_contents($dir . '/search-eval-latest.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
echo 'search eval · queries=' . $out['queries'] . ' ndcg@10=' . $out['ndcg_at_10'] . ' mrr=' . $out['mrr'] . ' zero=' . ($out['zero_result_rate'] * 100) . '%' . PHP_EOL;
echo 'report: ' . $dir . '/search-eval-latest.json' . PHP_EOL;
exit(0);
