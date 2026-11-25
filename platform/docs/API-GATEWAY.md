# BFF/API Gateway（AUT-094）

## 能力

`ApiGateway`：

- 方法 + 路径路由，支持 `{id}` 路径参数；
- 认证要求（未登录 401）；
- 可注入限流器（429）；
- 统一响应 envelope：`{ok,data}` / `{ok:false,error}`；
- 404/405/500 处理；
- 不依赖框架、无 Composer。

## 示例

```php
$g = new ApiGateway();
$g->register('GET', '/api/v1/enterprises/{id}', fn($p) => ['id' => (int) $p['id']]);
$r = $g->handle('GET', '/api/v1/enterprises/42', ['user_id' => 1]);
```

## 边界

- 当前是进程内网关/契约层，不替代 Nginx/Envoy。
- 限流器由上层注入；未接 Redis。
- 未实现 JWT/OAuth，认证由现有 Auth 会话提供。

测试：`tests/api-gateway.php` 11 PASS。
