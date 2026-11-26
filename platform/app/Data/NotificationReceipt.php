<?php
declare(strict_types=1);

/**
 * 通知回执处理：把网关异步回执（message_id/成功/失败）写回 outbox，并重置可重投失败项。
 */
final class NotificationReceipt
{
    public function __construct(private readonly NotificationQueue $queue)
    {
    }

    /**
     * @param array<int,array{id:int,ok:bool,error?:string}> $receipts
     * @return array{sent:int,failed:int,ignored:int}
     */
    public function apply(array $receipts): array
    {
        $out = ['sent' => 0, 'failed' => 0, 'ignored' => 0];
        foreach ($receipts as $r) {
            $id = (int) ($r['id'] ?? 0);
            if ($id < 1) {
                $out['ignored']++;
                continue;
            }
            if (($r['ok'] ?? false) === true) {
                $this->queue->markSent($id) ? $out['sent']++ : $out['ignored']++;
            } else {
                // 仅对仍处于 pending 的行改失败状态（已发送的忽略，避免回执乱序覆盖）
                $this->queue->markFailed($id, (string) ($r['error'] ?? 'receipt_failed')) ? $out['failed']++ : $out['ignored']++;
            }
        }
        return $out;
    }

    /**
     * 重投：把 failed 行重置为 pending（attempts 归零），仅用于人工确认后的重投。
     * @return int 重置条数
     */
    public function requeueFailed(int $limit = 50): int
    {
        return $this->queue->retryFailed($limit);
    }

    public static function rules(): array
    {
        return [
            '回执只对 pending 行生效，sent/failed 不重复覆盖',
            '失败回执记录错误原因，不删除消息',
            '重投前需人工确认（重置 failed→pending）',
            '回执幂等：重复回执忽略',
        ];
    }
}
