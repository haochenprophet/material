<?php
declare(strict_types=1);
/**
 * 校验器样例夹具契约：文件可解析、可被门禁引擎接受、文档命令引用。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function vfx_check(string $label, bool $ok, string $detail = ''): void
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
$hwPath = $root . '/docs/fixtures/hardware-payload.example.json';
$finPath = $root . '/docs/fixtures/finance-history.example.json';
$hw = is_file($hwPath) ? json_decode((string) file_get_contents($hwPath), true) : null;
$fin = is_file($finPath) ? json_decode((string) file_get_contents($finPath), true) : null;
vfx_check('硬件样例存在且为 JSON 对象', is_array($hw));
vfx_check('财务样例存在且含 history', is_array($fin) && isset($fin['history']) && is_array($fin['history']));
$hwResult = (new RndExcellenceEngine([]))->hardwareReadiness(is_array($hw) ? $hw : []);
vfx_check('硬件样例 6/6 ready', $hwResult['ready'] === true && $hwResult['complete'] === 6);
vfx_check('硬件样例含电池可更换字段', is_array($hw) && ($hw['battery_replaceable_by_user'] ?? null) === true && ($hw['battery_applies_date'] ?? '') === '2027-02-18');
$history = is_array($fin['history'] ?? null) ? array_values($fin['history']) : [];
$latest = (array) ($history[0] ?? []);
$summary = (new RndFunctionMatrixEngine([]))->financeSummary($latest);
vfx_check('财务样例无阻断', $summary['blockers'] === []);
vfx_check('财务样例一致性 ok', RndFunctionMatrixPageData::financeConsistency($history)['ok'] === true);
vfx_check('财务样例趋势 up', RndFunctionMatrixPageData::financeTrendFromHistory($history)['direction'] === 'up');
$ops = (string) file_get_contents($root . '/docs/RND-EXCELLENCE-OPERATIONS.md');
vfx_check('运营手册引用两校验器', str_contains($ops, 'rnd-hardware-validate.php') && str_contains($ops, 'rnd-finance-validate.php')
    && str_contains($ops, 'docs/fixtures/hardware-payload.example.json') && str_contains($ops, 'docs/fixtures/finance-history.example.json'));
$fixtures = (string) file_get_contents($hwPath) . (string) file_get_contents($finPath);
vfx_check('样例不含凭据', preg_match('/password|token|secret|api[_-]?key/i', $fixtures) !== 1);

echo PHP_EOL . 'rnd-validator-fixtures 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
