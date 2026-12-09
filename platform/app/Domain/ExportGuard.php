<?php
declare(strict_types=1);

/**
 * 数据导出合规守卫：行数上限、必填用途、敏感列阻断、脱敏清单。
 * 导出前调用 plan()；返回 allowed=false 时禁止导出并给出原因。
 */
final class ExportGuard
{
    public const MAX_ROWS = 50_000;

    /** 禁止导出的列（即便脱敏也不允许批量导出） */
    private const BLOCKED_COLUMNS = [
        'password', 'password_hash', 'question', 'answer', 'authentication_string',
        'bank_card', 'houses_provident_fund',
    ];

    /**
     * @param array{rows:int,columns:array<int,string>,purpose?:string,role?:string,tenant_scope?:bool} $request
     * @return array{allowed:bool,reasons:array<int,string>,masked_columns:array<int,string>,requires_approval:bool}
     */
    public static function plan(array $request): array
    {
        $rows = (int) ($request['rows'] ?? 0);
        $columns = array_values(array_map('strval', (array) ($request['columns'] ?? [])));
        $purpose = trim((string) ($request['purpose'] ?? ''));
        $role = (string) ($request['role'] ?? 'viewer');
        $reasons = [];

        if ($rows <= 0) {
            $reasons[] = 'export_rows_invalid';
        }
        if ($rows > self::MAX_ROWS) {
            $reasons[] = 'rows_exceed_limit:' . self::MAX_ROWS;
        }
        if ($purpose === '') {
            $reasons[] = 'purpose_required';
        }
        if ($columns === []) {
            $reasons[] = 'columns_required';
        }
        $blocked = array_values(array_intersect(array_map('strtolower', $columns), self::BLOCKED_COLUMNS));
        if ($blocked !== []) {
            $reasons[] = 'blocked_columns:' . implode(',', $blocked);
        }
        $roleRank = ['viewer' => 0, 'buyer' => 1, 'seller' => 1, 'finance' => 2, 'rd' => 2, 'admin' => 2, 'owner' => 2];
        if (($roleRank[$role] ?? 0) < 1 && $rows > 1000) {
            $reasons[] = 'role_cannot_export_bulk';
        }
        if (($request['tenant_scope'] ?? false) !== true && in_array($role, ['admin', 'owner'], true) && $rows > 10_000) {
            $reasons[] = 'tenant_scope_required';
        }
        $masked = array_values(array_intersect(array_map('strtolower', $columns), [
            'email', 'mail', 'phone', 'tel', 'mobile', 'id_card', 'identification', 'tax_no', 'registration_no',
        ]));
        return [
            'allowed' => $reasons === [],
            'reasons' => $reasons,
            'masked_columns' => $masked,
            'requires_approval' => $rows > 10_000,
        ];
    }

    public static function rules(): array
    {
        return [
            '单次导出 ≤ 50,000 行，超过需拆分或走数据服务',
            '必须填写用途，可审计',
            '密码/密保答案/银行卡/公积金列永久禁止导出',
            '邮箱/手机/证件类列自动脱敏（PiiMasker）',
            '>10,000 行需审批，且必须带租户范围',
        ];
    }
}
