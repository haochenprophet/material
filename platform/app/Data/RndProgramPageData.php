<?php
declare(strict_types=1);

/**
 * 研发管理系统 v2 · 程序域页面数据装配（纯数组 + 演示快照）。
 *
 * 职责：
 * - `engine()`：数据库已配置且仓储可用时读取 `PdoRndProgramRepository` 组装
 *   `RndProgramEngine`；否则按 source 回退演示数据（未配置 / 空库 / 查询失败），
 *   并附带 `RndIntegrationService::overview()`（无库时用演示计数）。
 * - `demoSnapshot()`：4 个行业示例程序（笔记本/手机/汽车电子/家电），阶段、职能矩阵、
 *   交付物、阶段门评审与事件全部由 `RndIndustryTemplates::template()` 生成，
 *   不在页面层复制第二份行业/职能模板。
 *
 * 页面只依赖本类取数，避免 /rnd/programs 与 /rnd/programs/{id} 口径漂移。
 */
final class RndProgramPageData
{
    /** @var list<int> 九阶段相对起始日的偏移（天），最后一段到 TOTAL_DAYS */
    private const PHASE_OFFSETS = [0, 18, 40, 70, 105, 145, 185, 230, 300];

    private const TOTAL_DAYS = 420;

    /**
     * 页面统一取数入口。
     *
     * @return array{
     *   engine: RndProgramEngine,
     *   demo: bool,
     *   source: string,
     *   integration: array<string, int>,
     *   final_items: list<array<string, mixed>>,
     *   final_item_summary: array<string, mixed>
     * }
     */
    /** @return array<string,string> role => 最新签核账号（只读；演示/无库返回空） */
    public static function signoffAccounts(int $programId, string $phase): array
    {
        if ($programId < 1 || !Database::configured()) {
            return [];
        }
        try {
            return (new PdoRndProgramRepository(Database::pdo()))->signoffAccounts($programId, $phase);
        } catch (Throwable) {
            return [];
        }
    }

    /** @return list<array{user_id:int,member_role:string,created_at:string}> */
    public static function members(int $programId): array
    {
        if ($programId < 1 || !Database::configured()) {
            return [];
        }
        try {
            return (new PdoRndProgramRepository(Database::pdo()))->members($programId);
        } catch (Throwable) {
            return [];
        }
    }

    public static function engine(): array
    {
        $integration = self::integrationOverview();

        if (Database::configured()) {
            try {
                $repo = new PdoRndProgramRepository(Database::pdo());
                $programs = $repo->programs();
                if ($programs !== []) {
                    return self::pageResult(self::fromRepository($repo, $programs), false, 'database', $integration);
                }
                return self::pageResult(self::demoSnapshot(), true, 'demo_empty', self::demoIntegration());
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
                return self::pageResult(self::demoSnapshot(), true, 'demo_error', self::demoIntegration());
            }
        }

        return self::pageResult(self::demoSnapshot(), true, 'demo_not_configured', self::demoIntegration());
    }

    /**
     * 组装页面结果：引擎 + 跨程序 Final Design Item 扁平清单与摘要（v2.1）。
     *
     * @param array<string, mixed> $snapshot
     * @param array<string, int> $integration
     * @return array{
     *   engine: RndProgramEngine,
     *   demo: bool,
     *   source: string,
     *   integration: array<string, int>,
     *   final_items: list<array<string, mixed>>,
     *   final_item_summary: array<string, mixed>
     * }
     */
    private static function pageResult(array $snapshot, bool $demo, string $source, array $integration): array
    {
        $finalItems = self::flattenFinalItems($snapshot);
        return [
            'engine' => new RndProgramEngine($snapshot),
            'demo' => $demo,
            'source' => $source,
            'integration' => $integration,
            'final_items' => $finalItems,
            'final_item_summary' => self::summarizeFinalItems($finalItems),
        ];
    }

    /**
     * 产品形态中文标签（模板只提供代码，展示层统一在这里映射，避免页面各写一份）。
     */
    public static function productTypeLabel(string $productType): string
    {
        $labels = [
            'notebook' => '传统笔记本',
            'ultrabook' => '超极本',
            'gaming_notebook' => '游戏本',
            'chromebook' => 'Chromebook 教育本',
            '2in1' => '二合一笔记本',
            'smartphone' => '直板手机',
            'foldable' => '折叠屏手机',
            'feature_phone' => '功能手机',
            'adas_controller' => '智驾域控制器',
            'infotainment' => '车载信息娱乐',
            'bms' => '电池管理系统',
            'telematics' => '车联网终端',
            'sensor_module' => '传感器模组',
            'air_conditioner' => '空调',
            'refrigerator' => '冰箱',
            'washing_machine' => '洗衣机',
            'kitchen_appliance' => '厨电',
            'small_appliance' => '小家电',
        ];
        return $labels[$productType] ?? ($productType !== '' ? $productType : '—');
    }

