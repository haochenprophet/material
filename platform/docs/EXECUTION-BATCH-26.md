# 最优执行方案 · 第二十六批（2026-11-28）

## 本批目标

给供应商建立权威组织/店铺映射，RFQ 授标转单优先按供应商所属 org 选择 listing。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 100 供应商组织字段 | DONE | `sc_supplier` 增加 `org_id/store_id` + 索引 |
| 供应商保存 | DONE | `PdoSupplierRepository::saveSupplier()` 支持 org/store |
| 供应商表单 | DONE | `/suppliers` 可填组织 ID / 店铺 ID |
| RFQ 转单 | DONE | 报价 `supplier_code` 映射 `sc_supplier.org_id` 后优先选该 org 的 listing |
| 回退 | DONE | 无供应商组织映射时仍按可售 listing 卖家归属 |

## 迁移

```text
database/100_supplier_org_link.sql
备份：storage/backups/mats_backup_20261128_182814.json
仅 ADD COLUMN + INDEX，无删除
```

## 验收

```text
rfq-order：6 PASS / 0 FAIL
verify.php：1,138 PASS
release：READY
```

新增覆盖：

- 订单归属供应商组织。

## 边界

- 仍要求该 org 下有可售 listing；
- 供应商组织映射需人工维护，不能从 quote 自动推断；
- 无 supplier_code→org 历史回填；
- 下一批接库存账本与 1000 条清单。

## 下一批

- 库存/仓库/批次账本对齐；
- 继续 P0/P1；
- 供应商绩效接质量/交付。
