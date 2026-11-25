<?php
declare(strict_types=1);

/**
 * 支付 / 退款 / 结算对账领域测试（PHP 内置断言，无 PHPUnit）。
 * 用法：php material/platform/tests/payment-reconciliation.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;

function pr_check(string $name, bool $condition, string $detail = ''): void
{
    global $pass, $fail;
    if ($condition) {
        $pass++;
        echo '  PASS  ' . $name . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $name . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL;
    }
}

/** 干净数据：两笔订单、两笔成功支付、一笔成功退款、两张结算单。 */
function pr_base(): array
{
    return [
        'orders' => [
            [
                'order_id' => 'SO-1001',
                'total' => 200.00,
                'paid_amount' => 200.00,
                'refund_amount' => 20.00,
                'status' => 'completed',
            ],
            [
                'order_id' => 'SO-1002',
                'total' => 99.90,
                'paid_amount' => 99.90,
                'refund_amount' => 0.00,
                'status' => 'paid',
            ],
        ],
        'payments' => [
            [
                'payment_id' => 'PAY-1',
                'order_id' => 'SO-1001',
                'amount' => 200.00,
                'status' => 'succeeded',
                'external_id' => 'TXN-1',
                'idempotency_key' => 'IDEM-1',
            ],
            [
                'payment_id' => 'PAY-2',
                'order_id' => 'SO-1002',
                'amount' => 99.90,
                'status' => 'succeeded',
                'external_id' => 'TXN-2',
                'idempotency_key' => 'IDEM-2',
            ],
        ],
        'refunds' => [
            [
                'refund_id' => 'REF-1',
                'payment_id' => 'PAY-1',
                'order_id' => 'SO-1001',
                'amount' => 20.00,
                'status' => 'succeeded',
            ],
            [
                'refund_id' => 'REF-FAILED',
                'payment_id' => 'PAY-2',
                'order_id' => 'SO-1002',
                'amount' => 5.00,
                'status' => 'failed',
            ],
        ],
        'settlements' => [
            [
                'settlement_id' => 'ST-1',
                'order_id' => 'SO-1001',
                'gross_amount' => 200.00,
                'commission' => 20.00,
                'service_fee' => 6.00,
                'refund_amount' => 20.00,
                'net_amount' => 154.00,
                'status' => 'reconciled',
            ],
            [
                'settlement_id' => 'ST-2',
                'order_id' => 'SO-1002',
                'gross_amount' => 99.90,
                'commission' => 9.99,
                'service_fee' => 0.00,
                'refund_amount' => 0.00,
                'net_amount' => 89.91,
                'status' => 'paid',
            ],
        ],
    ];
}

function pr_has(array $result, string $code, ?string $orderId = null): bool
{
    foreach ($result['findings'] as $finding) {
        if ($finding['code'] !== $code) {
            continue;
        }
        if ($orderId === null || $finding['order_id'] === $orderId) {
            return true;
        }
    }

    return false;
}

function pr_amount(array $result, string $code, ?string $orderId = null): float
{
    foreach ($result['findings'] as $finding) {
        if ($finding['code'] !== $code) {
            continue;
        }
        if ($orderId !== null && $finding['order_id'] !== $orderId) {
            continue;
        }

        return (float) $finding['amount'];
    }

    return -1.0;
}

function pr_severity(array $result, string $code): string
{
    foreach ($result['findings'] as $finding) {
        if ($finding['code'] === $code) {
            return $finding['severity'];
        }
    }

    return '';
}

$recon = new PaymentReconciliation();

echo '格物致知 payment reconciliation tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// 1. 干净数据 / 默认值
echo '[1/6] 干净数据与容差' . PHP_EOL;
pr_check('默认容差为 0.01', abs($recon->tolerance() - 0.01) < 1e-12);
$negativeToleranceRejected = false;
try {
    new PaymentReconciliation(-0.01);
} catch (InvalidArgumentException) {
    $negativeToleranceRejected = true;
}
pr_check('负容差被拒绝', $negativeToleranceRejected);

