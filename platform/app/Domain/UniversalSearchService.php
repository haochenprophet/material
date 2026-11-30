<?php
declare(strict_types=1);

/**
 * 全站统一搜索注册表：物料 + 需求 + 供应商 + 企业 + 项目 + 文件 + 问题。
 * 每个 scope 独立查询、独立限额、独立错误；全局模式按 scope 合并。
 */
final class UniversalSearchService
{
    /** @return array<string,array{label:string,icon:string}> */
    public static function scopes(): array
    {
        return [
            'materials' => ['label' => '物料', 'icon' => 'search'],
            'demands' => ['label' => '需求', 'icon' => 'list'],
            'suppliers' => ['label' => '供应商', 'icon' => 'box'],
            'enterprises' => ['label' => '企业', 'icon' => 'user'],
            'projects' => ['label' => '项目', 'icon' => 'file'],
            'files' => ['label' => '文件', 'icon' => 'file'],
            'issues' => ['label' => '问题', 'icon' => 'alert'],
        ];
    }

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{scope:string,label:string,query:string,items:array<int,array<string,mixed>>,total:int,error:?string} */
    public function search(string $q, string $scope = 'all', ?array $viewer = null, int $limit = 20): array
    {
        $q = trim($q);
        $scope = array_key_exists($scope, self::scopes()) ? $scope : 'all';
        $limit = max(1, min(50, $limit));
        if ($q === '') {
            return ['scope' => $scope, 'label' => $scope === 'all' ? '全站' : (self::scopes()[$scope]['label'] ?? $scope), 'query' => $q, 'items' => [], 'total' => 0, 'error' => null];
        }
        if ($scope !== 'all') {
            $label = (string) (self::scopes()[$scope]['label'] ?? $scope);
            try {
                $items = $this->scopeItems($scope, $q, $viewer, $limit);
                return ['scope' => $scope, 'label' => $label, 'query' => $q, 'items' => $items, 'total' => count($items), 'error' => null];
            } catch (Throwable $e) {
                return ['scope' => $scope, 'label' => $label, 'query' => $q, 'items' => [], 'total' => 0, 'error' => UserError::message($e, '搜索暂不可用')];
            }
        }
        $items = [];
        $errors = [];
        foreach (array_keys(self::scopes()) as $key) {
            try {
                foreach ($this->scopeItems($key, $q, $viewer, 5) as $item) { $items[] = $item; }
            } catch (Throwable $e) {
                $errors[] = UserError::message($e, '搜索暂不可用');
            }
        }
        return ['scope' => 'all', 'label' => '全站', 'query' => $q, 'items' => $items, 'total' => count($items), 'error' => $errors !== [] ? implode('；', array_unique($errors)) : null];
    }

    /** @return array<int,array<string,mixed>> */
    private function scopeItems(string $scope, string $q, ?array $viewer, int $limit): array
    {
        return match ($scope) {
            'materials' => $this->materials($q, $limit),
            'demands' => $this->demands($q, $viewer, $limit),
            'suppliers' => $this->suppliers($q, $limit),
            'enterprises' => $this->enterprises($q, $limit),
            'projects' => $this->projects($q, $viewer, $limit),
            'files' => $this->files($q, $viewer, $limit),
            'issues' => $this->issues($q, $viewer, $limit),
            default => [],
        };
    }

    /** @return array<string,mixed> */
    private function item(string $scope, string $id, string $title, string $subtitle, string $url, string $badge = '', array $meta = []): array
    {
        return ['scope' => $scope, 'type' => $scope, 'id' => $id, 'title' => $title, 'subtitle' => $subtitle, 'url' => $url, 'badge' => $badge, 'meta' => $meta];
    }

