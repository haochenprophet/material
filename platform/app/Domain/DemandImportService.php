<?php
declare(strict_types=1);

/**
 * 需求批量导入：兼容 Excel 导出的 CSV / BOM 文本。
 * 一行一条物料，相同“需求标题”自动合并为一条需求。
 */
final class DemandImportService
{
    public const MAX_ROWS = 2000;
    private const HEADER_ALIASES = [
        'title' => ['title', 'requirement title', 'demand title', 'item title', 'requirement', '需求标题', '标题', '需求名称', 'group', '分组', '需求单号', '采购单号', '项目名称'],
        'category' => ['category', 'category_key', 'material category', '物料类别', '品类', '物料分类'],
        'spec' => ['spec', 'specification', 'technical spec', 'technical specification', '技术规格', '规格', '规格要求', '规格描述'],
        'quality' => ['quality', 'quality requirement', 'quality requirements', 'quality_requirements', '品质要求', '品质与交付要求', '质量要求'],
        'deadline' => ['deadline', 'due date', 'quote due date', '报价截止日', '截止日期', '报价截止日期'],
        'package_price' => ['package_price', 'package price', '打包价格', '打包价', '整包价'],
        'currency' => ['currency', '币种', '货币'],
        'material_part' => ['material_part', 'part number', 'part no', 'part no.', 'partno', 'pn', 'mpn', '料号', '物料编码', '物料编号', '零件号', '型号'],
        'material_name' => ['material_name', 'part name', 'description', '物料名称', '名称', '品名', '物料描述', '描述'],
        'brand' => ['brand', 'manufacturer', 'mfr', '品牌', '厂家', '制造商', '厂商'],
        'package_type' => ['package_type', 'package', 'footprint', 'case', '封装', '封装形式', '封装规格'],
        'params_text' => ['params_text', 'params', 'parameters', 'parameter', 'attributes', '参数', '规格参数', '关键参数', '参数描述'],
        'quantity' => ['quantity', 'qty', 'order qty', 'demand quantity', '数量', '需求数量', '采购数量', '订购数量'],
        'unit' => ['unit', 'uom', '单位', '计量单位'],
        'target_price' => ['target_price', 'target price', 'unit price', 'price', '目标单价', '单价', '价格', '含税单价', '目标价'],
        'need_date' => ['need_date', 'need date', 'required date', 'delivery date', '交期', '到货日期', '需求日期', '需求交期', '要求交期', '到货时间'],
        'note' => ['note', 'notes', 'remark', 'remarks', 'comment', 'comments', '备注', '说明'],
    ];

    public function __construct(private readonly DemandCenterService $service, private readonly PDO $pdo)
    {
    }

