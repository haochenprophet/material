# 数据库测试数据清理记录

## 清理范围

- 数据库：`mats_platform_next2`
- 时间：2026-11-25
- 操作：仅删除供应链/项目/报价/BOM/客户/供应商/物料测试行
- 保留：全部表结构、索引、视图、事件、约束、迁移/发布代码

## 清理前备份

```text
platform/storage/backups/mats_platform_next2_before_test_data_cleanup_20261125.sql
```

## 已清零的表

| 表 | 清理前 | 清理后 |
|---|---:|---:|
| `sc_project` | 1 | 0 |
| `sc_project_event` | 14 | 0 |
| `sc_demand` | 2 | 0 |
| `sc_inventory_lot` | 1 | 0 |
| `sc_inventory_txn` | 4 | 0 |
| `sc_inspection` | 2 | 0 |
| `sc_production_order` | 1 | 0 |
| `sc_material_issue` | 2 | 0 |
| `sc_quote` | 1 | 0 |
| `sc_quote_line` | 2 | 0 |
| `sc_alternative` | 1 | 0 |
| `sc_shortage` | 2 | 0 |
| `sc_allocation` | 0 | 0 |
| `sc_forecast` | 2 | 0 |
| `sc_contract` | 1 | 0 |
| `sc_bom` | 1 | 0 |
| `sc_bom_line` | 2 | 0 |
| `sc_customer` | 0 | 0 |
| `sc_contact` | 0 | 0 |
| `sc_opportunity` | 0 | 0 |
| `sc_supplier` | 0 | 0 |
| `sc_supplier_qualification` | 0 | 0 |
| `sc_material` | 0 | 0 |
| `sc_inventory_summary` | 0 | 0 |

## 保留对象

- 119 个数据库对象（117 表 + 2 视图）
- 18 个优化索引
- `v_sc_inventory_available`、`v_sc_open_shortages`
- `sc_inventory_summary` 表结构
- `ev_sc_inventory_summary_refresh` 事件（空表刷新后仍为 0 行）

## 注意

- 备份文件仍包含清理前的测试数据；如需连备份一起清除，需要另行确认。
- `platform/bin/seed-supply-chain.php` 可重新生成演示数据；本次没有删除脚本，只清理数据库行。
- 没有删除任何旧库、旧表、索引、视图或业务代码。
