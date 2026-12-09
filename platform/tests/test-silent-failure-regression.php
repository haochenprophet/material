<?php
declare(strict_types=1);
/** 旧测试静默异常回归：严格 CLI 退出模式下 4 个曾假通过的测试必须真正 exit 0。 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function tsr_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}
$tests = ['ledger-posting', 'payment-refund-approval', 'batch18-rfq-quote', 'batch18-price-comparison'];
foreach ($tests as $test) {
    $cmd = 'set DSH_CLI_STRICT_EXIT=1&& ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tests/' . $test . '.php') . ' 2>&1';
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    $text = implode("\n", $out);
    tsr_check($test . ' 严格模式 PASS', $code === 0 && !str_contains($text, 'ERROR ') && str_contains($text, '结果：PASS'),
        'exit=' . $code . ' ' . mb_substr($text, -80));
}

echo PHP_EOL . 'test-silent-failure-regression 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
