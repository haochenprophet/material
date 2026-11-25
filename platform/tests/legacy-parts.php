<?php
declare(strict_types=1);

/**
 * 旧库 25k 行查询/分类测试。用法：php platform/tests/legacy-parts.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function check(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) { $pass++; echo "  PASS  {$name}" . PHP_EOL; }
    else { $fail++; echo "  FAIL  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL; }
}

echo '格物致知 legacy parts tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
check('13 类映射', count(LegacyPartClassifier::typeMap()) === 13);
check('连接器映射', LegacyPartClassifier::category('12CONNECTOR') === 'connector');
check('未知类型回退', LegacyPartClassifier::category('99UNKNOWN') === 'ic');
check('电容子类', LegacyPartClassifier::subcategory('capacitor', 'CAP EL 220UF/16V') === 'aluminum');
check('TVS 子类', LegacyPartClassifier::subcategory('discrete', 'TVS DIODE ESDA05') === 'tvs');
check('机械子类', LegacyPartClassifier::subcategory('mechanical', 'NUT M2 H=4') === 'nut');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE legacy_part (id INTEGER PRIMARY KEY,part_type TEXT,category_key TEXT,subcategory_key TEXT,part_number TEXT,greatwall_number TEXT,component_name TEXT,description TEXT,value TEXT,package_type TEXT)');
$pdo->exec("INSERT INTO legacy_part VALUES (1,'10RESISTOR','resistor','thermistor','R-1','','THERMISTOR 10K','0402','10K','SMD'),(2,'10RESISTOR','resistor','chip_resistor','R-2','','RES 100 OHM','0603','100R','SMD'),(3,'12CONNECTOR','connector','usb','C-1','','USB CONN','','','SMD')");
$repo = new PdoLegacyPartRepository($pdo);
check('电阻计数 2', $repo->count('resistor') === 2);
check('子类过滤', count($repo->search('resistor', 'thermistor')) === 1);
check('关键词过滤', count($repo->search('resistor', '', 'THERMISTOR')) === 1);
check('全局搜索', count($repo->searchAll('THERMISTOR')) === 1);
check('CSV 导出', count($repo->export('resistor', '', '', 1000)) === 2);
check('分页 offset', count($repo->search('resistor', '', '', 1, 1)) === 1);
check('子类统计', ($repo->subCounts('resistor')['thermistor'] ?? 0) === 1);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
