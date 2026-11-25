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

function iv_check(string $label, bool $ok, string $detail = ''): void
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

function iv_near(float $expected, float $actual, float $eps = 1.0e-6): bool
{
    return abs($expected - $actual) <= $eps;
}

/** @param array<string,mixed> $result */
function iv_total(array $result, string $key): float
{
    return (float) ($result['totals'][$key] ?? NAN);
}

/** @param array<string,mixed> $result */
function iv_conservation(array $result, string $key): bool
{
    return ($result['conservation']['checks'][$key] ?? false) === true;
}

/** @param array<string,mixed> $result */
function iv_detail(array $result, int $txnId): ?array
{
    foreach ($result['details'] ?? [] as $detail) {
        if ((int) $detail['txn_id'] === $txnId) {
            return $detail;
        }
    }
    return null;
}

/** @param array<string,mixed> $result */
function iv_material(array $result, string $materialPart): ?array
{
    foreach ($result['materials'] ?? [] as $row) {
        if ($row['material_part'] === $materialPart) {
            return $row;
        }
    }
    return null;
}

/** @param array<string,mixed> $result */
function iv_transfer(array $result, string $transferId): ?array
{
    foreach ($result['transfers'] ?? [] as $row) {
        if ($row['transfer_id'] === $transferId) {
            return $row;
        }
    }
    return null;
}

function iv_throws(callable $fn, string $class): bool
{
    try {
        $fn();
        return false;
    } catch (Throwable $e) {
        return $e instanceof $class;
    }
}

/** @return array<int,array<string,mixed>> */
function iv_lot_balance(string $part, string $warehouse, int $id, string $lotNo, float $quantity, float $unitCost): array
{
    return [
        'id' => $id,
        'material_part' => $part,
        'warehouse' => $warehouse,
        'lot_no' => $lotNo,
        'quantity' => $quantity,
        'unit_cost' => $unitCost,
    ];
}

$now = '2026-11-25 12:00:00';
$fifo = new InventoryValuation(['method' => 'fifo', 'now' => $now]);
$avg = new InventoryValuation(['method' => 'moving_average', 'now' => $now]);

echo '库存计价（FIFO / 移动加权平均）tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------------------
echo '[1] FIFO 基础：入库 → 跨成本层出库 → COGS / 期末' . PHP_EOL;
$fifo1 = $fifo->value(
    [iv_lot_balance('TE-170364-1', 'WH-SZ', 101, 'L-0101', 100, 10.00) + ['received_at' => '2026-01-01']],
    [
        [
            'id' => 1001,
            'type' => 'receive',
            'material_part' => 'TE-170364-1',
            'warehouse' => 'WH-SZ',
            'lot_id' => 102,
            'lot_no' => 'L-0102',
            'quantity' => 100,
            'unit_cost' => 12.00,
            'occurred_at' => '2026-02-01',
        ],
        [
            'id' => 1002,
            'type' => 'issue',
            'material_part' => 'TE-170364-1',
            'warehouse' => 'WH-SZ',
            'quantity' => 150,
        ],
    ]
);
iv_check(
    'FIFO 期初数量 / 金额',
    iv_near(100.0, iv_total($fifo1, 'opening_qty')) && iv_near(1000.0, iv_total($fifo1, 'opening_value'))
);
iv_check(
    'FIFO 入库成本',
    iv_near(100.0, iv_total($fifo1, 'received_qty')) && iv_near(1200.0, iv_total($fifo1, 'received_value'))
);
iv_check('FIFO 出库数量', iv_near(150.0, iv_total($fifo1, 'issued_qty')));
iv_check('FIFO COGS = 100×10 + 50×12', iv_near(1600.0, iv_total($fifo1, 'cogs')));
$issue1 = iv_detail($fifo1, 1002);
iv_check(
    'FIFO 成本层拆分',
    $issue1 !== null
    && count($issue1['cost_layers']) === 2
    && iv_near(100.0, (float) $issue1['cost_layers'][0]['quantity'])
    && (int) $issue1['cost_layers'][0]['lot_id'] === 101
    && iv_near(50.0, (float) $issue1['cost_layers'][1]['quantity'])
    && (int) $issue1['cost_layers'][1]['lot_id'] === 102
);
iv_check(
    'FIFO 出库单位成本',
    $issue1 !== null
    && iv_near(10.6667, (float) $issue1['unit_cost'], 1.0e-4)
    && ($issue1['cost_basis'] ?? '') === 'fifo_layer'
);
iv_check(
    'FIFO 期末数量 / 金额 / 单位成本',
    iv_near(50.0, iv_total($fifo1, 'ending_qty'))
    && iv_near(600.0, iv_total($fifo1, 'ending_value'))
    && iv_near(12.0, iv_total($fifo1, 'ending_unit_cost'))
);
iv_check(
    'FIFO 成本守恒',
    ($fifo1['conservation']['balanced'] ?? false) === true
    && iv_conservation($fifo1, 'value_balance')
    && iv_conservation($fifo1, 'fifo_layer_value_reconcile')
);
$material1 = iv_material($fifo1, 'TE-170364-1');
iv_check(
    '物料汇总 COGS / 期末',
    $material1 !== null
    && iv_near(1600.0, (float) $material1['cogs'])
    && iv_near(600.0, (float) $material1['ending_value'])
);
iv_check('结果声明只读 / 未执行', ($fifo1['read_only'] ?? false) === true && ($fifo1['executed'] ?? true) === false);

