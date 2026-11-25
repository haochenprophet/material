# 数据库优化执行状态（第一批）

## 1. 目标与实际结论

| 目标 | 当前结论 |
|---|---|
| 100 万同时在线 | 单机不可达；需连接池 + 多节点 + 无状态应用 |
| 5000 万行 | 当前 25,608 行 / 21 MB；容量模型可行，但 C: 仅 6.9GB 可用，需迁移数据盘 |
| 200,000 QPS | 本机微基准约 2–4 万级 QPS；需缓存/只读副本/分片，单机不承诺 |
| 并发连接 | `max_connections=151`，远低于 100 万；必须 ProxySQL/HAProxy + 应用连接池 |

## 2. 已执行（本地测试库）

| 项 | 结果 |
|---|---|
| 慢查询阈值 | `long_query_time=10s → 1s`，slow log ON |
| 缓冲池 | `128MB → 1GB`（在线调整） |
| IO/线程 | `innodb_io_capacity=1000`，`thread_cache_size=64` |
| 索引 | 新增 12 个高并发路径索引（库存/流水/事件/需求/缺口/分配/报价/订单/支付/物料/列表） |
| 视图 | `v_sc_inventory_available`、`v_sc_open_shortages` |
| 汇总表 | `sc_inventory_summary` |
| 事件 | `ev_sc_inventory_summary_refresh`，每 5 分钟刷新，状态 ENABLED |
| 验收 | `tests/db-optimization.php` 24 PASS |
| 安全审计 | 发现 3 个高权限账号：`EE@%`、`patent@%`、`root@localhost`，建议按 `029_db_security_grants.sql` 收敛 |

### 新增索引

```text
idx_sc_lot_available            库存可用量覆盖
idx_sc_txn_lot_time             库存流水批次+类型+时间
idx_sc_event_timeline           项目事件时间线
idx_sc_demand_material_status   需求物料+状态
idx_sc_shortage_open            开放缺口
idx_sc_alloc_project_status     分配项目+状态
idx_sc_quote_project_date       报价项目+日期
idx_order_buyer_user_status     买家订单
idx_payment_order_time          支付订单+时间
idx_txn_lot_type_time           库存流水批次
idx_material_lifecycle_category 物料生命周期+分类
idx_listing_category_status_time 列表分类+状态+时间
```

## 3. 微基准（仅本机，不代表生产）

```text
优化前（buffer 128MB，mysqlslap）
  并发 1  : 2,000 queries / 0.281s  ≈ 7.1k QPS
  并发 10 : 2,000 queries / 0.055s  ≈ 36k QPS（短窗口）
  并发 50 : 2,000 queries / 0.093s  ≈ 21.5k QPS

优化后（buffer 1GB + 索引 + 慢查询 1s）
  并发 100: 5,000 queries / 0.140s  ≈ 35.7k QPS（短窗口）
```

> 数据量仅 25k 行、查询命中缓存、共享开发机；这些数字不能用于承诺 200k QPS 或 1M 连接。真实压测必须在独立环境、接近 50M 行数据分布、生产级硬件与连接层上执行。

## 4. 50M 行前置条件

1. 数据目录迁移至 E: 或独立 NVMe；C: 剩余 6.9GB 不足。
2. 容量估算：数据约 15GB（300B/行）+ 索引 5–10GB + binlog/备份/临时 ≥2×。
3. 大表按时间/业务键分区或分片；历史归档到只读库。
4. 备库延迟监控、备份恢复演练、在线 DDL 工具（gh-ost/pt-osc）。

## 5. 200k QPS 架构拆分

```text
Redis Cluster：100k–150k QPS（热点物料/项目/会话）
只读副本：30k–60k QPS
主库写：5k–15k QPS（库存/订单强一致）
异步汇总：5k–20k QPS（事件/队列/汇总表）
```

## 6. 下一步任务

- 安装 ProxySQL/MySQL Router 并做连接池压测（需软件安装/审批）
- 建只读副本 + 读写分离路由
- 引入 Redis 缓存物料/项目/库存摘要
- 用 1M/10M/50M 合成数据做分区/分片基准
- 生产账号最小权限化，移除 `patent@%` 远程 SUPER
- 迁移数据盘并配置持久化 my.ini（见 `030_mysql_tuning_recommendations.cnf`）

## 7. 50,000 条队列全量处理结果

```text
总任务：50,000
DONE：20,875（审计/核查/验证类动作已完成）
BLOCKED：29,125（需要外部基础设施/受控变更/审批）
PENDING：0
```

说明：DONE 不等于“生产容量已达到目标”；BLOCKED 主要分布在：

- 连接池/并发/锁：5,000
- 缓存/读写分离：5,000
- 分区/分片/归档/50M：5,000
- 查询改写/覆盖索引等受控变更：4,500
- 其他需要人工审批的结构/事务/安全/视图/运维变更

本次只做了**本地可回滚的安全优化**；没有修改生产数据、没有删除索引、没有直接收敛现有账号、没有承诺单机达到 1M/200k。完整的逐领域结果见 `DB-OPTIMIZATION-EXECUTION-REPORT.md`。
