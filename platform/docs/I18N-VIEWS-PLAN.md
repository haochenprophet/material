# views/pages 多语言（i18n）迁移方案与执行台账

> 生成时间：2026-12-01 15:20 · 快照：`VERSION` 3.44.0 · 自动生成，执行后重新生成本表。
> 口径：**运行时 UI 残留**（英文页真实渲染、按路由抓取、按“是否来自 views/framework 字面量”区分 UI 与业务数据）优先；**静态缺失**为源码层待翻译池（可能未渲染或为业务数据）。

## 0. 结论（先看这里）

- 扫描口径：`views/` + `views/components/` 共 **124** 个文件、**5,356** 条不同中文文本片段（源码字面量，含未渲染分支）。
- **执行结果（2026-12-01 收口）**：
  - 动态插值中文（短语层无法命中）：**9 个文件 → 0 个文件**（已改 `te('key', ['n'=>…])`，新增 12 语种键）；
  - 英文页面运行时 **UI 中文残留：46 → 0**（`php bin/i18n-residual.php`，CLI 渲染 108 条路由，退出码 0）；
  - 业务/演示数据残留 **151** 条 → 按 P3 单独统计，不翻译（商品名/公司名/演示文案）；
  - en-US 正文词条 **2,834** 条；质量阻断 **0**（`php bin/i18n-quality.php`）；
  - 新增门禁：`tests/i18n-ui-residual.php`、`tests/i18n-dynamic-copy.php`，已接入 `bin/release-check.php`。
- 剩余非代码工作：非英语语种 UI 词典翻译产能（fr/es/pt/ru/ar/it/hi 各 107 键，按设计回退英文，不产生中文/裸键）。

## 1. 现状评估（为什么不在 view 里逐条改 t()）

| 方案 | 覆盖率 | 改造量 | 风险 | 本项目取舍 |
| --- | --- | --- | --- | --- |
| A 逐条 `t()` | 100% | 111 个 view / 约 3.8k 短语 | 高：改错逻辑、回归面大 | 只用于**带变量的句子**与 UI 外壳（`i18n/locales/*.php`） |
| B 输出阶段短语替换（现有 `PhraseTranslator`） | 接入即全页 | 0 个 view 改动 | 低：只动文本 | **主力方案**，本方案继续沿用 |
| C 数据库多语言表 | 100% | 表结构 + 后台 + 迁移 | 高 | P3：只处理用户生成内容/演示业务数据 |

现有实现（已具备）：`framework/I18n.php`（12 语种、?lang→Cookie→国家→IP→Accept-Language）、`framework/PhraseTranslator.php`（输出层替换）、`i18n/phrases/*`、`i18n/locales/*`、`bin/i18n-{extract,quality,build,coverage}.php`、`tests/i18n-translation.php`。

### 1.1 已定位的缺口（本次要闭环）

| # | 缺口 | 证据 | 影响 | 方案 |
| --- | --- | --- | --- | --- |
| G1 | 带变量插值的中文模板无法被短语层命中 | `php bin/i18n-extract.php`：含变量 9 个文件 | 英文页混排中文/数字语序错误 | 改 `te('key', [...])`，键写入 `i18n/locales/` |
| G2 | 输出层 `strtr` 子串替换会误伤业务数据 | 英文页出现 “TE 连接器 12Pin”“排阻 and Shunt resistors” 等混排 | 业务内容被翻一半，比不翻更差 | 短语层改为“整节点精确匹配 + 数字模板”，业务数据不动（P3） |
| G3 | 部分 UI 文本节点无词条（静态缺失） | §3 运行时残留清单 | 英文页残留中文 | 逐文件补 en-US 词条（本轮按运行时清单补齐） |
| G4 | 数字/量词以外的组合节点缺模板 | “已 3 次”“共 12 条”之外的 “完成 4/8” 等 | 半翻译 | 扩展 `i18n/phrases/patterns.en-US.php` + 词条 |
| G5 | 词典质量阻断项 | `bin/i18n-quality.php`：4 项（1 同值 + 3 术语） | 术语不一致/漏翻 | 改词条 + 质量工具忽略纯 ASCII 键 |
| G6 | 非英语 UI 词典缺键 | `i18n-quality`：fr/es/pt/ru/ar/it/hi 各缺 75 键 | 菜单/按钮回退英文 | 补齐 7×75 键（正文继续回退 en-US） |
| G7 | 缺少可复现的 UI 残留门禁 | 仅有人工 `bin/i18n-coverage.php`（且含业务数据） | 回归无门禁 | 新增 `tests/i18n-ui-residual.php`（CLI 渲染 + 来源判定）并接入 release-check |

