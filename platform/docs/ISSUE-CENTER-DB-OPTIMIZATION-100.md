# 问题中心数据库优化方案 · 100 条

> 覆盖问题主干、5W2H、Trace、业务对象、SLA、路由、ACL、附件、通知、指标与治理。
> 状态：APPLIED=已应用；REVIEW=迁移评审；PLANNED=路线。

| ID | 分类 | 优化项 | 优先级 | 状态 |
|---|---|---|---|---|
| IC-D001 | 问题主干与事件 | sc_issue 复合索引 (state,status_code,priority,sla_due_at) 覆盖列表 | P0 | APPLIED |
| IC-D002 | 问题主干与事件 | sc_issue (assignee_user_id,state,updated_at) 覆盖我的问题 | P0 | APPLIED |
| IC-D003 | 问题主干与事件 | sc_issue (scope_type,owner_party_id,state,created_at) 覆盖主体范围 | P0 | APPLIED |
| IC-D004 | 问题主干与事件 | sc_issue (source_ref_type,source_ref_id) 唯一化来源去重 | P0 | APPLIED |
| IC-D005 | 问题主干与事件 | sc_issue (updated_at,id) keyset 分页 | P0 | APPLIED |
| IC-D006 | 问题主干与事件 | sc_issue_note (issue_id,note_type,created_at) 评论/内部备注分页 | P0 | APPLIED |
| IC-D007 | 问题主干与事件 | sc_issue_event (issue_id,id) 时间线 keyset | P0 | APPLIED |
| IC-D008 | 问题主干与事件 | sc_issue_event (event_type,created_at) 事件统计 | P0 | APPLIED |
| IC-D009 | 问题主干与事件 | sc_issue_link 双向关系与唯一约束 | P0 | APPLIED |
| IC-D010 | 问题主干与事件 | sc_issue_watcher (user_id,issue_id) 我的关注 | P0 | APPLIED |
| IC-D011 | 5W2H 与闭环 | sc_issue_5w2h PRIMARY(issue_id) 1:1 约束 | P0 | APPLIED |
| IC-D012 | 5W2H 与闭环 | sc_issue_5w2h (gate_stage,completeness) 门禁筛选 | P0 | APPLIED |
| IC-D013 | 5W2H 与闭环 | sc_issue_5w2h (verify_result,closed_at) 验证统计 | P0 | APPLIED |
| IC-D014 | 5W2H 与闭环 | sc_issue_5w2h (updated_at,issue_id) 增量同步 | P0 | APPLIED |
| IC-D015 | 5W2H 与闭环 | 5W2H 字段与 issue_type 的字典约束 | P0 | APPLIED |
| IC-D016 | 5W2H 与闭环 | 闭环质量/完整度物化列回填脚本 | P0 | APPLIED |
| IC-D017 | 5W2H 与闭环 | 5W2H 历史版本表（可选） | P0 | APPLIED |
| IC-D018 | 5W2H 与闭环 | 5W2H 字段长度/字符集统一 utf8mb4 | P0 | APPLIED |
| IC-D019 | 5W2H 与闭环 | 5W2H 与 issue 关闭状态一致性校验 | P0 | APPLIED |
| IC-D020 | 5W2H 与闭环 | 5W2H 查询覆盖索引 (issue_id,completeness) | P0 | APPLIED |
| IC-D021 | Trace 与执行 | sc_issue_trace (issue_id,voided_at,seq_no,id) | P0 | APPLIED |
| IC-D022 | Trace 与执行 | sc_issue_trace (issue_id,status) 完成统计 | P1 | REVIEW |
| IC-D023 | Trace 与执行 | sc_issue_trace (issue_id,is_key,status) 关键项 | P1 | REVIEW |
| IC-D024 | Trace 与执行 | sc_issue_trace (when_target) SLA/逾期 | P1 | REVIEW |
| IC-D025 | Trace 与执行 | sc_issue_trace seq_no 并发递增策略 | P1 | REVIEW |
| IC-D026 | Trace 与执行 | Trace 软删除 voided_at 索引 | P1 | REVIEW |
| IC-D027 | Trace 与执行 | Trace 与问题事件一致性触发器/服务约束 | P1 | REVIEW |
| IC-D028 | Trace 与执行 | Trace 批量 upsert 事务边界 | P1 | REVIEW |
| IC-D029 | Trace 与执行 | Trace 统计物化/缓存表 | P1 | REVIEW |
| IC-D030 | Trace 与执行 | Trace 附件/证据表（可选） | P1 | REVIEW |
| IC-D031 | 业务对象关联 | sc_issue_object (object_type,object_id) 反查问题 | P1 | PLANNED |
| IC-D032 | 业务对象关联 | sc_issue_object (issue_id,object_type) 唯一 | P1 | PLANNED |
| IC-D033 | 业务对象关联 | 订单异常对象映射字典 | P1 | PLANNED |
| IC-D034 | 业务对象关联 | 批次/物料对象映射字典 | P1 | PLANNED |
| IC-D035 | 业务对象关联 | 项目/任务对象映射字典 | P1 | PLANNED |
| IC-D036 | 业务对象关联 | 质检/报告对象映射字典 | P1 | PLANNED |
| IC-D037 | 业务对象关联 | 结算/发票对象映射字典 | P1 | PLANNED |
| IC-D038 | 业务对象关联 | 合同/供应商对象映射字典 | P1 | PLANNED |
| IC-D039 | 业务对象关联 | 消息/评论/工单来源统一映射 | P1 | PLANNED |
| IC-D040 | 业务对象关联 | 跨对象关系与权限过滤 | P1 | PLANNED |
| IC-D041 | SLA/暂停/升级 | sc_issue_sla 1:1 快照（策略版本、首响、解决） | P1 | PLANNED |
| IC-D042 | SLA/暂停/升级 | sc_issue_sla (next_escalation_at,pause_state) | P1 | PLANNED |
| IC-D043 | SLA/暂停/升级 | sc_issue_sla (first_response_due_at) | P1 | PLANNED |
| IC-D044 | SLA/暂停/升级 | sc_issue_sla (resolution_due_at) | P1 | PLANNED |
| IC-D045 | SLA/暂停/升级 | SLA 暂停/恢复事件表 | P1 | PLANNED |
| IC-D046 | SLA/暂停/升级 | SLA 升级步骤与动作表 | P1 | PLANNED |
| IC-D047 | SLA/暂停/升级 | 业务日历/节假日表 | P1 | PLANNED |
| IC-D048 | SLA/暂停/升级 | SLA 达成率预聚合表 | P1 | PLANNED |
| IC-D049 | SLA/暂停/升级 | SLA 策略版本表 | P1 | PLANNED |
| IC-D050 | SLA/暂停/升级 | SLA 历史快照不可变约束 | P1 | PLANNED |
| IC-D051 | 路由/队列 | sc_issue_queue 队列定义与成员 | P1 | PLANNED |
| IC-D052 | 路由/队列 | sc_issue_route_rule 条件/目标/优先级 | P1 | PLANNED |
| IC-D053 | 路由/队列 | sc_issue_route_log 路由命中记录 | P1 | PLANNED |
| IC-D054 | 路由/队列 | queue 负载与 WIP 限制字段 | P1 | PLANNED |
| IC-D055 | 路由/队列 | 按 issue_type 的路由索引 | P1 | PLANNED |
| IC-D056 | 路由/队列 | 按 scope/owner_party 的路由索引 | P1 | PLANNED |
| IC-D057 | 路由/队列 | 按优先级/SLA 的分诊顺序索引 | P1 | PLANNED |
| IC-D058 | 路由/队列 | 轮询/最少未结分配游标 | P1 | PLANNED |
| IC-D059 | 路由/队列 | 队列 SLA 与成员容量 | P1 | PLANNED |
| IC-D060 | 路由/队列 | 路由规则版本化 | P1 | PLANNED |
| IC-D061 | 参与方/ACL | sc_issue_participant 参与方（user/email/party） | P2 | PLANNED |
| IC-D062 | 参与方/ACL | sc_issue_acl 对象级可见/评论/管理 | P2 | PLANNED |
| IC-D063 | 参与方/ACL | ACL (principal_type,principal_id) 反查 | P2 | PLANNED |
| IC-D064 | 参与方/ACL | 参与方 last_read_note_id 未读游标 | P2 | PLANNED |
| IC-D065 | 参与方/ACL | 机密字段白名单配置 | P2 | PLANNED |
| IC-D066 | 参与方/ACL | 外部参与人邮箱去重约束 | P2 | PLANNED |
| IC-D067 | 参与方/ACL | 订单/项目参与方同步表 | P2 | PLANNED |
| IC-D068 | 参与方/ACL | ACL 过期与权限回收审计 | P2 | PLANNED |
| IC-D069 | 参与方/ACL | 查看/评论/管理三权分离索引 | P2 | PLANNED |
| IC-D070 | 参与方/ACL | 跨主体可见性默认拒绝 | P2 | PLANNED |
| IC-D071 | 附件/媒体 | sc_issue_attachment (issue_id,id) | P2 | PLANNED |
| IC-D072 | 附件/媒体 | sc_issue_attachment (note_id) | P2 | PLANNED |
| IC-D073 | 附件/媒体 | sha256 去重与存储键唯一 | P2 | PLANNED |
| IC-D074 | 附件/媒体 | 附件 visibility 索引 | P2 | PLANNED |
| IC-D075 | 附件/媒体 | 图片宽高/EXIF 元数据 | P2 | PLANNED |
| IC-D076 | 附件/媒体 | 视频转码状态字段 | P2 | PLANNED |
| IC-D077 | 附件/媒体 | 附件病毒扫描状态 | P2 | PLANNED |
| IC-D078 | 附件/媒体 | 附件软删除与保留期 | P2 | PLANNED |
| IC-D079 | 附件/媒体 | 附件与评论 media_json 迁移映射 | P2 | PLANNED |
| IC-D080 | 附件/媒体 | 附件下载审计表 | P2 | PLANNED |
| IC-D081 | 通知/待办 | sc_todo (user_id,state,created_at) | P2 | PLANNED |
| IC-D082 | 通知/待办 | sc_todo uk(user_id,dedupe_key) | P2 | PLANNED |
| IC-D083 | 通知/待办 | sc_todo (issue_id,state) | P2 | PLANNED |
| IC-D084 | 通知/待办 | sc_notification_outbox dedupe 唯一 | P2 | PLANNED |
| IC-D085 | 通知/待办 | outbox (status,next_attempt_at) 扫描索引 | P2 | PLANNED |
| IC-D086 | 通知/待办 | 通知偏好表（全局/参与方/项目） | P2 | PLANNED |
| IC-D087 | 通知/待办 | 通知摘要批次表 | P2 | PLANNED |
| IC-D088 | 通知/待办 | 免打扰时段字段/表 | P2 | PLANNED |
| IC-D089 | 通知/待办 | 通知失败与重试审计 | P2 | PLANNED |
| IC-D090 | 通知/待办 | 待办 snooze/完成历史 | P2 | PLANNED |
| IC-D091 | 指标/归档/治理 | sc_issue_metric_daily 预聚合主键 (day,scope,type) | P2 | PLANNED |
| IC-D092 | 指标/归档/治理 | 首响/解决分位统计表 | P2 | PLANNED |
| IC-D093 | 指标/归档/治理 | 来源/类型/对象分布表 | P2 | PLANNED |
| IC-D094 | 指标/归档/治理 | SLA 达成率/重开率表 | P2 | PLANNED |
| IC-D095 | 指标/归档/治理 | 问题账龄分布表 | P2 | PLANNED |
| IC-D096 | 指标/归档/治理 | CSAT 表与唯一邀请 token | P2 | PLANNED |
| IC-D097 | 指标/归档/治理 | 审计事件月分区策略 | P2 | PLANNED |
| IC-D098 | 指标/归档/治理 | 冷热分层/归档表 | P2 | PLANNED |
| IC-D099 | 指标/归档/治理 | 保留期与归档审计 | P2 | PLANNED |
| IC-D100 | 指标/归档/治理 | 数据质量巡检表（孤儿/重复/空值） | P2 | PLANNED |

## 已应用基础

- 086、089、090、091 已应用于本地开发库；091 应用前备份 `mats_backup_20261127_170009.sql`。
- 其余 100 条为后续评审/实施项，生产环境仍需人工确认。
## 已应用（续）

- 092 `sc_issue_participant`：参与方角色与软移除。
- 093 `sc_issue_api_request`：问题 API 请求审计。
- 本地备份 `mats_backup_20261127_172722.json`；生产仍需迁移评审。
## 已应用（续）

- 094 `sc_issue_attachment`：附件证据。
- 095 `sc_issue_metric_daily`：日指标预聚合；`bin/issue-metrics-rebuild.php` 重建。
- 本地备份 `mats_backup_20261127_174101.json`。