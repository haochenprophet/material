# OpenAPI 对齐（AUT-2211）

修复：

- 原 `openapi.json` 为非法 JSON 且声明未实现的 enterprises/finance/integration 路径；
- 已重写为仅声明实际存在的 13 个 API v1 路径；
- 健康检查 `/api/v1/health` 免鉴权；
- 其余默认 Bearer Token；
- `openapi-audit.php` 校验 JSON、统计路径、检测未实现路径。

测试：

```text
openapi-audit：7 PASS
```
