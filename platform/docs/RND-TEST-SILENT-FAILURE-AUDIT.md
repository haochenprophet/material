# 旧测试静默异常治理（专项）

> 背景：`bootstrap` 的异常处理器长期不设置 CLI 退出码，导致部分旧测试抛异常后仍以 0 退出，release-check 出现“假 PASS”。
> 本轮只读审计 + 最小 schema 修复，未改全局异常语义（避免一次性暴露大量历史问题）。

## 1. 已确认的假通过

| 测试 | 根因 | 修复 |
|---|---|---|
| ledger-posting | 测试 schema 缺 `sc_ledger_period` | 补表 |
| payment-refund-approval | 同上 | 补表 |
| batch18-rfq-quote | `sc_rfq_line` 缺 `brand/package_type/params_text`（迁移 119 未同步到测试 schema） | ALTER ADD COLUMN |
| batch18-price-comparison | 同上 | ALTER ADD COLUMN |

## 2. 验证方式

`tests/test-silent-failure-regression.php` 以 `DSH_CLI_STRICT_EXIT=1` 子进程运行上述 4 个测试，要求真实 exit 0 且输出 `结果：PASS`，防止再次被全局 handler 掩盖。

## 3. 剩余风险

- 全局 CLI 异常仍不设退出码；仅 R&D 4 个 CLI 与上述回归测试启用严格模式。
- 建议下一步：全量测试逐个启用 `DSH_CLI_STRICT_EXIT=1`，按失败清单补 schema/夹具，再统一打开全局严格退出。

## 4. 批量严格扫描记录（2026-12-09）

- 扫描 31 个核心测试（ledger/payment/order/refund/rfq/contract/invoice/audit/auth/task/rnd/npi 等）：
  - 12 个首批：全部 PASS；
  - 19 个交易/订单/发票：全部 PASS；
- 合计 31 PASS / 0 FAIL（含上一轮修复的 4 个）。
- 未纳入：需要 HTTP 服务/真实 DB 的 e2e、db-live、auth-db-live 等环境依赖测试。
- 结论：已修复的 4 个假 PASS 未见复发；剩余 355 个测试可按模块分批用 `bin/test-strict-scan.php` 扫描。

### 第二批（同日晚）

- 业务/AI/缓存/批次模块 30 个：30 PASS；
- 全部 `rnd-*` / `laptop-npi*` 53 个：53 PASS（其中 `rnd-event-chain-head-mysql` 为 gated SKIP，扫描工具已按 SKIP 处理）；
- 合计累计 **114 个测试严格扫描，0 失败**。
- `test-strict-scan` 增加 SKIP 判定，避免把“无 DB 的 gated 测试”误报为失败。

### 第三批（batch21+/项目/安全）

- batch21/22/45、admin-ui、task 等 7 个：PASS；
- 项目/安全/通知/限流 10 个：PASS；
- 累计 **131 个测试严格扫描，0 失败**（无效文件名不计入）。

### 第四批（发布/目录/评论）

- batch45/6-9、bom/catalog/category/comment 等 26 个：26 PASS；
- 扫描器补充兼容 `14 通过 / 0 失败` 与 `PASS n / FAIL 0` 两种旧输出格式；
- 累计 **157 个测试严格扫描，0 失败**。

### 第五批（数据/企业/文件）

- 32 个测试：29 PASS；
- 3 个未通过（非 R&D 域）：
  - `db-optimization`：依赖本机 MySQL 连接/数据，严格模式下无库直接失败；
  - `db-php-consistency`：连接了本机 MySQL 后报告 `table_missing/静态 SQL` 漂移，属环境/既有 schema 问题；
  - `file-preview-browser`：浏览器运行时报 `ready is not defined`，根因是 `app.js` 最后一个 IIFE 调用了作用域外的 `ready`；已改为局部 DOM-ready 检测，测试 23 PASS。
- 累计有效扫描 **186 个测试**，除上述 2 个环境依赖 + 1 个前端候选缺陷外均 PASS。

### 第六批（财务/库存/发票/问题/登录）

- 34 个测试：34 PASS；
- 累计 **220 个测试严格扫描**（已知 2 个环境依赖失败单独登记，不计入假通过）。

### 第七批（物料/迁移/订单/支付/权限）

- 42 个测试：42 PASS；
- 累计 **262 个测试严格扫描**。

### 第八批（项目/质量/推荐/退款/发布/评价/RFQ）

- 22 个测试：22 PASS；
- 累计 **284 个测试严格扫描**。

## 5. 验收

- `test-silent-failure-regression` 4 PASS；
- `verify` 0 FAIL；`release-check` 无新增失败。

## Full strict scan (348 tests)

- Excluded 7 env-dependent: e2e, db-live, auth-db-live, listing-repo-live, payment-live, file-preview-browser, run.php.
- Remaining 348 tests ran with DSH_CLI_STRICT_EXIT=1: 346 PASS / 2 FAIL.
- Only db-optimization and db-php-consistency fail (local MySQL / existing schema drift).
- No new silent exception-exit-0 case found.

## Round 209 新增测试严格回归

17 个新增/变更测试（CSV 安全、导出审计、财务对象授权、文件 raw 审计、a11y、成员/迁移/窗口预检等）以严格退出模式执行：

- **17 PASS / 0 FAIL**
- 覆盖：csv-safe、silent-regression、strict-scan、db-pending、rnd-cli-robustness、chain-head、matrix-authz、finance-page、file-raw、ui-mobile、label/heading a11y、finance-object-authz、program-access、migration-safety、unique-preflight、mysql-window-report。
- 结论：本轮新增代码未引入“异常但 exit 0”假通过。

## Round 244 新增 live/F3 测试严格回归

7 个新增测试（角色映射、F3 own 逻辑、live gate、F3 HTTP、live pages、MySQL F3 HTTP、角色矩阵）严格模式：

- **7 PASS / 0 FAIL**（默认 SKIP 的 live 测试在无环境时 exit 0，严格扫描不误报）
- 结论：live/F3 测试自身没有异常退出假通过。

