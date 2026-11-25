# DEV Batch 16：权限 / 安全 / 合规领域验收

## 已落地
- Auth 登录/会话/角色
- RBAC 权限键（admin/buyer/seller 等）
- CSRF 双重提交校验（项目需求/报价/合同/BOM/客户/供应商写路径）
- 登录节流（LoginThrottle）
- API token/rate limit
- 发布 SHA-256/manifest 完整性
- 旧库/旧代码保留与回滚约束

## 证据
- verify/release 全绿
- a11y 38 PASS
- 写接口 CSRF/登录保护代码审查

## 边界
- 未接企业 SSO/MFA/审计日志中心/等保测评。
