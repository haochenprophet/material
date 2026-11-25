# 审计落库（AUT-2214）

新增：

- `050_audit_chain.sql`：`sc_audit_chain` 持久化哈希链；
- `PdoAuditChainRepository`：追加、校验、查询、篡改检测。

字段：

```text
seq / actor / action / payload_json / prev_hash / hash / created_at
```

能力：

```text
HMAC-SHA256 链
事务追加
全链校验
断点定位
按主体/动作查询
短密钥/空主体/空动作拒绝
```

测试：`tests/audit-chain-persistence.php` 13 PASS。
