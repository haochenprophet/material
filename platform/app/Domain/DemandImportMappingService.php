<?php
declare(strict_types=1);

/** 需求导入列映射配置：按用户保存/复用。 */
final class DemandImportMappingService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string,int> $mapping @param array<int,string> $headers */
    public function save(int $ownerId, string $name, array $mapping, array $headers): array
    {
        $name = trim($name);
        if ($ownerId < 1) { throw new InvalidArgumentException('请先登录'); }
        if ($name === '' || mb_strlen($name) > 80) { throw new InvalidArgumentException('映射名称必填且不超过 80 字'); }
        if (!isset($mapping['title'], $mapping['material_part'], $mapping['quantity'])) { throw new InvalidArgumentException('映射至少包含需求标题、料号、数量'); }
        $clean = [];
        foreach ($mapping as $field => $index) { $clean[(string) $field] = (int) $index; }
        $now = date('Y-m-d H:i:s');
        $existing = $this->pdo->prepare('SELECT id FROM sc_demand_import_mapping WHERE owner_id=? AND name=?');
        $existing->execute([$ownerId, $name]);
        $existingId = (int) ($existing->fetchColumn() ?: 0);
        if ($existingId > 0) {
            $this->pdo->prepare('UPDATE sc_demand_import_mapping SET mapping_json=?,headers_json=?,updated_at=? WHERE id=?')
                ->execute([json_encode($clean, JSON_UNESCAPED_UNICODE), json_encode(array_values($headers), JSON_UNESCAPED_UNICODE), $now, $existingId]);
        } else {
            $this->pdo->prepare('INSERT INTO sc_demand_import_mapping (owner_id,name,mapping_json,headers_json,created_at,updated_at) VALUES (?,?,?,?,?,?)')
                ->execute([$ownerId, $name, json_encode($clean, JSON_UNESCAPED_UNICODE), json_encode(array_values($headers), JSON_UNESCAPED_UNICODE), $now, $now]);
        }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_import_mapping WHERE owner_id=? AND name=?');
        $stmt->execute([$ownerId, $name]);
        return $this->cast($stmt->fetch(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return array<int,array<string,mixed>> */
    public function listFor(int $ownerId): array
    {
        if ($ownerId < 1) { return []; }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_import_mapping WHERE owner_id=? ORDER BY updated_at DESC,id DESC LIMIT 50');
        $stmt->execute([$ownerId]);
        return array_map(fn (array $row): array => $this->cast($row), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    public function find(int $ownerId, int $id): ?array
    {
        if ($ownerId < 1 || $id < 1) { return null; }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_import_mapping WHERE owner_id=? AND id=?');
        $stmt->execute([$ownerId, $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->cast($row) : null;
    }

    private function cast(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'name' => (string) ($row['name'] ?? ''),
            'mapping' => json_decode((string) ($row['mapping_json'] ?? '{}'), true) ?: [],
            'headers' => json_decode((string) ($row['headers_json'] ?? '[]'), true) ?: [],
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }
}
