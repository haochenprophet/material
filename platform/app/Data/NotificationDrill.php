<?php
declare(strict_types=1);

/**
 * 通知发送演练：入队样例 → worker 消费 → 报告（不发真实消息，gateway 注入 dry-run）。
 */
final class NotificationDrill
{
    public function __construct(private readonly NotificationQueue $queue, private readonly NotificationWorker $worker)
    {
    }

    /**
     * @param array<int,array{template:string,channel:string,recipient:string,vars:array<string,string|int>,key:string}> $samples
     * @return array{queued:int,deduped:int,skipped:int,worker:array<string,mixed>,report:array<string,mixed>}
     */
    public function run(array $samples): array
    {
        $queued = 0;
        $deduped = 0;
        $skipped = 0;
        foreach ($samples as $s) {
            $r = $this->queue->enqueue((string) $s['template'], (string) $s['channel'], (string) $s['recipient'], (array) $s['vars'], ['drill' => true], (string) $s['key']);
            if ($r['ok'] !== true) {
                $skipped++;
            } elseif ($r['deduped']) {
                $deduped++;
            } else {
                $queued++;
            }
        }
        $worker = $this->worker->run(100, 20);
        return [
            'queued' => $queued,
            'deduped' => $deduped,
            'skipped' => $skipped,
            'worker' => $worker,
            'report' => ['at' => date('c'), 'stats' => $this->queue->stats()],
        ];
    }

    /** 标准演练样例（邀请/认证/告警，三渠道各一） */
    public static function samples(string $runKey = 'drill-1'): array
    {
        return [
            ['template' => 'party_invitation', 'channel' => 'email', 'recipient' => 'buyer@example.test', 'vars' => ['inviter' => '张三', 'enterprise' => '演练企业', 'role' => 'buyer', 'link' => 'https://x.test/i/1', 'ttl' => 72], 'key' => $runKey . ':inv-email'],
            ['template' => 'party_invitation', 'channel' => 'sms', 'recipient' => '13800000000', 'vars' => ['inviter' => '张三', 'enterprise' => '演练企业', 'role' => 'seller', 'link' => 'https://x.test/i/2', 'ttl' => 24], 'key' => $runKey . ':inv-sms'],
            ['template' => 'kyc_verified', 'channel' => 'inapp', 'recipient' => 'user:100', 'vars' => ['enterprise' => '演练企业'], 'key' => $runKey . ':kyc'],
            ['template' => 'scale_alert', 'channel' => 'inapp', 'recipient' => 'ops', 'vars' => ['level' => 'WARN', 'message' => '演练告警', 'at' => 'now'], 'key' => $runKey . ':alert'],
        ];
    }

    public static function rules(): array
    {
        return [
            '演练使用 test 域名/演示手机号，不触达真实用户',
            '幂等：同 runKey 重复演练不入队重复消息',
            '演练只验证入队→消费→状态回写链路',
            '演练不清理 outbox（保留审计），清理需人工确认',
        ];
    }
}