// ---------------------------------------------------------------------------
echo '[2] FIFO 退货入库：引用原出库成本' . PHP_EOL;
$fifo2 = $fifo->value(
    [iv_lot_balance('STM32F103', 'WH-SZ', 201, 'L-0201', 100, 10.0) + ['received_at' => '2026-01-05']],
    [
        [
            'id' => 2001,
            'type' => 'issue',
            'material_part' => 'STM32F103',
            'warehouse' => 'WH-SZ',
            'quantity' => 80,
        ],
        [
            'id' => 2002,
            'type' => 'return',
            'material_part' => 'STM32F103',
            'warehouse' => 'WH-SZ',
            'quantity' => 30,
            'ref_txn_id' => 2001,
            'lot_id' => 202,
            'lot_no' => 'RET-0202',
        ],
        [
            'id' => 2003,
            'type' => 'issue',
            'material_part' => 'STM32F103',
            'warehouse' => 'WH-SZ',
            'quantity' => 20,
        ],
    ]
);
$return2 = iv_detail($fifo2, 2002);
iv_check(
    '退货成本依据 = 引用出库',
    $return2 !== null
    && ($return2['cost_basis'] ?? '') === 'referenced_issue'
    && iv_near(10.0, (float) $return2['unit_cost'])
);
iv_check('退货入库金额', $return2 !== null && iv_near(300.0, (float) $return2['amount']));
iv_check('退货后再次出库成本', iv_near(200.0, (float) (iv_detail($fifo2, 2003)['amount'] ?? -1)));
iv_check(
    '退货场景期末 / 守恒',
    iv_near(30.0, iv_total($fifo2, 'ending_qty'))
    && iv_near(300.0, iv_total($fifo2, 'ending_value'))
    && iv_near(1000.0, iv_total($fifo2, 'cogs'))
    && ($fifo2['conservation']['balanced'] ?? false) === true
);

// ---------------------------------------------------------------------------
echo '[3] FIFO 采购退货出库（return_out）' . PHP_EOL;
$fifo3 = $fifo->value(
    [
        iv_lot_balance('GRM188', 'WH-SZ', 301, 'L-0301', 100, 10.0) + ['received_at' => '2026-01-01'],
        iv_lot_balance('GRM188', 'WH-SZ', 302, 'L-0302', 100, 12.0) + ['received_at' => '2026-02-01'],
    ],
    [[
        'id' => 3001,
        'type' => 'return_out',
        'material_part' => 'GRM188',
        'warehouse' => 'WH-SZ',
        'quantity' => 100,
    ]]
);
$returnOut3 = iv_detail($fifo3, 3001);
iv_check(
    '采购退货按 FIFO 成本出账',
    $returnOut3 !== null
    && iv_near(1000.0, (float) $returnOut3['amount'])
    && iv_near(10.0, (float) $returnOut3['unit_cost'])
);
iv_check('采购退货不计入 COGS', iv_near(0.0, iv_total($fifo3, 'cogs')));
iv_check(
    '采购退货后期末 / 守恒',
    iv_near(100.0, iv_total($fifo3, 'ending_qty'))
    && iv_near(1200.0, iv_total($fifo3, 'ending_value'))
    && iv_near(1000.0, iv_total($fifo3, 'return_out_value'))
    && ($fifo3['conservation']['balanced'] ?? false) === true
);

