<?php
declare(strict_types=1);

/**
 * 库存计价领域服务（Inventory Valuation，PHP 8.4，无 Composer，纯数组输入/输出）。
 *
 * 支持两种计价方法：
 *  - fifo：先进先出（FIFO），按成本层逐层出账；
 *  - moving_average：移动加权平均，按「物料 + 仓库」的移动平均单价出账。
 *
 * 覆盖库存成本场景：入库、出库（COGS）、退货入库、采购退货出库、仓间调拨。
 * 同时输出：成本明细（逐笔 + 成本层 / 批次拆分）、期末库存金额、单位成本、
 * 物料汇总、调拨成本、成本守恒校验。
 *
 * 只读边界：
 *  - 不注入数据库连接、不执行任何 SQL、不改变真实库存与真实成本；
 *  - 输出仅是「待应用」的计价结果与落库映射行；
 *  - 由上层在单个数据库事务内落到 sc_inventory_lot / sc_inventory_txn，
 *    事务边界与映射见 docs/INVENTORY-VALUATION.md。
 *
 * 输入契约（详见 docs/INVENTORY-VALUATION.md）：
 *  lots = [[id, material_part, warehouse?, lot_no?, quantity?, unit_cost?, received_at?, status?], ...]
 *  txns = [[id, type, material_part, warehouse?, quantity, unit_cost?, lot_id?, lot_no?,
 *           transfer_id?, ref_txn_id?, ref_type?, ref_id?, project_id?, occurred_at?, note?], ...]
 *  type ∈ receive / issue / return / return_out / transfer_out / transfer_in
 *
 * 计价规则声明：
 *  - 期初批次的 received_at 只用于 FIFO 层排序；后续交易按输入顺序视为过账顺序；
 *  - 退货入库 `return` 必须有成本依据：显式 unit_cost，或 ref_txn_id 引用此前的出库交易；
 *  - 调拨必须成对（transfer_out 先于 transfer_in，数量一致、成本随货结转，不产生损益）；
 *  - 批次不足 / 负库存一律拒绝（抛 InventoryValuationException），不会静默挂账。
 */
final class InventoryValuationException extends RuntimeException
{
}

final class InventoryValuation
{
    public const METHOD_FIFO = 'fifo';
    public const METHOD_MOVING_AVERAGE = 'moving_average';

    public const TYPE_RECEIVE = 'receive';
    public const TYPE_ISSUE = 'issue';
    public const TYPE_RETURN = 'return';
    public const TYPE_RETURN_OUT = 'return_out';
    public const TYPE_TRANSFER_OUT = 'transfer_out';
    public const TYPE_TRANSFER_IN = 'transfer_in';

    private const METHODS = [self::METHOD_FIFO, self::METHOD_MOVING_AVERAGE];

    private const TYPES = [
        self::TYPE_RECEIVE,
        self::TYPE_ISSUE,
        self::TYPE_RETURN,
        self::TYPE_RETURN_OUT,
        self::TYPE_TRANSFER_OUT,
        self::TYPE_TRANSFER_IN,
    ];

    private const VALID_LOT_STATUS = ['available', 'quarantine', 'blocked', 'scrapped'];

    private const QTY_SCALE = 4;
    private const MONEY_SCALE = 2;
    private const UNIT_SCALE = 4;

    private const EPS = 1.0e-9;
    private const BALANCE_EPS = 1.0e-6;

    private const DEFAULT_WAREHOUSE = 'DEFAULT';

    private readonly string $method;
    private readonly string $now;

    /** @var array<string,array<string,mixed>> transfer_id => 调拨对 */
    private array $transfers = [];

    /** @var array<int,array<string,mixed>> txn_id => 出库成本，供退货引用 */
    private array $outUnitCosts = [];

    /** @var array<int,string> */
    private array $warnings = [];

    private int $layerSeq = 0;

    /**
     * @param array<string,mixed> $options {
     *     method?: 'fifo'|'moving_average',
     *     now?: string
     * }
     */
    public function __construct(array $options = [])
    {
        $method = strtolower(trim((string) ($options['method'] ?? self::METHOD_FIFO)));
        if (!in_array($method, self::METHODS, true)) {
            throw new InvalidArgumentException(
                '未知计价方法：' . $method . '（可选 ' . implode(' / ', self::METHODS) . '）'
            );
        }
        $now = trim((string) ($options['now'] ?? date('Y-m-d H:i:s')));
        $timestamp = strtotime($now);
        if ($timestamp === false) {
            throw new InvalidArgumentException('now 时间格式非法：' . $now);
        }
        $this->method = $method;
        $this->now = date('Y-m-d H:i:s', $timestamp);
    }

    public function method(): string
    {
        return $this->method;
    }

