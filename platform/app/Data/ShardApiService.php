<?php
declare(strict_types=1);

/**
 * 分片域 API 路由：把规模门面/资源 API 组合成统一入口（method+path→[status,body]）。
 * 只做分发与参数校验，不直连外部服务，便于 API 层、CLI 与测试复用。
 */
final class ShardApiService
{
    public function __construct(
        private readonly ScaleApiFacade $facade,
        private readonly ScaleResourceApi $resources
    ) {
    }

    /** @return array{0:int,1:array<string,mixed>} */
    public function handle(string $method, string $path, array $query = [], array $body = []): array
    {
        $method = strtoupper(trim($method));
        $path = '/' . trim($path, '/');
        if (!str_starts_with($path, '/api/v1/')) {
            return [404, ['ok' => false, 'error' => 'route_not_found']];
        }
        $route = substr($path, strlen('/api/v1/'));
        switch ($route) {
            case 'scale/plan':
                return $method === 'GET' ? $this->facade->plan() : [405, ['ok' => false, 'error' => 'method_not_allowed']];
            case 'scale/capacity':
                return $method === 'GET' ? $this->facade->capacity() : [405, ['ok' => false, 'error' => 'method_not_allowed']];
            case 'scale/alerts':
                return $method === 'GET' ? $this->facade->alerts() : [405, ['ok' => false, 'error' => 'method_not_allowed']];
            case 'scale/kpi':
                return $method === 'GET' ? $this->facade->kpi() : [405, ['ok' => false, 'error' => 'method_not_allowed']];
            case 'scale/gate':
                return $method === 'POST' ? $this->facade->gate($body) : [405, ['ok' => false, 'error' => 'method_not_allowed']];
            case 'materials':
                return $method === 'GET' ? $this->resources->materials($query) : [405, ['ok' => false, 'error' => 'method_not_allowed']];
            case 'enterprises':
                return $method === 'GET' ? $this->resources->enterprises($query) : [405, ['ok' => false, 'error' => 'method_not_allowed']];
            case 'inventory':
                return $method === 'GET' ? $this->resources->inventory($query) : [405, ['ok' => false, 'error' => 'method_not_allowed']];
            default:
                return [404, ['ok' => false, 'error' => 'route_not_found']];
        }
    }

    public static function routes(): array
    {
        return array_merge(ScaleApiFacade::routes(), ScaleResourceApi::routes());
    }

    public static function rules(): array
    {
        return [
            '统一入口 /api/v1/*，未知路由 404，方法不符 405',
            '只读 GET + 门禁 POST，其余方法拒绝',
            '分发不含业务逻辑，业务在门面/资源 API 内',
            '不直连外部服务，dry-run 安全',
        ];
    }
}
