# 文件管理现状审计与优化方案（2026-11-28）

> 范围：仅文件管理域（`/files`、`app/Repository/PdoFileRepository.php`、`app/Storage/*`、
> `app/Domain/FilePolicy.php`、`app/Domain/FilePreview.php`、`views/pages/files.php`、
> `views/pages/file-view.php`、`views/pages/file-edit.php`）。
> 不涉及问题中心 UI、支付、订单；未修改任何数据库迁移脚本；未执行任何数据库删除。

## 1. 现状盘点

| 维度 | 现状 | 证据 |
|---|---|---|
| 上传 | `/files` POST `action=upload`，CSRF + 登录校验；`LocalFileStorage::store` 先过 `UploadSecurityEngine`（扩展名/MIME/魔数/文件名/路径穿越），50MB 上限，再按 SHA-256 内容寻址落盘 | `app/Router.php` `/files` POST；`app/Storage/LocalFileStorage.php`；`app/Data/UploadSecurityEngine.php` |
| 秒传/去重 | 同用户同 SHA-256 且 `status=active` 命中秒传；事务内二次复核，MySQL 下加 `FOR UPDATE` 行锁 | `PdoFileRepository::create` / `findActiveBySha` / `usedBytesLocked` |
| 下载 | `/files/download`：登录用户按可见性校验，或凭分享 token 匿名下载；写 `sc_file_download` 审计并累计文件/分享下载数；`attachment` + RFC 5987 文件名 + 禁止缓存/索引 | `PdoFileRepository::findForUser/logDownload/findShareAccess`；`Router::sendFileHeaders` |
| 列表 | 我的文件（本人 active）/ 共享给我（public 或同企业 tenant）/ 回收站（本人 trashed），均分页上限 200 | `listForOwner/listSharedWithUser/listTrashed` |
| 权限 | 读：owner / public / 同企业 tenant；写（分享、回收站、恢复、编辑）：仅 owner；非所有者写操作统一 `文件不存在或无权限` | `PdoFileRepository::share/trash/restore/addVersion/findOwned` |
| 可见性 | private / tenant / public 白名单；tenant 需 `sc_enterprise_member` 解析出的企业 ID；企业归属解析失败时安全降级为不可见 | `FilePolicy::normalizeVisibility`；`enterpriseIdForUser` |
| 软删除 | `status='trashed'`，不删记录、不删磁盘文件；幂等；回收站文件不可下载/不可编辑，可所有者只读预览 | `trash/restore`；`Router` 视图路由 |
| 配额 | 默认 1GB/用户，按 active **+ trashed** 计算（回收站不能绕过配额）；创建/编辑保存均在事务内校验 | `usedBytes($u, true)`；`create` / `addVersion` |
| 审计 | 下载写 `sc_file_download`；上传/分享/撤销分享/回收站/恢复/编辑写 `storage/logs/app.log` 结构化事件（`AppLog::info`） | `framework/AppLog.php`；Router 文件路由 |
| 版本 | `sc_file_version` 只追加；在线编辑保存 = 新版本 + 更新主记录哈希/大小/版本号；旧内容按哈希保留、不覆盖 | `addVersion` / `versionsForFile` |
| 预览/编辑 | 文件名即预览链接；TXT/CSV 服务端文本预览与在线编辑（行号、Tab、Ctrl+S、并发基线、版本历史）；图片 `<img>`、PDF `<iframe>` 只读预览 | `views/pages/file-view.php`；`views/pages/file-edit.php`；`app/Domain/FilePreview.php` |
| 评论媒体 | `CommentMediaStorage` 独立落盘到 `public/uploads/comments/`，白名单扩展名 + MIME + 魔数 + 图片尺寸校验；URL 由 `PdoCommentRepository` 校验（仅本地路径模式或 https），渲染转义 | `app/Storage/CommentMediaStorage.php`；`PdoCommentRepository::add`；`views/components/comment-media.php` |
| 问题附件 | `sc_issue_attachment` 属问题中心域，与 `sc_file` 无关联（元数据/配额/下载审计不共享） | `database/094_issue_attachments.sql`；`PdoIssueRepository` |
| 移动端/可访问性 | 表格使用 `data-label` 移动端卡片化；上传控件使用 `label for` + `accept` + `aria-describedby`；页面单一 `h1`；编辑器 `aria-label`、`aria-live` 状态；按钮均显式 `type` | `views/pages/files.php`；`framework/components/CuiTable.php`；`public/assets/css/app.css` |

