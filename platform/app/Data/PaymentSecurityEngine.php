<?php
declare(strict_types=1);

/** Payment security: PAN validation/masking, tokenization, PCI scope and risk rules. */
final class PaymentSecurityEngine
{
    public function luhn(string $pan): bool
    {
        $digits = preg_replace('/\D+/', '', $pan);
        if (!is_string($digits) || strlen($digits) < 12 || strlen($digits) > 19) { return false; }
        $sum = 0; $alt = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = (int) $digits[$i];
            if ($alt) { $n *= 2; if ($n > 9) { $n -= 9; } }
            $sum += $n; $alt = !$alt;
        }
        return $sum % 10 === 0;
    }

    public function brand(string $pan): string
    {
        $d = preg_replace('/\D+/', '', $pan) ?? '';
        if (preg_match('/^4/', $d) === 1) { return 'visa'; }
        if (preg_match('/^5[1-5]/', $d) === 1) { return 'mastercard'; }
        if (preg_match('/^62/', $d) === 1) { return 'unionpay'; }
        if (preg_match('/^3[47]/', $d) === 1) { return 'amex'; }
        return 'unknown';
    }

    public function mask(string $pan): string
    {
        $d = preg_replace('/\D+/', '', $pan) ?? '';
        if (strlen($d) < 10) { throw new InvalidArgumentException('PAN 长度非法'); }
        return substr($d, 0, 6) . str_repeat('*', max(4, strlen($d) - 10)) . substr($d, -4);
    }

    /** Never store PAN/CVV; return a non-reversible token reference. */
    public function tokenize(string $pan, string $cvv, string $salt): array
    {
        if (!$this->luhn($pan)) { throw new InvalidArgumentException('卡号校验失败'); }
        if (!preg_match('/^\d{3,4}$/', $cvv)) { throw new InvalidArgumentException('CVV 非法'); }
        if (strlen($salt) < 8) { throw new InvalidArgumentException('盐过短'); }
        return ['token' => hash_hmac('sha256', preg_replace('/\D+/', '', $pan) ?? '', $salt), 'brand' => $this->brand($pan), 'last4' => substr((string) preg_replace('/\D+/', '', $pan), -4), 'pan_stored' => false, 'cvv_stored' => false];
    }

    /** @return array{scope:string,allowed:bool,reasons:array<int,string>} */
    public function assess(array $context): array
    {
        $reasons = [];
        if (($context['tls'] ?? false) !== true) { $reasons[] = '必须 HTTPS/TLS'; }
        if (($context['stores_pan'] ?? false) === true) { $reasons[] = '禁止存储 PAN'; }
        if (($context['stores_cvv'] ?? false) === true) { $reasons[] = '禁止存储 CVV'; }
        if (($context['three_ds'] ?? false) !== true && (float) ($context['amount'] ?? 0) > 5000) { $reasons[] = '大额需 3DS'; }
        if (($context['tokenized'] ?? false) !== true) { $reasons[] = '需令牌化'; }
        $scope = $reasons === [] ? 'SAQ-A' : 'SAQ-D';
        return ['scope' => $scope, 'allowed' => $reasons === [], 'reasons' => $reasons];
    }
}
