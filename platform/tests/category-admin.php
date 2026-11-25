<?php
declare(strict_types=1);

/**
 * 品类启停/排序设置测试。用法：php platform/tests/category-admin.php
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

echo '格物致知 category admin tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$file = PLATFORM_PATH . '/storage/category-settings.json';
$backup = is_file($file) ? (string) file_get_contents($file) : null;
try {
    MaterialCategory::saveSettings(['resistor', 'capacitor'], ['resistor' => 1, 'capacitor' => 2]);
    MaterialCategory::resetCache();
    $all = MaterialCategory::all();
    check('启用两类', count($all) === 2 && isset($all['resistor'], $all['capacitor']));
    check('禁用类不可达', MaterialCategory::find('connector') === null);
    check('排序生效', array_key_first($all) === 'resistor');
    check('默认品类可用', MaterialCategory::defaultKey() === 'resistor');
    $blocked = false;
    try { MaterialCategory::saveSettings([]); } catch (Throwable) { $blocked = true; }
    check('拒绝全部禁用', $blocked);
} finally {
    if ($backup === null) {
        @unlink($file);
    } else {
        file_put_contents($file, $backup);
    }
    MaterialCategory::resetCache();
}
check('恢复配置', count(MaterialCategory::all()) === 21);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
