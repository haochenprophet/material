<?php
declare(strict_types=1);

/**
 * 能力检查任务生成器。
 *
 * 用法：
 *   php platform/bin/db-capability-seed.php                 # 生成 50,000（历史行为）
 *   php platform/bin/db-capability-seed.php --count=53040   # 显式指定完整矩阵规模
 *   php platform/bin/db-capability-seed.php --missing       # 只补“账本中缺失的 (表,能力,面)”单元
 *   php platform/bin/db-capability-seed.php --missing --dry-run
 *
 * 设计要点（2026-11-26 修复）：
 *  - 原实现按表字典序生成并在 50,000 处 break，导致 store 之后 8 张表 0 任务；
 *  - 新增 --missing：以 (table_name, capability, surface) 自然键判断缺失，不依赖序号，
 *    配合 uk_task_natural 唯一键可安全重复执行；
 *  - 任务号继续使用 DBG-000001 递增序列，--missing 从现有最大序号后续写，不改动既有任务。
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$opts = getopt('', ['count::', 'missing', 'dry-run']);
$count = (int) ($opts['count'] ?? 50000);
$count = max(1, min(100000, $count));
$missing = isset($opts['missing']);
$dryRun = isset($opts['dry-run']);

$pdo = Database::pdo();
$tables = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN) ?: [];
// 审计工具自身不参与能力审计，避免“元数据表缺少业务列”的噪声
$toolingTables = ['sc_db_schema_finding','sc_db_schema_change','sc_db_cascade_guard'];
$tables = array_values(array_filter($tables, static fn (string $t): bool => !in_array($t, $toolingTables, true)));
if ($tables === []) {
    fwrite(STDERR, "no tables\n");
    exit(1);
}
$caps = DatabaseCapabilityEngine::CAPABILITIES;
$surfaces = ['create','read','update','delete','list','search','export','import','report','async','batch','security','tenant','audit','backup','recovery','aggregate'];

$existing = [];
$maxSerial = 0;
if ($missing) {
    foreach ($pdo->query("SELECT table_name, capability, surface, task_no FROM sc_db_optimization_task")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $existing[strtolower((string) $row['table_name']) . '|' . $row['capability'] . '|' . $row['surface']] = true;
        if (preg_match('/^DBG-(\d+)$/', (string) $row['task_no'], $m)) {
            $maxSerial = max($maxSerial, (int) $m[1]);
        }
    }
}

$insert = $pdo->prepare('INSERT IGNORE INTO sc_db_optimization_task (task_no,database_name,table_name,capability,surface,priority,status) VALUES (?,?,?,?,?,?,\'pending\')');
$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$n = 0;
$serial = $maxSerial;
$generated = 0;
$skippedExisting = 0;
$pending = [];
if (!$dryRun) {
    $pdo->beginTransaction();
}
foreach ($tables as $table) {
    $table = (string) $table;
    foreach ($caps as $cap) {
        foreach ($surfaces as $surface) {
            if ($missing) {
                $key = strtolower($table) . '|' . $cap . '|' . $surface;
                if (isset($existing[$key])) {
                    $skippedExisting++;
                    continue;
                }
            } else {
                $n++;
                if ($n > $count) {
                    break 3;
                }
            }
            $serial++;
            $priority = $missing
                ? (in_array($cap, ['cascade', 'foreign_keys', 'check_constraints'], true) ? 'P1' : 'P2')
                : ($serial <= 500 ? 'P0' : ($serial <= 5000 ? 'P1' : 'P2'));
            $pending[] = [sprintf('DBG-%06d', $serial), $dbName, $table, $cap, $surface, $priority];
            $generated++;
            if (count($pending) >= 500) {
                if (!$dryRun) {
                    foreach ($pending as $row) {
                        $insert->execute($row);
                    }
                }
                $pending = [];
            }
        }
    }
}
if ($pending !== [] && !$dryRun) {
    foreach ($pending as $row) {
        $insert->execute($row);
    }
}
if (!$dryRun) {
    $pdo->commit();
}
$total = (int) $pdo->query('SELECT COUNT(*) FROM sc_db_optimization_task')->fetchColumn();
echo json_encode([
    'mode' => $missing ? 'missing' : 'fill',
    'dry_run' => $dryRun,
    'tables' => count($tables),
    'capabilities' => count($caps),
    'surfaces' => count($surfaces),
    'matrix_size' => count($tables) * count($caps) * count($surfaces),
    'generated' => $generated,
    'skipped_existing' => $skippedExisting,
    'max_serial_before' => $maxSerial,
    'max_serial_after' => $serial,
    'total_in_table' => $total,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
