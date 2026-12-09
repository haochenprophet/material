# 8091 R&D 页面 live smoke

> 日期：2026-12-09；目标：DB-backed 8091（`mats_platform_next2`，admin demo 登录）。

## 运行

```bash
RND_LIVE_HTTP=1 php tests/rnd-live-pages-smoke.php
```

默认未设置 `RND_LIVE_HTTP=1` 时 SKIP；`RND_BASE_URL` 可覆盖 8091 地址。

## 结果

| 页面 | 结果 |
|---|---|
| `/rnd` | 200 |
| `/rnd/programs` | 200 |
| `/rnd/disciplines` | 200 |
| `/rnd/excellence` | 200 |
| `/rnd/finance` | 200 |
| `/rnd/projects` | 200 |
| `/laptop-npi` | 200 |
| `/rnd/final-items` | 200 |
| `/laptop-npi/programs` | 200 |
| `/laptop-npi/readiness` | 200 |
| `/laptop-npi/templates` | 200 |
| `/laptop-npi/knowledge` | 200 |
| `/rnd/integration` | 200 |
| 合计 | **13 PASS / 0 FAIL** |

## 导出 live 检查

| 端点 | 结果 |
|---|---|
| `/rnd/finance/report.csv?purpose=live-smoke` | 200，含 program_id 表头 |
| `/rnd/finance/report.csv`（无 purpose） | **400 purpose_required** |
| `/rnd/disciplines/report`（MD） | 200，含 `# R&D Weekly Report` |
| `/rnd/disciplines/report.json` | 200，可解析 JSON |
| `/rnd/programs/export.csv?purpose=live-smoke` | 200，含 program_no 表头 |
| **总合计** | **18 PASS / 0 FAIL** |

## 覆盖

- 真实 DB 模式、真实登录/会话、路由与页面渲染；
- 当前 R&D 表为空，覆盖空态而非有数据态；
- 无 Fatal/Uncaught/500；无数据库写操作。

## Caveat

- 仅空态；不替代有数据页面/权限矩阵/导出测试。
- 未覆盖 rd/npi/finance 等角色组合（F3 HTTP E2E 另测 rd own）。
- 临时 cookie 自动删除。
