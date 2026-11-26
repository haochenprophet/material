<?php
declare(strict_types=1);

/**
 * 内存搜索排序引擎（BM25 + 字段加权 + 拼写兜底 + RRF 融合）。
 *
 * 能力：
 * - 倒排统计：文档数、平均长度、词频、文档频率、词表；
 * - BM25（k1=1.2, b=0.75）按 title/body/tags 三字段加权（5/1/3）；
 * - 拼写纠错：ASCII 词编辑距离 ≤1，召回降低后重排并标记 typo；
 * - RRF（Reciprocal Rank Fusion）融合多路结果，供混合检索使用；
 * - 前缀建议、摘要、高亮、分面。
 *
 * 纯内存、无数据库依赖；MySQL 侧召回由 PdoSearchRepository / PdoSearchIndexRepository 负责。
 */
final class SearchRankingEngine
{
    private const K1 = 1.2;
    private const B = 0.75;

    /** @var array<string,float> */
    private const FIELD_BOOST = ['title' => 5.0, 'tags' => 3.0, 'body' => 1.0];

    private SearchQueryParser $parser;

    /** @var array<string,array<int,array<string,mixed>>> */
    private array $index = [];

    /** @var array<string,array{n:int,avgdl:float,df:array<string,int>,vocab:array<string,true>}> */
    private array $stats = [];

    public function __construct(?SearchQueryParser $parser = null)
    {
        $this->parser = $parser ?? new SearchQueryParser();
    }

