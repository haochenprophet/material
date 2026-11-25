<?php
declare(strict_types=1);

/**
 * 支付 / 退款 / 结算对账领域服务（纯内存、可单测）。
 *
 * - 输入为 orders / payments / refunds / settlements 四组数组，不访问 PDO、不执行 SQL；
 * - 以订单应付（sales_order.total）为基准，核对成功支付、成功退款和结算净额；
 * - 金额比较带容差（默认 0.01），用于吸收 DECIMAL(18,4) 汇总时的浮点误差；
 * - 输出结构化 findings + summary，可直接接口化/落 reconciliation 表（由调用方负责）。
 *
 * 表映射与商业语义见 material/platform/docs/PAYMENT-SYSTEM.md。
 */
final class PaymentReconciliation
{
    public const SEVERITY_CRITICAL = 'critical';
    public const SEVERITY_WARNING = 'warning';

    public const CODE_ORDER_MISSING = 'ORDER_MISSING';
    public const CODE_PAYMENT_MISSING = 'PAYMENT_MISSING';
    public const CODE_DUPLICATE_PAYMENT = 'DUPLICATE_PAYMENT';
    public const CODE_OVERPAYMENT = 'OVERPAYMENT';
    public const CODE_UNDERPAYMENT = 'UNDERPAYMENT';
    public const CODE_REFUND_OVERPAY = 'REFUND_OVERPAY';
    public const CODE_REFUND_PAYMENT_MISMATCH = 'REFUND_PAYMENT_MISMATCH';
    public const CODE_ORDER_PAID_MISMATCH = 'ORDER_PAID_MISMATCH';
    public const CODE_ORDER_REFUND_MISMATCH = 'ORDER_REFUND_MISMATCH';
    public const CODE_SETTLEMENT_NET_MISMATCH = 'SETTLEMENT_NET_MISMATCH';
    public const CODE_SETTLEMENT_GROSS_MISMATCH = 'SETTLEMENT_GROSS_MISMATCH';
    public const CODE_SETTLEMENT_REFUND_MISMATCH = 'SETTLEMENT_REFUND_MISMATCH';

    /**
     * payment.status 中代表“资金已成功到账”的状态。
     * refunded / partial_refunded 仍保留原支付金额，因此继续计入成功支付。
     */
    private const PAYMENT_SUCCESS_STATUSES = [
        'succeeded' => true,
        'refunded' => true,
        'partial_refunded' => true,
    ];

    /** refund.status 中真正产生资金回退的状态。 */
    private const REFUND_SUCCESS_STATUSES = [
        'succeeded' => true,
    ];

    /** 这些订单状态表示订单应已收款（pending_payment / cancelled 除外）。 */
    private const PAID_ORDER_STATUSES = [
        'paid' => true,
        'allocating' => true,
        'shipped' => true,
        'received' => true,
        'completed' => true,
        'after_sales' => true,
    ];

    /** 浮点比较保护，避免 0.01 被表示成 0.010000000000005 后误报。 */
    private const FLOAT_EPSILON = 1e-9;

    private readonly float $tolerance;

    public function __construct(float $tolerance = 0.01)
    {
        if (!is_finite($tolerance) || $tolerance < 0.0) {
            throw new InvalidArgumentException('对账金额容差必须是非负有限数');
        }
        $this->tolerance = $tolerance;
    }

    public function tolerance(): float
    {
        return $this->tolerance;
    }

