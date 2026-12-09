# 260 轮收尾计划（256–260）

> 原则：不引入新功能；优先回归、证据归档、文档与闭环；无数据库删除。

## 256
- 冻结外部并发改动；最终审计当前工作区；
- 归档 release evidence / live 证据 / MySQL 窗口记录；
- 确认 manifest、Router/引擎/healthcheck 哈希一致。

## 257
- UI/a11y/流程最后补全（只做低风险修复）；
- 全量 a11y、i18n、导出、角色矩阵回归；
- 修复最近并发改动引入的契约漂移。

## 258
- 全量测试与 strict scan；
- `RND_LIVE_DB=1` live gate（若环境可用）；
- 回归 release-check 至 READY；记录 SKIP 原因。

## 259
- 需求追踪最终审计（连续编号、DONE、测试证据）；
- 汇总文档：交付清单、指标、风险、未闭环人工事项；
- 最终 verify/release-check。

## 260
- 生成 1–260 轮总汇总；
- 确认目标证据（verify 0 FAIL、全部测试 PASS、release-check 无新增失败、追踪完整）；
- 标记目标完成。

## 需人工确认
- F3 四问签字；
- 生产 MySQL 窗口/备份回滚；
- 8095 demo 数据修复；
- 任何数据库删除。
