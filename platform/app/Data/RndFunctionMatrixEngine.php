<?php
declare(strict_types=1);

/**
 * 研发职能矩阵 × 财务 × 产品概念聚合引擎（纯数组、无 IO、不可变）。
 *
 * 目标（1000 轮目标第 2 轮）：
 *   - 把 RD 职能矩阵中每个职能的工作事项显式化；
 *   - 把研发财务（预算/承诺/实耗/预测/单台成本/毛利）纳入同一视图；
 *   - 把全部职能的成功证据聚合为“最终产品概念”就绪度。
 *
 * 用法：
 *   $engine = new RndFunctionMatrixEngine([
 *     'items'   => [ ['function'=>'hardware','title'=>'热设计','status'=>'done','critical'=>true,'deliverable'=>'热验证','evidence'=>'...'], ... ],
 *     'finance' => ['budget'=>..., 'committed'=>..., 'spent'=>..., 'forecast'=>..., 'unit_cost'=>..., 'price'=>..., 'volume'=>...],
 *     'features'=> [ ['name'=>'18h 续航','function'=>'battery','status'=>'validated','critical'=>true,'evidence'=>'...'], ... ],
 *   ]);
 *   $engine->dashboard();
 */
final class RndFunctionMatrixEngine
{
    /** @var array<string, array{label: string, deliverables: list<string>}> RD 职能矩阵（12 职能） */
    public const FUNCTIONS = [
        'product' => ['label' => '产品定义', 'deliverables' => ['产品愿景', '用户场景', '产品路线']],
        'hardware' => ['label' => '硬件架构', 'deliverables' => ['原理图', '关键器件', '接口定义']],
        'mechanical' => ['label' => '结构机构', 'deliverables' => ['ID 设计', '结构堆叠', '可靠性']],
        'thermal' => ['label' => '散热', 'deliverables' => ['热仿真', '表面温度', '风道']],
        'battery' => ['label' => '电池续航', 'deliverables' => ['容量', '续航', '安全']],
        'software' => ['label' => '软件系统', 'deliverables' => ['OS 适配', '驱动', '升级']],
        'firmware' => ['label' => '固件/EC', 'deliverables' => ['EC', 'BIOS', '电源管理']],
        'supply_chain' => ['label' => '供应链', 'deliverables' => ['BOM 成本', '双供', '交期']],
        'quality' => ['label' => '质量', 'deliverables' => ['测试计划', 'AQL', '失效分析']],
        'manufacturing' => ['label' => '制造工艺', 'deliverables' => ['DFM', '治具', '良率']],
        'finance' => ['label' => '研发财务', 'deliverables' => ['预算', '实耗', '单台成本']],
        'program' => ['label' => '项目管理', 'deliverables' => ['里程碑', '风险', '决策记录']],
    ];

    /** @var list<string> 工作事项状态 */
    public const ITEM_STATUSES = ['planned', 'in_progress', 'done', 'blocked', 'cancelled'];
    /** 受控状态迁移（done/cancelled 为终态，不通过 update 回退）。 */
    public const ITEM_TRANSITIONS = [
        'planned' => ['in_progress', 'done', 'blocked', 'cancelled'],
        'in_progress' => ['done', 'blocked', 'cancelled'],
        'blocked' => ['in_progress', 'cancelled'],
        'done' => [],
        'cancelled' => [],
    ];

    /** @var list<string> 概念特性状态 */
    public const FEATURE_STATUSES = ['defined', 'validated', 'blocked', 'dropped'];
    /** 概念特性受控迁移（validated/dropped 为终态）。 */
    public const FEATURE_TRANSITIONS = [
        'defined' => ['validated', 'blocked', 'dropped'],
        'blocked' => ['defined', 'validated', 'dropped'],
        'validated' => [],
        'dropped' => [],
    ];

