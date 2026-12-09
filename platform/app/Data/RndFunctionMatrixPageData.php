<?php
declare(strict_types=1);

/**
 * 研发职能矩阵 × 财务 × 产品概念页面数据（只读，异常降级演示）。
 */
final class RndFunctionMatrixPageData
{
    /** @var array<string, array<string, mixed>> 请求内缓存（不跨请求；仅减少同一请求重复查询） */
    private static array $dataCache = [];

    /**
     * @param int|null $programId 仅加载指定 R&D 程序；null=组合全量
     * @return array{source: string, persisted: bool, filter_program_id: int|null, dashboard: array<string, mixed>, finance_rows: list<array<string, mixed>>, hardware_rows: list<array<string, mixed>>, hardware_audit_rows: list<array<string, mixed>>, duplicate_items: list<array<string, mixed>>, duplicate_features: list<array<string, mixed>>, items: list<array<string, mixed>>, item_audit_rows: list<array<string, mixed>>, features: list<array<string, mixed>>, feature_audit_rows: list<array<string, mixed>>, finance_trends: list<array<string, mixed>>}
     */
    public static function data(?int $programId = null, array $visibility = []): array
    {
        $showFinance = (bool) ($visibility['finance'] ?? true);
        $enforceSecrecy = (bool) ($visibility['enforce_secrecy'] ?? false);
        $showAudit = (bool) ($visibility['audit'] ?? true);
        $visibleProgramIds = is_array($visibility['program_ids'] ?? null)
            ? array_values(array_unique(array_map('intval', (array) $visibility['program_ids'])))
            : null;
        $programId = ($programId !== null && $programId > 0) ? $programId : null;
        $cacheKey = 'data:' . ($programId ?? 0) . ':' . ($showFinance ? '1' : '0') . ($enforceSecrecy ? '1' : '0') . ($showAudit ? '1' : '0')
            . ':' . ($visibleProgramIds !== null ? implode(',', $visibleProgramIds) : '*');
        if (array_key_exists($cacheKey, self::$dataCache)) {
            return self::$dataCache[$cacheKey];
        }
        return self::$dataCache[$cacheKey] = self::loadData($programId, $showFinance, $enforceSecrecy, $showAudit, $visibleProgramIds);
    }

    /** 仅测试/长驻进程使用；HTTP 请求结束时自然释放。 */
    public static function clearDataCache(): void
    {
        self::$dataCache = [];
    }

