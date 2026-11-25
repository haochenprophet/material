<?php
declare(strict_types=1);

/** Tenant isolation guard: bind request tenant and scope all resource access. */
final class TenantGuard
{
    private ?int $tenantId = null;

    public function bind(int $tenantId): void
    {
        if ($tenantId < 1) { throw new InvalidArgumentException('租户非法'); }
        $this->tenantId = $tenantId;
    }

    public function tenantId(): ?int
    {
        return $this->tenantId;
    }

    public function assert(int $resourceTenantId): void
    {
        if ($this->tenantId === null) { throw new RuntimeException('租户未绑定'); }
        if ($resourceTenantId !== $this->tenantId) { throw new RuntimeException('跨租户访问拒绝'); }
    }

    public function canAccess(int $resourceTenantId): bool
    {
        return $this->tenantId !== null && $resourceTenantId === $this->tenantId;
    }

    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    public function scope(array $rows, string $key = 'tenant_id'): array
    {
        if ($this->tenantId === null) { throw new RuntimeException('租户未绑定'); }
        return array_values(array_filter($rows, fn(array $r): bool => (int) ($r[$key] ?? 0) === $this->tenantId));
    }

    public function withTenant(callable $fn): mixed
    {
        if ($this->tenantId === null) { throw new RuntimeException('租户未绑定'); }
        return $fn($this->tenantId);
    }

    public function guardSql(string $sql, string $column = 'tenant_id'): array
    {
        if ($this->tenantId === null) { throw new RuntimeException('租户未绑定'); }
        if (stripos($sql, 'where') === false) { return [$sql . ' WHERE ' . $column . ' = ?', [$this->tenantId]]; }
        return [$sql . ' AND ' . $column . ' = ?', [$this->tenantId]];
    }
}
