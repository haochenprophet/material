<?php
declare(strict_types=1);

/** 把 BOM 上传结果持久化到 bom / bom_line，供 BOM 搜索引擎检索。只增不改。 */
final class BomPersistenceService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array{count:int,key:string,lines:array<int,array{mpn:string,qty:float,desc:string,line:int}>,delimiter?:string} $result */
    public function persist(array $result, string $filename, int $userId): int
    {
        $name = mb_substr(trim(preg_replace('/\.[a-z0-9]+$/i', '', $filename) ?? $filename), 0, 200);
        if ($name === '') { $name = 'BOM ' . date('Y-m-d H:i'); }
        $now = date('Y-m-d H:i:s');
        $project = $this->pdo->query('SELECT id FROM project ORDER BY id ASC LIMIT 1')->fetchColumn();
        if ($project === false) { throw new RuntimeException('没有可关联的项目，BOM 仅保留在本次会话'); }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("INSERT INTO bom (uuid,project_id,name,version,source_file,status,created_by,created_at,updated_at) VALUES (UUID(),?,?,?,?,'ready',?,?,?)")
                ->execute([(int) $project, $name, 'v' . date('YmdHis'), mb_substr((string) ($result['key'] ?? ''), 0, 500), $userId, $now, $now]);
            $bomId = (int) $this->pdo->lastInsertId();
            $stmt = $this->pdo->prepare("INSERT INTO bom_line (bom_id,line_no,part_number,brand_text,qty,uom_text,note,status,uuid,created_at,updated_at) VALUES (?,?,?,?,?,?,?, 'pending', UUID_TO_BIN(UUID(),1), ?, ?)");
            $lineNo = 0;
            foreach ((array) ($result['lines'] ?? []) as $line) {
                if (!is_array($line)) { continue; }
                $mpn = trim((string) ($line['mpn'] ?? ''));
                if ($mpn === '') { continue; }
                $lineNo++;
                $stmt->execute([$bomId, $lineNo, mb_substr($mpn, 0, 191), '', (float) ($line['qty'] ?? 0), 'pcs', mb_substr((string) ($line['desc'] ?? ''), 0, 500), $now, $now]);
            }
            if ($lineNo === 0) { throw new RuntimeException('没有可持久化的 BOM 行'); }
            $this->pdo->commit();
            return $bomId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }
}