    /**
     * @return array{source: string, persisted: bool, filter_program_id: int|null, dashboard: array<string, mixed>, finance_rows: list<array<string, mixed>>, hardware_rows: list<array<string, mixed>>, hardware_audit_rows: list<array<string, mixed>>, duplicate_items: list<array<string, mixed>>, duplicate_features: list<array<string, mixed>>, items: list<array<string, mixed>>, item_audit_rows: list<array<string, mixed>>, features: list<array<string, mixed>>, feature_audit_rows: list<array<string, mixed>>, finance_trends: list<array<string, mixed>>}
     */
    private static function loadData(?int $programId, bool $showFinance = true, bool $enforceSecrecy = false, bool $showAudit = true, ?array $visibleProgramIds = null): array
    {
        $empty = [
            'source' => 'demo_not_configured',
            'persisted' => false,
            'filter_program_id' => $programId,
            'dashboard' => (new RndFunctionMatrixEngine([]))->dashboard(),
            'finance_rows' => [],
            'hardware_rows' => [],
            'hardware_audit_rows' => [],
            'duplicate_items' => [],
            'duplicate_features' => [],
            'items' => [],
            'item_audit_rows' => [],
            'features' => [],
            'feature_audit_rows' => [],
            'finance_trends' => [],
            'finance_gaps' => [],
        ];
        if (!Database::configured()) {
            return $empty;
        }
        try {
            $pdo = Database::pdo();
            $repo = new PdoRndFunctionMatrixRepository($pdo);
            $items = $repo->items($programId, 500);
            $features = $repo->features($programId, 500);
            if ($visibleProgramIds !== null) {
                $items = array_values(array_filter($items, static fn (array $row): bool => in_array((int) ($row['program_id'] ?? 0), $visibleProgramIds, true)));
                $features = array_values(array_filter($features, static fn (array $row): bool => in_array((int) ($row['program_id'] ?? 0), $visibleProgramIds, true)));
            }
            $financeRows = $programId !== null
                ? (($latestFinance = $repo->latestFinance($programId)) !== null ? [['program_id' => $programId] + $latestFinance] : [])
                : $repo->latestFinanceAll();
            if (!$showFinance) {
                $financeRows = [];
            }
            if ($visibleProgramIds !== null) {
                $financeRows = array_values(array_filter($financeRows, static fn (array $row): bool => in_array((int) ($row['program_id'] ?? 0), $visibleProgramIds, true)));
            }
            $knownProgramIds = [];
            foreach (array_merge($items, $features) as $knownRow) {
                $knownProgramIds[] = (int) ($knownRow['program_id'] ?? 0);
            }
            foreach ($financeRows as $knownRow) {
                $knownProgramIds[] = (int) ($knownRow['program_id'] ?? 0);
            }
            try {
                foreach ((new PdoRndProgramRepository($pdo))->programs() as $knownProgram) {
                    $knownProgramId = (int) ($knownProgram['id'] ?? 0);
                    if ($visibleProgramIds === null || in_array($knownProgramId, $visibleProgramIds, true)) {
                        $knownProgramIds[] = $knownProgramId;
                    }
                }
            } catch (Throwable) {
                // 程序表缺失时退化为业务行中的 program_id。
            }
            $financeGaps = self::financeGapDiagnosticsFromRows($knownProgramIds, $financeRows);
            $financeTrends = [];
            foreach (array_slice($financeRows, 0, 8) as $financeRow) {
                $trendProgramId = (int) ($financeRow['program_id'] ?? 0);
                if ($trendProgramId < 1) {
                    continue;
                }
                try {
                    $financeHistoryRows = $repo->financeHistory($trendProgramId, 12);
                    $financeTrends[] = ['program_id' => $trendProgramId] + self::financeTrendFromHistory($financeHistoryRows)
                        + ['consistency' => self::financeConsistency($financeHistoryRows)];
                } catch (Throwable) {
                    continue;
                }
            }
            $duplicateItems = $repo->duplicateItemGroups(50, $programId);
            $duplicateFeatures = $repo->duplicateFeatureGroups(50, $programId);
            if ($visibleProgramIds !== null) {
                $duplicateItems = array_values(array_filter($duplicateItems, static fn (array $row): bool => in_array((int) ($row['program_id'] ?? 0), $visibleProgramIds, true)));
                $duplicateFeatures = array_values(array_filter($duplicateFeatures, static fn (array $row): bool => in_array((int) ($row['program_id'] ?? 0), $visibleProgramIds, true)));
            }
            $itemAuditRows = [];
            $featureAuditRows = [];
            $totalBudget = 0.0;
            $totalCommitted = 0.0;
            $totalSpent = 0.0;
            $totalForecast = 0.0;
            $totalVolume = 0;
            $unitCostWeighted = 0.0;
            $priceWeighted = 0.0;
            foreach ($financeRows as $row) {
                $volume = (int) ($row['volume'] ?? 0);
                $totalBudget += (float) ($row['budget'] ?? 0);
                $totalCommitted += (float) ($row['committed'] ?? 0);
                $totalSpent += (float) ($row['spent'] ?? 0);
                $totalForecast += (float) ($row['forecast'] ?? 0);
                $totalVolume += $volume;
                $unitCostWeighted += (float) ($row['unit_cost'] ?? 0) * max(1, $volume);
                $priceWeighted += (float) ($row['price'] ?? 0) * max(1, $volume);
            }
            $weight = max(1, $totalVolume);
            $finance = [
                'budget' => $totalBudget,
                'committed' => $totalCommitted,
                'spent' => $totalSpent,
                'forecast' => $totalForecast,
                'unit_cost' => $unitCostWeighted / $weight,
                'price' => $priceWeighted / $weight,
                'volume' => $totalVolume,
            ];
            $engine = new RndFunctionMatrixEngine([
                'items' => $items,
                'features' => $features,
                'finance' => $finance,
            ]);
            $hardwareRows = [];
            $hardwareAuditRows = [];
            try {
                $excellenceRepo = new PdoRndExcellenceRepository($pdo);
                foreach ($excellenceRepo->assessments() as $assessment) {
                    if ($programId !== null && (int) ($assessment['program_id'] ?? 0) !== $programId) {
                        continue;
                    }
                    if ($visibleProgramIds !== null && !in_array((int) ($assessment['program_id'] ?? 0), $visibleProgramIds, true)) {
                        continue;
                    }
                    if ($enforceSecrecy && !RndExcellencePageData::canViewSecrecy((string) ($assessment['secrecy'] ?? ''))) {
                        continue;
                    }
                    $payload = is_array($assessment['hardware'] ?? null) ? $assessment['hardware'] : [];
                    if ($payload === []) {
                        continue;
                    }
                    $readiness = (new RndExcellenceEngine([]))->hardwareReadiness($payload);
                    $service = (new RndExcellenceEngine([]))->serviceReadiness($payload);
                    $repairMeta = (new RndExcellenceEngine([]))->repairEvidenceMeta($payload);
                    $aiMeta = (new RndExcellenceEngine([]))->aiDesignMeta($payload);
                    $hardwareRows[] = [
                        'program_id' => (int) ($assessment['program_id'] ?? 0),
                        'ready' => $readiness['ready'],
                        'complete' => $readiness['complete'],
                        'total' => $readiness['total'],
                        'blockers' => count($readiness['blockers']),
                        'gate_keys' => array_map(static fn (array $gate): string => (string) ($gate['key'] ?? ''), $readiness['gates']),
                        'failed_keys' => array_values(array_map(
                            static fn (array $gate): string => (string) ($gate['key'] ?? ''),
                            array_filter($readiness['gates'], static fn (array $gate): bool => ($gate['status'] ?? false) !== true)
                        )),
                        'spare_parts_years' => (int) ($payload['spare_parts_years'] ?? 0),
                        'manual_available' => ($payload['manual_available'] ?? false) === true,
                        'key_modules_replaceable' => ($payload['key_modules_replaceable'] ?? false) === true,
                        'regulatory_status' => (string) (($payload['regulatory_scope'] ?? [])['status'] ?? ''),
                        'battery_replaceable_by_user' => array_key_exists('battery_replaceable_by_user', $payload)
                            ? (bool) $payload['battery_replaceable_by_user']
                            : null,
                        'battery_applies_date' => (string) ($payload['battery_applies_date'] ?? ''),
                        'claims_verified' => (int) ($readiness['claim_verification']['verified'] ?? 0),
                        'claims_incomplete' => (int) ($readiness['claim_verification']['incomplete'] ?? 0),
                        'claims_self_reported' => (int) ($readiness['claim_verification']['self_reported'] ?? 0),
                        'claims' => (array) ($readiness['claim_verification']['items'] ?? []),
                        'service_ready' => $service['ready'],
                        'service_complete' => $service['complete'],
                        'service_total' => $service['total'],
                        'service_missing' => $service['missing'],
                        'battery_replace_time_min' => $service['battery_replace_time_min'],
                        'repair_score' => $repairMeta['score'],
                        'repair_score_source' => $repairMeta['source'],
                        'repair_score_method' => $repairMeta['method'],
                        'guarantee_years' => $repairMeta['guarantee_years'],
                        'spare_part_price_index' => $repairMeta['spare_part_price_index'],
                        'ai_assisted' => $aiMeta['assisted'],
                        'ai_tool' => $aiMeta['tool'],
                        'ai_reviewer' => $aiMeta['reviewer'],
                        'ai_evidence' => $aiMeta['evidence'],
                        'ai_iterations' => $aiMeta['iterations'],
                    ];
                }
                $audit = self::auditRowsFromEvents($excellenceRepo->events($programId, 200));
                $featureAuditRows = $audit['features'];
                $itemAuditRows = $audit['items'];
                $hardwareAuditRows = $audit['hardware'];
                if (!$showAudit) {
                    $hardwareAuditRows = [];
                    $itemAuditRows = [];
                    $featureAuditRows = [];
                }
                if ($visibleProgramIds !== null) {
                    $itemAuditRows = array_values(array_filter($itemAuditRows, static fn (array $row): bool => in_array((int) ($row['program_id'] ?? 0), $visibleProgramIds, true)));
                    $featureAuditRows = array_values(array_filter($featureAuditRows, static fn (array $row): bool => in_array((int) ($row['program_id'] ?? 0), $visibleProgramIds, true)));
                }
            } catch (Throwable) {
                $hardwareRows = [];
                $hardwareAuditRows = [];
                $itemAuditRows = [];
                $featureAuditRows = [];
            }
            $hasData = $items !== [] || $features !== [] || $financeRows !== [];
            return [
                'source' => $hasData ? 'database' : 'demo_empty',
                'persisted' => true,
                'filter_program_id' => $programId,
                'dashboard' => $engine->dashboard(),
                'finance_rows' => $financeRows,
                'hardware_rows' => $hardwareRows,
                'hardware_audit_rows' => $hardwareAuditRows,
                'duplicate_items' => $duplicateItems,
                'duplicate_features' => $duplicateFeatures,
                'items' => $items,
                'item_audit_rows' => $itemAuditRows,
                'features' => $features,
                'feature_audit_rows' => $featureAuditRows,
                'finance_trends' => $financeTrends,
                'finance_gaps' => $financeGaps,
                'finance_restricted' => !$showFinance,
                'hardware_secrecy_enforced' => $enforceSecrecy,
            ];
        } catch (Throwable) {
            $fallback = $empty;
            $fallback['source'] = 'demo_error';
            return $fallback;
        }
    }

