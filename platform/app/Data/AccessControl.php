<?php
declare(strict_types=1);

/** RBAC + ABAC policy engine: role permissions plus attribute conditions. */
final class AccessControl
{
    /** @var array<string,array<int,string>> */
    private array $rolePermissions = [];
    /** @var array<int,array{id:string,action:string,resource:string,condition:callable,effect:string}> */
    private array $policies = [];

    /** @param array<int,string> $permissions */
    public function grant(string $role, array $permissions): void
    {
        if (trim($role) === '') { throw new InvalidArgumentException('角色不能为空'); }
        $this->rolePermissions[$role] = array_values(array_unique(array_map('strval', $permissions)));
    }

    public function can(array $subject, string $permission, array $resource = []): bool
    {
        $role = (string) ($subject['role'] ?? '');
        $roleAllowed = in_array($permission, $this->rolePermissions[$role] ?? [], true);
        $relevant = false;
        $allowMatched = false;
        foreach ($this->policies as $policy) {
            if ($policy['action'] !== $permission && $policy['action'] !== '*') { continue; }
            if ($policy['resource'] !== '*' && !$this->matchesResource($policy['resource'], $resource)) { continue; }
            $relevant = true;
            if (($policy['condition'])($subject, $resource) !== true) { continue; }
            if ($policy['effect'] === 'deny') { return false; }
            if ($policy['effect'] === 'allow') { $allowMatched = true; }
        }
        if ($allowMatched) { return true; }
        if ($relevant) { return false; }
        return $roleAllowed;
    }

    public function addPolicy(string $id, string $action, string $resource, callable $condition, string $effect = 'allow'): void
    {
        if (!in_array($effect, ['allow', 'deny'], true)) { throw new InvalidArgumentException('effect 非法'); }
        $this->policies[] = ['id' => $id, 'action' => $action, 'resource' => $resource, 'condition' => $condition, 'effect' => $effect];
    }

    /** @return array<int,string> */
    public function permissions(string $role): array
    {
        return $this->rolePermissions[$role] ?? [];
    }

    private function matchesResource(string $pattern, array $resource): bool
    {
        $type = (string) ($resource['type'] ?? '');
        return $pattern === $type || $pattern === '*';
    }
}
