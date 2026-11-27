# 富评论系统 · 研究、设计与实现（2026-11-27）

## 1. 产品研究

### 网易云音乐评论

参考：[产品分析——网易云音乐的评论区为什么会火](https://zhuanlan.zhihu.com/p/67078105)、[网易云音乐评论与网易新闻跟帖差异](https://www.jianshu.com/p/7217fa12fe83)

可借鉴点：

- 精彩评论 / 近期热评 / 最新评论三种排序；
- 点赞、回复、分享、举报、@、表情；
- 楼中楼回复与热门优先，降低长评论链阅读成本；
- 表情是评论内容表达的一部分，不只是附件；
- 评论区需要“最新”和“最热”两条时间线。

### 抖音评论

参考：[抖音评论 GIF/图片能力实测](https://a.newrank.cn/trade/news/7471)、[抖音社交产品策略](https://www.woshipm.com/operate/5296969.html)

可借鉴点：

- 文本 + emoji + @ + 图片/短视频等富媒体；
- 楼中楼回复、点赞、折叠与分页；
- 首屏性能优先：媒体懒加载、缩略图、异步加载；
- 内容安全前置：图片/视频先审核后展示；
- 热评使用互动量 + 时间衰减，避免老评论永久占榜。

### 热度算法

参考专利：[信息热度评估方法、装置和电子设备 CN113076416A](http://patentimages.storage.googleapis.com/6d/f0/94/b5795b02a5dbd9/CN113076416A.pdf)

专利中的组合思路：

```text
hot = Wilson(likes, exposures/impressions)
    × 内容质量
    × 用户行为质量
    × 时间衰减
```

本项目当前阶段保留：

- `like_count` 作为热度基础；
- 最新游标分页；
- 后续可增加 `hot_score` 物化列 + 定时重算，避免每次排序扫描。

## 2. 功能矩阵

| 能力 | 实现 |
|---|---|
| 无限层级 | `parent_id` 邻接树；任意深度回复 |
| 文字 | 2000/5000 字限制，转义后渲染 |
| 图片 | 上传 jpg/png/gif/webp；最多 9 个；懒加载 |
| 视频 | 上传 mp4/webm；≤50MB；`<video controls>` |
| 文件 | PDF/ZIP/DOCX/XLSX/TXT/CSV；≤20MB；下载卡片 |
| 表情/图标 | 247 个表情目录 + 评论内 Unicode emoji |
| 超链接 | 正文 http(s) 自动识别 + 独立链接卡片 |
| @提及 | 正文 `@用户` 高亮 |
| 回复 | 任意层级回复、点赞、分页 |
| 安全 | MIME + 扩展名 + 魔数 + 尺寸校验；随机文件名 |

## 3. 数据库设计

### 主表

复用 `sc_comment`：

```text
id, entity_type, entity_id, parent_id, user_id,
body, content_type, media_json, like_count, reply_count, status
```

- `parent_id`：邻接树节点；
- `media_json`：当前最多 9 个附件，保存 `type/url/name/size/mime`；
- 现有 `idx_comment_parent(parent_id,status,id)` 支撑任意深度 BFS。

### 为什么不把附件拆表

评论附件是 **随评论一起写入、随评论一起读取** 的小集合（≤9），
JSON 可以保证一次 INSERT 原子完成，读取评论列表不需要额外 JOIN。
当出现“按附件类型检索、独立审核、对象存储迁移”需求时，再演进为：

```text
sc_comment_attachment(
  id, comment_id, kind, url, name, size, mime, sha256, created_at,
  KEY(comment_id, id),
  KEY(kind, created_at)
)
```

该演进是 additive，不影响现有 JSON 数据；无需删除旧字段。

## 4. 上传流程

```text
multipart/form-data
  → CSRF + 登录校验
  → CommentMediaStorage::store()
      → 扩展名白名单
      → finfo MIME 校验
      → 魔数校验（mp4 偏移 4 的 ftyp）
      → 图片尺寸校验
      → 随机文件名写入 public/uploads/comments/YYYY/MM/
      → 返回 type/url/name/size/mime/sha256
  → PdoCommentRepository::add()
      → 校验 URL/元数据
      → media_json 入库
```

安全边界：

- 不允许 svg/html/php/exe；
- 不允许路径穿越；
- 图片 ≤8MB、视频 ≤50MB、文件 ≤20MB；
- 上传目录随机文件名、不可覆盖；
- 文件下载使用 `download` 属性；
- 生产环境建议再增加图片重编码、病毒扫描、视频转码和人工审核。

## 5. 渲染算法

### 商品评论

- 一次性加载该物料评论，PHP 按 `parent_id` 建树；
- 递归渲染，缩进最多 10 级，防止极深评论撑破页面；
- 旧版 `material_comment` 数据保留展示，新评论走通用 `sc_comment`。

### 通用评论

- 顶层游标分页；
- 每个根评论用 `descendants()` BFS 取后代，带 `depth`；
- 扁平渲染 + 深度缩进，移动端自动扁平化；
- 任意后代均可继续回复。

### 文本安全

`CommentText::html()`：

1. `CuiHtml::e()` 转义；
2. `nl2br` 保留换行；
3. http(s) URL 转 `<a rel="nofollow ugc noopener noreferrer">`；
4. `@user` 转高亮 span；
5. 不接受 `javascript:` / `data:`。

## 6. 产品研究到实现的取舍

| 网易/抖音能力 | 本项目取舍 |
|---|---|
| 精彩/热评排序 | 当前保留最新分页；`like_count` 已具备，后续加 `hot_score` |
| 楼中楼 | 数据无限层级；视觉缩进封顶，移动端扁平 |
| 动图/GIF | 允许静态 gif；不鼓励大 GIF，视频单独限制 |
| 图片/视频审核 | 先做上传安全校验；审核队列作为生产增强 |
| @提醒 | 先做视觉高亮；通知中心后续接入 |
| 文件 | 增加 PDF/Office/ZIP/TXT/CSV 下载卡片 |

## 7. 验证

```text
comment-rich：14 PASS / 0 FAIL
comment-composer：33 PASS / 0 FAIL
comment-system：17 PASS / 0 FAIL
comment-tree：9 PASS / 0 FAIL
ui-system：46 PASS / 0 FAIL
a11y：66 PASS / 0 FAIL
security-hardening：15 PASS / 0 FAIL
```

手工 HTTP 上传冒烟：

```text
POST /comments (multipart)
  → 图片 PNG 32×32 落盘
  → PDF 143B 落盘
  → 正文 https://example.com/spec 自动链接
  → @采购 提及高亮
  → 页面返回 comment-media-item / comment-file / comment-link-inline
```

## 8. 商品详情评论迁移说明

商品详情页的评论入口已切换到通用评论 `sc_comment`：

- 新评论支持全部富媒体能力；
- 旧 `material_comment` 数据以“历史评论（旧版，只读）”保留展示；
- 旧数据不会删除；
- 若要统一迁移到 `sc_comment`，应单独做 DML 迁移评审和备份，不在本轮自动执行。

## 9. 运行配置

开发服务器需要允许评论附件：

```powershell
php -d upload_max_filesize=50M -d post_max_size=60M -d max_file_uploads=20 \
  -S 127.0.0.1:8095 -t material\platform\public material\platform\public\router.php
```

生产环境在 `php.ini` / FPM pool 配置同样参数。

## 10. 数据库安全

- 无新增 DDL；
- 无删除、无 DML 迁移；
- 上传文件写入 `public/uploads/comments/`，已被 `.gitignore` 排除；
- 生产环境执行任何附件表迁移前，按 `docs/DATABASE-DELETE-POLICY.md` 评审。
- 085 评论索引评审稿仍未执行。
