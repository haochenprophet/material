# v3.75.0 发布说明草稿：富文本资源化

## 目标

把问题追踪、问题回复、问题 Trace、任务 Trace、消息中心的长文本输入统一升级为富文本资源编辑器，并补齐服务端安全、资源存储、鉴权下发、时间线纯文本摘要与测试门禁。

## 能力

### 编辑器

- 加粗、斜体、下划线、删除线；
- 有序/无序列表；
- 引用；
- 字体、字号、文字颜色；
- 清除格式；
- 超级链接；
- 图片、视频、声音、文件上传；
- 单行紧凑模式；
- 富文本/纯文本兼容。

### 页面

- 问题追踪页 13 个 textarea；
- 问题追踪 6 个单行描述字段；
- 问题详情公开/内部回复；
- 问题 Trace Why / How / Remark；
- 任务 Trace 正文；
- 消息发送框。

### 资源

- 问题资源：`sc_issue_media`，鉴权路由 `/issues/media/{id}`；
- 任务资源：`public/uploads/tasks`；
- 消息资源：`public/uploads/messages`；
- 图片、视频、声音、文件类型/大小/MIME/魔数校验；
- 服务端 RichText 白名单清洗。

### 安全

- 脚本、iframe、表单、事件属性移除；
- 外链自动补 `nofollow ugc noopener noreferrer`；
- 内部资源 URL 白名单；
- 时间线、CSV、搜索摘要剥离 HTML；
- CSRF + 登录 + 资源归属校验。

## 迁移

```text
148_issue_rich_editor.sql
```

仅 additive：

```sql
ALTER TABLE sc_issue_media ADD scope / field_key / note_id / index;
```

无删除、无重建。

## 测试

```text
rich_editor
issue_media
issue_5w2h
issue_trace
issue_center_ui
task_center
messaging
comment_rich
a11y
i18n
```

发布前必须执行：

```powershell
php platform/bin/verify.php
php platform/bin/release-check.php
```

预期：

```text
release: READY
```

## 发布后验证

```text
/health → version 3.75.0 / release git-ai-test-v3.75.0
X-App-Version / X-Release-Id 响应头
tag ai-test-v3.75.0 指向发布提交
```
