<?php
declare(strict_types=1);

/**
 * RD 职能矩阵 / 产品概念 / 财务快照仓储（SQLite+MySQL 兼容，只增不删）。
 *
 * 不执行 DELETE/TRUNCATE/DROP；状态变更走 UPDATE；财务快照 append-only。
 */
final class PdoRndFunctionMatrixRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * 新增工作事项。
     *
     * @param array<string, mixed> $data function/title/status/critical/deliverable/owner/evidence
     * @return array<string, mixed>
     */
    public function addItem(int $programId, array $data): array
    {
        $programId = $this->programId($programId);
        $function = $this->functionKey($data['function'] ?? $data['function_key'] ?? '');
        $title = $this->requiredString($data['title'] ?? '', '工作事项标题', 200);
        $status = $this->itemStatus($data['status'] ?? 'planned');
        $critical = ($data['critical'] ?? false) === true || (int) ($data['critical'] ?? 0) === 1;
        $deliverable = $this->optionalString($data['deliverable'] ?? '', 120);
        $owner = $this->optionalString($data['owner'] ?? '', 80);
        $evidence = $this->optionalString($data['evidence'] ?? '', 5000);
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_function_item (program_id,function_key,title,status,critical,deliverable,owner,evidence,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$programId, $function, $title, $status, $critical ? 1 : 0, $deliverable, $owner, $evidence, $now, $now]);
        return [
            'id' => (int) $this->pdo->lastInsertId(),
            'program_id' => $programId,
            'function' => $function,
            'title' => $title,
            'status' => $status,
            'critical' => $critical,
            'deliverable' => $deliverable,
            'owner' => $owner,
            'evidence' => $evidence,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function items(?int $programId = null, int $limit = 200): array
    {
        $limit = max(1, min(500, $limit));
        $sql = 'SELECT id,program_id,function_key,title,status,critical,deliverable,owner,evidence FROM sc_rnd_function_item';
        $args = [];
        if ($programId !== null && $programId > 0) {
            $sql .= ' WHERE program_id=?';
            $args[] = $programId;
        }
        $sql .= ' ORDER BY id DESC LIMIT ?';
        $stmt = $this->pdo->prepare($sql);
        $index = 1;
        foreach ($args as $arg) {
            $stmt->bindValue($index++, (int) $arg, PDO::PARAM_INT);
        }
        $stmt->bindValue($index, $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'program_id' => (int) $row['program_id'],
            'function' => (string) $row['function_key'],
            'title' => (string) $row['title'],
            'status' => (string) $row['status'],
            'critical' => (int) $row['critical'] === 1,
            'deliverable' => (string) $row['deliverable'],
            'owner' => (string) $row['owner'],
            'evidence' => (string) ($row['evidence'] ?? ''),
        ], $rows);
    }

    /** @return array<string, mixed>|null */
    public function findItem(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT id,program_id,function_key,title,status,critical,deliverable,owner,evidence FROM sc_rnd_function_item WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'program_id' => (int) $row['program_id'],
            'function' => (string) $row['function_key'],
            'title' => (string) $row['title'],
            'status' => (string) $row['status'],
            'critical' => (int) $row['critical'] === 1,
            'deliverable' => (string) $row['deliverable'],
            'owner' => (string) $row['owner'],
            'evidence' => (string) ($row['evidence'] ?? ''),
        ];
    }

    public function updateItemStatus(int $id, string $status): bool
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('工作事项 id 非法');
        }
        $status = $this->itemStatus($status);
        $current = $this->findItem($id);
        if ($current === null) {
            return false;
        }
        $from = (string) $current['status'];
        if ($from === $status) {
            return false;
        }
        $allowed = RndFunctionMatrixEngine::ITEM_TRANSITIONS[$from] ?? [];
        if (!in_array($status, $allowed, true)) {
            throw new InvalidArgumentException('非法状态迁移：' . $from . ' → ' . $status);
        }
        $stmt = $this->pdo->prepare('UPDATE sc_rnd_function_item SET status=?, updated_at=? WHERE id=? AND status=?');
        $stmt->execute([$status, date('Y-m-d H:i:s'), $id, $from]);
        return $stmt->rowCount() > 0;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function addFeature(int $programId, array $data): array
    {
        $programId = $this->programId($programId);
        $name = $this->requiredString($data['name'] ?? '', '概念特性名称', 200);
        $function = $this->functionKey($data['function'] ?? $data['function_key'] ?? '');
        $status = $this->featureStatus($data['status'] ?? 'defined');
        $critical = ($data['critical'] ?? false) === true || (int) ($data['critical'] ?? 0) === 1;
        $evidence = $this->optionalString($data['evidence'] ?? '', 5000);
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_concept_feature (program_id,name,function_key,status,critical,evidence,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)');
        $stmt->execute([$programId, $name, $function, $status, $critical ? 1 : 0, $evidence, $now, $now]);
        return [
            'id' => (int) $this->pdo->lastInsertId(),
            'program_id' => $programId,
            'name' => $name,
            'function' => $function,
            'status' => $status,
            'critical' => $critical,
            'evidence' => $evidence,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function features(?int $programId = null, int $limit = 200): array
    {
        $limit = max(1, min(500, $limit));
        $sql = 'SELECT id,program_id,name,function_key,status,critical,evidence FROM sc_rnd_concept_feature';
        $args = [];
        if ($programId !== null && $programId > 0) {
            $sql .= ' WHERE program_id=?';
            $args[] = $programId;
        }
        $sql .= ' ORDER BY id DESC LIMIT ?';
        $stmt = $this->pdo->prepare($sql);
        $index = 1;
        foreach ($args as $arg) {
            $stmt->bindValue($index++, (int) $arg, PDO::PARAM_INT);
        }
        $stmt->bindValue($index, $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'program_id' => (int) $row['program_id'],
            'name' => (string) $row['name'],
            'function' => (string) $row['function_key'],
            'status' => (string) $row['status'],
            'critical' => (int) $row['critical'] === 1,
            'evidence' => (string) ($row['evidence'] ?? ''),
        ], $rows);
    }

    /** @return array<string, mixed>|null */
    public function findFeature(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT id,program_id,name,function_key,status,critical,evidence FROM sc_rnd_concept_feature WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'program_id' => (int) $row['program_id'],
            'name' => (string) $row['name'],
            'function' => (string) $row['function_key'],
            'status' => (string) $row['status'],
            'critical' => (int) $row['critical'] === 1,
            'evidence' => (string) ($row['evidence'] ?? ''),
        ];
    }

    public function updateFeatureStatus(int $id, string $status): bool
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('概念特性 id 非法');
        }
        $status = $this->featureStatus($status);
        $current = $this->findFeature($id);
        if ($current === null) {
            return false;
        }
        $from = (string) $current['status'];
        if ($from === $status) {
            return false;
        }
        $allowed = RndFunctionMatrixEngine::FEATURE_TRANSITIONS[$from] ?? [];
        if (!in_array($status, $allowed, true)) {
            throw new InvalidArgumentException('非法特性状态迁移：' . $from . ' → ' . $status);
        }
        $stmt = $this->pdo->prepare('UPDATE sc_rnd_concept_feature SET status=?, updated_at=? WHERE id=? AND status=?');
        $stmt->execute([$status, date('Y-m-d H:i:s'), $id, $from]);
        return $stmt->rowCount() > 0;
    }

    /**
     * 追加财务快照（不覆盖历史）。
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function addFinanceSnapshot(int $programId, array $data): array
    {
        $programId = $this->programId($programId);
        $budget = $this->nonNegative($data['budget'] ?? 0, '预算');
        $committed = $this->nonNegative($data['committed'] ?? 0, '承诺');
        $spent = $this->nonNegative($data['spent'] ?? 0, '实耗');
        $forecast = $this->nonNegative($data['forecast'] ?? $spent, '预测');
        $unitCost = $this->nonNegative($data['unit_cost'] ?? 0, '单台成本');
        $price = $this->nonNegative($data['price'] ?? 0, '售价');
        $volume = max(0, (int) ($data['volume'] ?? 0));
        $note = $this->optionalString($data['note'] ?? '', 500);
        $capturedBy = $this->optionalString($data['captured_by'] ?? '', 80);
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare('INSERT INTO sc_rnd_finance_snapshot (program_id,budget,committed,spent,forecast,unit_cost,price,volume,note,captured_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$programId, $budget, $committed, $spent, $forecast, $unitCost, $price, $volume, $note, $capturedBy, $now]);
        return [
            'id' => (int) $this->pdo->lastInsertId(),
            'program_id' => $programId,
            'budget' => $budget,
            'committed' => $committed,
            'spent' => $spent,
            'forecast' => $forecast,
            'unit_cost' => $unitCost,
            'price' => $price,
            'volume' => $volume,
            'note' => $note,
            'captured_by' => $capturedBy,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function latestFinance(int $programId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT budget,committed,spent,forecast,unit_cost,price,volume,note,captured_by,created_at FROM sc_rnd_finance_snapshot WHERE program_id=? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$this->programId($programId)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return [
            'budget' => (float) $row['budget'],
            'committed' => (float) $row['committed'],
            'spent' => (float) $row['spent'],
            'forecast' => (float) $row['forecast'],
            'unit_cost' => (float) $row['unit_cost'],
            'price' => (float) $row['price'],
            'volume' => (int) $row['volume'],
            'note' => (string) $row['note'],
            'captured_by' => (string) $row['captured_by'],
            'created_at' => (string) $row['created_at'],
        ];
    }

    /**
     * 重复工作事项分组（只读提示，不删除历史）。
     *
     * @return list<array<string, mixed>>
     */
    public function duplicateItemGroups(int $limit = 50, ?int $programId = null): array
    {
        $limit = max(1, min(200, $limit));
        $sql = 'SELECT program_id,function_key,title,COUNT(*) AS duplicate_count,MIN(id) AS first_id,MAX(id) AS last_id '
            . 'FROM sc_rnd_function_item';
        $args = [];
        if ($programId !== null && $programId > 0) {
            $sql .= ' WHERE program_id=?';
            $args[] = $programId;
        }
        $sql .= ' GROUP BY program_id,function_key,title HAVING COUNT(*)>1 ORDER BY duplicate_count DESC,last_id DESC LIMIT ?';
        $stmt = $this->pdo->prepare($sql);
        $index = 1;
        foreach ($args as $arg) {
            $stmt->bindValue($index++, (int) $arg, PDO::PARAM_INT);
        }
        $stmt->bindValue($index, $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(static fn (array $row): array => [
            'program_id' => (int) $row['program_id'],
            'function' => (string) $row['function_key'],
            'title' => (string) $row['title'],
            'duplicate_count' => (int) $row['duplicate_count'],
            'first_id' => (int) $row['first_id'],
            'last_id' => (int) $row['last_id'],
        ], $rows);
    }

    /**
     * 重复概念特性分组（只读提示，不删除历史）。
     *
     * @return list<array<string, mixed>>
     */
    public function duplicateFeatureGroups(int $limit = 50, ?int $programId = null): array
    {
        $limit = max(1, min(200, $limit));
        $sql = 'SELECT program_id,function_key,name,COUNT(*) AS duplicate_count,MIN(id) AS first_id,MAX(id) AS last_id '
            . 'FROM sc_rnd_concept_feature';
        $args = [];
        if ($programId !== null && $programId > 0) {
            $sql .= ' WHERE program_id=?';
            $args[] = $programId;
        }
        $sql .= ' GROUP BY program_id,function_key,name HAVING COUNT(*)>1 ORDER BY duplicate_count DESC,last_id DESC LIMIT ?';
        $stmt = $this->pdo->prepare($sql);
        $index = 1;
        foreach ($args as $arg) {
            $stmt->bindValue($index++, (int) $arg, PDO::PARAM_INT);
        }
        $stmt->bindValue($index, $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(static fn (array $row): array => [
            'program_id' => (int) $row['program_id'],
            'function' => (string) $row['function_key'],
            'name' => (string) $row['name'],
            'duplicate_count' => (int) $row['duplicate_count'],
            'first_id' => (int) $row['first_id'],
            'last_id' => (int) $row['last_id'],
        ], $rows);
    }

    /**
     * 财务快照历史（append-only，最新在前）。
     *
     * @return list<array<string, mixed>>
     */
    public function financeHistory(int $programId, int $limit = 12): array
    {
        $limit = max(1, min(60, $limit));
        $stmt = $this->pdo->prepare('SELECT id,budget,committed,spent,forecast,unit_cost,price,volume,note,captured_by,created_at FROM sc_rnd_finance_snapshot WHERE program_id=? ORDER BY id DESC LIMIT ?');
        $stmt->bindValue(1, $this->programId($programId), PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'budget' => (float) $row['budget'],
            'committed' => (float) $row['committed'],
            'spent' => (float) $row['spent'],
            'forecast' => (float) $row['forecast'],
            'unit_cost' => (float) $row['unit_cost'],
            'price' => (float) $row['price'],
            'volume' => (int) $row['volume'],
            'note' => (string) $row['note'],
            'captured_by' => (string) $row['captured_by'],
            'created_at' => (string) $row['created_at'],
        ], $rows);
    }

    /**
     * 每个程序最新一条财务快照（跨程序汇总用）。
     *
     * @return list<array<string, mixed>>
     */
    public function latestFinanceAll(): array
    {
        $sql = 'SELECT f.program_id,f.budget,f.committed,f.spent,f.forecast,f.unit_cost,f.price,f.volume,f.note,f.captured_by,f.created_at '
            . 'FROM sc_rnd_finance_snapshot f INNER JOIN (SELECT program_id,MAX(id) AS mid FROM sc_rnd_finance_snapshot GROUP BY program_id) x ON f.id=x.mid '
            . 'ORDER BY f.program_id ASC';
        $stmt = $this->pdo->query($sql);
        $rows = $stmt === false ? [] : ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        return array_map(static fn (array $row): array => [
            'program_id' => (int) $row['program_id'],
            'budget' => (float) $row['budget'],
            'committed' => (float) $row['committed'],
            'spent' => (float) $row['spent'],
            'forecast' => (float) $row['forecast'],
            'unit_cost' => (float) $row['unit_cost'],
            'price' => (float) $row['price'],
            'volume' => (int) $row['volume'],
            'note' => (string) $row['note'],
            'captured_by' => (string) $row['captured_by'],
            'created_at' => (string) $row['created_at'],
        ], $rows);
    }

    /**
     * 组装 RndFunctionMatrixEngine 输入。
     *
     * @return array{items: list<array<string, mixed>>, features: list<array<string, mixed>>, finance: array<string, mixed>}
     */
    public function engineInput(int $programId): array
    {
        return [
            'items' => $this->items($programId, 500),
            'features' => $this->features($programId, 500),
            'finance' => $this->latestFinance($programId) ?? [],
        ];
    }

    private function programId(int $programId): int
    {
        if ($programId <= 0) {
            throw new InvalidArgumentException('program_id 必须为正整数');
        }
        return $programId;
    }

    private function functionKey(mixed $value): string
    {
        $value = trim((string) $value);
        if (!isset(RndFunctionMatrixEngine::FUNCTIONS[$value])) {
            throw new InvalidArgumentException('未知 RD 职能：' . $value);
        }
        return $value;
    }

    private function itemStatus(mixed $value): string
    {
        $value = trim((string) $value);
        if (!in_array($value, RndFunctionMatrixEngine::ITEM_STATUSES, true)) {
            throw new InvalidArgumentException('非法工作事项状态：' . $value);
        }
        return $value;
    }

    private function featureStatus(mixed $value): string
    {
        $value = trim((string) $value);
        if (!in_array($value, RndFunctionMatrixEngine::FEATURE_STATUSES, true)) {
            throw new InvalidArgumentException('非法概念特性状态：' . $value);
        }
        return $value;
    }

    private function requiredString(mixed $value, string $label, int $max): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            throw new InvalidArgumentException($label . '不能为空');
        }
        if (mb_strlen($value) > $max) {
            throw new InvalidArgumentException($label . '过长（上限 ' . $max . '）');
        }
        return $value;
    }

    private function optionalString(mixed $value, int $max): string
    {
        $value = trim((string) $value);
        if (mb_strlen($value) > $max) {
            throw new InvalidArgumentException('文本过长（上限 ' . $max . '）');
        }
        return $value;
    }

    private function nonNegative(mixed $value, string $label): float
    {
        if (!is_numeric($value)) {
            throw new InvalidArgumentException($label . '必须为数字');
        }
        $number = (float) $value;
        if ($number < 0) {
            throw new InvalidArgumentException($label . '不能为负');
        }
        return $number;
    }
}
