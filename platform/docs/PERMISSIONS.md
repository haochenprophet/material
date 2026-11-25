# 权限最小化

## 应用账号

- 生产应用只读/写入业务表；`legacy_part` 只读
- 不授予 `DROP DATABASE`、`GRANT OPTION`
- 迁移使用独立账号；应用账号不执行 DDL
- 旧库 `materiel` 不授权给新平台应用

## 管理后台

- 品类启停/排序：`admin.view`
- 品类数据质量/API token：`admin.view`
- 普通商家只能访问自己店铺数据（MerchantContext）

## 密钥

- DB 密码/API token 只走环境变量/凭据管理器
- token 只存 SHA-256；不记录明文日志
- 不把生产 `.env` 写入 Git

## 审计

- 管理员操作写 `audit_log`
- 支付/退款/分账写 sandbox 表并保留事件
- 数据导入脚本不删除旧表
