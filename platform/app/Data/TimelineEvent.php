<?php
declare(strict_types=1);

/**
 * 将各模块事件行适配成 CuiTimeline 的统一事件结构。
 * 只做字段映射，不连接数据库、不改变业务数据。
 */
final class TimelineEvent
{
    /** @param array<string,mixed> $event */
    public static function make(array $event): array
    {
        return $event;
    }

    /** @param array<string,mixed> $row */
    public static function fromIssueTrace(array $row): array
    {
        $status = (string) ($row['status'] ?? 'todo');
        $statusLabels = class_exists('PdoIssueRepository') ? PdoIssueRepository::TRACE_STATUSES : [];
        $typeLabels = class_exists('PdoIssueRepository') ? PdoIssueRepository::TRACE_TYPES : [];
        $stageLabels = class_exists('PdoIssueRepository') ? PdoIssueRepository::TRACE_STAGES : [];
        $level = (string) ($row['trace_level'] ?? '');
        $why = trim((string) ($row['why_do'] ?? ''));
        $how = trim((string) ($row['how_do'] ?? ''));
        $remark = trim((string) ($row['remark'] ?? ''));
        $description = RichText::plainText($why);
        $meta = [];
        $type = (string) ($row['item_type'] ?? 'other');
        if (isset($typeLabels[$type])) { $meta[] = (string) $typeLabels[$type]; }
        if (isset($stageLabels[(string) ($row['stage'] ?? '')])) { $meta[] = '阶段 ' . (string) $stageLabels[(string) $row['stage']]; }
        if ($level !== '') { $meta[] = $level; }
        if ((string) ($row['who_leading'] ?? '') !== '') { $meta[] = '负责 ' . (string) $row['who_leading']; }
        if ((string) ($row['when_target'] ?? '') !== '') { $meta[] = '目标 ' . (string) $row['when_target']; }
        if ($how !== '') { $meta[] = 'How: ' . RichText::plainText($how); }
        if ($remark !== '') { $meta[] = '备注: ' . RichText::plainText($remark); }
        return [
            'id' => 'issue-trace-' . (string) ($row['id'] ?? ''),
            'at' => (string) ($row['timeline_at'] ?? $row['created_at'] ?? ''),
            'title' => (string) ($row['what_item'] ?? '追踪项'),
            'description' => $description,
            'actor' => '',
            'type' => $statusLabels[$status] ?? $status,
            'status' => $status,
            'tone' => self::toneForStatus($status),
            'is_key' => !empty($row['is_key']),
            'voided' => !empty($row['voided_at']) || $status === 'void',
            'meta' => $meta,
        ];
    }

    /** @param array<string,mixed> $row */
    public static function fromTaskTrace(array $row): array
    {
        $type = (string) ($row['entry_type'] ?? 'note');
        $typeLabels = ['note' => '进展', 'update' => '任务更新', 'status' => '状态变更', 'progress' => '进展更新', 'assignment' => '归属变更', 'evidence' => '证据'];
        $meta = [];
        $from = trim((string) ($row['status_from'] ?? ''));
        $to = trim((string) ($row['status_to'] ?? ''));
        if ($from !== '' || $to !== '') { $meta[] = trim($from . ' → ' . $to); }
        $pf = $row['progress_from'] ?? null;
        $pt = $row['progress_to'] ?? null;
        if ($pf !== null || $pt !== null) { $meta[] = '进展 ' . ($pf !== null ? (int) $pf : '?') . '% → ' . ($pt !== null ? (int) $pt : '?') . '%'; }
        return [
            'id' => 'task-trace-' . (string) ($row['id'] ?? ''),
            'at' => (string) ($row['created_at'] ?? ''),
            'title' => $typeLabels[$type] ?? $type,
            'description' => RichText::plainText((string) ($row['body'] ?? '')),
            'actor' => (string) ($row['actor_name'] ?? ''),
            'type' => $typeLabels[$type] ?? $type,
            'tone' => in_array($type, ['status'], true) ? 'warn' : 'info',
            'meta' => $meta,
        ];
    }

    /** @param array<string,mixed> $row */
    public static function fromLifecycle(array $row): array
    {
        $type = (string) ($row['event_type'] ?? $row['type'] ?? '');
        $meta = [];
        $amount = trim((string) ($row['amount_display'] ?? ''));
        if ($amount !== '') { $meta[] = $amount; }
        foreach ((array) ($row['meta'] ?? []) as $entry) {
            if (is_scalar($entry) && trim((string) $entry) !== '') { $meta[] = trim((string) $entry); }
        }
        $title = (string) ($row['message'] ?? $row['event'] ?? '');
        if ($title === '') { $title = $type !== '' ? $type : '事件'; }
        return [
            'id' => (string) ($row['id'] ?? ''),
            'at' => (string) ($row['occurred_at'] ?? $row['created_at'] ?? ''),
            'title' => $title,
            'description' => trim((string) ($row['detail'] ?? $row['description'] ?? '')),
            'actor' => (string) ($row['actor'] ?? $row['actor_role'] ?? ''),
            'type' => $type,
            'tone' => self::toneForStatus($type),
            'meta' => $meta,
        ];
    }