## 2. 执行阶段（按顺序，可逐项验收）

| 阶段 | 内容 | 验收 | 状态 |
| --- | --- | --- | --- |
| P0 | 基线测量与台账（本文件） | 本文件数据可由脚本重生成 | 完成 |
| P1 | 动态插值 9 个文件改 `t()`/`te()` + 新增键 | `bin/i18n-extract.php` 含变量=0；`tests/i18n-dynamic-copy.php` PASS | **完成** |
| P2 | 短语层精确匹配 + 数字模板（消除业务数据混排） | 业务数据不再被半翻译 | **延后（P3 内容阶段）**：当前保留 strtr 组合翻译；业务数据混排列入 P3，不影响 UI 门禁 |
| P3 | 按运行时残留补 en-US 词条，复测至 0 | `php bin/i18n-residual.php` UI 残留=0 | **完成**（229 条补译；业务数据 151 条按 P3 排除） |
| P4 | 质量阻断归零 + 术语统一 | `php bin/i18n-quality.php --lang=en-US` 阻断=0 | **完成**（词典 2834 条，阻断 0） |
| P5 | 非英语 UI 词典补齐 | 12 语种 UI 缺键=0 | **内容 backlog（按设计回退英文）**：zh/en 134、ja/ko/de 116、fr/es/pt/ru/ar/it/hi 27；缺键回退 en-US，不出现中文/裸键名（由 `tests/i18n-dynamic-copy.php` 守护）。需要人工翻译产能，不是代码缺口 |
| P6 | 门禁测试 + 文档 + manifest + 提交 | `tests/i18n-ui-residual.php` 0 残留；verify/release-check 全绿 | **完成**（新增 2 个门禁测试并接入 `bin/release-check.php`） |

## 3. 逐文件台账（运行时残留优先，共 124 个文件）

