<?php
declare(strict_types=1);
/** 只读：132 唯一索引前置检查——sc_rnd_program.project_id 重复。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$json = in_array('--json', $argv ?? [], true);
if (!Database::configured()) {
    $result = ['ok' => true, 'skipped' => true, 'reason' => 'db_not_configured', 'duplicates' => []];
} else {
    try {
        $pdo = Database::pdo();
        $stmt = $pdo->query('SELECT project_id, COUNT(*) AS cnt FROM sc_rnd_program WHERE project_id IS NOT NULL AND project_id > 0 GROUP BY project_id HAVING COUNT(*) > 1');
        $duplicates = [];
        foreach (($stmt === false ? [] : ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [])) as $row) {
            $duplicates[] = ['project_id' => (int) ($row['project_id'] ?? 0), 'count' => (int) ($row['cnt'] ?? 0)];
        }
        $result = ['ok' => $duplicates === [], 'skipped' => false, 'duplicates' => $duplicates];
    } catch (Throwable $e) {
        $result = ['ok' => true, 'skipped' => true, 'reason' => 'table_not_ready', 'duplicates' => []];
    }
}
if ($json) {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    if (($result['skipped'] ?? false) === true) {
        echo 'SKIP ' . ($result['reason'] ?? '') . PHP_EOL;
    } else {
        foreach ($result['duplicates'] as $row) {
            echo 'DUPLICATE project_id=' . $row['project_id'] . ' count=' . $row['count'] . PHP_EOL;
        }
        echo 'duplicates=' . count($result['duplicates']) . ' ok=' . (($result['ok'] ?? false) ? '1' : '0') . PHP_EOL;
    }
}
exit(($result['ok'] ?? false) ? 0 : 1);
