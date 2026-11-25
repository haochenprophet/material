# 安全合规基线（AUT-128/131）

## 已覆盖

| 领域 | 实现/证据 |
|---|---|
| RBAC/ABAC | AccessControl |
| 租户隔离 | TenantGuard |
| 审计/脱敏 | AuditTrail |
| KYC/风控 | MerchantKyc、CreditScoring、SupplierQualification |
| API 安全 | ApiAuth、ApiRateLimiter、CSRF |
| 密钥/加密 | SecretBox（AES-256-GCM） |
| 供应链安全 | 供应商准入、资质证书、审计链 |
| 删除治理 | DatabaseDeleteGuard + 人工确认规则 |

## 待正式化

- 等保/SOC2 正式评估
- 密钥托管（KMS/HSM）与自动轮换
- 数据分类分级、保留/销毁策略
- 渗透测试、依赖漏洞扫描
- WORM 审计存储

## 原则

- 默认拒绝、最小权限、租户隔离。
- 敏感字段加密/脱敏，不写入日志明文。
- 所有删除人工确认；安全事件可追溯。
