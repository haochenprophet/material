<?php
declare(strict_types=1);

/**
 * 降级状态自动刷新策略（M04 F10 交互）：纯计算，无 IO、无 time()，便于单测与前端对齐。
 *
 * 职责：
 * - 给定「当前降级模式 + 已尝试次数 + 在线状态 + 用户开关 + 页面可见性」判定是否继续自动刷新；
 * - 输出下一次刷新延迟（指数退避，降级模式更频繁、正常模式更稀疏）与 aria-live 播报文案；
 * - 声明键盘快捷键与焦点顺序，页面与 app.js 共用同一份约定，避免前后端漂移。
 *
 * 约束：
 * - 只读计算，不写库、不发请求；不改变降级链路任何状态；
 * - 延迟上限 MAX_DELAY_SECONDS，避免长时间空转；离线时立即停止轮询由前端负责。
 */
final class DegradationRefreshPolicy
{
    /** 指数退避基线（秒）：第 1..n 次失败后的等待 */
    public const BACKOFF_SECONDS = [15, 30, 60, 120, 300];
    public const MAX_ATTEMPTS = 6;
    public const MIN_DELAY_SECONDS = 10;
    public const MAX_DELAY_SECONDS = 300;

    /** 降级模式下更快恢复感知；正常模式下放慢轮询以省流量 */
    public const MODE_MULTIPLIER = [
        'normal' => 2,
        'cache_only' => 1,
        'db_fallback' => 1,
        'filters_only' => 1,
    ];

    /** 停止自动刷新的原因码（前端据此展示文案） */
    public const REASON_ONLINE = 'polling';
    public const REASON_OFFLINE = 'offline';
    public const REASON_USER_OFF = 'auto_disabled';
    public const REASON_HIDDEN = 'document_hidden';
    public const REASON_EXHAUSTED = 'attempts_exhausted';
    public const REASON_INVALID = 'invalid_input';

    /**
     * @param array{mode?:string,attempt?:int,online?:bool,auto_enabled?:bool,document_hidden?:bool,last_age_seconds?:int} $input
     * @return array{poll:bool,delay:int,reason:string,reason_label:string,announce:string,attempt:int,max_attempts:int}
     */
    public static function plan(array $input): array
    {
        $mode = (string) ($input['mode'] ?? 'normal');
        $attempt = (int) ($input['attempt'] ?? 0);
        $online = array_key_exists('online', $input) ? (bool) $input['online'] : true;
        $autoEnabled = array_key_exists('auto_enabled', $input) ? (bool) $input['auto_enabled'] : true;
        $hidden = array_key_exists('document_hidden', $input) ? (bool) $input['document_hidden'] : false;
        $lastAge = max(0, (int) ($input['last_age_seconds'] ?? 0));

        if (!array_key_exists($mode, self::MODE_MULTIPLIER) || $attempt < 0 || $attempt > 1000 || $lastAge < 0) {
            return self::result(false, 0, self::REASON_INVALID, $attempt, '自动刷新参数非法：已停止轮询');
        }
        if (!$online) {
            return self::result(false, 0, self::REASON_OFFLINE, $attempt, '网络已断开：已暂停自动刷新，恢复联网后会自动继续');
        }
        if (!$autoEnabled) {
            return self::result(false, 0, self::REASON_USER_OFF, $attempt, '自动刷新已关闭：可按 A 重新开启或 T 立即刷新');
        }
        if ($hidden) {
            return self::result(false, 0, self::REASON_HIDDEN, $attempt, '页面在后台：已暂停自动刷新，回到前台后继续');
        }
        if ($attempt >= self::MAX_ATTEMPTS) {
            return self::result(false, 0, self::REASON_EXHAUSTED, $attempt, '自动刷新已重试 ' . self::MAX_ATTEMPTS . ' 次仍失败：请手动刷新或查看探针历史');
        }
        $delay = self::delayFor($mode, $attempt);
        $label = $mode === 'normal' ? '正常模式' : '降级模式（' . $mode . '）';
        return self::result(true, $delay, self::REASON_ONLINE, $attempt, $label . '：' . $delay . ' 秒后自动刷新状态');
    }

    /** 下一次刷新延迟（秒）：基线 × 模式倍率，上限 MAX_DELAY_SECONDS。 */
    public static function delayFor(string $mode, int $attempt): int
    {
        $multiplier = self::MODE_MULTIPLIER[$mode] ?? 1;
        $index = max(0, min(count(self::BACKOFF_SECONDS) - 1, $attempt));
        $base = self::BACKOFF_SECONDS[$index] * $multiplier;
        return max(self::MIN_DELAY_SECONDS, min(self::MAX_DELAY_SECONDS, $base));
    }

