# v3.75.0 发布 Smoke 证据

> 分支：`ai-test` · 日期：2026-12-10  
> 主题：全站富文本资源编辑器（问题追踪 / 问题回复 / 问题 Trace / 任务 Trace / 消息）

## 1. 版本

```text
VERSION 3.75.0
RELEASE git-ai-test-v3.75.0
```

## 2. 全量门禁

```text
php material/platform/bin/release-check.php
release: READY
```

覆盖：

- verify / 语法 / manifest；
- 权限、安全、上传、审计、租户隔离；
- 问题 / Trace / 任务 / 消息；
- 交易、支付、结算、库存；
- R&D / NPI / 供应链；
- i18n / a11y / 发布清单。

## 3. 本轮新增测试

```text
tests/rich-editor.php：PASS 27 / FAIL 0
tests/issue-media.php：PASS 17 / FAIL 0
tests/messaging.php：  PASS 20 / FAIL 0
tests/task-center.php：PASS 41 / FAIL 0
```

新增覆盖：

- 富文本标签/样式白名单；
- script / onclick 清除；
- 外部链接安全属性；
- 问题媒体 / 任务媒体 / 消息媒体 URL 白名单；
- 空富文本判定；
- 5W2H 富文本保存；
- 追踪页 13 个 textarea + 6 个单行描述字段；
- 问题回复富文本；
- Trace Why/How/Remark；
- 任务 Trace 正文与内联上传；
- 消息正文与内联上传。

## 4. HTTP / UI 冒烟

问题追踪页：

```text
GET /issues/8/track
→ 200
→ 19 个 data-rich-editor
→ 6 个 is-compact
→ 1 个 rich-editor.js
→ 无 PHP Warning
```

问题回复：

```text
GET /issues/8
→ 1 个富文本回复编辑器
→ 富文本内容安全显示
```

问题 Trace：

```text
GET /issues/8/trace
→ 6 个行内富文本编辑器
→ 时间线纯文本
```

任务 Trace：

```text
GET /task-center/task?id=issue%3A3
→ 1 个富文本编辑器
→ 内联上传按钮
```

消息：

```text
GET /messages
→ 富文本消息编辑器
→ 消息正文安全渲染
```

## 5. 资源上传

问题：

```text
POST /issues/media/upload
→ scope=field
→ sc_issue_media
→ GET /issues/media/{id}
```

任务：

```text
POST /task-center/media/upload
→ public/uploads/tasks
```

消息：

```text
POST /messages/media/upload
→ public/uploads/messages
```

均校验：

- 登录 / CSRF；
- 资源归属；
- 扩展名 / MIME / 魔数；
- 图片 / 视频 / 音频 / 文件大小上限。

## 6. 数据库

```text
database/148_issue_rich_editor.sql
```

仅 additive：

```sql
ALTER TABLE sc_issue_media ADD scope / field_key / note_id / index;
```

无 `DROP` / `DELETE` / `TRUNCATE`。

## 7. 发布后检查

- `/health` 返回 `3.75.0`；
- `X-Release-Id` 为 `git-ai-test-v3.75.0`；
- tag `ai-test-v3.75.0` 指向发布提交；
- 回滚点：`ai-test-v3.74.0`。

## 8. 已知边界

- 任务 / 消息内联资源落到公开 uploads，未使用问题媒体鉴权下发；
- 需求中心、售后、结算等核心业务长文本尚未接入富文本；
- 富文本依赖 JS 同步隐藏字段，服务端始终二次清洗；
- 单行字段使用紧凑模式，日期/数量/金额保持原生 input。
