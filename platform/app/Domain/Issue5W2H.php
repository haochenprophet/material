<?php
declare(strict_types=1);

/**
 * 5W2H 问题管理内核（纯领域，无数据库依赖）。
 *
 * 设计原则：
 *  - What / Why / Who / When / Where / How / How much 七个维度是"问题画像"；
 *  - 维度完整度决定问题能否进入下一阶段（提报 → 分诊 → 处理 → 验证 → 闭环）；
 *  - 闭环质量 = 根因 + 纠正措施 + 预防措施 + 验证结果；
 *  - 追踪 = 问题状态 + SLA + 完整度 + 下一步动作，全部由数据推导，不靠人工写备注。
 */
final class Issue5W2H
{
    /** 七维定义：primary 用于判定该维度是否"已填写"。 */
    public const DIMENSIONS = [
        'what' => [
            'label' => 'What · 是什么',
            'hint' => '现象、错误码、与期望的差距',
            'primary' => 'what_issue',
            'fields' => ['what_issue'],
        ],
        'why' => [
            'label' => 'Why · 为什么',
            'hint' => '直接原因、业务影响、不处理的后果',
            'primary' => 'why_reason',
            'fields' => ['why_reason'],
        ],
        'who' => [
            'label' => 'Who · 谁',
            'hint' => '谁提报、谁受影响、谁负责处理',
            'primary' => 'who_impact',
            'fields' => ['who_reporter', 'who_impact', 'who_owner'],
        ],
        'when' => [
            'label' => 'When · 何时',
            'hint' => '何时发生、何时发现、期望何时解决',
            'primary' => 'when_occurred',
            'fields' => ['when_occurred', 'when_detected', 'when_expect'],
        ],
        'where' => [
            'label' => 'Where · 何处',
            'hint' => '发生环节、对象类型与编号（订单/批次/物料/项目）',
            'primary' => 'where_scene',
            'fields' => ['where_scene', 'where_object_type', 'where_object_id'],
        ],
        'how' => [
            'label' => 'How · 如何',
            'hint' => '如何复现、如何处理、如何验证',
            'primary' => 'how_repro',
            'fields' => ['how_repro', 'how_action', 'how_verify'],
        ],
        'how_much' => [
            'label' => 'How much · 多少',
            'hint' => '影响范围、数量、金额、工时',
            'primary' => 'how_much_scope',
            'fields' => ['how_much_scope', 'how_much_qty', 'how_much_amount', 'how_much_hours'],
        ],
    ];

    /** 闭环四要素。 */
    public const CLOSURE = [
        'root_cause' => '根因',
        'corrective_action' => '纠正措施',
        'preventive_action' => '预防措施',
        'verify_result' => '验证结果',
    ];

    /** @var array<string,string> */
    public const VERIFY_RESULTS = [
        'pending' => '待验证',
        'passed' => '验证通过',
        'failed' => '验证未通过',
    ];

    /** @var array<int,string> */
    private const DATE_FIELDS = ['when_occurred', 'when_detected', 'when_expect'];
    /** @var array<int,string> */
    private const NUM_FIELDS = ['how_much_qty', 'how_much_amount', 'how_much_hours'];

    /** @return array<string,mixed> */
    public static function empty(): array
    {
        $out = [];
        foreach (self::DIMENSIONS as $dim) {
            foreach ($dim['fields'] as $field) {
                $out[$field] = in_array($field, self::NUM_FIELDS, true) ? null : '';
            }
        }
        $out['root_cause'] = '';
        $out['corrective_action'] = '';
        $out['preventive_action'] = '';
        $out['verify_result'] = 'pending';
        $out['verify_note'] = '';
        $out['closure_note'] = '';
        return $out;
    }