// ---------------------------------------------------------------------------
echo '[4] 移动加权平均：两次入库 + 一次出库' . PHP_EOL;
$avg1 = $avg->value(
    [],
    [
        [
            'id' => 4001,
            'type' => 'receive',
            'material_part' => 'ADUM1201',
            'warehouse' => 'WH-SZ',
            'quantity' => 100,
            'unit_cost' => 10.0,
        ],
        [
            'id' => 4002,
            'type' => 'receive',
            'material_part' => 'ADUM1201',
            'warehouse' => 'WH-SZ',
            'quantity' => 100,
            'unit_cost' => 12.0,
        ],
        [
            'id' => 4003,
            'type' => 'issue',
            'material_part' => 'ADUM1201',
            'warehouse' => 'WH-SZ',
            'quantity' => 50,
        ],
    ]
);
$issue4 = iv_detail($avg1, 4003);
iv_check(
    '移动平均出库单价 = 11',
    $issue4 !== null
    && iv_near(11.0, (float) $issue4['unit_cost'])
    && ($issue4['cost_basis'] ?? '') === 'moving_average'
);
iv_check('移动平均 COGS = 50×11', iv_near(550.0, iv_total($avg1, 'cogs')));
iv_check(
    '移动平均期末数量 / 金额',
    iv_near(150.0, iv_total($avg1, 'ending_qty'))
    && iv_near(1650.0, iv_total($avg1, 'ending_value'))
    && iv_near(11.0, iv_total($avg1, 'ending_unit_cost'))
);
iv_check(
    '移动平均成本守恒',
    ($avg1['conservation']['balanced'] ?? false) === true
    && iv_conservation($avg1, 'value_balance')
    && iv_conservation($avg1, 'qty_balance')
);

// ---------------------------------------------------------------------------
echo '[5] 移动加权平均：出库后退货，再出库' . PHP_EOL;
$avg2 = $avg->value(
    [],
    [
        [
            'id' => 5001,
            'type' => 'receive',
            'material_part' => 'STM8S003',
            'warehouse' => 'WH-SZ',
            'quantity' => 100,
            'unit_cost' => 10.0,
        ],
        [
            'id' => 5002,
            'type' => 'receive',
            'material_part' => 'STM8S003',
            'warehouse' => 'WH-SZ',
            'quantity' => 100,
            'unit_cost' => 12.0,
        ],
        [
            'id' => 5003,
            'type' => 'issue',
            'material_part' => 'STM8S003',
            'warehouse' => 'WH-SZ',
            'quantity' => 100,
        ],
        [
            'id' => 5004,
            'type' => 'return',
            'material_part' => 'STM8S003',
            'warehouse' => 'WH-SZ',
            'quantity' => 20,
            'ref_txn_id' => 5003,
            'lot_id' => 5005,
            'lot_no' => 'RET-5004',
        ],
        [
            'id' => 5006,
            'type' => 'issue',
            'material_part' => 'STM8S003',
            'warehouse' => 'WH-SZ',
            'quantity' => 50,
        ],
    ]
);
$return5 = iv_detail($avg2, 5004);
iv_check(
    '平均法退货引用出库成本',
    $return5 !== null
    && ($return5['cost_basis'] ?? '') === 'referenced_issue'
    && iv_near(11.0, (float) $return5['unit_cost'])
);
iv_check('平均法退货入库金额', $return5 !== null && iv_near(220.0, (float) $return5['amount']));
iv_check(
    '退货后移动平均单价保持 11',
    $return5 !== null
    && iv_near(11.0, (float) $return5['unit_cost_after'])
);
iv_check('退货后出库成本', iv_near(550.0, (float) (iv_detail($avg2, 5006)['amount'] ?? -1)));
iv_check(
    '平均法退货场景期末 / 守恒',
    iv_near(70.0, iv_total($avg2, 'ending_qty'))
    && iv_near(770.0, iv_total($avg2, 'ending_value'))
    && iv_near(1650.0, iv_total($avg2, 'cogs'))
    && iv_near(20.0, iv_total($avg2, 'returned_qty'))
    && ($avg2['conservation']['balanced'] ?? false) === true
);

