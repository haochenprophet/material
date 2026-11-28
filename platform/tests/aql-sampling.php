<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function aql_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'AQL sampling tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$svc = new AqlSamplingService();
$p = $svc->plan(100, 1.0);
aql_check('批量 100 样本 13', $p['sample_size'] === 13 && $p['accept'] === 0 && $p['reject'] === 1);
aql_check('小批量全检', $svc->plan(5, 1.0)['sample_size'] === 5);
aql_check('大批量上限 315', $svc->plan(100000, 1.0)['sample_size'] === 315);
aql_check('AQL 越大接收数不降', $svc->plan(500, 2.5)['accept'] >= $svc->plan(500, 1.0)['accept']);
aql_check('样本不超过批量', $svc->plan(3, 4.0)['sample_size'] === 3);
$bad = false; try { $svc->plan(0); } catch (Throwable) { $bad = true; }
aql_check('批量校验', $bad);
$bad = false; try { $svc->plan(100, 20); } catch (Throwable) { $bad = true; }
aql_check('AQL 校验', $bad);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
