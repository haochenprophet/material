<?php
declare(strict_types=1);

/**
 * 全球笔记本电脑 NPI 平台 · 页面取数装配（v3.0）。
 *
 * - engine()：数据库可用时读 PdoLaptopNpiRepository 组装 LaptopNpiEngine；
 *   无库 / 缺表 / 查询失败时降级为确定性演示快照（source 区分 demo_not_configured /
 *   demo_empty / demo_error / database）。
 * - demoSnapshot()：10 个演示项目分别覆盖 10 个公司画像与 5 种生命周期模型，
 *   阶段、检查项、任务、风险、决策、事件与 LaptopNpiTemplates 自洽。
 * - profileComparison() / complianceMatrix()：模板派生的只读对比数据。
 */
final class LaptopNpiPageData
{
    /** 演示数据固定基准时间（确定性，跨天渲染一致） */
    public const DEMO_NOW = '2026-12-07 10:00:00';

    /**
     * 页面统一取数入口。
     *
     * @return array{engine: LaptopNpiEngine, demo: bool, source: string, profiles: list<array<string,mixed>>, summary: array<string,mixed>}
     */
    public static function engine(): array
    {
        $profiles = self::profileComparison();

        if (Database::configured()) {
            try {
                $repo = new PdoLaptopNpiRepository(Database::pdo());
                $programs = $repo->programs();
                if ($programs !== []) {
                    $snapshot = self::fromRepository($repo, $programs);
                    return self::result(new LaptopNpiEngine($snapshot), false, 'database', $profiles);
                }
                return self::result(new LaptopNpiEngine(self::demoSnapshot(), self::DEMO_NOW), true, 'demo_empty', $profiles);
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                return self::result(new LaptopNpiEngine(self::demoSnapshot(), self::DEMO_NOW), true, 'demo_error', $profiles);
            }
        }

        return self::result(new LaptopNpiEngine(self::demoSnapshot(), self::DEMO_NOW), true, 'demo_not_configured', $profiles);
    }

