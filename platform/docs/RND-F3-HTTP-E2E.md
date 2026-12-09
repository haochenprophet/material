# F3 own HTTP 端到端证据

> 日期：2026-12-09；环境：临时 SQLite 夹具 + 本机 PHP server（127.0.0.1:8098），不连 MySQL、不写业务库。

## 运行

```bash
RND_HTTP_E2E=1 php tests/rnd-f3-http-e2e.php
```

默认未设置 `RND_HTTP_E2E=1` 时输出 `SKIP`，不影响 release-check。

## 结果

| 步骤 | 结果 |
|---|---|
| 临时 server 启动 | PASS |
| 登录页 CSRF | PASS |
| rd DB 登录（AUTH_SOURCE=db） | PASS（302） |
| rd 访问 `/rnd/disciplines` | 200 |
| own 显示 program 2 事项/特性 | PASS |
| 不泄漏 program 1 事项/特性 | PASS |
| own 财务仅 program 2 | PASS |
| 合计 | **6 PASS / 0 FAIL** |

## 覆盖

- DB 认证 `user`/`role`/`org_member` + rd 角色；
- `sc_rnd_program_member` 仅 program 2；
- 实际 HTTP 登录、会话、路由、矩阵页面渲染；
- 双程序夹具验证 own 可见性与 program 1 不泄漏。

## Caveat

- 夹具为 SQLite，不是 MySQL；生产前仍需 DB-backed 8091/MySQL 同场景复测。
- 不验证成员写入（F3 签字仍 pending，成员管理锁定）。
- 无数据库删除/DDL；临时文件自动清理。
