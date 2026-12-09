<?php
declare(strict_types=1);

/**
 * R&D 阶段门独立签核策略（纯函数，不读写数据库）。
 *
 * 约定：
 * - 需求来自 RndProgramEngine::SIGN_OFF_REQUIREMENTS（单一事实源）；
 * - 签核输入支持两种形态：role => account/true，或 [{role,account,signed_at}]；
 * - QA/DQA 签核人不得与决策人相同；同一账号不得同时签多个必需角色。
 */
final class RndSignoffPolicy
{
    /** @var list<string> */
    public const ROLES = ['qa', 'dqa', 'ca'];

    /**
     * @param array<string|int, mixed> $signoffs
     * @return array{
     *   ok: bool,
     *   required: list<string>,
     *   signed: array<string, string>,
     *   issues: list<array{code: string, role: string}>,
     *   counts: array<string, int>
     * }
     */
    public static function evaluate(string $phase, array $signoffs, string $decisionAccount = ''): array
    {
        $required = array_values((array) (RndProgramEngine::SIGN_OFF_REQUIREMENTS[$phase] ?? []));
        $normalized = self::normalize($signoffs);
        $issues = [];
        $signed = [];
        foreach ($required as $role) {
            $account = $normalized[$role] ?? '';
            if ($account === '') {
                $issues[] = ['code' => 'missing_signoff', 'role' => $role];
                continue;
            }
            $signed[$role] = $account;
            if (in_array($role, ['qa', 'dqa'], true) && $decisionAccount !== '' && $account === $decisionAccount) {
                $issues[] = ['code' => 'self_signed', 'role' => $role];
            }
        }
        $byAccount = [];
        foreach ($signed as $role => $account) {
            $byAccount[$account][] = $role;
        }
        foreach ($byAccount as $account => $roles) {
            if (count($roles) > 1) {
                foreach ($roles as $role) {
                    $issues[] = ['code' => 'same_signer_multiple_roles', 'role' => $role];
                }
            }
        }
        $counts = ['missing_signoff' => 0, 'self_signed' => 0, 'same_signer_multiple_roles' => 0];
        foreach ($issues as $issue) {
            $counts[$issue['code']] = (int) ($counts[$issue['code']] ?? 0) + 1;
        }
        return [
            'ok' => $issues === [],
            'required' => $required,
            'signed' => $signed,
            'issues' => $issues,
            'counts' => $counts,
        ];
    }

    /**
     * @param array<string|int, mixed> $signoffs
     * @return array<string, string> role => account
     */
    private static function normalize(array $signoffs): array
    {
        $out = [];
        foreach ($signoffs as $key => $value) {
            if (is_array($value)) {
                $role = strtolower(trim((string) ($value['role'] ?? $key)));
                $account = trim((string) ($value['account'] ?? ''));
                $signed = ($value['signed'] ?? true) !== false;
                if (in_array($role, self::ROLES, true) && $signed && $account !== '') {
                    $out[$role] = $account;
                }
                continue;
            }
            $role = strtolower(trim((string) $key));
            if (!in_array($role, self::ROLES, true)) {
                continue;
            }
            if (is_string($value)) {
                $value = trim($value);
                if ($value !== '') {
                    $out[$role] = $value;
                }
            } elseif ($value === true) {
                $out[$role] = '__signed__';
            }
        }
        return $out;
    }
}
