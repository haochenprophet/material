<?php
declare(strict_types=1);

/**
 * 表元数据采集器：供能力检查引擎、报告脚本复用。
 *
 * 只读 information_schema，返回结构与 DatabaseCapabilityEngine::check() 的 $meta 约定一致。
 */
final class DatabaseMetadata
{
    /** @return array<int,string> */
    public static function tables(PDO $pdo): array
    {
        $rows = $pdo->query(
            "SELECT table_name FROM information_schema.tables
             WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name"
        )->fetchAll(PDO::FETCH_COLUMN) ?: [];
        return array_map('strval', $rows);
    }

    /** @return array<string,mixed> */
    public static function collect(PDO $pdo, string $table): array
    {
        $st = $pdo->prepare(
            'SELECT engine AS engine, table_collation AS collation, table_comment AS comment,
                    table_rows AS row_estimate, create_options AS create_options
             FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?'
        );
        $st->execute([$table]);
        $t = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        $cols = $pdo->prepare(
            'SELECT column_name AS name, column_type AS type, is_nullable AS nullable,
                    extra AS extra, column_default AS default_value, column_comment AS comment
             FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=?
             ORDER BY ordinal_position'
        );
        $cols->execute([$table]);

        $idx = $pdo->prepare(
            'SELECT index_name AS name, non_unique AS non_unique, seq_in_index AS seq_index, column_name AS column_name
             FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=?
             ORDER BY index_name, seq_in_index'
        );
        $idx->execute([$table]);
        $idxRows = [];
        foreach ($idx->fetchAll(PDO::FETCH_ASSOC) ?: [] as $i) {
            $name = (string) $i['name'];
            $idxRows[$name] ??= ['name' => $name, 'non_unique' => (int) $i['non_unique'], 'columns' => []];
            $idxRows[$name]['columns'][] = (string) $i['column_name'];
        }

        $fks = $pdo->prepare(
            'SELECT rc.constraint_name AS name, rc.delete_rule AS delete_rule,
                    kcu.column_name AS column_name, kcu.referenced_table_name AS referenced_table
             FROM information_schema.referential_constraints rc
             JOIN information_schema.key_column_usage kcu
               ON kcu.constraint_schema=rc.constraint_schema
              AND kcu.constraint_name=rc.constraint_name
              AND kcu.table_name=rc.table_name
             WHERE rc.constraint_schema=DATABASE() AND rc.table_name=?
             ORDER BY rc.constraint_name, kcu.ordinal_position'
        );
        $fks->execute([$table]);
        $fkRows = [];
        foreach ($fks->fetchAll(PDO::FETCH_ASSOC) ?: [] as $f) {
            $name = (string) $f['name'];
            $fkRows[$name] ??= ['name' => $name, 'delete_rule' => (string) $f['delete_rule'], 'columns' => [], 'referenced_table' => (string) ($f['referenced_table'] ?? '')];
            $fkRows[$name]['columns'][] = (string) $f['column_name'];
        }

        $checks = (int) $pdo->query(
            'SELECT COUNT(*) FROM information_schema.table_constraints
             WHERE constraint_schema=DATABASE() AND table_name=' . $pdo->quote($table) . " AND constraint_type='CHECK'"
        )->fetchColumn();

        return [
            'name' => $table,
            'engine' => (string) ($t['engine'] ?? ''),
            'collation' => (string) ($t['collation'] ?? ''),
            'comment' => (string) ($t['comment'] ?? ''),
            'rows' => (int) ($t['row_estimate'] ?? 0),
            'create_options' => (string) ($t['create_options'] ?? ''),
            'columns' => $cols->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'indexes' => array_values($idxRows),
            'foreign_keys' => array_values($fkRows),
            'checks' => $checks,
            'definer' => '',
        ];
    }
}