    /**
     * 4 行业演示程序快照（可直接喂给 RndProgramEngine）。
     *
     * 数据锚定当天，保证「阶段计划结束日已过 → 延期」等演示逻辑长期可读；
     * 阶段/职能/交付物全部来自 RndIndustryTemplates::template()，不复制模板数据。
     *
     * @return array{
     *   programs: list<array<string,mixed>>,
     *   phases: list<array<string,mixed>>,
     *   disciplines: list<array<string,mixed>>,
     *   deliverables: list<array<string,mixed>>,
     *   reviews: list<array<string,mixed>>,
     *   final_items: list<array<string,mixed>>,
     *   events: list<array<string,mixed>>,
     *   signals: array<string,array<string,mixed>>
     * }
     */
    public static function demoSnapshot(): array
    {
        $today = date('Y-m-d');
        $ownerMap = [
            'id' => '赵设计', 'me' => '钱结构', 'power' => '孙电源', 'ee' => '李电子',
            'layout' => '周布局', 'ec' => '吴固件', 'bios' => '郑 BIOS', 'driver' => '王驱动',
            'sa' => '冯系统', 'os' => '陈镜像', 'ft' => '褚产测', 'pm' => '陈工',
            'qa' => '卫品质', 'dqa' => '蒋设计品质', 'ca' => '沈认证', 'srd' => '韩服务',
        ];
        // 每个程序：行业、产品形态、当前阶段序号（0 起）、当前阶段已开始天数、门禁目标状态等。
        $definitions = [
            [
                'id' => '1',
                'program_no' => 'RDP2-20260601-A1B2C',
                'name' => '擎云 X1 旗舰超极本',
                'industry' => 'laptop',
                'product_type' => 'ultrabook',
                'customer' => '云端办公集团',
                'pm_owner' => '陈工',
                'current_index' => 4,
                'phase_elapsed' => 8,
                'current_status' => 'in_progress',
                'spent_ratio' => 0.46,
                'open_blockers' => 0,
                'open_issues' => 3,
                'project_id' => 1,
                'signoffs' => ['qa' => true, 'dqa' => false, 'ca' => false],
                'discipline_overrides' => ['ee' => 'review'],
                'description' => '面向高端商务办公的 14 英寸超极本，主打长续航、隐私安全与跨设备协同。',
            ],
            [
                'id' => '2',
                'program_no' => 'RDP2-20260815-D3E4F',
                'name' => '星曜 S9 折叠屏手机',
                'industry' => 'phone',
                'product_type' => 'foldable',
                'customer' => '星曜通信',
                'pm_owner' => '李工',
                'current_index' => 3,
                'phase_elapsed' => 38,
                'current_status' => 'gate_review',
                'spent_ratio' => 0.58,
                'open_blockers' => 0,
                'open_issues' => 5,
                'project_id' => 2,
                'signoffs' => ['qa' => true, 'dqa' => true, 'ca' => false],
                'discipline_overrides' => [],
                'description' => '横向折叠旗舰手机，铰链可靠性、影像与续航是 EVT 阶段的核心验证目标。',
            ],
            [
                'id' => '3',
                'program_no' => 'RDP2-20260301-9A0B1',
                'name' => '智驾域控制器 ADC-3',
                'industry' => 'automotive',
                'product_type' => 'adas_controller',
                'customer' => '远驰汽车',
                'pm_owner' => '周工',
                'current_index' => 5,
                'phase_elapsed' => 12,
                'current_status' => 'in_progress',
                'spent_ratio' => 0.72,
                'open_blockers' => 2,
                'open_issues' => 14,
                'project_id' => 3,
                'signoffs' => ['qa' => true, 'dqa' => true, 'ca' => false],
                'discipline_overrides' => ['ee' => 'in_progress'],
                'description' => 'L2+ 智能驾驶域控制器，功能安全与 EMC/可靠性为 PVT 阶段门禁重点。',
            ],
            [
                'id' => '4',
                'program_no' => 'RDP2-20260901-7C8D9',
                'name' => '云净空气净化器 A6',
                'industry' => 'appliance',
                'product_type' => 'air_conditioner',
                'customer' => '云净生活电器',
                'pm_owner' => '王工',
                'current_index' => 7,
                'phase_elapsed' => 11,
                'current_status' => 'in_progress',
                'spent_ratio' => 0.64,
                'open_blockers' => 1,
                'open_issues' => 8,
                'project_id' => 4,
                'signoffs' => ['qa' => true, 'dqa' => true, 'ca' => false],
                'discipline_overrides' => [],
                'description' => '家用空气净化器量产阶段，能效标识、3C 证书与服务备件就绪是放行关键。',
            ],
        ];

        $programs = [];
        $phases = [];
        $disciplineRows = [];
        $deliverableRows = [];
        $reviewRows = [];
        $finalItemRows = [];
        $events = [];
        $signals = [];
        $eventSeq = 0;
        $addEvent = static function (string $programId, string $entityType, string $entityId, string $actor, string $action, string $message, string $createdAt) use (&$events, &$eventSeq): void {
            $eventSeq++;
            $events[] = [
                'id' => 'EV' . $eventSeq,
                'program_id' => $programId,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'actor' => $actor,
                'action' => $action,
                'message' => $message,
                'created_at' => $createdAt,
            ];
        };

        foreach ($definitions as $definition) {
            $industry = (string) $definition['industry'];
            $template = RndIndustryTemplates::template($industry);
            $currentIndex = (int) $definition['current_index'];
            $phaseTotal = count(RndIndustryTemplates::PHASES);
            $startDate = self::addDays($today, -(self::PHASE_OFFSETS[$currentIndex] + (int) $definition['phase_elapsed']));
            $targetDate = self::addDays($startDate, self::TOTAL_DAYS);
            $budgetCents = match ($industry) {
                'laptop' => 860000000,
                'phone' => 1280000000,
                'automotive' => 2400000000,
                default => 320000000,
            };
            $spentCents = (int) round($budgetCents * (float) $definition['spent_ratio']);
            $programId = (string) $definition['id'];
            $currentPhase = (string) RndIndustryTemplates::PHASES[$currentIndex];
            $createdAt = self::at($startDate, '09:00:00');

            $programs[] = [
                'id' => $programId,
                'program_no' => (string) $definition['program_no'],
                'name' => (string) $definition['name'],
                'industry' => $industry,
                'product_type' => (string) $definition['product_type'],
                'customer' => (string) $definition['customer'],
                'pm_owner' => (string) $definition['pm_owner'],
                'status' => 'active',
                'current_phase' => $currentPhase,
                'health_score' => 0,
                'start_date' => $startDate,
                'target_date' => $targetDate,
                'budget_cents' => $budgetCents,
                'spent_cents' => $spentCents,
                'project_id' => (int) $definition['project_id'],
                'description' => (string) $definition['description'],
                'created_at' => $createdAt,
                'updated_at' => self::at(self::addDays($today, -1), '18:20:00'),
            ];
            $addEvent($programId, 'program', $programId, (string) $definition['pm_owner'], 'created', '程序 ' . (string) $definition['name'] . ' 创建并种入九阶段模板', $createdAt);
            $signals[$programId] = [
                'open_blockers' => (int) $definition['open_blockers'],
                'open_issues' => (int) $definition['open_issues'],
                'linked_project_id' => (int) $definition['project_id'],
            ];

            foreach (RndIndustryTemplates::PHASES as $index => $phase) {
                $seq = $index + 1;
                $phaseLabel = RndIndustryTemplates::phaseLabel($phase, $industry);
                $plannedStart = self::addDays($startDate, self::PHASE_OFFSETS[$index]);
                $plannedEnd = $index < $phaseTotal - 1
                    ? self::addDays($startDate, self::PHASE_OFFSETS[$index + 1] - 1)
                    : self::addDays($startDate, self::TOTAL_DAYS);
                $isPast = $index < $currentIndex;
                $isCurrent = $index === $currentIndex;
                $phaseStatus = $isPast ? 'approved' : ($isCurrent ? (string) $definition['current_status'] : 'not_started');
                $decidedAt = $isPast ? self::at($plannedEnd, '17:30:00') : null;
                $phaseId = 'PH' . $programId . '-' . $seq;

                $phases[] = [
                    'id' => $phaseId,
                    'program_id' => $programId,
                    'phase' => $phase,
                    'seq' => $seq,
                    'status' => $phaseStatus,
                    'planned_start' => $plannedStart,
                    'planned_end' => $plannedEnd,
                    'actual_start' => $phaseStatus === 'not_started' ? null : $plannedStart,
                    'actual_end' => $phaseStatus === 'approved' ? $plannedEnd : null,
                    'gate_decision' => $isPast ? 'approved' : null,
                    'gate_reviewer' => $isPast ? '研发评审委员会' : null,
                    'gate_note' => $isPast ? '阶段门评审通过，准予进入下一阶段' : '',
                    'decided_at' => $decidedAt,
                    'created_at' => $createdAt,
                    'updated_at' => $decidedAt ?? $createdAt,
                ];
                if ($isPast) {
                    $addEvent($programId, 'phase', $phaseId, '研发评审委员会', 'approved', $phaseLabel . ' 阶段门评审通过', (string) $decidedAt);
                } elseif ($isCurrent && $phaseStatus === 'gate_review') {
                    $addEvent($programId, 'phase', $phaseId, (string) $definition['pm_owner'], 'submitted', $phaseLabel . ' 已提交门禁评审，等待签核', self::at(self::addDays($today, -1), '16:10:00'));
                }

                // 阶段 × 职能：仅创建模板声明的参与职能，未参与阶段显示 na。
                foreach (RndIndustryTemplates::disciplinesFor($phase) as $discipline) {
                    if ($isPast) {
                        $disciplineStatus = 'approved';
                    } elseif ($isCurrent) {
                        $disciplineStatus = (string) ($definition['discipline_overrides'][$discipline] ?? 'approved');
                    } else {
                        $disciplineStatus = 'not_started';
                    }
                    $progress = match ($disciplineStatus) {
                        'approved' => 100,
                        'review' => 80,
                        'in_progress' => 55,
                        default => 0,
                    };
                    $disciplineRows[] = [
                        'id' => 'DC' . $programId . '-' . $seq . '-' . $discipline,
                        'program_id' => $programId,
                        'phase' => $phase,
                        'discipline' => $discipline,
                        'status' => $disciplineStatus,
                        'owner' => $discipline === 'pm' ? (string) $definition['pm_owner'] : ($ownerMap[$discipline] ?? '待指派'),
                        'progress' => $progress,
                        'note' => '',
                        'updated_at' => self::at(self::addDays($today, -2), '11:00:00'),
                    ];
                }

                // 阶段 × 交付物：按模板（通用 + 行业增量）生成。
                foreach ($template['deliverables'][$phase] as $deliverableIndex => $deliverable) {
                    $required = (bool) $deliverable['required'];
                    if ($isPast) {
                        $deliverableStatus = 'approved';
                    } elseif ($isCurrent) {
                        $deliverableStatus = 'approved';
                        if (($definition['id'] === '1') && $required && $deliverable['discipline'] === 'ee') {
                            $deliverableStatus = 'review';
                        }
                        if (($definition['id'] === '3') && !$required && $deliverable['discipline'] === 'power') {
                            $deliverableStatus = 'draft';
                        }
                        if (($definition['id'] === '4') && $required && $deliverable['discipline'] === 'pm') {
                            $deliverableStatus = 'waived';
                        }
                    } else {
                        $deliverableStatus = 'draft';
                    }
                    $deliverableRows[] = [
                        'id' => 'DL' . $programId . '-' . $seq . '-' . ($deliverableIndex + 1),
                        'program_id' => $programId,
                        'phase' => $phase,
                        'discipline' => (string) $deliverable['discipline'],
                        'name' => (string) $deliverable['name'],
                        'doc_type' => (string) $deliverable['type'],
                        'is_required' => $required ? 1 : 0,
                        'status' => $deliverableStatus,
                        'owner' => $deliverable['discipline'] === 'pm' ? (string) $definition['pm_owner'] : ($ownerMap[$deliverable['discipline']] ?? '待指派'),
                        'due_date' => $plannedEnd,
                        'version' => $deliverableStatus === 'draft' ? '' : 'v1.0',
                        'file_ref' => '',
                        'note' => '',
                        'created_at' => $createdAt,
                        'updated_at' => self::at(self::addDays($today, -2), '11:00:00'),
                    ];
                }

                // 阶段门评审：历史阶段 approved，当前/未来 pending；签核按阶段规则与演示目标配置。
                if ($isPast) {
                    $signoff = self::defaultSignoffs($phase);
                } elseif ($isCurrent) {
                    $configured = is_array($definition['signoffs']) ? $definition['signoffs'] : [];
                    $signoff = [
                        'qa' => !empty($configured['qa']),
                        'dqa' => !empty($configured['dqa']),
                        'ca' => !empty($configured['ca']),
                    ];
                } else {
                    $signoff = ['qa' => false, 'dqa' => false, 'ca' => false];
                }
                $reviewRows[] = [
                    'id' => 'RV' . $programId . '-' . $seq,
                    'program_id' => $programId,
                    'phase' => $phase,
                    'status' => $isPast ? 'approved' : 'pending',
                    'reviewer' => $isPast ? '研发评审委员会' : '',
                    'qa_signoff' => $signoff['qa'] ? 1 : 0,
                    'dqa_signoff' => $signoff['dqa'] ? 1 : 0,
                    'ca_signoff' => $signoff['ca'] ? 1 : 0,
                    'decision_note' => $isPast ? '资料齐套，准予通过' : '',
                    'decided_at' => $decidedAt,
                    'created_at' => $createdAt,
                ];
            }

            // 当前阶段交付物更新留痕（演示时间线素材）。
            $addEvent($programId, 'deliverable', 'DL' . $programId . '-' . ($currentIndex + 1) . '-1', (string) $definition['pm_owner'], 'updated', $currentPhase === 'eol' ? 'EOL 收尾资料已更新' : '当前阶段交付物状态已更新', self::at(self::addDays($today, -2), '11:15:00'));

            // ---- v2.1 Final Design Item：按行业模板生成 DVT/PVT/MP 清单与演示状态 ----
            $finalItemVerifiedEvent = null;
            $finalItemOpenEvent = null;
            foreach (RndIndustryTemplates::finalItemsFor($industry) as $finalItem) {
                $itemStage = (string) ($finalItem['stage'] ?? 'dvt');
                $itemNo = (int) ($finalItem['no'] ?? 0);
                $stageIndex = RndIndustryTemplates::phaseIndex($itemStage);
                $dueDate = $stageIndex >= 0 && $stageIndex < $phaseTotal - 1
                    ? self::addDays($startDate, self::PHASE_OFFSETS[$stageIndex + 1] - 1)
                    : self::addDays($startDate, self::TOTAL_DAYS);
                $state = self::demoFinalItemState($programId, $itemStage, $finalItem, $today);
                $discipline = (string) ($finalItem['owner_discipline'] ?? 'pm');
                $finalItemRows[] = [
                    'id' => 'FI' . $programId . '-' . $itemStage . '-' . $itemNo,
                    'program_id' => $programId,
                    'stage' => $itemStage,
                    'item_no' => $itemNo,
                    'name' => (string) ($finalItem['name'] ?? ''),
                    'item_type' => (string) ($finalItem['type'] ?? 'design'),
                    'owner_discipline' => $discipline,
                    'artifact' => (string) ($finalItem['artifact'] ?? ''),
                    'goal' => (string) ($finalItem['goal'] ?? ''),
                    'is_block_gate' => !empty($finalItem['is_block_gate']) ? 1 : 0,
                    'status' => $state['status'],
                    'owner' => $state['status'] === 'not_started' ? '' : (string) ($ownerMap[$discipline] ?? '待指派'),
                    'evidence_ref' => $state['evidence'],
                    'evidence_type' => self::finalItemEvidenceType((string) ($finalItem['type'] ?? 'design')),
                    'due_date' => $dueDate,
                    'verified_at' => $state['verified_at'],
                    'note' => $state['note'],
                    'created_at' => $createdAt,
                    'updated_at' => $state['verified_at'] ?? self::at(self::addDays($today, -2), '10:30:00'),
                ];
                if ($state['status'] === 'verified' && $finalItemVerifiedEvent === null) {
                    $finalItemVerifiedEvent = [$itemStage, $itemNo, (string) ($finalItem['name'] ?? ''), $state['evidence']];
                }
                if (in_array($state['status'], ['in_progress', 'ready'], true) && $finalItemOpenEvent === null) {
                    $finalItemOpenEvent = [$itemStage, $itemNo, (string) ($finalItem['name'] ?? ''), $state['status']];
                }
            }
            if ($finalItemVerifiedEvent !== null) {
                $addEvent(
                    $programId,
                    'final_item',
                    'FI' . $programId . '-' . $finalItemVerifiedEvent[0] . '-' . $finalItemVerifiedEvent[1],
                    (string) $definition['pm_owner'],
                    'verified',
                    RndIndustryTemplates::phaseLabel($finalItemVerifiedEvent[0], $industry) . ' Final Item「' . $finalItemVerifiedEvent[2] . '」已认证（' . $finalItemVerifiedEvent[3] . '）',
                    self::at(self::addDays($today, -4), '16:40:00')
                );
            }
            if ($finalItemOpenEvent !== null) {
                $addEvent(
                    $programId,
                    'final_item',
                    'FI' . $programId . '-' . $finalItemOpenEvent[0] . '-' . $finalItemOpenEvent[1],
                    (string) $definition['pm_owner'],
                    'updated',
                    RndIndustryTemplates::phaseLabel($finalItemOpenEvent[0], $industry) . ' Final Item「' . $finalItemOpenEvent[2] . '」进入' . ($finalItemOpenEvent[3] === 'ready' ? '就绪' : '进行中'),
                    self::at(self::addDays($today, -2), '10:45:00')
                );
            }
        }

        usort($events, static function (array $a, array $b): int {
            $cmp = strcmp((string) $b['created_at'], (string) $a['created_at']);
            return $cmp !== 0 ? $cmp : strcmp((string) $b['id'], (string) $a['id']);
        });

        return [
            'programs' => $programs,
            'phases' => $phases,
            'disciplines' => $disciplineRows,
            'deliverables' => $deliverableRows,
            'reviews' => $reviewRows,
            'final_items' => $finalItemRows,
            'events' => $events,
            'signals' => $signals,
        ];
    }