    /** 是否应该在当前条件下继续轮询。 */
    public static function shouldPoll(array $input): bool
    {
        return (bool) self::plan($input)['poll'];
    }

    /**
     * 状态刷新成功后的播报（模式变化时更强提示）。
     *
     * @param array{previous_mode?:string,mode?:string,mode_label?:string,notice?:string} $input
     */
    public static function refreshAnnouncement(array $input): string
    {
        $previous = (string) ($input['previous_mode'] ?? '');
        $mode = (string) ($input['mode'] ?? 'normal');
        $label = (string) ($input['mode_label'] ?? $mode);
        $notice = trim((string) ($input['notice'] ?? ''));
        if ($previous !== '' && $previous !== $mode) {
            return '降级模式已变化：' . $previous . ' → ' . $label . ($notice !== '' ? '（' . $notice . '）' : '');
        }
        return '降级状态已刷新：' . $label . ($notice !== '' ? '（' . $notice . '）' : '');
    }

    /**
     * 自动刷新控件的 aria 文案（按钮 + 状态行）。
     *
     * @return array{button:string,pressed:string,status:string}
     */
    public static function controlLabels(bool $autoEnabled): array
    {
        return [
            'button' => $autoEnabled ? '暂停自动刷新' : '开启自动刷新',
            'pressed' => $autoEnabled ? 'true' : 'false',
            'status' => $autoEnabled ? '自动刷新已开启' : '自动刷新已暂停',
        ];
    }

    /** 键盘快捷键（页面提示与 app.js 共用）。 @return array<string,string> */
    public static function shortcuts(): array
    {
        return [
            'a' => 'toggle_auto_refresh',
            't' => 'retry_now',
            'r' => 'refresh_status',
            'ArrowLeft' => 'previous_mode',
            'ArrowRight' => 'next_mode',
            'Escape' => 'clear_preview',
        ];
    }

    /** 焦点顺序（Tab 序）：预览 Tab → 自动刷新 → 立即重试 → 筛选输入 → 快照列表。 @return array<int,string> */
    public static function focusOrder(): array
    {
        return ['degradation-tab-normal', 'degradation-auto-toggle', 'degradation-retry', 'degradation-q', 'degradation-snapshots'];
    }

    /** 前端轮询配置（写入 data-* 属性，避免内联脚本与 CSP 冲突）。 @return array<string,int> */
    public static function clientConfig(): array
    {
        return [
            'min_delay' => self::MIN_DELAY_SECONDS,
            'max_delay' => self::MAX_DELAY_SECONDS,
            'max_attempts' => self::MAX_ATTEMPTS,
            'backoff_max' => max(self::BACKOFF_SECONDS),
        ];
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '自动刷新默认开启，可按 A 暂停/恢复；T 立即重试一次，r 手动刷新',
            '退避 15/30/60/120/300 秒；正常模式 ×2（更省流量），降级模式 ×1（更快感知）',
            '离线、页面后台、连续 ' . self::MAX_ATTEMPTS . ' 次失败时自动停止，并在 aria-live 区域播报原因',
            '所有刷新只读 GET /admin/search-degradation/status.json，不改降级链路状态、不写数据库',
            '延迟上限 ' . self::MAX_DELAY_SECONDS . ' 秒；页面离开时清理定时器，避免后台空转',
        ];
    }

    /**
     * @return array{poll:bool,delay:int,reason:string,reason_label:string,announce:string,attempt:int,max_attempts:int}
     */
    private static function result(bool $poll, int $delay, string $reason, int $attempt, string $announce): array
    {
        $labels = [
            self::REASON_ONLINE => '轮询中',
            self::REASON_OFFLINE => '离线暂停',
            self::REASON_USER_OFF => '手动暂停',
            self::REASON_HIDDEN => '后台暂停',
            self::REASON_EXHAUSTED => '重试耗尽',
            self::REASON_INVALID => '参数非法',
        ];
        return [
            'poll' => $poll,
            'delay' => $delay,
            'reason' => $reason,
            'reason_label' => $labels[$reason] ?? $reason,
            'announce' => $announce,
            'attempt' => $attempt,
            'max_attempts' => self::MAX_ATTEMPTS,
        ];
    }
}
