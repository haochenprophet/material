<?php
declare(strict_types=1);

/**
 * 多仓库存分配领域规划器（PHP 8.4，无 Composer，纯数组输入/输出）。
 *
 * 只读：不注入数据库连接、不执行 SQL、不改变真实库存。
 * 输出可审计的分配计划（分配明细 / 缺口 / 仓间调拨建议 / 守恒校验），
 * 由上层在单个数据库事务内把计划落到 sc_inventory_lot / sc_allocation / sc_inventory_txn。
 *
 * 术语：
 *  - 可用量 available = quantity - reserved，即批次还能被再预留的余量；
 *  - 批次 lot：对应 sc_inventory_lot 一行（仓库 + 批次号 + 有效期 + 状态）；
 *  - 目标仓：需求指定的优先取货仓；目标仓不足才跨仓拆分；
 *  - 缺料回退：无可用批次时输出缺口，并给出检验放行 / 采购 / 跨仓补货建议。
 *
 * 输入约定见 docs/WAREHOUSE-SYSTEM.md，结构为：
 *  demands    = [[id, project_id, material_part, quantity, warehouse?, need_date?, allow_partial?], ...]
 *  lots       = [[id, material_part, warehouse, lot_no, quantity, reserved, status?, expiry_date?, received_at?, unit_cost?], ...]
 *  warehouses = ['WH-SZ' => ['priority'=>1, 'distance_km'=>10, 'enabled'=>true,
 *                            'transfer_cost_per_unit'=>0, 'transfer_flat_fee'=>0], ...]
 */
final class WarehouseAllocator
{
    public const STRATEGY_FIFO = 'fifo';
    public const STRATEGY_PRIORITY = 'priority';
    public const STRATEGY_AVAILABLE = 'available';

    private const STRATEGIES = [self::STRATEGY_FIFO, self::STRATEGY_PRIORITY, self::STRATEGY_AVAILABLE];
    private const VALID_LOT_STATUS = ['available', 'quarantine', 'blocked', 'scrapped'];
    private const QTY_SCALE = 4;
    private const EPS = 1.0e-9;
    private const BALANCE_EPS = 1.0e-6;
    private const DEFAULT_WAREHOUSE = 'DEFAULT';
    private const DEFAULT_PRIORITY = 100;

    private readonly string $strategy;
    private readonly string $now;
    private readonly bool $lock;
    private readonly int $lockTtlSeconds;
    private readonly bool $allowPartial;

    /** @var array<int,string> */
    private array $warnings = [];

    /**
     * @param array<string,mixed> $options {
     *     strategy?: 'fifo'|'priority'|'available',
     *     now?: string,
     *     lock?: bool,
     *     lock_ttl_seconds?: int,
     *     allow_partial?: bool
     * }
     */
    public function __construct(array $options = [])
    {
        $strategy = strtolower(trim((string) ($options['strategy'] ?? self::STRATEGY_FIFO)));
        if (!in_array($strategy, self::STRATEGIES, true)) {
            throw new InvalidArgumentException('未知分配策略：' . $strategy . '（可选 fifo / priority / available）');
        }
        $now = trim((string) ($options['now'] ?? date('Y-m-d H:i:s')));
        $timestamp = strtotime($now);
        if ($timestamp === false) {
            throw new InvalidArgumentException('now 时间格式非法：' . $now);
        }
        $ttl = (int) ($options['lock_ttl_seconds'] ?? 900);
        if ($ttl < 0) {
            throw new InvalidArgumentException('lock_ttl_seconds 不能为负数');
        }
        $this->strategy = $strategy;
        $this->now = date('Y-m-d H:i:s', $timestamp);
        $this->lock = (bool) ($options['lock'] ?? true);
        $this->lockTtlSeconds = $ttl;
        $this->allowPartial = (bool) ($options['allow_partial'] ?? true);
    }

