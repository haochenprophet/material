<?php
declare(strict_types=1);

/** Tenant isolation: scope resolution, row filtering and cross-tenant assertions. */
final class TenantIsolationEngine
{
    /** @param array<string,mixed> $user @return array{tenant_id:string,org_ids:array<int,int>,enterprise_ids:array<int,int>,store_ids:array<int,int>} */
    public function scope(array $user): array
    {
        $tenant = trim((string) ($user['tenant_id'] ?? ''));
        if ($tenant === '') { throw new InvalidArgumentException('缺少租户'); }
        $ids = static function (mixed $v): array {
            $out = [];
            foreach ((array) $v as $x) { $i = (int) $x; if ($i > 0) { $out[] = $i; } }
            return array_values(array_unique($out));
        };
        return ['tenant_id' => $tenant, 'org_ids' => $ids($user['org_ids'] ?? []), 'enterprise_ids' => $ids($user['enterprise_ids'] ?? []), 'store_ids' => $ids($user['store_ids'] ?? [])];
    }

    /** @param array<string,mixed> $row @param array<string,mixed> $scope */
    public function canAccess(array $scope, array $row): bool
    {
        $tenant = (string) ($row['tenant_id'] ?? '');
        if ($tenant !== '' && $tenant !== $scope['tenant_id']) { return false; }
        foreach (['org_id' => 'org_ids', 'enterprise_id' => 'enterprise_ids', 'store_id' => 'store_ids'] as $field => $key) {
            $value = (int) ($row[$field] ?? 0);
            if ($value > 0 && $scope[$key] !== [] && !in_array($value, $scope[$key], true)) { return false; }
        }
        return true;
    }

    /** @param array<int,array<string,mixed>> $rows */
    public function filter(array $scope, array $rows): array
    {
        return array_values(array_filter($rows, fn(array $r): bool => $this->canAccess($scope, $r)));
    }

    public function assert(array $scope, array $row): void
    {
        if (!$this->canAccess($scope, $row)) { throw new RuntimeException('跨租户访问拒绝'); }
    }
}
