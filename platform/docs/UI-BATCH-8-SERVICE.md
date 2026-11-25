# UI Batch 8：服务与支持领域验收（UI-4251–UI-4550）

> 关闭方式：领域批次验收。服务页 + 角色服务入口 + 服务矩阵 + FAQ + 升级路径。

## 验收基线

| 能力 | 落地 |
|---|---|
| 服务首页 | `/service`：四角色服务、SLA、流程、FAQ、承诺 |
| 服务矩阵 | 角色 / 典型问题 / 入口 / 服务时效 |
| 升级路径 | 一线服务 → 品类工程师 → 商务与履约 |
| 角色入口 | `/account` `/seller` `/enterprise` `/merchant` |
| 可访问性 | 单一 h1、FAQ details、表格语义、对比度 |
| 响应式 | 1440 / 390；服务卡 2/1 列 |
| 对比度 | axe 服务页 0 violations |

## 服务 SLA

```text
买家：30min 首次响应
卖家：1 个工作日
企业：专属跟进
商家：2 个工作日
售后：24h 受理
```

## 证据

- `storage/preview/ui-service-matrix-1440.png`
- `storage/preview/ui-service-1440.png`
- `storage/preview/ui-service-390.png`
- `tests/a11y.php` 24 PASS
- axe `/service` 0 violations
- `verify.php` 382 PASS
- `release-check.php` 54 READY

## 边界

服务入口为演示页面；真实工单系统/客服平台/电话/邮件通道未接入。报价/库存/交期为演示数据。
