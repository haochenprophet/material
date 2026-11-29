<?php
declare(strict_types=1);

/**
 * 需求批量导入：兼容 Excel 导出的 CSV / BOM 文本。
 * 一行一条物料，相同“需求标题”自动合并为一条需求。
 */
final class DemandImportService
{
    public const MAX_ROWS = 500;
    private const HEADER_ALIASES = [
        'title' => ['title', '需求标题', '标题', '需求名称', 'group', '分组'],
        'category' => ['category', 'category_key', '物料类别', '品类'],
        'spec' => ['spec', '技术规格', '规格', '规格要求'],
        'quality' => ['quality', 'quality_requirements', '品质要求', '品质与交付要求'],
        'deadline' => ['deadline', '报价截止日', '截止日期'],
        'package_price' => ['package_price', '打包价格', '打包价'],
        'currency' => ['currency', '币种'],
        'material_part' => ['material_part', '料号', '物料编码', '型号'],
        'material_name' => ['material_name', '物料名称', '名称'],
        'quantity' => ['quantity', '数量'],
        'unit' => ['unit', '单位'],
        'target_price' => ['target_price', '目标单价', '单价'],
        'need_date' => ['need_date', '到货日期', '需求日期'],
        'note' => ['note', '备注'],
    ];

    public function __construct(private readonly DemandCenterService $service, private readonly PDO $pdo)
    {
    }

    /**
     * @return array{groups:array<int,array<string,mixed>>,errors:array<int,string>,rows:int}
     */
    public function parse(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $lines = preg_split('/\r\n|\r|\n/', $csv) ?: [];
        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') { continue; }
            $cells = str_getcsv($line, ',', '"', '\\');
            if ($cells === false) { continue; }
            $rows[] = array_map(static fn ($v): string => trim((string) $v), $cells);
        }
        if ($rows === []) { return ['groups' => [], 'errors' => ['CSV 为空'], 'rows' => 0]; }
        $header = array_shift($rows);
        $map = $this->mapHeader($header);
        if (!isset($map['title'], $map['material_part'])) {
            return ['groups' => [], 'errors' => ['表头必须包含“需求标题/标题”和“料号/material_part”'], 'rows' => 0];
        }
        if (count($rows) > self::MAX_ROWS) { return ['groups' => [], 'errors' => ['单次最多导入 ' . self::MAX_ROWS . ' 行'], 'rows' => count($rows)]; }
        $groups = []; $errors = [];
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
            if (!isset($groups[$title])) {
                $groups[$title] = [
                    'title' => $title, 'category_key' => $get('category'), 'spec' => $get('spec'),
                    'quality_requirements' => $get('quality'), 'deadline' => $get('deadline'),
                    'package_price' => (float) str_replace([',', ' '], '', $get('package_price')),
                    'currency' => $get('currency') ?: 'CNY', 'lines' => [],
                ];
            }
            $groups[$title]['lines'][] = [
                'material_part' => $part, 'material_name' => $get('material_name'),
                'quantity' => $qty, 'unit' => $get('unit') ?: 'pcs', 'target_price' => $target,
                'need_date' => $get('need_date'), 'note' => $get('note'),
            ];
        }
        ksort($groups);
        return ['groups' => array_values($groups), 'errors' => $errors, 'rows' => count($rows)];
    }

    /** @param array<string,mixed> $viewer @return array<string,mixed> */
    public function import(string $csv, array $viewer, string $filename = ''): array
    {
        $parsed = $this->parse($csv);
        $created = 0; $duplicates = 0; $failed = 0; $errors = $parsed['errors']; $rfqs = [];
        foreach ($parsed['groups'] as $group) {
            try {
                $result = $this->service->publish($group, $viewer);
                if (!empty($result['duplicate'])) { $duplicates++; } else { $created++; }
                $rfqs[] = (string) $result['rfq_no'];
            } catch (Throwable $e) {
                $failed++;
                $errors[] = $group['title'] . '：' . UserError::message($e, '导入失败');
            }
        }
        try {
            $this->pdo->prepare('INSERT INTO sc_demand_import_batch (owner_id,filename,total_rows,groups_created,groups_duplicate,groups_failed,errors_json,created_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([(int) ($viewer['id'] ?? 0), mb_substr($filename, 0, 160), (int) $parsed['rows'], $created, $duplicates, $failed, json_encode($errors, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s')]);
        } catch (Throwable) { /* 审计表未就绪不阻断导入 */ }
        return ['created' => $created, 'duplicates' => $duplicates, 'failed' => $failed, 'errors' => $errors, 'rfqs' => $rfqs, 'groups' => count($parsed['groups']), 'rows' => (int) $parsed['rows']];
    }

    /** @param array<int,string> $header @return array<string,int> */
    private function mapHeader(array $header): array
    {
        $normalized = array_map(static fn (string $v): string => strtolower(trim($v)), $header);
        $map = [];
        foreach (self::HEADER_ALIASES as $key => $aliases) {
            foreach ($aliases as $alias) {
                $idx = array_search(strtolower($alias), $normalized, true);
                if ($idx !== false) { $map[$key] = (int) $idx; break; }
            }
        }
        return $map;
    }
}
