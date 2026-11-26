<?php
declare(strict_types=1);

/**
 * 发布流水线页面视图模型（M10 F07）：/admin/release-pipeline。
 *
 * 页面拆成 10 个语义区块（每块对应一条页面任务 SCALE-09651–09660），
 * 关键路径 10 个键盘交互（SCALE-09661–09670）；四态齐备：
 * - ready：展示批次/门禁/灰度/事件；
 * - loading：骨架屏 + aria-busy=true；
 * - empty：无批次时给出创建指引，不白屏；
 * - error：结构化错误 + 重试链接。
 * 390px 基线：卡片两列、表格转卡片、点击区 ≥44px、结果区预留高度防布局抖动。
 * 只做视图组合，数据由 ReleasePipelineService 提供；无数据库时使用 demoDashboard。
 */
final class ReleasePipelinePageData
{
    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';
    public const MOBILE_WIDTH = ViewportBudget::MOBILE_WIDTH;
    public const RESERVED_HEIGHT_PX = 520;
    public const PAGE_SIZE = 20;

    /** 10 个语义区块 ↔ 页面任务 ID */
    public const SECTIONS = [
        ['id' => 'pipeline-overview', 'label' => '流水线概览', 'task' => 'SCALE-09651'],
        ['id' => 'stage-progress', 'label' => '阶段进度', 'task' => 'SCALE-09652'],
        ['id' => 'gate-matrix', 'label' => '质量门禁', 'task' => 'SCALE-09653'],
        ['id' => 'run-list', 'label' => '发布批次', 'task' => 'SCALE-09654'],
        ['id' => 'run-filters', 'label' => '批次筛选', 'task' => 'SCALE-09655'],
        ['id' => 'canary-panel', 'label' => 'Canary 灰度', 'task' => 'SCALE-09656'],
        ['id' => 'event-timeline', 'label' => '发布事件', 'task' => 'SCALE-09657'],
        ['id' => 'state-region', 'label' => '空错加载态', 'task' => 'SCALE-09658'],
        ['id' => 'keyboard-help', 'label' => '键盘操作', 'task' => 'SCALE-09659'],
        ['id' => 'rules-contract', 'label' => '规则与契约', 'task' => 'SCALE-09660'],
    ];

    /** 10 个键盘交互 ↔ 交互任务 ID */
    public const INTERACTIONS = [
        ['id' => 'run-arrows', 'key' => '↑/↓', 'task' => 'SCALE-09661', 'description' => '在批次表内上下移动焦点（roving tabindex）'],
        ['id' => 'run-home-end', 'key' => 'Home/End', 'task' => 'SCALE-09662', 'description' => '跳到首个 / 最后一个批次'],
        ['id' => 'run-open', 'key' => 'Enter', 'task' => 'SCALE-09663', 'description' => '打开选中批次的详情抽屉'],
        ['id' => 'refresh', 'key' => 'r', 'task' => 'SCALE-09664', 'description' => '异步刷新流水线状态（失败保留原数据并播报）'],
        ['id' => 'focus-filter', 'key' => '/', 'task' => 'SCALE-09665', 'description' => '聚焦批次筛选输入框'],
        ['id' => 'clear-filter', 'key' => 'Esc', 'task' => 'SCALE-09666', 'description' => '关闭抽屉 / 清除筛选条件'],
        ['id' => 'gate-panel', 'key' => 'g', 'task' => 'SCALE-09667', 'description' => '跳转到质量门禁矩阵'],
        ['id' => 'canary-focus', 'key' => 'c', 'task' => 'SCALE-09668', 'description' => '聚焦 Canary 灰度比例选择器'],
        ['id' => 'help-dialog', 'key' => '?', 'task' => 'SCALE-09669', 'description' => '打开键盘快捷键帮助对话框'],
        ['id' => 'drawer-focus-trap', 'key' => 'Tab/Shift+Tab', 'task' => 'SCALE-09670', 'description' => '抽屉内焦点陷阱，关闭后焦点回到触发行'],
    ];

