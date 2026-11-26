<?php
declare(strict_types=1);

/**
 * OpenSearch bulk 请求构造：把 SearchSyncPlan 的批次转成 NDJSON 文本与大小统计。
 * 只构造请求体，不发 HTTP；发送由 outbox 消费者（P1）负责。
 */
final class SearchBulkBuilder
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    /**
     * @param array<int,array{type:string,id:int,op:string,index:string,payload:array}> $ops
     * @return array{body:string,lines:int,bytes:int,actions:array<string,int>}
     */
    public static function build(array $ops): array
    {
        $lines = [];
        $actions = ['upsert' => 0, 'tombstone' => 0];
        foreach ($ops as $op) {
            $opName = (string) ($op['op'] ?? '');
            if (!isset($actions[$opName])) {
                throw new InvalidArgumentException('非法 bulk 操作：' . $opName);
            }
            $index = (string) ($op['index'] ?? '');
            if ($index === '') {
                throw new InvalidArgumentException('bulk 操作缺少 index');
            }
            $id = (int) ($op['id'] ?? 0);
            if ($id < 1) {
                throw new InvalidArgumentException('bulk 操作缺少 id');
            }
            $actions[$opName]++;
            if ($opName === 'tombstone') {
                // 软删：标记文档删除态，不物理删索引文档
                $lines[] = json_encode(['update' => ['_index' => $index, '_id' => (string) $id]], JSON_UNESCAPED_UNICODE);
                $lines[] = json_encode(['doc' => ['status' => 'tombstone', 'deleted_at' => date('c')], 'doc_as_upsert' => true], JSON_UNESCAPED_UNICODE);
            } else {
                $lines[] = json_encode(['index' => ['_index' => $index, '_id' => (string) $id]], JSON_UNESCAPED_UNICODE);
                $lines[] = json_encode((array) ($op['payload'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        $body = $lines === [] ? '' : implode("\n", $lines) . "\n";
        return ['body' => $body, 'lines' => count($lines), 'bytes' => strlen($body), 'actions' => $actions];
    }

    /** 超过 bulk 上限时按条数/字节拆分（简化：先按条数，父流程再按字节二次切） */
    public static function chunk(array $ops, int $maxOps = 500, int $maxBytes = self::MAX_BYTES): array
    {
        if ($maxOps < 1) {
            throw new InvalidArgumentException('maxOps 必须 ≥ 1');
        }
        $chunks = [];
        $current = [];
        $currentBytes = 0;
        foreach ($ops as $op) {
            $size = strlen((string) json_encode($op, JSON_UNESCAPED_UNICODE)) + 2;
            if ($current !== [] && (count($current) >= $maxOps || $currentBytes + $size > $maxBytes)) {
                $chunks[] = $current;
                $current = [];
                $currentBytes = 0;
            }
            $current[] = $op;
            $currentBytes += $size;
        }
        if ($current !== []) {
            $chunks[] = $current;
        }
        return $chunks;
    }

    public static function rules(): array
    {
        return [
            'bulk 单批 ≤ 500 条且 ≤ 8MB，失败整批重试',
            'tombstone 用 update+doc_as_upsert 软删，不物理删除索引文档',
            '每行 NDJSON 必须独立 UTF-8 编码，禁止换行符破坏协议',
            '构造与发送分离：本类不发请求，发送面单独限流与重试',
        ];
    }
}
