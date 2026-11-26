<?php
declare(strict_types=1);

/**
 * 企业实名/KYC 状态机与字段校验。
 *
 * 状态：none → submitted → verified | rejected；rejected 可再次 submitted。
 * 角色门槛：seller/merchant 必须 verified；buyer/enterprise 在 submitted 后即可使用受限能力。
 * 本类只做判断与校验，不写库；写库由仓储完成，每次决策可写 sc_party_access_audit。
 */
final class EnterpriseKyc
{
    public const STATUSES = ['none', 'submitted', 'verified', 'rejected'];

    /** @var array<string,array<int,string>> */
    public const TRANSITIONS = [
        'none' => ['submitted'],
        'submitted' => ['verified', 'rejected'],
        'verified' => [],
        'rejected' => ['submitted'],
    ];

    /** 允许直接使用角色能力的最小 KYC 状态 */
    private const ROLE_GATE = [
        'enterprise' => ['submitted', 'verified'],
        'buyer' => ['submitted', 'verified'],
        'seller' => ['verified'],
        'merchant' => ['verified'],
    ];

    public static function canSubmit(string $from): bool
    {
        return in_array($from, ['none', 'rejected'], true);
    }

    public static function canReview(string $from): bool
    {
        return $from === 'submitted';
    }

    public static function assertSubmit(string $from): void
    {
        if (!self::canSubmit($from)) {
            throw new DomainException("KYC 状态 {$from} 不允许提交（需 none/rejected）");
        }
    }

    public static function assertReview(string $from): void
    {
        if (!self::canReview($from)) {
            throw new DomainException("KYC 状态 {$from} 不允许审核（需 submitted）");
        }
    }

    public static function roleAllowed(string $kycStatus, string $role): bool
    {
        PartyRole::assertRole($role);
        return in_array($kycStatus, self::ROLE_GATE[$role] ?? [], true);
    }

    /**
     * 字段校验：返回错误码数组，空数组表示通过。
     * @param array{legal_name?:string,registration_no?:string,tax_no?:string} $data
     * @return array<int,string>
     */
    public static function validate(array $data): array
    {
        $errors = [];
        $legal = trim((string) ($data['legal_name'] ?? ''));
        if ($legal === '') {
            $errors[] = 'legal_name_required';
        } elseif (mb_strlen($legal) > 200) {
            $errors[] = 'legal_name_too_long';
        }
        $reg = strtoupper(str_replace([' ', '-'], '', trim((string) ($data['registration_no'] ?? ''))));
        if ($reg === '') {
            $errors[] = 'registration_no_required';
        } elseif (!preg_match('/^[0-9A-Z]{15,18}$/', $reg)) {
            $errors[] = 'registration_no_invalid';
        }
        $tax = strtoupper(str_replace([' ', '-'], '', trim((string) ($data['tax_no'] ?? ''))));
        if ($tax !== '' && !preg_match('/^[0-9A-Z]{15,20}$/', $tax)) {
            $errors[] = 'tax_no_invalid';
        }
        return $errors;
    }

    /** 归一化后的注册号（用于唯一性比对） */
    public static function normalizeRegistrationNo(string $raw): string
    {
        return strtoupper(str_replace([' ', '-'], '', trim($raw)));
    }

    /** @return array{statuses:array<int,string>,role_gate:array<string,array<int,string>>} */
    public static function summary(): array
    {
        return ['statuses' => self::STATUSES, 'role_gate' => self::ROLE_GATE];
    }
}