    /**
     * @param array<string, mixed> $dashboard
     * @param list<array<string, mixed>> $hardwareRows
     */
    public static function kpis(array $dashboard, array $hardwareRows = []): array
    {
        $matrix = (array) ($dashboard['matrix'] ?? []);
        $summary = (array) ($matrix['summary'] ?? []);
        $finance = (array) ($dashboard['finance'] ?? []);
        $concept = (array) ($dashboard['concept'] ?? []);
        $hardwareReady = 0;
        foreach ($hardwareRows as $row) {
            if (($row['ready'] ?? false) === true) {
                $hardwareReady++;
            }
        }
        return [
            ['label' => '研发职能', 'value' => (string) ($summary['functions'] ?? 0), 'hint' => '12 职能矩阵'],
            ['label' => '工作事项', 'value' => (string) ($summary['items'] ?? 0), 'hint' => 'Done ' . (int) ($summary['done'] ?? 0)],
            ['label' => '完成覆盖', 'value' => (int) ($summary['coverage'] ?? 0) . '%', 'hint' => '阻断 ' . (int) ($summary['blocked'] ?? 0)],
            ['label' => '研发预算', 'value' => number_format((float) ($finance['budget'] ?? 0), 2), 'hint' => 'Spent ' . number_format((float) ($finance['spent'] ?? 0), 2)],
            ['label' => '概念就绪', 'value' => (string) (int) ($concept['score'] ?? 0), 'hint' => (string) ($concept['label'] ?? 'risk') . ((($concept['ready'] ?? false) === true) ? ' · ready' : ' · 未就绪')],
            ['label' => '硬件门禁', 'value' => $hardwareReady . '/' . count($hardwareRows), 'hint' => '6 gates per payload'],
            ['label' => 'Finance', 'value' => (string) ($finance['status'] ?? 'healthy'), 'hint' => 'burn ' . number_format((float) ($finance['burn_rate'] ?? 0) * 100, 1) . '%'],
        ];
    }

