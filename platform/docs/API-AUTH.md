# API 鉴权默认开启（AUT-2107）

- `API_REQUIRE_TOKEN` 默认开启（未设置也要求 Bearer Token）；
- 仅显式 `0/false/off/no` 才关闭，用于本地契约测试；
- `/api/v1/health` 豁免；
- 读取 scope 校验、写 scope 校验、限流保留；
- 无 Token → 401；无效/吊销 → 401；scope 不足 → 403；超限 → 429。

测试：

```text
tests/api.php          23 PASS（测试显式关闭鉴权）
tests/api-auth.php     11 PASS
tests/security-hardening.php 13 PASS
```

边界：真实 Token 生命周期/轮换/审计仍继续。
