<?php
declare(strict_types=1);

/**
 * 物料规模化仓储：热属性索引、导入批次账本、质量工单。
 * MySQL / SQLite 双兼容；不做删除（关单用 status）。
 */
final class PdoMaterialScaleRepository
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /** 热属性 upsert（按 material_id + attr_code + value_text 唯一） */
    public function upsertAttr(int $materialId, string $attrCode, ?string $valueText, ?float $valueNum = null, int $weight = 100): int
    {
        if ($materialId < 1) {
            throw new InvalidArgumentException('material_id 必须为正整数');
        }
        $attrCode = trim($attrCode);
        if ($attrCode === '' || strlen($attrCode) > 64) {
            throw new InvalidArgumentException('attr_code 非法');
        }
        $st = $this->pdo->prepare('SELECT id FROM sc_material_attr_index WHERE material_id = ? AND attr_code = ? AND ((value_text = ?) OR (value_text IS NULL AND ? IS NULL)) LIMIT 1');
        $st->execute([$materialId, $attrCode, $valueText, $valueText]);
        $id = $st->fetchColumn();
        if ($id !== false) {
            $up = $this->pdo->prepare('UPDATE sc_material_attr_index SET value_num = ?, weight = ? WHERE id = ?');
            $up->execute([$valueNum, $weight, (int) $id]);
            return (int) $id;
        }
        $ins = $this->pdo->prepare('INSERT INTO sc_material_attr_index (material_id, attr_code, value_text, value_num, weight) VALUES (?,?,?,?,?)');
        $ins->execute([$materialId, $attrCode, $valueText, $valueNum, $weight]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * 批量写属性，返回成功条数；单条失败不中断整批（计入 failed）。
     * @param array<int,array{attr_code:string,value_text?:?string,value_num?:?float,weight?:int}> $attrs
     * @return array{ok:int,failed:int}
     */
    public function bulkAttrs(int $materialId, array $attrs): array
    {
        $ok = 0;
        $failed = 0;
        foreach ($attrs as $a) {
            try {
                $this->upsertAttr($materialId, (string) ($a['attr_code'] ?? ''), $a['value_text'] ?? null, isset($a['value_num']) ? (float) $a['value_num'] : null, (int) ($a['weight'] ?? 100));
                $ok++;
            } catch (Throwable) {
                $failed++;
            }
        }
        return ['ok' => $ok, 'failed' => $failed];
    }

    /** @return array<int,array<string,mixed>> */
    public function attrsOf(int $materialId): array
    {
        $st = $this->pdo->prepare('SELECT attr_code, value_text, value_num, weight FROM sc_material_attr_index WHERE material_id = ? ORDER BY attr_code, id');
        $st->execute([$materialId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** 按属性筛选（用于聚合/筛选验证）：返回 material_id 列表 */
    public function filterByAttr(string $attrCode, ?float $min = null, ?float $max = null, int $limit = 100): array
    {
        $limit = max(1, min(1000, $limit));
        $sql = 'SELECT DISTINCT material_id FROM sc_material_attr_index WHERE attr_code = ?';
        $args = [$attrCode];
        if ($min !== null) { $sql .= ' AND value_num >= ?'; $args[] = $min; }
        if ($max !== null) { $sql .= ' AND value_num <= ?'; $args[] = $max; }
        $sql .= ' ORDER BY material_id LIMIT ' . $limit;
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    /** 开导入批次（幂等：同 batch_no 返回已有 id） */
    public function openImportBatch(string $batchNo, string $source, int $totalRows = 0): int
    {
        MaterialImportPlanner::assertBatchNo($batchNo);
        $st = $this->pdo->prepare('SELECT id FROM sc_material_import_batch WHERE batch_no = ?');
        $st->execute([$batchNo]);
        $id = $st->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        $ins = $this->pdo->prepare('INSERT INTO sc_material_import_batch (batch_no, source, total_rows, status, started_at) VALUES (?,?,?,\'running\',?)');
        $ins->execute([$batchNo, $source, $totalRows, date('Y-m-d H:i:s')]);
        return (int) $this->pdo->lastInsertId();
    }

    public function finishImportBatch(int $id, int $okRows, int $failedRows, string $status = 'done', ?string $reportPath = null): bool
    {
        if (!in_array($status, ['done', 'failed', 'rolled_back'], true)) {
            throw new InvalidArgumentException('非法批次状态：' . $status);
        }
        $st = $this->pdo->prepare('UPDATE sc_material_import_batch SET ok_rows = ?, failed_rows = ?, status = ?, report_path = ?, finished_at = ? WHERE id = ?');
        $st->execute([$okRows, $failedRows, $status, $reportPath, date('Y-m-d H:i:s'), $id]);
        return $st->rowCount() > 0;
    }

    /** @return array<string,mixed>|null */
    public function importBatch(string $batchNo): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM sc_material_import_batch WHERE batch_no = ?');
        $st->execute([$batchNo]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function recordIssue(int $materialId, string $ruleCode, string $severity, string $detail = ''): int
    {
        if (!in_array($severity, ['info', 'warn', 'error'], true)) {
            throw new InvalidArgumentException('非法严重度：' . $severity);
        }
        $st = $this->pdo->prepare('INSERT INTO sc_material_quality_issue (material_id, rule_code, severity, detail) VALUES (?,?,?,?)');
        $st->execute([$materialId, $ruleCode, $severity, mb_substr($detail, 0, 1000)]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function openIssues(string $severity = '', int $limit = 50): array
    {
        $limit = max(1, min(500, $limit));
        $sql = 'SELECT * FROM sc_material_quality_issue WHERE status = \'open\'';
        $args = [];
        if (in_array($severity, ['info', 'warn', 'error'], true)) {
            $sql .= ' AND severity = ?';
            $args[] = $severity;
        }
        $sql .= ' ORDER BY id DESC LIMIT ' . $limit;
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** 记录去重候选（幂等：同 key + 同 pair 只记一次） */
    public function recordDedupCandidate(string $key, int $materialId, int $matchedMaterialId, float $score = 100.0): bool
    {
        $st = $this->pdo->prepare('SELECT id FROM sc_material_dedup_candidate WHERE dedup_key = ? AND material_id = ? AND matched_material_id = ? LIMIT 1');
        $st->execute([$key, $materialId, $matchedMaterialId]);
        if ($st->fetchColumn() !== false) {
            return false;
        }
        $ins = $this->pdo->prepare('INSERT INTO sc_material_dedup_candidate (dedup_key, material_id, matched_material_id, score, status) VALUES (?,?,?,?,\'open\')');
        $ins->execute([$key, $materialId, $matchedMaterialId, $score]);
        return true;
    }

    /** @return array<int,array<string,mixed>> */
    public function openDedupCandidates(int $limit = 50): array
    {
        $limit = max(1, min(500, $limit));
        $st = $this->pdo->prepare('SELECT * FROM sc_material_dedup_candidate WHERE status = \'open\' ORDER BY id DESC LIMIT ' . $limit);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** 复核结论：只改 open 状态，已决策不覆盖 */
    public function decideDedupCandidate(int $id, string $decision, string $note = ''): bool
    {
        if (!in_array($decision, ['merged', 'dismissed'], true)) {
            throw new InvalidArgumentException('非法复核结论：' . $decision);
        }
        $st = $this->pdo->prepare('UPDATE sc_material_dedup_candidate SET status = ?, updated_at = ? WHERE id = ? AND status = \'open\'');
        $st->execute([$decision, date('Y-m-d H:i:s'), $id]);
        return $st->rowCount() > 0;
    }

    /** 质量汇总（按规则/严重度计数） */
    public function issueSummary(): array
    {
        $out = ['open_total' => 0, 'by_severity' => [], 'by_rule' => []];
        foreach ($this->pdo->query('SELECT severity, COUNT(*) AS c FROM sc_material_quality_issue WHERE status = \'open\' GROUP BY severity')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out['by_severity'][(string) $r['severity']] = (int) $r['c'];
            $out['open_total'] += (int) $r['c'];
        }
        foreach ($this->pdo->query('SELECT rule_code, COUNT(*) AS c FROM sc_material_quality_issue WHERE status = \'open\' GROUP BY rule_code ORDER BY c DESC LIMIT 10')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out['by_rule'][(string) $r['rule_code']] = (int) $r['c'];
        }
        return $out;
    }
}
