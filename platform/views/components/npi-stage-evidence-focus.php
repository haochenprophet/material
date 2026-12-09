<?php
declare(strict_types=1);
/**
 * NPI 项目详情：本阶段证据焦点（只读，按必需/状态排序）。
 * 依赖页面变量：$npiProgram、$npiCurrentStage、$npiCurrentChecks。
 */
$sfChecks = is_array($npiCurrentChecks ?? null) ? $npiCurrentChecks : [];
$sfStatusRank = ['not_started' => 0, 'in_progress' => 1, 'ready' => 2, 'failed' => 3];
$sfToday = date('Y-m-d');
$sfRows = [];
foreach ($sfChecks as $sfCheck) {
    if (!is_array($sfCheck)) {
        continue;
    }
    $sfStatus = (string) ($sfCheck['status'] ?? 'not_started');
    if (in_array($sfStatus, ['verified', 'waived'], true)) {
        continue;
    }
    $sfRequired = (int) ($sfCheck['is_required'] ?? 0) === 1 || !empty($sfCheck['is_required']);
    $sfDue = trim((string) ($sfCheck['due_date'] ?? ''));
    $sfOverdue = $sfDue !== '' && $sfDue < $sfToday;
    $sfRows[] = [
        'overdue' => $sfOverdue ? 0 : 1,
        'required' => $sfRequired ? 0 : 1,
        'due_date' => $sfDue,
        'status_rank' => $sfStatusRank[$sfStatus] ?? 9,
        'check_code' => (string) ($sfCheck['check_code'] ?? ''),
        'name' => (string) ($sfCheck['name'] ?? ''),
        'status' => $sfStatus,
        'owner' => (string) (($sfCheck['owner'] ?? '') !== '' ? $sfCheck['owner'] : ($sfCheck['owner_role'] ?? '')),
        'workstream' => (string) ($sfCheck['workstream'] ?? ''),
    ];
}
usort($sfRows, static function (array $a, array $b): int {
    return $a['overdue'] <=> $b['overdue']
        ?: $a['required'] <=> $b['required']
        ?: strcmp($a['due_date'], $b['due_date'])
        ?: $a['status_rank'] <=> $b['status_rank']
        ?: strcmp($a['check_code'], $b['check_code']);
});
$sfRows = array_slice($sfRows, 0, 8);
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>Stage evidence focus (read-only)</h2>'
    . '<span>Current stage: ' . CuiHtml::e((string) ($npiCurrentStage ?? '')) . ' · overdue first, then required</span></div>';
$sfOverdueCount = 0;
foreach ($sfRows as $sfRow) {
    if ($sfRow['overdue'] === 0) {
        $sfOverdueCount++;
    }
}
if ($sfOverdueCount > 0) {
    echo '<div class="alert alert-warn" role="status">' . $sfOverdueCount . ' overdue stage check(s) in focus list.</div>';
}
$sfTable = [];
foreach ($sfRows as $sfRow) {
    $sfTable[] = [
        $sfRow['overdue'] === 0 ? 'overdue' : ($sfRow['required'] === 0 ? 'required' : 'optional'),
        $sfRow['check_code'],
        $sfRow['name'],
        $sfRow['status'],
        $sfRow['owner'],
        $sfRow['due_date'] !== '' ? $sfRow['due_date'] : '—',
        $sfRow['workstream'],
    ];
}
echo CuiTable::render(['Need', 'Code', 'Check', 'Status', 'Owner', 'Due', 'Workstream'], $sfTable, ['empty' => 'No open checks for this stage (or NPI data unavailable).']);
echo '<p class="hint">Read-only ordering; status changes still go through the NPI check workflow.</p>';
echo '</section>';
unset($sfChecks, $sfStatusRank, $sfRows, $sfCheck, $sfStatus, $sfRequired, $sfDue, $sfOverdue, $sfOverdueCount, $sfToday, $sfRow, $sfTable);
