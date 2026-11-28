# 文件预览与在线编辑（参考 VSCode / WPS）

> 范围：`/files` 列表的文件名超链接、`/files/view` 预览页、`/files/edit` 在线文本编辑，
> 以及 `/files/raw` 的内联内容通道。全部服务端渲染 + 原生 JS，无第三方 CDN 依赖。

## 1. 路由与权限

| 路由 | 方法 | 权限 | 说明 |
|---|---|---|---|
| `/files/view?key=` | GET | 登录 + 可见性（owner/public/tenant） | 预览页；分享场景用 `?token=` 匿名访问 |
| `/files/view?token=` | GET | 分享令牌（未过期、文件 active） | 只读预览，无编辑/分享入口 |
| `/files/raw?key=` / `?token=` | GET | 同预览 | 返回原始内容；仅图片/PDF/TXT/CSV 内联，其余 `attachment` |
| `/files/edit?key=` | GET | **仅所有者** + active + 文本类型 | 编辑页；非所有者/回收站/二进制返回只读提示 |
| `/files/edit` | POST | 仅所有者 + CSRF | 保存新版本（乐观并发控制） |
| `/files/download` | GET | 登录可见性 或 分享令牌 | 强制下载；写审计并计数 |

规则要点：

- 编辑是**所有者专属**；同企业可见、公开可见、分享链接均只读。
- 回收站文件可所有者只读预览（内容仍可读），但**不可下载、不可编辑、raw 不可访问**。
- 未登录访问预览页 302 到登录页；分享令牌可匿名预览但拿不到编辑能力。

## 2. 支持的预览/编辑类型

| 类型 | 预览 | 在线编辑 | 实现 |
|---|---|---|---|
| TXT / CSV | ✅ 服务端文本/表格渲染 | ✅ 纯文本编辑器 | `FilePreview::text/csv` |
| 图片（jpg/png/webp/gif） | ✅ `<img src="/files/raw">` | ❌ | 内联白名单 |
| PDF | ✅ `<iframe src="/files/raw">` + 新标签回退 | ❌ | 浏览器内置阅读器 |
| ZIP / DOCX / XLSX | 仅元数据 + 下载 | ❌ | 二进制不预览 |
| 其他 | 提示下载 | ❌ | — |

## 3. 编辑器能力（参考 VSCode）

- 等宽字体 + 行号栏（随滚动同步，最多渲染 5000 行号）；
- Tab 键插入两空格（不跳出输入框）、`Ctrl/⌘ + S` 提交保存；
- 实时字符数/行数与「有未保存修改」状态（`aria-live`）；
- `beforeunload` 未保存提醒；
- 禁用 JavaScript 时退化为普通 `<form>` 提交（无行号/快捷键）；
- 所有内容通过 `CuiHtml::e` 转义，编辑器永不把文件内容当 HTML 解析。

## 4. 版本与并发（类 WPS 版本历史）

1. 保存前读取页面携带的 `base_sha256`（打开编辑器时的内容哈希）。
2. `PdoFileRepository::addVersion` 在事务内（MySQL `SELECT ... FOR UPDATE`）校验：
   - 文件存在且属于当前用户、`status=active`；
   - 当前哈希 == 基线哈希，否则抛「文件已被修改，请刷新后重试」；
   - 新内容哈希 != 旧哈希（无变化直接拒绝）；
   - 增量大小不超配额（配额含回收站）。
3. 通过后按 SHA-256 内容寻址写盘（`LocalFileStorage::storeContents`，临时文件 + 原子 rename），
   追加 `sc_file_version` 行并更新 `sc_file` 的 `stored_path/size/sha256/version/updated_at`。
4. **旧版本内容永不覆盖、永不物理删除**；预览页展示版本历史（版本/大小/哈希/时间）。

限制：文本预览 1MB、编辑保存 2MB（`FilePolicy::PREVIEW_MAX_BYTES` / `EDIT_MAX_BYTES`）；
超限只读并提示下载。

## 5. 安全设计

| 风险 | 处理 |
|---|---|
| 存储型 XSS（上传 HTML/JS） | 扩展名/MIME/魔数白名单；预览只转义文本；`/files/raw` 仅图片/PDF/文本内联，其余 `attachment`；全局 `X-Content-Type-Options: nosniff` |
| 越权读 | key 走可见性查询；token 走分享有效期；回收站 raw 404 |
| 越权写 | 编辑 POST 只认 owner；CSRF 校验；非所有者返回统一错误 |
| 并发覆盖 | SHA-256 基线乐观锁 + 事务 |
| 头注入 | MIME 正则白名单；RFC 5987 `filename*=UTF-8''` |
| 路径穿越 | DB 路径必须等于 `aa/bb/<sha256>`；存储层二次正则 |
| 编辑器 XSS | `<textarea>` 内容转义；内联脚本使用 CSP nonce（`script-src 'self' 'nonce-…'`） |
| 缓存/索引 | 内容与下载响应 `Cache-Control: private, no-store`、`X-Robots-Tag: noindex` |

## 6. WPS / Office 协同编辑方案（未启用）

当前不实现 OOXML 富文本编辑（服务端无 LibreOffice/排版引擎）。生产推荐：

1. **OnlyOffice DocumentServer**（与 WPS 兼容度好）：
   - 平台生成 `config`（document.url 指向短时有效的 `/files/raw?token=…` 或对象存储签名 URL，
     callbackUrl 指向平台回调）；
   - 回调里校验 JWT、写回新版本（复用 `addVersion` 内容寻址与版本历史）；
   - 需部署独立 DocumentServer 容器 + 反向代理 + 防火墙白名单。
2. **Collabora Online**：同上，适合私有化部署；
3. **WPS 开放平台/云文档**：需企业授权与公网回调；
4. 若只需「简单富文本」，可先做 Markdown 编辑器（新增 `md` 类型）作为 P1，成本远低于 Office。

## 7. 测试

```text
php platform/tests/file-management.php       # 73 PASS：策略/预览解析/版本/并发/存储
php platform/tests/file-management-e2e.php   # 84 PASS：真实 HTTP 全链路
```

E2E 覆盖：文件名链接 → 预览页（CSV 表格/图片 img/PDF iframe）→ 在线编辑保存（v2 + 新旧内容落盘）
→ 陈旧基线拒绝 → 非所有者只读与拒绝 → 回收站只读预览 → 分享 token 匿名预览/不可编辑 →
空内容/超限/CSRF/非法类型拒绝。
