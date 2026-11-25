# 安全加固（AUT-2101–2105）

- `APP_DEBUG` 默认关闭，需显式开启；
- `SESSION_SECURE` 环境变量控制 Secure Cookie；
- `DEMO_MODE` 默认关闭；
- CSP `script-src` 使用每次请求随机 nonce；
- 消息/评论内联脚本、JSON-LD 加 nonce；
- 安全响应头保留；
- CSRF 字段保留。

测试：`tests/security-hardening.php` 12 PASS。

边界：未完成完整权限重审/密钥轮换/渗透测试；CSP 仍有 style-src unsafe-inline。
