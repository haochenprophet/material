-- 084_search_query_indexes.sql
-- 搜索查询索引评审稿（NOT EXECUTED）
-- 执行前必须：SHOW INDEX 去重、EXPLAIN 前后对比、备份、低峰窗口、回滚方案。
-- 本文件不包含 DELETE / TRUNCATE / DROP / ALTER ... DROP。

-- 列表页常见条件：status + deleted_at + category + grade + quantity，
-- 再按 id 稳定分页；现有索引未覆盖 deleted_at 与 grade 的组合。
ALTER TABLE listing
  ADD INDEX idx_listing_search_filters (status, deleted_at, category_id, grade, quantity, id);

-- 公开目录/搜索/详情统一使用 status + deleted_at + expires_at 生命周期条件；
-- 该复合索引减少全表扫描，尤其适合大表上的 sitemap 与首屏查询。
ALTER TABLE listing
  ADD INDEX idx_listing_live_expiry (status, deleted_at, expires_at, id);

-- 旧库按品类/子类分页，再按料号排序；已有 idx_legacy_cat_part，
-- 此处仅保留评审占位，若现有索引执行计划已覆盖则不重复创建。
-- ALTER TABLE legacy_part
--   ADD INDEX idx_legacy_category_part (category_key, subcategory_key, part_number);

-- sc_search_index 的 FULLTEXT 见 083_search_index_fulltext.sql；
-- 本文件不重复创建 FULLTEXT。
