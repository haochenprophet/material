# Release Evidence · 第 219 轮（DB-backed 8091）

> 目的：记录本次真正带数据库/API 的 8091 live 回归；不替代发布前重跑。

## 环境

| 项 | 值 |
|---|---|
| Web | `php -S 127.0.0.1:8091`（当前会话 managed job） |
| DB | MySQL `127.0.0.1:3306` / `mats_platform_next2`（用户 `patent`） |
| API | `API_REQUIRE_TOKEN=0` **仅本地测试环境**，生产禁止 |
| DB 表数 | 264 |

## 门禁

| 项 | 结果 |
|---|---|
| `verify.php` | PASS 1349 / FAIL 0 / WARN 0 |
| `release-check` | READY（exit 0） |
| `e2e`（8091 HTTP API/页面） | **17 PASS / 0 FAIL** |
| `regression`（8091 + 8095/8096/8097） | **24 PASS / 0 FAIL / 5 SKIP** |
| manifest | 2434 files |

## 说明

- `e2e` 已覆盖报价、下单、订单页、结算、BOM、API 等；从上一基线 7 PASS/10 FAIL 恢复为 17/17。
- `regression` 的 SKIP 为 8095 demo 数据漂移（商城/旧库 API）与 8096/8097 未启动；不是代码失败。
- 8095 server 仍使用旧数据；未在其上做 DB 变更。
- MySQL R&D 迁移与 138 成员表**未执行**；F3 仍 pending。

## 结论

代码门禁 + DB-backed 8091 live e2e 均绿；剩余环境项为 8095 demo 数据修复与 MySQL 窗口/签字。
