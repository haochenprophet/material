# 审计逐项复核与整改状态

复核时间：2026-11-26 09:20 Asia/Shanghai  
复核对象：`ARCHITECTURE-AUDIT.md`、`DATABASE-AUDIT.md`、`SECURITY-HARDENING.md`  
原则：只标记有代码/测试证据的项；未完成项明确写“未完成”，不把计划当结果。

## 一、架构审计

| 审计项 | 状态 | 证据 / 剩余工作 |
|---|---|---|
| 74.9% app/ 代码不可达 | **部分完成** | 新增 `/finance/statements` 实际调用 `FinancialStatementsEngine`；订单生命周期服务调用持久化仓储。但 RfqEngine/InvoiceTaxEngine/AfterSalesService/GeneralLedger 等大量引擎仍未接入请求链路。 |
| 鉴权分裂（23 POST 仅 check、34 GET 无 permission） | **部分完成** | `/analytics` 已加登录保护；API 默认 Bearer；企业物料 approve/procure 加 enterprise 校验。全量 GET/POST 权限矩阵与资源级授权仍未完成。 |
| 生产配置 debug=true / demo 默认 / API 开放 | **已修复** | `APP_DEBUG` 默认关闭；`SESSION_SECURE` 环境化；`DEMO_MODE` 环境化；`API_REQUIRE_TOKEN` 默认开启（仅显式 0/false/off/no 关闭）。测试：`security-hardening.php`。 |
| CSP 拦截内联脚本 | **已修复** | 每请求 nonce；messages/comments/category/enterprise-detail 内联脚本加 nonce；`security-hardening.php`。 |
| Outbox 失败事件永不重试 | **已修复** | `OutboxRepository::claim()` 接受 failed；新增失败重试断言。 |
| 可靠性组件未接线（worker/租约/Saga/熔断） | **未完成** | 仅有 Outbox 重试修复；无 worker/lease/dead-letter；Saga/CircuitBreaker 未接请求链路。 |
| 事务边界不足 | **部分完成** | `OrderLifecycleService` 单事务完成库存预占+订单+支付；其他仓储仍未统一事务。 |
| 迁移/文档漂移 | **部分完成** | `MigrationLedger` 已实现；OpenAPI 已重写为实际 13 路径；历史迁移未改写、未建立生产 schema_migrations。 |
| 测试大量测死代码 | **未完成** | 新测试仍以引擎为主；请求链路覆盖有限。 |
| 观测/错误响应 | **未完成** | 无结构化日志/指标接线；错误响应仍不统一。 |

## 二、数据库审计

| 审计项 | 状态 | 证据 / 剩余工作 |
|---|---|---|
| 迁移不可重放、无账本 | **部分完成** | `MigrationLedger`（校验和/幂等/回滚）已实现并有 12 PASS；历史 007–052 未纳入生产账本。 |
| 迁移含 DROP / CASCADE 面大 | **未完成** | `delete-guard.php` 只读扫描 57 文件并识别风险；未删除/重写任何历史迁移。CASCADE 需人工 DBA 评估。 |
| 对象/迁移计数漂移 | **已修复（当前快照）** | 数据库 154 对象（151 表+3 视图）；44 增量迁移；`db-live/db-optimization/migration-extended` 通过。 |
| 冗余索引/全表扫描热点 | **未完成** | 仅审计报告；未执行索引删除（删除需人工确认）。 |
| 三套并行建模（sales_order / orders / stg_*） | **未完成** | 新链路使用 `sales_order`；旧 `orders`/staging 仍在。 |
| 软删/物理删一致性 | **未完成** | 未执行数据清理；删除治理仅只读。 |

## 三、安全加固

| 项 | 状态 | 证据 |
|---|---|---|
| 调试/会话/demo | 已修复 | `config/app.php` 环境变量；`security-hardening.php` |
| API 默认鉴权 | 已修复 | `ApiAuth::enabled()` 默认 true；`api-auth.php` 11 PASS |
| CSP nonce | 已修复 | `bootstrap.php` + 视图 nonce |
| CSRF 覆盖 | 已审计 | `csrf-audit.php`：24 POST / 24 CSRF |
| 权限审计 | 已建立 | `permission-audit.php`；敏感页登录保护 |
| 密钥轮换 | 已实现 | `KeyRotationEngine` 13 PASS |
| 密码轮换 | 已实现 | `PasswordRotationEngine` 14 PASS |
| 上传安全 | 已实现并接线 | `UploadSecurityEngine` + `LocalFileStorage` |
| 审计链 | 已落库 | `sc_audit_chain` + 13 PASS |
| 租户隔离 | 已实现规则 | `TenantIsolationEngine` + 企业审批定向 |
| 全量资源级授权 / 渗透测试 | **未完成** | 需要逐路由权限接线、外部渗透与密钥托管 |

## 四、真实数据链路

新增 `OrderLifecycleService`：

```text
下单 → 库存预占 → 订单行 → 支付单
→ 支付回执 → 订单已支付
→ 结算单 + 结算行 → 订单完成
→ 取消释放预占
```

验证：

```text
tests/order-lifecycle.php：12 PASS
```

边界：尚未接入 HTTP 下单页/API；支付为持久化记录；库存只做 balance 层。

## 五、生产压测

已用 ApacheBench 对本地服务执行：

```text
1000 请求 / 并发 50 / 0 失败
163.27 rps / mean 306ms
p95 399ms / p99 412ms
```

并新增 `deploy/k6-load-test.js` 与 `docs/PRODUCTION-LOAD-TEST.md`。

**未完成**：Nginx + PHP-FPM 多 worker、多机施压、真实登录/下单链路压测；因此不宣称生产 10k/40k 并发。

## 六、后续优先级

1. 把 `OrderLifecycleService` 接入真实 HTTP 下单/支付回调；
2. 全量 GET/POST 权限矩阵落地；
3. 生产 PHP-FPM/Nginx + k6 多机压测；
4. 历史迁移纳入 ledger、索引清理逐项人工确认；
5. 将 RfqEngine/InvoiceTaxEngine/AfterSalesService/GeneralLedger 等接入请求链路。


## 七、支付专项整改（本轮）

- 新增 OrderLifecycleService 真实链路（下单→库存预占→支付→结算→取消）。
- 新增 /api/v1/checkout 与 /api/v1/payments/callback。
- 回调增加 HMAC、时间戳、金额/订单/币种校验、幂等；未配置密钥 fail closed。
- 退款改为只累加 efunded_amount，不再改写支付原额。
- 结算负净额不再被 max(0) 抹平；状态流转受控。
- 修复 RefundEngine 重复累加历史退款。
- 遗留：退款单/双人复核、回调事件落库、渠道证书验签、结算冻结、payout、渠道账单对账、总账落库、真实渠道接入。
