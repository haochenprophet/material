<?php
declare(strict_types=1);

/**
 * 多源搜索仓储：listing/material + sc_search_index + legacy_part + sc_enterprise。
 *
 * 设计：
 * - MySQL 且存在 ngram FULLTEXT 时用 MATCH ... AGAINST（布尔模式）召回；否则 LIKE 兜底（SQLite 测试同样走兜底）；
 * - 每路召回有界（bounded recall），统一交给 SearchRankingEngine 做 BM25 重排；
 * - 游标基于「有界候选池偏移」编码，翻页成本不随总结果增长，不扫描整表；
 * - 返回 items/facets/total/next_cursor/took_ms，供页面与 API 共用。
 */
final class PdoSearchRepository
{
    private PDO $pdo;
    private SearchQueryParser $parser;
    private SearchRankingEngine $ranker;
    private string $driver;

    /** @var array<string,bool> */
    private array $ngramCache = [];

    /** @var array<string,bool>|null */
    private ?array $tableCache = null;

    /** @var array<string,string> */
    private const TYPE_URL_PREFIX = [
        'material' => '/p/p',
        'enterprise' => '/enterprises/',
        'legacy' => '/category/resistor/parts?q=',
    ];

    public function __construct(PDO $pdo, ?SearchQueryParser $parser = null, ?SearchRankingEngine $ranker = null)
    {
        $this->pdo = $pdo;
        $this->driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $this->parser = $parser ?? new SearchQueryParser();
        $this->ranker = $ranker ?? new SearchRankingEngine($this->parser);
    }

