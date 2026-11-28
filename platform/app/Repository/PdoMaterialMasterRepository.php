<?php
declare(strict_types=1);

/** Canonical material master. */
final class PdoMaterialMasterRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function saveMaterial(string $partNo, string $name, string $category = '', string $brand = '', string $unit = 'pcs', string $specs = '', string $lifecycle = 'active', float $moq = 1, float $price = 0): int
    {
        $partNo = trim($partNo); $name = trim($name);
        if ($partNo === '' || $name === '') { throw new InvalidArgumentException('料号/名称不能为空'); }
        if (!in_array($lifecycle, ['active', 'nrnd', 'eol', 'obsolete'], true)) { throw new InvalidArgumentException('生命周期状态非法'); }
        if ($moq < 0 || $price < 0) { throw new InvalidArgumentException('MOQ/价格不能为负'); }
        $stmt = $this->pdo->prepare('SELECT id FROM sc_material WHERE part_no=?');
        $stmt->execute([$partNo]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            $stmt = $this->pdo->prepare('UPDATE sc_material SET name=?, category=?, brand=?, unit=?, specs=?, lifecycle=?, moq=?, reference_price=? WHERE id=?');
            $stmt->execute([$name, $category, $brand, $unit, $specs, $lifecycle, max(0, $moq), max(0, $price), (int) $id]);
            return (int) $id;
        }
        $stmt = $this->pdo->prepare('INSERT INTO sc_material (part_no,name,category,brand,unit,specs,lifecycle,moq,reference_price,status) VALUES (?,?,?,?,?,?,?,?,?,\'published\')');
        $stmt->execute([$partNo, $name, $category, $brand, $unit, $specs, $lifecycle, max(0, $moq), max(0, $price)]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int, array<string,mixed>> */
    public function materials(string $q = ''): array
    {
        if ($q !== '') {
            $stmt = $this->pdo->prepare("SELECT * FROM sc_material WHERE part_no LIKE ? ESCAPE '!' OR name LIKE ? ESCAPE '!' ORDER BY id DESC LIMIT 100");
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $stmt->execute([$like, $like]);
            return $stmt->fetchAll() ?: [];
        }
        return $this->pdo->query('SELECT * FROM sc_material ORDER BY id DESC LIMIT 100')->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function find(string $partNo): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_material WHERE part_no=?');
        $stmt->execute([$partNo]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array{total:int,active:int,nrnd:int,eol:int} */
    public function summary(): array
    {
        $row = $this->pdo->query("SELECT
            (SELECT COUNT(*) FROM sc_material) AS total,
            (SELECT COUNT(*) FROM sc_material WHERE lifecycle='active') AS active,
            (SELECT COUNT(*) FROM sc_material WHERE lifecycle='nrnd') AS nrnd,
            (SELECT COUNT(*) FROM sc_material WHERE lifecycle IN ('eol','obsolete')) AS eol")->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'total' => (int) ($row['total'] ?? 0),
            'active' => (int) ($row['active'] ?? 0),
            'nrnd' => (int) ($row['nrnd'] ?? 0),
            'eol' => (int) ($row['eol'] ?? 0),
        ];
    }
}
