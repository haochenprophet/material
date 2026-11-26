<?php
declare(strict_types=1);

/**
 * 游标分页器：把 keyset 分页封装成"编码游标 + SQL 片段 + 下一页判断"。
 *
 * 用于百万级列表（企业名录、物料列表、订单列表）：
 * - 禁止 LIMIT OFFSET 深分页；
 * - 游标里带排序键与方向，服务端不持久化状态；
 * - 游标可被前端原样回传，参数校验失败返回 null。
 */
final class CursorPaginator
{
    /**
     * @param array{id:int|string,sort?:string} $row
     */
    public static function encode(array $row): string
    {
        $id = (string) ($row['id'] ?? '');
        if ($id === '') {
            throw new InvalidArgumentException('游标缺少 id');
        }
        $payload = ['id' => $id, 'sort' => (string) ($row['sort'] ?? '')];
        return rtrim(strtr(base64_encode(json_encode($payload, JSON_UNESCAPED_UNICODE) ?: ''), '+/', '-_'), '=');
    }

    /** @return array{id:string,sort:string}|null */
    public static function decode(string $cursor): ?array
    {
        if ($cursor === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $cursor)) {
            return null;
        }
        $json = base64_decode(strtr($cursor, '-_', '+/') . str_repeat('=', (4 - strlen($cursor) % 4) % 4), true);
        if ($json === false) {
            return null;
        }
        $data = json_decode($json, true);
        if (!is_array($data) || !isset($data['id']) || $data['id'] === '') {
            return null;
        }
        return ['id' => (string) $data['id'], 'sort' => (string) ($data['sort'] ?? '')];
    }

    /**
     * 生成 keyset SQL 片段（含前导 AND，调用方拼在 WHERE 后）。
     * @return array{clause:string,args:array<int,mixed>}
     */
    public static function clause(?string $cursor, string $column = 'id', string $direction = 'desc'): array
    {
        $decoded = $cursor === null || $cursor === '' ? null : self::decode($cursor);
        if ($decoded === null) {
            return ['clause' => '', 'args' => []];
        }
        $op = strtolower($direction) === 'asc' ? '>' : '<';
        return ['clause' => " AND {$column} {$op} ?", 'args' => [$decoded['id']]];
    }

    /**
     * 判断是否还有下一页（传 limit+1 行，或传行数与 limit）。
     * @param array<int,mixed> $rows
     * @return array{items:array<int,mixed>,next_cursor:?string}
     */
    public static function paginate(array $rows, int $limit, string $direction = 'desc'): array
    {
        $limit = max(1, min(1000, $limit));
        $hasMore = count($rows) > $limit;
        $items = $hasMore ? array_slice($rows, 0, $limit) : $rows;
        $next = null;
        if ($hasMore && $items !== []) {
            $last = $items[count($items) - 1];
            $row = is_array($last) ? $last : ['id' => $last];
            $next = self::encode(['id' => $row['id'] ?? '', 'sort' => $direction]);
        }
        return ['items' => $items, 'next_cursor' => $next];
    }

    /** 游标深度保护：超过阈值提示改用搜索/筛选（防止变相深分页） */
    public static function assertPages(int $page, int $maxPages = 1000): void
    {
        if ($page < 0) {
            throw new InvalidArgumentException('页码不能为负');
        }
        if ($page > $maxPages) {
            throw new DomainException('翻页过深，请改用搜索或筛选条件');
        }
    }
}
