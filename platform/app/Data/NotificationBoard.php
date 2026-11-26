<?php
declare(strict_types=1);

/**
 * 通知看板：outbox 统计 + 失败样本 + 最近发送（给运维/后台只读展示）。
 */
final class NotificationBoard
{
    /**
     * @param array<string,int> $stats NotificationQueue::stats()
     * @param array<int,array<string,mixed>> $rows outbox 行（最近 N 条）
     * @return array{stats:array<string,int>,total:int,failed_samples:array<int,array<string,mixed>>,health:string}
     */
    public static function build(array $stats, array $rows = []): array
    {
        $total = array_sum($stats);
        $failed = [];
        foreach ($rows as $r) {
            if ((string) ($r['status'] ?? '') === 'failed' && count($failed) < 5) {
                $failed[] = [
                    'id' => (int) ($r['id'] ?? 0),
                    'channel' => (string) ($r['channel'] ?? ''),
                    'template' => (string) ($r['template'] ?? ''),
                    'attempts' => (int) ($r['attempts'] ?? 0),
                    'error' => mb_substr((string) ($r['last_error'] ?? ''), 0, 80),
                ];
            }
        }
        $pending = (int) ($stats['pending'] ?? 0);
        $health = $total === 0 ? 'idle' : ($pending > 500 ? 'backlog' : (($stats['failed'] ?? 0) > 0 ? 'attention' : 'healthy'));
        return ['stats' => $stats, 'total' => $total, 'failed_samples' => $failed, 'health' => $health];
    }

    public static function rules(): array
    {
        return [
            '只读展示，不触发发送与重投',
            'pending >500 视为积压（backlog）',
            '失败样本只展示前 5 条与截断错误信息',
            '看板统计与实际 outbox 一致',
        ];
    }
}
