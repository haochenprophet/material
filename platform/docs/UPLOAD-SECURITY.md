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

测试：`tests/upload-security.php` 13 PASS。
