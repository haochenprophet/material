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
        $searchable = (bool) ($options['searchable'] ?? false);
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

        if ($searchable) {
            $html .= '<div class="cui-timeline-toolbar" role="group" aria-label="timeline">';
            $html .= '<input type="search" class="input cui-timeline-search" data-cui-timeline-search placeholder="搜索" aria-label="Search timeline">';
            $html .= '<div class="cui-timeline-filters" role="group" aria-label="Filter timeline">';
            $toneFilters = [
                '' => ['label' => '全部', 'hint' => '显示全部时间线事件'],
                'ok' => ['label' => '已完成', 'hint' => '只看已完成或成功事件'],
                'warn' => ['label' => '待处理', 'hint' => '只看待处理、阻塞或风险事件'],
                'danger' => ['label' => '异常', 'hint' => '只看失败、异常或紧急事件'],
                'info' => ['label' => '信息', 'hint' => '只看一般信息事件'],
                'muted' => ['label' => '已取消', 'hint' => '只看已取消或已停用事件'],
            ];
            foreach ($toneFilters as $toneKey => $toneMeta) {
                $html .= '<button type="button" class="cui-timeline-filter' . ($toneKey === '' ? ' is-active' : '') . '" data-cui-timeline-tone="' . CuiHtml::e($toneKey) . '" aria-pressed="' . ($toneKey === '' ? 'true' : 'false') . '" aria-label="' . CuiHtml::e($toneMeta['hint']) . '" title="' . CuiHtml::e($toneMeta['hint']) . '">' . CuiHtml::e($toneMeta['label']) . '</button>';
            }
            $html .= '</div><span class="cui-timeline-visible" data-cui-timeline-count aria-live="polite" aria-atomic="true">' . count($normalized) . '</span>';
            $html .= '<div class="cui-timeline-empty cui-timeline-no-results" data-cui-timeline-no-results hidden>' . CuiHtml::e($emptyText) . '</div>';
            $html .= '</div>';
        }

        $html .= '<ol class="cui-timeline" aria-label="' . CuiHtml::e($label) . '">';
        $lastDay = '';
        $lastIndex = count($normalized) - 1;
        foreach ($normalized as $i => $event) {
            $day = $event['day'];
            if ($groupByDay && $day !== '' && $day !== $lastDay) {
                $lastDay = $day;
                $html .= '<li class="cui-timeline-day" role="presentation" data-cui-timeline-day="' . CuiHtml::e($day) . '"><span>' . CuiHtml::e($day) . '</span></li>';
            }
            $itemClasses = ['cui-timeline-item', 'is-' . $event['tone']];
            if ($event['is_key']) { $itemClasses[] = 'is-key'; }
            if ($event['voided']) { $itemClasses[] = 'is-void'; }
            if ($i === $lastIndex) { $itemClasses[] = 'is-last'; }
            $searchText = mb_strtolower(trim(implode(' ', array_filter([$event['title'], $event['description'], $event['actor'], $event['badge'], implode(' ', $event['meta'])]))));
            $html .= '<li class="' . CuiHtml::e(implode(' ', $itemClasses)) . '" data-cui-timeline-item data-cui-timeline-tone="' . CuiHtml::e($event['tone']) . '" data-cui-timeline-day="' . CuiHtml::e($day) . '" data-cui-timeline-text="' . CuiHtml::e($searchText) . '">';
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
        $html .= '</ol>';
        if ($searchable) {
            $nonce = CuiHtml::e(Cui::cspNonce());
            $html .= '<script nonce="' . $nonce . '">(function(){var s=document.currentScript;if(!s)return;var r=s.closest(".cui-timeline-shell");if(!r)return;var q=r.querySelector("[data-cui-timeline-search]");var b=r.querySelectorAll("[data-cui-timeline-tone]");var c=r.querySelector("[data-cui-timeline-count]");var e=r.querySelector("[data-cui-timeline-no-results]");var its=r.querySelectorAll("[data-cui-timeline-item]");var days=r.querySelectorAll("[data-cui-timeline-day]");var tone="";function apply(){var v=q?q.value.trim().toLowerCase():"";var shown=0;var last="";for(var i=0;i<its.length;i++){var it=its[i];var ok=(!tone||it.getAttribute("data-cui-timeline-tone")===tone)&&(!v||(it.getAttribute("data-cui-timeline-text")||"").indexOf(v)>=0);it.hidden=!ok;if(ok){shown++;var d=it.getAttribute("data-cui-timeline-day")||"";if(d&&d!==last){last=d;for(var j=0;j<days.length;j++){if(days[j].getAttribute("data-cui-timeline-day")===d){days[j].hidden=false;break;}}}}}for(var k=0;k<days.length;k++){var dd=days[k].getAttribute("data-cui-timeline-day");var keep=false;for(var m=0;m<its.length;m++){if(!its[m].hidden&&its[m].getAttribute("data-cui-timeline-day")===dd){keep=true;break;}}days[k].hidden=!keep;}if(c)c.textContent=String(shown);if(e)e.hidden=shown!==0;}if(q)q.addEventListener("input",apply);for(var n=0;n<b.length;n++){b[n].addEventListener("click",function(){for(var x=0;x<b.length;x++){b[x].classList.remove("is-active");b[x].setAttribute("aria-pressed","false");}this.classList.add("is-active");this.setAttribute("aria-pressed","true");tone=this.getAttribute("data-cui-timeline-tone")||"";apply();});}apply();})();</script>';
        }
        $html .= '</div>';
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
