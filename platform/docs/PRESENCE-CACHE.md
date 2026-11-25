# 在线状态缓存（AUT-2209）

`PresenceCache`：

- TTL 心跳；
- 在线/离线；
- 在线数/列表；
- 过期清理；
- 空用户/TTL 过短拒绝；
- `driver()`：Redis 扩展存在时 `redis-ready`，否则 `memory-fallback`。

本地环境：

```text
PHP redis 扩展：未安装
redis-server：未安装
当前驱动：memory-fallback
```

说明：本轮是 Redis 不可用时的本地替代实现；未部署 Redis，不宣称 Redis 集群在线状态。

测试：`tests/presence-cache.php` 10 PASS。
