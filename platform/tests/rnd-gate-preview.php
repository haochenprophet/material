<?php
declare(strict_types=1);
/**
 * NPI 三合一门禁只读预览测试（无数据库演示模式 + 静态契约）。
 */
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/support/router_slice.php';

$pass = 0;
$fail = 0;
function gpp_check(string $label, bool $ok, string $detail = ''): void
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
$preview = RndGatePreview::forNpiProgram(1);
gpp_check('无库 source=not_configured', $preview['source'] === 'not_configured');
gpp_check('预置三块阻断计数为 0', $preview['excellence_blockers'] === 0 && $preview['hardware_blockers'] === 0 && $preview['concept_blockers'] === 0);
gpp_check('含 program/project/warnings 键', isset($preview['npi_program_id'], $preview['project_id'], $preview['warnings']) && $preview['warnings'] !== []);
gpp_check('含 hardware_failed_keys 键', array_key_exists('hardware_failed_keys', $preview) && $preview['hardware_failed_keys'] === []);
gpp_check('含 decision_audit_rows 键', array_key_exists('decision_audit_rows', $preview) && $preview['decision_audit_rows'] === []);
gpp_check('含 hardware_service_life 键', array_key_exists('hardware_service_life', $preview) && $preview['hardware_service_life'] === []);
gpp_check('含 action_items 键', array_key_exists('action_items', $preview) && $preview['action_items'] === []);
gpp_check('含 last_blocked 键', array_key_exists('last_blocked', $preview) && $preview['last_blocked'] === []);
gpp_check('含 decision_consistency 键', array_key_exists('decision_consistency', $preview) && ($preview['decision_consistency']['ok'] ?? false) === true);
gpp_check('含 decision_evidence 键', array_key_exists('decision_evidence', $preview) && ($preview['decision_evidence']['ok'] ?? false) === true);
gpp_check('含 gate_not_evaluated 键', array_key_exists('gate_not_evaluated', $preview) && is_array($preview['gate_not_evaluated']));
$previewSrc = (string) file_get_contents(dirname(__DIR__) . '/app/Data/RndGatePreview.php');
gpp_check('未评估异常/降级码齐全', str_contains($previewSrc, "'audit_events'") && str_contains($previewSrc, "'npi_stage_checks'")
    && str_contains($previewSrc, "'excellence_engine'") && str_contains($previewSrc, "'hardware_engine'") && str_contains($previewSrc, "'concept_engine'"));
