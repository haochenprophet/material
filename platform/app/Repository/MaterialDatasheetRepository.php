<?php
declare(strict_types=1);

/**
 * 规格书只读仓储：物料 / listing / 历史 material_attachment。
 *
 * - 只读、参数绑定，不写库、不删数据；
 * - 对历史库缺失列（如 material_attachment.deleted_at）做降级查询，避免阻断详情页；
 * - 所有异常降级为空结果，规格书入口不能让商品详情页 500。
 */
final class MaterialDatasheetRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed>|null */
    public function material(int $materialId): ?array
    {
        if ($materialId < 1) {
            return null;
        }
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM material WHERE id=? LIMIT 1');
            $stmt->execute([$materialId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return null;
        }
        if (!is_array($row) || trim((string) ($row['deleted_at'] ?? '')) !== '') {
            return null;
        }
        return $row;
    }

    /**
     * 按 listing 反查物料（不限 status：卖家可在审核中预览自己的规格书，权限由调用方判定）。
     * @return array{listing:array<string,mixed>,material:?array}|null
     */
    public function listing(int $listingId): ?array
    {
        if ($listingId < 1) {
            return null;
        }
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM listing WHERE id=? LIMIT 1');
            $stmt->execute([$listingId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return null;
        }
        if (!is_array($row) || trim((string) ($row['deleted_at'] ?? '')) !== '') {
            return null;
        }
        return [
            'listing' => $row,
            'material' => $this->material((int) ($row['material_id'] ?? 0)),
        ];
    }

    /**
     * 历史规格书资产：material_attachment.type=datasheet（软删过滤；缺列时降级）。
     * @return array<int,array<string,mixed>>
     */
    public function legacyAttachments(int $materialId, int $limit = 20): array
    {
        if ($materialId < 1) {
            return [];
        }
        $limit = max(1, min(50, $limit));
        $queries = [
            "SELECT id, material_id, type, path, mime, size, sha256, is_primary, sort, created_at FROM material_attachment WHERE material_id=? AND type='datasheet' AND deleted_at IS NULL ORDER BY is_primary DESC, sort ASC, id ASC LIMIT {$limit}",
            "SELECT id, material_id, type, path, mime, size, sha256, is_primary, sort, created_at FROM material_attachment WHERE material_id=? AND type='datasheet' ORDER BY is_primary DESC, sort ASC, id ASC LIMIT {$limit}",
            "SELECT id, material_id, type, path, mime, size FROM material_attachment WHERE material_id=? AND type='datasheet' ORDER BY id ASC LIMIT {$limit}",
        ];
        $rows = [];
        foreach ($queries as $sql) {
            try {
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([$materialId]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                break;
            } catch (Throwable) {
                continue;
            }
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || trim((string) ($row['path'] ?? '')) === '') {
                continue;
            }
            $out[] = $row;
        }
        return $out;
    }

    /** 品牌名（best-effort，缺表返回空串）。 */
    public function brandName(int $brandId): string
    {
        if ($brandId < 1) {
            return '';
        }
        try {
            $stmt = $this->pdo->prepare('SELECT name FROM brand WHERE id=? LIMIT 1');
            $stmt->execute([$brandId]);
            $name = $stmt->fetchColumn();
            return is_string($name) ? trim($name) : '';
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return '';
        }
    }
}