$clean = $recon->reconcile(pr_base());
pr_check('干净数据无 findings', $clean['findings'] === []);
pr_check(
    '干净数据 summary ok',
    $clean['summary']['ok'] === true
    && $clean['summary']['critical'] === 0
    && $clean['summary']['warning'] === 0
);

$empty = $recon->reconcile([]);
pr_check('空输入视为 ok', $empty['findings'] === [] && $empty['summary']['ok'] === true);

$tolerant = pr_base();
$tolerant['orders'] = [['order_id' => 'SO-T', 'total' => 100.00, 'paid_amount' => 100.005, 'status' => 'paid']];
$tolerant['payments'] = [[
    'payment_id' => 'PAY-T',
    'order_id' => 'SO-T',
    'amount' => 100.005,
    'status' => 'succeeded',
]];
$tolerant['refunds'] = [];
$tolerant['settlements'] = [];
pr_check('默认容差吸收 0.005 浮点误差', $recon->reconcile($tolerant)['findings'] === []);

$strict = (new PaymentReconciliation(0.001))->reconcile($tolerant);
pr_check('收紧容差后识别超付', pr_has($strict, PaymentReconciliation::CODE_OVERPAYMENT, 'SO-T'));

$boundary = pr_base();
$boundary['orders'] = [['order_id' => 'SO-B', 'total' => 100.00, 'paid_amount' => 100.01, 'status' => 'paid']];
$boundary['payments'] = [[
    'payment_id' => 'PAY-B',
    'order_id' => 'SO-B',
    'amount' => 100.01,
    'status' => 'succeeded',
]];
$boundary['refunds'] = [];
$boundary['settlements'] = [];
pr_check('差异等于容差时视为匹配', $recon->reconcile($boundary)['findings'] === []);

// 2. 订单应付 vs 成功支付
echo PHP_EOL . '[2/6] 订单应付 vs 成功支付' . PHP_EOL;
$over = [
    'orders' => [['order_id' => 'SO-OV', 'total' => 100.00, 'paid_amount' => 120.00, 'status' => 'paid']],
    'payments' => [[
        'payment_id' => 'PAY-OV',
        'order_id' => 'SO-OV',
        'amount' => 120.00,
        'status' => 'succeeded',
        'external_id' => 'TXN-OV',
    ]],
    'refunds' => [],
    'settlements' => [],
];
$overResult = $recon->reconcile($over);
pr_check('识别超付', pr_has($overResult, PaymentReconciliation::CODE_OVERPAYMENT, 'SO-OV'));
pr_check('超付为 critical', pr_severity($overResult, PaymentReconciliation::CODE_OVERPAYMENT) === 'critical');
pr_check('超付金额为 20', abs(pr_amount($overResult, PaymentReconciliation::CODE_OVERPAYMENT, 'SO-OV') - 20.0) < 1e-6);

$under = [
    'orders' => [['order_id' => 'SO-UN', 'total' => 100.00, 'paid_amount' => 80.00, 'status' => 'paid']],
    'payments' => [[
        'payment_id' => 'PAY-UN',
        'order_id' => 'SO-UN',
        'amount' => 80.00,
        'status' => 'succeeded',
        'external_id' => 'TXN-UN',
    ]],
    'refunds' => [],
    'settlements' => [],
];
$underResult = $recon->reconcile($under);
pr_check('识别少付', pr_has($underResult, PaymentReconciliation::CODE_UNDERPAYMENT, 'SO-UN'));
pr_check('少付为 warning', pr_severity($underResult, PaymentReconciliation::CODE_UNDERPAYMENT) === 'warning');
pr_check('少付金额为 20', abs(pr_amount($underResult, PaymentReconciliation::CODE_UNDERPAYMENT, 'SO-UN') - 20.0) < 1e-6);

