<?php
declare(strict_types=1);

/**
 * 资源查询 API：物料/企业/库存的分页查询契约（游标分页，读模型/仓储注入）。
 * 返回 [status, body]；不直连数据库，便于 API 层与测试复用。
 */
final class ScaleResourceApi
{
    /** @var callable(string $q,?string $cursor,int $limit):array{items:array,next_cursor:?string} */
    private $materials;
    /** @var callable(string $role,?string $cursor,int $limit):array{items:array,next_cursor:?string} */
    private $enterprises;
    /** @var callable(int $warehouseId,int $limit):array{items:array} */
    private $inventory;

    public function __construct(callable $materials, callable $enterprises, callable $inventory)
    {
        $this->materials = $materials;
        $this->enterprises = $enterprises;
        $this->inventory = $inventory;
    }

    /** GET /api/v1/materials?q=&cursor=&limit= */
    public function materials(array $query): array
    {
        $limit = $this->limit($query['limit'] ?? 24);
        $cursor = isset($query['cursor']) && is_string($query['cursor']) && $query['cursor'] !== '' ? $query['cursor'] : null;
        if ($cursor !== null && CursorPaginator::decode($cursor) === null) {
            return [400, ['ok' => false, 'error' => 'invalid_cursor']];
        }
        $result = ($this->materials)((string) ($query['q'] ?? ''), $cursor, $limit);
        return [200, ['ok' => true, 'data' => ['items' => array_values((array) ($result['items'] ?? [])), 'next_cursor' => $result['next_cursor'] ?? null, 'limit' => $limit]]];
    }

    /** GET /api/v1/enterprises?role=&cursor=&limit= */
    public function enterprises(array $query): array
    {
        $role = (string) ($query['role'] ?? '');
        if ($role !== '' && !in_array($role, PartyRole::ROLES, true)) {
            return [422, ['ok' => false, 'error' => 'invalid_role']];
        }
        $limit = $this->limit($query['limit'] ?? 24);
        $result = ($this->enterprises)($role, isset($query['cursor']) ? (string) $query['cursor'] : null, $limit);
        return [200, ['ok' => true, 'data' => ['items' => array_values((array) ($result['items'] ?? [])), 'next_cursor' => $result['next_cursor'] ?? null, 'limit' => $limit]]];
    }

    /** GET /api/v1/inventory?warehouse=&limit= */
    public function inventory(array $query): array
    {
        $warehouse = (int) ($query['warehouse'] ?? 0);
        if ($warehouse < 1) {
            return [400, ['ok' => false, 'error' => 'warehouse_required']];
        }
        $limit = $this->limit($query['limit'] ?? 50);
        $result = ($this->inventory)($warehouse, $limit);
        return [200, ['ok' => true, 'data' => ['items' => array_values((array) ($result['items'] ?? [])), 'limit' => $limit]]];
    }

    private function limit(mixed $raw): int
    {
        $n = (int) $raw;
        return max(1, min(100, $n > 0 ? $n : 24));
    }

    public static function routes(): array
    {
        return ['GET /api/v1/materials', 'GET /api/v1/enterprises', 'GET /api/v1/inventory'];
    }

    public static function rules(): array
    {
        return [
            '列表一律游标分页，禁止 offset 深分页',
            'limit 1–100，非法游标 400，非法角色 422',
            '响应统一 {ok,data:{items,next_cursor,limit}}',
            '只读端点，不写库、不跨分片 JOIN',
        ];
    }
}
