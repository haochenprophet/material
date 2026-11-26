<?php
declare(strict_types=1);

/**
 * 回滚演练页面视图模型（M10 F08）：/admin/rollback-drill。
 *
 * 10 个语义区块（SCALE-09751–09760）+ 10 个键盘交互（SCALE-09761–09770）；
 * 四态齐备：ready / loading（骨架 + aria-busy）/ empty / error（可重试）。
 * 390px：两列卡片、表格转卡片、点击区 ≥44px、结果区预留高度防布局抖动。
 * 只做视图组合，数据来自 RollbackDrillService。
 */
final class RollbackDrillPageData
{
    public const STATE_READY = 'ready';
    public const STATE_LOADING = 'loading';
    public const STATE_EMPTY = 'empty';
    public const STATE_ERROR = 'error';
    public const MOBILE_WIDTH = ViewportBudget::MOBILE_WIDTH;
    public const RESERVED_HEIGHT_PX = 480;
    public const PAGE_SIZE = 20;

    public const SECTIONS = [
        ['id' => 'drill-overview', 'label' => '演练概览', 'task' => 'SCALE-09751'],
        ['id' => 'step-progress', 'label' => '步骤进度', 'task' => 'SCALE-09752'],
        ['id' => 'checkpoint-table', 'label' => '校验点', 'task' => 'SCALE-09753'],
        ['id' => 'drill-list', 'label' => '演练记录', 'task' => 'SCALE-09754'],
        ['id' => 'drill-filters', 'label' => '记录筛选', 'task' => 'SCALE-09755'],
        ['id' => 'verdict-panel', 'label' => '演练判定', 'task' => 'SCALE-09756'],
        ['id' => 'drill-timeline', 'label' => '演练日志', 'task' => 'SCALE-09757'],
        ['id' => 'state-region', 'label' => '空错加载态', 'task' => 'SCALE-09758'],
        ['id' => 'keyboard-help', 'label' => '键盘操作', 'task' => 'SCALE-09759'],
        ['id' => 'rules-contract', 'label' => '规则与契约', 'task' => 'SCALE-09760'],
    ];

    public const INTERACTIONS = [
        ['id' => 'drill-arrows', 'key' => '↑/↓', 'task' => 'SCALE-09761', 'description' => '在演练记录表内上下移动焦点'],
        ['id' => 'drill-home-end', 'key' => 'Home/End', 'task' => 'SCALE-09762', 'description' => '跳到首条 / 最后一条演练'],
        ['id' => 'drill-open', 'key' => 'Enter', 'task' => 'SCALE-09763', 'description' => '打开选中演练的详情抽屉'],
        ['id' => 'refresh', 'key' => 'r', 'task' => 'SCALE-09764', 'description' => '异步刷新演练看板'],
        ['id' => 'focus-filter', 'key' => '/', 'task' => 'SCALE-09765', 'description' => '聚焦演练筛选输入框'],
        ['id' => 'clear-filter', 'key' => 'Esc', 'task' => 'SCALE-09766', 'description' => '关闭抽屉 / 清除筛选'],
        ['id' => 'advance-step', 'key' => 's', 'task' => 'SCALE-09767', 'description' => '聚焦步骤推进表单'],
        ['id' => 'checkpoint-focus', 'key' => 'k', 'task' => 'SCALE-09768', 'description' => '聚焦校验点指标表单'],
        ['id' => 'help-dialog', 'key' => '?', 'task' => 'SCALE-09769', 'description' => '打开键盘快捷键帮助'],
        ['id' => 'drawer-focus-trap', 'key' => 'Tab/Shift+Tab', 'task' => 'SCALE-09770', 'description' => '抽屉内焦点陷阱，关闭后焦点回到触发行'],
    ];

