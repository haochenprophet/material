<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function ndp_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

$go = NpiDecisionPolicy::resolve('go');
ndp_check('GO 通过并推进', $go === ['decision' => 'go', 'stage_status' => 'approved', 'program_status' => 'active', 'advance' => true]);
$approved = NpiDecisionPolicy::resolve('approved');
ndp_check('approved 别名映射 GO', $approved === $go);
$hold = NpiDecisionPolicy::resolve('hold');
ndp_check('HOLD 暂停不推进', $hold['stage_status'] === 'rejected' && $hold['program_status'] === 'paused' && $hold['advance'] === false);
$rejected = NpiDecisionPolicy::resolve('rejected');
ndp_check('rejected 别名映射 HOLD', $rejected === $hold);
$adjust = NpiDecisionPolicy::resolve('adjust');
ndp_check('adjust 别名映射 HOLD', $adjust === $hold);
$kill = NpiDecisionPolicy::resolve('kill');
ndp_check('KILL 终止项目', $kill['stage_status'] === 'rejected' && $kill['program_status'] === 'cancelled' && $kill['advance'] === false);
$terminate = NpiDecisionPolicy::resolve('terminate');
ndp_check('terminate 别名映射 KILL', $terminate === $kill);
$recycle = NpiDecisionPolicy::resolve('recycle');
ndp_check('RECYCLE 保持活跃', $recycle['stage_status'] === 'rejected' && $recycle['program_status'] === 'active' && $recycle['advance'] === false);
try {
    NpiDecisionPolicy::resolve('unknown');
    ndp_check('未知决策拒绝', false);
} catch (InvalidArgumentException) {
    ndp_check('未知决策拒绝', true);
}

echo PHP_EOL . 'npi-decision-policy 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
