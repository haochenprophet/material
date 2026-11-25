# 文件上传接入（AUT-2216）

`LocalFileStorage` 已接入 `UploadSecurityEngine`：

- 上传前校验大小；
- 扩展名/MIME 白名单；
- magic bytes；
- 文件名净化；
- 路径穿越拒绝；
- 通过后按 SHA-256 内容寻址落盘。

测试：

```text
file-upload-wiring：6 PASS
file-management：14 PASS
```

边界：仍为本地存储；未接对象存储/病毒扫描。
