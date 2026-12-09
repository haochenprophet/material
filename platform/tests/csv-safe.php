<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function cs_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
cs_check('等号公式被前缀', CsvSafe::cell('=SUM(A1)') === "'=SUM(A1)");
cs_check('加号公式被前缀', CsvSafe::cell('+SUM(A1)') === "'+SUM(A1)");
cs_check('减号文本被前缀', CsvSafe::cell('-cmd') === "'-cmd");
cs_check('at 公式被前缀', CsvSafe::cell('@cmd') === "'@cmd");
cs_check('制表符/回车被前缀', CsvSafe::cell("\tx") === "'\tx" && CsvSafe::cell("\rx") === "'\rx");
cs_check('负数保持数字', CsvSafe::cell('-12.5') === '-12.5' && CsvSafe::cell(-3) === '-3');
cs_check('中文/普通文本不变', CsvSafe::cell('研发“备注”') === '研发“备注”');
$row = CsvSafe::row(['=x', 2, -1.5, 'ok']);
cs_check('整行安全转换', $row === ["'=x", '2', '-1.5', 'ok']);
$lineCsv = (new DemandLineExportService())->csv([['line_no' => 1, 'material_name' => '=HYPERLINK("http://x")']]);
cs_check('需求行导出防注入', str_contains($lineCsv, "'=HYPERLINK"));
$errorCsv = (new DemandImportErrorExportService())->csv(['+cmd|calc']);
cs_check('导入错误导出防注入', str_contains($errorCsv, "'+cmd|calc"));
$services = ['DemandLineExportService', 'DemandImportErrorExportService', 'DemandImportService', 'DemandDocumentReader', 'DemandOcrTableParser', 'UniversalSearchEventLogger'];
$covered = 0;
foreach ($services as $service) {
    $file = PLATFORM_PATH . '/app/Domain/' . $service . '.php';
    if (is_file($file) && str_contains((string) file_get_contents($file), 'CsvSafe::row')) { $covered++; }
}
cs_check('多导出服务接入 helper', $covered === count($services), $covered . '/' . count($services));

echo PHP_EOL . 'csv-safe 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
