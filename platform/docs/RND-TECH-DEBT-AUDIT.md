# 研发系统技术债审计（迭代 37）

> 范围：1000 轮目标新增的 134 职能矩阵 / 财务 / 概念、135 硬件 payload、NPI 门禁预览与周报导出。
> 方法：静态走查 + 纯函数单测补充；仅修复 1 个高价值正确性问题，其余列入待办，不做破坏性变更。

## 1. 已修复

| ID | 级别 | 问题 | 修复 | 回归 |
|---|---|---|---|---|
| F1 | P1（正确性） | `RndFunctionMatrixPageData::data()` 在同一事件循环中混合提取事项/特性/硬件审计行，任一类型达到 10 条即 `break`，导致其他类型审计被截断 | 提取纯函数 `auditRowsFromEvents()`，三类各自限 10、互不截断；`data()` 单次查询后调用 | pages 新增“审计提取按类型各自限 10 / 互不截断”2 项，**62 PASS** |

## 2. 待办（不本轮修复）

| ID | 级别 | 发现 | 建议 |
|---|---|---|---|
| F2 | P2 | 财务趋势对最多 8 个程序逐个查询 `financeHistory()`（N+1，但有上限） | 数据量增大后改为单条窗口查询/缓存（迭代 40 已加 PageData 请求内缓存，同请求复用） |
| F3 | P2 | 134 事项/特性无密级字段，`rnd.view` 可看全部程序 | 下一阶段引入 `secrecy` 或按程序授权（迭代 41 已出方案文档 `docs/RND-MATRIX-AUTHZ-PLAN.md`，待产品决策） |
| F4 | P2 | 列表上限 500/200，无分页 | 大数据量前加分页或按程序过滤（迭代 39 已完成按程序过滤：`data(?programId)` + 面板 GET 过滤） |
| F5 | P3 | PageData 数据库路径主要靠页面渲染间接覆盖，没有独立 SQLite 集成测试 | 增加 inline schema 的 PageData DB 测试（迭代 38 已完成：`tests/rnd-pagedata-db.php` 13 PASS） |
| F6 | P3 | 周报导出与页面各自查询一次事件/评估，存在读放大 | 可复用同一请求内缓存（迭代 40 done） |
| F7 | P3 | 集成测试用固定 `substr` 窗口断言 Router，代码增长会误报 | 迭代 56 已用 `tests/support/router_slice.php` 边界提取替换；迭代 57 增 `router_has_ordered` 防止缺失锚点时静默通过 |
| F8 | P3 | `RndGatePreview` 重复构造 NPI/卓越仓储实例 | 迭代 76 已改为每请求单次构造，并补纯函数独立单测 |
| F9 | P3 | PageData 纯函数主要靠页面测试间接覆盖 | 迭代 78 新增 `tests/rnd-pagedata-unit.php`（13 项），覆盖 owner/feature/finance/focus/audit/actions |

## 3. 边界与结论

- 本轮无 DB 删除、无破坏性 DDL、无接口破坏；F1 只改变页面审计行提取逻辑。
- 验证：`verify.php` 0 FAIL；`release-check` 仅既有 e2e 基线 BLOCKED；i18n UI 0。
- 结论：新增模块可维护性可接受；F1 已消除“审计不可见”风险，F3 是最需要产品决策的下一步（密级/授权）。