// ---------------------------------------------------------------------------
echo '[6] 仓间调拨成本：价值随货结转、总库存价值不变' . PHP_EOL;
$fifo6 = $fifo->value(
    [iv_lot_balance('TPS5430', 'WH-SZ', 601, 'SZ-01', 100, 10.0) + ['received_at' => '2026-01-01']],
    [
        [
            'id' => 6001,
            'type' => 'transfer_out',
            'material_part' => 'TPS5430',
            'warehouse' => 'WH-SZ',
            'quantity' => 40,
            'transfer_id' => 'TR-1',
        ],
        [
            'id' => 6002,
            'type' => 'transfer_in',
            'material_part' => 'TPS5430',
            'warehouse' => 'WH-GZ',
            'quantity' => 40,
            'transfer_id' => 'TR-1',
            'lot_id' => 602,
            'lot_no' => 'GZ-01',
        ],
    ]
);
$transfer6 = iv_transfer($fifo6, 'TR-1');
iv_check(
    '调拨出库成本 = 40×10',
    iv_near(400.0, (float) (iv_detail($fifo6, 6001)['amount'] ?? -1))
    && iv_near(10.0, (float) (iv_detail($fifo6, 6001)['unit_cost'] ?? -1))
);
iv_check(
    '调拨成本按单号聚合且成对',
    $transfer6 !== null
    && ($transfer6['paired'] ?? false) === true
    && iv_near(40.0, (float) $transfer6['quantity'])
    && iv_near(10.0, (float) $transfer6['unit_cost'])
    && iv_near(400.0, (float) $transfer6['value'])
    && $transfer6['from_warehouse'] === 'WH-SZ'
    && $transfer6['to_warehouse'] === 'WH-GZ'
);
iv_check(
    '调拨出入库数量守恒',
    iv_near(400.0, iv_total($fifo6, 'transfer_in_value'))
    && iv_near(400.0, iv_total($fifo6, 'transfer_out_value'))
    && iv_conservation($fifo6, 'transfer_paired')
    && iv_conservation($fifo6, 'transfer_value_balance')
);
iv_check(
    '调拨后总库存价值不变',
    iv_near(100.0, iv_total($fifo6, 'ending_qty'))
    && iv_near(1000.0, iv_total($fifo6, 'ending_value'))
    && iv_near(0.0, iv_total($fifo6, 'cogs'))
    && ($fifo6['conservation']['balanced'] ?? false) === true
);
$lotRows6 = $fifo->lotRows($fifo6);
$lotRows6Value = array_sum(array_map(static fn (array $row): float => (float) $row['value'], $lotRows6));
iv_check(
    '调拨后批次余额映射两个仓库',
    count($lotRows6) === 2
    && iv_near(1000.0, $lotRows6Value)
    && iv_near(100.0, array_sum(array_map(
        static fn (array $row): float => (float) $row['quantity'],
        $lotRows6
    )))
);