    /**
     * 计算分配计划（幂等生成，不写库）。
     *
     * @param array<int,array<string,mixed>> $demands
     * @param array<int,array<string,mixed>> $lots
     * @param array<string|int,array<string,mixed>> $warehouses
     * @return array<string,mixed>
     */
    public function plan(array $demands, array $lots, array $warehouses = []): array
    {
        $this->warnings = [];
        $warehouseMeta = $this->normalizeWarehouses($warehouses);
        $lotRows = $this->normalizeLots($lots, $warehouseMeta);
        $demandRows = $this->normalizeDemands($demands);
        $this->collectWarehouseWarnings($lotRows, $demandRows, $warehouseMeta);

        $remaining = [];
        $allocated = [];
        foreach ($lotRows as $index => $lot) {
            $remaining[$index] = $lot['available'];
            $allocated[$index] = 0.0;
        }

        $demandOrder = array_keys($demandRows);
        usort($demandOrder, static function (int $a, int $b) use ($demandRows): int {
            $dateA = $demandRows[$a]['need_date'];
            $dateB = $demandRows[$b]['need_date'];
            if ($dateA !== $dateB) {
                if ($dateA === null) {
                    return 1;
                }
                if ($dateB === null) {
                    return -1;
                }
                return strcmp($dateA, $dateB);
            }
            return $a <=> $b;
        });

        $allocations = [];
        $demandResults = [];
        $shortageRows = [];
        $sequence = 0;

        foreach ($demandOrder as $demandIndex) {
            $demand = $demandRows[$demandIndex];
            $target = $demand['warehouse'];

            $candidates = [];
            foreach ($lotRows as $lotIndex => $lot) {
                if ($lot['material_part'] !== $demand['material_part']) {
                    continue;
                }
                if ($lot['status'] !== 'available') {
                    continue;
                }
                if ($lot['expired']) {
                    continue;
                }
                if (!$lot['warehouse_enabled']) {
                    continue;
                }
                if ($remaining[$lotIndex] <= self::EPS) {
                    continue;
                }
                $candidates[] = $lotIndex;
            }

            usort($candidates, function (int $a, int $b) use ($lotRows, $remaining, $target): int {
                return $this->compareLots(
                    $lotRows[$a],
                    $remaining[$a],
                    $lotRows[$b],
                    $remaining[$b],
                    $target
                );
            });

            $left = $demand['quantity'];
            $provisional = [];
            foreach ($candidates as $lotIndex) {
                if ($left <= self::EPS) {
                    break;
                }
                $take = self::qty(min($left, $remaining[$lotIndex]));
                if ($take <= self::EPS) {
                    continue;
                }
                $provisional[] = ['lot_index' => $lotIndex, 'quantity' => $take];
                $left = self::qty($left - $take);
            }

            $allowPartial = $demand['allow_partial'] ?? $this->allowPartial;
            $applied = [];
            $partialBlocked = false;

            if ($allowPartial === true || $left <= self::EPS) {
                foreach ($provisional as $picked) {
                    $lotIndex = $picked['lot_index'];
                    $quantity = $picked['quantity'];
                    $lot = $lotRows[$lotIndex];
                    $remaining[$lotIndex] = self::qty($remaining[$lotIndex] - $quantity);
                    $allocated[$lotIndex] = self::qty($allocated[$lotIndex] + $quantity);
                    $sequence++;

                    $crossWarehouse = $target !== null && $lot['warehouse'] !== $target;
                    $source = $target === null ? 'strategy' : ($crossWarehouse ? 'cross_warehouse' : 'target');
                    $allocation = [
                        'seq' => $sequence,
                        'project_id' => $demand['project_id'],
                        'demand_id' => $demand['id'],
                        'material_part' => $lot['material_part'],
                        'lot_id' => $lot['id'],
                        'warehouse' => $lot['warehouse'],
                        'lot_no' => $lot['lot_no'],
                        'quantity' => $quantity,
                        'unit_cost' => $lot['unit_cost'],
                        'amount' => self::qty($quantity * $lot['unit_cost']),
                        'expiry_date' => $lot['expiry_date'],
                        'warehouse_priority' => $lot['priority'],
                        'distance_km' => $lot['distance_km'],
                        'target_warehouse' => $target,
                        'source' => $source,
                        'status' => $this->lock ? 'reserved' : 'planned',
                        'locked' => $this->lock,
                        'reserved_until' => $this->lock ? $this->reservedUntil() : null,
                        'idempotency_key' => 'ALLOC-' . $demand['id'] . '-' . $lot['id'],
                    ];
                    $allocations[] = $allocation;
                    $applied[] = $allocation;
                }
                $shortage = self::qty($left);
            } else {
                $partialBlocked = true;
                $shortage = self::qty($demand['quantity']);
            }

            $allocatedQty = self::qty(array_sum(array_map(
                static fn (array $row): float => (float) $row['quantity'],
                $applied
            )));

            $demandResults[] = [
                'demand_id' => $demand['id'],
                'project_id' => $demand['project_id'],
                'material_part' => $demand['material_part'],
                'requested' => $demand['quantity'],
                'allocated' => $allocatedQty,
                'shortage' => $shortage,
                'status' => $shortage <= self::EPS
                    ? 'fulfilled'
                    : ($allocatedQty <= self::EPS ? 'shortage' : 'partial'),
                'target_warehouse' => $target,
                'need_date' => $demand['need_date'],
                'allow_partial' => $allowPartial,
                'partial_blocked' => $partialBlocked,
                'allocation_count' => count($applied),
            ];

            if ($shortage > self::EPS) {
                $shortageRows[] = [
                    'demand_id' => $demand['id'],
                    'project_id' => $demand['project_id'],
                    'material_part' => $demand['material_part'],
                    'target_warehouse' => $target,
                    'requested' => $demand['quantity'],
                    'allocated' => $allocatedQty,
                    'shortage' => $shortage,
                    'reason' => $partialBlocked ? 'partial_not_allowed' : 'insufficient_available_stock',
                    'fallbacks' => $this->shortageFallbacks($lotRows, $demand, $shortage, $partialBlocked),
                ];
            }
        }

        $transfers = $this->buildTransfers($allocations, $lotRows);
        $lotUsage = $this->buildLotUsage($lotRows, $allocated, $demandRows);

        $sumRequested = self::qty(array_sum(array_map(
            static fn (array $row): float => (float) $row['quantity'],
            $demandRows
        )));
        $sumAllocated = self::qty(array_sum(array_map(
            static fn (array $row): float => (float) $row['quantity'],
            $allocations
        )));
        $sumShortage = self::qty(array_sum(array_map(
            static fn (array $row): float => (float) $row['shortage'],
            $shortageRows
        )));

        $usedWarehouses = [];
        $usedLots = 0;
        foreach ($allocations as $allocation) {
            $usedWarehouses[$allocation['warehouse']] = true;
        }
        foreach ($lotUsage as $usage) {
            if ($usage['allocated'] > self::EPS) {
                $usedLots++;
            }
        }

        $noOversell = true;
        $perLotBalanced = true;
        $noNegative = true;
        foreach ($lotUsage as $usage) {
            if ($usage['allocated'] > $usage['available_before'] + self::BALANCE_EPS) {
                $noOversell = false;
            }
            if ($usage['available_after'] < -self::BALANCE_EPS) {
                $noNegative = false;
            }
            if (!self::near(
                self::qty($usage['available_before'] - $usage['allocated']),
                $usage['available_after']
            )) {
                $perLotBalanced = false;
            }
        }

        $perDemandBalanced = true;
        foreach ($demandResults as $result) {
            if (!self::near($result['allocated'] + $result['shortage'], $result['requested'])) {
                $perDemandBalanced = false;
            }
        }

        $idempotencyKeys = array_map(static fn (array $row): string => $row['idempotency_key'], $allocations);
        $checks = [
            'demand_balance' => self::near($sumAllocated + $sumShortage, $sumRequested),
            'per_demand_balance' => $perDemandBalanced,
            'no_oversell' => $noOversell,
            'per_lot_balance' => $perLotBalanced,
            'no_negative_stock' => $noNegative,
            'unique_idempotency' => count($idempotencyKeys) === count(array_unique($idempotencyKeys)),
        ];

        return [
            'strategy' => $this->strategy,
            'generated_at' => $this->now,
            'dry_run' => true,
            'executed' => false,
            'requires_db_transaction' => true,
            'lock' => [
                'enabled' => $this->lock,
                'ttl_seconds' => $this->lockTtlSeconds,
                'reserved_until' => $this->lock ? $this->reservedUntil() : null,
            ],
            'input' => [
                'demands' => count($demandRows),
                'lots' => count($lotRows),
                'warehouses' => count($warehouseMeta),
            ],
            'allocations' => $allocations,
            'demands' => $demandResults,
            'shortages' => $shortageRows,
            'transfers' => $transfers,
            'lots' => $lotUsage,
            'totals' => [
                'requested' => $sumRequested,
                'allocated' => $sumAllocated,
                'shortage' => $sumShortage,
                'demand_lines' => count($demandResults),
                'allocation_lines' => count($allocations),
                'shortage_lines' => count($shortageRows),
                'lots_used' => $usedLots,
                'warehouses_used' => count($usedWarehouses),
                'transfer_suggestions' => count($transfers),
            ],
            'conservation' => [
                'balanced' => !in_array(false, $checks, true),
                'checks' => $checks,
            ],
            'warnings' => array_values(array_unique($this->warnings)),
        ];
    }

