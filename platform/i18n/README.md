# 多语言系统（platform）

本目录是 `material/platform` 的全部多语言资产与工具。目标：**整站 UI 与正文都可切换语言**，
且不牺牲中文站性能。

---

## 1. 方案选型（为什么是"双层"而不是二选一）

要覆盖 120 个 view、3710 条中文短语，有三条路：

| 方案 | 覆盖率 | 改造成本 | 风险 | 结论 |
| --- | --- | --- | --- | --- |
| A. 逐页把中文改成 `t('key')` | 100% | 需改 120 个文件 / 数千处 | 高（改错逻辑、漏改、回归难测） | 只用于新增代码与高价值页面 |
| B. 输出阶段短语替换（本方案） | 接入即 100% 页面 | 0 个 view 变更 | 低（只动文本，不碰逻辑） | **主力方案** |
| C. 数据库多语言表 | 100% | 表结构 + 后台 + 迁移 | 高（历史数据） | 仅用于用户生成内容（P3） |

最终采用 **B 为主 + A 为辅 + C 预留**：

- **UI 外壳**（导航、按钮、页脚、无障碍）用 A：`t('nav.home')`，语义明确、可复用；
- **页面正文**用 B：`PhraseTranslator` 在 HTML 输出阶段做"中文原文 → 译文"最长匹配；
- **业务数据**（商品名、公司名）留给 C，后续加 `_i18n` 附表，不影响本方案。

这样"全部页面正文可多国语言管理"当天生效，翻译是**内容工作**而不是**代码风险**。

## 2. 运行时结构

```
请求
 └─ bootstrap.php（会话、CSP nonce 之后）
     └─ I18n::boot()
         ├─ 语言决策：?lang → Cookie → 用户注册国家 → IP 归属地 → Accept-Language → 默认
         ├─ Content-Language / Vary / Set-Cookie
         └─ 词典：i18n/locales/<locale>.php（opcache 数组）
CuiLayout::start()
 ├─ I18n::switcher()      顶部语言菜单（<details>，无 JS）
 ├─ I18n::menuSection()   侧栏语言菜单（移动端入口）
 └─ ob_start(PhraseTranslator::filter)   ← 仅非中文语言启用
CuiLayout::end()
 └─ 缓冲输出 → 正文短语替换 → 输出
```

`PhraseTranslator` 的保护规则：

- 跳过 `<script>` `<style>` `<pre>` `<code>` `<!-- -->`；
- 文本节点整体替换；标签内只翻译 `placeholder/title/aria-label/alt/content`；
- `name/value/id/class/data-*` 一律不动（表单提交值不能被翻译）；
- 页面无中文 / 词典为空 / 非 UTF-8 时直接返回；
- 源语言（zh-CN）不启用缓冲，**零额外开销**。

### 动态模板（数字插值）

短语表只能匹配固定串，`共 12 条`、`3 个工作日` 这类由变量拼出来的文案
由 `i18n/phrases/patterns.en-US.php` 的有序正则补齐：

- 先用一条合并正则 `\d+\s*(条|件|单|个|家|人|次|天|小时|个月|页…)` 快速排除
  绝大多数文本节点，命中后才执行规则，避免在整页缓冲上做 20 多次全量替换；
- 规则顺序即优先级（`条需求` 必须排在 `条` 之前，否则会先被 `共 N 条` 吃掉）；
- 中文标点（`，。；：、（）`）在短语表里做单字符映射，解决"英文句子里夹中文逗号"。

## 3. 代码层面的优化点

