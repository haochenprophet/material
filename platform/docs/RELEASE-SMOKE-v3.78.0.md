# v3.78.0 发布 Smoke 证据

> 分支：`ai-test` · 日期：2026-12-10  
> 主题：资源鉴权、plain-text 物化、R&D/交易备注富文本

## 1. 版本

```text
VERSION 3.78.0
RELEASE git-ai-test-v3.78.0
```

## 2. 门禁

```text
release-check.php：READY
verify.php：PASS 1,361 / FAIL 0 / WARN 0
```

## 3. 核心测试

```text
rich-editor：        PASS 35 / FAIL 0
rich-resource：      PASS 15 / FAIL 0
universal-search：   PASS 61 / FAIL 0
rnd-pages：          PASS 36 / FAIL 0
rnd-excellence-pages PASS 248 / FAIL 0
batch19-contract：   PASS 128 / FAIL 0
batch20-order：      PASS 57 / FAIL 0
batch20-payment：    PASS 104 / FAIL 0
```

## 4. 资源鉴权冒烟

```text
POST /task-center/media/upload
→ /resources/{id}
→ storage/rich-resource

GET /resources/{id}（登录）→ 200 audio/mpeg
GET /resources/{id}（未登录）→ 404
Range: bytes=-100 → 206 bytes 403-502/503
Range: bytes=999999- → 416
HEAD → 200

GET /uploads/tasks/...（登录）→ 200
GET /uploads/tasks/...（未登录）→ 404
```

## 5. 页面冒烟

```text
/rnd/requirements  1 富文本
/rnd/iterations    1 富文本
/rnd/releases      1 富文本
/rnd/excellence    1 富文本
/buyer/orders      1 富文本
/buyer/contracts   1 富文本
/buyer/payments    1 富文本
```

## 6. 数据库

```text
149 sc_rich_resource
150 generated plain columns
151 widen rich columns
```

均为 additive / widening，无 DELETE、DROP、TRUNCATE。

## 7. 发布后检查

- `/health` 返回 `3.78.0`；
- `X-Release-Id` 为 `git-ai-test-v3.78.0`；
- tag `ai-test-v3.78.0` 指向发布提交；
- 回滚点：`ai-test-v3.77.0`。

## 8. 已知边界

- 需求 spec/quality、售后 reason、点评 content 仍按审计保留原生 textarea；
- 生成 plain 列为 MySQL 8 特性，其它驱动回退；
- 旧公开文件仍位于 public，但访问经鉴权垫片；
- 未启用 FULLTEXT/ngram。