    /**
     * 计划 → sc_allocation 待插入行（仅映射，不执行）。
     *
     * @param array<string,mixed> $plan
     * @return array<int,array<string,mixed>>
     */
    public function allocationRows(array $plan): array
    {
        if (($plan['lock']['enabled'] ?? false) !== true) {
            return [];
        }
        $rows = [];
        foreach ($plan['allocations'] ?? [] as $allocation) {
            $rows[] = [
                'project_id' => (int) $allocation['project_id'],
                'demand_id' => (int) $allocation['demand_id'],
                'lot_id' => (int) $allocation['lot_id'],
                'quantity' => (float) $allocation['quantity'],
                'status' => 'reserved',
                'idempotency_key' => (string) $allocation['idempotency_key'],
            ];
        }
        return $rows;
    }

    /**
     * 计划 → sc_inventory_txn 的 reserve 流水待插入行（仅映射，不执行）。
     *
     * @param array<string,mixed> $plan
     * @return array<int,array<string,mixed>>
     */
    public function reserveTxnRows(array $plan): array
    {
        if (($plan['lock']['enabled'] ?? false) !== true) {
            return [];
        }
        $rows = [];
        foreach ($plan['allocations'] ?? [] as $allocation) {
            $rows[] = [
                'lot_id' => (int) $allocation['lot_id'],
                'project_id' => (int) $allocation['project_id'],
                'txn_type' => 'reserve',
                'quantity' => (float) $allocation['quantity'],
                'ref_type' => 'allocation',
                'ref_id' => (string) $allocation['demand_id'],
                'idempotency_key' => 'txn-' . $allocation['idempotency_key'],
                'note' => '多仓分配预留（计划映射，未执行）',
            ];
        }
        return $rows;
    }

