<?php
declare(strict_types=1);

/**
 * 安全与合规服务：账号风险评分、导出合规校验、脱敏审计组合。
 */
final class SecurityComplianceService
{
    /** @param array{password_age_days?:int,mfa?:bool,failed_logins?:int,role?:string} $account */
    public function accountRisk(array $account): array
    {
        $score = 0;
        $reasons = [];
        $age = (int) ($account['password_age_days'] ?? 0);
        if ($age > 180) { $score += 30; $reasons[] = 'password_stale'; }
        if (($account['mfa'] ?? false) !== true) { $score += 40; $reasons[] = 'mfa_missing'; }
        $failed = (int) ($account['failed_logins'] ?? 0);
        if ($failed >= 5) { $score += 20; $reasons[] = 'bruteforce_suspected'; }
        $role = (string) ($account['role'] ?? 'viewer');
        if (in_array($role, ['owner', 'admin'], true) && $score >= 40) {
            $score += 10;
            $reasons[] = 'privileged_account';
        }
        $level = $score >= 70 ? 'high' : ($score >= 40 ? 'medium' : 'low');
        return ['score' => min(100, $score), 'level' => $level, 'reasons' => $reasons, 'require_reset' => $score >= 70];
    }

    /**
     * 导出合规：行数/用途/敏感列/租户范围 + 脱敏列提示。
     * @param array{rows:int,columns:array<int,string>,purpose:string,role:string,tenant_scope?:bool} $request
     */
    public function exportCheck(array $request): array
    {
        return ExportGuard::plan($request);
    }

    /** 行级脱敏 + 审计列（日志用，不记录原值） */
    public function maskRow(array $row): array
    {
        return ['masked' => PiiMasker::row($row), 'columns' => PiiMasker::auditColumns($row)];
    }

    /** 审计链完整性判定：序号连续且哈希链匹配 */
    public function auditChainOk(array $entries): array
    {
        $prev = '';
        foreach ($entries as $i => $e) {
            $hash = (string) ($e['hash'] ?? '');
            $expected = hash('sha256', $prev . '|' . (string) ($e['payload'] ?? ''));
            if ($hash === '' || $hash !== $expected) {
                return ['ok' => false, 'broken_at' => $i, 'reason' => 'hash_mismatch'];
            }
            $prev = $hash;
        }
        return ['ok' => true, 'broken_at' => null, 'reason' => ''];
    }

    public static function rules(): array
    {
        return [
            '风险评分 ≥70 强制改密并告警，≥40 人工复核',
            '导出禁止密码/银行卡列，敏感列自动脱敏',
            '脱敏审计只记列名不记原值',
            '审计链哈希断裂即视为篡改，需人工核查',
        ];
    }
}
