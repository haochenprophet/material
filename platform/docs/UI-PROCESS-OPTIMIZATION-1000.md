# 物料平台 UI 与底层流程优化方案 · 1000 条

> 目标：以「可验证供给 → BOM/RFQ → 报价/合同 → 支付/履约 → 结算/复购」为商业主链，逐页消除断点。
> 状态：PLANNED=待实施；DONE 需真实代码与测试证据，不伪造。
> 分配：每个已知智能体获得 30–40 条；优先 P0 先做。

| ID | 域 | 页面/模块 | 路由 | UI/流程优化 | 业务流作用 | 验收影响 | 优先级 | 负责智能体 | 状态 |
|---|---|---|---|---|---|---|---|---|---|
| UI-0001 | buyer | 买家首页 | `/` | 首屏价值主张与主 CTA | 从找料/比价/交付价值到主路径 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | market-research | PLANNED |
| UI-0002 | buyer | 买家首页 | `/` | 空态 / 错误态 / 加载态 | 从找料/比价/交付价值到主路径 | 异常可恢复，避免白屏与重复提交 | P1 | market-research | PLANNED |
| UI-0003 | buyer | 买家首页 | `/` | 角色可见性与越权拒绝 | 从找料/比价/交付价值到主路径 | 每个角色只看到可执行动作，服务端二次校验 | P1 | market-research | PLANNED |
| UI-0004 | buyer | 买家首页 | `/` | 表单校验 / 幂等 / 草稿 | 从找料/比价/交付价值到主路径 | 减少流失与重复数据，提交可重试 | P1 | market-research | PLANNED |
| UI-0005 | buyer | 买家首页 | `/` | 移动端 / 键盘 / aria | 从找料/比价/交付价值到主路径 | 390px 可用，键盘可达，读屏可理解 | P1 | market-research | PLANNED |
| UI-0006 | buyer | 买家首页 | `/` | 列表筛选 / 排序 / 分页 | 从找料/比价/交付价值到主路径 | 从海量供给中快速定位，保留筛选状态 | P1 | market-research | PLANNED |
| UI-0007 | buyer | 买家首页 | `/` | 详情与业务上下文串联 | 从找料/比价/交付价值到主路径 | 从详情直达报价/下单/文件/问题/售后 | P0 | market-research | PLANNED |
| UI-0008 | buyer | 买家首页 | `/` | 状态机 / 审计 / 回滚 | 从找料/比价/交付价值到主路径 | 状态流转可解释、可追溯、可恢复 | P1 | market-research | PLANNED |
| UI-0009 | buyer | 买家首页 | `/` | 埋点 / 漏斗 / 指标 | 从找料/比价/交付价值到主路径 | 每个关键动作可计量，支持盈利分析 | P2 | market-research | PLANNED |
| UI-0010 | buyer | 买家首页 | `/` | API / 文件 / 通知闭环 | 从找料/比价/交付价值到主路径 | 跨端、跨角色、跨系统的数据一致交付 | P2 | market-research | PLANNED |
| UI-0011 | buyer | 搜索与筛选 | `/search` | 首屏价值主张与主 CTA | 关键词、品类、参数、交期与价格组合筛选 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | buyer-seller-research | PLANNED |
| UI-0012 | buyer | 搜索与筛选 | `/search` | 空态 / 错误态 / 加载态 | 关键词、品类、参数、交期与价格组合筛选 | 异常可恢复，避免白屏与重复提交 | P1 | buyer-seller-research | PLANNED |
| UI-0013 | buyer | 搜索与筛选 | `/search` | 角色可见性与越权拒绝 | 关键词、品类、参数、交期与价格组合筛选 | 每个角色只看到可执行动作，服务端二次校验 | P1 | buyer-seller-research | PLANNED |
| UI-0014 | buyer | 搜索与筛选 | `/search` | 表单校验 / 幂等 / 草稿 | 关键词、品类、参数、交期与价格组合筛选 | 减少流失与重复数据，提交可重试 | P1 | buyer-seller-research | PLANNED |
| UI-0015 | buyer | 搜索与筛选 | `/search` | 移动端 / 键盘 / aria | 关键词、品类、参数、交期与价格组合筛选 | 390px 可用，键盘可达，读屏可理解 | P1 | buyer-seller-research | PLANNED |
| UI-0016 | buyer | 搜索与筛选 | `/search` | 列表筛选 / 排序 / 分页 | 关键词、品类、参数、交期与价格组合筛选 | 从海量供给中快速定位，保留筛选状态 | P1 | buyer-seller-research | PLANNED |
| UI-0017 | buyer | 搜索与筛选 | `/search` | 详情与业务上下文串联 | 关键词、品类、参数、交期与价格组合筛选 | 从详情直达报价/下单/文件/问题/售后 | P0 | buyer-seller-research | PLANNED |
| UI-0018 | buyer | 搜索与筛选 | `/search` | 状态机 / 审计 / 回滚 | 关键词、品类、参数、交期与价格组合筛选 | 状态流转可解释、可追溯、可恢复 | P1 | buyer-seller-research | PLANNED |
| UI-0019 | buyer | 搜索与筛选 | `/search` | 埋点 / 漏斗 / 指标 | 关键词、品类、参数、交期与价格组合筛选 | 每个关键动作可计量，支持盈利分析 | P2 | buyer-seller-research | PLANNED |
| UI-0020 | buyer | 搜索与筛选 | `/search` | API / 文件 / 通知闭环 | 关键词、品类、参数、交期与价格组合筛选 | 跨端、跨角色、跨系统的数据一致交付 | P2 | buyer-seller-research | PLANNED |
| UI-0021 | buyer | 品类页 | `/category/{slug}` | 首屏价值主张与主 CTA | 品类导航、供给密度与选型入口 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | douyin-research | PLANNED |
| UI-0022 | buyer | 品类页 | `/category/{slug}` | 空态 / 错误态 / 加载态 | 品类导航、供给密度与选型入口 | 异常可恢复，避免白屏与重复提交 | P1 | douyin-research | PLANNED |
| UI-0023 | buyer | 品类页 | `/category/{slug}` | 角色可见性与越权拒绝 | 品类导航、供给密度与选型入口 | 每个角色只看到可执行动作，服务端二次校验 | P1 | douyin-research | PLANNED |
| UI-0024 | buyer | 品类页 | `/category/{slug}` | 表单校验 / 幂等 / 草稿 | 品类导航、供给密度与选型入口 | 减少流失与重复数据，提交可重试 | P1 | douyin-research | PLANNED |
| UI-0025 | buyer | 品类页 | `/category/{slug}` | 移动端 / 键盘 / aria | 品类导航、供给密度与选型入口 | 390px 可用，键盘可达，读屏可理解 | P1 | douyin-research | PLANNED |
| UI-0026 | buyer | 品类页 | `/category/{slug}` | 列表筛选 / 排序 / 分页 | 品类导航、供给密度与选型入口 | 从海量供给中快速定位，保留筛选状态 | P1 | douyin-research | PLANNED |
| UI-0027 | buyer | 品类页 | `/category/{slug}` | 详情与业务上下文串联 | 品类导航、供给密度与选型入口 | 从详情直达报价/下单/文件/问题/售后 | P0 | douyin-research | PLANNED |
| UI-0028 | buyer | 品类页 | `/category/{slug}` | 状态机 / 审计 / 回滚 | 品类导航、供给密度与选型入口 | 状态流转可解释、可追溯、可恢复 | P1 | douyin-research | PLANNED |
| UI-0029 | buyer | 品类页 | `/category/{slug}` | 埋点 / 漏斗 / 指标 | 品类导航、供给密度与选型入口 | 每个关键动作可计量，支持盈利分析 | P2 | douyin-research | PLANNED |
| UI-0030 | buyer | 品类页 | `/category/{slug}` | API / 文件 / 通知闭环 | 品类导航、供给密度与选型入口 | 跨端、跨角色、跨系统的数据一致交付 | P2 | douyin-research | PLANNED |
| UI-0031 | buyer | 物料详情 | `/p/{id}` | 首屏价值主张与主 CTA | 规格书、价格、库存、交期、质检、替代料 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | market-research | PLANNED |
| UI-0032 | buyer | 物料详情 | `/p/{id}` | 空态 / 错误态 / 加载态 | 规格书、价格、库存、交期、质检、替代料 | 异常可恢复，避免白屏与重复提交 | P1 | market-research | PLANNED |
| UI-0033 | buyer | 物料详情 | `/p/{id}` | 角色可见性与越权拒绝 | 规格书、价格、库存、交期、质检、替代料 | 每个角色只看到可执行动作，服务端二次校验 | P1 | market-research | PLANNED |
| UI-0034 | buyer | 物料详情 | `/p/{id}` | 表单校验 / 幂等 / 草稿 | 规格书、价格、库存、交期、质检、替代料 | 减少流失与重复数据，提交可重试 | P1 | market-research | PLANNED |
| UI-0035 | buyer | 物料详情 | `/p/{id}` | 移动端 / 键盘 / aria | 规格书、价格、库存、交期、质检、替代料 | 390px 可用，键盘可达，读屏可理解 | P1 | market-research | PLANNED |
| UI-0036 | buyer | 物料详情 | `/p/{id}` | 列表筛选 / 排序 / 分页 | 规格书、价格、库存、交期、质检、替代料 | 从海量供给中快速定位，保留筛选状态 | P1 | market-research | PLANNED |
| UI-0037 | buyer | 物料详情 | `/p/{id}` | 详情与业务上下文串联 | 规格书、价格、库存、交期、质检、替代料 | 从详情直达报价/下单/文件/问题/售后 | P0 | market-research | PLANNED |
| UI-0038 | buyer | 物料详情 | `/p/{id}` | 状态机 / 审计 / 回滚 | 规格书、价格、库存、交期、质检、替代料 | 状态流转可解释、可追溯、可恢复 | P1 | market-research | PLANNED |
| UI-0039 | buyer | 物料详情 | `/p/{id}` | 埋点 / 漏斗 / 指标 | 规格书、价格、库存、交期、质检、替代料 | 每个关键动作可计量，支持盈利分析 | P2 | market-research | PLANNED |
| UI-0040 | buyer | 物料详情 | `/p/{id}` | API / 文件 / 通知闭环 | 规格书、价格、库存、交期、质检、替代料 | 跨端、跨角色、跨系统的数据一致交付 | P2 | market-research | PLANNED |
| UI-0041 | buyer | 商家商城 | `/shops` | 首屏价值主张与主 CTA | 商家资质、评分、履约与商品目录 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | buyer-seller-research | PLANNED |
| UI-0042 | buyer | 商家商城 | `/shops` | 空态 / 错误态 / 加载态 | 商家资质、评分、履约与商品目录 | 异常可恢复，避免白屏与重复提交 | P1 | buyer-seller-research | PLANNED |
| UI-0043 | buyer | 商家商城 | `/shops` | 角色可见性与越权拒绝 | 商家资质、评分、履约与商品目录 | 每个角色只看到可执行动作，服务端二次校验 | P1 | buyer-seller-research | PLANNED |
| UI-0044 | buyer | 商家商城 | `/shops` | 表单校验 / 幂等 / 草稿 | 商家资质、评分、履约与商品目录 | 减少流失与重复数据，提交可重试 | P1 | buyer-seller-research | PLANNED |
| UI-0045 | buyer | 商家商城 | `/shops` | 移动端 / 键盘 / aria | 商家资质、评分、履约与商品目录 | 390px 可用，键盘可达，读屏可理解 | P1 | buyer-seller-research | PLANNED |
| UI-0046 | buyer | 商家商城 | `/shops` | 列表筛选 / 排序 / 分页 | 商家资质、评分、履约与商品目录 | 从海量供给中快速定位，保留筛选状态 | P1 | buyer-seller-research | PLANNED |
| UI-0047 | buyer | 商家商城 | `/shops` | 详情与业务上下文串联 | 商家资质、评分、履约与商品目录 | 从详情直达报价/下单/文件/问题/售后 | P0 | buyer-seller-research | PLANNED |
| UI-0048 | buyer | 商家商城 | `/shops` | 状态机 / 审计 / 回滚 | 商家资质、评分、履约与商品目录 | 状态流转可解释、可追溯、可恢复 | P1 | buyer-seller-research | PLANNED |
| UI-0049 | buyer | 商家商城 | `/shops` | 埋点 / 漏斗 / 指标 | 商家资质、评分、履约与商品目录 | 每个关键动作可计量，支持盈利分析 | P2 | buyer-seller-research | PLANNED |
| UI-0050 | buyer | 商家商城 | `/shops` | API / 文件 / 通知闭环 | 商家资质、评分、履约与商品目录 | 跨端、跨角色、跨系统的数据一致交付 | P2 | buyer-seller-research | PLANNED |
| UI-0051 | buyer | BOM 配单 | `/bom` | 首屏价值主张与主 CTA | 上传 BOM、匹配、缺料替代、报价 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | douyin-research | PLANNED |
| UI-0052 | buyer | BOM 配单 | `/bom` | 空态 / 错误态 / 加载态 | 上传 BOM、匹配、缺料替代、报价 | 异常可恢复，避免白屏与重复提交 | P1 | douyin-research | PLANNED |
| UI-0053 | buyer | BOM 配单 | `/bom` | 角色可见性与越权拒绝 | 上传 BOM、匹配、缺料替代、报价 | 每个角色只看到可执行动作，服务端二次校验 | P1 | douyin-research | PLANNED |
| UI-0054 | buyer | BOM 配单 | `/bom` | 表单校验 / 幂等 / 草稿 | 上传 BOM、匹配、缺料替代、报价 | 减少流失与重复数据，提交可重试 | P1 | douyin-research | PLANNED |
| UI-0055 | buyer | BOM 配单 | `/bom` | 移动端 / 键盘 / aria | 上传 BOM、匹配、缺料替代、报价 | 390px 可用，键盘可达，读屏可理解 | P1 | douyin-research | PLANNED |
| UI-0056 | buyer | BOM 配单 | `/bom` | 列表筛选 / 排序 / 分页 | 上传 BOM、匹配、缺料替代、报价 | 从海量供给中快速定位，保留筛选状态 | P1 | douyin-research | PLANNED |
| UI-0057 | buyer | BOM 配单 | `/bom` | 详情与业务上下文串联 | 上传 BOM、匹配、缺料替代、报价 | 从详情直达报价/下单/文件/问题/售后 | P0 | douyin-research | PLANNED |
| UI-0058 | buyer | BOM 配单 | `/bom` | 状态机 / 审计 / 回滚 | 上传 BOM、匹配、缺料替代、报价 | 状态流转可解释、可追溯、可恢复 | P1 | douyin-research | PLANNED |
| UI-0059 | buyer | BOM 配单 | `/bom` | 埋点 / 漏斗 / 指标 | 上传 BOM、匹配、缺料替代、报价 | 每个关键动作可计量，支持盈利分析 | P2 | douyin-research | PLANNED |
| UI-0060 | buyer | BOM 配单 | `/bom` | API / 文件 / 通知闭环 | 上传 BOM、匹配、缺料替代、报价 | 跨端、跨角色、跨系统的数据一致交付 | P2 | douyin-research | PLANNED |
| UI-0061 | buyer | 询价对比 | `/quotes/compare` | 首屏价值主张与主 CTA | 多供应商报价与总成本比较 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | market-research | PLANNED |
| UI-0062 | buyer | 询价对比 | `/quotes/compare` | 空态 / 错误态 / 加载态 | 多供应商报价与总成本比较 | 异常可恢复，避免白屏与重复提交 | P1 | market-research | PLANNED |
| UI-0063 | buyer | 询价对比 | `/quotes/compare` | 角色可见性与越权拒绝 | 多供应商报价与总成本比较 | 每个角色只看到可执行动作，服务端二次校验 | P1 | market-research | PLANNED |
| UI-0064 | buyer | 询价对比 | `/quotes/compare` | 表单校验 / 幂等 / 草稿 | 多供应商报价与总成本比较 | 减少流失与重复数据，提交可重试 | P1 | market-research | PLANNED |
| UI-0065 | buyer | 询价对比 | `/quotes/compare` | 移动端 / 键盘 / aria | 多供应商报价与总成本比较 | 390px 可用，键盘可达，读屏可理解 | P1 | market-research | PLANNED |
| UI-0066 | buyer | 询价对比 | `/quotes/compare` | 列表筛选 / 排序 / 分页 | 多供应商报价与总成本比较 | 从海量供给中快速定位，保留筛选状态 | P1 | market-research | PLANNED |
| UI-0067 | buyer | 询价对比 | `/quotes/compare` | 详情与业务上下文串联 | 多供应商报价与总成本比较 | 从详情直达报价/下单/文件/问题/售后 | P0 | market-research | PLANNED |
| UI-0068 | buyer | 询价对比 | `/quotes/compare` | 状态机 / 审计 / 回滚 | 多供应商报价与总成本比较 | 状态流转可解释、可追溯、可恢复 | P1 | market-research | PLANNED |
| UI-0069 | buyer | 询价对比 | `/quotes/compare` | 埋点 / 漏斗 / 指标 | 多供应商报价与总成本比较 | 每个关键动作可计量，支持盈利分析 | P2 | market-research | PLANNED |
| UI-0070 | buyer | 询价对比 | `/quotes/compare` | API / 文件 / 通知闭环 | 多供应商报价与总成本比较 | 跨端、跨角色、跨系统的数据一致交付 | P2 | market-research | PLANNED |
| UI-0071 | buyer | 买家订单 | `/buyer/orders` | 首屏价值主张与主 CTA | 下单、支付、发货、收货、售后 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | buyer-seller-research | PLANNED |
| UI-0072 | buyer | 买家订单 | `/buyer/orders` | 空态 / 错误态 / 加载态 | 下单、支付、发货、收货、售后 | 异常可恢复，避免白屏与重复提交 | P1 | buyer-seller-research | PLANNED |
| UI-0073 | buyer | 买家订单 | `/buyer/orders` | 角色可见性与越权拒绝 | 下单、支付、发货、收货、售后 | 每个角色只看到可执行动作，服务端二次校验 | P1 | buyer-seller-research | PLANNED |
| UI-0074 | buyer | 买家订单 | `/buyer/orders` | 表单校验 / 幂等 / 草稿 | 下单、支付、发货、收货、售后 | 减少流失与重复数据，提交可重试 | P1 | buyer-seller-research | PLANNED |
| UI-0075 | buyer | 买家订单 | `/buyer/orders` | 移动端 / 键盘 / aria | 下单、支付、发货、收货、售后 | 390px 可用，键盘可达，读屏可理解 | P1 | buyer-seller-research | PLANNED |
| UI-0076 | buyer | 买家订单 | `/buyer/orders` | 列表筛选 / 排序 / 分页 | 下单、支付、发货、收货、售后 | 从海量供给中快速定位，保留筛选状态 | P1 | buyer-seller-research | PLANNED |
| UI-0077 | buyer | 买家订单 | `/buyer/orders` | 详情与业务上下文串联 | 下单、支付、发货、收货、售后 | 从详情直达报价/下单/文件/问题/售后 | P0 | buyer-seller-research | PLANNED |
| UI-0078 | buyer | 买家订单 | `/buyer/orders` | 状态机 / 审计 / 回滚 | 下单、支付、发货、收货、售后 | 状态流转可解释、可追溯、可恢复 | P1 | buyer-seller-research | PLANNED |
| UI-0079 | buyer | 买家订单 | `/buyer/orders` | 埋点 / 漏斗 / 指标 | 下单、支付、发货、收货、售后 | 每个关键动作可计量，支持盈利分析 | P2 | buyer-seller-research | PLANNED |
| UI-0080 | buyer | 买家订单 | `/buyer/orders` | API / 文件 / 通知闭环 | 下单、支付、发货、收货、售后 | 跨端、跨角色、跨系统的数据一致交付 | P2 | buyer-seller-research | PLANNED |
| UI-0081 | buyer | 买家支付 | `/buyer/payments` | 首屏价值主张与主 CTA | 支付方式、对账、退款状态 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | douyin-research | PLANNED |
| UI-0082 | buyer | 买家支付 | `/buyer/payments` | 空态 / 错误态 / 加载态 | 支付方式、对账、退款状态 | 异常可恢复，避免白屏与重复提交 | P1 | douyin-research | PLANNED |
| UI-0083 | buyer | 买家支付 | `/buyer/payments` | 角色可见性与越权拒绝 | 支付方式、对账、退款状态 | 每个角色只看到可执行动作，服务端二次校验 | P1 | douyin-research | PLANNED |
| UI-0084 | buyer | 买家支付 | `/buyer/payments` | 表单校验 / 幂等 / 草稿 | 支付方式、对账、退款状态 | 减少流失与重复数据，提交可重试 | P1 | douyin-research | PLANNED |
| UI-0085 | buyer | 买家支付 | `/buyer/payments` | 移动端 / 键盘 / aria | 支付方式、对账、退款状态 | 390px 可用，键盘可达，读屏可理解 | P1 | douyin-research | PLANNED |
| UI-0086 | buyer | 买家支付 | `/buyer/payments` | 列表筛选 / 排序 / 分页 | 支付方式、对账、退款状态 | 从海量供给中快速定位，保留筛选状态 | P1 | douyin-research | PLANNED |
| UI-0087 | buyer | 买家支付 | `/buyer/payments` | 详情与业务上下文串联 | 支付方式、对账、退款状态 | 从详情直达报价/下单/文件/问题/售后 | P0 | douyin-research | PLANNED |
| UI-0088 | buyer | 买家支付 | `/buyer/payments` | 状态机 / 审计 / 回滚 | 支付方式、对账、退款状态 | 状态流转可解释、可追溯、可恢复 | P1 | douyin-research | PLANNED |
| UI-0089 | buyer | 买家支付 | `/buyer/payments` | 埋点 / 漏斗 / 指标 | 支付方式、对账、退款状态 | 每个关键动作可计量，支持盈利分析 | P2 | douyin-research | PLANNED |
| UI-0090 | buyer | 买家支付 | `/buyer/payments` | API / 文件 / 通知闭环 | 支付方式、对账、退款状态 | 跨端、跨角色、跨系统的数据一致交付 | P2 | douyin-research | PLANNED |
| UI-0091 | buyer | 售后 RMA | `/buyer/after-sales` | 首屏价值主张与主 CTA | 退货、换货、责任与退款 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | market-research | PLANNED |
| UI-0092 | buyer | 售后 RMA | `/buyer/after-sales` | 空态 / 错误态 / 加载态 | 退货、换货、责任与退款 | 异常可恢复，避免白屏与重复提交 | P1 | market-research | PLANNED |
| UI-0093 | buyer | 售后 RMA | `/buyer/after-sales` | 角色可见性与越权拒绝 | 退货、换货、责任与退款 | 每个角色只看到可执行动作，服务端二次校验 | P1 | market-research | PLANNED |
| UI-0094 | buyer | 售后 RMA | `/buyer/after-sales` | 表单校验 / 幂等 / 草稿 | 退货、换货、责任与退款 | 减少流失与重复数据，提交可重试 | P1 | market-research | PLANNED |
| UI-0095 | buyer | 售后 RMA | `/buyer/after-sales` | 移动端 / 键盘 / aria | 退货、换货、责任与退款 | 390px 可用，键盘可达，读屏可理解 | P1 | market-research | PLANNED |
| UI-0096 | buyer | 售后 RMA | `/buyer/after-sales` | 列表筛选 / 排序 / 分页 | 退货、换货、责任与退款 | 从海量供给中快速定位，保留筛选状态 | P1 | market-research | PLANNED |
| UI-0097 | buyer | 售后 RMA | `/buyer/after-sales` | 详情与业务上下文串联 | 退货、换货、责任与退款 | 从详情直达报价/下单/文件/问题/售后 | P0 | market-research | PLANNED |
| UI-0098 | buyer | 售后 RMA | `/buyer/after-sales` | 状态机 / 审计 / 回滚 | 退货、换货、责任与退款 | 状态流转可解释、可追溯、可恢复 | P1 | market-research | PLANNED |
| UI-0099 | buyer | 售后 RMA | `/buyer/after-sales` | 埋点 / 漏斗 / 指标 | 退货、换货、责任与退款 | 每个关键动作可计量，支持盈利分析 | P2 | market-research | PLANNED |
| UI-0100 | buyer | 售后 RMA | `/buyer/after-sales` | API / 文件 / 通知闭环 | 退货、换货、责任与退款 | 跨端、跨角色、跨系统的数据一致交付 | P2 | market-research | PLANNED |
| UI-0101 | seller | 卖家工作台 | `/seller` | 首屏价值主张与主 CTA | 待办、商机、库存与收益 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | merchant-enterprise-research | PLANNED |
| UI-0102 | seller | 卖家工作台 | `/seller` | 空态 / 错误态 / 加载态 | 待办、商机、库存与收益 | 异常可恢复，避免白屏与重复提交 | P1 | merchant-enterprise-research | PLANNED |
| UI-0103 | seller | 卖家工作台 | `/seller` | 角色可见性与越权拒绝 | 待办、商机、库存与收益 | 每个角色只看到可执行动作，服务端二次校验 | P1 | merchant-enterprise-research | PLANNED |
| UI-0104 | seller | 卖家工作台 | `/seller` | 表单校验 / 幂等 / 草稿 | 待办、商机、库存与收益 | 减少流失与重复数据，提交可重试 | P1 | merchant-enterprise-research | PLANNED |
| UI-0105 | seller | 卖家工作台 | `/seller` | 移动端 / 键盘 / aria | 待办、商机、库存与收益 | 390px 可用，键盘可达，读屏可理解 | P1 | merchant-enterprise-research | PLANNED |
| UI-0106 | seller | 卖家工作台 | `/seller` | 列表筛选 / 排序 / 分页 | 待办、商机、库存与收益 | 从海量供给中快速定位，保留筛选状态 | P1 | merchant-enterprise-research | PLANNED |
| UI-0107 | seller | 卖家工作台 | `/seller` | 详情与业务上下文串联 | 待办、商机、库存与收益 | 从详情直达报价/下单/文件/问题/售后 | P0 | merchant-enterprise-research | PLANNED |
| UI-0108 | seller | 卖家工作台 | `/seller` | 状态机 / 审计 / 回滚 | 待办、商机、库存与收益 | 状态流转可解释、可追溯、可恢复 | P1 | merchant-enterprise-research | PLANNED |
| UI-0109 | seller | 卖家工作台 | `/seller` | 埋点 / 漏斗 / 指标 | 待办、商机、库存与收益 | 每个关键动作可计量，支持盈利分析 | P2 | merchant-enterprise-research | PLANNED |
| UI-0110 | seller | 卖家工作台 | `/seller` | API / 文件 / 通知闭环 | 待办、商机、库存与收益 | 跨端、跨角色、跨系统的数据一致交付 | P2 | merchant-enterprise-research | PLANNED |
| UI-0111 | seller | 提报物料 | `/seller/listings/new` | 首屏价值主张与主 CTA | 物料、规格书、价格、库存、媒体 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | tiering-dev | PLANNED |
| UI-0112 | seller | 提报物料 | `/seller/listings/new` | 空态 / 错误态 / 加载态 | 物料、规格书、价格、库存、媒体 | 异常可恢复，避免白屏与重复提交 | P1 | tiering-dev | PLANNED |
| UI-0113 | seller | 提报物料 | `/seller/listings/new` | 角色可见性与越权拒绝 | 物料、规格书、价格、库存、媒体 | 每个角色只看到可执行动作，服务端二次校验 | P1 | tiering-dev | PLANNED |
| UI-0114 | seller | 提报物料 | `/seller/listings/new` | 表单校验 / 幂等 / 草稿 | 物料、规格书、价格、库存、媒体 | 减少流失与重复数据，提交可重试 | P1 | tiering-dev | PLANNED |
| UI-0115 | seller | 提报物料 | `/seller/listings/new` | 移动端 / 键盘 / aria | 物料、规格书、价格、库存、媒体 | 390px 可用，键盘可达，读屏可理解 | P1 | tiering-dev | PLANNED |
| UI-0116 | seller | 提报物料 | `/seller/listings/new` | 列表筛选 / 排序 / 分页 | 物料、规格书、价格、库存、媒体 | 从海量供给中快速定位，保留筛选状态 | P1 | tiering-dev | PLANNED |
| UI-0117 | seller | 提报物料 | `/seller/listings/new` | 详情与业务上下文串联 | 物料、规格书、价格、库存、媒体 | 从详情直达报价/下单/文件/问题/售后 | P0 | tiering-dev | PLANNED |
| UI-0118 | seller | 提报物料 | `/seller/listings/new` | 状态机 / 审计 / 回滚 | 物料、规格书、价格、库存、媒体 | 状态流转可解释、可追溯、可恢复 | P1 | tiering-dev | PLANNED |
| UI-0119 | seller | 提报物料 | `/seller/listings/new` | 埋点 / 漏斗 / 指标 | 物料、规格书、价格、库存、媒体 | 每个关键动作可计量，支持盈利分析 | P2 | tiering-dev | PLANNED |
| UI-0120 | seller | 提报物料 | `/seller/listings/new` | API / 文件 / 通知闭环 | 物料、规格书、价格、库存、媒体 | 跨端、跨角色、跨系统的数据一致交付 | P2 | tiering-dev | PLANNED |
| UI-0121 | seller | 我的提报 | `/seller/listings` | 首屏价值主张与主 CTA | 草稿/审核/上架/驳回全状态 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | aftersales-dev | PLANNED |
| UI-0122 | seller | 我的提报 | `/seller/listings` | 空态 / 错误态 / 加载态 | 草稿/审核/上架/驳回全状态 | 异常可恢复，避免白屏与重复提交 | P1 | aftersales-dev | PLANNED |
| UI-0123 | seller | 我的提报 | `/seller/listings` | 角色可见性与越权拒绝 | 草稿/审核/上架/驳回全状态 | 每个角色只看到可执行动作，服务端二次校验 | P1 | aftersales-dev | PLANNED |
| UI-0124 | seller | 我的提报 | `/seller/listings` | 表单校验 / 幂等 / 草稿 | 草稿/审核/上架/驳回全状态 | 减少流失与重复数据，提交可重试 | P1 | aftersales-dev | PLANNED |
| UI-0125 | seller | 我的提报 | `/seller/listings` | 移动端 / 键盘 / aria | 草稿/审核/上架/驳回全状态 | 390px 可用，键盘可达，读屏可理解 | P1 | aftersales-dev | PLANNED |
| UI-0126 | seller | 我的提报 | `/seller/listings` | 列表筛选 / 排序 / 分页 | 草稿/审核/上架/驳回全状态 | 从海量供给中快速定位，保留筛选状态 | P1 | aftersales-dev | PLANNED |
| UI-0127 | seller | 我的提报 | `/seller/listings` | 详情与业务上下文串联 | 草稿/审核/上架/驳回全状态 | 从详情直达报价/下单/文件/问题/售后 | P0 | aftersales-dev | PLANNED |
| UI-0128 | seller | 我的提报 | `/seller/listings` | 状态机 / 审计 / 回滚 | 草稿/审核/上架/驳回全状态 | 状态流转可解释、可追溯、可恢复 | P1 | aftersales-dev | PLANNED |
| UI-0129 | seller | 我的提报 | `/seller/listings` | 埋点 / 漏斗 / 指标 | 草稿/审核/上架/驳回全状态 | 每个关键动作可计量，支持盈利分析 | P2 | aftersales-dev | PLANNED |
| UI-0130 | seller | 我的提报 | `/seller/listings` | API / 文件 / 通知闭环 | 草稿/审核/上架/驳回全状态 | 跨端、跨角色、跨系统的数据一致交付 | P2 | aftersales-dev | PLANNED |
| UI-0131 | seller | 物料图片 | `/seller/images` | 首屏价值主张与主 CTA | 主图、详情图、视频与规格书 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | merchant-enterprise-research | PLANNED |
| UI-0132 | seller | 物料图片 | `/seller/images` | 空态 / 错误态 / 加载态 | 主图、详情图、视频与规格书 | 异常可恢复，避免白屏与重复提交 | P1 | merchant-enterprise-research | PLANNED |
| UI-0133 | seller | 物料图片 | `/seller/images` | 角色可见性与越权拒绝 | 主图、详情图、视频与规格书 | 每个角色只看到可执行动作，服务端二次校验 | P1 | merchant-enterprise-research | PLANNED |
| UI-0134 | seller | 物料图片 | `/seller/images` | 表单校验 / 幂等 / 草稿 | 主图、详情图、视频与规格书 | 减少流失与重复数据，提交可重试 | P1 | merchant-enterprise-research | PLANNED |
| UI-0135 | seller | 物料图片 | `/seller/images` | 移动端 / 键盘 / aria | 主图、详情图、视频与规格书 | 390px 可用，键盘可达，读屏可理解 | P1 | merchant-enterprise-research | PLANNED |
| UI-0136 | seller | 物料图片 | `/seller/images` | 列表筛选 / 排序 / 分页 | 主图、详情图、视频与规格书 | 从海量供给中快速定位，保留筛选状态 | P1 | merchant-enterprise-research | PLANNED |
| UI-0137 | seller | 物料图片 | `/seller/images` | 详情与业务上下文串联 | 主图、详情图、视频与规格书 | 从详情直达报价/下单/文件/问题/售后 | P0 | merchant-enterprise-research | PLANNED |
| UI-0138 | seller | 物料图片 | `/seller/images` | 状态机 / 审计 / 回滚 | 主图、详情图、视频与规格书 | 状态流转可解释、可追溯、可恢复 | P1 | merchant-enterprise-research | PLANNED |
| UI-0139 | seller | 物料图片 | `/seller/images` | 埋点 / 漏斗 / 指标 | 主图、详情图、视频与规格书 | 每个关键动作可计量，支持盈利分析 | P2 | merchant-enterprise-research | PLANNED |
| UI-0140 | seller | 物料图片 | `/seller/images` | API / 文件 / 通知闭环 | 主图、详情图、视频与规格书 | 跨端、跨角色、跨系统的数据一致交付 | P2 | merchant-enterprise-research | PLANNED |
| UI-0141 | seller | 商家认证 | `/seller/kyc` | 首屏价值主张与主 CTA | 企业/KYC/资质与审核反馈 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | tiering-dev | PLANNED |
| UI-0142 | seller | 商家认证 | `/seller/kyc` | 空态 / 错误态 / 加载态 | 企业/KYC/资质与审核反馈 | 异常可恢复，避免白屏与重复提交 | P1 | tiering-dev | PLANNED |
| UI-0143 | seller | 商家认证 | `/seller/kyc` | 角色可见性与越权拒绝 | 企业/KYC/资质与审核反馈 | 每个角色只看到可执行动作，服务端二次校验 | P1 | tiering-dev | PLANNED |
| UI-0144 | seller | 商家认证 | `/seller/kyc` | 表单校验 / 幂等 / 草稿 | 企业/KYC/资质与审核反馈 | 减少流失与重复数据，提交可重试 | P1 | tiering-dev | PLANNED |
| UI-0145 | seller | 商家认证 | `/seller/kyc` | 移动端 / 键盘 / aria | 企业/KYC/资质与审核反馈 | 390px 可用，键盘可达，读屏可理解 | P1 | tiering-dev | PLANNED |
| UI-0146 | seller | 商家认证 | `/seller/kyc` | 列表筛选 / 排序 / 分页 | 企业/KYC/资质与审核反馈 | 从海量供给中快速定位，保留筛选状态 | P1 | tiering-dev | PLANNED |
| UI-0147 | seller | 商家认证 | `/seller/kyc` | 详情与业务上下文串联 | 企业/KYC/资质与审核反馈 | 从详情直达报价/下单/文件/问题/售后 | P0 | tiering-dev | PLANNED |
| UI-0148 | seller | 商家认证 | `/seller/kyc` | 状态机 / 审计 / 回滚 | 企业/KYC/资质与审核反馈 | 状态流转可解释、可追溯、可恢复 | P1 | tiering-dev | PLANNED |
| UI-0149 | seller | 商家认证 | `/seller/kyc` | 埋点 / 漏斗 / 指标 | 企业/KYC/资质与审核反馈 | 每个关键动作可计量，支持盈利分析 | P2 | tiering-dev | PLANNED |
| UI-0150 | seller | 商家认证 | `/seller/kyc` | API / 文件 / 通知闭环 | 企业/KYC/资质与审核反馈 | 跨端、跨角色、跨系统的数据一致交付 | P2 | tiering-dev | PLANNED |
| UI-0151 | seller | 卖家订单 | `/seller/orders` | 首屏价值主张与主 CTA | 接单、发货、售后与对账 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | aftersales-dev | PLANNED |
| UI-0152 | seller | 卖家订单 | `/seller/orders` | 空态 / 错误态 / 加载态 | 接单、发货、售后与对账 | 异常可恢复，避免白屏与重复提交 | P1 | aftersales-dev | PLANNED |
| UI-0153 | seller | 卖家订单 | `/seller/orders` | 角色可见性与越权拒绝 | 接单、发货、售后与对账 | 每个角色只看到可执行动作，服务端二次校验 | P1 | aftersales-dev | PLANNED |
| UI-0154 | seller | 卖家订单 | `/seller/orders` | 表单校验 / 幂等 / 草稿 | 接单、发货、售后与对账 | 减少流失与重复数据，提交可重试 | P1 | aftersales-dev | PLANNED |
| UI-0155 | seller | 卖家订单 | `/seller/orders` | 移动端 / 键盘 / aria | 接单、发货、售后与对账 | 390px 可用，键盘可达，读屏可理解 | P1 | aftersales-dev | PLANNED |
| UI-0156 | seller | 卖家订单 | `/seller/orders` | 列表筛选 / 排序 / 分页 | 接单、发货、售后与对账 | 从海量供给中快速定位，保留筛选状态 | P1 | aftersales-dev | PLANNED |
| UI-0157 | seller | 卖家订单 | `/seller/orders` | 详情与业务上下文串联 | 接单、发货、售后与对账 | 从详情直达报价/下单/文件/问题/售后 | P0 | aftersales-dev | PLANNED |
| UI-0158 | seller | 卖家订单 | `/seller/orders` | 状态机 / 审计 / 回滚 | 接单、发货、售后与对账 | 状态流转可解释、可追溯、可恢复 | P1 | aftersales-dev | PLANNED |
| UI-0159 | seller | 卖家订单 | `/seller/orders` | 埋点 / 漏斗 / 指标 | 接单、发货、售后与对账 | 每个关键动作可计量，支持盈利分析 | P2 | aftersales-dev | PLANNED |
| UI-0160 | seller | 卖家订单 | `/seller/orders` | API / 文件 / 通知闭环 | 接单、发货、售后与对账 | 跨端、跨角色、跨系统的数据一致交付 | P2 | aftersales-dev | PLANNED |
| UI-0161 | seller | 卖家结算 | `/seller/settlements` | 首屏价值主张与主 CTA | 结算单、佣金、服务费、回款 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | merchant-enterprise-research | PLANNED |
| UI-0162 | seller | 卖家结算 | `/seller/settlements` | 空态 / 错误态 / 加载态 | 结算单、佣金、服务费、回款 | 异常可恢复，避免白屏与重复提交 | P1 | merchant-enterprise-research | PLANNED |
| UI-0163 | seller | 卖家结算 | `/seller/settlements` | 角色可见性与越权拒绝 | 结算单、佣金、服务费、回款 | 每个角色只看到可执行动作，服务端二次校验 | P1 | merchant-enterprise-research | PLANNED |
| UI-0164 | seller | 卖家结算 | `/seller/settlements` | 表单校验 / 幂等 / 草稿 | 结算单、佣金、服务费、回款 | 减少流失与重复数据，提交可重试 | P1 | merchant-enterprise-research | PLANNED |
| UI-0165 | seller | 卖家结算 | `/seller/settlements` | 移动端 / 键盘 / aria | 结算单、佣金、服务费、回款 | 390px 可用，键盘可达，读屏可理解 | P1 | merchant-enterprise-research | PLANNED |
| UI-0166 | seller | 卖家结算 | `/seller/settlements` | 列表筛选 / 排序 / 分页 | 结算单、佣金、服务费、回款 | 从海量供给中快速定位，保留筛选状态 | P1 | merchant-enterprise-research | PLANNED |
| UI-0167 | seller | 卖家结算 | `/seller/settlements` | 详情与业务上下文串联 | 结算单、佣金、服务费、回款 | 从详情直达报价/下单/文件/问题/售后 | P0 | merchant-enterprise-research | PLANNED |
| UI-0168 | seller | 卖家结算 | `/seller/settlements` | 状态机 / 审计 / 回滚 | 结算单、佣金、服务费、回款 | 状态流转可解释、可追溯、可恢复 | P1 | merchant-enterprise-research | PLANNED |
| UI-0169 | seller | 卖家结算 | `/seller/settlements` | 埋点 / 漏斗 / 指标 | 结算单、佣金、服务费、回款 | 每个关键动作可计量，支持盈利分析 | P2 | merchant-enterprise-research | PLANNED |
| UI-0170 | seller | 卖家结算 | `/seller/settlements` | API / 文件 / 通知闭环 | 结算单、佣金、服务费、回款 | 跨端、跨角色、跨系统的数据一致交付 | P2 | merchant-enterprise-research | PLANNED |
| UI-0171 | seller | 收益与佣金 | `/finance?as=seller` | 首屏价值主张与主 CTA | 预计净收入、费率、结算周期 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | tiering-dev | PLANNED |
| UI-0172 | seller | 收益与佣金 | `/finance?as=seller` | 空态 / 错误态 / 加载态 | 预计净收入、费率、结算周期 | 异常可恢复，避免白屏与重复提交 | P1 | tiering-dev | PLANNED |
| UI-0173 | seller | 收益与佣金 | `/finance?as=seller` | 角色可见性与越权拒绝 | 预计净收入、费率、结算周期 | 每个角色只看到可执行动作，服务端二次校验 | P1 | tiering-dev | PLANNED |
| UI-0174 | seller | 收益与佣金 | `/finance?as=seller` | 表单校验 / 幂等 / 草稿 | 预计净收入、费率、结算周期 | 减少流失与重复数据，提交可重试 | P1 | tiering-dev | PLANNED |
| UI-0175 | seller | 收益与佣金 | `/finance?as=seller` | 移动端 / 键盘 / aria | 预计净收入、费率、结算周期 | 390px 可用，键盘可达，读屏可理解 | P1 | tiering-dev | PLANNED |
| UI-0176 | seller | 收益与佣金 | `/finance?as=seller` | 列表筛选 / 排序 / 分页 | 预计净收入、费率、结算周期 | 从海量供给中快速定位，保留筛选状态 | P1 | tiering-dev | PLANNED |
| UI-0177 | seller | 收益与佣金 | `/finance?as=seller` | 详情与业务上下文串联 | 预计净收入、费率、结算周期 | 从详情直达报价/下单/文件/问题/售后 | P0 | tiering-dev | PLANNED |
| UI-0178 | seller | 收益与佣金 | `/finance?as=seller` | 状态机 / 审计 / 回滚 | 预计净收入、费率、结算周期 | 状态流转可解释、可追溯、可恢复 | P1 | tiering-dev | PLANNED |
| UI-0179 | seller | 收益与佣金 | `/finance?as=seller` | 埋点 / 漏斗 / 指标 | 预计净收入、费率、结算周期 | 每个关键动作可计量，支持盈利分析 | P2 | tiering-dev | PLANNED |
| UI-0180 | seller | 收益与佣金 | `/finance?as=seller` | API / 文件 / 通知闭环 | 预计净收入、费率、结算周期 | 跨端、跨角色、跨系统的数据一致交付 | P2 | tiering-dev | PLANNED |
| UI-0181 | seller | 买家沟通 | `/messages` | 首屏价值主张与主 CTA | 询价、订单、售后会话 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | aftersales-dev | PLANNED |
| UI-0182 | seller | 买家沟通 | `/messages` | 空态 / 错误态 / 加载态 | 询价、订单、售后会话 | 异常可恢复，避免白屏与重复提交 | P1 | aftersales-dev | PLANNED |
| UI-0183 | seller | 买家沟通 | `/messages` | 角色可见性与越权拒绝 | 询价、订单、售后会话 | 每个角色只看到可执行动作，服务端二次校验 | P1 | aftersales-dev | PLANNED |
| UI-0184 | seller | 买家沟通 | `/messages` | 表单校验 / 幂等 / 草稿 | 询价、订单、售后会话 | 减少流失与重复数据，提交可重试 | P1 | aftersales-dev | PLANNED |
| UI-0185 | seller | 买家沟通 | `/messages` | 移动端 / 键盘 / aria | 询价、订单、售后会话 | 390px 可用，键盘可达，读屏可理解 | P1 | aftersales-dev | PLANNED |
| UI-0186 | seller | 买家沟通 | `/messages` | 列表筛选 / 排序 / 分页 | 询价、订单、售后会话 | 从海量供给中快速定位，保留筛选状态 | P1 | aftersales-dev | PLANNED |
| UI-0187 | seller | 买家沟通 | `/messages` | 详情与业务上下文串联 | 询价、订单、售后会话 | 从详情直达报价/下单/文件/问题/售后 | P0 | aftersales-dev | PLANNED |
| UI-0188 | seller | 买家沟通 | `/messages` | 状态机 / 审计 / 回滚 | 询价、订单、售后会话 | 状态流转可解释、可追溯、可恢复 | P1 | aftersales-dev | PLANNED |
| UI-0189 | seller | 买家沟通 | `/messages` | 埋点 / 漏斗 / 指标 | 询价、订单、售后会话 | 每个关键动作可计量，支持盈利分析 | P2 | aftersales-dev | PLANNED |
| UI-0190 | seller | 买家沟通 | `/messages` | API / 文件 / 通知闭环 | 询价、订单、售后会话 | 跨端、跨角色、跨系统的数据一致交付 | P2 | aftersales-dev | PLANNED |
| UI-0191 | seller | 商家店铺 | `/shop/{slug}` | 首屏价值主张与主 CTA | 店铺装修、评分、商品与信任 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | merchant-enterprise-research | PLANNED |
| UI-0192 | seller | 商家店铺 | `/shop/{slug}` | 空态 / 错误态 / 加载态 | 店铺装修、评分、商品与信任 | 异常可恢复，避免白屏与重复提交 | P1 | merchant-enterprise-research | PLANNED |
| UI-0193 | seller | 商家店铺 | `/shop/{slug}` | 角色可见性与越权拒绝 | 店铺装修、评分、商品与信任 | 每个角色只看到可执行动作，服务端二次校验 | P1 | merchant-enterprise-research | PLANNED |
| UI-0194 | seller | 商家店铺 | `/shop/{slug}` | 表单校验 / 幂等 / 草稿 | 店铺装修、评分、商品与信任 | 减少流失与重复数据，提交可重试 | P1 | merchant-enterprise-research | PLANNED |
| UI-0195 | seller | 商家店铺 | `/shop/{slug}` | 移动端 / 键盘 / aria | 店铺装修、评分、商品与信任 | 390px 可用，键盘可达，读屏可理解 | P1 | merchant-enterprise-research | PLANNED |
| UI-0196 | seller | 商家店铺 | `/shop/{slug}` | 列表筛选 / 排序 / 分页 | 店铺装修、评分、商品与信任 | 从海量供给中快速定位，保留筛选状态 | P1 | merchant-enterprise-research | PLANNED |
| UI-0197 | seller | 商家店铺 | `/shop/{slug}` | 详情与业务上下文串联 | 店铺装修、评分、商品与信任 | 从详情直达报价/下单/文件/问题/售后 | P0 | merchant-enterprise-research | PLANNED |
| UI-0198 | seller | 商家店铺 | `/shop/{slug}` | 状态机 / 审计 / 回滚 | 店铺装修、评分、商品与信任 | 状态流转可解释、可追溯、可恢复 | P1 | merchant-enterprise-research | PLANNED |
| UI-0199 | seller | 商家店铺 | `/shop/{slug}` | 埋点 / 漏斗 / 指标 | 店铺装修、评分、商品与信任 | 每个关键动作可计量，支持盈利分析 | P2 | merchant-enterprise-research | PLANNED |
| UI-0200 | seller | 商家店铺 | `/shop/{slug}` | API / 文件 / 通知闭环 | 店铺装修、评分、商品与信任 | 跨端、跨角色、跨系统的数据一致交付 | P2 | merchant-enterprise-research | PLANNED |
| UI-0201 | enterprise | 企业采购门户 | `/enterprise` | 首屏价值主张与主 CTA | 企业需求、预算、审批与采购台 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | supplier-dev | PLANNED |
| UI-0202 | enterprise | 企业采购门户 | `/enterprise` | 空态 / 错误态 / 加载态 | 企业需求、预算、审批与采购台 | 异常可恢复，避免白屏与重复提交 | P1 | supplier-dev | PLANNED |
| UI-0203 | enterprise | 企业采购门户 | `/enterprise` | 角色可见性与越权拒绝 | 企业需求、预算、审批与采购台 | 每个角色只看到可执行动作，服务端二次校验 | P1 | supplier-dev | PLANNED |
| UI-0204 | enterprise | 企业采购门户 | `/enterprise` | 表单校验 / 幂等 / 草稿 | 企业需求、预算、审批与采购台 | 减少流失与重复数据，提交可重试 | P1 | supplier-dev | PLANNED |
| UI-0205 | enterprise | 企业采购门户 | `/enterprise` | 移动端 / 键盘 / aria | 企业需求、预算、审批与采购台 | 390px 可用，键盘可达，读屏可理解 | P1 | supplier-dev | PLANNED |
| UI-0206 | enterprise | 企业采购门户 | `/enterprise` | 列表筛选 / 排序 / 分页 | 企业需求、预算、审批与采购台 | 从海量供给中快速定位，保留筛选状态 | P1 | supplier-dev | PLANNED |
| UI-0207 | enterprise | 企业采购门户 | `/enterprise` | 详情与业务上下文串联 | 企业需求、预算、审批与采购台 | 从详情直达报价/下单/文件/问题/售后 | P0 | supplier-dev | PLANNED |
| UI-0208 | enterprise | 企业采购门户 | `/enterprise` | 状态机 / 审计 / 回滚 | 企业需求、预算、审批与采购台 | 状态流转可解释、可追溯、可恢复 | P1 | supplier-dev | PLANNED |
| UI-0209 | enterprise | 企业采购门户 | `/enterprise` | 埋点 / 漏斗 / 指标 | 企业需求、预算、审批与采购台 | 每个关键动作可计量，支持盈利分析 | P2 | supplier-dev | PLANNED |
| UI-0210 | enterprise | 企业采购门户 | `/enterprise` | API / 文件 / 通知闭环 | 企业需求、预算、审批与采购台 | 跨端、跨角色、跨系统的数据一致交付 | P2 | supplier-dev | PLANNED |
| UI-0211 | enterprise | 企业名录 | `/enterprises` | 首屏价值主张与主 CTA | 企业搜索、资质、行业与规模 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | rfq-dev | PLANNED |
| UI-0212 | enterprise | 企业名录 | `/enterprises` | 空态 / 错误态 / 加载态 | 企业搜索、资质、行业与规模 | 异常可恢复，避免白屏与重复提交 | P1 | rfq-dev | PLANNED |
| UI-0213 | enterprise | 企业名录 | `/enterprises` | 角色可见性与越权拒绝 | 企业搜索、资质、行业与规模 | 每个角色只看到可执行动作，服务端二次校验 | P1 | rfq-dev | PLANNED |
| UI-0214 | enterprise | 企业名录 | `/enterprises` | 表单校验 / 幂等 / 草稿 | 企业搜索、资质、行业与规模 | 减少流失与重复数据，提交可重试 | P1 | rfq-dev | PLANNED |
| UI-0215 | enterprise | 企业名录 | `/enterprises` | 移动端 / 键盘 / aria | 企业搜索、资质、行业与规模 | 390px 可用，键盘可达，读屏可理解 | P1 | rfq-dev | PLANNED |
| UI-0216 | enterprise | 企业名录 | `/enterprises` | 列表筛选 / 排序 / 分页 | 企业搜索、资质、行业与规模 | 从海量供给中快速定位，保留筛选状态 | P1 | rfq-dev | PLANNED |
| UI-0217 | enterprise | 企业名录 | `/enterprises` | 详情与业务上下文串联 | 企业搜索、资质、行业与规模 | 从详情直达报价/下单/文件/问题/售后 | P0 | rfq-dev | PLANNED |
| UI-0218 | enterprise | 企业名录 | `/enterprises` | 状态机 / 审计 / 回滚 | 企业搜索、资质、行业与规模 | 状态流转可解释、可追溯、可恢复 | P1 | rfq-dev | PLANNED |
| UI-0219 | enterprise | 企业名录 | `/enterprises` | 埋点 / 漏斗 / 指标 | 企业搜索、资质、行业与规模 | 每个关键动作可计量，支持盈利分析 | P2 | rfq-dev | PLANNED |
| UI-0220 | enterprise | 企业名录 | `/enterprises` | API / 文件 / 通知闭环 | 企业搜索、资质、行业与规模 | 跨端、跨角色、跨系统的数据一致交付 | P2 | rfq-dev | PLANNED |
| UI-0221 | enterprise | 企业详情 | `/enterprises/{id}` | 首屏价值主张与主 CTA | 企业画像、信用、合作记录 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | credit-dev | PLANNED |
| UI-0222 | enterprise | 企业详情 | `/enterprises/{id}` | 空态 / 错误态 / 加载态 | 企业画像、信用、合作记录 | 异常可恢复，避免白屏与重复提交 | P1 | credit-dev | PLANNED |
| UI-0223 | enterprise | 企业详情 | `/enterprises/{id}` | 角色可见性与越权拒绝 | 企业画像、信用、合作记录 | 每个角色只看到可执行动作，服务端二次校验 | P1 | credit-dev | PLANNED |
| UI-0224 | enterprise | 企业详情 | `/enterprises/{id}` | 表单校验 / 幂等 / 草稿 | 企业画像、信用、合作记录 | 减少流失与重复数据，提交可重试 | P1 | credit-dev | PLANNED |
| UI-0225 | enterprise | 企业详情 | `/enterprises/{id}` | 移动端 / 键盘 / aria | 企业画像、信用、合作记录 | 390px 可用，键盘可达，读屏可理解 | P1 | credit-dev | PLANNED |
| UI-0226 | enterprise | 企业详情 | `/enterprises/{id}` | 列表筛选 / 排序 / 分页 | 企业画像、信用、合作记录 | 从海量供给中快速定位，保留筛选状态 | P1 | credit-dev | PLANNED |
| UI-0227 | enterprise | 企业详情 | `/enterprises/{id}` | 详情与业务上下文串联 | 企业画像、信用、合作记录 | 从详情直达报价/下单/文件/问题/售后 | P0 | credit-dev | PLANNED |
| UI-0228 | enterprise | 企业详情 | `/enterprises/{id}` | 状态机 / 审计 / 回滚 | 企业画像、信用、合作记录 | 状态流转可解释、可追溯、可恢复 | P1 | credit-dev | PLANNED |
| UI-0229 | enterprise | 企业详情 | `/enterprises/{id}` | 埋点 / 漏斗 / 指标 | 企业画像、信用、合作记录 | 每个关键动作可计量，支持盈利分析 | P2 | credit-dev | PLANNED |
| UI-0230 | enterprise | 企业详情 | `/enterprises/{id}` | API / 文件 / 通知闭环 | 企业画像、信用、合作记录 | 跨端、跨角色、跨系统的数据一致交付 | P2 | credit-dev | PLANNED |
| UI-0231 | enterprise | 企业物料 | `/enterprise/materials` | 首屏价值主张与主 CTA | 企业专属物料、协议价、替代料 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | supplier-dev | PLANNED |
| UI-0232 | enterprise | 企业物料 | `/enterprise/materials` | 空态 / 错误态 / 加载态 | 企业专属物料、协议价、替代料 | 异常可恢复，避免白屏与重复提交 | P1 | supplier-dev | PLANNED |
| UI-0233 | enterprise | 企业物料 | `/enterprise/materials` | 角色可见性与越权拒绝 | 企业专属物料、协议价、替代料 | 每个角色只看到可执行动作，服务端二次校验 | P1 | supplier-dev | PLANNED |
| UI-0234 | enterprise | 企业物料 | `/enterprise/materials` | 表单校验 / 幂等 / 草稿 | 企业专属物料、协议价、替代料 | 减少流失与重复数据，提交可重试 | P1 | supplier-dev | PLANNED |
| UI-0235 | enterprise | 企业物料 | `/enterprise/materials` | 移动端 / 键盘 / aria | 企业专属物料、协议价、替代料 | 390px 可用，键盘可达，读屏可理解 | P1 | supplier-dev | PLANNED |
| UI-0236 | enterprise | 企业物料 | `/enterprise/materials` | 列表筛选 / 排序 / 分页 | 企业专属物料、协议价、替代料 | 从海量供给中快速定位，保留筛选状态 | P1 | supplier-dev | PLANNED |
| UI-0237 | enterprise | 企业物料 | `/enterprise/materials` | 详情与业务上下文串联 | 企业专属物料、协议价、替代料 | 从详情直达报价/下单/文件/问题/售后 | P0 | supplier-dev | PLANNED |
| UI-0238 | enterprise | 企业物料 | `/enterprise/materials` | 状态机 / 审计 / 回滚 | 企业专属物料、协议价、替代料 | 状态流转可解释、可追溯、可恢复 | P1 | supplier-dev | PLANNED |
| UI-0239 | enterprise | 企业物料 | `/enterprise/materials` | 埋点 / 漏斗 / 指标 | 企业专属物料、协议价、替代料 | 每个关键动作可计量，支持盈利分析 | P2 | supplier-dev | PLANNED |
| UI-0240 | enterprise | 企业物料 | `/enterprise/materials` | API / 文件 / 通知闭环 | 企业专属物料、协议价、替代料 | 跨端、跨角色、跨系统的数据一致交付 | P2 | supplier-dev | PLANNED |
| UI-0241 | enterprise | 供应链跟单 | `/enterprise/followup` | 首屏价值主张与主 CTA | 订单节点、异常与交付跟踪 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | rfq-dev | PLANNED |
| UI-0242 | enterprise | 供应链跟单 | `/enterprise/followup` | 空态 / 错误态 / 加载态 | 订单节点、异常与交付跟踪 | 异常可恢复，避免白屏与重复提交 | P1 | rfq-dev | PLANNED |
| UI-0243 | enterprise | 供应链跟单 | `/enterprise/followup` | 角色可见性与越权拒绝 | 订单节点、异常与交付跟踪 | 每个角色只看到可执行动作，服务端二次校验 | P1 | rfq-dev | PLANNED |
| UI-0244 | enterprise | 供应链跟单 | `/enterprise/followup` | 表单校验 / 幂等 / 草稿 | 订单节点、异常与交付跟踪 | 减少流失与重复数据，提交可重试 | P1 | rfq-dev | PLANNED |
| UI-0245 | enterprise | 供应链跟单 | `/enterprise/followup` | 移动端 / 键盘 / aria | 订单节点、异常与交付跟踪 | 390px 可用，键盘可达，读屏可理解 | P1 | rfq-dev | PLANNED |
| UI-0246 | enterprise | 供应链跟单 | `/enterprise/followup` | 列表筛选 / 排序 / 分页 | 订单节点、异常与交付跟踪 | 从海量供给中快速定位，保留筛选状态 | P1 | rfq-dev | PLANNED |
| UI-0247 | enterprise | 供应链跟单 | `/enterprise/followup` | 详情与业务上下文串联 | 订单节点、异常与交付跟踪 | 从详情直达报价/下单/文件/问题/售后 | P0 | rfq-dev | PLANNED |
| UI-0248 | enterprise | 供应链跟单 | `/enterprise/followup` | 状态机 / 审计 / 回滚 | 订单节点、异常与交付跟踪 | 状态流转可解释、可追溯、可恢复 | P1 | rfq-dev | PLANNED |
| UI-0249 | enterprise | 供应链跟单 | `/enterprise/followup` | 埋点 / 漏斗 / 指标 | 订单节点、异常与交付跟踪 | 每个关键动作可计量，支持盈利分析 | P2 | rfq-dev | PLANNED |
| UI-0250 | enterprise | 供应链跟单 | `/enterprise/followup` | API / 文件 / 通知闭环 | 订单节点、异常与交付跟踪 | 跨端、跨角色、跨系统的数据一致交付 | P2 | rfq-dev | PLANNED |
| UI-0251 | enterprise | 采购需求 | `/buyer/requirements` | 首屏价值主张与主 CTA | 需求发布、报价、审批与关闭 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | credit-dev | PLANNED |
| UI-0252 | enterprise | 采购需求 | `/buyer/requirements` | 空态 / 错误态 / 加载态 | 需求发布、报价、审批与关闭 | 异常可恢复，避免白屏与重复提交 | P1 | credit-dev | PLANNED |
| UI-0253 | enterprise | 采购需求 | `/buyer/requirements` | 角色可见性与越权拒绝 | 需求发布、报价、审批与关闭 | 每个角色只看到可执行动作，服务端二次校验 | P1 | credit-dev | PLANNED |
| UI-0254 | enterprise | 采购需求 | `/buyer/requirements` | 表单校验 / 幂等 / 草稿 | 需求发布、报价、审批与关闭 | 减少流失与重复数据，提交可重试 | P1 | credit-dev | PLANNED |
| UI-0255 | enterprise | 采购需求 | `/buyer/requirements` | 移动端 / 键盘 / aria | 需求发布、报价、审批与关闭 | 390px 可用，键盘可达，读屏可理解 | P1 | credit-dev | PLANNED |
| UI-0256 | enterprise | 采购需求 | `/buyer/requirements` | 列表筛选 / 排序 / 分页 | 需求发布、报价、审批与关闭 | 从海量供给中快速定位，保留筛选状态 | P1 | credit-dev | PLANNED |
| UI-0257 | enterprise | 采购需求 | `/buyer/requirements` | 详情与业务上下文串联 | 需求发布、报价、审批与关闭 | 从详情直达报价/下单/文件/问题/售后 | P0 | credit-dev | PLANNED |
| UI-0258 | enterprise | 采购需求 | `/buyer/requirements` | 状态机 / 审计 / 回滚 | 需求发布、报价、审批与关闭 | 状态流转可解释、可追溯、可恢复 | P1 | credit-dev | PLANNED |
| UI-0259 | enterprise | 采购需求 | `/buyer/requirements` | 埋点 / 漏斗 / 指标 | 需求发布、报价、审批与关闭 | 每个关键动作可计量，支持盈利分析 | P2 | credit-dev | PLANNED |
| UI-0260 | enterprise | 采购需求 | `/buyer/requirements` | API / 文件 / 通知闭环 | 需求发布、报价、审批与关闭 | 跨端、跨角色、跨系统的数据一致交付 | P2 | credit-dev | PLANNED |
| UI-0261 | enterprise | 合同 | `/buyer/contracts` | 首屏价值主张与主 CTA | 合同条款、签署、履约与归档 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | supplier-dev | PLANNED |
| UI-0262 | enterprise | 合同 | `/buyer/contracts` | 空态 / 错误态 / 加载态 | 合同条款、签署、履约与归档 | 异常可恢复，避免白屏与重复提交 | P1 | supplier-dev | PLANNED |
| UI-0263 | enterprise | 合同 | `/buyer/contracts` | 角色可见性与越权拒绝 | 合同条款、签署、履约与归档 | 每个角色只看到可执行动作，服务端二次校验 | P1 | supplier-dev | PLANNED |
| UI-0264 | enterprise | 合同 | `/buyer/contracts` | 表单校验 / 幂等 / 草稿 | 合同条款、签署、履约与归档 | 减少流失与重复数据，提交可重试 | P1 | supplier-dev | PLANNED |
| UI-0265 | enterprise | 合同 | `/buyer/contracts` | 移动端 / 键盘 / aria | 合同条款、签署、履约与归档 | 390px 可用，键盘可达，读屏可理解 | P1 | supplier-dev | PLANNED |
| UI-0266 | enterprise | 合同 | `/buyer/contracts` | 列表筛选 / 排序 / 分页 | 合同条款、签署、履约与归档 | 从海量供给中快速定位，保留筛选状态 | P1 | supplier-dev | PLANNED |
| UI-0267 | enterprise | 合同 | `/buyer/contracts` | 详情与业务上下文串联 | 合同条款、签署、履约与归档 | 从详情直达报价/下单/文件/问题/售后 | P0 | supplier-dev | PLANNED |
| UI-0268 | enterprise | 合同 | `/buyer/contracts` | 状态机 / 审计 / 回滚 | 合同条款、签署、履约与归档 | 状态流转可解释、可追溯、可恢复 | P1 | supplier-dev | PLANNED |
| UI-0269 | enterprise | 合同 | `/buyer/contracts` | 埋点 / 漏斗 / 指标 | 合同条款、签署、履约与归档 | 每个关键动作可计量，支持盈利分析 | P2 | supplier-dev | PLANNED |
| UI-0270 | enterprise | 合同 | `/buyer/contracts` | API / 文件 / 通知闭环 | 合同条款、签署、履约与归档 | 跨端、跨角色、跨系统的数据一致交付 | P2 | supplier-dev | PLANNED |
| UI-0271 | enterprise | 企业 RFQ | `/buyer/rfqs` | 首屏价值主张与主 CTA | 多供应商询价与比价 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | rfq-dev | PLANNED |
| UI-0272 | enterprise | 企业 RFQ | `/buyer/rfqs` | 空态 / 错误态 / 加载态 | 多供应商询价与比价 | 异常可恢复，避免白屏与重复提交 | P1 | rfq-dev | PLANNED |
| UI-0273 | enterprise | 企业 RFQ | `/buyer/rfqs` | 角色可见性与越权拒绝 | 多供应商询价与比价 | 每个角色只看到可执行动作，服务端二次校验 | P1 | rfq-dev | PLANNED |
| UI-0274 | enterprise | 企业 RFQ | `/buyer/rfqs` | 表单校验 / 幂等 / 草稿 | 多供应商询价与比价 | 减少流失与重复数据，提交可重试 | P1 | rfq-dev | PLANNED |
| UI-0275 | enterprise | 企业 RFQ | `/buyer/rfqs` | 移动端 / 键盘 / aria | 多供应商询价与比价 | 390px 可用，键盘可达，读屏可理解 | P1 | rfq-dev | PLANNED |
| UI-0276 | enterprise | 企业 RFQ | `/buyer/rfqs` | 列表筛选 / 排序 / 分页 | 多供应商询价与比价 | 从海量供给中快速定位，保留筛选状态 | P1 | rfq-dev | PLANNED |
| UI-0277 | enterprise | 企业 RFQ | `/buyer/rfqs` | 详情与业务上下文串联 | 多供应商询价与比价 | 从详情直达报价/下单/文件/问题/售后 | P0 | rfq-dev | PLANNED |
| UI-0278 | enterprise | 企业 RFQ | `/buyer/rfqs` | 状态机 / 审计 / 回滚 | 多供应商询价与比价 | 状态流转可解释、可追溯、可恢复 | P1 | rfq-dev | PLANNED |
| UI-0279 | enterprise | 企业 RFQ | `/buyer/rfqs` | 埋点 / 漏斗 / 指标 | 多供应商询价与比价 | 每个关键动作可计量，支持盈利分析 | P2 | rfq-dev | PLANNED |
| UI-0280 | enterprise | 企业 RFQ | `/buyer/rfqs` | API / 文件 / 通知闭环 | 多供应商询价与比价 | 跨端、跨角色、跨系统的数据一致交付 | P2 | rfq-dev | PLANNED |
| UI-0281 | enterprise | 项目物料 | `/projects` | 首屏价值主张与主 CTA | 项目 BOM、齐套与进度 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | credit-dev | PLANNED |
| UI-0282 | enterprise | 项目物料 | `/projects` | 空态 / 错误态 / 加载态 | 项目 BOM、齐套与进度 | 异常可恢复，避免白屏与重复提交 | P1 | credit-dev | PLANNED |
| UI-0283 | enterprise | 项目物料 | `/projects` | 角色可见性与越权拒绝 | 项目 BOM、齐套与进度 | 每个角色只看到可执行动作，服务端二次校验 | P1 | credit-dev | PLANNED |
| UI-0284 | enterprise | 项目物料 | `/projects` | 表单校验 / 幂等 / 草稿 | 项目 BOM、齐套与进度 | 减少流失与重复数据，提交可重试 | P1 | credit-dev | PLANNED |
| UI-0285 | enterprise | 项目物料 | `/projects` | 移动端 / 键盘 / aria | 项目 BOM、齐套与进度 | 390px 可用，键盘可达，读屏可理解 | P1 | credit-dev | PLANNED |
| UI-0286 | enterprise | 项目物料 | `/projects` | 列表筛选 / 排序 / 分页 | 项目 BOM、齐套与进度 | 从海量供给中快速定位，保留筛选状态 | P1 | credit-dev | PLANNED |
| UI-0287 | enterprise | 项目物料 | `/projects` | 详情与业务上下文串联 | 项目 BOM、齐套与进度 | 从详情直达报价/下单/文件/问题/售后 | P0 | credit-dev | PLANNED |
| UI-0288 | enterprise | 项目物料 | `/projects` | 状态机 / 审计 / 回滚 | 项目 BOM、齐套与进度 | 状态流转可解释、可追溯、可恢复 | P1 | credit-dev | PLANNED |
| UI-0289 | enterprise | 项目物料 | `/projects` | 埋点 / 漏斗 / 指标 | 项目 BOM、齐套与进度 | 每个关键动作可计量，支持盈利分析 | P2 | credit-dev | PLANNED |
| UI-0290 | enterprise | 项目物料 | `/projects` | API / 文件 / 通知闭环 | 项目 BOM、齐套与进度 | 跨端、跨角色、跨系统的数据一致交付 | P2 | credit-dev | PLANNED |
| UI-0291 | enterprise | 企业认证 | `/admin/kyc-review` | 首屏价值主张与主 CTA | 实名、授权、受益人与风险 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | supplier-dev | PLANNED |
| UI-0292 | enterprise | 企业认证 | `/admin/kyc-review` | 空态 / 错误态 / 加载态 | 实名、授权、受益人与风险 | 异常可恢复，避免白屏与重复提交 | P1 | supplier-dev | PLANNED |
| UI-0293 | enterprise | 企业认证 | `/admin/kyc-review` | 角色可见性与越权拒绝 | 实名、授权、受益人与风险 | 每个角色只看到可执行动作，服务端二次校验 | P1 | supplier-dev | PLANNED |
| UI-0294 | enterprise | 企业认证 | `/admin/kyc-review` | 表单校验 / 幂等 / 草稿 | 实名、授权、受益人与风险 | 减少流失与重复数据，提交可重试 | P1 | supplier-dev | PLANNED |
| UI-0295 | enterprise | 企业认证 | `/admin/kyc-review` | 移动端 / 键盘 / aria | 实名、授权、受益人与风险 | 390px 可用，键盘可达，读屏可理解 | P1 | supplier-dev | PLANNED |
| UI-0296 | enterprise | 企业认证 | `/admin/kyc-review` | 列表筛选 / 排序 / 分页 | 实名、授权、受益人与风险 | 从海量供给中快速定位，保留筛选状态 | P1 | supplier-dev | PLANNED |
| UI-0297 | enterprise | 企业认证 | `/admin/kyc-review` | 详情与业务上下文串联 | 实名、授权、受益人与风险 | 从详情直达报价/下单/文件/问题/售后 | P0 | supplier-dev | PLANNED |
| UI-0298 | enterprise | 企业认证 | `/admin/kyc-review` | 状态机 / 审计 / 回滚 | 实名、授权、受益人与风险 | 状态流转可解释、可追溯、可恢复 | P1 | supplier-dev | PLANNED |
| UI-0299 | enterprise | 企业认证 | `/admin/kyc-review` | 埋点 / 漏斗 / 指标 | 实名、授权、受益人与风险 | 每个关键动作可计量，支持盈利分析 | P2 | supplier-dev | PLANNED |
| UI-0300 | enterprise | 企业认证 | `/admin/kyc-review` | API / 文件 / 通知闭环 | 实名、授权、受益人与风险 | 跨端、跨角色、跨系统的数据一致交付 | P2 | supplier-dev | PLANNED |
| UI-0301 | supply | 供应商目录 | `/suppliers` | 首屏价值主张与主 CTA | 准入、品类、产能、评级 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | warehouse-dev | PLANNED |
| UI-0302 | supply | 供应商目录 | `/suppliers` | 空态 / 错误态 / 加载态 | 准入、品类、产能、评级 | 异常可恢复，避免白屏与重复提交 | P1 | warehouse-dev | PLANNED |
| UI-0303 | supply | 供应商目录 | `/suppliers` | 角色可见性与越权拒绝 | 准入、品类、产能、评级 | 每个角色只看到可执行动作，服务端二次校验 | P1 | warehouse-dev | PLANNED |
| UI-0304 | supply | 供应商目录 | `/suppliers` | 表单校验 / 幂等 / 草稿 | 准入、品类、产能、评级 | 减少流失与重复数据，提交可重试 | P1 | warehouse-dev | PLANNED |
| UI-0305 | supply | 供应商目录 | `/suppliers` | 移动端 / 键盘 / aria | 准入、品类、产能、评级 | 390px 可用，键盘可达，读屏可理解 | P1 | warehouse-dev | PLANNED |
| UI-0306 | supply | 供应商目录 | `/suppliers` | 列表筛选 / 排序 / 分页 | 准入、品类、产能、评级 | 从海量供给中快速定位，保留筛选状态 | P1 | warehouse-dev | PLANNED |
| UI-0307 | supply | 供应商目录 | `/suppliers` | 详情与业务上下文串联 | 准入、品类、产能、评级 | 从详情直达报价/下单/文件/问题/售后 | P0 | warehouse-dev | PLANNED |
| UI-0308 | supply | 供应商目录 | `/suppliers` | 状态机 / 审计 / 回滚 | 准入、品类、产能、评级 | 状态流转可解释、可追溯、可恢复 | P1 | warehouse-dev | PLANNED |
| UI-0309 | supply | 供应商目录 | `/suppliers` | 埋点 / 漏斗 / 指标 | 准入、品类、产能、评级 | 每个关键动作可计量，支持盈利分析 | P2 | warehouse-dev | PLANNED |
| UI-0310 | supply | 供应商目录 | `/suppliers` | API / 文件 / 通知闭环 | 准入、品类、产能、评级 | 跨端、跨角色、跨系统的数据一致交付 | P2 | warehouse-dev | PLANNED |
| UI-0311 | supply | 供应商详情 | `/suppliers/{id}` | 首屏价值主张与主 CTA | 资质、报价、交付、质量 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | inventory-cost-dev | PLANNED |
| UI-0312 | supply | 供应商详情 | `/suppliers/{id}` | 空态 / 错误态 / 加载态 | 资质、报价、交付、质量 | 异常可恢复，避免白屏与重复提交 | P1 | inventory-cost-dev | PLANNED |
| UI-0313 | supply | 供应商详情 | `/suppliers/{id}` | 角色可见性与越权拒绝 | 资质、报价、交付、质量 | 每个角色只看到可执行动作，服务端二次校验 | P1 | inventory-cost-dev | PLANNED |
| UI-0314 | supply | 供应商详情 | `/suppliers/{id}` | 表单校验 / 幂等 / 草稿 | 资质、报价、交付、质量 | 减少流失与重复数据，提交可重试 | P1 | inventory-cost-dev | PLANNED |
| UI-0315 | supply | 供应商详情 | `/suppliers/{id}` | 移动端 / 键盘 / aria | 资质、报价、交付、质量 | 390px 可用，键盘可达，读屏可理解 | P1 | inventory-cost-dev | PLANNED |
| UI-0316 | supply | 供应商详情 | `/suppliers/{id}` | 列表筛选 / 排序 / 分页 | 资质、报价、交付、质量 | 从海量供给中快速定位，保留筛选状态 | P1 | inventory-cost-dev | PLANNED |
| UI-0317 | supply | 供应商详情 | `/suppliers/{id}` | 详情与业务上下文串联 | 资质、报价、交付、质量 | 从详情直达报价/下单/文件/问题/售后 | P0 | inventory-cost-dev | PLANNED |
| UI-0318 | supply | 供应商详情 | `/suppliers/{id}` | 状态机 / 审计 / 回滚 | 资质、报价、交付、质量 | 状态流转可解释、可追溯、可恢复 | P1 | inventory-cost-dev | PLANNED |
| UI-0319 | supply | 供应商详情 | `/suppliers/{id}` | 埋点 / 漏斗 / 指标 | 资质、报价、交付、质量 | 每个关键动作可计量，支持盈利分析 | P2 | inventory-cost-dev | PLANNED |
| UI-0320 | supply | 供应商详情 | `/suppliers/{id}` | API / 文件 / 通知闭环 | 资质、报价、交付、质量 | 跨端、跨角色、跨系统的数据一致交付 | P2 | inventory-cost-dev | PLANNED |
| UI-0321 | supply | 库存管理 | `/inventory` | 首屏价值主张与主 CTA | 库存、周转、预警、补货 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | logistics-dev | PLANNED |
| UI-0322 | supply | 库存管理 | `/inventory` | 空态 / 错误态 / 加载态 | 库存、周转、预警、补货 | 异常可恢复，避免白屏与重复提交 | P1 | logistics-dev | PLANNED |
| UI-0323 | supply | 库存管理 | `/inventory` | 角色可见性与越权拒绝 | 库存、周转、预警、补货 | 每个角色只看到可执行动作，服务端二次校验 | P1 | logistics-dev | PLANNED |
| UI-0324 | supply | 库存管理 | `/inventory` | 表单校验 / 幂等 / 草稿 | 库存、周转、预警、补货 | 减少流失与重复数据，提交可重试 | P1 | logistics-dev | PLANNED |
| UI-0325 | supply | 库存管理 | `/inventory` | 移动端 / 键盘 / aria | 库存、周转、预警、补货 | 390px 可用，键盘可达，读屏可理解 | P1 | logistics-dev | PLANNED |
| UI-0326 | supply | 库存管理 | `/inventory` | 列表筛选 / 排序 / 分页 | 库存、周转、预警、补货 | 从海量供给中快速定位，保留筛选状态 | P1 | logistics-dev | PLANNED |
| UI-0327 | supply | 库存管理 | `/inventory` | 详情与业务上下文串联 | 库存、周转、预警、补货 | 从详情直达报价/下单/文件/问题/售后 | P0 | logistics-dev | PLANNED |
| UI-0328 | supply | 库存管理 | `/inventory` | 状态机 / 审计 / 回滚 | 库存、周转、预警、补货 | 状态流转可解释、可追溯、可恢复 | P1 | logistics-dev | PLANNED |
| UI-0329 | supply | 库存管理 | `/inventory` | 埋点 / 漏斗 / 指标 | 库存、周转、预警、补货 | 每个关键动作可计量，支持盈利分析 | P2 | logistics-dev | PLANNED |
| UI-0330 | supply | 库存管理 | `/inventory` | API / 文件 / 通知闭环 | 库存、周转、预警、补货 | 跨端、跨角色、跨系统的数据一致交付 | P2 | logistics-dev | PLANNED |
| UI-0331 | supply | 多仓分配 | `/ops/capacity` | 首屏价值主张与主 CTA | 仓网、优先级、预占与调拨 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | warehouse-dev | PLANNED |
| UI-0332 | supply | 多仓分配 | `/ops/capacity` | 空态 / 错误态 / 加载态 | 仓网、优先级、预占与调拨 | 异常可恢复，避免白屏与重复提交 | P1 | warehouse-dev | PLANNED |
| UI-0333 | supply | 多仓分配 | `/ops/capacity` | 角色可见性与越权拒绝 | 仓网、优先级、预占与调拨 | 每个角色只看到可执行动作，服务端二次校验 | P1 | warehouse-dev | PLANNED |
| UI-0334 | supply | 多仓分配 | `/ops/capacity` | 表单校验 / 幂等 / 草稿 | 仓网、优先级、预占与调拨 | 减少流失与重复数据，提交可重试 | P1 | warehouse-dev | PLANNED |
| UI-0335 | supply | 多仓分配 | `/ops/capacity` | 移动端 / 键盘 / aria | 仓网、优先级、预占与调拨 | 390px 可用，键盘可达，读屏可理解 | P1 | warehouse-dev | PLANNED |
| UI-0336 | supply | 多仓分配 | `/ops/capacity` | 列表筛选 / 排序 / 分页 | 仓网、优先级、预占与调拨 | 从海量供给中快速定位，保留筛选状态 | P1 | warehouse-dev | PLANNED |
| UI-0337 | supply | 多仓分配 | `/ops/capacity` | 详情与业务上下文串联 | 仓网、优先级、预占与调拨 | 从详情直达报价/下单/文件/问题/售后 | P0 | warehouse-dev | PLANNED |
| UI-0338 | supply | 多仓分配 | `/ops/capacity` | 状态机 / 审计 / 回滚 | 仓网、优先级、预占与调拨 | 状态流转可解释、可追溯、可恢复 | P1 | warehouse-dev | PLANNED |
| UI-0339 | supply | 多仓分配 | `/ops/capacity` | 埋点 / 漏斗 / 指标 | 仓网、优先级、预占与调拨 | 每个关键动作可计量，支持盈利分析 | P2 | warehouse-dev | PLANNED |
| UI-0340 | supply | 多仓分配 | `/ops/capacity` | API / 文件 / 通知闭环 | 仓网、优先级、预占与调拨 | 跨端、跨角色、跨系统的数据一致交付 | P2 | warehouse-dev | PLANNED |
| UI-0341 | supply | 容量水位 | `/ops/capacity` | 首屏价值主张与主 CTA | 产能、峰值与降级 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | inventory-cost-dev | PLANNED |
| UI-0342 | supply | 容量水位 | `/ops/capacity` | 空态 / 错误态 / 加载态 | 产能、峰值与降级 | 异常可恢复，避免白屏与重复提交 | P1 | inventory-cost-dev | PLANNED |
| UI-0343 | supply | 容量水位 | `/ops/capacity` | 角色可见性与越权拒绝 | 产能、峰值与降级 | 每个角色只看到可执行动作，服务端二次校验 | P1 | inventory-cost-dev | PLANNED |
| UI-0344 | supply | 容量水位 | `/ops/capacity` | 表单校验 / 幂等 / 草稿 | 产能、峰值与降级 | 减少流失与重复数据，提交可重试 | P1 | inventory-cost-dev | PLANNED |
| UI-0345 | supply | 容量水位 | `/ops/capacity` | 移动端 / 键盘 / aria | 产能、峰值与降级 | 390px 可用，键盘可达，读屏可理解 | P1 | inventory-cost-dev | PLANNED |
| UI-0346 | supply | 容量水位 | `/ops/capacity` | 列表筛选 / 排序 / 分页 | 产能、峰值与降级 | 从海量供给中快速定位，保留筛选状态 | P1 | inventory-cost-dev | PLANNED |
| UI-0347 | supply | 容量水位 | `/ops/capacity` | 详情与业务上下文串联 | 产能、峰值与降级 | 从详情直达报价/下单/文件/问题/售后 | P0 | inventory-cost-dev | PLANNED |
| UI-0348 | supply | 容量水位 | `/ops/capacity` | 状态机 / 审计 / 回滚 | 产能、峰值与降级 | 状态流转可解释、可追溯、可恢复 | P1 | inventory-cost-dev | PLANNED |
| UI-0349 | supply | 容量水位 | `/ops/capacity` | 埋点 / 漏斗 / 指标 | 产能、峰值与降级 | 每个关键动作可计量，支持盈利分析 | P2 | inventory-cost-dev | PLANNED |
| UI-0350 | supply | 容量水位 | `/ops/capacity` | API / 文件 / 通知闭环 | 产能、峰值与降级 | 跨端、跨角色、跨系统的数据一致交付 | P2 | inventory-cost-dev | PLANNED |
| UI-0351 | supply | 供应链控制台 | `/supply-chain` | 首屏价值主张与主 CTA | 采购、库存、交付与异常 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | logistics-dev | PLANNED |
| UI-0352 | supply | 供应链控制台 | `/supply-chain` | 空态 / 错误态 / 加载态 | 采购、库存、交付与异常 | 异常可恢复，避免白屏与重复提交 | P1 | logistics-dev | PLANNED |
| UI-0353 | supply | 供应链控制台 | `/supply-chain` | 角色可见性与越权拒绝 | 采购、库存、交付与异常 | 每个角色只看到可执行动作，服务端二次校验 | P1 | logistics-dev | PLANNED |
| UI-0354 | supply | 供应链控制台 | `/supply-chain` | 表单校验 / 幂等 / 草稿 | 采购、库存、交付与异常 | 减少流失与重复数据，提交可重试 | P1 | logistics-dev | PLANNED |
| UI-0355 | supply | 供应链控制台 | `/supply-chain` | 移动端 / 键盘 / aria | 采购、库存、交付与异常 | 390px 可用，键盘可达，读屏可理解 | P1 | logistics-dev | PLANNED |
| UI-0356 | supply | 供应链控制台 | `/supply-chain` | 列表筛选 / 排序 / 分页 | 采购、库存、交付与异常 | 从海量供给中快速定位，保留筛选状态 | P1 | logistics-dev | PLANNED |
| UI-0357 | supply | 供应链控制台 | `/supply-chain` | 详情与业务上下文串联 | 采购、库存、交付与异常 | 从详情直达报价/下单/文件/问题/售后 | P0 | logistics-dev | PLANNED |
| UI-0358 | supply | 供应链控制台 | `/supply-chain` | 状态机 / 审计 / 回滚 | 采购、库存、交付与异常 | 状态流转可解释、可追溯、可恢复 | P1 | logistics-dev | PLANNED |
| UI-0359 | supply | 供应链控制台 | `/supply-chain` | 埋点 / 漏斗 / 指标 | 采购、库存、交付与异常 | 每个关键动作可计量，支持盈利分析 | P2 | logistics-dev | PLANNED |
| UI-0360 | supply | 供应链控制台 | `/supply-chain` | API / 文件 / 通知闭环 | 采购、库存、交付与异常 | 跨端、跨角色、跨系统的数据一致交付 | P2 | logistics-dev | PLANNED |
| UI-0361 | supply | 物流轨迹 | `/orders/{id}` | 首屏价值主张与主 CTA | 承运商、节点、签收与异常 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | warehouse-dev | PLANNED |
| UI-0362 | supply | 物流轨迹 | `/orders/{id}` | 空态 / 错误态 / 加载态 | 承运商、节点、签收与异常 | 异常可恢复，避免白屏与重复提交 | P1 | warehouse-dev | PLANNED |
| UI-0363 | supply | 物流轨迹 | `/orders/{id}` | 角色可见性与越权拒绝 | 承运商、节点、签收与异常 | 每个角色只看到可执行动作，服务端二次校验 | P1 | warehouse-dev | PLANNED |
| UI-0364 | supply | 物流轨迹 | `/orders/{id}` | 表单校验 / 幂等 / 草稿 | 承运商、节点、签收与异常 | 减少流失与重复数据，提交可重试 | P1 | warehouse-dev | PLANNED |
| UI-0365 | supply | 物流轨迹 | `/orders/{id}` | 移动端 / 键盘 / aria | 承运商、节点、签收与异常 | 390px 可用，键盘可达，读屏可理解 | P1 | warehouse-dev | PLANNED |
| UI-0366 | supply | 物流轨迹 | `/orders/{id}` | 列表筛选 / 排序 / 分页 | 承运商、节点、签收与异常 | 从海量供给中快速定位，保留筛选状态 | P1 | warehouse-dev | PLANNED |
| UI-0367 | supply | 物流轨迹 | `/orders/{id}` | 详情与业务上下文串联 | 承运商、节点、签收与异常 | 从详情直达报价/下单/文件/问题/售后 | P0 | warehouse-dev | PLANNED |
| UI-0368 | supply | 物流轨迹 | `/orders/{id}` | 状态机 / 审计 / 回滚 | 承运商、节点、签收与异常 | 状态流转可解释、可追溯、可恢复 | P1 | warehouse-dev | PLANNED |
| UI-0369 | supply | 物流轨迹 | `/orders/{id}` | 埋点 / 漏斗 / 指标 | 承运商、节点、签收与异常 | 每个关键动作可计量，支持盈利分析 | P2 | warehouse-dev | PLANNED |
| UI-0370 | supply | 物流轨迹 | `/orders/{id}` | API / 文件 / 通知闭环 | 承运商、节点、签收与异常 | 跨端、跨角色、跨系统的数据一致交付 | P2 | warehouse-dev | PLANNED |
| UI-0371 | supply | 质检工作台 | `/qc/{id}` | 首屏价值主张与主 CTA | 抽检、报告、不合格处置 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | inventory-cost-dev | PLANNED |
| UI-0372 | supply | 质检工作台 | `/qc/{id}` | 空态 / 错误态 / 加载态 | 抽检、报告、不合格处置 | 异常可恢复，避免白屏与重复提交 | P1 | inventory-cost-dev | PLANNED |
| UI-0373 | supply | 质检工作台 | `/qc/{id}` | 角色可见性与越权拒绝 | 抽检、报告、不合格处置 | 每个角色只看到可执行动作，服务端二次校验 | P1 | inventory-cost-dev | PLANNED |
| UI-0374 | supply | 质检工作台 | `/qc/{id}` | 表单校验 / 幂等 / 草稿 | 抽检、报告、不合格处置 | 减少流失与重复数据，提交可重试 | P1 | inventory-cost-dev | PLANNED |
| UI-0375 | supply | 质检工作台 | `/qc/{id}` | 移动端 / 键盘 / aria | 抽检、报告、不合格处置 | 390px 可用，键盘可达，读屏可理解 | P1 | inventory-cost-dev | PLANNED |
| UI-0376 | supply | 质检工作台 | `/qc/{id}` | 列表筛选 / 排序 / 分页 | 抽检、报告、不合格处置 | 从海量供给中快速定位，保留筛选状态 | P1 | inventory-cost-dev | PLANNED |
| UI-0377 | supply | 质检工作台 | `/qc/{id}` | 详情与业务上下文串联 | 抽检、报告、不合格处置 | 从详情直达报价/下单/文件/问题/售后 | P0 | inventory-cost-dev | PLANNED |
| UI-0378 | supply | 质检工作台 | `/qc/{id}` | 状态机 / 审计 / 回滚 | 抽检、报告、不合格处置 | 状态流转可解释、可追溯、可恢复 | P1 | inventory-cost-dev | PLANNED |
| UI-0379 | supply | 质检工作台 | `/qc/{id}` | 埋点 / 漏斗 / 指标 | 抽检、报告、不合格处置 | 每个关键动作可计量，支持盈利分析 | P2 | inventory-cost-dev | PLANNED |
| UI-0380 | supply | 质检工作台 | `/qc/{id}` | API / 文件 / 通知闭环 | 抽检、报告、不合格处置 | 跨端、跨角色、跨系统的数据一致交付 | P2 | inventory-cost-dev | PLANNED |
| UI-0381 | supply | 承运商 | `/supply-chain` | 首屏价值主张与主 CTA | 运力、时效、报价与 SLA | 把用户 10 秒内带到主路径，减少无效点击 | P0 | logistics-dev | PLANNED |
| UI-0382 | supply | 承运商 | `/supply-chain` | 空态 / 错误态 / 加载态 | 运力、时效、报价与 SLA | 异常可恢复，避免白屏与重复提交 | P1 | logistics-dev | PLANNED |
| UI-0383 | supply | 承运商 | `/supply-chain` | 角色可见性与越权拒绝 | 运力、时效、报价与 SLA | 每个角色只看到可执行动作，服务端二次校验 | P1 | logistics-dev | PLANNED |
| UI-0384 | supply | 承运商 | `/supply-chain` | 表单校验 / 幂等 / 草稿 | 运力、时效、报价与 SLA | 减少流失与重复数据，提交可重试 | P1 | logistics-dev | PLANNED |
| UI-0385 | supply | 承运商 | `/supply-chain` | 移动端 / 键盘 / aria | 运力、时效、报价与 SLA | 390px 可用，键盘可达，读屏可理解 | P1 | logistics-dev | PLANNED |
| UI-0386 | supply | 承运商 | `/supply-chain` | 列表筛选 / 排序 / 分页 | 运力、时效、报价与 SLA | 从海量供给中快速定位，保留筛选状态 | P1 | logistics-dev | PLANNED |
| UI-0387 | supply | 承运商 | `/supply-chain` | 详情与业务上下文串联 | 运力、时效、报价与 SLA | 从详情直达报价/下单/文件/问题/售后 | P0 | logistics-dev | PLANNED |
| UI-0388 | supply | 承运商 | `/supply-chain` | 状态机 / 审计 / 回滚 | 运力、时效、报价与 SLA | 状态流转可解释、可追溯、可恢复 | P1 | logistics-dev | PLANNED |
| UI-0389 | supply | 承运商 | `/supply-chain` | 埋点 / 漏斗 / 指标 | 运力、时效、报价与 SLA | 每个关键动作可计量，支持盈利分析 | P2 | logistics-dev | PLANNED |
| UI-0390 | supply | 承运商 | `/supply-chain` | API / 文件 / 通知闭环 | 运力、时效、报价与 SLA | 跨端、跨角色、跨系统的数据一致交付 | P2 | logistics-dev | PLANNED |
| UI-0391 | supply | 采购异常 | `/supply-chain` | 首屏价值主张与主 CTA | 缺料、延期、替代与升级 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | warehouse-dev | PLANNED |
| UI-0392 | supply | 采购异常 | `/supply-chain` | 空态 / 错误态 / 加载态 | 缺料、延期、替代与升级 | 异常可恢复，避免白屏与重复提交 | P1 | warehouse-dev | PLANNED |
| UI-0393 | supply | 采购异常 | `/supply-chain` | 角色可见性与越权拒绝 | 缺料、延期、替代与升级 | 每个角色只看到可执行动作，服务端二次校验 | P1 | warehouse-dev | PLANNED |
| UI-0394 | supply | 采购异常 | `/supply-chain` | 表单校验 / 幂等 / 草稿 | 缺料、延期、替代与升级 | 减少流失与重复数据，提交可重试 | P1 | warehouse-dev | PLANNED |
| UI-0395 | supply | 采购异常 | `/supply-chain` | 移动端 / 键盘 / aria | 缺料、延期、替代与升级 | 390px 可用，键盘可达，读屏可理解 | P1 | warehouse-dev | PLANNED |
| UI-0396 | supply | 采购异常 | `/supply-chain` | 列表筛选 / 排序 / 分页 | 缺料、延期、替代与升级 | 从海量供给中快速定位，保留筛选状态 | P1 | warehouse-dev | PLANNED |
| UI-0397 | supply | 采购异常 | `/supply-chain` | 详情与业务上下文串联 | 缺料、延期、替代与升级 | 从详情直达报价/下单/文件/问题/售后 | P0 | warehouse-dev | PLANNED |
| UI-0398 | supply | 采购异常 | `/supply-chain` | 状态机 / 审计 / 回滚 | 缺料、延期、替代与升级 | 状态流转可解释、可追溯、可恢复 | P1 | warehouse-dev | PLANNED |
| UI-0399 | supply | 采购异常 | `/supply-chain` | 埋点 / 漏斗 / 指标 | 缺料、延期、替代与升级 | 每个关键动作可计量，支持盈利分析 | P2 | warehouse-dev | PLANNED |
| UI-0400 | supply | 采购异常 | `/supply-chain` | API / 文件 / 通知闭环 | 缺料、延期、替代与升级 | 跨端、跨角色、跨系统的数据一致交付 | P2 | warehouse-dev | PLANNED |
| UI-0401 | transaction | RFQ 工作台 | `/buyer/rfqs` | 首屏价值主张与主 CTA | 需求、报价、截止与授标 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | payment-dev | PLANNED |
| UI-0402 | transaction | RFQ 工作台 | `/buyer/rfqs` | 空态 / 错误态 / 加载态 | 需求、报价、截止与授标 | 异常可恢复，避免白屏与重复提交 | P1 | payment-dev | PLANNED |
| UI-0403 | transaction | RFQ 工作台 | `/buyer/rfqs` | 角色可见性与越权拒绝 | 需求、报价、截止与授标 | 每个角色只看到可执行动作，服务端二次校验 | P1 | payment-dev | PLANNED |
| UI-0404 | transaction | RFQ 工作台 | `/buyer/rfqs` | 表单校验 / 幂等 / 草稿 | 需求、报价、截止与授标 | 减少流失与重复数据，提交可重试 | P1 | payment-dev | PLANNED |
| UI-0405 | transaction | RFQ 工作台 | `/buyer/rfqs` | 移动端 / 键盘 / aria | 需求、报价、截止与授标 | 390px 可用，键盘可达，读屏可理解 | P1 | payment-dev | PLANNED |
| UI-0406 | transaction | RFQ 工作台 | `/buyer/rfqs` | 列表筛选 / 排序 / 分页 | 需求、报价、截止与授标 | 从海量供给中快速定位，保留筛选状态 | P1 | payment-dev | PLANNED |
| UI-0407 | transaction | RFQ 工作台 | `/buyer/rfqs` | 详情与业务上下文串联 | 需求、报价、截止与授标 | 从详情直达报价/下单/文件/问题/售后 | P0 | payment-dev | PLANNED |
| UI-0408 | transaction | RFQ 工作台 | `/buyer/rfqs` | 状态机 / 审计 / 回滚 | 需求、报价、截止与授标 | 状态流转可解释、可追溯、可恢复 | P1 | payment-dev | PLANNED |
| UI-0409 | transaction | RFQ 工作台 | `/buyer/rfqs` | 埋点 / 漏斗 / 指标 | 需求、报价、截止与授标 | 每个关键动作可计量，支持盈利分析 | P2 | payment-dev | PLANNED |
| UI-0410 | transaction | RFQ 工作台 | `/buyer/rfqs` | API / 文件 / 通知闭环 | 需求、报价、截止与授标 | 跨端、跨角色、跨系统的数据一致交付 | P2 | payment-dev | PLANNED |
| UI-0411 | transaction | 报价单 | `/bom/{id}` | 首屏价值主张与主 CTA | 报价、阶梯价、有效期与条款 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | payment-architect | PLANNED |
| UI-0412 | transaction | 报价单 | `/bom/{id}` | 空态 / 错误态 / 加载态 | 报价、阶梯价、有效期与条款 | 异常可恢复，避免白屏与重复提交 | P1 | payment-architect | PLANNED |
| UI-0413 | transaction | 报价单 | `/bom/{id}` | 角色可见性与越权拒绝 | 报价、阶梯价、有效期与条款 | 每个角色只看到可执行动作，服务端二次校验 | P1 | payment-architect | PLANNED |
| UI-0414 | transaction | 报价单 | `/bom/{id}` | 表单校验 / 幂等 / 草稿 | 报价、阶梯价、有效期与条款 | 减少流失与重复数据，提交可重试 | P1 | payment-architect | PLANNED |
| UI-0415 | transaction | 报价单 | `/bom/{id}` | 移动端 / 键盘 / aria | 报价、阶梯价、有效期与条款 | 390px 可用，键盘可达，读屏可理解 | P1 | payment-architect | PLANNED |
| UI-0416 | transaction | 报价单 | `/bom/{id}` | 列表筛选 / 排序 / 分页 | 报价、阶梯价、有效期与条款 | 从海量供给中快速定位，保留筛选状态 | P1 | payment-architect | PLANNED |
| UI-0417 | transaction | 报价单 | `/bom/{id}` | 详情与业务上下文串联 | 报价、阶梯价、有效期与条款 | 从详情直达报价/下单/文件/问题/售后 | P0 | payment-architect | PLANNED |
| UI-0418 | transaction | 报价单 | `/bom/{id}` | 状态机 / 审计 / 回滚 | 报价、阶梯价、有效期与条款 | 状态流转可解释、可追溯、可恢复 | P1 | payment-architect | PLANNED |
| UI-0419 | transaction | 报价单 | `/bom/{id}` | 埋点 / 漏斗 / 指标 | 报价、阶梯价、有效期与条款 | 每个关键动作可计量，支持盈利分析 | P2 | payment-architect | PLANNED |
| UI-0420 | transaction | 报价单 | `/bom/{id}` | API / 文件 / 通知闭环 | 报价、阶梯价、有效期与条款 | 跨端、跨角色、跨系统的数据一致交付 | P2 | payment-architect | PLANNED |
| UI-0421 | transaction | 合同 | `/buyer/contracts` | 首屏价值主张与主 CTA | 条款、签署、变更与归档 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | payment-security | PLANNED |
| UI-0422 | transaction | 合同 | `/buyer/contracts` | 空态 / 错误态 / 加载态 | 条款、签署、变更与归档 | 异常可恢复，避免白屏与重复提交 | P1 | payment-security | PLANNED |
| UI-0423 | transaction | 合同 | `/buyer/contracts` | 角色可见性与越权拒绝 | 条款、签署、变更与归档 | 每个角色只看到可执行动作，服务端二次校验 | P1 | payment-security | PLANNED |
| UI-0424 | transaction | 合同 | `/buyer/contracts` | 表单校验 / 幂等 / 草稿 | 条款、签署、变更与归档 | 减少流失与重复数据，提交可重试 | P1 | payment-security | PLANNED |
| UI-0425 | transaction | 合同 | `/buyer/contracts` | 移动端 / 键盘 / aria | 条款、签署、变更与归档 | 390px 可用，键盘可达，读屏可理解 | P1 | payment-security | PLANNED |
| UI-0426 | transaction | 合同 | `/buyer/contracts` | 列表筛选 / 排序 / 分页 | 条款、签署、变更与归档 | 从海量供给中快速定位，保留筛选状态 | P1 | payment-security | PLANNED |
| UI-0427 | transaction | 合同 | `/buyer/contracts` | 详情与业务上下文串联 | 条款、签署、变更与归档 | 从详情直达报价/下单/文件/问题/售后 | P0 | payment-security | PLANNED |
| UI-0428 | transaction | 合同 | `/buyer/contracts` | 状态机 / 审计 / 回滚 | 条款、签署、变更与归档 | 状态流转可解释、可追溯、可恢复 | P1 | payment-security | PLANNED |
| UI-0429 | transaction | 合同 | `/buyer/contracts` | 埋点 / 漏斗 / 指标 | 条款、签署、变更与归档 | 每个关键动作可计量，支持盈利分析 | P2 | payment-security | PLANNED |
| UI-0430 | transaction | 合同 | `/buyer/contracts` | API / 文件 / 通知闭环 | 条款、签署、变更与归档 | 跨端、跨角色、跨系统的数据一致交付 | P2 | payment-security | PLANNED |
| UI-0431 | transaction | 订单 | `/orders/{id}` | 首屏价值主张与主 CTA | 订单、状态、金额与履约 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | payment-dev | PLANNED |
| UI-0432 | transaction | 订单 | `/orders/{id}` | 空态 / 错误态 / 加载态 | 订单、状态、金额与履约 | 异常可恢复，避免白屏与重复提交 | P1 | payment-dev | PLANNED |
| UI-0433 | transaction | 订单 | `/orders/{id}` | 角色可见性与越权拒绝 | 订单、状态、金额与履约 | 每个角色只看到可执行动作，服务端二次校验 | P1 | payment-dev | PLANNED |
| UI-0434 | transaction | 订单 | `/orders/{id}` | 表单校验 / 幂等 / 草稿 | 订单、状态、金额与履约 | 减少流失与重复数据，提交可重试 | P1 | payment-dev | PLANNED |
| UI-0435 | transaction | 订单 | `/orders/{id}` | 移动端 / 键盘 / aria | 订单、状态、金额与履约 | 390px 可用，键盘可达，读屏可理解 | P1 | payment-dev | PLANNED |
| UI-0436 | transaction | 订单 | `/orders/{id}` | 列表筛选 / 排序 / 分页 | 订单、状态、金额与履约 | 从海量供给中快速定位，保留筛选状态 | P1 | payment-dev | PLANNED |
| UI-0437 | transaction | 订单 | `/orders/{id}` | 详情与业务上下文串联 | 订单、状态、金额与履约 | 从详情直达报价/下单/文件/问题/售后 | P0 | payment-dev | PLANNED |
| UI-0438 | transaction | 订单 | `/orders/{id}` | 状态机 / 审计 / 回滚 | 订单、状态、金额与履约 | 状态流转可解释、可追溯、可恢复 | P1 | payment-dev | PLANNED |
| UI-0439 | transaction | 订单 | `/orders/{id}` | 埋点 / 漏斗 / 指标 | 订单、状态、金额与履约 | 每个关键动作可计量，支持盈利分析 | P2 | payment-dev | PLANNED |
| UI-0440 | transaction | 订单 | `/orders/{id}` | API / 文件 / 通知闭环 | 订单、状态、金额与履约 | 跨端、跨角色、跨系统的数据一致交付 | P2 | payment-dev | PLANNED |
| UI-0441 | transaction | 支付 | `/buyer/payments` | 首屏价值主张与主 CTA | 支付、回调、对账与退款 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | payment-architect | PLANNED |
| UI-0442 | transaction | 支付 | `/buyer/payments` | 空态 / 错误态 / 加载态 | 支付、回调、对账与退款 | 异常可恢复，避免白屏与重复提交 | P1 | payment-architect | PLANNED |
| UI-0443 | transaction | 支付 | `/buyer/payments` | 角色可见性与越权拒绝 | 支付、回调、对账与退款 | 每个角色只看到可执行动作，服务端二次校验 | P1 | payment-architect | PLANNED |
| UI-0444 | transaction | 支付 | `/buyer/payments` | 表单校验 / 幂等 / 草稿 | 支付、回调、对账与退款 | 减少流失与重复数据，提交可重试 | P1 | payment-architect | PLANNED |
| UI-0445 | transaction | 支付 | `/buyer/payments` | 移动端 / 键盘 / aria | 支付、回调、对账与退款 | 390px 可用，键盘可达，读屏可理解 | P1 | payment-architect | PLANNED |
| UI-0446 | transaction | 支付 | `/buyer/payments` | 列表筛选 / 排序 / 分页 | 支付、回调、对账与退款 | 从海量供给中快速定位，保留筛选状态 | P1 | payment-architect | PLANNED |
| UI-0447 | transaction | 支付 | `/buyer/payments` | 详情与业务上下文串联 | 支付、回调、对账与退款 | 从详情直达报价/下单/文件/问题/售后 | P0 | payment-architect | PLANNED |
| UI-0448 | transaction | 支付 | `/buyer/payments` | 状态机 / 审计 / 回滚 | 支付、回调、对账与退款 | 状态流转可解释、可追溯、可恢复 | P1 | payment-architect | PLANNED |
| UI-0449 | transaction | 支付 | `/buyer/payments` | 埋点 / 漏斗 / 指标 | 支付、回调、对账与退款 | 每个关键动作可计量，支持盈利分析 | P2 | payment-architect | PLANNED |
| UI-0450 | transaction | 支付 | `/buyer/payments` | API / 文件 / 通知闭环 | 支付、回调、对账与退款 | 跨端、跨角色、跨系统的数据一致交付 | P2 | payment-architect | PLANNED |
| UI-0451 | transaction | 结算 | `/finance/settlements` | 首屏价值主张与主 CTA | 分账、服务费、佣金与放款 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | payment-security | PLANNED |
| UI-0452 | transaction | 结算 | `/finance/settlements` | 空态 / 错误态 / 加载态 | 分账、服务费、佣金与放款 | 异常可恢复，避免白屏与重复提交 | P1 | payment-security | PLANNED |
| UI-0453 | transaction | 结算 | `/finance/settlements` | 角色可见性与越权拒绝 | 分账、服务费、佣金与放款 | 每个角色只看到可执行动作，服务端二次校验 | P1 | payment-security | PLANNED |
| UI-0454 | transaction | 结算 | `/finance/settlements` | 表单校验 / 幂等 / 草稿 | 分账、服务费、佣金与放款 | 减少流失与重复数据，提交可重试 | P1 | payment-security | PLANNED |
| UI-0455 | transaction | 结算 | `/finance/settlements` | 移动端 / 键盘 / aria | 分账、服务费、佣金与放款 | 390px 可用，键盘可达，读屏可理解 | P1 | payment-security | PLANNED |
| UI-0456 | transaction | 结算 | `/finance/settlements` | 列表筛选 / 排序 / 分页 | 分账、服务费、佣金与放款 | 从海量供给中快速定位，保留筛选状态 | P1 | payment-security | PLANNED |
| UI-0457 | transaction | 结算 | `/finance/settlements` | 详情与业务上下文串联 | 分账、服务费、佣金与放款 | 从详情直达报价/下单/文件/问题/售后 | P0 | payment-security | PLANNED |
| UI-0458 | transaction | 结算 | `/finance/settlements` | 状态机 / 审计 / 回滚 | 分账、服务费、佣金与放款 | 状态流转可解释、可追溯、可恢复 | P1 | payment-security | PLANNED |
| UI-0459 | transaction | 结算 | `/finance/settlements` | 埋点 / 漏斗 / 指标 | 分账、服务费、佣金与放款 | 每个关键动作可计量，支持盈利分析 | P2 | payment-security | PLANNED |
| UI-0460 | transaction | 结算 | `/finance/settlements` | API / 文件 / 通知闭环 | 分账、服务费、佣金与放款 | 跨端、跨角色、跨系统的数据一致交付 | P2 | payment-security | PLANNED |
| UI-0461 | transaction | 发票 | `/finance/statements` | 首屏价值主张与主 CTA | 开票、红冲、税务与归档 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | payment-dev | PLANNED |
| UI-0462 | transaction | 发票 | `/finance/statements` | 空态 / 错误态 / 加载态 | 开票、红冲、税务与归档 | 异常可恢复，避免白屏与重复提交 | P1 | payment-dev | PLANNED |
| UI-0463 | transaction | 发票 | `/finance/statements` | 角色可见性与越权拒绝 | 开票、红冲、税务与归档 | 每个角色只看到可执行动作，服务端二次校验 | P1 | payment-dev | PLANNED |
| UI-0464 | transaction | 发票 | `/finance/statements` | 表单校验 / 幂等 / 草稿 | 开票、红冲、税务与归档 | 减少流失与重复数据，提交可重试 | P1 | payment-dev | PLANNED |
| UI-0465 | transaction | 发票 | `/finance/statements` | 移动端 / 键盘 / aria | 开票、红冲、税务与归档 | 390px 可用，键盘可达，读屏可理解 | P1 | payment-dev | PLANNED |
| UI-0466 | transaction | 发票 | `/finance/statements` | 列表筛选 / 排序 / 分页 | 开票、红冲、税务与归档 | 从海量供给中快速定位，保留筛选状态 | P1 | payment-dev | PLANNED |
| UI-0467 | transaction | 发票 | `/finance/statements` | 详情与业务上下文串联 | 开票、红冲、税务与归档 | 从详情直达报价/下单/文件/问题/售后 | P0 | payment-dev | PLANNED |
| UI-0468 | transaction | 发票 | `/finance/statements` | 状态机 / 审计 / 回滚 | 开票、红冲、税务与归档 | 状态流转可解释、可追溯、可恢复 | P1 | payment-dev | PLANNED |
| UI-0469 | transaction | 发票 | `/finance/statements` | 埋点 / 漏斗 / 指标 | 开票、红冲、税务与归档 | 每个关键动作可计量，支持盈利分析 | P2 | payment-dev | PLANNED |
| UI-0470 | transaction | 发票 | `/finance/statements` | API / 文件 / 通知闭环 | 开票、红冲、税务与归档 | 跨端、跨角色、跨系统的数据一致交付 | P2 | payment-dev | PLANNED |
| UI-0471 | transaction | 对账 | `/finance` | 首屏价值主张与主 CTA | 订单/支付/结算三方对账 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | payment-architect | PLANNED |
| UI-0472 | transaction | 对账 | `/finance` | 空态 / 错误态 / 加载态 | 订单/支付/结算三方对账 | 异常可恢复，避免白屏与重复提交 | P1 | payment-architect | PLANNED |
| UI-0473 | transaction | 对账 | `/finance` | 角色可见性与越权拒绝 | 订单/支付/结算三方对账 | 每个角色只看到可执行动作，服务端二次校验 | P1 | payment-architect | PLANNED |
| UI-0474 | transaction | 对账 | `/finance` | 表单校验 / 幂等 / 草稿 | 订单/支付/结算三方对账 | 减少流失与重复数据，提交可重试 | P1 | payment-architect | PLANNED |
| UI-0475 | transaction | 对账 | `/finance` | 移动端 / 键盘 / aria | 订单/支付/结算三方对账 | 390px 可用，键盘可达，读屏可理解 | P1 | payment-architect | PLANNED |
| UI-0476 | transaction | 对账 | `/finance` | 列表筛选 / 排序 / 分页 | 订单/支付/结算三方对账 | 从海量供给中快速定位，保留筛选状态 | P1 | payment-architect | PLANNED |
| UI-0477 | transaction | 对账 | `/finance` | 详情与业务上下文串联 | 订单/支付/结算三方对账 | 从详情直达报价/下单/文件/问题/售后 | P0 | payment-architect | PLANNED |
| UI-0478 | transaction | 对账 | `/finance` | 状态机 / 审计 / 回滚 | 订单/支付/结算三方对账 | 状态流转可解释、可追溯、可恢复 | P1 | payment-architect | PLANNED |
| UI-0479 | transaction | 对账 | `/finance` | 埋点 / 漏斗 / 指标 | 订单/支付/结算三方对账 | 每个关键动作可计量，支持盈利分析 | P2 | payment-architect | PLANNED |
| UI-0480 | transaction | 对账 | `/finance` | API / 文件 / 通知闭环 | 订单/支付/结算三方对账 | 跨端、跨角色、跨系统的数据一致交付 | P2 | payment-architect | PLANNED |
| UI-0481 | transaction | 纠纷退款 | `/buyer/after-sales` | 首屏价值主张与主 CTA | 责任、退款、证据与时效 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | payment-security | PLANNED |
| UI-0482 | transaction | 纠纷退款 | `/buyer/after-sales` | 空态 / 错误态 / 加载态 | 责任、退款、证据与时效 | 异常可恢复，避免白屏与重复提交 | P1 | payment-security | PLANNED |
| UI-0483 | transaction | 纠纷退款 | `/buyer/after-sales` | 角色可见性与越权拒绝 | 责任、退款、证据与时效 | 每个角色只看到可执行动作，服务端二次校验 | P1 | payment-security | PLANNED |
| UI-0484 | transaction | 纠纷退款 | `/buyer/after-sales` | 表单校验 / 幂等 / 草稿 | 责任、退款、证据与时效 | 减少流失与重复数据，提交可重试 | P1 | payment-security | PLANNED |
| UI-0485 | transaction | 纠纷退款 | `/buyer/after-sales` | 移动端 / 键盘 / aria | 责任、退款、证据与时效 | 390px 可用，键盘可达，读屏可理解 | P1 | payment-security | PLANNED |
| UI-0486 | transaction | 纠纷退款 | `/buyer/after-sales` | 列表筛选 / 排序 / 分页 | 责任、退款、证据与时效 | 从海量供给中快速定位，保留筛选状态 | P1 | payment-security | PLANNED |
| UI-0487 | transaction | 纠纷退款 | `/buyer/after-sales` | 详情与业务上下文串联 | 责任、退款、证据与时效 | 从详情直达报价/下单/文件/问题/售后 | P0 | payment-security | PLANNED |
| UI-0488 | transaction | 纠纷退款 | `/buyer/after-sales` | 状态机 / 审计 / 回滚 | 责任、退款、证据与时效 | 状态流转可解释、可追溯、可恢复 | P1 | payment-security | PLANNED |
| UI-0489 | transaction | 纠纷退款 | `/buyer/after-sales` | 埋点 / 漏斗 / 指标 | 责任、退款、证据与时效 | 每个关键动作可计量，支持盈利分析 | P2 | payment-security | PLANNED |
| UI-0490 | transaction | 纠纷退款 | `/buyer/after-sales` | API / 文件 / 通知闭环 | 责任、退款、证据与时效 | 跨端、跨角色、跨系统的数据一致交付 | P2 | payment-security | PLANNED |
| UI-0491 | transaction | 履约交付 | `/seller/orders` | 首屏价值主张与主 CTA | 发货、签收、异常与 SLA | 把用户 10 秒内带到主路径，减少无效点击 | P0 | payment-dev | PLANNED |
| UI-0492 | transaction | 履约交付 | `/seller/orders` | 空态 / 错误态 / 加载态 | 发货、签收、异常与 SLA | 异常可恢复，避免白屏与重复提交 | P1 | payment-dev | PLANNED |
| UI-0493 | transaction | 履约交付 | `/seller/orders` | 角色可见性与越权拒绝 | 发货、签收、异常与 SLA | 每个角色只看到可执行动作，服务端二次校验 | P1 | payment-dev | PLANNED |
| UI-0494 | transaction | 履约交付 | `/seller/orders` | 表单校验 / 幂等 / 草稿 | 发货、签收、异常与 SLA | 减少流失与重复数据，提交可重试 | P1 | payment-dev | PLANNED |
| UI-0495 | transaction | 履约交付 | `/seller/orders` | 移动端 / 键盘 / aria | 发货、签收、异常与 SLA | 390px 可用，键盘可达，读屏可理解 | P1 | payment-dev | PLANNED |
| UI-0496 | transaction | 履约交付 | `/seller/orders` | 列表筛选 / 排序 / 分页 | 发货、签收、异常与 SLA | 从海量供给中快速定位，保留筛选状态 | P1 | payment-dev | PLANNED |
| UI-0497 | transaction | 履约交付 | `/seller/orders` | 详情与业务上下文串联 | 发货、签收、异常与 SLA | 从详情直达报价/下单/文件/问题/售后 | P0 | payment-dev | PLANNED |
| UI-0498 | transaction | 履约交付 | `/seller/orders` | 状态机 / 审计 / 回滚 | 发货、签收、异常与 SLA | 状态流转可解释、可追溯、可恢复 | P1 | payment-dev | PLANNED |
| UI-0499 | transaction | 履约交付 | `/seller/orders` | 埋点 / 漏斗 / 指标 | 发货、签收、异常与 SLA | 每个关键动作可计量，支持盈利分析 | P2 | payment-dev | PLANNED |
| UI-0500 | transaction | 履约交付 | `/seller/orders` | API / 文件 / 通知闭环 | 发货、签收、异常与 SLA | 跨端、跨角色、跨系统的数据一致交付 | P2 | payment-dev | PLANNED |
| UI-0501 | finance | 财务首页 | `/finance` | 首屏价值主张与主 CTA | 收入、成本、毛利与现金 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | finance-dev | PLANNED |
| UI-0502 | finance | 财务首页 | `/finance` | 空态 / 错误态 / 加载态 | 收入、成本、毛利与现金 | 异常可恢复，避免白屏与重复提交 | P1 | finance-dev | PLANNED |
| UI-0503 | finance | 财务首页 | `/finance` | 角色可见性与越权拒绝 | 收入、成本、毛利与现金 | 每个角色只看到可执行动作，服务端二次校验 | P1 | finance-dev | PLANNED |
| UI-0504 | finance | 财务首页 | `/finance` | 表单校验 / 幂等 / 草稿 | 收入、成本、毛利与现金 | 减少流失与重复数据，提交可重试 | P1 | finance-dev | PLANNED |
| UI-0505 | finance | 财务首页 | `/finance` | 移动端 / 键盘 / aria | 收入、成本、毛利与现金 | 390px 可用，键盘可达，读屏可理解 | P1 | finance-dev | PLANNED |
| UI-0506 | finance | 财务首页 | `/finance` | 列表筛选 / 排序 / 分页 | 收入、成本、毛利与现金 | 从海量供给中快速定位，保留筛选状态 | P1 | finance-dev | PLANNED |
| UI-0507 | finance | 财务首页 | `/finance` | 详情与业务上下文串联 | 收入、成本、毛利与现金 | 从详情直达报价/下单/文件/问题/售后 | P0 | finance-dev | PLANNED |
| UI-0508 | finance | 财务首页 | `/finance` | 状态机 / 审计 / 回滚 | 收入、成本、毛利与现金 | 状态流转可解释、可追溯、可恢复 | P1 | finance-dev | PLANNED |
| UI-0509 | finance | 财务首页 | `/finance` | 埋点 / 漏斗 / 指标 | 收入、成本、毛利与现金 | 每个关键动作可计量，支持盈利分析 | P2 | finance-dev | PLANNED |
| UI-0510 | finance | 财务首页 | `/finance` | API / 文件 / 通知闭环 | 收入、成本、毛利与现金 | 跨端、跨角色、跨系统的数据一致交付 | P2 | finance-dev | PLANNED |
| UI-0511 | finance | 财务报表 | `/finance/statements` | 首屏价值主张与主 CTA | 利润表、现金流与账龄 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | invoice-tax-dev | PLANNED |
| UI-0512 | finance | 财务报表 | `/finance/statements` | 空态 / 错误态 / 加载态 | 利润表、现金流与账龄 | 异常可恢复，避免白屏与重复提交 | P1 | invoice-tax-dev | PLANNED |
| UI-0513 | finance | 财务报表 | `/finance/statements` | 角色可见性与越权拒绝 | 利润表、现金流与账龄 | 每个角色只看到可执行动作，服务端二次校验 | P1 | invoice-tax-dev | PLANNED |
| UI-0514 | finance | 财务报表 | `/finance/statements` | 表单校验 / 幂等 / 草稿 | 利润表、现金流与账龄 | 减少流失与重复数据，提交可重试 | P1 | invoice-tax-dev | PLANNED |
| UI-0515 | finance | 财务报表 | `/finance/statements` | 移动端 / 键盘 / aria | 利润表、现金流与账龄 | 390px 可用，键盘可达，读屏可理解 | P1 | invoice-tax-dev | PLANNED |
| UI-0516 | finance | 财务报表 | `/finance/statements` | 列表筛选 / 排序 / 分页 | 利润表、现金流与账龄 | 从海量供给中快速定位，保留筛选状态 | P1 | invoice-tax-dev | PLANNED |
| UI-0517 | finance | 财务报表 | `/finance/statements` | 详情与业务上下文串联 | 利润表、现金流与账龄 | 从详情直达报价/下单/文件/问题/售后 | P0 | invoice-tax-dev | PLANNED |
| UI-0518 | finance | 财务报表 | `/finance/statements` | 状态机 / 审计 / 回滚 | 利润表、现金流与账龄 | 状态流转可解释、可追溯、可恢复 | P1 | invoice-tax-dev | PLANNED |
| UI-0519 | finance | 财务报表 | `/finance/statements` | 埋点 / 漏斗 / 指标 | 利润表、现金流与账龄 | 每个关键动作可计量，支持盈利分析 | P2 | invoice-tax-dev | PLANNED |
| UI-0520 | finance | 财务报表 | `/finance/statements` | API / 文件 / 通知闭环 | 利润表、现金流与账龄 | 跨端、跨角色、跨系统的数据一致交付 | P2 | invoice-tax-dev | PLANNED |
| UI-0521 | finance | 总账 | `/finance?as=admin` | 首屏价值主张与主 CTA | 凭证、科目、试算与关账 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | compliance-research | PLANNED |
| UI-0522 | finance | 总账 | `/finance?as=admin` | 空态 / 错误态 / 加载态 | 凭证、科目、试算与关账 | 异常可恢复，避免白屏与重复提交 | P1 | compliance-research | PLANNED |
| UI-0523 | finance | 总账 | `/finance?as=admin` | 角色可见性与越权拒绝 | 凭证、科目、试算与关账 | 每个角色只看到可执行动作，服务端二次校验 | P1 | compliance-research | PLANNED |
| UI-0524 | finance | 总账 | `/finance?as=admin` | 表单校验 / 幂等 / 草稿 | 凭证、科目、试算与关账 | 减少流失与重复数据，提交可重试 | P1 | compliance-research | PLANNED |
| UI-0525 | finance | 总账 | `/finance?as=admin` | 移动端 / 键盘 / aria | 凭证、科目、试算与关账 | 390px 可用，键盘可达，读屏可理解 | P1 | compliance-research | PLANNED |
| UI-0526 | finance | 总账 | `/finance?as=admin` | 列表筛选 / 排序 / 分页 | 凭证、科目、试算与关账 | 从海量供给中快速定位，保留筛选状态 | P1 | compliance-research | PLANNED |
| UI-0527 | finance | 总账 | `/finance?as=admin` | 详情与业务上下文串联 | 凭证、科目、试算与关账 | 从详情直达报价/下单/文件/问题/售后 | P0 | compliance-research | PLANNED |
| UI-0528 | finance | 总账 | `/finance?as=admin` | 状态机 / 审计 / 回滚 | 凭证、科目、试算与关账 | 状态流转可解释、可追溯、可恢复 | P1 | compliance-research | PLANNED |
| UI-0529 | finance | 总账 | `/finance?as=admin` | 埋点 / 漏斗 / 指标 | 凭证、科目、试算与关账 | 每个关键动作可计量，支持盈利分析 | P2 | compliance-research | PLANNED |
| UI-0530 | finance | 总账 | `/finance?as=admin` | API / 文件 / 通知闭环 | 凭证、科目、试算与关账 | 跨端、跨角色、跨系统的数据一致交付 | P2 | compliance-research | PLANNED |
| UI-0531 | finance | 对账中心 | `/finance` | 首屏价值主张与主 CTA | 支付/结算/发票对账 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | finance-dev | PLANNED |
| UI-0532 | finance | 对账中心 | `/finance` | 空态 / 错误态 / 加载态 | 支付/结算/发票对账 | 异常可恢复，避免白屏与重复提交 | P1 | finance-dev | PLANNED |
| UI-0533 | finance | 对账中心 | `/finance` | 角色可见性与越权拒绝 | 支付/结算/发票对账 | 每个角色只看到可执行动作，服务端二次校验 | P1 | finance-dev | PLANNED |
| UI-0534 | finance | 对账中心 | `/finance` | 表单校验 / 幂等 / 草稿 | 支付/结算/发票对账 | 减少流失与重复数据，提交可重试 | P1 | finance-dev | PLANNED |
| UI-0535 | finance | 对账中心 | `/finance` | 移动端 / 键盘 / aria | 支付/结算/发票对账 | 390px 可用，键盘可达，读屏可理解 | P1 | finance-dev | PLANNED |
| UI-0536 | finance | 对账中心 | `/finance` | 列表筛选 / 排序 / 分页 | 支付/结算/发票对账 | 从海量供给中快速定位，保留筛选状态 | P1 | finance-dev | PLANNED |
| UI-0537 | finance | 对账中心 | `/finance` | 详情与业务上下文串联 | 支付/结算/发票对账 | 从详情直达报价/下单/文件/问题/售后 | P0 | finance-dev | PLANNED |
| UI-0538 | finance | 对账中心 | `/finance` | 状态机 / 审计 / 回滚 | 支付/结算/发票对账 | 状态流转可解释、可追溯、可恢复 | P1 | finance-dev | PLANNED |
| UI-0539 | finance | 对账中心 | `/finance` | 埋点 / 漏斗 / 指标 | 支付/结算/发票对账 | 每个关键动作可计量，支持盈利分析 | P2 | finance-dev | PLANNED |
| UI-0540 | finance | 对账中心 | `/finance` | API / 文件 / 通知闭环 | 支付/结算/发票对账 | 跨端、跨角色、跨系统的数据一致交付 | P2 | finance-dev | PLANNED |
| UI-0541 | finance | 佣金规则 | `/admin/commission` | 首屏价值主张与主 CTA | 费率、品类、卖家类型与版本 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | invoice-tax-dev | PLANNED |
| UI-0542 | finance | 佣金规则 | `/admin/commission` | 空态 / 错误态 / 加载态 | 费率、品类、卖家类型与版本 | 异常可恢复，避免白屏与重复提交 | P1 | invoice-tax-dev | PLANNED |
| UI-0543 | finance | 佣金规则 | `/admin/commission` | 角色可见性与越权拒绝 | 费率、品类、卖家类型与版本 | 每个角色只看到可执行动作，服务端二次校验 | P1 | invoice-tax-dev | PLANNED |
| UI-0544 | finance | 佣金规则 | `/admin/commission` | 表单校验 / 幂等 / 草稿 | 费率、品类、卖家类型与版本 | 减少流失与重复数据，提交可重试 | P1 | invoice-tax-dev | PLANNED |
| UI-0545 | finance | 佣金规则 | `/admin/commission` | 移动端 / 键盘 / aria | 费率、品类、卖家类型与版本 | 390px 可用，键盘可达，读屏可理解 | P1 | invoice-tax-dev | PLANNED |
| UI-0546 | finance | 佣金规则 | `/admin/commission` | 列表筛选 / 排序 / 分页 | 费率、品类、卖家类型与版本 | 从海量供给中快速定位，保留筛选状态 | P1 | invoice-tax-dev | PLANNED |
| UI-0547 | finance | 佣金规则 | `/admin/commission` | 详情与业务上下文串联 | 费率、品类、卖家类型与版本 | 从详情直达报价/下单/文件/问题/售后 | P0 | invoice-tax-dev | PLANNED |
| UI-0548 | finance | 佣金规则 | `/admin/commission` | 状态机 / 审计 / 回滚 | 费率、品类、卖家类型与版本 | 状态流转可解释、可追溯、可恢复 | P1 | invoice-tax-dev | PLANNED |
| UI-0549 | finance | 佣金规则 | `/admin/commission` | 埋点 / 漏斗 / 指标 | 费率、品类、卖家类型与版本 | 每个关键动作可计量，支持盈利分析 | P2 | invoice-tax-dev | PLANNED |
| UI-0550 | finance | 佣金规则 | `/admin/commission` | API / 文件 / 通知闭环 | 费率、品类、卖家类型与版本 | 跨端、跨角色、跨系统的数据一致交付 | P2 | invoice-tax-dev | PLANNED |
| UI-0551 | finance | 信用账期 | `/finance/credit` | 首屏价值主张与主 CTA | 额度、账期、逾期与冻结 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | compliance-research | PLANNED |
| UI-0552 | finance | 信用账期 | `/finance/credit` | 空态 / 错误态 / 加载态 | 额度、账期、逾期与冻结 | 异常可恢复，避免白屏与重复提交 | P1 | compliance-research | PLANNED |
| UI-0553 | finance | 信用账期 | `/finance/credit` | 角色可见性与越权拒绝 | 额度、账期、逾期与冻结 | 每个角色只看到可执行动作，服务端二次校验 | P1 | compliance-research | PLANNED |
| UI-0554 | finance | 信用账期 | `/finance/credit` | 表单校验 / 幂等 / 草稿 | 额度、账期、逾期与冻结 | 减少流失与重复数据，提交可重试 | P1 | compliance-research | PLANNED |
| UI-0555 | finance | 信用账期 | `/finance/credit` | 移动端 / 键盘 / aria | 额度、账期、逾期与冻结 | 390px 可用，键盘可达，读屏可理解 | P1 | compliance-research | PLANNED |
| UI-0556 | finance | 信用账期 | `/finance/credit` | 列表筛选 / 排序 / 分页 | 额度、账期、逾期与冻结 | 从海量供给中快速定位，保留筛选状态 | P1 | compliance-research | PLANNED |
| UI-0557 | finance | 信用账期 | `/finance/credit` | 详情与业务上下文串联 | 额度、账期、逾期与冻结 | 从详情直达报价/下单/文件/问题/售后 | P0 | compliance-research | PLANNED |
| UI-0558 | finance | 信用账期 | `/finance/credit` | 状态机 / 审计 / 回滚 | 额度、账期、逾期与冻结 | 状态流转可解释、可追溯、可恢复 | P1 | compliance-research | PLANNED |
| UI-0559 | finance | 信用账期 | `/finance/credit` | 埋点 / 漏斗 / 指标 | 额度、账期、逾期与冻结 | 每个关键动作可计量，支持盈利分析 | P2 | compliance-research | PLANNED |
| UI-0560 | finance | 信用账期 | `/finance/credit` | API / 文件 / 通知闭环 | 额度、账期、逾期与冻结 | 跨端、跨角色、跨系统的数据一致交付 | P2 | compliance-research | PLANNED |
| UI-0561 | finance | 发票税务 | `/finance/statements` | 首屏价值主张与主 CTA | 税率、发票、红冲与合规 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | finance-dev | PLANNED |
| UI-0562 | finance | 发票税务 | `/finance/statements` | 空态 / 错误态 / 加载态 | 税率、发票、红冲与合规 | 异常可恢复，避免白屏与重复提交 | P1 | finance-dev | PLANNED |
| UI-0563 | finance | 发票税务 | `/finance/statements` | 角色可见性与越权拒绝 | 税率、发票、红冲与合规 | 每个角色只看到可执行动作，服务端二次校验 | P1 | finance-dev | PLANNED |
| UI-0564 | finance | 发票税务 | `/finance/statements` | 表单校验 / 幂等 / 草稿 | 税率、发票、红冲与合规 | 减少流失与重复数据，提交可重试 | P1 | finance-dev | PLANNED |
| UI-0565 | finance | 发票税务 | `/finance/statements` | 移动端 / 键盘 / aria | 税率、发票、红冲与合规 | 390px 可用，键盘可达，读屏可理解 | P1 | finance-dev | PLANNED |
| UI-0566 | finance | 发票税务 | `/finance/statements` | 列表筛选 / 排序 / 分页 | 税率、发票、红冲与合规 | 从海量供给中快速定位，保留筛选状态 | P1 | finance-dev | PLANNED |
| UI-0567 | finance | 发票税务 | `/finance/statements` | 详情与业务上下文串联 | 税率、发票、红冲与合规 | 从详情直达报价/下单/文件/问题/售后 | P0 | finance-dev | PLANNED |
| UI-0568 | finance | 发票税务 | `/finance/statements` | 状态机 / 审计 / 回滚 | 税率、发票、红冲与合规 | 状态流转可解释、可追溯、可恢复 | P1 | finance-dev | PLANNED |
| UI-0569 | finance | 发票税务 | `/finance/statements` | 埋点 / 漏斗 / 指标 | 税率、发票、红冲与合规 | 每个关键动作可计量，支持盈利分析 | P2 | finance-dev | PLANNED |
| UI-0570 | finance | 发票税务 | `/finance/statements` | API / 文件 / 通知闭环 | 税率、发票、红冲与合规 | 跨端、跨角色、跨系统的数据一致交付 | P2 | finance-dev | PLANNED |
| UI-0571 | finance | 结算计划 | `/finance/settlements` | 首屏价值主张与主 CTA | 账期、批次、放款与失败 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | invoice-tax-dev | PLANNED |
| UI-0572 | finance | 结算计划 | `/finance/settlements` | 空态 / 错误态 / 加载态 | 账期、批次、放款与失败 | 异常可恢复，避免白屏与重复提交 | P1 | invoice-tax-dev | PLANNED |
| UI-0573 | finance | 结算计划 | `/finance/settlements` | 角色可见性与越权拒绝 | 账期、批次、放款与失败 | 每个角色只看到可执行动作，服务端二次校验 | P1 | invoice-tax-dev | PLANNED |
| UI-0574 | finance | 结算计划 | `/finance/settlements` | 表单校验 / 幂等 / 草稿 | 账期、批次、放款与失败 | 减少流失与重复数据，提交可重试 | P1 | invoice-tax-dev | PLANNED |
| UI-0575 | finance | 结算计划 | `/finance/settlements` | 移动端 / 键盘 / aria | 账期、批次、放款与失败 | 390px 可用，键盘可达，读屏可理解 | P1 | invoice-tax-dev | PLANNED |
| UI-0576 | finance | 结算计划 | `/finance/settlements` | 列表筛选 / 排序 / 分页 | 账期、批次、放款与失败 | 从海量供给中快速定位，保留筛选状态 | P1 | invoice-tax-dev | PLANNED |
| UI-0577 | finance | 结算计划 | `/finance/settlements` | 详情与业务上下文串联 | 账期、批次、放款与失败 | 从详情直达报价/下单/文件/问题/售后 | P0 | invoice-tax-dev | PLANNED |
| UI-0578 | finance | 结算计划 | `/finance/settlements` | 状态机 / 审计 / 回滚 | 账期、批次、放款与失败 | 状态流转可解释、可追溯、可恢复 | P1 | invoice-tax-dev | PLANNED |
| UI-0579 | finance | 结算计划 | `/finance/settlements` | 埋点 / 漏斗 / 指标 | 账期、批次、放款与失败 | 每个关键动作可计量，支持盈利分析 | P2 | invoice-tax-dev | PLANNED |
| UI-0580 | finance | 结算计划 | `/finance/settlements` | API / 文件 / 通知闭环 | 账期、批次、放款与失败 | 跨端、跨角色、跨系统的数据一致交付 | P2 | invoice-tax-dev | PLANNED |
| UI-0581 | finance | 成本模型 | `/admin/commission` | 首屏价值主张与主 CTA | 履约、质检、支付与获客成本 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | compliance-research | PLANNED |
| UI-0582 | finance | 成本模型 | `/admin/commission` | 空态 / 错误态 / 加载态 | 履约、质检、支付与获客成本 | 异常可恢复，避免白屏与重复提交 | P1 | compliance-research | PLANNED |
| UI-0583 | finance | 成本模型 | `/admin/commission` | 角色可见性与越权拒绝 | 履约、质检、支付与获客成本 | 每个角色只看到可执行动作，服务端二次校验 | P1 | compliance-research | PLANNED |
| UI-0584 | finance | 成本模型 | `/admin/commission` | 表单校验 / 幂等 / 草稿 | 履约、质检、支付与获客成本 | 减少流失与重复数据，提交可重试 | P1 | compliance-research | PLANNED |
| UI-0585 | finance | 成本模型 | `/admin/commission` | 移动端 / 键盘 / aria | 履约、质检、支付与获客成本 | 390px 可用，键盘可达，读屏可理解 | P1 | compliance-research | PLANNED |
| UI-0586 | finance | 成本模型 | `/admin/commission` | 列表筛选 / 排序 / 分页 | 履约、质检、支付与获客成本 | 从海量供给中快速定位，保留筛选状态 | P1 | compliance-research | PLANNED |
| UI-0587 | finance | 成本模型 | `/admin/commission` | 详情与业务上下文串联 | 履约、质检、支付与获客成本 | 从详情直达报价/下单/文件/问题/售后 | P0 | compliance-research | PLANNED |
| UI-0588 | finance | 成本模型 | `/admin/commission` | 状态机 / 审计 / 回滚 | 履约、质检、支付与获客成本 | 状态流转可解释、可追溯、可恢复 | P1 | compliance-research | PLANNED |
| UI-0589 | finance | 成本模型 | `/admin/commission` | 埋点 / 漏斗 / 指标 | 履约、质检、支付与获客成本 | 每个关键动作可计量，支持盈利分析 | P2 | compliance-research | PLANNED |
| UI-0590 | finance | 成本模型 | `/admin/commission` | API / 文件 / 通知闭环 | 履约、质检、支付与获客成本 | 跨端、跨角色、跨系统的数据一致交付 | P2 | compliance-research | PLANNED |
| UI-0591 | finance | 盈利驾驶舱 | `/admin/profitability` | 首屏价值主张与主 CTA | 贡献毛利、take rate 与敏感性 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | finance-dev | PLANNED |
| UI-0592 | finance | 盈利驾驶舱 | `/admin/profitability` | 空态 / 错误态 / 加载态 | 贡献毛利、take rate 与敏感性 | 异常可恢复，避免白屏与重复提交 | P1 | finance-dev | PLANNED |
| UI-0593 | finance | 盈利驾驶舱 | `/admin/profitability` | 角色可见性与越权拒绝 | 贡献毛利、take rate 与敏感性 | 每个角色只看到可执行动作，服务端二次校验 | P1 | finance-dev | PLANNED |
| UI-0594 | finance | 盈利驾驶舱 | `/admin/profitability` | 表单校验 / 幂等 / 草稿 | 贡献毛利、take rate 与敏感性 | 减少流失与重复数据，提交可重试 | P1 | finance-dev | PLANNED |
| UI-0595 | finance | 盈利驾驶舱 | `/admin/profitability` | 移动端 / 键盘 / aria | 贡献毛利、take rate 与敏感性 | 390px 可用，键盘可达，读屏可理解 | P1 | finance-dev | PLANNED |
| UI-0596 | finance | 盈利驾驶舱 | `/admin/profitability` | 列表筛选 / 排序 / 分页 | 贡献毛利、take rate 与敏感性 | 从海量供给中快速定位，保留筛选状态 | P1 | finance-dev | PLANNED |
| UI-0597 | finance | 盈利驾驶舱 | `/admin/profitability` | 详情与业务上下文串联 | 贡献毛利、take rate 与敏感性 | 从详情直达报价/下单/文件/问题/售后 | P0 | finance-dev | PLANNED |
| UI-0598 | finance | 盈利驾驶舱 | `/admin/profitability` | 状态机 / 审计 / 回滚 | 贡献毛利、take rate 与敏感性 | 状态流转可解释、可追溯、可恢复 | P1 | finance-dev | PLANNED |
| UI-0599 | finance | 盈利驾驶舱 | `/admin/profitability` | 埋点 / 漏斗 / 指标 | 贡献毛利、take rate 与敏感性 | 每个关键动作可计量，支持盈利分析 | P2 | finance-dev | PLANNED |
| UI-0600 | finance | 盈利驾驶舱 | `/admin/profitability` | API / 文件 / 通知闭环 | 贡献毛利、take rate 与敏感性 | 跨端、跨角色、跨系统的数据一致交付 | P2 | finance-dev | PLANNED |
| UI-0601 | quality | 质检看板 | `/qc/{id}` | 首屏价值主张与主 CTA | 待检、超时、合格率与责任 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | supply-auditor | PLANNED |
| UI-0602 | quality | 质检看板 | `/qc/{id}` | 空态 / 错误态 / 加载态 | 待检、超时、合格率与责任 | 异常可恢复，避免白屏与重复提交 | P1 | supply-auditor | PLANNED |
| UI-0603 | quality | 质检看板 | `/qc/{id}` | 角色可见性与越权拒绝 | 待检、超时、合格率与责任 | 每个角色只看到可执行动作，服务端二次校验 | P1 | supply-auditor | PLANNED |
| UI-0604 | quality | 质检看板 | `/qc/{id}` | 表单校验 / 幂等 / 草稿 | 待检、超时、合格率与责任 | 减少流失与重复数据，提交可重试 | P1 | supply-auditor | PLANNED |
| UI-0605 | quality | 质检看板 | `/qc/{id}` | 移动端 / 键盘 / aria | 待检、超时、合格率与责任 | 390px 可用，键盘可达，读屏可理解 | P1 | supply-auditor | PLANNED |
| UI-0606 | quality | 质检看板 | `/qc/{id}` | 列表筛选 / 排序 / 分页 | 待检、超时、合格率与责任 | 从海量供给中快速定位，保留筛选状态 | P1 | supply-auditor | PLANNED |
| UI-0607 | quality | 质检看板 | `/qc/{id}` | 详情与业务上下文串联 | 待检、超时、合格率与责任 | 从详情直达报价/下单/文件/问题/售后 | P0 | supply-auditor | PLANNED |
| UI-0608 | quality | 质检看板 | `/qc/{id}` | 状态机 / 审计 / 回滚 | 待检、超时、合格率与责任 | 状态流转可解释、可追溯、可恢复 | P1 | supply-auditor | PLANNED |
| UI-0609 | quality | 质检看板 | `/qc/{id}` | 埋点 / 漏斗 / 指标 | 待检、超时、合格率与责任 | 每个关键动作可计量，支持盈利分析 | P2 | supply-auditor | PLANNED |
| UI-0610 | quality | 质检看板 | `/qc/{id}` | API / 文件 / 通知闭环 | 待检、超时、合格率与责任 | 跨端、跨角色、跨系统的数据一致交付 | P2 | supply-auditor | PLANNED |
| UI-0611 | quality | 质检任务 | `/qc/{id}` | 首屏价值主张与主 CTA | SOP、检测项、照片与结论 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | test-architect | PLANNED |
| UI-0612 | quality | 质检任务 | `/qc/{id}` | 空态 / 错误态 / 加载态 | SOP、检测项、照片与结论 | 异常可恢复，避免白屏与重复提交 | P1 | test-architect | PLANNED |
| UI-0613 | quality | 质检任务 | `/qc/{id}` | 角色可见性与越权拒绝 | SOP、检测项、照片与结论 | 每个角色只看到可执行动作，服务端二次校验 | P1 | test-architect | PLANNED |
| UI-0614 | quality | 质检任务 | `/qc/{id}` | 表单校验 / 幂等 / 草稿 | SOP、检测项、照片与结论 | 减少流失与重复数据，提交可重试 | P1 | test-architect | PLANNED |
| UI-0615 | quality | 质检任务 | `/qc/{id}` | 移动端 / 键盘 / aria | SOP、检测项、照片与结论 | 390px 可用，键盘可达，读屏可理解 | P1 | test-architect | PLANNED |
| UI-0616 | quality | 质检任务 | `/qc/{id}` | 列表筛选 / 排序 / 分页 | SOP、检测项、照片与结论 | 从海量供给中快速定位，保留筛选状态 | P1 | test-architect | PLANNED |
| UI-0617 | quality | 质检任务 | `/qc/{id}` | 详情与业务上下文串联 | SOP、检测项、照片与结论 | 从详情直达报价/下单/文件/问题/售后 | P0 | test-architect | PLANNED |
| UI-0618 | quality | 质检任务 | `/qc/{id}` | 状态机 / 审计 / 回滚 | SOP、检测项、照片与结论 | 状态流转可解释、可追溯、可恢复 | P1 | test-architect | PLANNED |
| UI-0619 | quality | 质检任务 | `/qc/{id}` | 埋点 / 漏斗 / 指标 | SOP、检测项、照片与结论 | 每个关键动作可计量，支持盈利分析 | P2 | test-architect | PLANNED |
| UI-0620 | quality | 质检任务 | `/qc/{id}` | API / 文件 / 通知闭环 | SOP、检测项、照片与结论 | 跨端、跨角色、跨系统的数据一致交付 | P2 | test-architect | PLANNED |
| UI-0621 | quality | 质检报告 | `/qc/{id}` | 首屏价值主张与主 CTA | 报告、二维码、归档与分享 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | biz-auditor | PLANNED |
| UI-0622 | quality | 质检报告 | `/qc/{id}` | 空态 / 错误态 / 加载态 | 报告、二维码、归档与分享 | 异常可恢复，避免白屏与重复提交 | P1 | biz-auditor | PLANNED |
| UI-0623 | quality | 质检报告 | `/qc/{id}` | 角色可见性与越权拒绝 | 报告、二维码、归档与分享 | 每个角色只看到可执行动作，服务端二次校验 | P1 | biz-auditor | PLANNED |
| UI-0624 | quality | 质检报告 | `/qc/{id}` | 表单校验 / 幂等 / 草稿 | 报告、二维码、归档与分享 | 减少流失与重复数据，提交可重试 | P1 | biz-auditor | PLANNED |
| UI-0625 | quality | 质检报告 | `/qc/{id}` | 移动端 / 键盘 / aria | 报告、二维码、归档与分享 | 390px 可用，键盘可达，读屏可理解 | P1 | biz-auditor | PLANNED |
| UI-0626 | quality | 质检报告 | `/qc/{id}` | 列表筛选 / 排序 / 分页 | 报告、二维码、归档与分享 | 从海量供给中快速定位，保留筛选状态 | P1 | biz-auditor | PLANNED |
| UI-0627 | quality | 质检报告 | `/qc/{id}` | 详情与业务上下文串联 | 报告、二维码、归档与分享 | 从详情直达报价/下单/文件/问题/售后 | P0 | biz-auditor | PLANNED |
| UI-0628 | quality | 质检报告 | `/qc/{id}` | 状态机 / 审计 / 回滚 | 报告、二维码、归档与分享 | 状态流转可解释、可追溯、可恢复 | P1 | biz-auditor | PLANNED |
| UI-0629 | quality | 质检报告 | `/qc/{id}` | 埋点 / 漏斗 / 指标 | 报告、二维码、归档与分享 | 每个关键动作可计量，支持盈利分析 | P2 | biz-auditor | PLANNED |
| UI-0630 | quality | 质检报告 | `/qc/{id}` | API / 文件 / 通知闭环 | 报告、二维码、归档与分享 | 跨端、跨角色、跨系统的数据一致交付 | P2 | biz-auditor | PLANNED |
| UI-0631 | quality | 来料检验 | `/qc/{id}` | 首屏价值主张与主 CTA | 批次、抽样、AQL 与让步 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | supply-auditor | PLANNED |
| UI-0632 | quality | 来料检验 | `/qc/{id}` | 空态 / 错误态 / 加载态 | 批次、抽样、AQL 与让步 | 异常可恢复，避免白屏与重复提交 | P1 | supply-auditor | PLANNED |
| UI-0633 | quality | 来料检验 | `/qc/{id}` | 角色可见性与越权拒绝 | 批次、抽样、AQL 与让步 | 每个角色只看到可执行动作，服务端二次校验 | P1 | supply-auditor | PLANNED |
| UI-0634 | quality | 来料检验 | `/qc/{id}` | 表单校验 / 幂等 / 草稿 | 批次、抽样、AQL 与让步 | 减少流失与重复数据，提交可重试 | P1 | supply-auditor | PLANNED |
| UI-0635 | quality | 来料检验 | `/qc/{id}` | 移动端 / 键盘 / aria | 批次、抽样、AQL 与让步 | 390px 可用，键盘可达，读屏可理解 | P1 | supply-auditor | PLANNED |
| UI-0636 | quality | 来料检验 | `/qc/{id}` | 列表筛选 / 排序 / 分页 | 批次、抽样、AQL 与让步 | 从海量供给中快速定位，保留筛选状态 | P1 | supply-auditor | PLANNED |
| UI-0637 | quality | 来料检验 | `/qc/{id}` | 详情与业务上下文串联 | 批次、抽样、AQL 与让步 | 从详情直达报价/下单/文件/问题/售后 | P0 | supply-auditor | PLANNED |
| UI-0638 | quality | 来料检验 | `/qc/{id}` | 状态机 / 审计 / 回滚 | 批次、抽样、AQL 与让步 | 状态流转可解释、可追溯、可恢复 | P1 | supply-auditor | PLANNED |
| UI-0639 | quality | 来料检验 | `/qc/{id}` | 埋点 / 漏斗 / 指标 | 批次、抽样、AQL 与让步 | 每个关键动作可计量，支持盈利分析 | P2 | supply-auditor | PLANNED |
| UI-0640 | quality | 来料检验 | `/qc/{id}` | API / 文件 / 通知闭环 | 批次、抽样、AQL 与让步 | 跨端、跨角色、跨系统的数据一致交付 | P2 | supply-auditor | PLANNED |
| UI-0641 | quality | 批次追溯 | `/trace` | 首屏价值主张与主 CTA | 批次、供应商、质检、流向 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | test-architect | PLANNED |
| UI-0642 | quality | 批次追溯 | `/trace` | 空态 / 错误态 / 加载态 | 批次、供应商、质检、流向 | 异常可恢复，避免白屏与重复提交 | P1 | test-architect | PLANNED |
| UI-0643 | quality | 批次追溯 | `/trace` | 角色可见性与越权拒绝 | 批次、供应商、质检、流向 | 每个角色只看到可执行动作，服务端二次校验 | P1 | test-architect | PLANNED |
| UI-0644 | quality | 批次追溯 | `/trace` | 表单校验 / 幂等 / 草稿 | 批次、供应商、质检、流向 | 减少流失与重复数据，提交可重试 | P1 | test-architect | PLANNED |
| UI-0645 | quality | 批次追溯 | `/trace` | 移动端 / 键盘 / aria | 批次、供应商、质检、流向 | 390px 可用，键盘可达，读屏可理解 | P1 | test-architect | PLANNED |
| UI-0646 | quality | 批次追溯 | `/trace` | 列表筛选 / 排序 / 分页 | 批次、供应商、质检、流向 | 从海量供给中快速定位，保留筛选状态 | P1 | test-architect | PLANNED |
| UI-0647 | quality | 批次追溯 | `/trace` | 详情与业务上下文串联 | 批次、供应商、质检、流向 | 从详情直达报价/下单/文件/问题/售后 | P0 | test-architect | PLANNED |
| UI-0648 | quality | 批次追溯 | `/trace` | 状态机 / 审计 / 回滚 | 批次、供应商、质检、流向 | 状态流转可解释、可追溯、可恢复 | P1 | test-architect | PLANNED |
| UI-0649 | quality | 批次追溯 | `/trace` | 埋点 / 漏斗 / 指标 | 批次、供应商、质检、流向 | 每个关键动作可计量，支持盈利分析 | P2 | test-architect | PLANNED |
| UI-0650 | quality | 批次追溯 | `/trace` | API / 文件 / 通知闭环 | 批次、供应商、质检、流向 | 跨端、跨角色、跨系统的数据一致交付 | P2 | test-architect | PLANNED |
| UI-0651 | quality | 不合格处置 | `/qc/{id}` | 首屏价值主张与主 CTA | 返工、退货、索赔与预防 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | biz-auditor | PLANNED |
| UI-0652 | quality | 不合格处置 | `/qc/{id}` | 空态 / 错误态 / 加载态 | 返工、退货、索赔与预防 | 异常可恢复，避免白屏与重复提交 | P1 | biz-auditor | PLANNED |
| UI-0653 | quality | 不合格处置 | `/qc/{id}` | 角色可见性与越权拒绝 | 返工、退货、索赔与预防 | 每个角色只看到可执行动作，服务端二次校验 | P1 | biz-auditor | PLANNED |
| UI-0654 | quality | 不合格处置 | `/qc/{id}` | 表单校验 / 幂等 / 草稿 | 返工、退货、索赔与预防 | 减少流失与重复数据，提交可重试 | P1 | biz-auditor | PLANNED |
| UI-0655 | quality | 不合格处置 | `/qc/{id}` | 移动端 / 键盘 / aria | 返工、退货、索赔与预防 | 390px 可用，键盘可达，读屏可理解 | P1 | biz-auditor | PLANNED |
| UI-0656 | quality | 不合格处置 | `/qc/{id}` | 列表筛选 / 排序 / 分页 | 返工、退货、索赔与预防 | 从海量供给中快速定位，保留筛选状态 | P1 | biz-auditor | PLANNED |
| UI-0657 | quality | 不合格处置 | `/qc/{id}` | 详情与业务上下文串联 | 返工、退货、索赔与预防 | 从详情直达报价/下单/文件/问题/售后 | P0 | biz-auditor | PLANNED |
| UI-0658 | quality | 不合格处置 | `/qc/{id}` | 状态机 / 审计 / 回滚 | 返工、退货、索赔与预防 | 状态流转可解释、可追溯、可恢复 | P1 | biz-auditor | PLANNED |
| UI-0659 | quality | 不合格处置 | `/qc/{id}` | 埋点 / 漏斗 / 指标 | 返工、退货、索赔与预防 | 每个关键动作可计量，支持盈利分析 | P2 | biz-auditor | PLANNED |
| UI-0660 | quality | 不合格处置 | `/qc/{id}` | API / 文件 / 通知闭环 | 返工、退货、索赔与预防 | 跨端、跨角色、跨系统的数据一致交付 | P2 | biz-auditor | PLANNED |
| UI-0661 | quality | 供应商评分 | `/suppliers` | 首屏价值主张与主 CTA | 质量、交期、价格与服务 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | supply-auditor | PLANNED |
| UI-0662 | quality | 供应商评分 | `/suppliers` | 空态 / 错误态 / 加载态 | 质量、交期、价格与服务 | 异常可恢复，避免白屏与重复提交 | P1 | supply-auditor | PLANNED |
| UI-0663 | quality | 供应商评分 | `/suppliers` | 角色可见性与越权拒绝 | 质量、交期、价格与服务 | 每个角色只看到可执行动作，服务端二次校验 | P1 | supply-auditor | PLANNED |
| UI-0664 | quality | 供应商评分 | `/suppliers` | 表单校验 / 幂等 / 草稿 | 质量、交期、价格与服务 | 减少流失与重复数据，提交可重试 | P1 | supply-auditor | PLANNED |
| UI-0665 | quality | 供应商评分 | `/suppliers` | 移动端 / 键盘 / aria | 质量、交期、价格与服务 | 390px 可用，键盘可达，读屏可理解 | P1 | supply-auditor | PLANNED |
| UI-0666 | quality | 供应商评分 | `/suppliers` | 列表筛选 / 排序 / 分页 | 质量、交期、价格与服务 | 从海量供给中快速定位，保留筛选状态 | P1 | supply-auditor | PLANNED |
| UI-0667 | quality | 供应商评分 | `/suppliers` | 详情与业务上下文串联 | 质量、交期、价格与服务 | 从详情直达报价/下单/文件/问题/售后 | P0 | supply-auditor | PLANNED |
| UI-0668 | quality | 供应商评分 | `/suppliers` | 状态机 / 审计 / 回滚 | 质量、交期、价格与服务 | 状态流转可解释、可追溯、可恢复 | P1 | supply-auditor | PLANNED |
| UI-0669 | quality | 供应商评分 | `/suppliers` | 埋点 / 漏斗 / 指标 | 质量、交期、价格与服务 | 每个关键动作可计量，支持盈利分析 | P2 | supply-auditor | PLANNED |
| UI-0670 | quality | 供应商评分 | `/suppliers` | API / 文件 / 通知闭环 | 质量、交期、价格与服务 | 跨端、跨角色、跨系统的数据一致交付 | P2 | supply-auditor | PLANNED |
| UI-0671 | quality | 退货质检 | `/buyer/after-sales` | 首屏价值主张与主 CTA | 退货原因、检测与责任 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | test-architect | PLANNED |
| UI-0672 | quality | 退货质检 | `/buyer/after-sales` | 空态 / 错误态 / 加载态 | 退货原因、检测与责任 | 异常可恢复，避免白屏与重复提交 | P1 | test-architect | PLANNED |
| UI-0673 | quality | 退货质检 | `/buyer/after-sales` | 角色可见性与越权拒绝 | 退货原因、检测与责任 | 每个角色只看到可执行动作，服务端二次校验 | P1 | test-architect | PLANNED |
| UI-0674 | quality | 退货质检 | `/buyer/after-sales` | 表单校验 / 幂等 / 草稿 | 退货原因、检测与责任 | 减少流失与重复数据，提交可重试 | P1 | test-architect | PLANNED |
| UI-0675 | quality | 退货质检 | `/buyer/after-sales` | 移动端 / 键盘 / aria | 退货原因、检测与责任 | 390px 可用，键盘可达，读屏可理解 | P1 | test-architect | PLANNED |
| UI-0676 | quality | 退货质检 | `/buyer/after-sales` | 列表筛选 / 排序 / 分页 | 退货原因、检测与责任 | 从海量供给中快速定位，保留筛选状态 | P1 | test-architect | PLANNED |
| UI-0677 | quality | 退货质检 | `/buyer/after-sales` | 详情与业务上下文串联 | 退货原因、检测与责任 | 从详情直达报价/下单/文件/问题/售后 | P0 | test-architect | PLANNED |
| UI-0678 | quality | 退货质检 | `/buyer/after-sales` | 状态机 / 审计 / 回滚 | 退货原因、检测与责任 | 状态流转可解释、可追溯、可恢复 | P1 | test-architect | PLANNED |
| UI-0679 | quality | 退货质检 | `/buyer/after-sales` | 埋点 / 漏斗 / 指标 | 退货原因、检测与责任 | 每个关键动作可计量，支持盈利分析 | P2 | test-architect | PLANNED |
| UI-0680 | quality | 退货质检 | `/buyer/after-sales` | API / 文件 / 通知闭环 | 退货原因、检测与责任 | 跨端、跨角色、跨系统的数据一致交付 | P2 | test-architect | PLANNED |
| UI-0681 | quality | 认证证书 | `/p/{id}` | 首屏价值主张与主 CTA | 证书、有效期与验真 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | biz-auditor | PLANNED |
| UI-0682 | quality | 认证证书 | `/p/{id}` | 空态 / 错误态 / 加载态 | 证书、有效期与验真 | 异常可恢复，避免白屏与重复提交 | P1 | biz-auditor | PLANNED |
| UI-0683 | quality | 认证证书 | `/p/{id}` | 角色可见性与越权拒绝 | 证书、有效期与验真 | 每个角色只看到可执行动作，服务端二次校验 | P1 | biz-auditor | PLANNED |
| UI-0684 | quality | 认证证书 | `/p/{id}` | 表单校验 / 幂等 / 草稿 | 证书、有效期与验真 | 减少流失与重复数据，提交可重试 | P1 | biz-auditor | PLANNED |
| UI-0685 | quality | 认证证书 | `/p/{id}` | 移动端 / 键盘 / aria | 证书、有效期与验真 | 390px 可用，键盘可达，读屏可理解 | P1 | biz-auditor | PLANNED |
| UI-0686 | quality | 认证证书 | `/p/{id}` | 列表筛选 / 排序 / 分页 | 证书、有效期与验真 | 从海量供给中快速定位，保留筛选状态 | P1 | biz-auditor | PLANNED |
| UI-0687 | quality | 认证证书 | `/p/{id}` | 详情与业务上下文串联 | 证书、有效期与验真 | 从详情直达报价/下单/文件/问题/售后 | P0 | biz-auditor | PLANNED |
| UI-0688 | quality | 认证证书 | `/p/{id}` | 状态机 / 审计 / 回滚 | 证书、有效期与验真 | 状态流转可解释、可追溯、可恢复 | P1 | biz-auditor | PLANNED |
| UI-0689 | quality | 认证证书 | `/p/{id}` | 埋点 / 漏斗 / 指标 | 证书、有效期与验真 | 每个关键动作可计量，支持盈利分析 | P2 | biz-auditor | PLANNED |
| UI-0690 | quality | 认证证书 | `/p/{id}` | API / 文件 / 通知闭环 | 证书、有效期与验真 | 跨端、跨角色、跨系统的数据一致交付 | P2 | biz-auditor | PLANNED |
| UI-0691 | quality | 质量分析 | `/analytics` | 首屏价值主张与主 CTA | 缺陷分布、趋势与改进 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | supply-auditor | PLANNED |
| UI-0692 | quality | 质量分析 | `/analytics` | 空态 / 错误态 / 加载态 | 缺陷分布、趋势与改进 | 异常可恢复，避免白屏与重复提交 | P1 | supply-auditor | PLANNED |
| UI-0693 | quality | 质量分析 | `/analytics` | 角色可见性与越权拒绝 | 缺陷分布、趋势与改进 | 每个角色只看到可执行动作，服务端二次校验 | P1 | supply-auditor | PLANNED |
| UI-0694 | quality | 质量分析 | `/analytics` | 表单校验 / 幂等 / 草稿 | 缺陷分布、趋势与改进 | 减少流失与重复数据，提交可重试 | P1 | supply-auditor | PLANNED |
| UI-0695 | quality | 质量分析 | `/analytics` | 移动端 / 键盘 / aria | 缺陷分布、趋势与改进 | 390px 可用，键盘可达，读屏可理解 | P1 | supply-auditor | PLANNED |
| UI-0696 | quality | 质量分析 | `/analytics` | 列表筛选 / 排序 / 分页 | 缺陷分布、趋势与改进 | 从海量供给中快速定位，保留筛选状态 | P1 | supply-auditor | PLANNED |
| UI-0697 | quality | 质量分析 | `/analytics` | 详情与业务上下文串联 | 缺陷分布、趋势与改进 | 从详情直达报价/下单/文件/问题/售后 | P0 | supply-auditor | PLANNED |
| UI-0698 | quality | 质量分析 | `/analytics` | 状态机 / 审计 / 回滚 | 缺陷分布、趋势与改进 | 状态流转可解释、可追溯、可恢复 | P1 | supply-auditor | PLANNED |
| UI-0699 | quality | 质量分析 | `/analytics` | 埋点 / 漏斗 / 指标 | 缺陷分布、趋势与改进 | 每个关键动作可计量，支持盈利分析 | P2 | supply-auditor | PLANNED |
| UI-0700 | quality | 质量分析 | `/analytics` | API / 文件 / 通知闭环 | 缺陷分布、趋势与改进 | 跨端、跨角色、跨系统的数据一致交付 | P2 | supply-auditor | PLANNED |
| UI-0701 | datafile | 文件中心 | `/files` | 首屏价值主张与主 CTA | 上传、预览、编辑、版本与配额 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | search-export-dev | PLANNED |
| UI-0702 | datafile | 文件中心 | `/files` | 空态 / 错误态 / 加载态 | 上传、预览、编辑、版本与配额 | 异常可恢复，避免白屏与重复提交 | P1 | search-export-dev | PLANNED |
| UI-0703 | datafile | 文件中心 | `/files` | 角色可见性与越权拒绝 | 上传、预览、编辑、版本与配额 | 每个角色只看到可执行动作，服务端二次校验 | P1 | search-export-dev | PLANNED |
| UI-0704 | datafile | 文件中心 | `/files` | 表单校验 / 幂等 / 草稿 | 上传、预览、编辑、版本与配额 | 减少流失与重复数据，提交可重试 | P1 | search-export-dev | PLANNED |
| UI-0705 | datafile | 文件中心 | `/files` | 移动端 / 键盘 / aria | 上传、预览、编辑、版本与配额 | 390px 可用，键盘可达，读屏可理解 | P1 | search-export-dev | PLANNED |
| UI-0706 | datafile | 文件中心 | `/files` | 列表筛选 / 排序 / 分页 | 上传、预览、编辑、版本与配额 | 从海量供给中快速定位，保留筛选状态 | P1 | search-export-dev | PLANNED |
| UI-0707 | datafile | 文件中心 | `/files` | 详情与业务上下文串联 | 上传、预览、编辑、版本与配额 | 从详情直达报价/下单/文件/问题/售后 | P0 | search-export-dev | PLANNED |
| UI-0708 | datafile | 文件中心 | `/files` | 状态机 / 审计 / 回滚 | 上传、预览、编辑、版本与配额 | 状态流转可解释、可追溯、可恢复 | P1 | search-export-dev | PLANNED |
| UI-0709 | datafile | 文件中心 | `/files` | 埋点 / 漏斗 / 指标 | 上传、预览、编辑、版本与配额 | 每个关键动作可计量，支持盈利分析 | P2 | search-export-dev | PLANNED |
| UI-0710 | datafile | 文件中心 | `/files` | API / 文件 / 通知闭环 | 上传、预览、编辑、版本与配额 | 跨端、跨角色、跨系统的数据一致交付 | P2 | search-export-dev | PLANNED |
| UI-0711 | datafile | 文件预览 | `/files/view` | 首屏价值主张与主 CTA | 文本/CSV/图片/PDF/Office | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-query-agent | PLANNED |
| UI-0712 | datafile | 文件预览 | `/files/view` | 空态 / 错误态 / 加载态 | 文本/CSV/图片/PDF/Office | 异常可恢复，避免白屏与重复提交 | P1 | db-query-agent | PLANNED |
| UI-0713 | datafile | 文件预览 | `/files/view` | 角色可见性与越权拒绝 | 文本/CSV/图片/PDF/Office | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-query-agent | PLANNED |
| UI-0714 | datafile | 文件预览 | `/files/view` | 表单校验 / 幂等 / 草稿 | 文本/CSV/图片/PDF/Office | 减少流失与重复数据，提交可重试 | P1 | db-query-agent | PLANNED |
| UI-0715 | datafile | 文件预览 | `/files/view` | 移动端 / 键盘 / aria | 文本/CSV/图片/PDF/Office | 390px 可用，键盘可达，读屏可理解 | P1 | db-query-agent | PLANNED |
| UI-0716 | datafile | 文件预览 | `/files/view` | 列表筛选 / 排序 / 分页 | 文本/CSV/图片/PDF/Office | 从海量供给中快速定位，保留筛选状态 | P1 | db-query-agent | PLANNED |
| UI-0717 | datafile | 文件预览 | `/files/view` | 详情与业务上下文串联 | 文本/CSV/图片/PDF/Office | 从详情直达报价/下单/文件/问题/售后 | P0 | db-query-agent | PLANNED |
| UI-0718 | datafile | 文件预览 | `/files/view` | 状态机 / 审计 / 回滚 | 文本/CSV/图片/PDF/Office | 状态流转可解释、可追溯、可恢复 | P1 | db-query-agent | PLANNED |
| UI-0719 | datafile | 文件预览 | `/files/view` | 埋点 / 漏斗 / 指标 | 文本/CSV/图片/PDF/Office | 每个关键动作可计量，支持盈利分析 | P2 | db-query-agent | PLANNED |
| UI-0720 | datafile | 文件预览 | `/files/view` | API / 文件 / 通知闭环 | 文本/CSV/图片/PDF/Office | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-query-agent | PLANNED |
| UI-0721 | datafile | 文件编辑 | `/files/edit` | 首屏价值主张与主 CTA | TXT/CSV 在线编辑与冲突 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-schema-agent | PLANNED |
| UI-0722 | datafile | 文件编辑 | `/files/edit` | 空态 / 错误态 / 加载态 | TXT/CSV 在线编辑与冲突 | 异常可恢复，避免白屏与重复提交 | P1 | db-schema-agent | PLANNED |
| UI-0723 | datafile | 文件编辑 | `/files/edit` | 角色可见性与越权拒绝 | TXT/CSV 在线编辑与冲突 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-schema-agent | PLANNED |
| UI-0724 | datafile | 文件编辑 | `/files/edit` | 表单校验 / 幂等 / 草稿 | TXT/CSV 在线编辑与冲突 | 减少流失与重复数据，提交可重试 | P1 | db-schema-agent | PLANNED |
| UI-0725 | datafile | 文件编辑 | `/files/edit` | 移动端 / 键盘 / aria | TXT/CSV 在线编辑与冲突 | 390px 可用，键盘可达，读屏可理解 | P1 | db-schema-agent | PLANNED |
| UI-0726 | datafile | 文件编辑 | `/files/edit` | 列表筛选 / 排序 / 分页 | TXT/CSV 在线编辑与冲突 | 从海量供给中快速定位，保留筛选状态 | P1 | db-schema-agent | PLANNED |
| UI-0727 | datafile | 文件编辑 | `/files/edit` | 详情与业务上下文串联 | TXT/CSV 在线编辑与冲突 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-schema-agent | PLANNED |
| UI-0728 | datafile | 文件编辑 | `/files/edit` | 状态机 / 审计 / 回滚 | TXT/CSV 在线编辑与冲突 | 状态流转可解释、可追溯、可恢复 | P1 | db-schema-agent | PLANNED |
| UI-0729 | datafile | 文件编辑 | `/files/edit` | 埋点 / 漏斗 / 指标 | TXT/CSV 在线编辑与冲突 | 每个关键动作可计量，支持盈利分析 | P2 | db-schema-agent | PLANNED |
| UI-0730 | datafile | 文件编辑 | `/files/edit` | API / 文件 / 通知闭环 | TXT/CSV 在线编辑与冲突 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-schema-agent | PLANNED |
| UI-0731 | datafile | 物料附件 | `/p/{id}#material-files` | 首屏价值主张与主 CTA | 规格书、图纸、认证与图片 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | file-manager | PLANNED |
| UI-0732 | datafile | 物料附件 | `/p/{id}#material-files` | 空态 / 错误态 / 加载态 | 规格书、图纸、认证与图片 | 异常可恢复，避免白屏与重复提交 | P1 | file-manager | PLANNED |
| UI-0733 | datafile | 物料附件 | `/p/{id}#material-files` | 角色可见性与越权拒绝 | 规格书、图纸、认证与图片 | 每个角色只看到可执行动作，服务端二次校验 | P1 | file-manager | PLANNED |
| UI-0734 | datafile | 物料附件 | `/p/{id}#material-files` | 表单校验 / 幂等 / 草稿 | 规格书、图纸、认证与图片 | 减少流失与重复数据，提交可重试 | P1 | file-manager | PLANNED |
| UI-0735 | datafile | 物料附件 | `/p/{id}#material-files` | 移动端 / 键盘 / aria | 规格书、图纸、认证与图片 | 390px 可用，键盘可达，读屏可理解 | P1 | file-manager | PLANNED |
| UI-0736 | datafile | 物料附件 | `/p/{id}#material-files` | 列表筛选 / 排序 / 分页 | 规格书、图纸、认证与图片 | 从海量供给中快速定位，保留筛选状态 | P1 | file-manager | PLANNED |
| UI-0737 | datafile | 物料附件 | `/p/{id}#material-files` | 详情与业务上下文串联 | 规格书、图纸、认证与图片 | 从详情直达报价/下单/文件/问题/售后 | P0 | file-manager | PLANNED |
| UI-0738 | datafile | 物料附件 | `/p/{id}#material-files` | 状态机 / 审计 / 回滚 | 规格书、图纸、认证与图片 | 状态流转可解释、可追溯、可恢复 | P1 | file-manager | PLANNED |
| UI-0739 | datafile | 物料附件 | `/p/{id}#material-files` | 埋点 / 漏斗 / 指标 | 规格书、图纸、认证与图片 | 每个关键动作可计量，支持盈利分析 | P2 | file-manager | PLANNED |
| UI-0740 | datafile | 物料附件 | `/p/{id}#material-files` | API / 文件 / 通知闭环 | 规格书、图纸、认证与图片 | 跨端、跨角色、跨系统的数据一致交付 | P2 | file-manager | PLANNED |
| UI-0741 | datafile | 物料规格书 | `/p/{id}/datasheet` | 首屏价值主张与主 CTA | 查看、下载、生成与上传 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | search-export-dev | PLANNED |
| UI-0742 | datafile | 物料规格书 | `/p/{id}/datasheet` | 空态 / 错误态 / 加载态 | 查看、下载、生成与上传 | 异常可恢复，避免白屏与重复提交 | P1 | search-export-dev | PLANNED |
| UI-0743 | datafile | 物料规格书 | `/p/{id}/datasheet` | 角色可见性与越权拒绝 | 查看、下载、生成与上传 | 每个角色只看到可执行动作，服务端二次校验 | P1 | search-export-dev | PLANNED |
| UI-0744 | datafile | 物料规格书 | `/p/{id}/datasheet` | 表单校验 / 幂等 / 草稿 | 查看、下载、生成与上传 | 减少流失与重复数据，提交可重试 | P1 | search-export-dev | PLANNED |
| UI-0745 | datafile | 物料规格书 | `/p/{id}/datasheet` | 移动端 / 键盘 / aria | 查看、下载、生成与上传 | 390px 可用，键盘可达，读屏可理解 | P1 | search-export-dev | PLANNED |
| UI-0746 | datafile | 物料规格书 | `/p/{id}/datasheet` | 列表筛选 / 排序 / 分页 | 查看、下载、生成与上传 | 从海量供给中快速定位，保留筛选状态 | P1 | search-export-dev | PLANNED |
| UI-0747 | datafile | 物料规格书 | `/p/{id}/datasheet` | 详情与业务上下文串联 | 查看、下载、生成与上传 | 从详情直达报价/下单/文件/问题/售后 | P0 | search-export-dev | PLANNED |
| UI-0748 | datafile | 物料规格书 | `/p/{id}/datasheet` | 状态机 / 审计 / 回滚 | 查看、下载、生成与上传 | 状态流转可解释、可追溯、可恢复 | P1 | search-export-dev | PLANNED |
| UI-0749 | datafile | 物料规格书 | `/p/{id}/datasheet` | 埋点 / 漏斗 / 指标 | 查看、下载、生成与上传 | 每个关键动作可计量，支持盈利分析 | P2 | search-export-dev | PLANNED |
| UI-0750 | datafile | 物料规格书 | `/p/{id}/datasheet` | API / 文件 / 通知闭环 | 查看、下载、生成与上传 | 跨端、跨角色、跨系统的数据一致交付 | P2 | search-export-dev | PLANNED |
| UI-0751 | datafile | API Token | `/admin/api-tokens` | 首屏价值主张与主 CTA | 签发、scope、限流与吊销 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-query-agent | PLANNED |
| UI-0752 | datafile | API Token | `/admin/api-tokens` | 空态 / 错误态 / 加载态 | 签发、scope、限流与吊销 | 异常可恢复，避免白屏与重复提交 | P1 | db-query-agent | PLANNED |
| UI-0753 | datafile | API Token | `/admin/api-tokens` | 角色可见性与越权拒绝 | 签发、scope、限流与吊销 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-query-agent | PLANNED |
| UI-0754 | datafile | API Token | `/admin/api-tokens` | 表单校验 / 幂等 / 草稿 | 签发、scope、限流与吊销 | 减少流失与重复数据，提交可重试 | P1 | db-query-agent | PLANNED |
| UI-0755 | datafile | API Token | `/admin/api-tokens` | 移动端 / 键盘 / aria | 签发、scope、限流与吊销 | 390px 可用，键盘可达，读屏可理解 | P1 | db-query-agent | PLANNED |
| UI-0756 | datafile | API Token | `/admin/api-tokens` | 列表筛选 / 排序 / 分页 | 签发、scope、限流与吊销 | 从海量供给中快速定位，保留筛选状态 | P1 | db-query-agent | PLANNED |
| UI-0757 | datafile | API Token | `/admin/api-tokens` | 详情与业务上下文串联 | 签发、scope、限流与吊销 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-query-agent | PLANNED |
| UI-0758 | datafile | API Token | `/admin/api-tokens` | 状态机 / 审计 / 回滚 | 签发、scope、限流与吊销 | 状态流转可解释、可追溯、可恢复 | P1 | db-query-agent | PLANNED |
| UI-0759 | datafile | API Token | `/admin/api-tokens` | 埋点 / 漏斗 / 指标 | 签发、scope、限流与吊销 | 每个关键动作可计量，支持盈利分析 | P2 | db-query-agent | PLANNED |
| UI-0760 | datafile | API Token | `/admin/api-tokens` | API / 文件 / 通知闭环 | 签发、scope、限流与吊销 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-query-agent | PLANNED |
| UI-0761 | datafile | 数据字典 | `/developers` | 首屏价值主张与主 CTA | 字段、类型、旧库映射 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-schema-agent | PLANNED |
| UI-0762 | datafile | 数据字典 | `/developers` | 空态 / 错误态 / 加载态 | 字段、类型、旧库映射 | 异常可恢复，避免白屏与重复提交 | P1 | db-schema-agent | PLANNED |
| UI-0763 | datafile | 数据字典 | `/developers` | 角色可见性与越权拒绝 | 字段、类型、旧库映射 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-schema-agent | PLANNED |
| UI-0764 | datafile | 数据字典 | `/developers` | 表单校验 / 幂等 / 草稿 | 字段、类型、旧库映射 | 减少流失与重复数据，提交可重试 | P1 | db-schema-agent | PLANNED |
| UI-0765 | datafile | 数据字典 | `/developers` | 移动端 / 键盘 / aria | 字段、类型、旧库映射 | 390px 可用，键盘可达，读屏可理解 | P1 | db-schema-agent | PLANNED |
| UI-0766 | datafile | 数据字典 | `/developers` | 列表筛选 / 排序 / 分页 | 字段、类型、旧库映射 | 从海量供给中快速定位，保留筛选状态 | P1 | db-schema-agent | PLANNED |
| UI-0767 | datafile | 数据字典 | `/developers` | 详情与业务上下文串联 | 字段、类型、旧库映射 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-schema-agent | PLANNED |
| UI-0768 | datafile | 数据字典 | `/developers` | 状态机 / 审计 / 回滚 | 字段、类型、旧库映射 | 状态流转可解释、可追溯、可恢复 | P1 | db-schema-agent | PLANNED |
| UI-0769 | datafile | 数据字典 | `/developers` | 埋点 / 漏斗 / 指标 | 字段、类型、旧库映射 | 每个关键动作可计量，支持盈利分析 | P2 | db-schema-agent | PLANNED |
| UI-0770 | datafile | 数据字典 | `/developers` | API / 文件 / 通知闭环 | 字段、类型、旧库映射 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-schema-agent | PLANNED |
| UI-0771 | datafile | 搜索分析 | `/admin/search-analytics` | 首屏价值主张与主 CTA | 零结果、点击与转化 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | file-manager | PLANNED |
| UI-0772 | datafile | 搜索分析 | `/admin/search-analytics` | 空态 / 错误态 / 加载态 | 零结果、点击与转化 | 异常可恢复，避免白屏与重复提交 | P1 | file-manager | PLANNED |
| UI-0773 | datafile | 搜索分析 | `/admin/search-analytics` | 角色可见性与越权拒绝 | 零结果、点击与转化 | 每个角色只看到可执行动作，服务端二次校验 | P1 | file-manager | PLANNED |
| UI-0774 | datafile | 搜索分析 | `/admin/search-analytics` | 表单校验 / 幂等 / 草稿 | 零结果、点击与转化 | 减少流失与重复数据，提交可重试 | P1 | file-manager | PLANNED |
| UI-0775 | datafile | 搜索分析 | `/admin/search-analytics` | 移动端 / 键盘 / aria | 零结果、点击与转化 | 390px 可用，键盘可达，读屏可理解 | P1 | file-manager | PLANNED |
| UI-0776 | datafile | 搜索分析 | `/admin/search-analytics` | 列表筛选 / 排序 / 分页 | 零结果、点击与转化 | 从海量供给中快速定位，保留筛选状态 | P1 | file-manager | PLANNED |
| UI-0777 | datafile | 搜索分析 | `/admin/search-analytics` | 详情与业务上下文串联 | 零结果、点击与转化 | 从详情直达报价/下单/文件/问题/售后 | P0 | file-manager | PLANNED |
| UI-0778 | datafile | 搜索分析 | `/admin/search-analytics` | 状态机 / 审计 / 回滚 | 零结果、点击与转化 | 状态流转可解释、可追溯、可恢复 | P1 | file-manager | PLANNED |
| UI-0779 | datafile | 搜索分析 | `/admin/search-analytics` | 埋点 / 漏斗 / 指标 | 零结果、点击与转化 | 每个关键动作可计量，支持盈利分析 | P2 | file-manager | PLANNED |
| UI-0780 | datafile | 搜索分析 | `/admin/search-analytics` | API / 文件 / 通知闭环 | 零结果、点击与转化 | 跨端、跨角色、跨系统的数据一致交付 | P2 | file-manager | PLANNED |
| UI-0781 | datafile | 导入导出 | `/materials` | 首屏价值主张与主 CTA | CSV 导入、校验、幂等与回滚 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | search-export-dev | PLANNED |
| UI-0782 | datafile | 导入导出 | `/materials` | 空态 / 错误态 / 加载态 | CSV 导入、校验、幂等与回滚 | 异常可恢复，避免白屏与重复提交 | P1 | search-export-dev | PLANNED |
| UI-0783 | datafile | 导入导出 | `/materials` | 角色可见性与越权拒绝 | CSV 导入、校验、幂等与回滚 | 每个角色只看到可执行动作，服务端二次校验 | P1 | search-export-dev | PLANNED |
| UI-0784 | datafile | 导入导出 | `/materials` | 表单校验 / 幂等 / 草稿 | CSV 导入、校验、幂等与回滚 | 减少流失与重复数据，提交可重试 | P1 | search-export-dev | PLANNED |
| UI-0785 | datafile | 导入导出 | `/materials` | 移动端 / 键盘 / aria | CSV 导入、校验、幂等与回滚 | 390px 可用，键盘可达，读屏可理解 | P1 | search-export-dev | PLANNED |
| UI-0786 | datafile | 导入导出 | `/materials` | 列表筛选 / 排序 / 分页 | CSV 导入、校验、幂等与回滚 | 从海量供给中快速定位，保留筛选状态 | P1 | search-export-dev | PLANNED |
| UI-0787 | datafile | 导入导出 | `/materials` | 详情与业务上下文串联 | CSV 导入、校验、幂等与回滚 | 从详情直达报价/下单/文件/问题/售后 | P0 | search-export-dev | PLANNED |
| UI-0788 | datafile | 导入导出 | `/materials` | 状态机 / 审计 / 回滚 | CSV 导入、校验、幂等与回滚 | 状态流转可解释、可追溯、可恢复 | P1 | search-export-dev | PLANNED |
| UI-0789 | datafile | 导入导出 | `/materials` | 埋点 / 漏斗 / 指标 | CSV 导入、校验、幂等与回滚 | 每个关键动作可计量，支持盈利分析 | P2 | search-export-dev | PLANNED |
| UI-0790 | datafile | 导入导出 | `/materials` | API / 文件 / 通知闭环 | CSV 导入、校验、幂等与回滚 | 跨端、跨角色、跨系统的数据一致交付 | P2 | search-export-dev | PLANNED |
| UI-0791 | datafile | 外部数据目录 | `/developers` | 首屏价值主张与主 CTA | 外部库、同步、映射与审计 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-query-agent | PLANNED |
| UI-0792 | datafile | 外部数据目录 | `/developers` | 空态 / 错误态 / 加载态 | 外部库、同步、映射与审计 | 异常可恢复，避免白屏与重复提交 | P1 | db-query-agent | PLANNED |
| UI-0793 | datafile | 外部数据目录 | `/developers` | 角色可见性与越权拒绝 | 外部库、同步、映射与审计 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-query-agent | PLANNED |
| UI-0794 | datafile | 外部数据目录 | `/developers` | 表单校验 / 幂等 / 草稿 | 外部库、同步、映射与审计 | 减少流失与重复数据，提交可重试 | P1 | db-query-agent | PLANNED |
| UI-0795 | datafile | 外部数据目录 | `/developers` | 移动端 / 键盘 / aria | 外部库、同步、映射与审计 | 390px 可用，键盘可达，读屏可理解 | P1 | db-query-agent | PLANNED |
| UI-0796 | datafile | 外部数据目录 | `/developers` | 列表筛选 / 排序 / 分页 | 外部库、同步、映射与审计 | 从海量供给中快速定位，保留筛选状态 | P1 | db-query-agent | PLANNED |
| UI-0797 | datafile | 外部数据目录 | `/developers` | 详情与业务上下文串联 | 外部库、同步、映射与审计 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-query-agent | PLANNED |
| UI-0798 | datafile | 外部数据目录 | `/developers` | 状态机 / 审计 / 回滚 | 外部库、同步、映射与审计 | 状态流转可解释、可追溯、可恢复 | P1 | db-query-agent | PLANNED |
| UI-0799 | datafile | 外部数据目录 | `/developers` | 埋点 / 漏斗 / 指标 | 外部库、同步、映射与审计 | 每个关键动作可计量，支持盈利分析 | P2 | db-query-agent | PLANNED |
| UI-0800 | datafile | 外部数据目录 | `/developers` | API / 文件 / 通知闭环 | 外部库、同步、映射与审计 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-query-agent | PLANNED |
| UI-0801 | admin | 运营后台 | `/admin` | 首屏价值主张与主 CTA | GMV、订单、异常与待办 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-auditor | PLANNED |
| UI-0802 | admin | 运营后台 | `/admin` | 空态 / 错误态 / 加载态 | GMV、订单、异常与待办 | 异常可恢复，避免白屏与重复提交 | P1 | db-auditor | PLANNED |
| UI-0803 | admin | 运营后台 | `/admin` | 角色可见性与越权拒绝 | GMV、订单、异常与待办 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-auditor | PLANNED |
| UI-0804 | admin | 运营后台 | `/admin` | 表单校验 / 幂等 / 草稿 | GMV、订单、异常与待办 | 减少流失与重复数据，提交可重试 | P1 | db-auditor | PLANNED |
| UI-0805 | admin | 运营后台 | `/admin` | 移动端 / 键盘 / aria | GMV、订单、异常与待办 | 390px 可用，键盘可达，读屏可理解 | P1 | db-auditor | PLANNED |
| UI-0806 | admin | 运营后台 | `/admin` | 列表筛选 / 排序 / 分页 | GMV、订单、异常与待办 | 从海量供给中快速定位，保留筛选状态 | P1 | db-auditor | PLANNED |
| UI-0807 | admin | 运营后台 | `/admin` | 详情与业务上下文串联 | GMV、订单、异常与待办 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-auditor | PLANNED |
| UI-0808 | admin | 运营后台 | `/admin` | 状态机 / 审计 / 回滚 | GMV、订单、异常与待办 | 状态流转可解释、可追溯、可恢复 | P1 | db-auditor | PLANNED |
| UI-0809 | admin | 运营后台 | `/admin` | 埋点 / 漏斗 / 指标 | GMV、订单、异常与待办 | 每个关键动作可计量，支持盈利分析 | P2 | db-auditor | PLANNED |
| UI-0810 | admin | 运营后台 | `/admin` | API / 文件 / 通知闭环 | GMV、订单、异常与待办 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-auditor | PLANNED |
| UI-0811 | admin | 提报审核 | `/admin/listings` | 首屏价值主张与主 CTA | 合规、价格、资质与上架 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-lifecycle-agent | PLANNED |
| UI-0812 | admin | 提报审核 | `/admin/listings` | 空态 / 错误态 / 加载态 | 合规、价格、资质与上架 | 异常可恢复，避免白屏与重复提交 | P1 | db-lifecycle-agent | PLANNED |
| UI-0813 | admin | 提报审核 | `/admin/listings` | 角色可见性与越权拒绝 | 合规、价格、资质与上架 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-lifecycle-agent | PLANNED |
| UI-0814 | admin | 提报审核 | `/admin/listings` | 表单校验 / 幂等 / 草稿 | 合规、价格、资质与上架 | 减少流失与重复数据，提交可重试 | P1 | db-lifecycle-agent | PLANNED |
| UI-0815 | admin | 提报审核 | `/admin/listings` | 移动端 / 键盘 / aria | 合规、价格、资质与上架 | 390px 可用，键盘可达，读屏可理解 | P1 | db-lifecycle-agent | PLANNED |
| UI-0816 | admin | 提报审核 | `/admin/listings` | 列表筛选 / 排序 / 分页 | 合规、价格、资质与上架 | 从海量供给中快速定位，保留筛选状态 | P1 | db-lifecycle-agent | PLANNED |
| UI-0817 | admin | 提报审核 | `/admin/listings` | 详情与业务上下文串联 | 合规、价格、资质与上架 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-lifecycle-agent | PLANNED |
| UI-0818 | admin | 提报审核 | `/admin/listings` | 状态机 / 审计 / 回滚 | 合规、价格、资质与上架 | 状态流转可解释、可追溯、可恢复 | P1 | db-lifecycle-agent | PLANNED |
| UI-0819 | admin | 提报审核 | `/admin/listings` | 埋点 / 漏斗 / 指标 | 合规、价格、资质与上架 | 每个关键动作可计量，支持盈利分析 | P2 | db-lifecycle-agent | PLANNED |
| UI-0820 | admin | 提报审核 | `/admin/listings` | API / 文件 / 通知闭环 | 合规、价格、资质与上架 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-lifecycle-agent | PLANNED |
| UI-0821 | admin | KYC 审核 | `/admin/kyc-review` | 首屏价值主张与主 CTA | 材料、风险、通过/驳回 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | arch-auditor | PLANNED |
| UI-0822 | admin | KYC 审核 | `/admin/kyc-review` | 空态 / 错误态 / 加载态 | 材料、风险、通过/驳回 | 异常可恢复，避免白屏与重复提交 | P1 | arch-auditor | PLANNED |
| UI-0823 | admin | KYC 审核 | `/admin/kyc-review` | 角色可见性与越权拒绝 | 材料、风险、通过/驳回 | 每个角色只看到可执行动作，服务端二次校验 | P1 | arch-auditor | PLANNED |
| UI-0824 | admin | KYC 审核 | `/admin/kyc-review` | 表单校验 / 幂等 / 草稿 | 材料、风险、通过/驳回 | 减少流失与重复数据，提交可重试 | P1 | arch-auditor | PLANNED |
| UI-0825 | admin | KYC 审核 | `/admin/kyc-review` | 移动端 / 键盘 / aria | 材料、风险、通过/驳回 | 390px 可用，键盘可达，读屏可理解 | P1 | arch-auditor | PLANNED |
| UI-0826 | admin | KYC 审核 | `/admin/kyc-review` | 列表筛选 / 排序 / 分页 | 材料、风险、通过/驳回 | 从海量供给中快速定位，保留筛选状态 | P1 | arch-auditor | PLANNED |
| UI-0827 | admin | KYC 审核 | `/admin/kyc-review` | 详情与业务上下文串联 | 材料、风险、通过/驳回 | 从详情直达报价/下单/文件/问题/售后 | P0 | arch-auditor | PLANNED |
| UI-0828 | admin | KYC 审核 | `/admin/kyc-review` | 状态机 / 审计 / 回滚 | 材料、风险、通过/驳回 | 状态流转可解释、可追溯、可恢复 | P1 | arch-auditor | PLANNED |
| UI-0829 | admin | KYC 审核 | `/admin/kyc-review` | 埋点 / 漏斗 / 指标 | 材料、风险、通过/驳回 | 每个关键动作可计量，支持盈利分析 | P2 | arch-auditor | PLANNED |
| UI-0830 | admin | KYC 审核 | `/admin/kyc-review` | API / 文件 / 通知闭环 | 材料、风险、通过/驳回 | 跨端、跨角色、跨系统的数据一致交付 | P2 | arch-auditor | PLANNED |
| UI-0831 | admin | 信用与商家 | `/admin/credits` | 首屏价值主张与主 CTA | 额度、评级、风险与冻结 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-auditor | PLANNED |
| UI-0832 | admin | 信用与商家 | `/admin/credits` | 空态 / 错误态 / 加载态 | 额度、评级、风险与冻结 | 异常可恢复，避免白屏与重复提交 | P1 | db-auditor | PLANNED |
| UI-0833 | admin | 信用与商家 | `/admin/credits` | 角色可见性与越权拒绝 | 额度、评级、风险与冻结 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-auditor | PLANNED |
| UI-0834 | admin | 信用与商家 | `/admin/credits` | 表单校验 / 幂等 / 草稿 | 额度、评级、风险与冻结 | 减少流失与重复数据，提交可重试 | P1 | db-auditor | PLANNED |
| UI-0835 | admin | 信用与商家 | `/admin/credits` | 移动端 / 键盘 / aria | 额度、评级、风险与冻结 | 390px 可用，键盘可达，读屏可理解 | P1 | db-auditor | PLANNED |
| UI-0836 | admin | 信用与商家 | `/admin/credits` | 列表筛选 / 排序 / 分页 | 额度、评级、风险与冻结 | 从海量供给中快速定位，保留筛选状态 | P1 | db-auditor | PLANNED |
| UI-0837 | admin | 信用与商家 | `/admin/credits` | 详情与业务上下文串联 | 额度、评级、风险与冻结 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-auditor | PLANNED |
| UI-0838 | admin | 信用与商家 | `/admin/credits` | 状态机 / 审计 / 回滚 | 额度、评级、风险与冻结 | 状态流转可解释、可追溯、可恢复 | P1 | db-auditor | PLANNED |
| UI-0839 | admin | 信用与商家 | `/admin/credits` | 埋点 / 漏斗 / 指标 | 额度、评级、风险与冻结 | 每个关键动作可计量，支持盈利分析 | P2 | db-auditor | PLANNED |
| UI-0840 | admin | 信用与商家 | `/admin/credits` | API / 文件 / 通知闭环 | 额度、评级、风险与冻结 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-auditor | PLANNED |
| UI-0841 | admin | 交易风控 | `/admin/risk-control` | 首屏价值主张与主 CTA | 规则、命中、复核与处置 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-lifecycle-agent | PLANNED |
| UI-0842 | admin | 交易风控 | `/admin/risk-control` | 空态 / 错误态 / 加载态 | 规则、命中、复核与处置 | 异常可恢复，避免白屏与重复提交 | P1 | db-lifecycle-agent | PLANNED |
| UI-0843 | admin | 交易风控 | `/admin/risk-control` | 角色可见性与越权拒绝 | 规则、命中、复核与处置 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-lifecycle-agent | PLANNED |
| UI-0844 | admin | 交易风控 | `/admin/risk-control` | 表单校验 / 幂等 / 草稿 | 规则、命中、复核与处置 | 减少流失与重复数据，提交可重试 | P1 | db-lifecycle-agent | PLANNED |
| UI-0845 | admin | 交易风控 | `/admin/risk-control` | 移动端 / 键盘 / aria | 规则、命中、复核与处置 | 390px 可用，键盘可达，读屏可理解 | P1 | db-lifecycle-agent | PLANNED |
| UI-0846 | admin | 交易风控 | `/admin/risk-control` | 列表筛选 / 排序 / 分页 | 规则、命中、复核与处置 | 从海量供给中快速定位，保留筛选状态 | P1 | db-lifecycle-agent | PLANNED |
| UI-0847 | admin | 交易风控 | `/admin/risk-control` | 详情与业务上下文串联 | 规则、命中、复核与处置 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-lifecycle-agent | PLANNED |
| UI-0848 | admin | 交易风控 | `/admin/risk-control` | 状态机 / 审计 / 回滚 | 规则、命中、复核与处置 | 状态流转可解释、可追溯、可恢复 | P1 | db-lifecycle-agent | PLANNED |
| UI-0849 | admin | 交易风控 | `/admin/risk-control` | 埋点 / 漏斗 / 指标 | 规则、命中、复核与处置 | 每个关键动作可计量，支持盈利分析 | P2 | db-lifecycle-agent | PLANNED |
| UI-0850 | admin | 交易风控 | `/admin/risk-control` | API / 文件 / 通知闭环 | 规则、命中、复核与处置 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-lifecycle-agent | PLANNED |
| UI-0851 | admin | 去重复核 | `/admin/dedup` | 首屏价值主张与主 CTA | 重复物料、合并与保留 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | arch-auditor | PLANNED |
| UI-0852 | admin | 去重复核 | `/admin/dedup` | 空态 / 错误态 / 加载态 | 重复物料、合并与保留 | 异常可恢复，避免白屏与重复提交 | P1 | arch-auditor | PLANNED |
| UI-0853 | admin | 去重复核 | `/admin/dedup` | 角色可见性与越权拒绝 | 重复物料、合并与保留 | 每个角色只看到可执行动作，服务端二次校验 | P1 | arch-auditor | PLANNED |
| UI-0854 | admin | 去重复核 | `/admin/dedup` | 表单校验 / 幂等 / 草稿 | 重复物料、合并与保留 | 减少流失与重复数据，提交可重试 | P1 | arch-auditor | PLANNED |
| UI-0855 | admin | 去重复核 | `/admin/dedup` | 移动端 / 键盘 / aria | 重复物料、合并与保留 | 390px 可用，键盘可达，读屏可理解 | P1 | arch-auditor | PLANNED |
| UI-0856 | admin | 去重复核 | `/admin/dedup` | 列表筛选 / 排序 / 分页 | 重复物料、合并与保留 | 从海量供给中快速定位，保留筛选状态 | P1 | arch-auditor | PLANNED |
| UI-0857 | admin | 去重复核 | `/admin/dedup` | 详情与业务上下文串联 | 重复物料、合并与保留 | 从详情直达报价/下单/文件/问题/售后 | P0 | arch-auditor | PLANNED |
| UI-0858 | admin | 去重复核 | `/admin/dedup` | 状态机 / 审计 / 回滚 | 重复物料、合并与保留 | 状态流转可解释、可追溯、可恢复 | P1 | arch-auditor | PLANNED |
| UI-0859 | admin | 去重复核 | `/admin/dedup` | 埋点 / 漏斗 / 指标 | 重复物料、合并与保留 | 每个关键动作可计量，支持盈利分析 | P2 | arch-auditor | PLANNED |
| UI-0860 | admin | 去重复核 | `/admin/dedup` | API / 文件 / 通知闭环 | 重复物料、合并与保留 | 跨端、跨角色、跨系统的数据一致交付 | P2 | arch-auditor | PLANNED |
| UI-0861 | admin | 发布流水线 | `/admin/release-pipeline` | 首屏价值主张与主 CTA | 版本、门禁、灰度与回滚 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-auditor | PLANNED |
| UI-0862 | admin | 发布流水线 | `/admin/release-pipeline` | 空态 / 错误态 / 加载态 | 版本、门禁、灰度与回滚 | 异常可恢复，避免白屏与重复提交 | P1 | db-auditor | PLANNED |
| UI-0863 | admin | 发布流水线 | `/admin/release-pipeline` | 角色可见性与越权拒绝 | 版本、门禁、灰度与回滚 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-auditor | PLANNED |
| UI-0864 | admin | 发布流水线 | `/admin/release-pipeline` | 表单校验 / 幂等 / 草稿 | 版本、门禁、灰度与回滚 | 减少流失与重复数据，提交可重试 | P1 | db-auditor | PLANNED |
| UI-0865 | admin | 发布流水线 | `/admin/release-pipeline` | 移动端 / 键盘 / aria | 版本、门禁、灰度与回滚 | 390px 可用，键盘可达，读屏可理解 | P1 | db-auditor | PLANNED |
| UI-0866 | admin | 发布流水线 | `/admin/release-pipeline` | 列表筛选 / 排序 / 分页 | 版本、门禁、灰度与回滚 | 从海量供给中快速定位，保留筛选状态 | P1 | db-auditor | PLANNED |
| UI-0867 | admin | 发布流水线 | `/admin/release-pipeline` | 详情与业务上下文串联 | 版本、门禁、灰度与回滚 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-auditor | PLANNED |
| UI-0868 | admin | 发布流水线 | `/admin/release-pipeline` | 状态机 / 审计 / 回滚 | 版本、门禁、灰度与回滚 | 状态流转可解释、可追溯、可恢复 | P1 | db-auditor | PLANNED |
| UI-0869 | admin | 发布流水线 | `/admin/release-pipeline` | 埋点 / 漏斗 / 指标 | 版本、门禁、灰度与回滚 | 每个关键动作可计量，支持盈利分析 | P2 | db-auditor | PLANNED |
| UI-0870 | admin | 发布流水线 | `/admin/release-pipeline` | API / 文件 / 通知闭环 | 版本、门禁、灰度与回滚 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-auditor | PLANNED |
| UI-0871 | admin | 回滚演练 | `/admin/rollback-drill` | 首屏价值主张与主 CTA | 演练、RTO/RPO 与审计 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-lifecycle-agent | PLANNED |
| UI-0872 | admin | 回滚演练 | `/admin/rollback-drill` | 空态 / 错误态 / 加载态 | 演练、RTO/RPO 与审计 | 异常可恢复，避免白屏与重复提交 | P1 | db-lifecycle-agent | PLANNED |
| UI-0873 | admin | 回滚演练 | `/admin/rollback-drill` | 角色可见性与越权拒绝 | 演练、RTO/RPO 与审计 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-lifecycle-agent | PLANNED |
| UI-0874 | admin | 回滚演练 | `/admin/rollback-drill` | 表单校验 / 幂等 / 草稿 | 演练、RTO/RPO 与审计 | 减少流失与重复数据，提交可重试 | P1 | db-lifecycle-agent | PLANNED |
| UI-0875 | admin | 回滚演练 | `/admin/rollback-drill` | 移动端 / 键盘 / aria | 演练、RTO/RPO 与审计 | 390px 可用，键盘可达，读屏可理解 | P1 | db-lifecycle-agent | PLANNED |
| UI-0876 | admin | 回滚演练 | `/admin/rollback-drill` | 列表筛选 / 排序 / 分页 | 演练、RTO/RPO 与审计 | 从海量供给中快速定位，保留筛选状态 | P1 | db-lifecycle-agent | PLANNED |
| UI-0877 | admin | 回滚演练 | `/admin/rollback-drill` | 详情与业务上下文串联 | 演练、RTO/RPO 与审计 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-lifecycle-agent | PLANNED |
| UI-0878 | admin | 回滚演练 | `/admin/rollback-drill` | 状态机 / 审计 / 回滚 | 演练、RTO/RPO 与审计 | 状态流转可解释、可追溯、可恢复 | P1 | db-lifecycle-agent | PLANNED |
| UI-0879 | admin | 回滚演练 | `/admin/rollback-drill` | 埋点 / 漏斗 / 指标 | 演练、RTO/RPO 与审计 | 每个关键动作可计量，支持盈利分析 | P2 | db-lifecycle-agent | PLANNED |
| UI-0880 | admin | 回滚演练 | `/admin/rollback-drill` | API / 文件 / 通知闭环 | 演练、RTO/RPO 与审计 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-lifecycle-agent | PLANNED |
| UI-0881 | admin | 运营分析 | `/analytics` | 首屏价值主张与主 CTA | 漏斗、留存、来源与贡献 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | arch-auditor | PLANNED |
| UI-0882 | admin | 运营分析 | `/analytics` | 空态 / 错误态 / 加载态 | 漏斗、留存、来源与贡献 | 异常可恢复，避免白屏与重复提交 | P1 | arch-auditor | PLANNED |
| UI-0883 | admin | 运营分析 | `/analytics` | 角色可见性与越权拒绝 | 漏斗、留存、来源与贡献 | 每个角色只看到可执行动作，服务端二次校验 | P1 | arch-auditor | PLANNED |
| UI-0884 | admin | 运营分析 | `/analytics` | 表单校验 / 幂等 / 草稿 | 漏斗、留存、来源与贡献 | 减少流失与重复数据，提交可重试 | P1 | arch-auditor | PLANNED |
| UI-0885 | admin | 运营分析 | `/analytics` | 移动端 / 键盘 / aria | 漏斗、留存、来源与贡献 | 390px 可用，键盘可达，读屏可理解 | P1 | arch-auditor | PLANNED |
| UI-0886 | admin | 运营分析 | `/analytics` | 列表筛选 / 排序 / 分页 | 漏斗、留存、来源与贡献 | 从海量供给中快速定位，保留筛选状态 | P1 | arch-auditor | PLANNED |
| UI-0887 | admin | 运营分析 | `/analytics` | 详情与业务上下文串联 | 漏斗、留存、来源与贡献 | 从详情直达报价/下单/文件/问题/售后 | P0 | arch-auditor | PLANNED |
| UI-0888 | admin | 运营分析 | `/analytics` | 状态机 / 审计 / 回滚 | 漏斗、留存、来源与贡献 | 状态流转可解释、可追溯、可恢复 | P1 | arch-auditor | PLANNED |
| UI-0889 | admin | 运营分析 | `/analytics` | 埋点 / 漏斗 / 指标 | 漏斗、留存、来源与贡献 | 每个关键动作可计量，支持盈利分析 | P2 | arch-auditor | PLANNED |
| UI-0890 | admin | 运营分析 | `/analytics` | API / 文件 / 通知闭环 | 漏斗、留存、来源与贡献 | 跨端、跨角色、跨系统的数据一致交付 | P2 | arch-auditor | PLANNED |
| UI-0891 | admin | 平台设置 | `/admin` | 首屏价值主张与主 CTA | 费率、队列、SLA 与通知 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-auditor | PLANNED |
| UI-0892 | admin | 平台设置 | `/admin` | 空态 / 错误态 / 加载态 | 费率、队列、SLA 与通知 | 异常可恢复，避免白屏与重复提交 | P1 | db-auditor | PLANNED |
| UI-0893 | admin | 平台设置 | `/admin` | 角色可见性与越权拒绝 | 费率、队列、SLA 与通知 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-auditor | PLANNED |
| UI-0894 | admin | 平台设置 | `/admin` | 表单校验 / 幂等 / 草稿 | 费率、队列、SLA 与通知 | 减少流失与重复数据，提交可重试 | P1 | db-auditor | PLANNED |
| UI-0895 | admin | 平台设置 | `/admin` | 移动端 / 键盘 / aria | 费率、队列、SLA 与通知 | 390px 可用，键盘可达，读屏可理解 | P1 | db-auditor | PLANNED |
| UI-0896 | admin | 平台设置 | `/admin` | 列表筛选 / 排序 / 分页 | 费率、队列、SLA 与通知 | 从海量供给中快速定位，保留筛选状态 | P1 | db-auditor | PLANNED |
| UI-0897 | admin | 平台设置 | `/admin` | 详情与业务上下文串联 | 费率、队列、SLA 与通知 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-auditor | PLANNED |
| UI-0898 | admin | 平台设置 | `/admin` | 状态机 / 审计 / 回滚 | 费率、队列、SLA 与通知 | 状态流转可解释、可追溯、可恢复 | P1 | db-auditor | PLANNED |
| UI-0899 | admin | 平台设置 | `/admin` | 埋点 / 漏斗 / 指标 | 费率、队列、SLA 与通知 | 每个关键动作可计量，支持盈利分析 | P2 | db-auditor | PLANNED |
| UI-0900 | admin | 平台设置 | `/admin` | API / 文件 / 通知闭环 | 费率、队列、SLA 与通知 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-auditor | PLANNED |
| UI-0901 | ecosystem | 平台首页 | `/` | 首屏价值主张与主 CTA | 价值主张、角色入口与信任 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | project-task-dev | PLANNED |
| UI-0902 | ecosystem | 平台首页 | `/` | 空态 / 错误态 / 加载态 | 价值主张、角色入口与信任 | 异常可恢复，避免白屏与重复提交 | P1 | project-task-dev | PLANNED |
| UI-0903 | ecosystem | 平台首页 | `/` | 角色可见性与越权拒绝 | 价值主张、角色入口与信任 | 每个角色只看到可执行动作，服务端二次校验 | P1 | project-task-dev | PLANNED |
| UI-0904 | ecosystem | 平台首页 | `/` | 表单校验 / 幂等 / 草稿 | 价值主张、角色入口与信任 | 减少流失与重复数据，提交可重试 | P1 | project-task-dev | PLANNED |
| UI-0905 | ecosystem | 平台首页 | `/` | 移动端 / 键盘 / aria | 价值主张、角色入口与信任 | 390px 可用，键盘可达，读屏可理解 | P1 | project-task-dev | PLANNED |
| UI-0906 | ecosystem | 平台首页 | `/` | 列表筛选 / 排序 / 分页 | 价值主张、角色入口与信任 | 从海量供给中快速定位，保留筛选状态 | P1 | project-task-dev | PLANNED |
| UI-0907 | ecosystem | 平台首页 | `/` | 详情与业务上下文串联 | 价值主张、角色入口与信任 | 从详情直达报价/下单/文件/问题/售后 | P0 | project-task-dev | PLANNED |
| UI-0908 | ecosystem | 平台首页 | `/` | 状态机 / 审计 / 回滚 | 价值主张、角色入口与信任 | 状态流转可解释、可追溯、可恢复 | P1 | project-task-dev | PLANNED |
| UI-0909 | ecosystem | 平台首页 | `/` | 埋点 / 漏斗 / 指标 | 价值主张、角色入口与信任 | 每个关键动作可计量，支持盈利分析 | P2 | project-task-dev | PLANNED |
| UI-0910 | ecosystem | 平台首页 | `/` | API / 文件 / 通知闭环 | 价值主张、角色入口与信任 | 跨端、跨角色、跨系统的数据一致交付 | P2 | project-task-dev | PLANNED |
| UI-0911 | ecosystem | 角色落地页 | `/buyers` | 首屏价值主张与主 CTA | 买家/卖家/企业/供应商分流 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | pricing-dev | PLANNED |
| UI-0912 | ecosystem | 角色落地页 | `/buyers` | 空态 / 错误态 / 加载态 | 买家/卖家/企业/供应商分流 | 异常可恢复，避免白屏与重复提交 | P1 | pricing-dev | PLANNED |
| UI-0913 | ecosystem | 角色落地页 | `/buyers` | 角色可见性与越权拒绝 | 买家/卖家/企业/供应商分流 | 每个角色只看到可执行动作，服务端二次校验 | P1 | pricing-dev | PLANNED |
| UI-0914 | ecosystem | 角色落地页 | `/buyers` | 表单校验 / 幂等 / 草稿 | 买家/卖家/企业/供应商分流 | 减少流失与重复数据，提交可重试 | P1 | pricing-dev | PLANNED |
| UI-0915 | ecosystem | 角色落地页 | `/buyers` | 移动端 / 键盘 / aria | 买家/卖家/企业/供应商分流 | 390px 可用，键盘可达，读屏可理解 | P1 | pricing-dev | PLANNED |
| UI-0916 | ecosystem | 角色落地页 | `/buyers` | 列表筛选 / 排序 / 分页 | 买家/卖家/企业/供应商分流 | 从海量供给中快速定位，保留筛选状态 | P1 | pricing-dev | PLANNED |
| UI-0917 | ecosystem | 角色落地页 | `/buyers` | 详情与业务上下文串联 | 买家/卖家/企业/供应商分流 | 从详情直达报价/下单/文件/问题/售后 | P0 | pricing-dev | PLANNED |
| UI-0918 | ecosystem | 角色落地页 | `/buyers` | 状态机 / 审计 / 回滚 | 买家/卖家/企业/供应商分流 | 状态流转可解释、可追溯、可恢复 | P1 | pricing-dev | PLANNED |
| UI-0919 | ecosystem | 角色落地页 | `/buyers` | 埋点 / 漏斗 / 指标 | 买家/卖家/企业/供应商分流 | 每个关键动作可计量，支持盈利分析 | P2 | pricing-dev | PLANNED |
| UI-0920 | ecosystem | 角色落地页 | `/buyers` | API / 文件 / 通知闭环 | 买家/卖家/企业/供应商分流 | 跨端、跨角色、跨系统的数据一致交付 | P2 | pricing-dev | PLANNED |
| UI-0921 | ecosystem | 新用户引导 | `/register` | 首屏价值主张与主 CTA | 身份、企业、KYC 与首单 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-external-agent | PLANNED |
| UI-0922 | ecosystem | 新用户引导 | `/register` | 空态 / 错误态 / 加载态 | 身份、企业、KYC 与首单 | 异常可恢复，避免白屏与重复提交 | P1 | db-external-agent | PLANNED |
| UI-0923 | ecosystem | 新用户引导 | `/register` | 角色可见性与越权拒绝 | 身份、企业、KYC 与首单 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-external-agent | PLANNED |
| UI-0924 | ecosystem | 新用户引导 | `/register` | 表单校验 / 幂等 / 草稿 | 身份、企业、KYC 与首单 | 减少流失与重复数据，提交可重试 | P1 | db-external-agent | PLANNED |
| UI-0925 | ecosystem | 新用户引导 | `/register` | 移动端 / 键盘 / aria | 身份、企业、KYC 与首单 | 390px 可用，键盘可达，读屏可理解 | P1 | db-external-agent | PLANNED |
| UI-0926 | ecosystem | 新用户引导 | `/register` | 列表筛选 / 排序 / 分页 | 身份、企业、KYC 与首单 | 从海量供给中快速定位，保留筛选状态 | P1 | db-external-agent | PLANNED |
| UI-0927 | ecosystem | 新用户引导 | `/register` | 详情与业务上下文串联 | 身份、企业、KYC 与首单 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-external-agent | PLANNED |
| UI-0928 | ecosystem | 新用户引导 | `/register` | 状态机 / 审计 / 回滚 | 身份、企业、KYC 与首单 | 状态流转可解释、可追溯、可恢复 | P1 | db-external-agent | PLANNED |
| UI-0929 | ecosystem | 新用户引导 | `/register` | 埋点 / 漏斗 / 指标 | 身份、企业、KYC 与首单 | 每个关键动作可计量，支持盈利分析 | P2 | db-external-agent | PLANNED |
| UI-0930 | ecosystem | 新用户引导 | `/register` | API / 文件 / 通知闭环 | 身份、企业、KYC 与首单 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-external-agent | PLANNED |
| UI-0931 | ecosystem | 通知中心 | `/messages` | 首屏价值主张与主 CTA | 待办、系统、商机与降噪 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | project-task-dev | PLANNED |
| UI-0932 | ecosystem | 通知中心 | `/messages` | 空态 / 错误态 / 加载态 | 待办、系统、商机与降噪 | 异常可恢复，避免白屏与重复提交 | P1 | project-task-dev | PLANNED |
| UI-0933 | ecosystem | 通知中心 | `/messages` | 角色可见性与越权拒绝 | 待办、系统、商机与降噪 | 每个角色只看到可执行动作，服务端二次校验 | P1 | project-task-dev | PLANNED |
| UI-0934 | ecosystem | 通知中心 | `/messages` | 表单校验 / 幂等 / 草稿 | 待办、系统、商机与降噪 | 减少流失与重复数据，提交可重试 | P1 | project-task-dev | PLANNED |
| UI-0935 | ecosystem | 通知中心 | `/messages` | 移动端 / 键盘 / aria | 待办、系统、商机与降噪 | 390px 可用，键盘可达，读屏可理解 | P1 | project-task-dev | PLANNED |
| UI-0936 | ecosystem | 通知中心 | `/messages` | 列表筛选 / 排序 / 分页 | 待办、系统、商机与降噪 | 从海量供给中快速定位，保留筛选状态 | P1 | project-task-dev | PLANNED |
| UI-0937 | ecosystem | 通知中心 | `/messages` | 详情与业务上下文串联 | 待办、系统、商机与降噪 | 从详情直达报价/下单/文件/问题/售后 | P0 | project-task-dev | PLANNED |
| UI-0938 | ecosystem | 通知中心 | `/messages` | 状态机 / 审计 / 回滚 | 待办、系统、商机与降噪 | 状态流转可解释、可追溯、可恢复 | P1 | project-task-dev | PLANNED |
| UI-0939 | ecosystem | 通知中心 | `/messages` | 埋点 / 漏斗 / 指标 | 待办、系统、商机与降噪 | 每个关键动作可计量，支持盈利分析 | P2 | project-task-dev | PLANNED |
| UI-0940 | ecosystem | 通知中心 | `/messages` | API / 文件 / 通知闭环 | 待办、系统、商机与降噪 | 跨端、跨角色、跨系统的数据一致交付 | P2 | project-task-dev | PLANNED |
| UI-0941 | ecosystem | 消息会话 | `/messages` | 首屏价值主张与主 CTA | 询价、订单、售后与文件 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | pricing-dev | PLANNED |
| UI-0942 | ecosystem | 消息会话 | `/messages` | 空态 / 错误态 / 加载态 | 询价、订单、售后与文件 | 异常可恢复，避免白屏与重复提交 | P1 | pricing-dev | PLANNED |
| UI-0943 | ecosystem | 消息会话 | `/messages` | 角色可见性与越权拒绝 | 询价、订单、售后与文件 | 每个角色只看到可执行动作，服务端二次校验 | P1 | pricing-dev | PLANNED |
| UI-0944 | ecosystem | 消息会话 | `/messages` | 表单校验 / 幂等 / 草稿 | 询价、订单、售后与文件 | 减少流失与重复数据，提交可重试 | P1 | pricing-dev | PLANNED |
| UI-0945 | ecosystem | 消息会话 | `/messages` | 移动端 / 键盘 / aria | 询价、订单、售后与文件 | 390px 可用，键盘可达，读屏可理解 | P1 | pricing-dev | PLANNED |
| UI-0946 | ecosystem | 消息会话 | `/messages` | 列表筛选 / 排序 / 分页 | 询价、订单、售后与文件 | 从海量供给中快速定位，保留筛选状态 | P1 | pricing-dev | PLANNED |
| UI-0947 | ecosystem | 消息会话 | `/messages` | 详情与业务上下文串联 | 询价、订单、售后与文件 | 从详情直达报价/下单/文件/问题/售后 | P0 | pricing-dev | PLANNED |
| UI-0948 | ecosystem | 消息会话 | `/messages` | 状态机 / 审计 / 回滚 | 询价、订单、售后与文件 | 状态流转可解释、可追溯、可恢复 | P1 | pricing-dev | PLANNED |
| UI-0949 | ecosystem | 消息会话 | `/messages` | 埋点 / 漏斗 / 指标 | 询价、订单、售后与文件 | 每个关键动作可计量，支持盈利分析 | P2 | pricing-dev | PLANNED |
| UI-0950 | ecosystem | 消息会话 | `/messages` | API / 文件 / 通知闭环 | 询价、订单、售后与文件 | 跨端、跨角色、跨系统的数据一致交付 | P2 | pricing-dev | PLANNED |
| UI-0951 | ecosystem | 评论社区 | `/comments` | 首屏价值主张与主 CTA | 真实交易评价、图片与治理 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-external-agent | PLANNED |
| UI-0952 | ecosystem | 评论社区 | `/comments` | 空态 / 错误态 / 加载态 | 真实交易评价、图片与治理 | 异常可恢复，避免白屏与重复提交 | P1 | db-external-agent | PLANNED |
| UI-0953 | ecosystem | 评论社区 | `/comments` | 角色可见性与越权拒绝 | 真实交易评价、图片与治理 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-external-agent | PLANNED |
| UI-0954 | ecosystem | 评论社区 | `/comments` | 表单校验 / 幂等 / 草稿 | 真实交易评价、图片与治理 | 减少流失与重复数据，提交可重试 | P1 | db-external-agent | PLANNED |
| UI-0955 | ecosystem | 评论社区 | `/comments` | 移动端 / 键盘 / aria | 真实交易评价、图片与治理 | 390px 可用，键盘可达，读屏可理解 | P1 | db-external-agent | PLANNED |
| UI-0956 | ecosystem | 评论社区 | `/comments` | 列表筛选 / 排序 / 分页 | 真实交易评价、图片与治理 | 从海量供给中快速定位，保留筛选状态 | P1 | db-external-agent | PLANNED |
| UI-0957 | ecosystem | 评论社区 | `/comments` | 详情与业务上下文串联 | 真实交易评价、图片与治理 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-external-agent | PLANNED |
| UI-0958 | ecosystem | 评论社区 | `/comments` | 状态机 / 审计 / 回滚 | 真实交易评价、图片与治理 | 状态流转可解释、可追溯、可恢复 | P1 | db-external-agent | PLANNED |
| UI-0959 | ecosystem | 评论社区 | `/comments` | 埋点 / 漏斗 / 指标 | 真实交易评价、图片与治理 | 每个关键动作可计量，支持盈利分析 | P2 | db-external-agent | PLANNED |
| UI-0960 | ecosystem | 评论社区 | `/comments` | API / 文件 / 通知闭环 | 真实交易评价、图片与治理 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-external-agent | PLANNED |
| UI-0961 | ecosystem | 客户服务 | `/support` | 首屏价值主张与主 CTA | 工单、知识库、SLA 与升级 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | project-task-dev | PLANNED |
| UI-0962 | ecosystem | 客户服务 | `/support` | 空态 / 错误态 / 加载态 | 工单、知识库、SLA 与升级 | 异常可恢复，避免白屏与重复提交 | P1 | project-task-dev | PLANNED |
| UI-0963 | ecosystem | 客户服务 | `/support` | 角色可见性与越权拒绝 | 工单、知识库、SLA 与升级 | 每个角色只看到可执行动作，服务端二次校验 | P1 | project-task-dev | PLANNED |
| UI-0964 | ecosystem | 客户服务 | `/support` | 表单校验 / 幂等 / 草稿 | 工单、知识库、SLA 与升级 | 减少流失与重复数据，提交可重试 | P1 | project-task-dev | PLANNED |
| UI-0965 | ecosystem | 客户服务 | `/support` | 移动端 / 键盘 / aria | 工单、知识库、SLA 与升级 | 390px 可用，键盘可达，读屏可理解 | P1 | project-task-dev | PLANNED |
| UI-0966 | ecosystem | 客户服务 | `/support` | 列表筛选 / 排序 / 分页 | 工单、知识库、SLA 与升级 | 从海量供给中快速定位，保留筛选状态 | P1 | project-task-dev | PLANNED |
| UI-0967 | ecosystem | 客户服务 | `/support` | 详情与业务上下文串联 | 工单、知识库、SLA 与升级 | 从详情直达报价/下单/文件/问题/售后 | P0 | project-task-dev | PLANNED |
| UI-0968 | ecosystem | 客户服务 | `/support` | 状态机 / 审计 / 回滚 | 工单、知识库、SLA 与升级 | 状态流转可解释、可追溯、可恢复 | P1 | project-task-dev | PLANNED |
| UI-0969 | ecosystem | 客户服务 | `/support` | 埋点 / 漏斗 / 指标 | 工单、知识库、SLA 与升级 | 每个关键动作可计量，支持盈利分析 | P2 | project-task-dev | PLANNED |
| UI-0970 | ecosystem | 客户服务 | `/support` | API / 文件 / 通知闭环 | 工单、知识库、SLA 与升级 | 跨端、跨角色、跨系统的数据一致交付 | P2 | project-task-dev | PLANNED |
| UI-0971 | ecosystem | 信任中心 | `/accessibility` | 首屏价值主张与主 CTA | 资质、隐私、安全与合规 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | pricing-dev | PLANNED |
| UI-0972 | ecosystem | 信任中心 | `/accessibility` | 空态 / 错误态 / 加载态 | 资质、隐私、安全与合规 | 异常可恢复，避免白屏与重复提交 | P1 | pricing-dev | PLANNED |
| UI-0973 | ecosystem | 信任中心 | `/accessibility` | 角色可见性与越权拒绝 | 资质、隐私、安全与合规 | 每个角色只看到可执行动作，服务端二次校验 | P1 | pricing-dev | PLANNED |
| UI-0974 | ecosystem | 信任中心 | `/accessibility` | 表单校验 / 幂等 / 草稿 | 资质、隐私、安全与合规 | 减少流失与重复数据，提交可重试 | P1 | pricing-dev | PLANNED |
| UI-0975 | ecosystem | 信任中心 | `/accessibility` | 移动端 / 键盘 / aria | 资质、隐私、安全与合规 | 390px 可用，键盘可达，读屏可理解 | P1 | pricing-dev | PLANNED |
| UI-0976 | ecosystem | 信任中心 | `/accessibility` | 列表筛选 / 排序 / 分页 | 资质、隐私、安全与合规 | 从海量供给中快速定位，保留筛选状态 | P1 | pricing-dev | PLANNED |
| UI-0977 | ecosystem | 信任中心 | `/accessibility` | 详情与业务上下文串联 | 资质、隐私、安全与合规 | 从详情直达报价/下单/文件/问题/售后 | P0 | pricing-dev | PLANNED |
| UI-0978 | ecosystem | 信任中心 | `/accessibility` | 状态机 / 审计 / 回滚 | 资质、隐私、安全与合规 | 状态流转可解释、可追溯、可恢复 | P1 | pricing-dev | PLANNED |
| UI-0979 | ecosystem | 信任中心 | `/accessibility` | 埋点 / 漏斗 / 指标 | 资质、隐私、安全与合规 | 每个关键动作可计量，支持盈利分析 | P2 | pricing-dev | PLANNED |
| UI-0980 | ecosystem | 信任中心 | `/accessibility` | API / 文件 / 通知闭环 | 资质、隐私、安全与合规 | 跨端、跨角色、跨系统的数据一致交付 | P2 | pricing-dev | PLANNED |
| UI-0981 | ecosystem | 套餐与权益 | `/enterprises` | 首屏价值主张与主 CTA | 免费/专业/企业版与权益 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | db-external-agent | PLANNED |
| UI-0982 | ecosystem | 套餐与权益 | `/enterprises` | 空态 / 错误态 / 加载态 | 免费/专业/企业版与权益 | 异常可恢复，避免白屏与重复提交 | P1 | db-external-agent | PLANNED |
| UI-0983 | ecosystem | 套餐与权益 | `/enterprises` | 角色可见性与越权拒绝 | 免费/专业/企业版与权益 | 每个角色只看到可执行动作，服务端二次校验 | P1 | db-external-agent | PLANNED |
| UI-0984 | ecosystem | 套餐与权益 | `/enterprises` | 表单校验 / 幂等 / 草稿 | 免费/专业/企业版与权益 | 减少流失与重复数据，提交可重试 | P1 | db-external-agent | PLANNED |
| UI-0985 | ecosystem | 套餐与权益 | `/enterprises` | 移动端 / 键盘 / aria | 免费/专业/企业版与权益 | 390px 可用，键盘可达，读屏可理解 | P1 | db-external-agent | PLANNED |
| UI-0986 | ecosystem | 套餐与权益 | `/enterprises` | 列表筛选 / 排序 / 分页 | 免费/专业/企业版与权益 | 从海量供给中快速定位，保留筛选状态 | P1 | db-external-agent | PLANNED |
| UI-0987 | ecosystem | 套餐与权益 | `/enterprises` | 详情与业务上下文串联 | 免费/专业/企业版与权益 | 从详情直达报价/下单/文件/问题/售后 | P0 | db-external-agent | PLANNED |
| UI-0988 | ecosystem | 套餐与权益 | `/enterprises` | 状态机 / 审计 / 回滚 | 免费/专业/企业版与权益 | 状态流转可解释、可追溯、可恢复 | P1 | db-external-agent | PLANNED |
| UI-0989 | ecosystem | 套餐与权益 | `/enterprises` | 埋点 / 漏斗 / 指标 | 免费/专业/企业版与权益 | 每个关键动作可计量，支持盈利分析 | P2 | db-external-agent | PLANNED |
| UI-0990 | ecosystem | 套餐与权益 | `/enterprises` | API / 文件 / 通知闭环 | 免费/专业/企业版与权益 | 跨端、跨角色、跨系统的数据一致交付 | P2 | db-external-agent | PLANNED |
| UI-0991 | ecosystem | 伙伴与推荐 | `/developers` | 首屏价值主张与主 CTA | 服务商、API、渠道与分润 | 把用户 10 秒内带到主路径，减少无效点击 | P0 | project-task-dev | PLANNED |
| UI-0992 | ecosystem | 伙伴与推荐 | `/developers` | 空态 / 错误态 / 加载态 | 服务商、API、渠道与分润 | 异常可恢复，避免白屏与重复提交 | P1 | project-task-dev | PLANNED |
| UI-0993 | ecosystem | 伙伴与推荐 | `/developers` | 角色可见性与越权拒绝 | 服务商、API、渠道与分润 | 每个角色只看到可执行动作，服务端二次校验 | P1 | project-task-dev | PLANNED |
| UI-0994 | ecosystem | 伙伴与推荐 | `/developers` | 表单校验 / 幂等 / 草稿 | 服务商、API、渠道与分润 | 减少流失与重复数据，提交可重试 | P1 | project-task-dev | PLANNED |
| UI-0995 | ecosystem | 伙伴与推荐 | `/developers` | 移动端 / 键盘 / aria | 服务商、API、渠道与分润 | 390px 可用，键盘可达，读屏可理解 | P1 | project-task-dev | PLANNED |
| UI-0996 | ecosystem | 伙伴与推荐 | `/developers` | 列表筛选 / 排序 / 分页 | 服务商、API、渠道与分润 | 从海量供给中快速定位，保留筛选状态 | P1 | project-task-dev | PLANNED |
| UI-0997 | ecosystem | 伙伴与推荐 | `/developers` | 详情与业务上下文串联 | 服务商、API、渠道与分润 | 从详情直达报价/下单/文件/问题/售后 | P0 | project-task-dev | PLANNED |
| UI-0998 | ecosystem | 伙伴与推荐 | `/developers` | 状态机 / 审计 / 回滚 | 服务商、API、渠道与分润 | 状态流转可解释、可追溯、可恢复 | P1 | project-task-dev | PLANNED |
| UI-0999 | ecosystem | 伙伴与推荐 | `/developers` | 埋点 / 漏斗 / 指标 | 服务商、API、渠道与分润 | 每个关键动作可计量，支持盈利分析 | P2 | project-task-dev | PLANNED |
| UI-1000 | ecosystem | 伙伴与推荐 | `/developers` | API / 文件 / 通知闭环 | 服务商、API、渠道与分润 | 跨端、跨角色、跨系统的数据一致交付 | P2 | project-task-dev | PLANNED |
