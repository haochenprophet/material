# 分布式物料管理系统架构调研（Cycle 1）

## 1. 现状

- 模块化单体：项目/需求/报价/BOM/库存/生产/质检/供应商/企业/财务
- 数据层：MySQL 8.0，124 对象；本地单机
- 一致性：核心库存/订单/财务依赖本地事务与幂等键
- 集成：缺少事务性事件出口、消费者幂等、重试/死信、跨服务补偿

## 2. 分布式目标模型

```text
领域模块（项目/物料/交易/库存/财务/企业）
  ↓ 本地事务 + Outbox
integration_outbox
  ↓ Publisher
MQ / Event Bus（可替换本地 worker）
  ↓ 消费者（幂等）
搜索索引 / 缓存 / BI / 通知 / 对账
```

### 关键原则

1. **本地事务只写业务表 + outbox**，不在事务内发远程消息。
2. 消费者按 `event_key` 幂等；至少一次投递 + 去重表。
3. 失败重试 + 指数退避 + 死信/人工干预。
4. 跨域流程用 Saga/补偿，不做分布式两阶段提交。
5. 读写分离、OpenSearch、Redis 是可插拔适配器，不是领域核心依赖。
6. 多租户/企业隔离在应用层强制 `enterprise_id/org_id`。
7. 所有对外集成有契约测试与回放。

## 3. 本轮落地

- `035_distributed_outbox.sql`：`integration_outbox`
  - event_key 唯一
  - status pending/processing/published/failed
  - attempts、available_at、last_error
  - claim/发布/失败重试仓储
- `tests/outbox.php` 8 PASS
- 尚未接入真实 MQ；当前为本地可靠事件基线

## 4. 业务/技术模型覆盖

| 模型 | 支持路径 |
|---|---|
| B2B 采购/寻源 | 需求→RFQ→报价→合同→订单 |
| 企业多租户 | enterprise/member/org_id |
| 卖家店铺/商品 | listing/material/store |
| 供应链履约 | 库存/生产/质检/领料/退料 |
| 财务累计 | sales_order/settlement/finance repository |
| 平台商业化 | 佣金/服务费/订阅/线索（规划） |
| 数据分析 | 事件 outbox → BI/搜索 |
| 高并发 | 缓存/副本/分片/连接池（后续） |
| 安全合规 | RBAC/审计/租户隔离/删除确认 |

## 5. 下一轮优先级

1. 消费者幂等表与 worker
2. 业务事务写入 outbox 的示例（订单支付事件）
3. Saga 补偿状态机
4. 索引导出/缓存失效事件
5. 事件回放与死信