    /**
     * @param array<string,mixed> $dashboard
     * @param array<string,mixed> $query
     * @param array{state?:string,error?:string,source?:string,actor?:string} $context
     * @return array<string,mixed>
     */
    public static function build(array $dashboard, array $query = [], array $context = []): array
    {
        $status = is_array($dashboard['status'] ?? null) ? $dashboard['status'] : self::defaultStatus();
        $runs = is_array($dashboard['runs'] ?? null) ? $dashboard['runs'] : ['items' => [], 'next_cursor' => null];
        $runItems = array_values(array_filter((array) ($runs['items'] ?? []), 'is_array'));
        $events = is_array($dashboard['events'] ?? null) ? $dashboard['events'] : ['items' => []];
        $eventItems = array_values(array_filter((array) ($events['items'] ?? []), 'is_array'));
        $gates = array_values(array_filter((array) ($status['gates'] ?? []), 'is_array'));
        $latest = is_array($status['latest_run'] ?? null) ? $status['latest_run'] : null;

        $state = (string) ($context['state'] ?? '');
        if (!in_array($state, self::states(), true)) {
            if ((string) ($context['error'] ?? '') !== '') {
                $state = self::STATE_ERROR;
            } elseif ($runItems === [] && $latest === null) {
                $state = self::STATE_EMPTY;
            } else {
                $state = self::STATE_READY;
            }
        }
        $error = $state === self::STATE_ERROR
            ? ((string) ($context['error'] ?? '') !== '' ? (string) $context['error'] : '发布流水线数据暂时不可用')
            : null;

        $currentStage = (string) ($latest['stage'] ?? '');
        $currentIndex = array_search($currentStage, ReleasePipelineService::STAGES, true);

        $stageRows = [];
        foreach (ReleasePipelineService::stages() as $index => $stage) {
            $order = (int) $stage['order'] - 1;
            $stateKey = $currentIndex === false || $currentIndex === 0 && $latest === null
                ? ($index === 0 ? 'active' : 'todo')
                : ($order < $currentIndex ? 'done' : ($order === $currentIndex ? 'active' : 'todo'));
            $stageRows[] = [
                'key' => (string) $stage['key'],
                'label' => (string) $stage['label'],
                'order' => (int) $stage['order'],
                'state' => $stateKey,
                'gates' => $stage['stage_gates'],
            ];
        }

        $gateRows = [];
        $blockedGates = 0;
        foreach (ReleasePipelineService::GATES as $gateKey) {
            $match = null;
            foreach ($gates as $gate) {
                if ((string) ($gate['gate_key'] ?? '') === $gateKey) {
                    $match = $gate;
                    break;
                }
            }
            $gateStatus = (string) ($match['status'] ?? 'pending');
            if ($gateStatus === 'failed') {
                $blockedGates++;
            }
            $gateRows[] = [
                'key' => $gateKey,
                'label' => ReleasePipelineService::GATE_LABELS[$gateKey],
                'status' => $gateStatus,
                'status_label' => self::gateStatusLabel($gateStatus),
                'detail' => (string) ($match['detail'] ?? '未检查'),
                'checked_at' => (string) ($match['checked_at'] ?? ''),
            ];
        }

        $runRows = [];
        foreach ($runItems as $index => $run) {
            $runKey = (string) ($run['run_key'] ?? '');
            $runRows[] = [
                'index' => $index,
                'run_key' => $runKey,
                'version' => (string) ($run['version'] ?? ''),
                'environment' => (string) ($run['environment'] ?? ''),
                'stage' => (string) ($run['stage'] ?? ''),
                'stage_label' => ReleasePipelineService::STAGE_LABELS[(string) ($run['stage'] ?? '')] ?? (string) ($run['stage'] ?? ''),
                'status' => (string) ($run['status'] ?? ''),
                'status_label' => ReleasePipelineService::STATUS_LABELS[(string) ($run['status'] ?? '')] ?? (string) ($run['status'] ?? ''),
                'canary_percent' => (int) ($run['canary_percent'] ?? 0),
                'created_by' => (string) ($run['created_by'] ?? ''),
                'updated_at' => (string) ($run['updated_at'] ?? ''),
                'is_latest' => $latest !== null && (string) ($latest['run_key'] ?? '') === $runKey,
                'detail_url' => '/admin/release-pipeline?run=' . rawurlencode($runKey),
            ];
        }

        $eventRows = [];
        foreach ($eventItems as $event) {
            $eventRows[] = [
                'event_type' => (string) ($event['event_type'] ?? ''),
                'stage' => (string) ($event['stage'] ?? ''),
                'message' => (string) ($event['message'] ?? ''),
                'actor' => (string) ($event['actor'] ?? ''),
                'occurred_at' => (string) ($event['occurred_at'] ?? ''),
            ];
        }

        $canaryPercent = (int) ($latest['canary_percent'] ?? 0);
        $summary = is_array($status['summary'] ?? null) ? $status['summary'] : ['runs_total' => 0, 'by_status' => [], 'canary_runs' => 0, 'latest_run_key' => null];
        $byStatus = is_array($summary['by_status'] ?? null) ? $summary['by_status'] : [];
        $activeRuns = (int) ($byStatus['RUNNING'] ?? 0) + (int) ($byStatus['PLANNED'] ?? 0);
        $layout = self::layout();

        $kpis = [
            ['key' => 'runs_total', 'label' => '发布批次', 'value' => (string) (int) ($summary['runs_total'] ?? 0), 'hint' => '累计批次（只增不删）'],
            ['key' => 'active_runs', 'label' => '进行中', 'value' => (string) $activeRuns, 'hint' => 'PLANNED + RUNNING'],
            ['key' => 'blocked_gates', 'label' => '阻塞门禁', 'value' => (string) $blockedGates, 'hint' => '失败门禁数'],
            ['key' => 'canary', 'label' => '灰度比例', 'value' => $canaryPercent . '%', 'hint' => '最近批次'],
        ];

        return [
            'state' => $state,
            'mode' => (string) ($status['mode'] ?? 'empty'),
            'mode_label' => (string) ($status['mode_label'] ?? ''),
            'notice' => (string) ($status['notice'] ?? ''),
            'source' => (string) ($context['source'] ?? ($status['source'] ?? 'demo')),
            'error' => $error,
            'loading' => $state === self::STATE_LOADING,
            'generated_at' => (string) ($status['generated_at'] ?? date('c')),
            'actor' => (string) ($context['actor'] ?? ''),
            'summary' => $summary,
            'latest_run' => $latest,
            'kpis' => $kpis,
            'sections' => self::SECTIONS,
            'stages' => $stageRows,
            'gates' => $gateRows,
            'blocked_gates' => $blockedGates,
            'runs' => $runRows,
            'run_count' => count($runRows),
            'has_more_runs' => ($runs['next_cursor'] ?? null) !== null,
            'runs_next_url' => self::pageUrl($query, ['cursor' => (string) ($runs['next_cursor'] ?? '')]),
            'events' => $eventRows,
            'event_count' => count($eventRows),
            'canary' => [
                'percent' => $canaryPercent,
                'steps' => ReleasePipelineService::CANARY_STEPS,
                'thresholds' => ReleasePipelineService::CANARY_THRESHOLDS,
                'latest_run_key' => $latest !== null ? (string) ($latest['run_key'] ?? '') : '',
            ],
            'filters' => [
                'q' => (string) ($query['q'] ?? ''),
                'status' => (string) ($query['status'] ?? ''),
                'stage' => (string) ($query['stage'] ?? ''),
                'environment' => (string) ($query['environment'] ?? ''),
                'run' => (string) ($query['run'] ?? ''),
            ],
            'status_options' => ['' => '全部状态'] + ReleasePipelineService::STATUS_LABELS,
            'stage_options' => ['' => '全部阶段'] + ReleasePipelineService::STAGE_LABELS,
            'endpoints' => [
                'status' => '/admin/release-pipeline/status.json',
                'runs' => '/admin/release-pipeline/runs.json',
                'action' => '/admin/release-pipeline/actions',
            ],
            'aria' => [
                'overview' => 'release-overview-heading',
                'stages' => 'release-stages-heading',
                'gates' => 'release-gates-heading',
                'runs' => 'release-runs-heading',
                'canary' => 'release-canary-heading',
                'events' => 'release-events-heading',
                'help' => 'release-help-heading',
                'live' => 'release-live',
                'drawer' => 'release-drawer',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
            ],
            'layout' => $layout,
            'keyboard' => self::keyboardMap(),
            'interactions' => self::INTERACTIONS,
            'rules' => self::rules(),
            'contract' => [
                'api_prefix' => '/api/v1/ops/release-pipeline',
                'error_codes' => array_keys(ReleasePipelineService::ERROR_CODES),
                'auth' => 'Bearer Token + scope（read/write/admin）+ 每分钟限流',
            ],
            'empty_text' => '还没有发布批次：创建批次后可在此推进阶段、检查门禁与灰度。',
            'retry_url' => self::pageUrl($query, []),
        ];
    }

