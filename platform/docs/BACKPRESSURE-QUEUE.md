# 异步削峰与背压（AUT-154）

`BackpressureQueue`：

- 有界队列（容量上限）；
- 队列满触发背压拒绝；
- 批量 drain/process；
- 失败重试，超过次数进入死信；
- 死信重投；
- 统计 pending/dead/enqueued/processed/capacity；
- 无外部依赖。

## 适用

```text
搜索索引异步更新
消息/通知异步发送
报表快照异步生成
外部物流/支付回调削峰
```

## 边界

- 进程内队列；正式部署需 Redis/MQ 持久化。
- 死信需要人工/定时重放。
- 不替代 Outbox 事务一致性。

测试：`tests/backpressure-queue.php` 11 PASS。
