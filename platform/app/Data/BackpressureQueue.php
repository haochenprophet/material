<?php
declare(strict_types=1);

/** Bounded async work queue with backpressure, retry and dead-letter. */
final class BackpressureQueue
{
    /** @var array<int,array{id:int,payload:mixed,attempts:int}> */
    private array $queue = [];
    /** @var array<int,array{id:int,payload:mixed,attempts:int,error:string}> */
    private array $dead = [];
    private int $nextId = 1;
    private int $enqueued = 0;
    private int $processed = 0;

    public function __construct(private readonly int $maxSize = 1000, private readonly int $maxAttempts = 3)
    {
        if ($maxSize < 1 || $maxAttempts < 1) { throw new InvalidArgumentException('队列参数非法'); }
    }

    public function push(mixed $payload): int
    {
        if (count($this->queue) >= $this->maxSize) { throw new RuntimeException('队列已满，触发背压'); }
        $id = $this->nextId++;
        $this->queue[] = ['id' => $id, 'payload' => $payload, 'attempts' => 0];
        $this->enqueued++;
        return $id;
    }

    /** @return array<int,array{id:int,payload:mixed,attempts:int}> */
    public function drain(int $limit = 50): array
    {
        $limit = max(1, min($limit, $this->maxSize));
        return array_splice($this->queue, 0, $limit);
    }

    /** @param callable(mixed):bool $handler */
    public function process(callable $handler, int $limit = 50): array
    {
        $out = ['ok' => 0, 'retry' => 0, 'dead' => 0];
        foreach ($this->drain($limit) as $job) {
            try {
                $result = $handler($job['payload']);
                if ($result === true || $result === null) { $this->processed++; $out['ok']++; continue; }
                throw new RuntimeException('handler returned false');
            } catch (Throwable $e) {
                $job['attempts']++;
                if ($job['attempts'] >= $this->maxAttempts) {
                    $this->dead[] = ['id' => $job['id'], 'payload' => $job['payload'], 'attempts' => $job['attempts'], 'error' => mb_substr($e->getMessage(), 0, 300)];
                    $out['dead']++;
                } else {
                    $this->queue[] = $job;
                    $out['retry']++;
                }
            }
        }
        return $out;
    }

    /** @return array<string,int> */
    public function stats(): array
    {
        return ['pending' => count($this->queue), 'dead' => count($this->dead), 'enqueued' => $this->enqueued, 'processed' => $this->processed, 'capacity' => $this->maxSize];
    }

    /** @return array<int,array{id:int,payload:mixed,attempts:int,error:string}> */
    public function deadLetters(): array
    {
        return $this->dead;
    }

    public function retryDead(int $id): bool
    {
        foreach ($this->dead as $i => $d) {
            if ($d['id'] === $id) {
                unset($this->dead[$i]);
                $this->dead = array_values($this->dead);
                $this->queue[] = ['id' => $d['id'], 'payload' => $d['payload'], 'attempts' => 0];
                return true;
            }
        }
        return false;
    }
}
