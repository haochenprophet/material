# 通用互动：收藏 / 评论 / 点赞 / 转发

## 覆盖对象

| 对象 | 页面 | entity_type | 实际 ID |
|---|---|---|---|
| 店铺 | `/shop/{slug}` | `store` | `store.id` |
| 买家 | `/account` | `buyer` | 当前用户 ID |
| 卖家 | `/seller` | `seller` | 卖家组织 ID / 用户 ID |
| 企业 | `/enterprises/{id}` | `enterprise` | `sc_enterprise.id` |
| 物料 | `/p/{id}` | `material` | `material.id` |
| BOM | `/bom`、`/bom/{id}` | `bom` | BOM 编号 |
| UI 物件 | `/ui` | `ui` | UI 物件 key |

通用组件：[interaction-bar.php](../views/components/interaction-bar.php)\n\n研究与验收基线：[SOCIAL-INTERACTION-RESEARCH.md](SOCIAL-INTERACTION-RESEARCH.md)

## 数据库

新增迁移 [057_entity_interactions.sql](../database/057_entity_interactions.sql)：

```text
sc_entity_like      点赞，软状态 active/removed；UNIQUE(user,type,id)
sc_entity_favorite  收藏，软状态；UNIQUE(user,type,id)
sc_share_event      转发事件 + 唯一 share_token
```

评论幂等：`sc_comment.client_token` 唯一键；双击/重试不重复发布。\n\n评论复用：

```text
sc_comment          通用评论、回复、媒体、软删除
sc_comment_like     评论点赞
```

计数口径：

```text
点赞/收藏 = status='active' 的行数
评论     = status='visible' 的行数
转发     = sc_share_event 事件数
```

不依赖缓存计数，读取时直接 COUNT，避免计数漂移。

## 后端

[EntityInteractionService.php](../app/Data/EntityInteractionService.php)：

```text
state()       读取四项计数 + 当前用户状态
set()         目标状态点赞/收藏（幂等）；toggle() 兼容旧表单
share()       记录转发 + 生成唯一 token + 60 秒限频
comments()    读取通用评论
addComment()  发布评论/回复
normalize()   白名单类型 + ID 正则
exists()      按实体表校验存在性
```

服务不提供 DELETE；取消点赞/收藏只把 `status` 改为 `removed`。

## 路由

```text
GET  /interactions/state?entity_type=&entity_id=   只读 JSON
POST /interactions/toggle                          点赞/收藏（登录 + CSRF）
POST /interactions/share                           转发（登录 + CSRF）
GET/POST /comments?entity_type=&entity_id=         评论社区
```

表单无 JavaScript 也可提交；分享路由在无 JS 时通过 flash 显示分享链接。所有写操作要求登录、CSRF、实体校验。

## 前端行为

- 点赞、收藏：点击提交，服务端切换状态并返回/刷新计数；按钮 `aria-pressed` 同步。
- 评论：进入通用评论页，支持文字/图片/视频、回复、评论点赞。
- 转发：生成唯一链接，支持复制；后续可接 Web Share API。
- 匿名用户：显示计数和登录入口，不能写入。
- 移动端：沿用站点响应式；互动条横向排列，窄屏自动换行。

## 验证

`tests/entity-interactions.php`：

```text
点赞切换 / 取消 / 再点赞
收藏
两个用户转发、token 唯一、60 秒限频
评论发布、列表、计数
非法类型、非法 ID、不存在对象、未登录、空评论、超长评论拒绝
真实物料收藏
软状态（无物理删除）
31 PASS / 0 FAIL
```

页面烟测：

```text
GET /ui                         互动条渲染
GET /shop/hqb-industrial        店铺互动条渲染
GET /interactions/state         JSON 200
POST /interactions/toggle       未登录 403 / 登录后可用
GET /comments?entity_type=ui... 评论页 200
```

## 边界

- 未实现抖音式推荐流/关注关系/视频内容审核；本功能是 B2B 交易对象的互动层。
- 评论审核目前依赖 `sc_comment.status`；没有独立审核工作台。
- 分享只记录平台内链接事件，不接微信/抖音 SDK 回传。
- 并发点赞由唯一键 + 行锁保护；表单提交目标状态（active=0/1），重复提交不会反复切换。
- 不支持匿名写操作；这是有意的账号安全约束。