    /** @param array<string,mixed> $row */
    public static function fromComment(array $row, int $depth = 0): array
    {
        $userId = (int) ($row['user_id'] ?? 0);
        $id = (int) ($row['id'] ?? 0);
        return [
            'id' => 'comment-' . $id,
            'at' => (string) ($row['created_at'] ?? ''),
            'title' => $depth > 0 ? '回复 · 用户 #' . $userId : '评论 · 用户 #' . $userId,
            'description' => (string) ($row['body'] ?? ''),
            'actor' => $depth > 0 ? '回复' : '评论',
            'type' => $depth > 0 ? '回复' : '评论',
            'tone' => 'info',
            'href' => '#comment-' . $id,
            'meta' => $depth > 0 ? ['层级 ' . $depth] : [],
        ];
    }

    /** @param array<string,mixed> $row */
    public static function fromInventoryTransaction(array $row): array
    {
        $type = (string) ($row['txn_type'] ?? '');
        $labels = ['receive' => '收货入库', 'reserve' => '预留', 'issue' => '生产领料', 'return' => '生产退料', 'adjust' => '库存调整'];
        $tones = ['receive' => 'ok', 'reserve' => 'warn', 'issue' => 'info', 'return' => 'muted', 'adjust' => 'warn'];
        $part = (string) ($row['material_part'] ?? '');
        $qty = (float) ($row['quantity'] ?? 0);
        return [
            'id' => 'inventory-txn-' . (string) ($row['id'] ?? ''),
            'at' => (string) ($row['created_at'] ?? ''),
            'title' => ($labels[$type] ?? ($type !== '' ? $type : '库存变动')) . ($part !== '' ? ' · ' . $part : ''),
            'description' => trim((string) ($row['note'] ?? '')),
            'actor' => (string) ($row['ref_type'] ?? ''),
            'type' => $labels[$type] ?? $type,
            'tone' => $tones[$type] ?? 'info',
            'meta' => array_values(array_filter([$qty > 0 ? '数量 ' . rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.') : '', (string) ($row['lot_no'] ?? '') !== '' ? '批次 ' . (string) $row['lot_no'] : '', (string) ($row['warehouse'] ?? '')])),
        ];
    }

    /** @param array<string,mixed> $row */
    public static function fromProjectEvent(array $row): array
    {
        $status = (string) ($row['status'] ?? '');
        $type = (string) ($row['event_type'] ?? '');
        return [
            'id' => 'project-event-' . (string) ($row['id'] ?? ''),
            'at' => (string) ($row['event_at'] ?? $row['created_at'] ?? ''),
            'title' => (string) ($row['title'] ?? '项目事件'),
            'description' => trim((string) ($row['detail'] ?? $row['note'] ?? '')),
            'actor' => (string) ($row['actor'] ?? ''),
            'type' => $type,
            'tone' => self::toneForStatus($status !== '' ? $status : $type),
            'meta' => $type !== '' ? [$type] : [],
        ];
    }

    /** @param array<string,mixed> $row */
    public static function fromShipment(array $row): array
    {
        $status = (string) ($row['status'] ?? '');
        $note = trim((string) ($row['note'] ?? ''));
        return [
            'id' => 'shipment-' . (string) ($row['id'] ?? ''),
            'at' => (string) ($row['occurred_at'] ?? ''),
            'title' => $note !== '' ? $note : ($status !== '' ? $status : '物流事件'),
            'description' => $note !== '' && $status !== '' ? $status : '',
            'actor' => (string) ($row['source'] ?? ''),
            'type' => $status,
            'tone' => self::toneForStatus($status),
            'meta' => $note !== '' && $status !== '' ? [$status] : [],
        ];
    }

    /** @param array<string,mixed> $row */
    public static function fromAudit(array $row): array
    {
        $action = (string) ($row['action'] ?? $row['event_type'] ?? $row['type'] ?? '');
        $title = (string) ($row['summary'] ?? $row['message'] ?? '');
        if ($title === '') { $title = $action !== '' ? $action : '审计事件'; }
        return [
            'id' => (string) ($row['id'] ?? ''),
            'at' => (string) ($row['created_at'] ?? $row['occurred_at'] ?? ''),
            'title' => $title,
            'description' => trim((string) ($row['detail'] ?? '')),
            'actor' => (string) ($row['actor'] ?? $row['operator'] ?? ''),
            'type' => $action,
            'tone' => self::toneForStatus($row['status'] ?? $action),
            'meta' => [],
        ];
    }

    private static function toneForStatus(mixed $status): string
    {
        $s = strtolower(trim((string) $status));
        if (in_array($s, ['done', 'ok', 'success', 'approved', 'verified', 'completed', 'resolved', 'active', 'paid', 'received', 'delivered', 'signed'], true)) { return 'ok'; }
        if (in_array($s, ['blocked', 'warn', 'warning', 'pending', 'reviewing', 'pending_review', 'overdue', 'pending_payment'], true)) { return 'warn'; }
        if (in_array($s, ['error', 'failed', 'rejected', 'refunded', 'expired', 'cancelled', 'canceled'], true)) { return 'danger'; }
        if (in_array($s, ['void', 'voided', 'draft', 'muted', 'disabled'], true)) { return 'muted'; }
        return 'info';
    }
}