    /**
     * 计算一段库存账的成本（幂等、只读、不写库）。
     *
     * @param array<int,array<string,mixed>> $lots 期初 / 已有批次余额
     * @param array<int,array<string,mixed>> $transactions 按过账顺序排列的库存交易
     * @return array<string,mixed>
     */
    public function value(array $lots, array $transactions): array
    {
        $this->warnings = [];
        $this->transfers = [];
        $this->outUnitCosts = [];
        $this->layerSeq = 0;

        $openingLots = $this->normalizeLots($lots);
        $txnRows = $this->normalizeTransactions($transactions);

        /** @var array<string,array<string,mixed>> $scopes */
        $scopes = [];
        /** @var array<string,array<string,mixed>> $materials */
        $materials = [];
        $openingQty = 0.0;
        $openingValue = 0.0;

        foreach ($openingLots as $lot) {
            $key = self::scopeKey($lot['material_part'], $lot['warehouse']);
            if (!isset($scopes[$key])) {
                $scopes[$key] = $this->newScope($lot['material_part'], $lot['warehouse']);
            }
            $scope = &$scopes[$key];
            $lotValue = $lot['quantity'] * $lot['unit_cost'];
            $scope['qty'] = self::qty($scope['qty'] + $lot['quantity']);
            $scope['value'] += $lotValue;
            $scope['opening_qty'] = self::qty($scope['opening_qty'] + $lot['quantity']);
            $scope['opening_value'] += $lotValue;
            if ($lot['quantity'] > self::EPS) {
                $scope['layers'][] = [
                    'lot_id' => $lot['id'],
                    'lot_no' => $lot['lot_no'],
                    'remaining' => $lot['quantity'],
                    'unit_cost' => $lot['unit_cost'],
                    'source' => 'opening',
                    'received_at' => $lot['received_at'],
                    'seq' => $this->layerSeq++,
                ];
            }
            unset($scope);

            $openingQty = self::qty($openingQty + $lot['quantity']);
            $openingValue += $lotValue;
            $this->ensureMaterial($materials, $lot['material_part']);
            $materials[$lot['material_part']]['opening_qty'] = self::qty(
                $materials[$lot['material_part']]['opening_qty'] + $lot['quantity']
            );
            $materials[$lot['material_part']]['opening_value'] += $lotValue;
        }

        // 期初批次按收货时间排序，形成 FIFO 层顺序（后续入库按过账顺序追加）。
        foreach (array_keys($scopes) as $key) {
            usort($scopes[$key]['layers'], self::compareLayers(...));
        }

        $sums = [
            'received_qty' => 0.0,
            'received_value' => 0.0,
            'issued_qty' => 0.0,
            'cogs' => 0.0,
            'returned_qty' => 0.0,
            'returned_value' => 0.0,
            'return_out_qty' => 0.0,
            'return_out_value' => 0.0,
            'transfer_in_qty' => 0.0,
            'transfer_in_value' => 0.0,
            'transfer_out_qty' => 0.0,
            'transfer_out_value' => 0.0,
        ];

        $details = [];
        $seq = 0;

        foreach ($txnRows as $txn) {
            $seq++;
            $material = $txn['material_part'];
            $warehouse = $txn['warehouse'];
            $key = self::scopeKey($material, $warehouse);
            if (!isset($scopes[$key])) {
                $scopes[$key] = $this->newScope($material, $warehouse);
            }
            $scope = &$scopes[$key];
            $this->ensureMaterial($materials, $material);

            $type = $txn['type'];
            $quantity = $txn['quantity'];
            $qtyBefore = $scope['qty'];
            $valueBefore = $scope['value'];

            if ($type === self::TYPE_RECEIVE || $type === self::TYPE_RETURN) {
                if ($type === self::TYPE_RECEIVE) {
                    $unitCost = $txn['unit_cost'] ?? 0.0;
                    $costBasis = 'given';
                    if ($unitCost <= self::EPS) {
                        $this->warnings[] = '入库交易 #' . $txn['id']
                            . ' 单位成本为 0，请确认是否为免费样品 / 赠品';
                    }
                } else {
                    [$unitCost, $costBasis] = $this->resolveReturnUnitCost($txn);
                }
                $amount = $quantity * $unitCost;
                $scope['qty'] = self::qty($scope['qty'] + $quantity);
                $scope['value'] += $amount;
                $scope['in_qty'] = self::qty($scope['in_qty'] + $quantity);
                $scope['in_value'] += $amount;
                $lotLabel = $this->pushLayer(
                    $scope,
                    $txn,
                    $unitCost,
                    $type === self::TYPE_RECEIVE ? 'receive' : 'return'
                );

                $sumKey = $type === self::TYPE_RECEIVE ? 'received' : 'returned';
                $sums[$sumKey . '_qty'] = self::qty($sums[$sumKey . '_qty'] + $quantity);
                $sums[$sumKey . '_value'] += $amount;
                $materials[$material][$sumKey . '_qty'] = self::qty(
                    $materials[$material][$sumKey . '_qty'] + $quantity
                );
                $materials[$material][$sumKey . '_value'] += $amount;

                $details[] = $this->buildDetail(
                    $txn,
                    $seq,
                    'in',
                    $quantity,
                    $unitCost,
                    $amount,
                    $costBasis,
                    $qtyBefore,
                    $valueBefore,
                    $scope,
                    [],
                    $txn['lot_id'],
                    $lotLabel
                );
            } elseif ($type === self::TYPE_TRANSFER_IN) {
                $carried = $this->registerTransferIn($txn, $quantity);
                $unitCost = $carried['unit_cost'];
                if ($txn['unit_cost'] !== null && !self::near($txn['unit_cost'], $unitCost, 0.0001)) {
                    throw new InventoryValuationException(
                        '调拨入库交易 #' . $txn['id'] . ' 的 unit_cost 与对应出库成本不一致'
                    );
                }
                $amount = $quantity * $unitCost;
                $scope['qty'] = self::qty($scope['qty'] + $quantity);
                $scope['value'] += $amount;
                $scope['in_qty'] = self::qty($scope['in_qty'] + $quantity);
                $scope['in_value'] += $amount;
                $lotLabel = $this->pushLayer($scope, $txn, $unitCost, 'transfer_in');

                $sums['transfer_in_qty'] = self::qty($sums['transfer_in_qty'] + $quantity);
                $sums['transfer_in_value'] += $amount;
                $materials[$material]['transfer_in_qty'] = self::qty(
                    $materials[$material]['transfer_in_qty'] + $quantity
                );
                $materials[$material]['transfer_in_value'] += $amount;

                $details[] = $this->buildDetail(
                    $txn,
                    $seq,
                    'in',
                    $quantity,
                    $unitCost,
                    $amount,
                    'transfer_pair',
                    $qtyBefore,
                    $valueBefore,
                    $scope,
                    [],
                    $txn['lot_id'],
                    $lotLabel
                );
            } else {
                // issue / return_out / transfer_out：按计价方法确定出库成本。
                $this->assertStock($scope, $quantity, $txn);
                $avgUnitCost = $scope['qty'] > self::EPS ? $scope['value'] / $scope['qty'] : 0.0;
                $pieces = $this->consumeQuantity($scope, $quantity);

                $costLayers = [];
                $amount = 0.0;
                if ($this->method === self::METHOD_FIFO) {
                    foreach ($pieces as $piece) {
                        $layerAmount = $piece['quantity'] * $piece['layer_unit_cost'];
                        $amount += $layerAmount;
                        $costLayers[] = [
                            'lot_id' => $piece['lot_id'],
                            'lot_no' => $piece['lot_no'],
                            'source' => $piece['source'],
                            'quantity' => self::qty($piece['quantity']),
                            'unit_cost' => self::unit($piece['layer_unit_cost']),
                            'layer_unit_cost' => self::unit($piece['layer_unit_cost']),
                            'amount' => self::money($layerAmount),
                        ];
                    }
                    $unitCost = $quantity > self::EPS ? $amount / $quantity : 0.0;
                    $costBasis = 'fifo_layer';
                } else {
                    $unitCost = $avgUnitCost;
                    $amount = $quantity * $unitCost;
                    foreach ($pieces as $piece) {
                        $costLayers[] = [
                            'lot_id' => $piece['lot_id'],
                            'lot_no' => $piece['lot_no'],
                            'source' => $piece['source'],
                            'quantity' => self::qty($piece['quantity']),
                            'unit_cost' => self::unit($unitCost),
                            'layer_unit_cost' => self::unit($piece['layer_unit_cost']),
                            'amount' => self::money($piece['quantity'] * $unitCost),
                        ];
                    }
                    $costBasis = 'moving_average';
                }

                $scope['qty'] = self::qty($scope['qty'] - $quantity);
                $scope['value'] -= $amount;
                if ($scope['qty'] <= self::EPS) {
                    $scope['qty'] = 0.0;
                    $scope['value'] = 0.0;
                }
                if ($scope['value'] < -self::BALANCE_EPS) {
                    throw new InventoryValuationException('计价异常：出库后库存金额出现负数');
                }
                if (abs($scope['value']) <= self::EPS) {
                    $scope['value'] = 0.0;
                }
                $scope['out_qty'] = self::qty($scope['out_qty'] + $quantity);
                $scope['out_value'] += $amount;

                if ($type === self::TYPE_ISSUE || $type === self::TYPE_RETURN_OUT) {
                    if ($type === self::TYPE_ISSUE) {
                        $sums['issued_qty'] = self::qty($sums['issued_qty'] + $quantity);
                        $sums['cogs'] += $amount;
                        $materials[$material]['issued_qty'] = self::qty(
                            $materials[$material]['issued_qty'] + $quantity
                        );
                        $materials[$material]['cogs'] += $amount;
                    } else {
                        $sums['return_out_qty'] = self::qty($sums['return_out_qty'] + $quantity);
                        $sums['return_out_value'] += $amount;
                        $materials[$material]['return_out_qty'] = self::qty(
                            $materials[$material]['return_out_qty'] + $quantity
                        );
                        $materials[$material]['return_out_value'] += $amount;
                    }
                    $this->outUnitCosts[$txn['id']] = [
                        'unit_cost' => $unitCost,
                        'material_part' => $material,
                    ];
                } else {
                    $sums['transfer_out_qty'] = self::qty($sums['transfer_out_qty'] + $quantity);
                    $sums['transfer_out_value'] += $amount;
                    $materials[$material]['transfer_out_qty'] = self::qty(
                        $materials[$material]['transfer_out_qty'] + $quantity
                    );
                    $materials[$material]['transfer_out_value'] += $amount;
                    $this->registerTransferOut($txn, $quantity, $unitCost, $amount);
                }

                $details[] = $this->buildDetail(
                    $txn,
                    $seq,
                    'out',
                    $quantity,
                    $unitCost,
                    $amount,
                    $costBasis,
                    $qtyBefore,
                    $valueBefore,
                    $scope,
                    $costLayers,
                    null,
                    null
                );
            }

            unset($scope);
        }

        // 调拨必须成对：有出必有入。
        foreach ($this->transfers as $transfer) {
            if ($transfer['in_txn_id'] === null || $transfer['to_warehouse'] === null) {
                throw new InventoryValuationException(
                    '调拨出库缺少对应的入库行（transfer_id=' . $transfer['transfer_id'] . '）'
                );
            }
        }

        $endingQty = 0.0;
        $endingValue = 0.0;
        $lotRows = [];
        $perScopeQty = true;
        $perScopeValue = true;
        $noNegativeQty = true;
        $noNegativeValue = true;
        $layersQtyOk = true;
        $fifoValueOk = true;

        foreach ($scopes as $scope) {
            $unitCost = $scope['qty'] > self::EPS ? $scope['value'] / $scope['qty'] : 0.0;

            $layerQty = 0.0;
            $layerValue = 0.0;
            foreach ($scope['layers'] as $layer) {
                if ($layer['remaining'] <= self::EPS) {
                    continue;
                }
                $layerUnit = $this->method === self::METHOD_FIFO ? $layer['unit_cost'] : $unitCost;
                $value = $layer['remaining'] * $layerUnit;
                $layerQty += $layer['remaining'];
                $layerValue += $value;
                $lotRows[] = [
                    'lot_id' => $layer['lot_id'],
                    'material_part' => $scope['material_part'],
                    'warehouse' => $scope['warehouse'],
                    'lot_no' => $layer['lot_no'],
                    'quantity' => self::qty($layer['remaining']),
                    'unit_cost' => self::unit($layerUnit),
                    'layer_unit_cost' => self::unit($layer['unit_cost']),
                    'value' => self::money($value),
                    'source' => $layer['source'],
                    'received_at' => $layer['received_at'],
                    'method' => $this->method,
                ];
            }

            $endingQty = self::qty($endingQty + $scope['qty']);
            $endingValue += $scope['value'];
            $this->ensureMaterial($materials, $scope['material_part']);
            $materials[$scope['material_part']]['ending_qty'] = self::qty(
                $materials[$scope['material_part']]['ending_qty'] + $scope['qty']
            );
            $materials[$scope['material_part']]['ending_value'] += $scope['value'];

            if (!self::near($scope['opening_qty'] + $scope['in_qty'], $scope['out_qty'] + $scope['qty'])) {
                $perScopeQty = false;
            }
            if (!self::near($scope['opening_value'] + $scope['in_value'], $scope['out_value'] + $scope['value'])) {
                $perScopeValue = false;
            }
            if ($scope['qty'] < -self::EPS) {
                $noNegativeQty = false;
            }
            if ($scope['value'] < -self::BALANCE_EPS) {
                $noNegativeValue = false;
            }
            if (!self::near($layerQty, $scope['qty'])) {
                $layersQtyOk = false;
            }
            if ($this->method === self::METHOD_FIFO && !self::near($layerValue, $scope['value'])) {
                $fifoValueOk = false;
            }
        }

        usort($lotRows, static function (array $a, array $b): int {
            $cmp = strcmp($a['material_part'], $b['material_part']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcmp($a['warehouse'], $b['warehouse']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return strcmp($a['lot_no'], $b['lot_no']);
        });

        $qtyIn = $openingQty + $sums['received_qty'] + $sums['returned_qty'] + $sums['transfer_in_qty'];
        $qtyOut = $sums['issued_qty'] + $sums['return_out_qty'] + $sums['transfer_out_qty'] + $endingQty;
        $valueIn = $openingValue + $sums['received_value'] + $sums['returned_value']
            + $sums['transfer_in_value'];
        $valueOut = $sums['cogs'] + $sums['return_out_value'] + $sums['transfer_out_value'] + $endingValue;

        $transferPaired = true;
        foreach ($this->transfers as $transfer) {
            if ($transfer['in_txn_id'] === null || $transfer['to_warehouse'] === null) {
                $transferPaired = false;
            }
        }

        $checks = [
            'qty_balance' => self::near($qtyIn, $qtyOut),
            'value_balance' => self::near($valueIn, $valueOut),
            'per_scope_balance' => $perScopeQty,
            'per_scope_value_balance' => $perScopeValue,
            'no_negative_stock' => $noNegativeQty,
            'no_negative_value' => $noNegativeValue,
            'layers_qty_reconcile' => $layersQtyOk,
            'fifo_layer_value_reconcile' => $this->method === self::METHOD_FIFO ? $fifoValueOk : true,
            'transfer_paired' => $transferPaired,
            'transfer_value_balance' => self::near(
                $sums['transfer_out_value'],
                $sums['transfer_in_value']
            ),
            'cogs_non_negative' => $sums['cogs'] >= -self::EPS,
        ];

        $materialRows = [];
        foreach ($materials as $material) {
            $openingUnit = $material['opening_qty'] > self::EPS
                ? $material['opening_value'] / $material['opening_qty']
                : 0.0;
            $endingUnit = $material['ending_qty'] > self::EPS
                ? $material['ending_value'] / $material['ending_qty']
                : 0.0;
            $materialRows[] = [
                'material_part' => $material['material_part'],
                'opening_qty' => self::qty($material['opening_qty']),
                'opening_value' => self::money($material['opening_value']),
                'opening_unit_cost' => self::unit($openingUnit),
                'received_qty' => self::qty($material['received_qty']),
                'received_value' => self::money($material['received_value']),
                'issued_qty' => self::qty($material['issued_qty']),
                'cogs' => self::money($material['cogs']),
                'returned_qty' => self::qty($material['returned_qty']),
                'returned_value' => self::money($material['returned_value']),
                'return_out_qty' => self::qty($material['return_out_qty']),
                'return_out_value' => self::money($material['return_out_value']),
                'transfer_in_qty' => self::qty($material['transfer_in_qty']),
                'transfer_in_value' => self::money($material['transfer_in_value']),
                'transfer_out_qty' => self::qty($material['transfer_out_qty']),
                'transfer_out_value' => self::money($material['transfer_out_value']),
                'ending_qty' => self::qty($material['ending_qty']),
                'ending_value' => self::money($material['ending_value']),
                'ending_unit_cost' => self::unit($endingUnit),
            ];
        }
        usort($materialRows, static fn (array $a, array $b): int => strcmp(
            $a['material_part'],
            $b['material_part']
        ));

        $transferRows = [];
        foreach ($this->transfers as $transfer) {
            $transferRows[] = [
                'transfer_id' => $transfer['transfer_id'],
                'material_part' => $transfer['material_part'],
                'from_warehouse' => $transfer['from_warehouse'],
                'to_warehouse' => $transfer['to_warehouse'],
                'quantity' => self::qty($transfer['quantity']),
                'unit_cost' => self::unit($transfer['unit_cost']),
                'value' => self::money($transfer['value']),
                'out_txn_id' => $transfer['out_txn_id'],
                'in_txn_id' => $transfer['in_txn_id'],
                'paired' => $transfer['in_txn_id'] !== null,
                'value_moved' => true,
            ];
        }

        $openingUnit = $openingQty > self::EPS ? $openingValue / $openingQty : 0.0;
        $endingUnit = $endingQty > self::EPS ? $endingValue / $endingQty : 0.0;

        return [
            'method' => $this->method,
            'generated_at' => $this->now,
            'read_only' => true,
            'executed' => false,
            'requires_db_transaction' => true,
            'input' => [
                'lots' => count($openingLots),
                'transactions' => count($txnRows),
            ],
            'opening' => [
                'quantity' => self::qty($openingQty),
                'value' => self::money($openingValue),
                'unit_cost' => self::unit($openingUnit),
            ],
            'details' => $details,
            'materials' => $materialRows,
            'lots' => $lotRows,
            'transfers' => $transferRows,
            'totals' => [
                'opening_qty' => self::qty($openingQty),
                'opening_value' => self::money($openingValue),
                'received_qty' => self::qty($sums['received_qty']),
                'received_value' => self::money($sums['received_value']),
                'issued_qty' => self::qty($sums['issued_qty']),
                'cogs' => self::money($sums['cogs']),
                'returned_qty' => self::qty($sums['returned_qty']),
                'returned_value' => self::money($sums['returned_value']),
                'return_out_qty' => self::qty($sums['return_out_qty']),
                'return_out_value' => self::money($sums['return_out_value']),
                'transfer_in_qty' => self::qty($sums['transfer_in_qty']),
                'transfer_in_value' => self::money($sums['transfer_in_value']),
                'transfer_out_qty' => self::qty($sums['transfer_out_qty']),
                'transfer_out_value' => self::money($sums['transfer_out_value']),
                'transfer_qty' => self::qty($sums['transfer_out_qty']),
                'transfer_value' => self::money($sums['transfer_out_value']),
                'ending_qty' => self::qty($endingQty),
                'ending_value' => self::money($endingValue),
                'ending_unit_cost' => self::unit($endingUnit),
                'txn_count' => count($details),
                'material_count' => count($materialRows),
                'lot_count' => count($lotRows),
            ],
            'conservation' => [
                'balanced' => !in_array(false, $checks, true),
                'checks' => $checks,
            ],
            'warnings' => array_values(array_unique($this->warnings)),
        ];
    }

    /**
     * 计价结果 → sc_inventory_lot 期末余额待更新行（仅映射，不执行）。
     *
     * 同一批次（lot_id 或 lot_no）的多个成本层会聚合为一行：
     * quantity = 期末数量，value = 期末金额，unit_cost = value / quantity。
     *
     * @param array<string,mixed> $result value() 的返回值
     * @return array<int,array<string,mixed>>
     */
    public function lotRows(array $result): array
    {
        $grouped = [];
        foreach ($result['lots'] ?? [] as $lot) {
            $lotNo = (string) ($lot['lot_no'] ?? '');
            $lotId = $lot['lot_id'] ?? null;
            $key = (string) ($lot['material_part'] ?? '') . "\0" . (string) ($lot['warehouse'] ?? '')
                . "\0" . ($lotId !== null ? 'id:' . $lotId : 'no:' . $lotNo);
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'lot_id' => $lotId,
                    'material_part' => (string) ($lot['material_part'] ?? ''),
                    'warehouse' => (string) ($lot['warehouse'] ?? ''),
                    'lot_no' => $lotNo,
                    'quantity' => 0.0,
                    'value' => 0.0,
                    'layer_count' => 0,
                    'method' => (string) ($result['method'] ?? ''),
                ];
            }
            $grouped[$key]['quantity'] = self::qty(
                $grouped[$key]['quantity'] + (float) ($lot['quantity'] ?? 0)
            );
            $grouped[$key]['value'] += (float) ($lot['value'] ?? 0);
            $grouped[$key]['layer_count']++;
        }

        $rows = [];
        foreach ($grouped as $row) {
            $unitCost = $row['quantity'] > self::EPS ? $row['value'] / $row['quantity'] : 0.0;
            $rows[] = [
                'lot_id' => $row['lot_id'],
                'material_part' => $row['material_part'],
                'warehouse' => $row['warehouse'],
                'lot_no' => $row['lot_no'],
                'quantity' => self::qty($row['quantity']),
                'unit_cost' => self::unit($unitCost),
                'value' => self::money($row['value']),
                'layer_count' => $row['layer_count'],
                'method' => $row['method'],
                'applied' => false,
            ];
        }
        usort($rows, static function (array $a, array $b): int {
            $cmp = strcmp($a['material_part'], $b['material_part']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcmp($a['warehouse'], $b['warehouse']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return strcmp($a['lot_no'], $b['lot_no']);
        });
        return $rows;
    }

    /**
     * 计价结果 → sc_inventory_txn 待插入流水行（仅映射，不执行）。
     *
     * 出库交易按成本层 / 批次拆成多行（真实库存流水应按批次逐行记账）；
     * unit_cost / amount 是成本快照字段，等待后续迁移补列（见文档第 6 节）。
     *
     * @param array<string,mixed> $result value() 的返回值
     * @return array<int,array<string,mixed>>
     */
    public function txnRows(array $result): array
    {
        $rows = [];
        foreach ($result['details'] ?? [] as $detail) {
            $segments = $detail['cost_layers'] ?? [];
            $txnId = (int) $detail['txn_id'];
            $refType = $detail['ref_type'] ?? self::defaultRefType((string) $detail['type']);
            $refId = $detail['ref_id'] ?? null;
            if ($refId === null) {
                $refId = $detail['transfer_id'] ?? (string) $txnId;
            }
            $base = [
                'source_txn_id' => $txnId,
                'material_part' => $detail['material_part'],
                'warehouse' => $detail['warehouse'],
                'project_id' => $detail['project_id'],
                'ref_type' => $refType,
                'ref_id' => (string) $refId,
                'validated_by' => 'InventoryValuation',
                'applied' => false,
            ];

            if ($detail['direction'] === 'out' && $segments !== []) {
                foreach ($segments as $index => $segment) {
                    $rows[] = $base + [
                        'lot_id' => $segment['lot_id'],
                        'txn_type' => self::mapTxnType((string) $detail['type']),
                        'quantity' => self::qty((float) $segment['quantity']),
                        'unit_cost' => self::unit((float) $segment['unit_cost']),
                        'amount' => self::money((float) $segment['amount']),
                        'cost_basis' => $detail['cost_basis'],
                        'idempotency_key' => 'VAL-' . $txnId . '-' . $index,
                        'note' => '库存计价映射（未执行）：' . $detail['type'],
                    ];
                }
                continue;
            }

            $rows[] = $base + [
                'lot_id' => $detail['lot_id'],
                'txn_type' => self::mapTxnType((string) $detail['type']),
                'quantity' => self::qty((float) $detail['quantity']),
                'unit_cost' => self::unit((float) $detail['unit_cost']),
                'amount' => self::money((float) $detail['amount']),
                'cost_basis' => $detail['cost_basis'],
                'idempotency_key' => 'VAL-' . $txnId,
                'note' => '库存计价映射（未执行）：' . $detail['type'],
            ];
        }
        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $lots
     * @return array<int,array<string,mixed>>
     */
    private function normalizeLots(array $lots): array
    {
        $rows = [];
        $seenIds = [];
        $seenLotKeys = [];
        foreach (array_values($lots) as $lot) {
            if (!is_array($lot)) {
                throw new InvalidArgumentException('库存批次必须是数组');
            }
            $id = $this->normalizeId($lot['id'] ?? null, '批次 id');
            if (isset($seenIds[$id])) {
                throw new InvalidArgumentException('重复的批次 id：' . $id);
            }
            $seenIds[$id] = true;

            $part = $this->normalizeText($lot['material_part'] ?? null, '批次 ' . $id . ' 的 material_part', true);
            $warehouse = $this->normalizeText(
                $lot['warehouse'] ?? null,
                '批次 ' . $id . ' 的 warehouse',
                false,
                self::DEFAULT_WAREHOUSE
            );
            $lotNo = $this->normalizeText($lot['lot_no'] ?? null, '批次 ' . $id . ' 的 lot_no', false, 'NA');
            $lotKey = $part . "\0" . $warehouse . "\0" . $lotNo;
            if (isset($seenLotKeys[$lotKey])) {
                throw new InvalidArgumentException(
                    '重复的批次键（material_part + warehouse + lot_no）：'
                    . $part . ' / ' . $warehouse . ' / ' . $lotNo
                );
            }
            $seenLotKeys[$lotKey] = true;

            $quantity = $this->normalizeNumber($lot['quantity'] ?? 0, '批次 ' . $id . ' 的 quantity');
            $unitCost = $this->normalizeNumber($lot['unit_cost'] ?? 0, '批次 ' . $id . ' 的 unit_cost');
            $status = strtolower($this->normalizeText(
                $lot['status'] ?? null,
                '批次 ' . $id . ' 的 status',
                false,
                'available'
            ));
            if (!in_array($status, self::VALID_LOT_STATUS, true)) {
                throw new InvalidArgumentException('批次 ' . $id . ' 的 status 非法：' . $status);
            }
            if ($status !== 'available') {
                $this->warnings[] = '期初批次 ' . $id . ' 状态为 ' . $status
                    . '，仍按账面数量计价（状态过滤由调用方负责）';
            }
            $receivedAt = $this->normalizeDateTime(
                $lot['received_at'] ?? ($lot['created_at'] ?? null),
                '批次 ' . $id . ' 的 received_at'
            );

            $rows[] = [
                'id' => $id,
                'material_part' => $part,
                'warehouse' => $warehouse,
                'lot_no' => $lotNo,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'received_at' => $receivedAt,
                'status' => $status,
            ];
        }
        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $transactions
     * @return array<int,array<string,mixed>>
     */
    private function normalizeTransactions(array $transactions): array
    {
        $rows = [];
        $seen = [];
        foreach (array_values($transactions) as $transaction) {
            if (!is_array($transaction)) {
                throw new InvalidArgumentException('库存交易必须是数组');
            }
            $id = $this->normalizeId($transaction['id'] ?? null, '交易 id');
            if (isset($seen[$id])) {
                throw new InvalidArgumentException('重复的交易 id：' . $id);
            }
            $seen[$id] = true;

            $type = strtolower($this->normalizeText(
                $transaction['type'] ?? null,
                '交易 ' . $id . ' 的 type',
                true
            ));
            if (!in_array($type, self::TYPES, true)) {
                throw new InvalidArgumentException(
                    '交易 ' . $id . ' 的 type 非法：' . $type
                    . '（可选 ' . implode(' / ', self::TYPES) . '）'
                );
            }
            $part = $this->normalizeText(
                $transaction['material_part'] ?? null,
                '交易 ' . $id . ' 的 material_part',
                true
            );
            $warehouse = $this->normalizeText(
                $transaction['warehouse'] ?? null,
                '交易 ' . $id . ' 的 warehouse',
                false,
                self::DEFAULT_WAREHOUSE
            );
            $quantity = $this->normalizeNumber(
                $transaction['quantity'] ?? null,
                '交易 ' . $id . ' 的 quantity',
                true
            );
            $hasUnitCost = array_key_exists('unit_cost', $transaction)
                && $transaction['unit_cost'] !== null
                && $transaction['unit_cost'] !== '';
            $unitCost = $hasUnitCost
                ? $this->normalizeNumber($transaction['unit_cost'], '交易 ' . $id . ' 的 unit_cost')
                : null;
            $lotId = $this->optionalId($transaction['lot_id'] ?? null, '交易 ' . $id . ' 的 lot_id');
            $lotNo = $this->optionalText($transaction['lot_no'] ?? null, '交易 ' . $id . ' 的 lot_no');
            $transferId = $this->optionalText(
                $transaction['transfer_id'] ?? null,
                '交易 ' . $id . ' 的 transfer_id'
            );
            $refTxnId = $this->optionalId(
                $transaction['ref_txn_id'] ?? null,
                '交易 ' . $id . ' 的 ref_txn_id'
            );

            if ($type === self::TYPE_RECEIVE) {
                $unitCost ??= 0.0;
            }
            $isOut = in_array(
                $type,
                [self::TYPE_ISSUE, self::TYPE_RETURN_OUT, self::TYPE_TRANSFER_OUT],
                true
            );
            if ($isOut && $hasUnitCost) {
                throw new InvalidArgumentException(
                    '交易 ' . $id . '（' . $type . '）不接受 unit_cost，出库成本由计价方法确定'
                );
            }
            if ($isOut && $lotId !== null) {
                throw new InvalidArgumentException(
                    '出库交易 ' . $id . ' 不接受 lot_id，批次由计价层按 FIFO 自动扣减'
                );
            }
            if ($type === self::TYPE_TRANSFER_OUT || $type === self::TYPE_TRANSFER_IN) {
                if ($transferId === null) {
                    throw new InvalidArgumentException('调拨交易 ' . $id . ' 必须提供 transfer_id');
                }
            } elseif ($transferId !== null) {
                throw new InvalidArgumentException(
                    '交易 ' . $id . '（' . $type . '）不接受 transfer_id'
                );
            }
            if ($type === self::TYPE_RETURN) {
                if ($unitCost === null && $refTxnId === null) {
                    throw new InventoryValuationException(
                        '退货交易 ' . $id . ' 缺少成本依据（unit_cost 或 ref_txn_id 至少提供一个）'
                    );
                }
            } elseif ($refTxnId !== null) {
                throw new InvalidArgumentException(
                    '交易 ' . $id . '（' . $type . '）不接受 ref_txn_id'
                );
            }

            $refType = $this->optionalText($transaction['ref_type'] ?? null, '交易 ' . $id . ' 的 ref_type');
            $refId = null;
            if (array_key_exists('ref_id', $transaction)
                && $transaction['ref_id'] !== null
                && $transaction['ref_id'] !== ''
            ) {
                if (!is_scalar($transaction['ref_id'])) {
                    throw new InvalidArgumentException('交易 ' . $id . ' 的 ref_id 必须是字符串');
                }
                $refId = trim((string) $transaction['ref_id']);
                if ($refId === '') {
                    $refId = null;
                }
            }
            $projectId = $this->optionalNonNegativeInt(
                $transaction['project_id'] ?? null,
                '交易 ' . $id . ' 的 project_id'
            );
            $occurredAt = $this->normalizeDateTime(
                $transaction['occurred_at'] ?? ($transaction['created_at'] ?? null),
                '交易 ' . $id . ' 的 occurred_at'
            );
            $note = $this->normalizeText($transaction['note'] ?? null, '交易 ' . $id . ' 的 note');

            $rows[] = [
                'id' => $id,
                'type' => $type,
                'material_part' => $part,
                'warehouse' => $warehouse,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'lot_id' => $lotId,
                'lot_no' => $lotNo,
                'transfer_id' => $transferId,
                'ref_txn_id' => $refTxnId,
                'ref_type' => $refType,
                'ref_id' => $refId,
                'project_id' => $projectId,
                'occurred_at' => $occurredAt,
                'note' => $note,
            ];
        }
        return $rows;
    }

    /**
     * 退货入库成本：显式 unit_cost 优先，否则引用此前出库交易的单位成本。
     *
     * @param array<string,mixed> $txn
     * @return array{0: float, 1: string}
     */
    private function resolveReturnUnitCost(array $txn): array
    {
        if ($txn['unit_cost'] !== null) {
            return [(float) $txn['unit_cost'], 'given'];
        }
        $ref = $txn['ref_txn_id'];
        if ($ref === null) {
            throw new InventoryValuationException(
                '退货交易 #' . $txn['id'] . ' 缺少成本依据（unit_cost 或 ref_txn_id）'
            );
        }
        $source = $this->outUnitCosts[$ref] ?? null;
        if ($source === null) {
            throw new InventoryValuationException(
                '退货交易 #' . $txn['id'] . ' 引用的出库交易 #' . $ref . ' 不存在或尚未处理'
            );
        }
        if ($source['material_part'] !== $txn['material_part']) {
            throw new InventoryValuationException(
                '退货交易 #' . $txn['id'] . ' 的物料与引用出库交易 #' . $ref . ' 不一致'
            );
        }
        return [(float) $source['unit_cost'], 'referenced_issue'];
    }

    /**
     * @param array<string,mixed> $scope
     * @param array<string,mixed> $txn
     */
    private function pushLayer(array &$scope, array $txn, float $unitCost, string $source): string
    {
        $lotId = $txn['lot_id'];
        $lotNo = (string) ($txn['lot_no'] ?? '');
        if ($lotNo === '') {
            $lotNo = $lotId !== null ? (string) $lotId : 'TXN-' . $txn['id'];
        }
        $scope['layers'][] = [
            'lot_id' => $lotId,
            'lot_no' => $lotNo,
            'remaining' => self::qty((float) $txn['quantity']),
            'unit_cost' => $unitCost,
            'source' => $source,
            'received_at' => $txn['occurred_at'],
            'seq' => $this->layerSeq++,
        ];
        return $lotNo;
    }

    /**
     * 按 FIFO 扣减物理批次数量（两种计价方法都保留批次追溯），返回被扣减的批次片段。
     *
     * @param array<string,mixed> $scope
     * @return array<int,array<string,mixed>>
     */
    private function consumeQuantity(array &$scope, float $quantity): array
    {
        $pieces = [];
        $left = $quantity;
        foreach ($scope['layers'] as $index => $layer) {
            if ($left <= self::EPS) {
                break;
            }
            $take = min($left, (float) $layer['remaining']);
            if ($take <= self::EPS) {
                continue;
            }
            $scope['layers'][$index]['remaining'] = self::qty((float) $layer['remaining'] - $take);
            $pieces[] = [
                'lot_id' => $layer['lot_id'],
                'lot_no' => $layer['lot_no'],
                'source' => $layer['source'],
                'quantity' => self::qty($take),
                'layer_unit_cost' => (float) $layer['unit_cost'],
            ];
            $left = self::qty($left - $take);
        }
        if ($left > self::EPS) {
            throw new InventoryValuationException('内部计价错误：批次数量不足以覆盖出库');
        }
        $scope['layers'] = array_values(array_filter(
            $scope['layers'],
            static fn (array $layer): bool => (float) $layer['remaining'] > self::EPS
        ));
        return $pieces;
    }

    /**
     * @param array<string,mixed> $scope
     * @param array<string,mixed> $txn
     */
    private function assertStock(array $scope, float $quantity, array $txn): void
    {
        if ($scope['qty'] + self::EPS >= $quantity) {
            return;
        }
        throw new InventoryValuationException(
            '批次库存不足：交易 #' . $txn['id'] . ' 需要出库 ' . self::formatQty($quantity)
            . '，物料 ' . $txn['material_part'] . ' @ ' . $txn['warehouse']
            . ' 可用 ' . self::formatQty((float) $scope['qty'])
        );
    }

    /**
     * @param array<string,mixed> $txn
     */
    private function registerTransferOut(
        array $txn,
        float $quantity,
        float $unitCost,
        float $amount
    ): void {
        $id = (string) $txn['transfer_id'];
        if (isset($this->transfers[$id])) {
            throw new InventoryValuationException('调拨单号重复：' . $id);
        }
        $this->transfers[$id] = [
            'transfer_id' => $id,
            'material_part' => $txn['material_part'],
            'from_warehouse' => $txn['warehouse'],
            'to_warehouse' => null,
            'out_txn_id' => $txn['id'],
            'in_txn_id' => null,
            'quantity' => $quantity,
            'value' => $amount,
            'unit_cost' => $unitCost,
        ];
    }

    /**
     * @param array<string,mixed> $txn
     * @return array{unit_cost: float, value: float}
     */
    private function registerTransferIn(array $txn, float $quantity): array
    {
        $id = (string) $txn['transfer_id'];
        if (!isset($this->transfers[$id])) {
            throw new InventoryValuationException(
                '调拨入库交易 #' . $txn['id'] . ' 缺少对应的出库行（transfer_id=' . $id . '）'
            );
        }
        $transfer = $this->transfers[$id];
        if ($transfer['in_txn_id'] !== null) {
            throw new InventoryValuationException('调拨单号 ' . $id . ' 的入库行重复');
        }
        if ($transfer['material_part'] !== $txn['material_part']) {
            throw new InventoryValuationException('调拨单号 ' . $id . ' 的物料与出库行不一致');
        }
        if (!self::near((float) $transfer['quantity'], $quantity)) {
            throw new InventoryValuationException(
                '调拨单号 ' . $id . ' 的出库数量 ' . self::formatQty((float) $transfer['quantity'])
                . ' 与入库数量 ' . self::formatQty($quantity) . ' 不一致'
            );
        }
        if ($txn['warehouse'] === $transfer['from_warehouse']) {
            throw new InventoryValuationException('调拨单号 ' . $id . ' 的出库仓与入库仓不能相同');
        }
        $this->transfers[$id]['in_txn_id'] = $txn['id'];
        $this->transfers[$id]['to_warehouse'] = $txn['warehouse'];
        return [
            'unit_cost' => (float) $transfer['unit_cost'],
            'value' => (float) $transfer['value'],
        ];
    }

    /**
     * @param array<string,mixed> $txn
     * @param array<string,mixed> $scope
     * @param array<int,array<string,mixed>> $costLayers
     * @return array<string,mixed>
     */
    private function buildDetail(
        array $txn,
        int $seq,
        string $direction,
        float $quantity,
        float $unitCost,
        float $amount,
        string $costBasis,
        float $qtyBefore,
        float $valueBefore,
        array $scope,
        array $costLayers,
        ?int $lotId,
        ?string $lotNo
    ): array {
        $qtyAfter = (float) $scope['qty'];
        $unitCostAfter = $qtyAfter > self::EPS ? (float) $scope['value'] / $qtyAfter : 0.0;
        return [
            'seq' => $seq,
            'txn_id' => $txn['id'],
            'type' => $txn['type'],
            'direction' => $direction,
            'material_part' => $txn['material_part'],
            'warehouse' => $txn['warehouse'],
            'quantity' => self::qty($quantity),
            'unit_cost' => self::unit($unitCost),
            'amount' => self::money($amount),
            'cost_basis' => $costBasis,
            'lot_id' => $lotId,
            'lot_no' => $lotNo,
            'transfer_id' => $txn['transfer_id'],
            'ref_txn_id' => $txn['ref_txn_id'],
            'ref_type' => $txn['ref_type'],
            'ref_id' => $txn['ref_id'],
            'project_id' => $txn['project_id'],
            'occurred_at' => $txn['occurred_at'],
            'qty_before' => self::qty($qtyBefore),
            'qty_after' => self::qty($qtyAfter),
            'value_before' => self::money($valueBefore),
            'value_after' => self::money((float) $scope['value']),
            'unit_cost_after' => self::unit($unitCostAfter),
            'cost_layers' => $costLayers,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function newScope(string $material, string $warehouse): array
    {
        return [
            'material_part' => $material,
            'warehouse' => $warehouse,
            'qty' => 0.0,
            'value' => 0.0,
            'opening_qty' => 0.0,
            'opening_value' => 0.0,
            'in_qty' => 0.0,
            'in_value' => 0.0,
            'out_qty' => 0.0,
            'out_value' => 0.0,
            'layers' => [],
        ];
    }

    /**
     * @param array<string,array<string,mixed>> $materials
     */
    private function ensureMaterial(array &$materials, string $material): void
    {
        if (isset($materials[$material])) {
            return;
        }
        $materials[$material] = [
            'material_part' => $material,
            'opening_qty' => 0.0,
            'opening_value' => 0.0,
            'received_qty' => 0.0,
            'received_value' => 0.0,
            'issued_qty' => 0.0,
            'cogs' => 0.0,
            'returned_qty' => 0.0,
            'returned_value' => 0.0,
            'return_out_qty' => 0.0,
            'return_out_value' => 0.0,
            'transfer_in_qty' => 0.0,
            'transfer_in_value' => 0.0,
            'transfer_out_qty' => 0.0,
            'transfer_out_value' => 0.0,
            'ending_qty' => 0.0,
            'ending_value' => 0.0,
        ];
    }

    private static function mapTxnType(string $type): string
    {
        return match ($type) {
            self::TYPE_RECEIVE, self::TYPE_TRANSFER_IN => 'receive',
            self::TYPE_RETURN => 'return',
            self::TYPE_ISSUE, self::TYPE_RETURN_OUT, self::TYPE_TRANSFER_OUT => 'issue',
            default => 'adjust',
        };
    }

    private static function defaultRefType(string $type): string
    {
        return match ($type) {
            self::TYPE_RECEIVE => 'inventory',
            self::TYPE_ISSUE => 'issue',
            self::TYPE_RETURN => 'sales_return',
            self::TYPE_RETURN_OUT => 'purchase_return',
            self::TYPE_TRANSFER_OUT, self::TYPE_TRANSFER_IN => 'transfer',
            default => 'valuation',
        };
    }

    private static function scopeKey(string $material, string $warehouse): string
    {
        return $material . "\0" . $warehouse;
    }

    private static function compareLayers(array $a, array $b): int
    {
        $cmp = self::compareNullable($a['received_at'], $b['received_at']);
        if ($cmp !== 0) {
            return $cmp;
        }
        return $a['seq'] <=> $b['seq'];
    }

    private static function compareNullable(?string $a, ?string $b): int
    {
        if ($a === $b) {
            return 0;
        }
        if ($a === null) {
            return 1;
        }
        if ($b === null) {
            return -1;
        }
        return strcmp($a, $b);
    }

    private function normalizeId(mixed $value, string $label): int
    {
        if (is_int($value)) {
            $id = $value;
        } elseif (is_string($value) && ctype_digit(trim($value))) {
            $id = (int) trim($value);
        } elseif (is_float($value) && $value === (float) (int) $value) {
            $id = (int) $value;
        } else {
            throw new InvalidArgumentException($label . ' 必须是正整数');
        }
        if ($id <= 0) {
            throw new InvalidArgumentException($label . ' 必须大于 0');
        }
        return $id;
    }

    private function optionalId(mixed $value, string $label): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        return $this->normalizeId($value, $label);
    }

    private function optionalNonNegativeInt(mixed $value, string $label): ?int
    {
        if ($value === null) {
            return null;
        }
        if (is_int($value) && $value >= 0) {
            return $value;
        }
        if (is_string($value) && ctype_digit(trim($value))) {
            return (int) trim($value);
        }
        if (is_float($value) && $value >= 0 && $value === (float) (int) $value) {
            return (int) $value;
        }
        throw new InvalidArgumentException($label . ' 必须是非负整数');
    }

    private function normalizeNumber(mixed $value, string $label, bool $positive = false): float
    {
        if (!is_int($value)
            && !is_float($value)
            && !(is_string($value) && is_numeric(trim($value)))
        ) {
            throw new InvalidArgumentException($label . ' 必须是数字');
        }
        $number = (float) $value;
        if (!is_finite($number)) {
            throw new InvalidArgumentException($label . ' 必须是有限数字');
        }
        if ($positive && $number <= 0.0) {
            throw new InvalidArgumentException($label . ' 必须大于 0');
        }
        if (!$positive && $number < 0.0) {
            throw new InvalidArgumentException($label . ' 不能为负数');
        }
        return self::qty($number);
    }

    private function normalizeText(
        mixed $value,
        string $label,
        bool $required = false,
        string $default = ''
    ): string {
        if ($value === null) {
            if ($required) {
                throw new InvalidArgumentException($label . ' 不能为空');
            }
            return $default;
        }
        if (!is_scalar($value)) {
            throw new InvalidArgumentException($label . ' 必须是字符串');
        }
        $text = trim((string) $value);
        if ($required && $text === '') {
            throw new InvalidArgumentException($label . ' 不能为空');
        }
        return $text === '' ? $default : $text;
    }

    private function optionalText(mixed $value, string $label): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_scalar($value)) {
            throw new InvalidArgumentException($label . ' 必须是字符串');
        }
        $text = trim((string) $value);
        return $text === '' ? null : $text;
    }

    private function normalizeDateTime(mixed $value, string $label): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException($label . ' 时间格式非法');
        }
        $timestamp = strtotime(trim($value));
        if ($timestamp === false) {
            throw new InvalidArgumentException($label . ' 时间格式非法');
        }
        return date('Y-m-d H:i:s', $timestamp);
    }

    private static function qty(float $value): float
    {
        $rounded = round($value, self::QTY_SCALE);
        return $rounded == 0.0 ? 0.0 : $rounded;
    }

    private static function money(float $value): float
    {
        $rounded = round($value, self::MONEY_SCALE);
        return $rounded == 0.0 ? 0.0 : $rounded;
    }

    private static function unit(float $value): float
    {
        $rounded = round($value, self::UNIT_SCALE);
        return $rounded == 0.0 ? 0.0 : $rounded;
    }

    private static function near(float $a, float $b, float $eps = self::BALANCE_EPS): bool
    {
        return abs($a - $b) <= $eps;
    }

    private static function formatQty(float $value): string
    {
        return number_format($value, self::QTY_SCALE, '.', '');
    }
}
