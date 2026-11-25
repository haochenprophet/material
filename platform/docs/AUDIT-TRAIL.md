# 审计链与脱敏（AUT-126）

`AuditTrail`：

- 追加审计事件：actor/action/resource/payload；
- `prev/hash` SHA-256 哈希链；
- `verify()` 检测篡改及破坏位置；
- 自动脱敏 email/phone；
- 只追加，不提供删除；
- 无数据库依赖，可落审计表或日志。

## 边界

- 进程内链，正式审计需持久化到不可变存储/WORM。
- 不替代等保/ SOC2 审计。
- 脱敏规则可扩展到身份证/地址。

测试：`tests/audit-trail.php` 10 PASS。
