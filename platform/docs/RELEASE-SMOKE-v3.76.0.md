# v3.76.0 发布 Smoke 证据

> 分支：`ai-test` · 日期：2026-12-10  
> 主题：问题提报页富文本 + 富文本数据一致性

## 1. 版本

```text
VERSION 3.76.0
RELEASE git-ai-test-v3.76.0
```

## 2. 全量门禁

```text
php material/platform/bin/release-check.php
release: READY
```

## 3. 核心测试

```text
tests/rich-editor.php        PASS 30 / FAIL 0
tests/universal-search.php   PASS 61 / FAIL 0
tests/issue-media.php        PASS 17 / FAIL 0
issue-center-ui.php          PASS 57 / FAIL 0
issue-5w2h.php               PASS 11 / FAIL 0
a11y.php                     PASS 92 / FAIL 0
i18n-ui-residual             PASS 5 / FAIL 0
i18n-locale-coverage         PASS 32 / FAIL 0
verify.php                   PASS 1,361 / FAIL 0 / WARN 0
```

## 4. 页面冒烟

```text
GET /issues/new
→ 7 个 data-rich-editor
→ 0 个原生 textarea
→ 1 个 rich-editor.js
→ 无 PHP Warning
```

```text
POST /issues action=create
→ 富文本描述入库
→ <script> 移除
→ 详情页颜色/粗体/链接正常
→ 5W2H What 富文本入库
```

## 5. 数据一致性

```text
相似问题匹配：RichText::plainText(description)
Trace 自动 Why：RichText::plainText(description)
问题 CSV：剥离 HTML
消息搜索摘要：剥离 HTML
```

## 6. 发布后检查

- `/health` 返回 `3.76.0`；
- `X-Release-Id` 为 `git-ai-test-v3.76.0`；
- tag `ai-test-v3.76.0` 指向发布提交；
- 回滚点：`ai-test-v3.75.0`。

## 7. 已知边界

- 新建问题阶段不内联上传资源；
- 任务/消息资源仍使用公开 uploads；
- 需求中心、售后、结算等文本尚未富文本化；
- 富文本正文未建立独立 plain-text 全文索引。