    /**
     * Final Design Item 状态中文标签（v2.1）。
     */
    public static function finalItemStatusLabel(string $status): string
    {
        return [
            'not_started' => '未开始',
            'in_progress' => '进行中',
            'ready' => '就绪',
            'verified' => '已认证',
            'waived' => '已豁免',
        ][$status] ?? $status;
    }

    /**
     * Final Design Item 状态徽标色（v2.1）：复用既有 badge-ok/warn/blue。
     */
    public static function finalItemStatusKind(string $status): string
    {
        return match ($status) {
            'verified' => 'ok',
            'ready' => 'blue',
            'in_progress' => 'warn',
            'waived' => 'warn',
            default => '',
        };
    }

    /**
     * 演示 Final Design Item 状态策略：按程序当前阶段与 v2.1 演示目标给出状态/证据/备注。
     *
     * @param array<string, mixed> $item
     * @return array{status: string, evidence: string, verified_at: ?string, note: string}
     */
    private static function demoFinalItemState(string $programId, string $stage, array $item, string $today): array
    {
        $no = (int) ($item['no'] ?? 0);
        $artifact = (string) ($item['artifact'] ?? '');
        $status = 'not_started';
        $evidence = '';
        $verifiedAt = null;
        $note = '';
        $verified = static function (string $evidenceText, string $verifiedDate) use (&$status, &$evidence, &$verifiedAt): void {
            $status = 'verified';
            $evidence = $evidenceText;
            $verifiedAt = $verifiedDate;
        };
        if ($programId === '1') {
            // 笔记本：DVT 进行中，4 条设计冻结中 3 条已认证、Layout 仍在进行。
            if ($stage === 'dvt') {
                if ($no === 4) {
                    $status = 'in_progress';
                } else {
                    $verified($artifact . ' · final v1.0', self::at(self::addDays($today, -6), '15:20:00'));
                }
            }
        } elseif ($programId === '3') {
            // 汽车电子：DVT 全部认证；PVT 部分认证 / 1 项豁免 / 2 项就绪 / 1 项进行中。
            if ($stage === 'dvt') {
                $verified($artifact . ' · final v2.0', self::at(self::addDays($today, -18), '16:00:00'));
            } elseif ($stage === 'pvt') {
                if ($no === 8) {
                    $status = 'in_progress';
                } elseif ($no === 7) {
                    $status = 'waived';
                    $note = '热管理策略由 ME 统一豁免，随 MP 阶段持续监控';
                } elseif ($no === 11 || $no === 12) {
                    $status = 'ready';
                } else {
                    $verified($artifact . ' · final v2.0', self::at(self::addDays($today, -8), '15:30:00'));
                }
            }
        } elseif ($programId === '4') {
            // 家电：DVT/PVT 全认证；MP 阶段 BOM 全认证、厂测就绪、认证进行中。
            if ($stage === 'dvt' || $stage === 'pvt') {
                $verified($artifact . ' · final v1.5', self::at(self::addDays($today, -20), '14:40:00'));
            } elseif ($stage === 'mp') {
                if ($no === 14) {
                    $status = 'ready';
                } elseif ($no === 15) {
                    $status = 'in_progress';
                } else {
                    $verified($artifact . ' · MP BOM v2.0', self::at(self::addDays($today, -5), '17:10:00'));
                }
            }
        }
        return ['status' => $status, 'evidence' => $evidence, 'verified_at' => $verifiedAt, 'note' => $note];
    }

