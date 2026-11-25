<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$failures = [];

function wa_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail, $failures;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
        return;
    }
    $fail++;
    $failures[] = $label . ($detail !== '' ? '：' . $detail : '');
    echo '  FAIL  ' . $label . ($detail !== '' ? '（' . $detail . '）' : '') . PHP_EOL;
}

function wa_near(float $expected, float $actual, float $eps = 1.0e-6): bool
{
    return abs($expected - $actual) <= $eps;
}

/** @param array<string,mixed> $plan */
function wa_alloc_qty(array $plan): float
{
    return array_sum(array_map(static fn (array $row): float => (float) $row['quantity'], $plan['allocations'] ?? []));
}

/** @param array<string,mixed> $plan */
function wa_lot_alloc(array $plan, int $lotId): float
{
    foreach ($plan['allocations'] ?? [] as $row) {
        if ((int) $row['lot_id'] === $lotId) {
            return (float) $row['quantity'];
        }
    }
    return 0.0;
}

/** @param array<string,mixed> $plan */
function wa_lot_usage(array $plan, int $lotId): ?array
{
    foreach ($plan['lots'] ?? [] as $row) {
        if ((int) $row['lot_id'] === $lotId) {
            return $row;
        }
    }
    return null;
}

/** @param array<string,mixed> $plan */
function wa_demand_result(array $plan, int $demandId): ?array
{
    foreach ($plan['demands'] ?? [] as $row) {
        if ((int) $row['demand_id'] === $demandId) {
            return $row;
        }
    }
    return null;
}

/** @param array<string,mixed> $plan */
function wa_shortage_row(array $plan, int $demandId): ?array
{
    foreach ($plan['shortages'] ?? [] as $row) {
        if ((int) $row['demand_id'] === $demandId) {
            return $row;
        }
    }
    return null;
}

/** @param array<string,mixed> $plan */
function wa_transfer(array $plan, string $from, string $to): ?array
{
    foreach ($plan['transfers'] ?? [] as $row) {
        if ($row['from_warehouse'] === $from && $row['to_warehouse'] === $to) {
            return $row;
        }
    }
    return null;
}

/** @param array<int,array<string,mixed>> $fallbacks */
function wa_fallback_types(array $fallbacks): array
{
    return array_map(static fn (array $row): string => (string) $row['type'], $fallbacks);
}

