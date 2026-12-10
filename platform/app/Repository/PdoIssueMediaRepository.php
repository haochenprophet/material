<?php
declare(strict_types=1);

/** 问题多媒体描述仓储。只新增/读取，不物理删除。 */
final class PdoIssueMediaRepository
{
    public const TYPES = ['image', 'video', 'audio', 'file', 'link'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array{media_type?:string,storage_key?:string,external_url?:string,title?:string,mime?:string,size?:int,sha256?:string} $media */
    public function add(int $issueId, ?int $uploaderId, array $media, string $visibility = 'public', int $sortOrder = 0, string $scope = 'description', ?string $fieldKey = null, ?int $noteId = null): int
    {
        if ($issueId < 1) { throw new InvalidArgumentException('问题非法'); }
        $scope = in_array($scope, ['description', 'field', 'note'], true) ? $scope : 'description';
        $fieldKey = $scope === 'field' ? trim((string) $fieldKey) : null;
        if ($scope === 'field' && ($fieldKey === null || $fieldKey === '')) { throw new InvalidArgumentException('字段键必填'); }
        if ($fieldKey !== null && preg_match('/^[a-z][a-z0-9_]{1,48}$/', $fieldKey) !== 1) { throw new InvalidArgumentException('字段键非法'); }
        $noteId = $scope === 'note' ? max(0, (int) $noteId) : null;
        if ($scope === 'note' && $noteId < 1) { throw new InvalidArgumentException('备注非法'); }
        $type = (string) ($media['media_type'] ?? '');
        if (!in_array($type, self::TYPES, true)) { throw new InvalidArgumentException('媒体类型非法'); }
        $visibility = in_array($visibility, ['public', 'internal'], true) ? $visibility : 'public';
        $storageKey = trim((string) ($media['storage_key'] ?? ''));
        $external = trim((string) ($media['external_url'] ?? ''));
        if ($type === 'link') {
            if (preg_match('#^https?://#i', $external) !== 1 || filter_var($external, FILTER_VALIDATE_URL) === false) {
                throw new InvalidArgumentException('链接必须是 http(s) URL');
            }
            $storageKey = '';
        } else {
            if (preg_match('#^\d{4}/\d{2}/[a-f0-9]{24}\.[a-z0-9]{2,5}$#', $storageKey) !== 1) {
                throw new InvalidArgumentException('媒体存储键非法');
            }
            $external = '';
        }
        $title = trim((string) ($media['title'] ?? ''));
        if ($title === '') { $title = $type === 'link' ? (string) (parse_url($external, PHP_URL_HOST) ?: '链接') : '媒体'; }
        $stmt = $this->pdo->prepare('INSERT INTO sc_issue_media (issue_id,scope,field_key,note_id,uploader_user_id,media_type,storage_key,external_url,title,mime,size_bytes,sha256,visibility,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $issueId, $scope,
            $fieldKey !== '' ? $fieldKey : null,
            $noteId,
            $uploaderId, $type,
            $storageKey !== '' ? $storageKey : null,
            $external !== '' ? $external : null,
            mb_substr($title, 0, 255),
            mb_substr((string) ($media['mime'] ?? ''), 0, 120),
            max(0, (int) ($media['size'] ?? 0)),
            preg_match('/^[a-f0-9]{64}$/', strtolower((string) ($media['sha256'] ?? ''))) === 1 ? strtolower((string) $media['sha256']) : null,
            $visibility, max(0, $sortOrder),
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('UPDATE sc_issue SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$issueId]);
        return $id;
    }

    /** @return array<int,array<string,mixed>> */
    public function forIssue(int $issueId, bool $includeInternal = true, string $scope = 'description'): array
    {
        $sql = 'SELECT * FROM sc_issue_media WHERE issue_id=? AND scope=?' . ($includeInternal ? '' : " AND visibility='public'") . ' ORDER BY sort_order ASC, id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$issueId, in_array($scope, ['description', 'field', 'note'], true) ? $scope : 'description']);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function forField(int $issueId, string $fieldKey, bool $includeInternal = true): array
    {
        $sql = 'SELECT * FROM sc_issue_media WHERE issue_id=? AND scope=\'field\' AND field_key=?' . ($includeInternal ? '' : " AND visibility='public'") . ' ORDER BY sort_order ASC, id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$issueId, $fieldKey]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sc_issue_media WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function countForIssue(int $issueId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM sc_issue_media WHERE issue_id=?');
        $stmt->execute([$issueId]);
        return (int) $stmt->fetchColumn();
    }
}
