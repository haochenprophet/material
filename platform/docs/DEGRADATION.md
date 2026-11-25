# 降级与只读模式（AUT-099）

`DegradationManager`：

- 依赖注册 + 健康状态；
- 失败自动 fallback；
- normal / degraded / read_only / offline；
- 只读模式禁止写；
- 依赖降级/恢复；
- 无 fallback 抛出明确异常。

适用：

```text
搜索 → 缓存/空结果
推荐 → 热门兜底
非核心支付校验 → 人工复核
数据库压力 → 只读模式
```

测试：`tests/degradation-manager.php` 10 PASS。
