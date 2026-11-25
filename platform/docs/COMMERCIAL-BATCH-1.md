# 商业规模化执行批次 1

## 已完成（8 / 1,000）

| 任务 | 内容 | 证据 |
|---|---|---|
| COM-0101 | 企业档案 | `sc_enterprise` + 公开目录/详情 |
| COM-0102 | 组织/成员 | `sc_enterprise_member` + 成员增删/状态仓储 |
| COM-0104 | 租户隔离 | `enterprise_id` 外键/索引/查询边界 |
| COM-0107 | 企业分层 | `scale` 枚举 + 索引 + 名录徽标 |
| COM-0108 | 生命周期 | `status` 枚举 + 公开目录仅 active |
| COM-0402 | 企业名录 | `/enterprises` 关键词/类型/行业/地区/游标分页 |
| COM-0403 | 企业详情 | `/enterprises/{id}` 公开档案/指标 |
| COM-0408 | 无障碍基线 | a11y 40 PASS；企业名录 h1/搜索/空态 |

## 本轮代码/数据库

- 迁移 `032_commercial_enterprise.sql`（已应用本地库）
- `PdoEnterpriseRepository`：
  - 公开目录/详情/汇总
  - 成员列表/添加/状态
  - 指标 upsert/读取
- `/enterprises`、`/enterprises/{id}`
- 企业仓库测试：13 PASS

## 未执行

- 992 条任务仍 PENDING。
- 10 万/100 万真实数据导入、生产级压测为 OUT_OF_SCOPE，不阻塞。
- OpenSearch/Redis/只读副本/分片等需要基础设施。

## 下一批建议

1. COM-0001–0020 商业场景产品定义（P0）
2. COM-0103 角色权限、COM-0105 配额、COM-0106 企业认证
3. COM-0301 搜索索引、COM-0401 首页/门户
4. COM-0501 入驻/KYC
