<?php
declare(strict_types=1);

/**
 * 登录失败限流测试（文件状态，按 key 隔离；当前 LoginThrottle API）。
 * 用法：php platform/tests/throttle.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function throttle_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}

echo '格物致知 login throttle tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$dir = sys_get_temp_dir() . '/dsh-throttle-' . bin2hex(random_bytes(4));
$t = new LoginThrottle($dir);
$key = 'buyer@demo|127.0.0.1';
$other = 'buyer@demo|10.0.0.2';

throttle_check('初始不阻塞', !$t->blocked($key));
for ($i = 0; $i < 4; $i++) {
    $t->fail($key);
}
throttle_check('4 次仍不阻塞', !$t->blocked($key));
$t->fail($key);
throttle_check('第 5 次阻塞', $t->blocked($key));
throttle_check('不同 key 不受影响', !$t->blocked($other));
$t->clear($key);
throttle_check('clear 后恢复', !$t->blocked($key));
for ($i = 0; $i < 5; $i++) {
    $t->fail($other);
}
throttle_check('另一 key 独立达到阈值', $t->blocked($other) && !$t->blocked($key));
throttle_check('未命中 key 保持放行', !$t->blocked('nobody@demo|127.0.0.1'));

foreach (glob($dir . '/*') ?: [] as $file) { @unlink($file); }
@rmdir($dir);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
