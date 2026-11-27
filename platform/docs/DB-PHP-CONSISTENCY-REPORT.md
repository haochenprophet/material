# PHP 代码 ↔ 数据库结构一致性：识别、修复与工具

- 日期：2026-11-27
- 目标：识别所有 PHP 数据操作与真实库结构的不一致，修复真实错误，建立可重复检查
- 方法：静态抽取 PHP 内 SQL → 与 `information_schema`（`mats_platform_next2`，168 表）逐表逐列比对
- 工具：`platform/bin/db-php-consistency.php`（只读扫描）、`platform/bin/db-migrations-apply.php`（幂等 additive 迁移）

## 1. 扫描口径

| 项 | 数值 |
|---|---:|
| 扫描 PHP 文件 | 625 |
| 静态 SQL（可解析） | 961 条 |
| 动态 SQL（变量拼接/插值，跳过） | 290 条 |
| 比对表数 | 168 |

分类：`table_missing`（错误）、`table_missing_pending_migration`（环境漂移）、`insert/update_column_missing`（列级错误）、`external_table_other_db`（跨库引用）、`dev_fixture_table`（dev-schema 夹具）、`tool_managed_table`（工具自建表）。

## 2. 发现与修复

| # | 问题 | 证据 | 修复 |
|---|---|---|---|
| 1 | 15 张 `sc_*` 表代码在用、库中不存在（061–067 未执行） | `sc_party_role`、`sc_notification_outbox`、`sc_store_product_directory`、`sc_enterprise_kyc`、`sc_party_invitation`、`sc_shard_map`、`sc_party_access_audit`、`sc_material_attr_index`、`sc_material_dedup_candidate`、`sc_material_partition_plan`、`sc_material_import_batch`、`sc_material_quality_issue`、`sc_buyer_profile` 等 | 新增 `bin/db-migrations-apply.php`（dry-run 默认、`sc_migration_ledger` 记账、拒绝破坏性语句），执行 061–067 共 **23 条 additive DDL** |
| 2 | `sales_order` 缺分片键 `buyer_enterprise_id`（代码 INSERT 使用） | `app/Data/OrderShardGateway.php`；设计文档要求 order 域按该列分片 | 迁移 `088_record_identity_read_models.sql`：加列 + 索引 `idx_sales_order_buyer_ent` |
| 3 | 读模型表缺失 | `PdoSellerOrderReadModelRepository`（`sc_seller_order_read`）、`views/pages/quote-compare.php`（`sc_rfq_quote_read`） | 迁移 088 建两表（含 uuid/datetime 标准、唯一键、查询索引） |
| 4 | 运行时查询不存在的 `organization` 表（异常被吞 → 卖家校验恒 false） | `app/Data/EntityInteractionService.php` 2 处 | 改为 `sc_enterprise`（平台主体表），保留 user 回退 |
| 5 | 扫描器误报：`:status2` 是命名占位符而非列 | `PdoListingReview` UPDATE 语句 | 扫描器先剥离 `:name` 占位符再解析列 |
| 6 | 其余为信息项 | dev-schema 夹具 8（materials/orders/order_lines 等）、跨库 5（`Greatwall CIS` 等外部导入源）、工具表 3（schema_migrations/sc_migration_ledger） | 分类标注，不计入错误 |

## 3. 复扫结果

```text
files=625  sql=961  dynamic=290  issues=16  errors=0
  dev_fixture_table: 8
  external_table_other_db: 5
  tool_managed_table: 3
```

**静态 SQL 错误数 = 0**：无缺失表、无缺失列。

## 4. 工具用法

```powershell
# 只读扫描（JSON + Markdown 报告）
php platform/bin/db-php-consistency.php --database=mats_platform_next2
php platform/bin/db-php-consistency.php --json

# 迁移 dry-run / 执行 / 指定文件
php platform/bin/db-migrations-apply.php --database=mats_platform_next2
php platform/bin/db-migrations-apply.php --database=mats_platform_next2 --execute
php platform/bin/db-migrations-apply.php --database=mats_platform_next2 "--files=061,088" --execute
```

- 报告：`platform/storage/db-consistency/php-vs-db-<db>.md|json`
- 迁移日志：`platform/storage/db-migrations/apply-<db>-<ts>.json`；已应用文件记录在 `sc_migration_ledger`
- 安全：扫描只读；迁移仅 `CREATE TABLE IF NOT EXISTS` / `ADD COLUMN` / `ADD INDEX`，`INSERT/UPDATE/DELETE/DROP/TRUNCATE` 一律跳过并记入日志

## 5. CI 接线

- 测试：`platform/tests/db-php-consistency.php`（无库时跳过 DB 断言，静态断言仍执行）
- 已登记 `verify.php` 必需文件；建议后续纳入 `run-domain-tests`（模块 `db-php-consistency`）

## 6. 边界

- 不解析动态 SQL（290 条，变量拼接）；这类需人工评审或改为参数化常量；
- 跨库引用（外部导入源）不视为错误，但运行时若用错 DSN 会失败，需按模块确认；
- dev-schema 夹具表（materials/orders/order_lines）仅供开发/测试，生产库以 `material`/`sales_order` 为准；
- 本次未删除任何表/列/数据；迁移全部 additive。
