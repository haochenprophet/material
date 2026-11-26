<?php
declare(strict_types=1);

/**
 * 搜索离线评测：NDCG@K、MRR、零结果率。
 * 纯计算，不访问数据库；搜索函数由调用方注入。
 */
final class SearchEvaluator
{
    public static function dcg(array $ranked, array $gains, int $k): float
    {
        $sum = 0.0;
        $i = 1;
        foreach (array_slice($ranked, 0, max(1, $k)) as $id) {
            $gain = (float) ($gains[(string) $id] ?? 0.0);
            if ($gain <= 0) { $i++; continue; }
            $sum += (2 ** $gain - 1) / log($i + 1, 2);
            $i++;
        }
        return $sum;
    }

    public static function ndcg(array $ranked, array $gains, int $k = 10): float
    {
        $actual = self::dcg($ranked, $gains, $k);
        $ideal = array_values($gains);
        rsort($ideal, SORT_NUMERIC);
        $idcg = self::dcg(array_map(static fn(int $i): string => (string) $i, array_keys($ideal)), array_combine(array_map(static fn(int $i): string => (string) $i, array_keys($ideal)), $ideal) ?: [], $k);
        return $idcg > 0 ? $actual / $idcg : 0.0;
    }

    public static function mrr(array $ranked, array $gains): float
    {
        foreach (array_values($ranked) as $i => $id) {
            if ((float) ($gains[(string) $id] ?? 0.0) > 0) {
                return 1.0 / ($i + 1);
            }
        }
        return 0.0;
    }

    /**
     * @param callable(string): array{ids:array<int,string>,titles:array<string,string>} $search
     * @param array<int,array{q:string,gains:array<string,float>}> $queries
     * @return array{queries:int,ndcg_at_10:float,mrr:float,zero_result_rate:float,per_query:array<int,array<string,mixed>>}
     */
    public static function evaluate(callable $search, array $queries, int $k = 10): array
    {
        $ndcg = [];
        $mrr = [];
        $zero = 0;
        $per = [];
        foreach ($queries as $q) {
            $res = $search((string) $q['q']);
            $ids = array_values(array_map('strval', (array) ($res['ids'] ?? [])));
            if ($ids === []) { $zero++; }
            $n = self::ndcg($ids, (array) $q['gains'], $k);
            $m = self::mrr($ids, (array) $q['gains']);
            $ndcg[] = $n;
            $mrr[] = $m;
            $per[] = ['q' => (string) $q['q'], 'ids' => $ids, 'ndcg' => round($n, 4), 'mrr' => round($m, 4), 'zero' => $ids === []];
        }
        $count = max(1, count($queries));
        return [
            'queries' => count($queries),
            'ndcg_at_10' => round(array_sum($ndcg) / $count, 4),
            'mrr' => round(array_sum($mrr) / $count, 4),
            'zero_result_rate' => round($zero / $count, 4),
            'per_query' => $per,
        ];
    }
}