$missingPayment = [
    'orders' => [['order_id' => 'SO-MP', 'total' => 100.00, 'paid_amount' => 0.00, 'status' => 'paid']],
    'payments' => [],
    'refunds' => [],
    'settlements' => [],
];
$missingPaymentResult = $recon->reconcile($missingPayment);
pr_check('识别支付缺失', pr_has($missingPaymentResult, PaymentReconciliation::CODE_PAYMENT_MISSING, 'SO-MP'));
pr_check(
    '支付缺失为 critical 且金额为应付',
    pr_severity($missingPaymentResult, PaymentReconciliation::CODE_PAYMENT_MISSING) === 'critical'
    && abs(pr_amount($missingPaymentResult, PaymentReconciliation::CODE_PAYMENT_MISSING, 'SO-MP') - 100.0) < 1e-6
);

$pendingPartial = [
    'orders' => [['order_id' => 'SO-PP', 'total' => 100.00, 'status' => 'pending_payment']],
    'payments' => [[
        'payment_id' => 'PAY-PP',
        'order_id' => 'SO-PP',
        'amount' => 30.00,
        'status' => 'succeeded',
    ]],
    'refunds' => [],
    'settlements' => [],
];
pr_check('待支付订单的部分付款不算少付', $recon->reconcile($pendingPartial)['findings'] === []);

$failedPayment = [
    'orders' => [['order_id' => 'SO-FP', 'total' => 100.00, 'paid_amount' => 0.00, 'status' => 'paid']],
    'payments' => [[
        'payment_id' => 'PAY-FP',
        'order_id' => 'SO-FP',
        'amount' => 100.00,
        'status' => 'failed',
    ]],
    'refunds' => [],
    'settlements' => [],
];
pr_check(
    '失败支付不计入成功支付',
    pr_has($recon->reconcile($failedPayment), PaymentReconciliation::CODE_PAYMENT_MISSING, 'SO-FP')
);

// 3. 重复支付 / 订单缺失
echo PHP_EOL . '[3/6] 重复支付与订单缺失' . PHP_EOL;
$duplicate = [
    'orders' => [['order_id' => 'SO-DUP', 'total' => 100.00, 'paid_amount' => 100.00, 'status' => 'paid']],
    'payments' => [
        [
            'payment_id' => 'PAY-D1',
            'order_id' => 'SO-DUP',
            'amount' => 50.00,
            'status' => 'succeeded',
            'external_id' => 'TXN-DUP',
            'idempotency_key' => 'IDEM-D1',
        ],
        [
            'payment_id' => 'PAY-D2',
            'order_id' => 'SO-DUP',
            'amount' => 50.00,
            'status' => 'succeeded',
            'external_id' => 'TXN-DUP',
            'idempotency_key' => 'IDEM-D2',
        ],
    ],
    'refunds' => [],
    'settlements' => [],
];
$duplicateResult = $recon->reconcile($duplicate);
pr_check('识别重复外部流水号', pr_has($duplicateResult, PaymentReconciliation::CODE_DUPLICATE_PAYMENT, 'SO-DUP'));
pr_check(
    '重复支付金额为重复部分',
    abs(pr_amount($duplicateResult, PaymentReconciliation::CODE_DUPLICATE_PAYMENT, 'SO-DUP') - 50.0) < 1e-6
);

$duplicateId = [
    'orders' => [['order_id' => 'SO-DID', 'total' => 100.00, 'paid_amount' => 100.00, 'status' => 'paid']],
    'payments' => [
        [
            'payment_id' => 'PAY-SAME',
            'order_id' => 'SO-DID',
            'amount' => 50.00,
            'status' => 'succeeded',
            'external_id' => 'TXN-DID-1',
        ],
        [
            'payment_id' => 'PAY-SAME',
            'order_id' => 'SO-DID',
            'amount' => 50.00,
            'status' => 'succeeded',
            'external_id' => 'TXN-DID-2',
        ],
    ],
    'refunds' => [],
    'settlements' => [],
];
pr_check(
    '识别重复支付单号',
    pr_has($recon->reconcile($duplicateId), PaymentReconciliation::CODE_DUPLICATE_PAYMENT, 'SO-DID')
);

