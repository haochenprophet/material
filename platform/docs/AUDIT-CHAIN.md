# 审计链（AUT-2111）

`AuditChainEngine`：

- HMAC-SHA256 哈希链；
- 序号/时间/主体/动作/载荷；
- 敏感字段自动脱敏（password/secret/token/cvv/card）；
- 链校验与断点定位；
- 按主体/动作查询；
- 空链校验；
- 短密钥/空主体/空动作拒绝。

边界：内存审计；生产需持久化表 + WORM/对象锁 + 外部时间戳。

测试：`tests/audit-chain.php` 13 PASS。
