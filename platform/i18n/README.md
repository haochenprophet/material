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
```

当前基线：3710 条短语 / 26459 个中文字符；已翻译 483 条（**按出现次数约 45%**）。
按页面实测的中文字符下降：

| 页面 | 中文 → 英文字符 | 降幅 |
| --- | --- | --- |
| `/login` | 94 → 13 | 86% |
| `/shops` | 386 → 79 | 80% |
| `/search` | 511 → 121 | 76% |
| `/finance` | 481 → 114 | 76% |
| `/`（首页营销长文案） | 2913 → 1700 左右 | 约 42% |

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
