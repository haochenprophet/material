# 支付回调接口（/api/v1/payments/callback）

## 请求

```json
{
  "provider": "wechat",
  "event_id": "evt-20261126-001",
  "payment_no": "PAY-...",
  "external_id": "wx-...",
  "amount": 1130.0000,
  "currency": "CNY",
  "status": "succeeded",
  "timestamp": 1790000000
}
```

签名：

```text
canonical = provider + "\n" + event_id + "\n" + payment_no + "\n" + external_id + "\n"
          + amount(4dp) + "\n" + status + "\n" + timestamp
signature = HMAC-SHA256(canonical, PAYMENT_CALLBACK_SECRET)
```

Header：

```text
X-Pay-Signature: <hex>
```

## 校验

- 密钥必须配置（未配置 fail closed）；
- 时间戳 ±300 秒；
- 金额 = 支付单金额 = 订单总额；
- 币种与订单一致；
- 支付单存在；
- `(provider,event_id)` 唯一，重复事件不重复记账；
- 成功回调只允许 created/processing；
- 重复成功回调返回 `duplicate:true`；
- 失败回调不删除订单。

## 配置

```powershell
$env:PAYMENT_CALLBACK_SECRET='至少16字符'
```

## 边界

未接支付宝/微信真实证书验签；当前是 HMAC 基线与 sandbox adapter。生产应使用渠道证书/公钥 + nonce + IP 白名单 + body 上限，并将原始报文落 `payment_callback`。