    /**
     * @param array<string,mixed> $dashboard
     * @param array<string,mixed> $query
     * @param array{state?:string,error?:string,source?:string,actor?:string} $context
     * @return array<string,mixed>
     */
    public static function build(array $dashboard, array $query = [], array $context = []): array
    {
        $summary = is_array($dashboard['summary'] ?? null) ? $dashboard['summary'] : self::emptySummary();
        $latest = is_array($dashboard['latest'] ?? null) ? $dashboard['latest'] : null;
        $steps = array_values(array_filter((array) ($dashboard['latest_steps'] ?? []), 'is_array'));
        $checks = array_values(array_filter((array) ($dashboard['latest_checkpoints'] ?? []), 'is_array'));
        $drills = array_values(array_filter((array) ($dashboard['drills']['items'] ?? []), 'is_array'));

        $state = (string) ($context['state'] ?? '');
        if (!in_array($state, self::states(), true)) {
            if ((string) ($context['error'] ?? '') !== '') {
                $state = self::STATE_ERROR;
            } elseif ((int) ($summary['drills_total'] ?? 0) === 0 && $latest === null) {
                $state = self::STATE_EMPTY;
            } else {
                $state = self::STATE_READY;
            }
        }
        $error = $state === self::STATE_ERROR
            ? ((string) ($context['error'] ?? '') !== '' ? (string) $context['error'] : '回滚演练数据暂时不可用')
            : null;

        $stepRows = [];
        foreach ($steps as $step) {
            $status = (string) ($step['status'] ?? 'pending');
            $stepRows[] = [
                'step_no' => (int) ($step['step_no'] ?? 0),
                'name' => (string) ($step['name'] ?? ''),
                'status' => $status,
                'status_label' => RollbackDrillService::STEP_LABELS[$status] ?? $status,
                'detail' => (string) ($step['detail'] ?? ''),
                'started_at' => (string) ($step['started_at'] ?? ''),
                'finished_at' => (string) ($step['finished_at'] ?? ''),
                'current' => $status === 'running',
            ];
        }
        $checkRows = [];
        $checksPassed = 0;
        foreach ($checks as $check) {
            $ok = (bool) ($check['ok'] ?? false);
            if ($ok) {
                $checksPassed++;
            }
            $metric = (string) ($check['metric'] ?? '');
            $checkRows[] = [
                'checkpoint_key' => (string) ($check['checkpoint_key'] ?? ''),
                'metric' => $metric,
                'metric_label' => RollbackDrillService::METRIC_LABELS[$metric] ?? $metric,
                'baseline' => (float) ($check['baseline'] ?? 0),
                'observed' => (float) ($check['observed'] ?? 0),
                'tolerance' => (float) ($check['tolerance'] ?? 0),
                'ok' => $ok,
                'captured_at' => (string) ($check['captured_at'] ?? ''),
            ];
        }
        $drillRows = [];
        foreach ($drills as $index => $drill) {
            $key = (string) ($drill['drill_key'] ?? '');
            $status = (string) ($drill['status'] ?? '');
            $drillRows[] = [
                'index' => $index,
                'drill_key' => $key,
                'service' => (string) ($drill['service'] ?? ''),
                'target_version' => (string) ($drill['target_version'] ?? ''),
                'rollback_version' => (string) ($drill['rollback_version'] ?? ''),
                'status' => $status,
                'status_label' => RollbackDrillService::STATUS_LABELS[$status] ?? $status,
                'steps_total' => (int) ($drill['steps_total'] ?? 0),
                'steps_done' => (int) ($drill['steps_done'] ?? 0),
                'updated_at' => (string) ($drill['updated_at'] ?? ''),
                'detail_url' => '/admin/rollback-drill?drill=' . rawurlencode($key),
            ];
        }

        $stepsTotal = $latest !== null ? (int) ($latest['steps_total'] ?? 0) : count($stepRows);
        $stepsDone = $latest !== null ? (int) ($latest['steps_done'] ?? 0) : count(array_filter($stepRows, static fn (array $s): bool => $s['status'] === 'done'));
        $checksFailed = count($checks) - $checksPassed;
        $verdict = $checks === [] ? 'no_checkpoint' : ($checksFailed === 0 ? 'pass' : 'fail');
        $layout = self::layout();

        $kpis = [
            ['key' => 'drills_total', 'label' => '演练次数', 'value' => (string) (int) ($summary['drills_total'] ?? 0), 'hint' => '累计记录（只增不删）'],
            ['key' => 'steps_done', 'label' => '步骤进度', 'value' => $stepsDone . '/' . $stepsTotal, 'hint' => '最近演练'],
            ['key' => 'checks_failed', 'label' => '失败校验', 'value' => (string) $checksFailed, 'hint' => '超阈值自动阻塞'],
            ['key' => 'verdict', 'label' => '判定', 'value' => self::verdictLabel($verdict), 'hint' => '最近演练'],
        ];

        return [
            'state' => $state,
            'mode' => (string) ($dashboard['mode'] ?? 'empty'),
            'notice' => (string) ($dashboard['notice'] ?? ''),
            'source' => (string) ($context['source'] ?? 'demo'),
            'error' => $error,
            'loading' => $state === self::STATE_LOADING,
            'generated_at' => (string) ($dashboard['generated_at'] ?? date('c')),
            'actor' => (string) ($context['actor'] ?? ''),
            'summary' => $summary,
            'latest' => $latest,
            'latest_status_label' => $latest !== null ? (RollbackDrillService::STATUS_LABELS[(string) $latest['status']] ?? (string) $latest['status']) : '',
            'steps' => $stepRows,
            'step_count' => count($stepRows),
            'checkpoints' => $checkRows,
            'checkpoint_count' => count($checkRows),
            'checks_passed' => $checksPassed,
            'checks_failed' => $checksFailed,
            'verdict' => $verdict,
            'verdict_label' => self::verdictLabel($verdict),
            'drills' => $drillRows,
            'drill_count' => count($drillRows),
            'has_more_drills' => ($dashboard['drills']['next_cursor'] ?? null) !== null,
            'drills_next_url' => self::pageUrl($query, ['cursor' => (string) ($dashboard['drills']['next_cursor'] ?? '')]),
            'kpis' => $kpis,
            'sections' => self::SECTIONS,
            'interactions' => self::INTERACTIONS,
            'keyboard' => self::keyboardMap(),
            'filters' => [
                'q' => (string) ($query['q'] ?? ''),
                'status' => (string) ($query['status'] ?? ''),
                'service' => (string) ($query['service'] ?? ''),
                'drill' => (string) ($query['drill'] ?? ''),
            ],
            'status_options' => ['' => '全部状态'] + RollbackDrillService::STATUS_LABELS,
            'metrics' => RollbackDrillService::METRIC_LABELS,
            'default_tolerance' => RollbackDrillService::DEFAULT_TOLERANCE,
            'endpoints' => [
                'status' => '/admin/rollback-drill/status.json',
                'drills' => '/admin/rollback-drill/drills.json',
                'action' => '/admin/rollback-drill/actions',
            ],
            'aria' => [
                'overview' => 'drill-overview-heading',
                'steps' => 'drill-steps-heading',
                'checks' => 'drill-checks-heading',
                'list' => 'drill-list-heading',
                'verdict' => 'drill-verdict-heading',
                'log' => 'drill-log-heading',
                'help' => 'drill-help-heading',
                'live' => 'drill-live',
                'drawer' => 'drill-drawer',
                'busy' => $state === self::STATE_LOADING ? 'true' : 'false',
            ],
            'layout' => $layout,
            'rules' => self::rules(),
            'contract' => [
                'api_prefix' => '/api/v1/ops/rollback-drills',
                'error_codes' => array_keys(RollbackDrillService::ERROR_CODES),
                'auth' => 'Bearer Token + scope（read/write/admin）+ 每分钟限流',
            ],
            'empty_text' => '还没有回滚演练：创建演练后可逐步执行、记录校验点并输出判定。',
            'retry_url' => self::pageUrl($query, []),
        ];
    }

