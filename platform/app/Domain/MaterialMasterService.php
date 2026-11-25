<?php
declare(strict_types=1);

final class MaterialMasterService
{
    public function __construct(private readonly PdoMaterialMasterRepository $repo)
    {
    }

    public function upsert(string $partNo, string $name, string $category = '', string $brand = '', string $unit = 'pcs', string $specs = '', string $lifecycle = 'active', float $moq = 1, float $price = 0): int
    {
        return $this->repo->saveMaterial($partNo, $name, $category, $brand, $unit, $specs, $lifecycle, $moq, $price);
    }
}
