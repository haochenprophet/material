<?php
declare(strict_types=1);

/**
 * 邀请状态看板：按状态/角色/过期分组统计邀请，输出待处理与即将过期清单。
 */
final class InvitationStatusBoard
{
    /**
     * @param array<int,array{invite_role:string,status:string,expires_at:string,created_at?:string}> $rows
     * @return array{stats:array<string,int>,by_role:array<string,int>,expiring_soon:array<int,array<string,mixed>>,expired_pending:int,total:int}
     */
    public static function build(array $rows, int $now = 0, int $soonHours = 24): array
    {
        $now = $now > 0 ? $now : time();
        $soon = $now + max(1, $soonHours) * 3600;
        $stats = ['pending' => 0, 'accepted' => 0, 'revoked' => 0, 'expired' => 0];
        $byRole = [];
        $expiring = [];
        $expiredPending = 0;
        foreach ($rows as $r) {
            $status = (string) ($r['status'] ?? 'pending');
            if (isset($stats[$status])) {
                $stats[$status]++;
            }
            $role = (string) ($r['invite_role'] ?? 'buyer');
            $byRole[$role] = ($byRole[$role] ?? 0) + 1;
            if ($status !== 'pending') {
                continue;
            }
            $ts = strtotime((string) ($r['expires_at'] ?? ''));
            if ($ts === false) {
                continue;
            }
            if ($ts <= $now) {
                $expiredPending++;
            } elseif ($ts <= $soon) {
                $expiring[] = ['invite_role' => $role, 'expires_at' => (string) $r['expires_at'], 'remaining_hours' => round(($ts - $now) / 3600, 1)];
            }
        }
        ksort($byRole);
        return ['stats' => $stats, 'by_role' => $byRole, 'expiring_soon' => $expiring, 'expired_pending' => $expiredPending, 'total' => count($rows)];
    }

    public static function rules(): array
    {
        return [
            '只统计，不修改邀请状态',
            'pending 且已过期的计入 expired_pending（应由过期任务置 expired）',
            '24 小时内到期的进入 expiring_soon，供运营催办',
            '按角色分组用于判断买家/卖家邀请结构',
        ];
    }
}
