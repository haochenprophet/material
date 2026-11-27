# 问题中心全功能验收报告（2026-11-27）

## 1. 验收结论

问题中心已完成从“列表 + 详情”到“全栈问题治理工作台”的整合，并通过最终测试与发布检查。

- 问题主干、5W2H、Trace、SLA、路由、参与方、附件、CSAT、通知、批量、保存视图、报告、CSV、API 均已贯通。
- 500 条代码优化方案、100 条数据库优化方案已产出并纳入版本库。
- 全站业务页面已提供统一“问题反馈”入口，问题来源带入 `source_channel/source_ref_type/source_ref_id`。
- 所有变更均为 additive；未删除任何问题、评论、消息、工单或附件数据。

## 2. 全栈事实

| 项 | 数值 |
|---|---:|
| PHP 文件 | 629 |
| 静态 SQL | 979 |
| 动态 SQL | 328 |
| 数据库对象 | 204 |
| code-audit findings | 66（critical/high/medium 0） |
| 问题数据 | 6 个问题、7 条 Trace、1 条回复、20+ 事件 |

## 3. 方案交付

- [全栈分析](ISSUE-CENTER-FULLSTACK-ANALYSIS.md)
- [代码优化 500 条](ISSUE-CENTER-CODE-OPTIMIZATION-500.md)
- [数据库优化 100 条](ISSUE-CENTER-DB-OPTIMIZATION-100.md)

500 条代码方案按 50 个业务模块 × 10 类优化生成；100 条数据库方案按 10 类主题 × 10 项生成。已在问题中心按 P0→P1 分批落地。

## 4. 已落地能力矩阵

| 领域 | 能力 | 状态 |
|---|---|---|
| 入口 | 全站问题反馈 FAB、客服/评论/消息/订单/项目/质检/BOM/售后/结算/风控/库存入口 | 完成 |
| 提报 | 5W2H 七维、相似问题、自动首条 Trace | 完成 |
| 分流 | 默认队列路由、管理员分派、参与方 | 完成 |
| 流程 | triage/todo/in_progress/waiting/verifying/done、重开、重复关联 | 完成 |
| 闭环 | 5W2H 门禁、验证、强制关闭留痕、CSAT 邀请/评价 | 完成 |
| Trace | 14 列编辑、筛选、正倒序、软删除、自动种子、ISS 行链接 | 完成 |
| SLA | 截止计算、暂停/恢复、L1–L3 升级扫描 | 完成 |
| 协作 | 参与方角色、关注者、通知 outbox、待办 | 完成 |
| 附件 | 图片/视频/PDF/文档、公开/内部 | 完成 |
| 列表 | KPI 动态筛选、保存视图、批量处理、5W2H/Trace 徽标 | 完成 |
| 报告 | 结构拆解、Trace 执行、日指标预聚合、CSV 43 列 | 完成 |
| API | `GET/POST /api/v1/issues`、详情、请求审计 | 完成 |
| 安全 | RBAC、CSRF、站内跳转、附件 MIME/魔数、API Bearer | 完成 |

## 5. 数据库迁移

已应用/存在：

```text
086 问题主干与协作
088 记录身份读模型
089 5W2H
090 Trace
091 SLA 暂停/CSAT/保存视图
092 参与方
093 API 请求审计
094 附件
095 日指标预聚合
```

迁移台账：

- 090 已登记；
- 089、091–095 为本地 additive 执行，生产前仍需补登 `sc_migration_ledger` 并人工确认；
- 应用前备份：
  - `mats_backup_20261127_144036.sql`
  - `mats_backup_20261127_172236.json`
  - `mats_backup_20261127_173143.json`
  - `mats_backup_20261127_174101.json`

## 6. 最终验证

```text
issue-operations： 23 PASS / 0 FAIL
issue-center-ui：  48 PASS / 0 FAIL
issue-trace：      21 PASS / 0 FAIL
issue-5w2h：       10 PASS / 0 FAIL
issue-management： 18 PASS / 0 FAIL
a11y：             78 PASS / 0 FAIL
db-php-consistency：13 PASS / 0 FAIL
db-live：           6 PASS / 0 FAIL
db-optimization：  24 PASS / 0 FAIL
verify.php：    1,118 PASS / 0 FAIL
release-check：    READY
code-audit：       critical 0 / high 0
```

## 7. 页面入口

```text
/issues               问题工作台
/issues/new           提报
/issues/board         看板
/issues/report        报告（含日指标）
/issues/trace         全局问题追踪
/issues/{id}          详情工作台
/issues/{id}/track    5W2H 追踪与闭环
/issues/{id}/trace    Trace 表格
/issues/csat?token=…  满意度评价
/api/v1/issues        问题 API
```

## 8. 剩余路线（非阻塞）

- 500 条方案中 P1/P2 的模块级入口/通知/指标细化继续按队列推进；
- 100 条数据库方案的生产迁移评审与台账补登；
- 附件病毒扫描、对象级 ACL、CSAT 趋势报表、保存视图公开分享为后续增强；
- 全量 500/100 项不是一次性生产变更，按迁移与发布流程分批执行。