    /**
     * 计划 → 按批次聚合的预留增量与安全守卫 SQL（仅生成，不执行）。
     *
     * @param array<string,mixed> $plan
     * @return array<int,array<string,mixed>>
     */
    public function lotReserveRows(array $plan): array
    {
        if (($plan['lock']['enabled'] ?? false) !== true) {
            return [];
        }
        $byLot = [];
        foreach ($plan['allocations'] ?? [] as $allocation) {
            $lotId = (int) $allocation['lot_id'];
            if (!isset($byLot[$lotId])) {
                $byLot[$lotId] = [
                    'lot_id' => $lotId,
                    'material_part' => (string) $allocation['material_part'],
                    'warehouse' => (string) $allocation['warehouse'],
                    'reserved_delta' => 0.0,
                ];
            }
            $byLot[$lotId]['reserved_delta'] = self::qty(
                $byLot[$lotId]['reserved_delta'] + (float) $allocation['quantity']
            );
        }
        $rows = [];
        foreach ($byLot as $row) {
            $delta = number_format($row['reserved_delta'], self::QTY_SCALE, '.', '');
            $row['guard'] = 'reserved + ' . $delta . ' <= quantity';
            $row['guard_sql'] = 'UPDATE sc_inventory_lot SET reserved = reserved + :delta '
                . "WHERE id = :lot_id AND status = 'available' AND quantity - reserved >= :delta";
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $lots
     * @param array<string,array<string,mixed>> $meta
     * @return array<int,array<string,mixed>>
     */
    private function normalizeLots(array $lots, array $meta): array
    {
        $rows = [];
        $seen = [];
        foreach (array_values($lots) as $lot) {
            if (!is_array($lot)) {
                throw new InvalidArgumentException('库存批次必须是数组');
            }
            $id = $this->normalizeId($lot['id'] ?? null, '批次 id');
            if (isset($seen[$id])) {
                throw new InvalidArgumentException('重复的批次 id：' . $id);
            }
            $seen[$id] = true;

            $part = trim((string) ($lot['material_part'] ?? ''));
            if ($part === '') {
                throw new InvalidArgumentException('批次 ' . $id . ' 缺少 material_part');
            }
            $warehouse = trim((string) ($lot['warehouse'] ?? self::DEFAULT_WAREHOUSE));
            if ($warehouse === '') {
                $warehouse = self::DEFAULT_WAREHOUSE;
            }
            $quantity = $this->normalizeQuantity($lot['quantity'] ?? 0, '批次 ' . $id . ' 的 quantity');
            $reserved = $this->normalizeQuantity($lot['reserved'] ?? 0, '批次 ' . $id . ' 的 reserved');
            if ($reserved > $quantity + self::BALANCE_EPS) {
                $this->warnings[] = '批次 ' . $id . ' 的 reserved 大于 quantity，可用量按 0 处理';
            }
            $available = self::qty(max(0.0, $quantity - $reserved));

            $status = strtolower(trim((string) ($lot['status'] ?? 'available')));
            if (!in_array($status, self::VALID_LOT_STATUS, true)) {
                throw new InvalidArgumentException('批次 ' . $id . ' 的 status 非法：' . $status);
            }

            $expiryDate = $this->normalizeDate($lot['expiry_date'] ?? null, '批次 ' . $id . ' 的 expiry_date');
            $receivedAt = $this->normalizeDateTime(
                $lot['received_at'] ?? ($lot['created_at'] ?? null),
                '批次 ' . $id . ' 的 received_at'
            );

            $config = $meta[$warehouse] ?? null;
            $rows[] = [
                'id' => $id,
                'material_part' => $part,
                'warehouse' => $warehouse,
                'lot_no' => trim((string) ($lot['lot_no'] ?? 'NA')) ?: 'NA',
                'quantity' => $quantity,
                'reserved' => $reserved,
                'available' => $available,
                'status' => $status,
                'expiry_date' => $expiryDate,
                'received_at' => $receivedAt,
                'unit_cost' => $this->normalizeQuantity($lot['unit_cost'] ?? 0, '批次 ' . $id . ' 的 unit_cost'),
                'priority' => $config['priority'] ?? self::DEFAULT_PRIORITY,
                'distance_km' => $config['distance_km'] ?? 0.0,
                'transfer_cost_per_unit' => $config['transfer_cost_per_unit'] ?? 0.0,
                'transfer_flat_fee' => $config['transfer_flat_fee'] ?? 0.0,
                'warehouse_enabled' => $config === null ? true : $config['enabled'],
                'expired' => $expiryDate !== null
                    && substr($expiryDate, 0, 10) < substr($this->now, 0, 10),
            ];
        }
        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $demands
     * @return array<int,array<string,mixed>>
     */
    private function normalizeDemands(array $demands): array
    {
        $rows = [];
        $seen = [];
        foreach (array_values($demands) as $demand) {
            if (!is_array($demand)) {
                throw new InvalidArgumentException('需求行必须是数组');
            }
            $id = $this->normalizeId($demand['id'] ?? null, '需求 id');
            if (isset($seen[$id])) {
                throw new InvalidArgumentException('重复的需求 id：' . $id);
            }
            $seen[$id] = true;

            $part = trim((string) ($demand['material_part'] ?? ''));
            if ($part === '') {
                throw new InvalidArgumentException('需求 ' . $id . ' 缺少 material_part');
            }
            $quantity = $this->normalizeQuantity($demand['quantity'] ?? 0, '需求 ' . $id . ' 的 quantity');
            if ($quantity <= self::EPS) {
                throw new InvalidArgumentException('需求 ' . $id . ' 的 quantity 必须大于 0');
            }
            $projectId = $this->normalizeNonNegativeInt($demand['project_id'] ?? 0, '需求 ' . $id . ' 的 project_id');
            $target = trim((string) ($demand['warehouse'] ?? ''));
            $needDate = $this->normalizeDate($demand['need_date'] ?? null, '需求 ' . $id . ' 的 need_date');
            $allowPartial = array_key_exists('allow_partial', $demand)
                ? (bool) $demand['allow_partial']
                : null;

            $rows[] = [
                'id' => $id,
                'project_id' => $projectId,
                'material_part' => $part,
                'quantity' => $quantity,
                'warehouse' => $target === '' ? null : $target,
                'need_date' => $needDate,
                'allow_partial' => $allowPartial,
            ];
        }
        return $rows;
    }

    /**
     * @param array<string|int,array<string,mixed>> $warehouses
     * @return array<string,array<string,mixed>>
     */
    private function normalizeWarehouses(array $warehouses): array
    {
        $meta = [];
        foreach ($warehouses as $key => $config) {
            if (!is_array($config)) {
                throw new InvalidArgumentException('仓库配置必须是数组：' . (string) $key);
            }
            if (is_int($key) && !isset($config['code'])) {
                throw new InvalidArgumentException('仓库配置需以仓库编码为键，或提供 code 字段');
            }
            $code = trim((string) ($config['code'] ?? $key));
            if ($code === '') {
                throw new InvalidArgumentException('仓库编码不能为空');
            }
            $priority = $this->normalizeNonNegativeInt(
                $config['priority'] ?? self::DEFAULT_PRIORITY,
                '仓库 ' . $code . ' 的 priority'
            );
            $distance = $this->normalizeQuantity($config['distance_km'] ?? 0, '仓库 ' . $code . ' 的 distance_km');
            $enabled = true;
            if (array_key_exists('enabled', $config)) {
                $enabled = filter_var($config['enabled'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($enabled === null) {
                    throw new InvalidArgumentException('仓库 ' . $code . ' 的 enabled 必须是布尔值');
                }
            }
            $meta[$code] = [
                'code' => $code,
                'priority' => $priority,
                'distance_km' => $distance,
                'enabled' => $enabled,
                'transfer_cost_per_unit' => $this->normalizeQuantity(
                    $config['transfer_cost_per_unit'] ?? 0,
                    '仓库 ' . $code . ' 的 transfer_cost_per_unit'
                ),
                'transfer_flat_fee' => $this->normalizeQuantity(
                    $config['transfer_flat_fee'] ?? 0,
                    '仓库 ' . $code . ' 的 transfer_flat_fee'
                ),
            ];
        }
        return $meta;
    }

    /**
     * @param array<int,array<string,mixed>> $lotRows
     * @param array<int,array<string,mixed>> $demandRows
     * @param array<string,array<string,mixed>> $meta
     */
    private function collectWarehouseWarnings(array $lotRows, array $demandRows, array $meta): void
    {
        $codes = [];
        foreach ($lotRows as $lot) {
            $codes[$lot['warehouse']] = true;
        }
        foreach ($demandRows as $demand) {
            if ($demand['warehouse'] !== null) {
                $codes[$demand['warehouse']] = true;
            }
        }
        foreach (array_keys($codes) as $code) {
            if (!isset($meta[$code])) {
                $this->warnings[] = '仓库未配置元数据，使用默认优先级/距离：' . $code;
            }
        }
        foreach ($demandRows as $demand) {
            $target = $demand['warehouse'];
            if ($target !== null && isset($meta[$target]) && $meta[$target]['enabled'] === false) {
                $this->warnings[] = '目标仓已禁用，将回退到其他仓：' . $target;
            }
        }
    }

    /**
     * @param array<int,array<string,mixed>> $lotRows
     * @param array<int,array<string,mixed>> $demandRows
     * @return array<int,array<string,mixed>>
     */
    private function buildLotUsage(array $lotRows, array $allocated, array $demandRows): array
    {
        $demandParts = [];
        foreach ($demandRows as $demand) {
            $demandParts[$demand['material_part']] = true;
        }
        $usage = [];
        foreach ($lotRows as $index => $lot) {
            $allocatedQty = self::qty($allocated[$index]);
            $skipped = null;
            if ($allocatedQty <= self::EPS) {
                if ($lot['expired']) {
                    $skipped = 'expired';
                } elseif ($lot['status'] !== 'available') {
                    $skipped = 'status:' . $lot['status'];
                } elseif (!$lot['warehouse_enabled']) {
                    $skipped = 'warehouse_disabled';
                } elseif ($lot['available'] <= self::EPS) {
                    $skipped = 'no_available';
                } elseif (!isset($demandParts[$lot['material_part']])) {
                    $skipped = 'other_material_part';
                } else {
                    $skipped = 'not_needed';
                }
            }
            $usage[] = [
                'lot_id' => $lot['id'],
                'material_part' => $lot['material_part'],
                'warehouse' => $lot['warehouse'],
                'lot_no' => $lot['lot_no'],
                'status' => $lot['status'],
                'quantity' => $lot['quantity'],
                'reserved' => $lot['reserved'],
                'available_before' => $lot['available'],
                'allocated' => $allocatedQty,
                'available_after' => self::qty($lot['available'] - $allocatedQty),
                'expiry_date' => $lot['expiry_date'],
                'expired' => $lot['expired'],
                'skipped_reason' => $skipped,
                'used' => $allocatedQty > self::EPS,
            ];
        }
        return $usage;
    }

    /**
     * @param array<int,array<string,mixed>> $allocations
     * @param array<int,array<string,mixed>> $lotRows
     * @return array<int,array<string,mixed>>
     */
    private function buildTransfers(array $allocations, array $lotRows): array
    {
        $lotById = [];
        foreach ($lotRows as $lot) {
            $lotById[$lot['id']] = $lot;
        }
        $grouped = [];
        foreach ($allocations as $allocation) {
            if ($allocation['source'] !== 'cross_warehouse') {
                continue;
            }
            $from = $allocation['warehouse'];
            $to = (string) $allocation['target_warehouse'];
            $key = $from . '|' . $to;
            if (!isset($grouped[$key])) {
                $lot = $lotById[$allocation['lot_id']] ?? null;
                $grouped[$key] = [
                    'from_warehouse' => $from,
                    'to_warehouse' => $to,
                    'quantity' => 0.0,
                    'distance_km' => (float) $allocation['distance_km'],
                    'transfer_cost_per_unit' => $lot['transfer_cost_per_unit'] ?? 0.0,
                    'transfer_flat_fee' => $lot['transfer_flat_fee'] ?? 0.0,
                    'demand_ids' => [],
                    'lot_ids' => [],
                    'allocation_seqs' => [],
                ];
            }
            $grouped[$key]['quantity'] = self::qty(
                $grouped[$key]['quantity'] + (float) $allocation['quantity']
            );
            $grouped[$key]['demand_ids'][(int) $allocation['demand_id']] = true;
            $grouped[$key]['lot_ids'][(int) $allocation['lot_id']] = true;
            $grouped[$key]['allocation_seqs'][] = (int) $allocation['seq'];
        }

        $transfers = [];
        foreach ($grouped as $group) {
            $transfers[] = [
                'from_warehouse' => $group['from_warehouse'],
                'to_warehouse' => $group['to_warehouse'],
                'quantity' => $group['quantity'],
                'distance_km' => $group['distance_km'],
                'estimated_cost' => round(
                    $group['quantity'] * $group['transfer_cost_per_unit'] + $group['transfer_flat_fee'],
                    2
                ),
                'demand_ids' => array_keys($group['demand_ids']),
                'lot_ids' => array_keys($group['lot_ids']),
                'allocation_seqs' => $group['allocation_seqs'],
                'reason' => 'cross_warehouse_split',
                'executed' => false,
            ];
        }
        usort($transfers, static function (array $a, array $b): int {
            $cmp = strcmp($a['from_warehouse'], $b['from_warehouse']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return strcmp($a['to_warehouse'], $b['to_warehouse']);
        });
        return $transfers;
    }

    /**
     * @param array<int,array<string,mixed>> $lotRows
     * @param array<string,mixed> $demand
     * @return array<int,array<string,mixed>>
     */
    private function shortageFallbacks(array $lotRows, array $demand, float $shortage, bool $partialBlocked): array
    {
        $fallbacks = [];
        if ($partialBlocked) {
            $fallbacks[] = [
                'type' => 'relax_partial_policy',
                'quantity' => self::qty($shortage),
                'note' => '需求要求整单满足；可放宽 allow_partial 或等待补货',
            ];
        }
        $qualityLots = [];
        $qualityQty = 0.0;
        foreach ($lotRows as $lot) {
            if ($lot['material_part'] !== $demand['material_part']) {
                continue;
            }
            if (!in_array($lot['status'], ['quarantine', 'blocked'], true)) {
                continue;
            }
            if ($lot['available'] <= self::EPS) {
                continue;
            }
            $qualityLots[] = [
                'lot_id' => $lot['id'],
                'warehouse' => $lot['warehouse'],
                'status' => $lot['status'],
                'available' => self::qty($lot['available']),
            ];
            $qualityQty = self::qty($qualityQty + $lot['available']);
        }
        if ($qualityLots !== []) {
            $fallbacks[] = [
                'type' => 'quality_release',
                'quantity' => $qualityQty,
                'lots' => $qualityLots,
                'note' => '检验放行/解冻后可回补缺口',
            ];
        }
        $fallbacks[] = [
            'type' => 'procurement',
            'quantity' => self::qty($shortage),
            'note' => '缺口转采购/询价或调整交期',
        ];
        if ($demand['warehouse'] !== null) {
            $fallbacks[] = [
                'type' => 'transfer_in',
                'warehouse' => $demand['warehouse'],
                'quantity' => self::qty($shortage),
                'note' => '由其他仓补货到目标仓',
            ];
        }
        return $fallbacks;
    }

    private function compareLots(
        array $a,
        float $availableA,
        array $b,
        float $availableB,
        ?string $target
    ): int {
        $targetRankA = $target !== null && $a['warehouse'] === $target ? 0 : 1;
        $targetRankB = $target !== null && $b['warehouse'] === $target ? 0 : 1;
        if ($targetRankA !== $targetRankB) {
            return $targetRankA <=> $targetRankB;
        }

        if ($this->strategy === self::STRATEGY_PRIORITY) {
            if ($a['priority'] !== $b['priority']) {
                return $a['priority'] <=> $b['priority'];
            }
            $cmp = self::compareFloat($a['distance_km'], $b['distance_km']);
            if ($cmp !== 0) {
                return $cmp;
            }
        } elseif ($this->strategy === self::STRATEGY_AVAILABLE) {
            $cmp = self::compareFloat($availableB, $availableA);
            if ($cmp !== 0) {
                return $cmp;
            }
            if ($a['priority'] !== $b['priority']) {
                return $a['priority'] <=> $b['priority'];
            }
        }

        $cmp = self::compareNullable($a['expiry_date'], $b['expiry_date']);
        if ($cmp !== 0) {
            return $cmp;
        }
        $cmp = self::compareNullable($a['received_at'], $b['received_at']);
        if ($cmp !== 0) {
            return $cmp;
        }
        if ($a['priority'] !== $b['priority']) {
            return $a['priority'] <=> $b['priority'];
        }
        $cmp = self::compareFloat($a['distance_km'], $b['distance_km']);
        if ($cmp !== 0) {
            return $cmp;
        }
        return $a['id'] <=> $b['id'];
    }

    private function reservedUntil(): string
    {
        $base = strtotime($this->now);
        return date('Y-m-d H:i:s', ($base === false ? time() : $base) + $this->lockTtlSeconds);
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

    private function normalizeNonNegativeInt(mixed $value, string $label): int
    {
        if (is_int($value) && $value >= 0) {
            return $value;
        }
        if (is_string($value) && ctype_digit(trim($value))) {
            return (int) trim($value);
        }
        throw new InvalidArgumentException($label . ' 必须是非负整数');
    }

    private function normalizeQuantity(mixed $value, string $label): float
    {
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric(trim($value)))) {
            throw new InvalidArgumentException($label . ' 必须是数字');
        }
        $number = (float) $value;
        if (!is_finite($number) || $number < 0) {
            throw new InvalidArgumentException($label . ' 不能为负数');
        }
        return self::qty($number);
    }

    private function normalizeDate(mixed $value, string $label): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        $timestamp = strtotime(trim((string) $value));
        if ($timestamp === false) {
            throw new InvalidArgumentException($label . ' 日期格式非法');
        }
        return date('Y-m-d', $timestamp);
    }

    private function normalizeDateTime(mixed $value, string $label): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        $timestamp = strtotime(trim((string) $value));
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

    private static function near(float $a, float $b): bool
    {
        return abs($a - $b) <= self::BALANCE_EPS;
    }

    private static function compareFloat(float $a, float $b): int
    {
        if (abs($a - $b) <= self::BALANCE_EPS) {
            return 0;
        }
        return $a < $b ? -1 : 1;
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
}
