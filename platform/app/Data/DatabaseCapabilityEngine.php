<?php
declare(strict_types=1);

/**
 * 数据库广义能力检查引擎（纯元数据函数，无副作用）。
 *
 * 相对 v1 的增强（2026-11-26）：
 *  - foreign_keys：从“整表有没有外键”升级为“是否存在悬空 *_id 列”，可发现部分覆盖；
 *  - unique_keys：识别复合主键/主键即业务键，只有存在业务键列却缺唯一索引时才告警；
 *  - check_constraints：只在存在金额/数量/比例列时才要求 CHECK，字典/日志表不再误报；
 *  - naming：同时检查表名与列名（snake_case + MySQL 保留字）。
 *
 * 返回契约保持不变：['status' => done|issue|skipped, 'finding' => string]。
 */
final class DatabaseCapabilityEngine
{
    public const CAPABILITIES = ['primary_key','engine','charset','timestamps','tenant_scope','soft_delete','foreign_keys','cascade','wide_table','text_columns','json_columns','unique_keys','check_constraints','comments','row_volume','auto_increment','naming','view_security','partition','audit'];

    /** 多态/外部引用列：不能建外键，也不应作为“悬空外键”告警。 */
    private const POLYMORPHIC_COLUMNS = [
        'object_id','entity_id','aggregate_id','biz_id','ref_id','request_id','external_id',
        'event_id','external_refund_id','run_id','subject_id','account_id','legacy_id',
        'product_id','batch_id','campaign_id','parent_id',
    ];

    /** 业务键候选列：存在但缺唯一索引时才提示补唯一键。 */
    private const NATURAL_KEY_COLUMNS = [
        'code','no','sku','email','mobile','username','uuid','token','biz_no','order_no',
        'part_number','certificate_no','trace_code','entry_no','settlement_no','payout_no',
    ];

    private const NUMERIC_DOMAIN_REGEX = '(amount|price|cost|qty|quantity|rate|score|percent|balance|on_hand|reserved|available|weight|budget|spent|commission|fee|deposit|discount|tax)';

    /** @var array<int,string> MySQL 8.0 保留字中确实会破坏未加引号用法、且常见于本库的列名。 */
    private const RESERVED_WORDS = [
        'from','where','order','group','key','index','table','column','constraint','foreign',
        'primary','unique','check','default','select','insert','update','delete','case','then',
        'else','join','left','right','inner','outer','cross','natural','using','partition','window',
        'rank','dense_rank','row_number','match','interval','range','usage','system','current',
        'read','write','desc','asc',
    ];