    /**
     * 纯函数：从事件列表提取三类审计行，按类型各自限 10 条，互不截断。
     *
     * @param list<array<string, mixed>> $events
     * @return array{items: list<array<string, mixed>>, features: list<array<string, mixed>>, hardware: list<array<string, mixed>>}
     */
    public static function auditRowsFromEvents(array $events, int $perType = 10): array
    {
        $perType = max(1, min(50, $perType));
        $out = ['items' => [], 'features' => [], 'hardware' => []];
        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }
            $action = (string) ($event['action'] ?? '');
            $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
            if ($action === 'item_status_changed' && count($out['items']) < $perType) {
                $impact = is_array($payload['impact_delta'] ?? null) ? $payload['impact_delta'] : [];
                $out['items'][] = [
                    'program_id' => (int) ($event['program_id'] ?? 0),
                    'actor' => (string) ($event['actor'] ?? ''),
                    'created_at' => (string) ($event['created_at'] ?? ''),
                    'item_id' => (int) ($payload['item_id'] ?? 0),
                    'from' => (string) ($payload['from'] ?? ''),
                    'to' => (string) ($payload['to'] ?? ''),
                    'impact_allowed' => ($payload['impact_allowed'] ?? false) === true,
                    'score_delta' => (int) ($impact['score'] ?? 0),
                    'coverage_delta' => (int) ($impact['coverage'] ?? 0),
                ];
                continue;
            }
            if ($action === 'feature_status_changed' && count($out['features']) < $perType) {
                $impact = is_array($payload['impact_delta'] ?? null) ? $payload['impact_delta'] : [];
                $out['features'][] = [
                    'program_id' => (int) ($event['program_id'] ?? 0),
                    'actor' => (string) ($event['actor'] ?? ''),
                    'created_at' => (string) ($event['created_at'] ?? ''),
                    'feature_id' => (int) ($payload['feature_id'] ?? 0),
                    'from' => (string) ($payload['from'] ?? ''),
                    'to' => (string) ($payload['to'] ?? ''),
                    'impact_allowed' => ($payload['impact_allowed'] ?? false) === true,
                    'score_delta' => (int) ($impact['score'] ?? 0),
                    'coverage_delta' => (int) ($impact['coverage'] ?? 0),
                ];
                continue;
            }
            if ($action === 'hardware_saved' && count($out['hardware']) < $perType) {
                $out['hardware'][] = [
                    'program_id' => (int) ($event['program_id'] ?? 0),
                    'actor' => (string) ($event['actor'] ?? ''),
                    'created_at' => (string) ($event['created_at'] ?? ''),
                    'gates_passed' => (int) ($payload['gates_passed'] ?? 0),
                    'blockers' => (int) ($payload['blockers'] ?? 0),
                ];
            }
        }
        return $out;
    }

    /**
     * 只读变更影响：加载数据后模拟事项/特性状态变化（不写库）。
     *
     * @return array<string, mixed>
     */
    public static function changeImpact(?int $programId, string $kind, int $id, string $toStatus, array $visibility = []): array
    {
        $data = self::data($programId, $visibility);
        $engine = new RndFunctionMatrixEngine([
            'items' => (array) ($data['items'] ?? []),
            'features' => (array) ($data['features'] ?? []),
            'finance' => (array) ($data['dashboard']['finance'] ?? []),
        ]);
        try {
            return $engine->impactOfChange($kind, $id, $toStatus);
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * 只读“下一步行动”清单（Top 5），不自动执行任何变更。
     *
     * @return list<array{priority: string, code: string, label: string, href: string, count: int}>
     */
    public static function nextActions(array $visibility = []): array
    {
        $data = self::data(null, $visibility);
        if (($data['source'] ?? '') !== 'database') {
            return [];
        }
        return self::nextActionsFromData($data);
    }

    /**
     * 纯函数：从页面数据生成 Top 5 行动（便于单测，不触碰数据库）。
     *
     * @param array<string, mixed> $data
     * @return list<array{priority: string, code: string, label: string, href: string, count: int}>
     */
    public static function nextActionsFromData(array $data): array
    {
        $dashboard = (array) ($data['dashboard'] ?? []);
        $matrix = (array) ($dashboard['matrix'] ?? []);
        $summary = (array) ($matrix['summary'] ?? []);
        $concept = (array) ($dashboard['concept'] ?? []);
        $finance = (array) ($dashboard['finance'] ?? []);
        $actions = [];
        $gaps = count((array) ($matrix['gaps'] ?? []));
        if ($gaps > 0) {
            $actions[] = ['priority' => 'P1', 'code' => 'function_gaps', 'label' => 'Close function matrix gaps (' . $gaps . ')', 'href' => '/rnd/disciplines', 'count' => $gaps];
        }
        $conceptBlockers = count((array) ($concept['blockers'] ?? []));
        if ($conceptBlockers > 0) {
            $actions[] = ['priority' => 'P1', 'code' => 'concept_blockers', 'label' => 'Resolve concept blockers (' . $conceptBlockers . ')', 'href' => '/rnd/disciplines', 'count' => $conceptBlockers];
        }
        $hardwareFailed = count((array) ($data['hardware_rows'] ?? [])) > 0
            ? count(array_filter((array) ($data['hardware_rows'] ?? []), static fn (array $row): bool => ($row['ready'] ?? false) !== true))
            : 0;
        if ($hardwareFailed > 0) {
            $actions[] = ['priority' => 'P1', 'code' => 'hardware_gates', 'label' => 'Fix hardware gate payloads (' . $hardwareFailed . ')', 'href' => '/rnd/disciplines', 'count' => $hardwareFailed];
        }
        $alerts = (array) ($finance['alerts'] ?? []);
        $errorAlerts = count(array_filter($alerts, static fn (array $alert): bool => ($alert['severity'] ?? '') === 'error'));
        if ($errorAlerts > 0) {
            $actions[] = ['priority' => 'P1', 'code' => 'finance_alerts', 'label' => 'Review finance alerts (' . $errorAlerts . ' errors)', 'href' => '/rnd/disciplines/report', 'count' => $errorAlerts];
        }
        $duplicates = count((array) ($data['duplicate_items'] ?? [])) + count((array) ($data['duplicate_features'] ?? []));
        if ($duplicates > 0) {
            $actions[] = ['priority' => 'P2', 'code' => 'duplicates', 'label' => 'Review duplicate entries (' . $duplicates . ')', 'href' => '/rnd/disciplines', 'count' => $duplicates];
        }
        $coverage = (int) ($summary['coverage'] ?? 0);
        if ($coverage < 100 && $gaps === 0) {
            $actions[] = ['priority' => 'P2', 'code' => 'coverage', 'label' => 'Raise function coverage (' . $coverage . '%)', 'href' => '/rnd/disciplines', 'count' => 100 - $coverage];
        }
        return array_slice($actions, 0, 5);
    }

    /**
     * 纯函数：12 职能“本月应关注”Top 缺口（交付物缺口+关键阻断+owner 缺失）。
     *
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    public static function functionFocusFromItems(array $items): array
    {
        $done = [];
        $blockedCritical = [];
        $owners = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $function = trim((string) ($item['function'] ?? ''));
            if (!isset(RndFunctionMatrixEngine::FUNCTIONS[$function])) {
                continue;
            }
            $status = (string) ($item['status'] ?? '');
            if ($status === 'done') {
                $done[$function][(string) ($item['deliverable'] ?? '')] = true;
            }
            if ($status === 'blocked' && ($item['critical'] ?? false) === true) {
                $blockedCritical[$function] = (int) ($blockedCritical[$function] ?? 0) + 1;
            }
            if (trim((string) ($item['owner'] ?? '')) !== '') {
                $owners[$function] = true;
            }
        }
        $out = [];
        foreach (RndFunctionMatrixEngine::FUNCTIONS as $function => $meta) {
            $missing = 0;
            foreach ((array) ($meta['deliverables'] ?? []) as $deliverable) {
                if (!isset($done[$function][$deliverable])) {
                    $missing++;
                }
            }
            $blocked = (int) ($blockedCritical[$function] ?? 0);
            $ownerGap = isset($owners[$function]) ? 0 : 1;
            $score = $missing * 2 + $blocked * 4 + $ownerGap;
            if ($score <= 0) {
                continue;
            }
            $out[] = [
                'function' => $function,
                'missing_deliverables' => $missing,
                'blocked_critical' => $blocked,
                'owner_gap' => $ownerGap,
                'score' => $score,
            ];
        }
        usort($out, static fn (array $a, array $b): int => $b['score'] <=> $a['score']
            ?: $b['missing_deliverables'] <=> $a['missing_deliverables']
            ?: strcmp((string) $a['function'], (string) $b['function']));
        return array_slice($out, 0, 5);
    }

    /** @return list<array<string, mixed>> */
    public static function functionFocus(?int $programId = null, array $visibility = []): array
    {
        $data = self::data($programId, $visibility);
        return self::functionFocusFromItems((array) ($data['items'] ?? []));
    }

    /**
     * 纯函数：财务快照缺失/异常诊断（只读 WARN）。
     *
     * @param list<int> $programIds
     * @param list<array<string, mixed>> $financeRows
     * @return list<array<string, mixed>>
     */
    public static function financeGapDiagnosticsFromRows(array $programIds, array $financeRows): array
    {
        $withFinance = [];
        foreach ($financeRows as $row) {
            if (is_array($row)) {
                $withFinance[(int) ($row['program_id'] ?? 0)] = $row;
            }
        }
        $out = [];
        foreach (array_values(array_unique($programIds)) as $programId) {
            $programId = (int) $programId;
            if ($programId < 1) {
                continue;
            }
            if (!isset($withFinance[$programId])) {
                $out[] = ['program_id' => $programId, 'code' => 'missing_snapshot'];
                continue;
            }
            $row = $withFinance[$programId];
            $budget = (float) ($row['budget'] ?? 0);
            $spent = (float) ($row['spent'] ?? 0);
            $forecast = (float) ($row['forecast'] ?? 0);
            $unitCost = (float) ($row['unit_cost'] ?? 0);
            $price = (float) ($row['price'] ?? 0);
            if ($budget <= 0 && $spent > 0) {
                $out[] = ['program_id' => $programId, 'code' => 'zero_budget_with_spend'];
            }
            if ($budget > 0 && $forecast <= 0) {
                $out[] = ['program_id' => $programId, 'code' => 'forecast_zero'];
            }
            if ($unitCost > 0 && $price <= 0) {
                $out[] = ['program_id' => $programId, 'code' => 'missing_price'];
            }
        }
        return $out;
    }

    /**
     * 纯函数：概念特性证据缺口 → 只读建议动作（不修改状态）。
     *
     * @param list<array<string, mixed>> $features
     * @return list<array<string, mixed>>
     */
    public static function featureActionsFromFeatures(array $features): array
    {
        $actions = [];
        foreach ($features as $feature) {
            if (!is_array($feature)) {
                continue;
            }
            $status = (string) ($feature['status'] ?? 'defined');
            $evidence = trim((string) ($feature['evidence'] ?? ''));
            $critical = ($feature['critical'] ?? false) === true;
            $action = '';
            $severity = 'warning';
            if ($status === 'validated' && $evidence === '') {
                $action = 'add_evidence_to_validate';
            } elseif ($status === 'validated') {
                continue;
            } elseif ($status === 'blocked') {
                $action = 'unblock_or_drop';
                $severity = $critical ? 'error' : 'warning';
            } elseif ($status === 'dropped') {
                continue;
            } elseif ($evidence === '') {
                $action = $critical ? 'provide_evidence_or_drop' : 'add_evidence';
                $severity = $critical ? 'error' : 'warning';
            } else {
                continue;
            }
            $actions[] = [
                'name' => (string) ($feature['name'] ?? ''),
                'function' => (string) ($feature['function'] ?? ''),
                'status' => $status,
                'critical' => $critical,
                'has_evidence' => $evidence !== '',
                'severity' => $severity,
                'action' => $action,
            ];
        }
        usort($actions, static fn (array $a, array $b): int => strcmp((string) $a['severity'], (string) $b['severity']) ?: strcmp((string) $a['name'], (string) $b['name']));
        return array_slice($actions, 0, 10);
    }

    /** @return list<array<string, mixed>> */
    public static function featureActions(?int $programId = null, array $visibility = []): array
    {
        $data = self::data($programId, $visibility);
        return self::featureActionsFromFeatures((array) ($data['features'] ?? []));
    }

    /**
     * 纯函数：为职能交付物缺口建议现有 owner（只读，不写回）。
     *
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    public static function ownerSuggestionsFromItems(array $items): array
    {
        $ownersByFunction = [];
        $doneDeliverables = [];
        $blockedCritical = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $function = trim((string) ($item['function'] ?? ''));
            if (!isset(RndFunctionMatrixEngine::FUNCTIONS[$function])) {
                continue;
            }
            $owner = trim((string) ($item['owner'] ?? ''));
            if ($owner !== '') {
                $ownersByFunction[$function][$owner] = (int) ($ownersByFunction[$function][$owner] ?? 0) + 1;
            }
            $status = (string) ($item['status'] ?? '');
            if ($status === 'done') {
                $doneDeliverables[$function][(string) ($item['deliverable'] ?? '')] = true;
            }
            if ($status === 'blocked' && ($item['critical'] ?? false) === true) {
                $blockedCritical[$function] = (int) ($blockedCritical[$function] ?? 0) + 1;
            }
        }
        $out = [];
        foreach (RndFunctionMatrixEngine::FUNCTIONS as $function => $meta) {
            $missing = 0;
            foreach ((array) ($meta['deliverables'] ?? []) as $deliverable) {
                if (!isset($doneDeliverables[$function][$deliverable])) {
                    $missing++;
                }
            }
            $blocked = (int) ($blockedCritical[$function] ?? 0);
            if ($missing === 0 && $blocked === 0) {
                continue;
            }
            $owner = '';
            $candidates = (array) ($ownersByFunction[$function] ?? []);
            if ($candidates !== []) {
                uksort($candidates, static fn (string $a, string $b): int => $candidates[$b] <=> $candidates[$a] ?: strcmp($a, $b));
                $owner = (string) array_key_first($candidates);
            }
            $out[] = [
                'function' => $function,
                'suggested_owner' => $owner,
                'missing_deliverables' => $missing,
                'blocked_critical' => $blocked,
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    public static function ownerSuggestions(?int $programId = null, array $visibility = []): array
    {
        $data = self::data($programId, $visibility);
        return self::ownerSuggestionsFromItems((array) ($data['items'] ?? []));
    }

    /**
     * 纯函数：财务快照一致性诊断（只读 WARN，不阻断保存）。
     *
     * @param list<array<string, mixed>> $history 最新在前
     * @return array{ok: bool, warnings: list<string>}
     */
    public static function financeConsistency(array $history): array
    {
        $points = array_values(array_filter($history, static fn (mixed $row): bool => is_array($row)));
        if (count($points) < 2) {
            return ['ok' => true, 'warnings' => []];
        }
        $latest = (array) $points[0];
        $oldest = (array) $points[count($points) - 1];
        $warnings = [];
        $budgetOld = (float) ($oldest['budget'] ?? 0);
        $budgetNew = (float) ($latest['budget'] ?? 0);
        if ($budgetOld > 0 && abs($budgetNew - $budgetOld) / $budgetOld > 0.5) {
            $warnings[] = 'budget_jump';
        }
        $forecastOld = (float) ($oldest['forecast'] ?? 0);
        $forecastNew = (float) ($latest['forecast'] ?? 0);
        if ($forecastOld > 0 && $forecastNew < $forecastOld * 0.7) {
            $warnings[] = 'forecast_drop';
        }
        $spentOld = (float) ($oldest['spent'] ?? 0);
        $spentNew = (float) ($latest['spent'] ?? 0);
        if ($spentNew < $spentOld && $spentOld > 0) {
            $warnings[] = 'spent_regression';
        }
        return ['ok' => $warnings === [], 'warnings' => array_values(array_unique($warnings))];
    }

    /**
     * 纯函数：把财务 alerts 转成只读处置建议，error 优先，最多 5 条。
     *
     * @param list<array<string, mixed>> $alerts
     * @return list<array<string, mixed>>
     */
    public static function financeActionItems(array $alerts): array
    {
        $actions = [
            'forecast_over_budget' => 'Freeze new commitments and re-forecast with finance BP',
            'actual_over_budget' => 'Pause non-critical spend and escalate to finance BP',
            'burn_rate_high' => 'Review burn plan and next-quarter commitments',
            'forecast_near_budget' => 'Reconfirm forecast with PMO before new scope',
            'missing_budget' => 'Create a budget snapshot before further spend',
            'margin_negative' => 'Run cost review and pricing decision',
            'margin_thin' => 'Review BOM cost and price to protect margin',
            'committed_over_budget' => 'Review committed POs and defer non-critical orders',
        ];
        $weight = ['error' => 0, 'warning' => 1, 'info' => 2];
        $out = [];
        foreach ($alerts as $alert) {
            if (!is_array($alert)) {
                continue;
            }
            $code = (string) ($alert['code'] ?? '');
            if ($code === '') {
                continue;
            }
            $severity = (string) ($alert['severity'] ?? 'warning');
            $out[] = [
                'code' => $code,
                'severity' => $severity,
                'message' => (string) ($alert['message'] ?? $code),
                'action' => $actions[$code] ?? 'Review with finance BP',
                'weight' => $weight[$severity] ?? 1,
            ];
        }
        usort($out, static fn (array $a, array $b): int => $a['weight'] <=> $b['weight'] ?: strcmp($a['code'], $b['code']));
        return array_slice($out, 0, 5);
    }

    /**
     * 纯函数：从 append-only 快照历史（最新在前）计算趋势。
     *
     * @param list<array<string, mixed>> $history
     * @return array<string, mixed>
     */
    public static function financeTrendFromHistory(array $history): array
    {
        $points = array_values(array_filter($history, static fn (mixed $row): bool => is_array($row)));
        $count = count($points);
        if ($count === 0) {
            return ['points' => 0, 'budget_delta' => 0.0, 'spent_delta' => 0.0, 'forecast_delta' => 0.0, 'direction' => 'stable'];
        }
        $oldest = (array) $points[$count - 1];
        $latest = (array) $points[0];
        $budgetDelta = (float) ($latest['budget'] ?? 0) - (float) ($oldest['budget'] ?? 0);
        $spentDelta = (float) ($latest['spent'] ?? 0) - (float) ($oldest['spent'] ?? 0);
        $forecastDelta = (float) ($latest['forecast'] ?? 0) - (float) ($oldest['forecast'] ?? 0);
        return [
            'points' => $count,
            'budget_delta' => $budgetDelta,
            'spent_delta' => $spentDelta,
            'forecast_delta' => $forecastDelta,
            'direction' => $forecastDelta > 0.005 ? 'up' : ($forecastDelta < -0.005 ? 'down' : 'stable'),
        ];
    }

    /**
     * PMO 周报数据（只读聚合，供 JSON/Markdown 导出）。
     *
     * @return array<string, mixed>
     */
    public static function weeklyReport(array $visibility = []): array
    {
        $data = self::data(null, $visibility);
        $dashboard = (array) ($data['dashboard'] ?? []);
        $matrix = (array) ($dashboard['matrix'] ?? []);
        $summary = (array) ($matrix['summary'] ?? []);
        $finance = (array) ($dashboard['finance'] ?? []);
        $concept = (array) ($dashboard['concept'] ?? []);
        $features = (array) ($concept['feature_summary'] ?? []);
        $hardwareRows = (array) ($data['hardware_rows'] ?? []);
        $hardwareReady = 0;
        $hardwareFailedKeys = [];
        $hardwareServiceReady = 0;
        $repairScores = [];
        $aiAssistedHardware = 0;
        $aiReviewedHardware = 0;
        foreach ($hardwareRows as $row) {
            if (($row['ready'] ?? false) === true) {
                $hardwareReady++;
            }
            if (($row['service_ready'] ?? false) === true) {
                $hardwareServiceReady++;
            }
            if (isset($row['repair_score']) && is_numeric($row['repair_score'])) {
                $repairScores[] = (float) $row['repair_score'];
            }
            if (($row['ai_assisted'] ?? false) === true) {
                $aiAssistedHardware++;
                if (trim((string) ($row['ai_reviewer'] ?? '')) !== '') {
                    $aiReviewedHardware++;
                }
            }
            foreach ((array) ($row['failed_keys'] ?? []) as $failedKey) {
                $hardwareFailedKeys[] = (string) $failedKey;
            }
        }
        $hardwareFailedKeys = array_values(array_unique($hardwareFailedKeys));
        $repairScoreAvg = $repairScores === [] ? null : round(array_sum($repairScores) / count($repairScores), 1);
        $knownProgramIds = [];
        foreach (array_merge((array) ($data['items'] ?? []), (array) ($data['features'] ?? []), $hardwareRows, (array) ($data['finance_rows'] ?? [])) as $knownRow) {
            $knownProgramIds[] = (int) ($knownRow['program_id'] ?? 0);
        }
        $programIdsWithHardware = [];
        foreach ($hardwareRows as $hardwareRow) {
            $programIdsWithHardware[(int) ($hardwareRow['program_id'] ?? 0)] = true;
        }
        $programIdsWithFeatures = [];
        foreach ((array) ($data['features'] ?? []) as $featureRow) {
            $programIdsWithFeatures[(int) ($featureRow['program_id'] ?? 0)] = true;
        }
        $programIdsWithFinance = [];
        foreach ((array) ($data['finance_rows'] ?? []) as $financeRow) {
            $programIdsWithFinance[(int) ($financeRow['program_id'] ?? 0)] = true;
        }
        $evidenceGaps = [];
        foreach (array_values(array_unique($knownProgramIds)) as $knownProgramId) {
            if ($knownProgramId < 1) {
                continue;
            }
            $missing = [];
            if (!isset($programIdsWithHardware[$knownProgramId])) {
                $missing[] = 'hardware_payload';
            }
            if (!isset($programIdsWithFeatures[$knownProgramId])) {
                $missing[] = 'concept_features';
            }
            if (!isset($programIdsWithFinance[$knownProgramId])) {
                $missing[] = 'finance_snapshot';
            }
            if ($missing !== []) {
                $evidenceGaps[] = ['program_id' => $knownProgramId, 'missing' => $missing];
            }
        }
        $npiDecisions = [];
        if (Database::configured()) {
            try {
                foreach ((new PdoRndExcellenceRepository(Database::pdo()))->events(null, 100) as $event) {
                    $action = (string) ($event['action'] ?? '');
                    if (!in_array($action, ['npi_gate_decision', 'npi_gate_blocked'], true)) {
                        continue;
                    }
                    $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
                    $npiDecisions[] = [
                        'action' => $action,
                        'npi_program_id' => (int) ($payload['npi_program_id'] ?? 0),
                        'decision' => (string) ($payload['decision'] ?? ''),
                        'stage' => (string) ($payload['stage'] ?? ''),
                        'created_at' => (string) ($event['created_at'] ?? ''),
                    ];
                    if (count($npiDecisions) >= 5) {
                        break;
                    }
                }
            } catch (Throwable) {
                $npiDecisions = [];
            }
        }
        $actions = self::nextActionsFromData($data);
        return [
            'generated_at' => date('Y-m-d H:i:s'),
            'source' => (string) ($data['source'] ?? 'demo'),
            'functions' => (int) ($summary['functions'] ?? 0),
            'items' => (int) ($summary['items'] ?? 0),
            'done' => (int) ($summary['done'] ?? 0),
            'coverage' => (int) ($summary['coverage'] ?? 0),
            'blocked_items' => (int) ($summary['blocked'] ?? 0),
            'gaps' => count((array) ($matrix['gaps'] ?? [])),
            'concept_score' => (int) ($concept['score'] ?? 0),
            'concept_label' => (string) ($concept['label'] ?? 'risk'),
            'concept_ready' => ($concept['ready'] ?? false) === true,
            'concept_blockers' => count((array) ($concept['blockers'] ?? [])),
            'features_validated' => (int) ($features['validated'] ?? 0),
            'features_total' => (int) ($features['total'] ?? 0),
            'finance_status' => (string) ($finance['status'] ?? 'healthy'),
            'finance_budget' => (float) ($finance['budget'] ?? 0),
            'finance_spent' => (float) ($finance['spent'] ?? 0),
            'finance_forecast' => (float) ($finance['forecast'] ?? 0),
            'finance_over_budget' => ($finance['over_budget'] ?? false) === true,
            'finance_trend_up' => count(array_filter((array) ($data['finance_trends'] ?? []), static fn (array $t): bool => ($t['direction'] ?? '') === 'up')),
            'finance_trend_down' => count(array_filter((array) ($data['finance_trends'] ?? []), static fn (array $t): bool => ($t['direction'] ?? '') === 'down')),
            'hardware_total' => count($hardwareRows),
            'hardware_ready' => $hardwareReady,
            'hardware_failed_keys' => $hardwareFailedKeys,
            'hardware_service_ready' => $hardwareServiceReady,
            'repair_score_avg' => $repairScoreAvg,
            'hardware_ai_assisted' => $aiAssistedHardware,
            'hardware_ai_reviewed' => $aiReviewedHardware,
            'next_actions' => array_map(static fn (array $action): string => (string) ($action['code'] ?? ''), $actions),
            'finance_actions' => self::financeActionItems((array) ($finance['alerts'] ?? [])),
            'finance_gaps' => (array) ($data['finance_gaps'] ?? []),
            'finance_consistency_warnings' => array_values(array_map(
                static fn (array $trend): array => [
                    'program_id' => (int) ($trend['program_id'] ?? 0),
                    'warnings' => (array) ($trend['consistency']['warnings'] ?? []),
                ],
                array_filter((array) ($data['finance_trends'] ?? []), static fn (array $trend): bool => ($trend['consistency']['ok'] ?? true) !== true)
            )),
            'preflight' => [
                'hardware_total' => count((array) ($data['hardware_rows'] ?? [])),
                'hardware_blocked' => count(array_filter((array) ($data['hardware_rows'] ?? []), static fn (array $row): bool => ($row['ready'] ?? false) !== true)),
                'finance_alerts' => count((array) ($finance['alerts'] ?? [])),
                'finance_gaps' => count((array) ($data['finance_gaps'] ?? [])),
                'finance_consistency' => count(array_filter((array) ($data['finance_trends'] ?? []), static fn (array $trend): bool => ($trend['consistency']['ok'] ?? true) !== true)),
                'gate_not_evaluated' => count((array) ($evidenceGaps ?? [])),
            ],
            'gate_not_evaluated' => $evidenceGaps ?? [],
            'npi_decisions' => $npiDecisions,
        ];
    }

    /** PMO 周报 Markdown（英文标题/数值，避免多语言正文残留）。 */
    public static function weeklyMarkdown(array $visibility = []): string
    {
        $r = self::weeklyReport($visibility);
        $lines = [
            '# R&D Weekly Report',
            '',
            '- Generated: ' . $r['generated_at'],
            '- Source: ' . $r['source'],
            '',
            '## Function matrix',
            '',
            '| Metric | Value |',
            '|---|---|',
            '| Functions | ' . $r['functions'] . ' |',
            '| Work items | ' . $r['items'] . ' |',
            '| Done | ' . $r['done'] . ' |',
            '| Coverage | ' . $r['coverage'] . '% |',
            '| Blocked items | ' . $r['blocked_items'] . ' |',
            '| Function gaps | ' . $r['gaps'] . ' |',
            '',
            '## Concept readiness',
            '',
            '| Metric | Value |',
            '|---|---|',
            '| Score | ' . $r['concept_score'] . ' |',
            '| Label | ' . $r['concept_label'] . ' |',
            '| Ready | ' . ($r['concept_ready'] ? 'yes' : 'no') . ' |',
            '| Blockers | ' . $r['concept_blockers'] . ' |',
            '| Features validated | ' . $r['features_validated'] . '/' . $r['features_total'] . ' |',
            '',
            '## Finance',
            '',
            '| Metric | Value |',
            '|---|---|',
            '| Status | ' . $r['finance_status'] . ' |',
            '| Budget | ' . number_format($r['finance_budget'], 2) . ' |',
            '| Spent | ' . number_format($r['finance_spent'], 2) . ' |',
            '| Forecast | ' . number_format($r['finance_forecast'], 2) . ' |',
            '| Over budget | ' . ($r['finance_over_budget'] ? 'yes' : 'no') . ' |',
            '',
            '## Laptop hardware gates',
            '',
            '- Ready payloads: ' . $r['hardware_ready'] . '/' . $r['hardware_total'],
            '- Failed gate keys: ' . ($r['hardware_failed_keys'] === [] ? 'none' : implode(', ', $r['hardware_failed_keys'])),
            '- Service-ready payloads: ' . (int) ($r['hardware_service_ready'] ?? 0) . '/' . (int) ($r['hardware_total'] ?? 0),
            '- Repair score avg (evidence only): ' . ($r['repair_score_avg'] === null ? 'n/a' : (string) $r['repair_score_avg']),
            '- AI-assisted hardware payloads: ' . (int) ($r['hardware_ai_assisted'] ?? 0) . '; with reviewer: ' . (int) ($r['hardware_ai_reviewed'] ?? 0),
            '',
            '## Next actions (read-only)',
            '',
            $r['next_actions'] === [] ? '- None' : implode("\n", array_map(static fn (string $code): string => '- ' . $code, $r['next_actions'])),
            '',
            '## Finance actions (read-only)',
            '',
        ];
        if ($r['finance_actions'] === []) {
            $lines[] = '- None';
        } else {
            foreach ($r['finance_actions'] as $financeAction) {
                $lines[] = '- [' . $financeAction['severity'] . '] ' . $financeAction['action'] . ' (' . $financeAction['code'] . ')';
            }
        }
        $lines[] = '';
        $lines[] = '## Finance data quality (read-only)';
        $lines[] = '';
        if ($r['finance_gaps'] === [] && $r['finance_consistency_warnings'] === []) {
            $lines[] = '- None';
        } else {
            foreach ($r['finance_gaps'] as $gap) {
                $lines[] = '- gap | program=' . (int) ($gap['program_id'] ?? 0) . ' | ' . (string) ($gap['code'] ?? '');
            }
            foreach ($r['finance_consistency_warnings'] as $warningRow) {
                $lines[] = '- consistency | program=' . (int) ($warningRow['program_id'] ?? 0) . ' | ' . implode(',', (array) ($warningRow['warnings'] ?? []));
            }
        }
        $lines[] = '';
        $lines[] = '## Preflight summary (read-only)';
        $lines[] = '';
        $lines[] = '- hardware | total=' . (int) ($r['preflight']['hardware_total'] ?? 0) . ' | blocked=' . (int) ($r['preflight']['hardware_blocked'] ?? 0);
        $lines[] = '- finance | alerts=' . (int) ($r['preflight']['finance_alerts'] ?? 0)
            . ' | gaps=' . (int) ($r['preflight']['finance_gaps'] ?? 0)
            . ' | consistency=' . (int) ($r['preflight']['finance_consistency'] ?? 0);
        $lines[] = '- gate evidence | not evaluated=' . (int) ($r['preflight']['gate_not_evaluated'] ?? 0);
        foreach ((array) ($r['gate_not_evaluated'] ?? []) as $gateGap) {
            $lines[] = '  - program=' . (int) ($gateGap['program_id'] ?? 0) . ' | ' . implode(',', (array) ($gateGap['missing'] ?? []));
        }
        $lines[] = '';
        $lines[] = '## NPI gate decisions (latest 5)';
        $lines[] = '';
        if ($r['npi_decisions'] === []) {
            $lines[] = '- None';
        } else {
            foreach ($r['npi_decisions'] as $decision) {
                $lines[] = '- ' . $decision['created_at'] . ' | ' . $decision['action'] . ' | decision=' . $decision['decision'] . ' | stage=' . $decision['stage'] . ' | npi_program=' . $decision['npi_program_id'];
            }
        }
        $lines[] = '';
        return implode("\n", $lines);
    }
}
