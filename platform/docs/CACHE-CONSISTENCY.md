# 缓存一致性（AUT-037）

## 本地实现

`VersionedCache`：

- `remember(key, loader, ttl)`
- 版本号文件 + 原子写缓存文件
- `invalidate(key)` 后下一次读取重载
- TTL 过期重载
- `forget(key)`
- 文件锁 + rename 原子替换

## Redis 演进

```text
key: enterprise:{id}:profile
version: enterprise:{id}:version
更新数据库 → INCR version → 下次读发现版本变化 → 重建
```

## 一致性原则

1. 先写数据库，再失效缓存。
2. 缓存值带版本；跨实例共享版本键。
3. 热点重建加互斥，避免击穿。
4. TTL 加随机抖动，避免雪崩。
5. 缓存只存可重建数据。

## 测试

`tests/versioned-cache.php`：8 PASS
