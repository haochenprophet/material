# 平台上线就绪报告

> 生成时间：2026-11-30（递进循环第 75 批次）
> 版本：3.44.0 / `git-ai-test-v3.44.0`

夜间递进循环完整报告见：[NIGHT-SHIFT-REPORT.md](NIGHT-SHIFT-REPORT.md)。

## 1. 结论

```text
代码与自动化验证：READY
菜单与客户上下文：50 / 50 HTTP 200，50 / 50 上下文
核心测试：全部通过
真实支付：代码就绪，等待真实商户号/证书/沙箱联调
真实 AI：代码就绪，等待模型端点与 Key
通知外发：代码就绪，等待邮件/短信/IM 服务商
```

## 2. 验证证据

| 项目 | 结果 |
|---|---|
| demand-center | 114 PASS |
| demand-center-ui | 26 PASS |
| payment-live | 14 PASS |
| security-hardening | 19 PASS |
| api | 25 PASS |
| bom | 12 PASS |
| verify.php | 1,142 PASS / 0 WARN |
| code-audit --gate | PASS |
| release-check | READY |
| 菜单冒烟 | 50 / 50 HTTP 200，50 / 50 上下文 |

健康检查返回：

| 端点 | 返回 |
|---|---|
| /health | status、database、payment_mode、payment_ready、manifest |
| /api/v1/health | status、database、payment_mode、payment_ready、version |
| /api/v1/health | no-store，DB 异常时 degraded |

当前实测：

```text
/health        status=ok database=ok payment_mode=mock payment_ready=0
/api/v1/health status=ok payment_ready=0
```

`payment_ready=0` 表示尚未配置真实渠道证书，符合当前 mock 阶段。

## 3. 数据库状态

只读检查：

```powershell
php platform/bin/db-status.php
```

当前开发库：

```text
database=mats_platform_next2
tables=261
migration ledger=48（记录到 118_legacy_alternative_feedback.sql）
size≈64 MB
```

迁移只增不删；生产上线前执行未应用迁移并先备份。

## 4. 已交付能力
### 客户与交易

- 首页/搜索/商城/买家中心；
- 需求中心、AI 需求解析、BOM；
- 报价、合同、订单、售后；
- 企业采购、项目、供应链；
- 商家入驻、卖家工作台、文件。

### 财务与支付

- 需求账单、发票、红冲；
- AR/AP、信用控制、坏账、账龄；
- 自动开票、自动催收、自动结算草稿；
- 结算复核/放款、总账凭证、应付子账、银行流水匹配；
- 渠道对账、差异池 SLA / 自动分派；
- 现金流/账龄展望。

### 支付

- 模拟支付宝/微信/银联；
- 真实支付宝 RSA2；
- 真实微信 APIv3（原始报文验签、AES-GCM、时间窗）；
- 真实银联全渠道；
- mock/live 工厂；
- 智能路由与决策留痕；
- 退款业务结果守卫；
- 就绪检查留痕、渠道沙箱认证、灰度方案。

### 安全

- CSP nonce；
- COOP/CORP/X-Frame/Referrer/Permissions；
- CSRF；
- 登录节流；
- 上传白名单/配额；
- API Token scope/率限；
- 回调 1MB 上限、验签、防重放、幂等。

### 自动化

- 信用冻结、银行对账、催收、开票、结算草稿、渠道对账；
- 并发锁、运行监控、连续失败告警、失败重试；
- cron 入口与调度指南。

## 4. 外部依赖与待办

| 依赖 | 状态 | 上线动作 |
|---|---|---|
| 支付宝商户号/应用私钥/支付宝公钥 | 未配置 | 配 `config/payment.php`，跑 payment-live-check，登记联调 |
| 微信商户号/APIv3 Key/平台证书 | 未配置 | 配证书，沙箱支付/退款/回调 |
| 银联商户号/签名证书 | 未配置 | 配证书，沙箱网关/回调 |
| 真实 AI 模型 | 默认离线 mock | 配 `AI_MODE=live` + endpoint/key/model |
| 邮件/短信/IM | 可选 | 配通知偏好与通道 |
| 对象存储/CDN | 本地存储 | 生产建议对象存储 + 备份 |
| 监控/日志 | 文件日志 | 接入集中日志与告警 |

## 5. 上线步骤

```text
1. 备份数据库与 storage
2. 执行未应用迁移（只增不删）
3. 配真实支付证书/回调域名
4. php platform/bin/payment-live-check.php
5. 三家渠道沙箱联调并登记通过
6. 灰度：内部 → 白名单 → 10% → 50% → 全量
7. 监控支付成功率/回调失败/差异池/自动化失败
8. 保留回滚 PAYMENT_MODE=mock
```

## 6. 回滚

```text
PAYMENT_MODE=mock
```

- 停止新 live 交易；
- 已支付订单以回调/查询为准；
- 不删除支付/账单/对账数据；
- 差异人工处理。

## 7. 风险边界

- 未完成真实商户联调前，不得声称已真实收款；
- 模拟报价/库存/交期为演示数据；
- 自动开票仅资料齐备时执行；
- 结算放款仍需人工复核；
- 数据库删除必须人工确认；
- CSP 仍允许 `style-src 'unsafe-inline'`，后续可收紧。
