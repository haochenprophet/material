# 后续自动化任务队列

> 规则：每轮取最前 PENDING；确认项按 `AUTOMATION-DEFAULTS.md` 默认执行；无法自动的移到末尾 HUMAN，并汇总到 `HUMAN-INTERVENTION.md`。

## A. 旧库全量数据（本轮）

| ID | 任务 | 验收 | 状态 |
|---|---|---|---|
| AUTO-001 | 新建 `legacy_part` 表 | 93 表 | DONE |
| AUTO-002 | 13 类 legacy 分类器 | 13 映射 | DONE |
| AUTO-003 | 导入 25,267 条 Greatwall CIS | 全量可查 | DONE |
| AUTO-004 | 旧库料号查询仓储 | 分类/子类/关键词 | DONE |
| AUTO-005 | 品类页“旧库样本”入口 | `/category/{slug}/parts` | DONE |
| AUTO-006 | 旧库分页/子类过滤 | 50/页 | DONE |
| AUTO-007 | 旧库导入幂等 | 重跑不重复 | DONE |
| AUTO-008 | 旧库导入测试 | 11 PASS | DONE |
| AUTO-009 | 25k 数据计数看板 | 13 类计数 | DONE |
| AUTO-010 | 旧库检索性能索引校验 | EXPLAIN/查询 | DONE |

## B. 品类页增强

| ID | 任务 | 验收 | 状态 |
|---|---|---|---|
| AUTO-011 | 旧库样本入口加入首页/搜索 | 双入口 | PENDING |
| AUTO-012 | 品类页显示真实旧库条数（非配置） | DB count | PENDING |
| AUTO-013 | 旧库样本 CSV 导出 | 前 1000 行 | PENDING |
| AUTO-014 | 子类空态/无结果优化 | 不 500 | PENDING |
| AUTO-015 | 旧库关键词高亮 | XSS 安全 | PENDING |
| AUTO-016 | 品类页 25k 计数 SEO 文案 | title/desc | PENDING |
| AUTO-017 | 旧库样本 API | 只读/分页 | PENDING |
| AUTO-018 | 旧库样本 sitemap（可索引策略） | noindex 或不收录 | PENDING |
| AUTO-019 | 旧库样本移动端 390 | 无溢出 | PENDING |
| AUTO-020 | 全量样本回归 | 13 页 + parts | PENDING |

## C. 自动化 / 队列

| ID | 任务 | 验收 | 状态 |
|---|---|---|---|
| AUTO-021 | 默认决策文档 | 已覆盖确认项 | DONE |
| AUTO-022 | 人工干预清单 | H01–H12 | DONE |
| AUTO-023 | 队列状态脚本 | 显示下一 PENDING | PENDING |
| AUTO-024 | 自动校验入口 | verify/release | PENDING |
| AUTO-025 | 队列状态一致性测试 | 500/累计 | PENDING |
| AUTO-026 | 失败任务自动归集 | HUMAN 末尾 | PENDING |
| AUTO-027 | 发布前自动快照 | manifest only | PENDING |
| AUTO-028 | Git tag 自动化 | 无副本 | PENDING |
| AUTO-029 | 网络推送重试记录 | 不伪造成功 | PENDING |
| AUTO-030 | 自动化运行日志 | storage/logs | PENDING |

## D. 生产准备

| ID | 任务 | 验收 | 状态 |
|---|---|---|---|
| AUTO-031 | MySQL 25k 导入 runbook | 预发步骤 | PENDING |
| AUTO-032 | 25k MySQL 压测 | p95<300ms | PENDING |
| AUTO-033 | 数据备份/恢复演练 | 新库恢复 | PENDING |
| AUTO-034 | 健康检查覆盖旧库表 | healthcheck | PENDING |
| AUTO-035 | 生产配置样例更新 | env/deploy | PENDING |
| AUTO-036 | 权限最小化审查 | 只读/管理员 | PENDING |
| AUTO-037 | 旧库数据脱敏/版权说明 | 授权/免责声明 | PENDING |
| AUTO-038 | 错误日志/慢查询 | 可观测 | PENDING |
| AUTO-039 | 发布 checklist 更新 | 93 表 | PENDING |
| AUTO-040 | 回滚演练 | tag/worktree | PENDING |

## E. 最后：人工项

| ID | 任务 | 原因 | 状态 |
|---|---|---|---|
| AUTO-041 | 真机验收 | 无实机 | HUMAN |
| AUTO-042 | 真实支付/清算 | 无机构 | HUMAN |
| AUTO-043 | 真实商家/报价接入 | 无授权 | HUMAN |
| AUTO-044 | 立创完整类目/素材授权 | 需授权 | HUMAN |
| AUTO-045 | 生产 MySQL/部署 | 无生产权限 | HUMAN |
| AUTO-046 | 工商 KYC/OCR | 无接口 | HUMAN |
| AUTO-047 | 监控/告警接入 | 无平台 | HUMAN |
| AUTO-048 | 安全审计 | 第三方 | HUMAN |
| AUTO-049 | GitHub 推送 | 网络阻断 | HUMAN |
| AUTO-050 | 上线后 field Web Vitals | 需真实流量 | HUMAN |

## 下一项

```text
AUTO-011 旧库样本入口加入首页/搜索
```
