<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$originalStrict = getenv(RndGateGuard::STRICT_ENV);
putenv(RndGateGuard::STRICT_ENV);
function rgg_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

rgg_check('默认非严格模式', RndGateGuard::strictEnabled() === false);
foreach (['1', 'true', 'YES', 'on', ' On '] as $truthy) {
    putenv(RndGateGuard::STRICT_ENV . '=' . $truthy);
    rgg_check('严格开关真值：' . $truthy, RndGateGuard::strictEnabled() === true);
}
foreach (['0', 'false', 'off', '', 'garbage'] as $falsy) {
    putenv(RndGateGuard::STRICT_ENV . '=' . $falsy);
    rgg_check('严格开关假值：' . ($falsy === '' ? '(empty)' : $falsy), RndGateGuard::strictEnabled() === false);
}
putenv(RndGateGuard::STRICT_ENV . '=1');
$full = ['mapped' => true, 'excellence_assessed' => true, 'hardware_payload' => true, 'concept_features' => 3];
rgg_check('完整证据通过', RndGateGuard::npiBlockers($full) === ['ok' => true, 'blockers' => []]);
$missingMap = RndGateGuard::npiBlockers(array_merge($full, ['mapped' => false]));
rgg_check('无映射阻断', $missingMap['blockers'] === ['rnd_mapping_missing']);
$dup = RndGateGuard::npiBlockers(array_merge($full, ['mapping_duplicate' => true]));
rgg_check('重复映射阻断', $dup['blockers'] === ['rnd_mapping_duplicate']);
$noAssess = RndGateGuard::npiBlockers(array_merge($full, ['excellence_assessed' => false]));
rgg_check('无评估阻断', $noAssess['blockers'] === ['excellence_assessment_missing']);
$noHardware = RndGateGuard::npiBlockers(array_merge($full, ['hardware_payload' => false]));
rgg_check('空硬件 payload 阻断', $noHardware['blockers'] === ['hardware_payload_missing']);
$noFeatures = RndGateGuard::npiBlockers(array_merge($full, ['concept_features' => 0]));
rgg_check('零概念特性阻断', $noFeatures['blockers'] === ['concept_features_missing']);
$all = RndGateGuard::npiBlockers(['excellence_blockers' => 2, 'hardware_blockers' => 1, 'concept_blockers' => 3]);
rgg_check('多阻断码去重/排序稳定', $all['ok'] === false && count($all['blockers']) === 7);
rgg_check('阻断消息含码', str_contains(RndGateGuard::message(['rnd_mapping_missing']), 'rnd_mapping_missing'));
putenv('RND_GATE_STRICT=0');
rgg_check('关闭严格模式恢复默认', RndGateGuard::strictEnabled() === false);
if ($originalStrict !== false) {
    putenv(RndGateGuard::STRICT_ENV . '=' . $originalStrict);
} else {
    putenv(RndGateGuard::STRICT_ENV);
}

echo PHP_EOL . 'rnd-gate-guard 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