    /** @param array<int,string> $csvs 多份需求 CSV 合并为一份（保留首份表头，后续文件按表头对齐）。 */
    public static function mergeCsvDocuments(array $csvs): string
    {
        $header = null;
        $headerNorm = [];
        $rows = [];
        foreach ($csvs as $csv) {
            $csv = preg_replace('/^\xEF\xBB\xBF/', '', (string) $csv) ?? (string) $csv;
            $lines = preg_split('/\r\n|\r|\n/', $csv) ?: [];
            $delimiter = self::detectDelimiterStatic($lines);
            $fileRows = [];
            foreach ($lines as $line) {
                if (trim($line) === '') { continue; }
                $cells = str_getcsv($line, $delimiter, '"', '\\');
                if ($cells === false) { continue; }
                $fileRows[] = array_map(static fn ($v): string => trim((string) $v), $cells);
            }
            if ($fileRows === []) { continue; }
            $fileHeader = array_shift($fileRows);
            if ($header === null) {
                $header = $fileHeader;
                $headerNorm = array_map(static fn (string $v): string => self::normalizeHeader($v), $header);
                foreach ($fileRows as $row) { $rows[] = $row; }
                continue;
            }
            $fileNorm = array_map(static fn (string $v): string => self::normalizeHeader($v), $fileHeader);
            $fileMap = [];
            foreach ($fileNorm as $idx => $name) { if ($name !== '') { $fileMap[$name] = $idx; } }
            $matched = 0;
            foreach ($headerNorm as $name) { if ($name !== '' && isset($fileMap[$name])) { $matched++; } }
            foreach ($fileRows as $row) {
                if ($matched === 0) { $rows[] = $row; continue; }
                $aligned = [];
                foreach ($headerNorm as $name) {
                    $aligned[] = ($name !== '' && isset($fileMap[$name])) ? (string) ($row[$fileMap[$name]] ?? '') : '';
                }
                $rows[] = $aligned;
            }
        }
        if ($header === null) { return ''; }
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) { throw new RuntimeException('合并缓冲区创建失败'); }
        fputcsv($stream, $header, ',', '"', '');
        foreach ($rows as $row) { fputcsv($stream, CsvSafe::row($row), ',', '"', ''); }
        rewind($stream);
        $merged = (string) stream_get_contents($stream);
        fclose($stream);
        return $merged;
    }

    private static function normalizeHeader(string $value): string
    {
        return (string) preg_replace('/[\s_\-（）()\/]+/u', '', strtolower(trim($value)));
    }

    /** @param array<int,string> $lines */
    private static function detectDelimiterStatic(array $lines): string
    {
        foreach ($lines as $line) {
            if (trim($line) === '') { continue; }
            $counts = [',' => substr_count($line, ','), "\t" => substr_count($line, "\t"), ';' => substr_count($line, ';')];
            arsort($counts);
            $key = (string) array_key_first($counts);
            return ($counts[$key] > 0) ? $key : ',';
        }
        return ',';
    }

    /**
     * @param array<string,int> $mapping 可选列映射：字段 => 列下标
     * @return array{groups:array<int,array<string,mixed>>,errors:array<int,string>,rows:int,merged:int,headers:array<int,string>}
     */
    public function parse(string $csv, array $mapping = []): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $lines = preg_split('/\r\n|\r|\n/', $csv) ?: [];
        $rows = [];
        $delimiter = $this->detectDelimiter($lines);
        foreach ($lines as $line) {
            if (trim($line) === '') { continue; }
            $cells = str_getcsv($line, $delimiter, '"', '\\');
            if ($cells === false) { continue; }
            $rows[] = array_map(static fn ($v): string => trim((string) $v), $cells);
        }
        if ($rows === []) { return ['groups' => [], 'errors' => ['CSV 为空'], 'rows' => 0, 'merged' => 0, 'headers' => []]; }
        $header = array_shift($rows);
        $map = $mapping !== [] ? $this->normalizeMapping($mapping, count($header)) : $this->mapHeader($header);
        if (!isset($map['title'], $map['material_part'])) {
            return ['groups' => [], 'errors' => ['表头必须包含“需求标题/标题”和“料号/material_part”，或使用列映射'], 'rows' => count($rows), 'merged' => 0, 'headers' => array_values(array_map('strval', $header))];
        }
        if (count($rows) > self::MAX_ROWS) { return ['groups' => [], 'errors' => ['单次最多导入 ' . self::MAX_ROWS . ' 行'], 'rows' => count($rows), 'merged' => 0, 'headers' => array_values(array_map('strval', $header))]; }
        $groups = []; $errors = []; $merged = 0;
        foreach ($rows as $index => $cells) {
            $lineNo = $index + 2;
            $get = static function (string $key) use ($map, $cells): string {
                $idx = $map[$key] ?? -1;
                return $idx >= 0 ? trim((string) ($cells[$idx] ?? '')) : '';
            };
            $title = $get('title');
            $part = $get('material_part');
            if ($title === '' || $part === '') { $errors[] = '第 ' . $lineNo . ' 行缺少标题或料号'; continue; }
            $qty = (float) str_replace([',', ' '], '', $get('quantity'));
            if ($qty <= 0) { $errors[] = '第 ' . $lineNo . ' 行数量必须大于 0'; continue; }
            $target = (float) str_replace([',', ' '], '', $get('target_price'));
            if ($target < 0) { $errors[] = '第 ' . $lineNo . ' 行目标单价不能为负'; continue; }
            $deadlineRaw = $get('deadline');
            $deadline = $this->normalizeDate($deadlineRaw);
            if ($deadlineRaw !== '' && $deadline === null) { $errors[] = '第 ' . $lineNo . ' 行报价截止日格式非法'; continue; }
            $needDateRaw = $get('need_date');
            $needDate = $this->normalizeDate($needDateRaw);
            if ($needDateRaw !== '' && $needDate === null) { $errors[] = '第 ' . $lineNo . ' 行到货日期格式非法'; continue; }
            if (!isset($groups[$title])) {
                $spec = $get('spec');
                $quality = $get('quality');
                $groups[$title] = [
                    'title' => $title, 'category_key' => $get('category'),
                    'spec' => $spec !== '' ? $spec : '文档导入：待补充技术规格',
                    'quality_requirements' => $quality !== '' ? $quality : '文档导入：待补充品质要求',
                    'deadline' => $deadline ?: '',
                    'package_price' => (float) str_replace([',', ' '], '', $get('package_price')),
                    'currency' => $get('currency') ?: 'CNY', 'lines' => [],
                ];
            }
            $groups[$title]['lines'][] = [
                'material_part' => $part, 'material_name' => $get('material_name'),
                'brand' => $get('brand'), 'package_type' => $get('package_type'), 'params_text' => $get('params_text'),
                'quantity' => $qty, 'unit' => $get('unit') ?: 'pcs', 'target_price' => $target,
                'need_date' => $needDate ?: '', 'note' => $get('note'),
            ];
            $lineIndex = count($groups[$title]['lines']) - 1;
            $norm = static fn (string $value): string => mb_strtolower((string) preg_replace('/[\s\-_\/]+/u', '', trim($value)));
            $unitKey = mb_strtolower($get('unit') ?: 'pcs');
            $key = $norm($part) . '|' . ($needDate ?: '') . '|' . $unitKey . '|' . $target . '|' . $norm($get('brand')) . '|' . $norm($get('package_type')) . '|' . $norm($get('params_text')) . '|' . trim($get('note'));
            if (isset($groups[$title]['merge_map'][$key])) {
                $prevIndex = (int) $groups[$title]['merge_map'][$key];
                $groups[$title]['lines'][$prevIndex]['quantity'] += $qty;
                array_pop($groups[$title]['lines']);
                $merged++;
            } else {
                $groups[$title]['merge_map'][$key] = $lineIndex;
            }
        }
        foreach ($groups as &$group) { unset($group['merge_map']); }
        unset($group);
        ksort($groups);
        return ['groups' => array_values($groups), 'errors' => $errors, 'rows' => count($rows), 'merged' => $merged, 'headers' => array_values(array_map('strval', $header))];
    }

    /** @return array<int,string> */
    public function headers(string $csv): array
    {
        $lines = preg_split('/\r\n|\r|\n/', preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv) ?: [];
        foreach ($lines as $line) {
            if (trim($line) === '') { continue; }
            $cells = str_getcsv($line, $this->detectDelimiter($lines), '"', '\\');
            return array_values(array_map(static fn ($v): string => trim((string) $v), is_array($cells) ? $cells : []));
        }
        return [];
    }

    /** @param array<string,int> $mapping @return array<string,int> */
    private function normalizeMapping(array $mapping, int $columnCount): array
    {
        $out = [];
        foreach ($mapping as $field => $index) {
            if (!array_key_exists($field, self::HEADER_ALIASES)) { continue; }
            $index = (int) $index;
            if ($index >= 0 && $index < $columnCount) { $out[(string) $field] = $index; }
        }
        return $out;
    }

    /** @param array<string,mixed> $viewer @return array<string,mixed> */
    public function import(string $csv, array $viewer, string $filename = '', array $mapping = [], bool $draft = false, ?callable $onProgress = null): array
    {
        $parsed = $this->parse($csv, $mapping);
        $groupTotal = count($parsed['groups']);
        if ($onProgress !== null) { $onProgress(0, $groupTotal); }
        $sourceHash = hash('sha256', $csv . '|' . json_encode($mapping) . '|draft=' . ($draft ? '1' : '0'));
        $ownerId = (int) ($viewer['id'] ?? 0);
        if ($parsed['groups'] !== []) {
            try {
                $dup = $this->pdo->prepare('SELECT * FROM sc_demand_import_batch WHERE owner_id=? AND source_hash=? ORDER BY id DESC LIMIT 1');
                $dup->execute([$ownerId, $sourceHash]);
                $existing = $dup->fetch(PDO::FETCH_ASSOC);
                if (is_array($existing)) {
                    $rfqs = [];
                    try {
                        $items = $this->pdo->prepare('SELECT rfq_no FROM sc_demand_import_item WHERE batch_id=? ORDER BY id ASC');
                        $items->execute([(int) $existing['id']]);
                        foreach ($items->fetchAll(PDO::FETCH_ASSOC) ?: [] as $item) { $rfqs[] = (string) $item['rfq_no']; }
                    } catch (Throwable) {}
                    $errors = json_decode((string) ($existing['errors_json'] ?? '[]'), true);
                    return [
                        'created' => 0, 'duplicates' => 0, 'failed' => (int) ($existing['groups_failed'] ?? 0),
                        'errors' => is_array($errors) ? $errors : [], 'rfqs' => $rfqs,
                        'groups' => (int) ($existing['groups_created'] ?? 0) + (int) ($existing['groups_duplicate'] ?? 0) + (int) ($existing['groups_failed'] ?? 0),
                        'rows' => (int) ($existing['total_rows'] ?? 0), 'merged' => 0,
                        'batch_id' => (int) $existing['id'], 'idempotent' => true, 'draft' => $draft,
                    ];
                }
            } catch (Throwable) {
                // 审计表未就绪时继续导入，不阻断主流程。
            }
        }
        $created = 0; $duplicates = 0; $failed = 0; $errors = $parsed['errors']; $rfqs = []; $items = [];
        foreach ($parsed['groups'] as $group) {
            try {
                $result = $this->service->publish($group, $viewer, !$draft);
                $isDuplicate = !empty($result['duplicate']);
                if ($isDuplicate) { $duplicates++; } else { $created++; }
                $rfqs[] = (string) $result['rfq_no'];
                $items[] = ['rfq_no' => (string) $result['rfq_no'], 'title' => (string) $group['title'], 'status' => $isDuplicate ? 'duplicate' : 'created'];
            } catch (Throwable $e) {
                $failed++;
                $errors[] = $group['title'] . '：' . UserError::message($e, '导入失败');
            }
            if ($onProgress !== null) { $onProgress($created + $duplicates + $failed, $groupTotal); }
        }
        if ($onProgress !== null && $groupTotal === 0) { $onProgress(0, 0); }
        $batchId = 0;
        try {
            $this->pdo->prepare('INSERT INTO sc_demand_import_batch (owner_id,filename,source_hash,total_rows,groups_created,groups_duplicate,groups_failed,errors_json,created_at) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$ownerId, mb_substr($filename, 0, 160), $sourceHash, (int) $parsed['rows'], $created, $duplicates, $failed, json_encode($errors, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s')]);
            $batchId = (int) $this->pdo->lastInsertId();
            $ins = $this->pdo->prepare('INSERT INTO sc_demand_import_item (batch_id,rfq_no,title,status,created_at) VALUES (?,?,?,?,?)');
            foreach ($items as $item) {
                try { $ins->execute([$batchId, $item['rfq_no'], mb_substr($item['title'], 0, 160), $item['status'], date('Y-m-d H:i:s')]); } catch (Throwable) { /* 单条审计失败不阻断 */ }
            }
        } catch (Throwable) { /* 审计表未就绪不阻断导入 */ }
        return ['created' => $created, 'duplicates' => $duplicates, 'failed' => $failed, 'errors' => $errors, 'rfqs' => $rfqs, 'groups' => count($parsed['groups']), 'rows' => (int) $parsed['rows'], 'merged' => (int) ($parsed['merged'] ?? 0), 'batch_id' => $batchId, 'idempotent' => false, 'draft' => $draft];
    }

    /**
     * 逐条需求编辑预览：只计算差异，不写库。
     * @param array<string,array<string,string>> $changes rfq_no => fields
     * @return array<string,mixed>
     */
    public function previewItems(int $batchId, array $changes, array $viewer): array
    {
        $data = $this->batch($batchId, $viewer);
        $items = [];
        foreach ($data['items'] as $item) { $items[(string) $item['rfq_no']] = $item; }
        $diffs = []; $errors = [];
        foreach ($changes as $rfqNo => $fields) {
            $rfqNo = (string) $rfqNo;
            $item = $items[$rfqNo] ?? null;
            if ($item === null) { $errors[] = $rfqNo . '：不属于该批次'; continue; }
            if (!in_array((string) ($item['review_status'] ?? ''), ['draft', 'pending', 'needs_changes'], true)) { $errors[] = $rfqNo . '：已审核/已授标，不可编辑'; continue; }
            foreach (['title' => '标题', 'category_key' => '品类', 'deadline' => '截止日'] as $field => $label) {
                $new = trim((string) ($fields[$field] ?? ''));
                if ($new === '') { continue; }
                if ($field === 'title' && (mb_strlen($new) < 4 || mb_strlen($new) > 160)) { $errors[] = $rfqNo . '：标题需 4–160 字'; continue; }
                if ($field === 'deadline' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $new) !== 1) { $errors[] = $rfqNo . '：截止日格式非法'; continue; }
                $old = (string) ($item[$field === 'title' ? 'title' : ($field === 'category_key' ? 'category_key' : 'deadline')] ?? '');
                if ($old === $new) { continue; }
                $diffs[] = ['rfq_no' => $rfqNo, 'field' => $label, 'field_key' => $field, 'old' => $old, 'new' => $new];
            }
        }
        return ['batch_id' => $batchId, 'diffs' => $diffs, 'errors' => $errors];
    }

    /** @param array<string,array<string,string>> $changes @return array<string,mixed> */
    public function applyItems(int $batchId, array $changes, array $viewer): array
    {
        $preview = $this->previewItems($batchId, $changes, $viewer);
        $updated = 0; $now = date('Y-m-d H:i:s');
        foreach ($preview['diffs'] as $diff) {
            $rfqNo = (string) $diff['rfq_no'];
            if ($diff['field_key'] === 'title') {
                $this->pdo->prepare('UPDATE sc_rfq SET title=?,updated_at=? WHERE rfq_no=?')->execute([$diff['new'], $now, $rfqNo]);
                $this->pdo->prepare('UPDATE sc_demand_import_item SET title=? WHERE batch_id=? AND rfq_no=?')->execute([$diff['new'], $batchId, $rfqNo]);
            } elseif ($diff['field_key'] === 'category_key') {
                $this->pdo->prepare('UPDATE sc_demand_profile SET category_key=?,updated_at=? WHERE rfq_no=?')->execute([$diff['new'], $now, $rfqNo]);
            } elseif ($diff['field_key'] === 'deadline') {
                $this->pdo->prepare('UPDATE sc_rfq SET deadline=?,updated_at=? WHERE rfq_no=?')->execute([$diff['new'], $now, $rfqNo]);
            }
            $updated++;
        }
        foreach (array_unique(array_column($preview['diffs'], 'rfq_no')) as $rfqNo) {
            try { (new PdoDemandCenterRepository($this->pdo))->traceEvent((string) $rfqNo, 'import_batch_updated', (int) ($viewer['id'] ?? 0), (string) ($viewer['role'] ?? ''), '导入批次 #' . $batchId . ' 逐条编辑', ['batch_id' => $batchId]); } catch (Throwable) {}
        }
        return ['batch_id' => $batchId, 'updated' => $updated, 'diffs' => $preview['diffs'], 'errors' => $preview['errors']];
    }

    /**
     * 物料行差异预览。
     * @param array<string,array<int|string,array<string,string>>> $changes rfq_no => line_no => fields
     * @return array<string,mixed>
     */
    public function previewLines(int $batchId, array $changes, array $viewer): array
    {
        $data = $this->batch($batchId, $viewer);
        $items = [];
        foreach ($data['items'] as $item) {
            $lines = [];
            foreach (($item['lines'] ?? []) as $line) { $lines[(int) $line['line_no']] = $line; }
            $items[(string) $item['rfq_no']] = ['item' => $item, 'lines' => $lines];
        }
        $diffs = []; $errors = [];
        foreach ($changes as $rfqNo => $lineChanges) {
            $rfqNo = (string) $rfqNo;
            $entry = $items[$rfqNo] ?? null;
            if ($entry === null) { $errors[] = $rfqNo . '：不属于该批次'; continue; }
            if (!in_array((string) ($entry['item']['review_status'] ?? ''), ['draft', 'pending', 'needs_changes'], true)) { $errors[] = $rfqNo . '：已审核/已授标，不可编辑'; continue; }
            foreach ($lineChanges as $lineNo => $fields) {
                $lineNo = (int) $lineNo;
                $line = $entry['lines'][$lineNo] ?? null;
                if ($line === null) { $errors[] = $rfqNo . ' 第 ' . $lineNo . ' 行不存在'; continue; }
                foreach (['material_part' => '料号', 'material_name' => '名称', 'quantity' => '数量', 'unit' => '单位', 'target_price' => '目标单价', 'need_date' => '到货日'] as $field => $label) {
                    $new = trim((string) ($fields[$field] ?? ''));
                    if ($new === '') { continue; }
                    if ($field === 'quantity' && (float) $new <= 0) { $errors[] = $rfqNo . ' 第 ' . $lineNo . ' 行数量必须大于 0'; continue; }
                    if ($field === 'target_price' && (float) $new < 0) { $errors[] = $rfqNo . ' 第 ' . $lineNo . ' 行目标单价不能为负'; continue; }
                    if ($field === 'need_date' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $new) !== 1) { $errors[] = $rfqNo . ' 第 ' . $lineNo . ' 行到货日格式非法'; continue; }
                    $old = (string) ($line[$field] ?? '');
                    $newNorm = in_array($field, ['quantity', 'target_price'], true) ? (string) (float) $new : $new;
                    if ($old === $newNorm) { continue; }
                    $diffs[] = ['rfq_no' => $rfqNo, 'line_no' => $lineNo, 'field' => $label, 'field_key' => $field, 'old' => $old, 'new' => $newNorm];
                }
            }
        }
        return ['batch_id' => $batchId, 'diffs' => $diffs, 'errors' => $errors];
    }

    /** @param array<string,array<int|string,array<string,string>>> $changes @return array<string,mixed> */
    public function applyLines(int $batchId, array $changes, array $viewer): array
    {
        $preview = $this->previewLines($batchId, $changes, $viewer);
        $updated = 0; $now = date('Y-m-d H:i:s');
        foreach ($preview['diffs'] as $diff) {
            $sql = match ($diff['field_key']) {
                'material_part' => 'UPDATE sc_rfq_line SET material_part=? WHERE rfq_no=? AND line_no=?',
                'material_name' => 'UPDATE sc_rfq_line SET material_name=? WHERE rfq_no=? AND line_no=?',
                'quantity' => 'UPDATE sc_rfq_line SET quantity=? WHERE rfq_no=? AND line_no=?',
                'unit' => 'UPDATE sc_rfq_line SET unit=? WHERE rfq_no=? AND line_no=?',
                'target_price' => 'UPDATE sc_rfq_line SET target_price=? WHERE rfq_no=? AND line_no=?',
                'need_date' => 'UPDATE sc_rfq_line SET need_date=? WHERE rfq_no=? AND line_no=?',
                default => null,
            };
            if ($sql === null) { continue; }
            $this->pdo->prepare($sql)->execute([$diff['new'], $diff['rfq_no'], $diff['line_no']]);
            $updated++;
        }
        foreach (array_unique(array_column($preview['diffs'], 'rfq_no')) as $rfqNo) {
            $sum = 0.0;
            try {
                $stmt = $this->pdo->prepare('SELECT quantity,target_price FROM sc_rfq_line WHERE rfq_no=?');
                $stmt->execute([$rfqNo]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $line) { $sum += (float) $line['quantity'] * (float) $line['target_price']; }
                $this->pdo->prepare('UPDATE sc_demand_profile SET estimated_total=?,updated_at=? WHERE rfq_no=?')->execute([round($sum, 4), $now, $rfqNo]);
            } catch (Throwable) {}
            try { (new DemandFinanceService($this->pdo))->sync($rfqNo); } catch (Throwable) {}
            try { (new PdoDemandCenterRepository($this->pdo))->traceEvent((string) $rfqNo, 'import_lines_updated', (int) ($viewer['id'] ?? 0), (string) ($viewer['role'] ?? ''), '导入批次 #' . $batchId . ' 物料行编辑', ['batch_id' => $batchId]); } catch (Throwable) {}
        }
        return ['batch_id' => $batchId, 'updated' => $updated, 'diffs' => $preview['diffs'], 'errors' => $preview['errors']];
    }

    /** @return array<string,mixed> */
    public function batch(int $batchId, array $viewer): array
    {
        if ($batchId < 1) { throw new InvalidArgumentException('导入批次非法'); }
        $stmt = $this->pdo->prepare('SELECT * FROM sc_demand_import_batch WHERE id=? LIMIT 1');
        $stmt->execute([$batchId]);
        $batch = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($batch)) { throw new RuntimeException('导入批次不存在'); }
        $isOwner = (int) ($batch['owner_id'] ?? 0) === (int) ($viewer['id'] ?? 0) && (int) ($viewer['id'] ?? 0) > 0;
        if (!$isOwner && (string) ($viewer['role'] ?? '') !== 'admin') { throw new RuntimeException('无权查看该导入批次'); }
        $rows = [];
        $stmt = $this->pdo->prepare('SELECT i.rfq_no,i.title,i.status AS item_status,p.category_key,p.review_status,p.package_price,r.status AS rfq_status,r.deadline FROM sc_demand_import_item i LEFT JOIN sc_demand_profile p ON p.rfq_no=i.rfq_no LEFT JOIN sc_rfq r ON r.rfq_no=i.rfq_no WHERE i.batch_id=? ORDER BY i.id ASC');
        $stmt->execute([$batchId]);
        $demandRepo = new PdoDemandCenterRepository($this->pdo);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            try { $row['lines'] = $demandRepo->findDemand((string) $row['rfq_no'])['lines'] ?? []; } catch (Throwable) { $row['lines'] = []; }
            $rows[] = $row;
        }
        return ['batch' => $batch, 'items' => $rows];
    }

    /** @param array<string,mixed> $fields @return array<string,mixed> */
    public function updateBatch(int $batchId, array $fields, array $viewer): array
    {
        $data = $this->batch($batchId, $viewer);
        $title = trim((string) ($fields['title'] ?? ''));
        $category = trim((string) ($fields['category_key'] ?? ''));
        $deadline = trim((string) ($fields['deadline'] ?? ''));
        if ($title === '' && $category === '' && $deadline === '') { throw new InvalidArgumentException('至少填写一个批量修改字段'); }
        if ($deadline !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline) !== 1) { throw new InvalidArgumentException('截止日期格式非法'); }
        $updated = 0; $skipped = 0;
        foreach ($data['items'] as $item) {
            $rfqNo = (string) ($item['rfq_no'] ?? '');
            if ($rfqNo === '' || !in_array((string) ($item['review_status'] ?? ''), ['draft', 'pending', 'needs_changes'], true)) { $skipped++; continue; }
            $now = date('Y-m-d H:i:s');
            if ($title !== '') { $this->pdo->prepare('UPDATE sc_rfq SET title=?,updated_at=? WHERE rfq_no=?')->execute([mb_substr($title, 0, 160), $now, $rfqNo]); }
            if ($category !== '') { $this->pdo->prepare('UPDATE sc_demand_profile SET category_key=?,updated_at=? WHERE rfq_no=?')->execute([mb_substr($category, 0, 60), $now, $rfqNo]); }
            if ($deadline !== '') { $this->pdo->prepare('UPDATE sc_rfq SET deadline=?,updated_at=? WHERE rfq_no=?')->execute([$deadline, $now, $rfqNo]); }
            $this->pdo->prepare('UPDATE sc_demand_import_item SET title=? WHERE batch_id=? AND rfq_no=?')->execute([$title !== '' ? mb_substr($title, 0, 160) : (string) ($item['title'] ?? ''), $batchId, $rfqNo]);
            try { (new PdoDemandCenterRepository($this->pdo))->traceEvent($rfqNo, 'import_batch_updated', (int) ($viewer['id'] ?? 0), (string) ($viewer['role'] ?? ''), '导入批次 #' . $batchId . ' 批量编辑', ['batch_id' => $batchId]); } catch (Throwable) {}
            $updated++;
        }
        return ['batch_id' => $batchId, 'updated' => $updated, 'skipped' => $skipped];
    }

    /** 回滚本批次未审核需求：只取消状态，不删除数据。 @return array<string,mixed> */
    public function rollback(int $batchId, array $viewer): array
    {
        if ($batchId < 1) { throw new InvalidArgumentException('导入批次非法'); }
        $batchStmt = $this->pdo->prepare('SELECT * FROM sc_demand_import_batch WHERE id=? LIMIT 1');
        $batchStmt->execute([$batchId]);
        $batch = $batchStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($batch)) { throw new RuntimeException('导入批次不存在'); }
        $isOwner = (int) ($batch['owner_id'] ?? 0) === (int) ($viewer['id'] ?? 0) && (int) ($viewer['id'] ?? 0) > 0;
        if (!$isOwner && (string) ($viewer['role'] ?? '') !== 'admin') { throw new RuntimeException('只有导入人或平台可以回滚批次'); }
        $stmt = $this->pdo->prepare("SELECT * FROM sc_demand_import_item WHERE batch_id=? AND status='created'");
        $stmt->execute([$batchId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $demands = new PdoDemandCenterRepository($this->pdo);
        $rolled = 0; $skipped = 0;
        foreach ($items as $item) {
            $rfqNo = (string) ($item['rfq_no'] ?? '');
            $demand = $demands->findDemand($rfqNo);
            if ($demand === null) { $skipped++; continue; }
            if ((string) $demand['profile']['review_status'] !== 'pending' && (string) $demand['profile']['review_status'] !== 'needs_changes') { $skipped++; continue; }
            $now = date('Y-m-d H:i:s');
            $this->pdo->prepare("UPDATE sc_demand_profile SET review_status='rejected',review_note='导入批次回滚',updated_at=? WHERE rfq_no=?")
                ->execute([$now, $rfqNo]);
            try { (new PdoRfqQuoteRepository($this->pdo))->updateRfqStatus($rfqNo, ['status' => 'cancelled', 'closed' => true, 'note' => '导入批次回滚']); } catch (Throwable) { /* 状态竞争时仍记录回滚审计 */ }
            $demands->traceEvent($rfqNo, 'import_rollback', (int) ($viewer['id'] ?? 0), (string) ($viewer['role'] ?? ''), '导入批次 #' . $batchId . ' 回滚，需求已取消', ['batch_id' => $batchId]);
            $this->pdo->prepare("UPDATE sc_demand_import_item SET status='rolled_back' WHERE batch_id=? AND rfq_no=?")->execute([$batchId, $rfqNo]);
            $rolled++;
        }
        return ['batch_id' => $batchId, 'rolled_back' => $rolled, 'skipped' => $skipped];
    }

    private function normalizeDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') { return null; }
        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            return (new DateTimeImmutable('1899-12-30'))->modify('+' . (int) $value . ' days')->format('Y-m-d');
        }
        $normalized = str_replace(['/', '.', '年', '月'], '-', $value);
        $normalized = rtrim($normalized, '日');
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $normalized, $m) === 1) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]) : null;
        }
        $ts = strtotime($value);
        return $ts !== false ? date('Y-m-d', $ts) : null;
    }

    /** @param array<int,string> $header @return array<string,int> */
    private function mapHeader(array $header): array    {
        $normalize = static fn (string $v): string => (string) preg_replace('/[\s_\-（）()\/]+/u', '', strtolower(trim($v)));
        $normalized = array_map($normalize, $header);
        $map = [];
        foreach (self::HEADER_ALIASES as $key => $aliases) {
            foreach ($aliases as $alias) {
                $idx = array_search($normalize($alias), $normalized, true);
                if ($idx !== false) { $map[$key] = (int) $idx; break; }
            }
        }
        return $map;
    }

    /** @param array<int,string> $lines */
    private function detectDelimiter(array $lines): string
    {
        foreach ($lines as $line) {
            if (trim($line) === '') { continue; }
            $counts = [',' => substr_count($line, ','), "\t" => substr_count($line, "\t"), ';' => substr_count($line, ';')];
            arsort($counts);
            $key = (string) array_key_first($counts);
            return ($counts[$key] > 0) ? $key : ',';
        }
        return ',';
    }
}
