# v3.77.0 发布 Smoke 证据

> 分支：`ai-test` · 日期：2026-12-10  
> 主题：富文本安全加固 + 问题提报页富文本 + 最终验收矩阵

## 1. 版本

```text
VERSION 3.77.0
RELEASE git-ai-test-v3.77.0
```

## 2. 全量门禁

```text
php material/platform/bin/release-check.php
release: READY
```

## 3. 核心测试

```text
rich-editor.php：      PASS 33 / FAIL 0
issue-media.php：      PASS 17 / FAIL 0
comment-rich.php：     PASS 14 / FAIL 0
universal-search.php： PASS 61 / FAIL 0
issue-center-ui.php：  PASS 57 / FAIL 0
issue-5w2h.php：       PASS 11 / FAIL 0
messaging.php：        PASS 20 / FAIL 0
task-center.php：      PASS 41 / FAIL 0
a11y.php：             PASS 92 / FAIL 0
i18n-ui-residual：     PASS 5 / FAIL 0
i18n-locale-coverage： PASS 32 / FAIL 0
verify.php：           PASS 1,361 / FAIL 0 / WARN 0
```

## 4. 安全冒烟

```text
javascript: 链接      → 清除 href
data: 图片            → 移除节点
//evil.example       → 拒绝
../ 路径穿越          → 拒绝
外部 video poster     → 移除
200KB 超长 HTML       → 降级纯文本
<script>/onclick      → 移除
```

## 5. 页面冒烟

```text
GET /issues/8/track → 19 个富文本编辑器
GET /issues/new     → 7 个富文本编辑器
GET /issues/8       → 富文本回复
GET /issues/8/trace → 6 个行内富文本
GET /messages       → 富文本消息编辑器
```

## 6. 数据库

```text
148_issue_rich_editor.sql
scope / field_key / note_id / index
仅 additive
```

## 7. 发布后检查

- `/health` 返回 `3.77.0`；
- `X-Release-Id` 为 `git-ai-test-v3.77.0`；
- tag `ai-test-v3.77.0` 指向发布提交；
- 回滚点：`ai-test-v3.76.0`。

## 8. 已知边界

- 新建问题阶段不内联上传资源；
- 任务/消息资源为公开 uploads；
- 需求中心、售后、结算等尚未接入；
- 富文本无独立 plain-text 全文索引。
