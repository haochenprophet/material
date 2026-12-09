# 哈希链并发与链头锁方案（G4 评估稿）

> 状态：评估稿，未改代码。目标：避免 `lastEventHash` 读取与 INSERT 之间的链分叉。
> **重要**：本文不是“已实现”证据；当前无链头行锁、无双连接测试，REQ-EXC-132 仅为文档/审计交付，不得据此宣称并发已解决。
> **迭代 113 更新**：链头表/行锁已实现（REQ-EXC-133），SQLite 双连接测试已通过；MySQL 实库锁等待仍待预发验证。
> 关联：`RND-AUDIT-ATOMICITY-DESIGN.md`、REQ-EXC-127/129/131。

## 1. 问题

`appendEvent` 流程：`lastEventHash()` → 计算 `row_hash` → INSERT。若两个事务同时读到同一链头，会写入两条相同 `prev_hash` 的事件，`verifyEventChain()` 事后失败。
strict 下 `lastEventHash` 读取失败已改为抛错（REQ-131），但读取成功后的并发窗口仍存在。

## 2. 数据库差异

| 库 | 现状 | 风险 | 建议 |
|---|---|---|---|
| MySQL 8 | `SELECT ... FOR UPDATE` 锁最后一行 | 空表无行可锁；READ COMMITTED 下可能无 gap lock | 事务内 `GET_LOCK('rnd_excellence_event_chain', 5)` + `RELEASE_LOCK` |
| SQLite | 写事务/库锁串行 | 默认 busy 立即失败；WAL 下读写并发 | 设置 `busy_timeout`，写事务内完成链头+INSERT |
| 旧库 | 缺表时 strict 抛错 | 决策回滚 | 迁移/升级脚本先行 |

## 3. 方案对比

| 方案 | 优点 | 缺点 | 建议 |
|---|---|---|---|
| A. 事务内链头锁 | 改动小、强一致 | 依赖 DB 锁语义；MySQL 空表/隔离级别坑 | **首选**，MySQL 用 advisory lock |
| B. outbox 异步 | 决策不被审计阻塞 | 审计延迟、需 worker/补偿 | 后续 |
| C. 单写队列 | 链严格串行 | 架构重、单点 | 不采用 |

## 4. SQLite 两连接测试（可自动化）

1. 文件型 SQLite（非 `:memory:`），建事件表；
2. 连接 A 开启事务并插入一条事件但不提交；
3. 连接 B 设置 `busy_timeout=200` 后尝试 `appendEvent`；
4. 断言：B 超时/失败或串行等待，不得两条相同 `prev_hash`；
5. 提交后 `verifyEventChain` 必须通过。

## 5. MySQL 验证（需人工窗口）

- 预发建事件表，事务 A `GET_LOCK` 后插事件，事务 B 等待；
- 验证 B 在超时后失败而非写入；
- 检查 `SHOW ENGINE INNODB STATUS` 无死锁累积。

## 6. 验收

- 并发 P0：两连接不产生分叉链；
- strict：冲突/超时→决策回滚，用户看到通用错误；
- 非 strict：冲突降级为丢审计+告警，不阻塞决策（现状）；
- 监控：`verifyEventChain` 定时任务 + 告警。
