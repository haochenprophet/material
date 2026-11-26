# 价格 / 报价引擎（PricingEngine）

## 1. 定位

`PricingEngine` 是物料平台的**价格/报价领域逻辑**，负责把「价格簿 + 数量 + 客户 + 币种 + 税费」解析成一张可落库、可审批的报价明细。

| 项 | 值 |
| --- | --- |
| 实现 | `material/platform/app/Data/PricingEngine.php` |
| 测试 | `material/platform/tests/pricing-engine.php` |
| 运行测试 | `php material/platform/tests/pricing-engine.php` |
| 运行环境 | PHP 8.4、`declare(strict_types=1)`、无 Composer 依赖 |
| 数据依赖 | 纯数组入参；**不访问数据库、不调用外部汇率服务** |
| 当前测试 | **148 PASS / 0 FAIL** |

设计原则：

1. **纯函数式编排**：价格簿、汇率、税率全部由调用方注入数组快照，引擎本身无状态（除构造函数可注入默认价格簿）。
2. **业务拒绝不抛异常**：缺价、低于 MOQ、币种无汇率等返回 `status = rejected` + `reasons`，便于直接展示给用户；只有**配置错误**（未知舍入模式、非法税率/毛利、精度越界）才抛 `InvalidArgumentException`。
3. **金额口径可审计**：每个中间量（原价、阶梯、折扣率、成本、毛利、最低售价、税额）都出现在输出明细里，便于报价复核与审批留痕。

## 2. 价格簿结构

```php
$book = [
    'base_currency' => 'CNY',                 // 记账/校验基准币种
    'fx'            => ['USD' => 7.1, 'EUR' => 7.8], // 1 单位外币 = X 单位基准币种
    'entries'       => [
        [
            'key'            => 'sup-S009-US',   // 可选，用于审计回溯
            'sku'            => 'GRM188R71H104KA93D',
            'type'           => 'supplier',      // customer | standard | supplier
            'supplier_id'    => 'S009',          // null / '*' 表示不限
            'customer_id'    => 'C001',          // null / '*' 表示不限
            'currency'       => 'USD',           // 条目币种（价格/成本都按此币种）
            'list_price'     => 3.00,            // 原价（未税）
            'cost'           => 2.00,            // 成本（未税，条目币种）
            'moq'            => 1000,            // 最小起订量，默认 1
            'increment'      => 100,             // 起订步长（整箱/整卷），可选
            'tiers'          => [                // 阶梯价，min_qty 升序
                ['min_qty' => 1000, 'price' => 2.80],
                ['min_qty' => 5000, 'price' => 2.55],
            ],
            'customer_tiers' => ['A' => 0.10, 'B' => 0.20], // 等级折扣，也接受 ['discount'=>0.1] / ['rate'=>0.1]
            'quantity_discounts' => [            // 数量折扣（在阶梯价之上再打折）
                ['min_qty' => 1000, 'rate' => 0.02],
            ],
            'min_margin'     => 0.10,            // 毛利底线（审批用），默认 0.10
            'target_margin'  => 0.20,            // 目标毛利（最低售价校验），可选
            'max_discount'   => 0.20,            // 折扣阈值（审批用），默认 0.20
            'effective_from' => '2026-01-01',    // 生效期
            'effective_to'   => null,            // 失效期，null = 长期
            'status'         => 'active',        // 仅 active 参与选价
        ],
    ],
];
```

要点：

- **供应商价 / 客户价 / 币种**都由同一条目表达：`type` 区分价格角色，`supplier_id` / `customer_id` 表达归属，`currency` 表达币种。
- `list_price`、`tiers[].price`、`cost` 使用**条目币种**；`line.cost_base`、毛利、折扣校验使用**基准币种**。
- 汇率是**快照数组**，生产环境应由定时任务把当日汇率写入后传入，引擎内不做任何网络访问。

## 3. 价格优先级（选价顺序）

同一 SKU 可能命中多条价格簿条目，解析顺序固定为：

| 步骤 | 规则 |
| --- | --- |
| 1 | **硬过滤**：SKU 必须一致；`status` 必须为 `active`；`date` 必须落在 `effective_from`–`effective_to` 内；指定了 `supplier_id` 时，条目供应商必须一致或未限定；指定了客户时，客户专属条目优先、非专属条目兜底；**未指定客户时不命中客户专属条目** |
| 2 | **评分**：客户专属 `+100` / 通用 `+50`；供应商精确匹配 `+30`；`type` 为 `customer +15`、`standard +10`、其他（supplier）`+5` |
| 3 | **同分**：`effective_from` 较新者优先；仍相同则取价格簿数组中**先定义**者 |

