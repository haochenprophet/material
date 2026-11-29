# P2 待办清单（上线后）

> 来源：UI 客户命中度审计、支付/自动化/安全复核。
> 原则：只增不删；外部依赖未就绪前不宣称已上线。

## 1. 真实资金联调（P0，阻塞上线）

| 项 | 验收 |
|---|---|
| 支付宝沙箱 | 下单/支付/回调验签/退款/查询全部通过，登记认证 |
| 微信 APIv3 沙箱 | Native 下单、回调原始报文验签、AES-GCM 解密、退款 |
| 银联沙箱 | 网关支付、后台通知验签、查询/退款 |
| 灰度 | 内部 → 白名单 → 10% → 50% → 全量，可一键回滚 mock |

依赖：真实商户号、应用私钥、平台证书、APIv3 Key、公网 HTTPS 回调域名。

## 2. 真实 AI（P0）

- `AI_MODE=live`；
- endpoint/key/model；
- 解析准确率抽样；
- 失败降级到离线规则；
- 提示词版本与成本上限。

## 3. 退款审批（P1）

- live 模式退款走 maker-checker；
- 申请/审批/执行分权；
- 金额上限；
- 审批留痕；
- 与渠道退款状态对齐。

## 4. 订单/发票/账单批量（P2）

- 批量开票；
- 批量下载；
- 批量催收；
- 导出任务异步化；
- 大分页 keyset。

## 5. 旧库替代（P2）

- 反馈权重回归评估；
- 替代料库存/价格/交期参与评分；
- 生命周期批量导入模板下载；
- 停产料库存处置建议。

## 6. 内部页（P2）

- API Token 过期字段；
- 品类管理客户影响；
- 通知通道自动降级；
- 佣金规则与需求结算明细下钻；
- 质量分析订单下钻。

## 7. 基础设施（P1）

- 对象存储/CDN；
- 集中日志与告警；
- 数据库备份与恢复演练；
- Redis 滑动窗口限流；
- OpenAPI 响应 schema 完整化。

## 8. 验收门禁

```powershell
php platform/bin/verify.php
php platform/bin/code-audit.php --gate
php platform/bin/release-check.php
php platform/bin/db-status.php
php platform/bin/payment-live-check.php
```

全部通过且真实渠道认证完成，才进入生产切流。
