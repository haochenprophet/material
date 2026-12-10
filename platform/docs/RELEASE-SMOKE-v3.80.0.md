# v3.80.0 发布 Smoke 证据

## 1. 版本

```text
VERSION 3.80.0
RELEASE git-ai-test-v3.80.0
```

## 2. 门禁

```text
release-check.php：READY
verify.php：PASS 1,361 / FAIL 0 / WARN 0
rich-editor：PASS 37 / FAIL 0
demand-center：PASS 161 / FAIL 0
batch21-after-sales：PASS 113 / FAIL 0
```

## 3. 需求富文本

```text
GET /demands
→ 2 个富文本编辑器（spec / quality_requirements）
→ 无原生 spec/quality textarea

发布
→ 服务端 RichText::sanitize
→ 卡片摘要 plainText
→ 详情 RichText::html
→ 去重/风控 plainText
→ 模板保存 sanitize
```

## 4. 售后富文本

```text
GET /buyer/after-sales → 1 个富文本编辑器
POST create → reason sanitize
详情 → RichText::html
搜索 → reason_plain
CSV → plainText
```

## 5. 数据库

```text
149 sc_rich_resource
150 plain generated columns
151 rich column widening
152 after-sales reason widening + reason_plain
```

均为 additive / widening，无 DELETE/DROP/TRUNCATE。

## 6. 发布后检查

- `/health` 返回 `3.80.0`；
- `X-Release-Id` 为 `git-ai-test-v3.80.0`；
- tag `ai-test-v3.80.0`；
- 回滚点 `ai-test-v3.79.0`。
