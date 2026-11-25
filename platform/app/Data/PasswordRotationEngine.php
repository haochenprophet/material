<?php
declare(strict_types=1);

/** Password policy, hashing, rehash and rotation with history/expiry checks. */
final class PasswordRotationEngine
{
    /** @var array<string,array<int,string>> recent hash history by user */
    private array $history = [];

    public function __construct(private readonly int $minLength = 12, private readonly int $maxAgeDays = 90, private readonly int $historyDepth = 5)
    {
        if ($minLength < 8 || $maxAgeDays < 1) { throw new InvalidArgumentException('密码策略非法'); }
    }

    public function validate(string $password): array
    {
        $issues = [];
        if (mb_strlen($password) < $this->minLength) { $issues[] = '长度至少 ' . $this->minLength; }
        if (preg_match('/[A-Z]/', $password) !== 1) { $issues[] = '需大写字母'; }
        if (preg_match('/[a-z]/', $password) !== 1) { $issues[] = '需小写字母'; }
        if (preg_match('/\d/', $password) !== 1) { $issues[] = '需数字'; }
        if (preg_match('/[^A-Za-z0-9]/', $password) !== 1) { $issues[] = '需特殊字符'; }
        if (preg_match('/^(password|123456|qwerty|admin)/i', $password) === 1) { $issues[] = '常见弱口令'; }
        return ['ok' => $issues === [], 'issues' => $issues];
    }

    public function hash(string $password): string
    {
        $check = $this->validate($password);
        if (!$check['ok']) { throw new InvalidArgumentException(implode('；', $check['issues'])); }
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    public function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID);
    }

    public function rotate(string $userId, string $oldPassword, string $newPassword, string $oldHash, ?string $changedAt = null): array
    {
        if (!$this->verify($oldPassword, $oldHash)) { throw new RuntimeException('旧密码错误'); }
        $check = $this->validate($newPassword);
        if (!$check['ok']) { throw new InvalidArgumentException(implode('；', $check['issues'])); }
        if ($this->verify($newPassword, $oldHash)) { throw new RuntimeException('新密码不能与旧密码相同'); }
        foreach ($this->history[$userId] ?? [] as $h) { if ($this->verify($newPassword, $h)) { throw new RuntimeException('不能复用最近密码'); } }
        $hash = $this->hash($newPassword);
        $this->history[$userId] = array_slice(array_merge([$oldHash], $this->history[$userId] ?? []), 0, $this->historyDepth);
        return ['user_id' => $userId, 'hash' => $hash, 'changed_at' => date('c'), 'expires_at' => date('c', time() + $this->maxAgeDays * 86400)];
    }

    public function expired(?string $changedAt): bool
    {
        if ($changedAt === null || $changedAt === '') { return true; }
        $ts = strtotime($changedAt);
        return $ts === false || (time() - $ts) > $this->maxAgeDays * 86400;
    }
}
