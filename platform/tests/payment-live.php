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
$certFile = tempnam(sys_get_temp_dir(), 'wx_cert');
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
$form = $provider->create(['out_trade_no' => 'GW-LIVE-TEST', 'amount' => 100.5, 'subject' => '测试账单', 'notify_url' => 'https://example.test/notify', 'return_url' => 'https://example.test/return']);
pl_check('支付宝 RSA2 页面支付签名', ($form['form_params']['sign'] ?? '') !== '' && ($form['form_params']['sign_type'] ?? '') === 'RSA2' && str_contains((string) $form['form_params']['biz_content'], '100.50') && ($form['form_params']['return_url'] ?? '') === 'https://example.test/return');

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

// 微信 APIv3：请求签名 + 平台证书回调验签 + AES-GCM 解密
@exec('openssl req -x509 -new -key ' . escapeshellarg($privateFile) . ' -subj /CN=wechat-test -days 1 -out ' . escapeshellarg($certFile) . ' 2>&1', $certOut, $certCode);
$apiKey = '0123456789abcdef0123456789abcdef';
$wxConfig = ['mch_id' => '1900000001', 'app_id' => 'wx-test', 'api_v3_key' => $apiKey, 'merchant_private_key_path' => $privateFile, 'merchant_cert_path' => $publicFile, 'platform_cert_path' => $publicFile, 'serial_no' => 'TEST-SERIAL'];
$wx = new LiveWechatProvider($wxConfig);
$auth = $wx->authorization('POST', '/v3/pay/transactions/native', '{"test":1}');
pl_check('微信 APIv3 请求签名头', str_starts_with($auth, 'WECHATPAY2-SHA256-RSA2048 ') && str_contains($auth, 'signature="') && str_contains($auth, 'serial_no="TEST-SERIAL"'));
$plain = json_encode(['out_trade_no' => 'WX-LIVE-1', 'transaction_id' => 'WX-TRADE-1', 'trade_state' => 'SUCCESS', 'amount' => ['total' => 10050]], JSON_UNESCAPED_UNICODE);
$nonce = random_bytes(12);
$cipher = openssl_encrypt($plain, 'aes-256-gcm', $apiKey, OPENSSL_RAW_DATA, $nonce, $tag, 'transaction');
$payload = ['id' => 'notify-1', 'event_type' => 'TRANSACTION.SUCCESS', 'resource' => ['algorithm' => 'AEAD_AES_256_GCM', 'ciphertext' => base64_encode($cipher . $tag), 'nonce' => base64_encode($nonce), 'associated_data' => 'transaction']];
$body = json_encode($payload, JSON_UNESCAPED_UNICODE);
$ts = (string) time(); $nonceHeader = bin2hex(random_bytes(8));
$signature = ''; openssl_sign($ts . "\n" . $nonceHeader . "\n" . $body . "\n", $signature, $privatePem, OPENSSL_ALGO_SHA256);
$headers = ['wechatpay-timestamp' => $ts, 'wechatpay-nonce' => $nonceHeader, 'wechatpay-signature' => base64_encode($signature), 'wechatpay-serial' => 'TEST'];
$parsed = $wx->parseNotify($headers, $payload);
pl_check('微信 APIv3 回调验签与 AES-GCM 解密', ($parsed['out_trade_no'] ?? '') === 'WX-LIVE-1' && (float) ($parsed['amount'] ?? 0) === 100.5 && !empty($parsed['success']));
$tampered = $payload; $tampered['event_type'] = 'OTHER';
pl_check('微信回调防篡改', $wx->verifyNotify($headers, $tampered) === false);
$rawSpaced = str_replace(':', ': ', $body);
$spacedSig = ''; openssl_sign($ts . "\n" . $nonceHeader . "\n" . $rawSpaced . "\n", $spacedSig, $privatePem, OPENSSL_ALGO_SHA256);
$spacedHeaders = ['wechatpay-timestamp' => $ts, 'wechatpay-nonce' => $nonceHeader, 'wechatpay-signature' => base64_encode($spacedSig)];
pl_check('微信回调原始报文验签', $wx->verifyNotify($spacedHeaders, $payload, $rawSpaced) === true && $wx->verifyNotify($spacedHeaders, $payload) === false);
$staleTs = (string) (time() - 600);
$staleSig = ''; openssl_sign($staleTs . "\n" . $nonceHeader . "\n" . $body . "\n", $staleSig, $privatePem, OPENSSL_ALGO_SHA256);
$staleHeaders = ['wechatpay-timestamp' => $staleTs, 'wechatpay-nonce' => $nonceHeader, 'wechatpay-signature' => base64_encode($staleSig)];
pl_check('微信回调时间窗防重放', $wx->verifyNotify($staleHeaders, $payload, $body) === false);

// 银联全渠道：表单签名 + 后台通知验签
$upConfig = ['mer_id' => 'UP-TEST-MER', 'cert_path' => $privateFile, 'cert_password' => '', 'public_cert_path' => $publicFile, 'cert_id' => 'UP-CERT', 'gateway' => 'https://gateway.95516.com/gateway/api/frontTransReq.do'];
$up = new LiveUnionPayProvider($upConfig);
$upForm = $up->create(['out_trade_no' => 'UP-LIVE-1', 'amount' => 88.8, 'notify_url' => '/demands/pay/notify/unionpay']);
pl_check('银联网关表单签名', ($upForm['form_params']['signature'] ?? '') !== '' && ($upForm['form_params']['txnAmt'] ?? '') === '8880');
$upNotify = ['orderId' => 'UP-LIVE-1', 'queryId' => 'UP-TRADE-1', 'respCode' => '00', 'txnAmt' => '8880', 'txnTime' => date('YmdHis')];
$upCanonical = $upNotify; ksort($upCanonical); $upPairs = []; foreach ($upCanonical as $k => $v) { $upPairs[] = $k . '=' . $v; }
$upSignature = ''; openssl_sign(implode('&', $upPairs), $upSignature, $privatePem, OPENSSL_ALGO_SHA256);
$upNotify['signature'] = base64_encode($upSignature);
pl_check('银联回调验签与解析', $up->verifyNotify([], $upNotify) === true && ($up->parseNotify([], $upNotify)['out_trade_no'] ?? '') === 'UP-LIVE-1' && (float) ($up->parseNotify([], $upNotify)['amount'] ?? 0) === 88.8);
$upTampered = $upNotify; $upTampered['txnAmt'] = '9999';
pl_check('银联回调防篡改', $up->verifyNotify([], $upTampered) === false);
$mockFactory = new PaymentProviderFactory(['mode' => 'mock', 'providers' => []]);
$liveFactory = new PaymentProviderFactory(['mode' => 'live', 'providers' => []]);
pl_check('支付渠道工厂 mock/live 切换', $mockFactory->make('alipay') instanceof MockAlipayProvider && $liveFactory->make('alipay') instanceof LiveAlipayProvider && $liveFactory->make('wechat') instanceof LiveWechatProvider && $liveFactory->make('unionpay') instanceof LiveUnionPayProvider);

@unlink($privateFile); @unlink($publicFile); @unlink($certFile);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
