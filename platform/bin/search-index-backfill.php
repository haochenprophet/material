<?php
declare(strict_types=1);
/**
 * 搜索索引回填 CLI。
 * 默认 dry-run，只统计源表；--execute 必须显式授权 ALLOW_SEARCH_INDEX_BACKFILL=1。
 * 不删除任何行；只做 sc_search_index upsert。当前迁移未执行时请先评审 083。
 *
 *   php platform/bin/search-index-backfill.php
 *   ALLOW_SEARCH_INDEX_BACKFILL=1 php platform/bin/search-index-backfill.php --execute
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$execute = in_array('--execute', $argv, true);
$limit = 5000;
if ($execute && getenv('ALLOW_SEARCH_INDEX_BACKFILL') !== '1') {
    fwrite(STDERR, "拒绝执行：需要 ALLOW_SEARCH_INDEX_BACKFILL=1 且完成 DDL 评审\n");
    exit(2);
}
if (!Database::configured()) {
    echo "SKIP: 数据库未配置\n";
    exit(0);
}
$pdo = Database::pdo();
if ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
    echo "SKIP: 当前仅支持 MySQL 回填（SQLite 用于单测）\n";
    exit(0);
}
$stats = ['listing' => 0, 'material' => 0, 'enterprise' => 0, 'written' => 0, 'skipped' => 0];
$own = $execute && !$pdo->inTransaction();
if ($own) { $pdo->beginTransaction(); }

$upsert = static function (string $type, string $id, string $title, string $body, array $tags) use ($pdo, $execute, &$stats): void {
    $title = trim($title);
    if ($title === '') { $stats['skipped']++; return; }
    $stats[$type] = ($stats[$type] ?? 0) + 1;
    if (!$execute) { return; }
    $sql = "INSERT INTO sc_search_index (entity_type, entity_id, title, body, tags, status)
            VALUES (?, ?, ?, ?, ?, 'active')
            ON DUPLICATE KEY UPDATE title=VALUES(title), body=VALUES(body), tags=VALUES(tags), status='active'";
    $st = $pdo->prepare($sql);
    $st->execute([$type, $id, mb_substr($title, 0, 255), $body, implode(',', array_filter($tags))]);
    $stats['written']++;
};

$listing = $pdo->query("SELECT l.id, l.title, l.description, l.grade, m.part_number, m.name
    FROM listing l LEFT JOIN material m ON m.id = l.material_id
    WHERE l.status='listed' AND l.deleted_at IS NULL
      AND (l.expires_at IS NULL OR l.expires_at > NOW())
    ORDER BY l.id LIMIT {$limit}");
try {
    foreach ($listing->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $upsert('listing', (string) $r['id'], (string) ($r['title'] ?: $r['name']),
        trim(implode(' ', array_filter([(string) $r['description'], (string) $r['part_number'], (string) $r['name']]))),
        [(string) $r['grade'], (string) $r['part_number']]);
}

$material = $pdo->query("SELECT id, part_number, name, description, attributes_summary
    FROM material WHERE deleted_at IS NULL ORDER BY id LIMIT {$limit}");
foreach ($material->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $upsert('material', (string) $r['id'], (string) ($r['name'] ?: $r['part_number']),
        trim(implode(' ', array_filter([(string) $r['description'], (string) $r['attributes_summary']]))),
        [(string) $r['part_number']]);
}

$enterprise = $pdo->query("SELECT id, name, industry, public_summary FROM sc_enterprise
    WHERE status='active' ORDER BY id LIMIT {$limit}");
    foreach ($enterprise->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $upsert('enterprise', (string) $r['id'], (string) $r['name'],
        trim(implode(' ', array_filter([(string) $r['public_summary'], (string) $r['industry']]))),
        [(string) $r['industry']]);
    }
    if ($own) { $pdo->commit(); }
} catch (Throwable $e) {
    if ($own && $pdo->inTransaction()) { $pdo->rollBack(); }
    throw $e;
}
if ($execute && $stats['written'] > 0) { SearchCacheInvalidator::search(); }

echo ($execute ? 'EXECUTE' : 'DRY-RUN') . ' search index backfill' . PHP_EOL;
echo 'listing=' . $stats['listing'] . ' material=' . $stats['material'] . ' enterprise=' . $stats['enterprise']
    . ' written=' . $stats['written'] . ' skipped=' . $stats['skipped'] . PHP_EOL;
exit(0);
