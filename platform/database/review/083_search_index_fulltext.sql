-- 083_search_index_fulltext.sql
-- 搜索索引 FULLTEXT（additive，仅评审稿，NOT EXECUTED）
-- 执行前必须：备份、确认 ngram_token_size、低峰窗口、回滚方案。
-- 本文件不包含 DELETE / TRUNCATE / DROP / ALTER DROP。

ALTER TABLE sc_search_index
  ADD FULLTEXT INDEX ft_search_doc (title, body, tags) WITH PARSER ngram;

-- 可选质量字段（与 DDL 分开评审）
-- ALTER TABLE sc_search_index
--   ADD COLUMN quality_score DECIMAL(4,3) NOT NULL DEFAULT 0.500,
--   ADD COLUMN index_version INT UNSIGNED NOT NULL DEFAULT 1;
