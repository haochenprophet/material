<?php
declare(strict_types=1);
/** strict 上线预检（只读）：开关、137 迁移、哈希链/链头、将被阻断的 NPI 程序。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
putenv('DSH_CLI_STRICT_EXIT=1');
require dirname(__DIR__) . '/app/bootstrap.php';

$json = in_array('--json', $argv ?? [], true);
$checks = [];
$add = static function (string $name, bool $ok, string $detail = '') use (&$checks): void {
    $checks[] = ['name' => $name, 'ok' => $ok, 'detail' => $detail];
};
$add('strict_env', true, 'strict=' . (RndGateGuard::strictEnabled() ? '1' : '0') . ' env=' . (string) (getenv(RndGateGuard::STRICT_ENV) === false ? '' : getenv(RndGateGuard::STRICT_ENV)));
try {
    Database::assertSqliteFileExists();
    $pdo = Database::pdo();
} catch (Throwable $e) {
    $out = ['ok' => false, 'error' => '数据库不可用：' . $e->getMessage(), 'checks' => $checks];
    echo $json ? json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL : ('ERROR ' . $out['error'] . PHP_EOL);
    exit(2);
}
$driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
foreach (['sc_rnd_excellence_event', 'sc_rnd_excellence_event_head'] as $table) {
    $sql = $driver === 'sqlite'
        ? "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=?"
        : 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$table]);
    $add('table_' . $table, (int) $stmt->fetchColumn() > 0, 'expected 131/137');
}
$blocked = [];
try {
    $eventRepo = new PdoRndExcellenceRepository($pdo);
    $chain = $eventRepo->verifyEventChain();
    $add('event_chain', ($chain['valid'] ?? false) === true, 'checked=' . ($chain['checked'] ?? 0));
    $head = $eventRepo->verifyChainHead();
    $add('event_head', ($head['available'] ?? false) === true && ($head['valid'] ?? false) === true, (string) ($head['error'] ?? ''));
    $rows = $pdo->query("SELECT id,name,project_id,status,current_stage FROM sc_laptop_npi_program WHERE status IN ('active','paused') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $excellence = new PdoRndExcellenceRepository($pdo);
    $matrix = new PdoRndFunctionMatrixRepository($pdo);
    foreach ($rows as $row) {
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
                    $state['concept_features'] = count((array) (($matrix->engineInput($ids[0]))['features'] ?? []));
                }
            }
        } catch (Throwable) {
            $state['not_evaluated'] = true;
        }
        $blockers = RndGateGuard::npiBlockers($state);
        if (($blockers['ok'] ?? false) !== true) {
            $blocked[] = ['id' => (int) $row['id'], 'blockers' => $blockers['blockers']];
        }
    }
    $add('strict_scan', true, 'blocked=' . count($blocked));
} catch (Throwable $e) {
    $add('chain_or_scan', false, $e->getMessage());
}
$hardFailures = array_values(array_filter($checks, static fn (array $c): bool => ($c['ok'] ?? false) !== true && ($c['name'] ?? '') !== 'strict_env'));
$out = ['ok' => $hardFailures === [], 'strict' => RndGateGuard::strictEnabled(), 'checks' => $checks, 'blocked' => count($blocked), 'items' => $blocked];
if ($json) {
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    foreach ($checks as $check) {
        echo ($check['ok'] ? 'PASS ' : 'FAIL ') . $check['name'] . ' ' . $check['detail'] . PHP_EOL;
    }
    echo 'blocked=' . count($blocked) . PHP_EOL;
}
exit($out['ok'] ? 0 : 1);
