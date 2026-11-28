<?php
declare(strict_types=1);

final class SupplierService
{
    public function __construct(private readonly PdoSupplierRepository $repo)
    {
    }

    public function supplier(string $code, string $name, string $type = 'distributor', string $owner = '', float $rating = 0, int $leadDays = 0, int $creditDays = 0, string $email = '', string $phone = '', ?int $orgId = null, ?int $storeId = null): int
    {
        if (!in_array($type, ['manufacturer', 'distributor', 'broker', 'service'], true)) { throw new InvalidArgumentException('供应商类型非法'); }
        return $this->repo->saveSupplier($code, $name, $type, $owner, $rating, $leadDays, $creditDays, $email, $phone, $orgId, $storeId);
    }

    public function qualification(int $supplierId, string $type, string $certificate = '', ?string $validUntil = null, string $status = 'valid'): int
    {
        if (trim($type) === '') { throw new InvalidArgumentException('资质类型不能为空'); }
        return $this->repo->qualify($supplierId, $type, $certificate, $validUntil, $status);
    }
}