// ---------------------------------------------------------------------------
echo '[7] 批次边界：全出为 0、批次不足拒绝' . PHP_EOL;
$boundary = $fifo->value(
    [iv_lot_balance('R-0402', 'WH-SZ', 701, 'L-0701', 10, 5.0)],
    [[
        'id' => 7001,
        'type' => 'issue',
        'material_part' => 'R-0402',
        'warehouse' => 'WH-SZ',
        'quantity' => 10,
    ]]
);
iv_check(
    '全部出库后期末为 0',
    iv_near(0.0, iv_total($boundary, 'ending_qty'))
    && iv_near(0.0, iv_total($boundary, 'ending_value'))
    && iv_near(0.0, iv_total($boundary, 'ending_unit_cost'))
    && iv_near(50.0, iv_total($boundary, 'cogs'))
    && ($boundary['conservation']['balanced'] ?? false) === true
);
iv_check(
    'FIFO 批次不足拒绝',
    iv_throws(static function () use ($fifo): void {
        $fifo->value(
            [['id' => 711, 'material_part' => 'R-0402', 'warehouse' => 'WH-SZ', 'quantity' => 10, 'unit_cost' => 5.0]],
            [['id' => 7101, 'type' => 'issue', 'material_part' => 'R-0402', 'warehouse' => 'WH-SZ', 'quantity' => 11]]
        );
    }, InventoryValuationException::class)
);
iv_check(
    '移动平均批次不足拒绝',
    iv_throws(static function () use ($avg): void {
        $avg->value(
            [['id' => 721, 'material_part' => 'R-0402B', 'warehouse' => 'WH-SZ', 'quantity' => 10, 'unit_cost' => 5.0]],
            [['id' => 7201, 'type' => 'issue', 'material_part' => 'R-0402B', 'warehouse' => 'WH-SZ', 'quantity' => 11]]
        );
    }, InventoryValuationException::class)
);
iv_check(
    '负库存期初拒绝',
    iv_throws(static function () use ($fifo): void {
        $fifo->value(
            [['id' => 731, 'material_part' => 'NEG', 'quantity' => -1, 'unit_cost' => 1.0]],
            []
        );
    }, InvalidArgumentException::class)
);

// ---------------------------------------------------------------------------
echo '[8] 输入拒绝：非法参数 / 非法交易 / 缺少成本依据' . PHP_EOL;
iv_check(
    '未知计价方法拒绝',
    iv_throws(static fn (): InventoryValuation => new InventoryValuation(['method' => 'lifo']), InvalidArgumentException::class)
);
iv_check(
    '非法 now 拒绝',
    iv_throws(static fn (): InventoryValuation => new InventoryValuation(['now' => 'not-a-time']), InvalidArgumentException::class)
);
iv_check(
    '负单位成本拒绝',
    iv_throws(static function () use ($fifo): void {
        $fifo->value([['id' => 801, 'material_part' => 'X', 'quantity' => 1, 'unit_cost' => -1]], []);
    }, InvalidArgumentException::class)
);
iv_check(
    '非正交易数量拒绝',
    iv_throws(static function () use ($fifo): void {
        $fifo->value([], [[
            'id' => 802,
            'type' => 'receive',
            'material_part' => 'X',
            'quantity' => 0,
            'unit_cost' => 1,
        ]]);
    }, InvalidArgumentException::class)
);
iv_check(
    '重复交易 id 拒绝',
    iv_throws(static function () use ($fifo): void {
        $fifo->value([], [
            ['id' => 803, 'type' => 'receive', 'material_part' => 'X', 'quantity' => 1, 'unit_cost' => 1],
            ['id' => 803, 'type' => 'receive', 'material_part' => 'X', 'quantity' => 1, 'unit_cost' => 1],
        ]);
    }, InvalidArgumentException::class)
);
iv_check(
    '未知交易类型拒绝',
    iv_throws(static function () use ($fifo): void {
        $fifo->value([], [[
            'id' => 804,
            'type' => 'scrap_pending',
            'material_part' => 'X',
            'quantity' => 1,
        ]]);
    }, InvalidArgumentException::class)
);
iv_check(
    '缺少物料编码拒绝',
    iv_throws(static function () use ($fifo): void {
        $fifo->value([], [[
            'id' => 805,
            'type' => 'receive',
            'material_part' => '  ',
            'quantity' => 1,
            'unit_cost' => 1,
        ]]);
    }, InvalidArgumentException::class)
);
iv_check(
    '退货缺少成本依据拒绝',
    iv_throws(static function () use ($fifo): void {
        $fifo->value([], [[
            'id' => 806,
            'type' => 'return',
            'material_part' => 'X',
            'quantity' => 1,
        ]]);
    }, InventoryValuationException::class)
);
iv_check(
    '出库不接受 unit_cost',
    iv_throws(static function () use ($fifo): void {
        $fifo->value([], [[
            'id' => 807,
            'type' => 'issue',
            'material_part' => 'X',
            'quantity' => 1,
            'unit_cost' => 3,
        ]]);
    }, InvalidArgumentException::class)
);
iv_check(
    '调拨入库缺少出库行拒绝',
    iv_throws(static function () use ($fifo): void {
        $fifo->value([], [[
            'id' => 808,
            'type' => 'transfer_in',
            'material_part' => 'X',
            'warehouse' => 'WH-A',
            'quantity' => 1,
            'transfer_id' => 'TR-X',
        ]]);
    }, InventoryValuationException::class)
);
iv_check(
    '调拨出库缺少入库行拒绝',
    iv_throws(static function () use ($fifo): void {
        $fifo->value(
            [['id' => 809, 'material_part' => 'X', 'warehouse' => 'WH-A', 'quantity' => 10, 'unit_cost' => 1.0]],
            [[
                'id' => 810,
                'type' => 'transfer_out',
                'material_part' => 'X',
                'warehouse' => 'WH-A',
                'quantity' => 5,
                'transfer_id' => 'TR-Y',
            ]]
        );
    }, InventoryValuationException::class)
);
iv_check(
    '调拨数量不一致拒绝',
    iv_throws(static function () use ($fifo): void {
        $fifo->value(
            [['id' => 811, 'material_part' => 'X', 'warehouse' => 'WH-A', 'quantity' => 10, 'unit_cost' => 1.0]],
            [
                ['id' => 812, 'type' => 'transfer_out', 'material_part' => 'X', 'warehouse' => 'WH-A', 'quantity' => 5, 'transfer_id' => 'TR-Z'],
                ['id' => 813, 'type' => 'transfer_in', 'material_part' => 'X', 'warehouse' => 'WH-B', 'quantity' => 4, 'transfer_id' => 'TR-Z'],
            ]
        );
    }, InventoryValuationException::class)
);

