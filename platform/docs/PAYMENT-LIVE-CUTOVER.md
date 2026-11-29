# 支付真实渠道灰度切流方案

> 当前默认 `PAYMENT_MODE=mock`；真实适配器已实现支付宝 RSA2、微信 APIv3、银联全渠道。
> 本文是上线前沙箱联调、灰度切流与回滚的操作清单。

## 1. 上线前检查

```powershell
php platform/bin/payment-live-check.php
```

回调地址必须是公网 HTTPS 绝对地址：

```powershell
PAYMENT_NOTIFY_BASE_URL=https://your-domain.example
```

未配置时按当前请求 Host 生成；生产建议显式配置，避免反代 Host 不一致。

支付宝页面支付会带 `return_url` 回到需求财务；未配置时使用当前站点绝对地址。

要求：

```text
mode=live 时三家 provider ready=true
任何一家缺配置都不能全量切 live
```

检查项：

`payment-live-check.php` 会把每次检查写入 `sc_payment_readiness_check`，运营后台可查看最近 5 次快照。

| 渠道 | 必需配置 |
|---|---|
| 支付宝 | app_id、private_key_path、alipay_public_key_path |
| 微信 | mch_id、app_id、api_v3_key(32 字节)、merchant_private_key_path、merchant_cert_path、platform_cert_path、serial_no |
| 银联 | mer_id、cert_path、cert_password、public_cert_path |

## 2. 沙箱联调

真实模式下需求财务收银台：

- live 模式隐藏“模拟支付”；
- 支付宝/银联展示渠道表单跳转；
- 微信展示 Native `code_url`；
- 支付结果以渠道回调验签为准。

按渠道逐项：

1. 创建测试账单；
2. 打开模拟/真实收银台；
3. 完成支付；
4. 校验：
   - 回调验签；
   - 交易状态；
   - 账单 paid；
   - `sc_trade_payment` captured；
   - 应收收款；
   - 发票/结算草稿；
5. 退款；
6. 查询；
7. 回调重放，确认幂等。

## 3. 灰度切流

建议顺序：

```text
mock
→ 1 个内部测试买家（live 支付宝）
→ 10 个白名单买家
→ 单渠道 10%（支付宝）
→ 单渠道 50%
→ 全渠道
```

每一步观察：

- 支付成功率；
- 回调验签失败率；
- 超时率；
- 重复回调；
- 账单/支付/应收差异；
- 退款成功率；
- 客诉。

渠道联调结果在运营后台 `沙箱支付` 页登记：

```text
支付宝 / 微信支付 / 银联
状态：待联调 / 通过 / 失败
备注：订单号、错误码、证书版本
```

只有三家均“通过”且 `payment-live-check` 全绿，才允许进入灰度。

## 4. 回滚

```text
PAYMENT_MODE=mock
```

- 立即停止新 live 交易；
- 已支付订单继续以回调/查询结果为准；
- 未支付订单回到模拟收银台；
- 不删除任何支付记录；
- 对已发生的 live 交易保留人工对账。

## 5. 监控指标

```text
gateway_created
gateway_paid
gateway_failed
callback_signature_failed
callback_duplicate
trade_payment_missing
amount_mismatch
refund_success
route_decision（渠道、金额、候选原因）
```

## 6. 人工兜底

- 回调验签失败：记录日志，不更新账单；
- 回调 body > 1 MB 直接 413，防止超大载荷；
- 微信 APIv3 回调使用原始 HTTP body 验签，避免 JSON 重编码导致签名不一致；
- 微信回调时间戳超过 300 秒拒绝，防止旧回调重放；
- 金额不一致：拒绝，进入人工差异池；
- 回调重复：幂等；
- 已支付订单重放回调不重复记账、不重复加应收；
- 退款业务失败：HTTP 200 但渠道业务码非成功时拒绝标记退款，保留订单状态；
- 渠道不可用：智能路由切换；
- 全部渠道不可用：停止新支付，保留订单。

## 7. 禁止事项

- 不把私钥、APIv3 Key、证书密码写入仓库；
- 不在日志打印完整回调签名/密钥；
- 不自动删除支付/账单/对账数据；
- 不在未验证回调验签的情况下更新订单。
