<?php
declare(strict_types=1);

/** 旧库料号库存分布：用于停料/替代料的库存处置提示。 */
final class LegacyPartInventoryService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<int,string> $partNumbers @return array<string,array<string,mixed>> */
    public function mapFor(array $partNumbers): array
    {
        $partNumbers = array_values(array_unique(array_filter(array_map('strval', $partNumbers), static fn (string $p): bool => $p !== '')));
        if ($partNumbers === []) { return []; }
        $out = [];
        foreach (array_chunk($partNumbers, 200) as $chunk) {
            try {
                $placeholders = implode(',', array_fill(0, count($chunk), '?'));
                $stmt = $this->pdo->prepare('SELECT material_part,SUM(quantity) qty,COUNT(*) lots FROM sc_inventory_lot WHERE material_part IN (' . $placeholders . ') GROUP BY material_part');
                $stmt->execute($chunk);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $out[(string) $row['material_part']] = ['qty' => (float) $row['qty'], 'lots' => (int) $row['lots']];
                }
            } catch (Throwable) {}
        }
        return $out;
    }
}