    /**
     * @param array{limit?:int,cursor?:string,type?:string,category?:string,stock?:bool,grade?:string,industry?:string,region?:string,entity_type?:string} $options
     * @return array{query:array<string,mixed>,items:array<int,array<string,mixed>>,facets:array<string,array<string,int>>,total:int,limit:int,has_more:bool,next_cursor:?string,suggestions:array<int,string>,took_ms:float,bounded:bool}
     */
    public function search(string $q, array $options = []): array
    {
        $started = microtime(true);
        $parsed = $this->parser->parse($q);
        $limit = max(1, min(50, (int) ($options['limit'] ?? 24)));
        $hash = md5($parsed['normalized'] . '|' . json_encode([
            'type' => (string) ($options['type'] ?? 'all'),
            'category' => (string) ($options['category'] ?? ''),
            'stock' => !empty($options['stock']),
            'grade' => (string) ($options['grade'] ?? ''),
            'industry' => (string) ($options['industry'] ?? ''),
            'region' => (string) ($options['region'] ?? ''),
            'entity_type' => (string) ($options['entity_type'] ?? ''),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $offset = $this->decodeCursor((string) ($options['cursor'] ?? ''), $hash);
        $type = (string) ($options['type'] ?? 'all');
        $recall = max(30, $limit * 3);

        $candidates = [];
        if ($parsed['empty']) {
            // 空查询也遵守 type 过滤：type=enterprise 不应混入 listing 推荐。
            if ($type === 'all' || $type === 'listing') {
                $candidates = array_merge($candidates, $this->fetchListingTop($recall));
            }
            if (($type === 'all' || $type === 'enterprise') && $this->hasTable('sc_enterprise')) {
                $candidates = array_merge($candidates, $this->fetchEnterpriseCandidates($parsed, $options, 4));
            }
        } else {
            if ($type === 'all' || $type === 'listing') {
                $candidates = array_merge($candidates, $this->fetchListingCandidates($parsed, $options, $recall));
            }
            if ($type === 'all' || $type === 'doc') {
                $candidates = array_merge($candidates, $this->fetchSearchIndexCandidates($parsed, $options, $recall));
            }
            if (($type === 'all' || $type === 'legacy') && $this->hasTable('legacy_part')) {
                $candidates = array_merge($candidates, $this->fetchLegacyCandidates($parsed, $options, $recall));
            }
            if (($type === 'all' || $type === 'enterprise') && $this->hasTable('sc_enterprise')) {
                $candidates = array_merge($candidates, $this->fetchEnterpriseCandidates($parsed, $options, $recall));
            }
        }

        $categoryFilter = (string) ($options['category'] ?? '');
        if ($categoryFilter !== '') {
            $candidates = array_values(array_filter($candidates, static function (array $item) use ($categoryFilter): bool {
                return (string) ($item['meta']['category_key'] ?? '') === $categoryFilter;
            }));
        }
        // 库存/质检是 listing 的可履约属性；文档与旧库没有这些字段，
        // 不能让它们绕过筛选混入“有库存/A级质检”结果。
        if (!empty($options['stock']) || (string) ($options['grade'] ?? '') !== '') {
            $candidates = array_values(array_filter($candidates, static fn(array $item): bool => (string) ($item['source'] ?? '') === 'listing'));
        }

        $facets = $this->buildFacets($candidates);
        $ranked = $this->rank($candidates, $parsed, count($candidates));
        $relaxed = false;
        $hasHardFilters = (string) ($options['category'] ?? '') !== ''
            || !empty($options['stock'])
            || (string) ($options['grade'] ?? '') !== '';
        if ($ranked === [] && $hasHardFilters && $parsed['normalized'] !== '' && $type === 'all') {
            $relaxedOptions = $options;
            unset($relaxedOptions['category'], $relaxedOptions['stock'], $relaxedOptions['grade']);
            $relaxedOptions['type'] = 'all';
            $relaxedCandidates = array_merge(
                $this->fetchListingCandidates($parsed, $relaxedOptions, $recall),
                $this->fetchSearchIndexCandidates($parsed, $relaxedOptions, $recall),
                $this->hasTable('legacy_part') ? $this->fetchLegacyCandidates($parsed, $relaxedOptions, $recall) : []
            );
            if ($relaxedCandidates !== []) {
                $candidates = $relaxedCandidates;
                $facets = $this->buildFacets($candidates);
                $ranked = $this->rank($candidates, $parsed, count($candidates));
                $relaxed = $ranked !== [];
            }
        }
        $total = count($ranked);
        $page = array_slice($ranked, $offset, $limit);
        if ($relaxed) {
            foreach ($page as &$item) { $item['relaxed'] = true; }
            unset($item);
        }
        $hasMore = $total > $offset + $limit;

        $suggestions = [];
        if ($parsed['normalized'] !== '' && $page === []) {
            $suggestions = $this->suggest($parsed['normalized'], 5);
        }

        return [
            'query' => [
                'raw' => $parsed['raw'],
                'normalized' => $parsed['normalized'],
                'tokens' => $parsed['tokens'],
                'boolean' => $parsed['boolean'],
                'short' => $parsed['short'],
            ],
            'items' => $page,
            'facets' => $facets,
            'total' => $total,
            'limit' => $limit,
            'has_more' => $hasMore,
            'next_cursor' => $hasMore ? $this->encodeCursor($offset + $limit, $hash) : null,
            'suggestions' => $suggestions,
            'relaxed' => $relaxed,
            'took_ms' => round((microtime(true) - $started) * 1000, 1),
            'bounded' => true,
        ];
    }

    /** @return array<int,string> */
    public function suggest(string $q, int $limit = 8): array
    {
        $limit = max(1, min(20, $limit));
        $prefix = $this->parser->prefixPattern($q);
        $contains = $this->parser->likePattern($q);
        $out = [];
        $seen = [];
        foreach ([$prefix, $contains] as $pattern) {
            foreach ($this->suggestQueries($pattern) as $candidate) {
                $key = mb_strtolower($candidate);
                if (isset($seen[$key]) || trim($candidate) === '') {
                    continue;
                }
                $seen[$key] = true;
                $out[] = $candidate;
                if (count($out) >= $limit) {
                    return $out;
                }
            }
        }
        return $out;
    }

    /** @return array<string,array<string,int>> */
    private function buildFacets(array $candidates): array
    {
        $bySource = [];
        $byType = [];
        $byCategory = [];
        foreach ($candidates as $item) {
            $source = (string) ($item['source'] ?? '');
            if ($source !== '') {
                $bySource[$source] = ($bySource[$source] ?? 0) + 1;
            }
            $type = (string) ($item['type'] ?? '');
            if ($type !== '') {
                $byType[$type] = ($byType[$type] ?? 0) + 1;
            }
            $cat = (string) ($item['meta']['category_key'] ?? '');
            if ($cat !== '') {
                $byCategory[$cat] = ($byCategory[$cat] ?? 0) + 1;
            }
        }
        arsort($bySource);
        arsort($byType);
        arsort($byCategory);
        return ['source' => $bySource, 'type' => $byType, 'category' => $byCategory];
    }

    /** @return array<int,array<string,mixed>> */
    private function rank(array $candidates, array $parsed, int $limit): array
    {
        if ($candidates === []) {
            return [];
        }
        $docs = [];
        $byId = [];
        foreach ($candidates as $item) {
            $id = (string) $item['id'];
            $byId[$id] = $item;
            $docs[] = [
                'id' => $id,
                'title' => (string) $item['title'],
                'body' => (string) $item['body'],
                'tags' => (array) ($item['tags'] ?? []),
                'meta' => (array) ($item['meta'] ?? []),
            ];
        }
        $this->ranker->indexDocs('db', $docs);
        $rows = $this->ranker->search('db', (string) $parsed['raw'], [], $limit);
        if ($rows === []) {
            // 召回命中但重排未命中（例如命中列未进入文档字段）：保留 SQL 召回顺序，避免丢结果
            $fallback = array_slice($candidates, 0, $limit);
            foreach ($fallback as &$item) {
                $body = (string) ($item['body'] ?? $item['title'] ?? '');
                $item['score'] = 0.0;
                $item['snippet'] = $this->parser->snippet($body, (array) ($parsed['tokens'] ?? []));
                $item['highlight'] = $this->parser->highlight($body, (array) ($parsed['tokens'] ?? []));
                $item['fallback'] = true;
            }
            unset($item);
            return $fallback;
        }
        $out = [];
        foreach ($rows as $row) {
            $item = $byId[(string) $row['id']] ?? null;
            if ($item === null) {
                continue;
            }
            $item['score'] = (float) $row['score'];
            $item['snippet'] = (string) $row['snippet'];
            $item['highlight'] = (string) $row['highlight'];
            if (!empty($row['typo'])) {
                $item['typo'] = true;
            }
            $out[] = $item;
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function fetchListingTop(int $limit): array
    {
        if (!$this->hasTable('listing')) {
            return [];
        }
        $sql = "SELECT {$this->listingSelect()}
                FROM listing l JOIN material m ON m.id=l.material_id LEFT JOIN store s ON s.id=l.store_id
                WHERE l.status='listed' AND l.deleted_at IS NULL AND m.deleted_at IS NULL
                  AND (l.expires_at IS NULL OR l.expires_at > ?)
                ORDER BY l.id DESC LIMIT {$limit}";
        return $this->mapListingRows($this->fetch($sql, [date('Y-m-d H:i:s')]));
    }

    /** @param array<string,mixed> $parsed @param array<string,mixed> $options @return array<int,array<string,mixed>> */
    private function fetchListingCandidates(array $parsed, array $options, int $limit): array
    {
        if (!$this->hasTable('listing')) {
            return [];
        }
        $where = ["l.status='listed'", 'l.deleted_at IS NULL', 'm.deleted_at IS NULL', '(l.expires_at IS NULL OR l.expires_at > ?)'];
        $args = [date('Y-m-d H:i:s')];
        $ngram = $this->hasNgram('listing');
        $boolean = (string) ($parsed['boolean'] ?? '');
        $like = $this->parser->likePattern((string) $parsed['normalized']);
        $partPrefix = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) $parsed['normalized']) . '%';
        if ($boolean !== '' && $ngram) {
            // 有 FULLTEXT 时不再用前后通配 LIKE 扫描全表：
            // 标题/描述走 MATCH，料号保留“精确 + 前缀”命中（可使用普通索引）。
            $where[] = "(MATCH(l.title,l.description) AGAINST (? IN BOOLEAN MODE) OR m.part_number = ? OR m.part_number LIKE ? ESCAPE '!')";
            $args[] = $boolean;
            $args[] = (string) $parsed['normalized'];
            $args[] = $partPrefix;
        } else {
            $where[] = "(l.title LIKE ? ESCAPE '!' OR l.description LIKE ? ESCAPE '!' OR m.part_number LIKE ? ESCAPE '!' OR m.name LIKE ? ESCAPE '!')";
            array_push($args, $like, $like, $like, $like);
        }
        if (($options['category'] ?? '') !== '') {
            $where[] = 'm.category_key = ?';
            $args[] = (string) $options['category'];
        }
        if (!empty($options['stock'])) {
            $where[] = 'l.quantity > 0';
        }
        if (($options['grade'] ?? '') !== '') {
            $where[] = 'l.grade = ?';
            $args[] = (string) $options['grade'];
        }
        $order = ($boolean !== '' && $ngram)
            ? 'ORDER BY MATCH(l.title,l.description) AGAINST (? IN BOOLEAN MODE) DESC, l.id DESC'
            : 'ORDER BY l.id DESC';
        if ($boolean !== '' && $ngram) {
            $args[] = $boolean;
        }
        $sql = "SELECT {$this->listingSelect()}
                FROM listing l JOIN material m ON m.id=l.material_id LEFT JOIN store s ON s.id=l.store_id
                WHERE " . implode(' AND ', $where) . " {$order} LIMIT {$limit}";
        return $this->mapListingRows($this->fetch($sql, $args));
    }

    private function listingSelect(): string
    {
        return 'l.id, l.title, l.description, l.grade, l.price, l.currency, l.quantity, l.lead_time_days,'
            . ' l.store_id, l.created_at, l.updated_at, m.id AS material_id, m.part_number, m.name AS material_name,'
            . ' m.category_key, s.name AS store_name, s.slug AS store_slug, s.rating AS store_rating';
    }

    /** @return array<int,array<string,mixed>> */
    private function fetchSearchIndexCandidates(array $parsed, array $options, int $limit): array
    {
        if (!$this->hasTable('sc_search_index')) {
            return [];
        }
        $where = ["status='active'"];
        $args = [];
        $ngram = $this->hasNgram('sc_search_index');
        $boolean = (string) ($parsed['boolean'] ?? '');
        $like = $this->parser->likePattern((string) $parsed['normalized']);
        if ($this->hasColumn('sc_search_index', 'tags')) {
            $columns = 'title,body,tags';
        } else {
            $columns = 'title,body';
        }
        if ($boolean !== '' && $ngram) {
            $where[] = "MATCH({$columns}) AGAINST (? IN BOOLEAN MODE)";
            $args[] = $boolean;
        } else {
            $where[] = "(title LIKE ? ESCAPE '!' OR body LIKE ? ESCAPE '!')";
            array_push($args, $like, $like);
        }
        if (($options['entity_type'] ?? '') !== '') {
            $where[] = 'entity_type = ?';
            $args[] = (string) $options['entity_type'];
        }
        $sql = "SELECT id, entity_type, entity_id, title, body, tags, updated_at
                FROM sc_search_index WHERE " . implode(' AND ', $where) . "
                ORDER BY updated_at DESC, id DESC LIMIT {$limit}";
        $rows = $this->fetch($sql, $args);
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => 'doc:' . (string) $row['id'],
                'source' => 'doc',
                'type' => (string) ($row['entity_type'] ?? 'doc'),
                'title' => (string) ($row['title'] ?? ''),
                'body' => (string) (($row['body'] ?? '') . ' ' . ($row['tags'] ?? '')),
                'tags' => array_values(array_filter(preg_split('/[\s,，]+/u', (string) ($row['tags'] ?? '')) ?: [])),
                'url' => $this->documentUrl((string) ($row['entity_type'] ?? ''), (string) ($row['entity_id'] ?? ''), (string) ($row['title'] ?? '')),
                'meta' => [
                    'entity_type' => (string) ($row['entity_type'] ?? ''),
                    'updated_at' => (string) ($row['updated_at'] ?? ''),
                ],
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function fetchLegacyCandidates(array $parsed, array $options, int $limit): array
    {
        $where = [];
        $args = [];
        $ngram = $this->hasNgram('legacy_part');
        $boolean = (string) ($parsed['boolean'] ?? '');
        $like = $this->parser->likePattern((string) $parsed['normalized']);
        if ($boolean !== '' && $ngram) {
            $where[] = 'MATCH(part_number,component_name,description,value) AGAINST (? IN BOOLEAN MODE)';
            $args[] = $boolean;
        } else {
            $where[] = "(part_number LIKE ? ESCAPE '!' OR component_name LIKE ? ESCAPE '!' OR description LIKE ? ESCAPE '!' OR value LIKE ? ESCAPE '!')";
            array_push($args, $like, $like, $like, $like);
        }
        if (($options['category'] ?? '') !== '') {
            $where[] = 'category_key = ?';
            $args[] = (string) $options['category'];
        }
        $sql = 'SELECT id, part_number, component_name, description, value, category_key, subcategory_key
                FROM legacy_part WHERE ' . implode(' AND ', $where) . "
                ORDER BY part_number ASC LIMIT {$limit}";
        $out = [];
        foreach ($this->fetch($sql, $args) as $row) {
            $category = (string) ($row['category_key'] ?? '');
            $out[] = [
                'id' => 'legacy:' . (string) $row['id'],
                'source' => 'legacy',
                'type' => 'legacy',
                'title' => (string) ($row['part_number'] ?? ''),
                'body' => trim(implode(' ', array_filter([
                    (string) ($row['component_name'] ?? ''),
                    (string) ($row['description'] ?? ''),
                    (string) ($row['value'] ?? ''),
                ]))),
                'tags' => array_values(array_filter([$category, (string) ($row['subcategory_key'] ?? '')])),
                'url' => '/category/' . rawurlencode($category !== '' ? $category : 'resistor') . '/parts?q=' . rawurlencode((string) ($row['part_number'] ?? '')),
                'meta' => [
                    'category_key' => $category,
                    'subcategory_key' => (string) ($row['subcategory_key'] ?? ''),
                    'source' => 'legacy',
                ],
                'updated_at' => '',
            ];
        }
        return $out;
    }

    /** @param array<string,mixed> $parsed @param array<string,mixed> $options @return array<int,array<string,mixed>> */
    private function fetchEnterpriseCandidates(array $parsed, array $options, int $limit): array
    {
        $where = ["status='active'"];
        $args = [];
        $like = $this->parser->likePattern((string) $parsed['normalized']);
        if ($parsed['empty']) {
            // 空查询时返回最近企业作为发现入口
        } elseif ($this->hasNgram('sc_enterprise')) {
            $where[] = 'MATCH(name,public_summary,industry) AGAINST (? IN BOOLEAN MODE)';
            $args[] = (string) ($parsed['boolean'] ?? '');
        } else {
            $where[] = "(name LIKE ? ESCAPE '!' OR public_summary LIKE ? ESCAPE '!' OR industry LIKE ? ESCAPE '!')";
            array_push($args, $like, $like, $like);
        }
        if (($options['industry'] ?? '') !== '') {
            $where[] = 'industry = ?';
            $args[] = (string) $options['industry'];
        }
        if (($options['region'] ?? '') !== '') {
            $where[] = 'region = ?';
            $args[] = (string) $options['region'];
        }
        $sql = 'SELECT id, code, name, enterprise_type, industry, region, public_summary, updated_at
                FROM sc_enterprise WHERE ' . implode(' AND ', $where) . "
                ORDER BY id DESC LIMIT {$limit}";
        $out = [];
        foreach ($this->fetch($sql, $args) as $row) {
            $out[] = [
                'id' => 'enterprise:' . (string) $row['id'],
                'source' => 'enterprise',
                'type' => 'enterprise',
                'title' => (string) ($row['name'] ?? ''),
                'body' => trim(implode(' ', array_filter([
                    (string) ($row['industry'] ?? ''),
                    (string) ($row['region'] ?? ''),
                    (string) ($row['public_summary'] ?? ''),
                ]))),
                'tags' => array_values(array_filter([(string) ($row['enterprise_type'] ?? ''), (string) ($row['industry'] ?? '')])),
                'url' => '/enterprises/' . (string) $row['id'],
                'meta' => [
                    'industry' => (string) ($row['industry'] ?? ''),
                    'region' => (string) ($row['region'] ?? ''),
                    'source' => 'enterprise',
                ],
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
        }
        return $out;
    }

    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function mapListingRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $price = $row['price'] !== null ? (float) $row['price'] : null;
            $qty = (float) ($row['quantity'] ?? 0);
            $out[] = [
                'id' => 'listing:' . (string) $row['id'],
                'source' => 'listing',
                'type' => 'material',
                'title' => (string) ($row['part_number'] ?? '') . ' · ' . (string) ($row['material_name'] ?? ''),
                'body' => trim(implode(' ', array_filter([
                    (string) ($row['title'] ?? ''),
                    (string) ($row['description'] ?? ''),
                    (string) ($row['material_name'] ?? ''),
                    (string) ($row['part_number'] ?? ''),
                    (string) ($row['store_name'] ?? ''),
                ]))),
                'tags' => array_values(array_filter([
                    (string) ($row['grade'] ?? ''),
                    (string) ($row['category_key'] ?? ''),
                    (string) ($row['store_slug'] ?? ''),
                ])),
                'url' => '/p/p' . (string) $row['id'],
                'meta' => [
                    'listing_id' => (int) $row['id'],
                    'material_id' => (int) ($row['material_id'] ?? 0),
                    'part_number' => (string) ($row['part_number'] ?? ''),
                    'price' => $price,
                    'currency' => (string) ($row['currency'] ?? 'CNY'),
                    'quantity' => $qty,
                    'in_stock' => $qty > 0,
                    'lead_time_days' => (int) ($row['lead_time_days'] ?? 0),
                    'grade' => (string) ($row['grade'] ?? ''),
                    'category_key' => (string) ($row['category_key'] ?? ''),
                    'store_name' => (string) ($row['store_name'] ?? ''),
                    'store_slug' => (string) ($row['store_slug'] ?? ''),
                    'store_rating' => (float) ($row['store_rating'] ?? 0),
                    'source' => 'listing',
                ],
                'updated_at' => (string) ($row['updated_at'] ?? $row['created_at'] ?? ''),
            ];
        }
        return $out;
    }

    /** @param array<string,mixed> $item @return array<string,mixed> */
    public function toProductCard(array $item): array
    {
        $meta = (array) ($item['meta'] ?? []);
        $part = (string) ($meta['part_number'] ?? '');
        $grade = (string) ($meta['grade'] ?? 'NA');
        $price = $meta['price'] ?? null;
        $qty = (float) ($meta['quantity'] ?? 0);
        $location = trim((string) ($meta['store_name'] ?? ''));
        return [
            'id' => 'p' . (string) ($meta['listing_id'] ?? 0),
            'title' => (string) ($item['title'] ?? '物料'),
            'spec' => trim($part . ' · ' . $grade . ' 级'),
            'price' => $price !== null ? '¥' . number_format((float) $price, 2) : '询价',
            'unit' => '个',
            'stock' => '库存 ' . number_format($qty, 0),
            'lead_days' => (int) ($meta['lead_time_days'] ?? 0),
            'location' => $location,
            'badge' => $grade === 'NA' ? '待质检' : $grade . ' 级质检',
            'badgeKind' => $grade === 'A' ? 'ok' : ($grade === 'NA' ? 'warn' : ''),
            'thumb' => $part !== '' ? $part : (string) ($item['title'] ?? '物料'),
            'thumbClass' => '',
            'url' => (string) ($item['url'] ?? '/search'),
            'snippet' => (string) ($item['snippet'] ?? ''),
        ];
    }

    /** @return array<int,string> */
    private function suggestQueries(string $pattern): array
    {
        $out = [];
        if ($this->hasTable('listing')) {
            $sql = "SELECT l.title FROM listing l JOIN material m ON m.id=l.material_id
                    WHERE l.status='listed' AND l.deleted_at IS NULL AND m.deleted_at IS NULL
                      AND (l.expires_at IS NULL OR l.expires_at > ?)
                      AND (m.part_number LIKE ? ESCAPE '!' OR l.title LIKE ? ESCAPE '!') ORDER BY l.id DESC LIMIT 6";
            foreach ($this->fetch($sql, [date('Y-m-d H:i:s'), $pattern, $pattern]) as $row) {
                $out[] = (string) ($row['title'] ?? '');
            }
        }
        if ($this->hasTable('legacy_part')) {
            $sql = "SELECT part_number FROM legacy_part WHERE part_number LIKE ? ESCAPE '!' ORDER BY part_number LIMIT 5";
            foreach ($this->fetch($sql, [$pattern]) as $row) {
                $out[] = (string) ($row['part_number'] ?? '');
            }
        }
        if ($this->hasTable('sc_enterprise')) {
            $sql = "SELECT name FROM sc_enterprise WHERE status='active' AND name LIKE ? ESCAPE '!' ORDER BY id DESC LIMIT 4";
            foreach ($this->fetch($sql, [$pattern]) as $row) {
                $out[] = (string) ($row['name'] ?? '');
            }
        }
        return $out;
    }

    private function documentUrl(string $entityType, string $entityId, string $title): string
    {
        return match ($entityType) {
            'material' => '/p/p' . $entityId,
            'enterprise' => '/enterprises/' . $entityId,
            default => '/search?q=' . rawurlencode($title),
        };
    }

    private function encodeCursor(int $offset, string $queryHash): string
    {
        $payload = json_encode(['v' => 1, 'o' => $offset, 'h' => $queryHash], JSON_UNESCAPED_SLASHES) ?: '{"v":1,"o":0,"h":""}';
        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
    }

    private function decodeCursor(string $cursor, string $queryHash): int
    {
        if ($cursor === '') {
            return 0;
        }
        $raw = base64_decode(strtr($cursor, '-_', '+/'), true);
        if ($raw === false) {
            return 0;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || (int) ($data['v'] ?? 0) !== 1 || (string) ($data['h'] ?? '') !== $queryHash) {
            return 0;
        }
        return max(0, (int) ($data['o'] ?? 0));
    }

    private function hasTable(string $table): bool
    {
        if ($this->tableCache === null) {
            $this->tableCache = [];
            try {
                if ($this->driver === 'sqlite') {
                    $rows = $this->pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN) ?: [];
                } else {
                    $rows = $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) ?: [];
                }
                foreach ($rows as $name) {
                    $this->tableCache[(string) $name] = true;
                }
            } catch (Throwable) {
                $this->tableCache = [];
            }
        }
        return isset($this->tableCache[$table]);
    }

    private function hasColumn(string $table, string $column): bool
    {
        try {
            if ($this->driver === 'sqlite') {
                foreach ($this->pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    if (($row['name'] ?? '') === $column) {
                        return true;
                    }
                }
                return false;
            }
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
            $stmt->execute([$table, $column]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    private function hasNgram(string $table): bool
    {
        if (isset($this->ngramCache[$table])) {
            return $this->ngramCache[$table];
        }
        if ($this->driver !== 'mysql') {
            return $this->ngramCache[$table] = false;
        }
        $enabled = false;
        try {
            $ddl = (string) $this->pdo->query('SHOW CREATE TABLE `' . $table . '`')->fetchColumn(1);
            $enabled = stripos($ddl, 'FULLTEXT') !== false && stripos($ddl, 'ngram') !== false;
        } catch (Throwable) {
            $enabled = false;
        }
        return $this->ngramCache[$table] = $enabled;
    }

    /** @return array<int,array<string,mixed>> */
    private function fetch(string $sql, array $args): array
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($args);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }
}
