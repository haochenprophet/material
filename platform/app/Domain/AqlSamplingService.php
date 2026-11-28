<?php
declare(strict_types=1);

/**
 * IQC 抽样建议：内控用简化表，不是 GB/T 2828.1 认证实现。
 * 仅根据批量与 AQL 给出建议样本量和接收/拒收判定，实际标准以质量文件为准。
 */
final class AqlSamplingService
{
    /** @return array{lot_size:int,aql:float,sample_size:int,accept:int,reject:int,level:string,note:string} */
    public function plan(int $lotSize, float $aql = 1.0): array
    {
        if ($lotSize < 1) { throw new InvalidArgumentException('批量必须大于 0'); }
        if ($aql <= 0 || $aql > 10) { throw new InvalidArgumentException('AQL 必须在 0–10 之间'); }
        $sample = match (true) {
            $lotSize <= 8 => $lotSize,
            $lotSize <= 15 => 2,
            $lotSize <= 25 => 3,
            $lotSize <= 50 => 5,
            $lotSize <= 90 => 8,
            $lotSize <= 150 => 13,
            $lotSize <= 280 => 20,
            $lotSize <= 500 => 32,
            $lotSize <= 1200 => 50,
            $lotSize <= 3200 => 80,
            $lotSize <= 10000 => 125,
            $lotSize <= 35000 => 200,
            default => 315,
        };
        $sample = min($sample, $lotSize);
        $factor = $aql <= 0.65 ? 0 : ($aql <= 1.0 ? 1 : ($aql <= 1.5 ? 2 : ($aql <= 2.5 ? 3 : 5)));
        $accept = max(0, (int) floor($sample * $factor / 100));
        $reject = $accept + 1;
        return [
            'lot_size' => $lotSize,
            'aql' => $aql,
            'sample_size' => $sample,
            'accept' => $accept,
            'reject' => $reject,
            'level' => 'II',
            'note' => '内控建议；正式检验以质量协议与 GB/T 2828.1 抽样方案为准。',
        ];
    }
}
