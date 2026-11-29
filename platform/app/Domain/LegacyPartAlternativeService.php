<?php
declare(strict_types=1);

/** 旧库料号替代推荐：同品类/子类，优先同封装、同参数。 */
final class LegacyPartAlternativeService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function recommend(string $partNumber, int $limit = 5): array
    {
        $partNumber = trim($partNumber);
        if ($partNumber === '') { return []; }
        try {
            $stmt = $this->pdo->prepare('SELECT category_key,subcategory_key,package_type,value FROM legacy_part WHERE part_number=? LIMIT 1');
            $stmt->execute([$partNumber]);
            $source = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($source)) { return []; }
            $stmt = $this->pdo->prepare('SELECT part_number,component_name,description,package_type,value,subcategory_key FROM legacy_part WHERE category_key=? AND subcategory_key=? AND part_number<>? ORDER BY CASE WHEN package_type=? THEN 0 ELSE 1 END, CASE WHEN value=? THEN 0 ELSE 1 END, id DESC LIMIT ' . max(1, min(20, $limit)));
            $stmt->execute([(string) $source['category_key'], (string) $source['subcategory_key'], $partNumber, (string) $source['package_type'], (string) $source['value']]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }
}
