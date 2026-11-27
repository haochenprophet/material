# 问题处理统筹系统 · GitLab 研究与本站方案（2026-11-27）

## 1. GitLab 研究结论

研究来源：GitLab 官方文档主干 + GitLab 仓库模型/GraphQL 类型。

- [工作项总览](https://docs.gitlab.com/user/work_items/)
- [Issue 管理](https://docs.gitlab.com/user/project/issues/managing_issues/)
- [评论与讨论](https://docs.gitlab.com/user/discussions/)
- [内部备注](https://docs.gitlab.com/user/discussions/#add-an-internal-note)
- [To-Do](https://docs.gitlab.com/user/todos/)
- [通知](https://docs.gitlab.com/user/profile/notifications/)
- [Issue 关联](https://docs.gitlab.com/user/work_items/linked_items/)
- [Service Desk](https://docs.gitlab.com/user/project/service_desk/)
- [Issue API](https://docs.gitlab.com/api/issues/)
- [IssueLink 模型](https://gitlab.com/gitlab-org/gitlab/-/blob/master/app/models/issue_link.rb)
- [Todo 模型](https://gitlab.com/gitlab-org/gitlab/-/blob/master/app/models/todo.rb)
- [Discussion 模型](https://gitlab.com/gitlab-org/gitlab/-/blob/master/app/models/discussion.rb)

### 10 个可复用设计模式

1. **统一工作项主干 + 类型化**：不为工单/订单异常/质检/BOM/项目各建一套表。
2. **双层状态**：`state=open/closed` + `status_code`（triage/todo/in_progress/done/canceled/duplicate）。
3. **关系一等公民**：related / blocks / blocked_by / duplicate；重复单关闭并链接，不物理删除。
4. **评论三分法**：公开评论 / 内部备注 / 系统事件；内部备注永不外发。
5. **To-Do 与通知解耦**：待办是“需要我处理”的对象，通知只是投递渠道。
6. **通知分级 + 降噪**：默认只通知分配、@、SLA 风险、客户重开；其余摘要。
7. **渠道适配器 intake**：Web / 客服工单 / 评论 / 消息 / 订单 / 质检 / BOM / API 统一落到问题主干。
8. **去重提示 + 人工确认**：相似问题提示、幂等键、人工关联/判重，不自动合并。
9. **SLA 快照**：建单时锁定策略，改策略不污染历史；暂停/升级留痕。
10. **列表即工作台**：过滤、已保存视图、右侧详情、批量操作、分诊台。

GitLab 的 Issue 原生没有 SLA；Incident 的 escalation policies 可作为超时升级参考。GitLab 是项目/组 RBAC，本平台需要叠加“买家/卖家/商家/企业 + 订单/批次/项目对象”的 ABAC/ACL。

## 2. 本站目标架构

```text
渠道 intake
  web / support ticket / comment / message / order / qc / bom / api
        │
        ▼
  PdoIssueRepository
  统一问题主干 sc_issue
  类型 · 来源 · 角色 · 对象 · 优先级 · 严重度 · SLA
        │
  ┌─────┼────────────┬──────────────┐
  ▼     ▼            ▼              ▼
备注   事件时间线   关系图        待办/通知
notes  events       links         todo/outbox
```

### 角色与范围

- 买家 / 卖家 / 商家 / 企业：提交并跟踪本主体相关问题；
- 平台管理员：全量分诊、分派、状态、优先级、关联、内部备注；
- 当前实现以 RBAC + reporter/assignee/watcher 访问控制为 MVP；
- 下一阶段增加订单/项目参与方 ACL 与机密字段白名单。

## 3. MVP 已落地

### 数据表（086，additive DDL）

- `sc_issue`：统一问题主干，含 issue_no、类型、scope、来源、优先级、严重度、状态、SLA、幂等键；
- `sc_issue_note`：public / internal / system 备注；
- `sc_issue_event`：append-only 时间线；
- `sc_issue_link`：related / duplicate / blocks / blocked_by；
- `sc_issue_watcher`：关注者；
- `sc_todo`：分派/处理待办。

迁移文件：[086_issue_management.sql](<material/platform/database/086_issue_management.sql>)
执行前已创建数据库备份：`storage/backups/mats_backup_20261127_110359.sql`（只增表，不删除）。

### 页面与路由

| 路由 | 作用 |
|---|---|
| `/issues` | 问题中心：KPI、提交问题、筛选、列表、我的待办 |
| `/issues/{id}` | 问题详情：描述、来源、时间线、公开/内部回复、状态、分派、优先级、关联、关注 |
| `/admin/issues` | 管理员问题中心 |
| `/support` | 工单提交后自动同步为问题 |
| `/comments` | 管理员可将评论“转问题” |
| `/messages` | 消息/会话作为来源渠道（表单入口） |

### 关键代码

- [PdoIssueRepository.php](<material/platform/app/Repository/PdoIssueRepository.php>)：建单、列表、SLA、分派、状态机、评论、关联、待办、通知；
- [issues.php](<material/platform/views/pages/issues.php>)：问题中心；
- [issue-detail.php](<material/platform/views/pages/issue-detail.php>)：问题详情；
- [CommentText.php](<material/platform/app/Data/CommentText.php>)：安全文本/链接；
- [086_issue_management.sql](<material/platform/database/086_issue_management.sql>)：数据结构。

### 权限

`issue.view` / `issue.create` 已加入 RBAC：

- buyer、seller、qc、finance 可查看/提交；
- admin 拥有全量管理权限；
- 只有管理员可改状态、分派、优先级、关联；
- 内部备注仅管理员可见；
- 非管理员只能看到自己 reporter/assignee/watcher 的问题。

### SLA 规则

```text
优先级：urgent 2h / high 8h / normal 24h / low 72h
严重度：S1 2h / S2 8h / S3 24h / S4 72h
取两者较短值作为首次 SLA 截止
```

状态机由服务层校验，不靠前端直接改；`done/canceled/duplicate` 自动关闭。

## 4. 下一步优化路线

### P1

- 独立分诊台 `/intake`：未分派队列 + 相似问题 + 一键分派；
- 看板 `/issues/board`：status/queue/assignee 列 + WIP 限制；
- 路由规则与队列（按类型/来源/客户等级/订单金额/关键词）；
- SLA 暂停（等待客户/物流/质检）+ 升级阶梯；
- 合并重复单（迁移评论/附件/关注，非删除）；
- 保存视图、批量操作、CSAT；
- 订单/质检/BOM/项目对象 ACL。

### P2

- 预聚合指标：FRT、MTTR、SLA 达成率、重开率、账龄、来源分布、改派率；
- 邮件/IM intake 与退信隔离；
- AI 分类/摘要/相似推荐；
- Webhook/事件流、分区归档。

## 5. 验收

```text
issue-management：16 PASS / 0 FAIL
a11y：69 PASS / 0 FAIL
verify.php：1,110 PASS / 0 FAIL
release-check.php：READY
```

已实测：

- 创建问题 → 自动问题号 / SLA；
- 分派 → 状态 todo + 待办；
- 公开回复 / 内部备注；
- in_progress → done 关闭；
- 关联问题；
- 工单自动进入问题中心；
- 评论页管理员“转问题”入口。

## 6. 安全边界

- 086 仅 `CREATE TABLE IF NOT EXISTS`，无 DROP/DELETE/UPDATE；
- 执行前已备份；
- 测试写入了 1 条 UI 测试问题；
- 未删除旧工单/评论/消息；
- 后续迁移按 `DATABASE-DELETE-POLICY.md` 评审。
