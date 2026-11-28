<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function ss_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo 'Supplier scorecard tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$svc = new SupplierScorecardService();
$supplier = ['id' => 1, 'code' => 'S1', 'name' => '测试供应商', 'supplier_type' => 'manufacturer', 'owner' => '张', 'email' => 'a@b.c', 'phone' => '1', 'status' => 'active', 'rating' => 4.5];
$card = $svc->build($supplier, [], [], '2026-11-28');
ss_check('真实维度可用', is_float($card['score']) && $card['available_dimensions'] === 2);
$qualityCard = $svc->build($supplier, [], [], '2026-11-28', ['total' => 3, 'pass' => 2, 'fail' => 1, 'rate' => 66.67]);
ss_check('质量维度接检验', $qualityCard['dimensions']['quality'] === 66.67 && $qualityCard['available_dimensions'] === 3);
$deliveryCard = $svc->build($supplier, [], [], '2026-11-28', ['total' => 3, 'pass' => 2, 'fail' => 1, 'rate' => 66.67], ['total' => 2, 'on_time' => 1, 'late' => 1, 'rate' => 50.0]);
ss_check('交期维度接跟单', $deliveryCard['dimensions']['delivery'] === 50.0 && $deliveryCard['available_dimensions'] === 4);
$priceCard = $svc->build($supplier, [], [], '2026-11-28', ['total' => 3, 'pass' => 2, 'fail' => 1, 'rate' => 66.67], ['total' => 2, 'on_time' => 1, 'late' => 1, 'rate' => 50.0], ['total' => 1, 'samples' => 1, 'rate' => 90.0]);
ss_check('价格维度接报价', $priceCard['dimensions']['price'] === 90.0 && $priceCard['available_dimensions'] === 5);
ss_check('等级 A-D', in_array($card['grade'], ['A', 'B', 'C', 'D'], true));
ss_check('质量/交期/价格 N/A', $card['dimensions']['quality'] === null && $card['dimensions']['delivery'] === null && $card['dimensions']['price'] === null);
ss_check('人工评分不冒充绩效', $card['manual_rating'] === 4.5 && str_contains($card['source_note'], '质量'));
$expired = [['qualification_type' => 'ISO9001', 'certificate_no' => 'C1', 'valid_until' => '2020-01-01', 'status' => 'valid']];
$card2 = $svc->build($supplier, $expired, [], '2026-11-28');
ss_check('过期证书识别', $card2['certificate_expired'] === 1);
$empty = $svc->build(['id' => 2, 'code' => 'S2', 'name' => 'X', 'supplier_type' => 'broker'], [], [], '2026-11-28');
ss_check('不完整档案有缺口', $empty['profile_missing'] !== [] && $empty['profile_score'] < 100);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