    /**
     * 执行一次全量对账。
     *
     * @param array{
     *   orders?: list<array<string, mixed>>,
     *   payments?: list<array<string, mixed>>,
     *   refunds?: list<array<string, mixed>>,
     *   settlements?: list<array<string, mixed>>
     * } $input
     * @return array{
     *   findings: list<array{code:string,severity:string,order_id:?string,amount:float,message:string}>,
     *   summary: array{critical:int,warning:int,ok:bool}
     * }
     */
    public function reconcile(array $input): array
    {
        $findings = [];

        [$orders, $aliases] = $this->indexOrders($this->rows($input['orders'] ?? []));
        $payments = $this->normalizePayments($this->rows($input['payments'] ?? []), $aliases);
        $refunds = $this->normalizeRefunds($this->rows($input['refunds'] ?? []), $aliases);
        $settlements = $this->normalizeSettlements($this->rows($input['settlements'] ?? []), $aliases);

        $paymentsByOrder = [];
        $paymentsByPaymentId = [];
        $paymentsByExternalId = [];
        $paymentsByIdempotencyKey = [];
        foreach ($payments as $payment) {
            $paymentsByOrder[$payment['order_id']][] = $payment;
            if ($payment['payment_id'] !== '') {
                $paymentsByPaymentId[$payment['payment_id']][] = $payment;
            }
            if ($payment['external_id'] !== '') {
                $paymentsByExternalId[$payment['external_id']][] = $payment;
            }
            if ($payment['idempotency_key'] !== '') {
                $paymentsByIdempotencyKey[$payment['idempotency_key']][] = $payment;
            }
        }

        $refundsByOrder = [];
        foreach ($refunds as $refund) {
            $refundsByOrder[$refund['order_id']][] = $refund;
        }

        // 1) 引用了不存在的订单：支付/退款/结算都会导致无法对账。
        $orphans = [];
        foreach ($payments as $payment) {
            if (!isset($orders[$payment['order_id']])) {
                $this->noteOrphan($orphans, $payment['order_id'], 'payments', $payment['amount']);
            }
        }
        foreach ($refunds as $refund) {
            if (!isset($orders[$refund['order_id']])) {
                $this->noteOrphan($orphans, $refund['order_id'], 'refunds', $refund['amount']);
            }
        }
        foreach ($settlements as $settlement) {
            if (!isset($orders[$settlement['order_id']])) {
                $this->noteOrphan($orphans, $settlement['order_id'], 'settlements', $settlement['net_amount']);
            }
        }

        $this->emitOrphans($findings, $orphans);

        // 2) 重复支付：同一 payment_id、同一外部流水号或同一幂等键被多次成功支付复用。
        $reportedDuplicateGroups = [];
        $this->detectDuplicatePayments(
            $findings,
            $reportedDuplicateGroups,
            $paymentsByPaymentId,
            $paymentsByExternalId,
            $paymentsByIdempotencyKey
        );

        // 3) 按订单核对：应付 vs 成功支付、退款、订单冗余字段。
        foreach ($orders as $orderId => $order) {
            $orderPayments = $paymentsByOrder[$orderId] ?? [];
            $orderRefunds = $refundsByOrder[$orderId] ?? [];
            $paidSum = $this->sumAmounts($orderPayments);
            $refundSum = $this->sumAmounts($orderRefunds);
            $total = $order['total'];

            if ($this->exceedsTolerance($paidSum - $total)) {
                $over = $paidSum - $total;
                $this->pushFinding(
                    $findings,
                    self::CODE_OVERPAYMENT,
                    self::SEVERITY_CRITICAL,
                    $orderId,
                    $over,
                    sprintf('成功支付合计 %.4f 超过订单应付 %.4f，超付 %.4f', $paidSum, $total, $over)
                );
            } else {
                $expectedPaid = $this->expectsPayment($order);
                if ($expectedPaid && $total > $this->tolerance && $paidSum <= $this->tolerance) {
                    $this->pushFinding(
                        $findings,
                        self::CODE_PAYMENT_MISSING,
                        self::SEVERITY_CRITICAL,
                        $orderId,
                        $total - $paidSum,
                        sprintf(
                            '订单状态为 %s、应付 %.4f，但没有任何成功支付',
                            $order['status'] !== '' ? $order['status'] : 'unknown',
                            $total
                        )
                    );
                } elseif ($expectedPaid && $this->exceedsTolerance($total - $paidSum)) {
                    $short = $total - $paidSum;
                    $this->pushFinding(
                        $findings,
                        self::CODE_UNDERPAYMENT,
                        self::SEVERITY_WARNING,
                        $orderId,
                        $short,
                        sprintf('成功支付合计 %.4f 少于订单应付 %.4f，少付 %.4f', $paidSum, $total, $short)
                    );
                }
            }

            if ($order['paid_amount'] !== null && $this->differsByMoreThanTolerance($order['paid_amount'] - $paidSum)) {
                $diff = $order['paid_amount'] - $paidSum;
                $this->pushFinding(
                    $findings,
                    self::CODE_ORDER_PAID_MISMATCH,
                    self::SEVERITY_WARNING,
                    $orderId,
                    $diff,
                    sprintf(
                        '订单冗余 paid_amount %.4f 与成功支付合计 %.4f 不一致，差异 %.4f',
                        $order['paid_amount'],
                        $paidSum,
                        $diff
                    )
                );
            }

            if ($this->exceedsTolerance($refundSum - $paidSum)) {
                $over = $refundSum - $paidSum;
                $this->pushFinding(
                    $findings,
                    self::CODE_REFUND_OVERPAY,
                    self::SEVERITY_CRITICAL,
                    $orderId,
                    $over,
                    sprintf('成功退款合计 %.4f 超过成功支付合计 %.4f，超额退款 %.4f', $refundSum, $paidSum, $over)
                );
            } elseif ($refundSum > 0.0) {
                // 订单整体未超退时，再检查单笔支付是否被超退。
                $refundsByPaymentForOrder = [];
                foreach ($orderRefunds as $refund) {
                    if ($refund['payment_id'] !== '') {
                        $refundsByPaymentForOrder[$refund['payment_id']][] = $refund;
                    }
                }
                foreach ($refundsByPaymentForOrder as $paymentId => $paymentRefunds) {
                    $paymentRows = $paymentsByPaymentId[$paymentId] ?? [];
                    $refundedForPayment = $this->sumAmounts($paymentRefunds);
                    if ($paymentRows === []) {
                        $this->pushFinding(
                            $findings,
                            self::CODE_PAYMENT_MISSING,
                            self::SEVERITY_CRITICAL,
                            $orderId,
                            $refundedForPayment,
                            sprintf('退款引用的支付单 %s 不存在或未成功', $paymentId)
                        );
                        continue;
                    }
                    if (count($paymentRows) !== 1) {
                        continue; // 重复支付已单独报告，避免重复归责。
                    }
                    $payment = $paymentRows[0];
                    if ($payment['order_id'] !== $orderId) {
                        $this->pushFinding(
                            $findings,
                            self::CODE_REFUND_PAYMENT_MISMATCH,
                            self::SEVERITY_CRITICAL,
                            $orderId,
                            $refundedForPayment,
                            sprintf(
                                '退款属于订单 %s，但引用的支付单 %s 属于订单 %s',
                                $orderId,
                                $paymentId,
                                $payment['order_id'] !== '' ? $payment['order_id'] : 'unknown'
                            )
                        );
                        continue;
                    }
                    if ($this->exceedsTolerance($refundedForPayment - $payment['amount'])) {
                        $over = $refundedForPayment - $payment['amount'];
                        $this->pushFinding(
                            $findings,
                            self::CODE_REFUND_OVERPAY,
                            self::SEVERITY_CRITICAL,
                            $orderId,
                            $over,
                            sprintf(
                                '支付单 %s 支付 %.4f，累计退款 %.4f，超额退款 %.4f',
                                $paymentId,
                                $payment['amount'],
                                $refundedForPayment,
                                $over
                            )
                        );
                    }
                }
            }

            if ($order['refund_amount'] !== null && $this->differsByMoreThanTolerance($order['refund_amount'] - $refundSum)) {
                $diff = $order['refund_amount'] - $refundSum;
                $this->pushFinding(
                    $findings,
                    self::CODE_ORDER_REFUND_MISMATCH,
                    self::SEVERITY_WARNING,
                    $orderId,
                    $diff,
                    sprintf(
                        '订单冗余 refund_amount %.4f 与成功退款合计 %.4f 不一致，差异 %.4f',
                        $order['refund_amount'],
                        $refundSum,
                        $diff
                    )
                );
            }
        }

        // 4) 结算净额：同时核对结算公式，以及“订单应付 - 费用 - 实际退款”的跨域口径。
        foreach ($settlements as $settlement) {
            $orderId = $settlement['order_id'];
            if (!isset($orders[$orderId])) {
                continue; // 已在 ORDER_MISSING 中报告。
            }
            $order = $orders[$orderId];
            $orderRefundSum = $this->sumAmounts($refundsByOrder[$orderId] ?? []);

            $expectedByFormula = $settlement['gross_amount']
                - $settlement['commission']
                - $settlement['service_fee']
                - $settlement['refund_amount'];
            $expectedByOrder = $order['total']
                - $settlement['commission']
                - $settlement['service_fee']
                - $orderRefundSum;

            $formulaDiff = $settlement['net_amount'] - $expectedByFormula;
            $orderDiff = $settlement['net_amount'] - $expectedByOrder;
            if ($this->differsByMoreThanTolerance($formulaDiff) || $this->differsByMoreThanTolerance($orderDiff)) {
                $primary = abs($formulaDiff) >= abs($orderDiff) ? $formulaDiff : $orderDiff;
                $this->pushFinding(
                    $findings,
                    self::CODE_SETTLEMENT_NET_MISMATCH,
                    self::SEVERITY_CRITICAL,
                    $orderId,
                    $primary,
                    sprintf(
                        '结算净额 %.4f 不一致：按结算公式应为 %.4f（差 %.4f），按订单应付与实际退款应为 %.4f（差 %.4f）',
                        $settlement['net_amount'],
                        $expectedByFormula,
                        $formulaDiff,
                        $expectedByOrder,
                        $orderDiff
                    )
                );
            }

            $grossDiff = $settlement['gross_amount'] - $order['total'];
            if ($this->differsByMoreThanTolerance($grossDiff)) {
                $this->pushFinding(
                    $findings,
                    self::CODE_SETTLEMENT_GROSS_MISMATCH,
                    self::SEVERITY_WARNING,
                    $orderId,
                    $grossDiff,
                    sprintf(
                        '结算 gross_amount %.4f 与订单应付 %.4f 不一致，差异 %.4f',
                        $settlement['gross_amount'],
                        $order['total'],
                        $grossDiff
                    )
                );
            }

            $refundDiff = $settlement['refund_amount'] - $orderRefundSum;
            if ($this->differsByMoreThanTolerance($refundDiff)) {
                $this->pushFinding(
                    $findings,
                    self::CODE_SETTLEMENT_REFUND_MISMATCH,
                    self::SEVERITY_WARNING,
                    $orderId,
                    $refundDiff,
                    sprintf(
                        '结算 refund_amount %.4f 与成功退款合计 %.4f 不一致，差异 %.4f',
                        $settlement['refund_amount'],
                        $orderRefundSum,
                        $refundDiff
                    )
                );
            }
        }

        return $this->finish($findings);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{0: array<string, array{order_id:string,total:float,paid_amount:?float,refund_amount:?float,status:string}>, 1: array<string, string>}
     */
    private function indexOrders(array $rows): array
    {
        $orders = [];
        $aliases = [];
        foreach ($rows as $row) {
            $canonical = '';
            foreach (['order_id', 'order_no', 'id'] as $key) {
                if (!array_key_exists($key, $row)) {
                    continue;
                }
                $canonical = $this->text($row[$key]);
                if ($canonical !== '') {
                    break;
                }
            }
            if ($canonical === '') {
                continue;
            }
            foreach (['order_id', 'order_no', 'id'] as $key) {
                if (!array_key_exists($key, $row)) {
                    continue;
                }
                $alias = $this->text($row[$key]);
                if ($alias !== '') {
                    $aliases[$alias] = $canonical;
                }
            }
            $aliases[$canonical] = $canonical;
            $status = strtolower($this->text($row['status'] ?? ''));
            $orders[$canonical] = [
                'order_id' => $canonical,
                'total' => $this->money($row['total'] ?? $row['payable_amount'] ?? 0),
                'paid_amount' => array_key_exists('paid_amount', $row) ? $this->money($row['paid_amount']) : null,
                'refund_amount' => array_key_exists('refund_amount', $row) ? $this->money($row['refund_amount']) : null,
                'status' => $status,
            ];
        }

        return [$orders, $aliases];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, string> $aliases
     * @return list<array{payment_id:string,order_id:string,amount:float,status:string,external_id:string,idempotency_key:string,_seq:int}>
     */
    private function normalizePayments(array $rows, array $aliases): array
    {
        $payments = [];
        foreach ($rows as $seq => $row) {
            $status = strtolower($this->text($row['status'] ?? 'succeeded'));
            if (!isset(self::PAYMENT_SUCCESS_STATUSES[$status])) {
                continue;
            }
            $payments[] = [
                'payment_id' => $this->text($row['payment_id'] ?? $row['payment_no'] ?? $row['id'] ?? ''),
                'order_id' => $this->orderIdOf($row, $aliases),
                'amount' => $this->money($row['amount'] ?? 0),
                'status' => $status,
                'external_id' => $this->text($row['external_id'] ?? $row['transaction_id'] ?? ''),
                'idempotency_key' => $this->text($row['idempotency_key'] ?? ''),
                '_seq' => $seq,
            ];
        }

        return $payments;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, string> $aliases
     * @return list<array{refund_id:string,payment_id:string,order_id:string,amount:float,status:string,_seq:int}>
     */
    private function normalizeRefunds(array $rows, array $aliases): array
    {
        $refunds = [];
        foreach ($rows as $seq => $row) {
            $status = strtolower($this->text($row['status'] ?? 'succeeded'));
            if (!isset(self::REFUND_SUCCESS_STATUSES[$status])) {
                continue;
            }
            $refunds[] = [
                'refund_id' => $this->text($row['refund_id'] ?? $row['refund_no'] ?? $row['id'] ?? ''),
                'payment_id' => $this->text($row['payment_id'] ?? $row['payment_no'] ?? ''),
                'order_id' => $this->orderIdOf($row, $aliases),
                'amount' => $this->money($row['amount'] ?? 0),
                'status' => $status,
                '_seq' => $seq,
            ];
        }

        return $refunds;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, string> $aliases
     * @return list<array{settlement_id:string,order_id:string,gross_amount:float,commission:float,service_fee:float,refund_amount:float,net_amount:float,_seq:int}>
     */
    private function normalizeSettlements(array $rows, array $aliases): array
    {
        $settlements = [];
        foreach ($rows as $seq => $row) {
            if (strtolower($this->text($row['status'] ?? '')) === 'cancelled') {
                continue;
            }
            $settlements[] = [
                'settlement_id' => $this->text($row['settlement_id'] ?? $row['settlement_no'] ?? $row['id'] ?? ''),
                'order_id' => $this->orderIdOf($row, $aliases),
                'gross_amount' => $this->money($row['gross_amount'] ?? $row['gross'] ?? 0),
                'commission' => $this->money($row['commission'] ?? 0),
                'service_fee' => $this->money($row['service_fee'] ?? 0),
                'refund_amount' => $this->money($row['refund_amount'] ?? 0),
                'net_amount' => $this->money($row['net_amount'] ?? $row['net'] ?? 0),
                '_seq' => $seq,
            ];
        }

        return $settlements;
    }

    /**
     * @param array<string, array{amount:float,payments:int,refunds:int,settlements:int}> $orphans
     */
    private function noteOrphan(array &$orphans, string $orderId, string $source, float $amount): void
    {
        if (!isset($orphans[$orderId])) {
            $orphans[$orderId] = ['amount' => 0.0, 'payments' => 0, 'refunds' => 0, 'settlements' => 0];
        }
        $orphans[$orderId]['amount'] += $amount;
        $orphans[$orderId][$source]++;
    }

    /**
     * @param list<array{code:string,severity:string,order_id:?string,amount:float,message:string}> $findings
     * @param array<string, array{amount:float,payments:int,refunds:int,settlements:int}> $orphans
     */
    private function emitOrphans(array &$findings, array $orphans): void
    {
        foreach ($orphans as $orderId => $stat) {
            $parts = [];
            if ($stat['payments'] > 0) {
                $parts[] = '支付 ' . $stat['payments'] . ' 笔';
            }
            if ($stat['refunds'] > 0) {
                $parts[] = '退款 ' . $stat['refunds'] . ' 笔';
            }
            if ($stat['settlements'] > 0) {
                $parts[] = '结算 ' . $stat['settlements'] . ' 笔';
            }
            $detail = implode('、', $parts);
            $message = $orderId === ''
                ? sprintf('对账记录缺少 order_id，无法关联订单（%s，净额合计 %.4f）', $detail, $stat['amount'])
                : sprintf('引用了不存在的订单 %s（%s，净额合计 %.4f）', $orderId, $detail, $stat['amount']);
            $this->pushFinding(
                $findings,
                self::CODE_ORDER_MISSING,
                self::SEVERITY_CRITICAL,
                $orderId === '' ? null : $orderId,
                $stat['amount'],
                $message
            );
        }
    }

    /**
     * @param list<array{code:string,severity:string,order_id:?string,amount:float,message:string}> $findings
     * @param array<string, bool> $reported
     * @param array<string, list<array{payment_id:string,order_id:string,amount:float,status:string,external_id:string,idempotency_key:string,_seq:int}>> $byPaymentId
     * @param array<string, list<array{payment_id:string,order_id:string,amount:float,status:string,external_id:string,idempotency_key:string,_seq:int}>> $byExternalId
     * @param array<string, list<array{payment_id:string,order_id:string,amount:float,status:string,external_id:string,idempotency_key:string,_seq:int}>> $byIdempotencyKey
     */
    private function detectDuplicatePayments(
        array &$findings,
        array &$reported,
        array $byPaymentId,
        array $byExternalId,
        array $byIdempotencyKey
    ): void {
        foreach ($byPaymentId as $paymentId => $group) {
            if (count($group) < 2) {
                continue;
            }
            $this->pushDuplicateGroup($findings, $reported, $group, 'payment_id', '支付单号', $paymentId, true);
        }
        foreach ($byExternalId as $externalId => $group) {
            if (count($group) < 2) {
                continue;
            }
            $this->pushDuplicateGroup($findings, $reported, $group, 'external_id', '外部流水号', $externalId, false);
        }
        foreach ($byIdempotencyKey as $idempotencyKey => $group) {
            if (count($group) < 2) {
                continue;
            }
            $this->pushDuplicateGroup($findings, $reported, $group, 'idempotency_key', '幂等键', $idempotencyKey, false);
        }
    }

    /**
     * @param list<array{code:string,severity:string,order_id:?string,amount:float,message:string}> $findings
     * @param array<string, bool> $reported
     * @param list<array{payment_id:string,order_id:string,amount:float,status:string,external_id:string,idempotency_key:string,_seq:int}> $group
     */
    private function pushDuplicateGroup(
        array &$findings,
        array &$reported,
        array $group,
        string $field,
        string $label,
        string $identifier,
        bool $isPaymentIdGroup
    ): void {
        $seqs = array_map(static fn (array $payment): int => (int) $payment['_seq'], $group);
        sort($seqs);
        $signature = $field . ':' . implode(',', $seqs);
        if (isset($reported[$signature])) {
            return;
        }
        $reported[$signature] = true;

        if (!$isPaymentIdGroup) {
            // 同一 payment_id 的重复已由 payment_id 分组报告，避免同一批记录重复报。
            $ids = [];
            foreach ($group as $payment) {
                if ($payment['payment_id'] === '') {
                    $ids = [];
                    break;
                }
                $ids[$payment['payment_id']] = true;
            }
            if (count($ids) === 1) {
                return;
            }
        }

        $byOrder = [];
        foreach ($group as $payment) {
            $byOrder[$payment['order_id']][] = $payment;
        }

        if (count($byOrder) === 1) {
            $orderId = $group[0]['order_id'];
            $total = $this->sumAmounts($group);
            $extra = $total - $group[0]['amount'];
            if ($extra <= $this->tolerance) {
                return;
            }
            $this->pushFinding(
                $findings,
                self::CODE_DUPLICATE_PAYMENT,
                self::SEVERITY_CRITICAL,
                $orderId === '' ? null : $orderId,
                $extra,
                sprintf('%s %s 被重复用于成功支付 %d 次，重复金额 %.4f', $label, $identifier, count($group), $extra)
            );

            return;
        }

        foreach ($byOrder as $orderId => $orderPayments) {
            $amount = $this->sumAmounts($orderPayments);
            $this->pushFinding(
                $findings,
                self::CODE_DUPLICATE_PAYMENT,
                self::SEVERITY_CRITICAL,
                $orderId === '' ? null : $orderId,
                $amount,
                sprintf(
                    '%s %s 同时关联 %d 个订单，本订单涉及 %.4f，需人工确认支付归属',
                    $label,
                    $identifier,
                    count($byOrder),
                    $amount
                )
            );
        }
    }

    /**
     * @param array{order_id:string,total:float,paid_amount:?float,refund_amount:?float,status:string} $order
     */
    private function expectsPayment(array $order): bool
    {
        if ($order['status'] !== '' && isset(self::PAID_ORDER_STATUSES[$order['status']])) {
            return true;
        }

        return $order['paid_amount'] !== null && $order['paid_amount'] > $this->tolerance;
    }

    /** 正向超额：用于超付、少付、超退等有方向的判断。 */
    private function exceedsTolerance(float $diff): bool
    {
        return $diff > $this->tolerance + self::FLOAT_EPSILON;
    }

    /** 双向差异：用于冗余字段、结算净额等不允许正负偏差的判断。 */
    private function differsByMoreThanTolerance(float $diff): bool
    {
        return abs($diff) > $this->tolerance + self::FLOAT_EPSILON;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, string> $aliases
     */
    private function orderIdOf(array $row, array $aliases): string
    {
        foreach (['order_id', 'order_no'] as $key) {
            if (!array_key_exists($key, $row)) {
                continue;
            }
            $raw = $this->text($row[$key]);
            if ($raw === '') {
                return '';
            }

            return $aliases[$raw] ?? $raw;
        }

        return '';
    }

    /** @param list<array<string, mixed>> $rows */
    private function sumAmounts(array $rows): float
    {
        $sum = 0.0;
        foreach ($rows as $row) {
            $sum += (float) ($row['amount'] ?? 0.0);
        }

        return $sum;
    }

    /**
     * @param list<array{code:string,severity:string,order_id:?string,amount:float,message:string}> $findings
     */
    private function pushFinding(
        array &$findings,
        string $code,
        string $severity,
        ?string $orderId,
        float $amount,
        string $message
    ): void {
        $findings[] = [
            'code' => $code,
            'severity' => $severity,
            'order_id' => $orderId,
            'amount' => round(abs($amount), 4),
            'message' => $message,
        ];
    }

    /**
     * @param list<array{code:string,severity:string,order_id:?string,amount:float,message:string}> $findings
     * @return array{
     *   findings: list<array{code:string,severity:string,order_id:?string,amount:float,message:string}>,
     *   summary: array{critical:int,warning:int,ok:bool}
     * }
     */
    private function finish(array $findings): array
    {
        usort($findings, static function (array $a, array $b): int {
            $rank = [self::SEVERITY_CRITICAL => 0, self::SEVERITY_WARNING => 1];

            return [
                $rank[$a['severity']] ?? 9,
                $a['code'],
                $a['order_id'] ?? '',
            ] <=> [
                $rank[$b['severity']] ?? 9,
                $b['code'],
                $b['order_id'] ?? '',
            ];
        });

        $critical = 0;
        $warning = 0;
        foreach ($findings as $finding) {
            if ($finding['severity'] === self::SEVERITY_CRITICAL) {
                $critical++;
            } else {
                $warning++;
            }
        }

        return [
            'findings' => $findings,
            'summary' => [
                'critical' => $critical,
                'warning' => $warning,
                'ok' => $critical === 0 && $warning === 0,
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function rows(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $rows = [];
        foreach ($value as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function text(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }
        if (is_int($value) || is_float($value)) {
            return trim((string) $value);
        }

        return '';
    }

    private function money(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (is_string($value)) {
            $trimmed = trim($value);
            if (is_numeric($trimmed)) {
                return (float) $trimmed;
            }
        }

        return 0.0;
    }
}