    /**
     * Final Item 证据类型：bom / cert / report / version / file（与 129 迁移 evidence_type 对齐）。
     */
    private static function finalItemEvidenceType(string $itemType): string
    {
        return match ($itemType) {
            'bom' => 'bom',
            'cert' => 'cert',
            'ft' => 'report',
            'firmware', 'driver', 'os', 'app' => 'version',
            default => 'file',
        };
    }

    /**
     * 跨程序 Final Design Item 扁平清单（附程序上下文，供全局看板筛选/展示）。
     *
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private static function flattenFinalItems(array $snapshot): array
    {
        $programs = [];
        foreach ((array) ($snapshot['programs'] ?? []) as $program) {
            $programs[(string) ($program['id'] ?? '')] = $program;
        }
        $out = [];
        foreach ((array) ($snapshot['final_items'] ?? []) as $item) {
            $programId = (string) ($item['program_id'] ?? '');
            $program = $programs[$programId] ?? [];
            $industry = (string) ($program['industry'] ?? '');
            $currentPhase = (string) ($program['current_phase'] ?? '');
            $out[] = $item + [
                'program_no' => (string) ($program['program_no'] ?? $programId),
                'program_name' => (string) ($program['name'] ?? ''),
                'industry' => $industry,
                'industry_label' => $industry !== '' ? RndIndustryTemplates::industryLabel($industry) : '',
                'current_phase' => $currentPhase,
                'current_phase_label' => $currentPhase !== '' ? RndIndustryTemplates::phaseLabel($currentPhase, $industry) : '',
            ];
        }
        return $out;
    }

    /**
     * 跨程序 Final Design Item 摘要（KPI/看板用；与引擎 finalItemSummary 口径对齐并补充阻断/逾期）。
     *
     * @param list<array<string, mixed>> $items
     * @return array<string, mixed>
     */
    private static function summarizeFinalItems(array $items): array
    {
        $today = date('Y-m-d');
        $byStage = [];
        $byStatus = [];
        $byDiscipline = [];
        $verified = 0;
        $waived = 0;
        $open = 0;
        $blocking = 0;
        $overdue = 0;
        foreach ($items as $item) {
            $status = (string) ($item['status'] ?? 'not_started');
            $stage = (string) ($item['stage'] ?? '');
            $discipline = (string) ($item['owner_discipline'] ?? '');
            $isTerminal = $status === 'verified' || $status === 'waived';
            if ($status === 'verified') {
                $verified++;
            } elseif ($status === 'waived') {
                $waived++;
            }
            if (!$isTerminal) {
                $open++;
                if ((int) ($item['is_block_gate'] ?? 0) === 1) {
                    $blocking++;
                }
                $dueDate = (string) ($item['due_date'] ?? '');
                if ($dueDate !== '' && $dueDate < $today) {
                    $overdue++;
                }
            }
            $byStage[$stage] = ($byStage[$stage] ?? 0) + 1;
            $byStatus[$status] = ($byStatus[$status] ?? 0) + 1;
            $byDiscipline[$discipline] = ($byDiscipline[$discipline] ?? 0) + 1;
        }
        $total = count($items);
        return [
            'total' => $total,
            'verified' => $verified,
            'open' => $open,
            'waived' => $waived,
            'blocking' => $blocking,
            'overdue' => $overdue,
            'completion' => $total > 0 ? (int) round($verified / $total * 100) : 0,
            'by_stage' => $byStage,
            'by_status' => $byStatus,
            'by_discipline' => $byDiscipline,
        ];
    }

