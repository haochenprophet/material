<?php
declare(strict_types=1);

/**
 * 多仓库存仓储（M06 多仓库存）：
 * - sc_multi_warehouse_balance：仓库 × SKU 余额（(warehouse_code, sku) 唯一，乐观锁预留）；
 * - sc_multi_warehouse_txn：库存流水 append-only（txn_no 唯一，dedupe_key 幂等）。
 *
 * 约定：
 * - 非法参数一律抛 InvalidArgumentException，由 MultiWarehouseInventoryService 转结构化错误；
 * - 仓储异常信息不携带 SQL；只新增流水 / 更新余额，不删除数据（清理需人工确认）；
 * - 全部 SQL 使用参数绑定 + keyset 游标（禁止 LIMIT OFFSET 深分页）。
 */
final class PdoMultiWarehouseRepository
{
    public const TABLE = 'sc_multi_warehouse_balance';
    public const TXN_TABLE = 'sc_multi_warehouse_txn';
    public const MAX_LIMIT = 100;
    public const DEFAULT_LIMIT = 20;
    public const WAREHOUSE_PATTERN = '/^WH-[A-Z0-9-]{2,36}$/';
    public const SKU_PATTERN = '/^[A-Za-z0-9._-]{2,64}$/';
    public const TXN_NO_PATTERN = '/^TXN-[A-Z0-9-]{6,36}$/';
    public const TXN_TYPES = ['in', 'out', 'reserve', 'release', 'transfer'];

