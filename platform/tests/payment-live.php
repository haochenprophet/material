<?php
declare(strict_types=1);

/** 真实支付适配器离线测试：RSA2 表单签名、回调验签、配置就绪检查。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0; $fail = 0;
function pl_check(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) { $pass++; echo "  PASS  {$name}" . PHP_EOL; }
    else { $fail++; echo "  FAIL  {$name}" . ($detail !== '' ? "  ({$detail})" : '') . PHP_EOL; }
}

echo '支付真实适配器 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$privateFile = tempnam(sys_get_temp_dir(), 'ali_priv');
$publicFile = tempnam(sys_get_temp_dir(), 'ali_pub');
$privatePem = '';
$res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$key = $res !== false ? openssl_pkey_get_private($res) : false;
$exported = $key !== false && openssl_pkey_export($key, $privatePem);
if (!$exported) {
    $out = [];
    $code = 1;
    @exec('openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out ' . escapeshellarg($privateFile) . ' 2>&1', $out, $code);
    if ($code === 0 && is_file($privateFile)) {
        $privatePem = (string) file_get_contents($privateFile);
        @exec('openssl pkey -in ' . escapeshellarg($privateFile) . ' -pubout -out ' . escapeshellarg($publicFile) . ' 2>&1', $out, $code);
        $exported = $privatePem !== '' && is_file($publicFile) && filesize($publicFile) > 0;
    }
} else {
    file_put_contents($privateFile, $privatePem);
    $details = openssl_pkey_get_details($key);
    file_put_contents($publicFile, (string) ($details['key'] ?? ''));
}
pl_check('测试 RSA 密钥生成', $exported && is_file($privateFile) && is_file($publicFile));

$provider = new LiveAlipayProvider(['app_id' => '2026TEST', 'gateway' => 'https://openapi.alipay.com/gateway.do', 'private_key_path' => $privateFile, 'alipay_public_key_path' => $publicFile]);
$form = $provider->create(['out_trade_no' => 'GW-LIVE-TEST', 'amount' => 100.5, 'subject' => '测试账单', 'notify_url' => '/demands/pay/notify/alipay']);
pl_check('支付宝 RSA2 页面支付签名', ($form['form_params']['sign'] ?? '') !== '' && ($form['form_params']['sign_type'] ?? '') === 'RSA2' && str_contains((string) $form['form_params']['biz_content'], '100.50'));

$notify = ['out_trade_no' => 'GW-LIVE-TEST', 'trade_no' => 'ALI-TRADE-1', 'trade_status' => 'TRADE_SUCCESS', 'total_amount' => '100.50', 'sign_type' => 'RSA2'];
$canonical = $notify; unset($canonical['sign'], $canonical['sign_type']); ksort($canonical);
$pairs = []; foreach ($canonical as $k => $v) { $pairs[] = $k . '=' . $v; }
$signature = ''; openssl_sign(implode('&', $pairs), $signature, $privatePem, OPENSSL_ALGO_SHA256);
$notify['sign'] = base64_encode($signature);
pl_check('支付宝回调 RSA2 验签', $provider->verifyNotify([], $notify) === true);
$bad = $notify; $bad['total_amount'] = '999.00';
pl_check('支付宝回调防篡改', $provider->verifyNotify([], $bad) === false);

$readiness = (new PaymentLiveReadinessService())->readiness();
pl_check('真实支付就绪检查不泄露密钥', isset($readiness['providers']['alipay']['missing']) && !str_contains(json_encode($readiness), 'PRIVATE KEY'));

@unlink($privateFile); @unlink($publicFile);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