$orphan = [
    'orders' => [],
    'payments' => [[
        'payment_id' => 'PAY-ORPHAN',
        'order_id' => 'SO-404',
        'amount' => 50.00,
        'status' => 'succeeded',
    ]],
    'refunds' => [],
    'settlements' => [],
];
$orphanResult = $recon->reconcile($orphan);
pr_check('识别订单缺失', pr_has($orphanResult, PaymentReconciliation::CODE_ORDER_MISSING, 'SO-404'));
pr_check(
    '订单缺失为 critical 且金额为记录金额',
    pr_severity($orphanResult, PaymentReconciliation::CODE_ORDER_MISSING) === 'critical'
    && abs(pr_amount($orphanResult, PaymentReconciliation::CODE_ORDER_MISSING, 'SO-404') - 50.0) < 1e-6
);

// 4. 退款对账
echo PHP_EOL . '[4/6] 退款对账' . PHP_EOL;
$refundOver = [
    'orders' => [['order_id' => 'SO-RO', 'total' => 100.00, 'paid_amount' => 100.00, 'status' => 'paid']],
    'payments' => [[
        'payment_id' => 'PAY-RO',
        'order_id' => 'SO-RO',
        'amount' => 100.00,
        'status' => 'succeeded',
    ]],
    'refunds' => [[
        'refund_id' => 'REF-RO',
        'payment_id' => 'PAY-RO',
        'order_id' => 'SO-RO',
        'amount' => 120.00,
        'status' => 'succeeded',
    ]],
    'settlements' => [],
];
$refundOverResult = $recon->reconcile($refundOver);
pr_check('识别退款超额', pr_has($refundOverResult, PaymentReconciliation::CODE_REFUND_OVERPAY, 'SO-RO'));
pr_check(
    '退款超额金额为 20',
    abs(pr_amount($refundOverResult, PaymentReconciliation::CODE_REFUND_OVERPAY, 'SO-RO') - 20.0) < 1e-6
);

$perPaymentRefund = [
    'orders' => [['order_id' => 'SO-PR', 'total' => 100.00, 'paid_amount' => 100.00, 'status' => 'paid']],
    'payments' => [
        ['payment_id' => 'PAY-PR1', 'order_id' => 'SO-PR', 'amount' => 60.00, 'status' => 'succeeded', 'external_id' => 'TXN-PR1'],
        ['payment_id' => 'PAY-PR2', 'order_id' => 'SO-PR', 'amount' => 40.00, 'status' => 'succeeded', 'external_id' => 'TXN-PR2'],
    ],
    'refunds' => [
        ['refund_id' => 'REF-PR1', 'payment_id' => 'PAY-PR1', 'order_id' => 'SO-PR', 'amount' => 70.00, 'status' => 'succeeded'],
        ['refund_id' => 'REF-PR2', 'payment_id' => 'PAY-PR2', 'order_id' => 'SO-PR', 'amount' => 10.00, 'status' => 'succeeded'],
    ],
    'settlements' => [],
];
pr_check(
    '识别单笔支付被超退',
    pr_has($recon->reconcile($perPaymentRefund), PaymentReconciliation::CODE_REFUND_OVERPAY, 'SO-PR')
);

$refundMissingPayment = [
    'orders' => [['order_id' => 'SO-RM', 'total' => 100.00, 'paid_amount' => 100.00, 'status' => 'paid']],
    'payments' => [[
        'payment_id' => 'PAY-RM',
        'order_id' => 'SO-RM',
        'amount' => 100.00,
        'status' => 'succeeded',
    ]],
    'refunds' => [[
        'refund_id' => 'REF-RM',
        'payment_id' => 'PAY-GHOST',
        'order_id' => 'SO-RM',
        'amount' => 10.00,
        'status' => 'succeeded',
    ]],
    'settlements' => [],
];
pr_check(
    '退款引用的支付单缺失',
    pr_has($recon->reconcile($refundMissingPayment), PaymentReconciliation::CODE_PAYMENT_MISSING, 'SO-RM')
);

