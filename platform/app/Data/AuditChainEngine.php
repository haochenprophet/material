<?php
declare(strict_types=1);

/** Tamper-evident audit log: hash chain, HMAC, verification and redaction. */
final class AuditChainEngine
{
    /** @var array<int,array<string,mixed>> */
    private array $entries = [];

    public function __construct(private readonly string $secret)
    {
        if (strlen($secret) < 16) { throw new InvalidArgumentException('审计密钥过短'); }
    }

    public function append(string $actor, string $action, array $payload = []): array
    {
        if ($actor === '' || $action === '') { throw new InvalidArgumentException('审计主体/动作不能为空'); }
        $prev = $this->entries === [] ? str_repeat('0', 64) : (string) $this->entries[array_key_last($this->entries)]['hash'];
        $body = ['seq' => count($this->entries) + 1, 'at' => date('c'), 'actor' => $actor, 'action' => $action, 'payload' => $this->redact($payload), 'prev' => $prev];
        $canonical = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $hash = hash_hmac('sha256', (string) $canonical, $this->secret);
        $this->entries[] = $body + ['hash' => $hash];
        return $body + ['hash' => $hash];
    }

    public function verify(): array
    {
        $prev = str_repeat('0', 64);
        foreach ($this->entries as $i => $e) {
            $body = ['seq' => $e['seq'], 'at' => $e['at'], 'actor' => $e['actor'], 'action' => $e['action'], 'payload' => $e['payload'], 'prev' => $prev];
            $expected = hash_hmac('sha256', (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $this->secret);
            if (!hash_equals($expected, (string) $e['hash']) || ($i > 0 && $e['prev'] !== $prev)) { return ['ok' => false, 'broken_at' => $i + 1, 'count' => count($this->entries)]; }
            $prev = (string) $e['hash'];
        }
        return ['ok' => true, 'broken_at' => null, 'count' => count($this->entries)];
    }

    /** @return array<int,array<string,mixed>> */
    public function query(string $actor = '', string $action = ''): array
    {
        return array_values(array_filter($this->entries, static fn(array $e): bool => ($actor === '' || $e['actor'] === $actor) && ($action === '' || $e['action'] === $action)));
    }

    public function count(): int
    {
        return count($this->entries);
    }

    private function redact(array $payload): array
    {
        foreach ($payload as $k => $v) {
            if (is_array($v)) { $payload[$k] = $this->redact($v); continue; }
            if (preg_match('/pass|secret|token|cvv|card/i', (string) $k) === 1) { $payload[$k] = '***'; }
        }
        return $payload;
    }
}
