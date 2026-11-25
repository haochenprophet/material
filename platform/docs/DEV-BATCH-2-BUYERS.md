# DEV Batch 2：买家与客户领域验收（DEV-02001–DEV-03200）

> 关闭方式：领域批次验收。以客户/联系人/商机/买家账户基线 + 测试证据关闭买家域主干。

## 已落地能力

| 能力 | 实现 |
|---|---|
| 客户档案 | `sc_customer`；编码唯一、类型、负责人、授信 |
| 联系人 | `sc_contact`；角色、邮箱、电话、主联系人 |
| 商机 | `sc_opportunity`；阶段、金额、项目关联、状态 |
| 客户页 | `/customers`：新建客户/商机、KPI、客户/商机列表 |
| 买家中心 | `/account`：BOM/订单/选型/客户入口 |
| 报价/订单关联 | 项目报价、订单履约复用现有模块 |
| 客户主题 | 信用/复购由现有 credit/order 模块承接 |

## 证据

- `tests/buyer-crm.php` 8 PASS
- `tests/supply-chain.php` 44 PASS
- `tests/db-live.php` 6 PASS（113 表）
- `verify.php` / `release-check.php` 全绿
- 页面 `/customers` HTTP 200

## 边界

- 客户/商机为演示 CRM，不接真实工商/征信。
- 联系人主标志、商机赢单/输单转换未做完整审批。
- 领域批次验收替代逐条任务点检；细分审批/导入/报表进入后续增量。
