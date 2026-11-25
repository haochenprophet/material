<?php
declare(strict_types=1);

/** Realtime gateway semantics: channels, subscriptions, publish, replay and presence; SSE fallback. */
final class RealtimeGateway
{
    /** @var array<string,array<int,array<string,mixed>>> */
    private array $history = [];
    /** @var array<string,array<string,bool>> */
    private array $subs = [];

    public function subscribe(string $channel, string $subscriber): void
    {
        if ($channel === '' || $subscriber === '') { throw new InvalidArgumentException('频道/订阅者非法'); }
        $this->subs[$channel][$subscriber] = true;
    }

    public function unsubscribe(string $channel, string $subscriber): void
    {
        unset($this->subs[$channel][$subscriber]);
    }

    public function publish(string $channel, string $event, array $payload = []): array
    {
        if ($channel === '' || $event === '') { throw new InvalidArgumentException('频道/事件非法'); }
        $msg = ['seq' => count($this->history[$channel] ?? []) + 1, 'channel' => $channel, 'event' => $event, 'payload' => $payload, 'at' => date('c')];
        $this->history[$channel][] = $msg;
        return $msg + ['delivered' => array_keys($this->subs[$channel] ?? [])];
    }

    /** @return array<int,array<string,mixed>> */
    public function replay(string $channel, int $afterSeq = 0): array
    {
        return array_values(array_filter($this->history[$channel] ?? [], static fn(array $m): bool => (int) $m['seq'] > $afterSeq));
    }

    /** @return array<int,string> */
    public function subscribers(string $channel): array
    {
        return array_keys($this->subs[$channel] ?? []);
    }

    public function sseFrame(array $messages): string
    {
        $out = '';
        foreach ($messages as $m) {
            $out .= "id: " . (int) $m['seq'] . "\nevent: " . preg_replace('/[^a-zA-Z0-9_.-]/', '', (string) $m['event']) . "\ndata: " . json_encode($m['payload'], JSON_UNESCAPED_UNICODE) . "\n\n";
        }
        return $out;
    }
}
