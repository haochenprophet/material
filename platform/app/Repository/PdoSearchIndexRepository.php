<?php
declare(strict_types=1);

/** Persistent search index with upsert, LIKE search and soft hide. */
final class PdoSearchIndexRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function upsert(string $entityType, string $entityId, string $title, string $body = '', string $tags = ''): int
    {
        if ($entityType === '' || $entityId === '' || trim($title) === '') { throw new InvalidArgumentException('索引字段非法'); }
        $stmt = $this->pdo->prepare('SELECT id FROM sc_search_index WHERE entity_type=? AND entity_id=?');
        $stmt->execute([$entityType, $entityId]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            $up = $this->pdo->prepare("UPDATE sc_search_index SET title=?,body=?,tags=?,status='active',updated_at=CURRENT_TIMESTAMP WHERE id=?");
            $up->execute([$title, $body, $tags, (int) $id]);
            return (int) $id;
        }
        $ins = $this->pdo->prepare("INSERT INTO sc_search_index (entity_type,entity_id,title,body,tags,status) VALUES (?,?,?,?,?,'active')");
        $ins->execute([$entityType, $entityId, $title, $body, $tags]);
        return (int) $this->pdo->lastInsertId();
    }

    public function search(string $q, string $entityType = '', int $limit = 20): array
    {
        $q = trim($q);
        $where = ["status='active'"]; $args = [];
        if ($entityType !== '') { $where[] = 'entity_type=?'; $args[] = $entityType; }
        if ($q !== '') { $where[] = '(title LIKE ? OR body LIKE ? OR tags LIKE ?)'; $like = '%' . $q . '%'; $args[] = $like; $args[] = $like; $args[] = $like; }
        $sql = 'SELECT * FROM sc_search_index WHERE ' . implode(' AND ', $where) . ' ORDER BY updated_at DESC, id DESC LIMIT ' . max(1, min(100, $limit));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function hide(string $entityType, string $entityId): void
    {
        $stmt = $this->pdo->prepare("UPDATE sc_search_index SET status='hidden' WHERE entity_type=? AND entity_id=?");
        $stmt->execute([$entityType, $entityId]);
        if ($stmt->rowCount() === 0) { throw new RuntimeException('索引不存在'); }
    }

    public function count(string $entityType = ''): int
    {
        if ($entityType === '') { return (int) $this->pdo->query("SELECT COUNT(*) FROM sc_search_index WHERE status='active'")->fetchColumn(); }
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM sc_search_index WHERE status='active' AND entity_type=?");
        $stmt->execute([$entityType]);
        return (int) $stmt->fetchColumn();
    }
}