    /**
     * 规范化表单/接口输入。
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    public static function normalize(array $in): array
    {
        $out = self::empty();
        foreach ($out as $key => $default) {
            if (!array_key_exists($key, $in)) {
                continue;
            }
            $value = $in[$key];
            if (in_array($key, self::NUM_FIELDS, true)) {
                $value = is_numeric($value) ? round((float) $value, 2) : null;
            } elseif (in_array($key, self::DATE_FIELDS, true)) {
                $raw = trim((string) $value);
                if ($raw === '') {
                    $value = '';
                } else {
                    $ts = strtotime($raw);
                    $value = $ts === false ? '' : date('Y-m-d H:i:s', $ts);
                }
            } else {
                $value = trim((string) $value);
                $limit = $key === 'verify_note' || $key === 'closure_note' ? 2000 : 4000;
                if (RichText::isRich($value)) {
                    $value = RichText::sanitize($value, $limit);
                } else {
                    $value = str_replace(["\r\n", "\r"], "\n", $value);
                    $value = mb_substr($value, 0, $limit);
                }
            }
            $out[$key] = $value;
        }
        if (!isset(self::VERIFY_RESULTS[(string) $out['verify_result']])) {
            $out['verify_result'] = 'pending';
        }
        return $out;
    }

    /** 富文本/纯文本是否含有实际内容（排除空段落、空媒体锚点）。 */
    private static function meaningful(string $value): bool
    {
        if (trim($value) === '') { return false; }
        if (RichText::isRich($value)) {
            return RichText::plainText($value) !== '' || preg_match('/<\s*(img|video|audio)\b/i', $value) === 1;
        }
        return true;
    }

