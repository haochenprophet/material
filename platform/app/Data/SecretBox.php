<?php
declare(strict_types=1);

/** AES-256-GCM authenticated encryption for secrets at rest/transport. */
final class SecretBox
{
    private string $key;

    public function __construct(string $key)
    {
        if (str_starts_with($key, 'base64:')) { $key = base64_decode(substr($key, 7), true) ?: ''; }
        if (strlen($key) !== 32) { throw new InvalidArgumentException('密钥必须为 32 字节（或 base64: 前缀）'); }
        $this->key = $key;
    }

    public static function generateKey(): string
    {
        return 'base64:' . base64_encode(random_bytes(32));
    }

    public function encrypt(string $plaintext, string $aad = ''): string
    {
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
        if ($cipher === false) { throw new RuntimeException('加密失败'); }
        return base64_encode($nonce . $tag . $cipher);
    }

    public function decrypt(string $envelope, string $aad = ''): string
    {
        $raw = base64_decode($envelope, true);
        if ($raw === false || strlen($raw) < 28) { throw new RuntimeException('密文格式非法'); }
        $nonce = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
        if ($plain === false) { throw new RuntimeException('解密/校验失败'); }
        return $plain;
    }

    /** @return array{key:string,fingerprint:string} */
    public static function rotate(): array
    {
        $key = self::generateKey();
        return ['key' => $key, 'fingerprint' => substr(hash('sha256', $key), 0, 16)];
    }
}
