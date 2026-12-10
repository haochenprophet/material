# 统一事件时间线 · 50 轮验收记录

> 分支：`ai-test` · 版本：`3.73.0` · 日期：2026-12-10
> 参考视觉：`ai/red-arrows-tls-incident/report.html`

## 1. 目标

把项目中零散的 trace、audit、lifecycle、activity 事件统一为可复用的时间线模型与 UI，覆盖问题、任务、订单、物流、支付、售后、合同、结算、信用、采购、发布、需求、店铺、研发、NPI、评论、买家、卖家、商家、物料等场景。

## 2. 核心交付

```text
framework/components/CuiTimeline.php
app/Data/TimelineEvent.php
public/assets/css/app-extra.css
app/Domain/BuyerActivityTimelineService.php
app/Domain/MerchantOnboardingTimelineService.php
tests/timeline.php
```

### 组件能力

- 垂直时间线；
- 日期分组；
- 正序 / 倒序；
- comfortable / compact；
- tone：ok / warn / danger / info / muted；
- actor、类型、阶段、目标、金额等 meta；
- 空态；
- `<time datetime>`；
- 搜索；
- tone 筛选；
- 可见计数；
- 响应式；
- 打印样式；
- 无 JS 降级。

### 适配器

```php
TimelineEvent::fromIssueTrace()
TimelineEvent::fromTaskTrace()
TimelineEvent::fromLifecycle()
TimelineEvent::fromShipment()
TimelineEvent::fromComment()
TimelineEvent::fromProjectEvent()
TimelineEvent::fromInventoryTransaction()
TimelineEvent::fromAudit()
```

## 3. 已接入页面

| 场景 | 页面 |
|---|---|
| 问题 Trace | `/issues/{id}/trace`、全局 Trace |
| 问题系统变更 | `/issues/{id}` |
| 任务 Trace | `/task-center/task` |
| 订单生命周期 | `/buyer/orders` |
| 订单物流 | `/orders/{no}` |
| 支付 | `/buyer/payments` |
| 售后 | `/buyer/after-sales` |
| 合同 | `/buyer/contracts` |
| 结算 | `/finance/settlements` |
| 信用 | `/finance/credit` |
| 采购需求 | `/buyer/requirements` |
| 需求中心 | `/demands` |
| 发布流水线 | `/admin/release-pipeline` |
| 风控详情 | `/admin/risk-control` |
| 质检里程碑 | `/qc/{id}` |
| 项目/供应链 | `/projects/{id}` |
| 店铺动态 | `/seller/store` |
| 卖家经营动态 | `/seller` |
| 买家动态 | `/account` |
| 商家入驻 | `/merchant` |
| 评论动态 | `/p/{id}` |
| R&D 审计 | `/rnd/excellence` |
| R&D 程序 | `/rnd/programs/{id}` |
| 笔记本 NPI | `/laptop-npi/programs/{id}` |

## 4. 只读 API / 导出

```text
GET /api/v1/timeline/issue/{id}
GET /api/v1/timeline/task?key=...
GET /api/v1/timeline/task/{key}
GET /api/v1/timeline/store
GET /api/v1/timeline/buyer
GET /api/v1/timeline/merchant
GET /issues/{id}/trace.csv
GET /task-center/task.csv?id=...
```

均只读，按权限和实体可见范围校验。

## 5. 验证证据

```text
tests/timeline.php：       PASS 25 / FAIL 0
tests/store-management.php PASS 52 / FAIL 0
tests/supply-chain.php：   PASS 44 / FAIL 0
verify.php：               PASS 1,361 / FAIL 0 / WARN 0
release-manifest-audit：   PASS 7 / FAIL 0
i18n_ui_residual：         PASS 5 / FAIL 0
```

完整 `release-check.php` 在发布提交 `e59092a6` 返回：

```text
release: READY
```

发布 tag：

```text
ai-test-v3.73.0 -> e59092a6
```

## 6. 已知边界

- 风控和质检目前只有**时点视图**，不是完整审批事件流；
- 库存流水已接入 `sc_inventory_txn` 只读时间线，但没有独立库存审计表；
- 店铺/买家/卖家/商家为**派生聚合**，不替代独立审计事件表；
- 演示账号可能没有持久买家 ID，买家动态为空；
- 附件/图片/视频不进入时间线主体，仍由原详情组件承载。

## 7. 验收结论

- 统一组件与事件模型完成；
- 核心高频 trace 场景完成接入；
- 测试、静态检查、manifest 检查完成；
- 全量发布门禁在发布提交 `e59092a6` 返回 `release: READY`；
- `v3.73.0` 本地 tag 已创建并推送（远程校验受网络影响，push 输出显示 new tag）；
- 发布后健康检查返回 `version=3.73.0`、`release=git-ai-test-v3.73.0`。
