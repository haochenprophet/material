# v3.73.0 发布 Smoke 证据

> 分支：`ai-test` · 日期：2026-12-10
> 主题：统一事件时间线

## 1. 版本

```text
VERSION 3.73.0
RELEASE git-ai-test-v3.73.0
```

## 2. 全量门禁

```text
php material/platform/bin/release-check.php
release: READY
```

覆盖：

- verify；
- 领域测试；
- API / auth / DB；
- 批次集成；
- 性能 / 安全 / a11y / i18n；
- 规模特性；
- 代码审计；
- RND 门禁；
- manifest audit。

## 3. 时间线测试

```text
tests/timeline.php： PASS 28 / FAIL 0
tests/a11y.php：     PASS 92 / FAIL 0
verify.php：         PASS 1,361 / FAIL 0 / WARN 0
```

## 4. API Smoke

```text
GET /api/v1/timeline/issue/1      → 200
GET /api/v1/timeline/task?key=…   → 200
GET /api/v1/timeline/store        → 200（店铺上下文）
GET /api/v1/timeline/merchant     → 200（店铺上下文）
GET /api/v1/timeline/project/1    → 200
```

CSV：

```text
GET /issues/1/trace.csv              → 200，UTF-8 BOM
GET /task-center/task.csv?id=…       → 200，UTF-8 BOM
```

## 5. 页面 Smoke

```text
/issues/1/trace          200
/task-center/task?id=…   200
/seller/store            200
/seller                  200
/supply-chain            200
```

## 6. 发布后检查

- `/health` 返回 `3.73.0`；
- `X-Release-Id` 为 `git-ai-test-v3.73.0`；
- tag `ai-test-v3.73.0` 指向发布提交；
- 回滚点：`ai-test-v3.72.0`。

## 7. 已知边界

- 风控/质检为时点视图；
- 店铺/买家/卖家/商家为派生聚合；
- 库存流水基于 `sc_inventory_txn`；
- 附件不进入时间线摘要。
