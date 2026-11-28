<?php
declare(strict_types=1);

/**
 * 文件关联对象授权：防止任意卖家把文件关联到他人物料/商品。
 * 只允许管理员，或对象所属店铺 org 的成员；其他对象类型暂不开放。
 */
final class FileLinkAccessPolicy
{
    public static function canAttach(PDO $pdo, int $userId, string $role, string $objectType, string $objectId): bool
    {
        $objectType = FileLinkPolicy::objectType($objectType);
        $objectId = trim($objectId);
        if ($objectId === '' || !ctype_digit($objectId)) { return false; }
        $id = (int) $objectId;
        if ($role === 'admin') { return self::exists($pdo, $objectType, $id); }
        if ($userId < 1) { return false; }
        if (!in_array($objectType, ['material', 'listing'], true)) { return false; }
        $sellerOrg = self::sellerOrg($pdo, $userId);
        if ($objectType === 'material') {
            try {
                $stmt = $pdo->prepare('SELECT 1 FROM material m LEFT JOIN listing l ON l.material_id=m.id AND l.deleted_at IS NULL LEFT JOIN store s ON s.id=l.store_id WHERE m.id=? AND m.deleted_at IS NULL AND (m.created_by=? OR (? IS NOT NULL AND s.org_id=?)) LIMIT 1');
                $stmt->execute([$id, $userId, $sellerOrg, $sellerOrg]);
                return (bool) $stmt->fetchColumn();
            } catch (Throwable) { return false; }
        }
        try {
            $stmt = $pdo->prepare('SELECT 1 FROM listing l JOIN store s ON s.id=l.store_id WHERE l.id=? AND l.deleted_at IS NULL AND s.org_id=? LIMIT 1');
            $stmt->execute([$id, $sellerOrg]);
            return (bool) $stmt->fetchColumn();
        } catch (Throwable) { return false; }
    }

    private static function exists(PDO $pdo, string $objectType, int $id): bool
    {
        $table = match ($objectType) {
            'material' => 'material',
            'listing' => 'listing',
            'order' => 'sales_order',
            'issue' => 'sc_issue',
            'enterprise' => 'sc_enterprise',
            'project' => 'project',
            default => null,
        };
        if ($table === null) { return false; }
        try {
            $stmt = $pdo->prepare('SELECT 1 FROM ' . $table . ' WHERE id=? LIMIT 1');
            $stmt->execute([$id]);
            return (bool) $stmt->fetchColumn();
        } catch (Throwable) { return false; }
    }

    private static function sellerOrg(PDO $pdo, int $userId): ?int
    {
        try {
            $stmt = $pdo->prepare("SELECT e.org_id FROM sc_enterprise_member m JOIN sc_enterprise e ON e.id=m.enterprise_id WHERE m.user_id=? AND m.status='active' AND e.org_id IS NOT NULL LIMIT 1");
            $stmt->execute([$userId]);
            $org = $stmt->fetchColumn();
            return $org !== false ? (int) $org : null;
        } catch (Throwable) { return null; }
    }
}