    /**
     * @param list<array<string,mixed>> $profiles
     * @return array{engine: LaptopNpiEngine, demo: bool, source: string, profiles: list<array<string,mixed>>, summary: array<string,mixed>}
     */
    private static function result(LaptopNpiEngine $engine, bool $demo, string $source, array $profiles): array
    {
        return [
            'engine' => $engine,
            'demo' => $demo,
            'source' => $source,
            'profiles' => $profiles,
            'summary' => self::summaryOf($engine),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function summaryOf(LaptopNpiEngine $engine): array
    {
        $kpis = [];
        if (method_exists($engine, 'kpis')) {
            try {
                $kpis = $engine->kpis();
            } catch (Throwable) {
                $kpis = [];
            }
        }
        $programs = 0;
        try {
            $programs = count($engine->programs());
        } catch (Throwable) {
            $programs = 0;
        }
        return array_merge([
            'programs' => $programs,
            'gates_ready' => 0,
            'gates_blocked' => 0,
            'checks_total' => 0,
            'verified' => 0,
            'tasks_open' => 0,
            'overdue' => 0,
            'risks' => 0,
            'compliance_gaps' => 0,
            'by_workstream' => [],
            'by_stage' => [],
            'by_profile' => [],
        ], is_array($kpis) ? $kpis : [], [
            'profile_count' => count(LaptopNpiTemplates::PROFILES),
        ]);
    }

    /**
     * @param list<array<string,mixed>> $programs
     * @return array<string, mixed>
     */
    private static function fromRepository(PdoLaptopNpiRepository $repo, array $programs): array
    {
        $stages = [];
        $checks = [];
        $tasks = [];
        $risks = [];
        $decisions = [];
        $events = [];
        $signals = [];
        $integration = null;
        try {
            $integration = new RndIntegrationService(Database::pdo());
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
        }
        foreach ($programs as $program) {
            $programId = (int) ($program['id'] ?? 0);
            if ($programId < 1) {
                continue;
            }
            $stages = array_merge($stages, $repo->stages($programId));
            $checks = array_merge($checks, $repo->checks($programId));
            $tasks = array_merge($tasks, $repo->tasks($programId));
            $risks = array_merge($risks, $repo->risks($programId));
            $decisions = array_merge($decisions, $repo->decisions($programId));
            $events = array_merge($events, $repo->events($programId));
            $projectId = (int) ($program['project_id'] ?? 0);
            if ($integration !== null && $projectId > 0) {
                $signals[(string) $programId] = $integration->signalsForProject($projectId);
            }
        }
        return [
            'programs' => $programs,
            'stages' => $stages,
            'checks' => $checks,
            'tasks' => $tasks,
            'risks' => $risks,
            'decisions' => $decisions,
            'events' => $events,
            'signals' => $signals,
        ];
    }

    /**
     * 10 画像对比（模板派生）。
     *
     * @return list<array<string, mixed>>
     */
    public static function profileComparison(): array
    {
        $rows = [];
        foreach (LaptopNpiTemplates::PROFILES as $code => $profile) {
            $lifecycleModel = (string) ($profile['lifecycle_model'] ?? 'global_npi');
            $lifecycle = LaptopNpiTemplates::LIFECYCLE_MODELS[$lifecycleModel] ?? ['label' => $lifecycleModel, 'stages' => []];
            $stages = (array) ($lifecycle['stages'] ?? []);
            $checkCount = 0;
            foreach ($stages as $stage) {
                $checkCount += count(LaptopNpiTemplates::checksFor((string) $code, (string) $stage));
            }
            $rows[] = [
                'code' => (string) $code,
                'label' => (string) ($profile['label'] ?? $code),
                'company_type' => (string) ($profile['company_type'] ?? ''),
                'region' => (string) ($profile['region'] ?? ''),
                'lifecycle_model' => $lifecycleModel,
                'lifecycle_label' => (string) ($lifecycle['label'] ?? $lifecycleModel),
                'stage_count' => count($stages),
                'check_count' => $checkCount,
                'gate_strictness' => (int) ($profile['gate_strictness'] ?? 2),
                'markets' => (array) ($profile['markets'] ?? []),
                'workstream_weights' => (array) ($profile['workstream_weights'] ?? []),
                'description' => (string) ($profile['description'] ?? ''),
                'evidence' => (string) ($profile['evidence'] ?? ''),
                'sops' => (array) ($profile['sops'] ?? []),
            ];
        }
        return $rows;
    }

    /**
     * 全球合规矩阵（模板派生）。
     *
     * @return array<string, mixed>
     */
    public static function complianceMatrix(): array
    {
        $total = 0;
        $blocking = 0;
        foreach (LaptopNpiTemplates::COMPLIANCE as $items) {
            foreach ($items as $item) {
                $total++;
                if (!empty($item['blocking'])) {
                    $blocking++;
                }
            }
        }
        return [
            'markets' => LaptopNpiTemplates::COMPLIANCE,
            'platform_certs' => LaptopNpiTemplates::PLATFORM_CERTS,
            'market_count' => count(LaptopNpiTemplates::COMPLIANCE),
            'requirement_total' => $total,
            'blocking_total' => $blocking,
        ];
    }

    /**
     * 10 个项目演示快照（确定性）。
     *
     * @return array<string, mixed>
     */
    public static function demoSnapshot(): array
    {
        $today = substr(self::DEMO_NOW, 0, 10);
        $definitions = self::demoDefinitions();
        $ownerByRole = [
            'portfolio' => '赵企划', 'pm' => '陈工', 'rd_lead' => '李研发', 'finance' => '钱财务',
            'id' => '赵设计', 'me' => '钱结构', 'power' => '孙电源', 'ee' => '李电子', 'layout' => '周布局',
            'ec' => '吴固件', 'bios' => '郑 BIOS', 'driver' => '王驱动', 'sa' => '冯系统', 'os' => '陈镜像',
            'ft' => '褚产测', 'qa' => '卫品质', 'dqa' => '蒋设计品质', 'ca' => '沈认证',
            'supply_lead' => '孙供应', 'mfg_lead' => '周制造', 'qa_lead' => '卫品质', 'ca_lead' => '沈认证',
            'commercial_lead' => '王商务', 'service_lead' => '韩服务', 'executive' => '高管评审会',
        ];

        $programs = [];
        $stages = [];
        $checks = [];
        $tasks = [];
        $risks = [];
        $decisions = [];
        $events = [];
        $seq = ['check' => 0, 'task' => 0, 'risk' => 0, 'decision' => 0, 'event' => 0];
        $addEvent = static function (string $programId, string $entityType, string $entityId, string $actor, string $action, string $message, string $createdAt) use (&$events, &$seq): void {
            $seq['event']++;
            $events[] = [
                'id' => $seq['event'],
                'program_id' => $programId,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'action' => $action,
                'actor' => $actor,
                'message' => $message,
                'created_at' => $createdAt,
            ];
        };
        $ownerFor = static function (string $role) use ($ownerByRole): string {
            return (string) ($ownerByRole[$role] ?? '待指派');
        };

        foreach ($definitions as $index => $definition) {
            $programId = $index + 1;
            $profileCode = (string) $definition['profile'];
            $profile = LaptopNpiTemplates::profile($profileCode);
            $lifecycleModel = (string) ($profile['lifecycle_model'] ?? 'global_npi');
            $lifecycle = LaptopNpiTemplates::lifecycle($lifecycleModel);
            $stageCodes = array_values((array) ($lifecycle['stages'] ?? []));
            $currentIndex = min((int) $definition['current_index'], max(0, count($stageCodes) - 1));
            $currentStage = (string) ($stageCodes[$currentIndex] ?? 'plan');
            $durations = [];
            $totalDays = 0;
            foreach ($stageCodes as $stageCode) {
                $days = (int) (LaptopNpiTemplates::STAGES[$stageCode]['duration_days'] ?? 30);
                $durations[$stageCode] = $days;
                $totalDays += $days;
            }
            $elapsed = 0;
            for ($i = 0; $i < $currentIndex; $i++) {
                $elapsed += (int) $durations[(string) $stageCodes[$i]];
            }
            $elapsed += (int) floor(((int) $durations[$currentStage]) / 3);
            $startDate = self::addDays($today, -$elapsed);
            // 目标上市日：取含 MP（canonical=mp）阶段的累计工期，而非整条生命周期末尾。
            $launchDays = $totalDays;
            $cumulativeDays = 0;
            foreach ($stageCodes as $stageCode) {
                $stageCode = (string) $stageCode;
                $cumulativeDays += (int) $durations[$stageCode];
                $canonicalStage = (string) (LaptopNpiTemplates::STAGES[$stageCode]['canonical'] ?? $stageCode);
                if ($canonicalStage === 'mp') {
                    $launchDays = $cumulativeDays;
                    break;
                }
            }
            $targetLaunch = self::addDays($startDate, $launchDays);
            $programNo = 'NPI-' . substr($today, 0, 4) . '-' . str_pad((string) $programId, 4, '0', STR_PAD_LEFT);
            $createdAt = self::dt($startDate, '09:00:00');
            $programs[] = [
                'id' => $programId,
                'program_no' => $programNo,
                'name' => (string) $definition['name'],
                'template_code' => 'tpl-' . $profileCode,
                'base_profile' => $profileCode,
                'company_type' => (string) ($profile['company_type'] ?? ''),
                'product_line' => (string) $definition['product_line'],
                'product_type' => (string) $definition['product_type'],
                'customer' => (string) $definition['customer'],
                'markets' => array_values((array) $definition['markets']),
                'lifecycle_model' => $lifecycleModel,
                'current_stage' => $currentStage,
                'status' => 'active',
                'pm_owner' => (string) $definition['pm'],
                'start_date' => $startDate,
                'target_launch' => $targetLaunch,
                'budget_cents' => (int) $definition['budget_cents'],
                'currency' => (string) $definition['currency'],
                'demand_qty' => (int) $definition['demand_qty'],
                'project_id' => $definition['project_id'],
                'config_json' => '{}',
                'created_at' => $createdAt,
                'updated_at' => self::dt(self::addDays($today, -1), '18:00:00'),
            ];
            $addEvent((string) $programId, 'program', (string) $programId, (string) $definition['pm'], 'created', 'NPI 项目创建并种入 ' . count($stageCodes) . ' 阶段 / 检查项 / 任务模板', $createdAt);

            $cursor = 0;
            foreach ($stageCodes as $stageIndex => $stageCode) {
                $stageCode = (string) $stageCode;
                $stageStart = self::addDays($startDate, $cursor);
                $stageEnd = self::addDays($stageStart, max(1, (int) $durations[$stageCode]) - 1);
                $cursor += (int) $durations[$stageCode];
                $isPast = $stageIndex < $currentIndex;
                $isCurrent = $stageIndex === $currentIndex;
                $stageStatus = $isPast ? 'approved' : ($isCurrent ? (string) $definition['current_status'] : 'not_started');
                $decidedAt = $isPast ? self::dt($stageEnd, '17:30:00') : '';
                $stages[] = [
                    'id' => $programId * 100 + $stageIndex + 1,
                    'program_id' => $programId,
                    'stage_code' => $stageCode,
                    'seq' => $stageIndex + 1,
                    'name' => (string) (LaptopNpiTemplates::STAGES[$stageCode]['label'] ?? $stageCode),
                    'status' => $stageStatus,
                    'planned_start' => $stageStart,
                    'planned_end' => $stageEnd,
                    'actual_start' => $isPast || $isCurrent ? $stageStart : null,
                    'actual_end' => $isPast ? $stageEnd : null,
                    'gate_decision' => $isPast ? 'go' : '',
                    'gate_reviewer' => $isPast ? 'NPI 门禁评审会' : '',
                    'gate_note' => $isPast ? '门禁检查通过，进入下一阶段' : '',
                    'decided_at' => $decidedAt !== '' ? $decidedAt : null,
                    'created_at' => $createdAt,
                    'updated_at' => $decidedAt !== '' ? $decidedAt : $createdAt,
                ];
                if ($isPast) {
                    $seq['decision']++;
                    $decisions[] = [
                        'id' => $seq['decision'],
                        'program_id' => $programId,
                        'stage_code' => $stageCode,
                        'decision' => 'go',
                        'rationale' => '必需检查项已闭环、跨工作流就绪、无严重未关闭风险',
                        'reviewer' => 'NPI 门禁评审会',
                        'evidence' => '门禁检查与证据归档',
                        'decided_at' => $decidedAt,
                        'created_at' => $decidedAt,
                    ];
                    $addEvent((string) $programId, 'stage', (string) ($programId * 100 + $stageIndex + 1), 'NPI 门禁评审会', 'approved', LaptopNpiTemplates::stageLabel($stageCode) . ' 门禁决策 GO，进入下一阶段', $decidedAt);
                } elseif ($isCurrent && $stageStatus === 'gate_review') {
                    $addEvent((string) $programId, 'stage', (string) ($programId * 100 + $stageIndex + 1), (string) $definition['pm'], 'submitted', LaptopNpiTemplates::stageLabel($stageCode) . ' 已提交门禁评审，等待决策', self::dt(self::addDays($today, -1), '16:20:00'));
                }

                // 检查项：过去 verified；当前按 gate_ready 演示阻断/就绪；未来 not_started。
                $stageChecks = LaptopNpiTemplates::checksFor($profileCode, $stageCode);
                $requiredSeen = 0;
                foreach ($stageChecks as $check) {
                    $seq['check']++;
                    $required = !empty($check['required']);
                    $status = 'not_started';
                    $evidence = '';
                    $verifiedAt = null;
                    if ($isPast) {
                        $status = 'verified';
                        $evidence = (string) ($check['evidence'] ?? '') . ' · 已归档';
                        $verifiedAt = self::dt($stageEnd, '15:00:00');
                    } elseif ($isCurrent) {
                        if (!empty($definition['gate_ready'])) {
                            $status = $required ? 'verified' : 'in_progress';
                            if ($required) {
                                $evidence = (string) ($check['evidence'] ?? '') . ' · final';
                                $verifiedAt = self::dt(self::addDays($today, -2), '11:30:00');
                            }
                        } elseif ($required) {
                            $requiredSeen++;
                            if ($requiredSeen === 1) {
                                $status = 'in_progress';
                            } elseif ($requiredSeen === 2) {
                                $status = 'not_started';
                            } else {
                                $status = 'verified';
                                $evidence = (string) ($check['evidence'] ?? '') . ' · final';
                                $verifiedAt = self::dt(self::addDays($today, -2), '11:30:00');
                            }
                        } else {
                            $status = 'in_progress';
                        }
                    }
                    $checks[] = [
                        'id' => $seq['check'],
                        'program_id' => $programId,
                        'stage_code' => $stageCode,
                        'workstream' => (string) ($check['workstream'] ?? 'product_design'),
                        'check_code' => (string) ($check['code'] ?? ''),
                        'name' => (string) ($check['name'] ?? ''),
                        'description' => (string) ($check['description'] ?? ''),
                        'is_required' => $required,
                        'status' => $status,
                        'owner_role' => (string) ($check['role'] ?? 'pm'),
                        'owner' => $ownerFor((string) ($check['role'] ?? 'pm')),
                        'evidence' => $evidence,
                        'due_date' => $stageEnd,
                        'verified_at' => $verifiedAt,
                        'note' => '',
                        'created_at' => $createdAt,
                        'updated_at' => $verifiedAt ?? $createdAt,
                    ];
                }

                // 任务模板：过去 done；当前按就绪目标演示 done/doing/blocked/todo（含逾期）；未来 todo。
                $stageTasks = LaptopNpiTemplates::tasksFor($profileCode, $stageCode);
                $currentTask = 0;
                foreach ($stageTasks as $task) {
                    $seq['task']++;
                    $taskStatus = 'todo';
                    $taskEvidence = '';
                    $dueDate = self::addDays($stageStart, (int) ($task['offset_days'] ?? 0));
                    if ($isPast) {
                        $taskStatus = 'done';
                        $taskEvidence = '完成记录已归档';
                    } elseif ($isCurrent) {
                        $currentTask++;
                        if (!empty($definition['gate_ready'])) {
                            $taskStatus = $currentTask === 1 ? 'doing' : 'done';
                            $taskEvidence = $taskStatus === 'done' ? '已提交交付物' : '';
                        } elseif ($currentTask === 1) {
                            $taskStatus = 'blocked';
                            $dueDate = self::addDays($today, -2);
                        } elseif ($currentTask === 2) {
                            $taskStatus = 'todo';
                            $dueDate = self::addDays($today, -1);
                        } else {
                            $taskStatus = 'doing';
                        }
                    }
                    $tasks[] = [
                        'id' => $seq['task'],
                        'program_id' => $programId,
                        'stage_code' => $stageCode,
                        'workstream' => (string) ($task['workstream'] ?? 'product_design'),
                        'task_code' => (string) ($task['code'] ?? ''),
                        'title' => (string) ($task['title'] ?? ''),
                        'description' => (string) ($task['title'] ?? ''),
                        'owner_role' => (string) ($task['role'] ?? 'pm'),
                        'owner' => $ownerFor((string) ($task['role'] ?? 'pm')),
                        'priority' => (string) ($task['priority'] ?? 'normal'),
                        'status' => $taskStatus,
                        'due_date' => $dueDate,
                        'evidence' => $taskEvidence,
                        'note' => '',
                        'created_at' => $createdAt,
                        'updated_at' => self::dt(self::addDays($today, -2), '10:00:00'),
                    ];
                }
            }

            // 风险：当前阶段登记（用于门禁阻断演示），概率/影响使用 1-5 数值。
            foreach ((array) $definition['risks'] as $riskDefinition) {
                $seq['risk']++;
                $riskWorkstream = (string) ($riskDefinition['workstream'] ?? 'product_design');
                $riskOwnerRole = (string) (LaptopNpiTemplates::WORKSTREAMS[$riskWorkstream]['owner_role'] ?? 'pm');
                $risks[] = [
                    'id' => $seq['risk'],
                    'program_id' => $programId,
                    'stage_code' => $currentStage,
                    'workstream' => $riskWorkstream,
                    'kind' => (string) ($riskDefinition['kind'] ?? 'risk'),
                    'title' => (string) ($riskDefinition['title'] ?? ''),
                    'description' => (string) ($riskDefinition['title'] ?? ''),
                    'probability' => (int) ($riskDefinition['probability'] ?? 3),
                    'impact' => (int) ($riskDefinition['impact'] ?? 3),
                    'severity' => (string) ($riskDefinition['severity'] ?? 'medium'),
                    'status' => (string) ($riskDefinition['status'] ?? 'open'),
                    'owner' => $ownerFor($riskOwnerRole),
                    'mitigation' => (string) ($riskDefinition['mitigation'] ?? ''),
                    'due_date' => self::addDays($today, (int) ($riskDefinition['due_offset'] ?? 7)),
                    'linked_issue_id' => null,
                    'created_at' => self::dt(self::addDays($today, -6), '14:00:00'),
                    'updated_at' => self::dt(self::addDays($today, -2), '14:00:00'),
                ];
                $addEvent((string) $programId, 'risk', (string) $seq['risk'], (string) $definition['pm'], 'created', '风险登记：' . (string) ($riskDefinition['title'] ?? ''), self::dt(self::addDays($today, -6), '14:00:00'));
            }
        }

        return [
            'programs' => $programs,
            'stages' => $stages,
            'checks' => $checks,
            'tasks' => $tasks,
            'risks' => $risks,
            'decisions' => $decisions,
            'events' => $events,
        ];
    }

    /**
     * 10 画像演示项目定义（与 PROFILES 一一对应）。
     *
     * @return list<array<string, mixed>>
     */
    private static function demoDefinitions(): array
    {
        return [
            ['profile' => 'generic-global', 'name' => 'Global NPI 基线 · 轻薄本 A1', 'product_line' => '轻薄本', 'product_type' => 'notebook', 'customer' => '全球渠道客户', 'markets' => ['CN', 'US', 'EU'], 'current_index' => 4, 'current_status' => 'in_progress', 'gate_ready' => false, 'pm' => '陈工', 'currency' => 'CNY', 'budget_cents' => 960000000, 'demand_qty' => 120000, 'project_id' => 1, 'risks' => []],
            ['profile' => 'lenovo', 'name' => 'Lenovo 参考 · ThinkBook 商务本 T14', 'product_line' => '商用本', 'product_type' => 'notebook', 'customer' => '联想企业客户', 'markets' => ['CN', 'US', 'EU', 'JP'], 'current_index' => 7, 'current_status' => 'in_progress', 'gate_ready' => false, 'pm' => '李工', 'currency' => 'CNY', 'budget_cents' => 1580000000, 'demand_qty' => 260000, 'project_id' => 2, 'risks' => [
                ['kind' => 'issue', 'workstream' => 'product_design', 'title' => 'DVT 散热方案温升超标', 'severity' => 'critical', 'probability' => 4, 'impact' => 5, 'status' => 'open', 'mitigation' => '增加热管与风扇曲线复测', 'due_offset' => 3],
                ['kind' => 'risk', 'workstream' => 'supply_chain', 'title' => '面板供应分配不足', 'severity' => 'high', 'probability' => 3, 'impact' => 4, 'status' => 'open', 'mitigation' => '启用第二供应商', 'due_offset' => 10],
            ]],
            ['profile' => 'asus', 'name' => 'ASUS 参考 · 灵耀 Ultra 14', 'product_line' => '轻薄本', 'product_type' => 'ultrabook', 'customer' => '华硕零售渠道', 'markets' => ['CN', 'US', 'EU', 'JP'], 'current_index' => 6, 'current_status' => 'gate_review', 'gate_ready' => true, 'pm' => '周工', 'currency' => 'USD', 'budget_cents' => 1280000000, 'demand_qty' => 180000, 'project_id' => 3, 'risks' => []],
            ['profile' => 'dell', 'name' => 'Dell 参考 · Latitude 7450', 'product_line' => '商用本', 'product_type' => 'notebook', 'customer' => '戴尔企业客户', 'markets' => ['US', 'EU', 'IN'], 'current_index' => 9, 'current_status' => 'in_progress', 'gate_ready' => false, 'pm' => '王工', 'currency' => 'USD', 'budget_cents' => 1860000000, 'demand_qty' => 210000, 'project_id' => 4, 'risks' => [
                ['kind' => 'risk', 'workstream' => 'supply_chain', 'title' => '试产关键料齐套率不足', 'severity' => 'high', 'probability' => 3, 'impact' => 4, 'status' => 'open', 'mitigation' => '锁定 LTS 备料并调整优先级', 'due_offset' => 6],
            ]],
            ['profile' => 'hp', 'name' => 'HP 参考 · EliteBook 840', 'product_line' => '商用本', 'product_type' => 'notebook', 'customer' => '惠普企业客户', 'markets' => ['US', 'CN', 'JP'], 'current_index' => 3, 'current_status' => 'in_progress', 'gate_ready' => true, 'pm' => '赵工', 'currency' => 'USD', 'budget_cents' => 1420000000, 'demand_qty' => 150000, 'project_id' => 5, 'risks' => []],
            ['profile' => 'apple', 'name' => 'Apple 参考 · 垂直整合轻薄本', 'product_line' => '轻薄本', 'product_type' => 'ultrabook', 'customer' => '垂直整合自有渠道', 'markets' => ['US', 'CN', 'EU', 'JP'], 'current_index' => 2, 'current_status' => 'in_progress', 'gate_ready' => false, 'pm' => '钱工', 'currency' => 'USD', 'budget_cents' => 2400000000, 'demand_qty' => 320000, 'project_id' => 6, 'risks' => []],
            ['profile' => 'intel', 'name' => 'Intel 参考设计 · AI PC 平台', 'product_line' => '平台参考', 'product_type' => 'notebook', 'customer' => 'OEM 联合项目组', 'markets' => ['US', 'CN', 'EU', 'KR'], 'current_index' => 3, 'current_status' => 'gate_review', 'gate_ready' => true, 'pm' => '孙工', 'currency' => 'USD', 'budget_cents' => 2050000000, 'demand_qty' => 90000, 'project_id' => 7, 'risks' => []],
            ['profile' => 'amd', 'name' => 'AMD 参考设计 · Advantage 平台', 'product_line' => '平台参考', 'product_type' => 'notebook', 'customer' => 'OEM 生态伙伴', 'markets' => ['US', 'CN', 'JP'], 'current_index' => 1, 'current_status' => 'in_progress', 'gate_ready' => false, 'pm' => '李工', 'currency' => 'USD', 'budget_cents' => 1750000000, 'demand_qty' => 80000, 'project_id' => null, 'risks' => []],
            ['profile' => 'ibm', 'name' => 'IBM IPD 参考 · 企业本 T 系列', 'product_line' => '企业本', 'product_type' => 'notebook', 'customer' => '企业级大客户', 'markets' => ['US', 'JP', 'EU'], 'current_index' => 2, 'current_status' => 'in_progress', 'gate_ready' => false, 'pm' => '冯工', 'currency' => 'USD', 'budget_cents' => 1680000000, 'demand_qty' => 110000, 'project_id' => 8, 'risks' => [
                ['kind' => 'change', 'workstream' => 'quality', 'title' => '开发阶段 ECN 影响面待评估', 'severity' => 'medium', 'probability' => 3, 'impact' => 3, 'status' => 'open', 'mitigation' => '完成 ECN 影响分析并复核检查项', 'due_offset' => 8],
            ]],
            ['profile' => 'odm', 'name' => 'ODM/APQP · 客户定制 15 吋', 'product_line' => '客户定制', 'product_type' => 'notebook', 'customer' => '海外品牌客户', 'markets' => ['US', 'EU', 'BR'], 'current_index' => 3, 'current_status' => 'in_progress', 'gate_ready' => false, 'pm' => '周工', 'currency' => 'USD', 'budget_cents' => 720000000, 'demand_qty' => 65000, 'project_id' => 9, 'risks' => [
                ['kind' => 'risk', 'workstream' => 'manufacturing', 'title' => 'Golden Line 治具交付延期', 'severity' => 'high', 'probability' => 4, 'impact' => 3, 'status' => 'open', 'mitigation' => '并行验证备用治具', 'due_offset' => 5],
            ]],
        ];
    }

    private static function addDays(string $date, int $days): string
    {
        $timestamp = strtotime($date . ' 00:00:00');
        return date('Y-m-d', ($timestamp === false ? strtotime(self::DEMO_NOW) : $timestamp) + $days * 86400);
    }

    private static function dt(string $date, string $time): string
    {
        return $date . ' ' . $time;
    }
}
