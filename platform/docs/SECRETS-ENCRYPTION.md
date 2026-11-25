# 密钥与加密（AUT-130）

`SecretBox`：

- AES-256-GCM 认证加密；
- 随机 12 字节 nonce；
- AAD 绑定租户/上下文；
- 篡改、错误密钥、格式非法均拒绝；
- 32 字节密钥，支持 `base64:` 前缀；
- 密钥生成/轮换指纹。

## 使用

```php
$key = SecretBox::generateKey();
$box = new SecretBox($key);
$env = $box->encrypt($pii, 'tenant:1');
$plain = $box->decrypt($env, 'tenant:1');
```

## 边界

- 当前为应用层加密；正式环境需 KMS/HSM 托管密钥。
- 密钥不得进入仓库/日志。
- 轮换需要 re-encrypt 迁移窗口。

测试：`tests/secret-box.php` 10 PASS。
