<?php
declare(strict_types=1);

/**
 * 店铺与商品 API（M04 F06）：method+path → [status,payload]，供 Api.php/CLI/测试复用。
 *
 * - GET  /api/v1/directory/shops                        店铺列表（游标）
 * - GET  /api/v1/directory/shops/{slug}/products        店铺商品（游标）
 * - GET  /api/v1/directory/products                     商品列表（q/category/brand/status/cursor）
 * - GET  /api/v1/directory/products/{id}                商品详情
 * - POST /api/v1/directory/products                     商品幂等 upsert
 */
final class StoreProductDirectoryApi
{
    public function __construct(private readonly StoreProductDirectoryService $service)
    {
    }

    /** @return array{0:int,1:array<string,mixed>} */
    public function handle(string $method, string $path, array $query = [], array $body = []): array
    {
        $method = strtoupper(trim($method));
        $path = '/' . trim($path, '/');
        if ($path === '/api/v1/directory/shops') {
            if ($method === 'GET') { return $this->respond($this->service->safeStores($query)); }
            return $this->methodNotAllowed();
        }
        if (preg_match('#^/api/v1/directory/shops/([^/]+)/products$#', $path, $m) === 1) {
            if ($method !== 'GET') { return $this->methodNotAllowed(); }
            return $this->respond($this->service->safeStoreProducts(rawurldecode($m[1]), $query));
        }
        if ($path === '/api/v1/directory/products') {
            if ($method === 'GET') { return $this->respond($this->service->safeProducts($query)); }
            if ($method === 'POST') {
                $result = $this->service->safeUpsert($body);
                $status = $result['ok'] && ($result['data']['created'] ?? false) ? 201 : 200;
                return $this->respond($result, $status);
            }
            return $this->methodNotAllowed();
        }
        if (preg_match('#^/api/v1/directory/products/(\d+)$#', $path, $m) === 1) {
            if ($method !== 'GET') { return $this->methodNotAllowed(); }
            return $this->respond($this->service->safeProduct((int) $m[1]));
        }
        return [404, ['data' => null, 'error' => ['code' => 'route_not_found', 'message' => '接口不存在']]];
    }

    /** @param array{ok:bool,data:mixed,error:?array<string,mixed>} $result */
    private function respond(array $result, int $okStatus = 200): array
    {
        if ($result['ok']) {
            return [$okStatus, ['data' => $result['data'], 'error' => null]];
        }
        $error = $result['error'] ?? ['code' => 'internal', 'message' => '服务异常', 'status' => 500];
        return [(int) ($error['status'] ?? 503), ['data' => null, 'error' => ['code' => (string) $error['code'], 'message' => (string) $error['message']]]];
    }

    /** @return array{0:int,1:array<string,mixed>} */
    private function methodNotAllowed(): array
    {
        return [405, ['data' => null, 'error' => ['code' => 'method_not_allowed', 'message' => '方法不允许']]];
    }

    public static function routes(): array
    {
        return [
            ['method' => 'GET', 'path' => '/api/v1/directory/shops', 'purpose' => '店铺列表（游标分页）'],
            ['method' => 'GET', 'path' => '/api/v1/directory/shops/{slug}/products', 'purpose' => '店铺在售商品'],
            ['method' => 'GET', 'path' => '/api/v1/directory/products', 'purpose' => '商品列表（筛选/游标）'],
            ['method' => 'GET', 'path' => '/api/v1/directory/products/{id}', 'purpose' => '商品详情'],
            ['method' => 'POST', 'path' => '/api/v1/directory/products', 'purpose' => '商品幂等 upsert'],
        ];
    }

    public static function rules(): array
    {
        return [
            '统一响应 {data,error}；错误含 code/message，不泄漏 SQL',
            'GET 参数 q/category/brand/store_slug/status/cursor/limit；limit 1–100',
            'POST 以 (store_id, part_no) 幂等：新建 201，重复 200 同一 id',
            '未知路由 404，方法不符 405；鉴权与限流由 Api 层统一处理',
        ];
    }
}