// ---------------------------------------------------------------------------
echo '[9] 空账套边界' . PHP_EOL;
$empty = $fifo->value([], []);
iv_check(
    '空账套汇总为 0',
    iv_near(0.0, iv_total($empty, 'opening_qty'))
    && iv_near(0.0, iv_total($empty, 'ending_qty'))
    && iv_near(0.0, iv_total($empty, 'ending_value'))
    && iv_near(0.0, iv_total($empty, 'cogs'))
);
iv_check(
    '空账套守恒且无明细',
    ($empty['conservation']['balanced'] ?? false) === true
    && ($empty['details'] ?? null) === []
    && ($empty['lots'] ?? null) === []
    && ($empty['transfers'] ?? null) === []
    && ($empty['materials'] ?? null) === []
);
iv_check('空账套无告警', ($empty['warnings'] ?? null) === []);

// ---------------------------------------------------------------------------
echo '[10] 落库映射行（sc_inventory_lot / sc_inventory_txn）' . PHP_EOL;
$txnRows = $fifo->txnRows($fifo1);
iv_check(
    '出库按成本层拆成多行流水',
    count($txnRows) === 3
    && $txnRows[0]['txn_type'] === 'receive'
    && $txnRows[0]['lot_id'] === 102
    && iv_near(100.0, (float) $txnRows[0]['quantity'])
    && iv_near(12.0, (float) $txnRows[0]['unit_cost'])
    && iv_near(1200.0, (float) $txnRows[0]['amount'])
    && $txnRows[0]['idempotency_key'] === 'VAL-1001'
);
iv_check(
    '出库映射按批次拆分',
    $txnRows[1]['txn_type'] === 'issue'
    && $txnRows[1]['lot_id'] === 101
    && iv_near(100.0, (float) $txnRows[1]['quantity'])
    && iv_near(10.0, (float) $txnRows[1]['unit_cost'])
    && $txnRows[1]['idempotency_key'] === 'VAL-1002-0'
    && $txnRows[2]['lot_id'] === 102
    && iv_near(50.0, (float) $txnRows[2]['quantity'])
    && iv_near(12.0, (float) $txnRows[2]['unit_cost'])
    && $txnRows[2]['idempotency_key'] === 'VAL-1002-1'
);
$idempotencyKeys = array_map(static fn (array $row): string => $row['idempotency_key'], $txnRows);
iv_check(
    '流水幂等键唯一且未执行',
    count($idempotencyKeys) === count(array_unique($idempotencyKeys))
    && ($txnRows[0]['applied'] ?? true) === false
);
$lotRows1 = $fifo->lotRows($fifo1);
$lotRows1Value = array_sum(array_map(static fn (array $row): float => (float) $row['value'], $lotRows1));
iv_check(
    '批次余额映射 = 期末金额',
    count($lotRows1) === 1
    && (int) $lotRows1[0]['lot_id'] === 102
    && iv_near(50.0, (float) $lotRows1[0]['quantity'])
    && iv_near(12.0, (float) $lotRows1[0]['unit_cost'])
    && iv_near(600.0, (float) $lotRows1[0]['value'])
    && iv_near(600.0, $lotRows1Value)
);

