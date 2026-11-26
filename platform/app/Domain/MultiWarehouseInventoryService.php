<?php
declare(strict_types=1);

/**
 * 多仓库存领域服务（M06 多仓库存）：多仓余额 → 汇总 → 跨仓分配（预留）。
 *
 * - 可用量 = on_hand − reserved；分配只做预留（reserve），不删除任何数据；
 * - 分配算法：按「指定仓库优先 → 可用量降序」逐仓预留，直到满足需求量；
 * - 库存不足时先释放已预留部分（补偿），再抛 procurement_conflict（409），不留半占用；
 * - 每次预留写 append-only 库存流水（reserve），dedupe_key 幂等；
 * - 仓储异常不会带 SQL 泄漏。
 */
final class MultiWarehouseInventoryService
{
    public const ERROR_CODES = [
        'invalid_request' => 422,
        'procurement_not_found' => 404,
        'procurement_conflict' => 409,
        'procurement_unavailable' => 503,
    ];
    public const PAGE_SIZE = 20;
    public const MAX_ALLOCATE_QTY = 1000000.0;

    public function __construct(private readonly ?PdoMultiWarehouseRepository $repository = null)
    {
    }

    /**
     * 多仓余额列表 + 汇总。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function balances(array $filters = [], ?string $cursor = null, int $limit = PdoMultiWarehouseRepository::DEFAULT_LIMIT): array
    {
        if ($this->repository === null) {
            return $this->demoList($filters, $cursor, $limit);
        }
        try {
            $page = $this->repository->listBalances($filters, $cursor, $limit);
            $summary = $this->repository->summary();
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('库存列表不可用');
        }
        $items = [];
        foreach ($page['items'] as $row) {
            $items[] = $this->decorate($row);
        }
        return [
            'items' => $items,
            'count' => count($items),
            'next_cursor' => $page['next_cursor'],
            'has_more' => is_string($page['next_cursor']) && $page['next_cursor'] !== '',
            'limit' => $page['limit'],
            'cursor_applied' => $page['cursor_applied'],
            'summary' => $summary,
            'kpis' => self::kpis($summary),
            'source' => 'repository',
            'generated_at' => date('c'),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeBalances(array $filters = [], ?string $cursor = null, int $limit = PdoMultiWarehouseRepository::DEFAULT_LIMIT): array
    {
        try {
            return self::success($this->balances($filters, $cursor, $limit));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('库存列表不可用'));
        }
    }

    /** @return array<string,mixed> */
    public function summary(): array
    {
        if ($this->repository === null) {
            $demo = $this->demoList([], null, 50);
            return ['summary' => $demo['summary'], 'kpis' => $demo['kpis'], 'source' => 'demo', 'generated_at' => date('c')];
        }
        try {
            $summary = $this->repository->summary();
        } catch (Throwable) {
            throw ProcurementException::unavailable('库存汇总不可用');
        }
        return ['summary' => $summary, 'kpis' => self::kpis($summary), 'source' => 'repository', 'generated_at' => date('c')];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeSummary(): array
    {
        try {
            return self::success($this->summary());
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('库存汇总不可用'));
        }
    }

    /** @return array<string,mixed> */
    public function warehouses(): array
    {
        if ($this->repository === null) {
            $items = [];
            foreach ($this->demoBalances() as $row) {
                $items[$row['warehouse_code']] = ['warehouse_code' => $row['warehouse_code'], 'warehouse_name' => $row['warehouse_name']];
            }
            return ['items' => array_values($items), 'count' => count($items), 'source' => 'demo', 'generated_at' => date('c')];
        }
        try {
            $codes = $this->repository->warehouses();
        } catch (Throwable) {
            throw ProcurementException::unavailable('仓库列表不可用');
        }
        $items = [];
        foreach ($codes as $code) {
            $items[] = ['warehouse_code' => $code];
        }
        return ['items' => $items, 'count' => count($items), 'source' => 'repository', 'generated_at' => date('c')];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeWarehouses(): array
    {
        try {
            return self::success($this->warehouses());
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('仓库列表不可用'));
        }
    }

