# 上传安全（AUT-2110）

`UploadSecurityEngine`：

- 大小上限；
- 扩展名/MIME 白名单；
- 文件头 magic bytes 校验；
- 文件名净化；
- 路径穿越拒绝；
- 空/无扩展名拒绝；
- 图片/文档/压缩包识别。

边界：未做病毒扫描/图片解码炸弹防护；生产需对象存储 + AV。

## HTML 规格书策略（2026-11-28）

允许 `.html/.htm` 作为规格书资料上传，但：

- 不在 `FilePolicy::INLINE_MIMES` 内：`/files/raw` 与旧附件一律 `Content-Disposition: attachment`；
- 文件中心预览只做「转义源码」展示（`FilePolicy::previewKind = markup`），浏览器不执行；
- 不允许在线编辑（`EDITABLE_EXTENSIONS` 仅 txt/csv）；
- 下载文件名走 RFC 5987，响应带 `X-Content-Type-Options: nosniff`（全局）。

测试：`tests/material-datasheet.php`。

测试：`tests/upload-security.php` 13 PASS。
