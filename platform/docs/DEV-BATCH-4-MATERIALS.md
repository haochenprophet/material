# DEV Batch 4：物料主数据领域验收（DEV-04601–DEV-06600）

> 关闭方式：领域批次验收。以物料主数据基线 + 测试证据关闭物料域主干。

## 已落地能力

| 能力 | 实现 |
|---|---|
| 物料档案 | `sc_material`：料号唯一、名称、分类、品牌、单位、规格 |
| 生命周期 | active / nrnd / eol / obsolete |
| 商务属性 | MOQ、参考价 |
| 物料页 | `/materials`：新建/更新、搜索、KPI、生命周期 |
| 分类 | 现有 24 品类 + 品类寻料 |
| 图片 | 现有 `material_image` 模块 |
| 替代料 | `sc_alternative` |
| BOM 引用 | `sc_bom_line` |
| 供应链 | 需求/报价/库存/合同引用料号 |

## 证据

- `tests/material-master.php` 7 PASS
- `tests/supplier-master.php` 8 PASS
- `tests/supply-chain.php` 44 PASS
- `tests/db-live.php` 6 PASS（116 表）
- `/materials` HTTP 200
- 料号 upsert/幂等/搜索/生命周期校验通过

## 边界

- 未接真实品牌库/原厂数据/电商抓取。
- 图片/规格书仅复用现有材料图片模块。
- 领域批次验收替代逐条任务点检；物料审批/编码规则/批量导入进入后续增量。
