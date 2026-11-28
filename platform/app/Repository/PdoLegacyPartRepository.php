<?php
declare(strict_types=1);

/**
 * 旧库 Greatwall CIS 只读查询（25k+ 行）。
 *
 * 搜索策略：
 * - MySQL 且 legacy_part 已有 ngram FULLTEXT（ft_legacy_search）且 q 长度 >= 2 时，用 MATCH ... AGAINST 召回；
 * - 其余情况（短词/单字/SQLite 测试）保留 LIKE 兜底，行为与旧版一致；
 * - 新增 suggest()：按料号前缀补全。
 */
final class PdoLegacyPartRepository
{
    private PDO $pdo;
    private SearchQueryParser $parser;
    private string $driver;
    private ?bool $ngram = null;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->parser = new SearchQueryParser();
        $this->driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    /** @return array{0:string,1:array<int,string>} */
    private function where(string $categoryKey, string $sub = '', string $q = ''): array
    {
        $where = [];
        $args = [];
        $meta = MaterialCategory::find($categoryKey);
        if ($meta !== null && !empty($meta['virtual'])) {
            $ors = [];
            foreach (($meta['keywords'] ?? []) as $kw) {
                $ors[] = "(component_name LIKE ? ESCAPE '!' OR description LIKE ? ESCAPE '!' OR value LIKE ? ESCAPE '!')";
                $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) $kw) . '%';
                array_push($args, $like, $like, $like);
            }
            $where[] = $ors === [] ? '1=0' : '(' . implode(' OR ', $ors) . ')';
            if ($sub !== '' && isset($meta['sub_keywords'][$sub]) && $meta['sub_keywords'][$sub] !== []) {
                $subOrs = [];
                foreach ((array) $meta['sub_keywords'][$sub] as $kw) {
                    $subOrs[] = "(component_name LIKE ? ESCAPE '!' OR description LIKE ? ESCAPE '!')";
                    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) $kw) . '%';
                    $args[] = $like;
                    $args[] = $like;
                }
                $where[] = '(' . implode(' OR ', $subOrs) . ')';
            }
        } else {
            $where[] = 'category_key=?';
            $args[] = $categoryKey;
            if ($sub !== '') {
                $where[] = 'subcategory_key=?';
                $args[] = $sub;
            }
        }
        if ($q !== '') {
            [$condition, $matchArgs] = $this->queryCondition($q);
            $where[] = $condition;
            array_push($args, ...$matchArgs);
        }
        return [implode(' AND ', $where), $args];
    }

    /**
     * 生成关键词条件：ngram FULLTEXT 命中时用 MATCH，否则 LIKE 兜底。
     *
     * @return array{0:string,1:array<int,string>}
     */
    private function queryCondition(string $q): array
    {
        $q = trim($q);
        if ($q === '') {
            return ['1=1', []];
        }
        $boolean = $this->parser->booleanQuery($q);
        if ($boolean !== '' && mb_strlen(trim($q)) >= 2 && $this->hasNgram()) {
            return ['MATCH(part_number,component_name,description,value) AGAINST (? IN BOOLEAN MODE)', [$boolean]];
        }
        $like = $this->parser->likePattern($q);
        return ["(part_number LIKE ? ESCAPE '!' OR component_name LIKE ? ESCAPE '!' OR description LIKE ? ESCAPE '!' OR value LIKE ? ESCAPE '!')", [$like, $like, $like, $like]];
    }

    /** @return array<int, array<string, mixed>> */
    public function search(string $categoryKey, string $sub = '', string $q = '', int $limit = 50, int $offset = 0): array
    {
        [$where, $args] = $this->where($categoryKey, $sub, $q);
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $args[] = $limit;
        $args[] = $offset;
        $stmt = $this->pdo->prepare("SELECT id,part_type,category_key,subcategory_key,part_number,greatwall_number,component_name,description,value,package_type FROM legacy_part WHERE {$where} ORDER BY part_number ASC, id ASC LIMIT ? OFFSET ?");
        $stmt->execute($args);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function searchAll(string $q, int $limit = 12): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $limit = max(1, min(50, $limit));
        $boolean = $this->parser->booleanQuery($q);
        if ($boolean !== '' && mb_strlen($q) >= 2 && $this->hasNgram()) {
            $stmt = $this->pdo->prepare("SELECT id,category_key,subcategory_key,part_number,component_name,description,value,package_type FROM legacy_part WHERE MATCH(part_number,component_name,description,value) AGAINST (? IN BOOLEAN MODE) ORDER BY part_number ASC LIMIT ?");
            $stmt->execute([$boolean, $limit]);
            return $stmt->fetchAll() ?: [];
        }
        $like = $this->parser->likePattern($q);
        $stmt = $this->pdo->prepare("SELECT id,category_key,subcategory_key,part_number,component_name,description,value,package_type FROM legacy_part WHERE part_number LIKE ? ESCAPE '!' OR component_name LIKE ? ESCAPE '!' OR description LIKE ? ESCAPE '!' OR value LIKE ? ESCAPE '!' ORDER BY part_number ASC LIMIT ?");
        $stmt->execute([$like, $like, $like, $like, $limit]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int, array<string, mixed>> */
    public function export(string $categoryKey, string $sub = '', string $q = '', int $limit = 1000): array
    {
        [$where, $args] = $this->where($categoryKey, $sub, $q);
        $limit = max(1, min(1000, $limit));
        $args[] = $limit;
        $stmt = $this->pdo->prepare("SELECT part_number,greatwall_number,component_name,description,value,package_type,subcategory_key FROM legacy_part WHERE {$where} ORDER BY part_number ASC LIMIT ?");
        $stmt->execute($args);
        return $stmt->fetchAll() ?: [];
    }

    public function count(string $categoryKey, string $sub = '', string $q = ''): int
    {
        [$where, $args] = $this->where($categoryKey, $sub, $q);
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM legacy_part WHERE {$where}");
        $stmt->execute($args);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<int,string> */
    public function suggest(string $q, int $limit = 8): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $limit = max(1, min(20, $limit));
        $prefix = $this->parser->prefixPattern($q);
        $stmt = $this->pdo->prepare("SELECT part_number FROM legacy_part WHERE part_number LIKE ? ESCAPE '!' ORDER BY part_number LIMIT ?");
        $stmt->execute([$prefix, $limit]);
        return array_values(array_filter(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
    }

    /** @return array<string, int> */
    public function subCounts(string $categoryKey): array
    {
        $meta = MaterialCategory::find($categoryKey);
        if ($meta !== null && !empty($meta['virtual'])) {
            [$where, $args] = $this->where($categoryKey);
            $stmt = $this->pdo->prepare("SELECT component_name,description,value FROM legacy_part WHERE {$where}");
            $stmt->execute($args);
            $out = [];
            foreach ($stmt->fetchAll() ?: [] as $r) {
                $text = strtoupper((string) $r['component_name'] . ' ' . (string) $r['description'] . ' ' . (string) $r['value']);
                $sub = 'other';
                foreach (($meta['sub_keywords'] ?? []) as $sk => $keywords) {
                    foreach ((array) $keywords as $kw) {
                        if ($kw !== '' && str_contains($text, strtoupper((string) $kw))) { $sub = $sk; break 2; }
                    }
                }
                if (!isset($meta['subs'][$sub])) { $sub = 'other'; }
                $out[$sub] = ($out[$sub] ?? 0) + 1;
            }
            return $out;
        }
        $stmt = $this->pdo->prepare('SELECT subcategory_key,COUNT(*) c FROM legacy_part WHERE category_key=? GROUP BY subcategory_key');
        $stmt->execute([$categoryKey]);
        $out = [];
        foreach ($stmt->fetchAll() ?: [] as $r) { $out[(string) $r['subcategory_key']] = (int) $r['c']; }
        return $out;
    }

    /** 是否具备 ngram FULLTEXT（ft_legacy_search）。 */
    private function hasNgram(): bool
    {
        if ($this->ngram !== null) {
            return $this->ngram;
        }
        if ($this->driver !== 'mysql') {
            return $this->ngram = false;
        }
        try {
            $ddl = (string) $this->pdo->query('SHOW CREATE TABLE legacy_part')->fetchColumn(1);
            $this->ngram = stripos($ddl, 'FULLTEXT') !== false && stripos($ddl, 'ngram') !== false;
        } catch (Throwable) {
            $this->ngram = false;
        }
        return $this->ngram;
    }
}
