<?php
declare(strict_types=1);
/**
 * NPI 项目详情：R&D 三合一门禁只读预览。
 * 所有文本为英文，避免多语言正文残留；阻断详情链接到 /rnd/disciplines。
 */
$gp = RndGatePreview::forNpiProgram((int) ($npiProgram['id'] ?? 0));
$gpTotal = (int) $gp['excellence_blockers'] + (int) $gp['hardware_blockers'] + (int) $gp['concept_blockers'];
echo '<section class="service-panel">';
echo '<div class="section-head"><h2>R&amp;D gate preview (read-only)</h2>'
    . '<span>Excellence + hardware + concept before stage decision</span></div>';
if (($gp['source'] ?? '') !== 'database') {
    echo '<p class="hint">Preview unavailable (source: ' . CuiHtml::e((string) ($gp['source'] ?? 'unknown')) . ').</p>';
} else {
    echo '<div class="stats">';
    echo CuiStat::render((string) $gpTotal, 'Total blockers');
    echo CuiStat::render((string) $gp['excellence_blockers'], 'Excellence');
    echo CuiStat::render((string) $gp['hardware_blockers'], 'Hardware');
    echo CuiStat::render((string) $gp['concept_blockers'], 'Concept');
    echo '</div>';
    $gpNotEvaluated = (array) ($gp['gate_not_evaluated'] ?? []);
    if ($gpNotEvaluated !== []) {
        echo '<div class="alert alert-warn" role="status">Gate evidence not evaluated: '
            . CuiHtml::e(implode(', ', $gpNotEvaluated)) . ' (read-only; approval semantics unchanged).</div>';
    }
    if (($gp['rnd_program_ids'] ?? []) !== []) {
        echo '<p class="hint">R&amp;D program IDs: ' . CuiHtml::e(implode(', ', (array) $gp['rnd_program_ids'])) . '.</p>';
    }
    $gpFailedKeys = (array) ($gp['hardware_failed_keys'] ?? []);
    if ($gpFailedKeys !== []) {
        echo '<p class="hint">Failed hardware gates: ' . CuiHtml::e(implode(', ', $gpFailedKeys)) . '.</p>';
    } else {
        echo '<p class="hint">Failed hardware gates: none recorded.</p>';
    }
    $gpLife = (array) ($gp['hardware_service_life'] ?? []);
    if ($gpLife !== []) {
        echo '<p class="hint">Service life: spare ' . CuiHtml::e((string) (int) ($gpLife['spare_parts_years'] ?? 0)) . 'y'
            . ' · manual ' . (($gpLife['manual_available'] ?? false) ? 'yes' : 'no')
            . ' · key modules ' . (($gpLife['key_modules_replaceable'] ?? false) ? 'yes' : 'no')
            . ' · regulatory ' . CuiHtml::e((string) ($gpLife['regulatory_status'] ?? 'unset')) . '</p>';
        $gpBatteryUser = $gpLife['battery_replaceable_by_user'] ?? null;
        echo '<p class="hint">Battery user-replaceable: ' . ($gpBatteryUser === true ? 'yes' : ($gpBatteryUser === false ? 'no' : 'unset'))
            . ' · applies ' . CuiHtml::e((string) ($gpLife['battery_applies_date'] ?? 'unset')) . '</p>';
    }
    $gpActions = (array) ($gp['action_items'] ?? []);
    if ($gpActions !== []) {
        echo '<h3>Suggested gate evidence (read-only)</h3><ul>';
        foreach ($gpActions as $gpAction) {
            echo '<li><a href="' . Cui::url((string) ($gpAction['href'] ?? '/rnd/disciplines')) . '">'
                . CuiHtml::e((string) ($gpAction['label'] ?? '')) . '</a></li>';
        }
        echo '</ul><p class="hint">Suggestions only; decisions still require explicit stage action.</p>';
    }
    foreach ((array) ($gp['warnings'] ?? []) as $gpWarning) {
        echo '<div class="alert alert-warn" role="status">' . CuiHtml::e((string) $gpWarning) . '</div>';
    }
    $gpAuditRows = (array) ($gp['decision_audit_rows'] ?? []);
    $gpLastBlocked = (array) ($gp['last_blocked'] ?? []);
    $gpConsistency = (array) ($gp['decision_consistency'] ?? []);
    if ($gpConsistency !== [] && ($gpConsistency['ok'] ?? true) !== true) {
        $gpWarnCodes = array_map(static fn (array $w): string => $w['code'] . ':' . $w['stage'], (array) ($gpConsistency['warnings'] ?? []));
        echo '<div class="alert alert-warn" role="status">Decision audit consistency: ' . CuiHtml::e(implode(', ', array_slice($gpWarnCodes, 0, 5))) . '</div>';
    }
    $gpEvidence = (array) ($gp['decision_evidence'] ?? []);
    if ($gpEvidence !== [] && ($gpEvidence['ok'] ?? true) !== true) {
        $gpEvidenceCodes = array_map(static fn (array $w): string => $w['code'] . ':' . $w['stage'], (array) ($gpEvidence['warnings'] ?? []));
        echo '<div class="alert alert-warn" role="status">Approved-stage evidence gaps: ' . CuiHtml::e(implode(', ', array_slice($gpEvidenceCodes, 0, 5))) . '</div>';
    }
    if ($gpLastBlocked !== []) {
        echo '<p class="hint">Last blocked by: ' . CuiHtml::e((string) ($gpLastBlocked['blocked_by'] ?? 'unknown'));
        $gpBlockedKeys = (array) ($gpLastBlocked['hardware_failed_keys'] ?? []);
        if ($gpBlockedKeys !== []) {
            echo ' · failed gates: ' . CuiHtml::e(implode(', ', $gpBlockedKeys));
        }
        echo ' · stage ' . CuiHtml::e((string) ($gpLastBlocked['stage'] ?? '')) . '</p>';
    }
    if ($gpAuditRows !== []) {
        echo '<h3>Recent NPI gate decisions</h3>';
        $gpAuditTable = [];
        foreach ($gpAuditRows as $gpAuditRow) {
            $gpAuditTable[] = [
                (string) ($gpAuditRow['created_at'] ?? ''),
                (string) ($gpAuditRow['action'] ?? ''),
                (string) ($gpAuditRow['decision'] ?? ''),
                (string) ($gpAuditRow['stage'] ?? ''),
                (string) (int) ($gpAuditRow['excellence_blockers'] ?? 0),
                (string) (int) ($gpAuditRow['hardware_blockers'] ?? 0),
                (string) (int) ($gpAuditRow['concept_blockers'] ?? 0),
            ];
        }
        echo CuiTable::render(['When', 'Action', 'Decision', 'Stage', 'Excellence', 'Hardware', 'Concept'], $gpAuditTable);
    }
    echo '<p class="hint"><a href="' . Cui::url('/rnd/disciplines') . '">Open function matrix / gates</a> for details; decision enforcement is unchanged.</p>';
    echo '<p class="hint"><a href="' . Cui::url('/laptop-npi/programs/' . (int) ($npiProgram['id'] ?? 0) . '/preflight.json') . '">Preflight JSON (read-only)</a>'
        . ' · offline: <code>php platform/bin/rnd-hardware-validate.php --json payload.json</code></p>';
}
echo '</section>';
unset($gp, $gpTotal, $gpWarning, $gpFailedKeys, $gpLife, $gpActions, $gpAction, $gpAuditRows, $gpAuditTable, $gpAuditRow, $gpLastBlocked, $gpBlockedKeys, $gpConsistency, $gpWarnCodes, $gpEvidence, $gpEvidenceCodes, $gpNotEvaluated);
