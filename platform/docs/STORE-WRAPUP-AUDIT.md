# 店铺项目收尾审计（v3.72.0）

- 日期：2026-12-10
- 分支：`ai-test`
- 版本：`3.72.0`
- 用途：50 轮店铺增强后的全面收尾记录

## 1. 工作区与发布

```text
HEAD              f916e502
origin/ai-test    f916e502（推送成功）
tag               ai-test-v3.72.0 -> 5b7aa7e1
工作树            clean
```

说明：

- `5b7aa7e1` 为发布代码提交；
- 之后的 README/收尾文档提交保留在 `ai-test` 分支，不移动 release tag。

## 2. 临时产物清理

清理目标：

```text
material/platform/storage/tmp-*.sqlite / tmp-*.sqlite3 / tmp-*.db
```

结果：

| 项 | 数量 |
|---|---:|
| 删除测试临时 SQLite | 341 |
| 释放空间 | 58.29 MB |
| 剩余 `tmp-*` | 0 |
| storage 剩余文件 | 262 |
| storage 剩余大小 | 9.61 MB |

未删除：

- 业务数据；
- 上传文件；
- 发布证据；
- Git 跟踪文件。

## 3. 审计结果

### 3.1 代码审计

```text
php bin/code-audit.php
status: PASS（0 个未接受阻断项）
```

原有 `accepted` 项保持既有状态，未新增店铺阻断项。

### 3.2 PHP 审计

```text
php bin/php-audit.php
status: PASS
```

### 3.3 迁移审计

```text
php bin/migration-audit.php
tables: 77 unique / 77 total
OK: ≥45 unique tables, no duplicate/missing
```

### 3.4 DB/PHP 一致性

```text
files=996 sql=2060 dynamic=779 issues=13 errors=0
```

13 项为已有分类项：

- `dev_fixture_table` 8；
- `tool_managed_table` 3；
- `external_table_other_db` 2。

无 error。

### 3.5 CSRF 审计

```text
post_routes=56
csrf_guarded=54
missing:
  /webhooks/logistics      （公开回调，非表单）
  /demands/deposit/callback（公开回调，HMAC 验签）
status=warn
```

两个缺失项均为公开回调端点，依赖签名/密钥校验，不属于店铺表单。
店铺 POST 路由均受 CSRF 保护。

### 3.6 权限审计

```text
status: PASS
warnings: 0
```

## 4. 文档与链接

检查文件：

- `README.md`；
- `docs/STORE-ENGINEERING-REPORT.md`；
- `docs/STORE-50-ROUND-ACCEPTANCE.md`；
- `docs/STORE-50-FINAL-VERIFICATION.md`；
- `docs/STORE-OVERVIEW-API.md`；
- `docs/RELEASE-SMOKE-v3.72.0.md`。

结果：

```text
broken links = 0
```

## 5. README 修正

原 README 仍停留在 `v0.1.0` 并声称“未接 MySQL/账号/KYC/支付/物流”，与实际不符。

已更新：

- 版本 → `3.72.0`；
- 店铺路由与能力；
- 数据库环境变量；
- 发布/检查命令；
- 店铺工程报告/验收/API 文档入口；
- 当前边界与数据库删除策略链接。

## 6. 最终门禁

```text
verify.php：       PASS 1,361 / FAIL 0 / WARN 0
release-check.php：release: READY
store_management： PASS 52 / FAIL 0
health：           3.72.0 / git-ai-test-v3.72.0
```

## 7. 结论

```text
WRAP-UP PASS
```

- 远端分支与 tag 已核对；
- 临时测试产物已清理；
- 代码/迁移/权限/一致性审计无新增阻断；
- 文档链接完整；
- README 与当前版本一致；
- 门禁 READY。