| 优化 | 说明 |
| --- | --- |
| 源语言短路 | `PhraseTranslator::enabled()` 为 false 时连缓冲都不建，中文请求 0 成本 |
| 无中文快速返回 | 整页 `preg_match` 一次即可跳过纯数字/英文页面 |
| 受保护块一次切分 | `preg_match_all` 带 offset，一次扫描完成分段，避免反复 `substr` |
| 标签只在必要时拆分 | 仅当"标签内含中文"才 `preg_split`，常见路径只做一次 `strtr` |
| 量词门控 | 动态规则前先跑合并正则，命中率低但成本更低 |
| 词典预合并 | `bin/i18n-build.php` 生成 `i18n/cache/phrases.<locale>.php`，请求期一次 include |
| 属性白名单 | 只对 5 个展示型属性做替换，杜绝把表单值翻掉 |


## 3. 性能

| 场景 | 开销 |
| --- | --- |
| 中文请求 | 0（不建缓冲、不加载短语表） |
| 英文请求 | 一次 `preg_match_all` 找受保护块 + 每段一次 `strtr`（PHP 内部 trie，最长匹配） |
| 词典加载 | `i18n/cache/phrases.<locale>.php` 已被 opcache 编译，约 8 KB 数组 |

实测（本机 PHP 8.4 内置服务器，`/shops` 页面）：

```
zh-CN  约 40–90 ms   （基准，无翻译层）
en-US  约 40–90 ms   （翻译层增量 < 5 ms）
```

翻译层是纯内存字符串处理，不引入 IO、不查库、不调外部 API。

## 4. 覆盖率（可量化、可验收）

```bash
php bin/i18n-extract.php                 # 全站短语统计
php bin/i18n-extract.php --lang en-US    # 已翻译条数（按出现次数加权）
php bin/i18n-extract.php --csv body.csv  # 导出待翻译工作表
php bin/i18n-build.php --stats           # 各语种词典/短语规模
php bin/i18n-build.php                   # 生成 opcache 缓存

# 端到端覆盖验收（真实 HTTP 遍历 103 条路由，英文渲染里统计中文残留）
php -S 127.0.0.1:8091 -t public public/router.php
php bin/i18n-coverage.php --base=http://127.0.0.1:8091 --lang=en-US --out=/tmp/residual.txt
```

`i18n-coverage.php` 是**验收门禁**：退出码 1 = 仍有中文残留，可直接接入 CI。

### 白名单（不算遗漏，属于正确行为）

| 项目 | 原因 |
| --- | --- |
| 品牌名 `格物致知` | 品牌保留中文；英文场景由 `layout.description` 提供 Gewu Zhizhi |
| 语言菜单里的母语名（简体中文 / 繁體中文 / 日本語 / 한국어） | 语言切换器的标准 UX 就是"用母语显示该语言" |

除以上两类，其余中文都应翻译；门禁会把它们全部列出来。

### 当前基线（2026-12-01 · UI 残留门禁口径）

- 英文正文词条 **2841 条**（`i18n/phrases` + `i18n/phrases/extra`）；UI 词典 zh/en **136 键**；
- `php bin/i18n-residual.php`（CLI 渲染 108 条路由，无需起服务）：
  - **UI 中文残留 = 0**（门禁退出码 0）；
  - 业务/演示数据残留（商品名、公司名、演示文案、状态机描述）单独统计约 151 条 → 属 P3 数据库多语言，不计入 UI 门禁；
- 动态插值文案：`bin/i18n-extract.php` 的“含变量需改 t()” **0 个文件**（已改 `te('key', ['n'=>…])`，键在 13 语种中回退英文）；
- 词典质量：`php bin/i18n-quality.php --lang=en-US` 阻断 **0**（同值/术语/中文残留/长键短值全 0）；
- 非英语语种：**10 个机翻语种 + 繁體中文（简→繁转换）**，正文短语各 2841 条（`i18n/phrases/<locale>.php`），
  UI 词典各 136 键；`bin/i18n-locale-audit.php --all` 逐语种全路由验收：词条覆盖 **100%**、UI 剩余中文 **0**；
- 机器翻译词库由 `bin/i18n-translate-*.php` 流水线生成（见 §4.1）；业务/演示数据（商品名、公司名、
  演示任务、规格值）仍属 P3，不随语种切换。

### 4.1 非中文正文翻译流水线（11 语种）

