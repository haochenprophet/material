<?php
declare(strict_types=1);

/**
 * 交易闭环编排：把订单状态、Trace、物流事件映射为统一的六个阶段。
 * 纯数组领域服务，不直接访问数据库；页面/服务负责传入各阶段事实。
 */
final class TradeClosedLoopService
{
    public const STAGES = [
        'deal' => ['label' => '交易达成', 'desc' => '需求确认、报价、下单'],
        'material_trace' => ['label' => '物料追溯', 'desc' => '物料来源、BOM、批次'],
        'logistics' => ['label' => '物流追踪', 'desc' => '发货、运输、签收'],
        'quality' => ['label' => '品质检验', 'desc' => 'AQL、抽检、放行'],
        'close' => ['label' => '交易关闭', 'desc' => '收货、结算、关闭'],
        'aftersales' => ['label' => '售后服务', 'desc' => '退换、维修、客诉'],
    ];

    /**
     * @param array<int,array<string,mixed>> $shipmentEvents
     * @return array<int,array<string,mixed>>
     */
    public static function stages(string $orderStatus, array $shipmentEvents = [], bool $hasMaterialTrace = false, bool $hasAfterSales = false): array
    {
        $status = strtolower(trim($orderStatus));
        $isCancelled = in_array($status, ['cancelled', 'canceled', '已取消', '关闭'], true);
        $isPaid = self::matches($status, ['paid', 'shipped', 'received', 'completed', '已支付', '已发货', '已收货', '已结算', '已完成']);
        $isShipped = self::matches($status, ['shipped', 'received', 'completed', '已发货', '已收货', '已结算', '已完成']);
        $isReceived = self::matches($status, ['received', 'completed', '已收货', '已结算', '已完成']);
        $isClosed = self::matches($status, ['completed', 'cancelled', 'canceled', '已完成', '已关闭', '已取消']);
        $delivered = false;
        foreach ($shipmentEvents as $event) {
            $eventStatus = strtolower((string) ($event['status'] ?? ''));
            if (in_array($eventStatus, ['delivered', 'signed', '已签收'], true)) { $delivered = true; }
        }
        $out = [];
        foreach (self::STAGES as $key => $meta) {
            $state = 'pending';
            $note = $meta['desc'];
            if ($key === 'deal') {
                $state = $isCancelled ? 'closed' : ($isPaid ? 'done' : 'current');
                $note = $isCancelled ? '订单已取消' : ($isPaid ? '订单已确认并支付' : '待确认 / 待支付');
            } elseif ($key === 'material_trace') {
                $state = $isCancelled ? 'closed' : ($hasMaterialTrace ? 'done' : ($isPaid ? 'current' : 'pending'));
                $note = $hasMaterialTrace ? '已建立物料追溯记录' : '待补物料 / BOM / 批次追溯';
            } elseif ($key === 'logistics') {
                $state = $isCancelled ? 'closed' : ($delivered ? 'done' : ($isShipped ? 'current' : 'pending'));
                $note = $delivered ? '物流已签收' : ($isShipped ? '运输中，等待签收' : '待发货');
            } elseif ($key === 'quality') {
                $state = $isCancelled ? 'closed' : ($isShipped || $isReceived ? 'done' : ($isPaid ? 'current' : 'pending'));
                $note = $isReceived ? '已完成检验/放行' : ($isShipped ? '发货前检验完成' : '待执行 AQL / 抽检');
            } elseif ($key === 'close') {
                $state = $isCancelled ? 'closed' : ($isClosed ? 'done' : ($isReceived ? 'current' : 'pending'));
                $note = $isCancelled ? '交易已取消' : ($isClosed ? '交易已关闭' : '待收货 / 结算 / 关闭');
            } elseif ($key === 'aftersales') {
                $state = $hasAfterSales ? 'current' : ($isClosed ? 'done' : 'pending');
                $note = $hasAfterSales ? '存在处理中售后' : '未发起售后；可随时申请';
            }
            $out[] = ['key' => $key, 'label' => $meta['label'], 'desc' => $note, 'state' => $state];
        }
        return $out;
    }

    /** @return array{key:string,label:string} */
    public static function nextAction(string $orderStatus): array
    {
        $status = strtolower(trim($orderStatus));
        if (in_array($status, ['pending_payment', 'pending_confirm', '待支付', '待确认'], true)) {
            return ['key' => 'pay', 'label' => '完成支付'];
        }
        if (in_array($status, ['paid', '已支付'], true)) {
            return ['key' => 'ship', 'label' => '安排发货'];
        }
        if (in_array($status, ['shipped', '已发货'], true)) {
            return ['key' => 'receive', 'label' => '确认收货'];
        }
        if (in_array($status, ['received', '已收货'], true)) {
            return ['key' => 'settle', 'label' => '结算并关闭'];
        }
        return ['key' => 'aftersales', 'label' => '查看售后与复购'];
    }

    /** @param array<int,string> $needles */
    private static function matches(string $status, array $needles): bool
    {
        foreach ($needles as $needle) {
            if ($status === strtolower($needle)) { return true; }
        }
        return false;
    }
}
