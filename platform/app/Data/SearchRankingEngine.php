<?php
declare(strict_types=1);

/** In-memory search ranking: tokenization, field boosts, filters, snippets and suggestions. */
final class SearchRankingEngine
{
    /** @var array<string,array<int,array<string,mixed>>> */
    private array $index = [];

    /** @param array<int,array<string,mixed>> $docs */
    public function indexDocs(string $name, array $docs): int
    {
        $name = trim($name);
        if ($name === '') { throw new InvalidArgumentException('索引名不能为空'); }
        $this->index[$name] = [];
        foreach ($docs as $d) {
            if (!isset($d['id'])) { throw new InvalidArgumentException('文档缺少 id'); }
            $this->index[$name][] = [
                'id' => (string) $d['id'],
                'title' => (string) ($d['title'] ?? ''),
                'body' => (string) ($d['body'] ?? ''),
                'tags' => array_map('strval', (array) ($d['tags'] ?? [])),
                'meta' => (array) ($d['meta'] ?? []),
            ];
        }
        return count($this->index[$name]);
    }

    /** @param array<string,mixed> $filters @return array<int,array<string,mixed>> */
    public function search(string $name, string $query, array $filters = [], int $limit = 20): array
    {
        $docs = $this->index[$name] ?? [];
        $terms = $this->tokenize($query);
        $out = [];
        foreach ($docs as $d) {
            foreach ($filters as $k => $v) {
                if ((string) ($d['meta'][$k] ?? '') !== (string) $v) { continue 2; }
            }
            $score = 0.0; $matches = 0;
            foreach ($terms as $term) {
                $t = mb_stripos($d['title'], $term) !== false ? 5 : 0;
                $b = mb_stripos($d['body'], $term) !== false ? 1 : 0;
                $g = in_array($term, $d['tags'], true) ? 3 : 0;
                if ($t + $b + $g > 0) { $matches++; }
                $score += $t + $b + $g;
            }
            if ($terms !== [] && $matches === 0) { continue; }
            $out[] = $d + ['score' => $score, 'snippet' => $this->snippet($d['body'], $terms)];
        }
        usort($out, static fn(array $a, array $b): int => $b['score'] <=> $a['score'] ?: strcmp($a['id'], $b['id']));
        return array_slice($out, 0, max(1, min(100, $limit)));
    }

    /** @return array<int,string> */
    public function suggest(string $name, string $prefix, int $limit = 5): array
    {
        $prefix = mb_strtolower(trim($prefix));
        if ($prefix === '') { return []; }
        $out = [];
        foreach ($this->index[$name] ?? [] as $d) {
            foreach (array_merge([$d['title']], $d['tags']) as $candidate) {
                if (mb_stripos((string) $candidate, $prefix) === 0) { $out[(string) $candidate] = true; }
            }
        }
        $keys = array_keys($out);
        sort($keys);
        return array_slice($keys, 0, max(1, min(20, $limit)));
    }

    /** @return array<int,string> */
    public function tokenize(string $text): array
    {
        $text = mb_strtolower(trim($text));
        $parts = preg_split('/[\s,，、;；]+/u', $text) ?: [];
        $tokens = [];
        foreach ($parts as $p) {
            if ($p === '') { continue; }
            if (preg_match('/^[\x{4e00}-\x{9fff}]+$/u', $p) === 1 && mb_strlen($p) > 2) {
                for ($i = 0; $i < mb_strlen($p) - 1; $i++) { $tokens[] = mb_substr($p, $i, 2); }
            } else { $tokens[] = $p; }
        }
        return array_values(array_unique($tokens));
    }

    private function snippet(string $body, array $terms): string
    {
        foreach ($terms as $term) {
            $pos = mb_stripos($body, $term);
            if ($pos !== false) { return mb_substr($body, max(0, $pos - 12), 60); }
        }
        return mb_substr($body, 0, 60);
    }
}
