<?php
declare(strict_types=1);

/** 店铺运营：资料、公告、精选、指标与公开店铺数据。所有写操作需 store 归属校验。 */
final class StoreManagementService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string,mixed>|null */
    public function find(int $storeId): ?array
    {
        if ($storeId < 1) { return null; }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT s.*, mp.merchant_code, mp.contact_name, mp.phone, mp.email, mp.address, mp.banner AS profile_banner,
                        mp.description AS profile_description, mc.score, mc.grade, mc.review_count, mc.avg_rating,
                        ss.banner, ss.tagline, ss.announcement, ss.service_tags, ss.shipping_policy,
                        ss.after_sales_policy, ss.min_order_qty, ss.response_hours, ss.vacation_mode,
                        ss.vacation_note, ss.vacation_until, ss.low_stock_threshold,
                        ss.service_hours, ss.service_phone
                 FROM store s
                 LEFT JOIN merchant_profile mp ON mp.store_id = s.id
                 LEFT JOIN merchant_credit mc ON mc.store_id = s.id
                 LEFT JOIN sc_store_setting ss ON ss.store_id = s.id
                 WHERE s.id = ? LIMIT 1'
            );
            $stmt->execute([$storeId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string,mixed> */
    public function dashboard(int $storeId): array
    {
        $out = ['listed' => 0, 'pending' => 0, 'rejected' => 0, 'draft' => 0, 'orders' => 0, 'pending_orders' => 0, 'reviews' => 0];
        if ($storeId < 1) { return $out; }
        try {
            $stmt = $this->pdo->prepare('SELECT status, COUNT(*) AS c FROM listing WHERE store_id=? AND deleted_at IS NULL GROUP BY status');
            $stmt->execute([$storeId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $key = (string) ($r['status'] ?? '');
                if (array_key_exists($key, $out)) { $out[$key] = (int) $r['c']; }
            }
            $store = $this->pdo->prepare('SELECT org_id FROM store WHERE id=? LIMIT 1');
            $store->execute([$storeId]);
            $orgId = (int) ($store->fetchColumn() ?: 0);
            if ($orgId > 0) {
                $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM sales_order WHERE seller_org_id=?');
                $stmt->execute([$orgId]);
                $out['orders'] = (int) ($stmt->fetchColumn() ?: 0);
                $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM sales_order WHERE seller_org_id=? AND status IN ('pending','confirmed','paid','shipped')");
                $stmt->execute([$orgId]);
                $out['pending_orders'] = (int) ($stmt->fetchColumn() ?: 0);
            }
        } catch (Throwable) {}
        return $out;
    }

    /** @return array<int,array<string,mixed>> 最近订单（店铺 org 维度）。 */
    public function recentOrders(int $storeId, int $limit = 8): array
    {
        if ($storeId < 1) { return []; }
        try {
            $stmt = $this->pdo->prepare('SELECT org_id FROM store WHERE id=? LIMIT 1');
            $stmt->execute([$storeId]);
            $orgId = (int) ($stmt->fetchColumn() ?: 0);
            if ($orgId < 1) { return []; }
            $limit = max(1, min(30, $limit));
            $stmt = $this->pdo->prepare(
                'SELECT order_no,status,total,paid_amount,currency,created_at
                 FROM sales_order WHERE seller_org_id=? ORDER BY id DESC LIMIT ' . $limit
            );
            $stmt->execute([$orgId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed> 店铺订单汇总。 */
    public function orderSummary(int $storeId): array
    {
        $out = ['total' => 0, 'gmv' => 0.0, 'paid' => 0.0, 'by_status' => []];
        if ($storeId < 1) { return $out; }
        try {
            $stmt = $this->pdo->prepare('SELECT org_id FROM store WHERE id=? LIMIT 1');
            $stmt->execute([$storeId]);
            $orgId = (int) ($stmt->fetchColumn() ?: 0);
            if ($orgId < 1) { return $out; }
            $stmt = $this->pdo->prepare('SELECT status,COUNT(*) AS c,COALESCE(SUM(total),0) AS amount,COALESCE(SUM(paid_amount),0) AS paid FROM sales_order WHERE seller_org_id=? GROUP BY status');
            $stmt->execute([$orgId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $status = (string) ($r['status'] ?? 'unknown');
                $out['by_status'][$status] = (int) ($r['c'] ?? 0);
                $out['total'] += (int) ($r['c'] ?? 0);
                $out['gmv'] += (float) ($r['amount'] ?? 0);
                $out['paid'] += (float) ($r['paid'] ?? 0);
            }
        } catch (Throwable) {}
        return $out;
    }

    /** @return array<int,array<string,mixed>> 店铺订单，可按状态筛选。 */
    public function orders(int $storeId, string $status = '', int $limit = 50): array
    {
        if ($storeId < 1) { return []; }
        $allowed = ['pending_payment', 'paid', 'confirmed', 'shipped', 'received', 'completed', 'cancelled', 'refunded'];
        try {
            $stmt = $this->pdo->prepare('SELECT org_id FROM store WHERE id=? LIMIT 1');
            $stmt->execute([$storeId]);
            $orgId = (int) ($stmt->fetchColumn() ?: 0);
            if ($orgId < 1) { return []; }
            $limit = max(1, min(100, $limit));
            if (in_array($status, $allowed, true)) {
                $stmt = $this->pdo->prepare('SELECT order_no,status,total,paid_amount,currency,created_at,completed_at FROM sales_order WHERE seller_org_id=? AND status=? ORDER BY id DESC LIMIT ' . $limit);
                $stmt->execute([$orgId, $status]);
            } else {
                $stmt = $this->pdo->prepare('SELECT order_no,status,total,paid_amount,currency,created_at,completed_at FROM sales_order WHERE seller_org_id=? ORDER BY id DESC LIMIT ' . $limit);
                $stmt->execute([$orgId]);
            }
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> 店铺采购活动。 */
    public function promotions(int $storeId, bool $activeOnly = false, int $limit = 20): array
    {
        try {
            $limit = max(1, min(50, $limit));
            $where = $activeOnly
                ? "AND status='active' AND (start_at IS NULL OR start_at<=CURRENT_TIMESTAMP) AND (end_at IS NULL OR end_at>=CURRENT_TIMESTAMP)"
                : '';
            $stmt = $this->pdo->prepare('SELECT id,title,type,description,benefit,threshold_qty,start_at,end_at,status,created_at FROM sc_store_promotion WHERE store_id=? ' . $where . ' ORDER BY id DESC LIMIT ' . $limit);
            $stmt->execute([$storeId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    public function savePromotion(int $storeId, array $input, int $userId): int
    {
        $title = trim((string) ($input['title'] ?? ''));
        $type = (string) ($input['type'] ?? 'bulk');
        $description = trim((string) ($input['description'] ?? ''));
        $benefit = trim((string) ($input['benefit'] ?? ''));
        $threshold = max(0, min(1000000, (int) ($input['threshold_qty'] ?? 0)));
        $start = trim((string) ($input['start_at'] ?? ''));
        $end = trim((string) ($input['end_at'] ?? ''));
        $allowed = ['sample', 'bulk', 'quote', 'shipping'];
        if ($title === '' || mb_strlen($title) > 160) { throw new InvalidArgumentException('活动标题不能为空且不超过 160 字'); }
        if (!in_array($type, $allowed, true)) { throw new InvalidArgumentException('活动类型不合法'); }
        if (mb_strlen($description) > 500 || mb_strlen($benefit) > 160) { throw new InvalidArgumentException('活动内容超出长度限制'); }
        foreach ([$start, $end] as $date) {
            if ($date !== '' && strtotime($date) === false) { throw new InvalidArgumentException('活动时间格式不合法'); }
        }
        if ($start !== '' && $end !== '' && strtotime($end) < strtotime($start)) { throw new InvalidArgumentException('结束时间不能早于开始时间'); }
        $stmt = $this->pdo->prepare(
            'INSERT INTO sc_store_promotion (store_id,title,type,description,benefit,threshold_qty,start_at,end_at,status,created_by)
             VALUES (?,?,?,?,?,?,?,?,\'active\',?)'
        );
        $stmt->execute([$storeId, $title, $type, $description, $benefit, $threshold, $start !== '' ? $start : null, $end !== '' ? $end : null, $userId]);
        return (int) $this->pdo->lastInsertId();
    }

    public function setPromotionStatus(int $storeId, int $promotionId, string $status): bool
    {
        if (!in_array($status, ['active', 'paused', 'ended'], true)) { throw new InvalidArgumentException('活动状态不合法'); }
        $stmt = $this->pdo->prepare('UPDATE sc_store_promotion SET status=? WHERE id=? AND store_id=?');
        $stmt->execute([$status, $promotionId, $storeId]);
        return $stmt->rowCount() > 0;
    }

    /** @return array<string,string> */
    public static function promotionTypes(): array
    {
        return ['sample' => '样品支持', 'bulk' => '批量优惠', 'quote' => '快速报价', 'shipping' => '发货保障'];
    }

    /** @return array<int,array<string,mixed>> 店铺成员。 */
    public function staff(int $storeId): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT s.id,s.user_id,s.role,s.status,s.created_at,u.display_name,u.email,u.phone
                 FROM sc_store_staff s JOIN `user` u ON u.id=s.user_id
                 WHERE s.store_id=? ORDER BY FIELD(s.role,\'owner\',\'manager\',\'operator\',\'viewer\'), s.id ASC'
            );
            $stmt->execute([$storeId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** 按账号（邮箱/手机）添加店铺成员。 */
    public function addStaff(int $storeId, string $account, string $role): int
    {
        $account = trim($account);
        if (!in_array($role, ['manager', 'operator', 'viewer'], true)) { throw new InvalidArgumentException('成员角色不合法'); }
        if ($account === '') { throw new InvalidArgumentException('请输入成员邮箱或手机号'); }
        $stmt = $this->pdo->prepare('SELECT id,status FROM `user` WHERE (email=? OR phone=?) AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$account, $account]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($user) || (string) ($user['status'] ?? '') !== 'active') { throw new InvalidArgumentException('未找到可用的平台账号'); }
        $userId = (int) $user['id'];
        $stmt = $this->pdo->prepare('INSERT INTO sc_store_staff (store_id,user_id,role,status) VALUES (?,?,?,\'active\') ON DUPLICATE KEY UPDATE role=VALUES(role),status=\'active\'');
        $stmt->execute([$storeId, $userId, $role]);
        return $userId;
    }

    public function setStaffRole(int $storeId, int $staffId, string $role): bool
    {
        if (!in_array($role, ['manager', 'operator', 'viewer'], true)) { throw new InvalidArgumentException('成员角色不合法'); }
        $stmt = $this->pdo->prepare('UPDATE sc_store_staff SET role=? WHERE id=? AND store_id=?');
        $stmt->execute([$role, $staffId, $storeId]);
        return $stmt->rowCount() > 0;
    }

    public function setStaffStatus(int $storeId, int $staffId, string $status): bool
    {
        if (!in_array($status, ['active', 'disabled'], true)) { throw new InvalidArgumentException('成员状态不合法'); }
        $stmt = $this->pdo->prepare('UPDATE sc_store_staff SET status=? WHERE id=? AND store_id=?');
        $stmt->execute([$status, $staffId, $storeId]);
        return $stmt->rowCount() > 0;
    }

    /** @return array<string,mixed> 店铺履约汇总。 */
    public function fulfillmentSummary(int $storeId): array
    {
        $out = ['shipments' => 0, 'in_transit' => 0, 'delivered' => 0, 'pending' => 0, 'by_status' => []];
        if ($storeId < 1) { return $out; }
        try {
            $stmt = $this->pdo->prepare('SELECT org_id FROM store WHERE id=? LIMIT 1');
            $stmt->execute([$storeId]);
            $orgId = (int) ($stmt->fetchColumn() ?: 0);
            if ($orgId < 1) { return $out; }
            $stmt = $this->pdo->prepare(
                'SELECT sh.status,COUNT(*) AS c FROM shipment sh JOIN sales_order o ON o.id=sh.order_id WHERE o.seller_org_id=? GROUP BY sh.status'
            );
            $stmt->execute([$orgId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $status = (string) ($r['status'] ?? 'unknown');
                $count = (int) ($r['c'] ?? 0);
                $out['by_status'][$status] = $count;
                $out['shipments'] += $count;
                if (in_array($status, ['shipped', 'in_transit', 'picked_up', 'out_for_delivery'], true)) { $out['in_transit'] += $count; }
                if (in_array($status, ['delivered', 'signed'], true)) { $out['delivered'] += $count; }
                if (in_array($status, ['pending', 'created'], true)) { $out['pending'] += $count; }
            }
        } catch (Throwable) {}
        return $out;
    }

    /** @return array<int,array<string,mixed>> 店铺物流单。 */
    public function shipments(int $storeId, int $limit = 50): array
    {
        if ($storeId < 1) { return []; }
        try {
            $stmt = $this->pdo->prepare('SELECT org_id FROM store WHERE id=? LIMIT 1');
            $stmt->execute([$storeId]);
            $orgId = (int) ($stmt->fetchColumn() ?: 0);
            if ($orgId < 1) { return []; }
            $limit = max(1, min(100, $limit));
            $stmt = $this->pdo->prepare(
                'SELECT o.order_no,sh.shipment_no,sh.carrier,sh.tracking_no,sh.status,sh.shipped_at,sh.delivered_at
                 FROM shipment sh JOIN sales_order o ON o.id=sh.order_id
                 WHERE o.seller_org_id=? ORDER BY sh.id DESC LIMIT ' . $limit
            );
            $stmt->execute([$orgId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed> 店铺关注状态。 */
    public function followState(int $storeId, int $userId): array
    {
        $out = ['count' => 0, 'following' => false];
        if ($storeId < 1) { return $out; }
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM sc_store_follow WHERE store_id=? AND status='active'");
            $stmt->execute([$storeId]);
            $out['count'] = (int) ($stmt->fetchColumn() ?: 0);
            if ($userId > 0) {
                $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM sc_store_follow WHERE store_id=? AND user_id=? AND status='active'");
                $stmt->execute([$storeId, $userId]);
                $out['following'] = (int) ($stmt->fetchColumn() ?: 0) > 0;
            }
        } catch (Throwable) {}
        return $out;
    }

    /** 关注/取消关注；只更新 status，不删除记录。 */
    public function toggleFollow(int $storeId, int $userId, bool $follow): array
    {
        if ($storeId < 1 || $userId < 1) { throw new InvalidArgumentException('关注参数不合法'); }
        $status = $follow ? 'active' : 'removed';
        $stmt = $this->pdo->prepare('INSERT INTO sc_store_follow (store_id,user_id,status) VALUES (?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status)');
        $stmt->execute([$storeId, $userId, $status]);
        return $this->followState($storeId, $userId);
    }

    /** @return array<string,mixed> 店铺售后汇总。 */
    public function afterSalesSummary(int $storeId): array
    {
        $out = ['total' => 0, 'open' => 0, 'refunded' => 0, 'amount' => 0.0, 'by_status' => []];
        $code = $this->sellerCode($storeId);
        if ($code === '') { return $out; }
        try {
            $stmt = $this->pdo->prepare('SELECT status,COUNT(*) AS c,COALESCE(SUM(amount),0) AS amount FROM sc_after_sales_case WHERE seller_code=? GROUP BY status');
            $stmt->execute([$code]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $status = (string) ($r['status'] ?? 'unknown');
                $count = (int) ($r['c'] ?? 0);
                $out['by_status'][$status] = $count;
                $out['total'] += $count;
                $out['amount'] += (float) ($r['amount'] ?? 0);
                if (in_array($status, ['pending', 'reviewing', 'approved'], true)) { $out['open'] += $count; }
                if ($status === 'refunded') { $out['refunded'] += $count; }
            }
        } catch (Throwable) {}
        return $out;
    }

    /** @return array<int,array<string,mixed>> 店铺售后工单。 */
    public function afterSales(int $storeId, string $status = '', int $limit = 50): array
    {
        $code = $this->sellerCode($storeId);
        if ($code === '') { return []; }
        $allowed = ['pending', 'reviewing', 'approved', 'rejected', 'refunded', 'closed', 'cancelled'];
        try {
            $limit = max(1, min(100, $limit));
            if (in_array($status, $allowed, true)) {
                $stmt = $this->pdo->prepare('SELECT case_no,order_no,type,reason,status,priority,amount,refund_amount,currency,created_at FROM sc_after_sales_case WHERE seller_code=? AND status=? ORDER BY id DESC LIMIT ' . $limit);
                $stmt->execute([$code, $status]);
            } else {
                $stmt = $this->pdo->prepare('SELECT case_no,order_no,type,reason,status,priority,amount,refund_amount,currency,created_at FROM sc_after_sales_case WHERE seller_code=? ORDER BY id DESC LIMIT ' . $limit);
                $stmt->execute([$code]);
            }
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return string 店铺 seller_code，用于售后/供应商维度。 */
    private function sellerCode(int $storeId): string
    {
        if ($storeId < 1) { return ''; }
        try {
            $stmt = $this->pdo->prepare('SELECT merchant_code FROM merchant_profile WHERE store_id=? LIMIT 1');
            $stmt->execute([$storeId]);
            $code = trim((string) ($stmt->fetchColumn() ?: ''));
            if ($code !== '') { return $code; }
            $stmt = $this->pdo->prepare('SELECT code FROM sc_supplier WHERE store_id=? LIMIT 1');
            $stmt->execute([$storeId]);
            return trim((string) ($stmt->fetchColumn() ?: ''));
        } catch (Throwable) {
            return '';
        }
    }

    /** @return array<int,array{date:string,label:string,count:int,amount:float}> 近 N 天订单趋势。 */
    public function orderTrend(int $storeId, int $days = 14): array
    {
        $days = max(7, min(30, $days));
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime('-' . $i . ' days'));
            $out[$date] = ['date' => $date, 'label' => date('m-d', strtotime($date)), 'count' => 0, 'amount' => 0.0];
        }
        if ($storeId < 1) { return array_values($out); }
        try {
            $stmt = $this->pdo->prepare('SELECT org_id FROM store WHERE id=? LIMIT 1');
            $stmt->execute([$storeId]);
            $orgId = (int) ($stmt->fetchColumn() ?: 0);
            if ($orgId < 1) { return array_values($out); }
            $stmt = $this->pdo->prepare(
                'SELECT DATE(created_at) AS d,COUNT(*) AS c,COALESCE(SUM(total),0) AS amount
                 FROM sales_order WHERE seller_org_id=? AND created_at >= DATE_SUB(CURDATE(), INTERVAL ' . ($days - 1) . ' DAY)
                 GROUP BY DATE(created_at) ORDER BY d ASC'
            );
            $stmt->execute([$orgId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $date = (string) ($row['d'] ?? '');
                if (isset($out[$date])) {
                    $out[$date]['count'] = (int) ($row['c'] ?? 0);
                    $out[$date]['amount'] = (float) ($row['amount'] ?? 0);
                }
            }
        } catch (Throwable) {}
        return array_values($out);
    }

    /** @return array<int,array<string,mixed>> 店铺库存列表。 */
    public function inventory(int $storeId, int $limit = 100): array
    {
        try {
            $limit = max(1, min(200, $limit));
            $stmt = $this->pdo->prepare(
                'SELECT l.id,l.title,l.price,l.quantity,l.status,l.grade,m.part_number,m.name AS material_name
                 FROM listing l LEFT JOIN material m ON m.id=l.material_id
                 WHERE l.store_id=? AND l.deleted_at IS NULL AND l.status IN (\'listed\',\'paused\',\'sold_out\')
                 ORDER BY CASE WHEN l.quantity<=0 THEN 0 WHEN l.quantity<10 THEN 1 ELSE 2 END, l.id DESC LIMIT ' . $limit
            );
            $stmt->execute([$storeId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    public function updateStock(int $storeId, int $listingId, int $quantity): bool
    {
        $quantity = max(0, min(100000000, $quantity));
        $stmt = $this->pdo->prepare('SELECT id FROM listing WHERE id=? AND store_id=? AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$listingId, $storeId]);
        if ((int) ($stmt->fetchColumn() ?: 0) < 1) { throw new InvalidArgumentException('只能修改本店物料库存'); }
        $stmt = $this->pdo->prepare('UPDATE listing SET quantity=?,updated_at=CURRENT_TIMESTAMP(3) WHERE id=? AND store_id=?');
        $stmt->execute([$quantity, $listingId, $storeId]);
        return $stmt->rowCount() > 0;
    }

    public function setListingPrice(int $storeId, int $listingId, float $price): bool
    {
        if ($price <= 0 || $price > 1000000000) { throw new InvalidArgumentException('价格必须大于 0 且不超过 10 亿'); }
        $stmt = $this->pdo->prepare('SELECT status,price_mode FROM listing WHERE id=? AND store_id=? AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$listingId, $storeId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { throw new InvalidArgumentException('物料不存在或不属于本店'); }
        if ((string) ($row['price_mode'] ?? '') !== 'fixed') { throw new InvalidArgumentException('阶梯价物料请到提报编辑中修改'); }
        if (!in_array((string) ($row['status'] ?? ''), ['listed', 'paused'], true)) { throw new InvalidArgumentException('当前状态不允许修改价格'); }
        $stmt = $this->pdo->prepare('UPDATE listing SET price=?,updated_at=CURRENT_TIMESTAMP(3) WHERE id=? AND store_id=?');
        $stmt->execute([$price, $listingId, $storeId]);
        return $stmt->rowCount() > 0;
    }

    public function setListingVisibility(int $storeId, int $listingId, string $status): bool
    {
        if (!in_array($status, ['listed', 'paused'], true)) { throw new InvalidArgumentException('只允许上架或暂停状态'); }
        $stmt = $this->pdo->prepare('SELECT id,status,expires_at FROM listing WHERE id=? AND store_id=? AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$listingId, $storeId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) { throw new InvalidArgumentException('物料不存在或不属于本店'); }
        $current = (string) ($row['status'] ?? '');
        if (!in_array($current, ['listed', 'paused'], true)) { throw new InvalidArgumentException('当前状态不允许上下架'); }
        if ($status === 'listed' && !empty($row['expires_at']) && strtotime((string) $row['expires_at']) <= time()) {
            throw new InvalidArgumentException('物料已过有效期，请重新提报');
        }
        $stmt = $this->pdo->prepare('UPDATE listing SET status=?,updated_at=CURRENT_TIMESTAMP(3) WHERE id=? AND store_id=?');
        $stmt->execute([$status, $listingId, $storeId]);
        return $stmt->rowCount() > 0;
    }

    /** @return array<int,array<string,mixed>> 当前买家关注的店铺。 */
    public function followedStores(int $userId, int $limit = 50): array
    {
        if ($userId < 1) { return []; }
        try {
            $limit = max(1, min(100, $limit));
            $stmt = $this->pdo->prepare(
                'SELECT s.id,s.name,s.slug,s.logo,s.rating,s.rating_count,mc.grade,mc.score
                 FROM sc_store_follow f JOIN store s ON s.id=f.store_id
                 LEFT JOIN merchant_credit mc ON mc.store_id=s.id
                 WHERE f.user_id=? AND f.status=\'active\' AND s.status=\'active\'
                 ORDER BY f.updated_at DESC, f.id DESC LIMIT ' . $limit
            );
            $stmt->execute([$userId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** 批量暂停/恢复；逐条校验归属与有效期，返回处理结果。 */
    public function setListingVisibilityBatch(int $storeId, array $listingIds, string $status): array
    {
        if (!in_array($status, ['listed', 'paused'], true)) { throw new InvalidArgumentException('只允许上架或暂停状态'); }
        $ids = array_values(array_unique(array_filter(array_map('intval', $listingIds), static fn (int $id): bool => $id > 0)));
        if ($ids === [] || count($ids) > 100) { throw new InvalidArgumentException('请选择 1–100 个物料'); }
        $updated = 0;
        $skipped = [];
        $this->pdo->beginTransaction();
        try {
            $find = $this->pdo->prepare('SELECT id,status,expires_at FROM listing WHERE id=? AND store_id=? AND deleted_at IS NULL LIMIT 1');
            $update = $this->pdo->prepare('UPDATE listing SET status=?,updated_at=CURRENT_TIMESTAMP(3) WHERE id=? AND store_id=?');
            foreach ($ids as $id) {
                $find->execute([$id, $storeId]);
                $row = $find->fetch(PDO::FETCH_ASSOC);
                if (!is_array($row)) { $skipped[] = $id; continue; }
                $current = (string) ($row['status'] ?? '');
                if (!in_array($current, ['listed', 'paused'], true)) { $skipped[] = $id; continue; }
                if ($status === 'listed' && !empty($row['expires_at']) && strtotime((string) $row['expires_at']) <= time()) { $skipped[] = $id; continue; }
                $update->execute([$status, $id, $storeId]);
                $updated++;
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
        return ['updated' => $updated, 'skipped' => $skipped];
    }

    /** @return array<string,mixed>|null */
    public function announcement(int $storeId, int $announcementId): ?array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT id,title,body,status,published_at FROM sc_store_announcement WHERE id=? AND store_id=? LIMIT 1');
            $stmt->execute([$announcementId, $storeId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function updateAnnouncement(int $storeId, int $announcementId, string $title, string $body): bool
    {
        $title = trim($title);
        $body = trim($body);
        if ($title === '' || mb_strlen($title) > 160 || mb_strlen($body) > 1000) { throw new InvalidArgumentException('公告标题不能为空且不超过 160 字，正文不超过 1000 字'); }
        $stmt = $this->pdo->prepare('UPDATE sc_store_announcement SET title=?,body=? WHERE id=? AND store_id=?');
        $stmt->execute([$title, $body, $announcementId, $storeId]);
        return $stmt->rowCount() > 0;
    }

    public function setAnnouncementStatus(int $storeId, int $announcementId, string $status): bool
    {
        if (!in_array($status, ['active', 'hidden'], true)) { throw new InvalidArgumentException('公告状态不合法'); }
        $stmt = $this->pdo->prepare('UPDATE sc_store_announcement SET status=? WHERE id=? AND store_id=?');
        $stmt->execute([$status, $announcementId, $storeId]);
        return $stmt->rowCount() > 0;
    }

    /** @return array<int,array{label:string,tone:string}> 店铺可信标签（由已有数据推导，不新增存储）。 */
    public function trustBadges(array $store): array
    {
        $badges = [];
        if (trim((string) ($store['merchant_code'] ?? '')) !== '') {
            $badges[] = ['label' => '认证', 'tone' => 'ok'];
        }
        $grade = strtoupper(trim((string) ($store['grade'] ?? '')));
        if (in_array($grade, ['AAA', 'AA', 'A'], true)) {
            $badges[] = ['label' => $grade, 'tone' => 'ok'];
        }
        $hours = (int) ($store['response_hours'] ?? 0);
        if ($hours > 0 && $hours <= 12) {
            $badges[] = ['label' => $hours . 'h', 'tone' => ''];
        }
        $rating = (float) ($store['rating'] ?? $store['avg_rating'] ?? 0);
        if ($rating >= 4.5 && (int) ($store['review_count'] ?? 0) >= 3) {
            $badges[] = ['label' => '★' . number_format($rating, 1), 'tone' => 'ok'];
        }
        return $badges;
    }

    /** @return array<int,array{id:int,name:string,count:int}> 店铺在售物料分类。 */
    public function categories(int $storeId): array
    {
        try {
            $stmt = $this->pdo->prepare(
                "SELECT l.category_id AS id,COALESCE(c.name,CONCAT('#',l.category_id)) AS name,COUNT(*) AS c
                 FROM listing l LEFT JOIN category c ON c.id=l.category_id
                 WHERE l.store_id=? AND l.status='listed' AND l.deleted_at IS NULL
                 GROUP BY l.category_id,c.name ORDER BY c ASC LIMIT 30"
            );
            $stmt->execute([$storeId]);
            return array_map(static fn (array $r): array => [
                'id' => (int) $r['id'],
                'name' => (string) $r['name'],
                'count' => (int) $r['c'],
            ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed> 店铺评价分布。 */
    public function reviewSummary(int $storeId): array
    {
        $out = ['total' => 0, 'average' => 0.0, 'distribution' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]];
        if ($storeId < 1) { return $out; }
        try {
            $stmt = $this->pdo->prepare("SELECT rating,COUNT(*) AS c FROM material_review WHERE store_id=? AND status='visible' GROUP BY rating");
            $stmt->execute([$storeId]);
            $sum = 0;
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $rating = max(1, min(5, (int) ($row['rating'] ?? 0)));
                $count = (int) ($row['c'] ?? 0);
                $out['distribution'][$rating] = ($out['distribution'][$rating] ?? 0) + $count;
                $out['total'] += $count;
                $sum += $rating * $count;
            }
            $out['average'] = $out['total'] > 0 ? round($sum / $out['total'], 2) : 0.0;
        } catch (Throwable) {}
        return $out;
    }

    /** @return array<int,array<string,mixed>> 店铺可见评价。 */
    public function reviews(int $storeId, int $limit = 100): array
    {
        try {
            $limit = max(1, min(200, $limit));
            $stmt = $this->pdo->prepare(
                "SELECT r.id,r.author_name,r.rating,r.content,r.created_at,m.part_number,m.name AS material_name
                 FROM material_review r LEFT JOIN material m ON m.id=r.material_id
                 WHERE r.store_id=? AND r.status='visible' ORDER BY r.id DESC LIMIT " . $limit
            );
            $stmt->execute([$storeId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed> 店铺财务摘要（按 store.org_id 归集）。 */
    public function financeSummary(int $storeId): array
    {
        $empty = ['orders' => 0, 'gross' => 0.0, 'paid' => 0.0, 'refunds' => 0.0, 'completed' => 0, 'pending_orders' => 0, 'settle_gross' => 0.0, 'commission' => 0.0, 'service_fee' => 0.0, 'settle_refund' => 0.0, 'net' => 0.0, 'settled_paid' => 0.0, 'settle_pending' => 0.0];
        if ($storeId < 1) { return $empty; }
        try {
            $stmt = $this->pdo->prepare('SELECT org_id FROM store WHERE id=? LIMIT 1');
            $stmt->execute([$storeId]);
            $orgId = (int) ($stmt->fetchColumn() ?: 0);
            if ($orgId < 1) { return $empty; }
            return (new PdoFinanceRepository($this->pdo))->sellerSummary($orgId);
        } catch (Throwable) {
            return $empty;
        }
    }

    /** @return array<int,array<string,mixed>> 店铺物料表现（库存价值/评价）。 */
    public function topMaterials(int $storeId, int $limit = 8): array
    {
        try {
            $limit = max(1, min(20, $limit));
            $stmt = $this->pdo->prepare(
                "SELECT l.id,l.title,l.price,l.quantity,l.grade,m.part_number,
                    (SELECT COUNT(*) FROM material_review r WHERE r.listing_id=l.id AND r.status='visible') AS review_count,
                    (SELECT ROUND(AVG(r.rating),2) FROM material_review r WHERE r.listing_id=l.id AND r.status='visible') AS avg_rating
                 FROM listing l LEFT JOIN material m ON m.id=l.material_id
                 WHERE l.store_id=? AND l.status='listed' AND l.deleted_at IS NULL
                 ORDER BY (l.price * l.quantity) DESC LIMIT " . $limit
            );
            $stmt->execute([$storeId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed>|null 店铺 KYC 认证状态。 */
    public function kycStatus(int $storeId): ?array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT status,legal_name,reviewed_at,review_note FROM merchant_kyc WHERE store_id=? ORDER BY id DESC LIMIT 1');
            $stmt->execute([$storeId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string,mixed> */
    public function inventoryValue(int $storeId): array
    {
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) AS items,COALESCE(SUM(quantity),0) AS units,COALESCE(SUM(price*quantity),0) AS value FROM listing WHERE store_id=? AND status='listed' AND deleted_at IS NULL");
            $stmt->execute([$storeId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            return ['items' => (int) ($row['items'] ?? 0), 'units' => (int) ($row['units'] ?? 0), 'value' => (float) ($row['value'] ?? 0)];
        } catch (Throwable) {
            return ['items' => 0, 'units' => 0, 'value' => 0.0];
        }
    }

    /** @return int|null 店铺可联系的用户 ID（优先店主/卖家）。 */
    public function contactUserId(int $storeId): ?int
    {
        try {
            $stmt = $this->pdo->prepare(
                "SELECT om.user_id FROM store s JOIN org_member om ON om.org_id=s.org_id
                 WHERE s.id=? AND om.status='active' ORDER BY om.id LIMIT 1"
            );
            $stmt->execute([$storeId]);
            $uid = $stmt->fetchColumn();
            return $uid !== false ? (int) $uid : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<int,array{label:string,count:int,href:string}> 店铺待办聚合。 */
    public function actionItems(int $storeId): array
    {
        $items = [];
        $dash = $this->dashboard($storeId);
        if ((int) ($dash['pending'] ?? 0) > 0) { $items[] = ['label' => '待审核物料', 'count' => (int) $dash['pending'], 'href' => '/seller/store/listings']; }
        if ((int) ($dash['pending_orders'] ?? 0) > 0) { $items[] = ['label' => '待推进订单', 'count' => (int) $dash['pending_orders'], 'href' => '/seller/store/orders']; }
        $after = $this->afterSalesSummary($storeId);
        if ((int) ($after['open'] ?? 0) > 0) { $items[] = ['label' => '待处理售后', 'count' => (int) $after['open'], 'href' => '/seller/store/after-sales']; }
        $store = $this->find($storeId);
        $threshold = max(0, (int) ($store['low_stock_threshold'] ?? 10));
        $low = 0;
        foreach ($this->inventory($storeId, 200) as $item) {
            $qty = (int) ($item['quantity'] ?? 0);
            if ($qty > 0 && $qty < $threshold) { $low++; }
        }
        if ($low > 0) { $items[] = ['label' => '低库存物料', 'count' => $low, 'href' => '/seller/store/inventory']; }
        return $items;
    }

    /** @return array{badges:array<int,array{label:string,tone:string}>,tags:array<int,string>} */
    public function publicBadges(int $storeId): array
    {
        $store = $this->find($storeId);
        if ($store === null) { return ['badges' => [], 'tags' => []]; }
        return ['badges' => $this->trustBadges($store), 'tags' => $this->serviceTags($store)];
    }

    /** @return array<int,array<string,mixed>> 店铺动态时间线（订单/售后/物流/评价/公告/活动）。 */
    public function activityTimeline(int $storeId, int $limit = 20): array
    {
        $events = [];
        try {
            foreach ($this->orders($storeId, '', 20) as $order) {
                $events[] = ['at' => (string) ($order['created_at'] ?? ''), 'title' => '订单 ' . (string) ($order['order_no'] ?? '') . ' · ' . (string) ($order['status'] ?? ''), 'type' => '订单', 'tone' => (string) ($order['status'] ?? '') === 'completed' ? 'ok' : 'info', 'href' => '/orders/' . rawurlencode((string) ($order['order_no'] ?? '')), 'meta' => ['¥' . number_format((float) ($order['total'] ?? 0), 2)]];
            }
            foreach ($this->afterSales($storeId, '', 10) as $case) {
                $events[] = ['at' => (string) ($case['created_at'] ?? ''), 'title' => '售后 ' . (string) ($case['case_no'] ?? '') . ' · ' . (string) ($case['type'] ?? ''), 'type' => '售后', 'tone' => in_array((string) ($case['status'] ?? ''), ['refunded', 'closed'], true) ? 'ok' : 'warn', 'href' => '/buyer/after-sales?case_no=' . rawurlencode((string) ($case['case_no'] ?? '')), 'meta' => ['¥' . number_format((float) ($case['amount'] ?? 0), 2), (string) ($case['status'] ?? '')]];
            }
            foreach ($this->shipments($storeId, 10) as $shipment) {
                $at = (string) ($shipment['delivered_at'] ?? '') !== '' ? (string) $shipment['delivered_at'] : (string) ($shipment['shipped_at'] ?? '');
                $events[] = ['at' => $at, 'title' => '物流 ' . (string) ($shipment['shipment_no'] ?? '') . ' · ' . (string) ($shipment['status'] ?? ''), 'type' => '物流', 'tone' => in_array((string) ($shipment['status'] ?? ''), ['delivered', 'signed'], true) ? 'ok' : 'info', 'href' => '/orders/' . rawurlencode((string) ($shipment['order_no'] ?? '')), 'meta' => [(string) ($shipment['carrier'] ?? ''), (string) ($shipment['tracking_no'] ?? '')]];
            }
            foreach ($this->reviews($storeId, 10) as $review) {
                $events[] = ['at' => (string) ($review['created_at'] ?? ''), 'title' => '评价 · ★' . (int) ($review['rating'] ?? 0), 'description' => (string) ($review['content'] ?? ''), 'actor' => (string) ($review['author_name'] ?? ''), 'type' => '评价', 'tone' => (int) ($review['rating'] ?? 0) >= 4 ? 'ok' : 'warn'];
            }
            foreach ($this->announcements($storeId, 5) as $announcement) {
                $events[] = ['at' => (string) ($announcement['published_at'] ?? ''), 'title' => '公告 · ' . (string) ($announcement['title'] ?? ''), 'type' => '公告', 'tone' => (string) ($announcement['status'] ?? '') === 'active' ? 'info' : 'muted'];
            }
            foreach ($this->promotions($storeId, false, 5) as $promotion) {
                $events[] = ['at' => (string) ($promotion['created_at'] ?? ''), 'title' => '活动 · ' . (string) ($promotion['title'] ?? ''), 'type' => '活动', 'tone' => (string) ($promotion['status'] ?? '') === 'active' ? 'ok' : 'muted', 'meta' => [(string) ($promotion['benefit'] ?? '')]];
            }
        } catch (Throwable) {
            return [];
        }
        $events = array_values(array_filter($events, static fn (array $event): bool => (string) ($event['at'] ?? '') !== ''));
        usort($events, static fn (array $a, array $b): int => strtotime((string) $b['at']) <=> strtotime((string) $a['at']));
        return array_slice($events, 0, max(1, min(50, $limit)));
    }

    /** @return array<int,array<string,mixed>> */
    public function announcements(int $storeId, int $limit = 10): array    {
        try {
            $stmt = $this->pdo->prepare('SELECT id,title,body,status,published_at FROM sc_store_announcement WHERE store_id=? ORDER BY published_at DESC, id DESC LIMIT ' . max(1, min(50, $limit)));
            $stmt->execute([$storeId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function featured(int $storeId, int $limit = 12): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT f.id,f.sort,l.id AS listing_id,l.title,l.price,l.quantity,l.grade,l.material_id,m.part_number,m.name AS material_name
                 FROM sc_store_featured f JOIN listing l ON l.id=f.listing_id
                 LEFT JOIN material m ON m.id=l.material_id
                 WHERE f.store_id=? AND f.status=\'active\' AND l.status=\'listed\' AND l.deleted_at IS NULL
                 ORDER BY f.sort ASC, f.id ASC LIMIT ' . max(1, min(50, $limit))
            );
            $stmt->execute([$storeId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function listings(int $storeId, int $limit = 50): array
    {
        try {
            $stmt = $this->pdo->prepare(
                "SELECT l.id,l.title,l.price,l.price_mode,l.quantity,l.grade,l.status,m.part_number,m.name AS material_name
                 FROM listing l LEFT JOIN material m ON m.id=l.material_id
                 WHERE l.store_id=? AND l.deleted_at IS NULL AND l.status IN ('listed','pending_review','rejected','draft')
                 ORDER BY l.id DESC LIMIT " . max(1, min(100, $limit))
            );
            $stmt->execute([$storeId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    public function saveProfile(int $storeId, array $input, int $userId): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $logo = trim((string) ($input['logo'] ?? ''));
        $banner = trim((string) ($input['banner'] ?? ''));
        $tagline = trim((string) ($input['tagline'] ?? ''));
        $announcement = trim((string) ($input['announcement'] ?? ''));
        $serviceTags = trim((string) ($input['service_tags'] ?? ''));
        $shipping = trim((string) ($input['shipping_policy'] ?? ''));
        $afterSales = trim((string) ($input['after_sales_policy'] ?? ''));
        $minOrder = max(1, min(1000000, (int) ($input['min_order_qty'] ?? 1)));
        $responseHours = max(1, min(168, (int) ($input['response_hours'] ?? 24)));
        $vacationMode = isset($input['vacation_mode']) && (string) $input['vacation_mode'] === '1' ? 1 : 0;
        $vacationNote = trim((string) ($input['vacation_note'] ?? ''));
        $vacationUntil = trim((string) ($input['vacation_until'] ?? ''));
        $lowStockThreshold = max(0, min(100000, (int) ($input['low_stock_threshold'] ?? 10)));
        $serviceHours = trim((string) ($input['service_hours'] ?? ''));
        $servicePhone = trim((string) ($input['service_phone'] ?? ''));
        if (mb_strlen($serviceHours) > 120 || mb_strlen($servicePhone) > 32) { throw new InvalidArgumentException('服务时间/电话超出长度限制'); }
        if (mb_strlen($description) > 2000 || mb_strlen($announcement) > 500 || mb_strlen($tagline) > 160) { throw new InvalidArgumentException('店铺资料超出长度限制'); }
        if (mb_strlen($vacationNote) > 200) { throw new InvalidArgumentException('休假说明不超过 200 字'); }
        if ($vacationUntil !== '' && strtotime($vacationUntil) === false) { throw new InvalidArgumentException('休假结束日期格式不合法'); }
        if ($name === '' || mb_strlen($name) > 100) { throw new InvalidArgumentException('店铺名称不能为空且不超过 100 字'); }
        if ($logo !== '' && filter_var($logo, FILTER_VALIDATE_URL) === false && !str_starts_with($logo, '/')) { throw new InvalidArgumentException('Logo 需为 URL 或站内路径'); }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('UPDATE store SET name=?, description=?, logo=? WHERE id=?');
            $stmt->execute([$name, $description, $logo !== '' ? $logo : null, $storeId]);
            $check = $this->pdo->prepare('SELECT id FROM merchant_profile WHERE store_id=? LIMIT 1');
            $check->execute([$storeId]);
            if ((int) ($check->fetchColumn() ?: 0) > 0) {
                $stmt = $this->pdo->prepare('UPDATE merchant_profile SET banner=?, description=?, updated_at=CURRENT_TIMESTAMP(3) WHERE store_id=?');
                $stmt->execute([$banner !== '' ? $banner : null, $description, $storeId]);
            } else {
                $stmt = $this->pdo->prepare('INSERT INTO merchant_profile (store_id,merchant_code,description,banner,status) VALUES (?,?,?,?,\'active\')');
                $stmt->execute([$storeId, 'M' . $storeId, $description, $banner !== '' ? $banner : null]);
            }
            $stmt = $this->pdo->prepare(
                'INSERT INTO sc_store_setting (store_id,banner,tagline,announcement,service_tags,shipping_policy,after_sales_policy,min_order_qty,response_hours,vacation_mode,vacation_note,vacation_until,low_stock_threshold,service_hours,service_phone,updated_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE banner=VALUES(banner),tagline=VALUES(tagline),announcement=VALUES(announcement),
                   service_tags=VALUES(service_tags),shipping_policy=VALUES(shipping_policy),after_sales_policy=VALUES(after_sales_policy),
                   min_order_qty=VALUES(min_order_qty),response_hours=VALUES(response_hours),vacation_mode=VALUES(vacation_mode),
                   vacation_note=VALUES(vacation_note),vacation_until=VALUES(vacation_until),low_stock_threshold=VALUES(low_stock_threshold),
                   service_hours=VALUES(service_hours),service_phone=VALUES(service_phone),updated_by=VALUES(updated_by)'
            );
            $stmt->execute([$storeId, $banner, $tagline, $announcement, $serviceTags, $shipping, $afterSales, $minOrder, $responseHours, $vacationMode, $vacationNote, $vacationUntil !== '' ? $vacationUntil : null, $lowStockThreshold, $serviceHours, $servicePhone, $userId]);
            $this->pdo->commit();
            return ['ok' => true, 'message' => '店铺资料已保存'];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function addAnnouncement(int $storeId, string $title, string $body): int
    {
        $title = trim($title);
        $body = trim($body);
        if ($title === '' || mb_strlen($title) > 160 || mb_strlen($body) > 1000) { throw new InvalidArgumentException('公告标题不能为空且不超过 160 字，正文不超过 1000 字'); }
        $stmt = $this->pdo->prepare('INSERT INTO sc_store_announcement (store_id,title,body,status) VALUES (?,?,?,\'active\')');
        $stmt->execute([$storeId, $title, $body]);
        return (int) $this->pdo->lastInsertId();
    }

    public function setFeatured(int $storeId, int $listingId, int $sort = 0): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM listing WHERE id=? AND store_id=? AND status=\'listed\' AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$listingId, $storeId]);
        if ((int) ($stmt->fetchColumn() ?: 0) < 1) { throw new InvalidArgumentException('只能选择本店已上架物料'); }
        $stmt = $this->pdo->prepare('INSERT INTO sc_store_featured (store_id,listing_id,sort,status) VALUES (?,?,?,\'active\') ON DUPLICATE KEY UPDATE status=\'active\',sort=VALUES(sort)');
        $stmt->execute([$storeId, $listingId, max(0, min(999, $sort))]);
        return true;
    }

    public function hideFeatured(int $storeId, int $listingId): bool
    {
        $stmt = $this->pdo->prepare('UPDATE sc_store_featured SET status=\'hidden\' WHERE store_id=? AND listing_id=?');
        $stmt->execute([$storeId, $listingId]);
        return true;
    }

    /** @return array{score:int,missing:array<int,string>} */
    public function completeness(array $store): array
    {
        $checks = [
            '店铺名称' => trim((string) ($store['name'] ?? '')) !== '',
            '店铺简介' => trim((string) ($store['description'] ?? '')) !== '',
            'Logo' => trim((string) ($store['logo'] ?? '')) !== '',
            '店铺横幅' => trim((string) ($store['banner'] ?? $store['profile_banner'] ?? '')) !== '',
            '店铺公告' => trim((string) ($store['announcement'] ?? '')) !== '',
            '服务标签' => trim((string) ($store['service_tags'] ?? '')) !== '',
            '发货政策' => trim((string) ($store['shipping_policy'] ?? '')) !== '',
            '售后政策' => trim((string) ($store['after_sales_policy'] ?? '')) !== '',
        ];
        $missing = [];
        $done = 0;
        foreach ($checks as $label => $ok) { if ($ok) { $done++; } else { $missing[] = $label; } }
        return ['score' => (int) round($done * 100 / max(1, count($checks))), 'missing' => $missing];
    }

    /** @return array<int,string> */
    public function serviceTags(array $store): array
    {
        $raw = (string) ($store['service_tags'] ?? '');
        if ($raw === '') { return []; }
        return array_values(array_filter(array_map('trim', preg_split('/[,，\n]+/u', $raw) ?: []), static fn (string $v): bool => $v !== ''));
    }
}