    private const COLUMNS = 'id,warehouse_code,warehouse_name,sku,on_hand,reserved,safety_stock,version,created_at,updated_at';
    private const TXN_COLUMNS = 'id,txn_no,warehouse_code,sku,type,qty,note,dedupe_key,created_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * 写入/更新余额（(warehouse_code, sku) 唯一；已存在则按增量更新）。
     *
     * @param array<string,mixed> $input
     * @return array{created:bool,row:array<string,mixed>}
     */
    public function upsertBalance(array $input): array
    {
        $normalized = $this->validateBalance($input);
        $existing = $this->findBalance($normalized['warehouse_code'], $normalized['sku']);
        if ($existing !== null) {
            $onHand = round((float) $existing['on_hand'] + $normalized['on_hand'], 4);
            $reserved = round((float) $existing['reserved'] + $normalized['reserved'], 4);
            if ($onHand < 0.0 || $reserved < 0.0 || $reserved > $onHand + 0.0001) {
                throw new InvalidArgumentException('余额更新后预留数量超过在库数量');
            }
            $stmt = $this->pdo->prepare(
                'UPDATE ' . self::TABLE . ' SET on_hand=?,reserved=?,safety_stock=?,warehouse_name=?,version=version+1,updated_at=?'
                . ' WHERE id=? AND version=?'
            );
            $stmt->execute([
                $onHand,
                $reserved,
                $normalized['safety_stock'] > 0 ? $normalized['safety_stock'] : (float) $existing['safety_stock'],
                $normalized['warehouse_name'] !== '' ? $normalized['warehouse_name'] : (string) $existing['warehouse_name'],
                date('Y-m-d H:i:s'),
                (int) $existing['id'],
                (int) $existing['version'],
            ]);
            if ($stmt->rowCount() < 1) {
                throw new RuntimeException('库存余额更新冲突（乐观锁），请刷新后重试');
            }
            $fresh = $this->findBalance($normalized['warehouse_code'], $normalized['sku']);
            if ($fresh === null) {
                throw new RuntimeException('库存余额更新后读取失败');
            }
            return ['created' => false, 'row' => $fresh];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::TABLE . ' (warehouse_code,warehouse_name,sku,on_hand,reserved,safety_stock,version,created_at,updated_at)'
                . ' VALUES (?,?,?,?,?,?,1,?,?)'
            );
            $now = date('Y-m-d H:i:s');
            $stmt->execute([
                $normalized['warehouse_code'],
                $normalized['warehouse_name'],
                $normalized['sku'],
                $normalized['on_hand'],
                $normalized['reserved'],
                $normalized['safety_stock'],
                $now,
                $now,
            ]);
        } catch (PDOException) {
            $again = $this->findBalance($normalized['warehouse_code'], $normalized['sku']);
            if ($again !== null) {
                return ['created' => false, 'row' => $again];
            }
            throw new RuntimeException('库存余额写入失败');
        }
        $row = $this->findBalance($normalized['warehouse_code'], $normalized['sku']);
        if ($row === null) {
            throw new RuntimeException('库存余额写入后读取失败');
        }
        return ['created' => true, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function findBalance(string $warehouseCode, string $sku): ?array
    {
        $warehouseCode = $this->validateWarehouse($warehouseCode);
        $sku = $this->validateSku($sku);
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE warehouse_code=? AND sku=? LIMIT 1');
        $stmt->execute([$warehouseCode, $sku]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castBalance($row) : null;
    }

    /**
     * 余额列表（keyset 游标 + warehouse_code/sku/关键词过滤）。
     *
     * @param array{warehouse_code?:string,sku?:string,q?:string} $filters
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listBalances(array $filters = [], ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $clause = '';
        $args = [];
        $applied = false;
        if ($cursor !== null && $cursor !== '') {
            $decoded = CursorPaginator::decode($cursor);
            if ($decoded === null || !ctype_digit($decoded['id'])) {
                throw new InvalidArgumentException('游标非法');
            }
            $clause .= ' AND id < ?';
            $args[] = (int) $decoded['id'];
            $applied = true;
        }
        $warehouse = strtoupper(trim((string) ($filters['warehouse_code'] ?? '')));
        if ($warehouse !== '') {
            $clause .= ' AND warehouse_code=?';
            $args[] = $this->validateWarehouse($warehouse);
        }
        $sku = trim((string) ($filters['sku'] ?? ''));
        if ($sku !== '') {
            $clause .= ' AND sku=?';
            $args[] = $this->validateSku($sku);
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            if (mb_strlen($q) > 60) {
                throw new InvalidArgumentException('查询词最长 60 字符');
            }
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $clause .= " AND (warehouse_code LIKE ? ESCAPE '!' OR warehouse_name LIKE ? ESCAPE '!' OR sku LIKE ? ESCAPE '!')";
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM ' . self::TABLE . ' WHERE 1=1' . $clause
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castBalance($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 预留库存（乐观锁；reserved + qty 不得超过 on_hand）。
     *
     * @return array<string,mixed> 更新后的余额行
     */
    public function reserve(string $warehouseCode, string $sku, float $qty): array
    {
        $row = $this->findBalance($warehouseCode, $sku);
        if ($row === null) {
            throw new InvalidArgumentException('库存余额不存在');
        }
        if (!is_finite($qty) || $qty <= 0.0) {
            throw new InvalidArgumentException('预留数量必须大于 0');
        }
        $available = round((float) $row['on_hand'] - (float) $row['reserved'], 4);
        if ($qty > $available + 0.0001) {
            throw new InvalidArgumentException('仓库可用库存不足');
        }
        $stmt = $this->pdo->prepare('UPDATE ' . self::TABLE . ' SET reserved=reserved+?,version=version+1,updated_at=? WHERE id=? AND version=?');
        $stmt->execute([round($qty, 4), date('Y-m-d H:i:s'), (int) $row['id'], (int) $row['version']]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('库存预留冲突（乐观锁），请刷新后重试');
        }
        $fresh = $this->findBalance($warehouseCode, $sku);
        if ($fresh === null) {
            throw new RuntimeException('库存预留后读取失败');
        }
        return $fresh;
    }

    /**
     * 释放预留（补偿/取消）。
     *
     * @return array<string,mixed> 更新后的余额行
     */
    public function release(string $warehouseCode, string $sku, float $qty): array
    {
        $row = $this->findBalance($warehouseCode, $sku);
        if ($row === null) {
            throw new InvalidArgumentException('库存余额不存在');
        }
        if (!is_finite($qty) || $qty <= 0.0) {
            throw new InvalidArgumentException('释放数量必须大于 0');
        }
        if ($qty > (float) $row['reserved'] + 0.0001) {
            throw new InvalidArgumentException('释放数量超过已预留数量');
        }
        $stmt = $this->pdo->prepare('UPDATE ' . self::TABLE . ' SET reserved=reserved-?,version=version+1,updated_at=? WHERE id=? AND version=?');
        $stmt->execute([round($qty, 4), date('Y-m-d H:i:s'), (int) $row['id'], (int) $row['version']]);
        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('库存释放冲突（乐观锁），请刷新后重试');
        }
        $fresh = $this->findBalance($warehouseCode, $sku);
        if ($fresh === null) {
            throw new RuntimeException('库存释放后读取失败');
        }
        return $fresh;
    }

    /**
     * 追加库存流水（txn_no 或 dedupe_key 幂等）。
     *
     * @param array{txn_no?:string,warehouse_code:string,sku:string,type:string,qty:float,note?:string,dedupe_key?:string} $input
     * @return array{id:int,txn_no:string,created:bool,duplicate:bool,row:array<string,mixed>}
     */
    public function appendTxn(array $input): array
    {
        $normalized = $this->validateTxn($input);
        $existing = $this->findTxn($normalized['txn_no']);
        if ($existing === null && $normalized['dedupe_key'] !== null) {
            $existing = $this->findTxnByDedupe((string) $normalized['dedupe_key']);
        }
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'txn_no' => (string) $existing['txn_no'], 'created' => false, 'duplicate' => true, 'row' => $existing];
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::TXN_TABLE . ' (txn_no,warehouse_code,sku,type,qty,note,dedupe_key,created_at) VALUES (?,?,?,?,?,?,?,?)'
            );
            $stmt->execute([
                $normalized['txn_no'],
                $normalized['warehouse_code'],
                $normalized['sku'],
                $normalized['type'],
                $normalized['qty'],
                $normalized['note'],
                $normalized['dedupe_key'],
                $normalized['created_at'],
            ]);
        } catch (PDOException) {
            $again = $this->findTxn($normalized['txn_no']);
            if ($again === null && $normalized['dedupe_key'] !== null) {
                $again = $this->findTxnByDedupe((string) $normalized['dedupe_key']);
            }
            if ($again !== null) {
                return ['id' => (int) $again['id'], 'txn_no' => (string) $again['txn_no'], 'created' => false, 'duplicate' => true, 'row' => $again];
            }
            throw new RuntimeException('库存流水写入失败');
        }
        $row = $this->findTxn($normalized['txn_no']);
        if ($row === null) {
            throw new RuntimeException('库存流水写入后读取失败');
        }
        return ['id' => (int) $row['id'], 'txn_no' => (string) $row['txn_no'], 'created' => true, 'duplicate' => false, 'row' => $row];
    }

    /** @return array<string,mixed>|null */
    public function findTxn(string $txnNo): ?array
    {
        if (preg_match(self::TXN_NO_PATTERN, strtoupper(trim($txnNo))) !== 1) {
            throw new InvalidArgumentException('库存流水号格式非法');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::TXN_COLUMNS . ' FROM ' . self::TXN_TABLE . ' WHERE txn_no=? LIMIT 1');
        $stmt->execute([strtoupper(trim($txnNo))]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castTxn($row) : null;
    }

    /** @return array<string,mixed>|null */
    public function findTxnByDedupe(string $dedupeKey): ?array
    {
        if (preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $dedupeKey) !== 1) {
            throw new InvalidArgumentException('dedupe_key 格式非法');
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::TXN_COLUMNS . ' FROM ' . self::TXN_TABLE . ' WHERE dedupe_key=? LIMIT 1');
        $stmt->execute([$dedupeKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->castTxn($row) : null;
    }

    /**
     * 库存流水列表（按 warehouse_code + sku，keyset 游标）。
     *
     * @return array{items:array<int,array<string,mixed>>,next_cursor:?string,limit:int,cursor_applied:bool}
     */
    public function listTxns(?string $warehouseCode = null, ?string $sku = null, ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $args = [];
        $clause = '';
        $applied = false;
        if ($cursor !== null && $cursor !== '') {
            $decoded = CursorPaginator::decode($cursor);
            if ($decoded === null || !ctype_digit($decoded['id'])) {
                throw new InvalidArgumentException('游标非法');
            }
            $clause .= ' AND id < ?';
            $args[] = (int) $decoded['id'];
            $applied = true;
        }
        if ($warehouseCode !== null && trim($warehouseCode) !== '') {
            $clause .= ' AND warehouse_code=?';
            $args[] = $this->validateWarehouse($warehouseCode);
        }
        if ($sku !== null && trim($sku) !== '') {
            $clause .= ' AND sku=?';
            $args[] = $this->validateSku($sku);
        }
        $stmt = $this->pdo->prepare('SELECT ' . self::TXN_COLUMNS . ' FROM ' . self::TXN_TABLE . ' WHERE 1=1' . $clause
            . ' ORDER BY id DESC LIMIT ' . ($limit + 1));
        $stmt->execute($args);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = $this->castTxn($row);
        }
        $page = CursorPaginator::paginate($rows, $limit, 'desc');
        return ['items' => array_values($page['items']), 'next_cursor' => $page['next_cursor'], 'limit' => $limit, 'cursor_applied' => $applied];
    }

    /**
     * 多仓汇总：仓库数、SKU 数、在库/预留/可用合计与按仓分布。
     *
     * @return array{warehouses:int,skus:int,on_hand_total:float,reserved_total:float,available_total:float,by_warehouse:array<int,array<string,mixed>>}
     */
    public function summary(): array
    {
        $stmt = $this->pdo->query('SELECT warehouse_code,COUNT(DISTINCT sku) AS skus,COALESCE(SUM(on_hand),0) AS on_hand,'
            . 'COALESCE(SUM(reserved),0) AS reserved FROM ' . self::TABLE . ' GROUP BY warehouse_code');
        $warehouses = 0;
        $skus = 0;
        $onHandTotal = 0.0;
        $reservedTotal = 0.0;
        $byWarehouse = [];
        foreach (($stmt === false ? [] : ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [])) as $row) {
            $onHand = (float) ($row['on_hand'] ?? 0);
            $reserved = (float) ($row['reserved'] ?? 0);
            $warehouses++;
            $skus += (int) ($row['skus'] ?? 0);
            $onHandTotal += $onHand;
            $reservedTotal += $reserved;
            $byWarehouse[] = [
                'warehouse_code' => (string) ($row['warehouse_code'] ?? ''),
                'skus' => (int) ($row['skus'] ?? 0),
                'on_hand' => round($onHand, 4),
                'reserved' => round($reserved, 4),
                'available' => round($onHand - $reserved, 4),
            ];
        }
        return [
            'warehouses' => $warehouses,
            'skus' => $skus,
            'on_hand_total' => round($onHandTotal, 4),
            'reserved_total' => round($reservedTotal, 4),
            'available_total' => round($onHandTotal - $reservedTotal, 4),
            'by_warehouse' => $byWarehouse,
        ];
    }

    /** @return array<int,string> */
    public function warehouses(): array
    {
        $stmt = $this->pdo->query('SELECT DISTINCT warehouse_code FROM ' . self::TABLE . ' ORDER BY warehouse_code ASC');
        $out = [];
        foreach (($stmt === false ? [] : ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [])) as $code) {
            $out[] = (string) $code;
        }
        return $out;
    }

    public function healthCheck(): bool
    {
        try {
            $stmt = $this->pdo->query('SELECT 1 FROM ' . self::TABLE . ' LIMIT 1');
            return $stmt !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array{auto_delete:bool,retention_days:int,note:string} */
    public function retentionPolicy(): array
    {
        return [
            'auto_delete' => false,
            'retention_days' => 1095,
            'note' => '库存余额与流水保留 3 年（审计）；任何 DELETE 需人工确认（docs/DATABASE-DELETE-POLICY.md）',
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castBalance(array $row): array
    {
        $onHand = round((float) ($row['on_hand'] ?? 0), 4);
        $reserved = round((float) ($row['reserved'] ?? 0), 4);
        return [
            'id' => (int) ($row['id'] ?? 0),
            'warehouse_code' => (string) ($row['warehouse_code'] ?? ''),
            'warehouse_name' => (string) ($row['warehouse_name'] ?? ''),
            'sku' => (string) ($row['sku'] ?? ''),
            'on_hand' => $onHand,
            'reserved' => $reserved,
            'available' => round(max(0.0, $onHand - $reserved), 4),
            'safety_stock' => round((float) ($row['safety_stock'] ?? 0), 4),
            'version' => (int) ($row['version'] ?? 1),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function castTxn(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'txn_no' => (string) ($row['txn_no'] ?? ''),
            'warehouse_code' => (string) ($row['warehouse_code'] ?? ''),
            'sku' => (string) ($row['sku'] ?? ''),
            'type' => (string) ($row['type'] ?? 'in'),
            'qty' => round((float) ($row['qty'] ?? 0), 4),
            'note' => (string) ($row['note'] ?? ''),
            'dedupe_key' => $row['dedupe_key'] === null ? null : (string) $row['dedupe_key'],
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function validateBalance(array $input): array
    {
        $warehouse = $this->validateWarehouse((string) ($input['warehouse_code'] ?? ''));
        $sku = $this->validateSku((string) ($input['sku'] ?? ''));
        $onHand = (float) ($input['on_hand'] ?? 0);
        if (!is_finite($onHand) || $onHand < 0.0) {
            throw new InvalidArgumentException('在库数量必须为非负数');
        }
        $reserved = (float) ($input['reserved'] ?? 0);
        if (!is_finite($reserved) || $reserved < 0.0) {
            throw new InvalidArgumentException('预留数量必须为非负数');
        }
        if ($reserved > $onHand + 0.0001) {
            throw new InvalidArgumentException('预留数量不能超过在库数量');
        }
        $safety = (float) ($input['safety_stock'] ?? 0);
        if (!is_finite($safety) || $safety < 0.0) {
            throw new InvalidArgumentException('安全库存必须为非负数');
        }
        $warehouseName = trim((string) ($input['warehouse_name'] ?? ''));
        if (mb_strlen($warehouseName) > 120) {
            throw new InvalidArgumentException('仓库名称最长 120 字符');
        }
        return [
            'warehouse_code' => $warehouse,
            'warehouse_name' => $warehouseName,
            'sku' => $sku,
            'on_hand' => round($onHand, 4),
            'reserved' => round($reserved, 4),
            'safety_stock' => round($safety, 4),
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function validateTxn(array $input): array
    {
        $warehouse = $this->validateWarehouse((string) ($input['warehouse_code'] ?? ''));
        $sku = $this->validateSku((string) ($input['sku'] ?? ''));
        $type = strtolower(trim((string) ($input['type'] ?? '')));
        if (!in_array($type, self::TXN_TYPES, true)) {
            throw new InvalidArgumentException('库存流水类型非法（in/out/reserve/release/transfer）');
        }
        $qty = (float) ($input['qty'] ?? 0);
        if (!is_finite($qty) || $qty <= 0.0) {
            throw new InvalidArgumentException('流水数量必须大于 0');
        }
        $txnNo = strtoupper(trim((string) ($input['txn_no'] ?? '')));
        if ($txnNo === '') {
            $txnNo = 'TXN-' . date('Ymd') . '-' . strtoupper(substr(hash('sha256', $warehouse . '|' . $sku . '|' . $type . '|' . $qty . '|' . date('c')), 0, 6));
        }
        if (preg_match(self::TXN_NO_PATTERN, $txnNo) !== 1) {
            throw new InvalidArgumentException('库存流水号格式非法');
        }
        $note = trim((string) ($input['note'] ?? ''));
        if (mb_strlen($note) > 255) {
            throw new InvalidArgumentException('流水备注最长 255 字符');
        }
        $dedupe = $input['dedupe_key'] ?? null;
        if ($dedupe !== null && $dedupe !== '') {
            $dedupe = trim((string) $dedupe);
            if (preg_match('/^[A-Za-z0-9._:-]{4,120}$/', $dedupe) !== 1) {
                throw new InvalidArgumentException('dedupe_key 格式非法');
            }
        } else {
            $dedupe = null;
        }
        return [
            'txn_no' => $txnNo,
            'warehouse_code' => $warehouse,
            'sku' => $sku,
            'type' => $type,
            'qty' => round($qty, 4),
            'note' => $note,
            'dedupe_key' => $dedupe,
            'created_at' => date('Y-m-d H:i:s'),
        ];
    }

    private function validateWarehouse(string $warehouseCode): string
    {
        $warehouseCode = strtoupper(trim($warehouseCode));
        if (preg_match(self::WAREHOUSE_PATTERN, $warehouseCode) !== 1) {
            throw new InvalidArgumentException('仓库编码格式非法（示例 WH-SZ-01）');
        }
        return $warehouseCode;
    }

    private function validateSku(string $sku): string
    {
        $sku = trim($sku);
        if (preg_match(self::SKU_PATTERN, $sku) !== 1) {
            throw new InvalidArgumentException('SKU 格式非法');
        }
        return $sku;
    }
}