// ---------------------------------------------------------------------------
echo '[11] 两种策略同数据对比（成本口径差异）' . PHP_EOL;
$compareLots = [iv_lot_balance('NE555', 'WH-SZ', 1201, 'CMP-01', 50, 10.0)];
$compareTxns = [
    [
        'id' => 12001,
        'type' => 'receive',
        'material_part' => 'NE555',
        'warehouse' => 'WH-SZ',
        'quantity' => 50,
        'unit_cost' => 20.0,
    ],
    [
        'id' => 12002,
        'type' => 'issue',
        'material_part' => 'NE555',
        'warehouse' => 'WH-SZ',
        'quantity' => 60,
    ],
];
$fifoCompare = $fifo->value($compareLots, $compareTxns);
$avgCompare = $avg->value($compareLots, $compareTxns);
iv_check(
    '同数据 FIFO COGS = 50×10 + 10×20',
    iv_near(700.0, iv_total($fifoCompare, 'cogs'))
    && iv_near(800.0, iv_total($fifoCompare, 'ending_value'))
);
iv_check(
    '同数据移动平均 COGS = 60×15',
    iv_near(900.0, iv_total($avgCompare, 'cogs'))
    && iv_near(600.0, iv_total($avgCompare, 'ending_value'))
);
iv_check(
    '两种策略期末数量一致',
    iv_near(40.0, iv_total($fifoCompare, 'ending_qty'))
    && iv_near(40.0, iv_total($avgCompare, 'ending_qty'))
);
iv_check(
    '两种策略成本均守恒',
    ($fifoCompare['conservation']['balanced'] ?? false) === true
    && ($avgCompare['conservation']['balanced'] ?? false) === true
    && iv_near(1500.0, iv_total($fifoCompare, 'opening_value') + iv_total($fifoCompare, 'received_value'))
);

// ---------------------------------------------------------------------------
echo '[12] 只读边界与调拨映射' . PHP_EOL;
$source = (string) file_get_contents(dirname(__DIR__) . '/app/Data/InventoryValuation.php');
iv_check(
    '领域类不访问数据库',
    !str_contains($source, 'PDO')
    && !str_contains($source, '->prepare(')
    && !str_contains($source, '->query(')
    && !str_contains($source, '->exec(')
    && !str_contains($source, 'beginTransaction')
);
$transferTxnRows = $fifo->txnRows($fifo6);
iv_check(
    '调拨映射为 issue / receive 两腿且 ref_type=transfer',
    count($transferTxnRows) === 2
    && $transferTxnRows[0]['txn_type'] === 'issue'
    && $transferTxnRows[0]['ref_type'] === 'transfer'
    && $transferTxnRows[1]['txn_type'] === 'receive'
    && $transferTxnRows[1]['ref_type'] === 'transfer'
    && ($fifo->method() === 'fifo')
);
iv_check(
    '调拨表未执行落库',
    ($fifo6['transfers'][0]['paired'] ?? false) === true
    && ($fifo6['executed'] ?? true) === false
    && ($fifo6['requires_db_transaction'] ?? false) === true
);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
if ($fail > 0) {
    foreach ($failures as $failure) {
        echo ' - ' . $failure . PHP_EOL;
    }
    exit(1);
}
exit(0);
