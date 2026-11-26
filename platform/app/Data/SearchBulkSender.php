<?php
declare(strict_types=1);

/**
 * OpenSearch bulk 发送器：构造请求头/超时/重试元数据，实际网络调用由注入的 transport 执行。
 * 默认 transport 直接抛异常，避免误连真实集群；上线时注入 HTTP 客户端。
 */
final class SearchBulkSender
{
    /** @var callable(string $method,string $path,string $body,array<string,string> $headers):array{status:int,body:string} */
    private $transport;

    /**
     * @param callable|null $transport
     */
    public function __construct(callable|null $transport = null, private readonly string $endpoint = 'http://127.0.0.1:9200')
    {
        $this->transport = $transport ?? static function (string $m, string $p, string $b, array $h): array {
            throw new RuntimeException('未配置 OpenSearch transport（禁止默认外连）');
        };
        if (!preg_match('#^https?://#', $endpoint)) {
            throw new InvalidArgumentException('OpenSearch 地址必须以 http(s):// 开头');
        }
    }

    /**
     * 发送一个 bulk 请求。
     * @param array{body:string,lines:int,bytes:int,actions:array<string,int>} $bulk
     * @return array{ok:bool,status:int,error?:string,bytes:int,lines:int}
     */
    public function send(array $bulk): array
    {
        if (($bulk['body'] ?? '') === '') {
            return ['ok' => true, 'status' => 200, 'bytes' => 0, 'lines' => 0];
        }
        $headers = [
            'Content-Type: application/x-ndjson',
            'Accept: application/json',
            'X-Request-Id: ' . (defined('APP_REQUEST_ID') ? APP_REQUEST_ID : 'cli-' . getmypid()),
        ];
        try {
            $res = ($this->transport)('POST', '/_bulk', (string) $bulk['body'], $headers);
        } catch (Throwable $e) {
            return ['ok' => false, 'status' => 0, 'error' => $e->getMessage(), 'bytes' => (int) ($bulk['bytes'] ?? 0), 'lines' => (int) ($bulk['lines'] ?? 0)];
        }
        $status = (int) ($res['status'] ?? 0);
        $body = (string) ($res['body'] ?? '');
        $ok = $status >= 200 && $status < 300;
        if ($ok && $body !== '') {
            $decoded = json_decode($body, true);
            if (is_array($decoded) && ($decoded['errors'] ?? false) === true) {
                $ok = false;
            }
        }
        return ['ok' => $ok, 'status' => $status, 'error' => $ok ? '' : mb_substr($body, 0, 200), 'bytes' => (int) ($bulk['bytes'] ?? 0), 'lines' => (int) ($bulk['lines'] ?? 0)];
    }

    /** @param array<int,array> $ops */
    public function sendOps(array $ops): array
    {
        return $this->send(SearchBulkBuilder::build($ops));
    }

    public static function rules(): array
    {
        return [
            'transport 必须显式注入，默认禁止外连（测试/误用安全）',
            '2xx 且 body.errors=false 才算成功',
            '请求头带 X-Request-Id 便于与平台日志串联',
            '超时与转发由 transport 负责（建议 3s 连接 / 10s 读）',
        ];
    }
}
