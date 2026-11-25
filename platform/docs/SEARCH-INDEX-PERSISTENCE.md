# 搜索索引持久化（AUT-2217）

- `051_search_index.sql`：`sc_search_index` 表；
- `PdoSearchIndexRepository`：upsert、LIKE 搜索、软隐藏、计数；
- 唯一 `(entity_type, entity_id)`；
- 更新幂等；
- 隐藏后不参与搜索；
- 空类型/标题/隐藏不存在拒绝。

测试：`tests/search-index-persistence.php` 13 PASS。
