<?php
declare(strict_types=1);

/**
 * 通知 worker：取待发批次 → 注入式网关发送（邮件/短信/站内）→ 回写 sent/failed。
 * 只消费 outbox，不删除记录；无网关时安全跳过。
 */
final class NotificationWorker
{
    /** @param callable(array<string,mixed>):array{ok:bool,error?:string} $gateway */
    private $gateway;

    public function __construct(private readonly NotificationQueue $queue, callable|null $gateway = null)
    {
        $this->gateway = $gateway ?? static fn (array $row): array => ['ok' => false, 'error' => 'gateway_not_configured'];
    }

    /**
     * @return array{processed:int,sent:int,failed:int,skipped:int,batches:int}
     */
    public function run(int $limit = 50, int $maxBatches = 20): array
    {
        $limit = max(1, min(200, $limit));
        $maxBatches = max(1, min(100, $maxBatches));
        $out = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0, 'batches' => 0];
        for ($i = 0; $i < $maxBatches; $i++) {
            $rows = $this->queue->pending($limit);
            if ($rows === []) {
                break;
            }
            $out['batches']++;
            foreach ($rows as $row) {
                if (!in_array((string) $row['channel'], NotificationTemplate::CHANNELS, true)) {
                    $this->queue->skip((int) $row['id'], 'unknown_channel');
                    $out['skipped']++;
                    continue;
                }
                $out['processed']++;
                try {
                    $res = ($this->gateway)($row);
                } catch (Throwable $e) {
                    $res = ['ok' => false, 'error' => $e->getMessage()];
                }
                if (($res['ok'] ?? false) === true) {
                    $this->queue->markSent((int) $row['id']);
                    $out['sent']++;
                } else {
                    $this->queue->markFailed((int) $row['id'], (string) ($res['error'] ?? 'unknown'));
                    $out['failed']++;
                }
            }
        }
        return $out;
    }

    public static function rules(): array
    {
        return [
            'worker 只消费 pending，不改模板、不删记录',
            '网关异常按失败处理，队列负责退避重试',
            '未知渠道直接 skip，避免死循环',
            '发送成功写 sent_at，失败写 last_error + attempts',
        ];
    }
}
