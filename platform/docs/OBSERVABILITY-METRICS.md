# 可观测性：指标注册表（AUT-098）

## 能力

`MetricsRegistry`：

- counter / gauge / observation；
- 标签隔离；
- p50/p95/p99 摘要；
- Prometheus 文本输出；
- 负观测、空指标名拒绝；
- 无外部依赖。

## 接入建议

```php
$metrics->increment('http_requests_total', 1, ['method' => 'GET']);
$metrics->observe('request_ms', $elapsed);
$metrics->gauge('queue_depth', $pending);
```

输出可接入 `/metrics` 适配器或 Prometheus exporter；当前为进程内基类，不改变现有监控。

## 边界

- 不替代 Prometheus/Grafana。
- 进程内数据非持久化，重启清零。
- 正式接入需要定时导出/推送。

测试：`tests/metrics-registry.php` 9 PASS。
