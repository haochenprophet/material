<?php
declare(strict_types=1);

/**
 * NPI 项目 → R&D 三合一门禁只读预览（卓越 + 硬件 + 概念）。
 *
 * 只返回计数与程序映射，不改变任何决策；异常降级不阻断页面。
 */
final class RndGatePreview
{
    /** 硬件门禁 → 只读行动建议（英文，避免正文残留）。 */
    private const HARDWARE_ACTIONS = [
        'tradeoff_table' => 'Add hardware trade-off table evidence',
        'prototype_evidence' => 'Add prototype rounds evidence',
        'thermal_validation' => 'Add thermal/sustained-load evidence',
        'battery_validation' => 'Add battery validation evidence',
        'sku_deletion' => 'Record SKU/port deletion decision',
        'serviceability_decision' => 'Add serviceability/service-life evidence',
    ];

    /**
     * 纯函数：已批准阶段是否具备基本决策证据（只读 WARN）。
     *
     * @param list<array<string, mixed>> $stages
     * @param list<array<string, mixed>> $checks
     * @return array{ok: bool, warnings: list<array{code: string, stage: string}>, counts: array<string, int>}
     */
    public static function decisionEvidenceGaps(array $stages, array $checks): array
    {
        $approved = ['go', 'approved'];
        $requiredByStage = [];
        foreach ($checks as $check) {
            if (!is_array($check) || empty($check['is_required'])) {
                continue;
            }
            $stage = (string) ($check['stage_code'] ?? '');
            $status = (string) ($check['status'] ?? '');
            if ($stage === '' || in_array($status, ['verified', 'waived'], true)) {
                continue;
            }
            $requiredByStage[$stage] = true;
        }
        $warnings = [];
        $counts = ['missing_reviewer' => 0, 'missing_decided_at' => 0, 'required_checks_incomplete' => 0];
        foreach ($stages as $stage) {
            if (!is_array($stage)) {
                continue;
            }
            $code = (string) ($stage['stage_code'] ?? '');
            $decision = strtolower(trim((string) ($stage['gate_decision'] ?? '')));
            if ($code === '' || !in_array($decision, $approved, true)) {
                continue;
            }
            if (trim((string) ($stage['gate_reviewer'] ?? '')) === '') {
                $warnings[] = ['code' => 'missing_reviewer', 'stage' => $code];
                $counts['missing_reviewer']++;
            }
            if (trim((string) ($stage['decided_at'] ?? '')) === '') {
                $warnings[] = ['code' => 'missing_decided_at', 'stage' => $code];
                $counts['missing_decided_at']++;
            }
            if (isset($requiredByStage[$code])) {
                $warnings[] = ['code' => 'required_checks_incomplete', 'stage' => $code];
                $counts['required_checks_incomplete']++;
            }
        }
        return ['ok' => $warnings === [], 'warnings' => $warnings, 'counts' => $counts];
    }

