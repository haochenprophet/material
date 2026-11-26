<?php
declare(strict_types=1);

/**
 * 告警落库（文件型 outbox）：把容量/SLO 告警追加写入 storage/alerts/scale-alerts.jsonl。
 * 只追加、不删除；去重窗口内同 code+message 不重复写；供值班手册与后续通知消费。
 */
final class AlertSink
{
    public function __construct(private readonly string $dir = '')
    {
    }

    private function file(): string
    {
        $dir = $this->dir !== '' ? $this->dir : (defined('STORAGE_PATH') ? STORAGE_PATH . '/alerts' : sys_get_temp_dir() . '/alerts');
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new RuntimeException('无法创建告警目录：' . $dir);
        }
        return rtrim($dir, '/\\') . '/scale-alerts.jsonl';
    }

    /**
     * @param array<int,array{level:string,code:string,message:string}> $alerts
     * @return array{written:int,skipped:int,path:string}
     */
    public function write(array $alerts, int $dedupeWindowSeconds = 300): array
    {
        $file = $this->file();
        $recent = $dedupeWindowSeconds > 0 ? $this->recentKeys($file, $dedupeWindowSeconds) : [];
        $written = 0;
        $skipped = 0;
        foreach ($alerts as $a) {
            $code = (string) ($a['code'] ?? '');
            if ($code === '' || !in_array((string) ($a['level'] ?? ''), ['warn', 'critical'], true)) {
                $skipped++;
                continue;
            }
            $key = $code . '|' . (string) ($a['message'] ?? '');
            if (isset($recent[$key])) {
                $skipped++;
                continue;
            }
            $line = json_encode([
                'at' => date('c'),
                'level' => (string) $a['level'],
                'code' => $code,
                'message' => (string) ($a['message'] ?? ''),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($line !== false) {
                file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
                $written++;
                $recent[$key] = true;
            }
        }
        return ['written' => $written, 'skipped' => $skipped, 'path' => $file];
    }

    /** @return array<int,array<string,mixed>> 最近 N 条（倒序） */
    public function tail(int $limit = 20): array
    {
        $file = $this->file();
        if (!is_file($file)) {
            return [];
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $out = [];
        foreach (array_reverse(array_slice($lines, -max(1, min(200, $limit)))) as $line) {
            $d = json_decode($line, true);
            if (is_array($d)) {
                $out[] = $d;
            }
        }
        return $out;
    }

    /** @return array<string,bool> */
    private function recentKeys(string $file, int $windowSeconds): array
    {
        if (!is_file($file)) {
            return [];
        }
        $threshold = time() - max(0, $windowSeconds);
        $keys = [];
        $lines = array_slice(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -200);
        foreach ($lines as $line) {
            $d = json_decode($line, true);
            if (!is_array($d) || strtotime((string) ($d['at'] ?? '')) < $threshold) {
                continue;
            }
            $keys[(string) ($d['code'] ?? '') . '|' . (string) ($d['message'] ?? '')] = true;
        }
        return $keys;
    }

    public static function rules(): array
    {
        return [
            '只追加不删除；清理需人工确认并归档',
            '同 code+message 在去重窗口（默认 300s）内只记一次',
            '告警文件是本地 outbox，后续由通知/工单消费',
            'critical 与 warn 都记录，页面/值班按 level 排序',
        ];
    }
}
