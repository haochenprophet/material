<?php
declare(strict_types=1);

/**
 * 对外声明核算校验（纯函数）：claim 必须绑定来源、核算边界、验证方。
 * 仅用于证据完整性判断，不自动判定法规合规。
 */
final class RndClaimVerification
{
    /** @var list<string> */
    public const TRUSTED_VERIFIERS = ['third_party', 'lab', 'audit', 'certification'];

    /**
     * @param array<int, array{claim?:string, source?:string, boundary?:string, verifier?:string, verified_at?:string}> $claims
     * @return array{ok:bool, total:int, verified:int, incomplete:int, self_reported:int, items:list<array<string,mixed>>}
     */
    public static function evaluate(array $claims): array
    {
        $items = [];
        $verified = 0;
        $incomplete = 0;
        $selfReported = 0;
        foreach ($claims as $index => $claim) {
            $claimText = trim((string) ($claim['claim'] ?? ''));
            $source = trim((string) ($claim['source'] ?? ''));
            $boundary = trim((string) ($claim['boundary'] ?? ''));
            $verifier = strtolower(trim((string) ($claim['verifier'] ?? '')));
            $verifiedAt = trim((string) ($claim['verified_at'] ?? ''));
            $issues = [];
            if ($claimText === '') { $issues[] = 'claim_missing'; }
            if ($source === '') { $issues[] = 'source_missing'; }
            if ($boundary === '') { $issues[] = 'boundary_missing'; }
            if ($verifier === '') {
                $issues[] = 'verifier_missing';
            } elseif (in_array($verifier, ['self', 'vendor', 'manufacturer'], true)) {
                $issues[] = 'self_reported_only';
                $selfReported++;
            } elseif (!in_array($verifier, self::TRUSTED_VERIFIERS, true)) {
                $issues[] = 'verifier_untrusted';
            }
            if ($verifiedAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $verifiedAt)) {
                $issues[] = 'verified_at_invalid';
            }
            $status = $issues === [] ? 'verified' : 'incomplete';
            if ($status === 'verified') { $verified++; } else { $incomplete++; }
            $items[] = ['index' => $index, 'claim' => $claimText, 'verifier' => $verifier, 'status' => $status, 'issues' => $issues];
        }
        return [
            'ok' => $incomplete === 0,
            'total' => count($claims),
            'verified' => $verified,
            'incomplete' => $incomplete,
            'self_reported' => $selfReported,
            'items' => $items,
        ];
    }
}
