<?php
declare(strict_types=1);

/** Encryption key rotation: versioned keys, active key, re-encrypt and decrypt old ciphertext. */
final class KeyRotationEngine
{
    /** @var array<string,string> */
    private array $keys;
    private string $active;

    /** @param array<string,string> $keys keyId => secret */
    public function __construct(array $keys, string $active = '')
    {
        foreach ($keys as $id => $secret) {
            if (!is_string($id) || $id === '' || strlen($secret) < 16) { throw new InvalidArgumentException('密钥非法'); }
        }
        if ($keys === []) { throw new InvalidArgumentException('密钥为空'); }
        $active = $active !== '' ? $active : (string) array_key_first($keys);
        if (!isset($keys[$active])) { throw new InvalidArgumentException('活动密钥不存在'); }
        $this->keys = $keys;
        $this->active = $active;
    }

    public function encrypt(string $plaintext, string $keyId = ''): string
    {
        $id = $keyId !== '' ? $keyId : $this->active;
        if (!isset($this->keys[$id])) { throw new InvalidArgumentException('密钥不存在'); }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', hash('sha256', $this->keys[$id], true), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) { throw new RuntimeException('加密失败'); }
        return 'v1:' . $id . ':' . base64_encode($iv . $tag . $cipher);
    }

    public function decrypt(string $payload): string
    {
        $parts = explode(':', $payload, 3);
        if (count($parts) !== 3 || $parts[0] !== 'v1' || !isset($this->keys[$parts[1]])) { throw new InvalidArgumentException('密文格式/密钥非法'); }
        $raw = base64_decode($parts[2], true);
        if ($raw === false || strlen($raw) < 29) { throw new InvalidArgumentException('密文损坏'); }
        $iv = substr($raw, 0, 12); $tag = substr($raw, 12, 16); $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', hash('sha256', $this->keys[$parts[1]], true), OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) { throw new RuntimeException('解密失败'); }
        return $plain;
    }

    public function rotate(string $newKeyId, string $newSecret, array $payloads = []): array
    {
        if ($newKeyId === '' || strlen($newSecret) < 16 || isset($this->keys[$newKeyId])) { throw new InvalidArgumentException('新密钥非法'); }
        $this->keys[$newKeyId] = $newSecret;
        $old = $this->active;
        $this->active = $newKeyId;
        $reencrypted = [];
        foreach ($payloads as $key => $payload) { $reencrypted[$key] = $this->encrypt($this->decrypt((string) $payload)); }
        return ['new_active' => $newKeyId, 'old_active' => $old, 'reencrypted' => $reencrypted, 'requires_db_migration' => true];
    }

    public function active(): string
    {
        return $this->active;
    }
}
