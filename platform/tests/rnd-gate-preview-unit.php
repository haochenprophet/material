<?php
declare(strict_types=1);
/**
 * RndGatePreview 纯诊断函数独立单测（不连库）。
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
function gpu_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  PASS  {$label}\n";
    } else {
        $fail++;
        echo "  FAIL  {$label}" . ($detail !== '' ? ' — ' . $detail : '') . "\n";
    }
}
$consistencyOk = RndGatePreview::decisionConsistencyFromRows(
    [['stage_code' => 'evt', 'gate_decision' => 'go']],
    [['action' => 'npi_gate_decision', 'payload' => ['stage' => 'evt', 'decision' => 'approved']]]
);
gpu_check('一致性：approved→go 别名 ok', $consistencyOk['ok'] === true && $consistencyOk['warnings'] === []);
$consistencyEmpty = RndGatePreview::decisionConsistencyFromRows([], []);
gpu_check('一致性：空输入 ok', $consistencyEmpty['ok'] === true);
$consistencyMismatch = RndGatePreview::decisionConsistencyFromRows(
    [['stage_code' => 'dvt', 'gate_decision' => 'hold']],
    [['action' => 'npi_gate_decision', 'payload' => ['stage' => 'dvt', 'decision' => 'go']]]
);
gpu_check('一致性：mismatch 计数', $consistencyMismatch['counts']['decision_mismatch'] === 1);
$consistencyNewest = RndGatePreview::decisionConsistencyFromRows(
    [['stage_code' => 'dvt', 'gate_decision' => 'go']],
    [
        ['id' => 20, 'action' => 'npi_gate_decision', 'payload' => ['stage' => 'dvt', 'decision' => 'go']],
        ['id' => 10, 'action' => 'npi_gate_decision', 'payload' => ['stage' => 'dvt', 'decision' => 'hold']],
    ]
);
gpu_check('一致性：同阶段取最新审计', $consistencyNewest['ok'] === true);
$consistencyRejected = RndGatePreview::decisionConsistencyFromRows(
    [['stage_code' => 'dvt', 'gate_decision' => 'hold']],
    [['action' => 'npi_gate_decision', 'payload' => ['stage' => 'dvt', 'decision' => 'rejected']]]
);
gpu_check('一致性：rejected→hold 别名 ok', $consistencyRejected['ok'] === true);
$consistencyOrphan = RndGatePreview::decisionConsistencyFromRows(
    [],
    [['action' => 'npi_gate_decision', 'payload' => ['stage' => 'pvt', 'decision' => 'go']]]
);
gpu_check('一致性：orphan 计数', $consistencyOrphan['counts']['orphan_audit'] === 1);
$consistencyPending = RndGatePreview::decisionConsistencyFromRows([['stage_code' => 'dvt', 'gate_decision' => 'pending']], []);
gpu_check('一致性：pending 忽略', $consistencyPending['ok'] === true);

$evidenceOk = RndGatePreview::decisionEvidenceGaps(
    [['stage_code' => 'dvt', 'gate_decision' => 'go', 'gate_reviewer' => 'QA', 'decided_at' => '2026-12-08 10:00:00']],
    [['stage_code' => 'dvt', 'is_required' => 1, 'status' => 'verified']]
);
gpu_check('证据：完整批准 ok', $evidenceOk['ok'] === true);
$evidenceMissing = RndGatePreview::decisionEvidenceGaps(
    [['stage_code' => 'dvt', 'gate_decision' => 'approved', 'gate_reviewer' => '', 'decided_at' => '']],
    [['stage_code' => 'dvt', 'is_required' => 1, 'status' => 'in_progress']]
);
gpu_check('证据：reviewer/decided_at/checks 三项', $evidenceMissing['counts'] === ['missing_reviewer' => 1, 'missing_decided_at' => 1, 'required_checks_incomplete' => 1]);
$evidenceWaived = RndGatePreview::decisionEvidenceGaps(
    [['stage_code' => 'evt', 'gate_decision' => 'go', 'gate_reviewer' => 'QA', 'decided_at' => '2026-12-08']],
    [['stage_code' => 'evt', 'is_required' => 1, 'status' => 'waived'], ['stage_code' => 'evt', 'is_required' => 0, 'status' => 'in_progress']]
);
gpu_check('证据：waived/非必需忽略', $evidenceWaived['ok'] === true);
$evidenceNoApproved = RndGatePreview::decisionEvidenceGaps(
    [['stage_code' => 'dvt', 'gate_decision' => 'hold', 'gate_reviewer' => '', 'decided_at' => '']],
    [['stage_code' => 'dvt', 'is_required' => 1, 'status' => 'in_progress']]
);
gpu_check('证据：非批准阶段不检查', $evidenceNoApproved['ok'] === true);

echo PHP_EOL . 'rnd-gate-preview-unit 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
