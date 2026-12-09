<?php
declare(strict_types=1);
/**
 * healthcheck --json / 普通模式契约测试（只读，不连库）。
 * 校验：JSON 可解析、SKIP 字段、退出码、脚本含 JSON 分支；避免 CI 误读。
 */
$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function hj_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  PASS  {$label}\n";
    } else {
        $fail++;
        echo "  FAIL  {$label}" . ($detail !== '' ? ' — ' . $detail : '') . "\n";
    }
}
$php = PHP_BINARY;
$script = $root . '/bin/rnd-excellence-healthcheck.php';
$jsonOut = [];
$jsonCode = 0;
exec(escapeshellarg($php) . ' ' . escapeshellarg($script) . ' --json 2>&1', $jsonOut, $jsonCode);
$json = json_decode(implode("\n", $jsonOut), true);
hj_check('--json 退出码 0', $jsonCode === 0, (string) $jsonCode);
hj_check('--json 可解析为对象', is_array($json));
hj_check('JSON 含 ok/skip/pass/fail/checks', isset($json['ok'], $json['skip'], $json['pass'], $json['fail'], $json['checks']) && is_array($json['checks']));
hj_check('无库时 skip=true 且 ok=true', ($json['skip'] ?? false) === true && ($json['ok'] ?? false) === true);
$normalOut = [];
$normalCode = 0;
exec(escapeshellarg($php) . ' ' . escapeshellarg($script) . ' 2>&1', $normalOut, $normalCode);
$normal = implode("\n", $normalOut);
hj_check('普通模式退出码 0', $normalCode === 0, (string) $normalCode);
hj_check('普通模式含 SKIP 文本', str_contains($normal, 'SKIP'));
$src = (string) file_get_contents($script);
hj_check('脚本声明 --json 用法', str_contains($src, '--json'));
hj_check('脚本含 json_encode 与退出码', str_contains($src, 'json_encode') && str_contains($src, 'exit($fail === 0'));

echo PHP_EOL . 'rnd-excellence-healthcheck-json 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
