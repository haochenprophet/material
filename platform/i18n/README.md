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
| 语言菜单里的母语名（简体中文 / 日本語 / 한국어） | 语言切换器的标准 UX 就是"用母语显示该语言" |

除以上两类，其余中文都应翻译；门禁会把它们全部列出来。

### 当前基线

- 源语言短语 3710 条；已翻译 **982 条**，另有 32 条动态模板 + 9 条标点规则；
- 端到端：**103 条路由 / 99 条 200**，中文残留从 13,874 字符降到 **6,764 字符**
  （白名单 1,940 字符已剔除），平均每页约 68 个中文字符；
- 按页面：`/login` 86%、`/shops` 84%、`/search` 80%、`/finance` 78%、首页 65%。

剩余残留集中在两类，属于**翻译产能**而非代码能力：
1. 每页独有的长句（出现 1–3 次，约占残留 80%）；
2. 演示数据（企业名、人名、地址，如"东莞恒达元件""李采购"）。

两条推进路径都不需要再改代码：
```bash
php bin/i18n-extract.php --csv body.csv   # 导出长句 → 翻译 → 回填
# 演示数据可整体替换为英文 DemoData，或在 phrases 里补齐
```

提升覆盖率不需要改代码：翻译 `i18n/phrases/en-US.php` 后 `php bin/i18n-build.php` 即可。

## 5. 新增语言 / 新增文案

**新增语言**（两步，无需改模板）：
1. 复制 `i18n/locales/en-US.php` → `xx-XX.php` 翻译 UI 键；
2. 在 `config/i18n.php` 的 `locales` 与 `country_locale` 登记。

正文短语可选：`i18n/phrases/xx-XX.php`；缺词自动回退 `en-US`，不会出现中文残留
（因为回退链是 en-US，不是 zh-CN）。

**新增页面文案**：直接写中文即可，输出时自动被短语层翻译；如需带变量或需要
严格语序，用 `t('key', ['n' => 12])` 并在 `locales/*.php` 补键。

## 6. 生产部署

1. `php bin/i18n-build.php`（发布脚本里执行，生成 `i18n/cache/`，已被 .gitignore 忽略）；
2. 地区来源任选其一：Nginx `geoip2` 注入 `GEO_COUNTRY`，或 Cloudflare `CF-IPCountry`；
   都没有时自动降级到浏览器语言；
3. 建议 `opcache.validate_timestamps=0`，发布后重启 PHP-FPM。

## 7. 已知边界

- 字符串拼接的句子（`'共 ' . $n . ' 条'`）无法被短语层匹配，需要改成 `t()`；
  `php bin/i18n-extract.php` 会统计"含变量需改 t()"的文件数（当前 9 个）。
- 用户生成内容（商品标题、公司名、评论）不翻译，属 P3 数据库方案。
- 邮件模板、PDF/规格书导出为 P3，可复用 `I18n::t()` 与短语表。
