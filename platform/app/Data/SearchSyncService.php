<?php
declare(strict_types=1);

/**
 * 搜索同步服务：SearchSyncPlan 批次 → SearchBulkBuilder → 注入式发送器（HTTP 由调用方提供）。
 * 发送失败按策略重试；全部失败返回失败汇总，不抛穿（由调用方决定告警）。
 */
final class SearchSyncService
{
    /** @var callable */
    private $sender;

    public function __construct(callable $sender, private readonly int $maxAttempts = 3)
    {
        if ($maxAttempts < 1 || $maxAttempts > 10) {
            throw new InvalidArgumentException('重试次数必须在 1–10');
        }
        $this->sender = $sender;
    }

    /**
     * @param array<int,array{type:string,id:int,op:string,payload?:array}> $events
     * @return array{batches:int,sent:int,failed:int,retried:int,dead:int,lines:int}
     */
    public function sync(array $events): array
    {
        $plan = SearchSyncPlan::plan($events, 500);
        $out = ['batches' => count($plan['batches']), 'sent' => 0, 'failed' => 0, 'retried' => 0, 'dead' => 0, 'lines' => 0];
        foreach ($plan['batches'] as $batch) {
            $bulk = SearchBulkBuilder::build($batch);
            $out['lines'] += $bulk['lines'];
            $ok = false;
            for ($attempt = 1; $attempt <= $this->maxAttempts; $attempt++) {
                if ($attempt > 1) {
                    $out['retried']++;
                }
                try {
                    $result = ($this->sender)($bulk);
                } catch (Throwable $e) {
                    $result = ['ok' => false, 'status' => 0, 'error' => $e->getMessage()];
                }
                if (($result['ok'] ?? false) === true) {
                    $ok = true;
                    break;
                }
                $status = (int) ($result['status'] ?? 0);
                if ($status >= 400 && $status < 500 && $status !== 429) {
                    break;
                }
            }
            if ($ok) {
                $out['sent']++;
            } else {
                $out['failed']++;
                $out['dead'] += count($batch);
            }
        }
        return $out;
    }

    public static function retryDelayMs(int $attempt): int
    {
        if ($attempt < 1) {
            throw new InvalidArgumentException('attempt 必须 ≥ 1');
        }
        return (int) min(30_000, 200 * (2 ** min(6, $attempt - 1)));
    }

    public static function rules(): array
    {
        return [
            '4xx（非 429）不重试，直接进失败汇总',
            '429/5xx/网络异常按指数退避重试，最多 3 次',
            '失败批次保留原 ID，可人工重放；不删除索引文档',
            '发送器由调用方注入，便于测试与替换（HTTP/队列）',
        ];
    }
}
