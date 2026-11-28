<?php
declare(strict_types=1);
/** webhook nonce 防重放：唯一键插入，重复返回 false；append-only。 */
final class PdoWebhookReplayGuard
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function claim(string $provider, string $nonce, int $ttlSeconds = 600): bool
    {
        $provider = trim($provider);
        $nonce = trim($nonce);
        if ($provider === '' || $nonce === '' || strlen($nonce) > 80) { return false; }
        $ttlSeconds = max(60, min(86400, $ttlSeconds));
        try {
            $this->pdo->prepare('INSERT INTO webhook_nonce (provider,nonce,expires_at) VALUES (?,?,?)')
                ->execute([$provider, $nonce, date('Y-m-d H:i:s', time() + $ttlSeconds)]);
            return true;
        } catch (Throwable) { return false; }
    }
}
