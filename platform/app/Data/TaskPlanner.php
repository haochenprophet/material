<?php
declare(strict_types=1);

/** Scientific task planning: priority ranking, dependency order, critical path, blocked detection. */
final class TaskPlanner
{
    /** @param array<int,array<string,mixed>> $tasks @return array<int,array<string,mixed>> */
    public function rank(array $tasks): array
    {
        $out = [];
        $today = new DateTimeImmutable('today');
        foreach ($tasks as $t) {
            $impact = max(0.0, (float) ($t['impact'] ?? 1));
            $confidence = min(1.0, max(0.0, (float) ($t['confidence'] ?? 0.8)));
            $effort = max(0.5, (float) ($t['effort'] ?? 1));
            $urgency = 1.0;
            if (!empty($t['due_date'])) {
                $days = (int) $today->diff(new DateTimeImmutable((string) $t['due_date']))->format('%r%a');
                $urgency = $days <= 0 ? 2.0 : max(0.5, min(2.0, 14 / ($days + 1)));
            }
            $score = round($impact * $confidence / $effort * $urgency, 3);
            $out[] = $t + ['score' => $score];
        }
        usort($out, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
        return $out;
    }

    /** @param array<int,array{0:int,1:int}> $deps @return array{0:array<int,int>,1:array<int,array{0:int,1:int}>} */
    public function topological(array $taskIds, array $deps): array
    {
        $adj = []; $indeg = [];
        foreach ($taskIds as $id) { $adj[$id] = []; $indeg[$id] = 0; }
        foreach ($deps as [$task, $dep]) {
            if (!isset($adj[$task], $adj[$dep])) { throw new InvalidArgumentException('依赖引用了不存在的任务'); }
            $adj[$dep][] = $task; $indeg[$task] = ($indeg[$task] ?? 0) + 1;
        }
        $queue = [];
        foreach ($indeg as $id => $n) { if ($n === 0) { $queue[] = $id; } }
        $order = [];
        while ($queue !== []) {
            $id = array_shift($queue);
            $order[] = $id;
            foreach ($adj[$id] as $next) { $indeg[$next]--; if ($indeg[$next] === 0) { $queue[] = $next; } }
        }
        $cycles = array_values(array_diff($taskIds, $order));
        return [$order, $cycles === [] ? [] : [[$cycles[0], $cycles[0]]]];
    }

    /** @param array<int,array<string,mixed>> $tasks @param array<int,array{0:int,1:int}> $deps */
    public function criticalPath(array $tasks, array $deps): array
    {
        $ids = array_map(static fn(array $t): int => (int) $t['id'], $tasks);
        [$order, $cycles] = $this->topological($ids, $deps);
        if ($cycles !== []) { throw new RuntimeException('存在循环依赖'); }
        $dur = [];
        foreach ($tasks as $t) { $dur[(int) $t['id']] = max(0.0, (float) ($t['estimate_hours'] ?? 0)); }
        $finish = []; $prev = [];
        foreach ($order as $id) {
            $finish[$id] = $dur[$id];
            $prev[$id] = null;
            foreach ($deps as [$task, $dep]) {
                if ($task !== $id) { continue; }
                $candidate = $finish[$dep] + $dur[$id];
                if ($candidate > $finish[$id]) { $finish[$id] = $candidate; $prev[$id] = $dep; }
            }
        }
        $end = null;
        foreach ($finish as $id => $h) { if ($end === null || $h > $finish[$end]) { $end = $id; } }
        $path = [];
        while ($end !== null) { $path[] = $end; $end = $prev[$end]; }
        $path = array_reverse($path);
        return ['hours' => $path === [] ? 0.0 : round($finish[$path[array_key_last($path)]], 2), 'path' => $path];
    }

    /** @param array<int,array<string,mixed>> $tasks @param array<int,array{0:int,1:int}> $deps @return array<int,int> */
    public function blocked(array $tasks, array $deps): array
    {
        $status = [];
        foreach ($tasks as $t) { $status[(int) $t['id']] = (string) $t['status']; }
        $blocked = [];
        foreach ($tasks as $t) {
            $id = (int) $t['id'];
            if (!in_array($status[$id] ?? '', ['todo', 'doing', 'review'], true)) { continue; }
            foreach ($deps as [$task, $dep]) {
                if ($task === $id && ($status[$dep] ?? '') !== 'done') { $blocked[] = $id; break; }
            }
        }
        return array_values(array_unique($blocked));
    }
}
