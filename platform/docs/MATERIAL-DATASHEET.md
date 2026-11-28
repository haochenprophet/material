# 物料规格书（datasheet）功能（2026-11-28）

> 目标：所有商品/物料都有「规格书」入口，可查看、可下载；有上传规格书时优先使用文件中心，
> 兼容历史资料；没有上传时基于物料数据库字段实时生成（不推断、不补造）。
> 复用 `sc_file` / `sc_file_object_link` / `PdoFileRepository` / `FilePolicy`，不新增重复文件表、不新增物理删除。

## 1. 数据模型（复用既有表）

```text
sc_file                 物理文件元数据（内容寻址 / 版本 / 配额 / 审计）
sc_file_object_link     文件 ↔ 业务对象关联（link_role=datasheet）
material                物料主数据（规格书生成字段来源）
material_attachment     历史资产表（type=datasheet，只读兼容，不迁移不删除）
```

规格书上传后会写入两条关联（同一文件）：

```text
sc_file_object_link(file_id, object_type='material', object_id=<material.id>, link_role='datasheet', is_primary=1)
sc_file_object_link(file_id, object_type='listing',  object_id=<listing.id>,  link_role='datasheet', is_primary=1)
```

因此提报后即使 listing 仍在审核，也能按 listing 找到规格书；审核通过后物料详情按 material 聚合。
唯一键 `(file_id, object_type, object_id, link_role)` 保证重复上传/重试不产生重复关联。
`unlinked_at` 为软移除；本功能不执行任何物理删除。

## 2. 入口与解析优先级

物料详情 `/p/{listing_id}`：

- 页头「规格书」按钮 + `#spec-sheet` 规格书面板；
- 面板显示状态：`已上传规格书` / `历史资料兼容` / `暂无已上传规格书`；
- 统一入口：查看 `/p/{id}/datasheet`、下载 `/p/{id}/datasheet?download=1`。

服务端解析顺序（`Router::materialDatasheet`）：

1. **文件中心已上传规格书**（material 关联优先，其次 listing 关联，`link_role=datasheet`，按可见性过滤）
   → 302 到 `/files/view?key=...`（查看）或 `/files/download?key=...`（下载）；
2. **历史 `material_attachment.type=datasheet`**：仅允许 `public/uploads/` 内、经 `realpath` 包含校验的本地文件；
   PDF/图片/纯文本可内联查看，HTML/Office/ZIP 一律 `attachment` 下载；
3. **历史 `material.datasheet_url`**：只接受 `http(s)`，直接 302；
4. **实时生成**：基于物料数据库字段渲染 HTML（查看页 / 可下载 HTML 文件）。

待审核 listing 的规格书仅店主（`store_id` 匹配 `MerchantContext::storeId()`）或管理员可访问；
已 `listed` 后按文件可见性公开。无权访问返回 404，避免泄露待审对象存在性。

### 点击预览（全部规格书 / 文档）

物料详情 `/p/{listing_id}` 的规格书与附件统一支持点击预览：

- **文件中心已上传规格书**：面板中文件名和「预览」按钮都指向
  `/files/view?key=...&return=/p/{id}#spec-sheet`；关闭预览回到规格书面板，
  滚动位置由 `public/assets/js/file-preview.js` 恢复（外置脚本，无内联脚本）。
- **历史 `material_attachment`**：每份资料可单独点击
  `/p/{id}/datasheet?attachment=<attachment_id>` 预览；PDF/图片走内联 iframe，
  文本/CSV/HTML 源码只读展示；`&raw=1` 内联读取，`&download=1` 单独下载。
  HTML/Office/ZIP 只提供信息页与下载，不在浏览器内联执行。
- **物料附件区**：`link_role` 为规格书/图纸/认证/图片/手册/附件的文件，文件名与
  「预览」按钮均可点击，并带「下载」按钮；链接都带 `return=/p/{id}#material-files`。
- **未登录访客**：仅「已上架物料的 public datasheet」可通过
  `/files/view`、`/files/raw`、`/files/download` 只读预览/下载；普通文件仍跳登录。
  未带 `return` 直接打开预览时，关闭回退到关联物料页（`/p/{id}#spec-sheet`），
  不会落到 `/files` 登录页；`file-preview.js` 始终由预览页外置加载。
- **列表入口**：物料主数据 `/materials` 的真实物料库、品类报价列表都增加「规格书」入口，
  可直接进入 `/p/{id}/datasheet`。

## 3. 实时生成规格书（不伪造）

`MaterialDatasheet::fields()` 只读取数据库已有字段：名称、型号/MPN、编码、品牌、生命周期、规格书状态、
RoHS、REACH、重量、尺寸、描述、属性摘要（JSON 展开）、数据手册链接、物料 ID、创建/更新时间。
缺失字段统一显示「未提供」，页面与下载文件均标注：

