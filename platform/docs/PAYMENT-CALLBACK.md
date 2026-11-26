# 支付回调接口（/api/v1/payments/callback）

## 请求

```json
{
  "payment_no": "PAY-...",
  "external_id": "wx-...",
  "amount": 1130.0000,
  "status": "succeeded",
  "timestamp": 1790000000
}
```

签名：

```text
canonical = payment_no + "\n" + external_id + "\n" + amount(4dp) + "\n" + status + "\n" + timestamp
signature = HMAC-SHA256(canonical, PAYMENT_CALLBACK_SECRET)
```

Header：

```text
X-Pay-Signature: <hex>
```

## 校验

- 密钥必须配置（未配置 fail closed）；
- 时间戳 ±300 秒；
- 金额与支付单一致；
- 支付单存在；
- 成功回调只允许 created/processing；
- 重复成功回调返回 `duplicate:true`；
- 失败回调不删除订单。

## 配置

```powershell
$env:PAYMENT_CALLBACK_SECRET='至少16字符'
```

## 边界

未接真实支付宝/微信证书验签；当前为共享密钥 HMAC 基线，生产应使用渠道公钥/证书 + 时间戳/nonce 防重放 + IP 白名单。