| 文件 | 中文片段 | 静态缺失 | 运行时UI残留 | 动态插值 | 本文件动作 |
| --- | ---: | ---: | ---: | --- | --- |
| `views/pages/accessibility.php` | 25 | 20 | 7 |  | P3 补词条 |
| `views/pages/demand-import-guide.php` | 75 | 65 | 5 |  | P3 补词条 |
| `views/pages/admin-search-analytics.php` | 43 | 32 | 4 |  | P3 补词条 |
| `views/pages/admin-search-cache.php` | 42 | 28 | 4 |  | P3 补词条 |
| `views/pages/search-insights.php` | 22 | 16 | 4 |  | P3 补词条 |
| `views/pages/ui.php` | 47 | 27 | 3 |  | P3 补词条 |
| `views/pages/enterprises.php` | 40 | 25 | 3 |  | P3 补词条 |
| `views/pages/category.php` | 86 | 59 | 2 |  | P3 补词条 |
| `views/pages/scale.php` | 66 | 47 | 2 |  | P3 补词条 |
| `views/pages/finance-statements.php` | 42 | 22 | 2 |  | P3 补词条 |
| `views/pages/search-coverage.php` | 18 | 14 | 2 |  | P3 补词条 |
| `views/pages/demand-center.php` | 378 | 271 | 1 |  | P3 补词条 |
| `views/pages/admin-release-pipeline.php` | 75 | 50 | 1 |  | P3 补词条 |
| `views/pages/admin-search-degradation.php` | 60 | 46 | 1 |  | P3 补词条 |
| `views/pages/admin-profitability.php` | 45 | 37 | 1 |  | P3 补词条 |
| `views/pages/demand-import-jobs.php` | 35 | 21 | 1 |  | P3 补词条 |
| `views/pages/search-suggest.php` | 22 | 19 | 1 |  | P3 补词条 |
| `views/pages/admin-demand-import.php` | 29 | 17 | 1 |  | P3 补词条 |
| `views/pages/quote-compare.php` | 19 | 13 | 1 |  | P3 补词条 |
| `views/pages/issue-detail.php` | 42 | 29 | 0 | 是 | P1 改 t() |
| `views/pages/issue-overview.php` | 27 | 15 | 0 | 是 | P1 改 t() |
| `views/pages/issue-report.php` | 27 | 14 | 0 | 是 | P1 改 t() |
| `views/pages/issues.php` | 31 | 12 | 0 | 是 | P1 改 t() |
| `views/components/issue-trace-table.php` | 12 | 8 | 0 | 是 | P1 改 t() |
| `views/components/comment-items.php` | 4 | 4 | 0 | 是 | P1 改 t() |
| `views/components/reply-composer.php` | 3 | 3 | 0 | 是 | P1 改 t() |
| `views/components/comment-media.php` | 3 | 1 | 0 | 是 | P1 改 t() |
| `views/components/emoji-dialog.php` | 0 | 0 | 0 | 是 | P1 改 t() |
| `views/pages/demand-finance.php` | 229 | 175 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/detail.php` | 122 | 79 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/service.php` | 88 | 66 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/buyer-rfq-quotes.php` | 110 | 65 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/project-detail.php` | 100 | 64 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-rollback-drill.php` | 82 | 58 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/file-view.php` | 74 | 55 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/developers.php` | 54 | 43 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/seller.php` | 88 | 43 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/projects.php` | 59 | 40 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/demand-dashboard.php` | 70 | 39 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/files.php` | 71 | 38 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/merchant.php` | 48 | 38 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/search.php` | 48 | 38 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/legacy-parts.php` | 56 | 37 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/suppliers.php` | 68 | 37 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-risk-control.php` | 61 | 36 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/finance.php` | 66 | 36 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/issue-track.php` | 43 | 36 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/enterprise.php` | 59 | 35 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/finance-credit.php` | 56 | 35 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/finance-settlements.php` | 57 | 35 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/messages.php` | 60 | 35 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/bom.php` | 43 | 34 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/order.php` | 55 | 34 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/home.php` | 56 | 33 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/buyer-comparisons.php` | 57 | 32 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/buyer-payments.php` | 58 | 32 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/finance-reconciliation.php` | 46 | 32 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/account.php` | 56 | 31 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/buyer-contracts.php` | 54 | 31 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-payments.php` | 57 | 30 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin.php` | 56 | 30 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/qc.php` | 52 | 30 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/enterprise-materials.php` | 50 | 28 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/shops.php` | 34 | 27 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/buyer-after-sales.php` | 52 | 26 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/buyer-orders.php` | 50 | 26 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/enterprise-followup.php` | 53 | 26 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/inventory.php` | 53 | 26 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/quality-analytics.php` | 49 | 26 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/materials.php` | 49 | 25 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/support.php` | 55 | 25 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/trace.php` | 27 | 25 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/finance-invoices.php` | 52 | 24 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/seller-kyc.php` | 34 | 24 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/buyer-purchase-requirements.php` | 56 | 23 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/supply-chain.php` | 49 | 23 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/components/material-datasheet-panel.php` | 37 | 22 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-commission.php` | 45 | 22 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/enterprise-detail.php` | 31 | 22 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-api-tokens.php` | 33 | 21 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/seller-workbench.php` | 50 | 21 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-credits.php` | 40 | 20 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/demand-notifications.php` | 25 | 20 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/datasheet.php` | 25 | 19 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/file-edit.php` | 28 | 19 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-dedup.php` | 21 | 17 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-notifications.php` | 30 | 17 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/customers.php` | 40 | 17 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/ops-capacity.php` | 26 | 17 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-kyc-review.php` | 22 | 16 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-service-charges.php` | 31 | 16 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/analytics.php` | 26 | 16 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/settlement.php` | 27 | 16 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-category-quality.php` | 19 | 15 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/search-all.php` | 22 | 15 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/shop.php` | 25 | 15 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/tasks.php` | 41 | 15 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/login.php` | 17 | 13 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/seller-images.php` | 29 | 13 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/ops-stock.php` | 25 | 12 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/quote.php` | 26 | 12 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/issue-csat.php` | 14 | 11 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-listings.php` | 19 | 10 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/leads.php` | 29 | 10 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-categories.php` | 10 | 9 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-legacy-alternatives.php` | 13 | 9 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/components/interaction-bar.php` | 15 | 8 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/issue-trace-global.php` | 15 | 7 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/seller-orders.php` | 23 | 7 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/admin-kyc.php` | 19 | 6 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/issue-trace.php` | 12 | 6 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/pda.php` | 7 | 6 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/workbench.php` | 9 | 6 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/issue-new.php` | 24 | 5 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/comments.php` | 9 | 4 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/issue-board.php` | 11 | 4 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/seller-listings.php` | 18 | 4 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/components/spec-facets.php` | 11 | 3 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/pages/error.php` | 4 | 3 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/components/issue-subnav.php` | 4 | 2 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/components/comment-composer.php` | 1 | 1 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/components/comment-replies.php` | 1 | 1 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/components/issue-tabs.php` | 7 | 1 | 0 |  | 静态池（未渲染/长尾），按需补 |
| `views/components/comment-script.php` | 0 | 0 | 0 |  | 无需改动（已覆盖） |

