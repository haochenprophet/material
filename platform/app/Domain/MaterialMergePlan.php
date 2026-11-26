<?php
declare(strict_types=1);

/**
 * 物料合并执行计划：把已复核 merged 的去重候选转成"待人工确认"的合并步骤。
 * 只生成计划（改引用/停用/审计），不执行；执行必须人工确认（删除策略）。
 */
final class MaterialMergePlan
{
    /**
     * @param array<int,array{material_id:int,matched_material_id:int,status:string}> $candidates
     * @return array{groups:array<int,array{keep:int,merge:array<int,int>,steps:array<int,string>}>,merge_count:int,requires_human:bool}
     */
    public static function build(array $candidates): array
    {
        $pairs = [];
        foreach ($candidates as $c) {
            if ((string) ($c['status'] ?? '') !== 'merged') {
                continue;
            }
            $a = (int) ($c['material_id'] ?? 0);
            $b = (int) ($c['matched_material_id'] ?? 0);
            if ($a < 1 || $b < 1 || $a === $b) {
                continue;
            }
            $pairs[] = [min($a, $b), max($a, $b)];
        }
        // 并查集合并成组，keep 取组内最小 ID（稳定、可复现）
        $parent = [];
        $find = static function (int $x) use (&$parent): int {
            while (($parent[$x] ?? $x) !== $x) {
                $x = $parent[$x];
            }
            return $x;
        };
        foreach ($pairs as [$a, $b]) {
            $ra = $find($a);
            $rb = $find($b);
            if ($ra !== $rb) {
                $parent[max($ra, $rb)] = min($ra, $rb);
            }
        }
        $groups = [];
        foreach ($pairs as [$a, $b]) {
            $root = $find($a);
            $groups[$root] = $groups[$root] ?? ['keep' => $root, 'merge' => []];
            foreach ([$a, $b] as $id) {
                if ($id !== $root && !in_array($id, $groups[$root]['merge'], true)) {
                    $groups[$root]['merge'][] = $id;
                }
            }
        }
        $out = [];
        $mergeCount = 0;
        foreach ($groups as $g) {
            $steps = [
                '1. 人工核对：' . $g['keep'] . ' 与 ' . implode(',', $g['merge']) . ' 为同一物料',
                '2. 迁移引用：listing/BOM/库存/报价表中 material_id 改为 ' . $g['keep'],
                '3. 合并别名：其他料号写入 material_alias（不删除历史）',
                '4. 停用被合并物料：material.lifecycle_status=obsolete（不物理删除）',
                '5. 记录审计：合并前后引用数、操作人、时间',
            ];
            $out[] = ['keep' => $g['keep'], 'merge' => array_values($g['merge']), 'steps' => $steps];
            $mergeCount += count($g['merge']);
        }
        usort($out, static fn (array $x, array $y): int => $x['keep'] <=> $y['keep']);
        return ['groups' => $out, 'merge_count' => $mergeCount, 'requires_human' => $out !== []];
    }

    public static function rules(): array
    {
        return [
            '只处理复核结论 merged 的候选，dismissed/open 不进入计划',
            '保留组内最小 ID，合并方停用为 obsolete，不物理删除',
            '引用迁移（listing/BOM/库存）需逐表校验行数',
            '执行前必须人工确认 + 备份 + 回滚方案',
        ];
    }
}
