<?php
declare(strict_types=1);

/**
 * 搜索埋点：规范化事件（query/click/zero_result），含采样与 PII 剔除。
 * 只构造事件，不发送；发送由 outbox/埋点 SDK 负责。
 */
final class SearchEventLogger
{
    public const EVENTS = ['search_query', 'result_click', 'zero_result'];

    /**
     * @param array{event:string,query?:string,surface?:string,result_id?:int,position?:int,user_hash?:string} $input
     * @return array{ok:bool,event:array<string,mixed>|null,reason:string}
     */
    public static function build(array $input, float $sampleRate = 1.0): array
    {
        if ($sampleRate < 0 || $sampleRate > 1) {
            throw new InvalidArgumentException('采样率必须在 0–1');
        }
        $event = (string) ($input['event'] ?? '');
        if (!in_array($event, self::EVENTS, true)) {
            return ['ok' => false, 'event' => null, 'reason' => 'unknown_event'];
        }
        if ($sampleRate < 1.0) {
            // 采样：按 query+event 稳定哈希，便于复现
            $seed = md5($event . '|' . (string) ($input['query'] ?? '') . '|' . (string) ($input['user_hash'] ?? ''));
            $bucket = hexdec(substr($seed, 0, 4)) / 65535;
            if ($bucket > $sampleRate) {
                return ['ok' => false, 'event' => null, 'reason' => 'sampled_out'];
            }
        }
        $query = self::sanitize((string) ($input['query'] ?? ''));
        $payload = [
            'event' => $event,
            'query' => $query,
            'query_len' => mb_strlen($query),
            'surface' => (string) ($input['surface'] ?? 'search'),
            'result_id' => (int) ($input['result_id'] ?? 0),
            'position' => (int) ($input['position'] ?? 0),
            'user_hash' => substr(hash('sha256', (string) ($input['user_hash'] ?? 'anon')), 0, 16),
            'ts' => date('c'),
        ];
        return ['ok' => true, 'event' => $payload, 'reason' => 'ok'];
    }

    /** 去掉邮箱/手机/长数字，避免把 PII 写进埋点 */
    public static function sanitize(string $query): string
    {
        $q = preg_replace('/[\w.+-]+@[\w.-]+\.\w+/u', '[email]', $query) ?? $query;
        $q = preg_replace('/\b1[3-9]\d{9}\b/', '[phone]', $q) ?? $q;
        $q = preg_replace('/\b\d{15,19}\b/', '[id]', $q) ?? $q;
        return mb_substr(trim($q), 0, 120);
    }

    /** 埋点上报门槛：仅高价值事件全量，其余按比例 */
    public static function sampleRateFor(string $event): float
    {
        return match ($event) {
            'zero_result' => 1.0,
            'result_click' => 0.5,
            'search_query' => 0.2,
            default => 0.0,
        };
    }
}
