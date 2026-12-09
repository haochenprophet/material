<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rsp_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

$rfi = RndSignoffPolicy::evaluate('rfi', [], 'alice');
rsp_check('RFI 无签核要求 ok', $rfi['ok'] === true && $rfi['required'] === []);
$ko = RndSignoffPolicy::evaluate('ko', ['qa' => 'alice'], 'bob');
rsp_check('KO 缺 DQA', $ko['ok'] === false && $ko['counts']['missing_signoff'] === 1 && ($ko['issues'][0]['role'] ?? '') === 'dqa');
$self = RndSignoffPolicy::evaluate('evt', ['qa' => 'alice', 'dqa' => 'bob'], 'alice');
rsp_check('QA 与决策人相同被拒', $self['ok'] === false && $self['counts']['self_signed'] === 1);
$same = RndSignoffPolicy::evaluate('evt', ['qa' => 'alice', 'dqa' => 'alice'], 'bob');
rsp_check('同一人签 QA+DQA 被拒', $same['ok'] === false && $same['counts']['same_signer_multiple_roles'] === 2);
$ok = RndSignoffPolicy::evaluate('evt', ['qa' => 'alice', 'dqa' => 'bob'], 'carol');
rsp_check('独立 QA/DQA ok', $ok['ok'] === true && $ok['signed'] === ['qa' => 'alice', 'dqa' => 'bob']);
$mp = RndSignoffPolicy::evaluate('mp', ['qa' => 'alice', 'dqa' => 'bob'], 'carol');
rsp_check('MP 缺 CA', $mp['ok'] === false && in_array(['code' => 'missing_signoff', 'role' => 'ca'], $mp['issues'], true));
$rows = RndSignoffPolicy::evaluate('evt', [
    ['role' => 'qa', 'account' => 'alice', 'signed_at' => '2026-12-08'],
    ['role' => 'dqa', 'account' => '', 'signed_at' => ''],
], 'carol');
rsp_check('行式输入与空账号', $rows['ok'] === false && $rows['signed'] === ['qa' => 'alice']);
$bool = RndSignoffPolicy::evaluate('evt', ['qa' => true, 'dqa' => 'bob'], 'carol');
rsp_check('布尔签核占位不视为账号冲突', $bool['ok'] === true && ($bool['signed']['qa'] ?? '') === '__signed__');
$unknown = RndSignoffPolicy::evaluate('evt', ['qa' => 'alice', 'dqa' => 'bob', 'hacker' => 'x'], 'carol');
rsp_check('未知角色忽略', $unknown['ok'] === true && !isset($unknown['signed']['hacker']));
$eol = RndSignoffPolicy::evaluate('eol', [], '');
rsp_check('EOL 仍要求 DQA', $eol['ok'] === false && $eol['required'] === ['dqa'] && $eol['counts']['missing_signoff'] === 1);

echo PHP_EOL . 'rnd-signoff-policy 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
