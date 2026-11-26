<?php
declare(strict_types=1);

/**
 * 敏感数据脱敏：日志/导出/客服视图统一走这里，避免各处自己写正则。
 * 支持邮箱、手机号、身份证/统一社会信用代码、银行卡；保留可读尾号便于人工核对。
 */
final class PiiMasker
{
    public static function email(string $value): string
    {
        $value = trim($value);
        $at = strpos($value, '@');
        if ($at === false || $at === 0) {
            return self::generic($value);
        }
        $name = substr($value, 0, $at);
        $domain = substr($value, $at + 1);
        $keep = min(2, strlen($name));
        return substr($name, 0, $keep) . str_repeat('*', max(1, strlen($name) - $keep)) . '@' . $domain;
    }

    public static function phone(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if (strlen($digits) < 7) {
            return self::generic($value);
        }
        return substr($digits, 0, 3) . str_repeat('*', max(1, strlen($digits) - 7)) . substr($digits, -4);
    }

    /** 身份证 18 位 / 统一社会信用代码 18 位 */
    public static function idNumber(string $value): string
    {
        $v = strtoupper(trim($value));
        if (strlen($v) < 10) {
            return self::generic($v);
        }
        return substr($v, 0, 4) . str_repeat('*', max(1, strlen($v) - 8)) . substr($v, -4);
    }

    public static function bankCard(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if (strlen($digits) < 8) {
            return self::generic($digits);
        }
        return substr($digits, 0, 4) . str_repeat('*', max(1, strlen($digits) - 8)) . substr($digits, -4);
    }

    /** @param array<string,mixed> $row 按列名自动脱敏 */
    public static function row(array $row): array
    {
        $map = [
            'email' => 'email', 'mail' => 'email', 'work_email' => 'email', 'private_email' => 'email',
            'phone' => 'phone', 'tel' => 'phone', 'telephone' => 'phone', 'mobile' => 'phone', 'contact_number' => 'phone',
            'id_card' => 'idNumber', 'identification' => 'idNumber', 'id_number' => 'idNumber',
            'registration_no' => 'idNumber', 'tax_no' => 'idNumber', 'Identity_number' => 'idNumber',
            'bank_card' => 'bankCard', 'card_no' => 'bankCard',
        ];
        foreach ($row as $k => $v) {
            if (!is_string($v) || $v === '') {
                continue;
            }
            if (isset($map[$k])) {
                $row[$k] = (string) call_user_func([self::class, $map[$k]], $v);
            }
        }
        return $row;
    }

    /** 审计用：只记录"哪些列被脱敏"，不记录原值 */
    public static function auditColumns(array $row): array
    {
        $map = ['email', 'mail', 'work_email', 'private_email', 'phone', 'tel', 'telephone', 'mobile', 'contact_number',
            'id_card', 'identification', 'id_number', 'registration_no', 'tax_no', 'Identity_number', 'bank_card', 'card_no'];
        $hit = [];
        foreach ($row as $k => $v) {
            if (in_array($k, $map, true) && is_string($v) && $v !== '') {
                $hit[] = $k;
            }
        }
        return $hit;
    }

    private static function generic(string $value): string
    {
        $len = mb_strlen($value);
        if ($len <= 2) {
            return str_repeat('*', $len);
        }
        return mb_substr($value, 0, 1) . str_repeat('*', max(1, $len - 2)) . mb_substr($value, -1);
    }
}