    /** @return array<int,string> */
    public static function states(): array
    {
        return [self::STATE_READY, self::STATE_LOADING, self::STATE_EMPTY, self::STATE_ERROR];
    }

    /** @return array<string,string> 键 → 交互 ID */
    public static function keyboardMap(): array
    {
        $map = [];
        foreach (self::INTERACTIONS as $interaction) {
            $map[$interaction['key']] = $interaction['id'];
        }
        return $map;
    }

    /** @return array<string,mixed> */
    public static function layout(): array
    {
        $viewport = ViewportBudget::check([
            'viewport' => self::MOBILE_WIDTH,
            'columns' => 2,
            'card_min_width' => 160,
            'tap_target' => ViewportBudget::MIN_TAP_PX,
            'table' => false,
        ]);
        return [
            'viewport' => self::MOBILE_WIDTH,
            'viewport_ok' => $viewport['ok'],
            'viewport_issues' => $viewport['issues'],
            'table_to_cards' => true,
            'layout_shift_guard' => true,
            'reserved_height_px' => self::RESERVED_HEIGHT_PX,
            'breakpoints' => ViewportBudget::breakpoints(),
            'min_tap_px' => ViewportBudget::MIN_TAP_PX,
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '页面只读展示，写操作走 /admin/release-pipeline/actions（CSRF + admin.view）',
            '阶段顺序固定，门禁未通过时批次显示「已阻塞」，不提供跳级按钮',
            '灰度比例仅允许 0/1/5/10/25/50/100，超阈值指标自动阻塞',
            '空态/错态/加载态齐备；错误可重试，加载有骨架屏与 aria-busy',
            '390px：卡片两列、表格转卡片、点击区 ≥44px、结果区预留高度防抖动',
            '键盘可达：↑/↓、Home/End、Enter、r、/、Esc、g、c、?、Tab 焦点陷阱',
        ];
    }

