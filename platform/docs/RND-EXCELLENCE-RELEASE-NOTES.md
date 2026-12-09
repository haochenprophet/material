# 研发产品卓越层 · 发布说明（v3.70.0）

> 发布对象：研发负责人（rd）、NPI 负责人、PMO、管理员、DBA。  
> 发布结论：**GO-WITH-RISKS（无 P0/P1）**；发布门禁仅剩既有 e2e 基线 7/10（非本模块）。  
> 完整证据：`RND-EXCELLENCE-RELEASE-READINESS.md`、`RND-EXCELLENCE-VERIFICATION-LOG.md`、`RND-EXCELLENCE-ARCHITECTURE-REVIEW.md`。

## 1. 这次发布解决什么

把乔布斯的产品/研发理念落成可执行、可审计、可门禁的管理系统，而不是“口号看板”：

- **Focus**：WIP 上限、专注项、Ship 里程碑；
- **Craft**：24 条 PI（19 自动 + 5 人工）、五透镜评分；
- **Ownership**：DRI 五维矩阵、保密等级；
- **Accountability**：评审日历、逾期门禁、审计事件（SHA-256 哈希链）；
- **Ship**：阶段门、Ship 延迟原因、NPI 卓越守卫。

## 2. 用户可见变化

| 区域 | 变化 |
|---|---|
| `/rnd/excellence` | 五透镜 KPI、24 PI 措施/覆盖、组合评分卡、专注、DRI、评审日历、Ship 就绪、保密徽章、操作审计、评估/专注/评审表单 |
| `/rnd/programs/{id}` | 研发程序详情嵌入卓越面板；受限密级仅显示徽章与链接 |
| `/laptop-npi/stage/decide` | 批准阶段前强制卓越门禁；project_id 映射重复时 **fail-closed** |
| 权限 | `rnd.view` 查看、`rnd.manage` 写、`rnd.excellence.secret` 仅管理员提交 secret |
| i18n | 12 语言短语兜底；UI 中文残留 0（业务正文 P3） |
| 运维 | healthcheck 支持 `--json`：表/列/索引/哈希链/JSON/secrecy/映射治理 |

## 3. 评分与门禁口径

- 分数 = `100 − 10×blockers − 5×warnings`；未评估按 40 分/risk。
- 等级：excellent（0 blocker/0 warning，≥90）、strong（≥75 且 ≤1 blocker）、watch（≥60）、risk（<60）。
- 门禁阻断：未评估、分数 blocker、DRI 不完整、WIP 超限、缺 Ship 里程碑、Ship 延迟无原因、评审逾期；R&D/NPI 批准阶段复用同一门禁。

## 4. 升级/部署（DBA）

1. 备份目标库；
2. 新库执行 `database/131_rnd_excellence.sql`（4 表，仅 CREATE）；
3. 旧库执行 `php platform/bin/rnd-excellence-upgrade-dri.php`（幂等补 `dri_json`/event 哈希列）；
4. `php platform/bin/rnd-excellence-healthcheck.php --json`，FAIL=0；WARN 记录发布说明；
5. 可选：清理重复 project_id（人工确认）后执行 `database/132_rnd_program_project_unique.sql`；
6. `bin/snapshot.php` → `verify.php` → `release-check.php`；
7. 角色/培训：rd、NPI、PMO、管理员。

## 5. 已知问题（发布说明必须列出）

- V14-R1/V6-N1：project_id 防重为运行时 + NPI fail-closed，DB 唯一索引需 DBA 治理；
- V20-R1：事件哈希链 tamper-evident，无外部签名/时间戳；MySQL 已加 `FOR UPDATE`、SQLite 依赖写锁，并发未压测；尾删/DB 管理员重算不可检；
- 密级仅页面级脱敏，导出/分享需 PMO 复核；
- 5 条 manual PI 依赖季度人工评审纪要；
- healthcheck 不校验列类型全量差异；MySQL 真库由 DBA 执行并留证；
- i18n 业务正文未全部走 `t()`（P3）。

## 6. 验收命令

```powershell
php platform/bin/verify.php                 # 期望 PASS 1279 / FAIL 0 / WARN 0
php platform/tests/rnd-excellence-domain.php
php platform/tests/rnd-excellence-repository.php
php platform/tests/rnd-excellence-pages.php
php platform/tests/rnd-excellence-contract.php
php platform/tests/rnd-excellence-integration.php
php platform/tests/rnd-excellence-db-e2e.php
php platform/tests/rnd-excellence-release-readiness.php
php platform/tests/rnd-excellence-healthcheck-json.php
php platform/bin/release-check.php          # 期望仅既有 e2e 基线 BLOCKED
```

## 7. 支持与回滚

- 回滚：切回上一发布标签；131/132 表保留，旧版本忽略；本模块无 DELETE/DROP/TRUNCATE。
- 审计事件只增不减；错误通过新事件修正并在评审纪要说明。
- 事件/评估异常降级为不阻断主操作（AppLog warning），部署后先跑 healthcheck 确认表/列/链完整。
