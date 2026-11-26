# 评论加载更早评论 Bug：原因与修复

## 现象

点击「加载更早的评论」后，当前评论消失，只剩下一页；历史评论无法连续累积。

## 根因

旧实现：

```sql
WHERE ... AND c.id > :after
ORDER BY c.id ASC
LIMIT 20
```

- 只支持“向后”取更新评论；
- 页面链接使用的是 `after`；
- 点击链接是一次整页跳转，当前页内容自然被替换；
- `next` 以最后一条 ID 结束，最后页仍显示“加载更早”；
- 没有总评论数、没有追加接口、没有防重复游标。

## 修复

### 1. 正确的游标语义

新增 `PdoCommentRepository::listThread()`：

```text
首屏：ORDER BY id DESC，取最新一页，页内再按 id ASC 显示
更早：WHERE id < before，ORDER BY id DESC，取下一页
```

返回：

```text
items      当前页评论
next       更早一页的游标
total      根评论总数
has_more   是否还有更早
```

### 2. 增量追加，不替换

新增：

```text
GET /comments/older?entity_type=&entity_id=&before=
```

返回评论 HTML 片段，并设置：

```text
X-Comment-Next
X-Comment-Total
```

页面上的「加载更早的评论」按钮通过 fetch：

```text
点击 → 拉取更早片段 → 追加到当前列表底部
     → 原评论全部保留
     → 更新 before 游标
     → 没有更多时移除按钮
```

### 3. 消除“最后页还显示加载更早”

`next=0` 时不渲染按钮；追加后根据 `X-Comment-Next` 更新。

### 4. 共享渲染组件

- [comment-items.php](../views/components/comment-items.php)

首屏和增量接口使用同一份评论项模板，避免两边 HTML 不一致。

### 5. 修复关联行为

- 总评论数使用 `total`，不再把“当前页数量”当总数；
- 首屏改为最新优先，页内仍按时间升序；
- 回复、表情、媒体、点赞在追加后的评论中也通过事件委托可用；
- 追加的回复表单继续支持完整表情/媒体/取消/提交。

## 验证

新增：

- [comment-pagination-5000.php](../tests/comment-pagination-5000.php)
- [COMMENT-PAGINATION-TESTS-5000.md](COMMENT-PAGINATION-TESTS-5000.md)

结果：

```text
5000 个游标用例
20 组全量回放
断言 PASS 102,994 / FAIL 0
```

页面烟测：

```text
GET /comments?entity_type=store&entity_id=6 → 3 条评论，不再出现无意义的加载按钮
GET /comments/older?entity_type=store&entity_id=6&before=3
  X-Comment-Next: 0
  X-Comment-Total: 3
  返回 id=1,2 的 HTML 片段
```

## 未改动

- 无数据库变更；
- 无删除；
- 评论表/索引保持不变。