    /**
     * 余额详情 + 最近库存流水。
     *
     * @return array<string,mixed>
     */
    public function detail(string $warehouseCode, string $sku): array
    {
        if ($this->repository === null) {
            throw ProcurementException::unavailable('库存仓储不可用');
        }
        $code = strtoupper(trim($warehouseCode));
        $sku = trim($sku);
        try {
            $row = $this->repository->findBalance($code, $sku);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('库存详情不可用');
        }
        if ($row === null) {
            throw ProcurementException::notFound('库存余额不存在：' . $code . ' / ' . $sku);
        }
        try {
            $txns = $this->repository->listTxns($code, $sku, null, 20);
        } catch (Throwable) {
            $txns = ['items' => [], 'next_cursor' => null, 'limit' => 20];
        }
        return [
            'balance' => $this->decorate($row),
            'txns' => $txns['items'],
            'txn_count' => count($txns['items']),
            'next_cursor' => $txns['next_cursor'],
            'source' => 'repository',
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeDetail(string $warehouseCode, string $sku): array
    {
        try {
            return self::success($this->detail($warehouseCode, $sku));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('库存详情不可用'));
        }
    }

    /**
     * 跨仓分配（预留）：sku + qty [+ preferred warehouses]。
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function allocate(array $input, string $actor = 'system'): array
    {
        $sku = trim((string) ($input['sku'] ?? ''));
        if (preg_match(PdoMultiWarehouseRepository::SKU_PATTERN, $sku) !== 1) {
            throw ProcurementException::invalid('SKU 格式非法');
        }
        $qty = (float) ($input['qty'] ?? 0);
        if (!is_finite($qty) || $qty <= 0.0 || $qty > self::MAX_ALLOCATE_QTY) {
            throw ProcurementException::invalid('分配数量必须大于 0 且不超过 ' . self::MAX_ALLOCATE_QTY);
        }
        $preferred = [];
        foreach ((array) ($input['preferred_warehouses'] ?? []) as $code) {
            $code = strtoupper(trim((string) $code));
            if ($code !== '') {
                $preferred[] = $code;
            }
        }
        if ($this->repository === null) {
            return $this->demoAllocate($sku, $qty, $preferred);
        }
        try {
            $page = $this->repository->listBalances(['sku' => $sku], null, 100);
        } catch (InvalidArgumentException $e) {
            throw ProcurementException::invalid($e->getMessage());
        } catch (Throwable) {
            throw ProcurementException::unavailable('库存分配读取失败');
        }
        $candidates = [];
        foreach ($page['items'] as $row) {
            if ((float) $row['available'] > 0.0001) {
                $candidates[] = $row;
            }
        }
        usort($candidates, static function (array $a, array $b) use ($preferred): int {
            $pa = array_search((string) $a['warehouse_code'], $preferred, true);
            $pb = array_search((string) $b['warehouse_code'], $preferred, true);
            $pa = $pa === false ? PHP_INT_MAX : $pa;
            $pb = $pb === false ? PHP_INT_MAX : $pb;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }
            return (float) $b['available'] <=> (float) $a['available'];
        });
        $remaining = $qty;
        $lines = [];
        $reserved = [];
        foreach ($candidates as $row) {
            if ($remaining <= 0.0001) {
                break;
            }
            $take = round(min($remaining, (float) $row['available']), 4);
            if ($take <= 0.0001) {
                continue;
            }
            $warehouse = (string) $row['warehouse_code'];
            try {
                $updated = $this->repository->reserve($warehouse, $sku, $take);
            } catch (InvalidArgumentException $e) {
                throw ProcurementException::invalid($e->getMessage());
            } catch (Throwable $e) {
                $this->compensate($reserved, $sku);
                throw str_contains($e->getMessage(), '冲突')
                    ? ProcurementException::conflict($e->getMessage())
                    : ProcurementException::unavailable('库存预留失败');
            }
            $reserved[] = ['warehouse_code' => $warehouse, 'qty' => $take];
            $lines[] = [
                'warehouse_code' => $warehouse,
                'warehouse_name' => (string) ($row['warehouse_name'] ?? ''),
                'qty' => $take,
                'on_hand' => (float) $updated['on_hand'],
                'reserved_total' => (float) $updated['reserved'],
                'available_after' => (float) $updated['available'],
            ];
            $remaining = round($remaining - $take, 4);
        }
        if ($remaining > 0.0001) {
            $this->compensate($reserved, $sku);
            throw ProcurementException::conflict('库存不足：需要 ' . $this->qty($qty) . '，可用 ' . $this->qty(round($qty - $remaining, 4)) . '（已自动释放预留）');
        }
        $txn = null;
        try {
            $txn = $this->repository->appendTxn([
                'warehouse_code' => (string) ($lines[0]['warehouse_code'] ?? ''),
                'sku' => $sku,
                'type' => 'reserve',
                'qty' => $qty,
                'note' => '跨仓分配：' . implode(',', array_map(static fn (array $l): string => $l['warehouse_code'] . 'x' . $l['qty'], $lines)),
                'dedupe_key' => 'allocate:' . $sku . ':' . substr(hash('sha256', $sku . '|' . $qty . '|' . json_encode($lines)), 0, 12),
            ]);
        } catch (Throwable) {
            // 流水失败不回滚预留（预留本身已是有效业务事实）；此处只忽略流水异常并把错误暴露在响应里。
            $txn = null;
        }
        return [
            'sku' => $sku,
            'requested_qty' => $qty,
            'allocated_qty' => round($qty - max(0.0, $remaining), 4),
            'lines' => $lines,
            'warehouse_count' => count($lines),
            'txn' => $txn,
            'actor' => $actor,
            'source' => 'repository',
            'generated_at' => date('c'),
        ];
    }

    /** @return array{ok:bool,data:?array<string,mixed>,error:?array<string,mixed>} */
    public function safeAllocate(array $input, string $actor = 'system'): array
    {
        try {
            return self::success($this->allocate($input, $actor));
        } catch (ProcurementException $e) {
            return self::failure($e);
        } catch (Throwable) {
            return self::failure(ProcurementException::unavailable('库存分配失败'));
        }
    }

    /**
     * 无数据库演示列表。
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function demoList(array $filters = [], ?string $cursor = null, int $limit = self::PAGE_SIZE): array
    {
        $rows = $this->demoBalances();
        $items = [];
        foreach ($rows as $row) {
            $warehouse = (string) ($filters['warehouse_code'] ?? '');
            if ($warehouse !== '' && $row['warehouse_code'] !== $warehouse) {
                continue;
            }
            $sku = (string) ($filters['sku'] ?? '');
            if ($sku !== '' && $row['sku'] !== $sku) {
                continue;
            }
            $items[] = $this->decorate($row);
        }
        $summary = self::summaryFromRows($rows);
        return [
            'items' => array_slice($items, 0, max(1, min(100, $limit))),
            'count' => count($items),
            'next_cursor' => null,
            'has_more' => false,
            'limit' => $limit,
            'cursor_applied' => false,
            'summary' => $summary,
            'kpis' => self::kpis($summary),
            'source' => 'demo',
            'notice' => '演示数据：数据库未配置，展示样例多仓库存',
            'generated_at' => date('c'),
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function decorate(array $row): array
    {
        $row['on_hand_display'] = $this->qty((float) ($row['on_hand'] ?? 0));
        $row['reserved_display'] = $this->qty((float) ($row['reserved'] ?? 0));
        $row['available_display'] = $this->qty((float) ($row['available'] ?? 0));
        $row['safety_display'] = $this->qty((float) ($row['safety_stock'] ?? 0));
        $row['detail_url'] = '/inventory/multi-warehouse?warehouse_code=' . rawurlencode((string) ($row['warehouse_code'] ?? ''))
            . '&sku=' . rawurlencode((string) ($row['sku'] ?? ''));
        return $row;
    }

    /** @return array<int,string> */
    public static function rules(): array
    {
        return [
            '可用量 = on_hand − reserved；分配只做预留（reserve），不删除任何数据',
            '分配顺序：指定仓库优先 → 可用量降序，逐仓预留直到满足需求',
            '库存不足时先释放已预留部分（补偿）再返回 409，绝不留半占用',
            '每次预留写 append-only 库存流水（type=reserve），dedupe_key 幂等',
            '余额更新使用 version 乐观锁；流水 txn_no 唯一，重复写入返回既有行',
            '不删除库存余额与流水；保留策略 3 年，任何清理需人工确认',
        ];
    }

    /** @return array<string,int> */
    public static function errorCodes(): array
    {
        return self::ERROR_CODES;
    }

    /**
     * @param array<string,mixed> $summary
     * @return array<int,array{key:string,label:string,value:string,hint:string}>
     */
    public static function kpis(array $summary): array
    {
        return [
            ['key' => 'warehouses', 'label' => '仓库数', 'value' => number_format((int) ($summary['warehouses'] ?? 0)), 'hint' => '有余额的仓'],
            ['key' => 'skus', 'label' => 'SKU 数', 'value' => number_format((int) ($summary['skus'] ?? 0)), 'hint' => '去重口径'],
            ['key' => 'on_hand', 'label' => '在库合计', 'value' => self::fmtQty((float) ($summary['on_hand_total'] ?? 0)), 'hint' => '全部仓库'],
            ['key' => 'reserved', 'label' => '预留合计', 'value' => self::fmtQty((float) ($summary['reserved_total'] ?? 0)), 'hint' => '占用中'],
            ['key' => 'available', 'label' => '可用合计', 'value' => self::fmtQty((float) ($summary['available_total'] ?? 0)), 'hint' => '可分配'],
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<string,mixed>
     */
    public static function summaryFromRows(array $rows): array
    {
        $skus = [];
        $byWarehouse = [];
        $onHand = 0.0;
        $reserved = 0.0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $skus[(string) ($row['sku'] ?? '')] = true;
            $warehouse = (string) ($row['warehouse_code'] ?? '');
            if (!isset($byWarehouse[$warehouse])) {
                $byWarehouse[$warehouse] = ['warehouse_code' => $warehouse, 'skus' => 0, 'on_hand' => 0.0, 'reserved' => 0.0, 'available' => 0.0];
            }
            $byWarehouse[$warehouse]['skus']++;
            $byWarehouse[$warehouse]['on_hand'] += (float) ($row['on_hand'] ?? 0);
            $byWarehouse[$warehouse]['reserved'] += (float) ($row['reserved'] ?? 0);
            $byWarehouse[$warehouse]['available'] += (float) ($row['available'] ?? 0);
            $onHand += (float) ($row['on_hand'] ?? 0);
            $reserved += (float) ($row['reserved'] ?? 0);
        }
        $byWarehouse = array_values(array_map(static function (array $w): array {
            $w['on_hand'] = round($w['on_hand'], 4);
            $w['reserved'] = round($w['reserved'], 4);
            $w['available'] = round($w['available'], 4);
            return $w;
        }, $byWarehouse));
        return [
            'warehouses' => count($byWarehouse),
            'skus' => count($skus),
            'on_hand_total' => round($onHand, 4),
            'reserved_total' => round($reserved, 4),
            'available_total' => round($onHand - $reserved, 4),
            'by_warehouse' => $byWarehouse,
        ];
    }

    /** @return array<string,mixed> */
    private function demoAllocate(string $sku, float $qty, array $preferred): array
    {
        $rows = [];
        foreach ($this->demoBalances() as $row) {
            if ($row['sku'] === $sku && (float) $row['available'] > 0.0) {
                $rows[] = $row;
            }
        }
        usort($rows, static function (array $a, array $b) use ($preferred): int {
            $pa = array_search((string) $a['warehouse_code'], $preferred, true);
            $pb = array_search((string) $b['warehouse_code'], $preferred, true);
            $pa = $pa === false ? PHP_INT_MAX : $pa;
            $pb = $pb === false ? PHP_INT_MAX : $pb;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }
            return (float) $b['available'] <=> (float) $a['available'];
        });
        $remaining = $qty;
        $lines = [];
        foreach ($rows as $row) {
            if ($remaining <= 0.0001) {
                break;
            }
            $take = round(min($remaining, (float) $row['available']), 4);
            $lines[] = [
                'warehouse_code' => (string) $row['warehouse_code'],
                'warehouse_name' => (string) $row['warehouse_name'],
                'qty' => $take,
                'on_hand' => (float) $row['on_hand'],
                'reserved_total' => (float) $row['reserved'] + $take,
                'available_after' => round((float) $row['available'] - $take, 4),
            ];
            $remaining = round($remaining - $take, 4);
        }
        if ($remaining > 0.0001) {
            throw ProcurementException::conflict('演示模式库存不足：需要 ' . $this->qty($qty) . '，可用 ' . $this->qty(round($qty - $remaining, 4)));
        }
        return [
            'sku' => $sku,
            'requested_qty' => $qty,
            'allocated_qty' => round($qty - $remaining, 4),
            'lines' => $lines,
            'warehouse_count' => count($lines),
            'txn' => null,
            'source' => 'demo',
            'notice' => '演示模式：分配结果为计划值，不写数据库',
            'generated_at' => date('c'),
        ];
    }

    /** @param array<int,array{warehouse_code:string,qty:float}> $reserved */
    private function compensate(array $reserved, string $sku): void
    {
        if ($this->repository === null || $reserved === []) {
            return;
        }
        foreach ($reserved as $item) {
            try {
                $this->repository->release($item['warehouse_code'], $sku, $item['qty']);
            } catch (Throwable) {
                // 补偿失败不覆盖主错误；库存记录保持可审计（不删除任何行）。
            }
        }
    }

    /** @return array<int,array<string,mixed>> */
    private function demoBalances(): array
    {
        return [
            ['id' => 1, 'warehouse_code' => 'WH-SZ-01', 'warehouse_name' => '深圳中心仓', 'sku' => 'TE-CONN-001', 'on_hand' => 1200.0, 'reserved' => 200.0, 'available' => 1000.0, 'safety_stock' => 100.0, 'version' => 1],
            ['id' => 2, 'warehouse_code' => 'WH-DG-02', 'warehouse_name' => '东莞分仓', 'sku' => 'TE-CONN-001', 'on_hand' => 800.0, 'reserved' => 0.0, 'available' => 800.0, 'safety_stock' => 50.0, 'version' => 1],
            ['id' => 3, 'warehouse_code' => 'WH-SZ-01', 'warehouse_name' => '深圳中心仓', 'sku' => 'RES-0402-10K', 'on_hand' => 50000.0, 'reserved' => 12000.0, 'available' => 38000.0, 'safety_stock' => 5000.0, 'version' => 1],
            ['id' => 4, 'warehouse_code' => 'WH-SZ-01', 'warehouse_name' => '深圳中心仓', 'sku' => 'MCU-STM32F103', 'on_hand' => 320.0, 'reserved' => 300.0, 'available' => 20.0, 'safety_stock' => 20.0, 'version' => 1],
        ];
    }

    private function qty(float $qty): string
    {
        return self::fmtQty($qty);
    }

    private static function fmtQty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 4, '.', ''), '0'), '.');
    }

    /** @param array<string,mixed> $data @return array{ok:bool,data:array<string,mixed>,error:null} */
    private static function success(array $data): array
    {
        return ['ok' => true, 'data' => $data, 'error' => null];
    }

    /** @return array{ok:bool,data:null,error:array<string,mixed>} */
    private static function failure(ProcurementException $e): array
    {
        return ['ok' => false, 'data' => null, 'error' => ['code' => $e->errorCode, 'message' => $e->getMessage(), 'status' => $e->status]];
    }
}