正文短语只有一份中文源词条（en-US 词典 2841 条）。非中文语种用同一套任务包批量翻译：

```bash
php bin/i18n-translate-prepare.php --chunk=150    # 生成任务包 → storage/i18n/translate/source/
# 翻译引擎逐包产出 → storage/i18n/translate/out/<locale>/body-XX.jsonl 与 ui.jsonl
php bin/i18n-translate-check.php --locale=ja-JP   # 校验行数/键集合/占位符
php bin/i18n-translate-merge.php --all            # 合并为 i18n/phrases/<locale>.php + locales/extra/<locale>.php
php bin/i18n-build.php                            # 重建 opcache 缓存
php bin/i18n-locale-audit.php --all               # 逐语种全路由验收（覆盖 100% + UI 残留 0）
```

- 词典仍是「中文原文 => 译文」，缺词自动回退 en-US；
- merge 会额外补连词（和/与/及/或）与数量单位（小时/页/折…）；
- `patterns.<locale>.php` **只对该语种启用、不回退英文**：英文量词模板（`\d+ 件` →
  "N items"）会把已经翻好的日/德量词再改回英文，因此非英语语种靠词典碎片拼接；
- 日/韩/繁中与中文大量汉字同形，验收只把「简体专用字」判为残留，同形汉字属正常译文；
- 繁體中文（zh-TW）不是机翻：由简体词条逐条转换 + 台湾用語校对，缺词同样回退 en-US；
- 词条质量：术语按任务提示里的术语表统一；长句/营销文案仍建议人工审校。
- 新增门禁测试（已接入 `bin/release-check.php`）：
  - `tests/i18n-dynamic-copy.php`：禁止“双引号+变量+中文”，校验占位符与回退；
  - `tests/i18n-ui-residual.php`：调用 `bin/i18n-residual.php`，UI 残留必须为 0。
## 5. 新增语言 / 新增文案

**新增语言**（两步，无需改模板）：
1. 复制 `i18n/locales/en-US.php` → `xx-XX.php` 翻译 UI 键；
2. 在 `config/i18n.php` 的 `locales` 与 `country_locale` 登记。

正文短语：`i18n/phrases/xx-XX.php`（中文原文 => 译文）；没有时自动回退 `en-US`，
不会出现中文残留（回退链是 en-US，不是 zh-CN）。新语种可直接复制任一现有语种文件，
或走 §4.1 的任务包 + 合并脚本。

**新增页面文案**：直接写中文即可，输出时自动被短语层翻译；如需带变量或需要
严格语序，用 `t('key', ['n' => 12])` 并在 `locales/*.php` 补键。

## 6. 生产部署

1. `php bin/i18n-build.php`（发布脚本里执行，生成 `i18n/cache/`，已被 .gitignore 忽略）；
2. 地区来源任选其一：Nginx `geoip2` 注入 `GEO_COUNTRY`，或 Cloudflare `CF-IPCountry`；
   都没有时自动降级到浏览器语言；
3. 建议 `opcache.validate_timestamps=0`，发布后重启 PHP-FPM。

## 7. 已知边界

- 字符串拼接的句子（`'共 ' . $n . ' 条'`）无法被短语层匹配，需要改成 `t()`；
  `php bin/i18n-extract.php` 会统计"含变量需改 t()"的文件数。
- 机器翻译：术语已统一，长句/营销文案建议人工审校；`i18n-quality.php` 的「译文仍含中文」
  只针对 en-US 有效，日/韩译文中的汉字是正常内容。
- 业务/演示数据（商品名、公司名、演示任务、规格值）不翻译，属 P3 数据库方案；
  `bin/i18n-locale-audit.php` 会把它们与 UI 文案分开统计。
- 用户生成内容（商品标题、公司名、评论）不翻译，属 P3 数据库方案。
- 邮件模板、PDF/规格书导出为 P3，可复用 `I18n::t()` 与短语表。
