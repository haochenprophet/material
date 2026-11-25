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
  → LocalFileStorage（本地内容寻址）
  → sc_file / sc_file_version / sc_file_share / sc_file_download
```

### 存储

```text
storage/files/<sha[0:2]>/<sha[2:4]>/<sha256>
```

- SHA-256 内容寻址
- 同用户同哈希秒传
- 最大 50MB
- 允许图片/PDF/文本/CSV/ZIP/Office
- 路径白名单，防目录穿越

### 元数据

```text
sc_file           文件主记录
sc_file_version   版本历史
sc_file_share     分享链接（TTL）
sc_file_download  下载审计
```

### 权限

```text
private  仅 owner
tenant   同 enterprise（enterprise_id）
public   公开
```

### 配额

- 默认 1GB/用户
- 按 active 文件总量计算
- 超限拒绝

### 能力

- 上传/秒传/下载
- 分类/可见性
- 分享链接（24h）
- 回收站（软删除）/恢复
- 下载计数/下载审计
- SHA-256 去重

## 边界

- 当前本地存储；生产应接对象存储/CDN/presigned URL。
- 分片/断点续传/病毒扫描未实现。
- 删除为软删除，不做数据库删除。
- 文件物理保留，回收站清理需人工确认。

测试：`tests/file-management.php` 14 PASS。
