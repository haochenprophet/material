<?php
declare(strict_types=1);

/**
 * 品类样本/去重/来源审计。用法：php platform/bin/category-data-audit.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$fixture = json_decode((string) file_get_contents(PLATFORM_PATH . '/database/fixtures/category-samples.json'), true);
$cats = require PLATFORM_PATH . '/config/category-pages.php';
$fail = [];
$total = 0;
foreach ($fixture['categories'] ?? [] as $key => $c) {
    $pns = array_column($c['samples'] ?? [], 'part_number');
    $total += count($pns);
    if (count($pns) !== count(array_unique($pns))) { $fail[] = $key . ' fixture 料号重复'; }
    if (count($pns) !== 8) { $fail[] = $key . ' 样本数不是 8'; }
    if (!isset($cats[$key])) { $fail[] = $key . ' 不在品类配置'; }
}
echo 'fixture samples: ' . $total . PHP_EOL;
if ($total !== 104) { $fail[] = 'fixture 样本总数不是 104'; }

if (Database::configured()) {
    $pdo = Database::pdo();
    $rows = $pdo->query("SELECT category_key, subcategory_key, COUNT(*) c, COUNT(DISTINCT code) codes, COUNT(DISTINCT part_number) pns FROM material WHERE category_key IS NOT NULL GROUP BY category_key,subcategory_key")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $r) {
        if ((int) $r['c'] !== (int) $r['codes']) { $fail[] = $r['category_key'] . ' code 重复'; }
        if ((int) $r['c'] !== (int) $r['pns']) { $fail[] = $r['category_key'] . ' 料号重复'; }
    }
    $listing = (int) $pdo->query("SELECT COUNT(*) FROM listing l JOIN material m ON m.id=l.material_id WHERE m.category_key IS NOT NULL AND l.deleted_at IS NULL")->fetchColumn();
    $materials = (int) $pdo->query("SELECT COUNT(*) FROM material WHERE category_key IS NOT NULL AND deleted_at IS NULL")->fetchColumn();
    echo 'db materials: ' . $materials . PHP_EOL;
    echo 'db listings:  ' . $listing . PHP_EOL;
    if ($listing !== $materials) { $fail[] = 'material/listing 不是 1:1'; }
    $sourceBad = (int) $pdo->query("SELECT COUNT(*) FROM material WHERE category_key IS NOT NULL AND (attributes_summary IS NULL OR JSON_UNQUOTE(JSON_EXTRACT(attributes_summary,'$.sample'))<>'true')")->fetchColumn();
    if ($sourceBad > 0) { $fail[] = '有 ' . $sourceBad . ' 条样本未标记 sample'; }
}
if ($fail !== []) {
    echo 'FAIL: ' . implode(' | ', array_unique($fail)) . PHP_EOL;
    exit(1);
}
echo 'OK: no duplicate code/part number; sample/source marked' . PHP_EOL;
exit(0);