    /**
     * 阶段默认签核要求（与引擎门禁规则一致）：EVT/DVT/PVT/MVT 需 QA+DQA；MP 需 QA+DQA+CA；
     * 其余阶段（RFI/RFQ/KO/EOL）由 PM 评审代替。
     *
     * @return array{qa: bool, dqa: bool, ca: bool}
     */
    private static function defaultSignoffs(string $phase): array
    {
        return match ($phase) {
            'evt', 'dvt', 'pvt', 'mvt' => ['qa' => true, 'dqa' => true, 'ca' => false],
            'mp' => ['qa' => true, 'dqa' => true, 'ca' => true],
            default => ['qa' => false, 'dqa' => false, 'ca' => false],
        };
    }

    /**
     * 数据库快照：按程序聚合 phases/disciplines/deliverables/reviews/events/signals。
     *
     * @param list<array<string,mixed>> $programs
     * @return array<string, mixed>
     */
    private static function fromRepository(PdoRndProgramRepository $repo, array $programs): array
    {
        $phases = [];
        $disciplines = [];
        $deliverables = [];
        $reviews = [];
        $finalItems = [];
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
            $phases = array_merge($phases, $repo->phases($programId));
            $disciplines = array_merge($disciplines, $repo->disciplines($programId));
            $deliverables = array_merge($deliverables, $repo->deliverables($programId));
            $reviews = array_merge($reviews, $repo->reviews($programId));
            if (method_exists($repo, 'finalItems')) {
                try {
                    $finalItems = array_merge($finalItems, $repo->finalItems($programId));
                } catch (Throwable $e) {
                    // 129 迁移未应用时降级为空清单，保证驾驶舱/详情页可渲染（不得整页 500）。
                    AppLog::warning(__FILE__, $e);
                }
            }
            $events = array_merge($events, $repo->events($programId, 50));
            $projectId = $program['project_id'] ?? null;
            $projectId = $projectId !== null && $projectId !== '' ? (int) $projectId : null;
            $signal = ['open_blockers' => 0, 'open_issues' => 0];
            if ($integration !== null && $projectId !== null && $projectId > 0) {
                $signal = $integration->signalsForProject($projectId);
            }
            $signals[(string) $programId] = $signal + ['linked_project_id' => $projectId];
        }
        return [
            'programs' => $programs,
            'phases' => $phases,
            'disciplines' => $disciplines,
            'deliverables' => $deliverables,
            'reviews' => $reviews,
            'final_items' => $finalItems,
            'events' => $events,
            'signals' => $signals,
        ];
    }

    /**
     * 单个程序关联项目的融合明细（BOM/需求/合同/任务/问题）。无库或未关联时回退总览/演示。
     *
     * @return array<string, mixed>
     */
    public static function integrationForProject(?int $projectId): array
    {
        $overview = self::integrationOverview();
        if ($projectId === null || $projectId < 1 || !Database::configured()) {
            return $overview;
        }
        try {
            $service = new RndIntegrationService(Database::pdo());
            return array_merge($overview, $service->forProject($projectId));
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return $overview;
        }
    }

    /**
     * 与既有商业/物料系统融合计数：数据库可用时走 RndIntegrationService，否则演示计数。
     *
     * @return array<string, int>
     */
    private static function integrationOverview(): array
    {
        if (!Database::configured()) {
            return self::demoIntegration();
        }
        $zeros = self::emptyIntegration();
        try {
            $overview = (new RndIntegrationService(Database::pdo()))->overview();
            return array_merge($zeros, array_map(static fn ($value): int => (int) $value, array_intersect_key($overview, $zeros)));
        } catch (Throwable $e) {
            AppLog::warning(__FILE__, $e);
            return $zeros;
        }
    }

    /** @return array<string, int> */
    private static function emptyIntegration(): array
    {
        return [
            'materials' => 0, 'boms' => 0, 'demands' => 0, 'contracts' => 0, 'projects' => 0,
            'tasks' => 0, 'tasks_open' => 0, 'issues' => 0, 'issues_open' => 0,
        ];
    }

    /** @return array<string, int> */
    private static function demoIntegration(): array
    {
        return [
            'materials' => 1280, 'boms' => 42, 'demands' => 26, 'contracts' => 14, 'projects' => 9,
            'tasks' => 57, 'tasks_open' => 21, 'issues' => 12, 'issues_open' => 5,
        ];
    }

    private static function addDays(string $date, int $days): string
    {
        $timestamp = strtotime($date . ' 00:00:00');
        return date('Y-m-d', ($timestamp === false ? time() : $timestamp) + $days * 86400);
    }

    private static function at(string $date, string $time): string
    {
        return $date . ' ' . $time;
    }
}
