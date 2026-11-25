# 支付安全 / PCI（AUT-306）

`PaymentSecurityEngine`：

- Luhn 卡号校验；
- Visa/MasterCard/银联/Amex 识别；
- PAN 掩码；
- 令牌化（HMAC-SHA256，不存 PAN/CVV）；
- 仅保留 last4；
- PCI 范围评估（SAQ-A / SAQ-D）；
- TLS、3DS 大额、令牌化规则；
- 禁止存储 PAN/CVV。

边界：不替代 PCI DSS 认证/收单机构合规；生产需 QSA 评估。

测试：`tests/payment-security.php` 16 PASS。
