<?php
declare(strict_types=1);

/**
 * 物流运单 / 轨迹 / SLA tests（无框架依赖，SQLite 非必需）。
 * 用法：php material/platform/tests/shipment-tracker.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;

function st_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL;
    }
}

function st_same(string $label, mixed $expected, mixed $actual): void
{
    st_check(
        $label,
        $expected === $actual,
        'expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true)
    );
}

function st_throws(string $label, callable $fn, string $expectedClass): void
{
    try {
        $fn();
        st_check($label, false, '未抛异常，期望 ' . $expectedClass);
    } catch (Throwable $e) {
        st_check(
            $label,
            $e instanceof $expectedClass,
            '实际 ' . get_class($e) . ': ' . $e->getMessage()
        );
    }
}

echo '物流运单 / 轨迹 / SLA tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$tz = new DateTimeZone('Asia/Shanghai');
$clock = static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-25 12:00:00', $tz);
$tracker = new ShipmentTracker($clock, [
    'dwell_hours' => 24,
    'exception_dwell_hours' => 12,
    'risk_ratio' => 0.2,
]);

// ---------------------------------------------------------------- 基础档案
echo '[1/8] 承运商与状态机' . PHP_EOL;
$carriers = $tracker->carriers();
st_check('默认承运商 >= 7 且含顺丰', count($carriers) >= 7 && ($carriers['SF']['name'] ?? '') === '顺丰速运');
st_same('运单状态数', 9, count(ShipmentTracker::statuses()));
st_check(
    '终态判定',
    ShipmentTracker::isTerminal('delivered')
        && ShipmentTracker::isTerminal('returned')
        && !ShipmentTracker::isTerminal('in_transit')
);
st_check(
    '非法状态跳转不可用',
    ShipmentTracker::canTransition('in_transit', 'delivered') === false
        && ShipmentTracker::canTransition('in_transit', 'in_transit') === true
);

// ---------------------------------------------------------------- 运单创建/唯一性
echo '[2/8] 运单创建与唯一性' . PHP_EOL;
$ship = $tracker->createShipment([
    'tracking_no' => 'SF1234567890',
    'carrier' => 'SF',
    'order_id' => 'SO-1001',
    'warehouse_id' => 'WH-SH-01',
    'created_at' => '2026-11-20 09:00:00',
    'service_level' => 'standard',
    'recipient' => ['name' => '张三', 'city' => '杭州'],
]);
st_check(
    '创建运单默认承诺 = created + SLA',
    $ship['status'] === 'created'
        && $ship['promised_at'] === '2026-11-22T09:00:00+08:00'
        && $ship['event_count'] === 1
);
st_throws(
    '运单号全局唯一',
    static fn () => $tracker->createShipment(['tracking_no' => 'SF1234567890', 'carrier' => 'JD']),
    DomainException::class
);
st_throws(
    '未注册承运商拒绝',
    static fn () => $tracker->createShipment(['tracking_no' => 'JD9999999999', 'carrier' => 'JDX']),
    InvalidArgumentException::class
);
st_throws(
    '运单号格式非法拒绝',
    static fn () => $tracker->createShipment(['tracking_no' => 'SF1', 'carrier' => 'SF']),
    InvalidArgumentException::class
);
st_throws(
    '承诺时间早于创建拒绝',
    static fn () => $tracker->createShipment([
        'tracking_no' => 'DBY1234567890',
        'carrier' => 'DBY',
        'created_at' => '2026-11-20 10:00:00',
        'promised_at' => '2026-11-20 09:00:00',
    ]),
    InvalidArgumentException::class
);

// ---------------------------------------------------------------- 正常链路
echo '[3/8] 正常链路与时间线' . PHP_EOL;
st_throws(
    '非法跳转 created → delivered',
    static fn () => $tracker->appendEvent('SF1234567890', [
        'status' => 'delivered',
        'occurred_at' => '2026-11-20 10:00:00',
    ]),
    DomainException::class
);
st_throws(
    '轨迹时间倒流拒绝',
    static fn () => $tracker->appendEvent('SF1234567890', [
        'status' => 'picked_up',
        'occurred_at' => '2026-11-20 08:00:00',
    ]),
    InvalidArgumentException::class
);

$tracker->appendEvent('SF1234567890', [
    'status' => 'picked_up',
    'occurred_at' => '2026-11-20 10:00:00',
    'location' => '上海仓',
    'source' => 'warehouse',
]);
$tracker->appendEvent('SF1234567890', [
    'status' => 'in_transit',
    'occurred_at' => '2026-11-20 15:00:00',
    'location' => '上海转运中心',
]);
$tracker->appendEvent('SF1234567890', [
    'status' => 'in_transit',
    'occurred_at' => '2026-11-21 08:00:00',
    'location' => '杭州转运中心',
]);
$tracker->appendEvent('SF1234567890', [
    'status' => 'out_for_delivery',
    'occurred_at' => '2026-11-21 09:00:00',
    'location' => '杭州西湖营业点',
]);
$delivered = $tracker->appendEvent('SF1234567890', [
    'status' => 'delivered',
    'occurred_at' => '2026-11-21 14:00:00',
    'location' => '杭州西湖',
    'description' => '本人签收',
]);
st_check('正常链路签发', $delivered['status'] === 'delivered' && $delivered['event_count'] === 6);

$timeline = $tracker->timeline('SF1234567890');
st_same('时间线事件数', 6, $timeline['event_count']);
st_check(
    '时间线顺序与标签',
    array_column($timeline['events'], 'status')
        === ['created', 'picked_up', 'in_transit', 'in_transit', 'out_for_delivery', 'delivered']
        && array_column($timeline['events'], 'seq') === [1, 2, 3, 4, 5, 6]
        && $timeline['events'][2]['label'] === '运输中'
        && $timeline['events'][5]['label'] === '已签收',
    json_encode(array_column($timeline['events'], 'status'), JSON_UNESCAPED_UNICODE)
);
st_throws(
    '终态运单拒绝追加轨迹',
    static fn () => $tracker->appendEvent('SF1234567890', [
        'status' => 'returned',
        'occurred_at' => '2026-11-22 10:00:00',
        'reason_code' => 'refused',
    ]),
    DomainException::class
);

$sla = $tracker->sla('SF1234567890');
st_check(
    '准时 SLA 口径',
    $sla['sla_status'] === 'met'
        && $sla['on_time'] === true
        && $sla['is_overdue'] === false
        && $sla['delay_minutes'] === 0
        && $sla['basis'] === 'actual'
        && $sla['estimated_delivery_at'] === '2026-11-21T14:00:00+08:00'
        && $sla['anomaly_count'] === 0
);

// ---------------------------------------------------------------- 异常分支
echo '[4/8] 异常 / 超时分支' . PHP_EOL;
$tracker->createShipment([
    'tracking_no' => 'YTO1234567890',
    'carrier' => 'YTO',
    'created_at' => '2026-11-20 08:00:00',
]);
$tracker->appendEvent('YTO1234567890', [
    'status' => 'picked_up',
    'occurred_at' => '2026-11-20 09:00:00',
]);
st_throws(
    '异常事件必须提供原因',
    static fn () => $tracker->appendEvent('YTO1234567890', [
        'status' => 'exception',
        'occurred_at' => '2026-11-21 10:00:00',
    ]),
    InvalidArgumentException::class
);
$exceptionEvent = $tracker->appendEvent('YTO1234567890', [
    'status' => 'exception',
    'occurred_at' => '2026-11-21 10:00:00',
    'location' => '杭州中转',
    'reason_code' => 'damaged',
    'description' => '外包装破损，重新加固',
]);
$tracker->appendEvent('YTO1234567890', [
    'status' => 'in_transit',
    'occurred_at' => '2026-11-22 09:00:00',
    'location' => '杭州中转',
]);
$tracker->appendEvent('YTO1234567890', [
    'status' => 'out_for_delivery',
    'occurred_at' => '2026-11-23 09:00:00',
    'location' => '杭州西湖营业点',
]);
$tracker->appendEvent('YTO1234567890', [
    'status' => 'delivered',
    'occurred_at' => '2026-11-23 18:00:00',
]);
$ytoSla = $tracker->sla('YTO1234567890');
st_check(
    '异常可恢复并签收',
    $exceptionEvent['status'] === 'exception'
        && $exceptionEvent['event']['reason_code'] === 'damaged'
        && $tracker->find('YTO1234567890')['status'] === 'delivered'
);
st_check(
    '超时签收判定 breached',
    $ytoSla['sla_status'] === 'breached'
        && $ytoSla['on_time'] === false
        && $ytoSla['is_overdue'] === true
        && $ytoSla['delay_minutes'] === 600
        && $ytoSla['basis'] === 'actual',
    'delay=' . $ytoSla['delay_minutes']
);

// ---------------------------------------------------------------- 退回分支
echo '[5/8] 退回 / 取消分支' . PHP_EOL;
$tracker->createShipment([
    'tracking_no' => 'YUNDA1234567890',
    'carrier' => 'YUNDA',
    'created_at' => '2026-11-20 08:00:00',
]);
$tracker->appendEvent('YUNDA1234567890', ['status' => 'picked_up', 'occurred_at' => '2026-11-20 09:00:00']);
$tracker->appendEvent('YUNDA1234567890', ['status' => 'in_transit', 'occurred_at' => '2026-11-20 15:00:00']);
st_throws(
    '退回事件必须提供原因',
    static fn () => $tracker->appendEvent('YUNDA1234567890', [
        'status' => 'returned',
        'occurred_at' => '2026-11-21 10:00:00',
    ]),
    InvalidArgumentException::class
);
$returned = $tracker->appendEvent('YUNDA1234567890', [
    'status' => 'returned',
    'occurred_at' => '2026-11-21 10:00:00',
    'location' => '杭州西湖',
    'reason_code' => 'refused',
    'description' => '收件人拒收',
]);
$returnedSla = $tracker->sla('YUNDA1234567890');
st_check(
    '退回终态与 SLA closed',
    $returned['status'] === 'returned'
        && $returnedSla['sla_status'] === 'closed'
        && $returnedSla['on_time'] === null
        && $returnedSla['basis'] === 'none'
        && $returnedSla['estimated_delivery_at'] === null
        && $returnedSla['is_overdue'] === false
);
st_throws(
    '退回后拒绝再追加',
    static fn () => $tracker->appendEvent('YUNDA1234567890', [
        'status' => 'in_transit',
        'occurred_at' => '2026-11-22 09:00:00',
    ]),
    DomainException::class
);

st_throws(
    '退回运单必须引用正向运单',
    static fn () => $tracker->createShipment([
        'tracking_no' => 'SF3333333333',
        'carrier' => 'SF',
        'direction' => 'return',
    ]),
    InvalidArgumentException::class
);
st_throws(
    '退回引用运单必须存在',
    static fn () => $tracker->createShipment([
        'tracking_no' => 'SF3333333333',
        'carrier' => 'SF',
        'direction' => 'return',
        'return_of' => 'NOPE9999999',
    ]),
    InvalidArgumentException::class
);
$returnShip = $tracker->createShipment([
    'tracking_no' => 'SF2222222222',
    'carrier' => 'SF',
    'direction' => 'return',
    'return_of' => 'SF1234567890',
    'created_at' => '2026-11-21 10:00:00',
    'order_id' => 'SO-1001',
]);
st_check(
    '反向运单引用正向运单',
    $returnShip['direction'] === 'return'
        && $returnShip['return_of'] === 'SF1234567890'
        && $returnShip['promised_at'] === '2026-11-23T10:00:00+08:00'
);

$tracker->createShipment([
    'tracking_no' => 'STO1234567890',
    'carrier' => 'STO',
    'created_at' => '2026-11-20 08:00:00',
]);
$cancelled = $tracker->appendEvent('STO1234567890', [
    'status' => 'cancelled',
    'occurred_at' => '2026-11-20 09:00:00',
    'source' => 'manual',
]);
$cancelledSla = $tracker->sla('STO1234567890');
st_check(
    '取消终态不计 SLA',
    $cancelled['status'] === 'cancelled'
        && $cancelledSla['sla_status'] === 'closed'
        && $cancelledSla['on_time'] === null
);

// ---------------------------------------------------------------- SLA 超时与异常停留
echo '[6/8] SLA 超时 / 预计送达 / 异常停留' . PHP_EOL;
$tracker->createShipment([
    'tracking_no' => 'EMS1234567890',
    'carrier' => 'EMS',
    'created_at' => '2026-11-18 09:00:00',
]);
$tracker->appendEvent('EMS1234567890', ['status' => 'picked_up', 'occurred_at' => '2026-11-18 10:00:00']);
$tracker->appendEvent('EMS1234567890', ['status' => 'in_transit', 'occurred_at' => '2026-11-19 08:00:00']);
$emsSla = $tracker->sla('EMS1234567890');
st_check(
    '未签收超时判定',
    $emsSla['sla_status'] === 'breached'
        && $emsSla['is_overdue'] === true
        && $emsSla['projected_delay'] === true
        && $emsSla['delay_minutes'] === 4500,
    'status=' . $emsSla['sla_status'] . ' delay=' . $emsSla['delay_minutes']
);
st_check(
    '预计送达按剩余比例推算',
    $emsSla['basis'] === 'projected'
        && $emsSla['estimated_delivery_at'] === '2026-11-27T12:00:00+08:00'
        && $emsSla['remaining_minutes'] === -4500
        && $emsSla['promised_at'] === '2026-11-22T09:00:00+08:00',
    'estimated=' . var_export($emsSla['estimated_delivery_at'], true)
);
$emsAnomalies = $tracker->anomalies('EMS1234567890');
$emsTypes = array_column($emsAnomalies['items'], 'type');
st_check(
    '长时间无轨迹检测 no_scan',
    in_array('no_scan', $emsTypes, true)
        && $emsAnomalies['items'][count($emsAnomalies['items']) - 1]['hours'] === 148.0,
    json_encode($emsTypes)
);

$tracker->createShipment([
    'tracking_no' => 'ZTO1111111111',
    'carrier' => 'ZTO',
    'created_at' => '2026-11-20 08:00:00',
]);
$tracker->appendEvent('ZTO1111111111', ['status' => 'picked_up', 'occurred_at' => '2026-11-20 09:00:00']);
$tracker->appendEvent('ZTO1111111111', ['status' => 'in_transit', 'occurred_at' => '2026-11-21 09:00:00']);
$tracker->appendEvent('ZTO1111111111', ['status' => 'in_transit', 'occurred_at' => '2026-11-22 20:00:00']);
$ztoAnomalies = $tracker->anomalies('ZTO1111111111');
$ztoTypes = array_column($ztoAnomalies['items'], 'type');
st_check(
    '同状态异常停留检测',
    in_array('same_status_dwell', $ztoTypes, true)
        && $ztoAnomalies['count'] === 2,
    json_encode($ztoTypes)
);

$tracker->createShipment([
    'tracking_no' => 'SF4444444444',
    'carrier' => 'SF',
    'created_at' => '2026-11-20 08:00:00',
]);
$tracker->appendEvent('SF4444444444', ['status' => 'picked_up', 'occurred_at' => '2026-11-20 09:00:00']);
$tracker->appendEvent('SF4444444444', [
    'status' => 'exception',
    'occurred_at' => '2026-11-23 10:00:00',
    'reason_code' => 'sorting_error',
]);
$sfAnomalies = $tracker->anomalies('SF4444444444');
$open = $sfAnomalies['items'][count($sfAnomalies['items']) - 1] ?? [];
st_check(
    '异常未关闭检测 exception_open',
    ($open['type'] ?? '') === 'exception_open'
        && ($open['severity'] ?? '') === 'critical'
        && ($open['hours'] ?? 0) === 50.0,
    json_encode($open, JSON_UNESCAPED_UNICODE)
);

// ---------------------------------------------------------------- 风险窗口 / 多承运商
echo '[7/8] 风险窗口与多承运商汇总' . PHP_EOL;
$tracker->createShipment([
    'tracking_no' => 'JD5555555555',
    'carrier' => 'JD',
    'created_at' => '2026-11-23 12:00:00',
    'promised_at' => '2026-11-25 14:00:00',
]);
$tracker->appendEvent('JD5555555555', ['status' => 'picked_up', 'occurred_at' => '2026-11-23 13:00:00']);
$tracker->appendEvent('JD5555555555', ['status' => 'in_transit', 'occurred_at' => '2026-11-24 08:00:00']);
$jdSla = $tracker->sla('JD5555555555');
st_check(
    '风险窗口 at_risk',
    $jdSla['sla_status'] === 'at_risk'
        && $jdSla['is_overdue'] === false
        && $jdSla['delay_minutes'] === 0,
    'status=' . $jdSla['sla_status']
);

$report = $tracker->report('SF1234567890');
st_check(
    '组合报告结构',
    isset($report['shipment'], $report['timeline'], $report['sla'])
        && $report['timeline']['event_count'] === 6
        && $report['sla']['sla_status'] === 'met'
);

$stats = $tracker->carrierStats();
st_check(
    '多承运商 SLA 汇总',
    isset($stats['SF'], $stats['YTO'], $stats['EMS'])
        && count($stats) >= 5
        && $stats['SF']['total'] >= 2
        && $stats['SF']['delivered'] >= 1
        && $stats['SF']['on_time_rate'] === 1.0
        && $stats['EMS']['overdue_open'] === 1,
    json_encode(array_keys($stats))
);
st_check(
    '准时率只统计已签收',
    $stats['YTO']['delivered'] === 1
        && $stats['YTO']['on_time_rate'] === 0.0
        && $stats['YUNDA']['delivered'] === 0
        && $stats['YUNDA']['on_time_rate'] === null
);

$tracker->registerCarrier('TESTX', ['name' => '测试承运商', 'sla_hours' => 24]);
$custom = $tracker->createShipment([
    'tracking_no' => 'TESTX0000001',
    'carrier' => 'TESTX',
    'created_at' => '2026-11-24 10:00:00',
]);
st_check(
    '自定义承运商注册生效',
    $custom['carrier_name'] === '测试承运商'
        && $custom['promised_at'] === '2026-11-25T10:00:00+08:00'
);

// ---------------------------------------------------------------- 边界校验 / 快照
echo '[8/8] 边界校验与状态快照' . PHP_EOL;
st_throws(
    '未知状态拒绝',
    static fn () => $tracker->appendEvent('DBY1234567890', [
        'status' => 'shipped',
        'occurred_at' => '2026-11-25 12:00:00',
    ]),
    InvalidArgumentException::class
);
st_throws(
    '未来轨迹时间拒绝',
    static fn () => $tracker->appendEvent('DBY1234567890', [
        'status' => 'picked_up',
        'occurred_at' => '2026-11-25 12:10:00',
    ]),
    InvalidArgumentException::class
);
st_throws(
    '事件承运商必须一致',
    static fn () => $tracker->appendEvent('DBY1234567890', [
        'status' => 'picked_up',
        'occurred_at' => '2026-11-25 12:00:00',
        'carrier' => 'SF',
    ]),
    InvalidArgumentException::class
);
st_throws(
    '重复轨迹事件拒绝',
    static function () use ($tracker): void {
        $tracker->createShipment([
            'tracking_no' => 'STO2222222222',
            'carrier' => 'STO',
            'created_at' => '2026-11-20 08:00:00',
        ]);
        $tracker->appendEvent('STO2222222222', ['status' => 'picked_up', 'occurred_at' => '2026-11-20 09:00:00']);
        $event = [
            'status' => 'in_transit',
            'occurred_at' => '2026-11-20 10:00:00',
            'location' => '上海转运中心',
        ];
        $tracker->appendEvent('STO2222222222', $event);
        $tracker->appendEvent('STO2222222222', $event);
    },
    DomainException::class
);
st_throws(
    '不可重复的状态拒绝同状态事件',
    static function () use ($tracker): void {
        $tracker->createShipment([
            'tracking_no' => 'STO3333333333',
            'carrier' => 'STO',
            'created_at' => '2026-11-20 08:00:00',
        ]);
        $tracker->appendEvent('STO3333333333', [
            'status' => 'created',
            'occurred_at' => '2026-11-20 09:00:00',
        ]);
    },
    DomainException::class
);

$state = $tracker->exportState();
$clone = new ShipmentTracker($clock);
$clone->importState($state);
$cloneTimeline = $clone->timeline('SF1234567890');
st_check(
    '纯数组快照可迁移',
    $clone->find('SF1234567890')['status'] === 'delivered'
        && $cloneTimeline['event_count'] === 6
        && $clone->find('TESTX0000001')['carrier_name'] === '测试承运商'
);
st_check(
    '异常停留不影响终态运单 SLA',
    $tracker->sla('YTO1234567890')['on_time'] === false
        && $tracker->sla('YTO1234567890')['delay_minutes'] === 600
);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