function wa_throws(callable $fn): bool
{
    try {
        $fn();
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
}

/** @return array<string,array<string,mixed>> */
function wa_warehouses(): array
{
    return [
        'WH-SZ' => ['priority' => 1, 'distance_km' => 10, 'transfer_cost_per_unit' => 0.5, 'transfer_flat_fee' => 20],
        'WH-GZ' => ['priority' => 2, 'distance_km' => 120, 'transfer_cost_per_unit' => 0.5, 'transfer_flat_fee' => 20],
    ];
}

$now = '2026-11-25 12:00:00';
$warehouses = wa_warehouses();

echo '多仓库存分配 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------------------
echo '[1] 单仓分配 / 锁定预留 / 守恒' . PHP_EOL;
$plan1 = (new WarehouseAllocator(['now' => $now]))->plan(
    [[
        'id' => 1,
        'project_id' => 7,
        'material_part' => 'TE-170364-1',
        'quantity' => 60,
        'warehouse' => 'WH-SZ',
    ]],
    [[
        'id' => 101,
        'material_part' => 'TE-170364-1',
        'warehouse' => 'WH-SZ',
        'lot_no' => 'L2026-001',
        'quantity' => 100,
        'reserved' => 0,
        'expiry_date' => '2027-06-30',
        'received_at' => '2026-01-05',
        'unit_cost' => 18.5,
    ]],
    $warehouses
);
$allocs1 = $plan1['allocations'] ?? [];
wa_check('单仓分配行', count($allocs1) === 1);
wa_check('单仓分配数量', wa_near(60.0, (float) ($allocs1[0]['quantity'] ?? 0)));
wa_check(
    '锁定预留',
    ($allocs1[0]['status'] ?? '') === 'reserved'
    && ($allocs1[0]['locked'] ?? false) === true
    && ($allocs1[0]['reserved_until'] ?? '') !== null
);
$demand1 = wa_demand_result($plan1, 1);
wa_check(
    '需求整单满足',
    ($demand1['status'] ?? '') === 'fulfilled' && wa_near(0.0, (float) ($demand1['shortage'] ?? -1))
);
wa_check('无仓间调拨', ($plan1['transfers'] ?? []) === []);
wa_check(
    '单仓守恒',
    ($plan1['conservation']['balanced'] ?? false) === true
    && wa_near(60.0, (float) ($plan1['totals']['allocated'] ?? 0))
    && wa_near(0.0, (float) ($plan1['totals']['shortage'] ?? -1))
);
wa_check(
    '只生成计划',
    ($plan1['executed'] ?? true) === false
    && ($plan1['dry_run'] ?? false) === true
    && ($plan1['requires_db_transaction'] ?? false) === true
);

// ---------------------------------------------------------------------------
echo '[2] 多仓拆分 / 目标仓优先 / 调拨建议' . PHP_EOL;
$plan2 = (new WarehouseAllocator(['now' => $now]))->plan(
    [[
        'id' => 2,
        'project_id' => 7,
        'material_part' => 'TE-170364-1',
        'quantity' => 150,
        'warehouse' => 'WH-SZ',
    ]],
    [
        [
            'id' => 201,
            'material_part' => 'TE-170364-1',
            'warehouse' => 'WH-SZ',
            'lot_no' => 'SZ-01',
            'quantity' => 60,
            'reserved' => 0,
            'expiry_date' => '2027-01-31',
        ],
        [
            'id' => 202,
            'material_part' => 'TE-170364-1',
            'warehouse' => 'WH-GZ',
            'lot_no' => 'GZ-01',
            'quantity' => 100,
            'reserved' => 0,
            'expiry_date' => '2026-12-31',
        ],
    ],
    $warehouses
);
$allocs2 = $plan2['allocations'] ?? [];
wa_check('跨仓拆分为两条明细', count($allocs2) === 2);
wa_check(
    '目标仓优先取货',
    (int) ($allocs2[0]['lot_id'] ?? 0) === 201
    && wa_near(60.0, (float) ($allocs2[0]['quantity'] ?? 0))
    && ($allocs2[0]['source'] ?? '') === 'target'
);
wa_check(
    '不足部分跨仓补足',
    (int) ($allocs2[1]['lot_id'] ?? 0) === 202
    && wa_near(90.0, (float) ($allocs2[1]['quantity'] ?? 0))
    && ($allocs2[1]['source'] ?? '') === 'cross_warehouse'
);
$transfer2 = wa_transfer($plan2, 'WH-GZ', 'WH-SZ');
wa_check(
    '生成仓间调拨建议',
    $transfer2 !== null
    && wa_near(90.0, (float) $transfer2['quantity'])
    && ($transfer2['executed'] ?? true) === false
);
wa_check('调拨成本估算', $transfer2 !== null && wa_near(65.0, (float) $transfer2['estimated_cost'], 0.01));
$demand2 = wa_demand_result($plan2, 2);
wa_check(
    '跨仓拆分后无缺口',
    ($plan2['totals']['shortage'] ?? -1) === 0.0
    && ($demand2['status'] ?? '') === 'fulfilled'
);

// ---------------------------------------------------------------------------
echo '[3] 批次有效期 FIFO（先到期先出）' . PHP_EOL;
$plan3 = (new WarehouseAllocator(['now' => $now]))->plan(
    [[
        'id' => 3,
        'project_id' => 7,
        'material_part' => 'GRM188',
        'quantity' => 120,
    ]],
    [
        [
            'id' => 301,
            'material_part' => 'GRM188',
            'warehouse' => 'WH-SZ',
            'lot_no' => 'LATE',
            'quantity' => 40,
            'reserved' => 0,
            'expiry_date' => '2027-06-30',
            'received_at' => '2026-01-01',
        ],
        [
            'id' => 302,
            'material_part' => 'GRM188',
            'warehouse' => 'WH-SZ',
            'lot_no' => 'EARLY',
            'quantity' => 100,
            'reserved' => 0,
            'expiry_date' => '2027-01-31',
            'received_at' => '2026-03-01',
        ],
    ],
    $warehouses
);
$allocs3 = $plan3['allocations'] ?? [];
wa_check(
    '先到期批次先出',
    (int) ($allocs3[0]['lot_id'] ?? 0) === 302
    && wa_near(100.0, (float) ($allocs3[0]['quantity'] ?? 0))
);
wa_check(
    '同策略下拆到次早批次',
    (int) ($allocs3[1]['lot_id'] ?? 0) === 301
    && wa_near(20.0, (float) ($allocs3[1]['quantity'] ?? 0))
);
wa_check('FIFO 总量守恒', wa_near(120.0, wa_alloc_qty($plan3)));

// ---------------------------------------------------------------------------
echo '[4] 收货时间 FIFO（无有效期）' . PHP_EOL;
$plan4 = (new WarehouseAllocator(['now' => $now]))->plan(
    [[
        'id' => 4,
        'project_id' => 7,
        'material_part' => 'ADUM1201',
        'quantity' => 50,
    ]],
    [
        [
            'id' => 401,
            'material_part' => 'ADUM1201',
            'warehouse' => 'WH-SZ',
            'lot_no' => 'OLD',
            'quantity' => 30,
            'reserved' => 0,
            'received_at' => '2026-01-01',
        ],
        [
            'id' => 402,
            'material_part' => 'ADUM1201',
            'warehouse' => 'WH-SZ',
            'lot_no' => 'NEW',
            'quantity' => 100,
            'reserved' => 0,
            'received_at' => '2026-06-01',
        ],
    ],
    $warehouses
);
$allocs4 = $plan4['allocations'] ?? [];
wa_check(
    '最早收货批次先出',
    (int) ($allocs4[0]['lot_id'] ?? 0) === 401
    && wa_near(30.0, (float) ($allocs4[0]['quantity'] ?? 0))
);
wa_check(
    '收货 FIFO 后补足',
    count($allocs4) === 2
    && (int) ($allocs4[1]['lot_id'] ?? 0) === 402
    && wa_near(20.0, (float) ($allocs4[1]['quantity'] ?? 0))
);

// ---------------------------------------------------------------------------
echo '[5] 过期批次跳过' . PHP_EOL;
$plan5 = (new WarehouseAllocator(['now' => $now]))->plan(
    [[
        'id' => 5,
        'project_id' => 7,
        'material_part' => 'EXP-PART',
        'quantity' => 20,
    ]],
    [
        [
            'id' => 501,
            'material_part' => 'EXP-PART',
            'warehouse' => 'WH-SZ',
            'lot_no' => 'EXPIRED',
            'quantity' => 100,
            'reserved' => 0,
            'expiry_date' => '2026-01-01',
        ],
        [
            'id' => 502,
            'material_part' => 'EXP-PART',
            'warehouse' => 'WH-SZ',
            'lot_no' => 'VALID',
            'quantity' => 20,
            'reserved' => 0,
            'expiry_date' => '2027-06-30',
        ],
    ],
    $warehouses
);
wa_check(
    '只分配未过期批次',
    count($plan5['allocations'] ?? []) === 1
    && (int) ($plan5['allocations'][0]['lot_id'] ?? 0) === 502
);
$usage501 = wa_lot_usage($plan5, 501);
wa_check(
    '过期批次标记跳过',
    $usage501 !== null
    && ($usage501['skipped_reason'] ?? '') === 'expired'
    && wa_near(0.0, (float) $usage501['allocated'])
);
wa_check('过期库存不抵扣缺口', wa_near(0.0, (float) ($plan5['totals']['shortage'] ?? -1)));

// ---------------------------------------------------------------------------
echo '[6] 缺料回退：跨仓 + 缺口 + 回退建议' . PHP_EOL;
$plan6 = (new WarehouseAllocator(['now' => $now]))->plan(
    [[
        'id' => 6,
        'project_id' => 7,
        'material_part' => 'SHORT-PART',
        'quantity' => 100,
        'warehouse' => 'WH-SZ',
    ]],
    [[
        'id' => 601,
        'material_part' => 'SHORT-PART',
        'warehouse' => 'WH-GZ',
        'lot_no' => 'GZ-ONLY',
        'quantity' => 80,
        'reserved' => 0,
        'expiry_date' => '2027-01-01',
    ]],
    $warehouses
);
$allocs6 = $plan6['allocations'] ?? [];
wa_check(
    '目标仓无货时回退到其他仓',
    count($allocs6) === 1
    && (int) $allocs6[0]['lot_id'] === 601
    && ($allocs6[0]['source'] ?? '') === 'cross_warehouse'
);
$demand6 = wa_demand_result($plan6, 6);
$shortage6 = wa_shortage_row($plan6, 6);
wa_check(
    '缺口按未满足数量计算',
    $shortage6 !== null
    && wa_near(20.0, (float) $shortage6['shortage'])
    && ($demand6['status'] ?? '') === 'partial'
);
wa_check('缺料仍生成调拨建议', wa_transfer($plan6, 'WH-GZ', 'WH-SZ') !== null);
wa_check(
    '缺料回退建议包含采购',
    $shortage6 !== null
    && in_array('procurement', wa_fallback_types($shortage6['fallbacks']), true)
);
wa_check(
    '部分满足守恒',
    ($plan6['conservation']['checks']['demand_balance'] ?? false) === true
    && wa_near(80.0, (float) ($plan6['totals']['allocated'] ?? 0))
    && wa_near(20.0, (float) ($plan6['totals']['shortage'] ?? 0))
);

// ---------------------------------------------------------------------------
echo '[7] 批次状态过滤（隔离/冻结不参与分配）' . PHP_EOL;
$plan7 = (new WarehouseAllocator(['now' => $now]))->plan(
    [[
        'id' => 7,
        'project_id' => 7,
        'material_part' => 'QC-PART',
        'quantity' => 60,
    ]],
    [
        [
            'id' => 701,
            'material_part' => 'QC-PART',
            'warehouse' => 'WH-GZ',
            'lot_no' => 'QC-HOLD',
            'quantity' => 50,
            'reserved' => 0,
            'status' => 'quarantine',
            'expiry_date' => '2027-01-01',
        ],
        [
            'id' => 702,
            'material_part' => 'QC-PART',
            'warehouse' => 'WH-GZ',
            'lot_no' => 'OK',
            'quantity' => 60,
            'reserved' => 0,
            'expiry_date' => '2027-06-01',
        ],
    ],
    $warehouses
);
wa_check(
    '只分配 available 状态',
    count($plan7['allocations'] ?? []) === 1
    && (int) ($plan7['allocations'][0]['lot_id'] ?? 0) === 702
);
$usage701 = wa_lot_usage($plan7, 701);
wa_check(
    '隔离批次标记跳过',
    $usage701 !== null && ($usage701['skipped_reason'] ?? '') === 'status:quarantine'
);
wa_check('隔离库存不抵扣缺口', wa_near(0.0, (float) ($plan7['totals']['shortage'] ?? -1)));

// ---------------------------------------------------------------------------
echo '[8] 优先级 / 距离策略' . PHP_EOL;
$priorityPlan = (new WarehouseAllocator(['now' => $now, 'strategy' => 'priority']))->plan(
    [[
        'id' => 8,
        'project_id' => 7,
        'material_part' => 'PRIO-PART',
        'quantity' => 50,
    ]],
    [
        [
            'id' => 801,
            'material_part' => 'PRIO-PART',
            'warehouse' => 'WH-FAR',
            'lot_no' => 'FAR',
            'quantity' => 100,
            'reserved' => 0,
            'expiry_date' => '2027-01-01',
        ],
        [
            'id' => 802,
            'material_part' => 'PRIO-PART',
            'warehouse' => 'WH-NEAR',
            'lot_no' => 'NEAR',
            'quantity' => 100,
            'reserved' => 0,
            'expiry_date' => '2027-12-01',
        ],
    ],
    [
        'WH-FAR' => ['priority' => 5, 'distance_km' => 500],
        'WH-NEAR' => ['priority' => 1, 'distance_km' => 10],
    ]
);
wa_check('仓库优先级排序', (int) ($priorityPlan['allocations'][0]['lot_id'] ?? 0) === 802);

$distancePlan = (new WarehouseAllocator(['now' => $now, 'strategy' => 'priority']))->plan(
    [[
        'id' => 81,
        'project_id' => 7,
        'material_part' => 'DIST-PART',
        'quantity' => 50,
    ]],
    [
        [
            'id' => 803,
            'material_part' => 'DIST-PART',
            'warehouse' => 'WH-D1',
            'lot_no' => 'D1',
            'quantity' => 100,
            'reserved' => 0,
        ],
        [
            'id' => 804,
            'material_part' => 'DIST-PART',
            'warehouse' => 'WH-D2',
            'lot_no' => 'D2',
            'quantity' => 100,
            'reserved' => 0,
        ],
    ],
    [
        'WH-D1' => ['priority' => 1, 'distance_km' => 30],
        'WH-D2' => ['priority' => 1, 'distance_km' => 5],
    ]
);
wa_check('同优先级按距离排序', (int) ($distancePlan['allocations'][0]['lot_id'] ?? 0) === 804);

// ---------------------------------------------------------------------------
echo '[9] 可用量优先策略' . PHP_EOL;
$plan9 = (new WarehouseAllocator(['now' => $now, 'strategy' => 'available']))->plan(
    [[
        'id' => 9,
        'project_id' => 7,
        'material_part' => 'BIG-PART',
        'quantity' => 120,
    ]],
    [
        [
            'id' => 901,
            'material_part' => 'BIG-PART',
            'warehouse' => 'WH-A',
            'lot_no' => 'SMALL',
            'quantity' => 30,
            'reserved' => 0,
        ],
        [
            'id' => 902,
            'material_part' => 'BIG-PART',
            'warehouse' => 'WH-B',
            'lot_no' => 'BIG',
            'quantity' => 100,
            'reserved' => 0,
        ],
    ],
    [
        'WH-A' => ['priority' => 1, 'distance_km' => 5],
        'WH-B' => ['priority' => 2, 'distance_km' => 50],
    ]
);
wa_check(
    '先取可用量最大批次',
    (int) ($plan9['allocations'][0]['lot_id'] ?? 0) === 902
    && wa_near(100.0, (float) ($plan9['allocations'][0]['quantity'] ?? 0))
);
wa_check(
    '不足时再取小批次',
    (int) ($plan9['allocations'][1]['lot_id'] ?? 0) === 901
    && wa_near(20.0, (float) ($plan9['allocations'][1]['quantity'] ?? 0))
);

// ---------------------------------------------------------------------------
echo '[10] 不超卖 / 预留占用' . PHP_EOL;
$plan10 = (new WarehouseAllocator(['now' => $now]))->plan(
    [[
        'id' => 10,
        'project_id' => 7,
        'material_part' => 'RESERVED-PART',
        'quantity' => 10,
    ]],
    [[
        'id' => 1001,
        'material_part' => 'RESERVED-PART',
        'warehouse' => 'WH-SZ',
        'lot_no' => 'RESERVED',
        'quantity' => 10,
        'reserved' => 8,
        'expiry_date' => '2027-01-01',
    ]],
    $warehouses
);
wa_check(
    '只分配可用余量',
    count($plan10['allocations'] ?? []) === 1
    && wa_near(2.0, (float) ($plan10['allocations'][0]['quantity'] ?? 0))
);
wa_check('预留占用计入缺口', wa_near(8.0, (float) ($plan10['totals']['shortage'] ?? -1)));
wa_check(
    '不超卖校验通过',
    ($plan10['conservation']['checks']['no_oversell'] ?? false) === true
    && ($plan10['conservation']['checks']['no_negative_stock'] ?? false) === true
);
$usage1001 = wa_lot_usage($plan10, 1001);
wa_check(
    '批次余量账实一致',
    $usage1001 !== null
    && wa_near(2.0, (float) $usage1001['available_before'])
    && wa_near(2.0, (float) $usage1001['allocated'])
    && wa_near(0.0, (float) $usage1001['available_after'])
);

// ---------------------------------------------------------------------------
echo '[11] 超量拒绝 / 缺料回退策略' . PHP_EOL;
$plan11 = (new WarehouseAllocator(['now' => $now]))->plan(
    [[
        'id' => 11,
        'project_id' => 7,
        'material_part' => 'AON-PART',
        'quantity' => 100,
        'allow_partial' => false,
    ]],
    [[
        'id' => 1101,
        'material_part' => 'AON-PART',
        'warehouse' => 'WH-SZ',
        'lot_no' => 'PARTIAL',
        'quantity' => 40,
        'reserved' => 0,
        'expiry_date' => '2027-01-01',
    ]],
    $warehouses
);
$demand11 = wa_demand_result($plan11, 11);
$shortage11 = wa_shortage_row($plan11, 11);
wa_check(
    '整单不满足时不部分占用',
    ($plan11['allocations'] ?? []) === []
    && ($demand11['partial_blocked'] ?? false) === true
);
wa_check(
    '缺口为整单数量',
    $shortage11 !== null
    && wa_near(100.0, (float) $shortage11['shortage'])
    && ($shortage11['reason'] ?? '') === 'partial_not_allowed'
);
wa_check(
    '给出放宽策略回退建议',
    $shortage11 !== null
    && in_array('relax_partial_policy', wa_fallback_types($shortage11['fallbacks']), true)
);
wa_check(
    '整单拒绝仍守恒',
    ($plan11['conservation']['balanced'] ?? false) === true
    && wa_near(0.0, (float) ($plan11['totals']['allocated'] ?? -1))
    && wa_near(100.0, (float) ($plan11['totals']['shortage'] ?? -1))
);
wa_check(
    '未知策略拒绝',
    wa_throws(static fn () => new WarehouseAllocator(['strategy' => 'bogus']))
);
wa_check(
    '重复批次 id 拒绝',
    wa_throws(static function () use ($now): void {
        (new WarehouseAllocator(['now' => $now]))->plan(
            [['id' => 1, 'project_id' => 7, 'material_part' => 'X', 'quantity' => 1]],
            [
                ['id' => 5, 'material_part' => 'X', 'warehouse' => 'WH-SZ', 'quantity' => 1],
                ['id' => 5, 'material_part' => 'X', 'warehouse' => 'WH-SZ', 'quantity' => 1],
            ]
        );
    })
);
wa_check(
    '需求数量非正拒绝',
    wa_throws(static function () use ($now): void {
        (new WarehouseAllocator(['now' => $now]))->plan(
            [['id' => 1, 'project_id' => 7, 'material_part' => 'X', 'quantity' => 0]],
            []
        );
    })
);
wa_check(
    '负库存拒绝',
    wa_throws(static function () use ($now): void {
        (new WarehouseAllocator(['now' => $now]))->plan(
            [['id' => 1, 'project_id' => 7, 'material_part' => 'X', 'quantity' => 1]],
            [['id' => 9, 'material_part' => 'X', 'warehouse' => 'WH-SZ', 'quantity' => -5]]
        );
    })
);
wa_check(
    '非法批次状态拒绝',
    wa_throws(static function () use ($now): void {
        (new WarehouseAllocator(['now' => $now]))->plan(
            [['id' => 1, 'project_id' => 7, 'material_part' => 'X', 'quantity' => 1]],
            [['id' => 9, 'material_part' => 'X', 'warehouse' => 'WH-SZ', 'quantity' => 5, 'status' => 'lost']]
        );
    })
);
wa_check(
    '缺少物料编码拒绝',
    wa_throws(static function () use ($now): void {
        (new WarehouseAllocator(['now' => $now]))->plan(
            [['id' => 1, 'project_id' => 7, 'material_part' => '  ', 'quantity' => 1]],
            []
        );
    })
);

// ---------------------------------------------------------------------------
echo '[12] 多需求竞争 / 按需求日期排序' . PHP_EOL;
$plan12 = (new WarehouseAllocator(['now' => $now]))->plan(
    [
        [
            'id' => 12,
            'project_id' => 7,
            'material_part' => 'COMPETE-PART',
            'quantity' => 60,
            'need_date' => '2026-12-10',
        ],
        [
            'id' => 11,
            'project_id' => 7,
            'material_part' => 'COMPETE-PART',
            'quantity' => 70,
            'need_date' => '2026-12-01',
        ],
    ],
    [[
        'id' => 1201,
        'material_part' => 'COMPETE-PART',
        'warehouse' => 'WH-SZ',
        'lot_no' => 'ONLY',
        'quantity' => 100,
        'reserved' => 0,
        'expiry_date' => '2027-01-01',
    ]],
    $warehouses
);
wa_check('按需求日期优先分配', (int) ($plan12['demands'][0]['demand_id'] ?? 0) === 11);
$compete11 = wa_demand_result($plan12, 11);
$compete12 = wa_demand_result($plan12, 12);
wa_check(
    '先到期需求先满足',
    wa_near(70.0, (float) ($compete11['allocated'] ?? 0))
    && wa_near(30.0, (float) ($compete12['allocated'] ?? 0))
    && wa_near(30.0, (float) ($compete12['shortage'] ?? 0))
);
wa_check(
    '竞争后总量守恒',
    ($plan12['conservation']['balanced'] ?? false) === true
    && wa_near(130.0, (float) ($plan12['totals']['requested'] ?? 0))
    && wa_near(100.0, (float) ($plan12['totals']['allocated'] ?? 0))
    && wa_near(30.0, (float) ($plan12['totals']['shortage'] ?? 0))
);

// ---------------------------------------------------------------------------
echo '[13] 锁定预留 / 幂等键 / 落库映射' . PHP_EOL;
$allocator13 = new WarehouseAllocator(['now' => $now, 'lock_ttl_seconds' => 600]);
$plan13 = $allocator13->plan(
    [[
        'id' => 1,
        'project_id' => 7,
        'material_part' => 'TE-170364-1',
        'quantity' => 60,
        'warehouse' => 'WH-SZ',
    ]],
    [[
        'id' => 101,
        'material_part' => 'TE-170364-1',
        'warehouse' => 'WH-SZ',
        'lot_no' => 'L2026-001',
        'quantity' => 100,
        'reserved' => 0,
        'expiry_date' => '2027-06-30',
    ]],
    $warehouses
);
wa_check(
    '锁定截止时间按 TTL 计算',
    ($plan13['allocations'][0]['reserved_until'] ?? '') === '2026-11-25 12:10:00'
);
wa_check(
    '幂等键稳定可重试',
    ($plan13['allocations'][0]['idempotency_key'] ?? '') === 'ALLOC-1-101'
    && ($plan13['conservation']['checks']['unique_idempotency'] ?? false) === true
);
$allocationRows = $allocator13->allocationRows($plan13);
wa_check(
    'sc_allocation 映射行',
    count($allocationRows) === 1
    && $allocationRows[0]['project_id'] === 7
    && $allocationRows[0]['demand_id'] === 1
    && $allocationRows[0]['lot_id'] === 101
    && wa_near(60.0, (float) $allocationRows[0]['quantity'])
    && $allocationRows[0]['status'] === 'reserved'
    && $allocationRows[0]['idempotency_key'] === 'ALLOC-1-101'
);
$txnRows = $allocator13->reserveTxnRows($plan13);
wa_check(
    'sc_inventory_txn 映射行',
    count($txnRows) === 1
    && $txnRows[0]['txn_type'] === 'reserve'
    && $txnRows[0]['ref_type'] === 'allocation'
    && $txnRows[0]['ref_id'] === '1'
    && $txnRows[0]['idempotency_key'] === 'txn-ALLOC-1-101'
);
$reserveRows = $allocator13->lotReserveRows($plan13);
wa_check(
    'sc_inventory_lot 预留增量与守卫 SQL',
    count($reserveRows) === 1
    && $reserveRows[0]['lot_id'] === 101
    && wa_near(60.0, (float) $reserveRows[0]['reserved_delta'])
    && str_contains((string) $reserveRows[0]['guard_sql'], 'quantity - reserved >= :delta')
);

// ---------------------------------------------------------------------------
echo '[14] 只读边界' . PHP_EOL;
$source = (string) file_get_contents(dirname(__DIR__) . '/app/Data/WarehouseAllocator.php');
wa_check(
    '领域类不访问数据库',
    !str_contains($source, 'PDO')
    && !str_contains($source, '->prepare(')
    && !str_contains($source, '->query(')
    && !str_contains($source, '->exec(')
    && !str_contains($source, 'beginTransaction')
);
wa_check('计划不执行库存变更', ($plan1['executed'] ?? true) === false);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
if ($fail > 0) {
    foreach ($failures as $failure) {
        echo ' - ' . $failure . PHP_EOL;
    }
    exit(1);
}
exit(0);