    /** @return array<int,string> */
    public static function states(): array
    {
        return [self::STATE_READY, self::STATE_LOADING, self::STATE_EMPTY, self::STATE_ERROR];
    }

    /** @return array<string,string> */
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
            '页面只读为主，写操作走 /admin/rollback-drill/actions（CSRF + admin.view）',
            '步骤固定 5 步，按 step_no 顺序推进；重复推进幂等',
            '校验点超阈值自动阻塞；判定 = 全部校验点通过',
            '空态/错态/加载态齐备；错误可重试，加载有骨架屏与 aria-busy',
            '390px：卡片两列、表格转卡片、点击区 ≥44px、预留高度防抖动',
            '键盘可达：↑/↓、Home/End、Enter、r、/、Esc、s、k、?、Tab 焦点陷阱',
        ];
    }

    /** @return array<string,mixed> */
    public static function demoDashboard(): array
    {
        $dashboard = (new RollbackDrillService())->demoDashboard();
        $dashboard['drills'] = ['items' => [[
            'drill_key' => 'drl_demo_20261126',
            'service' => 'search-api',
            'target_version' => '3.44.0',
            'rollback_version' => '3.43.2',
            'status' => 'RUNNING',
            'steps_total' => 5,
            'steps_done' => 3,
            'updated_at' => '2026-11-26 10:04:00',
        ], [
            'drill_key' => 'drl_demo_20261110',
            'service' => 'order-api',
            'target_version' => '3.43.0',
            'rollback_version' => '3.42.5',
            'status' => 'COMPLETED',
            'steps_total' => 5,
            'steps_done' => 5,
            'updated_at' => '2026-11-10 15:20:00',
        ]], 'next_cursor' => null];
        return $dashboard;
    }

    /** @return array<string,mixed> */
    public static function emptyDashboard(): array
    {
        return [
            'summary' => self::emptySummary(),
            'latest' => null,
            'latest_steps' => [],
            'latest_checkpoints' => [],
            'drills' => ['items' => [], 'next_cursor' => null],
            'mode' => 'empty',
            'notice' => '',
            'generated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public static function emptySummary(): array
    {
        return [
            'drills_total' => 0,
            'by_status' => array_fill_keys(RollbackDrillService::STATUSES, 0),
            'checkpoints_total' => 0,
            'checks_passed' => 0,
            'checks_failed' => 0,
            'latest_drill_key' => null,
        ];
    }

    private static function verdictLabel(string $verdict): string
    {
        return match ($verdict) {
            'pass' => '通过',
            'fail' => '未通过',
            default => '待校验',
        };
    }

    /** @param array<string,mixed> $query @param array<string,string> $overrides */
    private static function pageUrl(array $query, array $overrides): string
    {
        $params = [];
        foreach (['q', 'status', 'service', 'drill', 'cursor'] as $key) {
            $value = $overrides[$key] ?? (string) ($query[$key] ?? '');
            if ($value !== '') {
                $params[$key] = $value;
            }
        }
        return '/admin/rollback-drill' . ($params === [] ? '' : '?' . http_build_query($params));
    }
}