$evidenceGaps = RndGatePreview::decisionEvidenceGaps(
    [['stage_code' => 'dvt', 'gate_decision' => 'go', 'gate_reviewer' => '', 'decided_at' => '']],
    [['stage_code' => 'dvt', 'is_required' => 1, 'status' => 'in_progress']]
);
gpp_check('批准阶段缺证据 WARN', ($evidenceGaps['counts']['missing_reviewer'] ?? 0) === 1 && ($evidenceGaps['counts']['missing_decided_at'] ?? 0) === 1 && ($evidenceGaps['counts']['required_checks_incomplete'] ?? 0) === 1);
$evidenceOk = RndGatePreview::decisionEvidenceGaps(
    [['stage_code' => 'dvt', 'gate_decision' => 'go', 'gate_reviewer' => 'QA', 'decided_at' => '2026-12-08 10:00:00']],
    [['stage_code' => 'dvt', 'is_required' => 1, 'status' => 'verified']]
);
gpp_check('批准阶段证据完整 ok', $evidenceOk['ok'] === true);
$consistent = RndGatePreview::decisionConsistencyFromRows(
    [['stage_code' => 'dvt', 'gate_decision' => 'go']],
    [['action' => 'npi_gate_decision', 'payload' => ['stage' => 'dvt', 'decision' => 'approved']]]
);
gpp_check('决策↔审计别名一致 ok', $consistent['ok'] === true);
$missingAudit = RndGatePreview::decisionConsistencyFromRows([['stage_code' => 'dvt', 'gate_decision' => 'go']], []);
gpp_check('决策缺审计 WARN', ($missingAudit['counts']['missing_audit'] ?? 0) === 1);
$orphan = RndGatePreview::decisionConsistencyFromRows([], [['action' => 'npi_gate_decision', 'payload' => ['stage' => 'dvt', 'decision' => 'go']]]);
gpp_check('审计孤儿决策 WARN', ($orphan['counts']['orphan_audit'] ?? 0) === 1);
$mismatch = RndGatePreview::decisionConsistencyFromRows(
    [['stage_code' => 'dvt', 'gate_decision' => 'hold']],
    [['action' => 'npi_gate_decision', 'payload' => ['stage' => 'dvt', 'decision' => 'go']]]
);
gpp_check('决策不一致 WARN', ($mismatch['counts']['decision_mismatch'] ?? 0) === 1);
$invalid = RndGatePreview::forNpiProgram(0);
gpp_check('非法 program id 降级', $invalid['source'] === 'not_configured');
$class = (string) file_get_contents(dirname(__DIR__) . '/app/Data/RndGatePreview.php');
gpp_check('只读实现无写 SQL', preg_match('/\b(INSERT|UPDATE|DELETE|TRUNCATE|DROP)\b/i', $class) !== 1);
gpp_check('覆盖三类门禁', str_contains($class, 'gateBlockers') && str_contains($class, 'hardwareReadiness') && str_contains($class, 'conceptGateBlockers'));
gpp_check('硬件失败键来自 gates 状态', str_contains($class, 'hardware_failed_keys') && str_contains($class, 'array_filter($hardwareReadiness'));
gpp_check('映射重复保护', str_contains($class, 'count($rndIds) > 1'));
$component = (string) file_get_contents(dirname(__DIR__) . '/views/components/npi-rnd-gate-preview.php');
gpp_check('组件含四项 stat', str_contains($component, 'Total blockers') && str_contains($component, 'Excellence') && str_contains($component, 'Hardware') && str_contains($component, 'Concept'));
gpp_check('组件展示失败门禁键', str_contains($component, 'Failed hardware gates:') && str_contains($component, 'hardware_failed_keys'));
gpp_check('组件展示服务寿命摘要', str_contains($component, 'Service life:') && str_contains($component, 'hardware_service_life'));
gpp_check('组件展示电池可更换', str_contains($component, 'Battery user-replaceable:') && str_contains($component, 'battery_applies_date'));
gpp_check('组件展示决策一致性', str_contains($component, 'Decision audit consistency:') && str_contains($component, 'decision_consistency'));
gpp_check('组件展示批准证据缺口', str_contains($component, 'Approved-stage evidence gaps:') && str_contains($component, 'decision_evidence'));
gpp_check('组件展示未评估证据', str_contains($component, 'Gate evidence not evaluated:') && str_contains($component, 'gate_not_evaluated'));
gpp_check('组件展示上轮卡点', str_contains($component, 'Last blocked by:') && str_contains($component, 'hardware_failed_keys'));
gpp_check('决策审计提取 blocked_by/失败键', str_contains($class, "'blocked_by' =>") && str_contains($class, "'hardware_failed_keys' =>") && str_contains($class, "'last_blocked'"));
$routerSrc = (string) file_get_contents(dirname(__DIR__) . '/app/Router.php');
gpp_check('Router 拦截事件写 blocked_by/失败键', str_contains($routerSrc, "'blocked_by' => \$npiBlockedBy") && str_contains($routerSrc, "'hardware_failed_keys' => \$npiFailedHardwareKeys"));
gpp_check('失败键映射行动建议', str_contains($class, 'HARDWARE_ACTIONS') && str_contains($class, "'tradeoff_table' =>"));
$focusComponent = (string) file_get_contents(dirname(__DIR__) . '/views/components/npi-stage-evidence-focus.php');
gpp_check('阶段证据焦点组件', str_contains($focusComponent, 'Stage evidence focus (read-only)') && str_contains($focusComponent, "'Need', 'Code', 'Check', 'Status', 'Owner', 'Due', 'Workstream'"));
gpp_check('阶段证据逾期优先', str_contains($focusComponent, 'overdue') && str_contains($focusComponent, '$sfToday') && str_contains($focusComponent, 'overdue stage check'));
gpp_check('阶段证据按必需/状态排序', str_contains($focusComponent, 'status_rank') && str_contains($focusComponent, 'required') && str_contains($focusComponent, 'verified'));
$npiDetail = (string) file_get_contents(dirname(__DIR__) . '/views/pages/laptop-npi-program-detail.php');
gpp_check('NPI 详情挂载阶段证据焦点', str_contains($npiDetail, 'npi-stage-evidence-focus.php'));
gpp_check('Router 提供 preflight JSON', str_contains($routerSrc, 'preflight\\.json') && str_contains($routerSrc, "Auth::can('npi.view')") && str_contains($routerSrc, "'offline_commands'"));
gpp_check('预览组件含 preflight 链接', str_contains($component, '/preflight.json') && str_contains($component, 'rnd-hardware-validate.php'));
gpp_check('组件展示决策审计表', str_contains($component, 'Recent NPI gate decisions') && str_contains($component, "'When', 'Action', 'Decision', 'Stage', 'Excellence', 'Hardware', 'Concept'"));
gpp_check('预览读取决策事件', str_contains($class, 'npi_gate_decision') && str_contains($class, 'npi_gate_blocked') && str_contains($class, 'decision_audit_rows'));
gpp_check('组件链接职能矩阵', str_contains($component, '/rnd/disciplines'));
$detailPage = (string) file_get_contents(dirname(__DIR__) . '/views/pages/laptop-npi-program-detail.php');
gpp_check('NPI 详情挂载预览', str_contains($detailPage, 'npi-rnd-gate-preview.php'));
$router = (string) file_get_contents(dirname(__DIR__) . '/app/Router.php');
gpp_check('决策硬门禁未被移除', str_contains($router, '产品概念门禁未通过，禁止批准') && str_contains($router, '笔电硬件门禁未通过，禁止批准'));
gpp_check('NPI 决策审计事件', str_contains($router, "'npi_gate_decision'") && str_contains($router, "'npi_gate_blocked'"));
gpp_check('决策审计含三类阻断数', str_contains($router, "'excellence_blockers' =>") && str_contains($router, "'hardware_blockers' =>") && str_contains($router, "'concept_blockers' =>"));
gpp_check('拦截审计在 rethrow 前', router_has_ordered($router, ["'npi_gate_blocked'", "'npi_gate_decision'"]));

echo PHP_EOL . 'rnd-gate-preview 结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
