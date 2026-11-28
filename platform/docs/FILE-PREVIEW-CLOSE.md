# 文件预览「关闭预览」行为契约与故障修复（2026-11-28）

> 适用页面：`/files/view`（文件中心预览页，PDF/图片/文本/CSV/HTML 源码预览）。
> 相关代码：`public/assets/js/file-preview.js`、`views/pages/file-view.php`、
> `views/pages/files.php`、`views/pages/detail.php`、`views/pages/qc.php`、
> `views/components/material-datasheet-panel.php`、`app/Router.php`（`/files/view`、`/files/unlink`、
> `/files/edit`、`/p/{id}/datasheet`）。

## 1. 用户反馈与根因

反馈：PDF 预览页点「关闭预览」没有任何反应；关闭后应回到进入预览前的画面。

根因（均已修复）：

1. **CSP 拦截内联脚本（主因）**：关闭逻辑是页面内联 `<script>`，但平台 CSP 为
   `script-src 'self' 'nonce-…'`，无 nonce 的内联脚本被整体拦截 → 按钮/Esc 完全无反应。
2. **强制跳转覆盖返回（次因）**：旧逻辑 `history.back()` 后 400ms 无条件 `location.href='/files'`，
   即使脚本执行也会清掉返回历史、丢失进入预览前的滚动位置。
3. **重定向来源导致"关不掉"**：从 `/p/{id}/datasheet` 302 进入预览时，`Back` 会回到重定向中间页
   并再次弹回预览，形成循环。
4. **无 JS 兜底缺失**：按钮原为 `<button type=button>`，脚本被拦截后没有任何可用返回入口。

## 2. 行为契约（新入口必须遵守）

### 2.1 链接到预览必须带 return

```php
'/files/view?key=' . rawurlencode($fileKey)
  . '&return=' . rawurlencode('/p/' . $listingId . '#spec-sheet')
```

- `return` 必须是**站内绝对路径**（`/` 开头，非 `//`、无反斜杠/控制字符）；
- 服务端 `Router::sanitizeFileReturnPath()` / `filePreviewReturnUrl()` 会二次校验：
  - 非法/外站 → 忽略，回退同源 Referer，再回退 `/files`；
  - 自引用（`/files/view*`）、`/files/raw`、`/files/edit`、`/files/download`、`/login`、`/logout` 一律拒绝；
  - 分享令牌/匿名访客无文件中心权限时，默认回退由 `/files` 调整为 `/`（站点首页），避免关闭后跳登录页。

### 2.2 关闭目标解析顺序（`file-preview.js`）

1. `data-return`（服务端渲染到关闭按钮）→ 2. 当前 URL 的 `return` 查询参数 →
3. 同源 `document.referrer`（排除预览/受保护路径）→ 4. `/files`。

### 2.3 返回方式

| 场景 | 行为 |
|---|---|
| 直接点击进入（同源来源、非重定向中间页，且来源路径==目标路径） | `history.back()`：bfcache 恢复原页面与原滚动位置；600ms 未生效则 `location.replace(return)` 兜底 |
| 从重定向中间页进入（如 `/p/{id}/datasheet`）| `location.replace(return)`：不把预览留在历史里，不会再次弹回 |
| 新标签页打开 | 尝试 `window.close()`，失败回退 `location.replace(return)` |
| 无来源、无 return（直接打开 URL） | `location.replace('/files')` |
| 分享令牌/匿名访客 | 同上，回退 `/` |

### 2.4 来源页滚动位置恢复

- 承载预览链接的页面加载 `file-preview.js`（`files.php`、`detail.php`、`qc.php`、`file-view.php` 已接入）；
- 捕获阶段监听点击 `a[href*="/files/view"]`，把 `{path, scrollY, at}` 写入 `sessionStorage['dshFilePreviewScroll']`；
- 返回来源页时（`load`/`pageshow`/绑定时刻）按路径匹配、120s 过期、多次滚动校正恢复；
- 目标带锚点（如 `/p/{id}#spec-sheet`）时让浏览器定位锚点，不强行覆盖。

### 2.5 关闭入口

- 页头「✕ 关闭预览」与 PDF 内 sticky「✕ 关闭预览」两个入口，均为 `<a href="return">`；
  即使 JS 被禁用/加载失败，点击仍能返回（无 JS 兜底）；
- `Esc` 键关闭（聚焦在页面内时；聚焦 PDF iframe 内部时键盘事件不冒泡，属已知限制，按钮仍可用）；
- `Ctrl/⌘/Shift/中键` 点击保留浏览器默认「新标签打开」行为。

### 2.6 安全

- 不使用内联脚本/内联事件，外置脚本走 `script-src 'self'`；
- return 服务端+客户端双重白名单，绝不跳转外站、不产生开放重定向；
- 关闭按钮文本/属性全部转义；无 `eval`/`innerHTML`。

## 3. 测试

```powershell
php platform/tests/file-preview-browser.php     # 真实 Chrome（puppeteer-core）浏览器级
php platform/tests/file-management-e2e.php      # HTTP 全链路（含 return 透传/白名单/CSP 外置脚本断言）
php platform/tests/a11y.php                     # 可访问性（预览页/规格书页）
php platform/bin/verify.php                     # 全量自检（required 文件清单）
php platform/bin/release-check.php              # 发布门禁（已注册 file_preview_browser）
```

`file-preview-browser` 用例（23 项）：登录 → 列表滚动基线 → 进入预览 → CSP 下脚本真实执行 →
外置脚本/双关闭按钮/`data-return` 校验 → DOM 点击返回列表 → 滚动位置恢复 →
Esc 返回 → PDF 内 sticky 按钮返回 → 5 条 return 白名单（无 return 兜底、外站拒绝、自引用拒绝、
登录页拒绝、显式站内 return 生效）→ 无 CSP 拦截错误 → 无未捕获脚本错误。

稳定性：修复期曾因 headless 下 PDF 插件进程抖动导致 return 用例偶发超时；现改为
「主流程用 PDF 覆盖真实交互，return 白名单用例用轻量 CSV 预览页」并统一 DOM click + 显式导航等待，
连续 10 轮 10/10 PASS（23/23）。

依赖：node + `storage/qa-tools/node_modules/puppeteer-core` + Chrome/Edge；缺失时测试 SKIP（exit 0）。

## 4. 已知限制

1. `Esc` 在 PDF iframe 内聚焦时不生效（键盘事件不跨 iframe 冒泡）；关闭按钮可用。
2. 多浏览器差异：只在 Chrome headless 验证；Safari/Firefox 的 bfcache 与滚动恢复策略不同，建议抽测。
3. 预览页保留只读诊断全局变量（`__dshPreviewCloseDebug`/`__dshPreviewSourceDebug`），无行为影响，可用于排障。
4. HTML 属性中 `<a href="...&return=...">` 的 `&` 未转义为 `&amp;`（浏览器可解析，严格校验器可能告警）。
5. 新增「规格书/历史附件」预览入口时，务必按第 2.1/2.4 节带 `return` 并加载 `file-preview.js`，
   否则关闭会退化为 Referer/`/files`。

## 发布门禁说明

浏览器级测试 \ile-preview-browser.php\ 依赖 headless Chrome，全量 release 负载下存在偶发超时，因此保留为手动/独立回归（独立运行 23 PASS），不放入 release-check 阻塞门禁；HTTP 级 file-management-e2e 仍在门禁内。