    /** @return array<string,mixed> 演示数据（无数据库时使用） */
    public static function demoDashboard(): array
    {
        $service = new ReleasePipelineService();
        $status = $service->demoStatus();
        $runs = [
            'items' => [
                [
                    'run_key' => 'rel_demo_20261126',
                    'version' => '3.44.0',
                    'environment' => 'production',
                    'stage' => 'canary',
                    'status' => 'RUNNING',
                    'canary_percent' => 5,
                    'created_by' => 'demo',
                    'updated_at' => '2026-11-26 09:20:00',
                ],
                [
                    'run_key' => 'rel_demo_20261120',
                    'version' => '3.43.2',
                    'environment' => 'staging',
                    'stage' => 'staging',
                    'status' => 'SUCCEEDED',
                    'canary_percent' => 0,
                    'created_by' => 'demo',
                    'updated_at' => '2026-11-20 16:40:00',
                ],
            ],
            'next_cursor' => null,
        ];
        $events = [
            'items' => [
                ['event_type' => 'canary_changed', 'stage' => 'canary', 'message' => '灰度调整为 5%：指标正常', 'actor' => 'demo', 'occurred_at' => '2026-11-26 09:20:00'],
                ['event_type' => 'stage_advanced', 'stage' => 'canary', 'message' => '阶段推进：staging → canary', 'actor' => 'demo', 'occurred_at' => '2026-11-26 09:15:00'],
                ['event_type' => 'created', 'stage' => 'build', 'message' => '发布批次已创建：3.44.0 → production', 'actor' => 'demo', 'occurred_at' => '2026-11-26 09:00:00'],
            ],
            'next_cursor' => null,
        ];
        return ['status' => $status, 'runs' => $runs, 'events' => $events];
    }

    /** @return array<string,mixed> */
    public static function emptyDashboard(): array
    {
        return [
            'status' => [
                'mode' => 'empty',
                'mode_label' => '暂无发布',
                'source' => 'repository',
                'summary' => ['runs_total' => 0, 'by_status' => array_fill_keys(ReleasePipelineService::STATUSES, 0), 'canary_runs' => 0, 'latest_run_key' => null],
                'latest_run' => null,
                'gates' => [],
                'notice' => '',
                'generated_at' => date('c'),
            ],
            'runs' => ['items' => [], 'next_cursor' => null],
            'events' => ['items' => [], 'next_cursor' => null],
        ];
    }

    /** @return array<string,mixed> */
    public static function defaultStatus(): array
    {
        return self::emptyDashboard()['status'];
    }

    /** @param array<string,mixed> $query @param array<string,string> $overrides */
    private static function pageUrl(array $query, array $overrides): string
    {
        $params = [];
        foreach (['q', 'status', 'stage', 'environment', 'run', 'cursor'] as $key) {
            $value = $overrides[$key] ?? (string) ($query[$key] ?? '');
            if ($value !== '') {
                $params[$key] = $value;
            }
        }
        return '/admin/release-pipeline' . ($params === [] ? '' : '?' . http_build_query($params));
    }

    private static function gateStatusLabel(string $status): string
    {
        return match ($status) {
            'passed' => '已通过',
            'failed' => '未通过',
            'waived' => '已豁免',
            default => '待检查',
        };
    }
}
