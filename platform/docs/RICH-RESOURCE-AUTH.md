# 富文本资源鉴权与 plain-text 索引

## 1. 通用资源

表：

```text
sc_rich_resource
```

迁移：

```text
149_rich_resource.sql
```

字段：

```text
owner_type  task | conversation
owner_id    task_key 或 conversation_id
uploader_user_id
media_type  image | video | audio | file
storage_key
title / mime / size_bytes / sha256
```

存储：

```text
storage/rich-resource
```

非 public，必须经过 PHP 路由。

## 2. 上传

```text
POST /task-center/media/upload   owner=task
POST /messages/media/upload      owner=conversation
```

返回：

```json
{"ok":true,"data":{"id":1,"url":"/resources/1","media_type":"audio","title":"voice.mp3"}}
```

任务 Trace `media[]` 附件也写入 `storage/rich-resource`，不再新增公开 uploads 文件。

## 3. 下发

```text
GET /resources/{id}
```

权限：

- task：`issue.view` + 任务存在；
- conversation：仅 `isActiveMember()`（`left_at IS NULL`）。

支持：

- 登录鉴权；
- `Range` 单段、后缀 Range、越界 416；
- `HEAD`；
- inline/attachment；
- `nosniff`；
- 私有缓存。

## 4. 旧公开 URL 兼容

存量：

```text
/uploads/tasks/...
/uploads/messages/...
```

改为鉴权兼容垫片：

- 内置服务器 `public/router.php` 转 PHP；
- Apache `.htaccess` 重写；
- nginx `location ^~ /uploads/tasks|messages/` 转 `index.php`；
- Router 反查任务/会话归属后下发。

不删除旧文件，不迁移旧 URL；后续如需私有化再按数据删除策略人工确认。

## 5. plain-text 索引

迁移：

```text
150_rich_text_plain.sql
```

生成列：

```text
sc_issue.description_plain
sc_issue_note.body_plain
sc_issue_trace.search_plain
sc_issue_5w2h.search_plain
sc_task_center_trace.body_plain
sc_message.body_plain
```

由 MySQL `REGEXP_REPLACE` 去标签，随 INSERT/UPDATE 自动更新；历史行在迁移时自动物化，无需独立回填。

搜索：

- `UniversalSearchService` 优先使用 plain 列；
- 无列（SQLite/旧库）自动回退原列；
- 相似问题使用 plain 描述；
- CSV/时间线/搜索摘要继续运行时 `RichText::plainText()`。

## 6. 列宽

迁移：

```text
151_rich_text_widen.sql
```

将 5W2H 单行富文本字段与 Trace Remark 扩为 `TEXT`，聚合 plain 列扩为 `MEDIUMTEXT`，避免 HTML 撑爆 VARCHAR。

## 7. 已知约束

- 生成列为 MySQL 8 特性；其它驱动走回退查询。
- FULLTEXT/ngram 未启用；当前 plain 列用于 LIKE 语义修正。
- 存量公开文件仍可被兼容垫片鉴权访问，但文件本身仍位于 public 目录。
- `sc_rich_resource` 不建外键，避免级联删除。
