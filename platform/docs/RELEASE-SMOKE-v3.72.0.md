# v3.72.0 发布后 Smoke 证据

- 日期：2026-12-10
- 版本：`3.72.0`
- Release：`git-ai-test-v3.72.0`
- 分支：`ai-test`
- 提交：`5b7aa7e1`（tag 指向）
- 环境：PHP 8.4.3 / MySQL 8.0.28 / 本地 `http://127.0.0.1:8095`

## 1. 发布身份

```text
tag         ai-test-v3.72.0
commit      5b7aa7e1
remote tag  refs/tags/ai-test-v3.72.0
HEAD        origin/ai-test
```

健康检查：

```json
{
  "version": "3.72.0",
  "release": "git-ai-test-v3.72.0"
}
```

HTTP：

```text
GET /health -> 200
```

## 2. 门禁

```text
verify.php        PASS 1,361 / FAIL 0 / WARN 0
release-check.php release: READY
store_management  PASS 52 / FAIL 0
```

## 3. 店铺页面 Smoke

登录：`seller@demo`

| 路由 | 结果 |
|---|---:|
| `/seller/store` | 200 |
| `/seller/store/orders` | 200 |
| `/seller/store/fulfillment` | 200 |
| `/seller/store/after-sales` | 200 |
| `/seller/store/inventory` | 200 |
| `/seller/store/listings` | 200 |
| `/seller/store/exports` | 200 |

## 4. 导出 Smoke

| 路由 | 结果 |
|---|---:|
| `/seller/store/report.csv` | 200 |
| `/seller/store/orders.csv` | 200 |
| `/seller/store/inventory.csv` | 200 |
| `/seller/store/after-sales.csv` | 200 |
| `/seller/store/reviews.csv` | 200 |

UTF-8 BOM 已在开发阶段逐项验证。

## 5. API Smoke

```text
GET /api/v1/store/overview -> 200
ok=true
store=华强北工控优选
```

## 6. 买家端 Smoke

| 路由 | 结果 |
|---|---:|
| `/shop/hqb-industrial` | 200 |
| `/shops` | 200 |

## 7. 结论

```text
PASS
```

- 发布版本、tag、远端、健康检查一致；
- 店铺管理、导出、API、买家商城均可访问；
- 门禁 READY；
- 无发布阻断项。
