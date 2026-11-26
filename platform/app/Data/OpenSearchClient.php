<?php
declare(strict_types=1);

/**
 * OpenSearch 客户端（传输注入，默认禁止外连）：健康检查、物料/企业查询 DSL、bulk。
 * 部署后注入真实 HTTP transport 即接通；测试用 fake transport。
 */
final class OpenSearchClient
{
    /** @var callable(string $method,string $path,string $body,array<string,string> $headers):array{status:int,body:string} */
    private $transport;

    public function __construct(callable|null $transport = null, private readonly string $baseUrl = 'http://127.0.0.1:9200')
    {
        if (!preg_match('#^https?://#', $baseUrl)) {
            throw new InvalidArgumentException('OpenSearch 地址必须以 http(s):// 开头');
        }
        $this->transport = $transport ?? static function (string $m, string $p, string $b, array $h): array {
            throw new RuntimeException('OpenSearch transport 未配置（默认禁止外连）');
        };
    }

    /** @return array{ok:bool,status:int,error:string} */
    public function health(): array
    {
        return $this->request('GET', '/_cluster/health');
    }

    /**
     * 搜索 DSL：关键词 + 过滤 + 分页 + 排序；不含业务逻辑。
     * @param array{q?:string,filters?:array<string,string|int|float>,from?:int,size?:int,sort?:string} $params
     */
    public static function buildQuery(string $index, array $params): array
    {
        if (!preg_match('/^[a-z0-9_]+$/', $index)) {
            throw new InvalidArgumentException('非法索引名：' . $index);
        }
        $q = trim((string) ($params['q'] ?? ''));
        $size = max(1, min(100, (int) ($params['size'] ?? 24)));
        $from = max(0, min(10000, (int) ($params['from'] ?? 0)));
        $must = $q === '' ? [['match_all' => new stdClass()]] : [[
            'multi_match' => ['query' => $q, 'fields' => ['title^3', 'part_number^2', 'description'], 'type' => 'best_fields'],
        ]];
        $filter = [];
        foreach ((array) ($params['filters'] ?? []) as $field => $value) {
            if (!preg_match('/^[a-z0-9_.]+$/', (string) $field)) {
                continue;
            }
            $filter[] = ['term' => [(string) $field => $value]];
        }
        $sort = (string) ($params['sort'] ?? '_score');
        return [
            'index' => $index,
            'body' => [
                'from' => $from,
                'size' => $size,
                'query' => ['bool' => ['must' => $must, 'filter' => $filter]],
                'sort' => [$sort === '_score' ? '_score' : [$sort => ['order' => 'desc']]],
            ],
        ];
    }

    /**
     * @param array{q?:string,filters?:array<string,string|int|float>,from?:int,size?:int,sort?:string} $params
     * @return array{ok:bool,total:int,ids:array<int,int>,status:int,error:string}
     */
    public function search(string $index, array $params): array
    {
        $payload = self::buildQuery($index, $params);
        $res = $this->request('POST', '/' . $payload['index'] . '/_search', json_encode($payload['body'], JSON_UNESCAPED_UNICODE) ?: '{}');
        if (!$res['ok']) {
            return ['ok' => false, 'total' => 0, 'ids' => [], 'status' => $res['status'], 'error' => $res['error']];
        }
        $decoded = json_decode($res['body'], true);
        $hits = (array) ($decoded['hits']['hits'] ?? []);
        $ids = [];
        foreach ($hits as $hit) {
            if (isset($hit['_id']) && ctype_digit((string) $hit['_id'])) {
                $ids[] = (int) $hit['_id'];
            }
        }
        return ['ok' => true, 'total' => (int) ($decoded['hits']['total']['value'] ?? count($ids)), 'ids' => $ids, 'status' => $res['status'], 'error' => ''];
    }

    /** @return array{ok:bool,status:int,error:string} */
    private function request(string $method, string $path, string $body = ''): array
    {
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        try {
            $res = ($this->transport)($method, $path, $body, $headers);
        } catch (Throwable $e) {
            return ['ok' => false, 'status' => 0, 'error' => $e->getMessage(), 'body' => ''];
        }
        $status = (int) ($res['status'] ?? 0);
        $ok = $status >= 200 && $status < 300;
        return ['ok' => $ok, 'status' => $status, 'error' => $ok ? '' : mb_substr((string) ($res['body'] ?? ''), 0, 200), 'body' => (string) ($res['body'] ?? '')];
    }

    public static function rules(): array
    {
        return [
            'transport 必须显式注入，默认禁止外连',
            '查询 size ≤ 100、from ≤ 10000（深分页禁用，用 search_after）',
            '索引名白名单正则，过滤字段正则校验防注入',
            '集群健康失败时页面走降级策略（SearchDegradationPolicy）',
        ];
    }
}
