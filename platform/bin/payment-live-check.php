<?php
declare(strict_types=1);
/**
 * 真实支付配置就绪检查：不发起网络请求、不输出密钥。
 *   php platform/bin/payment-live-check.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$readiness = (new PaymentLiveReadinessService())->readiness();
echo json_encode($readiness, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
try {
    if (Database::configured()) {
        $audit = (new PaymentReadinessAuditService(Database::pdo()))->record();
        echo 'audit: #' . (int) $audit['id'] . ' mode=' . $audit['mode'] . ' ready=' . $audit['ready'] . '/' . $audit['total'] . PHP_EOL;
    }
} catch (Throwable $e) {
    echo 'audit: skipped (' . $e->getMessage() . ')' . PHP_EOL;
}
if (($readiness['mode'] ?? 'mock') === 'live') {
    $ready = true;
    foreach ((array) ($readiness['providers'] ?? []) as $provider) { if (empty($provider['ready'])) { $ready = false; } }
    exit($ready ? 0 : 1);
}
echo "当前 PAYMENT_MODE=mock；配置真实证书后切换 live。\n";
exit(0);
