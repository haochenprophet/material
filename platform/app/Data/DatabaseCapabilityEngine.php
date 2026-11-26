<?php
declare(strict_types=1);

/** Pure database capability checks over metadata; returns pass/issue/skip and evidence. */
final class DatabaseCapabilityEngine
{
    public const CAPABILITIES = ['primary_key','engine','charset','timestamps','tenant_scope','soft_delete','foreign_keys','cascade','wide_table','text_columns','json_columns','unique_keys','check_constraints','comments','row_volume','auto_increment','naming','view_security','partition','audit'];

    /** @param array<string,mixed> $meta @return array{status:string,finding:string} */
    public function check(string $capability, array $meta): array
    {
        $name = (string) ($meta['name'] ?? '');
        $columns = (array) ($meta['columns'] ?? []);
        $indexes = (array) ($meta['indexes'] ?? []);
        $fks = (array) ($meta['foreign_keys'] ?? []);
        $rows = (int) ($meta['rows'] ?? 0);
        $colNames = array_map(static fn(array $c): string => strtolower((string) $c['name']), $columns);
        $indexNames = array_map(static fn(array $i): string => strtoupper((string) $i['name']), $indexes);
        switch ($capability) {
            case 'primary_key': return $this->result(in_array('PRIMARY', $indexNames, true), '缺少主键');
            case 'engine': return $this->result(strcasecmp((string) ($meta['engine'] ?? ''), 'InnoDB') === 0, '非 InnoDB: ' . (string) ($meta['engine'] ?? ''));
            case 'charset': return $this->result(str_starts_with(strtolower((string) ($meta['collation'] ?? '')), 'utf8mb4'), '非 utf8mb4: ' . (string) ($meta['collation'] ?? ''));
            case 'timestamps': return $this->result(in_array('created_at', $colNames, true) && in_array('updated_at', $colNames, true), '缺少 created_at/updated_at');
            case 'tenant_scope': return $this->result((bool) array_intersect($colNames, ['tenant_id','org_id','enterprise_id','store_id','buyer_org_id','seller_org_id']), '无租户/组织隔离列');
            case 'soft_delete': return $this->result(in_array('deleted_at', $colNames, true) || in_array('status', $colNames, true), '无软删除/状态列');
            case 'foreign_keys': return $this->result($fks !== [], '无外键');
            case 'cascade': $cascade = count(array_filter($fks, static fn(array $f): bool => strtoupper((string) ($f['delete_rule'] ?? '')) === 'CASCADE')); return $cascade === 0 ? $this->result(true, '') : ['status' => 'issue', 'finding' => 'CASCADE 外键 ' . $cascade . ' 个，删除需人工确认'];
            case 'wide_table': return $this->result(count($columns) <= 50, '列数 ' . count($columns) . ' 超过 50');
            case 'text_columns': $text = count(array_filter($columns, static fn(array $c): bool => preg_match('/text|blob/i', (string) ($c['type'] ?? '')) === 1)); return $this->result($text <= 5, 'TEXT/BLOB 列 ' . $text . ' 个');
            case 'json_columns': $json = count(array_filter($columns, static fn(array $c): bool => stripos((string) ($c['type'] ?? ''), 'json') !== false)); return $this->result($json <= 10, 'JSON 列 ' . $json . ' 个');
            case 'unique_keys': $uniq = array_filter($indexes, static fn(array $i): bool => (int) ($i['non_unique'] ?? 0) === 0 && strtoupper((string) ($i['name'] ?? '')) !== 'PRIMARY'); return $this->result($uniq !== [], '除主键外无唯一键');
            case 'check_constraints': return $this->result((int) ($meta['checks'] ?? 0) > 0, '无 CHECK 约束');
            case 'comments': return $this->result(trim((string) ($meta['comment'] ?? '')) !== '', '缺少表注释');
            case 'row_volume': return $this->result($rows <= 1000000, '表行数 ' . $rows . ' 超过百万');
            case 'auto_increment': $ai = (bool) array_filter($columns, static fn(array $c): bool => stripos((string) ($c['extra'] ?? ''), 'auto_increment') !== false); return $this->result($ai || $name === '', '主键非自增');
            case 'naming': return $this->result((bool) preg_match('/^[a-z][a-z0-9_]*$/', $name), '表名非 snake_case: ' . $name);
            case 'view_security': return $this->result(($meta['definer'] ?? '') !== 'root@%', '视图 definer 风险');
            case 'partition': return $this->result(true, '未分区（可接受）');
            case 'audit': return $this->result(in_array('created_at', $colNames, true), '缺少 created_at 审计列');
            default: return ['status' => 'skipped', 'finding' => '未知能力'];
        }
    }

    private function result(bool $ok, string $finding): array
    {
        return ['status' => $ok ? 'done' : 'issue', 'finding' => $ok ? '' : $finding];
    }
}
