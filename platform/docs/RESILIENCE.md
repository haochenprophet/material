# 故障隔离与韧性（AUT-011）

## 已落地

`CircuitBreaker`：

```text
closed → 失败达到阈值 → open
open → 冷却时间 → half-open
half-open → 连续成功 → closed
```

能力：

- 失败阈值
- 冷却时间
- half-open 探测
- fallback
- 打开时抛 `CircuitOpenException`
- 可注入时钟（测试无需 sleep）

## 适用场景

- OpenSearch/Redis/外部供应商 API
- 支付/物流/消息队列调用
- 非核心查询降级

## 边界

- 当前为本地代码基线，未接真实熔断网关。
- 熔断不替代超时、重试、限流；四者组合使用。