优先级排序（高 → 低）：

```text
客户专属价（同客户）
  > 供应商专属价（同供应商）
  > 通用标准价
  > 供应商成本价（作为兜底售价，type=supplier）
```

> 注意：`type` 只影响**同分排序**，不会跨过「客户专属 > 通用」这条主线。未指定客户时客户专属条目会被直接过滤，避免误用他人协议价。

## 4. 价格组合与折扣叠加

单行价格的合成顺序（每一步都记录在明细里）。若条目定义了 `ladder`，先由量价阶梯解析出原价与档位（见第 5 节），再进入下列流程：

```text
1. 原价 list_price（折算到基准币种）
2. 阶梯价：取 min_qty ≤ qty 的最大档，覆盖原价；未达最低档则用原价
3. 手工改价 override_price：优先级最高，直接覆盖 2，且不再叠加后续折扣
4. 客户等级折扣 customer_tiers[level]
5. 数量折扣 quantity_discounts（min_qty ≤ qty 的最大档）
6. 折算到报价币种
7. 按舍入策略取整
```

- **阶梯价**与**数量折扣**是两件事：阶梯价替换基准单价，数量折扣是在替换后的价格上再乘 `(1 - rate)`；两者都配置时按上述顺序相乘。
- **客户等级价**同样在阶梯价之后按比例相乘，三个折扣不会互相"覆盖"。
- **手工改价**（`override_price`，按**报价币种**给出）覆盖一切折扣，并且必定进入审批。

### MOQ 与起订步长（直接拒绝，不可审批）

| 规则 | 说明 |
| --- | --- |
| `moq` | `qty < moq` → `below_moq`，拒绝 |
| `increment` | `qty` 不是 `increment` 整数倍 → `qty_step_mismatch`，拒绝 |
| 缺省 | `moq` 默认 1、`increment` 默认不校验 |

## 5. 量价阶梯（标准 10 档精细量价模型）

物料类目（连接器、被动件、结构件等）的采购量经常跨几个数量级（打样 1 件 → 量产 10000K），单一 `tiers` 列表不足以表达「断点 + 缺口 + 顶档」的精细规则。本引擎内置一套**标准 10 档量价阶梯**，同时支持任意自定义断点，并可一键导入价格簿。

### 5.1 标准档位

| 档位 | 数量区间 | 标签 | 说明 |
| --- | --- | --- | --- |
| 1 | `[1, 10)` | `1-10` | 打样 / 小批 |
| 2 | `[10, 100)` | `10-100` | 小批 |
| 3 | `[100, 1K)` | `100-1K` | 中批 |
| 4 | `[1K, 5K)` | `1K-5K` | 量产起步 |
| 5 | `[5K, 10K)` | `5K-10K` | 量产 |
| 6 | `[10K, 100K)` | `10K-100K` | 批量基准（10K 锚点） |
| 7 | `[100K, 1000K)` | `100K-1000K` | 默认与 10K 同价 |
| 8 | `[1000K, 5000K)` | `1000K-5000K` | 默认与 10K 同价 |
| 9 | `[5000K, 10000K)` | `5000K-10000K` | 默认与 10K 同价 |
| 10 | `[10000K, +∞)` | `10000K+` | 默认与 10K 同价 |

区间为**半开区间** `[min_qty, max_qty)`，连续覆盖、无空洞；末档开放（无上限）。数量标签统一用 `K` 记法（`1000K` = 1M），与业务口语一致。

### 5.2 10K 之后默认与 10K 相等

- 调用方只需给出 1–10K 的前 6 档价格，**100K / 1000K / 5000K / 10000K 四档默认继承 10K 档价格**（`source = default_flat`），避免「越买越便宜」的无界让利。
- 若确需给超大单更深折扣，可显式覆盖任意后段档位（`source = explicit`）；未给出的后段档位继续按前一档继承。
- 中间档位留空（`null`）时按**前一档**继承（`source = inherited`），不会凭空放大折扣；若 10K 锚点本身缺失，会给出 `flat_anchor_inherited` 告警。

### 5.3 两种量价口径

| 口径 | 常量 | 规则 | 用途 |
| --- | --- | --- | --- |
| 整单档价（all-units） | `LADDER_MODE_ALL_UNITS` | 整单所有数量取所在档的单价 | 对外报价（默认；`priceLine()` 只支持此口径） |
| 累进档价（incremental） | `LADDER_MODE_INCREMENTAL` | 按 `(上一断点, 本断点]` 分段累加，每段用该档价 | 采购成本测算 / 拆单比价（独立调用 `ladderPrice()`） |

