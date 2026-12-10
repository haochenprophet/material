<?php
declare(strict_types=1);

/**
 * 统一事件时间线组件。
 *
 * 支持任意 trace/audit/lifecycle 事件数组，输出可读、可访问、响应式的垂直时间线。
 * 事件字段别名由 TimelineEvent 适配器统一；本组件只负责展示与基础排序。
 */
final class CuiTimeline
{
    private const TONES = ['info', 'ok', 'warn', 'danger', 'muted'];

    /**
     * @param array<int,array<string,mixed>> $events
     * @param array{label?:string,order?:string,group_by_day?:bool,density?:string,empty_text?:string,class?:string,show_actor?:bool,limit?:int,time_format?:string} $options
     */
    public static function render(array $events, array $options = []): string
    {
        $label = (string) ($options['label'] ?? '事件时间线');
        $order = (string) ($options['order'] ?? 'asc');
        $order = $order === 'desc' ? 'desc' : 'asc';
        $groupByDay = (bool) ($options['group_by_day'] ?? true);
        $density = (string) ($options['density'] ?? 'comfortable');
        $density = $density === 'compact' ? 'compact' : 'comfortable';
        $emptyText = (string) ($options['empty_text'] ?? '暂无事件');
        $showActor = (bool) ($options['show_actor'] ?? true);
        $limit = max(0, (int) ($options['limit'] ?? 0));
        $timeFormat = (string) ($options['time_format'] ?? 'H:i');

        $normalized = [];
        foreach (array_values($events) as $index => $event) {
            if (!is_array($event)) { continue; }
            $normalized[] = self::normalize($event, $index, $timeFormat);
        }
        usort($normalized, static function (array $a, array $b): int {
            if ($a['ts'] === false || $b['ts'] === false) {
                return $a['index'] <=> $b['index'];
            }
            return ($a['ts'] <=> $b['ts']) ?: ($a['index'] <=> $b['index']);
        });
        if ($limit > 0 && count($normalized) > $limit) {
            $normalized = $order === 'asc' ? array_slice($normalized, -$limit) : array_slice($normalized, 0, $limit);
        }
        if ($order === 'desc') {
            $normalized = array_reverse($normalized);
        }

        $classes = ['cui-timeline-shell', 'is-' . $density];
        if (isset($options['class']) && trim((string) $options['class']) !== '') {
            $classes[] = trim((string) $options['class']);
        }
        $html = '<div class="' . CuiHtml::e(implode(' ', $classes)) . '">';
        if ($normalized === []) {
            $html .= '<div class="cui-timeline-empty">' . CuiHtml::e($emptyText) . '</div></div>';
            return $html;
        }

        $html .= '<ol class="cui-timeline" aria-label="' . CuiHtml::e($label) . '">';
        $lastDay = '';
        $lastIndex = count($normalized) - 1;
        foreach ($normalized as $i => $event) {
            $day = $event['day'];
            if ($groupByDay && $day !== '' && $day !== $lastDay) {
                $lastDay = $day;
                $html .= '<li class="cui-timeline-day" role="presentation"><span>' . CuiHtml::e($day) . '</span></li>';
            }
            $itemClasses = ['cui-timeline-item', 'is-' . $event['tone']];
            if ($event['is_key']) { $itemClasses[] = 'is-key'; }
            if ($event['voided']) { $itemClasses[] = 'is-void'; }
            if ($i === $lastIndex) { $itemClasses[] = 'is-last'; }
            $html .= '<li class="' . CuiHtml::e(implode(' ', $itemClasses)) . '">';
            $html .= '<div class="cui-timeline-time">';
            if ($event['datetime'] !== '') {
                $html .= '<time datetime="' . CuiHtml::e($event['datetime']) . '">' . CuiHtml::e($event['time_label']) . '</time>';
            } else {
                $html .= '<span>' . CuiHtml::e($event['time_label'] !== '' ? $event['time_label'] : '—') . '</span>';
            }
            $html .= '</div>';
            $html .= '<span class="cui-timeline-marker" aria-hidden="true"></span>';
            $html .= '<div class="cui-timeline-body">';
            $html .= '<div class="cui-timeline-head">';
            if ($event['href'] !== '') {
                $html .= '<a class="cui-timeline-title" href="' . CuiHtml::e($event['href']) . '">' . CuiHtml::e($event['title']) . '</a>';
            } else {
                $html .= '<b class="cui-timeline-title">' . CuiHtml::e($event['title']) . '</b>';
            }
            if ($event['badge'] !== '') {
                $html .= '<span class="cui-timeline-badge is-' . CuiHtml::e($event['badge_tone']) . '">' . CuiHtml::e($event['badge']) . '</span>';
            }
            $html .= '</div>';
            if ($event['description'] !== '') {
                $html .= '<p class="cui-timeline-desc">' . nl2br(CuiHtml::e($event['description'])) . '</p>';
            }
            $meta = [];
            if ($showActor && $event['actor'] !== '') { $meta[] = $event['actor']; }
            foreach ($event['meta'] as $entry) {
                if (is_string($entry) && trim($entry) !== '') { $meta[] = trim($entry); }
            }
            if ($meta !== []) {
                $html .= '<div class="cui-timeline-meta">';
                foreach ($meta as $entry) { $html .= '<span>' . CuiHtml::e($entry) . '</span>'; }
                $html .= '</div>';
            }
            $html .= '</div></li>';
        }
        $html .= '</ol></div>';
        return $html;
    }

