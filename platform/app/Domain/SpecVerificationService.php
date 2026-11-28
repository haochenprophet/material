<?php
declare(strict_types=1);

/** 规格书验真：只校验文件中心已有 datasheet 的 SHA/版本，不修改文件。 */
final class SpecVerificationService
{
    /** @return array{status:string,label:string,ok:bool,sha256:string,version:int,reason:string} */
    public function verify(?array $file, ?string $expectedSha = null, ?int $expectedVersion = null): array
    {
        if ($file === null) {
            return ['status' => 'missing', 'label' => '缺少规格书', 'ok' => false, 'sha256' => '', 'version' => 0, 'reason' => '物料未关联 datasheet'];
        }
        $sha = strtolower(trim((string) ($file['sha256'] ?? '')));
        $version = (int) ($file['version'] ?? 0);
        if ($sha === '' || preg_match('/^[a-f0-9]{64}$/', $sha) !== 1) {
            return ['status' => 'missing', 'label' => '缺少有效哈希', 'ok' => false, 'sha256' => $sha, 'version' => $version, 'reason' => '文件缺少 SHA-256'];
        }
        $ex = $expectedSha !== null ? strtolower(trim($expectedSha)) : '';
        if ($ex !== '' && !hash_equals($ex, $sha)) {
            return ['status' => 'mismatch', 'label' => '规格书不一致', 'ok' => false, 'sha256' => $sha, 'version' => $version, 'reason' => '当前文件哈希与期望版本不一致'];
        }
        if ($expectedVersion !== null && $expectedVersion > 0 && $version < $expectedVersion) {
            return ['status' => 'outdated', 'label' => '规格书版本过旧', 'ok' => false, 'sha256' => $sha, 'version' => $version, 'reason' => '当前版本低于期望版本'];
        }
        return ['status' => 'verified', 'label' => '规格书已验证', 'ok' => true, 'sha256' => $sha, 'version' => $version, 'reason' => 'SHA-256 与版本匹配'];
    }
}
