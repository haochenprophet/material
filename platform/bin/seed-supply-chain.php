<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) { fwrite(STDERR, "数据库未配置\n"); exit(2); }

$pdo = Database::pdo();
$exists = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='sc_project'")->fetchColumn();
if ($exists === 0) { fwrite(STDERR, "请先应用 database/016_supply_chain_core.sql\n"); exit(2); }
$repo = new PdoSupplyChainRepository($pdo);
$service = new SupplyChainService($repo);
$existing = $pdo->prepare('SELECT id FROM sc_project WHERE code=?');
$existing->execute(['NPI-2026-001']);
$projectId = (int) ($existing->fetchColumn() ?: 0);
if ($projectId === 0) {
    $projectId = $service->openProject('NPI-2026-001', '智能网关 NPI', 'npi', 'pm01', 'DemoCustomer');
    $service->addDemand($projectId, 'TE-170364-1', '4Pin 连接器', 100, '2026-12-10');
    $service->addDemand($projectId, 'STM32F103C8T6', 'MCU LQFP48', 120, '2026-12-20');
    $lotId = $service->receiveAndInspect($projectId, 'TE-170364-1', '4Pin 连接器', 'WH-A', 'DEMO-LOT-001', 100, 2.5, 'DEMO-RCV-001', 'pass', 'IQC-01');
    $service->reserve($lotId, 30, 'DEMO-RSV-001', $projectId);
    $po = $service->createProduction($projectId, 'WO-DEMO-001', 'TE-170364-1', 20, '2026-12-01', '2026-12-07');
    $issue = $service->issue($po, $lotId, 20, 'DEMO-ISS-001', 'operator');
    $service->returnMaterial($issue, 5, 'DEMO-RET-001', 'operator');
    $repo->inspect($lotId, $projectId, 'FQC', 5, 'fail', 'QC-02', 'SOLDER', '虚焊');
    echo "seeded project #{$projectId}\n";
} else {
    echo "exists project #{$projectId}\n";
}
if ($repo->quotes($projectId) === []) {
    $quoteId = $service->createQuote($projectId, '华强北工控优选', [
        ['material_part' => 'TE-170364-1', 'quantity' => 100, 'unit_price' => 2.2, 'lead_days' => 5],
        ['material_part' => 'STM32F103C8T6', 'quantity' => 50, 'unit_price' => 0.5, 'lead_days' => 7],
    ], '2026-12-31', 5);
    echo "seeded quote #{$quoteId}\n";
}
if ($repo->alternatives($projectId) === []) {
    $altId = $service->proposeAlternative($projectId, 'TE-170364-1', 'TE-170364-2', '替代连接器', 'pin-to-pin');
    $service->validateAlternative($altId, 'approved', 'engineer');
    echo "seeded alternative #{$altId}\n";
}
if ($repo->shortages($projectId) === []) {
    $service->refreshShortages($projectId);
    echo "seeded shortages\n";
}
if ($repo->forecasts($projectId) === []) {
    $service->forecast($projectId, 'TE-170364-1', '2026-12', 120, 80);
    $service->forecast($projectId, 'STM32F103C8T6', '2026-12', 80, 65);
    echo "seeded forecasts\n";
}
if ($repo->contracts($projectId) === []) {
    $service->contract($projectId, 'C-2026-001', '华强北工控优选', 12000, '2026-12-01', '2027-12-31', '年度框架');
    echo "seeded contract\n";
}
if ($repo->boms($projectId) === []) {
    $bomId = $service->bom($projectId, 'BOM-GW-01', 'A');
    $service->bomLine($bomId, 'TE-170364-1', '4Pin 连接器', 2);
    $service->bomLine($bomId, 'STM32F103C8T6', 'MCU LQFP48', 1);
    echo "seeded BOM #{$bomId}\n";
}
echo 'projects: ' . count($repo->projects()) . PHP_EOL;
