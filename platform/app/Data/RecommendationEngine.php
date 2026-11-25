<?php
declare(strict_types=1);

/** Recommendation: item similarity, user profile, popularity fallback, diversity. */
final class RecommendationEngine
{
    /** @param array<string,array<int,string>> $items @param array<string,array<string,float>> $interactions */
    public function __construct(private readonly array $items, private readonly array $interactions = [])
    {
        if ($items === []) { throw new InvalidArgumentException('物料/内容为空'); }
    }

    /** @return array<int,array{id:string,score:float,reason:string}> */
    public function recommend(string $userId, int $limit = 10, array $exclude = []): array
    {
        $limit = max(1, min(50, $limit));
        $seen = [];
        foreach (($this->interactions[$userId] ?? []) as $id => $_) { $seen[$id] = true; }
        foreach ($exclude as $id) { $seen[(string) $id] = true; }
        $scores = [];
        $userItems = array_keys($this->interactions[$userId] ?? []);
        if ($userItems !== []) {
            foreach ($userItems as $liked) {
                foreach ($this->items as $id => $tags) {
                    if (isset($seen[$id])) { continue; }
                    $sim = $this->cosine($this->items[$liked] ?? [], $tags);
                    if ($sim <= 0) { continue; }
                    $scores[$id] = ($scores[$id] ?? 0.0) + $sim * (float) ($this->interactions[$userId][$liked] ?? 1.0);
                }
            }
        }
        if ($scores === []) {
            $popular = [];
            foreach ($this->interactions as $inter) { foreach ($inter as $id => $r) { $popular[$id] = ($popular[$id] ?? 0) + (float) $r; } }
            arsort($popular);
            foreach ($popular as $id => $score) { if (!isset($seen[$id]) && isset($this->items[$id])) { $scores[$id] = (float) $score; } }
            $reason = '热门';
        } else { $reason = '相似物料'; }
        arsort($scores);
        $out = []; $seenTags = [];
        foreach ($scores as $id => $score) {
            if (count($out) >= $limit) { break; }
            $tags = $this->items[$id] ?? [];
            if ($out !== [] && array_intersect($tags, $seenTags) !== []) { $score *= 0.8; }
            $seenTags = array_values(array_unique(array_merge($seenTags, $tags)));
            $out[] = ['id' => (string) $id, 'score' => round((float) $score, 4), 'reason' => $reason];
        }
        if ($out === []) {
            $fallback = array_diff(array_keys($this->items), array_keys($seen));
            foreach (array_slice(array_values($fallback), 0, $limit) as $id) { $out[] = ['id' => (string) $id, 'score' => 0.0, 'reason' => '新物料']; }
        }
        return $out;
    }

    private function cosine(array $a, array $b): float
    {
        if ($a === [] || $b === []) { return 0.0; }
        $intersect = count(array_intersect($a, $b));
        return $intersect / sqrt(count($a) * count($b));
    }
}