示例（档价 18.50 / 18.20 / 17.80…）：

```text
200 件 all-units  ：200 × 17.80 = 3560.00
200 件 incremental：10×18.50 + 90×18.20 + 100×17.80 = 3603.00（平均 18.02）
```

> all-units 让整单享受档位价，因此总额 ≤ 同数量下的 incremental；incremental 更接近「边际成本」，只用于测算，不进入 `quote_line`。

### 5.4 导入流程（进入系统）

```php
// 1) 标准 10 档：只填到 10K，其余默认与 10K 同价
$ladder = PricingEngine::standardLadder([18.50, 18.20, 17.80, 17.20, 16.60, 16.20]);

// 2) 也支持数量键 / 标签键导入，或显式覆盖 100K 以上档位
$ladder = PricingEngine::standardLadder(['1-10' => 18.50, '10K' => 16.20, '100K' => 16.00]);
$ladder = PricingEngine::standardLadder([18.50, 18.20, 17.80, 17.20, 16.60, 16.20, 16.00, 15.80, 15.50, 15.20]);

// 3) 导入前预检：返回 errors / warnings，不抛异常
$check = PricingEngine::validateLadder($ladder);

// 4) 转成价格簿条目，直接放入 $book['entries']
$entry = PricingEngine::ladderToEntry($ladder, [
    'sku' => 'TE-170364-1',
    'supplier_id' => 'S001',
    'currency' => 'CNY',
    'cost' => 12.00,
    'min_margin' => 0.12,
]);
```

导入后的条目同时带 `ladder`（原始定义，便于回显/审计）与 `tiers`（派生档位，兼容既有价格簿读取）；`list_price` 自动取首档价，`moq` 取首档起点。存量 `tiers` 可用 `PricingEngine::ladderFromTiers($tiers)` 无损反向迁移（保留原断点，不吸附标准 10 档）。

### 5.5 精细管理规则（校验与告警）

| 规则 | 级别 | 说明 |
| --- | --- | --- |
| 断点必须 > 0、唯一、可自动排序 | 硬错误（抛异常） | 防止重复档 / 0 档 |
| 首档必须定价 | 硬错误 | 否则无法给出任何报价 |
| 价格随数量单调不增 | 硬错误 | 量大价高直接拒绝 |
| `total_price_inversion` | 告警 | 断点处「买更多反而更便宜」（all-units 固有锯齿，需人工确认让利是否失控） |
| `steep_discount` | 告警 | 相邻档折扣超过 `max_step_discount`（默认 50%） |
| `flat_anchor_inherited` | 告警 | 10K 锚点未显式定价，靠前一档继承 |
| `uncovered_low_qty` | 告警 | 首档 > 1，存在无阶梯价的低量区间 |

### 5.6 阶梯报价优化器（后台 3 档 → 标准 10 档）

现有 `views/pages/seller.php` 的阶梯价表单是静态 3 档（1–9 / 10–99 / 100+）。`PricingEngine::optimizeLadder()` 把任意合法阶梯优化成标准 10 档，并输出后台行数据与变更清单：

```php
$opt = PricingEngine::optimizeLadder([
    ['min_qty' => 1,   'price' => 18.50],
    ['min_qty' => 10,  'price' => 17.20],
    ['min_qty' => 100, 'price' => 15.80],
]);
// $opt['ladder']  优化后的 10 档阶梯
// $opt['rows']    后台行：区间 / 价格 / 折扣 / 来源
// $opt['changes'] 变更清单（extended / flat_after / raised_to_margin_floor …）
// $opt['summary'] 首档价 / 最大折扣 / 毛利底线价 / 目标价
```

优化规则：

| 输入情况 | 优化动作 |
| --- | --- |
| 只有少数断点（如 3 档） | 扩展为标准 10 档；缺失档位按前一档继承（**不凭空新增让利**） |
| 10K 之后无定价 | 默认与 10K 同价 |
| 给出 `target_price_at_flat_after` | 在最后一个显式锚点与 10K 目标价之间按**对数数量几何插值** |
| 给出 `cost` + `min_margin` | 低于毛利底线最低售价的档位抬到 `cost/(1-min_margin)`（向上取整） |
| 给出 `max_discount` | 低于首档 ×(1-max_discount) 的档位抬到封顶价 |
| 断点总价低于上一断点总价 | 抬到安全价（买更多总价不低于上一档） |
| 相邻档降幅 > `max_step_discount`（默认 15%） | 告警；`clamp_steps=true` 时自动收紧 |
| 断点非标准 | 首档非 1 或含非标准断点时保留自定义断点 |

