<?php
declare(strict_types=1);

/**
 * 搜索索引文档构造器：物料/企业 → OpenSearch 文档（确定性、可哈希去重）。
 * 只构造文档，不发请求；同步由 SearchSyncPlan + outbox 消费者完成。
 */
final class SearchDocBuilder
{
    public const INDEX_MATERIAL = 'materials_v1';
    public const INDEX_ENTERPRISE = 'enterprises_v1';

    /**
     * @param array<string,mixed> $row material 行（id/name/part_number/category_id/brand_id/status/updated_at）
     * @param array<int,array{attr_code:string,value_text?:?string,value_num?:?float,weight?:int}> $attrs
     * @return array<string,mixed>
     */
    public static function materialDoc(array $row, array $attrs = []): array
    {
        $id = (int) ($row['id'] ?? 0);
        if ($id < 1) {
            throw new InvalidArgumentException('物料文档缺少 id');
        }
        $facets = [];
        foreach ($attrs as $a) {
            $code = (string) ($a['attr_code'] ?? '');
            if ($code === '') {
                continue;
            }
            if (isset($a['value_num']) && $a['value_num'] !== null && is_numeric((string) $a['value_num'])) {
                $facets[$code] = (float) $a['value_num'];
            } else {
                $facets[$code] = (string) ($a['value_text'] ?? '');
            }
        }
        $doc = [
            'id' => $id,
            'type' => 'material',
            'index' => self::INDEX_MATERIAL,
            'title' => trim((string) ($row['name'] ?? '')),
            'part_number' => strtoupper(trim((string) ($row['part_number'] ?? ''))),
            'category_id' => (int) ($row['category_id'] ?? 0),
            'brand_id' => (int) ($row['brand_id'] ?? 0),
            'status' => (string) ($row['status'] ?? ($row['lifecycle_status'] ?? '')),
            'facets' => $facets,
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
        $doc['hash'] = self::hash($doc);
        return $doc;
    }

    /**
     * @param array<string,mixed> $row 企业行
     * @param array<int,string> $roles 角色 code 列表
     * @param array<string,mixed> $metric 最新指标（gmv/order_count/response_rate/delivery_score/quality_score）
     * @return array<string,mixed>
     */
    public static function enterpriseDoc(array $row, array $roles = [], array $metric = []): array
    {
        $id = (int) ($row['id'] ?? 0);
        if ($id < 1) {
            throw new InvalidArgumentException('企业文档缺少 id');
        }
        $validRoles = array_values(array_intersect(PartyRole::ROLES, array_map('strval', $roles)));
        $doc = [
            'id' => $id,
            'type' => 'enterprise',
            'index' => self::INDEX_ENTERPRISE,
            'title' => trim((string) ($row['name'] ?? '')),
            'code' => (string) ($row['code'] ?? ''),
            'roles' => $validRoles,
            'enterprise_type' => (string) ($row['enterprise_type'] ?? ''),
            'industry' => (string) ($row['industry'] ?? ''),
            'region' => (string) ($row['region'] ?? ''),
            'scale' => (string) ($row['scale'] ?? ''),
            'credit_level' => (string) ($row['credit_level'] ?? ''),
            'status' => (string) ($row['status'] ?? ''),
            'metrics' => [
                'gmv' => (float) ($metric['gmv'] ?? 0),
                'order_count' => (int) ($metric['order_count'] ?? 0),
                'response_rate' => (float) ($metric['response_rate'] ?? 0),
                'delivery_score' => (float) ($metric['delivery_score'] ?? 0),
                'quality_score' => (float) ($metric['quality_score'] ?? 0),
            ],
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
        $doc['hash'] = self::hash($doc);
        return $doc;
    }

    /** 规范化 JSON 哈希（字段顺序固定，便于幂等 upsert 判断是否需要重建索引） */
    public static function hash(array $doc): string
    {
        unset($doc['hash']);
        ksort($doc);
        return hash('sha256', json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
    }

    /** 是否需要更新索引：hash 不同即需要 */
    public static function shouldUpsert(array $newDoc, ?array $existingDoc): bool
    {
        if ($existingDoc === null) {
            return true;
        }
        return ($existingDoc['hash'] ?? '') !== ($newDoc['hash'] ?? '');
    }
}
