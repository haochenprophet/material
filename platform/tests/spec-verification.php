<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function sv_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Spec verification tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$svc = new SpecVerificationService();
$sha = str_repeat('a', 64);
$file = ['sha256' => $sha, 'version' => 2];
sv_check('缺失规格书', $svc->verify(null)['status'] === 'missing');
sv_check('有效规格书', $svc->verify($file, $sha, 2)['status'] === 'verified');
sv_check('哈希不一致', $svc->verify($file, str_repeat('b', 64))['status'] === 'mismatch');
sv_check('版本过旧', $svc->verify($file, $sha, 3)['status'] === 'outdated');
sv_check('无哈希拒绝', $svc->verify(['sha256' => 'bad', 'version' => 1])['status'] === 'missing');
sv_check('空期望不误报', $svc->verify($file, null, null)['ok'] === true);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