    private function like(string $q): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    }

    /** @return array<int,array<string,mixed>> */
    private function materials(string $q, int $limit): array
    {
        $res = (new PdoSearchRepository($this->pdo))->search($q, ['type' => 'all', 'limit' => $limit]);
        $out = [];
        foreach ((array) ($res['items'] ?? []) as $row) {
            if (!is_array($row)) { continue; }
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') { continue; }
            $source = (string) ($row['source'] ?? 'material');
            $out[] = $this->item('materials', (string) ($row['id'] ?? ''), $title, trim((string) ($row['snippet'] ?? '')), (string) ($row['url'] ?? '/search?q=' . rawurlencode($q)), $source === 'legacy' ? '旧库' : ($source === 'enterprise' ? '企业' : '物料'), ['source' => $source]);
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function demands(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        $admin = (string) ($viewer['role'] ?? '') === 'admin';
        $like = $this->like($q);
        $sql = "SELECT r.rfq_no,r.title,r.status,r.deadline,p.buyer_id,p.buyer_name,p.review_status
                FROM sc_rfq r LEFT JOIN sc_demand_profile p ON p.rfq_no=r.rfq_no
                WHERE (r.title LIKE ? OR r.rfq_no LIKE ? OR r.requirement_no LIKE ? OR p.buyer_name LIKE ?)
                AND (p.review_status='approved' OR p.buyer_id=" . $uid . " OR " . ($admin ? '1' : '0') . ")
                ORDER BY r.id DESC LIMIT " . $limit;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$like, $like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rfqNo = (string) ($row['rfq_no'] ?? '');
            $review = (string) ($row['review_status'] ?? '');
            $url = '/demands?' . http_build_query(['tab' => $review === 'approved' ? 'square' : 'mine', 'rfq_no' => $rfqNo]);
            $out[] = $this->item('demands', $rfqNo, (string) ($row['title'] ?? ''), $rfqNo . ' · ' . (string) ($row['buyer_name'] ?? '') . ' · 截止 ' . (string) ($row['deadline'] ?? ''), $url, (string) ($row['status'] ?? ''), ['review_status' => $review]);
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function suppliers(string $q, int $limit): array
    {
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT code,name,supplier_type,status,rating,lead_days FROM sc_supplier WHERE (name LIKE ? OR code LIKE ? OR email LIKE ? OR phone LIKE ? OR note LIKE ?) ORDER BY rating DESC,id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('suppliers', (string) ($row['code'] ?? ''), (string) ($row['name'] ?? ''), (string) ($row['supplier_type'] ?? '') . ' · 评分 ' . (string) ($row['rating'] ?? '') . ' · 交期 ' . (int) ($row['lead_days'] ?? 0) . ' 天', '/suppliers?q=' . rawurlencode((string) ($row['name'] ?? '')), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function enterprises(string $q, int $limit): array
    {
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,code,name,industry,region,scale,status FROM sc_enterprise WHERE (name LIKE ? OR code LIKE ? OR industry LIKE ? OR region LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('enterprises', (string) ($row['code'] ?? ''), (string) ($row['name'] ?? ''), (string) ($row['industry'] ?? '') . ' · ' . (string) ($row['region'] ?? '') . ' · ' . (string) ($row['scale'] ?? ''), '/enterprises/' . (int) ($row['id'] ?? 0), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function projects(string $q, ?array $viewer, int $limit): array
    {
        if ((string) ($viewer['role'] ?? '') !== 'admin') { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,code,name,project_type,stage,status,owner,target_date FROM sc_project WHERE (name LIKE ? OR code LIKE ? OR owner LIKE ?) ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('projects', (string) ($row['code'] ?? ''), (string) ($row['name'] ?? ''), (string) ($row['project_type'] ?? '') . ' · ' . (string) ($row['stage'] ?? '') . ' · 负责人 ' . (string) ($row['owner'] ?? ''), '/projects/' . (int) ($row['id'] ?? 0), (string) ($row['status'] ?? ''));
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function files(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        $admin = (string) ($viewer['role'] ?? '') === 'admin';
        if ($uid < 1) { return []; }
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT file_key,original_name,mime_type,category,status,download_count FROM sc_file WHERE (original_name LIKE ? OR category LIKE ? OR mime_type LIKE ?) AND (owner_user_id=" . $uid . " OR " . ($admin ? '1' : '0') . ") ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('files', (string) ($row['file_key'] ?? ''), (string) ($row['original_name'] ?? ''), (string) ($row['category'] ?? '') . ' · ' . (string) ($row['mime_type'] ?? ''), '/files?file=' . rawurlencode((string) ($row['file_key'] ?? '')), (string) ($row['status'] ?? ''), ['download_count' => (int) ($row['download_count'] ?? 0)]);
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function issues(string $q, ?array $viewer, int $limit): array
    {
        $uid = (int) ($viewer['id'] ?? 0);
        $admin = (string) ($viewer['role'] ?? '') === 'admin';
        $like = $this->like($q);
        $stmt = $this->pdo->prepare("SELECT id,issue_no,title,status_code,priority,reporter_user_id,assignee_user_id FROM sc_issue WHERE (title LIKE ? OR description LIKE ? OR issue_no LIKE ?) AND (reporter_user_id=" . $uid . " OR assignee_user_id=" . $uid . " OR " . ($admin ? '1' : '0') . ") ORDER BY id DESC LIMIT " . $limit);
        $stmt->execute([$like, $like, $like]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[] = $this->item('issues', (string) ($row['issue_no'] ?? ''), (string) ($row['title'] ?? ''), (string) ($row['priority'] ?? '') . ' · ' . (string) ($row['status_code'] ?? ''), '/issues/' . (int) ($row['id'] ?? 0), (string) ($row['status_code'] ?? ''));
        }
        return $out;
    }
}
