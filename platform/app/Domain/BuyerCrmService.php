<?php
declare(strict_types=1);

final class BuyerCrmService
{
    public function __construct(private readonly PdoBuyerCrmRepository $repo)
    {
    }

    public function customer(string $code, string $name, string $type = 'buyer', string $owner = '', string $email = '', string $phone = '', float $credit = 0): int
    {
        if (!in_array($type, ['buyer', 'enterprise', 'distributor'], true)) { throw new InvalidArgumentException('客户类型非法'); }
        return $this->repo->saveCustomer($code, $name, $type, $owner, $email, $phone, $credit);
    }

    public function contact(int $customerId, string $name, string $role = '', string $email = '', string $phone = '', bool $primary = false): int
    {
        return $this->repo->addContact($customerId, $name, $role, $email, $phone, $primary);
    }

    public function opportunity(int $customerId, ?int $projectId, string $title, string $stage = 'lead', float $amount = 0, ?string $expected = null): int
    {
        return $this->repo->addOpportunity($customerId, $projectId, $title, $stage, $amount, $expected);
    }
}