    /** 参与最终产品概念聚合的职能 */
    public const CONCEPT_FUNCTIONS = ['product', 'hardware', 'mechanical', 'thermal', 'battery', 'software', 'quality', 'manufacturing', 'finance'];

    /** @var array<string, array<string, mixed>> */
    private array $input;

    /** @param array<string, mixed> $input */
    public function __construct(array $input = [])
    {
        $this->input = $input;
    }

    /**
     * 只读变更影响分析：模拟事项/特性状态变化，返回指标前后与差值。
     * 不写数据库、不自动执行状态变更。
     *
     * @return array<string, mixed>
     */
    public function impactOfChange(string $kind, int $id, string $toStatus): array
    {
        $kind = trim($kind);
        if (!in_array($kind, ['item', 'feature'], true)) {
            throw new InvalidArgumentException('影响分析的变更类型仅支持 item/feature');
        }
        $items = is_array($this->input['items'] ?? null) ? $this->input['items'] : [];
        $features = is_array($this->input['features'] ?? null) ? $this->input['features'] : [];
        $list = $kind === 'item' ? $items : $features;
        $found = false;
        $from = '';
        foreach ($list as $index => $row) {
            if (!is_array($row) || (int) ($row['id'] ?? -1) !== $id) {
                continue;
            }
            $found = true;
            $from = trim((string) ($row['status'] ?? ''));
            $list[$index]['status'] = $toStatus;
            break;
        }
        if (!$found) {
            throw new InvalidArgumentException('未找到待分析的事项/特性：' . $id);
        }
        $allowed = $kind === 'item'
            ? in_array($toStatus, self::ITEM_TRANSITIONS[$from] ?? [], true)
            : in_array($toStatus, self::FEATURE_TRANSITIONS[$from] ?? [], true);
        $before = $this->metrics($items, $features);
        $after = $this->metrics(
            $kind === 'item' ? $list : $items,
            $kind === 'feature' ? $list : $features
        );
        return [
            'kind' => $kind,
            'id' => $id,
            'from' => $from,
            'to' => $toStatus,
            'allowed' => $allowed || $from === $toStatus,
            'changed' => $from !== $toStatus,
            'before' => $before,
            'after' => $after,
            'delta' => [
                'score' => $after['score'] - $before['score'],
                'coverage' => $after['coverage'] - $before['coverage'],
                'blockers' => $after['blockers'] - $before['blockers'],
                'validated' => $after['validated'] - $before['validated'],
            ],
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param list<array<string, mixed>> $features
     * @return array{score: int, ready: bool, coverage: int, blockers: int, validated: int}
     */
    private function metrics(array $items, array $features): array
    {
        $dashboard = (new self(['items' => $items, 'features' => $features, 'finance' => $this->input['finance'] ?? []]))->dashboard();
        $matrix = (array) ($dashboard['matrix'] ?? []);
        $concept = (array) ($dashboard['concept'] ?? []);
        $featureSummary = (array) ($concept['feature_summary'] ?? []);
        return [
            'score' => (int) ($concept['score'] ?? 0),
            'ready' => ($concept['ready'] ?? false) === true,
            'coverage' => (int) ($matrix['summary']['coverage'] ?? 0),
            'blockers' => count((array) ($concept['blockers'] ?? [])),
            'validated' => (int) ($featureSummary['validated'] ?? 0),
        ];
    }

    /** @return list<string> */
    public function functionKeys(): array
    {
        return array_keys(self::FUNCTIONS);
    }

    /**
     * 职能矩阵：每个职能的工作事项总数/完成/阻断/关键未完成/交付物覆盖。
     *
     * @param list<array<string, mixed>> $items
     * @return array{rows: list<array<string, mixed>>, summary: array<string, int>, gaps: list<string>}
     */
    public function functionMatrix(array $items): array
    {
        $byFunction = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $function = trim((string) ($item['function'] ?? ''));
            if (!isset(self::FUNCTIONS[$function])) {
                continue;
            }
            $status = trim((string) ($item['status'] ?? 'planned'));
            if (!in_array($status, self::ITEM_STATUSES, true)) {
                $status = 'planned';
            }
            $byFunction[$function][] = [
                'title' => trim((string) ($item['title'] ?? '')),
                'status' => $status,
                'critical' => ($item['critical'] ?? false) === true,
                'deliverable' => trim((string) ($item['deliverable'] ?? '')),
                'owner' => trim((string) ($item['owner'] ?? '')),
                'evidence' => trim((string) ($item['evidence'] ?? '')),
            ];
        }
        $rows = [];
        $gaps = [];
        $totalAll = 0;
        $doneAll = 0;
        $blockedAll = 0;
        foreach (self::FUNCTIONS as $key => $meta) {
            $list = $byFunction[$key] ?? [];
            $total = count($list);
            $done = 0;
            $blocked = 0;
            $criticalOpen = 0;
            $covered = [];
            foreach ($list as $item) {
                if ($item['status'] === 'done') {
                    $done++;
                }
                if ($item['status'] === 'blocked') {
                    $blocked++;
                }
                if ($item['critical'] && !in_array($item['status'], ['done', 'cancelled'], true)) {
                    $criticalOpen++;
                }
                if ($item['status'] === 'done' && $item['deliverable'] !== '') {
                    $covered[$item['deliverable']] = true;
                }
            }
            $missingDeliverables = [];
            foreach ($meta['deliverables'] as $deliverable) {
                if (!isset($covered[$deliverable])) {
                    $missingDeliverables[] = $deliverable;
                }
            }
            $coverage = $meta['deliverables'] !== [] ? (int) round((count($meta['deliverables']) - count($missingDeliverables)) / count($meta['deliverables']) * 100) : 0;
            if ($total === 0) {
                $gaps[] = $meta['label'] . '：无工作事项';
            } elseif ($criticalOpen > 0) {
                $gaps[] = $meta['label'] . '：关键事项未完成 ' . $criticalOpen;
            } elseif ($missingDeliverables !== []) {
                $gaps[] = $meta['label'] . '：交付物缺口 ' . implode('/', $missingDeliverables);
            }
            $rows[] = [
                'key' => $key,
                'label' => $meta['label'],
                'total' => $total,
                'done' => $done,
                'blocked' => $blocked,
                'critical_open' => $criticalOpen,
                'coverage' => $coverage,
                'missing_deliverables' => $missingDeliverables,
            ];
            $totalAll += $total;
            $doneAll += $done;
            $blockedAll += $blocked;
        }
        return [
            'rows' => $rows,
            'summary' => [
                'functions' => count(self::FUNCTIONS),
                'items' => $totalAll,
                'done' => $doneAll,
                'blocked' => $blockedAll,
                'coverage' => $totalAll > 0 ? (int) round($doneAll / $totalAll * 100) : 0,
            ],
            'gaps' => $gaps,
        ];
    }

    /**
     * 研发财务摘要：预算/承诺/实耗/预测/单台成本/毛利/健康度。
     *
     * @param array<string, mixed> $finance
     * @return array<string, mixed>
     */
    public function financeSummary(array $finance): array
    {
        $budget = max(0.0, (float) ($finance['budget'] ?? 0));
        $committed = max(0.0, (float) ($finance['committed'] ?? 0));
        $spent = max(0.0, (float) ($finance['spent'] ?? 0));
        $forecast = max(0.0, (float) ($finance['forecast'] ?? $spent));
        $unitCost = (float) ($finance['unit_cost'] ?? 0);
        $price = (float) ($finance['price'] ?? 0);
        $volume = max(0, (int) ($finance['volume'] ?? 0));
        $burn = $budget > 0 ? $spent / $budget : 0.0;
        $variance = $budget - $forecast;
        $overBudget = $budget > 0 && $forecast > $budget;
        $unitMargin = $price - $unitCost;
        $marginPct = $price > 0 ? $unitMargin / $price * 100 : 0.0;
        $status = 'healthy';
        $warnings = [];
        $blockers = [];
        $alerts = [];
        if ($overBudget) {
            $status = 'risk';
            $blockers[] = '研发预测超预算：' . number_format($forecast - $budget, 2);
            $alerts[] = ['code' => 'forecast_over_budget', 'severity' => 'error', 'message' => 'Forecast exceeds budget by ' . number_format($forecast - $budget, 2)];
        } elseif ($burn > 0.8) {
            $status = 'watch';
            $warnings[] = '预算实耗率 ' . number_format($burn * 100, 1) . '%';
            $alerts[] = ['code' => 'burn_rate_high', 'severity' => 'warning', 'message' => 'Burn rate ' . number_format($burn * 100, 1) . '%'];
        }
        if ($budget > 0 && $spent > $budget) {
            $status = 'risk';
            $blockers[] = '研发实耗已超预算：' . number_format($spent - $budget, 2);
            $alerts[] = ['code' => 'actual_over_budget', 'severity' => 'error', 'message' => 'Actual spend exceeds budget'];
        }
        if ($budget > 0 && !$overBudget && $forecast > $budget * 0.9) {
            $alerts[] = ['code' => 'forecast_near_budget', 'severity' => 'warning', 'message' => 'Forecast within 10% of budget'];
        }
        if ($budget <= 0 && $spent > 0) {
            $warnings[] = '缺少预算但已有实耗';
            $alerts[] = ['code' => 'missing_budget', 'severity' => 'warning', 'message' => 'Spend without budget'];
        }
        if ($price > 0 && $unitMargin < 0) {
            $warnings[] = '单台毛利为负';
            $alerts[] = ['code' => 'margin_negative', 'severity' => 'warning', 'message' => 'Unit margin negative'];
        } elseif ($price > 0 && $marginPct < 5.0) {
            $warnings[] = '单台毛利率低于 5%';
            $alerts[] = ['code' => 'margin_thin', 'severity' => 'warning', 'message' => 'Unit margin below 5%'];
        }
        if ($committed > $budget) {
            $warnings[] = '已承诺金额超过预算';
            $alerts[] = ['code' => 'committed_over_budget', 'severity' => 'warning', 'message' => 'Committed exceeds budget'];
        }
        if ($status === 'healthy' && $warnings !== []) {
            $status = 'watch';
        }
        return [
            'budget' => $budget,
            'committed' => $committed,
            'spent' => $spent,
            'forecast' => $forecast,
            'burn_rate' => $burn,
            'variance' => $variance,
            'over_budget' => $overBudget,
            'unit_cost' => $unitCost,
            'price' => $price,
            'volume' => $volume,
            'unit_margin' => $unitMargin,
            'margin_pct' => $marginPct,
            'program_margin' => $volume > 0 ? $unitMargin * $volume : $unitMargin,
            'status' => $status,
            'warnings' => $warnings,
            'blockers' => $blockers,
            'alerts' => $alerts,
        ];
    }

    /**
     * 最终产品概念就绪度：职能矩阵 + 概念特性 + 财务聚合。
     *
     * @param list<array<string, mixed>> $features
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed> $finance
     * @return array<string, mixed>
     */
    public function conceptReadiness(array $features, array $items, array $finance): array
    {
        $normalized = [];
        foreach ($features as $feature) {
            if (!is_array($feature)) {
                continue;
            }
            $status = trim((string) ($feature['status'] ?? 'defined'));
            if (!in_array($status, self::FEATURE_STATUSES, true)) {
                $status = 'defined';
            }
            $normalized[] = [
                'name' => trim((string) ($feature['name'] ?? '')),
                'function' => trim((string) ($feature['function'] ?? '')),
                'status' => $status,
                'critical' => ($feature['critical'] ?? false) === true,
                'evidence' => trim((string) ($feature['evidence'] ?? '')),
            ];
        }
        $matrix = $this->functionMatrix($items);
        $financeSummary = $this->financeSummary($finance);
        $validated = 0;
        $blocked = 0;
        $criticalGaps = [];
        $featureFunctions = [];
        foreach ($normalized as $feature) {
            $featureFunctions[$feature['function']] = true;
            if ($feature['status'] === 'validated' && $feature['evidence'] !== '') {
                $validated++;
            }
            if ($feature['status'] === 'blocked') {
                $blocked++;
            }
            if ($feature['critical'] && ($feature['status'] !== 'validated' || $feature['evidence'] === '')) {
                $criticalGaps[] = $feature['name'] !== '' ? $feature['name'] : '未命名特性';
            }
        }
        $missingFunctions = [];
        $matrixByKey = [];
        foreach ($matrix['rows'] as $row) {
            $matrixByKey[$row['key']] = $row;
        }
        foreach (self::CONCEPT_FUNCTIONS as $key) {
            $row = $matrixByKey[$key] ?? null;
            if ($row === null || $row['total'] === 0) {
                $missingFunctions[] = self::FUNCTIONS[$key]['label'];
            }
        }
        $blockers = [];
        $warnings = [];
        foreach ($criticalGaps as $gap) {
            $blockers[] = '关键概念特性未验证：' . $gap;
        }
        foreach ($missingFunctions as $label) {
            $blockers[] = '概念所需职能无工作事项：' . $label;
        }
        if ($financeSummary['over_budget']) {
            $blockers[] = '研发预测超预算，概念不可承诺';
        }
        if ($blocked > 0) {
            $warnings[] = '概念特性阻断 ' . $blocked . ' 项';
        }
        if ($matrix['gaps'] !== []) {
            foreach ($matrix['gaps'] as $gap) {
                $warnings[] = '职能缺口：' . $gap;
            }
        }
        $score = 100 - 15 * count($criticalGaps) - 8 * count($missingFunctions) - 5 * $blocked;
        if ($financeSummary['over_budget']) {
            $score -= 20;
        } elseif ($financeSummary['status'] === 'watch') {
            $score -= 5;
        }
        $score = max(0, min(100, $score));
        $label = 'risk';
        if ($blockers === [] && $score >= 90) {
            $label = 'excellent';
        } elseif ($blockers === [] && $score >= 75) {
            $label = 'strong';
        } elseif ($score >= 60) {
            $label = 'watch';
        }
        return [
            'features' => $normalized,
            'feature_summary' => [
                'total' => count($normalized),
                'validated' => $validated,
                'blocked' => $blocked,
                'critical_gaps' => count($criticalGaps),
                'coverage' => count($normalized) > 0 ? (int) round($validated / count($normalized) * 100) : 0,
            ],
            'function_matrix' => $matrix,
            'finance' => $financeSummary,
            'missing_concept_functions' => $missingFunctions,
            'score' => $score,
            'label' => $label,
            'ready' => $blockers === [],
            'blockers' => array_values(array_unique($blockers)),
            'warnings' => array_values(array_unique($warnings)),
            'all_functions_aggregated' => $missingFunctions === [] && $criticalGaps === [],
        ];
    }

    /**
     * 概念门禁阻断项：直接并入 NPI/R&D 阶段门。
     *
     * @return list<string>
     */
    public function conceptGateBlockers(): array
    {
        $dashboard = $this->dashboard();
        return $dashboard['concept']['blockers'];
    }

    /**
     * 一页式仪表盘：职能 + 财务 + 概念就绪。
     *
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        $items = (array) ($this->input['items'] ?? []);
        $features = (array) ($this->input['features'] ?? []);
        $finance = (array) ($this->input['finance'] ?? []);
        $matrix = $this->functionMatrix($items);
        return [
            'matrix' => $matrix,
            'finance' => $this->financeSummary($finance),
            'concept' => $this->conceptReadiness($features, $items, $finance),
        ];
    }
}