### 3.1 运行时 UI 残留明细（按文件）

#### pages/accessibility.php（7 条）

- `读屏`
- `语义化Title, Form, table and aria 标注`
- `视觉`
- `持续改进`
- `TableTable header, 空Status, 徽章文本`
- `Image alt, Video controls, 图标 aria-hidden`
- `遇 to 读屏, Keyboard, Compare度或缩放Issues，请Approve`

#### pages/demand-import-guide.php（5 条）

- `Supported CSV / XLSX / DOCX / PDF 文本层 / TXT; first PreviewValidate， then GenerateDraft or BulkPublish.`
- `UTF-8 / UTF-8 BOM / GBK 兼容; 逗 No., 制表符, min No.AutomaticIdentify`
- `DOCX 文本层; Table优 first ，正文兜底`
- `仅文本层; Scan itemsNeeds first OCR 或转 Word/Excel`
- `占位),`

#### pages/admin-search-analytics.php（4 条）

- `电阻 0603`
- `电容 0805`
- `TE 连接器 12Pin`
- `No results查询`

#### pages/admin-search-cache.php（4 条）

- `预热查询`
- `剩余`
- `命 mid rateHigh 查询，短 TTL 保新鲜`
- `Expired使用TombstonePrefix (s:search: 等) ，not DeleteFile; Expired records目只Statisticsnot 清理`

#### pages/search-insights.php（4 条）

- `近 30 daysite-wideSearch: 查询 qty, Zero-result rate, Average耗时, 热门词 and No results词，用DataIterationeach scope.`
- `Average耗时`
- `优 first 补 provider / 词典`
- `使用 min布`

#### pages/ui.php（3 条）

- `AllPage by 这些 PHP UI class 输出; 改ComponentChange immediatelysite-wide.`
- `带图标`
- `徽章 / Label / Status`

#### pages/enterprises.php（3 条）

- `微型`
- `小型`
- `大型`

#### pages/category.php（2 条）

- `定位`
- `Greatwall CIS OriginalPart No.，For reference only Selection参考`

#### pages/scale.php（2 条）

- `Cross-DBStore only ID，No foreign keys; Referential integrity enforced in app + ReconciliationTasks保证`
- `全局 ID 用 GlobalId Generate，Disable all DBs AUTO_INCREMENT 作 is BusinessPrimary key`

#### pages/finance-statements.php（2 条）

- `净利`
- `科目`

#### pages/search-coverage.php（2 条）

- `Integrate栏目`
- `栏目`

#### pages/demand-center.php（1 条）

- `TE 170364-1 / 4Pin 工作温度 -40~105°C 镀金厚度 ≥0.38μm`

#### pages/admin-release-pipeline.php（1 条）

- `Stage顺序Fixed，Gate not Approve时LotDisplay「 Blocked」，Not provided跳 tierBy 钮`

#### pages/admin-search-degradation.php（1 条）

- `Network Disconnect: temporarily停AutomaticRefresh，恢复Online willAutomaticContinue.`

#### pages/admin-profitability.php（1 条）

- `Selection, Price comparison, Alternative and 合规`

#### pages/demand-import-jobs.php（1 条）

- `排队 mid`

#### pages/search-suggest.php（1 条）

- `Keyboard: ↑/↓ Select · Home/End Head and tail · Enter Open · Tab 填入 · Esc Close`

#### pages/admin-demand-import.php（1 条）

- `排队`

#### pages/quote-compare.php（1 条）

- `仅作 RFQ Overview`

## 4. 业务数据（P3，不算 UI 遗漏）

- 演示/真实业务内容（商品名、公司名、评论正文、物料描述）不进入短语层；英文页保留原文，属数据库多语言（C 方案）。
- 演示数据源：`app/Data/DemoData.php`、`config/category-pages.php`、`app/Domain/*demoPageData*`。
- 若需要英文演示站，另立 P3 任务：把演示数据翻译为 en 副本（不动业务表）。

## 5. 验收命令

```powershell
php bin/i18n-extract.php --lang=en-US        # 动态插值=0，静态覆盖率上升
php bin/i18n-quality.php --lang=en-US --list # 阻断=0，UI 缺键=0
php tests/i18n-translation.php               # 词条/模板回归 PASS
php tests/i18n-ui-residual.php               # 运行时 UI 残留=0（新增门禁）
php bin/verify.php && php bin/release-check.php
```
