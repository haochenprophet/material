# v3.79.0 发布 Smoke 证据

## 1. 版本

```text
VERSION 3.79.0
RELEASE git-ai-test-v3.79.0
```

## 2. 门禁

```text
release-check.php：READY
verify.php：PASS 1,361 / FAIL 0 / WARN 0
rich-editor：PASS 36 / FAIL 0
rich-resource：PASS 15 / FAIL 0
batch21-after-sales：PASS 113 / FAIL 0
```

## 3. 售后富文本

```text
GET /buyer/after-sales → 1 个富文本编辑器
POST /buyer/after-sales/create → 富文本原因入库
详情 → RichText::html 渲染
CSV → RichText::plainText
搜索 → reason_plain
```

## 4. 数据库

```text
152_after_sales_reason_rich.sql
reason MEDIUMTEXT
reason_plain generated column
additive / widening only，无 DELETE/DROP
```

## 5. 发布后检查

- `/health` 返回 `3.79.0`；
- `X-Release-Id` 为 `git-ai-test-v3.79.0`；
- tag `ai-test-v3.79.0`；
- 回滚点 `ai-test-v3.78.0`。
