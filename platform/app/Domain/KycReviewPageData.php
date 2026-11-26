<?php
declare(strict_types=1);

/**
 * KYC 审核后台页数据：待审队列（分页）+ 统计 + 审核人提示。
 * 有库读 sc_enterprise_kyc；无库返回空态，页面不报错。
 */
final class KycReviewPageData
{
    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array{items:array<int,array<string,mixed>>,stats:array<string,int>,total:int,empty:bool,page:int,next_page:?int}
     */
    public static function build(array $rows, int $page = 1, int $pageSize = 20): array
    {
        $page = max(1, $page);
        $pageSize = max(1, min(100, $pageSize));
        $stats = ['none' => 0, 'submitted' => 0, 'verified' => 0, 'rejected' => 0];
        foreach ($rows as $r) {
            $status = (string) ($r['status'] ?? 'none');
            if (isset($stats[$status])) {
                $stats[$status]++;
            }
        }
        $offset = ($page - 1) * $pageSize;
        $items = array_slice($rows, $offset, $pageSize);
        $next = ($offset + $pageSize) < count($rows) ? $page + 1 : null;
        $items = array_map(static fn (array $r): array => [
            'enterprise_id' => (int) ($r['enterprise_id'] ?? 0),
            'status' => (string) ($r['status'] ?? 'none'),
            'legal_name' => (string) ($r['legal_name'] ?? ''),
            'registration_no' => self::mask((string) ($r['registration_no'] ?? '')),
            'submitted_at' => (string) ($r['submitted_at'] ?? ''),
            'reject_reason' => (string) ($r['reject_reason'] ?? ''),
        ], $items);
        return ['items' => $items, 'stats' => $stats, 'total' => count($rows), 'empty' => $rows === [], 'page' => $page, 'next_page' => $next];
    }

    /** 后台列表也脱敏：只露前 4 后 4 */
    public static function mask(string $registrationNo): string
    {
        $v = strtoupper(str_replace(' ', '', $reg = $registrationNo));
        if (strlen($v) < 10) {
            return $v;
        }
        return substr($v, 0, 4) . str_repeat('*', max(1, strlen($v) - 8)) . substr($v, -4);
    }

    /** 审核动作提示（前端按钮/文案共用） */
    public static function actions(): array
    {
        return [
            'approve' => ['label' => '通过', 'require_reason' => false],
            'reject' => ['label' => '驳回', 'require_reason' => true],
        ];
    }
}
