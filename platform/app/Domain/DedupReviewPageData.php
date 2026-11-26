<?php
declare(strict_types=1);

/**
 * 去重复核后台页数据：待复核候选（分页）+ 统计 + 批量决策提示。
 */
final class DedupReviewPageData
{
    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array{items:array<int,array<string,mixed>>,stats:array<string,int>,total:int,empty:bool,page:int,next_page:?int}
     */
    public static function build(array $rows, int $page = 1, int $pageSize = 20): array
    {
        $page = max(1, $page);
        $pageSize = max(1, min(100, $pageSize));
        $stats = ['open' => 0, 'merged' => 0, 'dismissed' => 0];
        foreach ($rows as $r) {
            $s = (string) ($r['status'] ?? 'open');
            if (isset($stats[$s])) {
                $stats[$s]++;
            }
        }
        $open = array_values(array_filter($rows, static fn (array $r): bool => (string) ($r['status'] ?? 'open') === 'open'));
        $offset = ($page - 1) * $pageSize;
        $items = array_slice($open, $offset, $pageSize);
        $next = ($offset + $pageSize) < count($open) ? $page + 1 : null;
        $items = array_map(static fn (array $r): array => [
            'id' => (int) ($r['id'] ?? 0),
            'dedup_key' => substr((string) ($r['dedup_key'] ?? ''), 0, 12),
            'material_id' => (int) ($r['material_id'] ?? 0),
            'matched_material_id' => (int) ($r['matched_material_id'] ?? 0),
            'score' => (float) ($r['score'] ?? 0),
            'created_at' => (string) ($r['created_at'] ?? ''),
        ], $items);
        return ['items' => $items, 'stats' => $stats, 'total' => count($open), 'empty' => $open === [], 'page' => $page, 'next_page' => $next];
    }

    /** 决策按钮（合并必须写依据） */
    public static function actions(): array
    {
        return [
            'merged' => ['label' => '确认同物（待合并）', 'require_note' => true],
            'dismissed' => ['label' => '误报', 'require_note' => false],
        ];
    }

    /** 合并执行边界：后台只做复核，不自动合并/删除物料 */
    public static function boundaries(): array
    {
        return [
            '后台只记录复核结论，不执行合并',
            '合并需人工确认后走物料停用/迁移流程',
            '不提供删除按钮，误报仅置 dismissed',
        ];
    }
}