```text
数据来源：平台物料数据库已有字段。缺失字段显示「未提供」，系统不做推断、不补造、不外部抓取。
```

- 生成版文件：独立自包含 HTML（内联样式、无脚本、全部转义），`Content-Disposition: attachment` 下载；
- 查看页支持打印/另存 PDF（浏览器打印样式，隐藏导航）；
- 演示模式（无数据库）使用 `DemoData` 字段并明确标注「演示数据（DEMO_MODE）」。

## 4. 卖家提报上传规格书

`/seller/listings`（表单同时出现在 `/seller/listings/new` 与 `/seller`）：

- 后端权限：`listing.create`（卖家/管理员）+ 登录；
- CSRF：沿用提报表单 `_csrf` 校验；
- 文件校验：`LocalFileStorage` → `UploadSecurityEngine`（大小 ≤50MB、扩展名/MIME/魔数白名单、文件名净化、路径穿越拒绝）；
- 先校验落盘再写 listing：文件非法时整个提报失败，不产生半成品 listing；
- 写入：`sc_file(category=material, visibility=public)` + material/listing 两条 datasheet 关联；
- 审计：`AppLog::info('material.datasheet_upload', ...)`（用户/listing/material/file_key/SHA-256/大小）；
- 失败降级：listing 已创建后关联失败只提示「规格书关联失败，请联系运营」，不丢已提交数据。

物料详情页同时保留「物料附件」上传区（`/files` `action=link_upload`，角色=规格书），
两个入口写入同一套 `sc_file` + link 数据。

## 5. 安全策略

| 风险 | 处理 |
|---|---|
| 上传 HTML 规格书 XSS | 允许 `.html/.htm` 上传但：预览只转义展示源码、`/files/raw` 强制附件、不进 `INLINE_MIMES`、下载后才可用本地应用打开 |
| 历史附件路径穿越 | 仅 `public/uploads/` + `realpath` 前缀校验，拒绝 `..`/非 uploads 路径 |
| 历史外链注入 | 仅 `http(s)`、拒绝空白/控制字符/`javascript:`/`data:`/相对路径 |
| 未授权查看待审规格书 | 待审 listing 仅店主/管理员，其他 404 |
| 开放重定向 | 内部跳转只用 `/files/*?key=`，外链只允许 http(s) 且无控制字符 |
| 下载头注入 | MIME 白名单正则、RFC 5987 双文件名、`no-store`、`X-Robots-Tag: noindex` |
| 伪造内容 | 生成版只映射数据库字段，缺字段标「未提供」，测试断言不出现未提供字段的推测值 |

无新增迁移（复用 `096_file_object_links.sql`），无数据库删除。

## 6. 测试

```text
php platform/tests/material-datasheet.php       # 72 PASS：白名单/字段/生成 HTML/历史兼容/仓储/面板/点击预览/匿名只读
php platform/tests/file-management-e2e.php      # 125 PASS：真实 HTTP（含卖家提报规格书、匿名预览、历史附件逐份预览）
php platform/tests/a11y.php                     # 92 PASS：物料详情规格书面板与生成页可访问性
php platform/bin/verify.php                     # 全量自检（新增/改动文件后需更新 manifest）
php platform/bin/release-check.php              # 全量发布检查
```

E2E 覆盖：提报表单含规格书字段 → multipart 上传 → `sc_file` + material/listing 两条 datasheet 关联 →
店主查看/下载跳文件中心 → 他人 404 → listed 后匿名跳文件中心 → 匿名预览/内联/下载公开规格书 →
匿名预览关闭回关联物料页 → 历史 `material_attachment` 逐份预览/内联/下载 → 无规格书时生成版查看/下载（含「未提供」）→
CSRF 失败拒绝、买家无权限、非白名单文件拒绝且不产生物料。

## 7. 未完成 / 后续

1. Office（docx/xlsx）规格书只做下载，无在线协同编辑（见 `FILE-ONLINE-EDIT.md` 的 OnlyOffice/Collabora 方案）；
2. 历史 `material_attachment` 未回填为 `sc_file`（需人工确认路径/哈希，按迁移台账执行，不在本轮）；
3. 病毒扫描、对象存储、分片上传仍在 roadmap；
4. 规格书版本对比/审阅流、供应商多语言规格书未实现；
5. 物料列表已提供「规格书」入口；批量覆盖统计/缩略图仍需一次聚合查询；
6. 匿名只读仅限「public + 已上架 listing + datasheet 关联」；私有、待审、普通文件仍要求登录。
