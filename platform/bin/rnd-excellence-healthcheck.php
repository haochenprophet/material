<?php
declare(strict_types=1);
/**
 * 产品卓越层部署健康检查（只读，不执行 DDL/DML/删除）。
 *
 * 检查：4 张表、assessment.dri_json、event 关键列、关键索引、secrecy 列、事件哈希链；数据库模式下附带重复 project_id/唯一索引 WARN。
 * 用法：php platform/bin/rnd-excellence-healthcheck.php [--json]
 * 退出码：0=通过或未配置数据库（SKIP）；1=存在缺失项。
 */
putenv('DSH_CLI_STRICT_EXIT=1');
require dirname(__DIR__) . '/app/bootstrap.php';

$cliArgs = $_SERVER['argv'] ?? [];
$jsonMode = is_array($cliArgs) && in_array('--json', $cliArgs, true);
if ($jsonMode) {
    ob_start();
}

if (!Database::configured()) {
    if ($jsonMode) {
        echo json_encode(['ok' => true, 'skip' => true, 'pass' => 0, 'fail' => 0, 'checks' => ['SKIP: 数据库未配置（演示模式）']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    } else {
        echo "SKIP: 数据库未配置（演示模式），跳过迁移健康检查。\n";
    }
    exit(0);
}

try {
    Database::assertSqliteFileExists();
    $pdo = Database::pdo();
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $tables = ['sc_rnd_excellence_assessment', 'sc_rnd_excellence_focus', 'sc_rnd_excellence_review', 'sc_rnd_excellence_event'];
    $requiredColumns = [
        'sc_rnd_excellence_assessment' => ['secrecy', 'dri_json', 'hardware_json'],
        'sc_rnd_excellence_event' => ['program_id', 'entity_type', 'entity_id', 'action', 'actor', 'payload_json', 'created_at', 'prev_hash', 'row_hash'],
    ];
    $fail = 0;
    $ok = 0;
    $columnsOf = static function (PDO $pdo, string $driver, string $table): array {
        if ($driver === 'sqlite') {
            $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
            return array_map(static fn (array $c): string => (string) ($c['name'] ?? ''), $stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC));
        }
        $stmt = $pdo->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=?');
        $stmt->execute([$table]);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    };
    /** @return array<string, array{unique: bool, columns: list<string>}> */
    $indexesOf = static function (PDO $pdo, string $driver, string $table): array {
        $out = [];
        if ($driver === 'sqlite') {
            $list = $pdo->query('PRAGMA index_list(' . $table . ')');
            foreach (($list === false ? [] : $list->fetchAll(PDO::FETCH_ASSOC)) as $index) {
                $name = (string) ($index['name'] ?? '');
                if ($name === '') {
                    continue;
                }
                $info = $pdo->query('PRAGMA index_info(' . $name . ')');
                $columns = array_map(static fn (array $c): string => (string) ($c['name'] ?? ''), $info === false ? [] : $info->fetchAll(PDO::FETCH_ASSOC));
                $out[$name] = ['unique' => (int) ($index['unique'] ?? 0) === 1, 'columns' => $columns];
            }
            return $out;
        }
        $stmt = $pdo->prepare('SELECT index_name, non_unique, column_name FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? ORDER BY index_name, seq_in_index');
        $stmt->execute([$table]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row = array_change_key_case($row, CASE_LOWER);
            $name = (string) ($row['index_name'] ?? '');
            if ($name === '') {
                continue;
            }
            $out[$name] ??= ['unique' => (int) ($row['non_unique'] ?? 1) === 0, 'columns' => []];
            $out[$name]['columns'][] = (string) ($row['column_name'] ?? '');
        }
        return $out;
    };
    $hasIndex = static function (array $indexes, array $columns, bool $unique = false): bool {
        foreach ($indexes as $index) {
            if ($unique && !$index['unique']) {
                continue;
            }
            if ($index['columns'] === $columns) {
                return true;
            }
        }
        return false;
    };
    $exists = static function (PDO $pdo, string $driver, string $table): bool {
        try {
            if ($driver === 'sqlite') {
                $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name=?");
                $stmt->execute([$table]);
                return (string) $stmt->fetchColumn() === $table;
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
            $stmt->execute([$table]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    };

    echo '数据库驱动：' . $driver . PHP_EOL;
    foreach ($tables as $table) {
        if ($exists($pdo, $driver, $table)) {
            echo "  PASS  表 {$table}\n";
            $ok++;
        } else {
            echo "  FAIL  表缺失 {$table}\n";
            $fail++;
        }
    }
    foreach ($requiredColumns as $table => $columns) {
        if (!$exists($pdo, $driver, $table)) {
            continue;
        }
        $actual = $columnsOf($pdo, $driver, $table);
        foreach ($columns as $column) {
            if (in_array($column, $actual, true)) {
                echo "  PASS  {$table}.{$column}\n";
                $ok++;
            } else {
                echo "  FAIL  {$table}.{$column} 缺失（旧库请运行 bin/rnd-excellence-upgrade-dri.php）\n";
                $fail++;
            }
        }
    }
    // 134 职能矩阵/概念/财务（可选；全缺 WARN，部分缺/列缺 FAIL）。
    $fmTables = [
        'sc_rnd_function_item' => ['program_id', 'function_key', 'title', 'status', 'critical', 'deliverable', 'owner', 'evidence', 'created_at', 'updated_at'],
        'sc_rnd_concept_feature' => ['program_id', 'name', 'function_key', 'status', 'critical', 'evidence', 'created_at', 'updated_at'],
        'sc_rnd_finance_snapshot' => ['program_id', 'budget', 'committed', 'spent', 'forecast', 'unit_cost', 'price', 'volume', 'note', 'captured_by', 'created_at'],
    ];
    $fmPresent = 0;
    foreach (array_keys($fmTables) as $fmTable) {
        if ($exists($pdo, $driver, $fmTable)) {
            $fmPresent++;
        }
    }
    if ($fmPresent === 0) {
        echo "  WARN  134 职能矩阵表未创建（可选能力；执行 bin/rnd-function-matrix-upgrade.php）\n";
    } else {
        foreach ($fmTables as $fmTable => $fmColumns) {
            if (!$exists($pdo, $driver, $fmTable)) {
                echo "  FAIL  134 表缺失 {$fmTable}\n";
                $fail++;
                continue;
            }
            echo "  PASS  134 表 {$fmTable}\n";
            $ok++;
            $actual = $columnsOf($pdo, $driver, $fmTable);
            foreach ($fmColumns as $fmColumn) {
                if (in_array($fmColumn, $actual, true)) {
                    $ok++;
                } else {
                    echo "  FAIL  {$fmTable}.{$fmColumn} 缺失（请重跑 134/升级脚本）\n";
                    $fail++;
                }
            }
        }
        $fmIndexChecks = [
            ['table' => 'sc_rnd_function_item', 'columns' => ['program_id', 'function_key', 'status'], 'label' => 'function_item(program,function,status)'],
            ['table' => 'sc_rnd_concept_feature', 'columns' => ['program_id', 'status', 'id'], 'label' => 'concept_feature(program,status,id)'],
            ['table' => 'sc_rnd_finance_snapshot', 'columns' => ['program_id', 'created_at', 'id'], 'label' => 'finance_snapshot(program,created,id)'],
        ];
        foreach ($fmIndexChecks as $fmIndex) {
            if (!$exists($pdo, $driver, $fmIndex['table'])) {
                continue;
            }
            if ($hasIndex($indexesOf($pdo, $driver, $fmIndex['table']), $fmIndex['columns'])) {
                echo '  PASS  134 索引 ' . $fmIndex['label'] . "\n";
                $ok++;
            } else {
                echo '  WARN  134 索引缺失 ' . $fmIndex['label'] . "\n";
            }
        }
    }
    // 关键索引（131 约定）：评估 program_id 唯一；event 两条查询索引。
    $indexChecks = [
        ['table' => 'sc_rnd_excellence_assessment', 'columns' => ['program_id'], 'unique' => true, 'label' => 'assessment.program_id UNIQUE'],
        ['table' => 'sc_rnd_excellence_event', 'columns' => ['program_id', 'created_at', 'id'], 'unique' => false, 'label' => 'event(program_id,created_at,id)'],
        ['table' => 'sc_rnd_excellence_event', 'columns' => ['action', 'created_at'], 'unique' => false, 'label' => 'event(action,created_at)'],
    ];
    foreach ($indexChecks as $check) {
        if (!$exists($pdo, $driver, $check['table'])) {
            continue;
        }
        $indexes = $indexesOf($pdo, $driver, $check['table']);
        if ($hasIndex($indexes, $check['columns'], $check['unique'])) {
            echo '  PASS  索引 ' . $check['label'] . "\n";
            $ok++;
        } else {
            echo '  WARN  索引缺失 ' . $check['label'] . "（请核对 131/132 迁移执行结果）\n";
        }
    }
    // 审计事件哈希链（迭代20）：只读校验；篡改/断链为 FAIL，legacy 空哈希仅 WARN。
    if ($exists($pdo, $driver, 'sc_rnd_excellence_event')) {
        try {
            $eventRepo = new PdoRndExcellenceRepository($pdo);
            $chain = $eventRepo->verifyEventChain();
            $eventTotal = (int) $pdo->query('SELECT COUNT(*) FROM sc_rnd_excellence_event')->fetchColumn();
            $checked = (int) ($chain['checked'] ?? 0);
            $legacy = (int) ($chain['legacy_skipped'] ?? 0);
            if (($chain['valid'] ?? false) === true && ($checked + $legacy) >= $eventTotal) {
                echo '  PASS  审计事件哈希链（checked=' . $checked . ', legacy=' . $legacy . '）' . "\n";
                $ok++;
                if ($legacy > 0) {
                    echo '  WARN  事件哈希链含 legacy 空哈希行 ' . $legacy . " 条（升级前旧行，建议核对）\n";
                }
            } elseif (($chain['valid'] ?? false) === true) {
                echo '  FAIL  审计事件哈希链校验覆盖不全（checked=' . $checked . ', legacy=' . $legacy . ', total=' . $eventTotal . "），疑似查询异常/漏检\n";
                $fail++;
            } else {
                echo '  FAIL  审计事件哈希链断裂（broken_id=' . (($chain['broken_id'] ?? null) === null ? '-' : (int) $chain['broken_id']) . "），疑似篡改/并发分叉\n";
                $fail++;
            }
        } catch (Throwable $e) {
            echo '  FAIL  哈希链校验失败：' . $e->getMessage() . "\n";
            $fail++;
        }
    }
    // 链头行一致性（迭代114）：head.last_hash 必须等于最后一条 row_hash。
    if ($exists($pdo, $driver, 'sc_rnd_excellence_event_head')) {
        try {
            $headVerify = (new PdoRndExcellenceRepository($pdo))->verifyChainHead();
            if (($headVerify['available'] ?? false) === true && ($headVerify['valid'] ?? false) === true) {
                echo "  PASS  审计链头行与末条 row_hash 一致\n";
                $ok++;
            } elseif (($headVerify['available'] ?? false) === true) {
                echo '  FAIL  审计链头行不一致（head=' . mb_substr((string) $headVerify['head_hash'], 0, 12) . ', last=' . mb_substr((string) $headVerify['last_row_hash'], 0, 12) . "），疑似链分叉/篡改\n";
                $fail++;
            } else {
                echo '  WARN  链头行不可用：' . (string) ($headVerify['error'] ?? 'unknown') . "（迁移 137 未应用或旧库）\n";
            }
        } catch (Throwable $e) {
            echo '  FAIL  链头行校验失败：' . $e->getMessage() . "\n";
            $fail++;
        }
    } else {
        echo "  WARN  未发现 sc_rnd_excellence_event_head（迁移 137 未应用）\n";
    }
    // 数据一致性（迭代21）：JSON 可解析、secrecy 枚举、事件哈希长度。
    if ($exists($pdo, $driver, 'sc_rnd_excellence_assessment')) {
        $assessmentColumns = $columnsOf($pdo, $driver, 'sc_rnd_excellence_assessment');
        $jsonColumns = array_values(array_intersect(['vision_json', 'team_json', 'craft_json', 'demo_json', 'ship_json', 'review_json', 'redlines_json', 'claims_json', 'dri_json'], $assessmentColumns));
        if ($jsonColumns !== []) {
            $badJson = 0;
            $stmt = $pdo->query('SELECT ' . implode(',', $jsonColumns) . ' FROM sc_rnd_excellence_assessment');
            foreach (($stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC)) as $row) {
                foreach ($row as $value) {
                    $value = (string) $value;
                    if ($value === '') {
                        continue;
                    }
                    json_decode($value, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $badJson++;
                    }
                }
            }
            if ($badJson === 0) {
                echo "  PASS  评估 JSON 字段可解析\n";
                $ok++;
            } else {
                echo "  FAIL  评估 JSON 字段解析失败 {$badJson} 处\n";
                $fail++;
            }
        }
        if (in_array('secrecy', $assessmentColumns, true)) {
            $badSecrecy = (int) $pdo->query("SELECT COUNT(*) FROM sc_rnd_excellence_assessment WHERE secrecy NOT IN ('public','internal','confidential','secret')")->fetchColumn();
            if ($badSecrecy === 0) {
                echo "  PASS  secrecy 枚举合法\n";
                $ok++;
            } else {
                echo "  FAIL  secrecy 非法值 {$badSecrecy} 行\n";
                $fail++;
            }
        }
    }
    if ($exists($pdo, $driver, 'sc_rnd_excellence_event')) {
        $eventColumns = $columnsOf($pdo, $driver, 'sc_rnd_excellence_event');
        if (in_array('payload_json', $eventColumns, true)) {
            $badPayload = 0;
            $stmt = $pdo->query('SELECT payload_json FROM sc_rnd_excellence_event');
            foreach (($stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_COLUMN)) as $value) {
                $value = (string) $value;
                if ($value === '') {
                    continue;
                }
                json_decode($value, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $badPayload++;
                }
            }
            if ($badPayload === 0) {
                echo "  PASS  事件 payload JSON 可解析\n";
                $ok++;
            } else {
                echo "  FAIL  事件 payload JSON 解析失败 {$badPayload} 条\n";
                $fail++;
            }
        }
        if (in_array('row_hash', $eventColumns, true) && in_array('prev_hash', $eventColumns, true)) {
            $badHash = (int) $pdo->query("SELECT COUNT(*) FROM sc_rnd_excellence_event WHERE (row_hash <> '' AND LENGTH(row_hash) <> 64) OR (prev_hash <> '' AND LENGTH(prev_hash) <> 64)")->fetchColumn();
            if ($badHash === 0) {
                echo "  PASS  事件哈希列长度合法（空或 64）\n";
                $ok++;
            } else {
                echo "  FAIL  事件哈希列长度非法 {$badHash} 条\n";
                $fail++;
            }
        }
    }
    // 数据治理观察：NPI 卓越守卫按 project_id 映射 R&D 程序，重复映射会在批准时 fail-closed。
    if ($exists($pdo, $driver, 'sc_rnd_program')) {
        $programColumns = $columnsOf($pdo, $driver, 'sc_rnd_program');
        if (in_array('project_id', $programColumns, true)) {
            try {
                $dupStmt = $pdo->query('SELECT project_id, COUNT(*) AS c FROM sc_rnd_program WHERE project_id IS NOT NULL AND project_id > 0 GROUP BY project_id HAVING c > 1');
                $dups = $dupStmt === false ? [] : $dupStmt->fetchAll(PDO::FETCH_ASSOC);
                if ($dups === []) {
                    echo "  PASS  NPI project_id 映射唯一性\n";
                    $ok++;
                } else {
                    foreach ($dups as $dup) {
                        echo '  WARN  project_id=' . (int) ($dup['project_id'] ?? 0) . ' 有 ' . (int) ($dup['c'] ?? 0)
                            . " 个 R&D 程序；NPI 门禁将 fail-closed，请先治理\n";
                    }
                }
            } catch (Throwable $e) {
                echo "  WARN  重复 project_id 检查跳过：" . $e->getMessage() . "\n";
            }
            // V14-R1：检查 project_id 唯一索引（仅告警，不自动建索引）。
            try {
                $hasUnique = false;
                if ($driver === 'sqlite') {
                    $indexes = $pdo->query('PRAGMA index_list(sc_rnd_program)');
                    foreach (($indexes === false ? [] : $indexes->fetchAll(PDO::FETCH_ASSOC)) as $index) {
                        if ((int) ($index['unique'] ?? 0) !== 1) {
                            continue;
                        }
                        $info = $pdo->query('PRAGMA index_info(' . (string) ($index['name'] ?? '') . ')');
                        foreach (($info === false ? [] : $info->fetchAll(PDO::FETCH_ASSOC)) as $column) {
                            if ((string) ($column['name'] ?? '') === 'project_id') {
                                $hasUnique = true;
                                break 2;
                            }
                        }
                    }
                } else {
                    $idxStmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND column_name=? AND non_unique=0');
                    $idxStmt->execute(['sc_rnd_program', 'project_id']);
                    $hasUnique = (int) $idxStmt->fetchColumn() > 0;
                }
                if ($hasUnique) {
                    echo "  PASS  sc_rnd_program.project_id 唯一索引\n";
                    $ok++;
                } else {
                    echo "  WARN  sc_rnd_program.project_id 无唯一索引（V14-R1 TOCTOU 残留；清理重复后可执行 database/132_rnd_program_project_unique.sql）\n";
                }
            } catch (Throwable $e) {
                echo "  WARN  唯一索引检查跳过：" . $e->getMessage() . "\n";
            }
        }
    }
    echo PHP_EOL . '健康检查：PASS ' . $ok . ' / FAIL ' . $fail . PHP_EOL;
    if ($jsonMode) {
        $raw = (string) ob_get_clean();
        $lines = array_values(array_filter(array_map('trim', explode("\n", $raw)), static fn (string $line): bool => $line !== ''));
        echo json_encode(['ok' => $fail === 0, 'skip' => false, 'pass' => $ok, 'fail' => $fail, 'checks' => $lines], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
    }
    exit($fail === 0 ? 0 : 1);
} catch (Throwable $e) {
    $message = '健康检查失败（只读，未修改数据）：' . $e->getMessage();
    if ($jsonMode) {
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        echo json_encode(['ok' => false, 'skip' => false, 'pass' => 0, 'fail' => 1, 'checks' => [$message]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    } else {
        fwrite(STDERR, $message . "\n");
    }
    exit(1);
}
