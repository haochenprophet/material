<?php
declare(strict_types=1);

/** Minimal BFF/API gateway: routing, auth, rate limit, uniform envelope. */
final class ApiGateway
{
    /** @var array<int,array{method:string,pattern:string,handler:callable,options:array<string,mixed>}> */
    private array $routes = [];

    public function register(string $method, string $pattern, callable $handler, array $options = []): void
    {
        $method = strtoupper(trim($method));
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) { throw new InvalidArgumentException('不支持的方法'); }
        if (!str_starts_with($pattern, '/')) { throw new InvalidArgumentException('路径必须以 / 开头'); }
        $this->routes[] = ['method' => $method, 'pattern' => $pattern, 'handler' => $handler, 'options' => $options];
    }

    /** @param array<string,mixed> $context @param array<string,mixed> $body */
    public function handle(string $method, string $path, array $context = [], array $body = []): array
    {
        $method = strtoupper($method);
        $allowed = [];
        foreach ($this->routes as $route) {
            $params = $this->match($route['pattern'], $path);
            if ($params === null) { continue; }
            $allowed[] = $route['method'];
            if ($route['method'] !== $method) { continue; }
            $opts = $route['options'];
            if (($opts['auth'] ?? false) && empty($context['user_id'])) { return $this->error(401, 'unauthorized'); }
            if (isset($opts['rate_limit']) && is_callable($opts['rate_limit']) && ($opts['rate_limit'])($context) === false) { return $this->error(429, 'rate limited'); }
            try {
                $data = ($route['handler'])($params, $context, $body);
                return ['status' => 200, 'body' => ['ok' => true, 'data' => $data]];
            } catch (Throwable $e) {
                return $this->error(500, 'internal error');
            }
        }
        if ($allowed !== []) { return $this->error(405, 'method not allowed'); }
        return $this->error(404, 'not found');
    }

    /** @return array<string,string>|null */
    private function match(string $pattern, string $path): ?array
    {
        $regex = '#^' . preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', str_replace('#', '\\#', $pattern)) . '$#';
        if (preg_match($regex, $path, $m) !== 1) { return null; }
        $out = [];
        foreach ($m as $k => $v) { if (is_string($k)) { $out[$k] = $v; } }
        return $out;
    }

    private function error(int $status, string $message): array
    {
        return ['status' => $status, 'body' => ['ok' => false, 'error' => $message]];
    }
}