## 2. 真实缺口与风险

| # | 问题 | 严重度 | 现状 |
|---|---|---|---|
| 1 | 上传时 `enterprise_id` 恒为 `null`，导致 `tenant` 可见性永远不可用（文件只对 owner 可见） | 高 | **已修复**：上传/下载解析 `sc_enterprise_member` 企业归属 |
| 2 | `share()` 用 `findForUser` 判定权限，非所有者可对「公开/同企业」文件创建公开分享链接（可见性被放大） | 高 | **已修复**：分享仅 owner，且可撤销、TTL 1h–7d |
| 3 | 文档声称支持「回收站/恢复」，但 Router 无 restore 动作、页面无回收站列表 | 高 | **已修复**：新增回收站列表 + 恢复动作 + 软删除说明 |
| 4 | 配额只统计 active，把文件移入回收站即释放配额，可无限占盘 | 高 | **已修复**：配额按 active+trashed 计算，编辑保存按增量校验 |
| 5 | 下载响应缺少防嗅探/防缓存/文件名编码规范；MIME 直接取库值，存在头注入面 | 中 | **已修复**：MIME 白名单正则、RFC 5987 双文件名、`no-store`、`X-Robots-Tag` |
| 6 | 所有文件名纯文本，无预览/编辑入口，文本类文件只能下载后用本地应用改 | 中 | **已修复**：文件名超链接 + 预览页 + TXT/CSV 在线编辑 + 版本历史 |
| 7 | 无并发保护：两个会话同时编辑会互相覆盖 | 中 | **已修复**：保存携带 SHA-256 基线，过期基线拒绝并提示刷新 |
| 8 | 列表把他人公开/同企业文件与「我的文件」混在一起，会渲染对他人文件的删除/分享按钮 | 中 | **已修复**：拆分为「我的文件 / 共享给我 / 回收站」，写操作只出现在所有者视图 |
| 9 | 上传/分享/回收站无审计，只有下载审计 | 中 | **已修复**：`AppLog::info` 结构化事件（上传/分享/撤销/回收站/恢复/编辑/下载） |
| 10 | 上传分类可写任意字符串 | 低 | **已修复**：`FilePolicy::normalizeCategory` 白名单归一化 |
| 11 | 元数据与内容寻址不变量未校验，DB 被篡改时 `stored_path` 可指向任意路径（存储层有二次正则防护） | 低 | **已修复**：`create/addVersion` 强制 `path == aa/bb/<sha256>` 且大小/哈希格式合法 |
| 12 | 回收站/孤儿内容无清理策略；`sc_file.version` 历史内容永久保留 | 低 | **未修复（按策略保留）**：物理清理需人工确认 + 备份，见第 5 节 |
| 13 | Office（docx/xlsx）无在线编辑；PDF 仅只读 | 中 | **未实现（有集成方案）**：见 `docs/FILE-ONLINE-EDIT.md` |
| 14 | 大文件无分片/断点续传；无病毒扫描；本地磁盘存储非对象存储 | 中 | **未实现**：生产化 roadmap 见第 4 节 |
| 15 | 列表无搜索/分类筛选/排序 UI；无分享链接管理页（只能撤销某文件全部链接） | 低 | **部分实现**：撤销分享已可用；搜索/筛选列 P2 |
| 16 | 评论媒体与 `sc_file` 是两套存储与权限模型，无统一配额/审计 | 低 | **未改（跨域）**：建议后续统一为 `AttachmentPolicy`，见第 4 节 |
| 17 | `app/Storage/` 目录被根 `.gitignore` 的 `**/storage/` 规则误伤，新增存储类不会进 git | 中（交付风险） | **已规避**：新类放 `app/Domain/`；`CommentMediaStorage.php` 仍为未跟踪状态，需 `git add -f` 或修正 `.gitignore` |
| 18 | 演示会话（`AUTH_SOURCE=demo`，用户 id=null）进入 `/files` 会看到不可用的上传表单 | 低 | **已修复**：明确提示「文件空间未启用」，不渲染表单 |

## 3. 本次实现与测试证据

实现文件：