    /**
     * 纯函数：阶段门决策记录 ↔ npi_gate_decision 审计一致性（只读 WARN）。
     *
     * @param list<array<string, mixed>> $stages
     * @param list<array<string, mixed>> $auditEvents
     * @return array{ok: bool, warnings: list<array{code: string, stage: string}>, counts: array<string, int>}
     */
    public static function decisionConsistencyFromRows(array $stages, array $auditEvents): array
    {
        $aliases = ['approved' => 'go', 'rejected' => 'hold'];
        $decisionByStage = [];
        foreach ($stages as $stage) {
            if (!is_array($stage)) {
                continue;
            }
            $code = (string) ($stage['stage_code'] ?? '');
            $decision = strtolower(trim((string) ($stage['gate_decision'] ?? '')));
            if ($code === '' || $decision === '' || $decision === 'pending') {
                continue;
            }
            $decisionByStage[$code] = $aliases[$decision] ?? $decision;
        }
        $auditByStage = [];
        foreach ($auditEvents as $event) {
            if (!is_array($event) || (string) ($event['action'] ?? '') !== 'npi_gate_decision') {
                continue;
            }
            $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
            $stage = (string) ($payload['stage'] ?? '');
            if ($stage === '') {
                continue;
            }
            $eventId = (int) ($event['id'] ?? 0);
            if (isset($auditByStage[$stage]) && $eventId < $auditByStage[$stage]['id']) {
                continue;
            }
            $decision = strtolower(trim((string) ($payload['decision'] ?? '')));
            $auditByStage[$stage] = ['id' => $eventId, 'decision' => $aliases[$decision] ?? $decision];
        }
        foreach ($auditByStage as $stage => $row) {
            $auditByStage[$stage] = $row['decision'];
        }
        $warnings = [];
        $counts = ['missing_audit' => 0, 'orphan_audit' => 0, 'decision_mismatch' => 0];
        foreach ($decisionByStage as $stage => $decision) {
            if (!isset($auditByStage[$stage])) {
                $warnings[] = ['code' => 'missing_audit', 'stage' => $stage];
                $counts['missing_audit']++;
            } elseif ($auditByStage[$stage] !== $decision) {
                $warnings[] = ['code' => 'decision_mismatch', 'stage' => $stage];
                $counts['decision_mismatch']++;
            }
        }
        foreach ($auditByStage as $stage => $decision) {
            if (!isset($decisionByStage[$stage])) {
                $warnings[] = ['code' => 'orphan_audit', 'stage' => $stage];
                $counts['orphan_audit']++;
            }
        }
        return ['ok' => $warnings === [], 'warnings' => $warnings, 'counts' => $counts];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forNpiProgram(int $npiProgramId): array
    {
        $out = [
            'source' => 'not_configured',
            'npi_program_id' => $npiProgramId,
            'project_id' => 0,
            'rnd_program_ids' => [],
            'excellence_blockers' => 0,
            'hardware_blockers' => 0,
            'hardware_failed_keys' => [],
            'hardware_service_life' => [],
            'action_items' => [],
            'last_blocked' => [],
            'decision_consistency' => ['ok' => true, 'warnings' => [], 'counts' => ['missing_audit' => 0, 'orphan_audit' => 0, 'decision_mismatch' => 0]],
            'decision_evidence' => ['ok' => true, 'warnings' => [], 'counts' => ['missing_reviewer' => 0, 'missing_decided_at' => 0, 'required_checks_incomplete' => 0]],
            'gate_not_evaluated' => [],
            'concept_blockers' => 0,
            'decision_audit_rows' => [],
            'warnings' => [],
        ];
        if (!Database::configured() || $npiProgramId < 1) {
            $out['warnings'][] = 'Database not configured or invalid program id.';
            return $out;
        }
        try {
            $pdo = Database::pdo();
            $npiRepo = new PdoLaptopNpiRepository($pdo);
            $excellenceRepo = new PdoRndExcellenceRepository($pdo);
            $npiProgram = $npiRepo->findProgram($npiProgramId);
            $projectId = (int) ($npiProgram['project_id'] ?? 0);
            $out['source'] = 'database';
            $out['project_id'] = $projectId;
            $notEvaluated = [];
            try {
                $auditEvents = [];
                foreach ($excellenceRepo->events(null, 200) as $event) {
                    $action = (string) ($event['action'] ?? '');
                    if (!in_array($action, ['npi_gate_decision', 'npi_gate_blocked'], true)) {
                        continue;
                    }
                    $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
                    if ((int) ($payload['npi_program_id'] ?? 0) !== $npiProgramId) {
                        continue;
                    }
                    $auditEvents[] = $event;
                    $out['decision_audit_rows'][] = [
                        'action' => $action,
                        'decision' => (string) ($payload['decision'] ?? ''),
                        'stage' => (string) ($payload['stage'] ?? ''),
                        'actor' => (string) ($event['actor'] ?? ''),
                        'created_at' => (string) ($event['created_at'] ?? ''),
                        'blocked_by' => (string) ($payload['blocked_by'] ?? ''),
                        'hardware_failed_keys' => array_values(array_map('strval', (array) ($payload['hardware_failed_keys'] ?? []))),
                        'excellence_blockers' => (int) ($payload['excellence_blockers'] ?? 0),
                        'hardware_blockers' => (int) ($payload['hardware_blockers'] ?? 0),
                        'concept_blockers' => (int) ($payload['concept_blockers'] ?? 0),
                    ];
                    if (count($out['decision_audit_rows']) >= 5) {
                        break;
                    }
                }
            } catch (Throwable) {
                $out['warnings'][] = 'Decision audit preview unavailable.';
                $auditEvents = [];
                $notEvaluated[] = 'audit_events';
            }
            try {
                $stages = $npiRepo->stages($npiProgramId);
                $checks = $npiRepo->checks($npiProgramId);
            } catch (Throwable) {
                $stages = [];
                $checks = [];
                $notEvaluated[] = 'npi_stage_checks';
            }
            $out['decision_consistency'] = self::decisionConsistencyFromRows($stages, $auditEvents ?? []);
            $out['decision_evidence'] = self::decisionEvidenceGaps($stages, $checks);
            foreach ($out['decision_audit_rows'] as $auditRow) {
                if (($auditRow['action'] ?? '') === 'npi_gate_blocked') {
                    $out['last_blocked'] = $auditRow;
                    break;
                }
            }
            if ($projectId < 1) {
                $out['warnings'][] = 'NPI program has no linked R&D project.';
                $out['gate_not_evaluated'] = array_values(array_unique(array_merge($notEvaluated, ['rnd_mapping'])));
                return $out;
            }
            $linkStmt = $pdo->prepare('SELECT id FROM sc_rnd_program WHERE project_id=? ORDER BY id DESC LIMIT 2');
            $linkStmt->execute([$projectId]);
            $rndIds = array_map('intval', $linkStmt->fetchAll(PDO::FETCH_COLUMN));
            $out['rnd_program_ids'] = $rndIds;
            if ($rndIds === []) {
                $out['warnings'][] = 'No R&D program mapped to this project.';
                $out['gate_not_evaluated'] = array_values(array_unique(array_merge($notEvaluated, ['rnd_mapping'])));
                return $out;
            }
            if (count($rndIds) > 1) {
                $out['warnings'][] = 'Multiple R&D programs mapped; uniqueness governance required.';
                $out['gate_not_evaluated'] = array_values(array_unique(array_merge($notEvaluated, ['rnd_mapping_duplicate'])));
                return $out;
            }
            $rndProgramId = $rndIds[0];
            try {
                $excellenceContext = RndExcellencePageData::engine();
                if (($excellenceContext['source'] ?? '') === 'database') {
                    $out['excellence_blockers'] = count($excellenceContext['engine']->gateBlockers((string) $rndProgramId));
                } else {
                    $notEvaluated[] = 'excellence_engine';
                }
            } catch (Throwable) {
                $out['warnings'][] = 'Excellence gate preview unavailable.';
                $notEvaluated[] = 'excellence_engine';
            }
            try {
                $assessment = $excellenceRepo->assessment($rndProgramId);
                if (!is_array($assessment) || $assessment === []) {
                    $notEvaluated[] = 'excellence_assessment';
                }
                $hardware = is_array($assessment['hardware'] ?? null) ? $assessment['hardware'] : [];
                if ($hardware === []) {
                    $notEvaluated[] = 'hardware_payload';
                }
                if ($hardware !== []) {
                    $hardwareReadiness = (new RndExcellenceEngine([]))->hardwareReadiness($hardware);
                    $out['hardware_blockers'] = count($hardwareReadiness['blockers']);
                    $out['hardware_failed_keys'] = array_values(array_map(
                        static fn (array $gate): string => (string) ($gate['key'] ?? ''),
                        array_filter($hardwareReadiness['gates'], static fn (array $gate): bool => ($gate['status'] ?? false) !== true)
                    ));
                    $out['hardware_service_life'] = [
                        'spare_parts_years' => (int) ($hardware['spare_parts_years'] ?? 0),
                        'manual_available' => ($hardware['manual_available'] ?? false) === true,
                        'key_modules_replaceable' => ($hardware['key_modules_replaceable'] ?? false) === true,
                        'regulatory_status' => (string) (($hardware['regulatory_scope'] ?? [])['status'] ?? ''),
                        'battery_replaceable_by_user' => array_key_exists('battery_replaceable_by_user', $hardware)
                            ? (bool) $hardware['battery_replaceable_by_user']
                            : null,
                        'battery_applies_date' => (string) ($hardware['battery_applies_date'] ?? ''),
                    ];
                }
            } catch (Throwable) {
                $out['warnings'][] = 'Hardware gate preview unavailable.';
                $notEvaluated[] = 'hardware_engine';
            }
            try {
                $input = (new PdoRndFunctionMatrixRepository($pdo))->engineInput($rndProgramId);
                if (count((array) ($input['features'] ?? [])) === 0) {
                    $notEvaluated[] = 'concept_features';
                }
                $out['concept_blockers'] = count((new RndFunctionMatrixEngine($input))->conceptGateBlockers());
            } catch (Throwable) {
                $out['warnings'][] = 'Concept gate preview unavailable.';
                $notEvaluated[] = 'concept_engine';
            }
            $out['gate_not_evaluated'] = array_values(array_unique($notEvaluated));
            $actions = [];
            foreach ((array) $out['hardware_failed_keys'] as $failedKey) {
                $failedKey = (string) $failedKey;
                $actions[] = [
                    'code' => 'hardware:' . $failedKey,
                    'label' => self::HARDWARE_ACTIONS[$failedKey] ?? ('Fix hardware gate ' . $failedKey),
                    'href' => '/rnd/disciplines',
                ];
            }
            if ((int) $out['concept_blockers'] > 0) {
                $actions[] = ['code' => 'concept', 'label' => 'Review concept blockers (' . (int) $out['concept_blockers'] . ')', 'href' => '/rnd/disciplines'];
            }
            if ((int) $out['excellence_blockers'] > 0) {
                $actions[] = ['code' => 'excellence', 'label' => 'Review excellence blockers (' . (int) $out['excellence_blockers'] . ')', 'href' => '/rnd/excellence'];
            }
            $out['action_items'] = array_slice($actions, 0, 5);
            return $out;
        } catch (Throwable) {
            $out['source'] = 'error';
            $out['warnings'][] = 'Gate preview unavailable.';
            return $out;
        }
    }
}
