# 统一事件时间线 · 应用场景评估矩阵

> 版本：v3.72.0 · 分析日期：2026-12-10
> 原则：不是所有模块都需要时间线；只有“状态随时间推进、需要解释因果/责任/证据”的对象才接入。

## 1. 适用判断

一个模块适合时间线，需同时满足至少 3 条：

1. 有**明确对象**：问题、任务、订单、支付、售后、结算、合同、发布批次等。
2. 有**状态迁移**：创建 → 处理 → 验证 → 关闭，或 pending → paid → shipped → done。
3. 有**时间语义**：发生时间、目标时间、SLA、超期。
4. 有**行动/责任**：actor、负责人、审批人、操作者。
5. 有**证据/原因**：为什么做、怎么做、结果、附件、外部引用。
6. 有**多角色协作**：买家/卖家/平台/质检/财务/研发。

不满足的模块，例如纯聚合报表、静态目录、配置页，不强行加时间线。

## 2. 模块矩阵

状态说明：

```text
DONE      已接入统一 CuiTimeline
NEXT      下一批接入
CANDIDATE 有事件数据，但需要先补适配器/事件源
NO        不需要时间线
GAP       应有事件，但当前缺少持久化事件表
```

| # | 模块 | 事件源 | 场景 | 状态 |
|---:|---|---|---|---|
| 1 | 问题追踪 | `sc_issue_trace` | 行动/决策/风险/验证 | DONE |
| 2 | 全局问题 Trace | `sc_issue_trace` | 跨问题切换 | DONE |
| 3 | 任务中心 | `sc_task_center_trace` | 进展/状态/归属/证据 | DONE |
| 4 | 订单生命周期 | lifecycle API events | 创建/确认/支付/发货/完成 | DONE |
| 5 | 支付 | payment events | 发起/成功/失败/退款 | DONE |
| 6 | 售后 | after-sales events | 申请/审核/退款/关闭 | DONE |
| 7 | 合同 | contract events | 签署/变更/履约 | DONE |
| 8 | 结算 | settlement events | 生成/审核/打款 | DONE |
| 9 | 信用账户 | credit events | 授信/占用/释放/调整 | DONE |
| 10 | 采购需求 | requirement events | 发布/报价/关闭 | DONE |
| 11 | 发布流水线 | release events | 构建/灰度/回滚 | DONE |
| 12 | 需求中心 | demand events | 发布/审核/报价/关闭 | DONE |
| 13 | 风控事件 | risk events | 评估/命中/处置 | NEXT |
| 14 | 研发卓越审计 | `sc_rnd_excellence_event` | 评估/门禁/签署 | DONE |
| 15 | NPI 项目 | NPI events | 阶段/评审/变更 | DONE |
| 16 | 笔记本 NPI | NPI events | 试产/验证/放量 | DONE |
| 17 | 物流轨迹 | `shipment_event` | 发货/在途/签收/异常 | DONE |
| 18 | 评论/回复 | `sc_comment` | 评论、回复、层级 | DONE（动态视图，原树保留） |
| 19 | 物料详情动态 | 评论/评价 | 物料相关动态 | DONE（评论时间线） |
| 20 | 质检 | QC events | 抽检/判定/复检 | CANDIDATE |
| 21 | 批次追溯 | trace events | 生产/质检/发货 | CANDIDATE |
| 22 | 库存变动 | 无统一流水 | 入库/出库/锁定/释放 | GAP |
| 23 | 店铺运营 | 订单/售后/物流/评价/公告/活动 | 店铺动态 | DONE（聚合视图） |
| 24 | 文件审计 | audit log | 上传/下载/删除申请 | CANDIDATE |
| 25 | 用户/权限审计 | audit log | 登录/授权/提权 | CANDIDATE |
| 26 | 通知中心 | 通知投递记录 | 发送/失败/重试 | CANDIDATE |
| 27 | 搜索分析 | 点击流 | 搜索→点击 | NO（聚合分析） |
| 28 | 经营报表 | 聚合指标 | KPI 趋势 | NO（图表） |
| 29 | BOM 匹配 | 匹配结果 | 一次性计算 | NO |
| 30 | 静态目录 | 目录数据 | 无状态迁移 | NO |
| 31 | 配置中心 | 配置变更 | 审计可选 | CANDIDATE |

## 3. 已接入页面的统一行为

- 同一组件 `CuiTimeline`；
- 统一事件适配 `TimelineEvent`；
- 日期分组；
- 状态色调：ok / warn / danger / info / muted；
- actor、类型、目标、阶段等 meta；
- 空态；
- 响应式；
- `time datetime` 可访问时间；
- 支持正序/倒序、紧凑密度、限制条数。

## 4. 后续批次

### 批次 A（NEXT）

- 需求中心事件；
- 风控事件；
- 研发卓越审计；
- NPI / 笔记本 NPI 事件；
- 复用 `TimelineEvent::fromLifecycle/fromAudit`。

### 批次 B（CANDIDATE/GAP）

- 质检事件；
- 批次追溯；
- 库存流水（需新增 additive 事件表）；
- 店铺运营事件（需统一操作日志）；
- 文件/权限审计。

### 批次 C（NO）

- 报表、目录、BOM 匹配、静态配置：保持聚合/表单，不硬套时间线。

## 5. 验收标准

- 同一对象的事件必须按时间可读；
- 不丢失 actor、状态、时间、原因、证据；
- 不改变原业务状态机；
- 空态/错误态可读；
- 移动端不横向溢出；
- 可被 `tests/timeline.php` 覆盖；
- 不新增破坏性数据库操作。