$refundWrongPayment = [
    'orders' => [
        ['order_id' => 'SO-A', 'total' => 100.00, 'paid_amount' => 100.00, 'status' => 'paid'],
        ['order_id' => 'SO-B', 'total' => 100.00, 'paid_amount' => 100.00, 'status' => 'paid'],
    ],
    'payments' => [
        ['payment_id' => 'PAY-A', 'order_id' => 'SO-A', 'amount' => 100.00, 'status' => 'succeeded', 'external_id' => 'TXN-A'],
        ['payment_id' => 'PAY-B', 'order_id' => 'SO-B', 'amount' => 100.00, 'status' => 'succeeded', 'external_id' => 'TXN-B'],
    ],
    'refunds' => [[
        'refund_id' => 'REF-A',
        'payment_id' => 'PAY-B',
        'order_id' => 'SO-A',
        'amount' => 10.00,
        'status' => 'succeeded',
    ]],
    'settlements' => [],
];
pr_check(
    '退款与支付单归属不一致',
    pr_has($recon->reconcile($refundWrongPayment), PaymentReconciliation::CODE_REFUND_PAYMENT_MISMATCH, 'SO-A')
);

$orderPaidDrift = [
    'orders' => [['order_id' => 'SO-PD', 'total' => 100.00, 'paid_amount' => 120.00, 'status' => 'paid']],
    'payments' => [[
        'payment_id' => 'PAY-PD',
        'order_id' => 'SO-PD',
        'amount' => 100.00,
        'status' => 'succeeded',
    ]],
    'refunds' => [],
    'settlements' => [],
];
pr_check(
    '识别订单冗余已付金额漂移',
    pr_has($recon->reconcile($orderPaidDrift), PaymentReconciliation::CODE_ORDER_PAID_MISMATCH, 'SO-PD')
);

$orderRefundDrift = [
    'orders' => [['order_id' => 'SO-RD', 'total' => 100.00, 'paid_amount' => 100.00, 'refund_amount' => 25.00, 'status' => 'paid']],
    'payments' => [[
        'payment_id' => 'PAY-RD',
        'order_id' => 'SO-RD',
        'amount' => 100.00,
        'status' => 'succeeded',
    ]],
    'refunds' => [[
        'refund_id' => 'REF-RD',
        'payment_id' => 'PAY-RD',
        'order_id' => 'SO-RD',
        'amount' => 20.00,
        'status' => 'succeeded',
    ]],
    'settlements' => [],
];
pr_check(
    '识别订单冗余退款金额漂移',
    pr_has($recon->reconcile($orderRefundDrift), PaymentReconciliation::CODE_ORDER_REFUND_MISMATCH, 'SO-RD')
);

// 5. 结算净额
echo PHP_EOL . '[5/6] 结算净额' . PHP_EOL;
$settlementNet = pr_base();
$settlementNet['settlements'][0]['net_amount'] = 150.00;
$settlementNetResult = $recon->reconcile($settlementNet);
pr_check(
    '识别结算净额不一致',
    pr_has($settlementNetResult, PaymentReconciliation::CODE_SETTLEMENT_NET_MISMATCH, 'SO-1001')
);
pr_check(
    '结算净额差异为 4',
    abs(pr_amount($settlementNetResult, PaymentReconciliation::CODE_SETTLEMENT_NET_MISMATCH, 'SO-1001') - 4.0) < 1e-6
);
pr_check(
    '结算净额为 critical',
    pr_severity($settlementNetResult, PaymentReconciliation::CODE_SETTLEMENT_NET_MISMATCH) === 'critical'
);

$settlementColumns = pr_base();
$settlementColumns['settlements'][0]['gross_amount'] = 210.00;
$settlementColumns['settlements'][0]['refund_amount'] = 30.00;
$settlementColumns['settlements'][0]['net_amount'] = 154.00;
$settlementColumnsResult = $recon->reconcile($settlementColumns);
pr_check(
    '识别结算毛额与订单应付不一致',
    pr_has($settlementColumnsResult, PaymentReconciliation::CODE_SETTLEMENT_GROSS_MISMATCH, 'SO-1001')
);
pr_check(
    '识别结算退款列与实际退款不一致',
    pr_has($settlementColumnsResult, PaymentReconciliation::CODE_SETTLEMENT_REFUND_MISMATCH, 'SO-1001')
);
pr_check(
    '毛额/退款列抵消时不误报净额',
    !pr_has($settlementColumnsResult, PaymentReconciliation::CODE_SETTLEMENT_NET_MISMATCH, 'SO-1001')
);

