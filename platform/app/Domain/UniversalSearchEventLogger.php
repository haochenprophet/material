<?php
declare(strict_types=1);

/** 全站搜索埋点与运营洞察；表缺失/数据库未配置时静默失败。 */
final class UniversalSearchEventLogger
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function log(string $query, string $scope, int $resultCount, ?array $viewer, float $latencyMs): void
    {
        $query = mb_substr(trim($query), 0, 200);
        if ($query === '') { return; }
        try {
            $this->pdo->prepare('INSERT INTO sc_universal_search_event (query_text,scope,event_type,result_id,result_count,viewer_role,latency_ms,created_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$query, mb_substr($scope, 0, 40), 'search', '', max(0, $resultCount), mb_substr((string) ($viewer['role'] ?? ''), 0, 20), max(0, round($latencyMs, 2)), date('Y-m-d H:i:s')]);
        } catch (Throwable) {
            // 埋点失败不影响搜索。
        }
    }

    public function logClick(string $query, string $scope, string $resultId, ?array $viewer): void
    {
        $query = mb_substr(trim($query), 0, 200);
        if ($query === '') { return; }
        try {
            $this->pdo->prepare('INSERT INTO sc_universal_search_event (query_text,scope,event_type,result_id,result_count,viewer_role,latency_ms,created_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$query, mb_substr($scope, 0, 40), 'click', mb_substr($resultId, 0, 80), 0, mb_substr((string) ($viewer['role'] ?? ''), 0, 20), 0, date('Y-m-d H:i:s')]);
        } catch (Throwable) {
            // 点击埋点失败不影响跳转。
        }
    }

    /** 零结果词 CSV（管理员导出）。 */
    public function exportZeroCsv(int $days = 30): string
    {
        $summary = $this->summary($days);
        $fp = fopen('php://temp', 'r+');
        if ($fp === false) { return ''; }
        fwrite($fp, "\xEF\xBB\xBF");
        fputcsv($fp, ['关键词', 'scope', '次数', '类型'], ',', '"', '');
        foreach ((array) $summary['zero_queries'] as $row) {
            fputcsv($fp, CsvSafe::row([(string) ($row['query_text'] ?? ''), (string) ($row['scope'] ?? ''), (int) ($row['hits'] ?? 0), 'zero_result']), ',', '"', '');
        }
        rewind($fp);
        $csv = (string) stream_get_contents($fp);
        fclose($fp);
        return $csv;
    }

    /** @return array{total:int,clicks:int,ctr:float,zero_rate:float,avg_latency:float,top_queries:array<int,array<string,mixed>>,zero_queries:array<int,array<string,mixed>>,by_scope:array<int,array<string,mixed>>} */
    public function summary(int $days = 30): array
    {
        $since = date('Y-m-d H:i:s', time() - max(1, $days) * 86400);
        $out = ['total' => 0, 'clicks' => 0, 'ctr' => 0.0, 'zero_rate' => 0.0, 'avg_latency' => 0.0, 'top_queries' => [], 'zero_queries' => [], 'by_scope' => []];
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total, SUM(CASE WHEN result_count=0 THEN 1 ELSE 0 END) AS zeros, AVG(latency_ms) AS avg_ms FROM sc_universal_search_event WHERE created_at>=? AND event_type='search'");
            $stmt->execute([$since]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $out['total'] = (int) ($row['total'] ?? 0);
            $zeros = (int) ($row['zeros'] ?? 0);
            $out['zero_rate'] = $out['total'] > 0 ? round($zeros / $out['total'] * 100, 1) : 0.0;
            $out['avg_latency'] = round((float) ($row['avg_ms'] ?? 0), 1);
            $stmt = $this->pdo->prepare("SELECT COUNT(*) AS clicks FROM sc_universal_search_event WHERE created_at>=? AND event_type='click'");
            $stmt->execute([$since]);
            $out['clicks'] = (int) ($stmt->fetchColumn() ?: 0);
            $out['ctr'] = $out['total'] > 0 ? round($out['clicks'] / $out['total'] * 100, 1) : 0.0;
            $stmt = $this->pdo->prepare("SELECT query_text,COUNT(*) AS hits FROM sc_universal_search_event WHERE created_at>=? AND event_type='search' GROUP BY query_text ORDER BY hits DESC,query_text ASC LIMIT 20");
            $stmt->execute([$since]);
            $out['top_queries'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $stmt = $this->pdo->prepare("SELECT query_text,scope,COUNT(*) AS hits FROM sc_universal_search_event WHERE created_at>=? AND event_type='search' AND result_count=0 GROUP BY query_text,scope ORDER BY hits DESC LIMIT 20");
            $stmt->execute([$since]);
            $out['zero_queries'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $stmt = $this->pdo->prepare("SELECT scope,COUNT(*) AS hits,AVG(result_count) AS avg_results FROM sc_universal_search_event WHERE created_at>=? AND event_type='search' GROUP BY scope ORDER BY hits DESC LIMIT 40");
            $stmt->execute([$since]);
            $out['by_scope'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            // 表未就绪时返回空统计。
        }
        return $out;
    }
}