截图三档的优化结果：

```text
1–9            18.50   基准价
10–99          17.20   -7.0%
100–999        15.80   -14.6%
1,000–4,999    15.80   继承上一档
5,000–9,999    15.80   继承上一档
10,000–99,999  15.80   继承上一档
100,000+       15.80   默认同 10K（其后各档相同）
```

若运营给出 10K 目标价（如 14.80），则自动插值：1K → 15.29、5K → 14.95、10K → 14.80，10K 之后仍为 14.80。

后台行数据字段（`PricingEngine::tierEditorRows()`）：`range`（`1–9` / `1,000–4,999` / `10,000,000+`）、`price`、`price_input`（`18.50`）、`unit`（`元/个`）、`discount` / `discount_label`（`-14.6%`）、`source` / `source_label`（手工定价 / 继承上一档 / 默认同 10K / 按目标插值 / 毛利兜底 / 折扣封顶）、`note`、`input_name`（`tier_price[1000]`）、`is_anchor`。

#### 已接入：卖家提报页（`views/pages/seller.php`）

卖家提报表单已改为标准 10 档模型：1–9 件使用「起售价」，10–10K 共 5 个锚点可编辑，10K 以上默认与 10K 同价；页面同时提供 MOQ、实时折扣与买家视角预览。提交时 `Router` 用 `PricingEngine::normalizeLadder()` 校验价格随数量单调不增，`PdoListingWriter` 写入 `listing.price_mode='tier'`、`listing.moq` 与 `listing_tier_price` 明细。

```php
// 替换原静态 3 档 HTML
$tierRows = PricingEngine::tierEditorRows(
    PricingEngine::optimizeLadder([
        ['min_qty' => 1,   'price' => 18.50],
        ['min_qty' => 10,  'price' => 17.20],
        ['min_qty' => 100, 'price' => 15.80],
    ])['ladder']
);
$tierHtml = '<div class="tier-editor">';
foreach ($tierRows as $row) {
    $tierHtml .= '<div class="tier-row">'
        . '<span>' . CuiHtml::e($row['range']) . '</span>'
        . '<input class="input" name="' . CuiHtml::e($row['input_name']) . '"'
        . ' value="' . CuiHtml::e($row['price_input']) . '" inputmode="decimal">'
        . '<span>' . CuiHtml::e($row['unit']) . '</span>'
        . '<em class="tier-discount">' . CuiHtml::e($row['discount_label']) . '</em>'
        . '</div>';
}
$tierHtml .= '</div>';
// CuiCard::header('阶梯价', '按数量自动生效 · 10K 以上与 10K 同价') . $tierHtml
```

> 视图层只负责表单与预览，价格规则（阶梯校验、10K 平价、折扣展示）全部由 `PricingEngine` 提供，避免前后端两套口径。

### 5.7 参考模型

量价阶梯的建模与治理参考了以下公开研究与行业实践（外部资料，仅作为模型依据）：

