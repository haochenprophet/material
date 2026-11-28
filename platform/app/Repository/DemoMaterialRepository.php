<?php
declare(strict_types=1);

/**
 * 演示实现。未来 PdoMaterialRepository 实现同一接口即可替换，页面不改。
 */
final class DemoMaterialRepository implements MaterialRepository
{
    public function all(int $limit = 0): array
    {
        $rows = DemoData::products();
        return $limit > 0 ? array_slice($rows, 0, $limit) : $rows;
    }

    public function find(string $id): ?array
    {
        return DemoData::product($id);
    }
}
