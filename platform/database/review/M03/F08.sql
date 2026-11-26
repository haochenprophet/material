-- A02 DDL 评审稿：M03 F08 批量导入与对账
-- 生成：2026-11-26T16:44:53+08:00 · 任务：9 条
-- NOT EXECUTED：本文件只用于评审；执行前需备份 + 回滚方案 + 人工确认。
-- 边界：仅 additive（新增索引），禁止 DROP/DELETE/TRUNCATE。

-- 建议索引 1：M03 批量导入与对账 查询面
ALTER TABLE `material` ADD INDEX `idx_m03_f08_1` (`status`, `id`);

-- 建议索引 2：M03 批量导入与对账 查询面
ALTER TABLE `sc_material_attr_index` ADD INDEX `idx_m03_f08_2` (`status`, `id`);

-- 校验：迁移评审通过后，索引名需与 038_query_indexes.sql 等既有命名不冲突。
