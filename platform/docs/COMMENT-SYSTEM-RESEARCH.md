# 评论系统调研与设计（网易 / 抖音 / 通用架构）

## 调研结论

参考：

- [网易新闻评论交互分析](http://www.woshipm.com/ucd/672346.html/comment-page-1#1)：多入口（顶部/底部/左滑）、空评论“抢沙发”、楼中楼回复、图文/视频/图集不同评论形态。
- [抖音评论区图片/表情/楼中楼](https://github.com/liaogx/douyin-mcp#2)：支持文字、图片、表情、父评论/子回复，按作品/父评论引用。
- [网易专利：评论信息发布方法](http://patentimages.storage.googleapis.com/1d/ed/08/0cab80b66bdc66/CN114968025B.pdf#1#3#1)：评论区投票等互动形态。
- [嵌套评论与反垃圾实践](https://pypi.org/project/wagtail-mptt-comments/0.1.1/#1)：树形评论、最大嵌套深度、反垃圾、角色徽章。
- [大流量评论扇出架构](https://github.com/evgenyvinnik/llm-driven-system-design/blob/c1dac3967b3898b0a21e932d0e8ef9c8d11cfef2/fb-live-comments/architecture.md#1)：Redis 流/批量广播/WebSocket 扇出。

共性：

```text
多入口、低评论门槛
文字 + 图片 + 视频 + 表情
楼中楼/父评论 + 点赞
游标分页，不设总条数上限
审核/软删除/反垃圾
评论数作为热度信号
大流量下异步写入 + 广播
```

## 本平台设计

### 数据

```text
sc_comment
  entity_type/entity_id（物料/订单/文章/项目等通用）
  parent_id（0 为顶层，支持楼中楼）
  body / content_type（text/image/video/emoji/mixed）
  media_json（最多 9 个图片/视频 URL）
  like_count / reply_count
  status（visible/hidden/deleted，软删除）
sc_comment_like
  comment_id + user_id 唯一
```

### 接口/页面

```text
/comments?entity_type=material&entity_id=<id>
```

- 文字/图片/视频/表情
- 顶层评论 + 回复
- 点赞（幂等）
- 游标分页（无总条数上限）
- 软删除，不做数据库删除

### 边界

- 当前媒体使用 HTTPS URL；上传服务后续接入对象存储。
- 无总评论数限制；单页最多 50 条，游标继续取。
- 敏感内容审核/反垃圾为预留能力。
- 页面为服务端渲染；大流量场景需异步写 + 消息扇出。

测试：`tests/comment-system.php` 14 PASS。
