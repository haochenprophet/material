# 研发产品卓越层 · 冻结期证据包

> 冻结窗口：2026-12-08 03:10–09:00 CST；版本 **v3.70.0**（`git-ai-test-v3.70.0`）。  
> 用途：发布签署前核对“代码未漂移、门禁未回退、证据可追溯”。每轮追加，不改历史行。

## 1. 冻结基线（03:10）

| 项 | 值 |
|---|---|
| VERSION / RELEASE | `3.70.0` / `git-ai-test-v3.70.0` |
| manifest 文件数 | 2305 |
| verify | PASS 1285 / FAIL 0 / WARN 0 |
| 卓越专项合计 | 440 PASS（162+81+78+61+62+30+8+12+7，含重复统计口径见下） |
| release-check（03:17） | 仅既有 e2e 基线 7/10 BLOCKED；其余 PASS |
| healthcheck（无库） | SKIP，不误报 |
| 关键文件 SHA-256 | 见 `RND-EXCELLENCE-ARTIFACT-DIGEST.md`（artifact-digest 测试对账 12 PASS） |

> 说明：专项测试文件各自独立计数；440 为各文件 PASS 数之和（162+81+78+61+62+30+8+12+7），不代表去重后的用例数。

## 2. 冻结期回归记录

| # | 时间 | 内容 | 结果 |
|---|---|---|---|
| 1 | 03:13 | 9 项卓越测试 + verify | 全 PASS；verify 1285/0/0 |
| 2 | 03:14 | 9 项卓越测试 + healthcheck + verify | 全 PASS；healthcheck SKIP；verify 1285/0/0 |
| 3 | 03:17 | 完整 release-check | 仅 e2e 基线 BLOCKED；无新增失败 |
| 4 | 03:18 | 9 项测试 + 变更审计 | 全 PASS；仅 manifest 差异；verify 1285/0/0 |
| 5 | 03:22 | 完整 release-check #2（证据包后） | 仅 e2e 基线 BLOCKED；无新增失败；verify 1286/0/0 |
| 6 | 04:00 | 巡检回归 #7 + release-check #3 | 全 PASS；仅 e2e 基线 BLOCKED；verify 1286/0/0 |
| 7 | 05:00 | 巡检回归 #8 | 9 测试全 PASS；verify 1286/0/0 |
| 8 | 06:00 | 巡检回归 #9 + release-check #4 | 全 PASS；仅 e2e 基线 BLOCKED；verify 1286/0/0 |
| 9 | 07:00 | 巡检回归 #10 + healthcheck | 9 测试全 PASS；healthcheck SKIP；verify 1286/0/0 |
| 10 | 08:00 | 巡检回归 #11 + 最终 release-check #5 | 全 PASS；仅 e2e 基线 BLOCKED；verify 1286/0/0 |
| 11 | 09:00 | 截止收口 verify + 9 测试 + i18n | verify 1286/0/0；全测试 PASS；UI 0；release-check 08:05 无新增失败 |

## 3. 变更审计口径

```powershell
git -C material status --short platform
git -C material diff --name-only -- platform
```

- 冻结后仅允许：`docs/*` 证据增补、`manifest.json`、验证日志；
- 若出现 `app/`、`views/`、`database/`、`bin/` 差异，必须停止发布并说明。

## 4. 发布签署前必须复跑

```powershell
php platform/bin/verify.php                 # 期望 1285/0/0（若仅证据文档增补则 +N）
php platform/tests/rnd-excellence-*.php     # 期望全 PASS
php platform/bin/release-check.php          # 期望仅既有 e2e 基线 BLOCKED
php platform/bin/rnd-excellence-healthcheck.php --json
```

## 5. 未关闭事项（P3，不阻塞代码发布）

| 项 | 责任 | 上线前动作 |
|---|---|---|
| 132 project_id 唯一索引 | DBA | 备份、清理重复（人工确认）、执行 132、healthcheck PASS |
| MySQL 并发事件写 | DBA/研发 | 双并发压测 `FOR UPDATE` 串行化；SQLite BUSY 记录 |
| 密级行级隔离 | 安全/研发 | 导出/API 前 PMO 复核；后续做仓储/API 行级控制 |
| manual PI 5 条 | PMO | 季度评审纪要 + 抽样审计 |
| MySQL 真库验证 | DBA | 131/CLI/healthcheck/verify 全链留证 |

## 6. 09:00 收口清单

- [ ] 最后一次 release-check 无新增失败；
- [ ] verify 0 FAIL/WARN；
- [ ] 冻结期证据追加完毕；
- [ ] 发布说明/就绪报告/最终报告版本一致；
- [ ] 标记 goal 完成并移交研发/NPI/PMO/DBA。
