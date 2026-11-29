<?php
declare(strict_types=1);

/** 旧库料号替代推荐：同品类/子类，优先同封装、同参数。 */
final class LegacyPartAlternativeService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function recommend(string $partNumber, int $limit = 5): array
    {
        $partNumber = trim($partNumber);
        if ($partNumber === '') { return []; }
        try {
            $stmt = $this->pdo->prepare('SELECT category_key,subcategory_key,package_type,value FROM legacy_part WHERE part_number=? LIMIT 1');
            $stmt->execute([$partNumber]);
            $source = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($source)) { return []; }
            $stmt = $this->pdo->prepare('SELECT part_number,component_name,description,package_type,value,subcategory_key FROM legacy_part WHERE category_key=? AND subcategory_key=? AND part_number<>? LIMIT 100');
            $stmt->execute([(string) $source['category_key'], (string) $source['subcategory_key'], $partNumber]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $sourceName = (string) ($source['component_name'] ?? '');
            $feedback = (new LegacyAlternativeFeedbackService($this->pdo))->scores($partNumber, array_map(static fn (array $r): string => (string) $r['part_number'], $rows));
            foreach ($rows as &$row) {
                $score = 0; $reasons = [];
                if ((string) $row['package_type'] === (string) $source['package_type']) { $score += 45; $reasons[] = '同封装'; }
                if ((string) $row['value'] === (string) $source['value']) { $score += 35; $reasons[] = '同参数'; }
                similar_text($sourceName, (string) ($row['component_name'] ?? ''), $percent);
                if ($percent >= 50) { $score += (int) round($percent / 5); $reasons[] = '名称相近'; }
                $net = (int) ($feedback[(string) $row['part_number']] ?? 0);
                if ($net !== 0) { $score += max(-15, min(15, $net * 5)); $reasons[] = '用户反馈'; }
                $row['match_score'] = $score;
                $row['match_reason'] = $reasons === [] ? '同子类' : implode(' + ', $reasons);
            }
            unset($row);
            usort($rows, static fn (array $a, array $b): int => ($b['match_score'] <=> $a['match_score']) ?: strcmp((string) $a['part_number'], (string) $b['part_number']));
            return array_slice($rows, 0, max(1, min(20, $limit)));
        } catch (Throwable) {
            return [];
        }
    }
}