- [All-units vs incremental 阈值折扣比较（Journal of Revenue and Pricing Management, Springer）](https://link.springer.com/article/10.1057/s41272-016-0060-2#1)
- [多断点数量折扣排程：all-unit 还是 incremental（Taylor & Francis）](https://www.tandfonline.com/doi/abs/10.1080/0740817X.2011.568038#1)
- [含 all-units / incremental 的 EOQ 价格断点模型（Springer 章节）](https://link.springer.com/chapter/10.1007/978-3-319-65696-0_4#1)
- [B2B volume discount 的档位与门槛规则实践（ChannelDock）](https://channeldock.com/zh-cn/blogs/b2b-volume-discounts-wholesale-portal/)
- [Tiered pricing / volume rule 的 Min-Max 区间与开放顶档（Spree Commerce）](https://spreecommerce.org/tiered-pricing/)

## 6. 成本与毛利

成本取值优先级（统一折算为基准币种）：

```text
1. line.cost_base            （基准币种，调用方直传）
2. entry.cost                （条目币种 → 基准币种）
3. 同 SKU 活跃条目中最便宜的 cost  （兜底）
4. 都没有 → cost_base = null，跳过毛利校验（明细中 gross_margin = null）
```

核心公式：

```text
毛利率        = (净单价 - 成本) / 净单价
最低售价      = 成本 / (1 - 目标毛利)        // PricingEngine::minimumPrice()
最低售价(底线) = 成本 / (1 - 毛利底线)
```

- `target_margin`（目标毛利）：只有**显式配置**（`options.target_margin` 或条目 `target_margin`）时才计算并校验 `最低售价`，命中则追加审批原因 `below_target_price`。
- `min_margin`（毛利底线）：默认 `0.10`，始终校验；命中追加 `below_margin_floor`。
- 两者都在**基准币种**用未舍入值比较，输出里给出按策略舍入后的 `min_price_base` / `target_price_base`，仅用于展示。
- 成本缺失时不做毛利判断（避免把"没有成本数据"误判成"低毛利"）。

示例（测试用例）：

```text
成本 12.00，目标毛利 25%  → 最低售价 16.00
售价 18.50                → 毛利率 35.14%，不审批
售价 14.80                → 低于最低售价 16.00 → needs_approval（below_target_price）
成本 12.00，毛利底线 10%  → 最低售价 13.33
售价 9.25                 → 毛利率 -29.73% → needs_approval（below_margin_floor）
```

## 7. 汇率

约定：`fx[币种]` 表示 **1 单位该币种 = X 单位基准币种**。

```text
USD → CNY ：金额 × fx['USD']              （100 USD × 7.1 = 710 CNY）
CNY → USD ：金额 ÷ fx['USD']              （710 CNY ÷ 7.1 = 100 USD）
任意 A→B  ：金额 × fx[A] ÷ fx[B]
基准币种自身汇率恒为 1（即使外部数组写错也会被覆盖）。
```

- 报价币种由 `options.currency` 指定，缺省 = 价格簿 `base_currency`；单行调用时可用 `line.currency`。
- 条目币种或报价币种不在 `fx` 表中 → `unsupported_currency`，**拒绝**（不会静默按 1:1 处理）。
- 换算只发生在**输出前最后一步**；折扣率、毛利、审批判断全部在基准币种完成，避免汇率舍入影响审批边界。

## 8. 税费

- 本引擎输出的 `unit_price` / `amount` 均为**未税价**，税额单独计算。
- 行税额：`tax = round(amount × tax_rate)`；整单税额 = 各行税额之和（与发票逐行计税一致）。
- 整单 `subtotal` = 各行 `amount` 之和，`total = subtotal + tax`。
- 税率来源优先级：`line.tax_rate` > `options.tax_rate` > 默认 `0.13`（增值税 13%）。
- 税率必须落在 `[0, 1]`，否则抛 `InvalidArgumentException`（配置错误，不是业务拒绝）。

## 9. 舍入策略

`roundMoney($value, $mode = 'half_up', $scale = 2)`，`scale` 允许 0–6：

| 模式 | 常量 | 行为 | 示例（scale=2） |
| --- | --- | --- | --- |
| `half_up` | `ROUND_HALF_UP` | 四舍五入（默认） | 18.456 → 18.46；18.454 → 18.45 |
| `half_even` | `ROUND_HALF_EVEN` | 银行家舍入（.5 取偶） | 2.5（scale=0）→ 2.0 |
| `up` | `ROUND_UP` | 远离零向上进位（报价保护毛利） | 10.001 → 10.01 |
| `down` | `ROUND_DOWN` | 向零截断（让利报价） | 10.009 → 10.00 |

舍入发生的位置（顺序固定）：

1. 基准币种净单价取整（`unit_price_base`）；
2. 报价币种单价取整（`unit_price`）；
3. 行金额 `amount = round(qty × unit_price)`；
4. 行税额 `tax = round(amount × tax_rate)`；
5. 整单 `subtotal` / `tax` 为各行之和的再取整，`total = subtotal + tax`。

未知模式或越界精度 → `InvalidArgumentException`。

## 10. 审批与拒绝边界

`status` 三态：`ok`（可直接报价）、`needs_approval`（需审批）、`rejected`（拒绝，不可报价）。

| `reasons[].code` | severity | 触发条件 | 处理 |
| --- | --- | --- | --- |
| `missing_sku` | reject | 行缺少 `sku` | 拒绝 |
| `invalid_qty` | reject | `qty` 非数字或 ≤ 0 | 拒绝 |
| `no_price` | reject | 无可用价格簿条目 / 条目缺有效 `list_price` | 拒绝 |
| `below_ladder_min` | reject | 数量低于量价阶梯首档 | 拒绝 |
| `below_moq` | reject | `qty < moq` | 拒绝 |
| `qty_step_mismatch` | reject | `qty` 非 `increment` 整数倍 | 拒绝 |
| `unsupported_currency` | reject | 条目币种或报价币种无汇率 | 拒绝 |
| `invalid_override` | reject | 改价非数字或 ≤ 0 | 拒绝 |
| `below_margin_floor` | approval | 毛利率 < `min_margin`（净价 < 成本/(1-底线)） | 转审批 |
| `below_target_price` | approval | 调用方给了 `target_margin` 且净价 < 成本/(1-目标) | 转审批 |
| `discount_over_threshold` | approval | 总折扣率 > `max_discount` | 转审批 |
| `manual_override` | approval | 存在 `override_price` | 转审批 |

边界说明：

- **"折扣率"** 统一相对 `list_price` 计算：`(原价 - 净单价) / 原价`，阶梯价、等级折扣、数量折扣、改价都已经体现在净单价里。
- 折扣率**等于**阈值不触发审批，只有**大于**才触发（比较时带 `1e-9` 容差，避免浮点误差误报）。
- 毛利率**等于**底线不触发，只有严格低于才触发。
- `needs_approval` 行的 `ok` 仍为 `true`（价格已算出，可继续走审批流）；`rejected` 行 `ok = false` 且金额清零。
- 多个审批原因会**全部**列出，不短路（方便审批人一次看到所有问题）。

## 11. 输出明细

`priceLine()` 输出（`quote()` 的 `lines[]` 同构）：

| 字段 | 说明 |
| --- | --- |
| `line_no` | 行号（`quote()` 自动编号） |
| `ok` / `status` / `requires_approval` | 结论：`ok` / `needs_approval` / `rejected` |
| `sku` / `qty` / `customer_tier` / `supplier_id` / `customer_id` | 输入回显 |
| `currency` / `base_currency` | 报价币种 / 基准币种 |
| `entry_key` / `entry_type` / `entry_currency` | 命中的价格簿条目及其角色、币种 |
| `list_price` / `list_price_base` | 原价（报价币种 / 基准币种） |
| `tier` | 命中的阶梯 `{min_qty, price}`（报价币种），未命中为 `null` |
| `ladder` | 命中的量价阶梯档位 `{label, min_qty, max_qty, mode}`；未使用阶梯为 `null` |
| `customer_tier_discount` / `quantity_discount` | 等级折扣率 / 数量折扣率（0–1） |
| `discount_rate` | 相对原价的总折扣率（0–1，4 位小数） |
| `override_price` / `override_applied` | 手工改价及是否生效 |
| `unit_price` / `unit_price_base` | **未税**成交单价（报价币种 / 基准币种） |
| `amount` | 行金额 = `round(qty × unit_price)` |
| `tax_rate` / `tax` / `total` | 税率（0–1）/ 行税额 / 行含税合计 |
| `cost_base` | 成本（基准币种），缺失为 `null` |
| `gross_margin` | 毛利率（0–1，4 位小数），成本缺失为 `null` |
| `min_margin` / `min_price_base` | 毛利底线 / 底线最低售价（基准币种） |
| `target_margin` / `target_price_base` | 目标毛利 / 目标最低售价（基准币种），未传入为 `null` |
| `max_discount` | 生效的折扣阈值 |
| `reasons[]` | `{code, message, severity}`，`quote()` 汇总时追加 `line_no` / `sku` |

`quote()` 输出：

| 字段 | 说明 |
| --- | --- |
| `ok` / `status` / `requires_approval` | 整单结论 |
| `currency` / `base_currency` | 整单币种 |
| `line_count` / `qty_total` | 行数 / 总数量 |
| `subtotal` / `tax` / `total` | 未税小计 / 税额 / 含税合计 |
| `lines[]` | 逐行明细（同 `priceLine()`） |
| `reasons[]` | 汇总原因（带 `line_no` / `sku`） |

整单聚合规则：

- 任一行为 `rejected` → 整单 `rejected`（`ok = false`），被拒行金额计 0，不进入小计。
- 否则任一行为 `needs_approval` → 整单 `needs_approval`（`ok = true`）。
- 全部 `ok` → 整单 `ok`。
- 整单币种以 `options.currency`（默认基准币种）为准，逐行统一传入，避免多币种混算。

## 12. 与 `quote` / `quote_line` 的映射

目标表：`database/generated/mats_platform_next2/004_bom_trade.sql` 中的 `quote` / `quote_line`（BOM 报价单）。

### quote

| 表字段 | 来源 | 说明 |
| --- | --- | --- |
| `currency` | `quote()['currency']` | 报价币种 |
| `subtotal` | `quote()['subtotal']` | 未税小计 |
| `tax` | `quote()['tax']` | 税额（逐行税额之和） |
| `total` | `quote()['total']` | `subtotal + tax` |
| `service_fee` | **不由本引擎产出** | 由 `Pricing::quote()` / 服务费规则另算 |
| `shipping` | **不由本引擎产出** | 物流计价另算 |
| `status` | `rejected` → 不落库；`needs_approval` → `draft` + 审批单；`ok` → `draft`（发送后 `sent`） |
| `valid_until` | 调用方 | 引擎不处理有效期 |

### quote_line

| 表字段 | 来源 | 说明 |
| --- | --- | --- |
| `line_no` | `lines[].line_no` | 行号 |
| `qty` | `lines[].qty` | 数量 |
| `unit_price` | `lines[].unit_price` | **报价币种未税单价**；`unit_price_base` 供审计，不落库 |
| `tax_rate` | `lines[].tax_rate × 100` | 表中为 `DECIMAL(5,2)` 百分数（默认 `13.00`） |
| `amount` | `lines[].amount` | `qty × unit_price` |
| `status` | 定价 `ok`/`needs_approval` → `available`；`rejected` 行不落库 | `substitute` / `shortage` 由 BOM 匹配结果决定，非本引擎 |
| `note` | `reasons[].message` 摘要 + 阶梯档位（如 `1K-5K`） | 拒绝/审批原因与档位留痕 |
| `material_id` / `listing_id` / `bom_line_id` | 调用方按 `sku` 解析 | 引擎不查库 |
| `quote_id` | 调用方 | 外键 |

### 供应商询价（`sc_quote` / `sc_quote_line`）

`017_supply_quote.sql` 的供应商报价行可直接使用价格簿条目的字段：

| `sc_quote_line` 字段 | 价格簿来源 |
| --- | --- |
| `unit_price` | `tiers[].price` 或 `list_price`（条目币种） |
| `moq` | `entry.moq` |
| `quantity` | 调用方需求量（校验 `moq` / `increment`） |
| `note` | 命中阶梯档位 / 折扣说明 |

## 13. 与现有计价类的关系

| 类 | 职责 | 与本引擎关系 |
| --- | --- | --- |
| `app/Domain/Pricing.php` | 报价合计 / 寄售结算 / 买家节省 | 负责 `goods + qc + fulfillment + shipping + service` 的**含税**合计（`total` 为含税价）；本引擎负责商品行**未税**单价与税额。两者**口径不同，不要混用** |
| `app/Domain/CommissionCalculator.php` | 平台佣金 / 卖家应结 | 佣金基于成交额另算，不参与单价与报价明细 |
| `app/Data/PricingEngine.php` | 价格簿解析 / 阶梯 / 折扣 / 毛利 / 审批 | 本文件 |

组合建议：

```text
PricingEngine::quote()  →  subtotal + tax（商品行，未税口径，直接对齐 quote 表）
Pricing::quote()        →  含税 total（服务费/物流/质检等附加项口径）
若需要一张单据同时包含两者：先算商品行 → 再算附加费 → 在明确税基后统一计税，避免对已含税金额二次计税。
```

## 14. 用法示例

```php
require 'material/platform/app/bootstrap.php';

$engine = new PricingEngine($book);

// 单行
$detail = $engine->priceLine(
    ['sku' => 'TIER-SKU', 'qty' => 1200],
    null,
    ['date' => '2026-11-25', 'currency' => 'CNY', 'tax_rate' => 0.13]
);

// 整单
$quote = $engine->quote([
    ['sku' => 'TIER-SKU', 'qty' => 1000],
    ['sku' => 'CUST-SKU', 'qty' => 1, 'customer_tier' => 'B'],
], null, ['date' => '2026-11-25']);

// 量价阶梯：导入价格簿 → 按档报价
$ladder = PricingEngine::standardLadder([18.50, 18.20, 17.80, 17.20, 16.60, 16.20]);
$book['entries'][] = PricingEngine::ladderToEntry($ladder, [
    'sku' => 'TE-170364-1',
    'currency' => 'CNY',
    'cost' => 12.00,
]);
$rung = PricingEngine::ladderPrice($ladder, 120000); // 100K 档默认 = 10K 价（16.20）
```

单个价格簿条目（原价 18.50、成本 12.00、1000 起 16.90）在 `qty = 1200` 时的输出概要：

```text
entry_key      = tier-TIER-SKU
tier           = { min_qty: 1000, price: 16.90 }
list_price     = 18.50     list_price_base = 18.50
unit_price     = 16.90     unit_price_base = 16.90
amount         = 20280.00
tax_rate       = 0.13      tax = 2636.40      total = 22916.40
cost_base      = 12.00     gross_margin = 0.2899
min_margin     = 0.10      min_price_base = 13.33
status         = ok
```

## 15. 测试覆盖

命令：`php material/platform/tests/pricing-engine.php`，**148 PASS / 0 FAIL**，覆盖：

| 分组 | 数量 | 覆盖点 |
| --- | --- | --- |
| 阶梯价 / MOQ / 步长 | 10 | 三档阶梯、未达档回退原价、MOQ 边界与拒绝、整箱步长、缺价/缺 SKU/非法数量 |
| 价格优先级 | 5 | 客户专属价、供应商精确匹配、通用价兜底、未来生效条目、停用条目跳过 |
| 客户等级价 | 5 | A/B/C 等级折扣、未知等级、未指定等级 |
| 数量折扣 | 2 | 阶梯价叠加数量折扣、未达门槛不叠加 |
| 成本 + 目标毛利 → 最低售价 | 12 | `minimumPrice`、`margin`、目标毛利审批、达标不审批、毛利底线审批、底线可配置、无成本跳过、非法毛利抛异常 |
| 折扣阈值 / 手工改价 | 4 | 阈值内不审批、超阈值审批、阈值可配置、改价审批与非法改价拒绝 |
| 汇率 | 8 | 双向换算、`fxRate`、条目币种折算、报价币种输出、两种无汇率拒绝 |
| 税费与舍入 | 10 | 默认 13%、自定义 6%、half_up/half_even/up/down、3 位精度、非法模式、策略透传 |
| 整单聚合 | 9 | 小计/税额/合计、拒绝行不计金额、审批汇总、行号与原因码 |
| 量价阶梯 | 53 | 标准 10 档、10K 后默认平价、标签/数量键导入、缺档继承、校验与告警、tiers/条目导入桥、价格簿集成、累进口径 |
| 阶梯优化 | 30 | 3 档→10 档、区间/折扣/来源行数据、目标价插值、毛利兜底、折扣封顶、降幅告警与收紧、倒挂修复、自定义断点、非法输入容错 |

## 16. 边界与未做事项

- 只支持**单一基准币种**；多币种价格簿必须先在 `fx` 中登记汇率，否则拒绝。
- 标准 10 档量价阶梯是**模板而非强制**：自定义断点、存量 `tiers` 均可继续使用。
- 阶梯档位**不自动对齐包装规格**（整箱/整卷）：需要 `moq` / `increment` 配合约束。
- 档位之间**不做插值**（离散档价），数量落入某档即按该档整单计价。
- 量价阶梯**不单独建表**：作为价格簿条目字段（`ladder` / 派生 `tiers`）保存，落库、版本与生效期由导入脚本和价格簿条目负责；本引擎不写数据库。
- `incremental` 累进口径只用于成本测算与拆单比价，`priceLine()` 会拒绝 `incremental` 条目。
- 10K 后默认平价可通过显式覆盖后段档位放开；不支持公式定价、市场指数联动、阶梯区间插值或促销叠加。
- 阶梯优化器只做**数据与配置建议**，不写数据库、不改视图；目标曲线插值必须由运营显式给出 10K 目标价，未给时一律按前一档继承，避免系统擅自加深折扣。
- `incremental` 模式不参与优化（优化器只输出 all-units 阶梯）。
- 汇率为**调用方注入的快照**，引擎不维护汇率历史、不做币种精度差异（如 JPY 0 位小数）。
- 未实现：客户协议价的**审批生效链**（引擎只标记 `needs_approval`，审批流由业务侧落地）、阶梯价的**区间上限**、促销/活动叠加、批量凑单、关税与出口退税。
- `service_fee` / `shipping` / 质检费等附加项不在本引擎范围（见 `Pricing::quote()`）。
- `quote_line.status` 的 `substitute` / `shortage` 由 BOM 匹配（`BomMatcher`）决定，本引擎只负责价格与审批结论。
- 毛利校验需要成本；若价格簿未维护成本，本引擎**不会**拒绝，只会跳过毛利判断并在明细中标注 `null`。
- 本引擎不写数据库：落库、幂等、审计日志由调用方（Repository / 应用服务）负责。