```text
app/Domain/FilePolicy.php           统一策略（大小/类型/分类/可见性/分享TTL/内联白名单/编辑类型/存储根）
app/Domain/FilePreview.php          文本/CSV 预览解析（UTF-8/BOM/二进制拒绝/CSV 行列截断）
app/Repository/PdoFileRepository.php 租户归属、owner-only 分享、回收站列表/恢复、配额含回收站、
                                    内容寻址不变量、下载/分享审计、addVersion 并发控制、版本历史
app/Storage/LocalFileStorage.php    storeContents（编辑保存，原子写）/readContents（读取上限）
app/Router.php                      /files 动作（upload/share/unshare/trash/restore）、
                                    /files/download、/files/raw、/files/view、/files/edit(GET/POST)
views/pages/files.php               文件名超链接 + 我的文件/共享给我/回收站 + 配额/安全说明
views/pages/file-view.php           预览页（文本/CSV/图片/PDF + 元数据 + 版本历史）
views/pages/file-edit.php           在线文本编辑器（行号/Tab/Ctrl+S/未保存提醒/并发基线）
framework/AppLog.php                新增 AppLog::info 结构化审计事件
tests/file-management.php           73 PASS（仓储/策略/预览/版本/编辑存储）
tests/file-management-e2e.php       84 PASS（真实 HTTP：上传/下载/租户隔离/分享/回收站/预览/编辑）
bin/verify.php, bin/release-check.php 注册新文件与 E2E 测试，路由烟测加入 /files
```

验证命令与结果：

```text
php platform/tests/file-management.php        PASS 73 / FAIL 0
php platform/tests/file-management-e2e.php    PASS 84 / FAIL 0
php platform/bin/verify.php                   PASS 1122 / FAIL 0（manifest 快照后）
php platform/bin/release-check.php            见最终交付记录
```

## 4. 优化方案（按优先级）

**P0（已在本轮完成，安全/一致性）**

1. 租户归属落地、share owner-only、配额含回收站、软删除闭环、下载头加固、审计事件。
2. 文件名预览 + TXT/CSV 在线编辑 + 版本历史 + 并发基线。

**P1（下一轮，生产化）**

1. **对象存储 + presigned URL**：`Storage` 抽象已存在，新增 `S3FileStorage`；上传直传、下载 302 到签名 URL；元数据仍落 `sc_file`。
2. **病毒扫描**：上传后投递 ClamAV 异步扫描，`sc_file` 增加扫描状态（需迁移）；未通过隔离，不提供下载。
3. **分片/断点续传**：前端分片 + 服务端合并（按 SHA-256 校验），大文件（>50MB）走独立配额策略。
4. **回收站保留期**：`trashed_at` + 保留 N 天；清理任务只生成清理清单，按 `docs/DATABASE-DELETE-POLICY.md` 人工确认后执行（禁止自动物理删除）。
5. **分享管理页**：列出/撤销单个分享链接（当前支持按文件全部撤销）；分享访问审计。

**P2（体验/治理）**

1. 列表搜索（文件名/SHA）、分类/可见性筛选、排序、分页控件。
2. 管理员文件审计视图（跨用户下载/分享/编辑事件，只读）。
3. 配额按企业/角色可配置（`FilePolicy` 已集中，可扩展为配置项）。
4. 统一附件模型：把评论媒体、问题附件、`sc_file` 收敛到 `AttachmentPolicy`（owner/审计/配额/类型白名单），一次治理三处。

## 5. 未完成项与需要人工确认的事项

1. **物理清理不存在自动化**：回收站文件、孤儿子内容（例如上传后被拒的非法可见性请求已落盘的内容）只保留；清理需先备份、给出 SQL/文件清单并人工确认，符合 `docs/DATABASE-DELETE-POLICY.md`。
2. **数据库唯一约束缺失**：`(owner_user_id, sha256, status)` 无唯一索引，秒传并发在理论上仍可能产生重复 active 行（事务内复核已大幅收窄）。修复需新增迁移，本轮禁止改迁移，故未做。
3. **Office 在线协同未实现**：docx/xlsx 只读预览/下载；协同编辑需 OnlyOffice DocumentServer 或 Collabora Online，见 `docs/FILE-ONLINE-EDIT.md` 的部署与安全方案。
4. **评论媒体未收敛**：仍独立存储（`public/uploads/comments`），无配额/统一审计；属评论/问题中心域，未在本轮改动。
5. **`git` 交付注意**：`.gitignore` 的 `**/storage/` 会忽略 `platform/app/Storage/`，`CommentMediaStorage.php` 目前未被 git 跟踪；需要 `git add -f` 或把规则改为 `platform/storage/`。
