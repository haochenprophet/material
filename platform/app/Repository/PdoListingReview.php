<?php
declare(strict_types=1);

/**
 * 运营审核：pending_review → listed / rejected。
 * 每次审核写 listing_review + audit_log；只更新状态，不删除数据。
 */
final class PdoListingReview
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function pending(): array
    {
        $sql = 'SELECT l.id, l.material_id, l.title, l.price, l.quantity, l.created_at,
                       m.part_number
                FROM listing l
                JOIN material m ON m.id = l.material_id
                WHERE l.status = \'pending_review\' AND l.deleted_at IS NULL
                ORDER BY l.id DESC';
        return $this->pdo->query($sql)->fetchAll() ?: [];
    }

    public function approve(int $id, ?int $reviewerId = null, string $reason = ''): bool
    {
        return $this->decide($id, 'listed', 'approve', $reviewerId, $reason);
    }

    public function reject(int $id, ?int $reviewerId = null, string $reason = ''): bool
    {
        return $this->decide($id, 'rejected', 'reject', $reviewerId, $reason);
    }

    private function decide(int $id, string $status, string $action, ?int $reviewerId, string $reason): bool
    {
        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare(
                "UPDATE listing SET status=:status, published_at=CASE WHEN :status2='listed' THEN CURRENT_TIMESTAMP ELSE published_at END, updated_at=CURRENT_TIMESTAMP
                 WHERE id=:id AND status='pending_review'"
            );
            $stmt->execute(['status' => $status, 'status2' => $status, 'id' => $id]);
            if ($stmt->rowCount() === 0) {
                if ($ownTransaction) {
                    $this->pdo->rollBack();
                }
                return false;
            }
            $review = $this->pdo->prepare('INSERT INTO listing_review (listing_id, reviewer_id, action, reason) VALUES (:lid,:rid,:action,:reason)');
            $review->execute([
                'lid' => $id,
                'rid' => $reviewerId,
                'action' => $action,
                'reason' => $reason !== '' ? mb_substr($reason, 0, 500) : null,
            ]);
            $audit = $this->pdo->prepare('INSERT INTO audit_log (actor_id, actor_type, action, object_type, object_id, after_json, request_id) VALUES (:actor,:type,:action,\'listing\',:oid,:after,:req)');
            $audit->execute([
                'actor' => $reviewerId,
                'type' => $reviewerId === null ? 'system' : 'user',
                'action' => 'listing.' . $action,
                'oid' => (string) $id,
                'after' => json_encode(['status' => $status], JSON_UNESCAPED_UNICODE),
                'req' => defined('APP_REQUEST_ID') ? APP_REQUEST_ID : null,
            ]);
            if ($ownTransaction) {
                $this->pdo->commit();
            }
            $this->notifySeller($id, $status, $reason);
            SearchCacheInvalidator::search();
            return true;
        } catch (Throwable $e) {
            if ($ownTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function notifySeller(int $listingId, string $status, string $reason): void
    {
        try {
            $stmt = $this->pdo->prepare('SELECT l.title, u.email FROM listing l JOIN store s ON s.id=l.store_id JOIN org_member om ON om.org_id=s.org_id AND om.status=\'active\' JOIN user u ON u.id=om.user_id WHERE l.id=? LIMIT 1');
            $stmt->execute([$listingId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || trim((string) ($row['email'] ?? '')) === '') { return; }
            (new NotificationQueue($this->pdo))->enqueue('listing_reviewed', 'email', (string) $row['email'], [
                'listing_title' => (string) ($row['title'] ?? '物料'),
                'status' => $status === 'listed' ? '已通过并上架' : '已驳回',
                'reason' => $reason !== '' ? '原因：' . $reason : '',
                'link' => '/seller/listings',
            ], ['listing_id' => $listingId, 'status' => $status], 'listing-review:' . $listingId . ':' . $status);
        } catch (Throwable) { }
    }
}
