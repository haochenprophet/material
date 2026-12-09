# F3 own MySQL HTTP 端到端证据

> 日期：2026-12-09；目标：真实 MySQL `mats_platform_next2` + DB auth + rd 登录 + own 页面。

## 运行

```bash
RND_MYSQL_HTTP_E2E=1 DB_USER=... DB_PASS=... DB_DSN=... php tests/rnd-mysql-f3-http.php
```

默认未设置 `RND_MYSQL_HTTP_E2E=1` 时 SKIP。

## 结果

| 步骤 | 结果 |
|---|---|
| MySQL 临时 server（8094）启动 | PASS |
| 登录页 CSRF | PASS |
| rd MySQL 用户登录 | PASS |
| `/rnd/disciplines` 200 | PASS |
| own item/feature 显示 | PASS |
| secret item 不泄漏 | PASS |
| own 财务显示 | PASS |
| 合计 | **6 PASS / 0 FAIL** |

## 夹具与清理策略

- 测试专用账号 `rd.mysql.e2e@test.local`、role `rd`、程序 9102/9103、成员关系与矩阵/财务行；
- 仅 INSERT/UPDATE，**无 DELETE/DROP/TRUNCATE**；
- 结束后：成员软撤销（`member_role='revoked'`）、账号 `status='disabled'`；
- 夹具行保留但已停用；如需彻底清理必须按 DATABASE-DELETE-POLICY 人工确认。

## Caveat

- 这是测试库夹具，不代表生产数据；
- 仍不覆盖有数据/多角色矩阵与导出全链路；
- F3 签字仍 pending，成员写能力保持锁定。
