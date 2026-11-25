<?php
declare(strict_types=1);

/** Role-permission matrix with inheritance, deny-override and coverage audit. */
final class PermissionMatrixEngine
{
    /** @param array<string,array{permissions?:array<int,string>,inherits?:array<int,string>,deny?:array<int,string>}> $roles */
    public function __construct(private readonly array $roles)
    {
        if ($roles === []) { throw new InvalidArgumentException('角色为空'); }
    }

    public function can(string $role, string $permission): bool
    {
        $effective = $this->effective($role);
        return in_array($permission, $effective['allow'], true) && !in_array($permission, $effective['deny'], true);
    }

    /** @return array{allow:array<int,string>,deny:array<int,string>} */
    public function effective(string $role, array $seen = []): array
    {
        if (!isset($this->roles[$role])) { return ['allow' => [], 'deny' => []]; }
        if (in_array($role, $seen, true)) { throw new RuntimeException('角色继承循环'); }
        $seen[] = $role;
        $allow = (array) ($this->roles[$role]['permissions'] ?? []);
        $deny = (array) ($this->roles[$role]['deny'] ?? []);
        foreach ((array) ($this->roles[$role]['inherits'] ?? []) as $parent) {
            $p = $this->effective((string) $parent, $seen);
            $allow = array_merge($allow, $p['allow']);
            $deny = array_merge($deny, $p['deny']);
        }
        return ['allow' => array_values(array_unique($allow)), 'deny' => array_values(array_unique($deny))];
    }

    /** @param array<int,string> $required */
    public function matrix(array $required = []): array
    {
        $out = [];
        foreach ($this->roles as $role => $_) {
            $eff = $this->effective((string) $role);
            $out[$role] = [];
            foreach ($required as $perm) { $out[$role][$perm] = in_array($perm, $eff['allow'], true) && !in_array($perm, $eff['deny'], true); }
        }
        return $out;
    }

    /** @return array<int,string> */
    public function uncovered(array $permissions): array
    {
        $out = [];
        foreach ($permissions as $perm) {
            $covered = false;
            foreach (array_keys($this->roles) as $role) { if ($this->can((string) $role, (string) $perm)) { $covered = true; break; } }
            if (!$covered) { $out[] = (string) $perm; }
        }
        return $out;
    }
}
