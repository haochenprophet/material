<?php
declare(strict_types=1);

/**
 * 搜索同步计划器：把 outbox 事件整理成批量索引操作（upsert/tombstone）。
 *
 * 规则：
 * - 同一 (type,id) 只保留最后一个事件（last-wins）；
 * - 删除事件转 tombstone（索引侧软删），**不物理删除索引文档**；
 * - 每批默认 500 条，便于批量 bulk 请求与失败重试；
 * - 未知事件类型/操作直接拒绝，避免污染索引。
 */
final class SearchSyncPlan
{
    public const BATCH = 500;
    public const TYPES = ['material', 'enterprise'];
    public const OPS = ['upsert', 'tombstone'];

    /**
     * @param array<int,array{type:string,id:int,op:string,payload?:array}> $events
     * @return array{batches:array<int,array<int,array{type:string,id:int,op:string,index:string,payload:array}>>,stats:array{received:int,deduped:int,tombstones:int,dropped:int}}
     */
    public static function plan(array $events, int $batch = self::BATCH): array
    {
        $batch = max(1, min(2000, $batch));
        $latest = [];
        $received = 0;
        $dropped = 0;
        foreach ($events as $e) {
            $received++;
            $type = (string) ($e['type'] ?? '');
            $id = (int) ($e['id'] ?? 0);
            $op = (string) ($e['op'] ?? '');
            if (!in_array($type, self::TYPES, true) || $id < 1 || !in_array($op, self::OPS, true)) {
                $dropped++;
                continue;
            }
            $latest[$type . ':' . $id] = ['type' => $type, 'id' => $id, 'op' => $op, 'payload' => (array) ($e['payload'] ?? [])];
        }
        $ops = array_values($latest);
        $batches = $ops === [] ? [] : array_chunk($ops, $batch);
        $tombstones = 0;
        foreach ($ops as $o) {
            if ($o['op'] === 'tombstone') { $tombstones++; }
        }
        $index = static fn (string $t): string => $t === 'material' ? SearchDocBuilder::INDEX_MATERIAL : SearchDocBuilder::INDEX_ENTERPRISE;
        $batches = array_map(static function (array $chunk) use ($index): array {
            return array_map(static fn (array $o): array => [
                'type' => $o['type'],
                'id' => $o['id'],
                'op' => $o['op'],
                'index' => $index($o['type']),
                'payload' => $o['payload'],
            ], $chunk);
        }, $batches);

        return [
            'batches' => $batches,
            'stats' => [
                'received' => $received,
                'deduped' => count($ops),
                'tombstones' => $tombstones,
                'dropped' => $dropped,
            ],
        ];
    }

    /** 单条事件是否合法（供 outbox 消费者入口快速校验） */
    public static function validEvent(array $e): bool
    {
        return in_array((string) ($e['type'] ?? ''), self::TYPES, true)
            && (int) ($e['id'] ?? 0) > 0
            && in_array((string) ($e['op'] ?? ''), self::OPS, true);
    }

    /** @return array<int,string> 边界说明 */
    public static function rules(): array
    {
        return [
            '索引只做 upsert 与 tombstone，物理删除索引文档需人工确认',
            '同一对象多事件 last-wins，避免乱序覆盖新值',
            '批量 500/批，失败按批重试，不重跑全量',
            '索引文档 hash 与源库一致才跳过，减少无效写入',
        ];
    }
}