    /** @param array<int,array<string,mixed>> $docs */
    public function indexDocs(string $name, array $docs): int
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('索引名不能为空');
        }
        $this->index[$name] = [];
        $this->stats[$name] = ['n' => 0, 'avgdl' => 1.0, 'df' => [], 'vocab' => []];
        $totalLen = 0;
        foreach ($docs as $d) {
            if (!isset($d['id'])) {
                throw new InvalidArgumentException('文档缺少 id');
            }
            $title = (string) ($d['title'] ?? '');
            $body = (string) ($d['body'] ?? '');
            $tags = array_map('strval', (array) ($d['tags'] ?? []));
            $titleTokens = $this->termFrequency($this->parser->tokens($title));
            $bodyTokens = $this->termFrequency($this->parser->tokens($body));
            $tagTokens = $this->termFrequency($this->parser->tokens(implode(' ', $tags)));
            $len = max(1, array_sum($titleTokens) + array_sum($bodyTokens) + array_sum($tagTokens));
            $doc = [
                'id' => (string) $d['id'],
                'title' => $title,
                'body' => $body,
                'tags' => $tags,
                'meta' => (array) ($d['meta'] ?? []),
                'tf' => ['title' => $titleTokens, 'body' => $bodyTokens, 'tags' => $tagTokens],
                'len' => $len,
            ];
            $this->index[$name][] = $doc;
            $totalLen += $len;
            $terms = array_keys($titleTokens + $bodyTokens + $tagTokens);
            foreach ($terms as $term) {
                $this->stats[$name]['df'][$term] = ($this->stats[$name]['df'][$term] ?? 0) + 1;
                $this->stats[$name]['vocab'][$term] = true;
            }
        }
        $n = count($this->index[$name]);
        $this->stats[$name]['n'] = $n;
        $this->stats[$name]['avgdl'] = $n > 0 ? max(1.0, $totalLen / $n) : 1.0;
        return $n;
    }

    /** @return array<int,string> */
    public function tokenize(string $text): array
    {
        return $this->parser->tokens($text);
    }

    /** @param array<string,mixed> $filters @return array<int,array<string,mixed>> */
    public function search(string $name, string $query, array $filters = [], int $limit = 20): array
    {
        $docs = $this->index[$name] ?? [];
        $stats = $this->stats[$name] ?? ['n' => 0, 'avgdl' => 1.0, 'df' => [], 'vocab' => []];
        $terms = $this->parser->tokens($query);
        $normalizedQuery = $this->parser->normalize($query);
        $ranked = $this->scoreDocs($docs, $stats, $terms, $filters, $normalizedQuery);
        if ($ranked === [] && $terms !== []) {
            $expanded = $this->expandTypos($terms, array_keys($stats['vocab']));
            if ($expanded !== $terms) {
                $ranked = $this->scoreDocs($docs, $stats, $expanded, $filters, $normalizedQuery);
                foreach ($ranked as &$row) {
                    $row['typo'] = true;
                    $row['matched_terms'] = $expanded;
                }
                unset($row);
            }
        }
        $limit = max(1, min(100, $limit));
        return array_slice($ranked, 0, $limit);
    }

    /** @param array<int,array<string,mixed>> $docs @param array<string,mixed> $stats @param list<string> $terms @param array<string,mixed> $filters @return array<int,array<string,mixed>> */
    private function scoreDocs(array $docs, array $stats, array $terms, array $filters, string $normalizedQuery = ''): array
    {
        $n = max(1, (int) ($stats['n'] ?? 1));
        $avgdl = max(1.0, (float) ($stats['avgdl'] ?? 1.0));
        $out = [];
        foreach ($docs as $doc) {
            foreach ($filters as $key => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                if ((string) ($doc['meta'][$key] ?? '') !== (string) $value) {
                    continue 2;
                }
            }
            $score = 0.0;
            $matched = 0;
            foreach ($terms as $term) {
                $df = (int) ($stats['df'][$term] ?? 0);
                $idf = log(1.0 + ($n - $df + 0.5) / ($df + 0.5));
                $termScore = 0.0;
                foreach (self::FIELD_BOOST as $field => $boost) {
                    $tf = (int) ($doc['tf'][$field][$term] ?? 0);
                    if ($tf <= 0 && mb_strlen($term) >= 2 && preg_match('/^[a-z0-9]/', $term) === 1) {
                        // 型号/英文词的“包含”召回（等价 SQL LIKE '%term%'），权重减半
                        foreach ($doc['tf'][$field] as $docTerm => $docTf) {
                            if ($docTf > 0 && stripos((string) $docTerm, $term) !== false) {
                                $tf += $docTf;
                            }
                        }
                        $tf = (int) floor($tf * 0.5);
                    }
                    if ($tf <= 0) {
                        continue;
                    }
                    $norm = ($tf * (self::K1 + 1.0)) / ($tf + self::K1 * (1.0 - self::B + self::B * $doc['len'] / $avgdl));
                    $termScore += $boost * $idf * $norm;
                }
                if ($termScore > 0.0) {
                    $matched++;
                    $score += $termScore;
                }
            }
            $identifierScore = $this->identifierBoost($doc['meta'], $normalizedQuery);
            if ($terms !== [] && $matched === 0 && $identifierScore <= 0.0) {
                continue;
            }
            if ($terms !== [] && $matched < count($terms)) {
                $score *= 0.7 + 0.3 * ($matched / count($terms));
            }
            $score *= $this->freshnessFactor($doc['meta']);
            $score += $this->qualityBoost($doc['meta']);
            $score += $identifierScore;
            $snippetBody = $doc['body'] !== '' ? $doc['body'] : $doc['title'];
            $out[] = $doc + [
                'score' => round($score, 6),
                'snippet' => $this->parser->snippet($snippetBody, $terms),
                'highlight' => $this->parser->highlight($snippetBody, $terms),
                'matched_terms' => $terms,
            ];
        }
        usort($out, static function (array $a, array $b): int {
            return $b['score'] <=> $a['score'] ?: strcmp($a['id'], $b['id']);
        });
        return $out;
    }

    /** @param array<string,mixed> $meta */
    private function freshnessFactor(array $meta): float
    {
        $raw = (string) ($meta['updated_at'] ?? $meta['created_at'] ?? '');
        if ($raw === '') {
            return 1.0;
        }
        $ts = strtotime($raw);
        if ($ts === false) {
            return 1.0;
        }
        $ageDays = max(0.0, (time() - $ts) / 86400);
        return 1.0 + 0.05 * exp(-$ageDays / 180);
    }

    /** @param array<string,mixed> $meta */
    private function qualityBoost(array $meta): float
    {
        $boost = 0.0;
        if (isset($meta['quality']) && is_numeric($meta['quality'])) {
            $boost += 0.10 * max(0.0, min(1.0, (float) $meta['quality']));
        }
        if (isset($meta['store_rating']) && is_numeric($meta['store_rating'])) {
            $boost += 0.05 * max(0.0, min(5.0, (float) $meta['store_rating'])) / 5.0;
        }
        if (!empty($meta['in_stock'])) {
            $boost += 0.03;
        }
        return $boost;
    }

    /** 精确料号/型号优先：B2B 搜索中 MPN 命中不能被模糊词项压过。 */
    private function identifierBoost(array $meta, string $normalizedQuery): float
    {
        $query = mb_strtolower(trim($normalizedQuery), 'UTF-8');
        if ($query === '') {
            return 0.0;
        }
        foreach (['part_number', 'mpn', 'part_no', 'code', 'sku'] as $key) {
            $value = mb_strtolower(trim((string) ($meta[$key] ?? '')), 'UTF-8');
            if ($value === '') {
                continue;
            }
            if ($query === $value) {
                return 10.0;
            }
            if (mb_strlen($value) >= 4 && (str_contains($query, $value) || str_contains($value, $query))) {
                return 0.8;
            }
        }
        return 0.0;
    }

    /** @return list<string> */
    private function expandTypos(array $terms, array $vocabulary): array
    {
        $out = $terms;
        $changed = false;
        foreach ($terms as $term) {
            foreach ($this->parser->typoVariants($term, $vocabulary) as $variant) {
                $out[] = $variant;
                $changed = true;
            }
        }
        return $changed ? array_values(array_unique($out)) : $terms;
    }

    /**
     * Reciprocal Rank Fusion：把多路排序合并为一个分数。
     * score(d) = Σ 1/(k + rank_i(d))。
     *
     * @param array<string,array<int,array<string,mixed>>> $lists
     * @return array<string,array{id:string,score:float}>
     */
    public static function rrfFuse(array $lists, int $k = 60): array
    {
        $k = max(1, $k);
        $fused = [];
        foreach ($lists as $name => $rows) {
            $rank = 0;
            foreach ($rows as $row) {
                $rank++;
                $id = (string) (is_array($row) ? ($row['id'] ?? '') : $row);
                if ($id === '') {
                    continue;
                }
                $fused[$id] = ['id' => $id, 'score' => round((float) ($fused[$id]['score'] ?? 0.0) + 1.0 / ($k + $rank), 8)];
            }
        }
        uasort($fused, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
        return $fused;
    }

    /** @return array<int,string> */
    public function suggest(string $name, string $prefix, int $limit = 5): array
    {
        $prefix = mb_strtolower(trim($prefix));
        if ($prefix === '') {
            return [];
        }
        $out = [];
        foreach ($this->index[$name] ?? [] as $d) {
            foreach (array_merge([$d['title']], $d['tags']) as $candidate) {
                if (mb_stripos((string) $candidate, $prefix) === 0) {
                    $out[(string) $candidate] = true;
                }
            }
        }
        $keys = array_keys($out);
        sort($keys);
        return array_slice($keys, 0, max(1, min(20, $limit)));
    }

    /** @return array<string,int> */
    public function facets(string $name, string $field = 'source'): array
    {
        $out = [];
        foreach ($this->index[$name] ?? [] as $doc) {
            $value = (string) ($doc['meta'][$field] ?? '');
            if ($value === '') {
                continue;
            }
            $out[$value] = ($out[$value] ?? 0) + 1;
        }
        arsort($out);
        return $out;
    }

    /** @param list<string> $tokens */
    public function highlight(string $text, array $tokens, int $max = 160): string
    {
        return $this->parser->highlight($text, $tokens, $max);
    }

    /** @param list<string> $tokens */
    public function snippet(string $body, array $tokens, int $length = 120): string
    {
        return $this->parser->snippet($body, $tokens, $length);
    }

    /** @param list<string> $tokens @return array<string,int> */
    private function termFrequency(array $tokens): array
    {
        $tf = [];
        foreach ($tokens as $token) {
            $tf[$token] = ($tf[$token] ?? 0) + 1;
        }
        return $tf;
    }
}
