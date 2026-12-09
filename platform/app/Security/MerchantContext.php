<?php
declare(strict_types=1);

/**
 * 卖家店铺上下文：DB 用户按 org_member→store 解析；店铺成员按 sc_store_staff 解析；
 * demo seller 固定测试店 6。支持多店会话切换，但只允许访问被授权的店铺。
 */
final class MerchantContext
{
    public const DEMO_SELLER_STORE = 6;

    /** @return array<int,array{id:int,name:string,slug:string}> 当前账号可访问的店铺。 */
    public static function stores(): array
    {
        $userId = Auth::id();
        $rows = [];
        if (Auth::role() === 'seller' && $userId !== null && $userId > 0 && Database::configured()) {
            try {
                $stmt = Database::pdo()->prepare(
                    "SELECT s.id,s.name,s.slug FROM org_member om
                     JOIN store s ON s.org_id = om.org_id
                     WHERE om.user_id=? AND om.status='active' AND s.status='active'
                     ORDER BY s.id"
                );
                $stmt->execute([$userId]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable) {
                $rows = [];
            }
        }
        if ($rows === [] && Auth::role() !== 'seller' && $userId !== null && $userId > 0 && Database::configured()) {
            try {
                $stmt = Database::pdo()->prepare(
                    "SELECT s.id,s.name,s.slug FROM sc_store_staff st JOIN store s ON s.id=st.store_id
                     WHERE st.user_id=? AND st.status='active' AND s.status='active'
                     ORDER BY st.id"
                );
                $stmt->execute([$userId]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable) {
                $rows = [];
            }
        }
        if ($rows === [] && Auth::role() === 'seller') {
            $u = Auth::user();
            if ($u !== null && (string) ($u['account'] ?? '') === 'seller@demo') {
                $rows = [['id' => self::DEMO_SELLER_STORE, 'name' => '演示店铺', 'slug' => 'hqb-industrial']];
            }
        }
        return array_values(array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) ($r['name'] ?? ''),
            'slug' => (string) ($r['slug'] ?? ''),
        ], $rows));
    }

    /** @return array<int,int> */
    public static function accessibleStoreIds(): array
    {
        return array_map(static fn (array $s): int => (int) $s['id'], self::stores());
    }

    public static function storeId(): ?int
    {
        $stores = self::stores();
        if ($stores === []) { return null; }
        $active = isset($_SESSION['active_store_id']) ? (int) $_SESSION['active_store_id'] : 0;
        foreach ($stores as $store) {
            if ($active > 0 && (int) $store['id'] === $active) { return $active; }
        }
        return (int) $stores[0]['id'];
    }

    public static function isAdmin(): bool
    {
        return Auth::can('admin.view');
    }

    /** @return string|null 当前店铺角色：owner/manager/operator/viewer/admin。 */
    public static function storeRole(): ?string
    {
        $storeId = self::storeId();
        if ($storeId === null) { return null; }
        if (self::isAdmin()) { return 'admin'; }
        if (Auth::role() === 'seller') { return 'owner'; }
        $userId = Auth::id();
        if ($userId === null || $userId < 1 || !Database::configured()) { return null; }
        try {
            $stmt = Database::pdo()->prepare("SELECT role FROM sc_store_staff WHERE store_id=? AND user_id=? AND status='active' LIMIT 1");
            $stmt->execute([$storeId, $userId]);
            $role = $stmt->fetchColumn();
            return $role !== false ? (string) $role : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** 只读成员不能执行店铺写操作。 */
    public static function canWriteStore(): bool
    {
        return in_array(self::storeRole(), ['owner', 'manager', 'operator', 'admin'], true);
    }

    public static function canAccessStore(int $storeId): bool
    {
        return self::isAdmin() || ($storeId > 0 && in_array($storeId, self::accessibleStoreIds(), true));
    }
}
