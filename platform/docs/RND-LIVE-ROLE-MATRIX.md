# 8091 角色×页面/导出 live 矩阵

> 日期：2026-12-09；目标：DB-backed 8091，demo 角色登录，验证权限边界。

## 运行

```bash
RND_LIVE_HTTP=1 php tests/rnd-live-role-matrix.php
```

默认 SKIP；`RND_BASE_URL` 可覆盖地址。

## 矩阵（20 PASS / 0 FAIL）

| 端点 | admin | finance | rd | npi | buyer |
|---|---|---|---|---|---|
| `/rnd` | 200 | 403 | 200 | 200 | 403 |
| `/rnd/finance` | 200 | 200 | 403 | 403 | 403 |
| `/rnd/programs/export.csv` | 200 | 403 | 200 | 200 | 403 |
| `/rnd/disciplines/report` | 200 | 403 | 403 | 403 | 403 |

## 本轮修复

- `/rnd/programs/export.csv` 与 `/rnd/disciplines/report` 原先对“已登录但无权限”返回 302 到登录页；已改为 **403 Forbidden**。
- 未登录仍跳登录页。

## Caveat

- demo 认证（无 DB id）下 rd 无成员，矩阵/财务按 fail-closed 空；
- 不覆盖 F3 own（MySQL/SQLite HTTP E2E 另测）；
- 无数据库写操作。