    /** @param array<string,mixed> $meta @return array{status:string, finding:string} */
    public function check(string $capability, array $meta): array
    {
        $name = (string) ($meta['name'] ?? '');
        $columns = (array) ($meta['columns'] ?? []);
        $indexes = (array) ($meta['indexes'] ?? []);
        $fks = (array) ($meta['foreign_keys'] ?? []);
        $rows = (int) ($meta['rows'] ?? 0);
        $colNames = array_map(static fn (array $c): string => strtolower((string) $c['name']), $columns);
        $indexNames = array_map(static fn (array $i): string => strtoupper((string) $i['name']), $indexes);

        switch ($capability) {
            case 'primary_key':
                return $this->result(in_array('PRIMARY', $indexNames, true), '缺少主键');
            case 'engine':
                return $this->result(strcasecmp((string) ($meta['engine'] ?? ''), 'InnoDB') === 0, '非 InnoDB: ' . (string) ($meta['engine'] ?? ''));
            case 'charset':
                return $this->result(str_starts_with(strtolower((string) ($meta['collation'] ?? '')), 'utf8mb4'), '非 utf8mb4: ' . (string) ($meta['collation'] ?? ''));
            case 'timestamps':
                return $this->result(in_array('created_at', $colNames, true) && in_array('updated_at', $colNames, true), '缺少 created_at/updated_at');
            case 'tenant_scope':
                return $this->result((bool) array_intersect($colNames, ['tenant_id','org_id','enterprise_id','store_id','buyer_org_id','seller_org_id']), '无租户/组织隔离列');
            case 'soft_delete':
                return $this->result(in_array('deleted_at', $colNames, true) || in_array('status', $colNames, true), '无软删除/状态列');
            case 'foreign_keys':
                $dangling = $this->danglingColumns($meta);
                if ($dangling === []) {
                    return $this->result(true, '');
                }
                $prefix = $fks === [] ? '无外键' : '部分外键缺失';
                return ['status' => 'issue', 'finding' => $prefix . '，悬空列: ' . implode(',', $dangling)];
            case 'cascade':
                $cascade = count(array_filter($fks, static fn (array $f): bool => strtoupper((string) ($f['delete_rule'] ?? '')) === 'CASCADE'));
                return $cascade === 0 ? $this->result(true, '') : ['status' => 'issue', 'finding' => 'CASCADE 外键 ' . $cascade . ' 个，删除需人工确认'];
            case 'wide_table':
                return $this->result(count($columns) <= 50, '列数 ' . count($columns) . ' 超过 50');
            case 'text_columns':
                $text = count(array_filter($columns, static fn (array $c): bool => preg_match('/text|blob/i', (string) ($c['type'] ?? '')) === 1));
                return $this->result($text <= 5, 'TEXT/BLOB 列 ' . $text . ' 个');
            case 'json_columns':
                $json = count(array_filter($columns, static fn (array $c): bool => stripos((string) ($c['type'] ?? ''), 'json') !== false));
                return $this->result($json <= 10, 'JSON 列 ' . $json . ' 个');
            case 'unique_keys':
                $uniq = array_filter($indexes, static fn (array $i): bool => (int) ($i['non_unique'] ?? 0) === 0 && strtoupper((string) ($i['name'] ?? '')) !== 'PRIMARY');
                if ($uniq !== []) {
                    return $this->result(true, '');
                }
                // 复合主键且全部是业务列（无 id 代理键）→ 主键本身即自然键，无需额外唯一键
                $pk = null;
                foreach ($indexes as $idx) {
                    if (strtoupper((string) ($idx['name'] ?? '')) === 'PRIMARY') {
                        $pk = (array) ($idx['columns'] ?? []);
                        break;
                    }
                }
                if (is_array($pk) && count($pk) >= 2 && !in_array('id', array_map('strtolower', $pk), true)) {
                    return $this->result(true, '');
                }
                if (in_array('id', $colNames, true) === false) {
                    return $this->result(true, ''); // 无代理键，主键即业务键
                }
                $natural = array_values(array_intersect($colNames, self::NATURAL_KEY_COLUMNS));
                if ($natural === []) {
                    return $this->result(true, '');
                }
                return ['status' => 'issue', 'finding' => '业务键列无唯一索引: ' . implode(',', $natural)];
            case 'check_constraints':
                $numeric = $this->numericDomainColumns($meta);
                if ($numeric === []) {
                    return $this->result(true, ''); // 无金额/数量/比例域，ENUM 已足够
                }
                return $this->result((int) ($meta['checks'] ?? 0) > 0, '金额/数量列缺 CHECK: ' . implode(',', $numeric));
            case 'comments':
                return $this->result(trim((string) ($meta['comment'] ?? '')) !== '', '缺少表注释');
            case 'row_volume':
                return $this->result($rows <= 1000000, '表行数 ' . $rows . ' 超过百万');
            case 'auto_increment':
                $ai = (bool) array_filter($columns, static fn (array $c): bool => stripos((string) ($c['extra'] ?? ''), 'auto_increment') !== false);
                return $this->result($ai || $name === '', '主键非自增');
            case 'naming':
                $badTables = preg_match('/^[a-z][a-z0-9_]*$/', $name) === 1 ? [] : [$name];
                $badColumns = [];
                foreach ($columns as $col) {
                    $cn = strtolower((string) $col['name']);
                    if (in_array($cn, self::RESERVED_WORDS, true) || preg_match('/^[a-z][a-z0-9_]*$/', $cn) !== 1) {
                        $badColumns[] = $cn;
                    }
                }
                if ($badTables === [] && $badColumns === []) {
                    return $this->result(true, '');
                }
                $parts = [];
                if ($badTables !== []) {
                    $parts[] = '表名非 snake_case: ' . implode(',', $badTables);
                }
                if ($badColumns !== []) {
                    $parts[] = '列名保留字/非 snake_case: ' . implode(',', $badColumns);
                }
                return ['status' => 'issue', 'finding' => implode('；', $parts)];
            case 'view_security':
                return $this->result(($meta['definer'] ?? '') !== 'root@%', '视图 definer 风险');
            case 'partition':
                return $this->result(true, '未分区（可接受）');
            case 'audit':
                return $this->result(in_array('created_at', $colNames, true), '缺少 created_at 审计列');
            default:
                return ['status' => 'skipped', 'finding' => '未知能力'];
        }
    }

    /**
     * 表内未被外键覆盖的 *_id 列。
     *
     * @param array<string,mixed> $meta
     * @return array<int,string>
     */
    public function danglingColumns(array $meta): array
    {
        $covered = [];
        foreach ((array) ($meta['foreign_keys'] ?? []) as $fk) {
            foreach ((array) ($fk['columns'] ?? []) as $col) {
                $covered[strtolower((string) $col)] = true;
            }
        }
        $out = [];
        foreach ((array) ($meta['columns'] ?? []) as $col) {
            $cn = strtolower((string) $col['name']);
            if ($cn === 'id' || !str_ends_with($cn, '_id')) {
                continue;
            }
            if (in_array($cn, self::POLYMORPHIC_COLUMNS, true) || isset($covered[$cn])) {
                continue;
            }
            $out[] = $cn;
        }
        return $out;
    }

    /**
     * 金额/数量/比例域列名。
     *
     * @param array<string,mixed> $meta
     * @return array<int,string>
     */
    public function numericDomainColumns(array $meta): array
    {
        $out = [];
        foreach ((array) ($meta['columns'] ?? []) as $col) {
            $cn = strtolower((string) $col['name']);
            $type = strtolower((string) ($col['type'] ?? ''));
            if (!preg_match('/(decimal|int|bigint|smallint|tinyint|double|float)/', $type)) {
                continue;
            }
            if (preg_match('/' . self::NUMERIC_DOMAIN_REGEX . '/', $cn) === 1
                && !str_ends_with($cn, '_id') && $cn !== 'id') {
                $out[] = $cn;
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $meta @return array{status:string, finding:string} */
    private function result(bool $ok, string $finding): array
    {
        return ['status' => $ok ? 'done' : 'issue', 'finding' => $ok ? '' : $finding];
    }
}
