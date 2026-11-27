-- 085_comment_tree_indexes.sql
-- 评论无限层级树索引评审稿（NOT EXECUTED）
-- 仅 additive；执行前需要 SHOW INDEX 去重、EXPLAIN、备份和回滚方案。

-- material_comment 已有 idx_comment_parent(parent_id)，
-- 但深层回复通常同时要求 status='visible'，增加覆盖索引。
ALTER TABLE material_comment
  ADD INDEX idx_comment_parent_status (parent_id, status, id);

-- sc_comment 已在 047_universal_comments.sql 中包含：
-- KEY idx_comment_parent (parent_id, status, id)
-- 此处不重复创建。
