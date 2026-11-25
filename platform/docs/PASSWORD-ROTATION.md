# 密码轮换（AUT-2213）

`PasswordRotationEngine`：

- 密码策略：长度、大小写、数字、特殊字符、弱口令；
- Argon2id 哈希；
- 校验、rehash 判断；
- 轮换：旧密码校验、新旧不同、历史复用拒绝；
- 90 天过期；
- 空/非法策略拒绝。

边界：纯引擎；生产需登录流程接入、强制过期与审计。

测试：`tests/password-rotation.php` 14 PASS。
