<?php
declare(strict_types=1);

/** Persistent tamper-evident audit chain on sc_audit_chain. */
final class PdoAuditChainRepository
{
    public function __construct(private readonly PDO $pdo, private readonly string $secret)
    {
        if (strlen($secret) < 16) { throw new InvalidArgumentException('审计密钥过短'); }
    }

    public function append(string $actor, string $action, array $payload = []): array
    {
        if ($actor === '' || $action === '') { throw new InvalidArgumentException('审计主体/动作不能为空'); }
        $this->pdo->beginTransaction();
        try {
            $last = $this->pdo->query('SELECT seq,hash FROM sc_audit_chain ORDER BY seq DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            $prev = is_array($last) ? (string) $last['hash'] : str_repeat('0', 64);
            $seq = is_array($last) ? (int) $last['seq'] + 1 : 1;
            $body = ['seq' => $seq, 'actor' => $actor, 'action' => $action, 'payload' => $payload, 'prev' => $prev];
            $hash = hash_hmac('sha256', (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $this->secret);
            $stmt = $this->pdo->prepare('INSERT INTO sc_audit_chain (seq,actor,action,payload_json,prev_hash,hash) VALUES (?,?,?,?,?,?)');
            $stmt->execute([$seq, $actor, $action, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $prev, $hash]);
            $this->pdo->commit();
            return ['seq' => $seq, 'hash' => $hash, 'prev_hash' => $prev];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }

    public function verify(): array
    {
        $rows = $this->pdo->query('SELECT * FROM sc_audit_chain ORDER BY seq')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $prev = str_repeat('0', 64);
        $expectedSeq = 1;
        foreach ($rows as $r) {
            if ((int) $r['seq'] !== $expectedSeq || (string) $r['prev_hash'] !== $prev) { return ['ok' => false, 'broken_at' => (int) $r['seq'], 'count' => count($rows)]; }
            $payload = json_decode((string) $r['payload_json'], true) ?: [];
            $body = ['seq' => (int) $r['seq'], 'actor' => (string) $r['actor'], 'action' => (string) $r['action'], 'payload' => $payload, 'prev' => $prev];
            $hash = hash_hmac('sha256', (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $this->secret);
            if (!hash_equals($hash, (string) $r['hash'])) { return ['ok' => false, 'broken_at' => (int) $r['seq'], 'count' => count($rows)]; }
            $prev = (string) $r['hash'];
            $expectedSeq++;
        }
        return ['ok' => true, 'broken_at' => null, 'count' => count($rows)];
    }

    public function query(string $actor = '', string $action = '', int $limit = 100): array
    {
        $where = []; $args = [];
        if ($actor !== '') { $where[] = 'actor=?'; $args[] = $actor; }
        if ($action !== '') { $where[] = 'action=?'; $args[] = $action; }
        $sql = 'SELECT * FROM sc_audit_chain' . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where)) . ' ORDER BY seq DESC LIMIT ' . max(1, min(500, $limit));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