$ignoredRows = [
    'orders' => [['order_id' => 'SO-IGN', 'total' => 100.00, 'status' => 'pending_payment']],
    'payments' => [[
        'payment_id' => 'PAY-IGN',
        'order_id' => 'SO-IGN',
        'amount' => 100.00,
        'status' => 'failed',
    ]],
    'refunds' => [[
        'refund_id' => 'REF-IGN',
        'payment_id' => 'PAY-IGN',
        'order_id' => 'SO-IGN',
        'amount' => 10.00,
        'status' => 'failed',
    ]],
    'settlements' => [[
        'settlement_id' => 'ST-IGN',
        'order_id' => 'SO-IGN',
        'gross_amount' => 100.00,
        'commission' => 0.00,
        'service_fee' => 0.00,
        'refund_amount' => 0.00,
        'net_amount' => 999.00,
        'status' => 'cancelled',
    ]],
];
pr_check('失败支付/退款与已取消结算不参与对账', $recon->reconcile($ignoredRows)['findings'] === []);

// 6. 汇总与结构
echo PHP_EOL . '[6/6] findings 结构与 summary' . PHP_EOL;
$mixed = pr_base();
$mixed['orders'][] = ['order_id' => 'SO-MOV', 'total' => 100.00, 'paid_amount' => 120.00, 'status' => 'paid'];
$mixed['payments'][] = [
    'payment_id' => 'PAY-MOV',
    'order_id' => 'SO-MOV',
    'amount' => 120.00,
    'status' => 'succeeded',
    'external_id' => 'TXN-MOV',
];
$mixed['orders'][] = ['order_id' => 'SO-MUN', 'total' => 100.00, 'paid_amount' => 80.00, 'status' => 'paid'];
$mixed['payments'][] = [
    'payment_id' => 'PAY-MUN',
    'order_id' => 'SO-MUN',
    'amount' => 80.00,
    'status' => 'succeeded',
    'external_id' => 'TXN-MUN',
];
$mixedResult = $recon->reconcile($mixed);

pr_check(
    '混合数据 summary 非 ok',
    $mixedResult['summary']['ok'] === false
    && $mixedResult['summary']['critical'] === 1
    && $mixedResult['summary']['warning'] === 1
);
pr_check(
    'summary 与 findings 计数一致',
    $mixedResult['summary']['critical'] === count(array_filter(
        $mixedResult['findings'],
        static fn (array $finding): bool => $finding['severity'] === 'critical'
    ))
    && $mixedResult['summary']['warning'] === count(array_filter(
        $mixedResult['findings'],
        static fn (array $finding): bool => $finding['severity'] === 'warning'
    ))
);

$structured = true;
$seenWarning = false;
foreach ($mixedResult['findings'] as $finding) {
    if (!is_string($finding['code'] ?? null) || $finding['code'] === '') {
        $structured = false;
    }
    if (!in_array($finding['severity'] ?? '', ['critical', 'warning'], true)) {
        $structured = false;
    }
    if (!is_float($finding['amount'] ?? null) || $finding['amount'] < 0) {
        $structured = false;
    }
    if (!is_string($finding['message'] ?? null) || $finding['message'] === '') {
        $structured = false;
    }
    if (!array_key_exists('order_id', $finding)) {
        $structured = false;
    }
    if (($finding['severity'] ?? '') === 'warning') {
        $seenWarning = true;
    } elseif ($seenWarning) {
        $structured = false;
    }
}
pr_check('findings 结构完整且 critical 在前', $structured);
pr_check('findings 为 list', array_is_list($mixedResult['findings']));
pr_check(
    'clean 结果也是合法 list',
    array_is_list($clean['findings']) && $clean['summary']['ok'] === true && $clean['findings'] === []
);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
