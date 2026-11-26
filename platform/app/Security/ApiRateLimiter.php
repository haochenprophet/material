<?php
declare(strict_types=1);

/**
 * 固定窗口限流：每 token 每分钟 token.rate_limit 次。
 */
final class ApiRateLimiter
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function hit(int $tokenId, int $limit, ?int $now = null): bool
    {
        $now ??= time();
        $window = intdiv($now, 60) * 60;
        $limit = max(1, $limit);
        // 原子递增：先条件 UPDATE，再 INSERT 抢窗口，避免 SELECT→INSERT 竞态放大限额。
        $update = $this->pdo->prepare('UPDATE api_rate_limit SET count=count+1 WHERE token_id=? AND window_start=? AND count < ?');
        $update->execute([$tokenId, $window, $limit]);
        if ($update->rowCount() > 0) {
            return true;
        }
        try {
            $this->pdo->prepare('INSERT INTO api_rate_limit (token_id,window_start,count) VALUES (?,?,1)')->execute([$tokenId, $window]);
            return true;
        } catch (PDOException $e) {
            // 并发下唯一键冲突代表窗口已被其他请求占用/已满；其他错误继续抛出。
            if ((string) $e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }
    }
}
