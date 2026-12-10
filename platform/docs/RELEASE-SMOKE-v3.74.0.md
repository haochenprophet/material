# v3.74.0 发布 Smoke 证据

> 分支：`ai-test` · 日期：2026-12-10
> 主题：问题多媒体描述（文字 / 图片 / 声音 / 视频 / 文件 / 超级链接）

## 1. 版本

```text
VERSION 3.74.0
RELEASE git-ai-test-v3.74.0
```

## 2. 全量门禁

```text
php material/platform/bin/release-check.php
release: READY
```

## 3. 本轮新增测试

```text
tests/issue-media.php： PASS 15 / FAIL 0
```

覆盖：

- 扩展名白名单（音频/视频/图片/文件）；
- 音频 MIME 与魔数；
- 非法类型拒绝；
- 链接规范化、非法链接、上限；
- SQLite 仓储写入/排序/内部可见性；
- 创建表单、编辑器、详情展示、鉴权路由、additive 迁移契约。

回归：

```text
tests/auth.php：            PASS 29 / FAIL 0
tests/issue-center-ui.php： PASS 57 / FAIL 0
tests/issue-management.php：PASS 18 / FAIL 0
tests/issue-5w2h.php：      PASS 11 / FAIL 0
tests/i18n-ui-residual：    PASS 5 / FAIL 0
tests/i18n-locale-coverage：PASS 32 / FAIL 0
tests/batch20-order：       PASS 57 / FAIL 0
tests/batch20-payment：     PASS 104 / FAIL 0
verify.php：                PASS 1,361 / FAIL 0 / WARN 0
```

## 4. HTTP 冒烟

创建带音频 + 超级链接的问题：

```text
问题号：ISS-20261210-256F5F
多媒体：audio（voice）+ link（现场报告）
```

详情页：

```text
/issues/7
→ 显示「多媒体描述」
→ <audio controls>
→ 现场报告链接
```

媒体下发：

```text
GET /issues/media/1
→ 200
→ Content-Length、Content-Disposition、X-Content-Type-Options
```

表单：

```text
GET /issues/new
→ 200
→ enctype="multipart/form-data"
→ 多媒体编辑器、录音、链接字段
```

## 5. 数据库

迁移：

```text
database/147_issue_media.sql
→ CREATE TABLE IF NOT EXISTS sc_issue_media
→ 无 DROP / DELETE / TRUNCATE
```

本地应用：

```text
php platform/bin/db-migrations-apply.php --database=mats_platform_next2 --files=147 --execute
```

## 6. 发布后检查

- `/health` 返回 `3.74.0`；
- `X-Release-Id` 为 `git-ai-test-v3.74.0`；
- tag `ai-test-v3.74.0` 指向发布提交；
- 回滚点：`ai-test-v3.73.0`。

## 7. 已知边界

- 录音依赖浏览器 MediaRecorder，不支持时回退文件上传；
- 媒体写入失败时问题保留并提示补充；
- 未关联的孤儿文件需要离线清道夫，不能自动删除业务数据；
- 链接只接受 http(s)；
- 文件只接受白名单类型。
