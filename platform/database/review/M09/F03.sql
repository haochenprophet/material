-- A02 DDL 评审稿：M09 F03 敏感数据与脱敏
-- 生成：2026-11-26T16:44:53+08:00 · 任务：10 条
-- NOT EXECUTED：本文件只用于评审；执行前需备份 + 回滚方案 + 人工确认。
-- 边界：仅 additive（新增索引），禁止 DROP/DELETE/TRUNCATE。

-- 建议索引 1：M09 敏感数据与脱敏 查询面
ALTER TABLE `sc_notification_outbox` ADD INDEX `idx_m09_f03_1` (`status`, `id`);

-- 建议索引 2：M09 敏感数据与脱敏 查询面
ALTER TABLE `sc_party_access_audit` ADD INDEX `idx_m09_f03_2` (`status`, `id`);

-- 校验：迁移评审通过后，索引名需与 038_query_indexes.sql 等既有命名不冲突。
