# 文件管理系统架构与调研

## 主流方案

- 对象存储直传 + presigned URL；应用只保存元数据：[file-storage high-level design](https://github.com/ariel-frischer/arc-agent/blob/main/examples/file-storage-nodeep/04-high-level-design.yaml#1)
- 企业网盘：分片/断点续传/秒传/分享/回收站/配额/多存储后端：[Free-FS](https://github.com/dromara/free-fs#1)
- 多租户文件：租户配额、签名 URL、病毒扫描、上传/下载分离：[multi-tenant upload](https://github.com/cicixgliamici/System_design/blob/9e07746c592e6bc14f0ce9ad58f281cc7f26aef7/Exercises/008_multi_tenant_file_upload.md)
- 分布式网盘：目录/文件逻辑映射、分块并行、断点续传：[网盘系统专利](http://patentimages.storage.googleapis.com/62/f3/c8/a480a3b3de51cc/CN114253929A.pdf#2#2#2)
- 企业 OSS：生命周期冷热分层、版本、权限：[阿里云企业网盘](https://developer.aliyun.com/article/1698895)

## 本平台架构

```text
浏览器
  → /files 元数据/上传入口
  → /files/view 预览（文本/CSV/图片/PDF）
  → /files/edit 在线编辑（TXT/CSV，版本化保存）
  → /files/raw 内联内容（img/iframe）
  → LocalFileStorage（本地内容寻址）
  → sc_file / sc_file_version / sc_file_share / sc_file_download
```

策略与解析单点：

- `app/Domain/FilePolicy.php`：大小/类型/分类/可见性/分享 TTL/分页/内联白名单/可编辑类型/存储根。
- `app/Domain/FilePreview.php`：文本/CSV 预览解析（UTF-8、BOM、二进制拒绝、行列截断）。

### 存储

```text
storage/files/<sha[0:2]>/<sha[2:4]>/<sha256>
```

- SHA-256 内容寻址；`FILES_STORAGE_PATH` 可覆盖（隔离测试/多实例部署）。
- 同用户同哈希秒传；上传/编辑均不覆盖已有内容，旧版本按哈希保留。
- 最大 50MB；允许图片/PDF/文本/CSV/ZIP/Office；路径白名单，防目录穿越。
- 在线编辑保存走 `storeContents`（临时文件 + 原子 rename）。

### 元数据

```text
sc_file           文件主记录（version / sha256 / stored_path / status）
sc_file_version   版本历史（只追加，不删除）
sc_file_share     分享链接（TTL 默认 24h，可撤销，软撤销）
sc_file_download  下载审计（含匿名分享下载，user_id 可空）
```

### 权限

```text
private  仅 owner
tenant   同 enterprise（sc_enterprise_member 解析；解析失败安全降级）
public   登录用户可见
写操作   仅 owner：分享/撤销分享/回收站/恢复/在线编辑/版本
分享令牌 只读（预览+下载），不可编辑；默认 24h，可撤销
```

### 配额

- 默认 1GB/用户（`FilePolicy::DEFAULT_QUOTA_BYTES`）。
- 按 active **+ trashed** 计算：回收站不能绕过配额；编辑保存按增量校验。
- 创建/保存均在事务内复核（MySQL 行锁），超限拒绝且不落元数据。

### 软删除与审计

- 回收站 = `status='trashed'`：不删数据库行、不删磁盘文件；可恢复、可所有者只读预览。
- 下载写 `sc_file_download` 并累计文件/分享下载数。
- 上传/分享/撤销分享/回收站/恢复/编辑写 `storage/logs/app.log` 结构化事件（`AppLog::info`）。
- 物理清理不提供自动化：按 `docs/DATABASE-DELETE-POLICY.md` 人工确认。

### 能力

- 上传/秒传/下载/预览/在线编辑（TXT/CSV）/版本历史/并发冲突检测
- 分类/可见性（private/tenant/public）/分享链接/撤销分享
- 回收站（软删除）/恢复/配额含回收站
- 下载计数与审计
- 文件名即预览链接；移动端表格卡片化；上传控件 label/accept；单一 h1

## 边界

- 当前本地存储；生产应接对象存储/CDN/presigned URL。
- 分片/断点续传/病毒扫描未实现。
- Office（docx/xlsx）无富文本在线编辑；协同编辑建议 OnlyOffice/Collabora，见 `docs/FILE-ONLINE-EDIT.md`。
- 删除一律软删除；文件物理保留，回收站清理需人工确认。
- 完整现状审计、风险与 roadmap：`docs/FILE-MANAGEMENT-AUDIT.md`。

测试：

```text
tests/file-management.php       73 PASS（策略/仓储/预览/版本/并发/存储）
tests/file-management-e2e.php   84 PASS（真实 HTTP 全链路，含预览与在线编辑）
```
