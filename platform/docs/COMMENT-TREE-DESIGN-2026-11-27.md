# 评论无限层级树 · 设计与实现（2026-11-27）

## 1. 研究结论

关系数据库保存树形数据没有唯一答案，核心是 **读写比例、移动频率、子树查询频率、最大深度** 的权衡。

参考资料：

- [Preservation of hierarchy structures in relational databases（Adjacency List / Closure Table 对比）](https://www.scilit.com/publications/bce76237977313207f988e380a5a5632)
- [MySQL 8.0 WITH RECURSIVE 官方文档](https://dev.mysql.com/doc/refman/8.0/en/with.html)
- [Bill Karwin, SQL Antipatterns: Naive Tree / Closure Table](https://www.slideshare.net/billkarwin/sql-antipatterns-strike-back)
- [Nested Set / 树结构查询优化讲义](https://algo.informatik.uni-freiburg.de/mitarbeiter/hermann/files/tr-nestedset-electures.pdf)
- [MySQL 递归 CTE 评论树示例](https://github.com/OneUptime/blog/blob/master/posts/2026-03-31-mysql-traverse-hierarchical-data-recursive-cte/README.md)

### 模型对比

| 模型 | 写入 | 读取子树 | 移动节点 | 适合场景 |
|---|---|---|---|---|
| Adjacency List（parent_id） | O(1) | 递归 CTE / BFS O(n) | O(1) | 评论、论坛、追加型树 |
| Materialized Path | O(depth) | 前缀索引 | 子树路径重写 | 目录、分类 |
| Nested Set | O(n) | O(1) 区间 | O(n) | 读多写少、低频移动 |
| Closure Table | O(depth) 行 | O(1) join | O(子树×深度) | 组织架构、频繁祖先/子树查询 |

### 评论场景选择

评论是 **追加型** 数据：

- 新增评论频繁；
- 移动评论几乎不存在；
- 一次页面只读取一个对象的整棵评论树；
- 深度通常有限，但必须允许无限层级。

因此本实现采用：

```text
Adjacency List（parent_id）
+ depth 缓存
+ 递归/BFS 读取
```

不采用：

- Nested Set：新增评论会导致大量左右值更新；
- Materialized Path：路径会随深度增长，且移动需要重写；
- Closure Table：写放大明显，评论不需要频繁跨子树查询。

若未来出现大规模“查祖先/查子树”需求，可在现有 Adjacency List 上追加 Closure Table 作为读索引，不改变主写入模型。

## 2. 数据库结构

### 现有表

`material_comment`：

```text
id, material_id, parent_id, depth, path, status, ...
```

- `parent_id`：树节点父指针；
- `depth`：缓存深度；
- `path`：历史字段，已不再写入；避免 `VARCHAR(255)` 在深层截断。

`sc_comment`：

```text
id, entity_type, entity_id, parent_id, status, ...
```

- 通用评论树；
- 现有索引 `idx_comment_parent(parent_id,status,id)` 支持按父节点取直接子节点。

### 为什么不新增 DDL 才能无限层级

- `parent_id` 本身没有深度限制；
- 应用层已移除“最多 3 层”；
- 旧 `path` 字段不再参与新增，深度只作为缓存；
- 因此当前结构已经可以保存无限层级。

### 可选索引评审（未执行）

文件：`database/review/085_comment_tree_indexes.sql`

```sql
ALTER TABLE material_comment
  ADD INDEX idx_comment_parent_status (parent_id, status, id);
```

用途：

- 深层回复按父节点读取；
- 与现有 `idx_comment_material`、`idx_comment_parent` 互补；
- 仅 additive，仍需 DBA 按 `DATABASE-DELETE-POLICY.md` 评审后执行。

## 3. 代码实现

### 商品评论 `material_comment`

- [PdoCommerceRepository.php](<material/platform/app/Repository/PdoCommerceRepository.php>)
  - 删除 `depth >= 3` 拒绝；
  - `depth = parent.depth + 1`；
  - 不再写入会无限增长的 `path`；
  - `commentsTree()` 继续按 `parent_id` 递归建树。

- [detail.php](<material/platform/views/pages/detail.php>)
  - 评论树递归渲染任意深度；
  - 视觉缩进最大 10 级，避免深层把页面横向撑破；
  - 文案改为“支持无限层级”。

### 通用评论 `sc_comment`

- [PdoCommentRepository.php](<material/platform/app/Repository/PdoCommentRepository.php>)
  - 新增 `descendants(commentId, userId, max)`：
    - BFS 按层查询；
    - 返回带 `depth` 的扁平结果；
    - 不依赖 MySQL/SQLite 递归语法；
    - 深度无业务上限，UI 单次最多读取 500 条后代防止极端页面。

- [comment-replies.php](<material/platform/views/components/comment-replies.php>)
  - 任意深度回复渲染；
  - 每层有“第 N 层”标记；
  - 回复按钮可继续回复任意后代；
  - 移动端自动扁平化缩进。

- [comment-items.php](<material/platform/views/components/comment-items.php>)
  - 从单层 `replies()` 改为 `descendants()`；
  - 移除重复的 `<details>` 回复包装。

## 4. 复杂度

```text
新增评论：O(1)
读取整棵树：O(n)
读取某节点的后代：O(n_subtree)
深度限制：无
UI 安全上限：单根后代 500 条
视觉缩进上限：10 级
```

## 5. 验证

```text
comment-tree：9 PASS / 0 FAIL（含 5 级商品评论）
comment-system：17 PASS / 0 FAIL（含 3 级通用评论后代）
comment-tree：深层删除/计数保持
comment-pagination-5000：102,994 PASS
```

## 6. 数据库安全

- 本实现未执行任何 DDL/DML；
- 仅使用现有 `parent_id` 邻接树；
- 085 索引评审稿未执行；
- 未删除任何评论或数据库记录；
- 后续如需 Closure Table，应单独评审、备份、回滚。
