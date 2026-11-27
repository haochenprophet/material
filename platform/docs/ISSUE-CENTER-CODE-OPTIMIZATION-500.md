# 问题中心全栈代码优化方案 · 500 条

> 生成依据：629 个 PHP 文件、979 条静态 SQL、66 条 code-audit findings、80 个页面、约 50 个业务域。
> 状态：DONE=已实现并测试；PLANNED=进入路线；IN_PROGRESS=实施中。

| ID | 模块 | 优化项 | 优先级 | 状态 | 目标 | 验收要点 |
|---|---|---|---|---|---|---|
| IC-C001 | 订单详情 | 问题入口 | P0 | DONE | order.php / OrderService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C002 | 订单详情 | 来源元数据 | P0 | PLANNED | order.php / OrderService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C003 | 订单详情 | 异常分类 | P1 | PLANNED | order.php / OrderService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C004 | 订单详情 | 校验与幂等 | P1 | PLANNED | order.php / OrderService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C005 | 订单详情 | 仓库查询 | P1 | PLANNED | order.php / OrderService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C006 | 订单详情 | UI/可访问性 | P1 | PLANNED | order.php / OrderService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C007 | 订单详情 | 通知与待办 | P2 | PLANNED | order.php / OrderService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C008 | 订单详情 | 审计与可观测 | P1 | PLANNED | order.php / OrderService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C009 | 订单详情 | 测试与回归 | P2 | PLANNED | order.php / OrderService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C010 | 订单详情 | 批量与导出 | P2 | PLANNED | order.php / OrderService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C011 | 买家订单 | 问题入口 | P0 | PLANNED | buyer-orders.php / OrderService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C012 | 买家订单 | 来源元数据 | P0 | PLANNED | buyer-orders.php / OrderService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C013 | 买家订单 | 异常分类 | P1 | PLANNED | buyer-orders.php / OrderService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C014 | 买家订单 | 校验与幂等 | P1 | PLANNED | buyer-orders.php / OrderService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C015 | 买家订单 | 仓库查询 | P1 | PLANNED | buyer-orders.php / OrderService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C016 | 买家订单 | UI/可访问性 | P1 | PLANNED | buyer-orders.php / OrderService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C017 | 买家订单 | 通知与待办 | P2 | PLANNED | buyer-orders.php / OrderService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C018 | 买家订单 | 审计与可观测 | P1 | PLANNED | buyer-orders.php / OrderService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C019 | 买家订单 | 测试与回归 | P2 | PLANNED | buyer-orders.php / OrderService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C020 | 买家订单 | 批量与导出 | P2 | PLANNED | buyer-orders.php / OrderService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C021 | 卖家订单 | 问题入口 | P0 | PLANNED | seller-orders.php / SellerOrderReadModel | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C022 | 卖家订单 | 来源元数据 | P0 | PLANNED | seller-orders.php / SellerOrderReadModel | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C023 | 卖家订单 | 异常分类 | P1 | PLANNED | seller-orders.php / SellerOrderReadModel | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C024 | 卖家订单 | 校验与幂等 | P1 | PLANNED | seller-orders.php / SellerOrderReadModel | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C025 | 卖家订单 | 仓库查询 | P1 | PLANNED | seller-orders.php / SellerOrderReadModel | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C026 | 卖家订单 | UI/可访问性 | P1 | PLANNED | seller-orders.php / SellerOrderReadModel | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C027 | 卖家订单 | 通知与待办 | P2 | PLANNED | seller-orders.php / SellerOrderReadModel | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C028 | 卖家订单 | 审计与可观测 | P1 | PLANNED | seller-orders.php / SellerOrderReadModel | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C029 | 卖家订单 | 测试与回归 | P2 | PLANNED | seller-orders.php / SellerOrderReadModel | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C030 | 卖家订单 | 批量与导出 | P2 | PLANNED | seller-orders.php / SellerOrderReadModel | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C031 | 售后 RMA | 问题入口 | P0 | DONE | buyer-after-sales.php / AfterSalesCaseService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C032 | 售后 RMA | 来源元数据 | P0 | PLANNED | buyer-after-sales.php / AfterSalesCaseService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C033 | 售后 RMA | 异常分类 | P1 | PLANNED | buyer-after-sales.php / AfterSalesCaseService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C034 | 售后 RMA | 校验与幂等 | P1 | PLANNED | buyer-after-sales.php / AfterSalesCaseService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C035 | 售后 RMA | 仓库查询 | P1 | PLANNED | buyer-after-sales.php / AfterSalesCaseService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C036 | 售后 RMA | UI/可访问性 | P1 | PLANNED | buyer-after-sales.php / AfterSalesCaseService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C037 | 售后 RMA | 通知与待办 | P2 | PLANNED | buyer-after-sales.php / AfterSalesCaseService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C038 | 售后 RMA | 审计与可观测 | P1 | PLANNED | buyer-after-sales.php / AfterSalesCaseService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C039 | 售后 RMA | 测试与回归 | P2 | PLANNED | buyer-after-sales.php / AfterSalesCaseService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C040 | 售后 RMA | 批量与导出 | P2 | PLANNED | buyer-after-sales.php / AfterSalesCaseService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C041 | 物流交付 | 问题入口 | P0 | PLANNED | order.php / DeliveryReportService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C042 | 物流交付 | 来源元数据 | P0 | PLANNED | order.php / DeliveryReportService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C043 | 物流交付 | 异常分类 | P1 | PLANNED | order.php / DeliveryReportService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C044 | 物流交付 | 校验与幂等 | P1 | PLANNED | order.php / DeliveryReportService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C045 | 物流交付 | 仓库查询 | P1 | PLANNED | order.php / DeliveryReportService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C046 | 物流交付 | UI/可访问性 | P1 | PLANNED | order.php / DeliveryReportService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C047 | 物流交付 | 通知与待办 | P2 | PLANNED | order.php / DeliveryReportService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C048 | 物流交付 | 审计与可观测 | P1 | PLANNED | order.php / DeliveryReportService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C049 | 物流交付 | 测试与回归 | P2 | PLANNED | order.php / DeliveryReportService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C050 | 物流交付 | 批量与导出 | P2 | PLANNED | order.php / DeliveryReportService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C051 | 支付回调 | 问题入口 | P0 | PLANNED | buyer-payments.php / PaymentIntentService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C052 | 支付回调 | 来源元数据 | P0 | PLANNED | buyer-payments.php / PaymentIntentService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C053 | 支付回调 | 异常分类 | P1 | PLANNED | buyer-payments.php / PaymentIntentService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C054 | 支付回调 | 校验与幂等 | P1 | PLANNED | buyer-payments.php / PaymentIntentService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C055 | 支付回调 | 仓库查询 | P1 | PLANNED | buyer-payments.php / PaymentIntentService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C056 | 支付回调 | UI/可访问性 | P1 | PLANNED | buyer-payments.php / PaymentIntentService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C057 | 支付回调 | 通知与待办 | P2 | PLANNED | buyer-payments.php / PaymentIntentService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C058 | 支付回调 | 审计与可观测 | P1 | PLANNED | buyer-payments.php / PaymentIntentService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C059 | 支付回调 | 测试与回归 | P2 | PLANNED | buyer-payments.php / PaymentIntentService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C060 | 支付回调 | 批量与导出 | P2 | PLANNED | buyer-payments.php / PaymentIntentService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C061 | 结算计划 | 问题入口 | P0 | PLANNED | finance-settlements.php / SettlementPlanService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C062 | 结算计划 | 来源元数据 | P0 | PLANNED | finance-settlements.php / SettlementPlanService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C063 | 结算计划 | 异常分类 | P1 | PLANNED | finance-settlements.php / SettlementPlanService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C064 | 结算计划 | 校验与幂等 | P1 | PLANNED | finance-settlements.php / SettlementPlanService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C065 | 结算计划 | 仓库查询 | P1 | PLANNED | finance-settlements.php / SettlementPlanService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C066 | 结算计划 | UI/可访问性 | P1 | PLANNED | finance-settlements.php / SettlementPlanService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C067 | 结算计划 | 通知与待办 | P2 | PLANNED | finance-settlements.php / SettlementPlanService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C068 | 结算计划 | 审计与可观测 | P1 | PLANNED | finance-settlements.php / SettlementPlanService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C069 | 结算计划 | 测试与回归 | P2 | PLANNED | finance-settlements.php / SettlementPlanService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C070 | 结算计划 | 批量与导出 | P2 | PLANNED | finance-settlements.php / SettlementPlanService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C071 | 财务报表 | 问题入口 | P0 | PLANNED | finance.php / LedgerService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C072 | 财务报表 | 来源元数据 | P0 | PLANNED | finance.php / LedgerService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C073 | 财务报表 | 异常分类 | P1 | PLANNED | finance.php / LedgerService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C074 | 财务报表 | 校验与幂等 | P1 | PLANNED | finance.php / LedgerService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C075 | 财务报表 | 仓库查询 | P1 | PLANNED | finance.php / LedgerService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C076 | 财务报表 | UI/可访问性 | P1 | PLANNED | finance.php / LedgerService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C077 | 财务报表 | 通知与待办 | P2 | PLANNED | finance.php / LedgerService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C078 | 财务报表 | 审计与可观测 | P1 | PLANNED | finance.php / LedgerService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C079 | 财务报表 | 测试与回归 | P2 | PLANNED | finance.php / LedgerService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C080 | 财务报表 | 批量与导出 | P2 | PLANNED | finance.php / LedgerService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C081 | 发票税务 | 问题入口 | P0 | PLANNED | finance.php / LedgerService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C082 | 发票税务 | 来源元数据 | P0 | PLANNED | finance.php / LedgerService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C083 | 发票税务 | 异常分类 | P1 | PLANNED | finance.php / LedgerService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C084 | 发票税务 | 校验与幂等 | P1 | PLANNED | finance.php / LedgerService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C085 | 发票税务 | 仓库查询 | P1 | PLANNED | finance.php / LedgerService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C086 | 发票税务 | UI/可访问性 | P1 | PLANNED | finance.php / LedgerService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C087 | 发票税务 | 通知与待办 | P2 | PLANNED | finance.php / LedgerService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C088 | 发票税务 | 审计与可观测 | P1 | PLANNED | finance.php / LedgerService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C089 | 发票税务 | 测试与回归 | P2 | PLANNED | finance.php / LedgerService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C090 | 发票税务 | 批量与导出 | P2 | PLANNED | finance.php / LedgerService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C091 | 库存预测 | 问题入口 | P0 | PLANNED | inventory.php / InventoryFulfilmentService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C092 | 库存预测 | 来源元数据 | P0 | PLANNED | inventory.php / InventoryFulfilmentService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C093 | 库存预测 | 异常分类 | P1 | PLANNED | inventory.php / InventoryFulfilmentService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C094 | 库存预测 | 校验与幂等 | P1 | PLANNED | inventory.php / InventoryFulfilmentService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C095 | 库存预测 | 仓库查询 | P1 | PLANNED | inventory.php / InventoryFulfilmentService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C096 | 库存预测 | UI/可访问性 | P1 | PLANNED | inventory.php / InventoryFulfilmentService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C097 | 库存预测 | 通知与待办 | P2 | PLANNED | inventory.php / InventoryFulfilmentService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C098 | 库存预测 | 审计与可观测 | P1 | PLANNED | inventory.php / InventoryFulfilmentService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C099 | 库存预测 | 测试与回归 | P2 | PLANNED | inventory.php / InventoryFulfilmentService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C100 | 库存预测 | 批量与导出 | P2 | PLANNED | inventory.php / InventoryFulfilmentService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C101 | 多仓分配 | 问题入口 | P0 | PLANNED | ops-capacity.php / MultiWarehouseInventoryService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C102 | 多仓分配 | 来源元数据 | P0 | PLANNED | ops-capacity.php / MultiWarehouseInventoryService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C103 | 多仓分配 | 异常分类 | P1 | PLANNED | ops-capacity.php / MultiWarehouseInventoryService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C104 | 多仓分配 | 校验与幂等 | P1 | PLANNED | ops-capacity.php / MultiWarehouseInventoryService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C105 | 多仓分配 | 仓库查询 | P1 | PLANNED | ops-capacity.php / MultiWarehouseInventoryService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C106 | 多仓分配 | UI/可访问性 | P1 | PLANNED | ops-capacity.php / MultiWarehouseInventoryService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C107 | 多仓分配 | 通知与待办 | P2 | PLANNED | ops-capacity.php / MultiWarehouseInventoryService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C108 | 多仓分配 | 审计与可观测 | P1 | PLANNED | ops-capacity.php / MultiWarehouseInventoryService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C109 | 多仓分配 | 测试与回归 | P2 | PLANNED | ops-capacity.php / MultiWarehouseInventoryService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C110 | 多仓分配 | 批量与导出 | P2 | PLANNED | ops-capacity.php / MultiWarehouseInventoryService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C111 | 供应商 | 问题入口 | P0 | PLANNED | suppliers.php / SupplierService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C112 | 供应商 | 来源元数据 | P0 | PLANNED | suppliers.php / SupplierService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C113 | 供应商 | 异常分类 | P1 | PLANNED | suppliers.php / SupplierService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C114 | 供应商 | 校验与幂等 | P1 | PLANNED | suppliers.php / SupplierService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C115 | 供应商 | 仓库查询 | P1 | PLANNED | suppliers.php / SupplierService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C116 | 供应商 | UI/可访问性 | P1 | PLANNED | suppliers.php / SupplierService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C117 | 供应商 | 通知与待办 | P2 | PLANNED | suppliers.php / SupplierService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C118 | 供应商 | 审计与可观测 | P1 | PLANNED | suppliers.php / SupplierService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C119 | 供应商 | 测试与回归 | P2 | PLANNED | suppliers.php / SupplierService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C120 | 供应商 | 批量与导出 | P2 | PLANNED | suppliers.php / SupplierService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C121 | RFQ 询价 | 问题入口 | P0 | PLANNED | buyer-rfq-quotes.php / RfqQuoteService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C122 | RFQ 询价 | 来源元数据 | P0 | PLANNED | buyer-rfq-quotes.php / RfqQuoteService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C123 | RFQ 询价 | 异常分类 | P1 | PLANNED | buyer-rfq-quotes.php / RfqQuoteService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C124 | RFQ 询价 | 校验与幂等 | P1 | PLANNED | buyer-rfq-quotes.php / RfqQuoteService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C125 | RFQ 询价 | 仓库查询 | P1 | PLANNED | buyer-rfq-quotes.php / RfqQuoteService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C126 | RFQ 询价 | UI/可访问性 | P1 | PLANNED | buyer-rfq-quotes.php / RfqQuoteService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C127 | RFQ 询价 | 通知与待办 | P2 | PLANNED | buyer-rfq-quotes.php / RfqQuoteService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C128 | RFQ 询价 | 审计与可观测 | P1 | PLANNED | buyer-rfq-quotes.php / RfqQuoteService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C129 | RFQ 询价 | 测试与回归 | P2 | PLANNED | buyer-rfq-quotes.php / RfqQuoteService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C130 | RFQ 询价 | 批量与导出 | P2 | PLANNED | buyer-rfq-quotes.php / RfqQuoteService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C131 | 报价比价 | 问题入口 | P0 | PLANNED | quote-compare.php / PriceComparisonService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C132 | 报价比价 | 来源元数据 | P0 | PLANNED | quote-compare.php / PriceComparisonService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C133 | 报价比价 | 异常分类 | P1 | PLANNED | quote-compare.php / PriceComparisonService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C134 | 报价比价 | 校验与幂等 | P1 | PLANNED | quote-compare.php / PriceComparisonService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C135 | 报价比价 | 仓库查询 | P1 | PLANNED | quote-compare.php / PriceComparisonService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C136 | 报价比价 | UI/可访问性 | P1 | PLANNED | quote-compare.php / PriceComparisonService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C137 | 报价比价 | 通知与待办 | P2 | PLANNED | quote-compare.php / PriceComparisonService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C138 | 报价比价 | 审计与可观测 | P1 | PLANNED | quote-compare.php / PriceComparisonService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C139 | 报价比价 | 测试与回归 | P2 | PLANNED | quote-compare.php / PriceComparisonService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C140 | 报价比价 | 批量与导出 | P2 | PLANNED | quote-compare.php / PriceComparisonService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C141 | 价格引擎 | 问题入口 | P0 | PLANNED | quote.php / Pricing | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C142 | 价格引擎 | 来源元数据 | P0 | PLANNED | quote.php / Pricing | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C143 | 价格引擎 | 异常分类 | P1 | PLANNED | quote.php / Pricing | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C144 | 价格引擎 | 校验与幂等 | P1 | PLANNED | quote.php / Pricing | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C145 | 价格引擎 | 仓库查询 | P1 | PLANNED | quote.php / Pricing | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C146 | 价格引擎 | UI/可访问性 | P1 | PLANNED | quote.php / Pricing | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C147 | 价格引擎 | 通知与待办 | P2 | PLANNED | quote.php / Pricing | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C148 | 价格引擎 | 审计与可观测 | P1 | PLANNED | quote.php / Pricing | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C149 | 价格引擎 | 测试与回归 | P2 | PLANNED | quote.php / Pricing | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C150 | 价格引擎 | 批量与导出 | P2 | PLANNED | quote.php / Pricing | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C151 | BOM 配单 | 问题入口 | P0 | PLANNED | bom.php / BomMatcher | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C152 | BOM 配单 | 来源元数据 | P0 | PLANNED | bom.php / BomMatcher | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C153 | BOM 配单 | 异常分类 | P1 | PLANNED | bom.php / BomMatcher | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C154 | BOM 配单 | 校验与幂等 | P1 | PLANNED | bom.php / BomMatcher | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C155 | BOM 配单 | 仓库查询 | P1 | PLANNED | bom.php / BomMatcher | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C156 | BOM 配单 | UI/可访问性 | P1 | PLANNED | bom.php / BomMatcher | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C157 | BOM 配单 | 通知与待办 | P2 | PLANNED | bom.php / BomMatcher | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C158 | BOM 配单 | 审计与可观测 | P1 | PLANNED | bom.php / BomMatcher | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C159 | BOM 配单 | 测试与回归 | P2 | PLANNED | bom.php / BomMatcher | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C160 | BOM 配单 | 批量与导出 | P2 | PLANNED | bom.php / BomMatcher | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C161 | 项目中心 | 问题入口 | P0 | DONE | project-detail.php / ProjectTaskBoard | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C162 | 项目中心 | 来源元数据 | P0 | PLANNED | project-detail.php / ProjectTaskBoard | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C163 | 项目中心 | 异常分类 | P1 | PLANNED | project-detail.php / ProjectTaskBoard | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C164 | 项目中心 | 校验与幂等 | P1 | PLANNED | project-detail.php / ProjectTaskBoard | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C165 | 项目中心 | 仓库查询 | P1 | PLANNED | project-detail.php / ProjectTaskBoard | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C166 | 项目中心 | UI/可访问性 | P1 | PLANNED | project-detail.php / ProjectTaskBoard | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C167 | 项目中心 | 通知与待办 | P2 | PLANNED | project-detail.php / ProjectTaskBoard | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C168 | 项目中心 | 审计与可观测 | P1 | PLANNED | project-detail.php / ProjectTaskBoard | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C169 | 项目中心 | 测试与回归 | P2 | PLANNED | project-detail.php / ProjectTaskBoard | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C170 | 项目中心 | 批量与导出 | P2 | PLANNED | project-detail.php / ProjectTaskBoard | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C171 | 质检 QC | 问题入口 | P0 | PLANNED | qc.php / ReviewPolicy | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C172 | 质检 QC | 来源元数据 | P0 | PLANNED | qc.php / ReviewPolicy | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C173 | 质检 QC | 异常分类 | P1 | PLANNED | qc.php / ReviewPolicy | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C174 | 质检 QC | 校验与幂等 | P1 | PLANNED | qc.php / ReviewPolicy | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C175 | 质检 QC | 仓库查询 | P1 | PLANNED | qc.php / ReviewPolicy | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C176 | 质检 QC | UI/可访问性 | P1 | PLANNED | qc.php / ReviewPolicy | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C177 | 质检 QC | 通知与待办 | P2 | PLANNED | qc.php / ReviewPolicy | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C178 | 质检 QC | 审计与可观测 | P1 | PLANNED | qc.php / ReviewPolicy | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C179 | 质检 QC | 测试与回归 | P2 | PLANNED | qc.php / ReviewPolicy | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C180 | 质检 QC | 批量与导出 | P2 | PLANNED | qc.php / ReviewPolicy | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C181 | 企业 KYC | 问题入口 | P0 | PLANNED | admin-kyc-review.php / EnterpriseKycService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C182 | 企业 KYC | 来源元数据 | P0 | PLANNED | admin-kyc-review.php / EnterpriseKycService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C183 | 企业 KYC | 异常分类 | P1 | PLANNED | admin-kyc-review.php / EnterpriseKycService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C184 | 企业 KYC | 校验与幂等 | P1 | PLANNED | admin-kyc-review.php / EnterpriseKycService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C185 | 企业 KYC | 仓库查询 | P1 | PLANNED | admin-kyc-review.php / EnterpriseKycService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C186 | 企业 KYC | UI/可访问性 | P1 | PLANNED | admin-kyc-review.php / EnterpriseKycService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C187 | 企业 KYC | 通知与待办 | P2 | PLANNED | admin-kyc-review.php / EnterpriseKycService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C188 | 企业 KYC | 审计与可观测 | P1 | PLANNED | admin-kyc-review.php / EnterpriseKycService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C189 | 企业 KYC | 测试与回归 | P2 | PLANNED | admin-kyc-review.php / EnterpriseKycService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C190 | 企业 KYC | 批量与导出 | P2 | PLANNED | admin-kyc-review.php / EnterpriseKycService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C191 | 企业采购 | 问题入口 | P0 | PLANNED | enterprise.php / EnterpriseDirectoryService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C192 | 企业采购 | 来源元数据 | P0 | PLANNED | enterprise.php / EnterpriseDirectoryService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C193 | 企业采购 | 异常分类 | P1 | PLANNED | enterprise.php / EnterpriseDirectoryService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C194 | 企业采购 | 校验与幂等 | P1 | PLANNED | enterprise.php / EnterpriseDirectoryService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C195 | 企业采购 | 仓库查询 | P1 | PLANNED | enterprise.php / EnterpriseDirectoryService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C196 | 企业采购 | UI/可访问性 | P1 | PLANNED | enterprise.php / EnterpriseDirectoryService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C197 | 企业采购 | 通知与待办 | P2 | PLANNED | enterprise.php / EnterpriseDirectoryService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C198 | 企业采购 | 审计与可观测 | P1 | PLANNED | enterprise.php / EnterpriseDirectoryService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C199 | 企业采购 | 测试与回归 | P2 | PLANNED | enterprise.php / EnterpriseDirectoryService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C200 | 企业采购 | 批量与导出 | P2 | PLANNED | enterprise.php / EnterpriseDirectoryService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C201 | 企业名录 | 问题入口 | P0 | PLANNED | enterprises.php / EnterpriseDirectoryService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C202 | 企业名录 | 来源元数据 | P0 | PLANNED | enterprises.php / EnterpriseDirectoryService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C203 | 企业名录 | 异常分类 | P1 | PLANNED | enterprises.php / EnterpriseDirectoryService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C204 | 企业名录 | 校验与幂等 | P1 | PLANNED | enterprises.php / EnterpriseDirectoryService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C205 | 企业名录 | 仓库查询 | P1 | PLANNED | enterprises.php / EnterpriseDirectoryService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C206 | 企业名录 | UI/可访问性 | P1 | PLANNED | enterprises.php / EnterpriseDirectoryService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C207 | 企业名录 | 通知与待办 | P2 | PLANNED | enterprises.php / EnterpriseDirectoryService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C208 | 企业名录 | 审计与可观测 | P1 | PLANNED | enterprises.php / EnterpriseDirectoryService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C209 | 企业名录 | 测试与回归 | P2 | PLANNED | enterprises.php / EnterpriseDirectoryService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C210 | 企业名录 | 批量与导出 | P2 | PLANNED | enterprises.php / EnterpriseDirectoryService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C211 | 企业物料 | 问题入口 | P0 | PLANNED | enterprise-materials.php / EnterpriseMaterialService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C212 | 企业物料 | 来源元数据 | P0 | PLANNED | enterprise-materials.php / EnterpriseMaterialService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C213 | 企业物料 | 异常分类 | P1 | PLANNED | enterprise-materials.php / EnterpriseMaterialService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C214 | 企业物料 | 校验与幂等 | P1 | PLANNED | enterprise-materials.php / EnterpriseMaterialService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C215 | 企业物料 | 仓库查询 | P1 | PLANNED | enterprise-materials.php / EnterpriseMaterialService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C216 | 企业物料 | UI/可访问性 | P1 | PLANNED | enterprise-materials.php / EnterpriseMaterialService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C217 | 企业物料 | 通知与待办 | P2 | PLANNED | enterprise-materials.php / EnterpriseMaterialService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C218 | 企业物料 | 审计与可观测 | P1 | PLANNED | enterprise-materials.php / EnterpriseMaterialService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C219 | 企业物料 | 测试与回归 | P2 | PLANNED | enterprise-materials.php / EnterpriseMaterialService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C220 | 企业物料 | 批量与导出 | P2 | PLANNED | enterprise-materials.php / EnterpriseMaterialService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C221 | 供应链跟单 | 问题入口 | P0 | PLANNED | enterprise-followup.php / SupplyFollowupService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C222 | 供应链跟单 | 来源元数据 | P0 | PLANNED | enterprise-followup.php / SupplyFollowupService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C223 | 供应链跟单 | 异常分类 | P1 | PLANNED | enterprise-followup.php / SupplyFollowupService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C224 | 供应链跟单 | 校验与幂等 | P1 | PLANNED | enterprise-followup.php / SupplyFollowupService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C225 | 供应链跟单 | 仓库查询 | P1 | PLANNED | enterprise-followup.php / SupplyFollowupService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C226 | 供应链跟单 | UI/可访问性 | P1 | PLANNED | enterprise-followup.php / SupplyFollowupService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C227 | 供应链跟单 | 通知与待办 | P2 | PLANNED | enterprise-followup.php / SupplyFollowupService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C228 | 供应链跟单 | 审计与可观测 | P1 | PLANNED | enterprise-followup.php / SupplyFollowupService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C229 | 供应链跟单 | 测试与回归 | P2 | PLANNED | enterprise-followup.php / SupplyFollowupService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C230 | 供应链跟单 | 批量与导出 | P2 | PLANNED | enterprise-followup.php / SupplyFollowupService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C231 | 商家入驻 | 问题入口 | P0 | PLANNED | merchant.php / MerchantKycRepository | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C232 | 商家入驻 | 来源元数据 | P0 | PLANNED | merchant.php / MerchantKycRepository | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C233 | 商家入驻 | 异常分类 | P1 | PLANNED | merchant.php / MerchantKycRepository | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C234 | 商家入驻 | 校验与幂等 | P1 | PLANNED | merchant.php / MerchantKycRepository | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C235 | 商家入驻 | 仓库查询 | P1 | PLANNED | merchant.php / MerchantKycRepository | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C236 | 商家入驻 | UI/可访问性 | P1 | PLANNED | merchant.php / MerchantKycRepository | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C237 | 商家入驻 | 通知与待办 | P2 | PLANNED | merchant.php / MerchantKycRepository | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C238 | 商家入驻 | 审计与可观测 | P1 | PLANNED | merchant.php / MerchantKycRepository | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C239 | 商家入驻 | 测试与回归 | P2 | PLANNED | merchant.php / MerchantKycRepository | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C240 | 商家入驻 | 批量与导出 | P2 | PLANNED | merchant.php / MerchantKycRepository | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C241 | 商家商城 | 问题入口 | P0 | PLANNED | shop.php / StoreProductDirectoryService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C242 | 商家商城 | 来源元数据 | P0 | PLANNED | shop.php / StoreProductDirectoryService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C243 | 商家商城 | 异常分类 | P1 | PLANNED | shop.php / StoreProductDirectoryService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C244 | 商家商城 | 校验与幂等 | P1 | PLANNED | shop.php / StoreProductDirectoryService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C245 | 商家商城 | 仓库查询 | P1 | PLANNED | shop.php / StoreProductDirectoryService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C246 | 商家商城 | UI/可访问性 | P1 | PLANNED | shop.php / StoreProductDirectoryService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C247 | 商家商城 | 通知与待办 | P2 | PLANNED | shop.php / StoreProductDirectoryService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C248 | 商家商城 | 审计与可观测 | P1 | PLANNED | shop.php / StoreProductDirectoryService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C249 | 商家商城 | 测试与回归 | P2 | PLANNED | shop.php / StoreProductDirectoryService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C250 | 商家商城 | 批量与导出 | P2 | PLANNED | shop.php / StoreProductDirectoryService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C251 | 品类目录 | 问题入口 | P0 | PLANNED | category.php / MaterialCatalogService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C252 | 品类目录 | 来源元数据 | P0 | PLANNED | category.php / MaterialCatalogService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C253 | 品类目录 | 异常分类 | P1 | PLANNED | category.php / MaterialCatalogService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C254 | 品类目录 | 校验与幂等 | P1 | PLANNED | category.php / MaterialCatalogService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C255 | 品类目录 | 仓库查询 | P1 | PLANNED | category.php / MaterialCatalogService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C256 | 品类目录 | UI/可访问性 | P1 | PLANNED | category.php / MaterialCatalogService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C257 | 品类目录 | 通知与待办 | P2 | PLANNED | category.php / MaterialCatalogService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C258 | 品类目录 | 审计与可观测 | P1 | PLANNED | category.php / MaterialCatalogService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C259 | 品类目录 | 测试与回归 | P2 | PLANNED | category.php / MaterialCatalogService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C260 | 品类目录 | 批量与导出 | P2 | PLANNED | category.php / MaterialCatalogService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C261 | 搜索 | 问题入口 | P0 | PLANNED | search.php / PdoSearchRepository | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C262 | 搜索 | 来源元数据 | P0 | PLANNED | search.php / PdoSearchRepository | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C263 | 搜索 | 异常分类 | P1 | PLANNED | search.php / PdoSearchRepository | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C264 | 搜索 | 校验与幂等 | P1 | PLANNED | search.php / PdoSearchRepository | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C265 | 搜索 | 仓库查询 | P1 | PLANNED | search.php / PdoSearchRepository | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C266 | 搜索 | UI/可访问性 | P1 | PLANNED | search.php / PdoSearchRepository | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C267 | 搜索 | 通知与待办 | P2 | PLANNED | search.php / PdoSearchRepository | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C268 | 搜索 | 审计与可观测 | P1 | PLANNED | search.php / PdoSearchRepository | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C269 | 搜索 | 测试与回归 | P2 | PLANNED | search.php / PdoSearchRepository | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C270 | 搜索 | 批量与导出 | P2 | PLANNED | search.php / PdoSearchRepository | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C271 | 评论 | 问题入口 | P0 | DONE | comments.php / PdoCommentRepository | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C272 | 评论 | 来源元数据 | P0 | PLANNED | comments.php / PdoCommentRepository | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C273 | 评论 | 异常分类 | P1 | PLANNED | comments.php / PdoCommentRepository | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C274 | 评论 | 校验与幂等 | P1 | PLANNED | comments.php / PdoCommentRepository | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C275 | 评论 | 仓库查询 | P1 | PLANNED | comments.php / PdoCommentRepository | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C276 | 评论 | UI/可访问性 | P1 | PLANNED | comments.php / PdoCommentRepository | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C277 | 评论 | 通知与待办 | P2 | PLANNED | comments.php / PdoCommentRepository | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C278 | 评论 | 审计与可观测 | P1 | PLANNED | comments.php / PdoCommentRepository | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C279 | 评论 | 测试与回归 | P2 | PLANNED | comments.php / PdoCommentRepository | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C280 | 评论 | 批量与导出 | P2 | PLANNED | comments.php / PdoCommentRepository | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C281 | 消息 | 问题入口 | P0 | DONE | messages.php / PdoMessagingRepository | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C282 | 消息 | 来源元数据 | P0 | PLANNED | messages.php / PdoMessagingRepository | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C283 | 消息 | 异常分类 | P1 | PLANNED | messages.php / PdoMessagingRepository | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C284 | 消息 | 校验与幂等 | P1 | PLANNED | messages.php / PdoMessagingRepository | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C285 | 消息 | 仓库查询 | P1 | PLANNED | messages.php / PdoMessagingRepository | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C286 | 消息 | UI/可访问性 | P1 | PLANNED | messages.php / PdoMessagingRepository | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C287 | 消息 | 通知与待办 | P2 | PLANNED | messages.php / PdoMessagingRepository | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C288 | 消息 | 审计与可观测 | P1 | PLANNED | messages.php / PdoMessagingRepository | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C289 | 消息 | 测试与回归 | P2 | PLANNED | messages.php / PdoMessagingRepository | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C290 | 消息 | 批量与导出 | P2 | PLANNED | messages.php / PdoMessagingRepository | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C291 | 客服工单 | 问题入口 | P0 | DONE | support.php / PdoServiceTicketRepository | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C292 | 客服工单 | 来源元数据 | P0 | PLANNED | support.php / PdoServiceTicketRepository | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C293 | 客服工单 | 异常分类 | P1 | PLANNED | support.php / PdoServiceTicketRepository | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C294 | 客服工单 | 校验与幂等 | P1 | PLANNED | support.php / PdoServiceTicketRepository | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C295 | 客服工单 | 仓库查询 | P1 | PLANNED | support.php / PdoServiceTicketRepository | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C296 | 客服工单 | UI/可访问性 | P1 | PLANNED | support.php / PdoServiceTicketRepository | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C297 | 客服工单 | 通知与待办 | P2 | PLANNED | support.php / PdoServiceTicketRepository | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C298 | 客服工单 | 审计与可观测 | P1 | PLANNED | support.php / PdoServiceTicketRepository | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C299 | 客服工单 | 测试与回归 | P2 | PLANNED | support.php / PdoServiceTicketRepository | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C300 | 客服工单 | 批量与导出 | P2 | PLANNED | support.php / PdoServiceTicketRepository | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C301 | 交易风控 | 问题入口 | P0 | DONE | admin-risk-control.php / TradeRiskService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C302 | 交易风控 | 来源元数据 | P0 | PLANNED | admin-risk-control.php / TradeRiskService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C303 | 交易风控 | 异常分类 | P1 | PLANNED | admin-risk-control.php / TradeRiskService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C304 | 交易风控 | 校验与幂等 | P1 | PLANNED | admin-risk-control.php / TradeRiskService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C305 | 交易风控 | 仓库查询 | P1 | PLANNED | admin-risk-control.php / TradeRiskService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C306 | 交易风控 | UI/可访问性 | P1 | PLANNED | admin-risk-control.php / TradeRiskService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C307 | 交易风控 | 通知与待办 | P2 | PLANNED | admin-risk-control.php / TradeRiskService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C308 | 交易风控 | 审计与可观测 | P1 | PLANNED | admin-risk-control.php / TradeRiskService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C309 | 交易风控 | 测试与回归 | P2 | PLANNED | admin-risk-control.php / TradeRiskService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C310 | 交易风控 | 批量与导出 | P2 | PLANNED | admin-risk-control.php / TradeRiskService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C311 | 信用账期 | 问题入口 | P0 | PLANNED | finance-credit.php / CreditAccountService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C312 | 信用账期 | 来源元数据 | P0 | PLANNED | finance-credit.php / CreditAccountService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C313 | 信用账期 | 异常分类 | P1 | PLANNED | finance-credit.php / CreditAccountService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C314 | 信用账期 | 校验与幂等 | P1 | PLANNED | finance-credit.php / CreditAccountService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C315 | 信用账期 | 仓库查询 | P1 | PLANNED | finance-credit.php / CreditAccountService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C316 | 信用账期 | UI/可访问性 | P1 | PLANNED | finance-credit.php / CreditAccountService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C317 | 信用账期 | 通知与待办 | P2 | PLANNED | finance-credit.php / CreditAccountService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C318 | 信用账期 | 审计与可观测 | P1 | PLANNED | finance-credit.php / CreditAccountService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C319 | 信用账期 | 测试与回归 | P2 | PLANNED | finance-credit.php / CreditAccountService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C320 | 信用账期 | 批量与导出 | P2 | PLANNED | finance-credit.php / CreditAccountService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C321 | 佣金 | 问题入口 | P0 | PLANNED | admin-commission.php / CommissionCalculator | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C322 | 佣金 | 来源元数据 | P0 | PLANNED | admin-commission.php / CommissionCalculator | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C323 | 佣金 | 异常分类 | P1 | PLANNED | admin-commission.php / CommissionCalculator | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C324 | 佣金 | 校验与幂等 | P1 | PLANNED | admin-commission.php / CommissionCalculator | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C325 | 佣金 | 仓库查询 | P1 | PLANNED | admin-commission.php / CommissionCalculator | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C326 | 佣金 | UI/可访问性 | P1 | PLANNED | admin-commission.php / CommissionCalculator | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C327 | 佣金 | 通知与待办 | P2 | PLANNED | admin-commission.php / CommissionCalculator | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C328 | 佣金 | 审计与可观测 | P1 | PLANNED | admin-commission.php / CommissionCalculator | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C329 | 佣金 | 测试与回归 | P2 | PLANNED | admin-commission.php / CommissionCalculator | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C330 | 佣金 | 批量与导出 | P2 | PLANNED | admin-commission.php / CommissionCalculator | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C331 | 合同 | 问题入口 | P0 | PLANNED | buyer-contracts.php / ContractService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C332 | 合同 | 来源元数据 | P0 | PLANNED | buyer-contracts.php / ContractService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C333 | 合同 | 异常分类 | P1 | PLANNED | buyer-contracts.php / ContractService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C334 | 合同 | 校验与幂等 | P1 | PLANNED | buyer-contracts.php / ContractService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C335 | 合同 | 仓库查询 | P1 | PLANNED | buyer-contracts.php / ContractService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C336 | 合同 | UI/可访问性 | P1 | PLANNED | buyer-contracts.php / ContractService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C337 | 合同 | 通知与待办 | P2 | PLANNED | buyer-contracts.php / ContractService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C338 | 合同 | 审计与可观测 | P1 | PLANNED | buyer-contracts.php / ContractService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C339 | 合同 | 测试与回归 | P2 | PLANNED | buyer-contracts.php / ContractService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C340 | 合同 | 批量与导出 | P2 | PLANNED | buyer-contracts.php / ContractService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C341 | 采购需求 | 问题入口 | P0 | PLANNED | buyer-purchase-requirements.php / PurchaseRequirementService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C342 | 采购需求 | 来源元数据 | P0 | PLANNED | buyer-purchase-requirements.php / PurchaseRequirementService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C343 | 采购需求 | 异常分类 | P1 | PLANNED | buyer-purchase-requirements.php / PurchaseRequirementService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C344 | 采购需求 | 校验与幂等 | P1 | PLANNED | buyer-purchase-requirements.php / PurchaseRequirementService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C345 | 采购需求 | 仓库查询 | P1 | PLANNED | buyer-purchase-requirements.php / PurchaseRequirementService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C346 | 采购需求 | UI/可访问性 | P1 | PLANNED | buyer-purchase-requirements.php / PurchaseRequirementService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C347 | 采购需求 | 通知与待办 | P2 | PLANNED | buyer-purchase-requirements.php / PurchaseRequirementService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C348 | 采购需求 | 审计与可观测 | P1 | PLANNED | buyer-purchase-requirements.php / PurchaseRequirementService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C349 | 采购需求 | 测试与回归 | P2 | PLANNED | buyer-purchase-requirements.php / PurchaseRequirementService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C350 | 采购需求 | 批量与导出 | P2 | PLANNED | buyer-purchase-requirements.php / PurchaseRequirementService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C351 | 任务中心 | 问题入口 | P0 | PLANNED | tasks.php / PdoTaskRepository | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C352 | 任务中心 | 来源元数据 | P0 | PLANNED | tasks.php / PdoTaskRepository | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C353 | 任务中心 | 异常分类 | P1 | PLANNED | tasks.php / PdoTaskRepository | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C354 | 任务中心 | 校验与幂等 | P1 | PLANNED | tasks.php / PdoTaskRepository | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C355 | 任务中心 | 仓库查询 | P1 | PLANNED | tasks.php / PdoTaskRepository | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C356 | 任务中心 | UI/可访问性 | P1 | PLANNED | tasks.php / PdoTaskRepository | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C357 | 任务中心 | 通知与待办 | P2 | PLANNED | tasks.php / PdoTaskRepository | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C358 | 任务中心 | 审计与可观测 | P1 | PLANNED | tasks.php / PdoTaskRepository | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C359 | 任务中心 | 测试与回归 | P2 | PLANNED | tasks.php / PdoTaskRepository | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C360 | 任务中心 | 批量与导出 | P2 | PLANNED | tasks.php / PdoTaskRepository | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C361 | 角色工作台 | 问题入口 | P0 | PLANNED | workbench.php / WorkbenchService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C362 | 角色工作台 | 来源元数据 | P0 | PLANNED | workbench.php / WorkbenchService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C363 | 角色工作台 | 异常分类 | P1 | PLANNED | workbench.php / WorkbenchService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C364 | 角色工作台 | 校验与幂等 | P1 | PLANNED | workbench.php / WorkbenchService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C365 | 角色工作台 | 仓库查询 | P1 | PLANNED | workbench.php / WorkbenchService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C366 | 角色工作台 | UI/可访问性 | P1 | PLANNED | workbench.php / WorkbenchService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C367 | 角色工作台 | 通知与待办 | P2 | PLANNED | workbench.php / WorkbenchService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C368 | 角色工作台 | 审计与可观测 | P1 | PLANNED | workbench.php / WorkbenchService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C369 | 角色工作台 | 测试与回归 | P2 | PLANNED | workbench.php / WorkbenchService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C370 | 角色工作台 | 批量与导出 | P2 | PLANNED | workbench.php / WorkbenchService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C371 | 运营分析 | 问题入口 | P0 | PLANNED | analytics.php / SearchAnalyticsService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C372 | 运营分析 | 来源元数据 | P0 | PLANNED | analytics.php / SearchAnalyticsService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C373 | 运营分析 | 异常分类 | P1 | PLANNED | analytics.php / SearchAnalyticsService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C374 | 运营分析 | 校验与幂等 | P1 | PLANNED | analytics.php / SearchAnalyticsService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C375 | 运营分析 | 仓库查询 | P1 | PLANNED | analytics.php / SearchAnalyticsService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C376 | 运营分析 | UI/可访问性 | P1 | PLANNED | analytics.php / SearchAnalyticsService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C377 | 运营分析 | 通知与待办 | P2 | PLANNED | analytics.php / SearchAnalyticsService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C378 | 运营分析 | 审计与可观测 | P1 | PLANNED | analytics.php / SearchAnalyticsService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C379 | 运营分析 | 测试与回归 | P2 | PLANNED | analytics.php / SearchAnalyticsService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C380 | 运营分析 | 批量与导出 | P2 | PLANNED | analytics.php / SearchAnalyticsService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C381 | 线索 | 问题入口 | P0 | PLANNED | leads.php / PdoLeadRepository | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C382 | 线索 | 来源元数据 | P0 | PLANNED | leads.php / PdoLeadRepository | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C383 | 线索 | 异常分类 | P1 | PLANNED | leads.php / PdoLeadRepository | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C384 | 线索 | 校验与幂等 | P1 | PLANNED | leads.php / PdoLeadRepository | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C385 | 线索 | 仓库查询 | P1 | PLANNED | leads.php / PdoLeadRepository | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C386 | 线索 | UI/可访问性 | P1 | PLANNED | leads.php / PdoLeadRepository | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C387 | 线索 | 通知与待办 | P2 | PLANNED | leads.php / PdoLeadRepository | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C388 | 线索 | 审计与可观测 | P1 | PLANNED | leads.php / PdoLeadRepository | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C389 | 线索 | 测试与回归 | P2 | PLANNED | leads.php / PdoLeadRepository | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C390 | 线索 | 批量与导出 | P2 | PLANNED | leads.php / PdoLeadRepository | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C391 | 客户商机 | 问题入口 | P0 | PLANNED | customers.php / PdoBuyerCrmRepository | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C392 | 客户商机 | 来源元数据 | P0 | PLANNED | customers.php / PdoBuyerCrmRepository | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C393 | 客户商机 | 异常分类 | P1 | PLANNED | customers.php / PdoBuyerCrmRepository | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C394 | 客户商机 | 校验与幂等 | P1 | PLANNED | customers.php / PdoBuyerCrmRepository | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C395 | 客户商机 | 仓库查询 | P1 | PLANNED | customers.php / PdoBuyerCrmRepository | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C396 | 客户商机 | UI/可访问性 | P1 | PLANNED | customers.php / PdoBuyerCrmRepository | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C397 | 客户商机 | 通知与待办 | P2 | PLANNED | customers.php / PdoBuyerCrmRepository | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C398 | 客户商机 | 审计与可观测 | P1 | PLANNED | customers.php / PdoBuyerCrmRepository | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C399 | 客户商机 | 测试与回归 | P2 | PLANNED | customers.php / PdoBuyerCrmRepository | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C400 | 客户商机 | 批量与导出 | P2 | PLANNED | customers.php / PdoBuyerCrmRepository | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C401 | 物料主数据 | 问题入口 | P0 | PLANNED | materials.php / MaterialMasterService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C402 | 物料主数据 | 来源元数据 | P0 | PLANNED | materials.php / MaterialMasterService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C403 | 物料主数据 | 异常分类 | P1 | PLANNED | materials.php / MaterialMasterService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C404 | 物料主数据 | 校验与幂等 | P1 | PLANNED | materials.php / MaterialMasterService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C405 | 物料主数据 | 仓库查询 | P1 | PLANNED | materials.php / MaterialMasterService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C406 | 物料主数据 | UI/可访问性 | P1 | PLANNED | materials.php / MaterialMasterService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C407 | 物料主数据 | 通知与待办 | P2 | PLANNED | materials.php / MaterialMasterService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C408 | 物料主数据 | 审计与可观测 | P1 | PLANNED | materials.php / MaterialMasterService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C409 | 物料主数据 | 测试与回归 | P2 | PLANNED | materials.php / MaterialMasterService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C410 | 物料主数据 | 批量与导出 | P2 | PLANNED | materials.php / MaterialMasterService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C411 | 追溯审计 | 问题入口 | P0 | PLANNED | trace.php / AuditChain | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C412 | 追溯审计 | 来源元数据 | P0 | PLANNED | trace.php / AuditChain | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C413 | 追溯审计 | 异常分类 | P1 | PLANNED | trace.php / AuditChain | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C414 | 追溯审计 | 校验与幂等 | P1 | PLANNED | trace.php / AuditChain | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C415 | 追溯审计 | 仓库查询 | P1 | PLANNED | trace.php / AuditChain | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C416 | 追溯审计 | UI/可访问性 | P1 | PLANNED | trace.php / AuditChain | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C417 | 追溯审计 | 通知与待办 | P2 | PLANNED | trace.php / AuditChain | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C418 | 追溯审计 | 审计与可观测 | P1 | PLANNED | trace.php / AuditChain | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C419 | 追溯审计 | 测试与回归 | P2 | PLANNED | trace.php / AuditChain | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C420 | 追溯审计 | 批量与导出 | P2 | PLANNED | trace.php / AuditChain | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C421 | 文件管理 | 问题入口 | P0 | PLANNED | files.php / PdoFileRepository | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C422 | 文件管理 | 来源元数据 | P0 | PLANNED | files.php / PdoFileRepository | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C423 | 文件管理 | 异常分类 | P1 | PLANNED | files.php / PdoFileRepository | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C424 | 文件管理 | 校验与幂等 | P1 | PLANNED | files.php / PdoFileRepository | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C425 | 文件管理 | 仓库查询 | P1 | PLANNED | files.php / PdoFileRepository | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C426 | 文件管理 | UI/可访问性 | P1 | PLANNED | files.php / PdoFileRepository | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C427 | 文件管理 | 通知与待办 | P2 | PLANNED | files.php / PdoFileRepository | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C428 | 文件管理 | 审计与可观测 | P1 | PLANNED | files.php / PdoFileRepository | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C429 | 文件管理 | 测试与回归 | P2 | PLANNED | files.php / PdoFileRepository | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C430 | 文件管理 | 批量与导出 | P2 | PLANNED | files.php / PdoFileRepository | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C431 | API Token | 问题入口 | P0 | PLANNED | admin-api-tokens.php / ApiTokenRepository | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C432 | API Token | 来源元数据 | P0 | PLANNED | admin-api-tokens.php / ApiTokenRepository | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C433 | API Token | 异常分类 | P1 | PLANNED | admin-api-tokens.php / ApiTokenRepository | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C434 | API Token | 校验与幂等 | P1 | PLANNED | admin-api-tokens.php / ApiTokenRepository | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C435 | API Token | 仓库查询 | P1 | PLANNED | admin-api-tokens.php / ApiTokenRepository | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C436 | API Token | UI/可访问性 | P2 | PLANNED | admin-api-tokens.php / ApiTokenRepository | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C437 | API Token | 通知与待办 | P2 | PLANNED | admin-api-tokens.php / ApiTokenRepository | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C438 | API Token | 审计与可观测 | P2 | PLANNED | admin-api-tokens.php / ApiTokenRepository | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C439 | API Token | 测试与回归 | P2 | PLANNED | admin-api-tokens.php / ApiTokenRepository | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C440 | API Token | 批量与导出 | P2 | PLANNED | admin-api-tokens.php / ApiTokenRepository | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C441 | 发布流水线 | 问题入口 | P0 | PLANNED | admin-release-pipeline.php / ReleasePipelineService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C442 | 发布流水线 | 来源元数据 | P0 | PLANNED | admin-release-pipeline.php / ReleasePipelineService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C443 | 发布流水线 | 异常分类 | P1 | PLANNED | admin-release-pipeline.php / ReleasePipelineService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C444 | 发布流水线 | 校验与幂等 | P1 | PLANNED | admin-release-pipeline.php / ReleasePipelineService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C445 | 发布流水线 | 仓库查询 | P1 | PLANNED | admin-release-pipeline.php / ReleasePipelineService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C446 | 发布流水线 | UI/可访问性 | P2 | PLANNED | admin-release-pipeline.php / ReleasePipelineService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C447 | 发布流水线 | 通知与待办 | P2 | PLANNED | admin-release-pipeline.php / ReleasePipelineService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C448 | 发布流水线 | 审计与可观测 | P2 | PLANNED | admin-release-pipeline.php / ReleasePipelineService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C449 | 发布流水线 | 测试与回归 | P2 | PLANNED | admin-release-pipeline.php / ReleasePipelineService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C450 | 发布流水线 | 批量与导出 | P2 | PLANNED | admin-release-pipeline.php / ReleasePipelineService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C451 | 回滚演练 | 问题入口 | P0 | PLANNED | admin-rollback-drill.php / RollbackDrillService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C452 | 回滚演练 | 来源元数据 | P0 | PLANNED | admin-rollback-drill.php / RollbackDrillService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C453 | 回滚演练 | 异常分类 | P1 | PLANNED | admin-rollback-drill.php / RollbackDrillService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C454 | 回滚演练 | 校验与幂等 | P1 | PLANNED | admin-rollback-drill.php / RollbackDrillService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C455 | 回滚演练 | 仓库查询 | P1 | PLANNED | admin-rollback-drill.php / RollbackDrillService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C456 | 回滚演练 | UI/可访问性 | P2 | PLANNED | admin-rollback-drill.php / RollbackDrillService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C457 | 回滚演练 | 通知与待办 | P2 | PLANNED | admin-rollback-drill.php / RollbackDrillService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C458 | 回滚演练 | 审计与可观测 | P2 | PLANNED | admin-rollback-drill.php / RollbackDrillService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C459 | 回滚演练 | 测试与回归 | P2 | PLANNED | admin-rollback-drill.php / RollbackDrillService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C460 | 回滚演练 | 批量与导出 | P2 | PLANNED | admin-rollback-drill.php / RollbackDrillService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C461 | 容量水位 | 问题入口 | P0 | PLANNED | ops-capacity.php / CapacityService | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C462 | 容量水位 | 来源元数据 | P0 | PLANNED | ops-capacity.php / CapacityService | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C463 | 容量水位 | 异常分类 | P1 | PLANNED | ops-capacity.php / CapacityService | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C464 | 容量水位 | 校验与幂等 | P1 | PLANNED | ops-capacity.php / CapacityService | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C465 | 容量水位 | 仓库查询 | P1 | PLANNED | ops-capacity.php / CapacityService | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C466 | 容量水位 | UI/可访问性 | P2 | PLANNED | ops-capacity.php / CapacityService | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C467 | 容量水位 | 通知与待办 | P2 | PLANNED | ops-capacity.php / CapacityService | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C468 | 容量水位 | 审计与可观测 | P2 | PLANNED | ops-capacity.php / CapacityService | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C469 | 容量水位 | 测试与回归 | P2 | PLANNED | ops-capacity.php / CapacityService | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C470 | 容量水位 | 批量与导出 | P2 | PLANNED | ops-capacity.php / CapacityService | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C471 | 搜索缓存 | 问题入口 | P0 | PLANNED | admin-search-cache.php / FileSearchCache | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C472 | 搜索缓存 | 来源元数据 | P0 | PLANNED | admin-search-cache.php / FileSearchCache | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C473 | 搜索缓存 | 异常分类 | P1 | PLANNED | admin-search-cache.php / FileSearchCache | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C474 | 搜索缓存 | 校验与幂等 | P1 | PLANNED | admin-search-cache.php / FileSearchCache | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C475 | 搜索缓存 | 仓库查询 | P1 | PLANNED | admin-search-cache.php / FileSearchCache | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C476 | 搜索缓存 | UI/可访问性 | P2 | PLANNED | admin-search-cache.php / FileSearchCache | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C477 | 搜索缓存 | 通知与待办 | P2 | PLANNED | admin-search-cache.php / FileSearchCache | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C478 | 搜索缓存 | 审计与可观测 | P2 | PLANNED | admin-search-cache.php / FileSearchCache | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C479 | 搜索缓存 | 测试与回归 | P2 | PLANNED | admin-search-cache.php / FileSearchCache | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C480 | 搜索缓存 | 批量与导出 | P2 | PLANNED | admin-search-cache.php / FileSearchCache | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C481 | 问题中心 | 问题入口 | P0 | DONE | issues.php / PdoIssueRepository | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C482 | 问题中心 | 来源元数据 | P0 | DONE | issues.php / PdoIssueRepository | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C483 | 问题中心 | 异常分类 | P1 | DONE | issues.php / PdoIssueRepository | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C484 | 问题中心 | 校验与幂等 | P1 | DONE | issues.php / PdoIssueRepository | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C485 | 问题中心 | 仓库查询 | P1 | DONE | issues.php / PdoIssueRepository | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C486 | 问题中心 | UI/可访问性 | P2 | DONE | issues.php / PdoIssueRepository | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C487 | 问题中心 | 通知与待办 | P2 | DONE | issues.php / PdoIssueRepository | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C488 | 问题中心 | 审计与可观测 | P2 | DONE | issues.php / PdoIssueRepository | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C489 | 问题中心 | 测试与回归 | P2 | PLANNED | issues.php / PdoIssueRepository | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C490 | 问题中心 | 批量与导出 | P2 | PLANNED | issues.php / PdoIssueRepository | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |
| IC-C491 | 问题追踪 | 问题入口 | P0 | DONE | issue-trace.php / PdoIssueRepository | 页面增加“转问题”入口，携带 source/ref/标题/描述，登录后 302 到问题提报页 |
| IC-C492 | 问题追踪 | 来源元数据 | P0 | DONE | issue-trace.php / PdoIssueRepository | 来源渠道、对象类型、对象编号、幂等键完整，重复触发不重复建单 |
| IC-C493 | 问题追踪 | 异常分类 | P1 | DONE | issue-trace.php / PdoIssueRepository | 定义错误码/异常类型到 issue_type、severity、priority 的映射表与默认值 |
| IC-C494 | 问题追踪 | 校验与幂等 | P1 | DONE | issue-trace.php / PdoIssueRepository | 服务端校验必填、长度、枚举、对象存在性；使用 Idempotency-Key/业务键去重 |
| IC-C495 | 问题追踪 | 仓库查询 | P1 | DONE | issue-trace.php / PdoIssueRepository | 补 repository 方法或统计查询，禁止页面直接拼 SQL；分页/筛选走索引 |
| IC-C496 | 问题追踪 | UI/可访问性 | P2 | DONE | issue-trace.php / PdoIssueRepository | 空态/错误态/加载态、键盘可达、aria/status、移动端响应式与 44px 触控 |
| IC-C497 | 问题追踪 | 通知与待办 | P2 | DONE | issue-trace.php / PdoIssueRepository | 分派/@提及/SLA 风险生成 To-Do；通知走 outbox，支持去重与降级 |
| IC-C498 | 问题追踪 | 审计与可观测 | P2 | DONE | issue-trace.php / PdoIssueRepository | 写 issue_event/审计事件，记录 request_id、来源、操作者、耗时与失败原因 |
| IC-C499 | 问题追踪 | 测试与回归 | P2 | PLANNED | issue-trace.php / PdoIssueRepository | 补单测/集成测试/页面断言，覆盖成功、失败、幂等、越权与空数据 |
| IC-C500 | 问题追踪 | 批量与导出 | P2 | PLANNED | issue-trace.php / PdoIssueRepository | 支持批量关联/导出/统计，CSV 含来源对象与 Trace/5W2H 指标 |

## 实施进度（2026-11-27）

- 问题中心/trace/5W2H/看板/报告/导出、统一 intake、默认路由、SLA 暂停/恢复、CSAT 数据层已落地。
- 500 条中 DONE 为当前已测项；其余按 P0→P2 进入后续队列。
## 已落地（续）

- 全局业务页问题反馈入口、筛选视图、批量处理。
- CSAT 评价页、SLA 升级扫描、参与方协作。
- 问题 API：`GET/POST /api/v1/issues`、`GET /api/v1/issues/{id}`，OpenAPI 已登记。
## 已落地（续）

- 问题通知：分派/状态/回复/参与方事件入 outbox，去重且 best-effort。
- 日指标预聚合与问题报告「日指标预聚合」区块。