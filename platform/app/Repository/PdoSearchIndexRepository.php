<?php
declare(strict_types=1);

/**
 * 持久化搜索索引（sc_search_index）。
 *
 * 能力：
 * - upsert：MySQL 使用 INSERT ... ON DUPLICATE KEY UPDATE（uk_search_entity 保证幂等），SQLite 走 select-then-update；
 * - search：存在 ngram FULLTEXT ft_search_doc 时用 MATCH ... AGAINST，否则 LIKE 兜底；
 * - suggest：标题/标签前缀补全；
 * - facets：按 entity_type 聚合，供搜索页分面。
 */
final class PdoSearchIndexRepository
{
    private PDO $pdo;
    private string $driver;
    private ?bool $ngram = null;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    public function upsert(string $entityType, string $entityId, string $title, string $body = '', string $tags = ''): int
    {
        if ($entityType === '' || $entityId === '' || trim($title) === '') {
            throw new InvalidArgumentException('索引字段非法');
        }
        if ($this->driver === 'mysql') {
            $stmt = $this->pdo->prepare(
                "INSERT INTO sc_search_index (entity_type,entity_id,title,body,tags,status,updated_at)
                 VALUES (?,?,?,?,?,'active',CURRENT_TIMESTAMP)
                 ON DUPLICATE KEY UPDATE title=VALUES(title),body=VALUES(body),tags=VALUES(tags),
                    status='active',updated_at=CURRENT_TIMESTAMP,id=LAST_INSERT_ID(id)"
            );
            $stmt->execute([$entityType, $entityId, $title, $body, $tags]);
            $id = (int) $this->pdo->lastInsertId();
            if ($id > 0) {
                return $id;
            }
        }
        $stmt = $this->pdo->prepare('SELECT id FROM sc_search_index WHERE entity_type=? AND entity_id=?');
        $stmt->execute([$entityType, $entityId]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            $up = $this->pdo->prepare("UPDATE sc_search_index SET title=?,body=?,tags=?,status='active',updated_at=CURRENT_TIMESTAMP WHERE id=?");
            $up->execute([$title, $body, $tags, (int) $id]);
            return (int) $id;
        }
        try {
            $ins = $this->pdo->prepare("INSERT INTO sc_search_index (entity_type,entity_id,title,body,tags,status,updated_at) VALUES (?,?,?,?,?,'active',CURRENT_TIMESTAMP)");
            $ins->execute([$entityType, $entityId, $title, $body, $tags]);
            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            // 并发 upsert：唯一键冲突后回读并更新，保持幂等。
            if ((string) $e->getCode() === '23000') {
                $stmt = $this->pdo->prepare('SELECT id FROM sc_search_index WHERE entity_type=? AND entity_id=?');
                $stmt->execute([$entityType, $entityId]);
                $id = $stmt->fetchColumn();
                if ($id !== false) {
                    $this->pdo->prepare("UPDATE sc_search_index SET title=?,body=?,tags=?,status='active',updated_at=CURRENT_TIMESTAMP WHERE id=?")
                        ->execute([$title, $body, $tags, (int) $id]);
                    return (int) $id;
                }
            }
            throw $e;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function search(string $q, string $entityType = '', int $limit = 20): array
    {
        $q = trim($q);
        $where = ["status='active'"];
        $args = [];
        $limit = max(1, min(100, $limit));
        if ($entityType !== '') {
            $where[] = 'entity_type=?';
            $args[] = $entityType;
        }
        $boolean = (new SearchQueryParser())->booleanQuery($q);
        $useMatch = $q !== '' && $boolean !== '' && $this->hasNgram();
        if ($useMatch) {
            $where[] = 'MATCH(title,body,tags) AGAINST (? IN BOOLEAN MODE)';
            $args[] = $boolean;
        } elseif ($q !== '') {
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $where[] = "(title LIKE ? ESCAPE '!' OR body LIKE ? ESCAPE '!' OR tags LIKE ? ESCAPE '!')";
            array_push($args, $like, $like, $like);
        }
        $sql = 'SELECT * FROM sc_search_index WHERE ' . implode(' AND ', $where) . " ORDER BY updated_at DESC, id DESC LIMIT {$limit}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,string> */
    public function suggest(string $q, int $limit = 8): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $limit = max(1, min(20, $limit));
        $prefix = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
        $stmt = $this->pdo->prepare(
            "SELECT title FROM sc_search_index WHERE status='active' AND (title LIKE ? ESCAPE '!' OR tags LIKE ? ESCAPE '!')
             ORDER BY updated_at DESC LIMIT {$limit}"
        );
        $stmt->execute([$prefix, $prefix]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $title) {
            $title = (string) $title;
            if ($title !== '' && !in_array($title, $out, true)) {
                $out[] = $title;
            }
        }
        return $out;
    }

    /** @return array<string,int> */
    public function facets(string $q = '', string $entityType = ''): array
    {
        $where = ["status='active'"];
        $args = [];
        if ($entityType !== '') {
            $where[] = 'entity_type=?';
            $args[] = $entityType;
        }
        $q = trim($q);
        if ($q !== '') {
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            $where[] = "(title LIKE ? ESCAPE '!' OR body LIKE ? ESCAPE '!' OR tags LIKE ? ESCAPE '!')";
            array_push($args, $like, $like, $like);
        }
        $stmt = $this->pdo->prepare('SELECT entity_type, COUNT(*) n FROM sc_search_index WHERE ' . implode(' AND ', $where) . ' GROUP BY entity_type ORDER BY n DESC');
        $stmt->execute($args);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(string) $row['entity_type']] = (int) $row['n'];
        }
        return $out;
    }

    public function hide(string $entityType, string $entityId): void
    {
        $stmt = $this->pdo->prepare("UPDATE sc_search_index SET status='hidden' WHERE entity_type=? AND entity_id=?");
        $stmt->execute([$entityType, $entityId]);
        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('索引不存在');
        }
    }

    public function count(string $entityType = ''): int
    {
        if ($entityType === '') {
            return (int) $this->pdo->query("SELECT COUNT(*) FROM sc_search_index WHERE status='active'")->fetchColumn();
        }
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM sc_search_index WHERE status='active' AND entity_type=?");
        $stmt->execute([$entityType]);
        return (int) $stmt->fetchColumn();
    }

    /** sc_search_index 是否已有 ngram FULLTEXT（ft_search_doc 由方案迁移脚本创建）。 */
    private function hasNgram(): bool
    {
        if ($this->ngram !== null) {
            return $this->ngram;
        }
        if ($this->driver !== 'mysql') {
            return $this->ngram = false;
        }
        try {
            $ddl = (string) $this->pdo->query('SHOW CREATE TABLE sc_search_index')->fetchColumn(1);
            $this->ngram = stripos($ddl, 'FULLTEXT') !== false && stripos($ddl, 'ngram') !== false;
        } catch (Throwable) {
            $this->ngram = false;
        }
        return $this->ngram;
    }
}
