<?php
declare(strict_types=1);

/** Tamper-evident audit trail with PII masking (append-only, no deletes). */
final class AuditTrail
{
    /** @var array<int,array<string,mixed>> */
    private array $entries = [];
    private string $lastHash = 'GENESIS';

    public function append(string $actor, string $action, string $resource, array $payload = [], ?string $at = null): array
    {
        if (trim($actor) === '' || trim($action) === '') { throw new InvalidArgumentException('actor/action 不能为空'); }
        $at = $at ?? date('c');
        $entry = ['seq' => count($this->entries) + 1, 'at' => $at, 'actor' => $actor, 'action' => $action, 'resource' => $resource, 'payload' => $this->mask($payload), 'prev' => $this->lastHash];
        $entry['hash'] = hash('sha256', $this->canonical($entry));
        $this->lastHash = $entry['hash'];
        $this->entries[] = $entry;
        return $entry;
    }

    /** @return array{ok:bool,checked:int,broken_at:?int} */
    public function verify(): array
    {
        $prev = 'GENESIS';
        foreach ($this->entries as $i => $e) {
            $copy = $e; unset($copy['hash']);
            if (($e['prev'] ?? '') !== $prev || ($e['hash'] ?? '') !== hash('sha256', $this->canonical($copy))) {
                return ['ok' => false, 'checked' => $i, 'broken_at' => $i + 1];
            }
            $prev = (string) $e['hash'];
        }
        return ['ok' => true, 'checked' => count($this->entries), 'broken_at' => null];
    }

    /** @return array<int,array<string,mixed>> */
    public function entries(): array
    {
        return $this->entries;
    }

    public function mask(array $payload): array
    {
        foreach ($payload as $k => $v) {
            if (is_array($v)) { $payload[$k] = $this->mask($v); continue; }
            if (!is_string($v)) { continue; }
            if (str_contains((string) $k, 'email') || filter_var($v, FILTER_VALIDATE_EMAIL)) { $payload[$k] = self::maskEmail($v); }
            elseif (str_contains((string) $k, 'phone') || preg_match('/^1[3-9]\d{9}$/', $v) === 1) { $payload[$k] = self::maskPhone($v); }
        }
        return $payload;
    }

    public static function maskEmail(string $email): string
    {
        $at = strpos($email, '@');
        if ($at === false || $at < 1) { return '***'; }
        return substr($email, 0, 1) . '***' . substr($email, $at);
    }

    public static function maskPhone(string $phone): string
    {
        return strlen($phone) >= 7 ? substr($phone, 0, 3) . '****' . substr($phone, -4) : '***';
    }

    private function canonical(array $entry): string
    {
        $e = $entry; ksort($e);
        return json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
