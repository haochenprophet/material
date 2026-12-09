<?php
declare(strict_types=1);
/** 只读预扫：列出 strict 模式（RND_GATE_STRICT=1）下会被阻断的 NPI 程序。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
putenv('DSH_CLI_STRICT_EXIT=1');
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv ?? [], true);
$status = in_array('--status', $argv ?? [], true);
if ($status) {
    $out = [
        'ok' => true,
        'env_value' => (string) (getenv(RndGateGuard::STRICT_ENV) === false ? '' : getenv(RndGateGuard::STRICT_ENV)),
        'strict' => RndGateGuard::strictEnabled(),
        'sapi' => PHP_SAPI,
        'pid' => getmypid(),
    ];
    echo $json ? json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL : ('strict=' . ($out['strict'] ? '1' : '0') . ' env=' . $out['env_value'] . ' sapi=' . $out['sapi'] . ' pid=' . $out['pid'] . PHP_EOL);
    exit(0);
}
try {
    Database::assertSqliteFileExists();
    $pdo = Database::pdo();
    $rows = $pdo->query("SELECT id,name,project_id,status,current_stage FROM sc_laptop_npi_program WHERE status IN ('active','paused') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $error = ['ok' => false, 'error' => '数据库不可用或未迁移：' . $e->getMessage()];
    echo $json ? (json_encode($error, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL) : ('ERROR ' . $error['error'] . PHP_EOL);
    exit(2);
}

$excellence = new PdoRndExcellenceRepository($pdo);
$matrix = new PdoRndFunctionMatrixRepository($pdo);
$blocked = [];
foreach ($rows as $row) {
    $npiId = (int) ($row['id'] ?? 0);
    $projectId = (int) ($row['project_id'] ?? 0);
    $state = ['mapped' => false, 'mapping_duplicate' => false, 'excellence_assessed' => false, 'hardware_payload' => false, 'concept_features' => 0, 'not_evaluated' => false];
    try {
        if ($projectId > 0) {
            $stmt = $pdo->prepare('SELECT id FROM sc_rnd_program WHERE project_id=? ORDER BY id DESC LIMIT 2');
            $stmt->execute([$projectId]);
            $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $state['mapped'] = count($ids) === 1;
            $state['mapping_duplicate'] = count($ids) > 1;
            if (count($ids) === 1) {
                $assessment = $excellence->assessment($ids[0]);
                $state['excellence_assessed'] = $assessment !== null;
                $state['hardware_payload'] = is_array($assessment['hardware'] ?? null) && $assessment['hardware'] !== [];
                $input = $matrix->engineInput($ids[0]);
                $state['concept_features'] = count((array) ($input['features'] ?? []));
            }
        }
    } catch (Throwable) {
        $state['not_evaluated'] = true;
    }
    $result = RndGateGuard::npiBlockers($state);
    if (($result['ok'] ?? false) !== true) {
        $blocked[] = ['id' => $npiId, 'name' => (string) ($row['name'] ?? ''), 'project_id' => $projectId, 'stage' => (string) ($row['current_stage'] ?? ''), 'blockers' => $result['blockers']];
    }
}

$out = ['ok' => true, 'strict' => RndGateGuard::strictEnabled(), 'scanned' => count($rows), 'blocked' => count($blocked), 'items' => $blocked];
if ($json) {
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    echo 'strict=' . ($out['strict'] ? '1' : '0') . ' scanned=' . $out['scanned'] . ' blocked=' . $out['blocked'] . PHP_EOL;
    foreach ($blocked as $item) {
        echo '#' . $item['id'] . ' ' . $item['name'] . ' stage=' . $item['stage'] . ' blockers=' . implode(',', $item['blockers']) . PHP_EOL;
    }
}
exit(0);
