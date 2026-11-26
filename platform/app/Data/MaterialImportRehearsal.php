<?php
declare(strict_types=1);

/**
 * 1000 万导入演练：生成计划（批次/耗时/存储）、合成样本数据、按流程跑小样本并产出报告。
 * 不连真实库；抽样行由确定性算法生成，可复现。
 */
final class MaterialImportRehearsal
{
    /**
     * @return array{rows:int,batch:int,batches:int,est_minutes:float,est_storage_gb:float,sample_rows:int}
     */
    public static function plan(int $rows = 10_000_000, int $batch = 5_000, float $rowsPerSecond = 2_000.0): array
    {
        if ($rows < 0 || $rowsPerSecond <= 0) {
            throw new InvalidArgumentException('演练参数非法');
        }
        $p = MaterialImportPlanner::plan($rows, $batch);
        $minutes = $rowsPerSecond > 0 ? round($rows / $rowsPerSecond / 60, 2) : 0.0;
        $capacity = MaterialCapacityPlanner::estimate($rows, ['row_bytes' => 1_200, 'index_factor' => 0.9]);
        return [
            'rows' => $rows,
            'batch' => $p['batch'],
            'batches' => $p['batches'],
            'est_minutes' => $minutes,
            'est_storage_gb' => $capacity['per_replica_gb'],
            'sample_rows' => min(1_000, max(50, intdiv($rows, 10_000))),
        ];
    }

    /**
     * 确定性合成样本：每 10 条 1 组重复（同料号），用于验证去重/质量规则。
     * @return array<int,array{id:int,part_number:string,name:string,package:string,uom:string,brand:string}>
     */
    public static function sampleRows(int $count, int $seed = 7): array
    {
        if ($count < 0 || $count > 10_000) {
            throw new InvalidArgumentException('样本行数 0–10,000');
        }
        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $group = intdiv($i - 1, 5);
            $dup = (($i - 1) % 5) !== 0;
            $pn = $dup ? sprintf('SYN-%05d', $group + 1) : sprintf('SYN-%05d', $group + 1);
            $rows[] = [
                'id' => 100_000 + $i,
                'part_number' => $pn,
                'name' => '演练物料 ' . (intdiv($i - 1, 5) + 1),
                'package' => ($i % 17 === 0) ? '' : '0603',
                'uom' => ($i % 13 === 0) ? '' : 'PCS',
                'brand' => 'SYNBRAND',
            ];
        }
        return $rows;
    }

    /**
     * 跑小样本：质量规则 + 去重候选 + 复核结论统计（不写生产库）。
     * @param array<int,array<string,mixed>> $rows
     * @return array{checked:int,issues:int,dedup_pairs:int,merge_actions:int,error_rate:float}
     */
    public static function runSample(array $rows): array
    {
        if ($rows === []) {
            throw new InvalidArgumentException('样本不能为空');
        }
        $qc = MaterialQualityRules::checkBatch($rows, 5);
        $dedup = MaterialDedupKey::candidates(array_map(static fn (array $r): array => [
            'id' => (int) ($r['id'] ?? 0),
            'part_number' => (string) ($r['part_number'] ?? ''),
            'brand' => (string) ($r['brand'] ?? ''),
            'package' => (string) ($r['package'] ?? ''),
        ], $rows));
        $errors = $qc['by_severity']['error'] ?? 0;
        return [
            'checked' => $qc['checked'],
            'issues' => $qc['issues'],
            'dedup_pairs' => count($dedup),
            'merge_actions' => count($dedup),
            'error_rate' => $qc['checked'] > 0 ? round($errors * 100 / $qc['checked'], 2) : 0.0,
        ];
    }

    public static function rules(): array
    {
        return [
            '演练用合成数据，不导入真实料号库',
            '样本固定 1/5 重复组，用于验证去重与质量规则',
            '演练只产生报告与候选，不自动合并、不写生产',
            '1000 万正式导入需单独授权与分批限流',
        ];
    }
}
