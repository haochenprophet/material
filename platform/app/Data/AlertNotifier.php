<?php
declare(strict_types=1);

/**
 * 告警通知消费者：把 AlertSink 的告警转成运维通知（critical→邮件+站内；warn→站内）。
 * 幂等：dedupe_key = alert:code:message，重复告警不重复入队。
 */
final class AlertNotifier
{
    public function __construct(private readonly NotificationQueue $queue, private readonly string $opsRecipient = 'ops@local.invalid')
    {
    }

    /**
     * @param array<int,array{level:string,code:string,message:string,at?:string}> $alerts
     * @return array{queued:int,deduped:int,skipped:int}
     */
    public function consume(array $alerts): array
    {
        $out = ['queued' => 0, 'deduped' => 0, 'skipped' => 0];
        foreach ($alerts as $a) {
            $level = (string) ($a['level'] ?? '');
            $code = (string) ($a['code'] ?? '');
            if (!in_array($level, ['warn', 'critical'], true) || $code === '') {
                $out['skipped']++;
                continue;
            }
            $vars = ['level' => strtoupper($level), 'message' => (string) ($a['message'] ?? ''), 'at' => (string) ($a['at'] ?? date('c'))];
            $channels = $level === 'critical' ? ['email', 'inapp'] : ['inapp'];
            foreach ($channels as $channel) {
                $recipient = $channel === 'email' ? $this->opsRecipient : 'ops';
                $r = $this->queue->enqueue('scale_alert', $channel, $recipient, $vars, ['code' => $code, 'level' => $level], 'alert:' . $code . ':' . (string) ($a['message'] ?? ''));
                if ($r['ok'] !== true) {
                    $out['skipped']++;
                } elseif ($r['deduped']) {
                    $out['deduped']++;
                } else {
                    $out['queued']++;
                }
            }
        }
        return $out;
    }

    public static function rules(): array
    {
        return [
            'critical 走邮件+站内，warn 只走站内',
            '按 code+message 幂等，重复告警不重复打扰',
            '通知只入 outbox，发送由 worker 负责',
            '运维接收人可配置，不硬编码真实邮箱',
        ];
    }
}
