<?php
declare(strict_types=1);

/**
 * 数据库能力实时报告（只读，不写账本、不改结构）。
 *
 * 用法：
 *   php platform/bin/db-capability-report.php            # 汇总 JSON
 *   php platform/bin/db-capability-report.php --all      # 附带全部 issue 明细
 *   php platform/bin/db-capability-report.php --markdown # 输出 Markdown 表格
 *
 * 与 50,000 任务账本的区别：
 *  - 直接对 live schema 运行增强后的 DatabaseCapabilityEngine；
 *  - 按 (table, capability, finding) 去重，不按 17 个 surface 重复计数；
 *  - 输出 real / false_positive / not_applicable 分类，可直接用于排期。
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$opts = getopt('', ['all', 'markdown']);
$withAll = isset($opts['all']);
$markdown = isset($opts['markdown']);

$pdo = Database::pdo();
$engine = new DatabaseCapabilityEngine();
$tables = DatabaseMetadata::tables($pdo);
$units = [];
$caps = DatabaseCapabilityEngine::CAPABILITIES;

foreach ($tables as $table) {
    $meta = DatabaseMetadata::collect($pdo, $table);
    foreach ($caps as $cap) {
        $r = $engine->check($cap, $meta);
        if ($r['status'] !== 'issue') {
            continue;
        }
        $units[] = [
            'table' => $table,
            'capability' => $cap,
            'finding' => $r['finding'],
            'severity' => self_severity($cap),
            'classification' => self_classification($cap, $meta, $engine),
        ];
    }
}

/** @return string */
function self_severity(string $cap): string
{
    return match ($cap) {
        'cascade', 'foreign_keys' => 'P0',
        'check_constraints', 'primary_key', 'engine', 'charset' => 'P1',
        default => 'P2',
    };
}

/** @param array<string,mixed> $meta */
function self_classification(string $cap, array $meta, DatabaseCapabilityEngine $engine): string
{
    return match ($cap) {
        'primary_key', 'engine' => 'not_applicable',
        'cascade' => 'real',
        'charset', 'comments', 'naming' => 'real',
        'foreign_keys' => 'real',
        'check_constraints' => $engine->numericDomainColumns($meta) === [] ? 'not_applicable' : 'real',
        'unique_keys' => 'needs_review',
        default => 'needs_review',
    };
}

$byCap = [];
$byClass = [];
$bySeverity = [];
foreach ($units as $u) {
    $byCap[$u['capability']] = ($byCap[$u['capability']] ?? 0) + 1;
    $byClass[$u['classification']] = ($byClass[$u['classification']] ?? 0) + 1;
    $bySeverity[$u['severity']] = ($bySeverity[$u['severity']] ?? 0) + 1;
}
ksort($byCap);
arsort($byCap);

$summary = [
    'database' => (string) $pdo->query('SELECT DATABASE()')->fetchColumn(),
    'tables' => count($tables),
    'capabilities_checked' => count($caps),
    'issue_units' => count($units),
    'by_capability' => $byCap,
    'by_classification' => $byClass,
    'by_severity' => $bySeverity,
    'ledger' => [
        'tasks' => (int) $pdo->query('SELECT COUNT(*) FROM sc_db_optimization_task')->fetchColumn(),
        'issue_rows' => (int) $pdo->query("SELECT COUNT(*) FROM sc_db_optimization_task WHERE status='issue'")->fetchColumn(),
    ],
];

if ($markdown) {
    echo '# 数据库能力实时报告' . PHP_EOL . PHP_EOL;
    echo '| 指标 | 值 |' . PHP_EOL . '|---|---:|' . PHP_EOL;
    echo '| 数据库 | ' . $summary['database'] . ' |' . PHP_EOL;
    echo '| 基表 | ' . $summary['tables'] . ' |' . PHP_EOL;
    echo '| 检查能力 | ' . $summary['capabilities_checked'] . ' |' . PHP_EOL;
    echo '| 真实 issue 单元（去重） | ' . $summary['issue_units'] . ' |' . PHP_EOL;
    echo PHP_EOL . '| 能力 | issue 单元 |' . PHP_EOL . '|---|---:|' . PHP_EOL;
    foreach ($byCap as $cap => $n) {
        echo '| ' . $cap . ' | ' . $n . ' |' . PHP_EOL;
    }
    echo PHP_EOL . '| 分级 | 数量 |' . PHP_EOL . '|---|---:|' . PHP_EOL;
    foreach ($bySeverity as $sev => $n) {
        echo '| ' . $sev . ' | ' . $n . ' |' . PHP_EOL;
    }
    if ($withAll) {
        echo PHP_EOL . '| 表 | 能力 | 分级 | 发现 |' . PHP_EOL . '|---|---|---|---|' . PHP_EOL;
        foreach ($units as $u) {
            echo '| ' . $u['table'] . ' | ' . $u['capability'] . ' | ' . $u['severity'] . ' | ' . str_replace('|', '/', $u['finding']) . ' |' . PHP_EOL;
        }
    }
    exit(0);
}

if ($withAll) {
    $summary['issues'] = $units;
}
echo json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
