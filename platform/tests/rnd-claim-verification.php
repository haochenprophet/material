<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function rcv_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL; }
}

rcv_check('空声明集 ok', RndClaimVerification::evaluate([]) === ['ok' => true, 'total' => 0, 'verified' => 0, 'incomplete' => 0, 'self_reported' => 0, 'items' => []]);
$full = ['claim' => '18h battery', 'source' => 'test-report.pdf', 'boundary' => '150nit/office', 'verifier' => 'third_party', 'verified_at' => '2026-12-01'];
$one = RndClaimVerification::evaluate([$full]);
rcv_check('完整第三方声明 verified', $one['ok'] === true && $one['verified'] === 1 && ($one['items'][0]['status'] ?? '') === 'verified');
$self = RndClaimVerification::evaluate([array_merge($full, ['verifier' => 'vendor'])]);
rcv_check('厂商自述不算 verified', $self['ok'] === false && $self['self_reported'] === 1 && in_array('self_reported_only', $self['items'][0]['issues'], true));
$missingBoundary = RndClaimVerification::evaluate([array_merge($full, ['boundary' => ''])]);
rcv_check('缺核算边界拒绝', $missingBoundary['ok'] === false && in_array('boundary_missing', $missingBoundary['items'][0]['issues'], true));
$missingSource = RndClaimVerification::evaluate([array_merge($full, ['source' => ''])]);
rcv_check('缺来源拒绝', $missingSource['ok'] === false && in_array('source_missing', $missingSource['items'][0]['issues'], true));
$badDate = RndClaimVerification::evaluate([array_merge($full, ['verified_at' => '2026/12/01'])]);
rcv_check('验证日期格式拒绝', $badDate['ok'] === false && in_array('verified_at_invalid', $badDate['items'][0]['issues'], true));
$unknown = RndClaimVerification::evaluate([array_merge($full, ['verifier' => 'friend'])]);
rcv_check('未知验证方拒绝', $unknown['ok'] === false && in_array('verifier_untrusted', $unknown['items'][0]['issues'], true));
$mixed = RndClaimVerification::evaluate([$full, array_merge($full, ['claim' => 'thinner', 'verifier' => 'self'])]);
rcv_check('混合统计正确', $mixed['total'] === 2 && $mixed['verified'] === 1 && $mixed['incomplete'] === 1 && $mixed['self_reported'] === 1);
$emptyClaim = RndClaimVerification::evaluate([['claim' => '', 'source' => 'x', 'boundary' => 'y', 'verifier' => 'lab']]);
rcv_check('空 claim 拒绝', $emptyClaim['ok'] === false && in_array('claim_missing', $emptyClaim['items'][0]['issues'], true));

echo PHP_EOL . 'rnd-claim-verification 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