    /** @param array<string,mixed> $w */
    public static function isFilled(array $w, string $dimension): bool    {
        $dim = self::DIMENSIONS[$dimension] ?? null;
        if ($dim === null) {
            return false;
        }
        $primary = (string) $dim['primary'];
        $value = $w[$primary] ?? '';
        if (in_array($primary, self::NUM_FIELDS, true)) {
            if ($value !== null && $value !== '' && (float) $value > 0) {
                return true;
            }
        } elseif (self::meaningful((string) $value)) {
            return true;
        }
        // How much 允许用数量/金额/工时任一表达。
        if ($dimension === 'how_much') {
            foreach (['how_much_qty', 'how_much_amount', 'how_much_hours'] as $num) {
                if (isset($w[$num]) && $w[$num] !== null && $w[$num] !== '' && (float) $w[$num] > 0) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @param array<string,mixed> $w
     * @return array{score:int,filled:array<int,string>,missing:array<int,string>,missing_labels:array<int,string>}
     */
    public static function completeness(array $w): array
    {
        $filled = [];
        $missing = [];
        $missingLabels = [];
        foreach (self::DIMENSIONS as $key => $dim) {
            if (self::isFilled($w, $key)) {
                $filled[] = $key;
            } else {
                $missing[] = $key;
                $missingLabels[] = $dim['label'];
            }
        }
        $total = count(self::DIMENSIONS);
        return [
            'score' => (int) round(count($filled) / $total * 100),
            'filled' => $filled,
            'missing' => $missing,
            'missing_labels' => $missingLabels,
        ];
    }

    /**
     * 闭环质量分：根因 / 纠正 / 预防 / 验证 各 25 分。
     * @param array<string,mixed> $w
     * @return array{score:int,missing:array<int,string>,missing_labels:array<int,string>}
     */
    public static function closureQuality(array $w): array
    {
        $missing = [];
        $missingLabels = [];
        foreach (self::CLOSURE as $field => $label) {
            if ($field === 'verify_result') {
                if ((string) ($w[$field] ?? '') !== 'passed') {
                    $missing[] = $field;
                    $missingLabels[] = $label . '（需验证通过）';
                }
            } elseif (!self::meaningful((string) ($w[$field] ?? ''))) {
                $missing[] = $field;
                $missingLabels[] = $label;
            }
        }
        $score = (int) round((count(self::CLOSURE) - count($missing)) / count(self::CLOSURE) * 100);
        return ['score' => $score, 'missing' => $missing, 'missing_labels' => $missingLabels];
    }

    /**
     * 闭环门禁：进入 done 前必须满足。
     * @param array<string,mixed> $w
     * @return array{ok:bool,missing:array<int,string>}
     */
    public static function closureGate(array $w): array
    {
        $missing = array_merge(self::completeness($w)['missing_labels'], self::closureQuality($w)['missing_labels']);
        return ['ok' => $missing === [], 'missing' => $missing];
    }

    /**
     * 当前阶段与门禁状态。
     * @param array<string,mixed> $issue
     * @param array<string,mixed> $w
     * @return array{code:string,label:string,gate_ok:bool,missing:array<int,string>,next_action:string}
     */
    public static function stage(array $issue, array $w): array
    {
        $status = (string) ($issue['status_code'] ?? 'triage');
        $state = (string) ($issue['state'] ?? 'open');
        $done = self::completeness($w);
        if ($state === 'closed' || in_array($status, ['done', 'canceled', 'duplicate'], true)) {
            return ['code' => 'closed', 'label' => '已闭环', 'gate_ok' => true, 'missing' => [], 'next_action' => '复盘与预防措施跟踪'];
        }
        if ($status === 'verifying') {
            $gate = self::closureGate($w);
            return ['code' => 'verify', 'label' => '验证中', 'gate_ok' => $gate['ok'], 'missing' => $gate['missing'], 'next_action' => $gate['ok'] ? '确认验证通过并闭环' : '补齐 ' . implode('、', $gate['missing'])];
        }
        if ($status === 'triage') {
            $intake = array_values(array_intersect(['what', 'who', 'when'], $done['filled']));
            $ok = count($intake) === 3;
            $missing = [];
            foreach (['what', 'who', 'when'] as $dim) {
                if (!in_array($dim, $done['filled'], true)) {
                    $missing[] = self::DIMENSIONS[$dim]['label'];
                }
            }
            return ['code' => 'intake', 'label' => '提报/分诊', 'gate_ok' => $ok, 'missing' => $missing, 'next_action' => $ok ? '分派处理人并进入处理' : '补齐 ' . implode('、', $missing)];
        }
        $gate = self::completeness($w);
        $ok = $gate['score'] >= 57;
        return ['code' => 'handling', 'label' => '处理中', 'gate_ok' => $ok, 'missing' => $gate['missing_labels'], 'next_action' => $ok ? '处理完成后提交验证' : '补齐 ' . implode('、', $gate['missing_labels'])];
    }

    /**
     * 追踪投影：账龄、SLA、风险分、下一步动作。
     * @param array<string,mixed> $issue
     * @param array<string,mixed> $w
     * @return array{age_hours:float,sla_remaining_hours:?float,sla_state:string,risk:int,risk_label:string,next_action:string,completeness:int,closure_quality:int}
     */
    public static function tracking(array $issue, array $w, ?int $now = null): array
    {
        $now = $now ?? time();
        $created = strtotime((string) ($issue['created_at'] ?? 'now')) ?: $now;
        $ageHours = max(0.0, round(($now - $created) / 3600, 1));
        $slaRemain = null;
        $slaState = 'none';
        if (!empty($issue['sla_due_at'])) {
            $due = strtotime((string) $issue['sla_due_at']);
            if ($due !== false) {
                $slaRemain = round(($due - $now) / 3600, 1);
                $slaState = $slaRemain < 0 ? 'breached' : ($slaRemain <= 2 ? 'at_risk' : 'on_track');
            }
        }
        $closed = (string) ($issue['state'] ?? 'open') === 'closed';
        if ($closed) {
            $slaState = 'closed';
            $slaRemain = null;
        }
        $stage = self::stage($issue, $w);
        $risk = 0;
        if ($slaState === 'breached') { $risk += 50; }
        elseif ($slaState === 'at_risk') { $risk += 25; }
        $risk += min(30, (int) round($ageHours / 24) * 5);
        if (!$stage['gate_ok']) { $risk += 15; }
        if (in_array((string) ($issue['priority'] ?? ''), ['urgent', 'high'], true)) { $risk += 10; }
        $risk = min(100, $risk);
        $riskLabel = $risk >= 70 ? '高风险' : ($risk >= 40 ? '中风险' : '低风险');
        return [
            'age_hours' => $ageHours,
            'sla_remaining_hours' => $slaRemain,
            'sla_state' => $slaState,
            'risk' => $risk,
            'risk_label' => $riskLabel,
            'next_action' => $stage['next_action'],
            'completeness' => self::completeness($w)['score'],
            'closure_quality' => self::closureQuality($w)['score'],
        ];
    }

    /**
     * 报告聚合（在 PHP 侧做，便于 SQLite/MySQL 两套环境复用）。
     * @param array<int,array<string,mixed>> $issues
     * @param array<int,array<string,mixed>> $wMap issue_id => 5W2H
     * @param int $days
     * @param array<int,array<string,int>> $traceMap issue_id => Trace 统计
     * @return array<string,mixed>
     */
    public static function report(array $issues, array $wMap, int $days = 30, array $traceMap = []): array
    {
        $days = max(1, min(365, $days));
        $cutoff = strtotime('-' . $days . ' days');
        $out = [
            'total' => 0,
            'open' => 0,
            'closed' => 0,
            'overdue' => 0,
            'reopened' => 0,
            'avg_completeness' => 0,
            'avg_closure_quality' => 0,
            'by_type' => [],
            'by_scope' => [],
            'by_channel' => [],
            'by_priority' => [],
            'by_status' => [],
            'daily' => [],
            'missing_w5h2' => 0,
            'trace_total' => 0,
            'trace_done' => 0,
            'trace_blocked' => 0,
            'trace_key' => 0,
            'trace_done_rate' => 0,
        ];
        $sumCompleteness = 0;
        $sumClosure = 0;
        $countForAvg = 0;
        $daily = [];
        foreach ($issues as $issue) {
            $created = strtotime((string) ($issue['created_at'] ?? 'now')) ?: 0;
            if ($cutoff > 0 && $created > 0 && $created < $cutoff) {
                continue;
            }
            $id = (int) ($issue['id'] ?? 0);
            $w = $wMap[$id] ?? self::empty();
            $comp = self::completeness($w);
            $clos = self::closureQuality($w);
            $out['total']++;
            $traceStat = $traceMap[$id] ?? [];
            $out['trace_total'] += (int) ($traceStat['total'] ?? 0);
            $out['trace_done'] += (int) ($traceStat['done'] ?? 0);
            $out['trace_blocked'] += (int) ($traceStat['blocked'] ?? 0);
            $out['trace_key'] += (int) ($traceStat['key'] ?? 0);
            $isOpen = (string) ($issue['state'] ?? 'open') === 'open';
            if ($isOpen) { $out['open']++; } else { $out['closed']++; }
            if ($isOpen && !empty($issue['sla_due_at']) && (strtotime((string) $issue['sla_due_at']) ?: 0) < time()) { $out['overdue']++; }
            if ((int) ($issue['reopen_count'] ?? 0) > 0) { $out['reopened']++; }
            if ($comp['score'] === 0) { $out['missing_w5h2']++; }
            $sumCompleteness += $comp['score'];
            $sumClosure += $clos['score'];
            $countForAvg++;
            foreach (['issue_type' => 'by_type', 'scope_type' => 'by_scope', 'source_channel' => 'by_channel', 'priority' => 'by_priority', 'status_code' => 'by_status'] as $field => $bucket) {
                $key = (string) ($issue[$field] ?? 'unknown');
                $out[$bucket][$key] = ($out[$bucket][$key] ?? 0) + 1;
            }
            $day = date('Y-m-d', $created > 0 ? $created : time());
            $daily[$day] = ($daily[$day] ?? 0) + 1;
        }
        ksort($daily);
        $out['daily'] = $daily;
        $out['avg_completeness'] = $countForAvg > 0 ? (int) round($sumCompleteness / $countForAvg) : 0;
        $out['avg_closure_quality'] = $countForAvg > 0 ? (int) round($sumClosure / $countForAvg) : 0;
        $out['trace_done_rate'] = $out['trace_total'] > 0 ? (int) round($out['trace_done'] / $out['trace_total'] * 100) : 0;
        return $out;
    }

    /** @return array<int,string> */
    public static function exportHeader(): array
    {
        return [
            '问题号', '类型', '角色范围', '标题', '状态', '优先级', '严重度', 'SLA 截止', 'SLA 状态',
            '提报人', '处理人', '来源渠道', '来源对象', '创建时间', '关闭时间', '重开次数',
            '5W2H 完整度', '闭环质量',
            'What 是什么', 'Why 为什么', 'Who 谁受影响', 'When 何时发生', 'When 何时发现', 'When 期望解决',
            'Where 发生环节', 'Where 对象类型', 'Where 对象编号',
            'How 复现', 'How 处置', 'How 验证',
            'How much 范围', 'How much 数量', 'How much 金额', 'How much 工时',
            '根因', '纠正措施', '预防措施', '验证结果', '闭环备注',
            'Trace 行数', 'Trace 完成', 'Trace 阻塞', 'Trace 关键',
        ];
    }

    /**
     * @param array<string,mixed> $issue
     * @param array<string,mixed> $w
     * @param array<string,int> $trace
     * @return array<int,mixed>
     */
    public static function exportRow(array $issue, array $w, array $trace = []): array
    {
        $w = $w + self::empty();
        $comp = self::completeness($w);
        $clos = self::closureQuality($w);
        $row = [
            (string) ($issue['issue_no'] ?? ''),
            (string) ($issue['type_label'] ?? $issue['issue_type'] ?? ''),
            (string) ($issue['scope_label'] ?? $issue['scope_type'] ?? ''),
            (string) ($issue['title'] ?? ''),
            (string) ($issue['status_label'] ?? $issue['status_code'] ?? ''),
            (string) ($issue['priority_label'] ?? $issue['priority'] ?? ''),
            (string) ($issue['severity_label'] ?? $issue['severity'] ?? ''),
            (string) ($issue['sla_due_at'] ?? ''),
            (string) ($issue['sla_state'] ?? ''),
            (string) ($issue['reporter_user_id'] ?? ''),
            (string) ($issue['assignee_user_id'] ?? ''),
            (string) ($issue['source_channel'] ?? ''),
            (string) ($issue['source_ref_id'] ?? ''),
            (string) ($issue['created_at'] ?? ''),
            (string) ($issue['closed_at'] ?? ''),
            (int) ($issue['reopen_count'] ?? 0),
            $comp['score'],
            $clos['score'],
            (string) ($w['what_issue'] ?? ''),
            (string) ($w['why_reason'] ?? ''),
            (string) ($w['who_impact'] ?? ''),
            (string) ($w['when_occurred'] ?? ''),
            (string) ($w['when_detected'] ?? ''),
            (string) ($w['when_expect'] ?? ''),
            (string) ($w['where_scene'] ?? ''),
            (string) ($w['where_object_type'] ?? ''),
            (string) ($w['where_object_id'] ?? ''),
            (string) ($w['how_repro'] ?? ''),
            (string) ($w['how_action'] ?? ''),
            (string) ($w['how_verify'] ?? ''),
            (string) ($w['how_much_scope'] ?? ''),
            $w['how_much_qty'] ?? '',
            $w['how_much_amount'] ?? '',
            $w['how_much_hours'] ?? '',
            (string) ($w['root_cause'] ?? ''),
            (string) ($w['corrective_action'] ?? ''),
            (string) ($w['preventive_action'] ?? ''),
            (string) (self::VERIFY_RESULTS[(string) ($w['verify_result'] ?? 'pending')] ?? ''),
            (string) ($w['closure_note'] ?? ''),
            (int) ($trace['total'] ?? 0),
            (int) ($trace['done'] ?? 0),
            (int) ($trace['blocked'] ?? 0),
            (int) ($trace['key'] ?? 0),
        ];
        for ($i = 18; $i <= 38; $i++) {
            $row[$i] = RichText::plainText((string) $row[$i]);
        }
        return $row;
    }
}
