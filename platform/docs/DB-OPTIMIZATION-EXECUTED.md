# 数据库优化执行记录（本轮）

## 已执行

- 50,000 条数据库能力任务生成并全部检查：
  - `31,059 done`
  - `11,101 issue`（按表去重约 653 个表-能力单元）
- 任务分发给 3 个执行代理（schema/query/lifecycle）+ external 目录代理：
  - [DB-TASK-DISTRIBUTION.md](DB-TASK-DISTRIBUTION.md)
- 新增能力读模型：
  - `v_order_lifecycle`
  - `v_inventory_reservation_summary`
- 新增 5 个运营索引：
  - payment(status,created_at)
  - refund(status,created_at)
  - payout(status,created_at)
  - payment_callback(process_status,received_at)
  - reconciliation_item(status,biz_date)
- 执行 056 增量索引批次（ADD ONLY，不删索引）：
  - 16 个外键预备索引；
  - `legacy_part` 搜索/品类索引；
  - listing/material/listing_review 列表索引；
  - 2 个已验重唯一键；
  - `legacy_part` ngram FULLTEXT。
- Outbox claim 查询改为 `ORDER BY available_at,id` + MySQL `FOR UPDATE SKIP LOCKED`，减少主键倒序扫。

## 验证

- `db-capability.php`：16 PASS
- `outbox.php`：9 PASS
- 迁移文件：48
- 数据库对象：161（156 表 + 5 视图）

## 未执行（需人工/评审）

- 外键约束、CHECK 约束、CASCADE 改向；
- 删除/重建索引、删除数据；
- 租户列回填与强制租户谓词（涉及历史数据）；
- 分区/归档；
- 外部 dump 直导生产。

## Agent 文档

- [DB-AGENT-SCHEMA.md](DB-AGENT-SCHEMA.md)
- [DB-AGENT-QUERY.md](DB-AGENT-QUERY.md)
- [DB-AGENT-LIFECYCLE.md](DB-AGENT-LIFECYCLE.md)
- [DB-AGENT-EXTERNAL.md](DB-AGENT-EXTERNAL.md)
- [DB-CAPABILITY.md](DB-CAPABILITY.md)
