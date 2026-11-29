<?php
declare(strict_types=1);
/**
 * 需求通知外发 worker：消费 sc_notification_outbox，通过通用 Webhook 网关发送邮件/短信/IM。
 * 网关地址：DEMAND_NOTIFY_WEBHOOK；未配置时只报告 gateway_not_configured，不伪造发送。
 *
 *   php platform/bin/demand-notify-worker.php --limit=50
 *   php platform/bin/demand-notify-worker.php --dry-run
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) { fwrite(STDERR, "数据库未配置\n"); exit(2); }
$arg = static function (string $name, ?string $default = null) use ($argv): ?string {
    foreach ($argv as $item) { if (str_starts_with($item, '--' . $name . '=')) { return substr($item, strlen($name) + 3); } }
    return $default;
};
$dryRun = in_array('--dry-run', $argv, true);
$limit = (int) ($arg('limit', '50') ?? 50);
$queue = new NotificationQueue(Database::pdo());
echo 'demand-notify-worker · ' . ($dryRun ? 'DRY-RUN' : 'EXECUTE') . PHP_EOL;
echo 'stats: ' . json_encode($queue->stats(), JSON_UNESCAPED_UNICODE) . PHP_EOL;
if ($dryRun) { exit(0); }
$webhook = (string) (getenv('DEMAND_NOTIFY_WEBHOOK') ?: getenv('NOTIFY_WEBHOOK'));
$gateway = static function (array $row) use ($webhook): array {
    if ($webhook === '') { return ['ok' => false, 'error' => 'gateway_not_configured']; }
    $payload = json_encode([
        'channel' => (string) ($row['channel'] ?? ''), 'recipient' => (string) ($row['recipient'] ?? ''),
        'template' => (string) ($row['template'] ?? ''), 'body' => (string) ($row['body'] ?? ''),
        'payload' => json_decode((string) ($row['payload_json'] ?? '{}'), true),
    ], JSON_UNESCAPED_UNICODE);
    if (function_exists('curl_init')) {
        $ch = curl_init($webhook);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code >= 200 && $code < 300 ? ['ok' => true] : ['ok' => false, 'error' => 'http_' . $code . ':' . mb_substr((string) $body, 0, 200)];
    }
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => $payload, 'timeout' => 10]]);
    $body = @file_get_contents($webhook, false, $ctx);
    return $body !== false ? ['ok' => true] : ['ok' => false, 'error' => 'gateway_request_failed'];
};
$result = (new NotificationWorker($queue, $gateway))->run($limit, 20);
echo 'result: ' . json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL;
echo 'stats_after: ' . json_encode($queue->stats(), JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit(0);