    /** @return array<string,mixed> */
    private static function normalize(array $event, int $index, string $timeFormat = 'H:i'): array
    {
        $at = trim((string) ($event['at'] ?? $event['occurred_at'] ?? $event['created_at'] ?? $event['timeline_at'] ?? $event['time'] ?? ''));
        $ts = $at !== '' ? strtotime($at) : false;
        $datetime = $ts !== false ? date('c', $ts) : '';
        $day = $ts !== false ? date('Y-m-d', $ts) : '';
        $explicitTime = trim((string) ($event['time_label'] ?? ''));
        $timeLabel = $explicitTime !== '' ? $explicitTime : ($ts !== false ? date($timeFormat, $ts) : '');
        $title = trim((string) ($event['title'] ?? $event['what'] ?? $event['message'] ?? $event['action'] ?? ''));
        if ($title === '') { $title = '(未命名事件)'; }
        $description = trim((string) ($event['description'] ?? $event['why'] ?? $event['summary'] ?? $event['detail'] ?? ''));
        $actor = trim((string) ($event['actor'] ?? $event['who'] ?? $event['actor_name'] ?? ''));
        $badge = $event['badge'] ?? $event['type'] ?? $event['event_type'] ?? $event['item_type'] ?? '';
        $badgeTone = 'info';
        if (is_array($badge)) {
            $badgeTone = self::tone((string) ($badge['tone'] ?? 'info'));
            $badge = (string) ($badge['label'] ?? '');
        } else {
            $badge = trim((string) $badge);
        }
        $tone = self::tone((string) ($event['tone'] ?? $event['status_tone'] ?? $event['tone_hint'] ?? 'info'));
        if ($tone === 'info') {
            $statusHint = strtolower((string) ($event['status'] ?? $event['state'] ?? ''));
            $tone = self::tone($statusHint);
        }
        $meta = [];
        $rawMeta = $event['meta'] ?? [];
        if (is_array($rawMeta)) {
            foreach ($rawMeta as $key => $value) {
                if (is_int($key)) {
                    if (is_scalar($value)) { $meta[] = (string) $value; }
                } elseif (is_scalar($value) && trim((string) $value) !== '') {
                    $meta[] = $key . ': ' . (string) $value;
                }
            }
        } elseif (is_string($rawMeta) && trim($rawMeta) !== '') {
            $meta[] = trim($rawMeta);
        }
        $href = trim((string) ($event['href'] ?? $event['url'] ?? ''));
        if ($href !== '' && !str_starts_with($href, '/') && !str_starts_with($href, '#')) { $href = ''; }
        if ($href !== '' && str_starts_with($href, '/')) { $href = Cui::url($href); }
        return [
            'index' => $index,
            'ts' => $ts,
            'datetime' => $datetime,
            'day' => $day,
            'time_label' => $timeLabel,
            'title' => $title,
            'description' => $description,
            'actor' => $actor,
            'badge' => $badge,
            'badge_tone' => $badgeTone,
            'tone' => $tone,
            'meta' => $meta,
            'href' => $href,
            'is_key' => !empty($event['is_key']) || !empty($event['key']),
            'voided' => !empty($event['voided']) || !empty($event['voided_at']),
        ];
    }

    private static function tone(string $raw): string
    {
        $raw = strtolower(trim($raw));
        if ($raw === '') { return 'info'; }
        if (in_array($raw, ['ok', 'done', 'success', 'approved', 'verified', 'completed', 'resolved', 'active', 'listed'], true)) { return 'ok'; }
        if (in_array($raw, ['warn', 'warning', 'pending', 'reviewing', 'blocked', 'attention', 'overdue', 'partial'], true)) { return 'warn'; }
        if (in_array($raw, ['danger', 'error', 'failed', 'rejected', 'urgent', 'critical', 'high', 'refunded', 'expired'], true)) { return 'danger'; }
        if (in_array($raw, ['muted', 'void', 'voided', 'canceled', 'cancelled', 'disabled', 'draft'], true)) { return 'muted'; }
        return 'info';
    }
}
