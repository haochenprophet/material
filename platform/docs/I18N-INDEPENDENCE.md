# material 独立语言系统

> 适用范围：`material/platform`。语言功能不引用 `E:\patent-sys\website` 的代码、模板、语言文件或数据库。

## 1. 独立性结论

material 已具备完整、自包含的语言运行时：

| 能力 | material 实现 |
|---|---|
| 语种清单 | `config/i18n.php`，13 个语种 |
| UI 词典 | `i18n/locales/<locale>.php` + `locales/extra/<locale>.php` |
| 正文短语 | `i18n/phrases/<locale>.php` + `phrases/extra/en-US.php` |
| 运行时 | `framework/I18n.php` |
| 正文输出翻译 | `framework/PhraseTranslator.php` |
| 语言切换 | `I18n::switcher()`、`I18n::menuSection()` |
| hreflang | `I18n::headLinks()` |
| RTL | `ar-SA` 的 `dir=rtl`，`html dir` 输出 |
| 语言检测 | `?lang=`、Cookie、登录用户国家、GeoIP、Accept-Language、默认语种 |
| 数字/货币 | `I18n::number()`、`I18n::money()` |
| 前端载荷 | `I18n::jsPayload()` |
| 缓存构建 | `bin/i18n-build.php` |
| 覆盖门禁 | `tests/i18n-*.php`、`tests/i18n-independence.php` |

语言资产全部位于：

```text
material/platform/i18n/
material/platform/config/i18n.php
material/platform/framework/I18n.php
material/platform/framework/PhraseTranslator.php
```

## 2. 与 website 的边界

material 运行时代码不：

- 读取 `E:\patent-sys\website` 下的任何 PHP、语言文件或模板；
- 使用 website 的 `code.string` / `code.lang` 数据库表；
- 连接 website 数据库；
- 依赖 website 的 `I18N` 类或资源。

`tests/i18n-independence.php` 会扫描 material 的 app/framework/views/config/bin/public 运行时代码，发现上述引用即 FAIL。

material 的数据库默认名是 `mats_platform_*`，语言词条采用文件 + opcache 缓存，不把语言功能绑定到业务数据库。

## 3. 语种

```text
zh-CN  简体中文（默认源语言）
zh-TW  繁體中文
en-US  English（缺词回退语言）
ja-JP  日本語
ko-KR  한국어
de-DE  Deutsch
fr-FR  Français
es-ES  Español
pt-BR  Português
ru-RU  Русский
ar-SA  العربية（RTL）
it-IT  Italiano
hi-IN  हिन्दी
```

## 4. 新增语言

1. 复制 `i18n/locales/en-US.php` 为 `i18n/locales/<code>.php`，补齐 UI 键；
2. 复制 `i18n/locales/extra/en-US.php` 为 `extra/<code>.php`，翻译正文；
3. 复制 `i18n/phrases/en-US.php` 为 `phrases/<code>.php`，翻译正文短语；
4. 在 `config/i18n.php` 的 `locales` 与 `country_locale` 注册；
5. 执行：

```bash
php material/platform/bin/i18n-build.php
php material/platform/tests/i18n-translation.php
php material/platform/tests/i18n-ui-residual.php
php material/platform/tests/i18n-locale-coverage.php
php material/platform/tests/i18n-independence.php
```

## 5. 验收命令

```bash
php material/platform/bin/verify.php
php material/platform/bin/release-check.php
```

发布门禁同时覆盖语言独立性与完整性。
